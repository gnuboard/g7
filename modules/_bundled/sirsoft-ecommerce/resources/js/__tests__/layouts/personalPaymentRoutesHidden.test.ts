/**
 * @file personalPaymentRoutesHidden.test.ts
 * @description 개인결제 모의 화면 3개(목록·등록·상세)는 라우트로 열리지 않는다.
 *
 * 세 화면은 데이터 소스·백엔드 API 가 없는 시안이다 — 등록 「저장」 에 동작이 없고 회원·주문이 고정 글자로 보였다.
 * 기능을 구현하기 전까지 주소로 들어오지 못하게 라우트를 두지 않는다. 레이아웃 파일은 구현 때 다시 쓰므로 남긴다.
 *
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { readFileSync, existsSync } from 'node:fs';
import { join, resolve } from 'node:path';

const ROOT = resolve(__dirname, '../../../..');

describe('개인결제 모의 화면 라우트 숨김 (Q12)', () => {
    const routes = JSON.parse(readFileSync(join(ROOT, 'resources/routes/admin.json'), 'utf-8')).routes as Array<{ path: string; layout?: string }>;

    /**
     * @scenario route=list
     * @effects personal_payment_mock_routes_hidden
     */
    // @scenario route=create
    // @scenario route=detail
    it('관리자 라우트에 개인결제 주소가 없다', () => {
        expect(routes.filter((r) => r.path.includes('personal-payment')).map((r) => r.path)).toEqual([]);
    });

    /**
     * @scenario route=list
     * @effects personal_payment_mock_routes_hidden
     */
    it('개인결제 레이아웃을 가리키는 라우트가 없다', () => {
        expect(routes.filter((r) => (r.layout ?? '').startsWith('admin_ecommerce_personal_payment')).map((r) => r.layout)).toEqual([]);
    });

    /**
     * @scenario route=list
     * @effects personal_payment_mock_routes_hidden
     */
    it('레이아웃 파일은 구현 때 쓰도록 남아 있다', () => {
        for (const name of ['admin_ecommerce_personal_payment', 'admin_ecommerce_personal_payment_create', 'admin_ecommerce_personal_payment_detail']) {
            expect(existsSync(join(ROOT, `resources/layouts/admin/${name}.g7.html`))).toBe(true);
        }
    });
});
