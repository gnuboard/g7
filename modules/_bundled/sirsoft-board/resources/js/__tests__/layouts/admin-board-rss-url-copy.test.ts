/**
 * @file admin-board-rss-url-copy.test.ts
 * @description 게시판 수정 화면의 「피드 주소」 칸 — 읽기 전용 철자·복사 단추 배선·성공/실패 안내 분기.
 *
 * 검증 방식: 레이아웃 JSON 트리 직접 분석 (DOM 비의존).
 *
 * 결함 A(2026-12-02 실측): 칸을 소문자 `readonly` 로 적었다. 구운 계약에는 그대로 실렸지만 React 가
 *   모르는 DOM 속성이라 버려져 **브라우저에서 입력이 됐다**(`el.readOnly === false`). 주소는 슬러그에서
 *   만들어지는 값이라 저장되지는 않지만, 고쳐 쓴 주소를 복사해 리더에 등록하면 404 를 받는다.
 *
 * 결함 B: 복사 단추가 없어 긴 주소를 끝까지 끌어 선택해야 했다. 이 칸이 하는 일은 리더에 붙여 넣는
 *   것 하나다. 모듈이 자기 핸들러(`sirsoft-board.copyToClipboard`)를 소유한다 — 관리자 레이아웃은 어느
 *   관리자 템플릿으로 그려지든 같게 동작해야 하므로 특정 템플릿이 등록한 핸들러에 기대지 않는다.
 *
 * 성공·실패 분기를 함께 잠근다. 늘 성공 안내를 띄우면 복사되지 않은 환경(보안 컨텍스트 밖 + 폴백 차단)
 * 에서 운영자가 빈 클립보드를 붙여넣고, 리더에는 아무 피드도 등록되지 않는다.
 *
 * 시나리오: admin-board-rss-url-copy.yaml (효과 마킹은 각 it 주석에 있다)
 */

import { describe, it, expect } from 'vitest';

import layout from '../../../layouts/admin/partials/admin_board_form/_board_new_rss.json';
import { handlerMap } from '../../handlers';

type Node = Record<string, unknown>;

/**
 * 트리에서 조건에 맞는 노드를 모두 찾는다.
 *
 * @param root 레이아웃 트리
 * @param predicate 판정 함수
 * @returns 조건에 맞는 노드 목록
 */
function collect(root: unknown, predicate: (n: Node) => boolean): Node[] {
    const found: Node[] = [];
    const walk = (cur: unknown): void => {
        if (Array.isArray(cur)) {
            cur.forEach(walk);
            return;
        }
        if (cur && typeof cur === 'object') {
            const obj = cur as Node;
            if (predicate(obj)) {
                found.push(obj);
            }
            Object.values(obj).forEach(walk);
        }
    };
    walk(root);
    return found;
}

/**
 * id 로 노드를 하나 집는다.
 *
 * @param id 레이아웃 노드 id (`data-ref`)
 * @returns 그 노드
 */
function nodeById(id: string): Node {
    const hits = collect(layout, (n) => n.id === id);
    expect(hits, `레이아웃에 ${id} 가 없다`).toHaveLength(1);
    return hits[0];
}

describe('게시판 수정 — 피드 주소 칸', () => {
    /** @effects rss_url_field_is_read_only_with_react_casing */
    it('칸은 React 철자(readOnly)로 읽기 전용이다 — 소문자 readonly 는 조용히 버려진다', () => {
        const props = nodeById('rss_url_input').props as Node;

        expect(props.readOnly, 'readOnly 가 true 가 아니면 칸이 입력 가능해진다').toBe(true);
        expect(props.readonly, '소문자 철자는 React 가 버린다 — 남아 있으면 안 된다').toBeUndefined();
        // `disabled` 가 아닌 이유 — 끌어 선택해 복사하는 길을 함께 남긴다.
        expect(props.disabled).toBeUndefined();
        // 저장 요청에 실리지 않는다 — 주소는 슬러그에서 만들어지는 값이다.
        expect(props.name).toBeUndefined();
    });

    /** @effects rss_url_copy_button_is_wired_to_module_handler */
    it('복사 단추가 모듈 핸들러에 배선돼 있고 주소 값을 넘긴다', () => {
        const button = nodeById('rss_url_copy_button');
        const actions = button.actions as Node[];

        expect(actions, '복사 단추에 동작이 없으면 눌러도 아무 일도 일어나지 않는다').toHaveLength(1);
        expect(actions[0].type).toBe('click');
        expect(actions[0].handler).toBe('sirsoft-board.copyToClipboard');
        expect((actions[0].params as Node).text).toBe("{{_local.form?.rss_url ?? ''}}");
        // 레이아웃이 부르는 이름이 모듈 핸들러 맵에 실제로 있다.
        expect(handlerMap).toHaveProperty('copyToClipboard');
    });

    /** @effects rss_url_copy_reports_failure_separately */
    it('성공과 실패에 서로 다른 안내를 띄운다 — 늘 성공으로 처리하지 않는다', () => {
        const actions = nodeById('rss_url_copy_button').actions as Node[];
        const onSuccess = actions[0].onSuccess as Node;

        expect(onSuccess.handler).toBe('conditions');

        const branches = onSuccess.conditions as Node[];
        expect(branches, '성공·실패 두 갈래여야 한다').toHaveLength(2);

        const copied = (branches[0].then as Node).params as Node;
        expect(branches[0].if).toBe('{{result === true}}');
        expect(copied.type).toBe('success');
        expect(copied.message).toBe('$t:sirsoft-board.admin.form.fields.rss_url.copied');

        const failed = (branches[1].then as Node).params as Node;
        expect(branches[1].if, '기본 갈래에는 조건이 없다').toBeUndefined();
        expect(failed.type).toBe('error');
        expect(failed.message).toBe('$t:sirsoft-board.admin.form.fields.rss_url.copy_failed');
    });

    /** @effects rss_url_field_hidden_until_slug_exists */
    it('주소가 아직 없으면 칸도 단추도 그리지 않는다 — 등록 화면에는 슬러그가 없다', () => {
        const field = nodeById('rss_url_field');

        expect(field.if).toBe("{{_local.form.use_rss && (_local.form?.rss_url ?? '') !== ''}}");
    });
});
