/**
 * 게시물 이동 — 관리자가 글 둘을 다른 게시판으로 옮기고, 방문자가 옛 주소로 들어간다.
 *
 * 흐름:
 *   ① 관리자 글 목록에서 두 건을 골라 「이동」 → 대상 게시판을 고르면 사전 점검이 돌고 실행 버튼이 열린다.
 *   ② 실행하면 원 목록에서 사라지고 대상 목록에 보인다.
 *   ③ 옛 주소로 들어가면 새 주소의 글 보기가 열리고, 뒤로 가기가 옛 주소에 갇히지 않는다.
 *
 * 브라우저로 재는 이유: 사전 점검은 「대상을 고른 직후의 전역 값」으로 부르는데, 액션 종류를 잘못 고르면 앞선 값으로 판정해
 * 요청이 아예 나가지 않는다(레이아웃 모양만 보는 시험은 초록). 옛 주소 넘김은 이력 교체 방식이 뒤로 가기에서만 드러난다.
 *
 * 준비와 원복: 관리 API 로 `e2e-mv-<꼬리표>` 게시판 셋을 만들고 afterAll 이 지운다(글과 이동 기록도 함께 지워진다).
 */
import { test, expect, type APIRequestContext, type Page } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const API = '/api/modules/sirsoft-board';
const tag = uniqueTag();
const source = `e2e-mv-${tag}-a`;
const target = `e2e-mv-${tag}-b`;
const targetName = `이동 대상 ${tag}`;
const other = `e2e-mv-${tag}-c`;
const otherName = `다른 대상 ${tag}`;

test.describe.configure({ mode: 'serial', timeout: 240_000 });

let api: APIRequestContext;
let token = '';
const boards: string[] = [];
const postIds: number[] = [];

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(240_000);
  api = await openApiContext(playwright, testInfo);
  token = issueToken('sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.update', 'sirsoft-board.boards.delete');
  const me = await (await api.get('/api/admin/auth/user', { headers: bearer(token) })).json();
  const everyone = { roles: ['admin', 'user', 'guest'] };
  for (const [slug, name] of [[source, `이동 원본 ${tag}`], [target, targetName], [other, otherName]]) {
    const created = await api.post(`${API}/admin/boards`, {
      headers: { ...bearer(token), 'Content-Type': 'application/json' },
      data: { slug, name: { ko: name, en: name }, type: 'basic', show_view_count: true, use_report: false, board_manager_ids: [me?.data?.uuid], permissions: { posts_read: everyone } },
    });
    expect(created.status(), (await created.text()).slice(0, 400)).toBeLessThan(300);
    boards.push(slug);
  }
  for (const title of ['옮길 글 하나', '옮길 글 둘', '남을 글']) {
    const post = await api.post(`${API}/admin/board/${source}/posts`, {
      headers: { ...bearer(token), 'Content-Type': 'application/json' },
      data: { title, content: `${title}의 본문입니다.`, content_mode: 'text' },
    });
    expect(post.status(), (await post.text()).slice(0, 400)).toBeLessThan(300);
    postIds.push(Number((await post.json())?.data?.id));
  }
});

test.afterAll(async () => {
  for (const slug of boards) {
    const res = await api.delete(`${API}/admin/boards/${slug}`, { headers: bearer(token) });
    expect(res.status(), `시험 게시판 삭제 ${slug}`).toBeLessThan(300);
  }
  await api?.dispose();
});

/** 관리자 글 목록을 열고 첫 행이 그려질 때까지 기다린다 */
async function openList(page: Page, slug: string): Promise<void> {
  await authenticatePage(page, token);
  await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
  await page.goto(`/admin/board/${slug}`);
  await expect(page.locator('table tbody tr').first()).toBeVisible({ timeout: 60_000 });
}

/**
 * @scenario case=browser_move
 * @effects admin_relocate_moves_posts_between_lists
 */
