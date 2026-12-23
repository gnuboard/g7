/**
 * @file board-post-links-attachments-show.test.ts
 * @description 사용자 글 보기의 링크 조각·첨부 조각이 표시 조건과 클릭 집계 액션을 지키는지
 *
 * 링크 조각(`layouts/partials/board/show/_post_links.g7.html`)은 게시판 「링크 사용」이 켜졌고 링크가 있으며 본문이 열렸을 때만 그린다
 * (블라인드·잠긴 비밀글은 서버가 links 를 비우지만 화면도 첨부 조각과 같은 잠금 조건을 한 번 더 건다).
 * 링크는 실제 주소의 새 탭 링크이고, 같은 클릭이 집계 API 를 부르되 이동을 막지 않는다(preventDefault: false).
 * 응답의 click_count 를 `_local.linkClicks` 에 넣어 새로고침 없이 수를 바꾼다.
 * 첨부 조각(`layouts/partials/board/show/_post_attachments.g7.html`)은 「다운로드 횟수 표시」가 켜졌을 때만 횟수를, 「파일 설명 사용」이 켜졌고
 * 설명이 있을 때만 설명 줄을 그린다.
 * 식은 실제 앱과 같은 식 엔진으로 계산한다.
 *
 * @scenario-manifest tests/scenarios/board-post-links-attachments-show.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf, callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import linksPartial from '../../layouts/partials/board/show/_post_links.json';
import attachmentsPartial from '../../layouts/partials/board/show/_post_attachments.json';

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
  return engine.evaluateExpression(expression.slice(2, -2).replace(/^raw:/, ''), context);
}

/**
 * 문구(`$t:키|이름={{식}}`)에서 첫 `{{식}}` 을 꺼낸다
 *
 * @param text 문구
 * @returns `{{ }}` 로 감싼 식
 */
