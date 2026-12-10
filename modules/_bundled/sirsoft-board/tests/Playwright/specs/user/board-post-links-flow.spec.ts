/**
 * E2E: 게시글 링크 — 관리자가 링크 사용을 켜고, 회원이 링크 2개를 달아 저장하고, 글 보기에서 링크를 누르면 새 탭이 열리고 클릭 수가 1 오른다.
 *
 * 흐름:
 *   ① 관리자 › 게시판 수정 › 게시글 설정에서 「링크 사용」을 켜고 링크 개수 2 로 저장한다(화면 조작, 저장 응답 PUT 2xx).
 *   ② 회원이 글쓰기에서 제목·본문과 링크 2개(하나는 스킴 없이)를 넣고 등록한다 — 저장 요청 본문의 links 2건, 응답 201.
 *   ③ 글 보기에 링크 행 2개, 스킴 없이 넣은 주소는 https:// 가 붙어 있다. 첫 링크를 누르면 새 탭이 열리고
 *      클릭 API 가 200 {counted:true, click_count:1}, 화면의 「클릭 n」 이 0 → 1, 원래 탭의 주소는 그대로다.
 *
 * 단위(PHPUnit PostLinkTest·PostLinkClickTest)가 저장 동기화·주소 규칙·게이트·중복 창을, Vitest(board-post-form-links·
 * board-post-links-attachments-show)가 레이아웃 식을 잠그므로, 이 spec 은 화면을 잇는 흐름 하나만 잰다.
 *
 * 준비와 원복:
 *   - 회원: `playwright:seed-board-posts --tag=<꼬리표>` 가 만드는 기본 `user` 역할 회원과 토큰을 쓴다 → afterAll `--teardown`
 *     (그 시드 게시판·글·게시판별 권한·회원을 지운다).
 *   - 링크 게시판: 관리 화면과 같은 생성 API 로 `e2e-link-<꼬리표>` 를 만든다(발급 관리자 자신이 게시판 관리자, 기본 권한 —
 *     회원 글쓰기·링크 입력). 시드 게시판은 게시판 관리자 역할이 없어 수정 화면 저장이 「게시판 관리자 필수」(422)에 걸리므로 쓰지 않는다.
 *     afterAll 이 관리 API 로 게시판을 지운다(글·링크·권한·역할이 함께 지워진다).
 *   - 새 탭 대상(example.org)은 네트워크로 나가지 않게 문맥 라우팅으로 빈 쪽을 돌려준다.
 *
 * 축 요약(마커 아님 — 평문): case=e2e_admin_enables_links_member_writes_and_clicks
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

const seedTag = `lk${uniqueTag()}`;
const postTitle = `[e2e943] 링크 흐름 ${seedTag}`;

let api: APIRequestContext;
let adminToken = '';
let board: BoardSeed | null = null;
const linkBoardSlug = `e2e-link-${seedTag}`;
let linkBoardCreated = false;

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

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken('sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.update', 'sirsoft-board.boards.delete');

  const out = runBoardSeed([`--tag=${seedTag}`, '--posts=1', '--per-page=20', '--json']);
  board = JSON.parse(out.trim().split(/\r?\n/).pop() ?? '{}') as BoardSeed;
  expect(board.board_slug, '시드 게시판이 만들어진다').toBeTruthy();
  expect(board.member_token, '시드 회원 토큰이 나온다').toBeTruthy();

  // 링크를 쓸 게시판은 관리 화면과 같은 생성 API 로 만든다 — 시드 게시판에는 게시판 관리자 역할이 없어
  // 수정 화면 저장이 「게시판 관리자 필수」(422)에 걸린다. 생성은 발급 관리자 자신을 관리자로 두고, 링크는 꺼진 채로 시작한다.
  const me = await api.get('/api/admin/auth/user', { headers: bearer(adminToken) });
  const adminUuid = (await me.json())?.data?.uuid;
  expect(adminUuid, '관리자 uuid').toBeTruthy();
  const created = await api.post(`${API}/admin/boards`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: {
      slug: linkBoardSlug,
      name: { ko: `[e2e943] 링크 흐름 ${seedTag}`, en: `E2E links ${seedTag}` },
      type: 'basic',
      show_view_count: true,
      use_report: false,
      use_link: false,
      board_manager_ids: [adminUuid],
    },
  });
  expect(created.status(), (await created.text()).slice(0, 400)).toBeLessThan(300);
  linkBoardCreated = true;
});

test.afterAll(async () => {
  const errors: unknown[] = [];
  for (const step of [
    async () => {
      // 게시판 삭제는 글·링크·첨부·게시판별 권한·역할을 함께 지운다
      if (linkBoardCreated) {
        const res = await api.delete(`${API}/admin/boards/${linkBoardSlug}`, { headers: bearer(adminToken) });
        expect(res.status(), '임시 링크 게시판 삭제').toBeLessThan(300);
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
 * 설정 파일의 프로젝트 옵션(baseURL·실제 브라우저 UA·한국어 로케일)을 그대로 쓰는 새 브라우저 문맥을 연다.
 *
 * `browser.newContext()` 는 설정의 `use` 를 물려받지 않는다 — UA 를 빼면 봇 화면을, baseURL 을 빼면 상대 주소 이동이 깨진다.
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
 * 글쓰기 본문 편집기에 글자를 넣는다 — 위지윅(contenteditable)이 있으면 그것, 없으면 본문 textarea.
 *
 * @param page 글쓰기 페이지
 * @param text 넣을 본문
 */
