/**
 * 엔진 번들을 고친 뒤 구판·신판의 화면 이동 비용을 번갈아 잰다 (회귀 검사 7단계 계측).
 *
 * 성능은 고친 화면만 보면 안 된다 — 같은 코드를 쓰는 다른 화면에서 반대로 움직일 수 있다. 그래서 목록
 * → 목록 이동 3쌍을 **쌍 순서를 바꿔**(구>신, 신>구, 구>신) 돌린다. 쌍에서 먼저 도는 쪽이 서버 캐시를
 * 데우는 비용을 떠안으므로, 순서를 고정하면 그 비용이 한쪽 번들의 회귀처럼 보인다.
 *
 * 지표 셋:
 *  - 화면 다시 그리기 호출 수 — 같아야 한다
 *  - 루트급 커밋 수 — 신판의 최악값이 구판의 최악값을 넘지 않아야 한다. 이 지표는 데이터 도착 배칭으로
 *    **같은 번들 안에서도** 흔들린다(실측: 한 화면의 구판이 97·109·121) — 중앙값 ±1 로 보면 번들과 무관한
 *    흔들림이 회귀로 읽히므로 봉투로 판정한다
 *  - 이동 → 목록 표시 시간(중앙값) — 신판 ≤ 구판 + 노이즈 150ms
 *
 * 입력 파일(라우트 쌍·구판 번들)은 저장소 검사 도구가 `.playwright-mcp/engine-replay/` 아래에 만들어 둔
 * 것을 그대로 쓴다.
 *
 * 쓰기 차단: 비 GET/HEAD `/api/**` 는 abort 한다.
 *
 * @scenario-manifest tests/scenarios/engine-bundle-replay.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

const BUNDLE_DIR = path.resolve(process.cwd(), '.playwright-mcp/engine-replay');

/** 노이즈 허용폭(ms) — 이보다 작은 차이는 판정하지 않는다 */
const NOISE_MS = 150;

/** 쌍 수 — 지표가 흔들리면 늘려서 다시 잰다(`ENGINE_PERF_PAIRS`) */
const PAIRS = Number(process.env.ENGINE_PERF_PAIRS ?? '3');

/**
 * 생성된 성능 스크립트에서 이동 쌍을 뽑습니다.
 *
 * @returns `{from, to}` 배열
 */
function targets(): Array<{ from: string; to: string }> {
  const src = fs.readFileSync(path.join(BUNDLE_DIR, 'perf.js'), 'utf8');
  const m = src.match(/const TARGETS = (\[.*?\]);/s);

  if (!m) throw new Error('perf.js 에서 TARGETS 를 찾지 못했다');

  return JSON.parse(m[1]);
}

