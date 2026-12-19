/**
 * Layout Editor — 최신글 블록을 자기 묶음 탭에서 꺼내 놓는다.
 *
 * 게시판 모듈이 올린 「최신글」은 팔레트에 등재돼 있었지만 **자기 묶음 탭에서 보이지 않았다**.
 * 묶음 탭의 키를 `group.kind ?? group.label` 로만 만들고 선택이 첫 일치를 집어, 모듈 묶음
 * (`kind:"content"`)이 템플릿·다른 확장 묶음과 키가 겹치면 뒤 묶음 탭을 눌러도 앞 묶음 목록이
 * 그려졌다(「전체」 탭에서만 보였다). 단위 시험(`ComponentPalette.duplicateGroupKind.test.tsx`)이
 * 키 유일화를 잠그고, 본 E2E 는 **실제 병합 스펙**으로 그 탭을 눌러 최신글이 나오는지와, 놓으면
 * 데이터소스가 함께 생기고 캔버스에 표본 글이 그려지는지를 브라우저에서 확인한다.
 *
 * 단위 시험은 팔레트에 넘기는 스펙을 손으로 만든다 — 번들 템플릿·모듈의 실제 병합 결과(묶음 셋,
 * 항목 108개)에서도 같은지는 브라우저에서만 드러난다.
 *
 * **저장(PUT)하지 않는다.** 대상은 E2E 시드 화면(`e2e_sandbox`)이고 데이터소스가 비어 있어
 * 「놓으면 생긴다」를 잴 수 있다.
 *
 * 축 요약(마커 아님 — 평문): palette_default_data_source, duplicate_group_kind.
 * 효과 요약(마커 아님 — 평문): palette_group_tabs_stay_unique_across_extensions,
 *   insert_creates_declared_data_source, insert_rebinds_node_props_to_assigned_id.
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';
import { SANDBOX_ROOT_ID, sandboxRouteParam } from '../../fixtures/seed-layout';
import { editorPath } from '../../fixtures/layout-editor';

/** 게시판 모듈이 팔레트에 올린 블록의 등록 이름. */
const COMPONENT = 'sirsoft-board.LatestPosts';

/** 그 팔레트 항목이 선언한 데이터소스 id. */
const SOURCE_ID = 'latest_posts';

/**
 * 편집기를 열고 캔버스가 노드를 그릴 때까지 기다린다.
 *
 * @param page Playwright page
 */
async function gotoEditor(page: Page): Promise<void> {
  const token = issueToken('core.templates.layouts.edit');
  await authenticatePage(page, token);
  await page.goto(`/admin/layout-editor/sirsoft-basic?route=${sandboxRouteParam()}`);
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
  await page.waitForSelector('[data-testid="g7le-preview-frame"]', { timeout: 30_000 });
  await page.waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, {
    timeout: 20_000,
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
 * 페이지 설정의 데이터소스 id 목록 — 운영자가 보는 자리 그대로다.
 *
 * @param page Playwright page
 * @returns 데이터소스 id 목록
 */
async function dataSourceIds(page: Page): Promise<string[]> {
  await page.getByTestId('g7le-toolbar-page-settings').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { timeout: 10_000 });
  await page.getByTestId('g7le-page-settings-tab-data').click();
  await page.waitForSelector('[data-testid="g7le-data-sources-panel"]', { timeout: 10_000 });

  const ids = await page.evaluate(() =>
    Array.from(document.querySelectorAll('[data-testid="g7le-data-sources-item"]'))
      .map((e) => e.getAttribute('data-ds-id') ?? '')
      .filter(Boolean),
  );

  await page.getByTestId('g7le-page-settings-close').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { state: 'detached', timeout: 10_000 });

  return ids;
}

