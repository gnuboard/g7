// e2e:allow 레이아웃 JSON 의 짜임(메뉴 항목·필터 배선)을 잰다 — 눌러서 열리는 브라우저 축은 admin/board-author-member-menu.spec.ts 가 덮는다
/**
 * @file admin-board-author-menu.test.tsx
 * @description 관리자 목록 — 작성자(회원) 이름의 컨텍스트 메뉴와 회원 필터 배선
 *
 * 작성자 칸은 표시 이름 한 줄이고, 이름을 누르면 회원 메뉴가 열린다. 「회원정보 보기」는 새 탭 링크이고,
 * 그 목록이 회원 필터를 읽을 때만 「이 회원으로 검색」이 붙는다. 실명·이메일은 이름 풍선과 메뉴가 맡는다.
 *
 * @scenario-manifest tests/scenarios/admin-board-author-menu.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';

import postsIndex from '../../../layouts/admin/admin_board_posts_index.json';
import newIndex from '../../../layouts/admin/admin_board_new_index.json';
import reportsIndex from '../../../layouts/admin/admin_board_reports_index.json';
import reactionsIndex from '../../../layouts/admin/admin_board_reactions_index.json';
import scrapsIndex from '../../../layouts/admin/admin_board_scraps_index.json';
import koPosts from '../../../lang/partial/ko/admin/posts.json';
import enPosts from '../../../lang/partial/en/admin/posts.json';
import koNew from '../../../lang/partial/ko/admin/new.json';
import enNew from '../../../lang/partial/en/admin/new.json';
import koReports from '../../../lang/partial/ko/admin/reports.json';
import enReports from '../../../lang/partial/en/admin/reports.json';

type Node = Record<string, any>;

/**
 * 조건에 맞는 노드를 모두 모은다 (같은 객체를 두 번 세지 않는다).
 *
 * @param node 시작 노드
 * @param match 조건
 * @param acc 결과 누적
 * @param seen 이미 본 객체
 * @returns 찾은 노드 목록
 */
function findAll(node: unknown, match: (n: Node) => boolean, acc: Node[] = [], seen: Set<unknown> = new Set()): Node[] {
    if (node === null || typeof node !== 'object' || seen.has(node)) return acc;
    seen.add(node);
    if (Array.isArray(node)) {
        node.forEach((child) => findAll(child, match, acc, seen));

        return acc;
    }
    if (match(node as Node)) acc.push(node as Node);
    Object.values(node as Node).forEach((value) => findAll(value, match, acc, seen));

    return acc;
}

/**
 * 표의 열 하나의 칸 노드를 꺼낸다.
 *
 * @param layout 레이아웃 JSON
 * @param field 열 field
 * @returns 칸 노드 목록
 */
function cellOf(layout: unknown, field: string): Node[] {
    const column = findAll(layout, (n) => n.field === field && Array.isArray(n.cellChildren))[0];
    expect(column, `열 ${field}`).toBeTruthy();

    return column.cellChildren;
}

/** 회원 메뉴 노드 */
const menuOf = (root: unknown): Node => {
    const found = findAll(root, (n) => n.name === 'ActionMenu');
    expect(found, '회원 메뉴').toHaveLength(1);

    return found[0];
};

/** 메뉴 항목 id 목록 */
const itemIds = (menu: Node): string[] => (menu.props?.items ?? []).map((item: Node) => item.id);

/** 메뉴 트리거(이름)의 글자 식 */
const triggerText = (menu: Node): string => (menu.children ?? [])[0]?.text ?? '';

/** 검증 대상 — [이름, 칸, 기대 항목, 기대 이름 식] */
const LISTS: Array<{ name: string; cell: () => Node[]; items: string[]; text: string }> = [
    { name: '게시글 관리 목록의 작성자 칸', cell: () => cellOf(postsIndex, 'author'), items: ['view_member', 'search_member'], text: '{{raw:row.author.name}}' },
    { name: '새글 모음의 작성자 칸', cell: () => cellOf(newIndex, 'author'), items: ['view_member', 'search_member'], text: "{{raw:row.author?.name ?? ''}}" },
    { name: '신고 목록의 작성자 칸', cell: () => cellOf(reportsIndex, 'snapshot_author_name'), items: ['view_member'], text: "{{raw:row.author?.name ?? $t('sirsoft-board.admin.posts.unknown_author')}}" },
    { name: '신고 목록의 신고자 칸', cell: () => cellOf(reportsIndex, 'reporter_id'), items: ['view_member'], text: '{{raw:row.reporter?.name}}' },
    { name: '반응 관리의 회원 칸', cell: () => cellOf(reactionsIndex, 'member'), items: ['view_member', 'search_member'], text: '{{raw:row.member?.name}}' },
    { name: '스크랩 관리의 회원 칸', cell: () => cellOf(scrapsIndex, 'member'), items: ['view_member', 'search_member'], text: '{{raw:row.member?.name}}' },
];

