/**
 * E2E: 설정 화면 묶음은 그 화면에 들어갈 때만 실리고, 그 CSS 는 화면 뿌리 안에 갇혀 있다 (공개 #167)
 *
 * 배경: 종전에는 관리자 화면을 열 때 설치된 전 템플릿(꺼진 것 포함)의 설정 묶음 주소를 셸
 * (`G7Config.templateSettingsAssets`)에 실어, 그 `settings.css` 가 관리자 화면 전체에 깔렸다. 그 CSS 의 범위 없는
 * Tailwind 유틸리티가 같은 `@layer utilities`·같은 특이도(0,1,0)인 활성 관리자 템플릿의 반응형 변형 규칙을
 * 「나중에 왔다」는 이유로 이겨, 1024px 이상에서 `grid-cols-2 lg:grid-cols-4` 가 2칸으로 남았다.
 *
 * 단위 시험은 이 기전을 잇지 못한다 — 실제 브라우저의 캐스케이드·`@layer` 우선순위·미디어 조건 평가가 있어야
 * 재현된다(빌드 성공·경고 0·단위 테스트 초록으로 숨는 유형이었다).
 *
 * 검증:
 *  1. 관리자 대시보드에 `settings.css` 가 **0장** 실리고, probe 요소가 `lg` 규칙대로 4칸이다
 *  2. 설정 화면에 들어가면 **그 템플릿 묶음 1쌍**(css·js)만 200 으로 받는다
 *  3. 같은 화면을 다시 열면 요청이 더 나가지 않는다(멱등)
 *  4. 설정 화면에서 **나간 뒤**에도 probe 가 4칸이다 — 실린 CSS 가 뿌리 안에 갇혀 밖을 덮지 않는다
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

const TEMPLATE = 'sirsoft-basic';

/** probe 요소의 계산값을 재는 코드 — 반응형 변형이 살아 있으면 4칸이다 */
const PROBE = `(() => {
  const probe = document.createElement('div');
  probe.className = 'grid grid-cols-2 lg:grid-cols-4';
  probe.style.width = '1000px';
  for (let i = 0; i < 4; i += 1) probe.appendChild(document.createElement('div'));
  document.body.appendChild(probe);
  const gtc = getComputedStyle(probe).gridTemplateColumns;
  const widths = [...probe.children].map((c) => Math.round(c.getBoundingClientRect().width));
  probe.remove();
  return { gtc, widths };
})()`;

/** 지금 문서에 실린 설정 묶음 CSS 장수 */
const SETTINGS_SHEETS = `[...document.styleSheets].map((s) => s.href || '').filter((h) => h.includes('/settings/settings.css')).length`;

// @scenario case=settings_bundle_load
// @effects settings_bundles_loaded_on_admin
test('설정 묶음은 그 화면에 들어갈 때만 실리고, 그 CSS 가 관리자 화면의 반응형 규칙을 덮지 않는다', async ({ page }) => {
  test.setTimeout(240_000);

  const token = issueToken('core.templates.read', 'core.templates.settings');
  await authenticatePage(page, token);
  await page.setViewportSize({ width: 1440, height: 900 });

  const settingsRequests: string[] = [];
  page.on('response', (response) => {
    const url = response.url();

    if (/\/settings\/settings\.(css|iife\.js)/.test(url)) {
      settingsRequests.push(`${response.status()} ${url.replace(/^https?:\/\/[^/]+/, '').split('?')[0]}`);
    }
  });

  // 1. 관리자 대시보드 — settings.css 0장, probe 4칸
  await page.goto('/admin/dashboard');
  await expect(page.locator('#app')).not.toBeEmpty({ timeout: 60_000 });
  await page.waitForLoadState('networkidle');

  expect(await page.evaluate(SETTINGS_SHEETS)).toBe(0);
  expect(settingsRequests, '대시보드에서 설정 묶음을 받았다').toEqual([]);

  const onDashboard = (await page.evaluate(PROBE)) as { gtc: string; widths: number[] };
  expect(onDashboard.widths, `대시보드 probe: ${onDashboard.gtc}`).toEqual([250, 250, 250, 250]);

  // 2. 설정 화면 진입 — 그 템플릿 묶음 1쌍만 200
  await page.goto(`/admin/templates/${TEMPLATE}/settings`);
  await expect(page.locator(`.${TEMPLATE}-settings`)).toBeVisible({ timeout: 60_000 });
  await page.waitForLoadState('networkidle');

  expect(settingsRequests.sort()).toEqual([
    `200 /api/templates/assets/${TEMPLATE}/settings/settings.css`,
    `200 /api/templates/assets/${TEMPLATE}/settings/settings.iife.js`,
  ]);
  expect(await page.evaluate(SETTINGS_SHEETS)).toBe(1);

  // 3. 같은 화면을 다시 열어도 요청이 더 나가지 않는다 (멱등)
  const afterFirstEntry = settingsRequests.length;
  await page.getByTestId('template-settings-tab').first().click();
  await page.waitForTimeout(500);
  expect(settingsRequests.length, '같은 화면에서 묶음을 다시 받았다').toBe(afterFirstEntry);

  // 4. 설정 화면에서 나간 뒤 — 실린 CSS 가 뿌리 안에 갇혀 밖을 덮지 않는다
  await page.goto('/admin/users');
  await expect(page.locator('#app')).not.toBeEmpty({ timeout: 60_000 });
  await page.waitForLoadState('networkidle');

  const afterLeaving = (await page.evaluate(PROBE)) as { gtc: string; widths: number[] };
  expect(afterLeaving.widths, `나간 뒤 probe: ${afterLeaving.gtc}`).toEqual([250, 250, 250, 250]);
});
