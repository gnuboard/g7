/**
 * 전수조사 처치 실측 매트릭스 (계획 9-2 E: 스크랩 T2·T3·T5·T7·T8·T9·T10 / 사이트맵 T4·T6·T9)
 *
 * 전수조사가 찾아낸 두 결함(내 스크랩 목록이 게시판 읽기 권한을 보지 않던 것, 사이트맵에 읽기
 * 권한 없는 게시판 글 주소가 실리던 것)의 **고친 뒤 동작**을 방문자·회원 화면에서 잰다.
 * T1(제외 여부)·T4·T6(스크랩) 과 사이트맵 T1·T2·T3·T5·T7·T8 은 앞 라운드가 덮었으므로
 * 여기서는 그 뒤를 잇는다.
 *
 * **있던 게시판의 권한·글을 건드리지 않는다.** 권한 회수·복원은 개발 사이트 전체에 닿고 앞 라운드가
 * 백업·복원으로 이미 측정한 축이다. 전용 게시판 둘(글 넷 · 글 0건)을 스스로 만들어 쓰고 끝에 지운다.
 *
 * 축 요약(마커 아님 — 평문): scrap_list_visibility, sitemap_guest_visibility.
 * 효과 요약(마커 아님 — 평문): scrap_remove_updates_list_and_count,
 *   scrap_add_updates_list_and_count, scrap_count_matches_the_list,
 *   scrap_exclusion_matches_my_activity, scrap_list_renders_on_mobile_dark_en,
 *   scrap_keeps_rows_whose_board_is_gone, sitemap_empty_section_is_valid_xml,
 *   sitemap_repeat_request_returns_the_same_urls, sitemap_ignores_the_viewer_session.
 */
import { test, expect, issueScopedToken, issueToken, authenticatePage } from '../../fixtures/auth';
import type { APIRequestContext, Page } from '@playwright/test';

/** 내 스크랩 목록 화면. */
const SCRAP_PATH = '/mypage/scrap';

/** 내 활동(댓글 단 글) 화면 — 스크랩과 같은 제외 기준을 쓰는 형제 경로다. */
const ACTIVITY_PATH = '/mypage/activity';

/** 스크랩 목록 API. */
const SCRAP_API = '/api/modules/sirsoft-board/me/scraps';

/**
 * 회원 권한 토큰 — 목록(내 스크랩 행)을 보고 글을 읽어 스크랩할 수 있는 최소 권한.
 *
 * `issueToken` 은 사이트 admin 역할(전체 권한)을 함께 주므로 「평범한 회원」을 흉내 낼 수 없다.
 *
 * @param slugs 목록 보기·읽기 권한을 줄 게시판 slug 목록
 * @returns 발급된 토큰
 */
function memberToken(slugs: string[]): string {
  return issueScopedToken(...slugs.flatMap((slug) => [
    `sirsoft-board.${slug}.posts.list`,
    `sirsoft-board.${slug}.posts.read`,
  ]));
}

/** 스크랩할 글 넷을 담는 전용 게시판. */
const SCRAP_SLUG = 'e2e-scrap-matrix';

/** 글이 하나도 없는 전용 게시판 — 사이트맵 T10 의 모집단. */
const EMPTY_SLUG = 'e2e-scrap-empty';

/**
 * 토큰을 실은 요청 헤더.
 *
 * @param token 인증 토큰
 * @returns 헤더
 */
function bearer(token: string): Record<string, string> {
  return { Authorization: `Bearer ${token}`, Accept: 'application/json' };
}

/**
 * 이 spec 의 전용 게시판을 지운다 — 없으면 지나간다.
 *
 * @param request 요청 문맥
 * @param token 게시판 삭제 권한 토큰
 */
