/**
 * 개인결제 — 비회원 무통장 한 바퀴 (관리자 만들기 → 링크 복사 → 고객 결제 → 입금 확인 → 고객 화면 완료).
 *
 * 관리자가 작성 화면에서 비회원(이름·휴대폰만) 개인결제를 만들고, 상세 화면의 결제 링크 [복사]로 주소를 얻는다.
 * 로그인하지 않은 새 브라우저 컨텍스트에서 그 링크를 열어 무통장을 고르고 [결제하기]를 누르면 입금 대기가 된다.
 * 관리자가 상세 화면 [입금 확인]에서 청구액을 적어 확인하면, 고객이 같은 링크를 새로고침했을 때 결제 완료 화면이 선다.
 *
 * PG 결제창(카드·가상계좌 등)은 여기서 다루지 않는다 — 결제대행사 테스트 결제창 실측이 맡는다.
 *
 * 전제(라이브 사이트):
 *   - 쇼핑몰 환경설정 「주문설정」에서 무통장 입금(`dbank`)이 켜져 있고 「개인결제」 카드에서도 골라져 있다.
 *   - 무통장 입금 계좌가 하나 이상 등록돼 있다.
 *   전제가 없으면 시험은 이유와 함께 건너뛴다.
 *
 * 정리: 만든 개인결제는 끝에 관리자 API 로 지운다. 단, **결제 기록(거래 행)이 생긴 건은 삭제가 막힌다**(서버 규칙 —
 * 결제 장부 보존). 결제 대기·입금 대기에서 멈춘 건은 취소한 뒤 남고, 결제 완료까지 간 건은 그대로 남는다.
 * 남는 건은 결제 내용이 `E2E 개인결제 무통장 ` 으로 시작하므로 목록 검색으로 찾을 수 있다(금액 1,000원, 받는 사람 비회원).
 */
