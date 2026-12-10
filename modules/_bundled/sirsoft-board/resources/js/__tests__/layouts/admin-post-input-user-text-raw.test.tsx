/**
 * @file admin-post-input-user-text-raw.test.tsx
 * @description 관리자 게시글 화면의 입력 칸 — 사용자가 쓴 글자에 든 `$t:키` 가 입력 칸 안에서 번역 문구로 바뀌지 않는다
 *
 * 렌더러는 컴포넌트 props 를 값으로 바꾼 뒤 그 문자열의 `$t:` 를 번역한다. 입력 칸의 `value` 도 같은 단계를 거치므로,
 * `raw:` 없이 묶으면 댓글 본문에 `$t:common.reset` 이 든 댓글의 수정 칸에 「초기화」 가 보이고, 운영자가 그 위에 한 글자만
 * 고쳐도 번역된 글자가 그대로 저장된다. 새 댓글·답글 칸은 치는 도중에 `$t:` 가 떨어져 나간다.
 *
 * 구운 조각에서 입력 노드를 떼어 레이아웃 엔진으로 실제로 그리고, 보이는 값과 그 위에 덧붙여 친 뒤 상태(저장 요청에 실리는 값)를 잰다.
 * (매니페스트 admin-post-input-user-text-raw.yaml)
 *
 * @vitest-environment jsdom
 */
import React from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import commentPartial from '../../../layouts/admin/partials/admin_board_post_detail/_comment.json';
import commentsPartial from '../../../layouts/admin/partials/admin_board_post_detail/_comments.json';
import formFields from '../../../layouts/admin/partials/admin_board_post_form/_form_fields.json';

type Node = Record<string, any>;

/** 사용자가 쓴 글자 — 번역 키 모양과 식 모양을 함께 둔다 */
const TEXT = '댓글 $t:common.reset 끝 {{1+1}}';
const translations = { common: { reset: '초기화' } };

/** 트리에서 조건에 맞는 노드를 모두 모은다 */
function collect(node: unknown, test: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collect(child, test, out));
    return out;
  }
  if (node && typeof node === 'object') {
    if (test(node as Node)) out.push(node as Node);
    Object.values(node as Node).forEach((child) => collect(child, test, out));
  }
  return out;
}

/** `value` 바인딩에 그 식이 든 입력 노드 */
function inputOf(partial: unknown, part: string): Node {
  const found = collect(partial, (n) => n.name === 'Textarea' && typeof n.props?.value === 'string' && n.props.value.includes(part))[0];
  if (!found) throw new Error(`입력 노드를 찾지 못함: ${part}`);
  return found;
}

let cleanups: Array<() => void> = [];

/**
 * 떼어 낸 노드를 그린다.
 *
 * @param nodes 그릴 노드
 * @param local 초기 지역 상태
 * @param registry 컴포넌트 레지스트리
 * @returns 컨테이너와 테스트 도구
 */
async function renderNodes(nodes: Node[], local: Node = {}, registry: any = createMockComponentRegistryWithBasics()) {
  const test = createLayoutTest({ version: '1.0.0', layout_name: 'mini', components: nodes } as any, { componentRegistry: registry, translations, locale: 'ko', initialState: { _local: local } });
  const result = await test.render();
  cleanups.push(test.cleanup);

  return { container: result.container as HTMLElement, test };
}

afterEach(() => {
  cleanups.forEach((cleanup) => cleanup());
  cleanups = [];
});

