/**
 * E2E: 템플릿 설정 화면을 레이아웃 편집기로 열었을 때 그 템플릿 설정 묶음이 실리는지 잰다 (공개 #167 라운드 6)
 *
 * 배경: 설정 화면 묶음 적재는 `handleRouteChange()` 가 `route.layout` 이 `{식별자}.template_settings`
 * 인지 보고 결정한다. 편집기 미리보기는 `route.layout` 이 리터럴 `'__preview__'` 라 그 판정에서 빠진다.
 * 설정 화면 레이아웃은 활성 관리자 템플릿에 `{소유}.template_settings` 로 교차 등록되고 **편집기 트리에
 * 실제로 노출된다**(실측 2026-12-03: 4건) — 종전에는 부팅 때 전 템플릿 묶음을 미리 실어 우연히 그려졌고
 * 지연 적재로 바꾸면서 이 경로가 판정에서 빠졌다.
 *
 * **이 spec 은 재는 쪽이다** — 트리에 노출된 설정 화면을 골랐을 때 묶음 요청·시트·캔버스가 어떻게 되는지
 * 측정해 보고한다. 단언은 「측정이 성립했는가」와 「트리에 그 항목이 실재한다」까지 둔다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 *
 * 소유 매니페스트: tests/scenarios/template-settings.yaml (효과 매핑은 각 test 주석에 둔다).
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

/** 설정 화면 레이아웃을 교차 등록해 들고 있는 활성 관리자 템플릿 */
const ADMIN_TEMPLATE = 'sirsoft-admin_basic';