test('글 둘을 골라 옮기면 원 목록에서 사라지고 대상 목록에 보인다', async ({ page }) => {
  await openList(page, source);
  const move = page.getByTestId('admin-post-bulk-move');
  await expect(move).toBeDisabled();

  for (const title of ['옮길 글 하나', '옮길 글 둘']) {
    await page.locator('table tbody tr', { hasText: title }).locator('input[type="checkbox"]').click();
  }
  await expect(move).toBeEnabled();
  await move.click();

  const confirm = page.getByTestId('admin-relocate-confirm');
  await expect(confirm).toBeDisabled();
  const preflight = page.waitForResponse((r) => r.url().endsWith('/posts/relocate-preflight'), { timeout: 60_000 });
  await page.getByTestId('admin-relocate-move-target').getByRole('button').click({ timeout: 60_000 });
  await page.getByRole('option', { name: targetName, exact: true }).click();
  expect((await preflight).status()).toBe(200);
  await expect(page.getByTestId('admin-relocate-summary')).toContainText('2');

  const moved = page.waitForResponse((r) => r.url().endsWith('/posts/relocate'), { timeout: 120_000 });
  await confirm.click();
  expect((await (await moved).json())?.data?.targets?.[0]?.affected_count).toBe(2);
  await expect(page.locator('table tbody tr', { hasText: '옮길 글' })).toHaveCount(0, { timeout: 60_000 });
  await expect(page.locator('table tbody tr', { hasText: '남을 글' })).toHaveCount(1);
  await expect(move).toBeDisabled();

  await page.goto(`/admin/board/${target}`);
  await expect(page.locator('table tbody tr', { hasText: '옮길 글' })).toHaveCount(2, { timeout: 60_000 });
});

/**
 * @scenario case=browser_late_preflight
 * @effects admin_relocate_ignores_late_preflight
 */
test('대상을 빠르게 바꾸면 앞선 점검의 늦은 응답이 지금 고른 대상의 결과를 덮지 않는다', async ({ page }) => {
  await openList(page, source);
  await page.locator('table tbody tr', { hasText: '남을 글' }).locator('input[type="checkbox"]').click();
  await page.getByTestId('admin-post-bulk-move').click();

  let release: () => void = () => undefined;
  const held = new Promise<void>((resolve) => { release = resolve; });
  let calls = 0;
  await page.route('**/posts/relocate-preflight', async (route) => {
    calls += 1;
    if (calls === 1) await held;
    await route.continue();
  });

  const choose = async (name: string) => {
    await page.getByTestId('admin-relocate-move-target').getByRole('button').click({ timeout: 60_000 });
    await page.getByRole('option', { name, exact: true }).click();
  };
  const confirm = page.getByTestId('admin-relocate-confirm');
  await choose(otherName);
  await expect(confirm).toBeDisabled();
  await choose(targetName);
  await expect(confirm).toBeEnabled({ timeout: 60_000 });

  const late = page.waitForResponse((r) => r.url().endsWith('/posts/relocate-preflight'), { timeout: 60_000 }).catch(() => null);
  release();
  await late;
  await page.waitForTimeout(500);
  await expect(confirm).toBeEnabled();
  await expect(page.getByTestId('admin-relocate-target')).toHaveCount(1);
  expect(calls).toBe(2);
});

/**
 * @scenario case=browser_old_address
 * @effects old_address_opens_new_screen
 */
test('옛 주소로 들어가면 새 주소의 글이 열리고 뒤로 가기가 갇히지 않는다', async ({ page }) => {
  await page.goto(`/board/${target}`);
  await expect(page.getByText('옮길 글 하나').first()).toBeVisible({ timeout: 60_000 });

  await page.goto(`/board/${source}/${postIds[0]}`);
  await page.waitForURL(`**/board/${target}/${postIds[0]}`, { timeout: 60_000 });
  await expect(page.getByText('옮길 글 하나의 본문입니다.')).toBeVisible({ timeout: 60_000 });

  await page.goBack();
  await expect(page).toHaveURL(new RegExp(`/board/${target}$`));
});
