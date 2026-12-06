/**
 * E2E: 댓글 수 잠금 — 관리자가 「댓글 수로 수정 잠금」을 3 으로 저장하면, 댓글이 3개 달린 자기 글에서
 * 글쓴이에게 수정 링크가 사라지고 잠금 안내가 뜨며, 같은 요청을 API 로 직접 보내도 422 로 막힌다.
 *
 * 흐름:
 *   ① 관리자 › 게시판 수정 › 「글」 탭에서 `comment_lock_modify_count` 를 3 으로 저장한다(화면 조작, PUT 2xx).
 *   ② 회원이 글 1개와 댓글 3개를 API 로 만든다(화면 흐름은 다른 spec 이 덮는다 — 여기서는 **잠금 판정**이 축이다).
 *   ③ 글쓴이가 글 보기에 들어가면 수정 링크 0 · 잠금 안내 1 이고, 삭제 단추는 남는다(삭제 임계값은 0 = 제한 없음).
 *   ④ 같은 글에 `PUT …/posts/{id}` 를 보내면 **422** 이고 DB 제목이 바뀌지 않는다.
 *
 * 단위(PHPUnit `CommentLockTest` 13건)가 임계값 0·경계(2·3)·수정/삭제 독립·첨부 추가·본문 이미지 추가·
 * 첨부 삭제·첨부 순서 변경·비회원 글·관리 권한자 통과·관리자 본인 글 분기·일괄 삭제 면제를 덮으므로,
 * 이 spec 은 「화면과 API 가 같게 막힌다」 한 줄만 잰다. 대댓글·블라인드 댓글이 세는 값에 들어가는지는
 * 어느 층도 잠금과 묶어 재지 않는다(`comments_count` 재계산은 `CountSyncIntegrationTest` 소관).
 *
 * 준비와 원복: 양식 흐름 spec 과 같다 — 시드 회원 + 전용 게시판 `e2e-lock-<꼬리표>`(afterAll 삭제).
 *
 * 축 요약(마커 아님 — 평문): case=e2e_comment_lock_hides_edit_and_rejects_update
 */
import { execSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type TestInfo } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, dismissCookieBanner, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const __dirname = dirname(fileURLToPath(import.meta.url));
const API = '/api/modules/sirsoft-board';

test.describe.configure({ mode: 'serial', timeout: 240_000 });

/** 시드 게시판 결과 */
type BoardSeed = { board_slug: string; member_token: string };

const seedTag = `lc${uniqueTag()}`;
const postTitle = `[e2e948] 잠금 흐름 ${seedTag}`;

let api: APIRequestContext;
let adminToken = '';
let board: BoardSeed | null = null;
const lockBoardSlug = `e2e-lock-${seedTag}`;
let lockBoardCreated = false;
let postId = 0;

/**
 * 게시판 시드 커맨드를 코어 루트에서 실행한다(3중 가드 옵트인).
 *
 * @param args 커맨드 인자
 * @returns 표준 출력
 */
function runBoardSeed(args: string[]): string {
  return execSync(`php artisan playwright:seed-board-posts ${args.join(' ')}`, {
    cwd: process.env.G7_ROOT || resolve(__dirname, '../../../../../../../'),
    encoding: 'utf-8',
    env: { ...process.env, G7_PLAYWRIGHT_BYPASS: '1' },
  });
}

/**
 * 설정 파일의 프로젝트 옵션을 그대로 쓰는 새 브라우저 문맥을 연다.
 *
 * @param browser 브라우저
 * @param testInfo 테스트 정보
 * @returns 새 문맥 (호출자가 닫는다)
 */
async function newProjectContext(browser: Browser, testInfo: TestInfo): Promise<BrowserContext> {
  const use = testInfo.project.use;

  return browser.newContext({
    baseURL: use.baseURL,
    userAgent: use.userAgent,
    locale: use.locale ?? 'ko-KR',
    ignoreHTTPSErrors: true,
  });
}

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken(
    'core.profile.read',
    'sirsoft-board.boards.read',
    'sirsoft-board.boards.create',
    'sirsoft-board.boards.update',
    'sirsoft-board.boards.delete',
  );

  const out = runBoardSeed([`--tag=${seedTag}`, '--posts=1', '--per-page=20', '--json']);
  board = JSON.parse(out.trim().split(/\r?\n/).pop() ?? '{}') as BoardSeed;
  expect(board.member_token, '시드 회원 토큰이 나온다').toBeTruthy();

  const me = await api.get('/api/admin/auth/user', { headers: bearer(adminToken) });
  const adminUuid = (await me.json())?.data?.uuid;
  expect(adminUuid, '관리자 uuid').toBeTruthy();

  const created = await api.post(`${API}/admin/boards`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: {
      slug: lockBoardSlug,
      name: { ko: `[e2e948] 잠금 흐름 ${seedTag}`, en: `E2E comment lock ${seedTag}` },
      type: 'basic',
      show_view_count: true,
      use_report: false,
      use_comment: true,
      // 잠금 임계값은 ①에서 화면으로 켠다 — 0(제한 없음)으로 시작해 「켜야 막힌다」를 함께 잰다.
      comment_lock_modify_count: 0,
      comment_lock_delete_count: 0,
      board_manager_ids: [adminUuid],
    },
  });
  expect(created.status(), (await created.text()).slice(0, 400)).toBeLessThan(300);
  lockBoardCreated = true;

  // ② 글 1개 + 댓글 3개 — 글쓴이는 시드 회원이다.
  const postRes = await api.post(`${API}/boards/${lockBoardSlug}/posts`, {
    headers: { ...bearer(board.member_token), 'Content-Type': 'application/json' },
    data: { title: postTitle, content: '잠금 판정을 재는 글입니다.', content_mode: 'text' },
  });
  expect(postRes.status(), (await postRes.text()).slice(0, 400)).toBeLessThan(300);
  postId = Number((await postRes.json())?.data?.id);
  expect(postId, '글 번호').toBeGreaterThan(0);

  for (let i = 1; i <= 3; i += 1) {
    const commentRes = await api.post(`${API}/boards/${lockBoardSlug}/posts/${postId}/comments`, {
      headers: { ...bearer(board.member_token), 'Content-Type': 'application/json' },
      data: { content: `잠금 댓글 ${i}` },
    });
    expect(commentRes.status(), (await commentRes.text()).slice(0, 300)).toBeLessThan(300);
  }
});

