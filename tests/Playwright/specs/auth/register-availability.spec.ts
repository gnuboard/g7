/**
 * E2E: 가입 화면의 실시간 중복 확인 (7.2.2).
 *
 * 비로그인 방문자가 가입 화면에서 이메일·닉네임·휴대폰 칸을 벗어나면(blur) `POST /api/auth/availability` 가 한 번 나가고,
 * 칸 아래에 가용 여부 문구(role=status)가 뜬다. 같은 값으로 다시 벗어나면 요청을 다시 보내지 않고, 빈 칸은 보내지 않는다
 * (브라우저 실측에서 같은 값 3회 blur 가 요청 7건으로 번진 회귀를 이 spec 이 잠근다). 모바일 폭(390)에서도 문구가 칸 아래에
 * 겹침 없이 붙고 가로 스크롤이 생기지 않는다.
 *
 * **사이트 상태 안전**: 아무것도 저장하지 않는다(확인 API 는 읽기 전용). 이미 있는 메일은 발급한 시험 관리자 계정의 메일을 쓴다.
 * 가입이 닫힌 사이트, 또는 닉네임·휴대폰을 가입 항목으로 쓰지 않는 사이트는 그 부분만 건너뛰고 사유를 남긴다.
 *
 * 축 요약(마커 아님 — 평문): caller=guest, field=email, field=nickname, field=mobile
 *
 * 효과 요약(마커 아님 — 평문): availability_reports_reason_per_field, availability_reveals_only_availability
 */
import type { Page, Request } from '@playwright/test';
import { test, expect, issueToken } from '../../fixtures/auth';
import { dismissCookieBanner } from '../../fixtures/member-fields';

test.describe.configure({ mode: 'serial', timeout: 120_000 });

const tag = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;

/** 시험 관리자의 메일 — 「이미 쓰는 메일」 표본 */
let takenEmail = '';

test.beforeAll(async ({ playwright }, testInfo) => {
  const token = issueToken();
  const api = await playwright.request.newContext({ baseURL: testInfo.project.use.baseURL, ignoreHTTPSErrors: true });
  const me = await api.get('/api/me', { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } });
  takenEmail = String((await me.json())?.data?.email ?? '');
  await api.dispose();
  expect(takenEmail, '시험 계정의 메일을 읽지 못했습니다').toContain('@');
});

/**
 * 가입 화면을 열고 가입 항목 계약을 받는다. 가입이 닫힌 사이트면 건너뛴다.
 *
 * @param page 비로그인 페이지
 * @returns 가입 화면이 받은 항목 키 목록
 */
async function openRegister(page: Page): Promise<string[]> {
  const fieldsResponse = page.waitForResponse(
    (r) => r.url().includes('/api/auth/register/fields') && r.request().method() === 'GET',
    { timeout: 60_000 },
  );
  await page.goto('/register');
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
  await dismissCookieBanner(page);

  if (await page.locator('#registration_closed_card').isVisible().catch(() => false)) {
    test.skip(true, '가입이 닫힌 사이트라 가입 화면 확인을 잴 수 없다');
  }

  const body = await (await fieldsResponse).json();
  await page.locator('#registerForm').waitFor({ state: 'visible', timeout: 30_000 });

  return ((body?.data?.fields ?? []) as Array<Record<string, any>>)
    .filter((field) => !field.readonly && !field.deferred)
    .map((field) => String(field.key));
}

/**
 * 확인 API 요청을 모은다.
 *
 * @param page 페이지
 * @returns 지금까지 나간 확인 요청 본문 목록(참조가 계속 채워진다)
 */
function collectAvailabilityRequests(page: Page): Array<Record<string, unknown>> {
  const bodies: Array<Record<string, unknown>> = [];
  page.on('request', (request: Request) => {
    if (request.method() === 'POST' && new URL(request.url()).pathname === '/api/auth/availability') {
      bodies.push((request.postDataJSON() ?? {}) as Record<string, unknown>);
    }
  });

  return bodies;
}

/**
 * 칸에 값을 넣고 칸을 벗어나 확인 응답을 기다린다.
 *
 * @param page 페이지
 * @param selector 입력칸 선택자
 * @param value 값
 * @returns 확인 응답 본문
 */
async function blurWith(page: Page, selector: string, value: string): Promise<any> {
  const response = page.waitForResponse(
    (r) => r.request().method() === 'POST' && new URL(r.url()).pathname === '/api/auth/availability',
    { timeout: 20_000 },
  );
  const input = page.locator(selector).first();
  await input.fill(value);
  await input.blur();

  const answered = await response;
  expect(answered.status(), '확인 API 가 실패했습니다').toBe(200);

  return answered.json();
}

/**
 * @scenario caller=guest, field=email
 * @effects availability_reports_reason_per_field, availability_reveals_only_availability
 */