import type { APIRequestContext, Browser, Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/ecommerce-auth';
// 7단계 상위 = 코어 루트의 tests/Playwright/fixtures/auth.ts — 개인결제 권한 토큰은 모듈 fixture 에 없어 여기서 직접 발급한다.
import { issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';

type ApiResult = { status: number; body: string };

/** 개인결제 관리자 API 경로 접두 */
const ADMIN_API = '/api/modules/sirsoft-ecommerce/admin/personal-payments';

/** 시험 금액 — 서버 최소 금액(100) 이상, 무통장 최소 금액 규칙에 걸리지 않게 넉넉히 */
const AMOUNT = 1000;

/**
 * 앱이 쓰는 것과 같은 Bearer 헤더로 관리자 API 를 부른다.
 *
 * @param page 대상 페이지(인증됨)
 * @param path 요청 경로
 * @param init 메서드와 본문
 * @returns 응답 상태와 본문
 */
async function api(page: Page, path: string, init: { method?: string; body?: unknown } = {}): Promise<ApiResult> {
  return page.evaluate(
    async ({ path, init }) => {
      const res = await fetch(path, {
        method: init.method ?? 'GET',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'Accept-Language': 'ko',
          Authorization: `Bearer ${localStorage.getItem('auth_token')}`,
        },
        body: init.body === undefined ? undefined : JSON.stringify(init.body),
      });
      return { status: res.status, body: await res.text() };
    },
    { path, init },
  );
}

/**
 * 결제 링크 주소에서 토큰(마지막 경로 조각)을 꺼낸다.
 *
 * @param link 결제 링크 주소
 * @returns 토큰
 */
function tokenOf(link: string): string {
  return new URL(link).pathname.split('/').filter(Boolean).pop() ?? '';
}

/**
 * 공개 결제 화면 API 로 지금 상태를 읽는다(로그인 없이).
 *
 * @param request 비로그인 요청 컨텍스트
 * @param link 결제 링크 주소
 * @returns 공개 응답의 data
 */
async function publicView(request: APIRequestContext, link: string): Promise<Record<string, unknown>> {
  const res = await request.get(`/api/modules/sirsoft-ecommerce/personal-payments/${tokenOf(link)}`, {
    headers: { Accept: 'application/json', 'Accept-Language': 'ko' },
  });
  expect(res.status(), await res.text()).toBe(200);
  return (await res.json()).data as Record<string, unknown>;
}

/**
 * 로그인하지 않은 새 컨텍스트를 연다(관리자 세션·저장소를 나눠 갖지 않는다).
 *
 * @param browser 브라우저
 * @returns 새 페이지
 */
async function guestPage(browser: Browser): Promise<Page> {
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  return context.newPage();
}

test.describe('개인결제 — 비회원 무통장 한 바퀴', () => {
  /** 이 시험이 만든 개인결제 번호(정리 대상) */
  let createdNumber: string | null = null;
  /** 정리에 쓸 관리자 페이지 */
  let adminPage: Page | null = null;

  test.afterEach(async () => {
    if (!adminPage || !createdNumber) return;

    // 결제 기록이 없으면 삭제된다. 결제 기록이 있으면 삭제가 막히므로(서버 규칙) 결제 전 상태면 취소만 하고 남긴다.
    const removed = await api(adminPage, `${ADMIN_API}/${createdNumber}`, { method: 'DELETE' });
    if (removed.status >= 300) {
      const detail = JSON.parse((await api(adminPage, `${ADMIN_API}/${createdNumber}`)).body)?.data;
      if (['pending', 'waiting_deposit'].includes(String(detail?.status ?? ''))) {
        await api(adminPage, `${ADMIN_API}/${createdNumber}/cancel`, { method: 'POST', body: {} });
      }
      // 결제 완료 건은 그대로 남는다 — 결제 장부라 지울 수 없다(파일 머리 주석의 「정리」 참조).
    }
    createdNumber = null;
  });

  // @scenario method=dbank
  // @effects dbank_waiting_then_confirm_deposit
  test('관리자 만들기 → 링크 복사 → 비로그인 무통장 결제 → 입금 확인 → 고객 화면 완료', async ({ page, browser, context }) => {
    test.setTimeout(180_000);
    adminPage = page;

    const token = issueToken(
      'sirsoft-ecommerce.personal-payments.read',
      'sirsoft-ecommerce.personal-payments.update',
      'sirsoft-ecommerce.personal-payments.delete',
    );
    await authenticatePage(page, token);
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);

    // ── 전제: 개인결제에 무통장을 쓸 수 있다 ──
    await page.goto('/admin/ecommerce/personal-payment-create');
    await page.waitForLoadState('domcontentloaded');
    const meta = JSON.parse((await api(page, `${ADMIN_API}/form-meta`)).body)?.data ?? {};
    const methods = (meta.payment_methods ?? []) as Array<{ id: string; selectable?: boolean; name?: string }>;
    const dbank = methods.find((m) => m.id === 'dbank' && m.selectable === true);
    test.skip(!dbank, '개인결제에 고를 수 있는 무통장 입금(dbank)이 없다 — 주문설정의 무통장과 「개인결제」 카드를 켠 뒤 다시 돌린다.');

    // ── 1. 관리자: 비회원 개인결제 만들기 ──
    const title = `E2E 개인결제 무통장 ${Date.now()}`;
    await page.getByRole('radio', { name: '비회원' }).check();
    await page.getByRole('textbox', { name: '이름', exact: true }).fill('개인결제시험');
    await page.locator('input[name="recipient_phone"]').fill('010-1234-5678');
    await page.getByRole('textbox', { name: '결제 내용', exact: true }).fill(title);
    await page.getByLabel('금액', { exact: true }).fill(String(AMOUNT));

    // 허용 결제수단 — 무통장만 남긴다(고객 화면에서 고를 수단을 하나로 고정).
    for (const method of methods.filter((m) => m.selectable === true)) {
      const box = page.getByRole('checkbox', { name: method.name ?? method.id, exact: true });
      if ((await box.count()) === 0) continue;
      if (method.id === 'dbank') await box.check();
      else await box.uncheck();
    }

    const stored = page.waitForResponse((r) => r.url().endsWith(ADMIN_API) && r.request().method() === 'POST');
    await page.getByRole('button', { name: '저장', exact: true }).click();
    const storedResponse = await stored;
    expect(storedResponse.status(), await storedResponse.text()).toBeLessThan(300);
    createdNumber = String((await storedResponse.json())?.data?.payment_number ?? '');
    expect(createdNumber).toMatch(/^PP/);

    // ── 2. 관리자: 상세 화면에서 결제 링크 복사 ──
    await page.goto(`/admin/ecommerce/personal-payment/${createdNumber}`);
    await page.waitForLoadState('domcontentloaded');
    await page.getByRole('button', { name: '복사', exact: true }).first().click();
    await expect(page.getByText('결제 링크를 복사했습니다.')).toBeVisible();
    const link = await page.evaluate(() => navigator.clipboard.readText());
    const detail = JSON.parse((await api(page, `${ADMIN_API}/${createdNumber}`)).body)?.data;
    expect(link).toBe(detail?.link_url);
    expect(detail?.status).toBe('pending');

    // ── 3. 고객(비로그인 새 컨텍스트): 링크 열기 → 무통장 선택 → 결제하기 ──
    const customer = await guestPage(browser);
    try {
      await customer.goto(link);
      await customer.waitForLoadState('domcontentloaded');
      await expect(customer.getByText(title)).toBeVisible();

      await customer.getByTestId('pp-payment-method-dbank').click();
      await expect(customer.getByTestId('pp-payment-method-dbank')).toHaveAttribute('aria-pressed', 'true');
      // 입금 계좌는 기본 계좌가 미리 골라진다. 입금자명만 적는다.
      const depositor = customer.locator('input[name="pp_depositor_name"]');
      await depositor.fill('개인결제시험');
      // 입금자명은 change 에서 상태로 옮겨진다 — 칸을 벗어나 change 를 낸다.
      await depositor.press('Tab');

      const paid = customer.waitForResponse((r) => r.url().includes('/personal-payments/') && r.url().endsWith('/pay') && r.request().method() === 'POST');
      await customer.locator('#pp_pay_button').click();
      expect((await paid).status()).toBeLessThan(300);

      // 입금 대기 — 입금 계좌 안내 화면이 선다.
      await expect(customer.locator('#pp_deposit_view')).toBeVisible({ timeout: 30_000 });
      expect((await publicView(customer.request, link)).status).toBe('waiting_deposit');

      // ── 4. 관리자: 입금 확인 ──
      await page.reload();
      await page.waitForLoadState('domcontentloaded');
      await page.getByRole('button', { name: '입금 확인', exact: true }).first().click();
      const dialog = page.getByRole('dialog');
      await dialog.waitFor({ state: 'visible' });
      await dialog.locator('input[name="amount"]').fill(String(AMOUNT));
      const confirmed = page.waitForResponse((r) => r.url().endsWith(`/${createdNumber}/confirm-deposit`) && r.request().method() === 'POST');
      await dialog.getByRole('button', { name: '입금 확인', exact: true }).click();
      expect((await confirmed).status()).toBe(200);
      await expect(dialog).toBeHidden({ timeout: 30_000 });
      expect(JSON.parse((await api(page, `${ADMIN_API}/${createdNumber}`)).body)?.data?.status).toBe('paid');

      // ── 5. 고객: 새로고침하면 결제 완료 ──
      await customer.reload();
      await customer.waitForLoadState('domcontentloaded');
      await expect(customer.locator('#pp_paid_view')).toBeVisible({ timeout: 30_000 });
      await expect(customer.locator('#pp_pay_button')).toHaveCount(0);
      expect((await publicView(customer.request, link)).status).toBe('paid');
    } finally {
      await customer.context().close();
    }
  });
});