async function typeContent(page: Page, text: string): Promise<void> {
  // 편집기는 플러그인 번들이 늦게 붙인다 — 둘 중 먼저 보이는 것을 기다린다(isVisible 은 기다리지 않는다)
  const editor = page.locator('[contenteditable="true"]').or(page.locator('textarea[name="content"]')).first();
  await editor.waitFor({ state: 'visible', timeout: 30_000 });
  if ((await editor.getAttribute('contenteditable')) === 'true') {
    await editor.click();
    await editor.pressSequentially(text);
    return;
  }
  await editor.fill(text);
}

/**
 * @scenario case=e2e_admin_enables_links_member_writes_and_clicks
 * @effects e2e_admin_toggle_enables_link_inputs, e2e_member_saves_two_links, e2e_link_click_opens_new_tab_and_counts
 */
test('관리자가 링크 사용을 켜면 회원이 링크 2개를 달고, 글 보기에서 링크를 누르면 새 탭이 열리고 클릭 수가 1 오른다', async ({ browser }, testInfo) => {
  const slug = linkBoardSlug;

  // ① 관리자 — 게시판 수정 › 게시글 설정 › 링크 사용 켬, 개수 2, 저장
  const adminContext = await newProjectContext(browser, testInfo);
  const adminPage = await adminContext.newPage();
  try {
    await authenticatePage(adminPage, adminToken);
    await adminPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await adminPage.goto(`/admin/boards/${slug}/edit`);
    await adminPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await adminPage.getByRole('tab', { name: '게시글 설정' }).click({ timeout: 30_000 });

    const linkSwitch = adminPage.getByRole('switch', { name: '링크 사용' })
      .or(adminPage.locator('#use_link_toggle [role="switch"]'))
      .first();
    await expect(linkSwitch).toBeVisible({ timeout: 20_000 });
    if ((await linkSwitch.getAttribute('aria-checked')) !== 'true') {
      await linkSwitch.click();
    }
    const countInput = adminPage.locator('input[name="link_count"]');
    await expect(countInput).toBeVisible({ timeout: 10_000 });
    await countInput.fill('2');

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
  expect(boardAfter?.data?.use_link, '저장 뒤 게시판 링크 사용이 켜져 있다').toBe(true);
  expect(Number(boardAfter?.data?.link_count)).toBe(2);

  // ② 회원 — 글쓰기에서 링크 2개 입력·등록
  const memberContext = await newProjectContext(browser, testInfo);
  // 새 탭 대상은 네트워크로 나가지 않는다
  await memberContext.route('https://example.org/**', (route) =>
    route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>e2e target</title>' }),
  );
  const page = await memberContext.newPage();
  try {
    await authenticatePage(page, board!.member_token);
    await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await page.goto(`/board/${slug}/write`);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(page);

    const firstUrl = page.getByRole('textbox', { name: '링크 1 주소' });
    await expect(firstUrl, '링크 사용이 켜진 게시판의 글쓰기에 링크 칸이 있다').toBeVisible({ timeout: 30_000 });
    await expect(page.getByRole('textbox', { name: '링크 2 주소' })).toBeVisible();
    await expect(page.getByRole('textbox', { name: '링크 3 주소' }), '칸 수는 게시판 링크 개수(2)').toHaveCount(0);

    await page.getByRole('textbox', { name: '제목' }).fill(postTitle);
    await typeContent(page, `${postTitle} 본문은 열 글자를 넘깁니다.`);
    await firstUrl.fill('https://example.org/e2e943-first');
    await page.getByRole('textbox', { name: '링크 1 표시 이름' }).fill('첫 링크');
    await page.getByRole('textbox', { name: '링크 2 주소' }).fill('example.org/e2e943-second');

    const created = page.waitForResponse(
      (res) => res.request().method() === 'POST' && new URL(res.url()).pathname === `${API}/boards/${slug}/posts`,
      { timeout: 30_000 },
    );
    await page.getByRole('button', { name: '등록', exact: true }).click();
    const createdRes = await created;
    const sent = createdRes.request().postDataJSON() as { links?: Array<{ url: string; title?: string }> };
    expect((sent.links ?? []).filter((l) => (l.url ?? '').trim() !== '').length, '저장 본문에 링크 2건').toBe(2);
    const createdBody = await createdRes.json();
    expect(createdRes.status(), JSON.stringify(createdBody?.errors ?? createdBody?.message ?? '').slice(0, 400)).toBe(201);
    const postId = Number(createdBody?.data?.id);
    expect(postId).toBeGreaterThan(0);

    // ③ 글 보기 — 링크 2행, 첫 링크 클릭 → 새 탭 + 클릭 수 +1
    await page.goto(`/board/${slug}/${postId}`);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    const rows = page.getByTestId('post-link-row');
    await expect(rows).toHaveCount(2, { timeout: 30_000 });

    const anchors = page.getByTestId('post-link-anchor');
    await expect(anchors.nth(0)).toHaveAttribute('href', 'https://example.org/e2e943-first');
    await expect(anchors.nth(0)).toHaveText('첫 링크');
    await expect(anchors.nth(1), '스킴 없이 넣은 주소는 https:// 가 붙는다').toHaveAttribute('href', 'https://example.org/e2e943-second');
    await expect(anchors.nth(0)).toHaveAttribute('target', '_blank');

    const counter = rows.nth(0).getByTestId('post-link-click-count');
    await expect(counter).toHaveText('클릭 0');

    const viewUrl = page.url();
    const clickResponse = page.waitForResponse(
      (res) => res.request().method() === 'POST' && /\/links\/\d+\/click$/.test(new URL(res.url()).pathname),
      { timeout: 30_000 },
    );
    const [popup] = await Promise.all([memberContext.waitForEvent('page', { timeout: 30_000 }), anchors.nth(0).click()]);
    const clicked = await clickResponse;
    expect(clicked.status()).toBe(200);
    const clickBody = await clicked.json();
    expect(clickBody?.data?.counted).toBe(true);
    expect(clickBody?.data?.click_count).toBe(1);

    await popup.waitForLoadState('domcontentloaded').catch(() => undefined);
    expect(popup.url()).toBe('https://example.org/e2e943-first');
    await popup.close();

    await expect(counter, '응답의 클릭 수가 새로고침 없이 화면에 반영된다').toHaveText('클릭 1', { timeout: 10_000 });
    expect(page.url(), '원래 탭은 이동하지 않는다').toBe(viewUrl);

    // 서버 값도 1 (글 보기 응답)
    const detail = await (await api.get(`${API}/boards/${slug}/posts/${postId}`, { headers: bearer(board!.member_token) })).json();
    expect(detail?.data?.links?.[0]?.click_count).toBe(1);
  } finally {
    await memberContext.close();
  }
});
