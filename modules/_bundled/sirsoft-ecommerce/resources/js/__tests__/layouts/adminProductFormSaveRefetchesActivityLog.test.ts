/**
 * 상품 수정 저장 뒤 같은 화면의 활동 기록 표를 다시 부른다 (화면 안 기록 즉시 반영).
 *
 * 기록 리스너를 동기로 바꿔도 화면이 저장 뒤 기록 표를 다시 부르지 않으면 방금 고친 줄이 새로고침 전까지 없다.
 * 신규 등록은 편집 화면으로 이동해 표를 새로 받으므로 편집(route.itemCode 있음)일 때만 부른다.
 *
 * e2e:allow 실브라우저 재검수로 확인함(2026-12-19, 저장 직후 다시 부른 기록 응답 첫 줄이 product.update)
 */
import { describe, it, expect } from 'vitest';
import productForm from '../../../layouts/admin/admin_ecommerce_product_form.json';

type AnyNode = Record<string, any>;

function findSaveCall(node: unknown): AnyNode | null {
    if (Array.isArray(node)) {
        for (const n of node) { const f = findSaveCall(n); if (f) return f; }
        return null;
    }
    if (node && typeof node === 'object') {
        const n = node as AnyNode;
        if (n.handler === 'apiCall' && typeof n.target === 'string' && n.target.includes("admin/products/' + route.itemCode : ")) return n;
        for (const v of Object.values(n)) { const f = findSaveCall(v); if (f) return f; }
    }
    return null;
}

describe('상품 폼 저장 — 활동 기록 다시 부르기', () => {
    // @scenario listener=product
    // @effects product_form_save_refetches_activity_logs
    it('저장 성공 갈래가 편집일 때 activity_logs 를 다시 부른다', () => {
        const call = findSaveCall(productForm);
        expect(call).not.toBeNull();
        const success = Array.isArray(call!.onSuccess) ? call!.onSuccess : [call!.onSuccess];
        const refetch = success.find((a: AnyNode) => a?.handler === 'refetchDataSource' && a?.params?.dataSourceId === 'activity_logs');
        expect(refetch).toBeDefined();
        expect(String(refetch.if)).toContain('route.itemCode');
    });
});
