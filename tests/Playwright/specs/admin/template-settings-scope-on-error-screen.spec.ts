/**
 * E2E: 설정 화면에서 「경로 없음」 화면으로 빠져도 그 템플릿 설정 CSS 가 꺼진다 (공개 #167 잔여)
 *
 * 배경: 적용 범위 전환(`ModuleAssetLoader.applyTemplateSettingsCssScope`)은 화면 처리
 * (`TemplateApp.handleRouteChange`) 안에서만 불렸다. 그런데 라우터는 맞는 라우트가 없으면
 * `routeChange` 를 내지 않고 `routeNotFound` **만** 낸다(`Router.executeNavigation()` 의
 * `if (!matchResult) { emit('routeNotFound'); return; }`). 그래서 설정 화면에서 없는 주소로
 * 이동하면 그 템플릿의 설정 CSS `<link>` 가 **켜진 채** 오류 화면에 남았다 —
 * 가두기가 적용되지 않은 제3자 템플릿이면 공개 #167 과 같은 기전으로 그 화면 배치가 틀어진다.
 *
 * 단위 시험(`resources/js/core/__tests__/TemplateApp.templateSettingsBundle.test.ts`)이 호출 자체를
 * 잠그고, 이 spec 은 **실제 문서의 `<link>.disabled` 가 정말 꺼지는지**를 잰다 — 라우터 이벤트 배타성과
 * 오류 화면 렌더가 모두 있어야 재현되는 경로다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

const TEMPLATE = 'sirsoft-basic';

/** 그 템플릿 설정 묶음 `<link>` 의 실재·켜짐 상태 */
const SETTINGS_LINK = `(() => {
  const links = [...document.querySelectorAll('link[rel="stylesheet"]')]
    .filter((l) => (l.href || '').includes('/settings/settings.css'));
  return { count: links.length, enabled: links.filter((l) => !l.disabled).length };
})()`;

/** SPA 이동 — 전체 새로고침은 문서를 새로 만들어 이 축을 지워 버린다 */
const spaNavigate = (path: string) => `(() => {
  const app = window.__templateApp;
  if (!app || typeof app.getRouter !== 'function') return 'no-router';
  const router = app.getRouter();
  if (!router) return 'no-router';
  router.navigate(${JSON.stringify(path)});
  return 'ok';
})()`;

// @scenario case=settings_bundle_load
// @effects settings_css_disabled_on_error_screens
test('설정 화면에서 없는 주소로 SPA 이동하면 그 템플릿 설정 CSS 가 꺼진다', async ({ page }) => {
  test.setTimeout(240_000);

  const token = issueToken('core.templates.read', 'core.templates.settings');
  await authenticatePage(page, token);
  await page.setViewportSize({ width: 1440, height: 900 });

  // 1. 설정 화면 — 그 템플릿 묶음 1장이 **켜져** 있다 (앞 단계를 먼저 잰다)
  await page.goto(`/admin/templates/${TEMPLATE}/settings`);
  await expect(page.locator(`.${TEMPLATE}-settings`)).toBeVisible({ timeout: 60_000 });
  await page.waitForLoadState('networkidle');

  const onSettings = (await page.evaluate(SETTINGS_LINK)) as { count: number; enabled: number };
  expect(onSettings.count, '설정 화면에 묶음 CSS 가 실리지 않았다 — 뒤 단계를 잴 수 없다').toBe(1);
  expect(onSettings.enabled, '그 화면의 주인인데 CSS 가 꺼져 있다').toBe(1);

  // 2. 없는 주소로 SPA 이동 — 라우터가 `routeNotFound` 만 낸다
  expect(await page.evaluate(spaNavigate('/admin/i167-no-such-screen'))).toBe('ok');
  await page.waitForFunction(
    `(${SETTINGS_LINK}).enabled === 0`,
    undefined,
    { timeout: 30_000 },
  ).catch(() => undefined);
  await page.waitForLoadState('networkidle');

  // 설정 화면을 떠났음을 화면으로 확인한다 — 뿌리 Div 가 사라졌다
  await expect(page.locator(`.${TEMPLATE}-settings`)).toHaveCount(0, { timeout: 30_000 });

  const onNotFound = (await page.evaluate(SETTINGS_LINK)) as { count: number; enabled: number };
  expect(onNotFound.count, '`<link>` 는 문서에 남는다 — 지우는 것이 아니라 끄는 설계다').toBe(1);
  expect(onNotFound.enabled, '경로 없음 화면에 그 템플릿 설정 CSS 가 켜진 채 남았다').toBe(0);

  // 3. 대조군 — 정상 화면으로 SPA 이동했을 때도 꺼져 있다(종전부터 되던 길)
  expect(await page.evaluate(spaNavigate('/admin/users'))).toBe('ok');
  await page.waitForLoadState('networkidle');

  const onUsers = (await page.evaluate(SETTINGS_LINK)) as { count: number; enabled: number };
  expect(onUsers.enabled, '정상 이동에서도 꺼져 있어야 한다').toBe(0);
});
