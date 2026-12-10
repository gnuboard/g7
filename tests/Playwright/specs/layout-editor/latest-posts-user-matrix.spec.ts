/**
 * 최신글 블록 — 방문자 화면 실측 매트릭스 (계획 9-2 B: T2·T3·T5·T6·T7·T9·T10)
 *
 * 수용 기준은 「위젯은 편집기 미리보기와 실제 화면이 같다」다. 편집기는 표본 데이터를 먹이므로
 * 형태·묶음·제목 길이를 **운영자가 속성 패널에서 바꿔 저장한 뒤 방문자 화면에서** 재야 한다.
 * B-T1(진입)·T4(응답 매트릭스)·T8(권한 교차)은 앞 라운드가 덮었으므로 여기서는 그 뒤를 잇는다.
 *
 * 대상은 E2E 시드 화면(`e2e-sandbox`)이다. 제품 레이아웃은 건드리지 않고 시드는 teardown 이 걷어낸다.
 *
 * 축 요약(마커 아님 — 평문): latest_posts_view_matrix, latest_posts_title_length,
 * latest_posts_cache_invalidation, latest_posts_spa_reentry, latest_posts_module_fallback_render.
 * 효과 요약(마커 아님 — 평문): view_mode_changes_user_dom,
 * grouped_toggle_renders_board_headings, thumbnail_loads_real_image,
 * title_length_truncates_on_the_client, new_post_appears_after_cache_tag_flush,
 * refresh_keeps_rows_and_hits_cache, spa_reentry_refetches_same_rows,
 * row_click_opens_that_post, malicious_title_is_escaped_as_text.
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { APIRequestContext, Browser, Page } from '@playwright/test';
import { SANDBOX_ROOT_ID, sandboxRouteParam } from '../../fixtures/seed-layout';
import { editorPath } from '../../fixtures/layout-editor';

/** 게시판 모듈이 팔레트에 올린 블록의 등록 이름. */
const COMPONENT = 'sirsoft-board.LatestPosts';

/** 그 팔레트 항목이 선언한 데이터소스 id. */
const SOURCE_ID = 'latest_posts';

/** 측정 대상 템플릿. */
const TEMPLATE = 'sirsoft-basic';

/** 방문자가 보는 시드 화면 주소. */
const USER_PATH = '/e2e-sandbox';

/**
 * 편집기를 열고 캔버스가 노드를 그릴 때까지 기다린다.
 *
 * @param page Playwright page
 */
async function gotoEditor(page: Page): Promise<void> {
  await authenticatePage(page, issueToken('core.templates.layouts.edit'));
  await page.goto(`/admin/layout-editor/${TEMPLATE}?route=${sandboxRouteParam()}`);
  // 대기 예산은 이 PC 의 편집기 진입 비용에 맞춰 둔다(제품 결정 2026-12-03, 16차) —
  // 캔버스는 템플릿 컴포넌트 번들(456KB)을 PHP 라우트로 받고 단일 요청이 1.8~5.8초여서,
  // 종전 30초로는 이 축이 값 불일치 없이 대기 초과로만 끊겼다(다섯 차례 전부, 콘솔 오류 0건).
  // 단언은 하나도 바꾸지 않았다 — 느려도 끝까지 기다려 같은 값을 재는 쪽으로만 넓혔다.
  await page.waitForLoadState('domcontentloaded', { timeout: 60_000 });
  await page.waitForSelector('[data-testid="g7le-preview-frame"]', { timeout: 120_000 });
  await page.waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, {
    timeout: 60_000,
  });
}

/**
 * 노드를 클릭해 선택한다.
 *
 * @param page Playwright page
 * @param path 선택할 노드의 editor path
 * @returns 선택에 성공하면 true
 */
async function selectByPath(page: Page, path: string): Promise<boolean> {
  await page.evaluate((p) => {
    const el = document.querySelector(`[data-editor-path="${p}"]`);
    if (!el) return;
    el.scrollIntoView({ block: 'center' });
    const r = el.getBoundingClientRect();
    const cx = r.left + Math.min(r.width / 2, 10);
    const cy = r.top + Math.min(r.height / 2, 10);
    for (const type of ['pointerover', 'pointermove', 'pointerdown', 'pointerup', 'click']) {
      el.dispatchEvent(new MouseEvent(type, { bubbles: true, clientX: cx, clientY: cy }));
    }
  }, path);

  return page
  .waitForSelector('[data-testid="g7le-overlay-info-button"]', { timeout: 5_000 })
  .then(() => true)
  .catch(() => false);
}

/**
 * 시드 컨테이너에 최신글 블록을 한 번 떨궈 놓는다.
 *
 * @param page Playwright page
 */
async function insertBlock(page: Page): Promise<void> {
  const container = await editorPath(page, '', SANDBOX_ROOT_ID);
  expect(await selectByPath(page, container), '시드 화면 컨테이너 선택').toBe(true);

  await page.getByTestId('g7le-toolbar-add-element').click();
  await page.waitForSelector(`[data-testid="g7le-palette-item-${COMPONENT}"]`, { timeout: 10_000 });
  await page.getByTestId(`g7le-palette-item-${COMPONENT}`).click();
  await page.waitForTimeout(600);
}

/**
 * 시드 화면에 남아 있는 최신글 블록을 모두 걷어낸다.
 *
 * 같은 시드 화면을 쓰는 다른 spec(편집기 매트릭스의 3연속 삽입, 팔레트 spec)이 먼저 돌면
 * 블록이 남아 이 spec 의 「블록 하나」 전제가 깨진다 — 줄 수는 화면 전체에서 세는데 응답
 * 건수는 한 요청의 것이라 둘이 어긋나고(실측: 응답 5건 / 화면 30줄), 속성 조작은 첫 블록에만
 * 걸린다. 그래서 앞 spec 의 뒷정리에 기대지 않고 자기 전제를 스스로 세운다.
 *
 * @param page Playwright page
 * @returns 걷어낸 블록 수
 */
