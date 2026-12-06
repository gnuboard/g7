/**
 * E2E: 글 보기 덧붙임 3종 — 관리자가 「글쓴이 서명 보이기」·「글쓴이 IP 보이기」·「글 보기 아래에 목록
 * 보이기」를 켜면, 글 보기에 서명 블록·가려진 IP·아래 목록이 함께 서고, 좁은 화면(390)에서도 넘치지 않는다.
 *
 * 흐름:
 *   ① 관리자 › 게시판 수정 › 「기본」 탭에서 서명·IP 를 켜고, 「목록」 탭에서 아래 목록을 켜고 저장한다(PUT 2xx).
 *      켜기 전에는 IP 자리 수 셀렉트와 보여 줄 자리 체크가 **잠겨 있다** — 그 자리도 함께 잰다.
 *   ② 글쓴이(시드 회원)가 서명을 적고 글 2개를 만든다.
 *   ③ 비로그인으로 둘째 글을 연다 — 서명 블록 1(줄바꿈 유지), IP 가 `숫자.숫자.*.*` 꼴, 아래 목록 2행에
 *      지금 보는 글이 `aria-current="page"` 로 하나만 표시된다.
 *   ④ 폭 390 에서 가로 넘침 0 이고 작성자 칸이 접힌다(세 칸으로 줄어든다).
 *
 * 단위(PHPUnit `BoardSignatureExposureTest`·`BoardIpExposureTest`·`BoardIpViewTest`)가 노출 판정을 덮으므로,
 * 이 spec 은 **켠 설정이 화면에 그대로 선다**와 좁은 폭만 잰다.
 *
 * 축 요약(마커 아님 — 평문): case=e2e_show_extras_signature_ip_sibling_list
 */
import { execSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type TestInfo } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, dismissCookieBanner, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const __dirname = dirname(fileURLToPath(import.meta.url));
const API = '/api/modules/sirsoft-board';
const SIGNATURE = '첫째 줄 서명입니다.\n둘째 줄 서명입니다.';

test.describe.configure({ mode: 'serial', timeout: 240_000 });

/** 시드 게시판 결과 */
type BoardSeed = { board_slug: string; member_token: string };

const seedTag = `sx${uniqueTag()}`;
let api: APIRequestContext;
let adminToken = '';
let board: BoardSeed | null = null;
const extraBoardSlug = `e2e-extra-${seedTag}`;
let extraBoardCreated = false;
const postIds: number[] = [];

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
 * @param viewport 창 크기(없으면 프로젝트 기본)
 * @returns 새 문맥 (호출자가 닫는다)
 */
async function newProjectContext(
  browser: Browser,
  testInfo: TestInfo,
  viewport?: { width: number; height: number },
): Promise<BrowserContext> {
  const use = testInfo.project.use;

  return browser.newContext({
    baseURL: use.baseURL,
    userAgent: use.userAgent,
    locale: use.locale ?? 'ko-KR',
    ignoreHTTPSErrors: true,
    ...(viewport ? { viewport } : {}),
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
      slug: extraBoardSlug,
      name: { ko: `[e2e948] 보기 덧붙임 ${seedTag}`, en: `E2E show extras ${seedTag}` },
      type: 'basic',
      show_view_count: true,
      use_report: false,
      // 셋 다 꺼진 채로 시작한다 — ①에서 화면으로 켜고 「켜야 보인다」를 잰다.
      use_signature: false,
      use_ip_view: false,
      use_list_view: false,
      board_manager_ids: [adminUuid],
    },
  });
  expect(created.status(), (await created.text()).slice(0, 400)).toBeLessThan(300);
  extraBoardCreated = true;

  // ② 글쓴이 서명 + 글 2개 — 프로필 저장은 이름·닉네임·이메일을 함께 요구하므로 지금 값을 읽어 되돌려 보낸다.
  const current = await (await api.get('/api/me', { headers: bearer(board.member_token) })).json();
  const profile = current?.data ?? {};
  const signed = await api.put('/api/me', {
    headers: { ...bearer(board.member_token), 'Content-Type': 'application/json' },
    data: {
      name: profile.name ?? `e2e ${seedTag}`,
      // 시드 회원은 닉네임이 비어 있을 수 있는데 저장은 필수로 받는다 — 없으면 꼬리표로 채운다.
      nickname: profile.nickname ?? profile.name ?? `e2e-${seedTag}`,
      email: profile.email,
      signature: SIGNATURE,
    },
  });
  expect(signed.status(), (await signed.text()).slice(0, 300)).toBeLessThan(300);

  for (const n of [1, 2]) {
    const res = await api.post(`${API}/boards/${extraBoardSlug}/posts`, {
      headers: { ...bearer(board.member_token), 'Content-Type': 'application/json' },
      data: { title: `[e2e948] 덧붙임 ${seedTag} ${n}`, content: `서명·IP·아래 목록을 재는 본문 ${n} 입니다.`, content_mode: 'text' },
    });
    expect(res.status(), (await res.text()).slice(0, 300)).toBeLessThan(300);
    postIds.push(Number((await res.json())?.data?.id));
  }
  expect(postIds.filter((id) => id > 0).length, '글 2개').toBe(2);
});

