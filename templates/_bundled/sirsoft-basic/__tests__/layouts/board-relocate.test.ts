/**
 * @file board-relocate.test.ts
 * @description 사용자 화면의 게시물 이동·복사 — 관리 줄·선택 칸·창·옛 주소 넘김의 레이아웃 계약.
 *
 *  - 관리 줄과 선택 칸은 게시판 관리 권한자에게만 그려진다(숨김이 아니라 노드가 없다). 답변글에는 칸이 없다.
 *  - 실제로 보내는 글은 고른 글 가운데 지금 화면에 있는 원글뿐이다 — 쪽·게시판이 바뀌면 저절로 빠진다.
 *  - 옮겨진 글의 옛 주소는 이력을 바꿔 치우며 새 주소로 간다(뒤로 가기가 옛 주소에 갇히지 않게).
 */

import { createElement } from 'react';
import { describe, it, expect } from 'vitest';
import { render } from '@testing-library/react';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { Modal } from '../../src/components/composite/Modal';
import { asArray, actionsOf, callbacksOf, flattenNodes } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

const index = require('../../layouts/board/index.json');
const bar = require('../../layouts/partials/board/index/_manage_bar.json');
const modal = require('../../layouts/partials/board/index/_relocate_modal.json');
const show = require('../../layouts/board/show.json');
const showBasic = require('../../layouts/partials/board/types/basic/show.json');
const types: Record<string, any> = Object.fromEntries(
  ['basic', 'card', 'gallery'].map((t) => [t, require(`../../layouts/partials/board/types/${t}/index.json`)]),
);

const engine = new DataBindingEngine();
const evaluate = (expression: string, context: Record<string, unknown>): any =>
  engine.evaluateExpression(expression.replace(/^\{\{(raw:)?/, '').replace(/\}\}$/, ''), context as any);

/** 액션 트리를 평탄화한다. */
function flattenActions(node: unknown): any[] {
  const out: any[] = [];
  const visit = (value: any): void => {
    if (!value || typeof value !== 'object') return;
    if (Array.isArray(value)) return value.forEach(visit);
    if (typeof value.handler === 'string' || value.actionRef) out.push(value);
    Object.values(value).forEach(visit);
  };
  visit(node);
  return out;
}

const byTestId = (root: any, id: string): any => flattenNodes(root).find((n: any) => n?.props?.['data-testid'] === id);
const posts = (canManage: boolean, rows: any[] = []) => ({ data: { abilities: { can_manage: canManage }, data: rows } });