test('@smoke 이메일 칸을 벗어나면 이미 쓰는 메일은 빨강, 새 메일은 초록 문구가 칸 아래에 뜬다', async ({ page }) => {
  await openRegister(page);
  const status = page.locator('#register_email_availability');

  const taken = await blurWith(page, '#registerForm input[name="email"]', takenEmail);
  expect(taken?.data?.available).toBe(false);
  // 가용 여부와 문구만 — 다른 회원의 정보는 싣지 않는다.
  expect(Object.keys(taken?.data ?? {}).sort()).toEqual(expect.arrayContaining(['available']));
  expect(JSON.stringify(taken)).not.toMatch(/"(id|uuid|name|nickname|mobile)"\s*:/);
  await expect(status).toBeVisible({ timeout: 10_000 });
  await expect(status).toHaveAttribute('role', 'status');
  await expect(status).toHaveClass(/text-red-600/);
  expect((await status.innerText()).trim()).not.toMatch(/^(auth|validation|errors)\./);

  const fresh = await blurWith(page, '#registerForm input[name="email"]', `i935-e2e-${tag}@example.test`);
  expect(fresh?.data?.available).toBe(true);
  await expect(status).toHaveClass(/text-green-700/, { timeout: 10_000 });
});

/**
 * @scenario caller=guest, field=email
 * @effects availability_reports_reason_per_field
 */
test('같은 값으로 다시 벗어나도, 빈 칸으로 벗어나도 확인 요청을 다시 보내지 않는다', async ({ page }) => {
  await openRegister(page);
  const requests = collectAvailabilityRequests(page);
  const email = page.locator('#registerForm input[name="email"]').first();

  await blurWith(page, '#registerForm input[name="email"]', `i935-e2e-same-${tag}@example.test`);
  for (let i = 0; i < 2; i += 1) {
    await email.focus();
    await email.blur();
  }
  await page.waitForTimeout(1500);
  expect(requests.length, `같은 값 blur 3회가 요청 ${requests.length}건이 됐습니다`).toBe(1);

  await email.fill('');
  await email.blur();
  await page.waitForTimeout(1000);
  expect(requests.length, '빈 칸 blur 가 요청을 보냈습니다').toBe(1);

  await blurWith(page, '#registerForm input[name="email"]', `i935-e2e-next-${tag}@example.test`);
  expect(requests.length).toBe(2);
});

/**
 * @scenario caller=guest, field=nickname, field=mobile
 * @effects availability_reports_reason_per_field
 */
test('닉네임·휴대폰 칸도 벗어나면 확인 문구가 그 칸 아래에 뜬다', async ({ page }) => {
  const keys = await openRegister(page);
  const targets = (['nickname', 'mobile'] as const).filter((key) => keys.includes(key));
  test.skip(targets.length === 0, '이 사이트는 닉네임·휴대폰을 가입 항목으로 쓰지 않는다');

  for (const key of targets) {
    const digits = String(Math.floor(Math.random() * 1e7)).padStart(7, '0');
    const value = key === 'nickname' ? `i935e2e${tag}` : `010-9${digits.slice(0, 3)}-${digits.slice(3)}`;
    const body = await blurWith(page, `#registerForm #field_${key} input`, value);
    expect(body?.data?.available, `${key} 가용 판정`).toBe(true);

    const status = page.locator(`#mf_availability_${key}`);
    await expect(status, `${key} 문구`).toBeVisible({ timeout: 10_000 });
    await expect(status).toHaveAttribute('aria-live', 'polite');
    await expect(status).toHaveClass(/text-green-700/);
  }
});

/**
 * @scenario caller=guest, field=email
 * @effects availability_reports_reason_per_field
 */
test('모바일 폭(390)에서도 문구가 칸 아래에 겹침 없이 붙고 가로 스크롤이 없다', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openRegister(page);

  await blurWith(page, '#registerForm input[name="email"]', takenEmail);
  const status = page.locator('#register_email_availability');
  await expect(status).toBeVisible({ timeout: 10_000 });

  const layout = await page.evaluate(() => {
    const input = document.querySelector('#registerForm input[name="email"]')!.getBoundingClientRect();
    const message = document.querySelector('#register_email_availability')!.getBoundingClientRect();

    return {
      inputBottom: input.bottom,
      messageTop: message.top,
      messageRight: message.right,
      scrollWidth: document.documentElement.scrollWidth,
      innerWidth: window.innerWidth,
    };
  });
  expect(layout.messageTop, '문구가 입력칸과 겹칩니다').toBeGreaterThanOrEqual(layout.inputBottom);
  expect(layout.messageRight).toBeLessThanOrEqual(layout.innerWidth);
  expect(layout.scrollWidth, '가로 스크롤이 생겼습니다').toBeLessThanOrEqual(layout.innerWidth);
});
