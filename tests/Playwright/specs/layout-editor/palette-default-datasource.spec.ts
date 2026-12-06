/**
 * Layout Editor — 팔레트 항목의 기본 데이터소스 자동 생성 + 속성 패널의 데이터소스 진입.
 *
 * 데이터를 받아야 비어 있지 않은 블록(최신글·인기검색어)을 팔레트에서 놓으면, 노드만 생기고
 * 데이터소스는 없었다. 운영자는 캔버스의 빈 상자를 보고 페이지 설정으로 가서 데이터소스를 손으로
 * 만들고 바인딩 식까지 적어야 했다 — 그 식을 알아야 쓸 수 있는 블록은 「레이아웃 편집기로 화면을
 * 만든다」는 전제를 깬다.
 *
 * 단위 시험(`paletteDefaultDataSources.test.ts`·`EditorCanvasOverlay.defaultDataSource.test.tsx`·
 * `DataSourceJumpLink.test.tsx`)이 id 할당·재바인딩·Undo·비활성 판정을 잠근다. 본 E2E 는 그 사이의
 * **배선**을 브라우저로 확인한다 — 팔레트 클릭 한 번이 노드와 데이터소스를 함께 만들고 캔버스에
 * 표본이 뜨는지, 속성 패널의 「설정 열기」가 페이지 설정의 데이터소스 탭을 그 항목이 펼쳐진 채로
 * 여는지. 배선이 끊기면 단위 시험은 전부 초록이면서 화면에는 아무 일도 일어나지 않는다.
 *
 * 문서 상태는 브라우저 전역에서 읽지 않는다 — 편집기는 격리 store 를 쓰고 전역에 문서를 노출하지
 * 않는다. 그래서 **운영자가 보는 자리**(페이지 설정의 데이터소스 목록)에서 확인한다.
 *
 * **저장(PUT)하지 않는다.** 편집기는 저장 전 변경을 영속하지 않는다. 대상은 E2E 시드 화면
 * (`e2e_sandbox`)이다 — 컨테이너 id 가 고정이라 후보를 순회하지 않아도 되고, 데이터소스가 비어 있어
 * 「놓으면 생긴다」를 잴 수 있다(제품 홈 화면은 이미 `popular_searches` 를 들고 있다).
 *
 * 축 요약(마커 아님 — 평문): palette_default_data_source, data_source_jump.
 * 효과 요약(마커 아님 — 평문): insert_creates_declared_data_source, insert_rebinds_node_props_to_assigned_id,
 *   insert_allocates_next_free_id, jump_opens_own_source, open_data_source_closes_property_modal_first.
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';
import { SANDBOX_ROOT_ID, sandboxRouteParam } from '../../fixtures/seed-layout';
import { editorPath } from '../../fixtures/layout-editor';

/** 팔레트에 등재된 인기검색어 블록의 이름 — 기본 데이터소스를 선언한 템플릿 컴포넌트다. */
const COMPONENT = 'PopularSearches';

/** 그 선언이 만드는 데이터소스 id (두 번째 삽입은 `_2`). */
const SOURCE_ID = 'popular_searches';

/**
 * 이 화면에서 블록을 처음 놓을 때 붙는 id.
 *
 * 사용자 화면은 부모 레이아웃이 `popular_searches` 를 이미 선언한다(머리글 검색창의 인기검색어 탭이 쓴다).
 * 놓은 블록은 그 소스를 덮어쓰지 않고 다음 빈 번호를 받으므로 첫 삽입이 `_2`, 둘째가 `_3` 이다.
 */
const FIRST_ID = `${SOURCE_ID}_2`;
const SECOND_ID = `${SOURCE_ID}_3`;

/**
 * 편집기를 열고 캔버스가 노드를 그릴 때까지 기다린다.
 *
 * @param page Playwright page
 * @param route 편집할 라우트 (URL 인코딩, 기본값은 E2E 시드 화면)
 */
async function gotoEditor(page: Page, route = sandboxRouteParam()): Promise<void> {
  const token = issueToken('core.templates.layouts.edit');
  await authenticatePage(page, token);
  await page.goto(`/admin/layout-editor/sirsoft-basic?route=${route}`);
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
  await page.waitForSelector('[data-testid="g7le-preview-frame"]', { timeout: 30_000 });
  await page.waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, {
    timeout: 20_000,
  });
}

