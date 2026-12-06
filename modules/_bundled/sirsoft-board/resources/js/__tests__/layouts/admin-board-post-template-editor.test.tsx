// e2e:allow 레이아웃 JSON 의 짜임(편집기 확장점·자리 둘·모드 결정)을 잰다 — 실제로 서서 글이 들어가는 축은 user/board-post-template-flow.spec.ts 가 덮는다
/**
 * @file admin-board-post-template-editor.test.tsx
 * @description 양식 추가·수정 창 — 내용은 편집기로 받고, 형태는 선 편집기가 정한다
 *
 * 양식 내용은 평범한 입력칸이 아니라 본문과 같은 편집기 확장점이다. 편집기는 마운트 때 내용과 모드를
 * 한 번만 읽으므로 「형태」가 바뀌면 자리를 갈아 다시 세운다. 서식 편집기(위지윅)가 서면 글은 늘 HTML 로
 * 나오므로 형태 고르기를 감추고, 저장도 HTML 로 보낸다 — 고르기를 남겨 두면 「일반 글자」인 채로 태그가
 * 든 글이 저장돼 그 양식을 부른 글에 태그가 글자로 드러난다.
 *
 * @scenario-manifest tests/scenarios/board-post-template.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';

import modal from '../../../layouts/admin/partials/admin_board_form/_post_template_modal.json';
import koForm from '../../../lang/partial/ko/admin/form.json';
import enForm from '../../../lang/partial/en/admin/form.json';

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

/** 서식 편집기가 섰다는 표식 — 편집기 확장이 지역 상태에 적어 두는 자리 */
const RICH_MARKER = "_local.form?.post_template_content_mode ?? 'text'";

describe('양식 창 — 내용 편집기', () => {
    // @scenario case=template_modal_editor
    // @effects template_content_uses_editor_extension_point
    it('내용은 편집기 확장점으로 받는다 — 평범한 입력칸이 아니다', () => {
        const hosts = findAll(modal, (n) => n.name === 'ExtensionPoint' || n.extensionPoint === 'html_editor' || n.props?.name === 'html_editor');
        const editor = findAll(modal, (n) => JSON.stringify(n.id ?? '').includes('post_template_content_editor'));
        expect(editor.length, '편집기 자리').toBeGreaterThan(0);
        expect(hosts.length + editor.length, '편집기 확장점이 있다').toBeGreaterThan(0);

        const json = JSON.stringify(modal);
        expect(json, '종전의 입력칸은 없다').not.toContain('post_template_content_input');
        expect(json, '전역 자리에 바로 쓴다').toContain('postTemplateEdit.content');
    });

    // @scenario case=template_modal_editor
    // @effects template_content_uses_editor_extension_point
    it('형태가 바뀌면 자리를 갈아 편집기를 다시 세운다 — 자리는 둘, 한 번에 하나', () => {
        const slot = findAll(modal, (n) => n.iteration?.source?.includes("'text'") && n.iteration?.source?.includes("'html'"))[0];
        expect(slot, '모드별 자리 반복').toBeTruthy();
        expect(slot.iteration.item_var).toBe('tmplMode');
        expect(String(slot.if), '지금 모드와 같은 자리만 선다').toContain('tmplMode');
    });

    // @scenario case=template_modal_editor
    // @effects template_content_mode_follows_rich_editor
    it('서식 편집기가 서면 형태 고르기를 감추고 안내 한 줄을 둔다', () => {
        const field = findAll(modal, (n) => n.id === 'post_template_content_mode_field')[0];
        expect(field, '형태 고르기 묶음').toBeTruthy();
        expect(String(field.if), '서식 편집기가 서면 감춘다').toContain(RICH_MARKER);
        expect(String(field.if)).toContain("!== 'html'");

        const hint = findAll(modal, (n) => n.id === 'post_template_rich_editor_hint')[0];
        expect(hint, '서식 편집기 안내').toBeTruthy();
        expect(String(hint.if)).toContain("=== 'html'");
    });

    // @scenario case=template_modal_editor
    // @effects template_content_mode_follows_rich_editor
    it('저장은 선 편집기가 정한 형태로 보낸다 — 표식이 있으면 html', () => {
        const body = findAll(modal, (n) => typeof n.content_mode === 'string' && String(n.content_mode).includes('postTemplateEdit'))[0];
        expect(body, '저장 요청 본문').toBeTruthy();
        expect(String(body.content_mode)).toContain(RICH_MARKER);
        expect(String(body.content_mode)).toContain("'html'");
        // 표식이 없으면(기본 편집기) 종전대로 고른 값을 보낸다
        expect(String(body.content_mode)).toContain("_global.postTemplateEdit?.content_mode ?? 'text'");
    });

    // @scenario case=template_modal_editor
    // @effects template_content_mode_follows_rich_editor
    it('안내 문구 키가 ko 와 en 에 있다', () => {
        expect((koForm as any).post_templates.hints.rich_editor).toBeTruthy();
        expect((enForm as any).post_templates.hints.rich_editor).toBeTruthy();
        expect((koForm as any).post_templates.hints.content_mode).toContain('편집기');
    });
});
