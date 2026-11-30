/**
 * @file board-post-form-links.test.ts
 * @description 사용자 글쓰기의 링크 칸이 입력한 주소·표시 이름을 저장 본문(form.links)에 싣는지
 *
 * 브라우저 실측(2026-11-29)에서 링크 칸에 주소와 표시 이름을 넣고 저장했는데 요청 본문이
 * `links: [{"id":null},{"id":null,"title":""},…]` 로 나갔다 — 칸의 change 액션이 `$args[0].target.value` 를 읽었기 때문이다.
 * 네이티브 입력의 change 는 식 문맥에 `$event`(이벤트 스냅샷)만 싣고 `$args` 는 컴포넌트 콜백 인자에만 있다.
 * 식은 실제 앱과 같은 식 엔진으로 계산한다.
 *
 * @scenario-manifest tests/scenarios/board-post-form-links.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import postForm from '../../layouts/partials/board/form/_post_form.json';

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
  findAll(postForm, (n) => n.name === 'Input' && typeof n.props?.['aria-label'] === 'string'
    && n.props['aria-label'].includes(kind === 'url' ? 'link_url_label' : 'link_title_label'))[0];

const linksExpr = (node: Node): string => actionsOf(node).find((a) => a.handler === 'setState')!.params['form.links'];

/**
 * 링크 칸 change 의 식 문맥 — 네이티브 입력이라 `$event` 만 있다(`$args` 없음)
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
    form_meta: { data: { board: { use_link: true, link_count: 2, user_abilities: { can_write_link: true } } } },
  };
}

describe('[case:post-form-link-values] 사용자 글쓰기 링크 칸 → form.links', () => {
  /**
   * @scenario field=url
   * @effects link_url_reaches_save_body
   */
  it('주소 칸에 넣은 값이 그 칸의 url 로 실리고 나머지 칸은 빈 행으로 채워진다', () => {
    const links = evaluate(linksExpr(linkInput('url')), changeContext(0, 'https://example.org/a'));

    expect(links).toEqual([
      { id: null, title: '', url: 'https://example.org/a' },
      { id: null, url: '', title: '' },
    ]);
  });

  /**
   * @scenario field=title
   * @effects link_title_reaches_save_body, other_field_of_same_row_kept
   */
  it('표시 이름을 넣어도 같은 칸의 주소·id 는 그대로 남는다', () => {
    const afterUrl = [{ id: 7, url: 'https://example.org/a', title: '' }, { id: null, url: '', title: '' }];

    const links = evaluate(linksExpr(linkInput('title')), changeContext(0, '첫 링크', afterUrl));

    expect(links[0]).toEqual({ id: 7, url: 'https://example.org/a', title: '첫 링크' });
    expect(links[1]).toEqual({ id: null, url: '', title: '' });
  });

  /**
   * @scenario field=url
   * @effects native_input_reads_event_not_args
   */
  it('두 칸의 change 액션은 $args 가 아니라 $event 에서 값을 읽는다(네이티브 입력에는 $args 가 없다)', () => {
    for (const kind of ['url', 'title'] as const) {
      const expr = linksExpr(linkInput(kind));
      expect(expr).toContain('$event.target.value');
      expect(expr).not.toContain('$args');
    }
  });
});

/** 저장 api-call 의 body 식(첨부 설명 조립이 든 것) */
const saveBodyExpr = (): string =>
  findAll(postForm, (n) => typeof n.params?.body === 'string' && n.params.body.includes('attachment_descriptions'))[0].params.body;

/**
 * 저장 body 식 문맥 — 업로드 신호 결과(`_local._eventResult.data[].allFiles`)와 게시판 설정
 *
 * @param allFiles 업로더가 돌려준 allFiles
 * @param useDescription 게시판 「파일 설명 사용」
 * @returns 식 문맥
 */
function saveContext(allFiles: unknown[], useDescription = true) {
  return {
    _local: { form: { title: '제목' }, tempKey: 'tk', _eventResult: { data: [{ allFiles }] } },
    _global: { currentUser: { uuid: 'u-1' } },
    route: { id: 9 },
    form_meta: { data: { board: { use_file_description: useDescription } } },
  };
}

describe('[case:post-form-attachment-descriptions] 사용자 글쓰기 저장 본문 — 첨부 설명', () => {
  /**
   * @scenario field=description
   * @effects attachment_descriptions_reach_save_body
   */
  it('설명 키가 있는 첨부는 ID → 설명(빈 값 null)으로 실린다', () => {
    const body = evaluate(saveBodyExpr(), saveContext([{ id: 3, description: '도면' }, { id: 4, description: null }]));

    expect(body.attachment_descriptions).toEqual({ 3: '도면', 4: null });
  });

  /**
   * @scenario field=description
   * @effects unknown_uploader_items_keep_saved_description
   */
  it('description 키가 없는 항목(이 키를 모르는 업로더)은 싣지 않는다 — null 로 실으면 저장된 설명이 지워진다', () => {
    const body = evaluate(saveBodyExpr(), saveContext([{ id: 3 }, { id: 4, description: '남김' }]));

    expect(body.attachment_descriptions).toEqual({ 4: '남김' });
  });

  /**
   * @scenario field=description
   * @effects attachment_descriptions_absent_when_disabled
   */
  it('게시판 「파일 설명 사용」이 꺼지면 키 자체가 없다', () => {
    const body = evaluate(saveBodyExpr(), saveContext([{ id: 3, description: 'x' }], false));

    expect(body).not.toHaveProperty('attachment_descriptions');
  });
});