/**
 * 노드를 클릭해 선택한다 — 선택되면 오버레이의 ⓘ 버튼이 뜬다.
 *
 * @param page Playwright page
 * @param path 선택할 노드의 editor path
 * @param timeout 오버레이 대기 시간(ms)
 * @returns 선택에 성공하면 true
 */
async function selectByPath(page: Page, path: string, timeout = 5_000): Promise<boolean> {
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
    .waitForSelector('[data-testid="g7le-overlay-info-button"]', { timeout })
    .then(() => true)
    .catch(() => false);
}

/**
 * 시드 화면의 전용 컨테이너를 선택한다.
 *
 * 제품 화면에서는 어느 Div 가 선택 가능한지 정해져 있지 않아 후보를 순회해야 하고, 홈 화면은 이미
 * `popular_searches` 데이터소스를 들고 있어 「생성」을 잴 수 없다. 시드 화면은 컨테이너 id 가
 * 고정이고 데이터소스가 비어 있다.
 *
 * @param page Playwright page
 * @returns 선택된 컨테이너의 editor path
 */
async function selectContainer(page: Page): Promise<string> {
  const root = await editorPath(page, '', SANDBOX_ROOT_ID);
  expect(await selectByPath(page, root), '시드 화면의 전용 컨테이너 선택').toBe(true);

  return root;
}

/**
 * 팔레트를 열어 컴포넌트를 집어넣는다.
 *
 * @param page Playwright page
 * @param name 팔레트 항목 이름
 */
async function insertFromPalette(page: Page, name: string): Promise<void> {
  await page.getByTestId('g7le-toolbar-add-element').click();
  await page.waitForSelector(`[data-testid="g7le-palette-item-${name}"]`, { timeout: 10_000 });
  await page.getByTestId(`g7le-palette-item-${name}`).click();
  await page.waitForTimeout(500);
}

/**
 * 컨테이너의 마지막 자식 path 를 돌려준다 — 방금 삽입한 노드다.
 *
 * @param page Playwright page
 * @param container 컨테이너의 editor path
 * @returns 마지막 자식의 editor path
 */
async function lastChildPath(page: Page, container: string): Promise<string> {
  const path = await page.evaluate((c) => {
    const re = new RegExp('^' + c.replace(/\./g, '\\.') + '\\.children\\.\\d+$');
    const idxs = Array.from(document.querySelectorAll('[data-editor-path]'))
      .map((e) => e.getAttribute('data-editor-path') ?? '')
      .filter((p) => re.test(p))
      .map((p) => parseInt(p.split('.').pop() as string, 10));
    return idxs.length > 0 ? c + '.children.' + Math.max(...idxs) : null;
  }, container);
  expect(path, '삽입된 노드의 path').toBeTruthy();

  return path!;
}

/**
 * 페이지 설정을 열어 데이터소스 탭의 id 목록을 읽는다 — 운영자가 보는 자리 그대로다.
 *
 * @param page Playwright page
 * @returns 데이터소스 id 목록
 */
async function openDataSourceList(page: Page): Promise<string[]> {
  await page.getByTestId('g7le-toolbar-page-settings').click();
  await page.waitForSelector('[data-testid="g7le-page-settings"]', { timeout: 10_000 });
  await page.getByTestId('g7le-page-settings-tab-data').click();
  await page.waitForSelector('[data-testid="g7le-data-sources-panel"]', { timeout: 10_000 });

  return page.evaluate(() =>
    Array.from(document.querySelectorAll('[data-testid="g7le-data-sources-item"]'))
      .map((e) => e.getAttribute('data-ds-id') ?? '')
      .filter(Boolean),
  );
}

