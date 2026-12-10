/**
 * @file admin-post-form-links.test.ts
 * @description 관리자 글쓰기의 링크 칸이 입력한 주소·표시 이름을 저장 본문(form.links)에 싣는지
 *
 * 사용자 글쓰기와 같은 결함(브라우저 실측 2026-11-29): 칸의 change 액션이 `$args[0].target.value` 를 읽어
 * 저장 본문에 주소·표시 이름 없이 id 만 나갔다. 네이티브 입력의 change 는 식 문맥에 `$event` 만 싣는다.
 * 식은 실제 앱과 같은 식 엔진으로 계산한다.
 *
 * @scenario-manifest tests/scenarios/admin-post-form-links.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import formFields from '../../../layouts/admin/partials/admin_board_post_form/_form_fields.json';
import postFormPage from '../../../layouts/admin/admin_board_post_form.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/**
 * 식({{ }})을 식 엔진으로 계산한다
 *
 * @param expression `{{ }}` 로 감싼 식
 * @param context 식 문맥
 * @returns 계산 결과
 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2), context);
}

/**
 * 객체 나무 전체에서 조건에 맞는 노드를 모두 모은다
 *
 * @param node 시작 노드
 * @param predicate 조건
 * @param out 누적 배열
 * @returns 맞는 노드 목록
 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && predicate(node)) out.push(node);
  for (const value of Object.values(node)) findAll(value, predicate, out);
  return out;
}

const linkInput = (kind: 'url' | 'title'): Node =>
  findAll(formFields, (n) => n.name === 'Input' && typeof n.props?.['aria-label'] === 'string'
    && n.props['aria-label'].includes(kind === 'url' ? 'link_url_label' : 'link_title_label'))[0];

const linksExpr = (node: Node): string => actionsOf(node).find((a) => a.handler === 'setState')!.params['form.links'];

/**
 * 링크 칸 change 의 식 문맥 — 네이티브 입력이라 `$event` 만 있다
 *
 * @param slot 칸 번호(0부터)
 * @param value 입력값
 * @param links 지금까지의 form.links
 * @returns 식 문맥
 */
function changeContext(slot: number, value: string, links: unknown[] = []) {
  return {
    slot,
    $event: { target: { value } },
    _local: { form: { links } },
    form_meta: { data: { board: { use_link: true, link_count: 2 } } },
  };
}

describe('[case:admin-post-form-link-values] 관리자 글쓰기 링크 칸 → form.links', () => {
  /**
   * @scenario field=url
   * @effects link_url_reaches_save_body
   */
  it('주소 칸에 넣은 값이 그 칸의 url 로 실린다', () => {
    const links = evaluate(linksExpr(linkInput('url')), changeContext(1, 'https://example.org/b'));

    expect(links).toEqual([
      { id: null, url: '', title: '' },
      { id: null, title: '', url: 'https://example.org/b' },
    ]);
  });

  /**
   * @scenario field=title
   * @effects link_title_reaches_save_body, other_field_of_same_row_kept
   */
  it('표시 이름을 넣어도 같은 칸의 주소·id 는 그대로 남는다', () => {
    const links = evaluate(linksExpr(linkInput('title')), changeContext(0, '관리자 링크', [{ id: 3, url: 'https://example.org/a', title: '' }]));

    expect(links[0]).toEqual({ id: 3, url: 'https://example.org/a', title: '관리자 링크' });
  });

  /**
   * @scenario field=url
   * @effects native_input_reads_event_not_args
   */
  it('두 칸의 change 액션은 $args 가 아니라 $event 에서 값을 읽는다', () => {
    for (const kind of ['url', 'title'] as const) {
      const expr = linksExpr(linkInput(kind));
      expect(expr).toContain('$event.target.value');
      expect(expr).not.toContain('$args');
    }
  });
});

/**
 * 관리자 글쓰기 저장 api-call 의 body 식 전부(작성·수정) — 첨부 설명 조립이 든 것
 *
 * @returns body 식 목록
 */
function adminSaveBodies(): string[] {
  const out: string[] = [];
  const walk = (node: any): void => {
    if (node == null || typeof node !== 'object') return;
    if (typeof node.params?.body === 'string' && node.params.body.includes('attachment_descriptions')) out.push(node.params.body);
    for (const value of Object.values(node)) walk(value);
  };
  walk(postFormPage);
  return out;
}

describe('[case:admin-post-form-attachment-descriptions] 관리자 글쓰기 저장 본문 — 첨부 설명', () => {
  /**
   * @scenario field=description
   * @effects unknown_uploader_items_keep_saved_description, attachment_descriptions_reach_save_body
   */
  it('작성·수정 두 저장 본문 모두 description 키가 있는 항목만 싣는다', () => {
    const bodies = adminSaveBodies();
    expect(bodies).toHaveLength(2);

    for (const body of bodies) {
      const result = evaluate(body, {
        _local: { form: {}, tempKey: 'tk', _eventResult: { data: [{ allFiles: [{ id: 3 }, { id: 4, description: '남김' }, { id: 5, description: null }] }] } },
        form_meta: { data: { board: { use_file_description: true } } },
      });
      expect(result.attachment_descriptions).toEqual({ 4: '남김', 5: null });
    }
  });
});
