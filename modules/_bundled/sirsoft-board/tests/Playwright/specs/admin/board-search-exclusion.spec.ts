/**
 * E2E: 통합검색 제외 — 관리자가 게시판 설정 「사이트 통합검색에 포함」을 끄면, 그 게시판 글이 통합검색
 * 결과와 검색 화면의 게시판 선택 목록에서 함께 빠지고, 게시판 안 검색은 그대로 동작한다.
 *
 * 흐름:
 *   ① 같은 낱말을 제목에 담은 글을 가진 게시판 둘(`e2e-sch-a-*`·`e2e-sch-b-*`)을 만든다. 통합검색은 둘 다 찾는다.
 *   ② 관리자 › 게시판 수정 › 「기본」 탭에서 A 의 「사이트 통합검색에 포함」을 끄고 저장한다(PUT 2xx).
 *   ③ 통합검색을 다시 부르면 A 의 글이 빠지고(건수도 줄고) 게시판 선택 목록에서도 A 만 빠진다. B 는 그대로다.
 *   ④ A 의 **게시판 안 검색**은 그대로 그 글을 찾는다 — 제외가 통합검색에만 걸린다.
 *
 * 단위(PHPUnit `BoardSearchExclusionTest` 8건)가 서비스 두 메서드의 판정을 덮으므로, 이 spec 은 화면 조작 한 번이
 * 통합검색 응답을 바꾸는 것과 「게시판 안 검색은 그대로」만 잰다.
 *
 * 축 요약(마커 아님 — 평문): case=e2e_search_exclusion_toggle_removes_board_from_unified_search
 */
import { execSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type TestInfo } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const __dirname = dirname(fileURLToPath(import.meta.url));
const API = '/api/modules/sirsoft-board';

test.describe.configure({ mode: 'serial', timeout: 240_000 });

const seedTag = `se${uniqueTag()}`;
/** 두 게시판 글 제목에 함께 넣는 낱말 — 통합검색의 질의어다. */
const token = `e2e948${seedTag}`;

/** 시드 게시판 결과 */
type BoardSeed = { board_slug: string; member_token: string };

let api: APIRequestContext;
let adminToken = '';
let adminUuid = '';
let board: BoardSeed | null = null;
const boardA = `e2e-sch-a-${seedTag}`;
const boardB = `e2e-sch-b-${seedTag}`;
const created: string[] = [];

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

/**
 * 게시판 하나를 관리 API 로 만들고 글 하나를 넣는다.
 *
 * @param slug 게시판 슬러그
 */
async function createBoardWithPost(slug: string): Promise<void> {
  const res = await api.post(`${API}/admin/boards`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: {
      slug,
      name: { ko: `[e2e948] 검색 ${slug}`, en: `E2E search ${slug}` },
      type: 'basic',
      show_view_count: true,
      use_report: false,
      // 전제를 **시험이 세운다** — 새 게시판은 사이트 전역 「게시판 기본값」을 승계하므로(계획이
      // 그 승계를 명시로 요구했다), 그 사이트 기본값에서 통합검색 포함이 꺼져 있으면 이 축의 ① 단계
      // (「끄기 전엔 둘 다 걸린다」)가 제품 결함 없이도 red 가 된다. 실제로 이 클론의 기본값은 켜짐 9개가
      // 모두 꺼져 있어(use_comment·use_reply·show_view_count 등 이 회차 이전 키 포함) 2026-12-05 에 그렇게 깨졌다.
      // 사이트 기본값을 읽어 분기하지 않고 켜짐을 명시로 넣는다 — 이 spec 이 재는 것은 「끄면 빠진다」이고
      // 「새 게시판이 기본으로 켜져 있다」는 PHPUnit(BoardSearchExclusionTest 기본값 케이스)이 잠근다.
      use_search: true,
      board_manager_ids: [adminUuid],
    },
  });
  expect(res.status(), (await res.text()).slice(0, 400)).toBeLessThan(300);
  created.push(slug);

  const post = await api.post(`${API}/boards/${slug}/posts`, {
    headers: { ...bearer(board!.member_token), 'Content-Type': 'application/json' },
    data: { title: `${token} 검색 대상 글`, content: '통합검색 제외를 재는 본문입니다.', content_mode: 'text' },
  });
  expect(post.status(), (await post.text()).slice(0, 400)).toBeLessThan(300);
}

/**
 * 통합검색을 부르고 제목에 낱말이 든 글의 게시판 슬러그와 선택 목록을 돌려준다.
 *
 * @returns 글이 걸린 게시판 슬러그 목록과 선택 목록
 */