function bindingIn(text: string): string {
  const match = text.match(/\{\{[\s\S]*\}\}/);
  expect(match, `식이 없는 문구: ${text}`).not.toBeNull();
  return match![0];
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

const byTestId = (root: Node, testId: string): Node[] => findAll(root, (n) => n.props?.['data-testid'] === testId);

/** 링크 조각이 보이는 글 응답 */
function shownPost(overrides: Record<string, unknown> = {}, boardOverrides: Record<string, unknown> = {}) {
  return {
    data: {
      status: 'published',
      content: '본문',
      board: { use_link: true, ...boardOverrides },
      links: [
        { id: 7, url: 'https://example.org/a', title: '첫 링크', display_text: '첫 링크', click_count: 2 },
        { id: 8, url: 'https://example.org/b', title: null, display_text: 'https://example.org/b', click_count: 0 },
      ],
      ...overrides,
    },
  };
}

const rowNode = (): Node => findAll(linksPartial, (n) => n.iteration?.item_var === 'link')[0];
const anchorNode = (): Node => byTestId(linksPartial as Node, 'post-link-anchor')[0];
const clickAction = (): Node => actionsOf(anchorNode()).find((a) => a.type === 'click')!;

describe('[case:links-partial-visibility] 글 보기 링크 조각 표시 조건', () => {
  // 엔진의 if 는 참거짓으로 판정한다 — `a && b` 식은 a 가 없으면 undefined 를 돌려주므로 불리언으로 접어 비교한다
  const visible = (post: unknown) => Boolean(evaluate((linksPartial as Node).if, { post }));

  /**
   * @scenario section=links
   * @effects links_section_shown_when_enabled_with_links
   */
  it('링크 사용이 켜지고 링크가 있고 본문이 열린 글이면 조각을 그린다', () => {
    expect(visible(shownPost())).toBe(true);
  });

  /**
   * @scenario section=links
   * @effects links_section_hidden_when_use_link_off
   */
  it('게시판 링크 사용이 꺼졌으면(저장 링크가 있어도) 그리지 않는다', () => {
    expect(visible(shownPost({}, { use_link: false }))).toBe(false);
    expect(visible(shownPost({ board: {} }))).toBe(false);
  });

  /**
   * @scenario section=links
   * @effects links_section_hidden_without_links
   */
  it('링크가 빈 배열이거나 없으면 그리지 않는다', () => {
    expect(visible(shownPost({ links: [] }))).toBe(false);
    expect(visible(shownPost({ links: undefined }))).toBe(false);
  });

  /**
   * @scenario section=links
   * @effects links_section_hidden_when_locked
   */
  it('블라인드 글·본문이 가려진(content null) 글이면 링크가 실려 와도 그리지 않는다', () => {
    expect(visible(shownPost({ status: 'blinded' }))).toBe(false);
    expect(visible(shownPost({ content: null }))).toBe(false);
  });
});

describe('[case:links-row-and-click] 링크 행 반복과 클릭 집계 액션', () => {
  /**
   * @scenario section=links
   * @effects link_rows_iterate_post_links
   */
  it('행 반복 source 는 {{…}} 식이고 글의 링크 배열(없으면 빈 배열)로 계산된다', () => {
    const source: string = rowNode().iteration.source;
    expect(source.startsWith('{{') && source.endsWith('}}')).toBe(true);

    const post = shownPost();
    expect(evaluate(source, { post })).toEqual(post.data.links);
    expect(evaluate(source, { post: { data: {} } })).toEqual([]);
  });

  /**
   * @scenario section=links
   * @effects link_anchor_opens_real_url_in_new_tab
   */
  it('링크는 실제 주소의 새 탭 링크다 — 주소·표시 문구가 링크 항목에서 온다', () => {
    const anchor = anchorNode();
    const link = shownPost().data.links[1];

    expect(anchor.name).toBe('A');
    expect(anchor.props.target).toBe('_blank');
    expect(anchor.props.rel).toContain('noopener');
    expect(evaluate(anchor.props.href, { link })).toBe('https://example.org/b');
    expect(evaluate(anchor.text, { link })).toBe('https://example.org/b');
  });

  /**
   * @scenario section=links
   * @effects link_click_posts_counter_without_blocking_navigation
   */
  it('클릭은 apiCall POST …/links/{{link.id}}/click 이고 preventDefault: false 로 새 탭 이동을 막지 않는다', () => {
    const action = clickAction();

    expect(action.handler).toBe('apiCall');
    expect(action.params?.method).toBe('POST');
    expect(action.target).toContain('/links/{{link.id}}/click');
    expect(action.target.startsWith('/api/modules/sirsoft-board/boards/{{route.slug}}/posts/{{route.id}}/')).toBe(true);
    expect(action.preventDefault).toBe(false);
  });

  /**
   * @scenario section=links
   * @effects link_click_success_updates_local_click_count
   */
  it('성공하면 응답의 click_count 를 _local.linkClicks[링크ID] 에 넣고 다른 링크의 값은 둔다', () => {
    const success = callbacksOf(clickAction(), 'onSuccess').find((cb) => cb.handler === 'setState')!;
    expect(success.params.target).toBe('local');

    const expr: string = success.params.linkClicks;
    const link = { id: 7, click_count: 2 };

    expect(evaluate(expr, { _local: { linkClicks: { 8: 4 } }, link, result: { data: { click_count: 3 } } }))
      .toEqual({ 7: 3, 8: 4 });
    // 첫 클릭(_local.linkClicks 없음)·응답에 수가 없으면 받은 값(link.click_count)
    expect(evaluate(expr, { _local: {}, link, result: { data: {} } })).toEqual({ 7: 2 });
  });

  /**
   * @scenario section=links
   * @effects link_click_success_updates_local_click_count
   */
  it('클릭 수 문구는 _local.linkClicks 값을 먼저, 없으면 링크의 click_count 를 쓴다', () => {
    const counter = byTestId(linksPartial as Node, 'post-link-click-count')[0];
    expect(counter.text.startsWith('$t:board.links.click_count|count=')).toBe(true);

    const expr = bindingIn(counter.text);
    const link = { id: 7, click_count: 2 };

    expect(evaluate(expr, { _local: { linkClicks: { 7: 5 } }, link })).toBe(5);
    expect(evaluate(expr, { _local: {}, link })).toBe(2);
    expect(evaluate(expr, { _local: {}, link: { id: 9 } })).toBe(0);
  });
});

describe('[case:attachment-count-and-description] 첨부 다운로드 수·설명 표시 조건', () => {
  const countNodes = byTestId(attachmentsPartial as Node, 'attachment-download-count');
  const descriptionNodes = byTestId(attachmentsPartial as Node, 'attachment-description');
  const post = (board: Record<string, unknown>) => ({ data: { board } });

  /**
   * @scenario section=attachments
   * @effects attachment_download_count_follows_board_flag
   */
  it('다운로드 횟수는 「다운로드 횟수 표시」가 켜졌을 때만 그리고, 수가 없으면 0 이다 (이미지·파일 두 목록 모두)', () => {
    expect(countNodes.length).toBe(2);

    for (const node of countNodes) {
      expect(evaluate(node.if, { post: post({ show_download_count: true }) })).toBe(true);
      expect(evaluate(node.if, { post: post({ show_download_count: false }) })).toBe(false);
      expect(evaluate(node.if, { post: post({}) })).toBe(false);

      expect(node.text).toContain('$t:board.attachments.download_count|count=');
      const expr = bindingIn(node.text);
      expect(evaluate(expr, { attachment: { download_count: 12 } })).toBe(12);
      expect(evaluate(expr, { attachment: {} })).toBe(0);
    }
  });

  /**
   * @scenario section=attachments
   * @effects attachment_description_follows_board_flag_and_value
   */
  it('설명 줄은 「파일 설명 사용」이 켜졌고 설명이 있을 때만 그린다 — description null·빈 값·꺼짐이면 없음', () => {
    expect(descriptionNodes.length).toBe(2);

    for (const node of descriptionNodes) {
      const on = post({ use_file_description: true });
      expect(evaluate(node.if, { post: on, attachment: { description: '계약서 원본' } })).toBe(true);
      expect(evaluate(node.if, { post: on, attachment: { description: null } })).toBe(false);
      expect(evaluate(node.if, { post: on, attachment: { description: '' } })).toBe(false);
      expect(evaluate(node.if, { post: post({ use_file_description: false }), attachment: { description: '계약서 원본' } })).toBe(false);

      expect(evaluate(node.text, { attachment: { description: '계약서 원본' } })).toBe('계약서 원본');
    }
  });
});