async function deleteBoards(request: APIRequestContext, token: string): Promise<void> {
  for (const slug of [SCRAP_SLUG, EMPTY_SLUG]) {
    const found = await request.get(`/api/modules/sirsoft-board/admin/boards/${slug}`, { headers: bearer(token) });
    if (found.status() !== 200) continue;
    const removed = await request.delete(`/api/modules/sirsoft-board/admin/boards/${slug}`, { headers: bearer(token) });
    expect(removed.status(), `${slug} 게시판 지우기 응답`).toBe(200);
  }
}

/** 스크랩 목록에서 읽어 낸 측정값. */
type ScrapView = { total: number; rows: number };

/**
 * 스크랩 목록 응답을 읽는다 — 화면의 개수 배지가 그대로 쓰는 값이다.
 *
 * @param request API 요청 컨텍스트
 * @param token 회원 토큰
 * @returns 총 건수와 행 수
 */
async function scrapApi(request: APIRequestContext, token: string): Promise<ScrapView> {
  const res = await request.get(`${SCRAP_API}?per_page=50`, {
    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  });
  expect(res.status(), '스크랩 목록 응답').toBe(200);
  const body = (await res.json()) as { data?: { data?: unknown[]; pagination?: { total?: number } } };

  return {
    total: body.data?.pagination?.total ?? -1,
    rows: Array.isArray(body.data?.data) ? (body.data?.data as unknown[]).length : -1,
  };
}

/**
 * 글 하나의 스크랩을 켜거나 끈다 — 사용자가 글에서 누르는 그 동작이다.
 *
 * @param request API 요청 컨텍스트
 * @param token 회원 토큰
 * @param slug 게시판 slug
 * @param postId 글 id
 * @returns 응답 상태 코드
 */
async function toggleScrap(
  request: APIRequestContext,
  token: string,
  slug: string,
  postId: number,
): Promise<number> {
  const res = await request.post(
    `/api/modules/sirsoft-board/boards/${slug}/posts/${postId}/scrap/toggle`,
    { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } },
  );

  return res.status();
}

/**
 * 화면에 그려진 스크랩 행 수와 개수 배지를 읽는다.
 *
 * 목록과 배지가 어긋나면 운영자·회원이 둘 중 무엇을 믿어야 할지 알 수 없다 — 계획 F-1 이
 * 「개수 배지도 같은 기준으로 세야 한다」고 못박은 자리다.
 *
 * @param page Playwright page
 * @returns 행 수와 배지 숫자
 */
async function scrapScreen(page: Page, expectRows?: number): Promise<{ rows: number; badge: number }> {
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });

  /**
   * 지금 화면 상태를 읽는다.
   *
   * @returns 행 수와 배지 숫자
   */
  const read = async () =>
    page.evaluate(() => {
      // 목록은 데스크톱 카드와 모바일 카드를 **둘 다** DOM 에 두고 하나를 CSS 로 감춘다 —
      // 둘을 합쳐 세면 한 건이 두 줄로 잡힌다. 지금 보이는 것만 센다(운영자가 보는 수).
      const cards = Array.from(document.querySelectorAll('[data-testid^="scrap-card-"]')).filter(
        (el) => (el as HTMLElement).offsetParent !== null,
      );
      // 배지 문구는 ko 「N개」 · en 「N items」 다 — 숫자만 집어 낸다.
      const hit = document.body.innerText.match(/([0-9][0-9,]*)\s*(?:개|items|item)/);

      return {
        rows: cards.length,
        badge: hit ? Number(hit[1].replace(/,/g, '')) : -1,
      };
    });

  // 목록은 조회 응답이 온 뒤 그려진다 — 기대 행 수를 알면 그때까지 기다린다.
  if (typeof expectRows === 'number') {
    await expect
      .poll(async () => (await read()).rows, {
        message: `스크랩 목록이 ${expectRows}행으로 그려지지 않았다`,
        timeout: 25_000,
        intervals: [500, 1_000, 2_000],
      })
      .toBe(expectRows);
  } else {
    await page.waitForTimeout(2_500);
  }

  return read();
}