async function unifiedSearch(): Promise<{ hitBoards: string[]; availableBoards: string[]; postsCount: number }> {
  const res = await api.get(`/api/search?q=${token}`, { headers: { Accept: 'application/json' } });
  expect(res.status()).toBe(200);
  const body = await res.json();
  const posts = body?.data?.posts ?? {};
  const items: Array<{ board_slug?: string; board?: { slug?: string } }> = posts.items ?? [];

  return {
    hitBoards: items.map((p) => p.board_slug ?? p.board?.slug ?? '').filter(Boolean),
    availableBoards: (posts.available_boards ?? []).map((b: { slug?: string }) => b.slug ?? ''),
    postsCount: Number(body?.data?.posts_count ?? 0),
  };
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
  const me = await api.get('/api/admin/auth/user', { headers: bearer(adminToken) });
  adminUuid = (await me.json())?.data?.uuid;
  expect(adminUuid, '관리자 uuid').toBeTruthy();

  // 글은 회원 경로로 넣는다 — 관리자 글쓰기 경로는 다른 계약(첨부·예약 등)이라 이 축과 무관한 값을 요구한다.
  const out = runBoardSeed([`--tag=${seedTag}`, '--posts=1', '--per-page=20', '--json']);
  board = JSON.parse(out.trim().split(/\r?\n/).pop() ?? '{}') as BoardSeed;
  expect(board.member_token, '시드 회원 토큰이 나온다').toBeTruthy();

  await createBoardWithPost(boardA);
  await createBoardWithPost(boardB);
});

test.afterAll(async () => {
  const errors: unknown[] = [];
  for (const slug of created) {
    try {
      const res = await api.delete(`${API}/admin/boards/${slug}`, { headers: bearer(adminToken) });
      expect(res.status(), `임시 검색 게시판 삭제(${slug})`).toBeLessThan(300);
    } catch (error) {
      errors.push(error);
    }
  }
  try {
    if (board) runBoardSeed([`--tag=${seedTag}`, '--teardown']);
  } catch (error) {
    errors.push(error);
  }
  await api?.dispose();
  if (errors.length > 0) {
    throw errors[0];
  }
});

/**
 * @scenario case=e2e_search_exclusion_toggle_removes_board_from_unified_search
 * @effects e2e_search_toggle_off_removes_posts, e2e_search_toggle_off_removes_board_filter, e2e_board_scoped_search_unaffected
 */
test('통합검색 포함을 끄면 그 게시판 글과 게시판 선택 목록에서 함께 빠지고, 게시판 안 검색은 그대로다', async ({ browser }, testInfo) => {
  // 게시판 2개 생성 + 관리자 저장 + 검색 3회까지 이어 간다 — 기본 30초로는 모자란다.
  test.setTimeout(240_000);

  // ① 끄기 전 — 둘 다 걸린다
  const before = await unifiedSearch();
  expect(before.hitBoards, '끄기 전에는 A 가 결과에 있다').toContain(boardA);
  expect(before.hitBoards, '끄기 전에는 B 도 결과에 있다').toContain(boardB);
  expect(before.availableBoards, '끄기 전에는 선택 목록에도 A 가 있다').toContain(boardA);

  // ② 관리자 — A 의 통합검색 포함 끄고 저장
  const adminContext = await newProjectContext(browser, testInfo);
  const adminPage = await adminContext.newPage();
  try {
    await authenticatePage(adminPage, adminToken);
    await adminPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await adminPage.goto(`/admin/boards/${boardA}/edit`);
    await adminPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    const basicTab = adminPage.getByRole('tab', { name: '기본 설정', exact: true });
    await basicTab.waitFor({ state: 'visible', timeout: 90_000 });
    await basicTab.click({ timeout: 30_000 });

    const searchToggle = adminPage.locator('#field_use_search [role="switch"]').first();
    await expect(searchToggle).toBeVisible({ timeout: 30_000 });
    expect(await searchToggle.getAttribute('aria-checked'), '새 게시판은 통합검색 포함이 켜져 있다').toBe('true');
    await searchToggle.click();

    const saved = adminPage.waitForResponse(
      (res) => res.request().method() === 'PUT' && new URL(res.url()).pathname === `${API}/admin/boards/${boardA}`,
      { timeout: 30_000 },
    );
    await adminPage.getByRole('button', { name: '저장', exact: true }).click();
    const savedRes = await saved;
    expect(savedRes.status(), (await savedRes.text()).slice(0, 400)).toBeLessThan(300);
  } finally {
    await adminContext.close();
  }

  const boardAfter = await (await api.get(`${API}/admin/boards/${boardA}`, { headers: bearer(adminToken) })).json();
  expect(boardAfter?.data?.use_search, '저장 뒤 통합검색 포함이 꺼져 있다').toBe(false);

  // ③ 끈 뒤 — A 만 빠진다
  const after = await unifiedSearch();
  expect(after.hitBoards, '끈 게시판의 글이 결과에서 빠진다').not.toContain(boardA);
  expect(after.hitBoards, '다른 게시판은 그대로다').toContain(boardB);
  expect(after.availableBoards, '선택 목록에서도 끈 게시판만 빠진다').not.toContain(boardA);
  expect(after.availableBoards, '다른 게시판은 선택 목록에 남는다').toContain(boardB);
  expect(after.postsCount, '건수도 줄어든다').toBeLessThan(before.postsCount);

  // ④ 게시판 안 검색은 그대로
  const scoped = await api.get(`${API}/boards/${boardA}/posts?search=${token}&search_field=title`, {
    headers: { Accept: 'application/json' },
  });
  expect(scoped.status()).toBe(200);
  const scopedTitles: string[] = ((await scoped.json())?.data?.data ?? []).map((p: { title: string }) => p.title);
  expect(scopedTitles.some((t) => t.includes(token)), '게시판 안 검색은 그 글을 그대로 찾는다').toBe(true);
});
