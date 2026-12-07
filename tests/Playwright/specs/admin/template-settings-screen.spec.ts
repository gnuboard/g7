/**
 * E2E: 템플릿이 공급한 설정 화면 → 사용자 화면 반영 → 기본값으로
 *
 * 배경: 설정 화면은 템플릿이 자기 레이아웃·부품 묶음으로 공급한다(공용 화면 없음, D28·D32) — sirsoft-basic 화면 부품이 응답 sections 로 칸을 그린다.
 * 저장한 값은 사용자 화면 레이아웃 바인딩(`_global.templateSettings`)과 서버 `<html>` 표준 속성으로 나가므로,
 * 단위 시험(레이아웃 JSON·합성 컴포넌트)은 「저장 → 다음 문서에서 보인다 → 되돌리면 사라진다」를 잇지 못한다.
 *
 * 검증 (sirsoft-basic, 켜진 사용자 템플릿):
 *  1. 설정 화면 푸터 탭에서 「Powered by」 스위치를 끄고 저장하면 지금 탭 섹션(footer)만 PUT 된다
 *  2. 포인트 색·헤더 메뉴(링크 하나 추가)·푸터 소셜을 저장하면 사용자 화면 `/` 에 `<html data-g7-accent>`·헤더 메뉴 링크·푸터 소셜이 나가고 Powered by 가 사라진다
 *  3. 설정 화면 첫 탭(브랜딩)에서 「기본값으로」 → 확인 창 → POST reset 본문에 지금 탭 섹션이 실리고, 그 탭 값(포인트 색)만 기본값으로 돌아온다.
 *     다른 탭 값(헤더 메뉴·푸터 소셜·Powered by)은 그대로다 — 「기본값으로」가 본문 없이 불려 네 섹션이 통째로 되돌아가던 결함의 잠금이다
 *  4. 남은 섹션은 API 전체 초기화로 지운다 → `/` 가 기본값(기본 메뉴·Powered by 보임)으로 돌아온다
 *
 * 시험이 바꾼 값은 3·4 의 되돌리기로 전부 지운다(첨부 칸은 건드리지 않는다).
 */
import * as fs from 'node:fs';
import * as path from 'node:path';
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

const TEMPLATE = 'sirsoft-basic';
const SETTINGS_API = `/api/admin/templates/${TEMPLATE}/settings`;

/**
 * 템플릿이 선언한 헤더 메뉴 기본값 — 손으로 적지 않는다.
 *
 * 메뉴 종류가 늘면(쿠폰존, 새글 모음) 선언 파일만 바뀌고 손으로 적은 기대값은 낡아, 「전체 초기화 뒤 기본값으로 돌아온다」
 * 단언이 기능과 무관하게 실패했다. 선언 파일에서 읽어 기대값이 선언을 따라가게 한다.
 */
const DECLARED_MENU: Array<{ id: string; kind: string }> = (
  JSON.parse(
    fs.readFileSync(path.resolve(process.cwd(), 'templates/_bundled', TEMPLATE, 'config/settings/defaults.json'), 'utf-8'),
  ).defaults.header.menu as Array<{ id: string; kind: string }>
).map(({ id, kind }) => ({ id, kind }));

