/**
 * @file mypage-board-filter-overflow.test.tsx
 * @description 마이페이지 게시판 활동 필터 줄 가로 넘침 (2026-12-18 브라우저 실측 캠페인)
 *
 * 640px 이상에서 필터 줄이 한 줄(게시판 선택 · 정렬 선택 · 검색 영역)로 바뀌는데, 검색 영역(`flex-1 flex gap-2`)이
 * flex 항목의 기본 `min-width:auto` 로 자기 내용 폭(약 520px) 아래로 줄지 못해 문서가 가로로 넘쳤다.
 * 실측(문서 scrollWidth − clientWidth): 640px 143 · 700px 83 · 768px 15 — 「내 글」「내 댓글」「내 반응」「내 신고」 네 탭 모두.
 * 검색 영역에 `min-w-0` 을 주면 안의 입력칸(`flex-1 min-w-0`)이 줄어 넘침이 0 이 된다(640px 입력칸 106px).
 */

import { describe, it, expect } from 'vitest';
import { actionsOf, flattenNodes } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

const tabs = [
    { name: '내 글', layout: require('../../layouts/partials/mypage/board/_my_posts.json'), prefix: 'myPosts' },
    { name: '내 댓글', layout: require('../../layouts/partials/mypage/board/_my_comments.json'), prefix: 'myComments' },
    { name: '내 반응', layout: require('../../layouts/partials/mypage/board/_my_reactions.json'), prefix: 'myReactions' },
    { name: '내 신고', layout: require('../../layouts/partials/mypage/board/_my_reports.json'), prefix: 'myReports' },
];

/**
 * 검색어 입력칸(change 에서 `<prefix>Search` 를 담는 Input)을 직계 자식으로 둔 검색 영역 Div 를 찾는다.
 */
function searchAreaOf(layout: unknown, prefix: string): any {
    return flattenNodes(layout).find((n: any) =>
        n.name === 'Div'
        && (n.children ?? []).some((c: any) =>
            c?.name === 'Input'
            && actionsOf(c).some((a: any) => a.type === 'change' && (a.params ?? {})[`${prefix}Search`] !== undefined)));
}

describe('마이페이지 게시판 활동 필터 줄 가로 넘침', () => {
    for (const tab of tabs) {
        // @scenario tab_set=all_four
        // @effects mypage_activity_filter_row_no_horizontal_overflow
        it(`${tab.name}: 검색 영역이 한 줄 배치에서 줄어들 수 있다(min-w-0)`, () => {
            const area = searchAreaOf(tab.layout, tab.prefix);
            expect(area, `${tab.name} 검색 영역`).toBeTruthy();
            const cls = String(area.props?.className ?? '').split(/\s+/);
            expect(cls).toContain('flex-1');
            expect(cls, `${tab.name} 검색 영역 className=${area.props?.className}`).toContain('min-w-0');
        });
    }
});