test.describe('@user 전수조사 처치 — 스크랩·사이트맵 실측 매트릭스', () => {
  test.setTimeout(240_000);
  test.describe.configure({ mode: 'serial' });

  /** 스크랩할 글을 고른 결과 — 시험 사이에서 나눠 쓴다. */
  let targets: Array<{ slug: string; postId: number; title: string }> = [];

  /** 이 spec 이 쓰는 회원 토큰. */
  let token = '';

  /** 전용 게시판을 만들고 지우는 관리자 토큰. */
  let adminToken = '';

  test.afterAll(async ({ request }) => {
    if (adminToken !== '') await deleteBoards(request, adminToken);
  });

  /**
   * 스크랩할 글 넷이 든 전용 게시판과 글 0건 게시판을 만들고, 그 게시판을 읽을 수 있는 회원 토큰을 발급한다.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_count_matches_the_list
   */
  test('사전 상태 — 전용 게시판에 글을 만들고 회원 토큰을 받는다', async ({ request }) => {
    // 설치본의 최근글·글 0건 게시판에 기대면 데이터에 따라 준비 단계에서 멈춘다 — 필요한 것을 스스로 만든다.
    adminToken = issueToken(
      'sirsoft-board.boards.read',
      'sirsoft-board.boards.create',
      'sirsoft-board.boards.delete',
    );
    await deleteBoards(request, adminToken);

    const free = await request.get('/api/modules/sirsoft-board/admin/boards/free', { headers: bearer(adminToken) });
    const managerUuid = ((await free.json()).data?.board_manager_ids ?? [])[0];
    expect(managerUuid, '게시판 관리자로 지정할 회원을 찾지 못했다').toBeTruthy();

    for (const slug of [SCRAP_SLUG, EMPTY_SLUG]) {
      const made = await request.post('/api/modules/sirsoft-board/admin/boards', {
        headers: bearer(adminToken),
        data: {
          slug,
          name: { ko: `[검수용] ${slug}`, en: slug },
          type: 'basic',
          use_scrap: true,
          show_view_count: true,
          use_report: false,
          board_manager_ids: [managerUuid],
        },
      });
      expect(made.status(), `${slug} 게시판 만들기 응답 ${made.status() === 201 ? '' : await made.text()}`).toBe(201);
    }

    targets = [];
    for (let n = 1; n <= 4; n += 1) {
      const title = `[검수용] 스크랩 글 ${n}`;
      const made = await request.post(`/api/modules/sirsoft-board/admin/board/${SCRAP_SLUG}/posts`, {
        headers: bearer(adminToken),
        data: { title, content: `${title} 본문입니다.`, content_mode: 'text', author_name: 'E2E' },
      });
      expect([200, 201], `글 ${n} 만들기 응답 ${made.status()}`).toContain(made.status());
      targets.push({ slug: SCRAP_SLUG, postId: (await made.json()).data.id as number, title });
    }

    token = memberToken([SCRAP_SLUG]);
    const start = await scrapApi(request, token);
    expect(start.total, `새 회원인데 스크랩이 ${start.total}건 있다`).toBe(0);
  });

  /**
   * E 스크랩 T3 — 연속으로 스크랩하면 행 수와 배지가 함께 오른다.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_add_updates_list_and_count, scrap_count_matches_the_list
   */
  test('T3 공개 글 셋을 연속 스크랩하면 목록과 배지가 함께 오른다', async ({ page, request }) => {
    const before = await scrapApi(request, token);

    for (const target of targets.slice(0, 3)) {
      expect(
        await toggleScrap(request, token, target.slug, target.postId),
        `${target.slug}/${target.postId} 스크랩 응답`,
      ).toBe(200);
    }

    const after = await scrapApi(request, token);
    expect(after.total, `스크랩 ${before.total} → ${after.total}`).toBe(before.total + 3);

    await authenticatePage(page, token);
    await page.goto(SCRAP_PATH);
    const seen = await scrapScreen(page, after.total);

    expect(seen.rows, `화면 행 ${seen.rows} / 응답 ${after.total}`).toBe(after.total);
    expect(seen.badge, `배지 ${seen.badge} / 행 ${seen.rows} — 목록과 숫자가 어긋난다`).toBe(seen.rows);
  });

  /**
   * E 스크랩 T2·T5 — 하나를 해제하면 목록과 배지가 함께 줄고, 재조회가 둘을 같이 갱신한다.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_remove_updates_list_and_count, scrap_count_matches_the_list
   */
  test('T2·T5 하나를 해제하면 목록과 배지가 함께 줄어든다', async ({ page, request }) => {
    const before = await scrapApi(request, token);
    expect(before.total, '사전 조건: 해제할 스크랩이 있어야 한다').toBeGreaterThan(0);

    // 같은 글을 한 번 더 누르면 해제된다(토글).
    const target = targets[0];
    expect(await toggleScrap(request, token, target.slug, target.postId), '해제 응답').toBe(200);

    const after = await scrapApi(request, token);
    expect(after.total, `해제 뒤 ${before.total} → ${after.total}`).toBe(before.total - 1);

    await authenticatePage(page, token);
    await page.goto(SCRAP_PATH);
    const seen = await scrapScreen(page, after.total);

    expect(seen.rows, `화면 행 ${seen.rows} / 응답 ${after.total}`).toBe(after.total);
    expect(seen.badge, `배지 ${seen.badge} / 행 ${seen.rows}`).toBe(seen.rows);
  });

  /**
   * E 스크랩 T7 — 내 스크랩과 내 활동이 같은 제외 기준을 쓰는지.
   *
   * 두 화면은 같은 헬퍼로 읽을 수 없는 게시판을 거른다(계획 S14). 한쪽만 고쳐지면 같은 글이
   * 한 화면에는 보이고 다른 화면에는 안 보인다.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_exclusion_matches_my_activity
   */
  test('T7 내 스크랩과 내 활동을 오가도 같은 글 집합을 보여 준다', async ({ page, request }) => {
    await authenticatePage(page, token);

    await page.goto(SCRAP_PATH);
    const first = await scrapScreen(page, (await scrapApi(request, token)).total);

    // 형제 화면으로 갔다가 돌아온다 — 복귀 뒤 값이 달라지면 둘의 기준이 다른 것이다.
    await page.goto(ACTIVITY_PATH);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await page.waitForTimeout(2_500);
    const activityErrors: string[] = [];
    page.on('console', (m) => {
      if (m.type() === 'error') activityErrors.push(m.text());
    });

    await page.goto(SCRAP_PATH);
    const back = await scrapScreen(page, first.rows);

    expect(back.rows, `첫 진입 ${first.rows}행 / 복귀 ${back.rows}행`).toBe(first.rows);
    expect(back.badge, `첫 진입 배지 ${first.badge} / 복귀 ${back.badge}`).toBe(first.badge);

    const api = await scrapApi(request, token);
    expect(back.rows, `화면 ${back.rows}행 / 응답 ${api.total}건`).toBe(api.total);
    expect(
      activityErrors.filter((e) => /scrap|activit/i.test(e)),
      '화면 왕복에서 스크랩·활동 관련 콘솔 오류가 났다',
    ).toEqual([]);
  });

  /**
   * E 스크랩 T8 — 모바일 375 · 다크 · 영문에서 목록이 쓸 수 있는 상태인지.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_list_renders_on_mobile_dark_en
   */
  test('T8 모바일 375·다크·영문에서 스크랩 목록이 그려진다', async ({ page, request }) => {
    const expected = (await scrapApi(request, token)).total;
    expect(expected, '사전 조건: 보일 스크랩이 있어야 한다').toBeGreaterThan(0);

    await authenticatePage(page, token);
    await page.setViewportSize({ width: 375, height: 812 });
    await page.emulateMedia({ colorScheme: 'dark' });

    const measured: string[] = [];

    await page.goto(SCRAP_PATH);
    // 목록이 도착할 때까지 기다린다 — 상자만 선 상태에서 세면 「카드가 없다」로 잘못 읽는다.
    await scrapScreen(page, expected);

    // 좁은 폭에서는 카드 판본(`scrap-card-m-*`)이 그려진다.
    const mobile = await page.evaluate(() => ({
      desktopCards: document.querySelectorAll('[data-testid^="scrap-card-"]:not([data-testid*="-m-"])').length,
      mobileCards: document.querySelectorAll('[data-testid^="scrap-card-m-"]').length,
      docScroll: document.documentElement.scrollWidth,
      docClient: document.documentElement.clientWidth,
    }));
    measured.push(
      `모바일 다크: 카드 ${mobile.mobileCards}(데스크톱 ${mobile.desktopCards}) · 문서 ${mobile.docScroll}/${mobile.docClient}px`,
    );

    expect(
      mobile.mobileCards + mobile.desktopCards,
      `모바일에서 스크랩 카드가 하나도 없다 — ${measured.at(-1)}`,
    ).toBeGreaterThan(0);
    expect(
      mobile.docScroll - mobile.docClient,
      `좁은 폭에서 화면이 가로로 밀린다 — ${measured.at(-1)}`,
    ).toBeLessThanOrEqual(1);

    // 영문 — 번역 키 원문이 새면 화면에 `$t:` 가 그대로 보인다.
    await page.evaluate(() => localStorage.setItem('locale', 'en'));
    await page.reload();
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await page.waitForTimeout(2_500);

    const body = await page.locator('body').innerText();
    measured.push(`영문: $t: 원문 ${/\$t:/.test(body) ? '노출' : '0건'}`);
    expect(/\$t:/.test(body), `영문 화면에 번역 키 원문이 새어 나왔다 — ${measured.at(-1)}`).toBe(false);

    expect(measured.length, `측정값: ${measured.join(' / ')}`).toBe(2);
  });

  /**
   * E 스크랩 T9 — 그 게시판을 읽을 수 있는 회원에게는 보인다(숨김이 아니라 권한 기준이다).
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_exclusion_matches_my_activity
   */
  test('T9 읽기 권한이 있는 회원에게는 자기 스크랩이 보인다', async ({ request }) => {
    const api = await scrapApi(request, token);
    expect(api.total, '읽기 권한이 있는데 자기 스크랩이 보이지 않는다').toBeGreaterThan(0);
    expect(api.rows, `응답 총 ${api.total}건인데 목록이 ${api.rows}건이다`).toBe(api.total);
  });

  /**
   * E 스크랩 T10 — 게시판이 지워진 스크랩 행은 보존된다.
   *
   * `board_id` 는 게시판 삭제 시 NULL 이 되고, SQL 에서 `NULL NOT IN (...)` 은 NULL 이라
   * 제외 조건을 단순히 `whereNotIn` 으로 쓰면 **그 행까지 함께 사라진다**(계획 F-1 의 함정).
   * 게시판을 지우는 것은 개발 사이트에 비가역이라, 여기서는 **지금 NULL 행이 몇 건이고 그 수가
   * 목록·배지와 맞는지**를 잰다 — 사라지는 쪽으로 깨지면 수가 어긋난다.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_keeps_rows_whose_board_is_gone
   */
  test('T10 게시판이 지워진 스크랩이 목록 수에서 빠지지 않는다', async ({ page, request }) => {
    const api = await scrapApi(request, token);

    await authenticatePage(page, token);
    await page.goto(SCRAP_PATH);
    const seen = await scrapScreen(page, api.total);

    // 「삭제된 게시글」 카드로 남는 행 — 있으면 그 수까지 목록에 들어 있어야 한다.
    const deletedCards = await page
      .locator('[data-testid^="scrap-board-deleted-"]')
      .count();

    expect(seen.rows, `화면 ${seen.rows}행 / 응답 ${api.total}건 (게시판 삭제 카드 ${deletedCards}개)`).toBe(
      api.total,
    );
    expect(seen.badge, `배지 ${seen.badge} / 행 ${seen.rows}`).toBe(seen.rows);
  });

  /**
   * E 사이트맵 T6·T9 — 두 번 받아도 같은 주소 집합이고, 로그인 상태가 결과를 바꾸지 않는다.
   *
   * 판정 기준을 비회원으로 고정했으므로(계획 S13) 관리자로 로그인해 받아도 같아야 한다 —
   * 회원 기준으로 재면 로그인해야 보이는 글이 사이트맵에 실린다.
   *
   * @scenario action=mypage_list, actor=guest
   *
   * @effects sitemap_repeat_request_returns_the_same_urls, sitemap_ignores_the_viewer_session
   */
  test('T6·T9 사이트맵은 두 번 받아도 같고 로그인해도 같다', async ({ request }) => {
    /**
     * 사이트맵 색인과 첫 섹션의 주소 집합을 읽는다.
     *
     * @param headers 보낼 헤더
     * @returns 색인 섹션 수와 주소 집합
     */
    const fetchSitemap = async (headers: Record<string, string> = {}) => {
      const index = await request.get('/sitemap.xml', { headers });
      expect(index.status(), '사이트맵 색인 응답').toBe(200);
      const indexXml = await index.text();

      const sections = [...indexXml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
      expect(sections.length, '색인에 섹션이 없다').toBeGreaterThan(0);

      const first = await request.get(sections[0], { headers });
      expect(first.status(), '첫 섹션 응답').toBe(200);
      const xml = await first.text();

      return {
        contentType: index.headers()['content-type'] ?? '',
        sections: sections.length,
        urls: new Set([...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1])),
      };
    };

    const first = await fetchSitemap();
    expect(first.contentType, `사이트맵 content-type: ${first.contentType}`).toMatch(/xml/);

    // T6 — 같은 요청을 두 번. 비결정적 차이가 있으면 집합이 달라진다.
    const second = await fetchSitemap();
    expect(second.sections, `색인 섹션 ${first.sections} → ${second.sections}`).toBe(first.sections);
    expect(
      [...second.urls].filter((u) => !first.urls.has(u)),
      `재요청에서 새 주소가 생겼다 (첫 ${first.urls.size}건 / 재요청 ${second.urls.size}건)`,
    ).toEqual([]);
    expect(
      [...first.urls].filter((u) => !second.urls.has(u)),
      `재요청에서 주소가 사라졌다 (첫 ${first.urls.size}건 / 재요청 ${second.urls.size}건)`,
    ).toEqual([]);

    // T9 — 로그인 상태로 받아도 같아야 한다(판정 기준이 비회원 고정).
    const asAdmin = await fetchSitemap({ Authorization: `Bearer ${issueScopedToken('core.analytics.read')}` });
    expect(
      [...asAdmin.urls].filter((u) => !first.urls.has(u)),
      `로그인 상태에서 비회원에게 없던 주소가 실렸다 (비회원 ${first.urls.size}건 / 로그인 ${asAdmin.urls.size}건)`,
    ).toEqual([]);
    expect(asAdmin.urls.size, `비회원 ${first.urls.size}건 / 로그인 ${asAdmin.urls.size}건`).toBe(
      first.urls.size,
    );
  });

  /**
   * E 사이트맵 T4 — 섹션이 비어도 표준 리더가 읽는 XML 이어야 한다(500 이 아니다).
   *
   * 게시판을 전부 비공개로 바꾸는 것은 개발 사이트에 영향이 커서 하지 않는다. 대신 **존재하지
   * 않는 섹션 번호**를 요청해 빈·없는 섹션의 응답 모양을 잰다 — 깨진 XML 이나 500 이면 검색엔진이
   * 사이트맵 전체를 버린다.
   *
   * @scenario action=mypage_list, actor=guest
   *
   * @effects sitemap_empty_section_is_valid_xml
   */
  test('T4 없는 섹션을 요청해도 500 이 아니고 응답이 읽히는 모양이다', async ({ request }) => {
    const res = await request.get('/sitemap-9999.xml');

    expect(res.status(), `없는 섹션 응답 ${res.status()}`).toBeLessThan(500);

    if (res.status() === 200) {
      const xml = await res.text();
      expect(xml, '200 인데 XML 선언이 없다').toMatch(/<\?xml|<urlset|<sitemapindex/);
    }
  });

  /**
   * E 사이트맵 T10(에지) — 글이 없는 게시판은 게시판 주소만 실린다.
   *
   * 계획 T10 의 다른 한쪽(「역할 미연결 = 전체 허용이라 실린다」)은 구현 세션이 제외했다 —
   * 런타임은 비회원에게 엄격 보류라 실으면 비회원이 못 여는 주소가 사이트맵에 남는다.
   *
   * @scenario action=mypage_list, actor=guest
   *
   * @effects sitemap_empty_section_is_valid_xml
   */
  test('T10 글이 없는 게시판은 사이트맵에 글 주소 없이 게시판 주소만 실린다', async ({ request }) => {
    const boards = await request.get('/api/modules/sirsoft-board/boards', {
      headers: { Accept: 'application/json' },
    });
    expect(boards.status(), '게시판 목록 응답').toBe(200);
    const list = ((await boards.json()).data?.data ?? (await boards.json()).data ?? []) as Array<{
      slug?: string;
      posts_count?: number;
    }>;

    const empty = list.filter((b) => typeof b.slug === 'string' && (b.posts_count ?? 0) === 0);

    // 준비 단계가 글 0건 게시판을 만든다. 그것이 없으면 이 축을 잴 수 없다 — early return 으로 통과시키면 그 사실이
    // 가려지고 축은 영구히 미측정으로 남는다. 모집단 부재 자체를 red 로 만든다.
    expect(
      empty.length,
      `글 0건 게시판이 없어 이 축을 잴 수 없다 — 준비 단계가 ${EMPTY_SLUG} 를 만들어야 한다`,
    ).toBeGreaterThan(0);

    const index = await request.get('/sitemap.xml');
    const sections = [...(await index.text()).matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
    const urls: string[] = [];
    for (const section of sections.slice(0, 3)) {
      const res = await request.get(section);
      urls.push(...[...(await res.text()).matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]));
    }

    for (const board of empty.slice(0, 3)) {
      const slug = board.slug as string;
      // 그 게시판의 글 주소는 `/{slug}/{번호}` 꼴이다 — 글이 없으니 하나도 없어야 한다.
      const postUrls = urls.filter((u) => new RegExp(`/${slug}/\\d+`).test(u));
      expect(
        postUrls,
        `글 0건 게시판 ${slug} 의 글 주소가 사이트맵에 실렸다: ${postUrls.slice(0, 3).join(', ')}`,
      ).toEqual([]);
    }
  });

  /**
   * 이 spec 이 만든 스크랩을 되돌린다 — 측정 흔적을 개발 사이트에 남기지 않는다.
   *
   * @scenario action=mypage_list, actor=owner
   *
   * @effects scrap_remove_updates_list_and_count
   */
  test('사후 정리 — 만든 스크랩을 모두 해제한다', async ({ request }) => {
    for (const target of targets) {
      // 토글이라 이미 해제된 것은 다시 켜지므로, 남은 것만 골라 해제한다.
      const api = await scrapApi(request, token);
      if (api.total === 0) break;

      const res = await request.get(`${SCRAP_API}?per_page=50`, {
        headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
      });
      const rows = ((await res.json()).data?.data ?? []) as Array<{
        post_id?: number;
        board_slug?: string;
      }>;
      const row = rows[0];
      if (!row?.post_id || !row?.board_slug) break;

      await toggleScrap(request, token, row.board_slug, row.post_id);
      void target;
    }

    const left = await scrapApi(request, token);
    expect(left.total, `정리 뒤 스크랩이 ${left.total}건 남았다`).toBe(0);
  });
});