// @scenario case=settings_layout
// @effects settings_layout_saves_template_settings, template_settings_exposed_to_global, standard_attributes_rendered, settings_reset_to_defaults, settings_reset_limited_to_current_section
test('템플릿이 공급한 설정 화면에서 저장한 값이 사용자 화면에 나가고 「기본값으로」 는 지금 탭만 되돌린다', async ({ page, request }) => {
  test.setTimeout(240_000);
  const token = issueToken('core.templates.read', 'core.templates.settings');
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  await authenticatePage(page, token);

  // 1. 설정 화면 — 푸터 탭에서 스위치를 끄고 저장(지금 탭 섹션만 보낸다)
  await page.goto(`/admin/templates/${TEMPLATE}/settings?tab=footer`);
  const poweredBy = page.locator('#template_settings_field_footer_show_powered_by');
  await expect(poweredBy).toBeVisible({ timeout: 30_000 });
  await poweredBy.locator('[role="switch"], input[type="checkbox"], button').first().click();

  const putRequest = page.waitForRequest((r) => r.url().endsWith(SETTINGS_API) && r.method() === 'PUT');
  const putResponse = page.waitForResponse((r) => r.url().endsWith(SETTINGS_API) && r.request().method() === 'PUT');
  await page.locator('#save_button').click();
  expect(Object.keys((await putRequest).postDataJSON())).toEqual(['footer']);
  expect((await putResponse).status()).toBe(200);

  // 2. 다른 섹션 값은 같은 저장 API 로 — 포인트 색·헤더 메뉴(기본 메뉴 + 링크 하나)·푸터 소셜
  const DEFAULT_MENU = DECLARED_MENU;
  expect(DEFAULT_MENU.length, '선언 기본 메뉴를 읽지 못했다').toBeGreaterThan(0);
  const saved = await request.put(SETTINGS_API, {
    headers,
    data: {
      branding: { accent: 'green' },
      header: { menu: [...DEFAULT_MENU, { id: 'qa434notice', kind: 'link', label: { ko: '공지434', en: 'Notice434' }, url: '/board/notice', new_tab: false }] },
      footer: { social_youtube: 'https://www.youtube.com/@g7-434' },
    },
  });
  expect(saved.status()).toBe(200);

  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('data-g7-accent', 'green');
  await expect(page.getByTestId('nav-menu-link').filter({ hasText: '공지434' }).first()).toHaveAttribute('href', /\/board\/notice$/, { timeout: 30_000 });
  const youtube = page.getByTestId('footer-social-links').locator('a[href="https://www.youtube.com/@g7-434"]');
  await expect(youtube).toHaveCount(1);
  await expect(youtube).toHaveAttribute('rel', 'noopener noreferrer');
  await expect(page.getByTestId('footer-powered-by')).toHaveCount(0);

  // 3. 첫 탭(브랜딩)에서 「기본값으로」 → 확인 창 → POST reset 본문에 지금 탭 섹션이 실린다
  await page.goto(`/admin/templates/${TEMPLATE}/settings`);
  await expect(page.getByTestId('template-settings-reset')).toBeVisible({ timeout: 30_000 });
  await page.getByTestId('template-settings-reset').click();
  const resetRequest = page.waitForRequest((r) => r.url().endsWith(`${SETTINGS_API}/reset`) && r.method() === 'POST');
  const resetResponse = page.waitForResponse((r) => r.url().endsWith(`${SETTINGS_API}/reset`) && r.request().method() === 'POST');
  await page.getByTestId('template_settings_reset_confirm').click();
  expect((await resetRequest).postDataJSON()).toEqual({ section: 'branding' });
  expect((await resetResponse).status()).toBe(200);

  // 지금 탭 값만 돌아오고 다른 탭 값은 그대로다
  const partial = await (await request.get(SETTINGS_API, { headers })).json();
  expect(partial.data.settings.branding.accent).toBe('blue');
  expect(partial.data.settings.header.menu.map((item: { kind: string }) => item.kind)).toContain('link');
  expect(partial.data.settings.footer.social_youtube).toBe('https://www.youtube.com/@g7-434');
  expect(partial.data.settings.footer.show_powered_by).toBe(false);

  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('data-g7-accent', 'blue');
  await expect(page.getByTestId('nav-menu-link').filter({ hasText: '공지434' }).first()).toBeVisible({ timeout: 30_000 });
  await expect(page.getByTestId('footer-powered-by')).toHaveCount(0);

  // 4. 남은 섹션은 API 전체 초기화로 지운다
  expect((await request.post(`${SETTINGS_API}/reset`, { headers })).status()).toBe(200);

  await page.goto('/');
  // 헤더가 그려진 뒤에 없음을 본다 — 그리기 전 0 건으로 통과하지 않게
  await expect(page.getByTestId('header-menu-nav').first()).toBeVisible({ timeout: 30_000 });
  await expect(page.getByTestId('nav-menu-link').filter({ hasText: '공지434' })).toHaveCount(0);
  await expect(page.getByTestId('footer-social-links').locator('a[href="https://www.youtube.com/@g7-434"]')).toHaveCount(0);
  await expect(page.getByTestId('footer-powered-by')).toBeVisible();

  // 저장 파일이 남지 않았는지 — 되돌린 뒤 조회 응답은 선언 기본값이다
  const after = await (await request.get(SETTINGS_API, { headers })).json();
  expect(after.data.settings.branding.accent).toBe('blue');
  expect(after.data.settings.header.menu.map((item: { kind: string }) => item.kind)).toEqual(DECLARED_MENU.map((item) => item.kind));
  expect(after.data.settings.footer.show_powered_by).toBe(true);
});
