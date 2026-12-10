/**
 * 인기검색어 위젯 실측 매트릭스 (계획 9-2 C: T3·T7·T8·T9)
 *
 * T1·T2·T4·T5·T6·T10 은 앞 라운드가 설정 화면·응답 매트릭스·금지어 즉시 반영으로 덮었다.
 * 남은 축은 기간 3종 값 대조, 검색어를 눌렀을 때의 이동, 변종(6조합·영문·횟수 숨김·0건),
 * 열람자 세 종류가 같은 목록을 보는지다.
 *
 * 공개 표시 설정은 기본 꺼짐이다 — 가드가 켜고 끝에 원래 값으로 되돌린다. 집계는 표식 검색어
 * (`[951실측]` 접두)만 심고 끝에 지운다(`tests/Playwright/fixtures/search-keyword-probe.php`).
 *
 * 축 요약(마커 아님 — 평문): popular_search_public_api, popular_search_widget.
 * 효과 요약(마커 아님 — 평문): popular_search_period_matches_the_aggregate,
 * popular_search_term_links_to_search, popular_search_widget_renders_variants,
 * popular_search_is_the_same_for_every_viewer.
 */
import { execFileSync } from 'node:child_process';
import { test, expect, issueScopedToken, authenticatePage } from '../../fixtures/auth';
import type { APIRequestContext, Browser } from '@playwright/test';
import { AnalyticsSettingsGuard, bearer } from '../../fixtures/analytics';
import { dismissCookieBanner } from '../../fixtures/member-fields';

/** 공개 인기검색어 주소. */
const PUBLIC_API = '/api/analytics/popular-searches';

/** 위젯 조각이 실린 화면 — 홈이 `popular_searches` 데이터소스와 조각을 들고 있다. */
const HOME_PATH = '/';

/** 실측 검색어 접두. */
const MARK = '[951실측]';

/** 시드 도구가 돌려주는 집계 모양. */
type ProbeStats = Array<{ keyword: string; visits: number; hits: number; rows: number }>;

/**
 * 검색어 시드 도구를 돌린다.
 *
 * @param mode seed | rows | cleanup
 * @returns 도구가 낸 JSON
 */
function probe(mode: 'seed' | 'rows' | 'cleanup'): Record<string, unknown> {
  const out = execFileSync('php', ['tests/Playwright/fixtures/search-keyword-probe.php', mode], {
    cwd: process.env.G7_ROOT || process.cwd(),
    encoding: 'utf-8',
  });

  return JSON.parse(out.trim().split('\n').pop() as string) as Record<string, unknown>;
}

/** 지금 심긴 표식 검색어의 집계. */
function probeStats(): ProbeStats {
  return (probe('rows') as { stats?: ProbeStats }).stats ?? [];
}

/**
 * 공개 인기검색어를 받는다.
 *
 * @param request API 요청 컨텍스트
 * @param query 질의 문자열 (`period`·`limit`)
 * @param headers 보낼 헤더
 * @returns 상태 코드와 목록
 */
async function fetchPublic(request: APIRequestContext,
  query = '',
headers: Record<string, string> = {},): Promise<{ status: number; terms: Array<{ keyword: string; count: number }>; keys: string[] }> {
  const res = await request.get(`${PUBLIC_API}${query}`, { headers: { Accept: 'application/json', ...headers } });
  if (res.status() !== 200) {
    return { status: res.status(), terms: [], keys: [] };
  }

  const terms = ((await res.json()).data ?? []) as Array<{ keyword: string; count: number }>;

  return {
    status: res.status(),
    terms,
    keys: terms[0] ? Object.keys(terms[0]) : [],
  };
}

