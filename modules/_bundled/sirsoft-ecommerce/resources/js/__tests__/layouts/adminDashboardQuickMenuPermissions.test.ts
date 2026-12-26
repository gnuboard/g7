/**
 * @file adminDashboardQuickMenuPermissions.test.ts
 * @description 이커머스 대시보드 바로가기 5개는 도착 화면의 읽기 권한이 있을 때만 보인다.
 *
 * 제한 역할 관리자에게 상품·주문·리뷰·쿠폰·배송 바로가기가 권한과 상관없이 보이고 누르면 403 이었다. 바로가기마다
 * 도착 라우트(`resources/routes/admin.json`)의 `permission` 을 그대로 단다 — 기대값을 라우트에서 읽어 둘이 어긋나지 않게 한다.
 *
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

type Node = Record<string, any>;

const ROOT = resolve(__dirname, '../../../..');

function byId(node: unknown, id: string): Node | undefined {
    if (!node || typeof node !== 'object') return undefined;
    if (!Array.isArray(node) && (node as Node).id === id) return node as Node;
    for (const v of Object.values(node as Node)) {
        const hit = byId(v, id);
        if (hit) return hit;
    }
    return undefined;
}

describe('이커머스 대시보드 바로가기 권한 (Q10)', () => {
    const ext = JSON.parse(readFileSync(join(ROOT, 'resources/extensions/admin_dashboard_quick_menu.json'), 'utf-8'));
    const routes = JSON.parse(readFileSync(join(ROOT, 'resources/routes/admin.json'), 'utf-8')).routes as Array<{ path: string; permission?: string }>;

    /**
     * @scenario shortcut_owner=ecommerce
     * @effects dashboard_quick_menu_gated_by_read_permission
     */
    it.each([
        ['qm_ecommerce_products', '*/admin/ecommerce/products'],
        ['qm_ecommerce_orders', '*/admin/ecommerce/orders'],
        ['qm_ecommerce_reviews', '*/admin/ecommerce/reviews'],
        ['qm_ecommerce_coupons', '*/admin/ecommerce/promotion-coupons'],
        ['qm_ecommerce_shipping', '*/admin/ecommerce/shipping-policies'],
    ])('%s 는 도착 라우트(%s)의 권한을 단다', (id, route) => {
        const node = byId(ext, id);
        const permission = routes.find((r) => r.path === route)?.permission;
        expect(node).toBeDefined();
        expect(permission).toBeTruthy();
        expect(node!.permissions).toEqual([permission]);
    });
});
