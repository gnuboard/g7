/**
 * @file admin-board-index-search-cards.test.ts
 * @description 관리자 게시판 목록의 카드가 검색 결과를 따라 바뀌는지 잠근다.
 *
 * 배경: 카드 표가 `{{boards.data.data}}` 를 읽었다. `?.` 가 없는 단순 경로는 엔진이 경로 글자로 30초 동안
 * 캐시하므로, 검색해도 「총 N건」만 바뀌고 카드는 앞 목록 그대로 남는 때가 있었다.
 *
 * @scenario-manifest tests/scenarios/admin-board-index-search-cards.yaml
 */
import { describe, it, expect } from 'vitest';
import * as fs from 'fs';
import * as path from 'path';

const layoutsDir = path.resolve(__dirname, '../../../layouts');

function jsonFiles(dir: string): string[] {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) return jsonFiles(full);
        return entry.name.endsWith('.json') ? [full] : [];
    });
}

function collect(node: any, out: any[] = []): any[] {
    if (!node || typeof node !== 'object') return out;
    if (node.name === 'CardGrid' || node.name === 'DataGrid') out.push(node);
    Object.values(node).forEach((v) => collect(v, out));
    return out;
}

describe('목록 표가 읽는 데이터 식', () => {
    // @scenario case=board_index_cards
    // @effects cards_follow_search_result
    it('게시판 카드 표는 캐시를 타지 않는 식으로 목록을 읽는다', () => {
        const layout = JSON.parse(fs.readFileSync(path.join(layoutsDir, 'admin/admin_board_index.json'), 'utf-8'));
        const grids = collect(layout).filter((n) => n.name === 'CardGrid');
        expect(grids).toHaveLength(1);
        expect(grids[0].props.data).toBe('{{raw:boards?.data?.data}}');
    });

    // @scenario case=all_lists
    // @effects no_list_reads_plain_cached_path
    it('게시판 모듈의 어느 목록 표도 단순 경로로 응답을 읽지 않는다', () => {
        const offenders = jsonFiles(layoutsDir).flatMap((file) =>
            collect(JSON.parse(fs.readFileSync(file, 'utf-8')))
                .filter((n) => /^\{\{\s*[a-zA-Z]\w*(\.\w+)+\s*\}\}$/.test(String(n.props?.data ?? '')))
                .map((n) => `${path.relative(layoutsDir, file)}: ${n.props.data}`),
        );
        expect(offenders).toEqual([]);
    });
});

describe('검색 조건 초기화', () => {
    // @scenario case=board_index_reset
    // @effects reset_clears_pending_group_and_query
    it('[초기화] 는 아직 적용하지 않은 검색어·그룹 선택과 주소의 조건을 함께 비운다', () => {
        const layout = JSON.parse(fs.readFileSync(path.join(layoutsDir, 'admin/admin_board_index.json'), 'utf-8'));
        const found: any[] = [];
        const walk = (n: any): void => {
            if (!n || typeof n !== 'object') return;
            if (n.id === 'reset_button') found.push(n);
            Object.values(n).forEach(walk);
        };
        walk(layout);
        expect(found).toHaveLength(1);
        const actions = found[0].actions;
        expect(actions.map((a: any) => a.handler)).toEqual(['setState', 'navigate']);
        expect(actions[0].params).toMatchObject({ target: 'local', 'filter.group': null, 'filter.search': null });
        expect(actions[1].params).toMatchObject({ path: '/admin/boards', mergeQuery: false });
        expect(actions[1].params.query ?? {}).toEqual({});
    });

    // @scenario case=board_index_reset
    // @effects reset_clears_pending_group_and_query
    it('검색칸은 친 글자를 상태에 담는다 — 주소에만 묶으면 초기화가 비울 수 없다', () => {
        const text = fs.readFileSync(path.join(layoutsDir, 'admin/admin_board_index.json'), 'utf-8');
        const bars: any[] = [];
        const walk = (n: any): void => {
            if (!n || typeof n !== 'object') return;
            if (n.name === 'SearchBar') bars.push(n);
            Object.values(n).forEach(walk);
        };
        walk(JSON.parse(text));
        expect(bars).toHaveLength(1);
        expect(bars[0].props.value).toContain('_local.filter?.search ?? query.search');
        const change = bars[0].actions.find((a: any) => a.type === 'change');
        expect(change.handler).toBe('setState');
        // `raw:` 는 화면에 그릴 때의 표시라 상태를 담는 식에서는 풀리지 않는다 — 붙이면 식 글자가 그대로 칸에 들어간다
        expect(change.params['filter.search']).toBe('{{$event.target.value}}');
        // 검색을 보낸 뒤에는 칸이 다시 주소를 따른다
        const submits = bars[0].actions.filter((a: any) => a.type === 'submit');
        expect(submits.map((a: any) => a.handler)).toEqual(['navigate', 'setState']);
        expect(submits[1].params).toMatchObject({ 'filter.search': null });
    });
});
