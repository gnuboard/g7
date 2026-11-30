/**
 * E2E: 환경설정 > 보안 — 회원가입 카드 (7.2.2)
 *
 * 검증:
 *  1. 카드가 번역문으로 뜨고, 추가 역할 선택지는 「없음」 + 서버 후보(`_meta.registration_role_options`)와 같다
 *  2. 금지 도메인 태그·확인 제한·추가 역할을 바꿔 저장하면 200 이고, 새로고침 뒤 화면과 서버 값이 그대로다
 *  3. 범위 밖 확인 제한은 저장되지 않고 칸 아래에 이유가 뜬다(422)
 *
 * **사이트 상태 안전**: 시작 시 보안 설정을 통째로 떠 두고 매 테스트 뒤 그대로 되돌린다. 넣는 도메인은 고유 접두
 * (`i935-e2e-*.test`)라 실제 가입을 막지 않는다.
 *
 * 축 요약(마커 아님 — 평문): extra_role=none, extra_role=usable, email_domain=exact
 *
 * 효과 요약(마커 아님 — 평문): registration_card_lists_server_role_candidates, registration_card_binds_domains_and_check_limit
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';
import type { Page } from '@playwright/test';

const CARD = '#card_registration';
/** 추가 역할 선택 칸 — Select 컴포넌트는 단추를 누르면 선택지 목록(role=option)을 펼친다 */
const ROLE_BUTTON = '#field_registration_extra_role button';
const LIMIT_INPUT = 'input[name="security.register_check_rate_limit_per_minute"]';
const DOMAIN_TAGS = '#registration_blocked_email_domains_input';

const tag = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
const probeDomain = `i935-e2e-${tag}.test`;

type Security = Record<string, unknown>;

let token: string;
let snapshot: Security = {};

// 저장 → 새로고침 → 설정 재도착까지 재므로 개발 사이트에서 기본 30초를 넘는다
test.describe.configure({ mode: 'serial', timeout: 120_000 });

/**
 * 관리자 설정 API 를 브라우저에서 호출한다(화면과 같은 인증).
 *
 * @param page 페이지
 * @param path API 경로
 * @param init fetch 옵션
 * @returns 상태 코드와 본문
 */
async function api(
  page: Page,
  path: string,
  init: { method?: string; body?: unknown } = {}
): Promise<{ status: number; body: any }> {
  return page.evaluate(
    async ([bearer, url, options]: [string, string, { method?: string; body?: unknown }]) => {
      const response = await fetch(url, {
        method: options.method ?? 'GET',
        headers: {
          Authorization: `Bearer ${bearer}`,
          Accept: 'application/json',
          ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        },
        body: options.body ? JSON.stringify(options.body) : undefined,
      });

      return { status: response.status, body: await response.json().catch(() => null) };
    },
    [token, path, init] as [string, string, { method?: string; body?: unknown }]
  );
}

/**
 * 보안 탭을 열고 설정이 다 도착할 때까지 기다린다.
 *
 * @param page 페이지
 */
async function openSecurityTab(page: Page): Promise<void> {
  await page.goto('/admin/settings?tab=security');
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
  await expect(page.locator(CARD)).toBeVisible({ timeout: 20_000 });
  // 늦게 도착한 설정이 방금 친 값을 덮지 않도록 마지막 진단(IP 카드의 현재 접속 IP)을 기다린다.
  await expect(page.locator('#ip_restriction_current_ip')).toBeVisible({ timeout: 20_000 });
  await page.waitForTimeout(1000);
}

/**
 * 하단 저장 버튼을 누르고 저장 응답을 돌려준다.
 *
 * @param page 페이지
 * @returns 저장 응답 상태 코드
 */
async function clickSave(page: Page): Promise<number> {
  const save = page.waitForResponse(
    (response) =>
      response.request().method() === 'POST' && /\/api\/admin\/settings\/?$/.test(new URL(response.url()).pathname),
    { timeout: 20_000 }
  );
  await page.getByRole('button', { name: /^저장$|^Save$/ }).first().click();

  return (await save).status();
}

/**
 * 추가 역할 선택 칸을 펼쳐 선택지 이름을 읽고 다시 닫는다.
 *
 * @param page 페이지
 * @returns 선택지 이름 목록(첫 항목은 「없음」)
 */
async function roleOptionLabels(page: Page): Promise<string[]> {
  await page.locator(ROLE_BUTTON).first().click();
  const options = page.getByRole('option');
  await expect(options.first()).toBeVisible({ timeout: 5_000 });
  const labels = (await options.allInnerTexts()).map((label) => label.trim());
  await page.keyboard.press('Escape');

  return labels;
}

test.beforeAll(() => {
  token = issueToken('core.settings.read', 'core.settings.update');
});

test.beforeEach(async ({ page }) => {
  await authenticatePage(page, token);
  await openSecurityTab(page);

  if (Object.keys(snapshot).length === 0) {
    const settings = await api(page, '/api/admin/settings');
    snapshot = (settings.body?.data?.security ?? {}) as Security;
  }
});

