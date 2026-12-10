/**
 * @file admin-board-post-form-select-inline.test.ts
 * @description 관리자 글쓰기 — 고르기 칸의 글자와 화살표가 한 줄에 선다
 *
 * 관리자 글쓰기의 분류·양식 고르기는 네이티브 `<select>` 가 아니라 디자인 시스템의 **단추**로 그려진다. 그 단추는
 * 글자와 화살표를 가로로 두려고 `flex` 를 쓰는데, 모듈 CSS 는 템플릿 CSS 뒤에 실리므로 레이아웃이 준
 * `board:block` 이 같은 명시도에서 뒤에 와 `flex` 를 이긴다. 그러면 화살표가 글자 아랫줄로 내려간다
 * (2026-12-05 브라우저 실측 — 분류 칸은 그 상태로 출시돼 있었다).
 *
 * 그래서 두 칸은 폭만 주고(`board:w-full` + 중단점 고정폭) 배치 클래스는 주지 않는다. 되돌려 `board:block` 을
 * 다시 넣으면 이 시험이 red 가 된다.
 *
 * 검증 방식: 레이아웃 JSON 의 Select 노드 className·responsive 를 직접 단언(DOM·CSS 비의존).
 *
 * @scenario-manifest tests/scenarios/board-post-template.yaml
 */

import { describe, it, expect } from 'vitest';

import formFields from '../../../layouts/admin/partials/admin_board_post_form/_form_fields.json';

type Node = Record<string, unknown>;

/**
 * 트리를 훑어 조건에 맞는 노드를 모은다.
 *
 * @param node 순회 시작 노드
 * @param match 노드 판정 함수
 * @returns 조건에 맞는 노드 전부
 */
function collect(node: unknown, match: (n: Node) => boolean): Node[] {
    const found: Node[] = [];
    const visit = (current: unknown): void => {
        if (Array.isArray(current)) {
            current.forEach(visit);
            return;
        }
        if (!current || typeof current !== 'object') {
            return;
        }
        const node_ = current as Node;
        if (match(node_)) {
            found.push(node_);
        }
        Object.values(node_).forEach(visit);
    };
    visit(node);
    return found;
}

/** 레이아웃 조각 안의 Select 노드 전부 */
const selects = collect(formFields, (n) => n.name === 'Select');

/** 노드의 className 문자열 */
const classOf = (node: Node): string => String(((node.props ?? {}) as Node).className ?? '');

/** 노드의 props.name(폼 이름) */
const nameOf = (node: Node): string => String(((node.props ?? {}) as Node).name ?? '');

describe('[case:components-form-module-css-order-breaks-select-trigger] 관리자 글쓰기 고르기 칸의 화살표가 다른 줄로 내려가지 않는다', () => {
    /**
     * 증상: 분류·양식 고르기 칸에서 화살표가 글자 아랫줄에 보인다.
     * 해결: 고르기 단추의 가로 배치를 이기는 `board:block` 을 주지 않는다.
     */
    // @scenario case=admin_write_select_inline
    // @effects admin_write_select_keeps_caret_inline
    it('두 고르기 칸 모두 배치를 바꾸는 클래스를 갖지 않는다', () => {
        expect(selects.length).toBeGreaterThanOrEqual(2);

        for (const select of selects) {
            const className = classOf(select);
            expect(className).not.toMatch(/(?:^|\s)board:block(?:\s|$)/);
            expect(className).not.toMatch(/(?:^|\s)board:inline-block(?:\s|$)/);
        }
    });

    // @scenario case=admin_write_select_inline
    // @effects admin_write_select_keeps_width_rule
    it('폭은 그대로 둔다 — 전체 폭 + 중단점 고정폭', () => {
        const category = selects.find((s) => nameOf(s) === 'category');
        const template = selects.find((s) => s.id === 'admin_post_template_select');

        expect(category).toBeDefined();
        expect(template).toBeDefined();

        for (const select of [category as Node, template as Node]) {
            expect(classOf(select)).toMatch(/(?:^|\s)board:w-full(?:\s|$)/);
        }

        const widthAt640 = (node: Node): string =>
            String((((node.responsive ?? {}) as Node)['640-'] as Node | undefined)?.classMerge ?? '');

        // 양식 이름은 분류명보다 길어 한 치수 넓다.
        expect(widthAt640(category as Node)).toBe('board:w-64');
        expect(widthAt640(template as Node)).toBe('board:w-96');
    });
});
