/**
 * 비회원 구매를 끈 상점 — 비회원이 「바로구매」를 누르면 요청 없이 로그인 안내를 받고, 로그인 화면은 비회원 주문을 권하지 않는다
 *
 * 설정은 공개 설정 묶음으로 첫 응답에 실려 오므로(캐시 포함) 실제로 저장하고 새로 연 화면에서 본다. 끝나면 되돌린다.
 * 서버가 막는지는 PHPUnit(GuestPurchaseGuardTest)이 잰다.
 */
import { test, expect, authenticatePage } from '../../fixtures/ecommerce-auth';
import { changeSettings } from '../../fixtures/operator-settings';
import { grantFunctionalConsent, shopBase, waitForApp } from '../../fixtures/claim-screens';
import { deleteSeededProduct, seedSimpleProduct } from '../../fixtures/additional-option-product-seed';

test.describe.configure({ mode: 'serial' });

test.describe('비회원 구매를 끈 상점', () => {
  let before: Record<string, unknown> | null = null;
  // 옵션 없이 바로 살 수 있는 상품 — 개발 DB 에 그런 상품이 있는지에 기대지 않고 시험마다 만들고 지운다
  let product: { id: number; code: string } | null = null;

  test.beforeEach(async ({ request, settingsToken, productSeedToken }) => {
    before = await changeSettings(request, settingsToken, 'order_settings', { guest_checkout_enabled: false });
    product = await seedSimpleProduct(request, productSeedToken);
  });

  test.afterEach(async ({ request, settingsToken, productSeedToken }) => {
    if (before) await changeSettings(request, settingsToken, 'order_settings', before);
    before = null;
    if (product) await deleteSeededProduct(request, productSeedToken, product.id);
    product = null;
  });

  /**
   * @scenario case=blocked
   * @effects guest_blocked_by_switch_with_code, login_returns_to_product_after_block
   */
  test('비회원의 바로구매는 로그인 안내 창으로 이어지고, 로그인하면 보던 상품으로 돌아온다', async ({ page, request, userToken }) => {
    test.setTimeout(120_000);

    await grantFunctionalConsent(page);
    const writes: string[] = [];
    page.on('request', (r) => {
      if (r.method() === 'POST' && /\/(checkout|cart)(\?|$)/.test(r.url())) writes.push(r.url());
    });

    await page.goto('/');
    await waitForApp(page);
    const base = await shopBase(page);
    await page.goto(`${base}/products/${product!.code}`);
    await waitForApp(page);

    await page.getByRole('button', { name: /바로\s*구매|Buy Now/i }).first().click();
    const goLogin = page.getByTestId('guest-purchase-go-login');
    await expect(goLogin).toBeVisible({ timeout: 20_000 });
    expect(writes, '막힌 비회원의 요청은 나가지 않는다').toEqual([]);

    await goLogin.click();
    await expect(page).toHaveURL(/\/login\?.*redirect=/, { timeout: 20_000 });
    expect(decodeURIComponent(page.url())).toContain(`${base}/products/`);

    // 로그인하면 보던 상품으로 돌아온다 (시험 계정의 비밀번호는 UserFactory 기본값)
    const me = await request.get('/api/auth/user', { headers: { Accept: 'application/json', Authorization: `Bearer ${userToken}` } });
    await page.locator('input[name="email"]').first().fill((await me.json()).data.email);
    await page.locator('input[type="password"]').first().fill('password');
    await page.locator('input[type="password"]').first().press('Enter');
    await expect(page).toHaveURL(new RegExp(`${base}/products/${product!.code}`), { timeout: 30_000 });
  });

  /**
   * @scenario case=blocked
   * @effects guest_blocked_by_switch_with_code
   */
  test('주문서로 돌아올 로그인 화면에 비회원 주문 단추가 없다', async ({ page }) => {
    await page.goto('/login?redirect=/shop/checkout');
    await waitForApp(page);
    await expect(page.locator('input[type=password]').first()).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('#login_guest_checkout')).toHaveCount(0);
  });

  /**
   * @scenario case=blocked
   * @effects open_checkout_change_after_switch_off_opens_login_guide
   */
  test('주문서를 연 뒤 비회원 구매가 꺼지면, 결제수단을 바꾸는 순간 로그인 안내 창이 열린다', async ({ page, request, settingsToken }) => {
    test.setTimeout(150_000);
    // 주문서를 여는 동안은 비회원 장바구니·구매를 켜 두고, 바꿀 결제수단이 둘 있게 카드·휴대폰 결제를 켠다(입금 계좌가 없는 상점은
    // 무통장입금이 목록에서 빠진다). 결제수단을 누르면 다시 계산만 하고 결제창은 열지 않는다. 시험이 끝나면 바꾼 칸을 종전 값으로 되돌린다
    const settings = await request.get('/api/modules/sirsoft-ecommerce/admin/settings', { headers: { Authorization: `Bearer ${settingsToken}`, Accept: 'application/json' } });
    const methods0 = ((await settings.json())?.data?.order_settings?.payment_methods ?? []) as Array<Record<string, unknown>>;
    const paymentMethods = methods0.map((m) => (['card', 'phone'].includes(String(m.id)) ? { ...m, is_active: true, pg_provider: m.pg_provider ?? 'tosspayments' } : m));
    const prior = await changeSettings(request, settingsToken, 'order_settings', { guest_cart_enabled: true, guest_checkout_enabled: true, payment_methods: paymentMethods });
    try {
      await grantFunctionalConsent(page);
      await page.goto('/');
      await waitForApp(page);
      const base = await shopBase(page);
      await page.goto(`${base}/products/${product!.code}`);
      await waitForApp(page);
      await page.getByRole('button', { name: /바로\s*구매|Buy Now/i }).first().click();
      // 비회원은 로그인 화면을 거쳐 「비회원 주문」으로 주문서에 들어간다
      await expect(page).toHaveURL(/\/login\?redirect=/, { timeout: 30_000 });
      await page.locator('#login_guest_checkout').click();
      await expect(page).toHaveURL(new RegExp(`${base}/checkout`), { timeout: 30_000 });
      const methods = page.locator('[data-testid^="checkout-payment-method-"]');
      await expect(methods.first()).toBeVisible({ timeout: 30_000 });
      expect(await methods.count(), '결제수단이 둘 이상이어야 바꿀 수 있다').toBeGreaterThan(1);

      await changeSettings(request, settingsToken, 'order_settings', { guest_checkout_enabled: false });
      const blocked = page.waitForResponse((r) => r.request().method() === 'PUT' && /\/checkout(\?|$)/.test(r.url()));
      await methods.nth(1).click();
      const response = await blocked;
      expect(response.status()).toBe(403);
      expect((await response.json()).errors?.code).toBe('guest_checkout_disabled');
      await expect(page.getByTestId('guest-purchase-go-login')).toBeVisible({ timeout: 20_000 });
    } finally {
      await changeSettings(request, settingsToken, 'order_settings', prior);
    }
  });

  /**
   * @scenario case=member
   * @effects member_not_blocked
   */
  test('회원은 안내 창 없이 주문서로 간다', async ({ page, request, userToken }) => {
    test.setTimeout(120_000);

    await grantFunctionalConsent(page);
    await authenticatePage(page, userToken);
    await page.goto('/');
    await waitForApp(page);
    const base = await shopBase(page);
    await page.goto(`${base}/products/${product!.code}`);
    await waitForApp(page);
    await page.getByRole('button', { name: /바로\s*구매|Buy Now/i }).first().click();
    await expect(page).toHaveURL(new RegExp(`${base}/checkout`), { timeout: 30_000 });
    await expect(page.getByTestId('guest-purchase-go-login')).toHaveCount(0);
  });
});