// @scenario case=settings_bundle_load
// @effects settings_bundle_loaded_for_editor_canvas
test('편집기 트리의 설정 화면을 골랐을 때 묶음 적재·시트·캔버스를 잰다', async ({ page }) => {
  test.setTimeout(300_000);

  const bundleRequests: string[] = [];
  const langRequests: string[] = [];
  const consoleErrors: string[] = [];
  page.on('response', (res) => {
    const p = new URL(res.url()).pathname;

    if (/\/settings\/settings\.(css|iife\.js)$/.test(p)) bundleRequests.push(`${res.status()} ${p}`);
    // 설정 화면 문구는 공개 다국어 응답에서 빠졌다 — 편집기도 관리자 인증 경로로 받아야 글자가 뜬다
    if (/\/api\/admin\/templates\/[\w-]+\/settings\/lang\//.test(p)) langRequests.push(`${res.status()} ${p}`);
  });
  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text().slice(0, 140));
  });

  const token = issueToken('core.templates.layouts.edit', 'core.templates.read', 'core.templates.settings');
  await authenticatePage(page, token);
  await page.setViewportSize({ width: 1440, height: 900 });

  await page.goto(`/admin/layout-editor/${ADMIN_TEMPLATE}?route=%2Fadmin`);
  await page.waitForSelector('[data-testid^="g7le-"]', { timeout: 90_000 });
  // 트리가 채워질 때까지 기다린다 — 비어 있는 트리로 판정하면 항등식이 된다.
  await page.waitForSelector('text=/layouts\\/.*\\.g7\\.html/', { timeout: 90_000 });

  const tree = await page.evaluate(() => ({
    treeEntries: document.body.innerText.match(/layouts\/[\w./-]+\.g7\.html/g)?.length ?? 0,
    settingsLayoutEntries: [...new Set(document.body.innerText.match(/[\w-]+\.template_settings/g) ?? [])],
  }));

  expect(tree.treeEntries, '트리가 비어 있어 측정이 성립하지 않았다').toBeGreaterThan(0);
  expect(tree.settingsLayoutEntries.length, '트리에 설정 화면이 없으면 이 축은 성립하지 않는다').toBeGreaterThan(0);

  /**
   * 지금 캔버스·시트 상태를 센다.
   *
   * @param owner 소유 템플릿 식별자(뿌리 클래스 판정용)
   * @return 측정값
   */
  const measure = (owner: string) => page.evaluate((id) => ({
    settingsSheets: [...document.styleSheets]
      .map((s) => s.href || '')
      .filter((h) => h.includes('/settings/settings.css')).length,
    settingsLinkCount: document.querySelectorAll('link[id^="ext-bundle-css-template-settings-"]').length,
    // 적용 범위 — 그 `<link>` 가 켜져 있는지. 편집기는 `routeChange` 를 내지 않아 끄는 쪽을 캔버스가 직접 부른다.
    settingsLinkEnabled: [...document.querySelectorAll('link[id^="ext-bundle-css-template-settings-"]')]
      .filter((el) => !(el as HTMLLinkElement).disabled).length,
    ownerRootPresent: !!document.querySelector(`.${id}-settings`),
    // 캔버스는 `[data-g7le-preview-stage]` 안에 그려진다 — 그 안의 요소 수·글자 수로 「그려졌는가」를 본다.
    canvasElements: document.querySelector('[data-g7le-preview-stage]')?.querySelectorAll('*').length ?? -1,
    canvasTextLength: (document.querySelector('[data-g7le-preview-stage]') as HTMLElement | null)?.innerText.length ?? -1,
    unknownComponentNotices: (document.body.innerText.match(/등록되지 않은|Unknown component|찾을 수 없습니다/g) ?? []).length,
  }), owner);

  // **대조군 먼저** — 보통 레이아웃을 고르면 캔버스가 그려진다. 이걸 재지 않으면 설정 화면의 0 이
  // 「탐침이 틀렸다」와 구별되지 않는다(항등식 방지).
  await page.locator('text=/^layouts\\/[\\w./-]+\\.g7\\.html$/').first().click({ timeout: 60_000 });
  await page.waitForTimeout(8_000);
  const control = await measure('sirsoft-basic');
  await page.screenshot({ path: 'storage/app/public/i167-editor-control.png', fullPage: false });

  // 운영자 조작: 트리에서 그 설정 화면을 고른다.
  const target = tree.settingsLayoutEntries[0];
  await page.locator(`text=/${target.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}/`).first().click({ timeout: 60_000 });
  await page.waitForTimeout(8_000);

  const measured = await measure(target.replace('.template_settings', ''));
  await page.screenshot({ path: 'storage/app/public/i167-editor-settings.png', fullPage: false });

  // 설정 화면을 본 **뒤 다른 레이아웃으로 돌아간다** — 편집기에 머무는 동안 그 CSS 가 켜진 채 남으면
  // 가두기 없는 제3자 템플릿일 때 편집기 화면 배치가 그대로 덮인다(공개 #167 라운드 7).
  await page.locator('text=/^layouts\\/[\\w./-]+\\.g7\\.html$/').first().click({ timeout: 60_000 });
  await page.waitForTimeout(5_000);
  const afterLeaving = await measure(target.replace('.template_settings', ''));

  console.log('[설정 화면 편집기 미리보기 실측]', JSON.stringify({
    target,
    settingsLayoutEntries: tree.settingsLayoutEntries,
    bundleRequests,
    langRequests,
    consoleErrors: consoleErrors.slice(0, 6),
    control,
    settings: measured,
    afterLeaving,
  }));

  // 대조군은 설정 묶음을 부르지 않는다 — 항등식 방지.
  expect(control.settingsLinkCount, '보통 레이아웃에서도 묶음이 실렸다 — 측정이 성립하지 않는다').toBe(0);

  // 설정 화면을 고르면 그 템플릿 묶음 1쌍을 받고, 격리 레지스트리에 반영돼 화면이 그려야 한다.
  expect(bundleRequests.sort(), '설정 화면을 고랐는데 묶음을 받지 않았다').toEqual([
    `200 /api/templates/assets/${ADMIN_TEMPLATE}/settings/settings.css`,
    `200 /api/templates/assets/${ADMIN_TEMPLATE}/settings/settings.iife.js`,
  ]);
  expect(measured.settingsLinkCount).toBe(1);
  expect(
    measured.ownerRootPresent,
    '묶음은 실렸는데 화면 뿌리가 없다 — 격리 레지스트리 반영·재렌더링이 안 됐다',
  ).toBe(true);
  expect(
    measured.canvasElements,
    '캔버스가 빈 틀에 멈췄다',
  ).toBeGreaterThan(control.canvasElements);
  expect(measured.unknownComponentNotices).toBe(0);

  // 적용 범위 — 그 화면에서는 켜져 있고, 나가면 꺼진다.
  expect(measured.settingsLinkEnabled, '설정 화면인데 그 CSS 가 꺼져 있다 — 모양이 달라진다').toBe(1);
  expect(
    afterLeaving.settingsLinkEnabled,
    '설정 화면을 떠났는데 그 CSS 가 켜진 채 남았다 — 편집기 화면 배치가 덮인다',
  ).toBe(0);
  expect(afterLeaving.settingsLinkCount, '`<link>` 자체는 남는다 — 재요청 없이 적용만 끈다').toBe(1);

  // 문구 — 공개 응답에서 빠진 설정 화면 문구를 관리자 인증 경로로 받아야 글자가 뜬다.
  // 주소 접미사(`.json`)는 자산 URL 모드에 따라 붙거나 빠진다 — 그 모드까지 고정하지 않는다.
  const owner = target.replace('.template_settings', '');
  expect(
    langRequests.filter((line) => line.startsWith(`200 /api/admin/templates/${owner}/settings/lang/ko`)),
    '설정 화면 문구를 받지 않았다 — 미리보기 글자가 부품에 박힌 대체 문구로 뜬다',
  ).not.toEqual([]);

  expect(consoleErrors).toEqual([]);
});