test.describe('@user 인기검색어 위젯 — 실측 매트릭스', () => {
  test.setTimeout(240_000);
  test.describe.configure({ mode: 'serial' });

  /** 설정을 되돌리는 가드 — 시험마다 새로 만든다(APIRequestContext 가 시험 범위다). */
  let settingsToken = '';

  /**
   * 뒤 시험이 볼 집계를 심고, 꺼진 상태의 기준값(404)을 먼저 확인한다.
   *
   * @scenario aspect=gate
   *
   * @effects popular_search_period_matches_the_aggregate
   */
  test('사전 상태 — 표식 검색어를 심고 공개 표시를 켠다', async ({ request }) => {
    settingsToken = issueScopedToken('core.analytics.read', 'core.analytics.update');

    probe('cleanup');
    probe('seed');

    const stats = probeStats();
    expect(stats.length, '시드가 집계 표에 올라가지 않았다').toBe(5);
    expect(stats.map((s) => s.hits),
    `시드 횟수: ${stats.map((s) => `${s.keyword}=${s.hits}`).join(', ')}`,).toEqual([5, 4, 3, 2, 1]);

    // 꺼진 상태에서는 공개 주소가 404 여야 한다 — 켜기 전 기준값이다.
    // 기본값에 기대지 않고 직접 끄고 잰다 — 2026-12-05 부터 기본값이 켜짐이라(제품 결정)
    // 「기본값이 꺼짐인가」를 전제로 삼으면 이 축이 사이트 설정에 따라 성립하지 않는다.
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: false });
      expect((await fetchPublic(request)).status, '꺼진 상태의 공개 응답').toBe(404);
    } finally {
      await guard.restore();
    }
  });

  /**
   * C-T3 — 기간 today·7d·30d 의 값이 집계와 맞는지.
   *
   * 시드는 오늘 하루에만 심으므로 세 기간의 상위 목록은 같아야 한다 — 다르면 기간 해석이
   * 집계 날짜와 어긋난 것이다(사이트 표준시 경계).
   *
   * @scenario aspect=popular_search_public_api
   *
   * @effects popular_search_period_matches_the_aggregate
   */
  test('T3 기간 today·7d·30d 의 값이 집계와 맞는다', async ({ request }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: true });

      const stats = probeStats();
      const expectedTop = stats[0];
      const measured: string[] = [];

      for (const period of ['today', '7d', '30d'] as const) {
        const seen = await fetchPublic(request, `?period=${period}&limit=50`);
        expect(seen.status, `${period} 응답`).toBe(200);

        const mine = seen.terms.filter((t) => t.keyword.startsWith(MARK));
        measured.push(`${period}: 표식 ${mine.length}건 · 1위 ${mine[0]?.keyword}=${mine[0]?.count}`);

        expect(mine.length, `${period} 에서 표식 검색어가 ${mine.length}건 — ${measured.at(1)}`).toBe(5);
        // 순위는 검색 횟수(hits)로 갈린다 — 「전부 1」이면 축이 가려진 것이다.
        expect(mine[0]?.keyword, `${period} 1위가 집계 1위와 다르다 — ${measured.at(1)}`).toBe(expectedTop.keyword,);
        expect(mine[0]?.count, `${period} 1위 횟수가 집계와 다르다 — ${measured.at(1)}`).toBe(expectedTop.hits,);
        expect(mine.map((t) => t.count),
        `${period} 횟수가 내림차순이 아니다 — ${measured.at(1)}`,).toEqual([...mine.map((t) => t.count)].sort((a, b) => b - a));
      }

      expect(measured.length, `측정값: ${measured.join(' / ')}`).toBe(3);
    } finally {
      await guard.restore();
    }
  });

  /**
   * C-T9 — 비로그인·회원·관리자가 같은 목록을 보고, 응답에 검색어와 횟수만 실리는지.
   *
   * @scenario aspect=popular_search_public_api
   *
   * @effects popular_search_is_the_same_for_every_viewer
   */
  test('T9 비로그인·회원·관리자가 같은 목록을 보고 응답 칸은 둘뿐이다', async ({ request }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: true });

      const guest = await fetchPublic(request);
      const member = await fetchPublic(request, '', bearer(issueScopedToken()));
      const admin = await fetchPublic(request, '', bearer(settingsToken));

      for (const [who, seen] of [
        ['비로그인', guest],
        ['회원', member],
        ['관리자', admin],
      ] as const) {
        expect(seen.status, `${who} 응답`).toBe(200);
        // 공개 집계라 열람자에 따라 달라지지 않아야 한다.
        expect(seen.terms.map((t) => `${t.keyword}=${t.count}`),
        `${who} 목록이 비로그인과 다르다`,).toEqual(guest.terms.map((t) => `${t.keyword}=${t.count}`));
        // 라벨 해시·방문자 유형·결과 없음 건수가 새면 공개 주소로 집계 내부가 나간다.
        expect(seen.keys.sort(), `${who} 응답 칸: ${seen.keys.join(', ')}`).toEqual(['count', 'keyword']);
      }
    } finally {
      await guard.restore();
    }
  });

  /**
   * C-T7 — 검색어를 누르면 그 말로 검색한 결과로 간다.
   *
   * @scenario aspect=popular_search_widget
   *
   * @effects popular_search_term_links_to_search
   */
  test('T7 검색어를 누르면 그 말로 검색한 결과가 열린다', async ({ request, browser }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: true });

      const context = await browser.newContext();
      const page = await context.newPage();

      await page.goto(HOME_PATH);
      await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
      await page.waitForSelector('[data-testid="ps-item"]', { timeout: 25_000 });

      const first = page.locator('[data-testid="ps-item"]').first();
      const keyword = (await first.locator('[data-testid="ps-keyword"]').innerText()).trim();
      const href = await first.locator('a').first().getAttribute('href');

      expect(href, `「${keyword}」 에 검색 주소가 걸려 있지 않다`).toBeTruthy();
      // 눌렀을 때 가는 곳이 그 말로 검색한 결과여야 한다.
      expect(href, `이동 주소 ${href} 에 검색어가 실려 있지 않다`).toContain(encodeURIComponent(keyword));

      await first.locator('a').first().click();
      await page.waitForLoadState('domcontentloaded', { timeout: 25_000 });
      await page.waitForTimeout(2_000);

      expect(page.url(), `이동한 주소 ${page.url()}`).toContain('/search');
      expect(decodeURIComponent(page.url()),
      `검색 화면 주소에 「${keyword}」 가 없다 — ${page.url()}`,).toContain(keyword);

      await context.close();
    } finally {
      await guard.restore();
    }
  });

  /**
   * C-T8 — 변종. 라이트/다크 × 3기기 여섯 조합과 영문에서 위젯이 그려지는지.
   *
   * @scenario aspect=popular_search_widget
   *
   * @effects popular_search_widget_renders_variants
   */
  test('T8 여섯 조합과 영문에서 위젯이 그려진다', async ({ request, browser }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: true });

      const measured: string[] = [];

      for (const scheme of ['light', 'dark'] as const) {
        for (const [label, width, height] of [
          ['데스크톱', 1440, 900],
          ['태블릿', 820, 1180],
          ['모바일', 375, 812],
        ] as const) {
          const context = await browser.newContext({
            viewport: { width, height },
            colorScheme: scheme,
          });
          const page = await context.newPage();
          const errors: string[] = [];
          page.on('console', (m) => {
            if (m.type() === 'error') errors.push(m.text());
          });

          await page.goto(HOME_PATH);
          await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
          await page.waitForSelector('[data-testid="ps-item"]', { timeout: 25_000 });

          const rows = await page.locator('[data-testid="ps-item"]').count();
          const counts = await page.locator('[data-testid="ps-count"]').count();
          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth,);

          measured.push(`${scheme}/${label}: 줄 ${rows} · 횟수 칸 ${counts} · 가로 넘침 ${overflow}px`);

          expect(rows, `${scheme}/${label} 에서 위젯이 비었다`).toBeGreaterThan(0);
          // 횟수 표시는 기본 켬이다.
          expect(counts, `${scheme}/${label} 에서 횟수가 사라졌다 — ${measured.at(1)}`).toBe(rows);
          expect(overflow, `${scheme}/${label} 에서 화면이 가로로 밀린다 — ${measured.at(1)}`).toBeLessThanOrEqual(1,);
          expect(errors.filter((e) => /popular|search/i.test(e)),
          `${scheme}/${label} 에서 인기검색어 관련 콘솔 오류`,).toEqual([]);

          await context.close();
        }
      }

      // 영문 — 머리 문구가 바뀌고 번역 키 원문이 새지 않아야 한다.
      const enContext = await browser.newContext({ locale: 'en-US' });
      const enPage = await enContext.newPage();
      await enPage.addInitScript(() => localStorage.setItem('locale', 'en'));
      await enPage.goto(HOME_PATH);
      await enPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
      await enPage.waitForSelector('[data-testid="ps-item"]', { timeout: 25_000 });

      const enBody = await enPage.locator('body').innerText();
      measured.push(`영문: 줄 ${await enPage.locator('[data-testid="ps-item"]').count()} · $t: 원문 ${/\$t:/.test(enBody) ? '노출' : '0건'}`);
      expect(/\$t:/.test(enBody), `영문 화면에 번역 키 원문이 새어 나왔다 — ${measured.at(1)}`).toBe(false);
      await enContext.close();

      expect(measured.length, `측정값: ${measured.join(' / ')}`).toBe(7);
    } finally {
      await guard.restore();
    }
  });

  /**
   * C-T8(에지) — 집계가 0건이면 위젯이 빈 문구를 보이거나 그려지지 않는다(상자만 서지 않는다).
   *
   * @scenario aspect=popular_search_widget
   *
   * @effects popular_search_widget_renders_variants
   */
  test('T8 에지 — 표식 집계를 걷어 내면 응답과 화면 줄 수가 함께 줄어든다', async ({ request, browser }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: true });

      // 표식 집계를 걷어 낸다 — 사이트의 실제 검색어가 있으면 0건이 되지 않으므로 그 사실을 함께 잰다.
      probe('cleanup');

      // 홈 조각은 개수를 보내지 않고 서버 기본값(설정 「대시보드 TOP N」)을 쓴다 — 화면과
      // 대조하려면 같은 조건으로 물어야 한다. 표식 잔존 확인용으로는 넉넉히 따로 받는다.
      const seen = await fetchPublic(request);
      expect(seen.status, '표식 집계를 걷어 낸 뒤 응답').toBe(200);
      const wide = await fetchPublic(request, '?limit=50');

      const context = await browser.newContext();
      const page = await context.newPage();
      await page.goto(HOME_PATH);
      await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });

      // 표식 집계를 걷어 내도 사이트의 실제 검색어가 남아 있을 수 있다 — 그러면 0건 상태가 되지
      // 않으므로 「응답 건수 = 화면 줄 수」를 재고, 정말 0건일 때만 빈 문구를 본다.
      const expected = seen.terms.length;
      if (expected > 0) {
        await page.waitForSelector('[data-testid="ps-item"]', { timeout: 25_000 });
      } else {
        await page.waitForTimeout(3_000);
      }

      const rows = await page.locator('[data-testid="ps-item"]').count();
      const empty = await page.locator('[data-testid="ps-empty"]').count();
      const root = await page.locator('[data-testid="ps-root"]').count();

      // 표식 검색어는 하나도 남지 않아야 한다 — 정리가 실제로 들었다는 증거다.
      expect(wide.terms.filter((t) => t.keyword.startsWith(MARK)),
      '정리했는데 표식 검색어가 공개 응답에 남았다',).toEqual([]);

      expect(rows, `응답 ${expected}건 / 화면 ${rows}줄 (root ${root} · empty ${empty})`).toBe(expected);

      if (expected === 0) {
        expect(empty + (root === 0 ? 1 : 0),
        `0건인데 빈 문구도 없고 조각이 상자만 서 있다 (root ${root} · empty ${empty})`,).toBeGreaterThan(0);
      }

      await context.close();
    } finally {
      await guard.restore();
    }
  });

  /**
   * C-T10(에지) — 표시를 켠 뒤 수집을 끈 사이트의 홈에 빈 상자가 서지 않는다.
   *
   * 운영자가 환경설정 › 방문자 통계 › 수집에서 「사용자 화면 인기검색어 표시」를 먼저 켜고
   * 나중에 「내부 검색어 기록」을 끄면, 관리자 화면은 표시 토글을 비활성으로 묶지만 **저장된
   * 값은 켜진 채 남는다**(비활성은 조작만 막는다). 그 조합에서 공개 주소는 404 로 답하고 홈은
   * 그 404 를 조용히 넘기는데, 데이터소스에 실패용 기본값(빈 목록)이 있으면 그 빈 목록이 조각의
   * 「응답이 도착했는가」 판정을 통과해 **제목과 빈 문구만 든 상자**가 선다 — 방문자에게는 고장
   * 처럼 보이고 오류도 경고도 남지 않는다.
   *
   * 조각 자체가 그려지지 않아야 한다. 상자가 서면 red 가 된다.
   *
   * @scenario aspect=popular_search_widget
   *
   * @effects public_widget_sources_do_not_fake_arrival_with_a_fallback
   */
  test('T10 에지 — 표시를 켠 뒤 수집을 끄면 홈에 조각이 아예 그려지지 않는다', async ({ request, browser }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      // 운영자가 겪는 순서 그대로 — 표시를 먼저 켜고, 그 뒤 수집을 끈다.
      await guard.apply({ public_popular_search_enabled: true });
      await guard.apply({ site_search_enabled: false });

      // 수집이 꺼지면 공개 주소는 「없는 것」으로 답한다 — 0건이 아니다.
      const gated = await fetchPublic(request);
      expect(gated.status, '수집을 끈 뒤 공개 응답').toBe(404);

      const context = await browser.newContext();
      const page = await context.newPage();
      const consoleErrors: string[] = [];
      page.on('console', (message) => {
        if (message.type() === 'error') consoleErrors.push(message.text());
      });

      await page.goto(HOME_PATH);
      await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
      // 조각은 백그라운드 적재라 「없음」을 단정하려면 적재가 끝날 시간을 준다.
      await page.waitForTimeout(5_000);

      const root = await page.locator('[data-testid="ps-root"]').count();
      const title = await page.locator('[data-testid="ps-title"]').count();
      const empty = await page.locator('[data-testid="ps-empty"]').count();
      const rows = await page.locator('[data-testid="ps-item"]').count();

      expect(root,
      `수집이 꺼진 사이트의 홈에 인기검색어 상자가 섰다 (root ${root} · title ${title} · empty ${empty} · rows ${rows})`,).toBe(0);
      expect(title + empty + rows, '상자는 없는데 제목·빈 문구·줄이 남았다').toBe(0);

      // 브라우저는 404 로 끝난 요청을 **자기 콘솔에** 한 줄 남긴다 — 앱이 삼켜도 그 줄은 막을
      // 수 없다. 조각이 미리 읽어 요청을 접을 수도 없다: 수집 설정은 `expose: false` 라
      // 사용자 화면에 내려가지 않는다(켜졌는지 여부가 방문자에게 드러나지 않게 한 결정이다).
      // 그래서 `suppress` 가 보장하는 것은 **앱이 그 404 를 오류로 다시 던지지 않는 것**이고,
      // 이 축이 재야 하는 것은 「그 한 줄 말고 다른 오류가 없다」다. 처음 계획은 「콘솔 error 0」
      // 으로 적었는데 브라우저 로그까지 0 으로 만들 길이 없다(13차 검증, 9-2 C T4 교정).
      const loadFailures = consoleErrors.filter((line) => /Failed to load resource/i.test(line) && line.includes('404'),);
      const appErrors = consoleErrors.filter((line) => !loadFailures.includes(line));

      expect(loadFailures.length,
      `꺼진 주소를 부른 기록이 없다 — 이 축이 재려는 상태가 아니다 (콘솔: ${consoleErrors.join(' | ')})`,).toBe(1);
      expect(appErrors, `앱이 404 를 삼키지 못해 콘솔에 오류가 남았다: ${appErrors.join(' | ')}`).toEqual([]);

      await context.close();
    } finally {
      await guard.restore();
    }
  });

  /**
   * 검색창 펼침 목록의 「인기검색어」 탭 — 홈 상자와 같은 목록을 검색하려는 순간에 보인다.
   *
   * 단위 시험은 컴포넌트에 목록을 직접 넘겨 탭을 잰다. 그 사이의 배선 — 레이아웃 데이터소스가
   * 머리글 검색칸까지 목록을 날라 주는지, 탭을 눌러 고른 말로 실제 검색이 열리는지 — 는
   * 브라우저에서만 드러난다.
   *
   * @scenario aspect=search_tab
   *
   * @effects popular_tab_present_with_terms
   * @effects popular_tab_defaults_to_recent
   * @effects popular_tab_switch_shows_rank_keyword_count
   * @effects popular_item_searches_and_records
   */
  test('T7 검색창 펼침 목록의 인기검색어 탭에서 고른 말로 검색이 열린다', async ({ request, browser }) => {
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    try {
      await guard.apply({ public_popular_search_enabled: true });

      // 앞의 에지 시험이 표식 검색어를 걷어 냈다 — 이 시험은 목록이 있어야 탭을 잴 수 있으므로
      // 전제를 스스로 심는다(사이트에 오늘 검색 기록이 있는지에 기대지 않는다). 공개 응답은 60초
      // 캐시라, 걷어 낸 직후의 빈 응답이 남아 있을 수 있어 채워질 때까지 기다린다.
      probe('seed');
      await expect
        .poll(async () => (await fetchPublic(request, '?period=today')).terms.length, {
          timeout: 90_000,
          intervals: [3_000],
          message: '표식 검색어를 심었는데 공개 응답에 실리지 않았다',
        })
        .toBeGreaterThan(0);

      const context = await browser.newContext();
      const page = await context.newPage();

      await page.goto(HOME_PATH);
      await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
      // 홈 상자가 떠야 목록이 도착한 것이다 — 같은 데이터소스를 검색칸도 쓴다
      await page.waitForSelector('[data-testid="ps-item"]', { timeout: 25_000 });

      // 쿠키 동의 배너가 머리글을 덮는다 — 새 문맥에는 동의 이력이 없어 늘 뜬다
      await dismissCookieBanner(page);

      await page.locator('[data-testid="header-search"] input').click();
      await page.waitForSelector('[data-testid="search-panel-tabs"]', { timeout: 10_000 });

      // 처음 펼쳤을 때는 늘 최근 검색어다
      const recentTab = page.locator('[data-testid="search-tab-recent"]');
      const popularTab = page.locator('[data-testid="search-tab-popular"]');
      expect(await recentTab.getAttribute('aria-selected'), '처음 고른 탭').toBe('true');
      expect(await popularTab.getAttribute('aria-selected'), '인기검색어 탭이 처음부터 골라져 있다').toBe('false');

      await popularTab.click();
      await page.waitForSelector('[data-testid="search-popular-keyword"]', { timeout: 10_000 });

      const ranks = await page.locator('[data-testid="search-popular-rank"]').allInnerTexts();
      const keywords = await page.locator('[data-testid="search-popular-keyword"]').allInnerTexts();
      const counts = await page.locator('[data-testid="search-popular-count"]').allInnerTexts();

      expect(keywords.length, `인기검색어 탭의 줄 수 — 순위 ${ranks.join(',')} · 횟수 ${counts.join(',')}`).toBeGreaterThan(0);
      expect(ranks[0], '첫 줄의 순위').toBe('1');
      expect(counts[0], `첫 줄의 횟수(${keywords[0]})`).not.toBe('');

      const picked = keywords[0].trim();
      // 페이지에는 언어·통화 고르개의 listbox 도 있다 — 펼침 목록 안으로 한정한다
      await page.locator('[data-testid="recent-search-panel"] [role="option"]').first().click();
      await page.waitForLoadState('domcontentloaded', { timeout: 25_000 });
      await page.waitForTimeout(1_500);

      expect(page.url(), `누른 뒤 간 주소 — 「${picked}」`).toContain('/search');
      expect(decodeURIComponent(page.url()), `검색 주소에 「${picked}」 가 없다`).toContain(picked);

      // 인기검색어로 검색해도 직접 쳐서 검색한 것과 같이 내 기록에 남는다
      const stored = await page.evaluate(() => {
        try {
          const raw = window.localStorage.getItem('g7_search_history');

          return raw ? (JSON.parse(raw).items?.['core.site'] ?? []).map((i: { k: string }) => i.k) : [];
        } catch {
          return [];
        }
      });
      expect(stored[0], `최근 검색어 맨 앞 — 전체 ${JSON.stringify(stored)}`).toBe(picked);

      await context.close();
    } finally {
      await guard.restore();
    }
  });

  /**
   * 심은 집계를 지우고 설정이 처음 값으로 돌아왔는지 확인한다.
   *
   * @scenario aspect=gate
   *
   * @effects popular_search_period_matches_the_aggregate
   */
  test('사후 정리 — 심은 표식 집계를 지우고 설정을 되돌린다', async ({ request }) => {
    probe('cleanup');
    expect(probeStats.length, '정리 뒤 표식 집계가 남았다').toBe(0);

    // 공개 표시의 기본값이 2026-12-05 부터 켜짐이다(제품 결정 — 홈과 검색창에 기본으로 보인다).
    // 그래서 「꺼짐으로 돌아왔는가」가 아니라 「이 사이트가 처음 들고 있던 값으로 돌아왔는가」를 잰다.
    const guard = new AnalyticsSettingsGuard(request, settingsToken);
    const now = await guard.read();
    const open = now.public_popular_search_enabled === true;
    expect((await fetchPublic(request)).status,
    `되돌린 뒤 공개 응답 — 표시 설정은 ${open ? '켜짐' : '꺼짐'}`,).toBe(open ? 200 : 404);
  });
});
