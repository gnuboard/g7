/**
 * E2E: 관리자 템플릿 상세 창 — 호환성 점검 (코어 7.2.3, 공개 #166)
 *
 * 점검은 읽기 전용이라 실서버 데이터를 바꾸지 않는다. 첫 시험은 설치된 관리자 템플릿을 실제로 점검하고, 상태별 화면(오류·빈 결과·
 * 실패)과 다른 템플릿으로 옮겨 가는 흐름은 응답을 고정해 잰다.
 *
 * 소유 매니페스트: tests/scenarios/template-compat-check.yaml
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Locator, Page } from '@playwright/test';

test.describe.configure({ timeout: 90_000 });

const row = (identifier: string, name: string) => ({
  identifier, vendor: 'e2e', name, version: '1.0.0', description: 'e2e', type: 'user', status: 'inactive', stuck_update: false,
  update_available: false, dependencies: [], integrations: [], locales: ['ko'], core_compatible: true, dependencies_met: true,
  abilities: { can_install: true, can_activate: true, can_uninstall: true },
});

/** 수준별 건수로 점검 결과를 만든다. */
const result = (identifier: string, counts: Record<string, number>) => {
  const levels = ['error', 'warning', 'notice', 'review'];
  return {
    success: true, message: 'ok',
    data: {
      template: { identifier, type: 'user', version: '1.0.0', g7_version: '>=7.0.0', base_core: '7.0.0' },
      core_version: '7.2.3', checked_at: '2026-12-15T03:00:00+00:00', checked: { layouts: 10, extensions: 20 },
      summary: Object.fromEntries(levels.map((l) => [l, counts[l] ?? 0])),
      items: levels.flatMap((l) => Array.from({ length: counts[l] ?? 0 }, (_, i) => ({
        code: `${l}.x`, level: l, category: 'x', subject: `${l}-${i}`, location: { layout: null, node: null, label: 'mypage/profile-edit · html_editor' },
        title: `${identifier} ${l} 제목 ${i}`, message: '증상', fix: '고칠 곳 문구', doc: 'docs/a.md', doc_label: '문서', doc_url: 'https://example.com/a',
      }))),
    },
  };
};

/** 사용자 템플릿 두 개짜리 목록과 상세를 고정하고, 점검 응답은 주어진 함수로 낸다. */
async function stub(page: Page, respond: (identifier: string) => { status: number; body: unknown }): Promise<string[]> {
  const calls: string[] = [];
  const rows = [row('e2e-first', 'E2E 첫째 템플릿'), row('e2e-second', 'E2E 둘째 템플릿')];
  const json = (body: unknown, status = 200) => ({ status, contentType: 'application/json', body: JSON.stringify(body) });
  await page.route(/\/api\/admin\/templates\?/, (route) => route.fulfill(json({
    success: true, message: 'ok', data: { data: rows, pagination: { total: 2, current_page: 1, last_page: 1, per_page: 12 }, meta: {}, abilities: { can_install: true, can_activate: true, can_uninstall: true } },
  })));
  await page.route(/\/api\/admin\/templates\/e2e-(first|second)$/, (route) => {
    const id = new URL(route.request().url()).pathname.split('/').pop()!;
    return route.fulfill(json({ success: true, message: 'ok', data: rows.find((r) => r.identifier === id) }));
  });
  await page.route(/\/api\/admin\/templates\/[^/]+\/compat-check/, async (route) => {
    const id = new URL(route.request().url()).pathname.split('/').slice(-2)[0];
    calls.push(id);
    await new Promise((r) => setTimeout(r, 300));
    const r = respond(id);
    await route.fulfill(json(r.body, r.status));
  });
  return calls;
}

/** 카드를 눌러 상세 창을 열고 점검 구획을 돌려준다. */
async function openDetail(page: Page, name: string): Promise<Locator> {
  await page.getByText(name, { exact: true }).first().click();
  const section = page.locator('#compat_check_section');
  await expect(section).toBeVisible({ timeout: 20_000 });
  return section;
}

/**
 * @scenario case=screen_clean
 * @effects compat_section_runs_check_for_shown_template, compat_section_shows_summary_and_groups
 */
