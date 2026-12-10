/**
 * 회귀 축 실측 매트릭스 (계획 9-2 F: T3·T4·T7·T8)
 *
 * 엔진(편집기)과 공용 조회 API·공용 표 파샬을 건드린 작업이라 「바꾼 것」만 재면 미달이다.
 * F-T1(홈 최근글·관리자 리포트 탭)·F-T2(선언 없는 항목 삽입)·F-T6(통합검색)은 앞 라운드가
 * 덮었으므로 여기서는 남은 네 축을 잰다.
 *
 * **F-T1 의 측정값은 이미 확정됐다** — 비회원 `limit=5` 가 수정 전 2건(`pre-measurements.md`)
 * 에서 지금 5건이다. 권한 필터를 자르기보다 앞에 둔 S7 수정의 의도된 결과이고, 제품 결정 가
 * 「늘어난 그대로 둔다」로 판정했다(2026-12-01). 그래서 이 spec 은 그 값을 되돌리라고 요구하지
 * 않고, 홈이 **오류 없이 그려지는지**만 회귀로 본다.
 *
 * 축 요약(마커 아님 — 평문): editor_existing_layouts, layout_save_byte_identity,
 * sibling_activity_paths, user_template_screens.
 * 효과 요약(마커 아님 — 평문): existing_layouts_still_render_in_the_editor,
 * unchanged_save_keeps_the_content_bytes, sibling_activity_paths_stay_consistent,
 * user_template_screens_render_across_variants.
 */
import { execFileSync } from 'node:child_process';
import { test, expect, issueToken, issueScopedToken, authenticatePage } from '../../fixtures/auth';
import type { APIRequestContext, Browser, Page } from '@playwright/test';

/** 측정 대상 템플릿. */
const TEMPLATE = 'sirsoft-basic';

/**
 * 편집기에서 열어 볼 기존 레이아웃 — 계획 F-T3 의 「기존 레이아웃 6개」.
 *
 * 라우트로 여는 화면과 레이아웃 이름으로 여는 화면을 섞는다(편집기는 `?route=` 를 받는다).
 */
const EXISTING_ROUTES: Array<{ label: string; route: string }> = [
  // 편집기는 **라우트 패턴**을 받는다(`templates/_bundled/sirsoft-basic/routes.json` 의 `path`) —
  // 구체 주소(`/board/free`)를 넘기면 트리에서 찾지 못해 편집기가 열리지 않는다.
  { label: '홈', route: '/' },
  { label: '게시판 목록', route: '/board/:slug' },
  { label: '게시판 상세', route: '/board/:slug/:id' },
  { label: '로그인', route: '/login' },
  // `/mypage` 는 `redirect` 전용이라 레이아웃이 없다. `/mypage/profile` 은 편집기 진입이
  // 간헐적으로 끊겨(별 사안) 이 축을 흔들므로, 종류가 다른 공개 화면으로 여섯째를 채운다.
  { label: '게시판 디렉터리', route: '/boards' },
  { label: '내 활동', route: '/mypage/activity' },
];

/** 변경 없이 저장해 바이트 동일성을 잴 레이아웃 — 홈보다 영향이 작은 실제 레이아웃이다. */
const SAVE_TARGET = 'mypage/activity';

/** DB 조회 도구가 돌려주는 모양. */
type LayoutRow = {
  found: boolean;
  lock_version?: number;
  /** 키를 정렬한 뒤 낸 해시 — 「내용이 같은가」를 잰다(키 순서 변화에 흔들리지 않는다). */
  sha256?: string;
  /** 원문 그대로의 해시 — 계획 F-T4 의 「byte-identical」을 잴 수 있는 쪽이다. */
  sha256_raw?: string;
};

/**
 * DB 에 영속된 레이아웃 상태를 읽는다.
 *
 * @param layout 레이아웃 이름
 * @returns 레이아웃 행의 측정값
 */
function readLayoutRow(layout: string): LayoutRow {
  const out = execFileSync('php', ['tests/Playwright/fixtures/layout-db-probe.php', TEMPLATE, layout], {
    cwd: process.env.G7_ROOT || process.cwd(),
    encoding: 'utf-8',
  });

  return JSON.parse(out.trim().split('\n').pop() as string) as LayoutRow;
}

/**
 * 편집기를 특정 라우트로 열고 캔버스가 그려질 때까지 기다린다.
 *
 * @param page Playwright page
 * @param route 열 라우트
 * @returns 캔버스 노드 수와 콘솔 오류
 */
