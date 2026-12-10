/**
 * @file admin-board-member-search-term.test.tsx
 * @description 회원을 서버에서 찾는 태그 칸 셋(게시판 관리자·스텝, 일괄 지정)이 결과와 함께 「그 결과를 부른 검색어」를 칸에 넘기는지
 *
 * 칸(TagInput)은 선택지 배열만 보고는 새 결과가 왔는지 알 수 없다 — 요청이 시작될 때 화면이 다시 그려지면 내용이 같은
 * 새 배열이 와서, 응답 전에 이전 검색의 사람이 선택지에 다시 보였다(누르면 검색어와 무관한 사람이 골라진다).
 * 그래서 레이아웃이 응답을 담을 때 요청의 검색어를 함께 담아 `searchResultsFor` 로 넘기고, 고르면 결과와 함께 비운다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-board/tests/scenarios/board-member-search-term.yaml
 *
 * @vitest-environment jsdom
 */

import React from 'react';
import { describe, it, expect, afterEach } from 'vitest';
import { createLayoutTest, createMockComponentRegistryWithBasics } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import permissionsTab from '../../../layouts/admin/partials/admin_board_form/_tab_permissions.json';
import bulkMembers from '../../../layouts/admin/partials/admin_board_settings/_section_bulk_members.json';

type Json = Record<string, any>;

/** 객체 트리에서 id 로 노드를 찾는다 */
function findById(node: unknown, id: string): Json | null {
  if (Array.isArray(node)) {
    for (const v of node) {
      const hit = findById(v, id);
      if (hit) return hit;
    }
    return null;
  }
  if (node && typeof node === 'object') {
    if ((node as Json).id === id) return node as Json;
    for (const v of Object.values(node)) {
      const hit = findById(v, id);
      if (hit) return hit;
    }
  }
  return null;
}

/** 칸마다: 조각, 칸 id, 상태 대상, 검색어·결과를 담는 키 */
const FIELDS = [
  { name: '게시판 관리자', layout: permissionsTab, id: 'permissions_managers_taginput', scope: '_local', term: 'managerSearchTerm', results: 'managerSearchResults' },
  { name: '게시판 스텝', layout: permissionsTab, id: 'permissions_steps_taginput', scope: '_local', term: 'stepSearchTerm', results: 'stepSearchResults' },
  { name: '일괄 지정 회원', layout: bulkMembers, id: 'bulk_members_users_input', scope: '_global', term: 'boardBulkMembers.searchTerm', results: 'boardBulkMembers.searchResults' },
] as const;

/** 점 경로 키를 평면·중첩 어느 모양으로 구웠든 값을 읽는다 */
function paramAt(params: Json, key: string): unknown {
  if (key in params) return params[key];

  return key.split('.').reduce<any>((node, part) => (node && typeof node === 'object' ? node[part] : undefined), params);
}

let active: ReturnType<typeof createLayoutTest> | null = null;

afterEach(() => {
  active?.cleanup();
  active = null;
});

describe('회원 검색 태그 칸 — 결과의 검색어를 칸에 넘긴다', () => {
  // @scenario field=managers
  // @scenario field=steps
  // @scenario field=bulk_members
  // @effects member_search_results_carry_their_term
  it.each(FIELDS)('$name 칸: 응답(성공·실패)을 담을 때 요청의 검색어를 함께 담고 그 값을 칸에 넘긴다', ({ layout, id, scope, term }) => {
    const field = findById(layout, id)!;
    expect(field, id).toBeTruthy();
    expect(field.props.searchResultsFor).toBe(`{{${scope}${scope === '_global' ? '.' + term.replace('.', '?.') : '.' + term} ?? ''}}`);

    const search = (field.actions as Json[]).find((a) => a.event === 'onInputChange')!;
    expect(search.handler).toBe('apiCall');
    for (const branch of ['onSuccess', 'onError']) {
      const writes = ([] as Json[]).concat(search[branch] ?? []).filter((a) => a.handler === 'setState');
      expect(writes.length, `${branch} 의 setState`).toBeGreaterThan(0);
      // 요청 시점의 검색어 — 300ms 대기 액션의 `$event` 는 요청마다 따로 떠 둔 값이라 응답이 늦어도 그 요청의 검색어다
      expect(paramAt(writes[0].params, term), `${branch} 가 검색어를 담지 않는다`).toBe("{{String($event.target.value ?? '')}}");
    }
  });

  // @scenario field=managers
  // @scenario field=steps
  // @scenario field=bulk_members
  // @effects member_search_term_cleared_on_pick
  it.each(FIELDS)('$name 칸: 고르면 결과와 검색어를 함께 비운다', ({ layout, id, term, results }) => {
    const field = findById(layout, id)!;
    const change = (field.actions as Json[]).find((a) => a.type === 'change')!;
    expect(paramAt(change.params, results)).toEqual([]);
    expect(paramAt(change.params, term), '검색어가 남으면 비운 결과가 그 검색어의 「0건」으로 기억된다').toBe('');
  });

  // @scenario field=managers
  // @effects member_search_term_reaches_the_field_before_first_search
  it('검색하기 전에도 칸은 빈 문자열을 받는다(값이 없으면 칸이 받는 중을 가리지 못한다)', async () => {
    const seen: Json[] = [];
    const registry = createMockComponentRegistryWithBasics();
    registry.register('composite', 'TagInput', ((props: Json) => {
      seen.push(props);

      return <div data-tag-input={props.id ?? ''} />;
    }) as React.FC<any>);
    registry.register('basic', 'Icon', (() => null) as React.FC<any>);

    active = createLayoutTest(
      { version: '1.0.0', layout_name: 'test_board_member_search_term', components: [findById(permissionsTab, 'permissions_managers_taginput')] } as any,
      { componentRegistry: registry as any, locale: 'ko', initialState: { _local: { form: { board_manager_ids: [], board_managers: [] } } } } as any,
    );
    await active.render();

    expect(seen.length).toBeGreaterThan(0);
    expect(seen[seen.length - 1].searchResultsFor).toBe('');
  });
});