test.afterEach(async ({ page }) => {
  if (Object.keys(snapshot).length === 0) return;
  const restored = await api(page, '/api/admin/settings', {
    method: 'POST',
    body: { _tab: 'security', security: snapshot },
  }).catch(() => ({ status: 0 }));
  expect(restored.status, '보안 설정 되돌리기가 실패했습니다').toBe(200);
});

/**
 * @scenario extra_role=none
 * @effects registration_card_lists_server_role_candidates
 */
test('@smoke 회원가입 카드가 번역문으로 뜨고 추가 역할 선택지가 서버 후보와 같다', async ({ page }) => {
  const text = (await page.locator(CARD).innerText()).trim();
  expect(text, '다국어 키가 그대로 노출됐습니다').not.toContain('$t:');
  expect(text).not.toMatch(/admin\.settings\.security\.registration\./);

  const settings = await api(page, '/api/admin/settings');
  const candidates = (settings.body?.data?._meta?.registration_role_options ?? []) as Array<{ identifier: string; name: string }>;
  const identifiers = candidates.map((option) => option.identifier);
  expect(identifiers, '관리자 역할이 후보에 섞였습니다').not.toContain('admin');
  expect(identifiers).not.toContain('user');

  const labels = await roleOptionLabels(page);
  expect(labels.length, '선택지 수가 「없음」 + 서버 후보 수와 다릅니다').toBe(candidates.length + 1);
  expect(labels.slice(1)).toEqual(candidates.map((option) => option.name));

  await expect(page.locator(`${CARD} ${LIMIT_INPUT}`)).toHaveAttribute('min', '1');
  await expect(page.locator(`${CARD} ${LIMIT_INPUT}`)).toHaveAttribute('max', '1000');
});

/**
 * @scenario extra_role=usable, email_domain=exact
 * @effects registration_card_binds_domains_and_check_limit, registration_card_lists_server_role_candidates
 */
test('금지 도메인·확인 제한·추가 역할을 저장하면 새로고침 뒤에도 그대로다', async ({ page }) => {
  const settings = await api(page, '/api/admin/settings');
  const candidate = ((settings.body?.data?._meta?.registration_role_options ?? []) as Array<{ identifier: string; name: string }>)[0];
  const role = candidate?.identifier ?? '';
  if (candidate) {
    await page.locator(ROLE_BUTTON).first().click();
    await page.getByRole('option', { name: candidate.name, exact: true }).first().click();
    await expect(page.locator(ROLE_BUTTON).first()).toContainText(candidate.name);
  } else {
    test.info().annotations.push({ type: '미커버', description: '이 사이트에 추가 역할 후보가 없어 역할 저장은 빈 값으로만 잽니다' });
  }

  await page.locator(`${DOMAIN_TAGS} input:not([type="hidden"])`).first().fill(`@${probeDomain.toUpperCase()},`);
  await expect(page.locator(DOMAIN_TAGS).getByText(probeDomain, { exact: false }).first()).toBeVisible({ timeout: 5_000 });
  await page.locator(`${CARD} ${LIMIT_INPUT}`).fill('45');

  expect(await clickSave(page)).toBe(200);

  const stored = (await api(page, '/api/admin/settings')).body?.data?.security ?? {};
  expect(stored.registration_blocked_email_domains, '도메인이 정리돼 저장되지 않았습니다').toContain(probeDomain);
  expect(Number(stored.register_check_rate_limit_per_minute)).toBe(45);
  expect(String(stored.registration_extra_role ?? '')).toBe(role);

  await page.reload();
  await openSecurityTab(page);
  await expect(page.locator(DOMAIN_TAGS).getByText(probeDomain, { exact: false }).first()).toBeVisible({ timeout: 10_000 });
  await expect(page.locator(`${CARD} ${LIMIT_INPUT}`)).toHaveValue('45');
  if (candidate) {
    await expect(page.locator(ROLE_BUTTON).first()).toContainText(candidate.name);
  }
});

/**
 * @scenario extra_role=none
 * @effects registration_card_binds_domains_and_check_limit
 */
test('범위 밖 확인 제한은 저장되지 않고 칸 아래에 이유가 뜬다', async ({ page }) => {
  await page.locator(`${CARD} ${LIMIT_INPUT}`).fill('0');
  // 브라우저의 숫자 칸 검증을 거치지 않는 경로와 같게 폼 검증을 끄고 서버 판정을 본다.
  await page.evaluate(() => document.querySelectorAll('form').forEach((form) => form.setAttribute('novalidate', '')));

  expect(await clickSave(page), '범위 밖 값이 저장돼 버렸습니다').toBe(422);
  const error = page.locator('#field_register_check_rate_limit_per_minute .form-error');
  await expect(error).toBeVisible({ timeout: 10_000 });
  expect((await error.innerText()).trim()).not.toContain('validation.');

  const after = (await api(page, '/api/admin/settings')).body?.data?.security ?? {};
  expect(after.register_check_rate_limit_per_minute).toEqual(snapshot.register_check_rate_limit_per_minute);
});
