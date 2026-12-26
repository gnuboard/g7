/**
 * 분류의 새 상품 기본 재고와, 승인 대기로 등록된 후기의 안내 문구
 *
 * @scenario-manifest tests/scenarios/admin-operator-settings-screens.yaml
 *
 * @vitest-environment jsdom
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resolveDefaultOptionStock } from '../../handlers/productOptionHandlers';
import { submitReviewHandler } from '../../handlers/userReviewHandlers';

const TREE = [
    { id: 1, default_stock_quantity: null, children: [{ id: 11, default_stock_quantity: 50, children: [] }] },
    { id: 2, default_stock_quantity: 0, children: [] },
];
let local: Record<string, any>;
let success: ReturnType<typeof vi.fn>;
let post: ReturnType<typeof vi.fn>;

beforeEach(() => {
    local = { reviewRating: 5, reviewContent: '아주 좋은 상품입니다. 만족합니다!', reviewImages: [], reviewTarget: { id: 1 } };
    success = vi.fn();
    post = vi.fn();
    (window as any).G7Core = {
        dataSource: { get: () => ({ data: { data: TREE } }) },
        state: { getLocal: () => local, setLocal: (u: any) => Object.assign(local, u) },
        api: { post }, toast: { success, warning: vi.fn(), error: vi.fn() },
        modal: { open: vi.fn(), close: vi.fn() }, dispatch: vi.fn(), t: (k: string) => k,
        createLogger: () => ({ log: vi.fn(), warn: vi.fn(), error: vi.fn() }),
    };
});
afterEach(() => {
    delete (window as any).G7Core;
});

describe('새 옵션 행의 기본 재고', () => {
    /**
     * @scenario screen=option_stock
     * @effects new_option_stock_follows_primary_category
     */
    it.each([
        ['대표 분류의 값', { primary_category_id: 11, category_ids: [1, 11] }, 50],
        ['0 도 정한 값이다', { primary_category_id: 2 }, 0],
        ['대표 분류에 값이 없으면 1', { primary_category_id: 1 }, 1],
        ['대표를 안 정했으면 처음 고른 분류', { category_ids: [11, 1] }, 50],
        ['분류를 안 골랐으면 1', { category_ids: [] }, 1],
    ])('등록 모드 — %s', (_name, form, expected) => {
        expect(resolveDefaultOptionStock(true, form)).toBe(expected);
    });

    /**
     * @scenario screen=option_stock
     * @effects edit_mode_option_stock_stays_zero
     */
    it('수정 모드는 분류 값과 관계없이 0 이다', () => {
        expect(resolveDefaultOptionStock(false, { primary_category_id: 11 })).toBe(0);
    });
});

describe('후기 작성 뒤 안내', () => {
    /**
     * @scenario screen=review_write
     * @effects review_write_tells_waiting_for_approval
     */
    it.each([
        ['pending', true],
        ['visible', false],
    ])('상태가 %s 로 등록되면 승인 대기 안내 여부가 %s 다', async (status, waiting) => {
        post.mockResolvedValue({ success: true, data: { id: 1, status } });
        await submitReviewHandler({ handler: 'submitReview', params: { orderId: 1, optionId: 2, productId: 3 } } as any, {} as any);
        expect(success).toHaveBeenCalledTimes(1);
        expect(String(success.mock.calls[0][0]).includes('submit_pending')).toBe(waiting);
    });
});