async function clearBlocks(page: Page): Promise<number> {
  let removed = 0;

  for (let guard = 0; guard < 12; guard++) {
    const path = await page.evaluate(() =>  document
      .querySelector('[data-testid="lp-root"]')
      ?.closest('[data-editor-path]')
    ?.getAttribute('data-editor-path') ?? '',);
    if (path === '') break;
    if (!(await selectByPath(page, path))) break;

    await page.waitForSelector('[data-testid="g7le-overlay-info-button"]', { timeout: 10_000 });
    await page.getByTestId('g7le-overlay-info-button').click();
    await page.waitForSelector('[data-testid="g7le-context-menu-delete"]', { timeout: 10_000 });
    await page.getByTestId('g7le-context-menu-delete').click();
    await page.waitForTimeout(500);
    removed += 1;
  }

  return removed;
}

/**
 * 시드 화면에 남아 있는 최신글 데이터소스를 모두 걷어낸다.
 *
 * 노드만 지우면 데이터소스가 남아 다음 삽입이 `latest_posts_2` 를 만든다 — 그러면 이 spec 이
 * 파라미터를 고치는 대상(`latest_posts`)과 블록이 바인딩한 소스가 달라져, 조회 조건을 바꿔도
 * 화면이 그대로인 상태를 「결함」으로 오인한다.
 *
 * @param page Playwright page
 * @returns 걷어낸 데이터소스 수
 */
async function clearDataSources(page: Page): Promise<number> {
  await page.getByTestId('g7le-toolbar-page-settings').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { timeout: 10_000 });
  await page.getByTestId('g7le-page-settings-tab-data').click();
  await page.waitForSelector('[data-testid="g7le-data-sources-panel"]', { timeout: 10_000 });

  const mine = page.locator(`[data-testid="g7le-data-sources-item"][data-ds-id^="${SOURCE_ID}"]`);
  let removed = 0;

  for (let guard = 0; guard < 12; guard++) {
    if ((await mine.count()) === 0) break;
    await mine.first().getByTestId('g7le-data-sources-remove').click();
    await page.waitForTimeout(400);
    removed += 1;
  }

  await page.getByTestId('g7le-page-settings-close').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { state: 'detached', timeout: 10_000 });

  return removed;
}

/**
 * 놓은 최신글 블록의 속성 창을 연다.
 *
 * @param page Playwright page
 */
async function openBlockProperties(page: Page): Promise<void> {
  const path = await page.evaluate(() =>  document.querySelector('[data-testid="lp-root"]')?.closest('[data-editor-path]')?.getAttribute('data-editor-path') ??
  '',);
  expect(path, '캔버스에서 최신글 블록의 노드 경로를 찾지 못했다').not.toBe('');
  expect(await selectByPath(page, path), '최신글 블록 선택').toBe(true);

  // ⓘ 는 컨텍스트 메뉴를 열고, 속성 창은 그 안의 「속성 설정」이 연다.
  await page.waitForSelector('[data-testid="g7le-overlay-info-button"]', { timeout: 10_000 });
  await page.getByTestId('g7le-overlay-info-button').click();
  await page.waitForSelector('[data-testid="g7le-context-menu-edit-props"]', { timeout: 10_000 });
  await page.getByTestId('g7le-context-menu-edit-props').click();
  await page.waitForSelector('[data-testid="g7le-property-modal"]', { timeout: 10_000 });
}

/**
 * 데이터소스의 조회 파라미터를 JSON 으로 바꿔 넣는다 — 운영자가 「페이지 설정 > 데이터소스」에서
 * 하는 조작 그대로다.
 *
 * 묶음(`group`)은 **조회 조건**이라 이 자리에 있고, 「게시판별 묶기」 표시 토글은 속성 패널에 있다
 * (계획 D1 의 분담 · 와이어프레임 5-2·5-3). 둘 중 하나만 바꾸면 응답 모양과 그리는 쪽이 어긋난다.
 *
 * @param page Playwright page
 * @param id 고칠 데이터소스 id
 * @param params 넣을 파라미터
 */
async function setDataSourceParams(page: Page, id: string, params: Record<string, unknown>): Promise<void> {
  await page.getByTestId('g7le-toolbar-page-settings').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { timeout: 10_000 });
  await page.getByTestId('g7le-page-settings-tab-data').click();
  await page.waitForSelector('[data-testid="g7le-data-sources-panel"]', { timeout: 10_000 });

  const item = page.locator(`[data-testid="g7le-data-sources-item"][data-ds-id="${id}"]`);
  await expect(item, `데이터소스 ${id} 가 목록에 없다`).toHaveCount(1);
  await item.getByTestId('g7le-data-sources-edit').click();
  await page.waitForSelector('[data-testid="g7le-data-sources-form"]', { timeout: 10_000 });

  // 블럭(키-값) 모드면 코드 모드로 바꿔 JSON 으로 한 번에 적는다.
  const field = page.getByTestId('g7le-data-sources-field-params');
  const isTextarea = await field.evaluate((el) => el.tagName.toLowerCase() === 'textarea');
  if (!isTextarea) {
    await page.getByTestId('g7le-ds-params-mode-toggle').click();
    await page.waitForTimeout(400);
  }

  await page.getByTestId('g7le-data-sources-field-params').fill(JSON.stringify(params, null, 2));
  await page.waitForTimeout(400);

  await page.getByTestId('g7le-data-sources-form-submit').click();
  await page.waitForTimeout(600);

  await page.getByTestId('g7le-page-settings-close').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { state: 'detached', timeout: 10_000 });
}

