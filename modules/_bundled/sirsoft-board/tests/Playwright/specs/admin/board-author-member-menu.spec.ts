/**
 * E2E: 관리자 글 목록의 작성자 메뉴 — 작성자 칸은 표시 이름 한 줄이고, 이름을 누르면 회원 메뉴가
 * 열려 「이 회원으로 검색」이 그 회원의 글만 남긴다. 걸린 필터는 배너가 말해 주고 해제 단추가 되돌린다.
 *
 * 흐름:
 *   ① 시드 게시판에 회원 글 1개·비회원 글 1개를 만든다(작성자가 섞여 있어야 거르는 것이 보인다).
 *   ② 관리자 › 게시글 관리 목록을 연다 — 작성자 칸이 **한 줄**이다(이메일 줄 0).
 *   ③ 작성자 이름을 눌러 메뉴를 열고 「이 회원으로 검색」을 고른다 — 주소에 `user_uuid` 가 붙고,
 *      목록 요청에도 그 값이 실리며, 남는 행이 그 회원의 글 하나다.
 *   ④ 배너가 서고, 해제 단추를 누르면 회원 조건만 빠져 다시 두 행이 된다.
 *
 * 단위(Vitest `admin-board-author-menu` · PHPUnit `PostMemberFilterTest`)가 메뉴 짜임과 서버 해석을 덮으므로,
 * 이 spec 은 「눌러서 열리고, 고르면 목록이 실제로 걸러진다」만 잰다.
 *
 * 축 요약(마커 아님 — 평문): case=e2e_author_menu_filters_list_by_member
 */
import { execSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type Page, type TestInfo } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, dismissCookieBanner, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const __dirname = dirname(fileURLToPath(import.meta.url));
const API = '/api/modules/sirsoft-board';

test.describe.configure({ mode: 'serial', timeout: 240_000 });

/** 시드 게시판 결과 */
type BoardSeed = { board_slug: string; member_token: string };

const seedTag = `am${uniqueTag()}`;

let api: APIRequestContext;
let adminToken = '';
let board: BoardSeed | null = null;
let memberPostId = 0;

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
 * 목록에 실제로 보이는 글 제목을 모은다.
 *
 * @param page 관리자 목록 페이지
 * @returns 제목 목록
 */
async function visibleTitles(page: Page): Promise<string[]> {
  const cells = page.locator('a[href*="/admin/board/"][href*="/post/"]');
  const count = await cells.count();
  const titles: string[] = [];
  for (let i = 0; i < count; i += 1) {
    titles.push(((await cells.nth(i).innerText()) ?? '').trim());
  }

  // 이 spec 이 만든 글만 센다 — 시드 커맨드가 함께 넣는 글이 섞여도 판정이 흔들리지 않게.
  return titles.filter((title) => title.includes(seedTag));
}

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken(
    'core.profile.read',
    'sirsoft-board.boards.read',
    'sirsoft-board.boards.update',
    'sirsoft-board.new.view',
  );

  const out = runBoardSeed([`--tag=${seedTag}`, '--posts=0', '--per-page=20', '--json']);
  board = JSON.parse(out.trim().split(/\r?\n/).pop() ?? '{}') as BoardSeed;
  expect(board.member_token, '시드 회원 토큰이 나온다').toBeTruthy();

  const mine = await api.post(`${API}/boards/${board.board_slug}/posts`, {
    headers: { ...bearer(board.member_token), 'Content-Type': 'application/json' },
    data: { title: `[e2e948] 회원 글 ${seedTag}`, content: '작성자 메뉴를 재는 회원 글입니다.', content_mode: 'text' },
  });
  expect(mine.status(), (await mine.text()).slice(0, 400)).toBeLessThan(300);
  memberPostId = Number((await mine.json())?.data?.id);
  expect(memberPostId, '회원 글 번호').toBeGreaterThan(0);

  // 비교군 — 다른 글이 하나 더 있어야 「걸러졌다」가 보인다. 관리자 토큰으로 쓴 글이다.
  const theirs = await api.post(`${API}/boards/${board.board_slug}/posts`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: { title: `[e2e948] 다른 글 ${seedTag}`, content: '거르면 빠져야 하는 비교군 글입니다.', content_mode: 'text' },
  });
  expect(theirs.status(), (await theirs.text()).slice(0, 400)).toBeLessThan(300);
});

