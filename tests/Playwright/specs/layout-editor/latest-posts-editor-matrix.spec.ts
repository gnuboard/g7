/**
 * Layout Editor — 최신글 블록의 편집기 실측 매트릭스 (계획 9-2 A: T3·T4·T5·T6·T7·T8·T9·T10)
 *
 * 계획 9-2 A 는 팔레트에서 꺼낸 블록이 **운영자의 한 작업 흐름**(놓기 → 되돌리기 → 저장 →
 * 사후 상태 → 새로고침 → 화면 이동 → 변종 → 권한 → 에지)에서 어떻게 보이는지를 측정값으로
 * 요구한다. T1·T2 와 저장 200 은 `latest-posts-palette.spec.ts` 가 덮으므로 여기서는 그 뒤를 잇는다.
 *
 * 영속 단정은 **DB `content` 를 직접 읽어** 낸다(`tests/Playwright/fixtures/layout-db-probe.php`) — 편집기 API 메타는
 * 초안을 그대로 비춰 줄 수 있어 「저장됐다」의 근거가 되지 못한다(계획 A-T6 의 명시 지시).
 *
 * 대상은 E2E 시드 화면(`e2e_sandbox`)이다. 제품 레이아웃은 건드리지 않고 시드는 teardown 이 걷어낸다.
 *
 * 축 요약(마커 아님 — 평문): palette_default_data_source, editor_save_roundtrip,
 *   editor_history_baseline, editor_variant_matrix, editor_permission_gate, editor_marker_leak.
 * 효과 요약(마커 아님 — 평문): repeated_insert_assigns_next_free_id,
 *   undo_reverts_node_and_data_source_together, save_persists_node_and_data_source_to_db,
 *   save_resets_dirty_and_history_baseline, canvas_renders_across_theme_device_locale,
 *   editor_entry_requires_layout_edit_permission, user_page_has_no_editor_markers.
 */