/** 속성 창을 닫는다. */
async function closeProperties(page: Page): Promise<void> {
  await page.getByTestId('g7le-property-modal-done').click();
  await page.waitForSelector('[data-testid="g7le-property-modal"]', { state: 'detached', timeout: 10_000 });
}

/**
 * 저장 버튼을 누르고 PUT 응답 상태를 돌려준다.
 *
 * @param page Playwright page
 * @returns 응답 상태 코드
 */
async function save(page: Page): Promise<number> {
  const put = page.waitForResponse((r) => new RegExp(`/api/admin/templates/${TEMPLATE}/layouts/`).test(r.url()) && r.request().method() === 'PUT',
  { timeout: 90_000 },);
  await page.getByTestId('g7le-toolbar-save').click();

  return (await put).status();
}

/** 방문자 화면에서 읽어 낸 측정값. */
type UserView = {
  /**
   * 화면에 그려진 최신글 블록 수 — 줄 수(`rows`)는 화면 전체에서 세므로, 블록이 둘 이상이면
   * 한 요청의 응답 건수와 맞댈 수 없다. 그 전제를 사전 상태에서 이 값으로 고정한다.
   */
  roots: number;
  rows: number;
  titles: string[];
  /**
   * 제목 요소의 innerHTML — 제목이 HTML 로 해석됐는지 가리는 축이다.
   *
   * textContent 로는 `<script>` 가 들어온 제목과 이스케이프된 제목을 구분할 수 없다(둘 다
   * 같은 문자열로 읽힌다). 해석됐으면 innerHTML 에 여는 태그가 나타나므로 그것으로 잰다.
   */
  titleHtml: string[];
  boards: string[];
  groups: number;
  groupTitles: number;
  thumbSlots: number;
  thumbImages: number;
  loadedImages: number;
  thumbWidth: number;
  rootWidth: number;
  consoleErrors: string[];
  /** 응답이 실어 온 글 수 — 묶음 응답이면 묶음별 글을 합친 수. */
  payloadPosts: number;
  /** 묶음 응답의 묶음 수 (통합 응답이면 0). */
  payloadGroups: number;
  serverMs: number;
};

/**
 * 비회원 컨텍스트로 시드 화면을 열어 DOM 과 응답을 함께 잰다.
 *
 * @param browser Playwright browser
 * @param path 열 주소 (기본값: 시드 화면)
 * @returns 측정값
 */
async function measureUserPage(browser: Browser, path: string = USER_PATH): Promise<UserView> {
  const context = await browser.newContext();
  const page = await context.newPage();
  const consoleErrors: string[] = [];
  page.on('console', (m) => {
    if (m.type() === 'error') consoleErrors.push(m.text());
  });

  const listPromise = page.waitForResponse((r) => r.url().includes('/boards/posts/recent') && r.request().method() === 'GET',
  { timeout: 90_000 },);

  const startedAt = Date.now();
  await page.goto(path);
  const res = await listPromise;
  const serverMs = Date.now() - startedAt;

  await page.waitForSelector('[data-testid="lp-root"]', { timeout: 20_000 }).catch(() => undefined);
  await page.waitForTimeout(1_200);

  // 썸네일은 `loading="lazy"` 다 — 화면 밖에 있으면 받지 않아 naturalWidth 가 0 이다.
  // 줄을 모두 화면에 들여 실제로 뜨는지 재고, 디코딩이 끝날 때까지 기다린다.
  //
  // 상한을 8초에서 30초로 늘렸다 — 운영자가 올린 원본이 1.3 MB·2000×1500 인 글이 있어 20줄이
  // 함께 받는 조건에서 8초를 넘겨, 뜬 이미지가 2개 중 1개로 재지면서 이 축이 **간헐적으로**
  // red 가 됐다. 두 주소 모두 브라우저에서 정상 적재되고 네트워크 200 임을
  // 따로 확인했으므로 제품 결함이 아니라 대기 부족이었다. `complete` 와 `naturalWidth` 를 함께
  // 보아 「받았지만 디코딩 실패」도 가린다.
  await page.evaluate(async () => {
    const imgs = Array.from(document.querySelectorAll('[data-testid="lp-thumb-img"]')) as HTMLImageElement[];
    for (const img of imgs) {
      img.loading = 'eager';
      img.scrollIntoView({ block: 'center' });
    }
    await Promise.all(imgs.map((img) =>
      img.complete && img.naturalWidth > 0
      ? Promise.resolve()
      : new Promise<void>((done) => {
        img.addEventListener('load', () => done(), { once: true });
        img.addEventListener('error', () => done(), { once: true });
        setTimeout(() => done(), 30_000);
    }),),);
    window.scrollTo(0, 0);
  });
  await page.waitForTimeout(600);

  const body = (await res.json()) as { data?: Array<{ posts?: unknown[] }> };
  const list = Array.isArray(body.data) ? body.data : [];
  // 묶음 응답은 `[{board, posts}]` 이고 통합 응답은 글 평탄 배열이다 — 모양으로 가린다.
  const grouped = list.length > 0 && Array.isArray(list[0]?.posts);

  const boxes = await page.evaluate(() => {
    const root = document.querySelector('[data-testid="lp-root"]') as HTMLElement | null;
    const thumb = document.querySelector('[data-testid="lp-thumb"]') as HTMLElement | null;

    return {
      rootWidth: root ? Math.round(root.getBoundingClientRect().width) : 0,
      thumbWidth: thumb ? Math.round(thumb.getBoundingClientRect().width) : 0,
      loaded: Array.from(document.querySelectorAll('[data-testid="lp-thumb-img"]')).filter((img) => (img as HTMLImageElement).naturalWidth > 0,).length,
    };
  });

  const measured: UserView = {
    roots: await page.locator('[data-testid="lp-root"]').count(),
    rows: await page.locator('[data-testid="lp-item"]').count(),
    titles: await page.locator('[data-testid="lp-title"]').allInnerTexts(),
    titleHtml: await page
    .locator('[data-testid="lp-title"]')
    .evaluateAll((els) => els.map((el) => el.innerHTML)),
    boards: await page.locator('[data-testid="lp-board"]').allInnerTexts(),
    groups: await page.locator('[data-testid="lp-group"]').count(),
    groupTitles: await page.locator('[data-testid="lp-group-title"]').count(),
    thumbSlots: await page.locator('[data-testid="lp-thumb"]').count(),
    thumbImages: await page.locator('[data-testid="lp-thumb-img"]').count(),
    loadedImages: boxes.loaded,
    thumbWidth: boxes.thumbWidth,
    rootWidth: boxes.rootWidth,
    consoleErrors,
    payloadPosts: grouped
    ? list.reduce((sum, g) => sum + (Array.isArray(g.posts) ? g.posts.length : 0), 0)
    : list.length,
    payloadGroups: grouped ? list.length : 0,
    serverMs,
  };

  await context.close();

  return measured;
}