test.afterAll(async () => {
  try {
    if (board) runBoardSeed([`--tag=${seedTag}`, '--teardown']);
  } finally {
    await api?.dispose();
  }
});

/**
 * @scenario case=e2e_author_menu_filters_list_by_member
 * @effects author_cell_is_single_line, author_name_opens_member_menu, search_member_sets_user_uuid_query, member_filter_banner_shown_and_clearable
 */
test('작성자 이름을 눌러 「이 회원으로 검색」을 고르면 그 회원의 글만 남고, 배너로 되돌릴 수 있다', async ({ browser }, testInfo) => {
  test.setTimeout(240_000);
  const slug = board!.board_slug;

  const context = await newProjectContext(browser, testInfo);
  const page = await context.newPage();
  try {
    await authenticatePage(page, adminToken);
    await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await page.goto(`/admin/board/${slug}`);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(page);

    // ② 두 글이 보이고, 작성자 칸은 한 줄이다. 칸은 **글 제목으로** 찾는다 — 보이는 이름은 게시판의
    //    「표시 이름」 설정을 거치므로 회원 정보의 이름과 다를 수 있다.
    await expect.poll(async () => (await visibleTitles(page)).filter((t) => t.startsWith('[e2e948]')).sort(), { timeout: 30_000 })
      .toEqual([`[e2e948] 다른 글 ${seedTag}`, `[e2e948] 회원 글 ${seedTag}`]);
    const authorCell = page.locator('tr', { hasText: `[e2e948] 회원 글 ${seedTag}` }).first().locator('td').nth(3);
    await expect(authorCell).toBeVisible({ timeout: 30_000 });
    // 눈에 보이는 것만 잰다 — 낭독기용 실명 줄은 1×1 로 잘려 있어도 `innerText` 에는 실린다.
    const cell = await authorCell.evaluate((td) => {
      const trigger = td.querySelector('[aria-haspopup="menu"]') as HTMLElement | null;
      const realName = td.querySelector('[data-testid="author-real-name"]');
      const box = realName?.getBoundingClientRect();

      return {
        text: (td as HTMLElement).innerText ?? '',
        triggerText: trigger?.innerText?.trim() ?? null,
        triggerHeight: Math.round(trigger?.getBoundingClientRect().height ?? 0),
        realNameWidth: box ? Math.round(box.width) : null,
        realNameHeight: box ? Math.round(box.height) : null,
      };
    });
    expect(cell.text, '작성자 칸에 이메일이 보이지 않는다').not.toContain('@');
    expect(cell.triggerText, '이름이 메뉴 트리거다').toBeTruthy();
    expect(cell.triggerHeight, '이름은 한 줄이다').toBeLessThan(32);
    const shownName = cell.triggerText!;
    if (cell.realNameWidth !== null) {
      // 실명 줄이 실렸다면(회원 조회 권한 + 실명이 표시 이름과 다름) 낭독기 전용이라 1×1 로 잘려 있다
      expect(cell.realNameWidth, '실명 줄은 눈에 보이지 않는다').toBeLessThanOrEqual(2);
      expect(cell.realNameHeight).toBeLessThanOrEqual(2);
    }

    // ③ 이름 → 메뉴 → 이 회원으로 검색
    const filtered = page.waitForRequest(
      (req) => req.url().includes(`/admin/board/${slug}/posts`) && req.url().includes('user_uuid='),
      { timeout: 30_000 },
    );
    await authorCell.getByRole('button', { name: shownName, exact: true }).first().click({ timeout: 30_000 });
    await page.getByRole('menuitem', { name: '이 회원으로 검색' }).click({ timeout: 30_000 });
    const request = await filtered;
    expect(new URL(request.url()).searchParams.get('user_uuid'), '목록 요청에 회원 UUID 가 실린다').toBeTruthy();
    await expect.poll(() => new URL(page.url()).searchParams.get('user_uuid'), { timeout: 30_000 }).toBeTruthy();

    // 회원 글은 남고 다른 사람 글은 빠진다 — 시드 커맨드가 같은 회원 이름으로 함께 넣는 글은 남을 수 있다
    await expect.poll(async () => (await visibleTitles(page)).filter((t) => t.startsWith('[e2e948]')), { timeout: 30_000 })
      .toEqual([`[e2e948] 회원 글 ${seedTag}`]);

    // ④ 배너와 해제
    const banner = page.locator('[data-testid="admin-post-member-banner"]');
    await expect(banner, '회원 필터가 걸린 것을 배너가 말한다').toBeVisible({ timeout: 30_000 });
    await page.locator('[data-testid="admin-post-member-banner-clear"]').click({ timeout: 30_000 });
    await expect(banner).toBeHidden({ timeout: 30_000 });
    await expect.poll(async () => (await visibleTitles(page)).filter((t) => t.startsWith('[e2e948]')).sort(), { timeout: 30_000 })
      .toEqual([`[e2e948] 다른 글 ${seedTag}`, `[e2e948] 회원 글 ${seedTag}`]);
  } finally {
    await context.close();
  }
});