describe('관리자 목록 — 작성자(회원) 이름의 컨텍스트 메뉴', () => {
    for (const list of LISTS) {
        // @scenario case=posts_index_author_menu
        // @effects author_name_opens_member_menu, view_member_opens_in_new_tab
        it(`${list.name}: 이름이 메뉴 트리거이고 「회원정보 보기」는 새 탭 링크다`, () => {
            const menu = menuOf(list.cell());
            expect(triggerText(menu), '트리거 글자는 표시 이름 그대로다').toBe(list.text);
            expect(itemIds(menu)).toEqual(list.items);

            const view = (menu.props.items as Node[]).find((item) => item.id === 'view_member')!;
            expect(view.href, '회원 상세로 가는 링크').toContain('/admin/users/');
            expect(view.target, '새 탭이라 이 목록의 검색 조건을 잃지 않는다').toBe('_blank');
        });

        // @scenario case=other_lists_author_menu
        // @effects author_cell_is_single_line
        it(`${list.name}: 칸에 이메일 보조 줄이 없고, 실명 줄은 낭독기 전용이다`, () => {
            const cell = list.cell();
            expect(JSON.stringify(cell)).not.toMatch(/\(\{\{row\.[a-z_?.]*\.?email\}\}\)/);
            // 실명 줄은 남아 있되 눈에는 보이지 않는다 — 칸은 표시 이름 한 줄이다
            for (const node of findAll(cell, (n) => n.props?.['data-testid'] === 'author-real-name')) {
                expect(node.props.className).toContain('board:sr-only');
            }
        });
    }

    // @scenario case=other_lists_author_menu
    // @effects search_member_sets_user_uuid_query
    it('「이 회원으로 검색」은 회원 UUID 로 조건을 건다 — 표시 이름이나 번호가 아니다', () => {
        const posts = menuOf(cellOf(postsIndex, 'author'));
        const query = posts.actions?.[0]?.cases?.search_member?.params?.query ?? {};
        expect(query.user_uuid).toBe('{{row.author.uuid}}');
        expect(query.page, '새 조건이므로 1쪽으로 되돌린다').toBe(1);
    });
});

describe('게시글 관리 목록 — 회원 필터 배선', () => {
    // @scenario case=member_filter_wiring
    // @effects search_member_sets_user_uuid_query
    it('목록 데이터소스가 user_uuid 를 서버로 보낸다', () => {
        const source = findAll(postsIndex, (n) => n.id === 'posts' && !!n.params)[0];
        expect(source, '게시글 목록 데이터소스').toBeTruthy();
        expect(source.params.user_uuid).toBe('{{query.user_uuid}}');
    });

    // @scenario case=member_filter_wiring
    // @effects member_filter_banner_shown_and_clearable
    it('회원 필터가 걸리면 배너가 서고, 해제 단추가 회원 조건만 떼어 낸다', () => {
        const banner = findAll(postsIndex, (n) => n.props?.['data-testid'] === 'admin-post-member-banner')[0];
        expect(banner, '회원 필터 배너').toBeTruthy();
        expect(banner.if).toBe('{{!!(query.user_id || query.user_uuid)}}');

        const clear = findAll(postsIndex, (n) => n.props?.['data-testid'] === 'admin-post-member-banner-clear')[0];
        expect(clear, '해제 단추').toBeTruthy();
        const query = clear.actions?.[0]?.params?.query ?? {};
        expect(query.user_uuid).toBe('');
        expect(query.user_id).toBe('');
        expect(query.page).toBe('');
        // 검색어·기간은 건드리지 않는다 — 배너가 말하는 것이 회원 한정뿐이다
        expect(Object.keys(query).sort()).toEqual(['page', 'user_id', 'user_uuid']);
    });
});

describe('문구', () => {
    // @scenario case=author_menu_i18n
    // @effects author_name_opens_member_menu
    it('메뉴·배너 문구 키가 ko 와 en 에 있다', () => {
        for (const [ko, en] of [[koPosts, enPosts], [koNew, enNew]] as Array<[any, any]>) {
            expect(ko.cell.view_member).toBeTruthy();
            expect(en.cell.view_member).toBeTruthy();
            expect(ko.cell.search_member).toBeTruthy();
            expect(en.cell.search_member).toBeTruthy();
        }
        expect((koReports as any).cell.view_member).toBeTruthy();
        expect((enReports as any).cell.view_member).toBeTruthy();
        expect((koPosts as any).filters.member_filter_notice).toBeTruthy();
        expect((enPosts as any).filters.member_filter_notice).toBeTruthy();
        expect((koPosts as any).filters.member_filter_clear).toBeTruthy();
        expect((enPosts as any).filters.member_filter_clear).toBeTruthy();
    });
});