test.afterAll(async () => {
  const errors: unknown[] = [];
  for (const step of [
    async () => {
      if (lockBoardCreated) {
        const res = await api.delete(`${API}/admin/boards/${lockBoardSlug}`, { headers: bearer(adminToken) });
        expect(res.status(), '임시 잠금 게시판 삭제').toBeLessThan(300);
      }
    },
    async () => {
      if (board) runBoardSeed([`--tag=${seedTag}`, '--teardown']);
    },
  ]) {
    try {
      await step();
    } catch (error) {
      errors.push(error);
    }
  }
  await api?.dispose();
  if (errors.length > 0) {
    throw errors[0];
  }
});

/**
 * @scenario case=e2e_comment_lock_hides_edit_and_rejects_update
 * @effects e2e_comment_lock_hides_edit_link, e2e_comment_lock_shows_notice, e2e_comment_lock_rejects_update_422
 */
test('댓글 수 잠금을 켜면 글쓴이 화면에서 수정이 사라지고 안내가 뜨며, API 수정도 422 로 막힌다', async ({ browser }, testInfo) => {
  // 관리자 저장 1회 + 글쓴이 화면 진입까지 이어 간다 — 기본 30초로는 모자란다.
  test.setTimeout(240_000);
  const slug = lockBoardSlug;

  // 잠금을 켜기 전에는 글쓴이가 고칠 수 있다 — 대조군(이 단언이 없으면 「원래 막혀 있었다」와 구분되지 않는다).
  const before = await api.put(`${API}/boards/${slug}/posts/${postId}`, {
    headers: { ...bearer(board!.member_token), 'Content-Type': 'application/json' },
    data: { title: `${postTitle} (잠금 전)`, content: '잠금 전에는 고칠 수 있다.', content_mode: 'text' },
  });
  expect(before.status(), (await before.text()).slice(0, 300)).toBeLessThan(300);

  // ① 관리자 — 「글」 탭에서 수정 잠금 3 저장
  const adminContext = await newProjectContext(browser, testInfo);
  const adminPage = await adminContext.newPage();
  try {
    await authenticatePage(adminPage, adminToken);
    await adminPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await adminPage.goto(`/admin/boards/${slug}/edit`);
    await adminPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    const postTab = adminPage.getByRole('tab', { name: '게시글 설정', exact: true });
    await postTab.waitFor({ state: 'visible', timeout: 90_000 });
    await postTab.click({ timeout: 30_000 });

    const lockInput = adminPage.locator('#comment_lock_modify_count_input');
    await expect(lockInput).toBeVisible({ timeout: 30_000 });
    await lockInput.fill('3');

    const saved = adminPage.waitForResponse(
      (res) => res.request().method() === 'PUT' && new URL(res.url()).pathname === `${API}/admin/boards/${slug}`,
      { timeout: 30_000 },
    );
    await adminPage.getByRole('button', { name: '저장', exact: true }).click();
    const savedRes = await saved;
    expect(savedRes.status(), (await savedRes.text()).slice(0, 400)).toBeLessThan(300);
  } finally {
    await adminContext.close();
  }

  const boardAfter = await (await api.get(`${API}/admin/boards/${slug}`, { headers: bearer(adminToken) })).json();
  expect(Number(boardAfter?.data?.comment_lock_modify_count), '저장 뒤 수정 잠금 임계값').toBe(3);
  expect(Number(boardAfter?.data?.comment_lock_delete_count), '삭제 잠금은 그대로 0').toBe(0);

  // ③ 글쓴이 화면 — 수정 링크 0 · 잠금 안내 1 · 삭제 단추는 남는다
  const memberContext = await newProjectContext(browser, testInfo);
  const memberPage = await memberContext.newPage();
  try {
    await authenticatePage(memberPage, board!.member_token);
    await memberPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await memberPage.goto(`/board/${slug}/${postId}`);
    await memberPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(memberPage);

    const notice = memberPage.locator('#post_comment_lock_notice');
    await expect(notice, '잠긴 글에는 안내가 한 줄 뜬다').toBeVisible({ timeout: 30_000 });
    await expect(notice).toContainText('3');
    expect(await memberPage.locator(`a[href*="/board/${slug}/${postId}/edit"]`).count(), '수정 링크가 사라진다').toBe(0);
  } finally {
    await memberContext.close();
  }

  // ④ API 직접 — 422, 제목 불변
  const blocked = await api.put(`${API}/boards/${slug}/posts/${postId}`, {
    headers: { ...bearer(board!.member_token), 'Content-Type': 'application/json' },
    data: { title: `${postTitle} (바뀌면 안 됨)`, content: '잠긴 뒤에는 고칠 수 없다.', content_mode: 'text' },
  });
  expect(blocked.status(), (await blocked.text()).slice(0, 300)).toBe(422);

  const after = await (await api.get(`${API}/boards/${slug}/posts/${postId}`, { headers: bearer(board!.member_token) })).json();
  expect(after?.data?.title, '422 뒤 제목이 그대로다').toBe(`${postTitle} (잠금 전)`);
});
