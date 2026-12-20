/**
 * @file personalPaymentRoutes.test.ts
 * @description 개인결제 관리자 화면 네 주소(목록·작성·수정·상세)가 자기 레이아웃과 새 권한 묶음을 쓰는지 잰다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { readFileSync, existsSync } from 'node:fs';
import { join, resolve } from 'node:path';

const ROOT = resolve(__dirname, '../../../..');

type Route = { path: string; layout?: string; permission?: string; meta?: { title?: string } };

describe('개인결제 관리자 라우트', () => {
    const routes = JSON.parse(readFileSync(join(ROOT, 'resources/routes/admin.json'), 'utf-8')).routes as Route[];
    const find = (path: string) => routes.find((r) => r.path === path);

    const cases: Array<[string, string, string, string]> = [
        ['list', '*/admin/ecommerce/personal-payment', 'admin_ecommerce_personal_payment', 'sirsoft-ecommerce.personal-payments.read'],
        ['create', '*/admin/ecommerce/personal-payment-create', 'admin_ecommerce_personal_payment_create', 'sirsoft-ecommerce.personal-payments.update'],
        ['edit', '*/admin/ecommerce/personal-payment/:id/edit', 'admin_ecommerce_personal_payment_create', 'sirsoft-ecommerce.personal-payments.update'],
        ['detail', '*/admin/ecommerce/personal-payment/:id', 'admin_ecommerce_personal_payment_detail', 'sirsoft-ecommerce.personal-payments.read'],
    ];

    // @scenario route=list
    // @scenario route=create
    // @scenario route=edit
    // @scenario route=detail
    // @effects personal_payment_admin_routes_point_to_layouts, personal_payment_admin_routes_use_new_permissions
    it.each(cases)('%s 주소가 레이아웃·권한·번역 제목을 갖는다', (_axis, path, layout, permission) => {
        const route = find(path);
        expect(route, path).toBeDefined();
        expect(route!.layout).toBe(layout);
        expect(route!.permission).toBe(permission);
        expect(route!.meta?.title ?? '').toMatch(/^\$t:sirsoft-ecommerce\.admin\.personal_payment/);
        expect(existsSync(join(ROOT, `resources/layouts/admin/${layout}.g7.html`))).toBe(true);
    });

    // @scenario route=edit
    // @effects personal_payment_admin_routes_point_to_layouts
    it('수정 주소가 상세 주소보다 먼저 선언된다', () => {
        const paths = routes.map((r) => r.path);
        expect(paths.indexOf('*/admin/ecommerce/personal-payment/:id/edit')).toBeLessThan(paths.indexOf('*/admin/ecommerce/personal-payment/:id'));
    });

    // @scenario route=list
    // @effects personal_payment_admin_routes_use_new_permissions
    it('개인결제 주소에 옛 주문 권한이 남아 있지 않다', () => {
        const pp = routes.filter((r) => r.path.includes('personal-payment'));
        expect(pp).toHaveLength(4);
        for (const r of pp) expect(r.permission).toMatch(/^sirsoft-ecommerce\.personal-payments\./);
    });
});
