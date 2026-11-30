/**
 * 회원 정보 공개 선택 — 비공개로 저장한 회원을 비로그인 방문자가 볼 때 (코어 7.2.2 · 기본 템플릿 1.4.2)
 *
 * 흐름:
 *  1) 회원(토큰 주인)이 `PUT /api/me` 로 `profile_public: false` 를 저장한다 — 마이페이지 수정 화면은 비밀번호 재확인을 거쳐야 열리는데
 *     발급 토큰 계정은 비밀번호를 알 수 없어, 저장은 화면과 같은 요청을 직접 보내고 결과는 마이페이지 보기 화면의 「비공개」 한 줄로 확인한다.
 *  2) 본인은 자기 공개 프로필을 전부 본다(본인 응답 is_private=false — 비공개 안내 없음).
 *  3) 다른 브라우저 컨텍스트(비로그인)에서 `/users/{uuid}` 는 이름과 「이 회원은 프로필을 공개하지 않았습니다」만 보이고, 통계·최근 글 칸이 없다.
 *     게시판 통계 요청은 403(profile_private)이고 화면에 오류 알림이 없다.
 *  4) 비로그인으로 그 회원의 글 보기 화면을 열면 작성자 이름은 누를 수 없는 글이고 [프로필 보기]·[작성 글] 메뉴 항목이 0 개다.
 *  5) 모바일 390 에서 비공개 프로필 화면이 가로로 넘치지 않는다.
 * 끝나면 원래 공개 여부로 되돌린다(재변경 기간이 0 이 아닌 사이트에서는 되돌리기가 422 로 거절될 수 있다 — 그때는 실패 메시지에 남는다).
 *
 * 개발 DB 에 쓰는 spec 이다(공개 여부 1건 저장 후 원복). 글을 새로 만들지 않는다 — 토큰 주인이 쓴 글이 없으면 4) 는 사유를 남기고 건너뛴다.
 *
 * 토큰: 기본은 `playwright:issue-token`, `G7_E2E_TOKEN` 이 있으면 그 토큰을 쓴다(실측 계정 재사용).
 * 시나리오 원장: tests/scenarios/mypage-profile-visibility-e2e.yaml
 */
import { test, expect, type APIRequestContext, type Page } from '@playwright/test';
import { issueToken, authenticatePage } from '../../../../../../tests/Playwright/fixtures/auth';

/** 비공개 안내 문구(ko, en) */
const PRIVATE_NOTICE = /이 회원은 프로필을 공개하지 않았습니다|This member has not made their profile public/;
/** 보기 화면의 공개 여부 「비공개」(ko, en) */
const PRIVATE_LABEL = /비공개|Private/;
/** 게시판 통계 API */
const STATS_ENDPOINT = /\/api\/modules\/sirsoft-board\/users\/[^/]+\/posts\/stats(\?|$)/;

/**
 * 토큰을 실은 API 요청 머리글을 만듭니다.
 *
 * @param token Sanctum 토큰
 * @returns 머리글
 */
function authHeaders(token: string): Record<string, string> {
  return { Accept: 'application/json', Authorization: `Bearer ${token}` };
}

/**
 * 토큰 주인의 본인 응답을 받습니다.
 *
 * @param request API 요청 컨텍스트
 * @param token Sanctum 토큰
 * @returns 본인 응답 data
 */
async function fetchMe(request: APIRequestContext, token: string): Promise<Record<string, any>> {
  const res = await request.get('/api/me', { headers: authHeaders(token) });
  expect(res.ok(), `GET /api/me ${res.status()}`).toBeTruthy();

  return (await res.json()).data;
}

/**
 * 공개 여부를 저장합니다(마이페이지 수정 화면의 저장과 같은 요청).
 *
 * @param request API 요청 컨텍스트
 * @param token Sanctum 토큰
 * @param value 공개 여부
 */
async function saveProfilePublic(request: APIRequestContext, token: string, value: boolean): Promise<void> {
  // 수정 화면처럼 필수 칸(이름, 이메일, 운영자가 필수로 둔 회원 항목)을 받은 값 그대로 함께 보낸다 — 공개 여부만 보내면 필수 검증이 422 로 막는다.
  const me = await (await request.get('/api/me', { headers: authHeaders(token) })).json();
  const data = {
    name: me.data?.name,
    email: me.data?.email,
    custom_fields: me.data?.custom_fields ?? {},
    profile_public: value,
  };
  const res = await request.put('/api/me', { headers: authHeaders(token), data });
  expect(res.status(), `PUT /api/me profile_public=${value}: ${await res.text()}`).toBe(200);
}

/**
 * 엔진 부팅(SPA)을 기다립니다.
 *
 * @param page Playwright 페이지
 */
async function waitForSpa(page: Page): Promise<void> {
  await page.waitForFunction(() => typeof (window as any).G7Core?.dispatch === 'function', null, { timeout: 30_000 });
}

