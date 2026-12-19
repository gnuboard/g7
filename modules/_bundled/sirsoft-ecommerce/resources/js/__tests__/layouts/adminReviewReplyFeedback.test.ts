// e2e:allow 실브라우저 재검수로 확인함(2026-12-19, 빈 답변 422 안내·등록·수정·삭제 안내 8/8)
/**
 * 관리자 리뷰 답변 등록·수정·삭제의 결과 안내 잠금.
 *
 * 브라우저 실측(2026-12-19): 답변 등록 200 「답변이 저장되었습니다.」 뒤 안내 0회,
 * 빈 답변 등록 422 「답글 내용을 입력해주세요.」 뒤에도 안내 0회 — 운영자는 눌렀는데
 * 아무 일도 없는 것처럼 보였다. 같은 모듈의 상품 문의 답변은 성공·실패를 안내한다.
 *
 * 세 연쇄(등록·수정·삭제) 모두 성공 갈래에 서버 메시지 성공 안내,
 * 실패 갈래에 서버 메시지 오류 안내가 있어야 한다.
 */
import { describe, it, expect } from 'vitest';
import reviewIndex from '../../../layouts/admin/admin_ecommerce_product_review_index.json';
import replyDeleteModal from '../../../layouts/admin/partials/admin_ecommerce_product_review_index/_modal_reply_delete.json';

type AnyNode = Record<string, any>;

/** 트리에서 지정한 handler 의 api-call 중 target 이 /reply 로 끝나는 것을 모두 모은다. */
function collectReplyApiCalls(node: unknown, out: AnyNode[] = []): AnyNode[] {
    if (Array.isArray(node)) {
        node.forEach((n) => collectReplyApiCalls(n, out));
        return out;
    }
    if (node && typeof node === 'object') {
        const n = node as AnyNode;
        if (n.handler === 'apiCall' && typeof n.target === 'string' && /\/reply$/.test(n.target)) {
            out.push(n);
        }
        Object.values(n).forEach((v) => collectReplyApiCalls(v, out));
    }
    return out;
}

function toastsIn(actions: unknown): AnyNode[] {
    const list = Array.isArray(actions) ? actions : actions ? [actions] : [];
    return list.filter((a: AnyNode) => a?.handler === 'toast');
}

const cases: Array<[string, unknown, string]> = [
    ['수정(POST, 편집 모드 — 파일 순서상 먼저)', reviewIndex, 'POST'],
    ['등록(POST)', reviewIndex, 'POST'],
    ['삭제(DELETE, 확인 창)', replyDeleteModal, 'DELETE'],
];

describe('관리자 리뷰 답변 — 결과 안내', () => {
    const pagePosts = collectReplyApiCalls(reviewIndex).filter((c) => (c.params?.method ?? c.method) === 'POST');
    const modalDeletes = collectReplyApiCalls(replyDeleteModal).filter((c) => (c.params?.method ?? c.method) === 'DELETE');

    // @scenario area=state
    // @effects review_admin_reply_chains_toast_server_result
    it('본문에 답변 POST 연쇄가 두 개(등록·수정), 확인 창에 DELETE 연쇄가 하나 있다', () => {
        expect(pagePosts).toHaveLength(2);
        expect(modalDeletes).toHaveLength(1);
    });

    const all = () => [...pagePosts, ...modalDeletes];

    // @scenario area=state
    // @effects review_admin_reply_chains_toast_server_result
    it.each(cases.map((c, i) => [c[0], i] as const))('%s 성공 갈래에 서버 메시지 성공 안내가 있다', (_label, i) => {
        const call = all()[i];
        const toasts = toastsIn(call.onSuccess);
        expect(toasts.some((t) => t.params?.type === 'success' && /result\.message/.test(String(t.params?.message)))).toBe(true);
    });

    // @scenario area=state
    // @effects review_admin_reply_chains_toast_server_result
    it.each(cases.map((c, i) => [c[0], i] as const))('%s 실패 갈래에 서버 메시지 오류 안내가 있다', (_label, i) => {
        const call = all()[i];
        const toasts = toastsIn(call.onError);
        expect(toasts.some((t) => t.params?.type === 'error' && /error\.message/.test(String(t.params?.message)))).toBe(true);
    });
});
