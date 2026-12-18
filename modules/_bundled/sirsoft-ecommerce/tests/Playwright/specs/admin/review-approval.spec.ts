/**
 * 후기 승인 — 회원이 쓴 후기는 관리자가 승인하기 전까지 상품 화면에 없고, 목록의 「승인」을 누르면 나타난다
 *
 * 상품과 구매확정 주문은 시험이 만들고 지운다(fixtures/review-approval-seed.php). 설정도 끝나면 되돌린다.
 */
import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, authenticatePage } from '../../fixtures/ecommerce-auth';
import { changeSettings } from '../../fixtures/operator-settings';
import { API, shopBase, waitForApp } from '../../fixtures/claim-screens';

const HERE = dirname(fileURLToPath(import.meta.url));
const ROOT = process.env.G7_ROOT || resolve(HERE, '../../../../../../../');

/**
 * 시드 스크립트를 실행한다.
 *
 * @param command `create` 또는 `cleanup`
 * @param target 회원 uuid 또는 상품 id
 * @returns 스크립트가 낸 JSON
 */
function seed(command: 'create' | 'cleanup', target: string): Record<string, any> {
  const out = execFileSync('php', [resolve(HERE, '../../fixtures/review-approval-seed.php'), command, target], {
    encoding: 'utf-8',
    env: { ...process.env, G7_ROOT: ROOT, G7_PLAYWRIGHT_BYPASS: '1' },
  });

  return JSON.parse(out.trim().split(/\r?\n/).filter((l) => l.startsWith('{')).pop() ?? '{}');
}

/**
 * @scenario step=moderate
 * @effects admin_approves_review, unapproved_reviews_absent_from_product_detail_response
 */
test('회원이 쓴 후기는 관리자가 승인해야 상품 화면에 보인다', async ({ page, request, settingsToken, memberToken }) => {
  test.setTimeout(180_000);
  const member = { Authorization: `Bearer ${memberToken}`, Accept: 'application/json' };
  const me = (await (await request.get('/api/auth/user', { headers: member })).json())?.data ?? {};
  const made = seed('create', String(me.uuid));
  const before = await changeSettings(request, settingsToken, 'review_settings', { require_approval: true });
  const content = `승인 흐름 시험 후기입니다 ${Date.now()}`;

  try {
    const written = await request.post(`${API}/user/reviews`, {
      headers: member,
      data: { order_option_id: made.order_option_id, product_id: made.product_id, rating: 5, content },
    });
    expect(written.status(), await written.text()).toBeLessThan(300);
    const review = (await written.json()).data;
    expect(review.status).toBe('pending');

    const publicList = () => request.get(`${API}/products/${made.product_id}/reviews`, { headers: { Accept: 'application/json' } }).then((r) => r.text());
    expect(await publicList()).not.toContain(content);

    await authenticatePage(page, settingsToken);
    await page.goto('/admin/ecommerce/reviews?status=pending');
    const approve = page.getByRole('row').filter({ hasText: content }).getByRole('button', { name: /승인$/ });
    await expect(approve).toBeVisible({ timeout: 30_000 });
    await approve.click();
    await expect(approve, '승인한 줄은 승인 대기 목록에서 빠진다').toHaveCount(0, { timeout: 20_000 });
    expect(await publicList()).toContain(content);

    await page.goto('/');
    await waitForApp(page);
    const base = await shopBase(page);
    await page.goto(`${base}/products/${made.product_id}?tab=reviews`);
    await waitForApp(page);
    await expect(page.getByText(content).first()).toBeVisible({ timeout: 30_000 });
  } finally {
    await changeSettings(request, settingsToken, 'review_settings', before);
    seed('cleanup', String(made.product_id));
  }
});
