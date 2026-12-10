/**
 * @file board-form-user-text-raw.test.tsx
 * @description 글쓰기 폼 — 기본 본문 편집기가 받는 본문에 든 `$t:키` 가 번역 문구로 바뀌지 않는다
 *
 * 렌더러는 컴포넌트 props 를 값으로 바꾼 뒤 그 문자열의 `$t:` 를 번역한다. 기본 편집기는 받은 본문(prop)을 편집 상태로 삼아
 * 고친 뒤 그대로 돌려주므로, `raw:` 없이 묶으면 본문에 `$t:common.reset` 이 든 글을 고칠 때 「초기화」 가 보이고 그대로 저장된다.
 *
 * 구운 조각에서 편집기 노드를 떼어 레이아웃 엔진으로 실제로 그려, 편집기가 받는 값이 원문인지 잰다.
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/board-form-user-text-raw.yaml
 */
import React from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import postForm from '../../layouts/partials/board/form/_post_form.json';

type Node = Record<string, any>;

/** 사용자가 본문에 쓴 글자 — 번역 키 모양과 식 모양을 함께 둔다 */
const BODY = '본문 $t:common.reset 끝 {{1+1}}';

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

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

describe('글쓰기 폼 — 본문 편집기가 받는 본문', () => {
  const point = collect(postForm, (n) => n.type === 'extension_point' && n.name === 'html_editor')[0];
  const editor = collect(point?.default, (n) => n.name === 'HtmlEditor')[0];

  // @scenario case=default_editor_content
  // @effects post_form_editor_keeps_user_text
  it('기본 편집기가 받는 본문(prop)이 원문 그대로다(빈 값 아님)', async () => {
    const registry = createMockComponentRegistryWithBasics();
    // 편집기 대역 — 받은 본문을 그대로 드러낸다(실제 편집기는 이 값을 편집 상태로 삼는다)
    registry.register('composite', 'HtmlEditor', (({ content }: Node) => <textarea data-role="body-editor" readOnly value={String(content ?? '')} />) as any);
    const test = createLayoutTest({ version: '1.0.0', layout_name: 'mini', components: [{ ...editor, id: 'editor', actions: [] }] } as any, {
      componentRegistry: registry as any,
      translations: { common: { reset: '초기화' }, board: { form: { content: '내용', content_placeholder: '내용을 입력하세요' } } },
      locale: 'ko',
      initialState: { _local: { form: { content: BODY, content_mode: 'text' } } },
    });
    const { container } = await test.render();
    cleanup = test.cleanup;

    expect((container.querySelector('[data-role="body-editor"]') as HTMLTextAreaElement).value).toBe(BODY);
  });

  // @scenario case=extension_point_content
  // @effects post_form_editor_keeps_user_text
  it('편집기 플러그인에 넘기는 확장점 본문은 `raw:` 로 묶지 않는다(기본 편집기만 묶는다)', () => {
    expect(String(editor.props.content).startsWith('{{raw:')).toBe(true);
    // 확장점 props 는 맡은 조각에 `extensionPointProps` 로 넘어가는데, 이 길은 번역 단계가 없고(원문 그대로 간다) `raw:` 로 묶으면 번역 면제 표식이 붙은 채 넘어가 편집기 플러그인이 액션 인자로 받은 본문에 표식 글자가 섞인다
    expect(point.props.content).toBe("{{_local.form?.content ?? ''}}");
  });
});
