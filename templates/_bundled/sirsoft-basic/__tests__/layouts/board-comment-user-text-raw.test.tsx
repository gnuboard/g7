/**
 * @file board-comment-user-text-raw.test.tsx
 * @description 글 보기의 댓글과 글쓰기 폼의 링크 입력 — 사용자가 쓴 글자에 든 `$t:키` 가 번역 문구로 바뀌지 않는다
 *
 * 렌더러는 글자 노드와 컴포넌트 props 를 값으로 바꾼 뒤 그 문자열의 `$t:` 를 번역한다. 입력 칸의 `value` 도 같은 단계를 거치므로
 * `raw:` 없이 묶으면 본문에 `$t:common.reset` 이 든 댓글이 「초기화」 로 보이고, 수정 칸에도 그렇게 떠서 한 글자만 고쳐 저장해도
 * 번역된 글자가 저장된다. 새 댓글·답글 칸과 링크 입력은 치는 도중에 `$t:` 가 떨어져 나간다.
 *
 * 구운 조각에서 노드를 떼어 레이아웃 엔진으로 실제로 그리고, 보이는 값과 그 위에 덧붙여 친 뒤의 상태(저장 요청에 실리는 값)를 잰다.
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/board-comment-user-text-raw.yaml
 */
import { afterEach, describe, expect, it } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import commentItem from '../../layouts/partials/board/show/_comment_item.json';
import commentInput from '../../layouts/partials/board/show/_comment_input.json';
import postForm from '../../layouts/partials/board/form/_post_form.json';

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

/** `name` 이 같은 입력 노드 */
function named(partial: unknown, name: string): Node {
  const found = collect(partial, (n) => n.props?.name === name && typeof n.props?.value === 'string')[0];
  if (!found) throw new Error(`입력 노드를 찾지 못함: ${name}`);
  return found;
}

/** 댓글 한 건의 문맥(반복 변수 comment)에서 그리는 틀 */
const inComment = (children: Node[]): Node => ({ id: 'host', type: 'basic', name: 'Div', iteration: { source: '{{_local.rows}}', item_var: 'comment' }, children });

let cleanups: Array<() => void> = [];

/**
 * 떼어 낸 노드를 그린다.
 *
 * @param nodes 그릴 노드
 * @param state 초기 상태
 * @returns 컨테이너와 테스트 도구
 */
async function renderNodes(nodes: Node[], state: { _local?: Node; _global?: Node } = {}) {
  const test = createLayoutTest({ version: '1.0.0', layout_name: 'mini', components: nodes } as any, { componentRegistry: createMockComponentRegistryWithBasics() as any, translations, locale: 'ko', initialState: state });
  const result = await test.render();
  cleanups.push(test.cleanup);

  return { container: result.container as HTMLElement, test };
}

afterEach(() => {
  cleanups.forEach((cleanup) => cleanup());
  cleanups = [];
});

describe('[case:components-form-user-text-value-translated] 글 보기 — 댓글', () => {
  const rows = [{ id: 7, content: TEXT }];

  // @scenario case=comment_edit
  // @effects user_comment_inputs_keep_user_text
  it('댓글 수정 칸에 원문이 보이고, 한 글자를 덧붙이면 저장 요청이 읽는 상태에 원문에 덧붙인 값이 담긴다', async () => {
    const textarea = named(commentItem, 'editing_comment_content');
    const { container, test } = await renderNodes([inComment([{ ...textarea, id: 'edit_box' }])], { _local: { rows }, _global: { commentEdit: { editingCommentId: 7, editingCommentContent: TEXT } } });

    const box = container.querySelector('textarea') as HTMLTextAreaElement;
    expect(box.value).toBe(TEXT);
    fireEvent.input(box, { target: { value: `${box.value}Z` } });
    await waitFor(() => expect(test.getState()._global.commentEdit.editingCommentContent).toBe(`${TEXT}Z`));
    // 저장 요청의 본문은 이 상태를 그대로 싣는다
    const save = collect(commentItem, (n) => n.handler === 'apiCall' && n.params?.method === 'PUT' && typeof n.params?.body?.content === 'string')[0];
    expect(save.params.body.content).toBe('{{_global.commentEdit?.editingCommentContent}}');
  });

  // @scenario case=comment_edit_initial
  // @effects user_comment_inputs_keep_user_text
  it('수정 칸의 편집 상태가 비어 있을 때도 댓글 원문이 그대로 보인다(빈 값 아님)', async () => {
    const textarea = named(commentItem, 'editing_comment_content');
    const { container } = await renderNodes([inComment([{ ...textarea, id: 'edit_box' }])], { _local: { rows } });

    expect((container.querySelector('textarea') as HTMLTextAreaElement).value).toBe(TEXT);
  });

  // @scenario case=comment_new_and_reply
  // @effects user_comment_inputs_keep_user_text
  it.each([
    ['새 댓글', commentInput as unknown, 'comment_content', 'new_comment_content'],
    ['답글', commentItem as unknown, 'reply_content', 'reply_content'],
  ])('%s 칸 — 친 글자가 상태에 담긴 뒤 다시 그려져도 칸에 그대로 남는다', async (_label, partial, name, key) => {
    const { container } = await renderNodes([{ ...named(partial, name as string), id: 'box', if: undefined }], { _local: { [key as string]: TEXT } });

    expect((container.querySelector('textarea') as HTMLTextAreaElement).value).toBe(TEXT);
  });

  // @scenario case=comment_body
  // @effects user_comment_body_is_shown_verbatim
  it('댓글 본문을 그리는 자리(보통·삭제된 댓글 미리보기·가려진 댓글 펼침)가 모두 원문 그대로다', async () => {
    const bodies = collect(commentItem, (n) => typeof n.text === 'string' && /^\{\{(raw:)?comment\?\.content\}\}$/.test(n.text));
    expect(bodies).toHaveLength(3);
    const { container } = await renderNodes([inComment(bodies.map((node, i) => ({ ...node, id: `body_${i}`, if: undefined })))], { _local: { rows } });

    const shown = Array.from(container.querySelectorAll('p')).map((p) => p.textContent);
    expect(shown).toEqual([TEXT, TEXT, TEXT]);
  });
});

describe('글쓰기 폼 — 링크 입력', () => {
  // @scenario case=link_inputs
  // @effects post_form_link_inputs_keep_user_text
  it('링크 주소·제목 칸에 친 글자가 그대로 남는다', async () => {
    const url = collect(postForm, (n) => n.name === 'Input' && String(n.props?.value ?? '').includes('[slot]?.url'))[0];
    const title = collect(postForm, (n) => n.name === 'Input' && String(n.props?.value ?? '').includes('[slot]?.title'))[0];
    const host = { id: 'host', type: 'basic', name: 'Div', iteration: { source: '{{[0]}}', item_var: 'slot' }, children: [{ ...url, id: 'link_url', props: { ...url.props, 'data-role': 'url' } }, { ...title, id: 'link_title', props: { ...title.props, 'data-role': 'title' } }] };
    const { container } = await renderNodes([host], { _local: { form: { links: [{ url: 'https://example.com/$t:common.reset', title: TEXT }] } } });

    expect((container.querySelector('[data-role="url"]') as HTMLInputElement).value).toBe('https://example.com/$t:common.reset');
    expect((container.querySelector('[data-role="title"]') as HTMLInputElement).value).toBe(TEXT);
  });
});