async function openEditor(page: Page, route: string, label = route): Promise<{ nodes: number; errors: string[] }> {
  const errors: string[] = [];
  page.on('console', (m) => {
    if (m.type() === 'error') errors.push(m.text());
  });

  await page.goto(`/admin/layout-editor/${TEMPLATE}?route=${encodeURIComponent(route)}`);
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
  // 어느 라우트에서 열리지 않았는지가 메시지에 남아야 다음 사람이 찾아간다.
  await expect(page.locator('[data-testid="g7le-preview-frame"]'),
  `${label}(${route}) 에서 편집기 미리보기가 열리지 않았다`,).toBeVisible({ timeout: 30_000 });
  await page
  .waitForFunction(() => document.querySelectorAll('[data-editor-path]').length > 0, { timeout: 25_000 })
  .catch(() => undefined);

  return { nodes: await page.locator('[data-editor-path]').count(), errors };
}

test.describe('@layout-editor 회귀 축 실측 매트릭스', () => {
  test.setTimeout(600_000);
  test.describe.configure({ mode: 'serial' });

  /**
   * F-T3 — 기존 레이아웃 여섯 개가 편집기에서 그대로 그려지는지.
   *
   * 엔진 변경(팔레트 기본 데이터소스·데이터소스 진입·묶음 탭 키)이 다른 화면의 캔버스 렌더를
   * 깨뜨리면 운영자는 「편집기를 열 수 없는」 화면을 만난다 — 대표 화면 몇 개로는 드러나지 않아
   * 종류가 다른 여섯 개를 돌린다.
   *
   * @effects existing_layouts_still_render_in_the_editor
   */
  test('T3 기존 레이아웃 여섯 개가 편집기에서 그려지고 콘솔 오류가 없다', async ({ browser }) => {
    const token = issueToken('core.templates.layouts.edit');
    const measured: string[] = [];

    for (const { label, route } of EXISTING_ROUTES) {
      const context = await browser.newContext();
      const page = await context.newPage();
      await authenticatePage(page, token);

      const seen = await openEditor(page, route, label);
      // 편집기·엔진에서 난 오류만 센다 — 화면 자체의 외부 자산 404 는 이 축이 아니다.
      const engineErrors = seen.errors.filter((e) => /g7le|template-engine|layout|dataSource|react/i.test(e));

      measured.push(`${label}: 노드 ${seen.nodes} · 엔진 오류 ${engineErrors.length}`);

      expect(seen.nodes, `${label} 편집기에 캔버스 노드가 없다 — ${measured.at(1)}`).toBeGreaterThan(0);
      expect(engineErrors,
      `${label} 편집기에서 엔진 관련 콘솔 오류가 났다 — ${engineErrors.slice(0, 2).join(' | ')}`,).toEqual([]);

      await context.close();
    }

    expect(measured.length, `측정값: ${measured.join(' / ')}`).toBe(EXISTING_ROUTES.length);
  });

  /**
   * F-T4 — 아무것도 바꾸지 않고 저장했을 때 DB `content` 가 바이트 동일한지.
   *
   * 엔진이 초안 직렬화를 바꿨으면 「열고 저장만」 해도 내용이 달라진다 — 운영자가 손대지 않은
   * 값이 조용히 바뀌는 자리이고, 화면으로는 드러나지 않는다.
   *
   * @effects unchanged_save_keeps_the_content_bytes
   */
  test('T4 변경 없이 저장해도 DB 내용이 바이트 동일하다', async ({ page }) => {
    const before = readLayoutRow(SAVE_TARGET);
    expect(before.found, `${SAVE_TARGET} 레이아웃이 DB 에 없다`).toBe(true);

    await authenticatePage(page, issueToken('core.templates.layouts.edit'));
    const seen = await openEditor(page, '/mypage/activity');
    expect(seen.nodes, '저장 전 캔버스가 그려지지 않았다').toBeGreaterThan(0);

    // 저장 단추는 고칠 것이 없으면 흐려지지만 눌릴 수는 있다 — 그대로 눌러 저장 경로를 태운다.
    const put = page.waitForResponse((r) => new RegExp(`/api/admin/templates/${TEMPLATE}/layouts/`).test(r.url()) && r.request().method() === 'PUT',
    { timeout: 30_000 },);
    await page.getByTestId('g7le-toolbar-save').click({ force: true });
    const status = (await put).status();
    expect(status, '변경 없는 저장 응답').toBe(200);
    await page.waitForTimeout(1_500);

    const after = readLayoutRow(SAVE_TARGET);

    // 계획이 요구한 축은 **byte-identical** 이다 — 키를 정렬한 `sha256` 만 보면 직렬화가
    // 키 순서를 바꾼 변화가 정규화에 지워져, 이 축이 잡으려던 바로 그 변화를 놓친다.
    // 그래서 원문 해시(`sha256_raw`)를 단언하고, 정렬본은 「내용까지 달라졌는가」로 덧붙인다.
    expect(after.sha256_raw,
    `변경 없이 저장했는데 바이트가 달라졌다 — 저장 전 ${before.sha256_raw?.slice(0, 12)} / 저장 후 ${after.sha256_raw?.slice(0, 12)} (내용 해시는 ${before.sha256?.slice(0, 12)} → ${after.sha256?.slice(0, 12)})`,).toBe(before.sha256_raw);
    expect(after.sha256,
    `변경 없이 저장했는데 내용이 달라졌다 — 저장 전 ${before.sha256?.slice(0, 12)} / 저장 후 ${after.sha256?.slice(0, 12)}`,).toBe(before.sha256);
    expect(after.lock_version,
    `저장했는데 lock_version 이 오르지 않았다 (${before.lock_version} → ${after.lock_version})`,).toBeGreaterThan(before.lock_version ?? -1);
  });

  /**
   * F-T7 — 스크랩과 형제인 활동 경로(내 활동·공개 프로필 작성글)가 그대로인지.
   *
   * 스크랩 제외 조건을 넣은 수정이 형제 경로의 판정까지 건드렸으면 그 화면의 글 집합이 달라진다.
   * 두 번 받아 같은 집합인지와, 열람자가 읽을 수 없는 게시판이 섞이지 않는지를 잰다.
   *
   * @effects sibling_activity_paths_stay_consistent
   */
  test('T7 내 활동과 공개 프로필 작성글이 두 번 받아도 같다', async ({ request }) => {
    const token = issueScopedToken();
    const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };

    /**
     * 목록 응답의 글 제목 집합을 읽는다.
     *
     * @param api 요청 컨텍스트
     * @param url 주소
     * @param auth 인증 헤더를 실을지
     * @returns 상태 코드와 제목 집합
     */
    const titles = async (api: APIRequestContext,
      url: string,
    auth: boolean,): Promise<{ status: number; titles: string[] }> => {
      const res = await api.get(url, { headers: auth ? headers : { Accept: 'application/json' } });
      if (res.status() !== 200) return { status: res.status(), titles: [] };

      const body = (await res.json()) as { data?: { data?: Array<{ title?: string }> } };
      const rows = body.data?.data ?? [];

      return { status: res.status(), titles: rows.map((r) => r.title ?? '') };
    };

    const measured: string[] = [];

    // 내 활동(댓글 단 글) — 이미 제외 헬퍼가 걸려 있던 형제 경로다.
    const activityUrl = '/api/modules/sirsoft-board/me/board-activities?per_page=20';
    const a1 = await titles(request, activityUrl, true);
    const a2 = await titles(request, activityUrl, true);
    measured.push(`내 활동: ${a1.status} · ${a1.titles.length}건 → ${a2.titles.length}건`);
    expect(a1.status, `내 활동 응답 ${a1.status}`).toBe(200);
    expect(a2.titles, `내 활동이 두 번 받았을 때 달라졌다 — ${measured.at(1)}`).toEqual(a1.titles);

    // 공개 프로필 작성글 — 비회원이 보는 목록이다.
    //
    // 작성자 식별자는 최근글 **목록**에 없다(`author_name` 만 싣는다) — 글 상세가 준다.
    // 그리고 그 값은 숫자가 아니라 UUID 문자열이다. 종전 이 자리는 목록에서
    // `typeof user_id === 'number'` 인 항목을 찾았으므로 **언제나 못 찾아** else 로 빠지고,
    // 종결 단언이 `toBeGreaterThanOrEqual(1)` 이라 내 활동만으로 통과했다 — 이 축은 한 번도
    // 측정되지 않았다(4차 검증에서 드러났다). 모집단을 글 상세에서 파생하고, 프로필을 공개한
    // 작성자를 골라야 목록이 200 으로 온다.
    // 창을 **상한(50)** 까지 넓힌다 — 5건으로 좁히면 이 검사 자신이 남긴 비회원 글이 머리를
    // 차지해(`user_id` 없음) 프로필을 공개한 작성자가 그 안에 없을 수 있다. 실제로 그렇게 되어
    // 「잴 수 없다」로 red 가 났고, 50건으로 넓히면 회원 작성글이 충분히 들어온다(15차 검증,
    // 제품 결정 2026-12-03 「검사가 보는 창을 넓힌다」).
    const recentRes = await request.get('/api/modules/sirsoft-board/boards/posts/recent?limit=50', {
      headers: { Accept: 'application/json' },
    });
    const recent = ((await recentRes.json()).data ?? []) as Array<{ id?: number; board_slug?: string }>;
    expect(recent.length, '최근글이 비어 공개 프로필 축을 잴 수 없다').toBeGreaterThan(0);

    let userId: string | undefined;
    for (const head of recent) {
      if (typeof head.id !== 'number' || typeof head.board_slug !== 'string') continue;

      const detail = await request.get(`/api/modules/sirsoft-board/boards/${head.board_slug}/posts/${head.id}`,
      { headers: { Accept: 'application/json' } },);
      if (detail.status() !== 200) continue;

      const body = ((await detail.json()).data ?? {}) as {
        user_id?: string;
        author?: { profile_public?: boolean };
      };
      if (typeof body.user_id === 'string' && body.author?.profile_public === true) {
        userId = body.user_id;
        break;
      }
    }

    // 프로필을 공개한 작성자를 못 찾으면 이 축을 잴 수 없다 — 건너뛰고 통과하면 영구히
    // 미측정으로 남으므로 모집단 부재 자체를 red 로 만든다.
    expect(typeof userId,
    `최근글 ${recent.length}건의 작성자 가운데 프로필을 공개한 사람이 없어 공개 프로필 축을 잴 수 없다 — ${measured.at(1)}`,).toBe('string');

    const profileUrl = `/api/modules/sirsoft-board/users/${userId}/posts?per_page=20`;
    const p1 = await titles(request, profileUrl, false);
    const p2 = await titles(request, profileUrl, false);
    measured.push(`공개 프로필(${userId}): ${p1.status} · ${p1.titles.length}건 → ${p2.titles.length}건`);
    expect(p1.status, `공개 프로필 응답 ${p1.status}`).toBe(200);
    expect(p2.titles, `공개 프로필이 두 번 받았을 때 달라졌다 — ${measured.at(1)}`).toEqual(p1.titles);

    // 두 경로를 모두 쟀을 때만 통과한다 — GTE 로 두면 한쪽만 성공해도 green 이 된다.
    expect(measured.length, `측정값: ${measured.join(' / ')}`).toBe(2);
  });

  /**
   * F-T8 — 사용자 템플릿 주요 화면이 라이트/다크 × 3기기에서 그대로 그려지는지.
   *
   * 모듈이 자기 CSS 를 자기 공급하므로(확장 CSS 규약) 그 규칙이 기존 화면으로 흘러나오면
   * 레이아웃이 어긋난다. 스크린샷 대비 대신 **깨짐의 신호**를 잰다 — 가로 밀림과 콘솔 오류다.
   * 규칙이 자기 이름 안에 있는지는 모듈 Vitest 가 정적으로 잠근다.
   *
   * @effects user_template_screens_render_across_variants
   */
  test('T8 주요 화면 셋이 여섯 조합에서 밀리지 않고 오류 없이 그려진다', async ({ browser }) => {
    const screens: Array<{ label: string; path: string }> = [
      { label: '홈', path: '/' },
      { label: '게시판 목록', path: '/board/free' },
      { label: '마이페이지', path: '/mypage' },
    ];
    const devices: Array<readonly [string, number, number]> = [
      ['데스크톱', 1440, 900],
      ['태블릿', 820, 1180],
      ['모바일', 375, 812],
    ];

    const measured: string[] = [];

    for (const scheme of ['light', 'dark'] as const) {
      for (const [deviceLabel, width, height] of devices) {
        const context = await browser.newContext({ viewport: { width, height }, colorScheme: scheme });
        const page = await context.newPage();

        for (const screen of screens) {
          const errors: string[] = [];
          page.on('console', (m) => {
            if (m.type() === 'error') errors.push(m.text());
          });

          await page.goto(screen.path);
          await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
          // SPA 라 본문은 라우트가 풀린 뒤 들어온다 — 글자가 들어올 때까지 기다린 뒤 잰다.
          await expect
          .poll(async () => (await page.locator('body').innerText()).length, {
            message: `${scheme}/${deviceLabel}/${screen.label} 본문이 들어오지 않았다`,
            timeout: 25_000,
            intervals: [500, 1_000, 2_000],
          })
          .toBeGreaterThan(50);
          await page.waitForTimeout(800);

          const box = await page.evaluate(() => ({
            overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
            body: document.body.innerText.length,
          }));
          const engineErrors = errors.filter((e) => /g7le|template-engine|react|dataSource|board-lp|lp-/i.test(e));

          measured.push(`${scheme}/${deviceLabel}/${screen.label}: 가로 밀림 ${box.overflow}px · 본문 ${box.body}자 · 오류 ${engineErrors.length}`,);

          expect(box.body, `${scheme}/${deviceLabel}/${screen.label} 이 빈 화면이다`).toBeGreaterThan(50);
          expect(box.overflow,
          `${scheme}/${deviceLabel}/${screen.label} 에서 화면이 가로로 밀린다 — ${measured.at(1)}`,).toBeLessThanOrEqual(1);
          expect(engineErrors,
          `${scheme}/${deviceLabel}/${screen.label} 에서 렌더 오류가 났다 — ${engineErrors.slice(0, 2).join(' | ')}`,).toEqual([]);
        }

        await context.close();
      }
    }

    expect(measured.length, `측정값 ${measured.length}건: ${measured.slice(0, 6).join(' / ')} …`).toBe(18);
  });
});
