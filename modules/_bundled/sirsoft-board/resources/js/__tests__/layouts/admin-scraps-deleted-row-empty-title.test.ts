// e2e:allow 실브라우저 불변식 재스캔으로 확인함(2026-12-19, 스크랩 3폭 empty-wrapper 0)
/**
 * 관리자 스크랩 목록 — 원글·게시판이 지워진 행은 제목이 null 로 온다. 빈 제목 칸을 그리지 않는다.
 *
 * 브라우저 불변식 재스캔(2026-12-19): 「삭제된 게시글」 행에 0×0 빈 span 이 flex gap 을 차지(empty-wrapper, 3폭).
 */
import { describe, it, expect } from 'vitest';
import layout from '../../../layouts/admin/admin_board_scraps_index.json';

function find(node: unknown, pred: (n: any) => boolean): any | null {
    if (Array.isArray(node)) { for (const n of node) { const f = find(n, pred); if (f) return f; } return null; }
    if (node && typeof node === 'object') {
        if (pred(node)) return node;
        for (const v of Object.values(node as object)) { const f = find(v, pred); if (f) return f; }
    }
    return null;
}

describe('관리자 스크랩 — 삭제 행 제목 칸', () => {
    // @scenario surface=admin_list, board_state=deleted
    // @effects admin_scrap_deleted_row_hides_empty_title
    it('줄 그은 제목 span 은 제목이 있을 때만 그린다', () => {
        const span = find(layout, (n) => n.name === 'Span' && typeof n.if === 'string' && n.if.includes('row.is_deleted || !row.board'));
        expect(span).not.toBeNull();
        expect(span.if).toContain('row.post_title');
    });
});