// 한 테스트가 네 조합을 지난다 — 쌍마다 구·신을 둘 다 열고 쌍 순서를 구>신·신>구로 바꿔 돈다.
// @scenario bundle=old, order=old_first
// @scenario bundle=new, order=old_first
// @scenario bundle=old, order=new_first
// @scenario bundle=new, order=new_first
// @effects navigation_cost_not_worse_with_new_bundle
test('구·신 번들의 화면 이동 비용 — 쌍 순서를 바꿔 3쌍', async ({ page }) => {
  test.setTimeout(1_800_000);

  const pairs = targets();
  const token = issueToken();
  await authenticatePage(page, token);
  await page.setViewportSize({ width: 1440, height: 900 });

  let current: 'old' | 'new' = 'new';
  await page.route('**/build/core/template-engine.min.js*', (route) =>
    route.fulfill({ path: path.join(BUNDLE_DIR, `bundle-${current}.js`), contentType: 'application/javascript' }));
  await page.route('**/api/**', (route) => {
    const r = route.request();

    return ['GET', 'HEAD'].includes(r.method()) ? route.continue() : route.abort();
  });

  /**
   * 한 쌍을 지정 번들로 한 번 잰다.
   *
   * @param t 이동 쌍
   * @param which 번들
   * @returns 지표
   */
  const once = async (t: { from: string; to: string }, which: 'old' | 'new') => {
    current = which;
    await page.goto(t.from);
    await page.waitForLoadState('networkidle', { timeout: 20_000 }).catch(() => {});
    await page
      .waitForFunction(
        () => !!(window as any).G7Core?.getState?.()?.reactRoot && !document.getElementById('g7-skeleton-overlay'),
        null,
        { timeout: 40_000 },
      )
      .catch(() => {});
    await page.waitForTimeout(2_000);

    return page.evaluate(async (to) => {
      const s = (window as any).G7Core.getState();
      const root = s.reactRoot;
      const be = s.bindingEngine;
      let renders = 0;
      let cycles = 0;
      const oR = root.render.bind(root);
      root.render = (...a: unknown[]) => { renders += 1; return oR(...a); };
      const oC = be.startRenderCycle.bind(be);
      be.startRenderCycle = (...a: unknown[]) => { cycles += 1; return oC(...a); };

      const t0 = performance.now();
      (window as any).__templateApp.router.navigate(to);
      let last = -1;
      let since = 0;
      let ready: number | null = null;

      while (performance.now() - t0 < 30_000) {
        await new Promise((r) => setTimeout(r, 100));
        if (location.pathname + location.search !== to && location.pathname !== to.split('?')[0]) continue;
        if (document.getElementById('g7-skeleton-overlay')) { last = -1; continue; }
        const n = document.querySelectorAll('input,select,textarea,button').length;
        if (n !== last) { last = n; since = performance.now(); continue; }
        if (performance.now() - since >= 1_000) { ready = since - t0; break; }
      }

      return { ms: ready === null ? null : Math.round(ready), renders, cycles, ctrls: last };
    }, t.to);
  };

  /**
   * 중앙값.
   *
   * @param a 값 배열(널 허용)
   * @returns 중앙값 또는 null
   */
  const median = (a: Array<number | null>): number | null => {
    const v = a.filter((x): x is number => x != null).sort((x, y) => x - y);

    return v.length ? v[Math.floor(v.length / 2)] : null;
  };

  for (const t of pairs) {
    const res: Record<'old' | 'new', any[]> = { old: [], new: [] };
    for (let i = 0; i < PAIRS; i += 1) {
      const pair: Array<'old' | 'new'> = i % 2 === 0 ? ['old', 'new'] : ['new', 'old'];
      for (const w of pair) res[w].push(await once(t, w));
    }

    const oldMs = median(res.old.map((x) => x.ms));
    const newMs = median(res.new.map((x) => x.ms));
    const oldRenders = median(res.old.map((x) => x.renders));
    const newRenders = median(res.new.map((x) => x.renders));
    const oldCycles = median(res.old.map((x) => x.cycles));
    const newCycles = median(res.new.map((x) => x.cycles));

    console.log(`[perf] ${t.from} → ${t.to} | 표시 구 ${oldMs}ms / 신 ${newMs}ms`
      + ` | 다시 그리기 구 ${oldRenders} / 신 ${newRenders} | 루트 커밋 구 ${oldCycles} / 신 ${newCycles}`
      + ` | 컨트롤 ${res.new.map((x) => x.ctrls).join(',')} (신) · ${res.old.map((x) => x.ctrls).join(',')} (구)`);
    console.log(`[perf-raw] ${t.to} | 구 ms ${res.old.map((x) => x.ms).join(',')}`
      + ` · 그리기 ${res.old.map((x) => x.renders).join(',')} · 커밋 ${res.old.map((x) => x.cycles).join(',')}`
      + ` | 신 ms ${res.new.map((x) => x.ms).join(',')}`
      + ` · 그리기 ${res.new.map((x) => x.renders).join(',')} · 커밋 ${res.new.map((x) => x.cycles).join(',')}`);

    expect(newMs, `${t.to}: 표시 시간을 재지 못했다`).not.toBeNull();
    expect(oldMs, `${t.to}: 구판 표시 시간을 재지 못했다`).not.toBeNull();

    // 다시 그리기 호출 수는 같은 화면·같은 조건이면 같아야 한다(실측상 안정된 지표다).
    expect(newRenders, `${t.to}: 다시 그리기 호출 수가 늘었다 (구 ${oldRenders} → 신 ${newRenders})`)
      .toBeLessThanOrEqual(oldRenders as number);

    // 루트급 커밋 수는 **구판 자체가 흔들린다** — 데이터 도착 배칭이 회차마다 달라, 같은 구판에서
    // 97·109·121 이 나온 화면이 있다(실측 2026-12-02). 그래서 중앙값끼리 ±1 로 보면 번들과 무관한
    // 흔들림이 회귀로 읽힌다. 판정은 **구판 봉투**로 한다 — 신판이 구판의 최악값을 넘지 않아야 한다.
    // 체계적 증가(배칭이 사라져 커밋이 늘는 변화)는 이 봉투를 넘기므로 여전히 걸린다.
    const oldCycleMax = Math.max(...res.old.map((x) => x.cycles));
    const newCycleMax = Math.max(...res.new.map((x) => x.cycles));
    expect(newCycleMax, `${t.to}: 루트급 커밋 수가 구판 봉투를 넘었다`
      + ` (구 ${res.old.map((x) => x.cycles).join('·')} / 신 ${res.new.map((x) => x.cycles).join('·')})`)
      .toBeLessThanOrEqual(oldCycleMax);
    expect(newMs as number, `${t.to}: 표시 시간이 노이즈(${NOISE_MS}ms)를 넘게 느려졌다 (구 ${oldMs} → 신 ${newMs})`)
      .toBeLessThanOrEqual((oldMs as number) + NOISE_MS);
  }

  await page.unroute('**/build/core/template-engine.min.js*');
  await page.unroute('**/api/**');
});
