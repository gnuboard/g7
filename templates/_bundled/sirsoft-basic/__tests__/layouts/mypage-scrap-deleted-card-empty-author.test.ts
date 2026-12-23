// e2e:allow 실브라우저 불변식 재스캔으로 확인함(2026-12-19, 마이페이지 스크랩 3폭 empty-wrapper 0)
/**
 * 마이페이지 스크랩 — 원글·게시판이 지워진 카드는 작성자가 null 로 온다. 빈 작성자 칸을 그리지 않는다.
 *
 * 브라우저 불변식 재스캔(2026-12-19): 삭제 카드 메타줄에 0×0 빈 span 이 flex gap 을 차지(empty-wrapper, 768·390).
 */
import { describe, it, expect } from 'vitest';
import list from '../../layouts/partials/mypage/scrap/_list.json';

function findAll(node: unknown, pred: (n: any) => boolean, out: any[] = []): any[] {
    if (Array.isArray(node)) { node.forEach((n) => findAll(n, pred, out)); return out; }
    if (node && typeof node === 'object') {
        if (pred(node)) out.push(node);
        Object.values(node as object).forEach((v) => findAll(v, pred, out));
    }
    return out;
}

describe('마이페이지 스크랩 — 삭제 카드 작성자 칸', () => {
    // @scenario area=list
    // @effects mypage_scrap_deleted_card_hides_empty_author
    it('삭제 카드(is_deleted) 안의 작성자 span 은 작성자가 있을 때만 그린다', () => {
        const deletedCards = findAll(list, (n) => n.if === '{{item.is_deleted}}');
        expect(deletedCards.length).toBeGreaterThan(0);
        // PC 표의 삭제 행은 Td 칸이라 간격 문제가 없다 — flex 메타줄의 Span 만 본다
        const authors = deletedCards.flatMap((card) => findAll(card, (n) => n.name === 'Span' && n.text === "{{raw:item.author_name ?? ''}}"));
        expect(authors.length).toBeGreaterThan(0);
        for (const a of authors) expect(String(a.if ?? '')).toContain('item.author_name');
    });
});