test.describe('@layout-editor 팔레트 기본 데이터소스 + 데이터소스 진입', () => {
  // 편집기 진입(라우트 트리 + 매니페스트 + editor-spec fetch) 뒤에 팔레트 삽입과 두 창 전환까지
  // 이어지므로 기본 30s 로는 모자라다(`array-editor.spec.ts` 선례).
  test.setTimeout(90_000);

  /** @effects insert_creates_declared_data_source, insert_rebinds_node_props_to_assigned_id */
  test('선언을 가진 블록을 놓으면 데이터소스가 함께 생기고 캔버스에 표본이 뜬다', async ({ page }) => {
    await gotoEditor(page);

    const before = await openDataSourceList(page);
    expect(before, `삽입 전에 이미 ${SOURCE_ID} 가 있으면 이 시험은 생성을 재지 못한다`).not.toContain(SOURCE_ID);
    await page.getByTestId('g7le-page-settings-close').click();
    await page.waitForSelector('[data-testid="g7le-page-settings"]', { state: 'detached', timeout: 10_000 });

    const container = await selectContainer(page);
    await insertFromPalette(page, COMPONENT);

    // 1) 노드가 캔버스에 있고, 표본 데이터로 목록이 그려졌다 — 편집 모드는 실제 API 대신
    //    editor-spec 의 sampleData 를 먹이므로 공개 설정이 꺼진 사이트에서도 미리 보인다.
    await lastChildPath(page, container);
    await expect(
      page.locator('[data-testid="ps-root"]').first(),
      '놓은 블록이 캔버스에 그려져야 한다',
    ).toBeVisible({ timeout: 10_000 });
    await expect(
      page.locator('[data-testid="ps-item"]').first(),
      '표본 데이터로 목록이 채워져야 한다 — 바인딩이 새 데이터소스를 가리키지 않으면 빈 상자다',
    ).toBeVisible({ timeout: 10_000 });

    // 2) 데이터소스가 생겼다 — 선언만 있고 만들지 않으면 운영자가 손으로 만들어야 한다.
    const after = await openDataSourceList(page);
    expect(after, '선언한 데이터소스가 페이지 설정 목록에 보여야 한다').toContain(FIRST_ID);
  });

  /** @effects insert_allocates_next_free_id */
  test('같은 블록을 한 번 더 놓으면 덮어쓰지 않고 다음 빈 id 가 붙는다', async ({ page }) => {
    await gotoEditor(page);

    const container = await selectContainer(page);
    await insertFromPalette(page, COMPONENT);
    await selectByPath(page, container);
    await insertFromPalette(page, COMPONENT);

    const ids = await openDataSourceList(page);
    expect(ids, '첫 삽입의 id').toContain(FIRST_ID);
    expect(ids, '둘째 삽입은 덮어쓰지 않고 다음 번호를 쓴다 — 둘이 같은 소스를 보면 한쪽을 고칠 수 없다').toContain(
      SECOND_ID,
    );
  });

  /** @effects jump_opens_own_source, open_data_source_closes_property_modal_first */
  test('속성 패널의 「설정 열기」가 속성 창을 닫고 그 데이터소스를 펼친 채 페이지 설정을 연다', async ({ page }) => {
    await gotoEditor(page);

    const container = await selectContainer(page);
    await insertFromPalette(page, COMPONENT);
    const inserted = await lastChildPath(page, container);

    expect(await selectByPath(page, inserted)).toBe(true);
    await page.getByTestId('g7le-overlay-info-button').click();
    await page.waitForSelector('[data-testid="g7le-context-menu-edit-props"]', { timeout: 5_000 });
    await page.getByTestId('g7le-context-menu-edit-props').click();
    // 「데이터 연결」 영역은 속성 탭 최상단에 있다.
    await page.waitForSelector('[data-testid="g7le-property-tab-props"]', { timeout: 10_000 });
    await page.getByTestId('g7le-property-tab-props').click();

    await expect(page.getByTestId('g7le-ds-jump'), '데이터 연결 영역').toBeVisible({ timeout: 10_000 });
    const open = page.getByTestId(`g7le-ds-jump-open-${FIRST_ID}`);
    await expect(open, '바인딩된 데이터소스로 가는 버튼').toBeVisible({ timeout: 10_000 });
    await open.click();

    // 속성 창이 먼저 닫혀야 한다 — 두 창이 겹치면 뒤 창의 입력이 앞 창에 가려 닫을 수도 없다.
    await expect(page.getByTestId('g7le-property-modal'), '속성 창이 닫혀야 한다').toHaveCount(0, {
      timeout: 10_000,
    });

    // 페이지 설정이 데이터소스 탭으로 열리고 그 항목이 펼쳐져 있다.
    await expect(page.getByTestId('g7le-page-settings')).toBeVisible({ timeout: 10_000 });
    await expect(page.getByTestId('g7le-page-settings-tab-data')).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByTestId('g7le-data-sources-form'), '그 데이터소스의 편집 폼').toBeVisible({
      timeout: 10_000,
    });
    await expect(page.getByTestId('g7le-data-sources-field-id')).toHaveValue(FIRST_ID);
  });
});