test.describe('@layout-editor 최신글 블록 — 확장 묶음 탭', () => {
  test.setTimeout(90_000);

  /** @effects palette_group_tabs_stay_unique_across_extensions */
  test('모듈 묶음 탭을 누르면 그 묶음의 최신글이 나온다', async ({ page }) => {
    await gotoEditor(page);

    await page.getByTestId('g7le-toolbar-add-element').click();
    await page.waitForSelector('[data-testid="g7le-palette-category-all"]', { timeout: 10_000 });

    // 묶음 탭 키를 전수로 읽는다 — 겹치면 같은 키가 둘 이상 나온다.
    const keys = await page.evaluate(() =>
      Array.from(document.querySelectorAll('[data-testid^="g7le-palette-category-"]'))
        .map((e) => (e.getAttribute('data-testid') ?? '').replace('g7le-palette-category-', ''))
        .filter(Boolean),
    );
    expect(new Set(keys).size, `묶음 탭 키가 겹친다: ${keys.join(', ')}`).toBe(keys.length);

    // 최신글이 든 묶음 탭을 눌러 그 목록에서 찾는다 — 「전체」 탭이 아니라 자기 탭이다.
    const tab = await page.evaluate((name) => {
      const tabs = Array.from(document.querySelectorAll('[data-testid^="g7le-palette-category-"]'));
      for (const el of tabs) {
        const key = (el.getAttribute('data-testid') ?? '').replace('g7le-palette-category-', '');
        if (key === 'all') continue;
        (el as HTMLElement).click();
        if (document.querySelector(`[data-testid="g7le-palette-item-${name}"]`)) return key;
      }
      return null;
    }, COMPONENT);

    expect(tab, '최신글을 자기 묶음 탭에서 찾을 수 없다 — 「전체」 탭 밖에서는 보이지 않는 상태다').toBeTruthy();
  });

  /** @effects extension_block_insert_creates_its_default_data_source */
  test('놓으면 데이터소스가 함께 생기고 캔버스에 표본 글이 그려진다', async ({ page }) => {
    await gotoEditor(page);

    // 「삽입 전에 없어야 한다」로 적으면 같은 시드 화면을 쓰는 다른 spec(편집기 매트릭스의
    // 3연속 삽입)이 먼저 돌아 데이터소스를 남기는 순간 이 축이 측정 불가가 된다. 재는 것은
    // 「놓는 행위가 데이터소스를 **새로** 만드는가」이므로 앞 상태와 무관한 차집합으로 잰다.
    const before = await dataSourceIds(page);

    const container = await editorPath(page, '', SANDBOX_ROOT_ID);
    expect(await selectByPath(page, container), '시드 화면 컨테이너 선택').toBe(true);

    await page.getByTestId('g7le-toolbar-add-element').click();
    await page.waitForSelector(`[data-testid="g7le-palette-item-${COMPONENT}"]`, { timeout: 10_000 });
    await page.getByTestId(`g7le-palette-item-${COMPONENT}`).click();
    await page.waitForTimeout(500);

    await expect(page.locator('[data-testid="lp-root"]').first(), '놓은 블록이 캔버스에 그려져야 한다').toBeVisible({
      timeout: 10_000,
    });
    // 표본 글이 없으면 편집기만 빈 상자가 된다 — 오류도 경고도 남지 않는 자리다.
    const rows = await page.locator('[data-testid="lp-item"]').count();
    expect(rows, '표본 글이 한 줄도 그려지지 않았다').toBeGreaterThan(0);

    const after = await dataSourceIds(page);
    const added = after.filter((id) => !before.includes(id));

    expect(
      added.filter((id) => id === SOURCE_ID || id.startsWith(`${SOURCE_ID}_`)),
      `놓는 행위가 최신글 데이터소스를 새로 만들어야 한다 — 삽입 전 ${before.join(', ') || '없음'} / 뒤 ${after.join(', ')}`,
    ).toHaveLength(1);
  });

  /**
   * 운영자가 놓고 저장한 블록을 **방문자가 보는 화면**에서 센다 — 편집기 미리보기는 표본
   * 데이터를 먹이므로, 실제 조회 API 로 그려지는지는 사용자 화면에서만 드러난다(수용 기준
   * 「편집기 미리보기와 실제 화면이 같다」).
   *
   * 저장 대상은 시드 화면이라 제품 레이아웃은 바뀌지 않고, 시드는 teardown 이 걷어낸다.
   *
   * @effects extension_block_insert_creates_its_default_data_source
   */
  test('저장하면 비회원 화면에 실제 글로 그려진다', async ({ page, browser }) => {
    await gotoEditor(page);

    const container = await editorPath(page, '', SANDBOX_ROOT_ID);
    expect(await selectByPath(page, container), '시드 화면 컨테이너 선택').toBe(true);

    await page.getByTestId('g7le-toolbar-add-element').click();
    await page.waitForSelector(`[data-testid="g7le-palette-item-${COMPONENT}"]`, { timeout: 10_000 });
    await page.getByTestId(`g7le-palette-item-${COMPONENT}`).click();
    await page.waitForTimeout(500);

    const savePromise = page.waitForResponse(
      (r) => /\/api\/admin\/templates\/sirsoft-basic\/layouts\//.test(r.url()) && r.request().method() === 'PUT',
      { timeout: 20_000 },
    );
    await page.getByTestId('g7le-toolbar-save').click();
    expect((await savePromise).status(), '저장 응답').toBe(200);

    // 비회원 컨텍스트 — 토큰을 넣지 않는다(격리 창과 같다).
    const guest = await browser.newContext();
    const guestPage = await guest.newPage();
    const errors: string[] = [];
    guestPage.on('console', (m) => {
      if (m.type() === 'error') errors.push(m.text());
    });
    const listPromise = guestPage.waitForResponse(
      (r) => r.url().includes('/boards/posts/recent') && r.request().method() === 'GET',
      { timeout: 20_000 },
    );

    await guestPage.goto('/e2e-sandbox');
    const listRes = await listPromise;
    expect(listRes.status(), '최신글 조회 응답').toBe(200);

    await expect(guestPage.locator('[data-testid="lp-root"]').first(), '사용자 화면에 위젯이 그려져야 한다').toBeVisible(
      { timeout: 15_000 },
    );
    // 상자는 받는 중에도 먼저 선다 — 줄이 그려질 때까지 기다린 뒤 센다
    await expect(guestPage.locator('[data-testid="lp-item"]').first(), '글이 그려져야 한다').toBeVisible({ timeout: 15_000 });
    const rows = await guestPage.locator('[data-testid="lp-item"]').count();
    const titles = await guestPage.locator('[data-testid="lp-title"]').allInnerTexts();
    const boards = await guestPage.locator('[data-testid="lp-board"]').allInnerTexts();

    // 응답 본문과 화면이 같은 수를 보여야 한다 — 바인딩이 끊기면 상자만 서고 0줄이다.
    const payload = (await listRes.json()) as { data?: unknown[] };
    expect(rows, `응답 ${payload.data?.length ?? 0}건 / 화면 ${rows}줄`).toBe(payload.data?.length ?? -1);
    expect(rows, '비회원이 읽을 수 있는 글이 한 줄도 그려지지 않았다').toBeGreaterThan(0);
    expect(titles.filter((t) => t.trim() !== '').length, '제목이 빈 줄').toBe(rows);
    expect(boards.length, '게시판 이름 표시가 기본 켬이다').toBe(rows);
    expect(errors.filter((e) => e.includes('recent')), '최신글 조회에서 난 콘솔 오류').toEqual([]);

    await guest.close();
  });
});
