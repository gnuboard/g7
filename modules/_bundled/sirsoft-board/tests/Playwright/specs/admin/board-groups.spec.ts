/**
 * 게시판 그룹 — 관리자가 만들고 제한을 켜면 명단 밖 회원에게 그룹 게시판이 막힌다.
 *
 * 흐름: 관리자 화면에서 그룹을 만든다 → 그룹 수정 화면의 「소속 게시판」 카드로 하나를 넣는다 → 시험 게시판 둘을 그룹에 넣는다 → 그룹 수정 화면에서 접근 제한을 켜고 저장한다
 *       → 게시판 목록 보기·읽기 권한만 가진(명단 밖) 회원 컨텍스트에서 `/boards`·`/board/{slug}`·`/boards/group/{slug}` 가 막힌다.
 * 제한을 켜기 전에는 같은 회원에게 열려 있는지 먼저 잰다 — 거부만 재면 경로가 통째로 닫혀도 초록이 된다.
 *
 * 공유 개발 DB 에서 돌릴 때는 `G7_PLAYWRIGHT_GC_HOURS=0` 으로 다른 작업자의 시험 계정 정리를 끈다.
 * 이 spec 이 만든 그룹·게시판은 끝에서 지운다(그룹은 「해제」로 지워 게시판만 남긴 뒤 게시판을 지운다).
 */
import { test, expect, authenticatePage, issueToken, issueScopedToken } from '../../fixtures/board-auth';
import type { APIRequestContext, Page } from '@playwright/test';

const API = '/api/modules/sirsoft-board';
const stamp = Date.now().toString(36);
const GROUP_SLUG = `e2e-grp-${stamp}`;
const BOARD_SLUGS = [`e2e-grp-a-${stamp}`, `e2e-grp-b-${stamp}`];

/**
 * 토큰을 실은 API 호출.
 *
 * @param request Playwright 요청 컨텍스트
 * @param token Sanctum 토큰
 * @param method HTTP 메서드
 * @param path API 경로
 * @param data 본문
 * @returns 상태와 JSON 본문
 */
async function api(request: APIRequestContext, token: string, method: string, path: string, data?: unknown) {
  const response = await request.fetch(path, {
    method,
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
    data,
  });
  let json: any = null;
  try {
    json = await response.json();
  } catch {
    json = null;
  }
  return { status: response.status(), json };
}

/**
 * 화면이 다 그려질 때까지 기다린다.
 *
 * @param page 페이지
 * @returns 없음
 */
async function settle(page: Page) {
  await page.waitForLoadState('networkidle', { timeout: 30_000 });
}