import { execFileSync } from 'node:child_process';
import { test, expect, issueToken, issueScopedToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';
import { SANDBOX_ROOT_ID, sandboxRouteParam } from '../../fixtures/seed-layout';
import { editorPath } from '../../fixtures/layout-editor';

/** 게시판 모듈이 팔레트에 올린 블록의 등록 이름. */
const COMPONENT = 'sirsoft-board.LatestPosts';

/** 그 팔레트 항목이 선언한 데이터소스 id. */
const SOURCE_ID = 'latest_posts';

/** 측정 대상 템플릿과 시드 레이아웃 이름 (`PlaywrightSeedLayout::LAYOUT_NAME`). */
const TEMPLATE = 'sirsoft-basic';
const LAYOUT = 'e2e_sandbox';

/** DB 조회 도구가 돌려주는 모양. */
type LayoutRow = {
  found: boolean;
  lock_version?: number;
  sha256?: string;
  data_source_ids?: string[];
  node_names?: string[];
};

/**
 * DB 에 영속된 레이아웃 상태를 읽는다 — 저장 단정의 유일한 근거다.
 *
 * @returns 레이아웃 행의 측정값 (없으면 `found: false`)
 */
function readLayoutRow(): LayoutRow {
  // spec 은 ESM 으로 돌아 `__dirname` 이 없다. Playwright 는 코어 루트의 config 로 뜨므로 cwd 가 코어 루트다.
  const coreRoot = process.env.G7_ROOT || process.cwd();
  const out = execFileSync('php', ['tests/Playwright/fixtures/layout-db-probe.php', TEMPLATE, LAYOUT], {
    cwd: coreRoot,
    encoding: 'utf-8',
  });

  return JSON.parse(out.trim().split('\n').pop() as string) as LayoutRow;
}

/**
 * 편집기를 열고 캔버스가 노드를 그릴 때까지 기다린다.
 *
 * @param page Playwright page
 * @param token 쓸 토큰 (기본값: 레이아웃 편집 권한)
 */
async function gotoEditor(page: Page, token?: string): Promise<void> {
  await authenticatePage(page, token ?? issueToken('core.templates.layouts.edit'));
  await page.goto(`/admin/layout-editor/${TEMPLATE}?route=${sandboxRouteParam()}`);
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

/**
 * 시드 컨테이너를 고르고 팔레트에서 최신글 블록을 n 번 떨궈 놓는다.
 *
 * @param page Playwright page
 * @param times 놓을 횟수
 */
async function insertBlocks(page: Page, times: number): Promise<void> {
  for (let i = 0; i < times; i++) {
    const container = await editorPath(page, '', SANDBOX_ROOT_ID);
    expect(await selectByPath(page, container), '시드 화면 컨테이너 선택').toBe(true);

    await page.getByTestId('g7le-toolbar-add-element').click();
    await page.waitForSelector(`[data-testid="g7le-palette-item-${COMPONENT}"]`, { timeout: 10_000 });
    await page.getByTestId(`g7le-palette-item-${COMPONENT}`).click();
    await page.waitForTimeout(600);
  }
}

/** 캔버스에 그려진 최신글 블록 수. */
async function blockCount(page: Page): Promise<number> {
  return page.locator('[data-testid="lp-root"]').count();
}

/**
 * 저장 버튼을 누르고 PUT 응답을 받는다.
 *
 * @param page Playwright page
 * @returns 응답 상태 코드
 */
async function save(page: Page): Promise<number> {
  const put = page.waitForResponse(
    (r) => new RegExp(`/api/admin/templates/${TEMPLATE}/layouts/`).test(r.url()) && r.request().method() === 'PUT',
    { timeout: 25_000 },
  );
  await page.getByTestId('g7le-toolbar-save').click();

  return (await put).status();
}

test.describe('@layout-editor 최신글 블록 — 편집기 실측 매트릭스', () => {
  test.setTimeout(180_000);
  // 같은 시드 레이아웃을 저장하며 쓰므로 순서를 고정한다 — 병렬이면 서로의 lock_version 을 흔든다.
  test.describe.configure({ mode: 'serial' });

  /**
   * A-T3 — 같은 블록 3연속 삽입으로 id 가 번호를 받고, Undo 한 번이 노드와 데이터소스를
   * **함께** 되돌리는지.
   *
   * @effects repeated_insert_assigns_next_free_id, undo_reverts_node_and_data_source_together
   */
  test('T3 세 번 놓으면 id 가 번호를 받고 Undo 한 번에 노드와 데이터소스가 함께 사라진다', async ({ page }) => {
    await gotoEditor(page);

    // 「삽입 전에 없어야 한다」로 적으면 같은 시드 화면을 쓰는 다른 spec 이 먼저 돌아
    // 데이터소스를 남기는 순간 이 축이 측정 불가가 된다. 재는 것은 「세 번 놓으면 서로 다른
    // id 가 셋 생기는가」이므로 앞 상태와 무관한 차집합·증분으로 잰다.
    const before = await dataSourceIds(page);
    const beforeBlocks = await blockCount(page);

    await insertBlocks(page, 3);

    expect(await blockCount(page), `블록이 ${beforeBlocks} → ${beforeBlocks + 3} 으로 늘어야 한다`).toBe(
      beforeBlocks + 3,
    );

    const afterInsert = await dataSourceIds(page);
    const mine = afterInsert
      .filter((id) => !before.includes(id))
      .filter((id) => id === SOURCE_ID || id.startsWith(`${SOURCE_ID}_`));

    expect(mine, `세 번 놓으면 최신글 데이터소스가 셋 생겨야 한다 — 측정값: ${afterInsert.join(', ')}`).toHaveLength(3);
    expect(new Set(mine).size, `세 데이터소스 id 가 서로 달라야 한다 — ${mine.join(', ')}`).toBe(3);

    // 노드마다 자기 id 를 가리켜야 한다 — 셋이 한 소스를 보면 운영자가 한쪽만 고칠 수 없다.
    const bound = await page.evaluate(() =>
      Array.from(document.querySelectorAll('[data-testid="lp-root"]'))
        .map((el) => el.closest('[data-editor-path]')?.getAttribute('data-editor-path') ?? '')
        .filter(Boolean),
    );
    expect(new Set(bound).size, `블록 ${bound.length}개가 서로 다른 노드여야 한다`).toBe(bound.length);

    // Undo 2회 — 삽입 3 → 블록 1 · 데이터소스 1 이 되어야 한다(묶음 한 번에 둘 다).
    await page.getByTestId('g7le-toolbar-undo').click();
    await page.waitForTimeout(500);
    await page.getByTestId('g7le-toolbar-undo').click();
    await page.waitForTimeout(800);

    expect(await blockCount(page), `Undo 2회 뒤 블록 수가 ${beforeBlocks + 1} 이어야 한다`).toBe(beforeBlocks + 1);

    const afterUndo = await dataSourceIds(page);
    const remaining = mine.filter((id) => afterUndo.includes(id));

    expect(
      remaining,
      `Undo 2회는 노드와 데이터소스를 함께 되돌려 새로 만든 셋 중 하나만 남겨야 한다 — 남은 것 ${remaining.join(', ') || '없음'}`,
    ).toHaveLength(1);
  });

  /**
   * A-T4·A-T6 — 저장이 DB 까지 닿는지. `lock_version` 이 오르고 노드와 데이터소스가
   * **DB `content`** 에 들어가며, 새로고침 뒤에도 그대로인지.
   *
   * @effects save_persists_node_and_data_source_to_db
   */
  test('T4·T6 저장하면 DB 에 노드와 데이터소스가 남고 새로고침 뒤에도 그대로다', async ({ page }) => {
    const seeded = readLayoutRow();
    expect(seeded.found, '시드 레이아웃이 DB 에 없다').toBe(true);
    const lockBefore = seeded.lock_version ?? -1;

    await gotoEditor(page);
    await insertBlocks(page, 1);

    expect(await save(page), '저장 응답').toBe(200);
    await page.waitForTimeout(1_000);

    const persisted = readLayoutRow();
    expect(persisted.lock_version, `lock_version 이 ${lockBefore} 에서 오르지 않았다`).toBeGreaterThan(lockBefore);
    expect(persisted.data_source_ids, 'DB content 의 데이터소스 목록').toContain(SOURCE_ID);
    expect(persisted.node_names, 'DB content 의 노드 목록').toContain(COMPONENT);

    // 새로고침 — 초안이 아니라 저장된 것이 다시 올라와야 한다.
    await page.reload();
    await page.waitForSelector('[data-testid="g7le-preview-frame"]', { timeout: 30_000 });
    await page.waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, {
      timeout: 20_000,
    });

    expect(await blockCount(page), '새로고침 뒤 캔버스의 블록 수').toBeGreaterThan(0);
    expect(await dataSourceIds(page), '새로고침 뒤 데이터소스 목록').toContain(SOURCE_ID);
  });

  /**
   * A-T5 — 저장 직후 사후 상태. 저장 버튼이 비활성으로 떨어지고(속성 + 흐림·커서),
   * history baseline 이 갱신돼 Undo 가 저장 전 상태로 덮어쓰지 않는지.
   *
   * @effects save_resets_dirty_and_history_baseline
   */
  test('T5 저장 직후 dirty 가 풀리고 되돌리기가 저장 전으로 덮어쓰지 않는다', async ({ page }) => {
    await gotoEditor(page);
    await insertBlocks(page, 1);

    const saveButton = page.getByTestId('g7le-toolbar-save');

    /**
     * 저장 단추의 상태를 읽는다.
     *
     * 이 편집기는 저장 단추를 `disabled` 로 만들지 않는다 — 「고칠 것이 있는가」를
     * `data-dirty` 와 흐림(opacity)으로 알린다(되돌리기 단추도 같은 방식). 계획 A-T5 의
     * 「비활성(속성)」은 이 편집기에 없는 어포던스이므로, 실재하는 두 축을 잰다.
     *
     * @returns dirty 표식과 흐림·커서
     */
    const readSaveState = async () =>
      saveButton.evaluate((el) => {
        const s = getComputedStyle(el);
        return {
          dirty: el.getAttribute('data-dirty'),
          opacity: Number(s.opacity),
          cursor: s.cursor,
        };
      });

    const activeStyle = await readSaveState();
    expect(activeStyle.dirty, '블록을 놓았는데 dirty 표식이 서지 않았다').toBe('true');

    expect(await save(page), '저장 응답').toBe(200);
    await page.waitForTimeout(1_500);

    const savedStyle = await readSaveState();

    // dirty 가 풀려야 「저장할 것이 남았다」가 사라진 것이다.
    expect(savedStyle.dirty, `저장 뒤에도 dirty 표식이 남았다 — 측정값 ${JSON.stringify(savedStyle)}`).toBe('false');
    // 흐림으로 활성 상태와 구분돼야 운영자가 눌러도 되는지 안다.
    expect(
      savedStyle.opacity,
      `저장 뒤 흐림이 활성과 같다 — 활성 ${JSON.stringify(activeStyle)} / 저장 후 ${JSON.stringify(savedStyle)}`,
    ).toBeLessThan(activeStyle.opacity);

    await page.screenshot({ path: 'test-results/951-A-T5-save-disabled.png' });

    const lockAfterSave = readLayoutRow().lock_version ?? -1;

    // 저장이 history baseline 을 재설정하므로 되돌릴 것이 남지 않는다 — 단추가 비활성이면
    // 「저장 뒤 Undo 가 저장 전 상태로 덮어쓴다」는 경로 자체가 없다(계획 A-T5 기대의 강한 형태).
    const undo = page.getByTestId('g7le-toolbar-undo');
    const undoDisabled = await undo.evaluate((el) => (el as HTMLButtonElement).disabled);
    expect(undoDisabled, '저장 뒤에도 되돌리기가 살아 있어 저장 전 상태로 덮어쓸 수 있다').toBe(true);

    // 눌러 봐도 DB 는 움직이지 않아야 한다(비활성이므로 강제 클릭으로 확인한다).
    await undo.click({ force: true }).catch(() => undefined);
    await page.waitForTimeout(1_000);

    expect(readLayoutRow().lock_version, 'Undo 가 DB 를 되돌렸다 — baseline 이 갱신되지 않았다').toBe(lockAfterSave);
  });

  /**
   * A-T7 — 다른 레이아웃으로 갔다 돌아올 때 초안이 섞이지 않는지(격리).
   *
   * @effects save_resets_dirty_and_history_baseline
   */
  test('T7 다른 레이아웃을 열면 시드의 블록이 섞이지 않는다', async ({ page }) => {
    await gotoEditor(page);
    await insertBlocks(page, 1);

    // 홈 레이아웃으로 이동 — 시드에 놓은 블록이 따라오면 격리가 깨진 것이다.
    await page.goto(`/admin/layout-editor/${TEMPLATE}?route=${encodeURIComponent('/')}`);
    await page.waitForSelector('[data-testid="g7le-preview-frame"]', { timeout: 30_000 });
    await page.waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, {
      timeout: 20_000,
    });

    const homeSources = await dataSourceIds(page);
    expect(homeSources, '홈 레이아웃에 시드의 최신글 데이터소스가 새어 들어갔다').not.toContain(SOURCE_ID);

    // 시드로 복귀 — 저장한 블록은 그대로 있어야 한다(앞 시험이 저장해 둔 상태).
    await gotoEditor(page);
    expect(await blockCount(page), '복귀 뒤 시드 화면의 블록 수').toBeGreaterThan(0);
  });

  /**
   * A-T8 — 라이트/다크 × 데스크톱·태블릿·모바일 6조합과 ko/en 에서 캔버스가 그려지는지.
   *
   * @effects canvas_renders_across_theme_device_locale
   */
  test('T8 여섯 조합과 두 언어에서 캔버스가 블록을 그린다', async ({ page }) => {
    await gotoEditor(page);

    const errors: string[] = [];
    page.on('console', (m) => {
      if (m.type() === 'error') errors.push(m.text());
    });

    const measured: string[] = [];

    for (const scheme of ['light', 'dark'] as const) {
      for (const device of ['desktop', 'tablet', 'mobile'] as const) {
        await page.getByTestId(`g7le-toolbar-scheme-${scheme}`).click();
        await page.getByTestId(`g7le-device-${device}`).click();
        await page.waitForTimeout(700);

        const blocks = await blockCount(page);
        const rows = await page.locator('[data-testid="lp-item"]').count();
        measured.push(`${scheme}/${device}: 블록 ${blocks} · 줄 ${rows}`);
        expect(blocks, `${scheme}/${device} 에서 블록이 그려지지 않았다`).toBeGreaterThan(0);
        expect(rows, `${scheme}/${device} 에서 표본 글이 한 줄도 없다`).toBeGreaterThan(0);
      }
    }

    // 언어를 바꾸면 미리보기를 다시 그린다(`SET_LOCALE`) — 다시 그려질 때까지 기다린 뒤 센다.
    // 데스크톱·라이트로 되돌려 둔다: 모바일 폭에서 다시 그리는 중과 섞이지 않게.
    await page.getByTestId('g7le-toolbar-scheme-light').click();
    await page.getByTestId('g7le-device-desktop').click();
    await page.waitForTimeout(700);

    for (const locale of ['ko', 'en'] as const) {
      const tab = page.getByTestId(`g7le-locale-${locale}`);
      // 탭이 없으면 로케일 축을 잴 수 없다 — continue 로 넘기면 ko/en 축이 조용히
      // 미측정으로 남고 아래 종결 단언은 테마×기기 6조합만으로 충족된다.
      expect((await tab.count()), `${locale} 로케일 탭이 편집기에 없다 — 로케일 축을 잴 수 없다`).toBe(1);
      await tab.click();

      await expect
        .poll(async () => blockCount(page), {
          message: `${locale} 로 바꾼 뒤 캔버스에 블록이 다시 그려지지 않았다`,
          timeout: 20_000,
          intervals: [500, 1_000, 2_000],
        })
        .toBeGreaterThan(0);

      const blocks = await blockCount(page);
      measured.push(`locale ${locale}: 블록 ${blocks}`);
    }

    // 테마 2 × 기기 3 = 6 조합 + 로케일 2 = 8 — GTE 6 으로 두면 로케일 축이 빠져도 green 이다.
    expect(measured.length, `측정값: ${measured.join(' / ')}`).toBe(8);
    expect(
      errors.filter((e) => /latest|lp-|recent/i.test(e)),
      '변종 전환에서 최신글 관련 콘솔 오류가 났다',
    ).toEqual([]);
  });

  /**
   * A-T9 — 레이아웃 편집 권한이 없는 관리자는 편집기에 들어갈 수 없다.
   *
   * @effects editor_entry_requires_layout_edit_permission
   */
  test('T9 레이아웃 편집 권한이 없으면 편집기 캔버스도 팔레트도 열리지 않는다', async ({ page }) => {
    // 권한 0건 관리자 — 편집기 진입 자체가 막혀야 한다.
    await authenticatePage(page, issueScopedToken());
    await page.goto(`/admin/layout-editor/${TEMPLATE}?route=${sandboxRouteParam()}`);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await page.waitForTimeout(3_000);

    const canvasNodes = await page.locator('[data-editor-path]').count();
    // 편집기 틀(도구줄)은 문서를 받지 못해도 그려진다 — 그때 「요소 추가」는 비활성이다.
    // 재는 것은 단추의 유무가 아니라 「팔레트를 열 수 있는가」다. 틀이 아직 안 그려진 순간(0개)과
    // 비활성으로 그려진 순간을 같은 결과로 읽어야 측정 시점에 흔들리지 않는다.
    const addButtons = page.getByTestId('g7le-toolbar-add-element');
    const usable = await addButtons.evaluateAll((els) => els.filter((el) => !(el as HTMLButtonElement).disabled).length);

    expect(canvasNodes, `권한 없는 계정에 캔버스 노드 ${canvasNodes}개가 그려졌다`).toBe(0);
    expect(usable, '권한 없는 계정이 누를 수 있는 팔레트 단추가 있다').toBe(0);
    expect(await page.getByTestId('g7le-palette').count(), '권한 없는 계정에 팔레트가 열려 있다').toBe(0);
  });

  /**
   * A-T10 — 에지. 상속 id 와 겹칠 때 번호를 받고, 사용자 페이지에 편집 마커가 새지 않는지.
   *
   * @effects user_page_has_no_editor_markers, repeated_insert_assigns_next_free_id
   */
  test('T10 사용자 페이지에 편집 마커가 0개이고 이미 쓰는 id 는 번호를 받는다', async ({ page, browser }) => {
    await gotoEditor(page);

    // 앞 시험들이 저장해 둔 상태에 한 번 더 놓는다 — 이미 쓰는 id 라 번호가 붙어야 한다.
    const before = await dataSourceIds(page);
    expect(before, '이 시험은 앞 시험이 저장해 둔 latest_posts 를 전제한다').toContain(SOURCE_ID);

    await insertBlocks(page, 1);

    const after = await dataSourceIds(page);
    const numbered = after.filter((id) => new RegExp(`^${SOURCE_ID}_\\d+$`).test(id));
    expect(numbered.length, `이미 쓰는 id 에 번호가 붙지 않았다 — 측정값: ${after.join(', ')}`).toBeGreaterThan(0);

    expect(await save(page), '저장 응답').toBe(200);
    await page.waitForTimeout(1_000);

    // 방문자 화면에 편집 전용 마커가 새면 DOM 이 운영 화면과 달라진다.
    const guest = await browser.newContext();
    const guestPage = await guest.newPage();
    await guestPage.goto('/e2e-sandbox');
    await guestPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await guestPage.waitForTimeout(2_000);

    const markers = await guestPage.evaluate(() => ({
      path: document.querySelectorAll('[data-editor-path]').length,
      item: document.querySelectorAll('[data-editor-item-path]').length,
    }));

    expect(markers.path, `사용자 페이지에 data-editor-path 가 ${markers.path}개 새어 나왔다`).toBe(0);
    expect(markers.item, `사용자 페이지에 data-editor-item-path 가 ${markers.item}개 새어 나왔다`).toBe(0);

    await guest.close();
  });
});