test('설치된 관리자 템플릿을 실제로 점검한다 — 요청 1건, 배지 = 응답 요약, 오류·경고 0', async ({ page }) => {
  await authenticatePage(page, issueToken('core.templates.read'));
  await page.goto('/admin/templates/admin');
  await openDetail(page, 'Admin Basic');

  const waiting = page.waitForResponse((r) => r.url().includes('/api/admin/templates/sirsoft-admin_basic/compat-check'), { timeout: 60_000 });
  await page.locator('#compat_check_run_0').click();
  const response = await waiting;
  expect(response.status()).toBe(200);
  const { data } = await response.json();

  expect([data.summary.error, data.summary.warning]).toEqual([0, 0]);
  await expect(page.locator('#compat_check_meta')).toBeVisible({ timeout: 20_000 });
  if (data.items.length === 0) await expect(page.locator('#compat_check_clean')).toBeVisible();
  else for (const level of Object.keys(data.summary)) await expect(page.locator(`#compat_summary_${level} > :last-child`)).toHaveText(String(data.summary[level]));
  expect(await page.locator('#compat_check_section').innerText()).not.toMatch(/templates\.compat|\{\{/);
});

/**
 * @scenario case=screen_defect
 * @effects compat_section_runs_check_for_shown_template, compat_section_shows_summary_and_groups
 */
test('빠르게 세 번 눌러도 요청은 한 번이고, 묶음·「고칠 곳」이 펼쳐지며 좁은 폭에서 넘치지 않는다', async ({ page }) => {
  const calls = await stub(page, (id) => ({ status: 200, body: result(id, { error: 2, warning: 1, notice: 1, review: 2 }) }));
  await authenticatePage(page, issueToken('core.templates.read'));
  await page.goto('/admin/templates/user');
  const section = await openDetail(page, 'E2E 첫째 템플릿');

  await page.evaluate(() => { const b = document.querySelector<HTMLButtonElement>('#compat_check_run_0')!; b.click(); b.click(); b.click(); });
  await expect(page.locator('#compat_check_summary')).toBeVisible({ timeout: 20_000 });
  expect(calls).toEqual(['e2e-first']);

  await expect(page.locator('#compat_fix_error_0')).toBeVisible();
  await expect(page.locator('#compat_item_review_0')).toHaveCount(0);
  await page.locator('#compat_group_review > button').click();
  await expect(page.locator('#compat_item_review_1')).toBeVisible();

  for (const width of [390, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await expect.poll(() => section.evaluate((s) => s.scrollWidth - s.clientWidth)).toBeLessThanOrEqual(0);
  }
});

for (const [name, status, body, selector] of [
  ['500', 500, { success: false, message: 'Server Error' }, '#compat_check_failed'],
  ['404', 404, { success: false, message: 'x' }, '#compat_check_failed'],
  ['빈 결과', 200, result('e2e-first', {}), '#compat_check_clean'],
] as const) {
  /**
   * @scenario case=screen_failed
   * @effects compat_section_shows_clean_and_failure_states
   */
  test(`응답 ${name} — 안내 상자를 보이고 다시 누를 수 있다`, async ({ page }) => {
    await stub(page, () => ({ status, body }));
    await authenticatePage(page, issueToken('core.templates.read'));
    await page.goto('/admin/templates/user');
    await openDetail(page, 'E2E 첫째 템플릿');
    await page.locator('#compat_check_run_0').click();
    await expect(page.locator(selector)).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('#compat_check_run_0')).toBeEnabled();
  });
}

/**
 * @scenario case=screen_defect
 * @effects compat_section_ignores_other_templates_result
 */
test('창을 닫고 다른 템플릿을 열면 앞 결과가 남지 않고, 점검은 그 템플릿의 주소를 부른다', async ({ page }) => {
  const calls = await stub(page, (id) => ({ status: 200, body: result(id, { error: 1 }) }));
  await authenticatePage(page, issueToken('core.templates.read'));
  await page.goto('/admin/templates/user');
  await openDetail(page, 'E2E 첫째 템플릿');
  await page.locator('#compat_check_run_0').click();
  await expect(page.getByText('e2e-first error 제목 0')).toBeVisible({ timeout: 20_000 });

  await page.keyboard.press('Escape');
  await expect(page.locator('#compat_check_section')).toHaveCount(0);
  await openDetail(page, 'E2E 둘째 템플릿');
  await expect(page.locator('#compat_check_body')).toHaveCount(0);
  await page.locator('#compat_check_run_0').click();
  await expect(page.getByText('e2e-second error 제목 0')).toBeVisible({ timeout: 20_000 });
  await expect(page.getByText('e2e-first error 제목 0')).toHaveCount(0);
  expect(calls).toEqual(['e2e-first', 'e2e-second']);
});