test.describe.serial('게시판 그룹 — 접근 제한 흐름', () => {
  let adminToken = '';
  let groupId = 0;
  const boardIds: number[] = [];

  test.beforeAll(async ({ request }) => {
    adminToken = issueToken(
      'sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.update', 'sirsoft-board.boards.delete',
      'sirsoft-board.board_groups.read', 'sirsoft-board.board_groups.create', 'sirsoft-board.board_groups.update', 'sirsoft-board.board_groups.delete',
    );
    // 게시판 폼과 같은 기본값으로 만든다 — 생성 API 는 폼이 보내는 칸(관리자 지정 등)을 모두 요구한다
    const defaults = (await api(request, adminToken, 'GET', `${API}/admin/boards/form-data`)).json.data;
    const me = (await api(request, adminToken, 'GET', '/api/auth/user')).json.data;
    for (const slug of BOARD_SLUGS) {
      const created = await api(request, adminToken, 'POST', `${API}/admin/boards`, {
        ...defaults,
        id: undefined,
        slug,
        name: { ko: `E2E 그룹 게시판 ${slug}`, en: `E2E group board ${slug}` },
        type: defaults.type ?? 'basic',
        board_manager_ids: [me.uuid],
        board_group_id: null,
      });
      expect(created.status, `게시판 ${slug} 생성`).toBe(201);
      boardIds.push(created.json.data.id);
    }
  });

  test.afterAll(async ({ request }) => {
    if (groupId) await api(request, adminToken, 'DELETE', `${API}/admin/board-groups/${groupId}`, { boards_action: 'release' });
    for (const id of boardIds) await api(request, adminToken, 'DELETE', `${API}/admin/boards/${id}`);
  });

  // @scenario surface=group_crud
  // @effects group_create_makes_admin_role
  test('관리자가 그룹 화면에서 그룹을 만든다', async ({ page }) => {
    await authenticatePage(page, adminToken);
    await page.goto('/admin/boards/groups/create');
    await settle(page);

    await page.locator('[data-testid="board-group-slug-input"]').fill(GROUP_SLUG);
    // 다국어 입력은 로케일별 칸을 `name[ko]` 로 그린다
    await page.locator('input[name="name[ko]"]').fill(`E2E 그룹 ${stamp}`);
    await page.locator('[data-testid="board-group-save"]').click();

    await page.waitForURL(/\/admin\/boards\/groups\/\d+\/edit/, { timeout: 30_000 });
    groupId = Number(page.url().match(/groups\/(\d+)\/edit/)![1]);
    expect(groupId).toBeGreaterThan(0);
  });

  // @scenario surface=group_boards_card
  // @effects group_boards_card_add_move_release
  test('그룹 수정 화면의 「소속 게시판」 카드로 게시판을 넣고 저장하면 재진입해도 선택 상태다', async ({ page, request }) => {
    await authenticatePage(page, adminToken);
    await page.goto(`/admin/boards/groups/${groupId}/edit`);
    await settle(page);

    // 선택 칸(TagInput)은 data-testid 를 DOM 으로 넘기지 않는다 — 카드 testid 안의 combobox 로 찾는다
    const card = page.locator('[data-testid="board-group-boards-card"]');
    await card.getByRole('combobox').first().fill(BOARD_SLUGS[0]);
    await page.keyboard.press('Enter');
    const saved = page.waitForResponse((r) => r.request().method() === 'PUT' && r.url().endsWith(`/admin/board-groups/${groupId}`), { timeout: 30_000 });
    await page.locator('[data-testid="board-group-save"]').click();
    const response = await saved;
    expect(response.status()).toBe(200);
    expect(response.request().postDataJSON().board_ids).toEqual([boardIds[0]]);

    const board = await api(request, adminToken, 'GET', `${API}/admin/boards/${boardIds[0]}`);
    expect(board.json.data.board_group_id).toBe(groupId);

    await page.reload();
    await settle(page);
    await expect(card).toContainText(`E2E 그룹 게시판 ${BOARD_SLUGS[0]}`);
  });

  // @scenario subject=outsider, access=allowed
  // @effects multi_board_paths_hide_restricted
  test('제한을 켜기 전에는 게시판 권한을 가진 회원에게 그룹 게시판이 열려 있다', async ({ request, browser }) => {
    for (const id of boardIds) {
      const moved = await api(request, adminToken, 'PUT', `${API}/admin/boards/${id}`, { board_group_id: groupId });
      expect(moved.status, '게시판을 그룹에 넣는다').toBe(200);
    }

    const outsider = issueScopedToken(...BOARD_SLUGS.flatMap((s) => [`sirsoft-board.${s}.posts.list`, `sirsoft-board.${s}.posts.read`]));
    const res = await api(request, outsider, 'GET', `${API}/boards/${BOARD_SLUGS[0]}/posts`);
    expect(res.status).toBe(200);

    const context = await browser.newContext();
    const page = await context.newPage();
    await authenticatePage(page, outsider);
    await page.goto(`/boards/group/${GROUP_SLUG}`);
    await settle(page);
    await expect(page.getByText(`E2E 그룹 ${stamp}`).first()).toBeVisible({ timeout: 15_000 });
    await context.close();
  });

  // @scenario subject=outsider, access=denied
  // @effects multi_board_paths_hide_restricted, single_board_paths_gated
  test('제한을 켜면 명단 밖 회원에게 게시판 모음·게시판·그룹 메인이 막힌다', async ({ page, request, browser }) => {
    await authenticatePage(page, adminToken);
    await page.goto(`/admin/boards/groups/${groupId}/edit`);
    await settle(page);
    // 스위치는 접근 가능한 이름(「접근 제한 사용」)으로 찾는다 — 토글 컴포넌트는 data-testid 를 넘기지 않는다
    await page.getByRole('switch', { name: /접근 제한|access restriction/i }).click();
    await expect(page.locator('[data-testid="board-group-access-empty-warning"]')).toBeVisible();
    const saved = page.waitForResponse((r) => r.request().method() === 'PUT' && r.url().includes(`/admin/board-groups/${groupId}`), { timeout: 30_000 });
    await page.locator('[data-testid="board-group-save"]').click();
    expect((await saved).status()).toBe(200);

    const group = await api(request, adminToken, 'GET', `${API}/admin/board-groups/${groupId}`);
    expect(group.json.data.use_access_restriction).toBe(true);

    const outsider = issueScopedToken(...BOARD_SLUGS.flatMap((s) => [`sirsoft-board.${s}.posts.list`, `sirsoft-board.${s}.posts.read`]));
    expect((await api(request, outsider, 'GET', `${API}/boards/${BOARD_SLUGS[0]}/posts`)).status).toBe(403);
    expect((await api(request, outsider, 'GET', `${API}/boards/groups/${GROUP_SLUG}`)).status).toBe(403);
    const list = await api(request, outsider, 'GET', `${API}/boards`);
    expect(JSON.stringify(list.json)).not.toContain(BOARD_SLUGS[0]);

    const context = await browser.newContext();
    const outsiderPage = await context.newPage();
    await authenticatePage(outsiderPage, outsider);
    await outsiderPage.goto('/boards');
    await settle(outsiderPage);
    await expect(outsiderPage.locator(`a[href$="/board/${BOARD_SLUGS[0]}"]`)).toHaveCount(0);
    await outsiderPage.goto(`/board/${BOARD_SLUGS[0]}`);
    await settle(outsiderPage);
    await expect(outsiderPage.getByText(`E2E 그룹 게시판 ${BOARD_SLUGS[0]}`)).toHaveCount(0);
    await context.close();
  });
});
