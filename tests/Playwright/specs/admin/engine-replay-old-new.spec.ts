/**
 * 엔진 번들을 고친 뒤 구판·신판을 번갈아 끼워 화면을 대조한다.
 *
 * 엔진 런타임을 바꾸면 단위 시험 전부가 초록이어도 화면이 달라질 수 있다(실측 선례: 로그인 2단계 입력에서
 * 메일 칸이 사라진 회귀는 단위 129/129 통과 상태였다). 그래서 **같은 화면을 구판 번들과 신판 번들로 번갈아
 * 열어** 본문·입력 상태 지문과 치환 잔존(`{{`)·페이지 오류를 비교한다.
 *
 * 차이가 나면 **순서를 뒤집어 한 번 더** 잰다 — 차이가 번들을 따라가면 결함이고, 진입 순서를 따라가면
 * 타이밍(상대시각 라벨·첫 전환 렌더 지연)이다.
 *
 * 입력 파일은 저장소 검사 도구가 만든 `.playwright-mcp/engine-replay/` 아래의 라우트 묶음과
 * `bundle-old.js`·`bundle-new.js` 다. 묶음 번호는 `ENGINE_REPLAY_BUNDLE` 로 받는다(기본 0) — 한 묶음이
 * 11라우트 × 구·신 2회라 전수를 한 번에 돌리면 타임아웃이 난다.
 *
 * 쓰기 차단: 비 GET/HEAD `/api/**` 는 abort 한다.
 *
 * @scenario-manifest tests/scenarios/engine-bundle-replay.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

const BUNDLE_DIR = path.resolve(process.cwd(), '.playwright-mcp/engine-replay');
const INDEX = process.env.ENGINE_REPLAY_BUNDLE ?? '0';

/**
 * 생성된 replay 스크립트에서 라우트 목록을 뽑습니다.
 *
 * @param index 묶음 번호
 * @returns 라우트 경로 배열
 */
function routesOf(index: string): string[] {
  const file = path.join(BUNDLE_DIR, `replay-${index}.js`);
  const src = fs.readFileSync(file, 'utf8');
  const m = src.match(/const ROUTES = (\[[^\]]*\]);/);

  if (!m) throw new Error(`replay-${index}.js 에서 ROUTES 를 찾지 못했다`);

  return JSON.parse(m[1]) as string[];
}