describe('사용자 화면 게시물 이동·복사', () => {
  // @scenario case=screen_without_permission
  // @effects user_relocate_controls_absent_without_manage
  it('관리 권한이 없으면 관리 줄과 선택 칸이 세 유형 모두 없다', () => {
    expect(evaluate(bar.if, { posts: posts(false) })).toBe(false);
    expect(evaluate(bar.if, { posts: posts(true) })).toBe(true);

    for (const [type, layout] of Object.entries(types)) {
      expect(JSON.stringify(layout), type).toContain('_manage_bar');
      const labels = flattenNodes(layout).filter((n: any) => asArray(n.children).some((c: any) => c?.props?.['data-testid'] === 'board-select-post'));
      expect(labels.length, type).toBe(type === 'basic' ? 2 : 1);
      for (const label of labels) {
        const shown = (canManage: boolean, isReply: boolean) => evaluate(label.if, { posts: posts(canManage), post: { id: 1, is_reply: isReply } });
        expect([shown(false, false), shown(true, true), shown(true, false)], type).toEqual([false, false, true]);
      }
    }
  });

  // @scenario case=screen_without_permission
  // @effects user_relocate_controls_absent_without_manage
  it('이동·복사 창은 관리 줄에서만 열리고, 닫힌 창은 노드를 만들지 않는다', () => {
    const opens = (root: any) => flattenActions(root).filter((a) => a.handler === 'openModal' && a.target === 'board_relocate_modal').length;
    expect(opens(bar)).toBe(2);
    for (const [type, layout] of Object.entries(types)) expect(opens(layout), type).toBe(0);
    expect(opens(index)).toBe(0);

    expect(modal.name).toBe('Modal');
    expect(modal.props.isOpen).toBeUndefined();
    const { baseElement } = render(createElement(Modal as any, { ...modal.props, isOpen: false, onClose: () => {} }, '창 내용'));
    expect(baseElement.querySelector('[role="dialog"]')).toBeNull();
    expect(baseElement.textContent).toBe('');
  });

  // @scenario case=screen_user_show_has_no_controls
  // @effects post_screen_has_no_relocate_controls
  it('글 보기에는 이동·복사 조작을 두지 않는다', () => {
    for (const layout of [show, showBasic]) {
      const actions = flattenActions(layout);
      expect(actions.length).toBeGreaterThan(0);
      expect(actions.filter((a) => /relocate/.test(`${a.target ?? ''}${a.actionRef ?? ''}`))).toEqual([]);
    }
  });

  // @scenario case=screen_page_selection
  // @effects user_relocate_selection_follows_page
  it('보내는 글은 고른 글 가운데 지금 화면에 있는 원글뿐이다', () => {
    const rows = [{ id: 5, is_reply: false }, { id: 6, is_reply: true }, { id: 7, is_reply: false }, { id: 5, is_reply: false }];
    const context = { posts: posts(true, rows), _global: { boardSelectedPostIds: [5, 6, 99] } };

    expect(evaluate(index.computed.selectableBoardPostIds, context)).toEqual([5, 7]);
    expect(evaluate(index.computed.selectedBoardPostIds, context)).toEqual([5]);
    expect(JSON.stringify(flattenActions(index.init_actions ?? index.initActions))).toContain('"boardSelectedPostIds":[]');

    for (const id of ['board-move-button', 'board-copy-button']) {
      const button = byTestId(bar, id);
      expect(evaluate(button.props.disabled, { _computed: { selectedBoardPostIds: [] } })).toBe(true);
      expect(evaluate(button.props.disabled, { _computed: { selectedBoardPostIds: [5] } })).toBe(false);
      const steps = asArray(actionsOf(button)[0].actions);
      expect(steps[0].params).toMatchObject({ relocateIds: '{{_computed.selectedBoardPostIds}}', relocateTargetIds: [], relocatePreflight: [], relocateCategories: [], relocateError: '' });
      expect(steps[1]).toMatchObject({ handler: 'openModal', target: 'board_relocate_modal' });
    }
  });

  // @scenario case=screen_checkboxes
  // @effects user_relocate_row_toggle, user_relocate_select_all
  it('행 칸은 고른 목록에 더하고 빼며, 전체 선택은 이 쪽의 원글 전부다', () => {
    const box = flattenNodes(types.basic).find((n: any) => n?.props?.['data-testid'] === 'board-select-post');
    const next = (ids: number[]) => evaluate(actionsOf(box)[0].params.boardSelectedPostIds, { _global: { boardSelectedPostIds: ids }, post: { id: 5 } });
    expect([next([]), next([5, 7])]).toEqual([[5], [7]]);

    const all = byTestId(bar, 'board-select-all');
    const pick = (checked: boolean) => evaluate(actionsOf(all)[0].params.boardSelectedPostIds, { _computed: { selectableBoardPostIds: [5, 7] }, $event: { target: { checked } } });
    expect([pick(true), pick(false)]).toEqual([[5, 7], []]);
  });

  // @scenario case=screen_submit
  // @effects user_relocate_request_body
  it('사용자 API 로 보내고, 실패하면 창 안에 알린 채 고른 값을 둔다', () => {
    const confirm = flattenNodes([modal.props?.footer ?? [], modal]).find((n: any) => n?.props?.['data-testid'] === 'board-relocate-confirm');
    const submit = flattenActions(confirm).find((a) => a.handler === 'apiCall');
    expect(submit.target).toBe('/api/modules/sirsoft-board/boards/{{route.slug}}/posts/relocate');
    expect(submit.params.body.ids).toBe('{{_global.relocateIds}}');
    expect(evaluate(submit.params.body.targets, { _global: { relocateTargetIds: [2], relocateCategories: [] } })).toEqual([{ board_id: 2, missing_category: null }]);
    expect(callbacksOf(submit, 'onError').map((a: any) => a.handler)).toEqual(['setState']);

    expect(index.named_actions.runRelocatePreflight.handler).toBe('switch');
    const box = flattenNodes(byTestId(modal, 'board-relocate-copy-targets')).find((n: any) => n.name === 'Checkbox');
    const full = { _global: { relocateTargetIds: [1, 2, 3, 4, 5] } };
    expect(evaluate(box.props.disabled, { ...full, board: { id: 6 } })).toBe(true);
    expect(evaluate(box.props.disabled, { ...full, board: { id: 5 } })).toBe(false);
  });

  // @scenario case=screen_user_old_address
  // @effects old_address_redirects_without_history_trap
  it('옮겨진 글의 옛 주소는 이력을 바꿔 치우며 새 주소로 간다', () => {
    const branches = show.data_sources.find((d: any) => d.id === 'post').errorHandling['404'].conditions;
    expect(evaluate(branches[0].if, { error: { errors: { redirect_to: '/board/new/1' } } })).toBe(true);
    expect(evaluate(branches[0].if, { error: { errors: null } })).toBe(false);
    expect(branches[0].then).toMatchObject({ handler: 'redirect', params: { url: '{{error.errors.redirect_to}}', replace: true } });
    expect(branches[1].then.handler).toBe('showErrorPage');
  });

  // @scenario case=screen_user_history
  // @effects user_shows_relocation_history
  it('기록이 없으면 기록 줄 자체를 그리지 않는다', () => {
    const history = byTestId(showBasic, 'board-relocation-history');
    expect(evaluate(history.if, { post: { data: { relocation_history: [] } } })).toBe(false);
    expect(evaluate(history.if, { post: { data: { relocation_history: [{ action: 'move' }] } } })).toBe(true);
  });
});