describe('관리자 게시글 상세 — 댓글 입력 칸', () => {
  // @scenario case=comment_edit
  // @effects admin_comment_inputs_keep_user_text
  it('댓글 수정 칸에 원문이 보이고, 그 위에 한 글자를 덧붙이면 원문에 덧붙인 값이 저장 요청에 실릴 상태에 담긴다', async () => {
    const textarea = inputOf(commentPartial, 'edit_comment_content');
    // 댓글 한 건의 문맥(반복 변수 comment)에서 그린다
    const host = { id: 'host', type: 'basic', name: 'Div', iteration: { source: '{{_local.rows}}', item_var: 'comment' }, children: [{ ...textarea, id: 'edit_box' }] };
    const { container, test } = await renderNodes([host], { rows: [{ id: 7, content: TEXT }], edit_comment_content: TEXT });

    const box = container.querySelector('textarea') as HTMLTextAreaElement;
    expect(box.value).toBe(TEXT);
    fireEvent.input(box, { target: { value: `${box.value}Z` } });
    await waitFor(() => expect(test.getState()._local.edit_comment_content).toBe(`${TEXT}Z`));
  });

  // @scenario case=comment_edit_initial
  // @effects admin_comment_inputs_keep_user_text
  it('수정 칸을 막 열어 편집 상태가 비어 있을 때도 댓글 원문이 그대로 보인다(빈 값 아님)', async () => {
    const textarea = inputOf(commentPartial, 'edit_comment_content');
    const host = { id: 'host', type: 'basic', name: 'Div', iteration: { source: '{{_local.rows}}', item_var: 'comment' }, children: [{ ...textarea, id: 'edit_box' }] };
    const { container } = await renderNodes([host], { rows: [{ id: 7, content: TEXT }] });

    expect((container.querySelector('textarea') as HTMLTextAreaElement).value).toBe(TEXT);
  });

  // @scenario case=comment_new_and_reply
  // @effects admin_comment_inputs_keep_user_text
  it.each([
    ['새 댓글', 'new_comment_content'],
    ['답글', 'reply_comment_content'],
  ])('%s 칸 — 친 글자가 상태에 담긴 뒤 다시 그려져도 칸에 그대로 남는다', async (_label, key) => {
    const textarea = inputOf(commentsPartial, key);
    const { container, test } = await renderNodes([{ ...textarea, id: 'box', if: undefined }], { [key]: TEXT });

    expect((container.querySelector('textarea') as HTMLTextAreaElement).value).toBe(TEXT);
    expect(test.getState()._local[key]).toBe(TEXT);
  });
});

describe('관리자 게시글 폼 — 본문 편집기', () => {
  // @scenario case=post_form_content
  // @effects admin_post_editor_keeps_user_text
  it('기본 편집기가 받는 본문(prop)이 원문 그대로다 — 편집기는 받은 값을 편집 상태로 삼아 고친 뒤 그대로 돌려준다', async () => {
    const editor = collect(formFields, (n) => n.name === 'HtmlEditor')[0];
    const registry = createMockComponentRegistryWithBasics();
    registry.register('composite', 'HtmlEditor', (({ content }: Node) => <textarea data-role="body-editor" readOnly value={String(content ?? '')} />) as any);
    const { container } = await renderNodes([{ ...editor, id: 'editor', actions: [] }], { form: { content: TEXT, content_mode: 'text' } }, registry);

    expect((container.querySelector('[data-role="body-editor"]') as HTMLTextAreaElement).value).toBe(TEXT);
  });
});

describe('관리자 게시글 상세 — 댓글 본문 표시', () => {
  // @scenario case=comment_body
  // @effects admin_comment_body_is_shown_verbatim
  it('댓글 본문을 그리는 자리(보통·삭제된 댓글 펼침·가려진 댓글 펼침)가 모두 원문 그대로다', async () => {
    const bodies = collect(commentPartial, (n) => typeof n.text === 'string' && /^\{\{(raw:)?comment\.content\}\}$/.test(n.text));
    expect(bodies).toHaveLength(3);
    const host = { id: 'host', type: 'basic', name: 'Div', iteration: { source: '{{_local.rows}}', item_var: 'comment' }, children: bodies.map((node, i) => ({ ...node, id: `body_${i}`, if: undefined, props: { ...node.props, 'data-role': 'body' } })) };
    const { container } = await renderNodes([host], { rows: [{ id: 7, content: TEXT }] });

    expect(Array.from(container.querySelectorAll('[data-role="body"]')).map((el) => el.textContent)).toEqual([TEXT, TEXT, TEXT]);
  });
});