// 한 테스트가 네 조합을 모두 지난다 — 라우트마다 구·신을 둘 다 열고, 진입 순서는 라우트 번호로
// 번갈아 바뀌며(짝수 old_first · 홀수 new_first), 1차 차이가 난 화면은 순서를 뒤집어 다시 잰다.
// @scenario bundle=old, order=old_first
// @scenario bundle=new, order=old_first
// @scenario bundle=old, order=new_first
// @scenario bundle=new, order=new_first
// @effects body_and_control_fingerprint_match_across_bundles
// @effects first_pass_difference_classified_by_reversed_order
test(`구·신 번들 교대 대조 — 묶음 ${INDEX}`, async ({ page }) => {
  test.setTimeout(900_000);

  const routes = routesOf(INDEX);
  const token = issueToken();
  await authenticatePage(page, token);

  let current: 'old' | 'new' = 'new';
  await page.route('**/build/core/template-engine.min.js*', (route) =>
    route.fulfill({ path: path.join(BUNDLE_DIR, `bundle-${current}.js`), contentType: 'application/javascript' }));
  await page.route('**/api/**', (route) => {
    const r = route.request();

    return ['GET', 'HEAD'].includes(r.method()) ? route.continue() : route.abort();
  });

  let errors: string[] = [];
  page.on('pageerror', (e) => errors.push(String(e).slice(0, 120)));

  /**
   * 한 화면을 지정 번들로 열고 지문을 잰다.
   *
   * @param p 라우트 경로
   * @param which 번들(old|new)
   * @returns 본문·컨트롤 지문
   */
  const load = async (p: string, which: 'old' | 'new') => {
    current = which;
    errors = [];
    await page.goto(p).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 20_000 }).catch(() => {});
    await page
      .waitForFunction(() => !document.getElementById('g7-skeleton-overlay') && !!(window as any).G7Core?.state, null, {
        timeout: 30_000,
      })
      .catch(() => {});
    await page.waitForTimeout(2_500);

    const s = (await page
      .evaluate(() => {
        const root = document.querySelector('main') || document.body;
        const t = root.innerText.replace(/\d/g, '0');
        let h = 0;
        for (let i = 0; i < t.length; i += 1) h = (h * 31 + t.charCodeAt(i)) | 0;
        const c = [...root.querySelectorAll('input,select,textarea,button')];
        const st = c
          .map((e: any) => `${e.name || e.type}:${e.type === 'checkbox' ? e.checked : String(e.value).replace(/\d/g, '0')}${e.disabled ? ':d' : ''}`)
          .join('|');
        let h2 = 0;
        for (let i = 0; i < st.length; i += 1) h2 = (h2 * 31 + st.charCodeAt(i)) | 0;

        return { h, len: t.length, h2, ctrls: c.length, raw: (document.body.innerText.match(/\{\{/g) || []).length };
      })
      .catch((e) => ({ fail: String(e).slice(0, 80) }))) as any;
    s.errN = errors.length;
    s.errs = errors.slice(0, 2);

    return s;
  };

  const diffs: unknown[] = [];
  let same = 0;

  for (let i = 0; i < routes.length; i += 1) {
    const order: Array<'old' | 'new'> = i % 2 === 0 ? ['old', 'new'] : ['new', 'old'];
    const r: Record<string, any> = {};
    for (const w of order) r[w] = await load(routes[i], w);

    if (r.old.h === r.new.h && r.old.h2 === r.new.h2) same += 1;
    else diffs.push({ p: routes[i], order: order.join('>'), old: r.old, new: r.new });

    // `{{` 잔존·페이지 오류는 어느 번들에서도 0 이어야 한다
    expect(r.new.raw, `${routes[i]} 신 번들 {{ 잔존`).toBe(0);
    expect(r.old.raw, `${routes[i]} 구 번들 {{ 잔존`).toBe(0);
    expect(r.new.errN, `${routes[i]} 신 번들 pageerror: ${JSON.stringify(r.new.errs)}`).toBe(0);
  }

  // 2차 판정 — 차이가 난 화면은 **순서를 뒤집어** 다시 잰다.
  // 번들 때문이면 차이가 번들을 따라가고, 타이밍(상대시각 라벨·첫 전환 렌더 지연)이면 순서를 따라간다.
  const timing: unknown[] = [];
  const defects: unknown[] = [];

  for (const d of diffs as any[]) {
    const order: Array<'old' | 'new'> = d.order === 'old>new' ? ['new', 'old'] : ['old', 'new'];
    const r: Record<string, any> = {};
    for (const w of order) r[w] = await load(d.p, w);

    if (r.old.h === r.new.h && r.old.h2 === r.new.h2) {
      // 뒤집어 재면 같다 → 번들이 아니라 순서(첫 진입)에 붙은 차이다
      timing.push({ p: d.p, first: d, second: { order: order.join('>'), h: r.new.h, h2: r.new.h2 } });
      continue;
    }

    // 뒤집어도 다르면 차이가 번들을 따라가는지 본다
    const followsBundle = d.old.h === r.old.h && d.new.h === r.new.h;
    (followsBundle ? defects : timing).push({ p: d.p, first: d, second: { order: order.join('>'), old: r.old, new: r.new }, followsBundle });
  }

  await page.unroute('**/build/core/template-engine.min.js*');
  await page.unroute('**/api/**');

  console.log(`[replay/${INDEX}] 라우트 ${routes.length} · 같음 ${same} · 1차 차이 ${diffs.length}`
    + ` → 타이밍 ${timing.length} · 결함 ${defects.length}`
    + (timing.length ? ` | 타이밍: ${JSON.stringify(timing).slice(0, 700)}` : '')
    + (defects.length ? ` | 결함: ${JSON.stringify(defects).slice(0, 700)}` : ''));

  expect(defects, `묶음 ${INDEX} — 차이가 번들을 따라가는 화면(결함)`).toEqual([]);
});