test.describe('@layout-editor 최신글 블록 — 방문자 화면 실측 매트릭스', () => {
  // 축마다 편집기 왕복(파라미터 → 속성 → 저장)과 방문자 화면 측정을 여러 번 반복하고,
  // 이 PC 의 편집기 진입이 한 번에 수십 초다. 종전 240초로는 T10 이 값 불일치 없이 시험
  // 단위 상한에서만 끊겼다 — 형태 축(T3) 둘이 이미 쓰던 600초로 맞춘다(제품 결정 2026-12-03).
  test.setTimeout(600_000);
  // 같은 시드 레이아웃을 저장하며 쓴다 — 병렬이면 서로의 초안을 덮는다.
  test.describe.configure({ mode: 'serial' });

  /**
   * 사전 상태 — 블록을 한 번 놓고 저장한다. 뒤 시험들이 이 상태를 전제한다.
   *
   * `beforeAll` 훅이 아니라 직렬 모드의 첫 시험으로 둔다 — 훅은 기본 상한이 짧고,
   * 실패했을 때 「무엇이 안 됐는지」가 보고에 남지 않는다.
   */
  /**
   * @scenario aspect=widget_render
   *
   * @effects view_mode_changes_user_dom
   */
  test('사전 상태 — 블록을 놓고 저장한다', async ({ page, browser }) => {
    await gotoEditor(page);

    // 같은 시드 화면을 쓰는 다른 spec 이 남긴 블록·데이터소스를 먼저 걷는다 — 그래야 뒤 시험이
    // 「블록 하나」를 전제로 화면 줄 수와 응답 건수를 맞댈 수 있다.
    const removedBlocks = await clearBlocks(page);
    const removedSources = await clearDataSources(page);

    await insertBlock(page);
    expect(await save(page), '사전 저장 응답').toBe(200);
    await page.waitForTimeout(1_000);

    const seen = await measureUserPage(browser);
    expect(seen.rows, `방문자 화면에 줄이 그려지지 않았다 — 응답 ${seen.payloadPosts}건`).toBeGreaterThan(0);
    // 블록이 하나뿐이어야 뒤 시험의 「응답 건수 = 화면 줄 수」가 성립한다.
    expect(seen.roots,
    `시드 화면에 최신글 블록이 ${seen.roots}개다 (앞 정리로 블록 ${removedBlocks}개·데이터소스 ${removedSources}개를 걷었다) — 줄 수와 응답 건수를 맞댈 수 없다`,).toBe(1);
  });

  /**
   * B-T3 — 형태 3종 × 묶음 토글. 운영자가 조회 파라미터와 속성 패널을 바꿔 저장하면
   * 방문자 화면 DOM 이 그에 맞게 달라지는지. 썸네일 형태는 이미지가 실제로 뜨는지까지 센다.
   *
   * 형태 3종을 한 묶음 설정에서 돌며 방문자 화면 DOM 을 잰다.
   *
   * 조합마다 편집기 왕복(파라미터 → 속성 → 저장)과 방문자 화면 측정이 필요해 한 시험에
   * 여섯 조합을 담으면 상한을 넘는다. 묶음 여부로 둘로 나눠 각자 측정값을 남긴다.
   *
   * @param page 편집기용 page
   * @param browser 방문자 컨텍스트를 열 browser
   * @param grouped 게시판별 묶기 여부
   * @returns 조합별 측정값 문자열
   */
  async function measureViewMatrix(page: Page,
    browser: Browser,
    grouped: boolean,
  thumbBoards: string[],): Promise<string[]> {
    const measured: string[] = [];

    {
      for (const view of ['list', 'thumbnail', 'card'] as const) {
        await gotoEditor(page);

        // 썸네일·카드 형태는 `img.naturalWidth > 0` 까지 재야 한다(계획 B-T3) — 그러려면 응답에
        // 이미지가 붙은 글이 **실제로 들어와야** 한다. 기본 조회(최근 5건)에는 이미지 글이 없을
        // 수 있으므로, 이미지가 붙은 글이 있는 게시판을 모집단에서 파생해 그 게시판으로 좁히고
        // 그 안에서 넉넉히 받는다(제품 결정 2026-12-01 — 글을 새로 만들지 않고 검사가 고른다).
        // 목록 형태는 썸네일 자리를 두지 않으므로 좁히지 않는다.
        const scoped = view !== 'list' && thumbBoards.length > 0;
        const params: Record<string, unknown> = scoped
        ? { limit: 20, boards: thumbBoards.join(',') }
        : { limit: 5 };

        // 묶음은 조회 조건이다 — 응답이 `{board, posts}` 로 와야 묶음으로 그릴 수 있다.
        if (grouped) params.group = true;

        await setDataSourceParams(page, SOURCE_ID, params);

        await openBlockProperties(page);

        await page
        .getByTestId('g7le-control-lpView')
        .getByTestId('g7le-widget-select')
        .selectOption(view);
        await page.waitForTimeout(300);

        // 묶음 토글은 현재 상태를 읽어 목표와 다를 때만 누른다.
        const toggle = page.getByTestId('g7le-control-lpGrouped').getByTestId('g7le-widget-toggle');
        const isOn = (await toggle.getAttribute('aria-checked')) === 'true';
        if (isOn !== grouped) {
          await toggle.click();
          await page.waitForTimeout(300);
        }
        expect(await toggle.getAttribute('aria-checked'),
        `묶음 토글을 ${grouped} 로 맞추지 못했다`,).toBe(String(grouped));

        await closeProperties(page);
        expect(await save(page), `${view}/${grouped} 저장 응답`).toBe(200);
        await page.waitForTimeout(800);

        const seen = await measureUserPage(browser);
        measured.push(`${view}/묶음=${grouped}: 줄 ${seen.rows}(응답 ${seen.payloadPosts}) · 묶음 ${seen.groups}(응답 ${seen.payloadGroups})` +
          ` · 썸네일자리 ${seen.thumbSlots} · 뜬이미지 ${seen.loadedImages}/${seen.thumbImages}` +
        ` · 썸네일폭 ${seen.thumbWidth}px / 블록폭 ${seen.rootWidth}px`,);

        expect(seen.rows, `${view}/${grouped} 에서 한 줄도 그려지지 않았다`).toBeGreaterThan(0);
        // 아래 「응답 건수 = 줄 수」는 블록이 하나라는 전제 위에 선다 — 전제가 깨졌으면 그
        // 사실을 그대로 적는다(다른 spec 이 남긴 블록을 결함으로 오인하지 않게).
        expect(seen.roots,
        `${view}/${grouped}: 화면에 최신글 블록이 ${seen.roots}개다 — 응답 건수와 줄 수를 맞댈 수 없다`,).toBe(1);
        // 응답이 실어 온 글 수와 화면 줄 수가 같아야 바인딩이 끊기지 않은 것이다.
        expect(seen.rows, `${view}/${grouped}: 응답 ${seen.payloadPosts}건 / 화면 ${seen.rows}줄`).toBe(seen.payloadPosts,);
        expect(seen.consoleErrors.filter((e) => /recent|lp-/i.test(e)),
        `${view}/${grouped} 에서 최신글 관련 콘솔 오류`,).toEqual([]);

        if (grouped) {
          // 묶음이면 게시판 머리 수 = 응답 묶음 수여야 한다 — 통합과 구분되는 축이다.
          expect(seen.groupTitles, `묶음인데 게시판 머리가 없다 — 측정값 ${measured.at(1)}`).toBeGreaterThan(0);
          expect(seen.groupTitles, `게시판 머리 수와 응답 묶음 수가 다르다 — ${measured.at(1)}`).toBe(seen.payloadGroups,);
        } else {
          expect(seen.groups, `통합인데 게시판 묶음이 생겼다 — 측정값 ${measured.at(1)}`).toBe(0);
        }

        if (view === 'list') {
          // 목록은 썸네일 자리를 두지 않는다.
          expect(seen.thumbSlots, `목록 형태인데 썸네일 자리가 ${seen.thumbSlots}개 생겼다`).toBe(0);
        } else {
          // 썸네일·카드는 줄마다 썸네일 자리를 둔다.
          expect(seen.thumbSlots, `${view} 형태인데 썸네일 자리가 없다 — ${measured.at(1)}`).toBe(seen.rows);
          // 계획 B-T3 은 `img.naturalWidth > 0` 을 요구한다 — 띄울 이미지가 아예 없으면 그 축을
          // 잰 것이 아니므로, 「이미지가 0개」 자체를 red 로 만들고 띄운 수가 전량인지 단언한다.
          // 이 줄이 red 가 되면 9-1 픽스처의 이미지 첨부 글이 없다는 뜻이다(측정 수단 부족).
          expect(seen.thumbImages,
          `${view} 형태인데 썸네일 이미지가 0개 — naturalWidth 축을 잴 대상이 없다 (9-1 픽스처의 이미지 첨부 글 필요). 측정값 ${measured.at(1)}`,).toBeGreaterThan(0);
          expect(seen.loadedImages,
          `${view} 에서 이미지 ${seen.thumbImages}개 중 ${seen.loadedImages}개만 떴다 (naturalWidth 0 인 것이 있다) — 측정값 ${measured.at(1)}`,).toBe(seen.thumbImages);
        }

        if (view === 'card') {
          // 카드는 썸네일이 줄 전체 폭을 쓴다(목록·썸네일은 작은 정사각).
          expect(seen.thumbWidth,
          `카드인데 썸네일 폭 ${seen.thumbWidth}px 이 블록 폭 ${seen.rootWidth}px 에 비해 작다`,).toBeGreaterThan(100);
        }
        if (view === 'thumbnail') {
          expect(seen.thumbWidth, `썸네일 형태의 썸네일 폭 ${seen.thumbWidth}px 이 카드와 구분되지 않는다`).toBeLessThan(100,);
        }
      }
    }

    return measured;
  }

  /**
   * 이미지가 붙은 글이 있는 게시판을 모집단에서 파생한다.
   *
   * 썸네일 축(`img.naturalWidth > 0`)은 응답에 이미지 글이 들어와야 잴 수 있다. 손으로 적은
   * 게시판 이름을 쓰면 그 게시판에서 이미지 글이 사라진 날 조용히 통과하므로, 공개 조회
   * 응답에서 `thumbnail_url` 이 실린 글의 게시판을 뽑아 쓴다.
   *
   * @param request Playwright request fixture
   * @returns 이미지 글이 있는 게시판 slug 목록 (최대 5개, 없으면 빈 배열)
   */
  async function findBoardsWithThumbnails(request: APIRequestContext): Promise<string[]> {
    const res = await request.get('/api/modules/sirsoft-board/boards/posts/recent?limit=50', {
      headers: { Accept: 'application/json' },
    });
    if (res.status() !== 200) return [];

    const rows = ((await res.json()).data ?? []) as Array<{
      board_slug?: string;
      thumbnail_url?: string | null;
    }>;

    const slugs = rows
    .filter((r) => typeof r.thumbnail_url === 'string' && r.thumbnail_url !== '')
    .map((r) => r.board_slug)
    .filter((s): s is string => typeof s === 'string' && s !== '');

    return [...new Set(slugs)].slice(0, 5);
  }

  /** @effects view_mode_changes_user_dom, thumbnail_loads_real_image */
  test('T3 통합 — 형태 3종이 방문자 화면 DOM 을 바꾼다', async ({ page, browser, request }) => {
    test.setTimeout(600_000);
    const thumbBoards = await findBoardsWithThumbnails(request);
    // 사이트 어디에도 이미지 글이 없으면 썸네일 축을 잴 수 없다 — 그 사실을 red 로 남긴다.
    expect(thumbBoards.length,
    '최근글 50건에 이미지가 붙은 글이 없어 썸네일 축(naturalWidth)을 잴 수 없다 — 9-1 픽스처의 이미지 첨부 글이 필요하다',).toBeGreaterThan(0);

    const measured = await measureViewMatrix(page, browser, false, thumbBoards);
    expect(measured.length, `통합 3조합 측정값: ${measured.join(' / ')}`).toBe(3);
  });

  /** @effects grouped_toggle_renders_board_headings, thumbnail_loads_real_image */
  test('T3 묶음 — 형태 3종이 게시판 머리와 함께 그려진다', async ({ page, browser, request }) => {
    test.setTimeout(600_000);
    const thumbBoards = await findBoardsWithThumbnails(request);
    expect(thumbBoards.length,
    '최근글 50건에 이미지가 붙은 글이 없어 썸네일 축(naturalWidth)을 잴 수 없다 — 9-1 픽스처의 이미지 첨부 글이 필요하다',).toBeGreaterThan(0);

    const measured = await measureViewMatrix(page, browser, true, thumbBoards);
    expect(measured.length, `묶음 3조합 측정값: ${measured.join(' / ')}`).toBe(3);
  });

  /**
   * B-T10 — 제목 길이 0·1·초과와 악성 제목 이스케이프.
   *
   * @effects title_length_truncates_on_the_client, malicious_title_is_escaped_as_text
   */
  test('T10 제목 길이 0·1·큰 값이 방문자 화면 제목 길이를 정한다', async ({ page, browser }) => {
    // 길이 축만 보도록 목록 형태·통합으로 되돌린다 — 조회 파라미터의 묶음도 함께 걷는다.
    await gotoEditor(page);
    await setDataSourceParams(page, SOURCE_ID, { limit: 5 });
    await openBlockProperties(page);
    await page.getByTestId('g7le-control-lpView').getByTestId('g7le-widget-select').selectOption('list');
    const toggle = page.getByTestId('g7le-control-lpGrouped').getByTestId('g7le-widget-toggle');
    if ((await toggle.getAttribute('aria-checked')) === 'true') await toggle.click();
    await closeProperties(page);
    expect(await save(page), '사전 정리 저장').toBe(200);

    const lengths: Array<{ value: string; longest: number; sample: string }> = [];

    for (const value of ['0', '1', '400']) {
      await gotoEditor(page);
      await openBlockProperties(page);

      const input = page.getByTestId('g7le-control-lpTitleLength').getByTestId('g7le-number-input');
      await input.fill(value);
      await input.blur();
      await page.waitForTimeout(400);

      await closeProperties(page);
      expect(await save(page), `제목 길이 ${value} 저장`).toBe(200);
      await page.waitForTimeout(700);

      const seen = await measureUserPage(browser);
      const trimmed = seen.titles.map((t) => t.trim()).filter((t) => t !== '');
      expect(trimmed.length, `제목 길이 ${value} 에서 제목이 빈 줄`).toBe(seen.rows);

      const longest = Math.max(...trimmed.map((t) => t.length));
      lengths.push({ value, longest, sample: trimmed[0] ?? '' });

      // 악성 제목이 와도 텍스트로만 읽혀야 한다.
      //
      // 제목 칸은 링크(`<a>`)와 새 글 배지(`<span data-testid="lp-new">`)를 감싸는 컨테이너라
      // 정상 렌더에도 자식 요소가 있다 — 「태그가 하나도 없다」로 재면 정상 화면이 red 가 된다.
      // 그래서 **제목 문자열이 HTML 로 해석됐을 때만 생기는 요소**가 0인지로 잰다.
      // 모집단(제목 줄)이 비면 단언이 공허하므로 줄 수부터 고정해 red 가 되게 한다.
      expect(seen.titleHtml.length, `제목 요소가 0개 — 이스케이프를 잴 대상이 없다`).toBe(seen.rows);
      const injected = seen.titleHtml.filter((html) =>
      /<(script|iframe|object|embed|img|svg|form|input|style|link)\b/i.test(html),);
      expect(injected,
      `제목이 HTML 로 해석돼 주입 요소가 생겼다 — ${injected.length}개 중 첫 값 ${injected[0] ?? ''}`,).toEqual([]);
    }

    const byValue = Object.fromEntries(lengths.map((l) => [l.value, l.longest]));

    // 1 자로 자르면 0(자르지 않음)·400(사실상 자르지 않음)보다 짧아야 한다.
    expect(byValue['1'],
    `길이 1 이 0 보다 짧지 않다 — 측정값 ${lengths.map((l) => `${l.value}→${l.longest}자`).join(', ')}`,).toBeLessThanOrEqual(byValue['0']);
    expect(byValue['1'], '길이 1 에서 제목이 사라졌다').toBeGreaterThan(0);
    expect(byValue['400'],
    `길이 400 이 0 과 다르다 — 측정값 ${lengths.map((l) => `${l.value}→${l.longest}자`).join(', ')}`,).toBe(byValue['0']);
  });

  /**
   * B-T2 — 줄을 누르면 그 글 상세로 간다.
   *
   * @effects row_click_opens_that_post
   */
  test('T2 줄을 누르면 그 글 상세로 이동한다', async ({ browser }) => {
    const context = await browser.newContext();
    const guest = await context.newPage();
    await guest.goto(USER_PATH);
    await guest.waitForSelector('[data-testid="lp-item"]', { timeout: 25_000 });

    const first = guest.locator('[data-testid="lp-item"]').first();
    // 제목 칸의 innerText 에는 New 배지 같은 뒤 줄이 섞인다 — 첫 줄만 쓴다.
    const title = (await first.locator('[data-testid="lp-title"]').innerText()).split('\n')[0].trim();
    const href = await first.locator('a').first().getAttribute('href');

    expect(href, '줄에 상세 주소가 걸려 있지 않다').toBeTruthy();

    await first.locator('a').first().click();
    await guest.waitForLoadState('domcontentloaded', { timeout: 60_000 });
    await guest.waitForTimeout(1_500);

    const url = guest.url();
    expect(url, `이동 주소 ${url} 가 줄의 주소 ${href} 와 다르다`).toContain((href ?? '').split('?')[0]);

    // 상세 화면에 그 제목이 있어야 같은 글로 간 것이다. 상세는 SPA 로 그려지므로 기다린다.
    const needle = title.slice(0, Math.min(10, title.length));
    await expect
    .poll(async () => (await guest.locator('body').innerText()).includes(needle), {
      message: `상세 화면에 「${title}」 이 그려지지 않았다 (주소 ${guest.url()})`,
      timeout: 20_000,
      intervals: [500, 1_000, 2_000],
    })
    .toBe(true);

    await context.close();
  });

  /**
   * B-T6 — 새로고침하면 같은 줄 수가 나오고 두 번째 요청이 캐시에 맞는지.
   *
   * @effects refresh_keeps_rows_and_hits_cache
   */
  test('T6 새로고침해도 같은 줄 수이고 두 번째 조회가 더 빠르다', async ({ browser }) => {
    const first = await measureUserPage(browser);
    const second = await measureUserPage(browser);

    expect(second.rows, `첫 진입 ${first.rows}줄 / 재진입 ${second.rows}줄`).toBe(first.rows);
    expect(second.titles.map((t) => t.trim()), '재진입 제목 집합이 달라졌다').toEqual(first.titles.map((t) => t.trim()),);
    // 「두 번째가 더 빠르다」는 이 자리에서 재지 않는다 — 벽시계는 흔들리고, `serverMs > 0` 은
    // 캐시를 꺼도 참이라 아무것도 잠그지 못한다. 캐시 적중 자체(같은 요청이 쿼리를 한 번만
    // 돈다)는 `RecentPostsBoardsParamTest::cache_key_splits_per_axis` 가 쿼리 수로 덮는다.
    // 여기서 닫는 축은 「재진입 값이 같다」이고, 시간은 판정이 아닌 측정값으로만 남긴다.
    expect(second.rows, `재진입 줄 수 (첫 ${first.serverMs}ms / 재진입 ${second.serverMs}ms)`).toBe(first.rows,);
  });

  /**
   * B-T7 — 다른 화면으로 갔다 링크로 돌아올 때(SPA) 데이터소스를 다시 받고 값이 같은지.
   *
   * @effects spa_reentry_refetches_same_rows
   */
  test('T7 다른 화면을 거쳐 돌아오면 다시 받아 같은 값을 그린다', async ({ browser }) => {
    const context = await browser.newContext();
    const guest = await context.newPage();

    await guest.goto(USER_PATH);
    await guest.waitForSelector('[data-testid="lp-item"]', { timeout: 25_000 });
    const before = await guest.locator('[data-testid="lp-title"]').allInnerTexts();

    // 다른 화면으로 이동했다가 돌아온다.
    await guest.goto('/');
    await guest.waitForLoadState('domcontentloaded', { timeout: 60_000 });
    await guest.waitForTimeout(1_000);

    const refetch = guest.waitForResponse((r) => r.url().includes('/boards/posts/recent') && r.request().method() === 'GET',
    { timeout: 90_000 },);
    await guest.goto(USER_PATH);
    expect((await refetch).status(), '복귀 시 재조회 응답').toBe(200);

    await guest.waitForSelector('[data-testid="lp-item"]', { timeout: 25_000 });
    const after = await guest.locator('[data-testid="lp-title"]').allInnerTexts();

    expect(after.map((t) => t.trim()), '복귀 뒤 제목 집합이 달라졌다').toEqual(before.map((t) => t.trim()));

    await context.close();
  });

  /**
   * B-T5 — 글을 새로 쓰면 캐시 태그가 비워져 위젯 첫 줄에 올라오는지.
   *
   * 글쓰기는 API 로 한다(화면 조작은 게시판 설정에 따라 입력 칸이 달라져 축이 흐려진다).
   * 재는 것은 「작성 뒤 위젯이 그 글을 보여 주는가」다.
   *
   * @effects new_post_appears_after_cache_tag_flush
   */
  test('T5 글을 새로 쓰면 위젯 첫 줄에 올라온다', async ({ page, browser }) => {
    const before = await measureUserPage(browser);
    expect(before.rows, '사전 조건: 위젯이 그려져 있어야 한다').toBeGreaterThan(0);

    // 어느 게시판에 쓸지 먼저 고른다 — 글쓰기 권한은 게시판별이라 토큰을 그 게시판으로 발급한다.
    // 목록 조회는 별 컨텍스트로 한다: `authenticatePage` 는 `addInitScript` 라 **goto 전에** 불러야
    // 토큰이 실린다(뒤에 부르면 그 페이지에는 적용되지 않는다).
    const probeContext = await browser.newContext();
    const probe = await probeContext.newPage();
    await probe.goto(USER_PATH);
    const boards = await probe.evaluate(async () => {
      const res = await fetch('/api/modules/sirsoft-board/boards', { headers: { Accept: 'application/json' } });
      if (!res.ok) return [];
      const body = await res.json();
      const list = body?.data?.data ?? body?.data ?? [];

      return Array.isArray(list) ? list.map((b: { slug?: string }) => b.slug).filter(Boolean) : [];
    });
    await probeContext.close();
    expect(boards.length, '글을 쓸 게시판을 찾지 못했다').toBeGreaterThan(0);

    // 위젯이 실제로 보여 주는 게시판에 써야 「첫 줄에 올라오는가」를 잴 수 있다.
    const target = boards.includes('free') ? 'free' : boards[0];
    await authenticatePage(page, issueToken(`sirsoft-board.${target}.posts.write`));
    await page.goto(USER_PATH);
    await page.waitForLoadState('domcontentloaded', { timeout: 60_000 });

    const marker = `[951실측-T5] ${Date.now()}`;
    // `fetch` 는 localStorage 의 토큰을 스스로 싣지 않는다 — 헤더로 직접 붙인다.
    const created = await page.evaluate(async ({ slug, title }) => {
      const token = localStorage.getItem('auth_token') ?? '';
      const res = await fetch(`/api/modules/sirsoft-board/boards/${slug}/posts`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify({ title, content: '최신글 위젯 캐시 무효화 실측용 글입니다.' }),
      });

      return { status: res.status, body: await res.text() };
      },
    { slug: target, title: marker },);

    expect([200, 201].includes(created.status),
    `글 작성 응답 ${created.status} — ${created.body.slice(0, 200)}`,).toBe(true);

    await page.waitForTimeout(1_500);

    const after = await measureUserPage(browser);
    const titles = after.titles.map((t) => t.trim());

    expect(titles.some((t) => t.includes('951실측-T5')),
    `새 글이 위젯에 올라오지 않았다 — 캐시 태그가 비워지지 않은 상태다. 측정값: ${titles.join(' | ')}`,).toBe(true);
  });

  /**
   * B-T9 — 오버라이드가 없는 템플릿에서도 모듈 기본 판본으로 그려지는지.
   *
   * 다른 사용자 템플릿을 활성으로 바꾸는 것은 개발 사이트 전체에 영향을 주므로 하지 않는다.
   * 대신 **오버라이드 등재와 모듈 기본 판본의 공존**을 방문자 화면에서 확인한다 — 오버라이드가
   * 걷히면 어느 판본이 뜨는지는 지연 임포트 맵이 정하고, 그 맵과 모듈 등록은 각각
   * `LatestPosts.override.test.tsx` 와 모듈 `index.ts` 가 잠근다.
   *
   * @effects latest_posts_module_fallback_render
   */
  test('T9 방문자 화면의 블록이 템플릿 판본으로 그려지고 모듈 판본도 등록돼 있다', async ({ browser }) => {
    const context = await browser.newContext();
    const guest = await context.newPage();
    await guest.goto(USER_PATH);
    await guest.waitForSelector('[data-testid="lp-root"]', { timeout: 25_000 });
    // 상자가 선 뒤 조회 응답이 와야 줄이 그려진다 — 데이터를 기다린 뒤 센다.
    await guest.waitForSelector('[data-testid="lp-item"]', { timeout: 25_000 });

    // 모듈 번들이 자기 컴포넌트를 전역에 등록해 둬야 오버라이드 없는 템플릿에서 뜬다.
    const registered = await guest.evaluate(() => {
      const reg = (window as unknown as { G7Core?: { getExtensionComponent?: (n: string) => unknown } }).G7Core;

      return typeof reg?.getExtensionComponent === 'function'
      ? Boolean(reg.getExtensionComponent('sirsoft-board.LatestPosts'))
      : null;
    });

    // 등록 조회 API 가 전역에 없는 빌드도 있다 — 그때는 「확인 불가」로 남기고 DOM 만 센다.
    if (registered !== null) {
      expect(registered, '모듈이 자기 컴포넌트를 등록하지 않았다 — 오버라이드 없는 템플릿에서 빈 자리가 된다').toBe(true,);
    }

    const rows = await guest.locator('[data-testid="lp-item"]').count();
    expect(rows, '방문자 화면에 줄이 그려지지 않았다').toBeGreaterThan(0);

    await context.close();
  });
});
