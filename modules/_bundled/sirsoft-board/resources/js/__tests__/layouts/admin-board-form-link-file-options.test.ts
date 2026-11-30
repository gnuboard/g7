/**
 * @file admin-board-form-link-file-options.test.ts
 * @description 관리자 게시판 수정 › 게시글 탭의 새 칸 네 개 — 링크 사용·링크 개수·다운로드 횟수 표시·파일 설명 사용
 *
 * 잠그는 것:
 * - 「링크 사용」 토글은 늘 보이고, 「링크 개수」 칸·힌트·오류는 링크 사용이 켜졌을 때만 보인다
 * - 「링크 개수」 범위는 서버 한도(`_meta.limits.link_count_min/max`)를 읽고, 한도가 없으면 1~5 다
 * - 「다운로드 횟수 표시」·「파일 설명 사용」 토글은 파일 업로드가 켜졌을 때만 보인다
 * 조건식은 실제 앱과 같은 식 엔진으로 계산한다.
 *
 * @scenario-manifest tests/scenarios/admin-board-form-link-file-options.yaml
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import tabPost from '../../../layouts/admin/partials/admin_board_form/_tab_post.json';

type Node = Record<string, any>;
type Found = { node: Node; conditions: string[] };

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
 * 조건에 맞는 노드를 조상의 표시 조건(if)과 함께 모은다
 *
 * @param node 시작 노드
 * @param predicate 조건
 * @param conditions 조상까지 쌓인 표시 조건
 * @param out 누적 배열
 * @returns 맞는 노드와 그 노드에 걸린 표시 조건 목록
 */
function findWithConditions(node: any, predicate: (n: Node) => boolean, conditions: string[] = [], out: Found[] = []): Found[] {
  if (node == null || typeof node !== 'object') return out;
  if (Array.isArray(node)) {
    for (const child of node) findWithConditions(child, predicate, conditions, out);
    return out;
  }
  const own = typeof node.if === 'string' ? [...conditions, node.if] : conditions;
  if (predicate(node)) out.push({ node, conditions: own });
  for (const value of Object.values(node)) findWithConditions(value, predicate, own, out);
  return out;
}

/**
 * 이름으로 입력 컴포넌트 하나를 찾는다 (없거나 둘 이상이면 실패)
 *
 * @param name 폼 필드 이름
 * @returns 노드와 표시 조건
 */
function field(name: string): Found {
  const found = findWithConditions(tabPost, (n) => n.props?.name === name);
  expect(found.length, `${name} 칸은 하나여야 한다`).toBe(1);
  return found[0];
}

/**
 * 표시 조건을 모두 계산해 보이는지 돌려준다
 *
 * @param conditions 표시 조건 목록
 * @param form 폼 상태
 * @param errors 오류 상태
 * @returns 모든 조건이 참이면 true
 */
function visible(conditions: string[], form: Record<string, unknown>, errors: Record<string, unknown> = {}): boolean {
  return conditions.every((condition) => !!evaluate(condition, { _local: { form, errors } }));
}

describe('관리자 게시판 수정 › 게시글 탭 — 링크·첨부 표시 설정 칸', () => {
  /**
   * 링크 사용 토글은 조건 없이 보인다.
   *
   * @scenario case=use_link_toggle_always_visible
   *
   * @effects use_link_toggle_rendered
   */
  it('「링크 사용」 토글은 늘 보인다', () => {
    const { node, conditions } = field('use_link');
    expect(node.name).toBe('Toggle');
    expect(conditions).toEqual([]);
  });

  /**
   * 링크 개수 칸은 링크 사용이 켜졌을 때만 보인다.
   *
   * @scenario case=link_count_follows_use_link
   *
   * @effects link_count_hidden_when_link_off
   */
  it('「링크 개수」 칸은 링크 사용이 켜졌을 때만 보인다', () => {
    const { node, conditions } = field('link_count');
    expect(node.name).toBe('Input');
    expect(node.props.type).toBe('number');
    expect(conditions.length).toBeGreaterThan(0);
    expect(visible(conditions, { use_link: true })).toBe(true);
    expect(visible(conditions, { use_link: false })).toBe(false);
  });

  /**
   * 링크 개수 범위는 서버 한도를 읽고, 없으면 1~5 다.
   *
   * @scenario case=link_count_range_from_limits
   *
   * @effects link_count_range_matches_server_limits
   */
  it('「링크 개수」 범위는 서버 한도를 읽고 없으면 1~5 다', () => {
    const { node } = field('link_count');
    const withLimits = { _local: { form: { _meta: { limits: { link_count_min: 2, link_count_max: 4 } } } } };
    expect(evaluate(node.props.min, withLimits)).toBe(2);
    expect(evaluate(node.props.max, withLimits)).toBe(4);
    expect(evaluate(node.props.min, { _local: { form: {} } })).toBe(1);
    expect(evaluate(node.props.max, { _local: { form: {} } })).toBe(5);
  });

  /**
   * 링크 개수 오류 문구는 링크 사용이 켜지고 오류가 있을 때만 보인다.
   *
   * @scenario case=link_count_error_shown_with_error
   *
   * @effects link_count_error_rendered
   */
  it('「링크 개수」 오류 문구는 오류가 있을 때만 보인다', () => {
    const found = findWithConditions(tabPost, (n) => typeof n.text === 'string' && n.text.includes('_local.errors?.link_count'));
    expect(found.length).toBe(1);
    const { node, conditions } = found[0];
    expect(visible(conditions, { use_link: true }, { link_count: ['1~5 사이여야 합니다.'] })).toBe(true);
    expect(visible(conditions, { use_link: true }, {})).toBe(false);
    expect(evaluate(node.text, { _local: { errors: { link_count: ['1~5 사이여야 합니다.'] } } })).toBe('1~5 사이여야 합니다.');
  });

  /**
   * 다운로드 횟수 표시·파일 설명 사용 토글은 파일 업로드가 켜졌을 때만 보인다.
   *
   * @scenario case=file_option_toggles_follow_file_upload
   *
   * @effects file_option_toggles_hidden_when_upload_off
   */
  it.each(['show_download_count', 'use_file_description'])('「%s」 토글은 파일 업로드가 켜졌을 때만 보인다', (name) => {
    const { node, conditions } = field(name);
    expect(node.name).toBe('Toggle');
    expect(conditions.length).toBeGreaterThan(0);
    expect(visible(conditions, { use_file_upload: true })).toBe(true);
    expect(visible(conditions, { use_file_upload: false })).toBe(false);
  });
});