/**
 * 새글 모음 목록도 같은 메뉴를 쓴다 — 「이 회원으로 검색」은 글 목록과 달리 주소의 `user` 질의로 걸고,
 * 그 값으로 새글 모음 요청을 다시 보낸다(콜백이 기본 동작을 대체하므로 눌러 봐야만 드러난다).
 *
 * @scenario case=other_lists_author_menu
 * @effects author_name_opens_member_menu, search_member_sets_user_uuid_query
 */
test('새글 모음에서 작성자 이름을 눌러 「이 회원으로 검색」을 고르면 그 회원의 새 글만 남는다', async ({ browser }, testInfo) => {
  test.setTimeout(240_000);

  const context = await newProjectContext(browser, testInfo);
  const page = await context.newPage();
  try {
    await authenticatePage(page, adminToken);
    await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await page.goto('/admin/boards/new');
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(page);

    // 새글 모음의 제목 링크는 사용자 화면 주소라 글 목록과 모양이 다르다 — 행을 제목 글자로 찾는다.
    const memberRow = page.locator('tr', { hasText: `[e2e948] 회원 글 ${seedTag}` }).first();
    const otherRow = page.locator('tr', { hasText: `[e2e948] 다른 글 ${seedTag}` }).first();
    await expect(memberRow, '시드한 회원 글이 새글 모음에 보인다').toBeVisible({ timeout: 30_000 });
    await expect(otherRow, '비교군 글도 보인다').toBeVisible({ timeout: 30_000 });

    const trigger = memberRow.locator('[aria-haspopup="menu"]').first();
    await expect(trigger, '작성자 이름이 메뉴 트리거다').toBeVisible({ timeout: 30_000 });

    const filtered = page.waitForRequest(
      (req) => req.url().includes('/api/modules/sirsoft-board/admin/new') && /[?&]user=[^&]+/.test(req.url()),
      { timeout: 30_000 },
    );
    await trigger.click({ timeout: 30_000 });
    await page.getByRole('menuitem', { name: '이 회원으로 검색' }).click({ timeout: 30_000 });
    const request = await filtered;
    const sent = new URL(request.url()).searchParams.get('user');
    expect(sent, '새글 모음 요청에 회원 UUID 가 실린다').toMatch(/^[0-9a-f-]{36}$/);
    await expect.poll(() => new URL(page.url()).searchParams.get('user'), { timeout: 30_000 }).toBe(sent);

    // 회원 글은 남고 다른 사람 글은 빠진다.
    await expect(memberRow).toBeVisible({ timeout: 30_000 });
    await expect(otherRow, '다른 작성자의 글은 빠진다').toHaveCount(0, { timeout: 30_000 });
  } finally {
    await context.close();
  }
});