test.describe('회원 정보 공개 선택 — 비공개 회원을 비로그인으로 보기', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(180_000);

  let token = '';
  let uuid = '';
  let name = '';
  let originalPublic = true;

  test.beforeAll(async ({ request }) => {
    token = process.env.G7_E2E_TOKEN || issueToken();
    const me = await fetchMe(request, token);
    uuid = me.uuid;
    name = me.display_name ?? me.name;
    originalPublic = me.profile_public !== false;
    await saveProfilePublic(request, token, false);
  });

  test.afterAll(async ({ request }) => {
    if (token) await saveProfilePublic(request, token, originalPublic);
  });

  // @scenario case=owner_saved_private
  // @effects profile_private_saved_and_owner_sees_all
  test('저장 뒤 본인 응답이 비공개이고, 마이페이지 보기 화면에 「비공개」, 본인 공개 프로필에는 안내가 없다', async ({ page, request }) => {
    const me = await fetchMe(request, token);
    expect(me.profile_public).toBe(false);

    await authenticatePage(page, token);
    await page.goto('/mypage/profile');
    await waitForSpa(page);
    await expect(page.locator('#profile_view_public')).toContainText(PRIVATE_LABEL, { timeout: 30_000 });

    await page.goto(`/users/${uuid}`);
    await waitForSpa(page);
    await expect(page.locator('h2', { hasText: name }).first()).toBeVisible({ timeout: 30_000 });
    await expect(page.locator('#user_profile_private_notice')).toHaveCount(0);
  });

  // @scenario case=guest_profile_private
  // @effects guest_sees_name_and_notice_only
  test('비로그인 컨텍스트의 공개 프로필은 이름과 비공개 안내만 보이고 통계 403 은 알림 없이 삼킨다', async ({ browser }) => {
    const context = await browser.newContext();
    const page = await context.newPage();
    const statsStatuses: number[] = [];
    page.on('response', (res) => {
      if (STATS_ENDPOINT.test(res.url())) statsStatuses.push(res.status());
    });

    await page.goto(`/users/${uuid}`);
    await waitForSpa(page);

    const notice = page.locator('#user_profile_private_notice');
    await expect(notice).toBeVisible({ timeout: 30_000 });
    await expect(notice).toContainText(name);
    await expect(notice).toContainText(PRIVATE_NOTICE);
    await expect(page.locator('#user_profile_post_stats')).toHaveCount(0);
    await expect(page.locator('#user_profile_recent_posts')).toHaveCount(0);
    await expect(page.locator('#user_profile_recent_posts_empty')).toHaveCount(0);
    await expect(page.locator('#user_profile_fields')).toHaveCount(0);

    // 게시판이 켜진 사이트면 통계 요청이 403 이다(꺼졌으면 요청 자체가 없다). 어느 쪽이든 오류 알림은 없다
    await page.waitForLoadState('networkidle');
    expect(statsStatuses.every((s) => s === 403), `통계 응답 ${statsStatuses.join(',')}`).toBe(true);
    await expect(page.getByRole('alert').filter({ hasText: /403|profile_private|권한|Forbidden/ })).toHaveCount(0);

    // 작성 글 화면도 안내만
    await page.goto(`/users/${uuid}/posts`);
    await expect(page.locator('#user_posts_private_notice')).toContainText(PRIVATE_NOTICE, { timeout: 30_000 });

    await context.close();
  });

  // @scenario case=guest_board_author_menu
  // @effects guest_author_menu_has_no_profile_links
  test('비로그인으로 그 회원의 글을 열면 작성자 이름 메뉴에 [프로필 보기]·[작성 글] 이 없다', async ({ browser, request }) => {
    // 토큰 주인이 쓴 글 하나(본인은 403 이 아니다)
    const res = await request.get(`/api/modules/sirsoft-board/users/${uuid}/posts?per_page=1`, { headers: authHeaders(token) });
    const post = res.ok() ? (await res.json())?.data?.data?.[0] : undefined;
    test.skip(!post?.board_slug || !post?.id, '토큰 주인이 쓴 게시글이 없다(또는 게시판 모듈 꺼짐) — 이 spec 은 글을 만들지 않는다');

    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(`/board/${post.board_slug}/${post.id}`);
    await waitForSpa(page);

    const plainName = page.getByTestId('userinfo-name-private').filter({ hasText: name }).first();
    await expect(plainName).toBeVisible({ timeout: 30_000 });
    // 누를 수 없는 글이다 — 눌러도 메뉴가 열리지 않는다
    await plainName.click();
    await expect(page.getByTestId('author-dropdown-menu')).toHaveCount(0);
    await expect(page.getByTestId('menu-item-view_profile')).toHaveCount(0);
    await expect(page.getByTestId('menu-item-view_posts')).toHaveCount(0);

    await context.close();
  });

  // @scenario case=guest_mobile_390
  // @effects guest_sees_name_and_notice_only
  test('모바일 390 에서 비공개 프로필 화면이 가로로 넘치지 않고 안내가 보인다', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    const page = await context.newPage();

    await page.goto(`/users/${uuid}`);
    await waitForSpa(page);

    const notice = page.locator('#user_profile_private_notice');
    await expect(notice).toBeVisible({ timeout: 30_000 });
    await expect(notice).toContainText(PRIVATE_NOTICE);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, '가로 넘침(px)').toBeLessThanOrEqual(0);
    const box = await notice.boundingBox();
    expect(box && box.x >= 0 && box.x + box.width <= 390, `안내 위치 ${JSON.stringify(box)}`).toBe(true);

    await context.close();
  });
});