test.afterAll(async () => {
  const errors: unknown[] = [];
  for (const step of [
    async () => {
      if (extraBoardCreated) {
        const res = await api.delete(`${API}/admin/boards/${extraBoardSlug}`, { headers: bearer(adminToken) });
        expect(res.status(), '임시 덧붙임 게시판 삭제').toBeLessThan(300);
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
 * @scenario case=e2e_show_extras_signature_ip_sibling_list
 * @effects e2e_ip_child_fields_locked_until_toggle_on, e2e_show_renders_signature_masked_ip_sibling_list, e2e_show_extras_fit_mobile_width
 */
test('서명·IP·아래 목록을 켜면 글 보기에 함께 서고, 좁은 화면에서도 넘치지 않는다', async ({ browser }, testInfo) => {
  // 관리자 두 탭 조작 + 저장 + 비로그인 화면 두 폭까지 이어 간다 — 기본 30초로는 모자란다.
  test.setTimeout(240_000);
  const slug = extraBoardSlug;

  // ① 관리자 — 기본 탭(서명·IP) + 목록 탭(아래 목록) 켜고 저장
  const adminContext = await newProjectContext(browser, testInfo);
  const adminPage = await adminContext.newPage();
  try {
    await authenticatePage(adminPage, adminToken);
    await adminPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await adminPage.goto(`/admin/boards/${slug}/edit`);
    await adminPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });

    const basicTab = adminPage.getByRole('tab', { name: '기본 설정', exact: true });
    await basicTab.waitFor({ state: 'visible', timeout: 90_000 });
    await basicTab.click({ timeout: 30_000 });

    // IP 가 꺼져 있는 동안 자식 칸(자리 수·보여 줄 자리)은 잠겨 있다 — 속성과 시각을 함께 본다.
    const maskButton = adminPage.locator('#ip_view_mask_octets_select button').first();
    await expect(maskButton).toBeDisabled({ timeout: 30_000 });
    const lockedLabelCursor = await adminPage
      .locator('#field_ip_view_targets label')
      .first()
      .evaluate((el) => getComputedStyle(el).cursor);
    expect(lockedLabelCursor, '꺼진 대상 체크는 커서까지 잠긴 꼴이다').toBe('not-allowed');

    for (const id of ['#field_use_signature', '#field_use_ip_view']) {
      const toggle = adminPage.locator(`${id} [role="switch"]`).first();
      await expect(toggle).toBeVisible({ timeout: 20_000 });
      if ((await toggle.getAttribute('aria-checked')) !== 'true') {
        await toggle.click();
      }
    }
    // 켜면 자식 칸이 함께 풀린다.
    await expect(maskButton).toBeEnabled({ timeout: 20_000 });

    const listTab = adminPage.getByRole('tab', { name: '목록 설정', exact: true });
    await listTab.click({ timeout: 30_000 });
    const listToggle = adminPage.locator('#field_use_list_view [role="switch"]').first();
    await expect(listToggle).toBeVisible({ timeout: 20_000 });
    if ((await listToggle.getAttribute('aria-checked')) !== 'true') {
      await listToggle.click();
    }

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
  expect(boardAfter?.data?.use_signature, '서명 켜짐').toBe(true);
  expect(boardAfter?.data?.use_ip_view, 'IP 켜짐').toBe(true);
  expect(boardAfter?.data?.use_list_view, '아래 목록 켜짐').toBe(true);

  // ③ 비로그인 — 서명·마스킹 IP·아래 목록
  const guestContext = await newProjectContext(browser, testInfo);
  const guestPage = await guestContext.newPage();
  try {
    await guestPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await guestPage.goto(`/board/${slug}/${postIds[1]}`);
    await guestPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(guestPage);

    const signature = guestPage.locator('#post_author_signature');
    await expect(signature, '서명 블록이 선다').toBeVisible({ timeout: 30_000 });
    await expect(signature).toContainText('둘째 줄 서명입니다.');
    expect(
      await signature.evaluate((el) => getComputedStyle(el).whiteSpace),
      '서명은 줄바꿈만 살린다',
    ).toBe('pre-line');

    const bodyText = await guestPage.locator('body').innerText();
    const ips = bodyText.match(/\d{1,3}\.\d{1,3}\.[\d*]{1,3}\.[\d*]{1,3}/g) ?? [];
    expect(ips.length, '작성자 줄에 IP 가 보인다').toBeGreaterThan(0);
    for (const ip of ips) {
      expect(ip, '일반 사용자에게는 뒤 두 자리가 가려진다').toMatch(/^\d{1,3}\.\d{1,3}\.\*\.\*$/);
    }

    // 자리 — 글 머리 메타 줄이 아니라 **본문(서명까지) 아래 오른쪽 끝**이다(2026-12-05 결정).
    const ipNode = guestPage.locator('#post_ip_address');
    await expect(ipNode, '글쓴이 IP 줄이 선다').toBeVisible({ timeout: 30_000 });
    const place = await ipNode.evaluate((el) => {
      const own = el.getBoundingClientRect();
      const wrap = (el.parentElement as HTMLElement).getBoundingClientRect();

      return { right: own.right, top: own.top, wrapRight: wrap.right };
    });
    const signatureBottom = await signature.evaluate((el) => el.getBoundingClientRect().bottom);
    expect(place.top, 'IP 는 서명보다 아래에 온다').toBeGreaterThan(signatureBottom);
    expect(place.wrapRight - place.right, 'IP 는 담은 칸의 오른쪽 끝에 붙는다').toBeLessThan(4);

    const section = guestPage.locator('#sibling_list_section');
    await expect(section, '아래 목록이 선다').toBeVisible({ timeout: 30_000 });
    expect(await guestPage.locator('[id^="sibling_list_item_"]').count(), '글 2개가 행으로 선다').toBe(2);
    expect(await section.locator('[aria-current="page"]').count(), '지금 보는 글만 현재로 표시된다').toBe(1);
  } finally {
    await guestContext.close();
  }

  // ④ 폭 390 — 가로 넘침 0, 작성자 칸이 접힌다
  const mobileContext = await newProjectContext(browser, testInfo, { width: 390, height: 844 });
  const mobilePage = await mobileContext.newPage();
  try {
    await mobilePage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await mobilePage.goto(`/board/${slug}/${postIds[1]}`);
    await mobilePage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(mobilePage);
    await expect(mobilePage.locator('#sibling_list_item_0')).toBeVisible({ timeout: 30_000 });

    // 넘침은 **이 기능이 만든 것만** 센다 — 아래 목록 안의 어느 칸도 그 구획보다 넓지 않아야 한다.
    // 문서 전체 넘침은 머리 메뉴·배너 등 이 기능 밖 요소도 더해져, 그대로 재면 남의 결함을 이 spec 이 진다.
    const sectionOverflow = await mobilePage.locator('#sibling_list_section').evaluate((el) => {
      const section = el as HTMLElement;
      const widest = Array.from(section.querySelectorAll('*')).reduce(
        (max, node) => Math.max(max, (node as HTMLElement).getBoundingClientRect().width),
        0,
      );

      return Math.round(widest - section.getBoundingClientRect().width);
    });
    expect(sectionOverflow, '아래 목록 안에서 구획보다 넓은 칸이 없다').toBeLessThanOrEqual(1);

    const authorDisplay = await mobilePage
      .locator('#sibling_list_author_0')
      .evaluate((el) => getComputedStyle(el).display);
    expect(authorDisplay, '좁은 화면에서는 작성자 칸을 접는다').toBe('none');
  } finally {
    await mobileContext.close();
  }
});

/**
 * 계획서 §14 T10 의 「응답 변조」 두 변종. 구현·1·2차 회차에서 모두 「미측정(시간 제약)」으로 남아 있던
 * 자리다 — 대체 근거로 적어 둔 「화면이 서버 판정을 다시 하지 않는다(값의 유무만 본다)」는 **구조에 대한
 * 설명**이고, 그 구조가 실제로 그렇게 서는지는 재지 않았다.
 *
 * ① 아래 목록이 **꺼진** 게시판의 글 응답에서 `board.use_list_view` 만 참으로 바꿔 돌려준다 — 화면이
 *    그 값만 보고 목록을 받아 그리는지(서버가 다시 막지 않는지), 그러고도 콘솔 오류가 없는지.
 * ② 작성자 서명을 2000자로 바꿔 돌려준다 — 서명 블록이 제 구획을 넘지 않는지.
 *
 * 쓰기 요청은 가로채지 않는다(읽기 응답만 바꾼다) — DB 상태를 건드리지 않으므로 복구가 필요 없다.
 *
 * @scenario case=e2e_show_extras_signature_ip_sibling_list
 * @effects e2e_show_extras_tampered_list_flag_renders, e2e_show_extras_long_signature_fits
 */
test('응답을 바꿔 보내도 아래 목록이 서고 아주 긴 서명이 칸을 깨지 않는다', async ({ browser }, testInfo) => {
  test.setTimeout(240_000);

  const slug = extraBoardSlug;
  const postId = postIds[1];

  // 설정을 **꺼** 둔다 — 화면이 응답 값만 보고 그리는지 재려면 서버 쪽은 꺼져 있어야 한다.
  const off = await api.put(`${API}/admin/boards/${slug}`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: { use_list_view: false, use_signature: true },
  });
  expect(off.status(), (await off.text()).slice(0, 300)).toBeLessThan(300);

  const context = await newProjectContext(browser, testInfo);
  const page = await context.newPage();
  const consoleErrors: string[] = [];
  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });

  const LONG_SIGNATURE = '아주 긴 서명 '.repeat(200).slice(0, 2000);
  let tampered = false;
  const seenApiPaths: string[] = [];
  page.on('request', (req) => {
    const path = new URL(req.url()).pathname;
    if (path.includes('/sirsoft-board/boards/')) seenApiPaths.push(`${req.method()} ${path}`);
  });

  try {
    // 글 상세 **읽기** 응답만 바꾼다. 경로 끝을 고정한 정규식을 쓴다 — 넓은 글로브는 `/navigation`
    // 같은 하위 자원까지 들어와 이미 처리된 라우트에 다시 응답하려다 끊기고, 함수 matcher 는
    // 이 config 에서 한 번도 걸리지 않았다(2026-12-04 측정). 선례는 `admin/board-new-index` spec 이다.
    const detailPath = `${API}/boards/${slug}/posts/${postId}`;
    const DETAIL_API = new RegExp(`${API}/boards/${slug}/posts/${postId}(\\?|$)`);

    await page.route(DETAIL_API, async (route) => {
      if (route.request().method() !== 'GET') {
        await route.continue();

        return;
      }

      const response = await route.fetch();
      const body = await response.json();

      if (body?.data?.board) {
        body.data.board.use_list_view = true;
      }
      if (body?.data?.author) {
        body.data.author.signature = LONG_SIGNATURE;
      }
      tampered = true;

      await route.fulfill({ response, json: body });
    });

    await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    // 글 상세 응답이 **실제로 돌아올 때까지** 기다린 뒤에 센다 — 화면 틀이 선 시점(domcontentloaded)에는
    // 데이터소스 요청이 아직 나가지 않았을 수 있어, 바로 세면 가로채기가 걸리기 전에 0 으로 읽힌다.
    const detailResponse = page.waitForResponse(DETAIL_API, { timeout: 30_000 });
    await page.goto(`/board/${slug}/${postId}`);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await detailResponse;
    await dismissCookieBanner(page);

    // 가로채기가 실제로 걸렸는지 먼저 센다 — 걸리지 않았으면 아래 단정이 조용히 통과한다
    expect(tampered, `글 상세 응답을 실제로 바꿔 돌려줬다 (본 요청: ${seenApiPaths.join(' | ')} / 노린 경로: ${detailPath})`).toBe(true);

    // ① 설정은 꺼져 있는데 응답만 참이면 화면은 목록을 받아 그린다
    const section = page.locator('#sibling_list_section');
    await expect(section, '바꾼 응답만으로 아래 목록이 선다').toBeVisible({ timeout: 30_000 });
    expect(await page.locator('[id^="sibling_list_item_"]').count(), '목록 행이 있다').toBeGreaterThan(0);

    // ② 2000자 서명이 제 구획을 넘지 않는다
    const signature = page.locator('#post_author_signature');
    await expect(signature, '긴 서명 블록이 선다').toBeVisible({ timeout: 30_000 });
    const overflow = await signature.evaluate((el) => {
      const node = el as HTMLElement;
      const parent = node.parentElement as HTMLElement;

      return Math.round(node.getBoundingClientRect().width - parent.getBoundingClientRect().width);
    });
    expect(overflow, '서명 블록이 부모 구획보다 넓지 않다').toBeLessThanOrEqual(1);

    expect(consoleErrors.filter((t) => !/\/api\/auth\/user|401/.test(t)), '새 콘솔 오류').toEqual([]);
  } finally {
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await context.close();
  }
});
