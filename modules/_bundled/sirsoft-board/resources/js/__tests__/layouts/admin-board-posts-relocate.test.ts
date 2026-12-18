/**
 * @file admin-board-posts-relocate.test.ts
 * @description 관리자 게시물 이동·복사 — 버튼·창·요청의 레이아웃 계약.
 *
 *  - 두 버튼은 기존 일괄 버튼과 같은 조건으로 잠기고, 창을 열기 전에 앞서 고른 값을 모두 비운다.
 *  - 대상을 바꿀 때마다 사전 점검을 다시 받고, 결과가 지금 고른 대상과 맞을 때만 실행 버튼이 열린다.
 *  - 실패하면 창과 선택을 그대로 둔다. 다른 게시판 목록으로 넘어오면 앞 게시판의 선택을 비운다.
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { asArray, actionsOf, callbacksOf, flattenNodes } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

const layout = require('../../../layouts/admin/admin_board_posts_index.json');
const modal = require('../../../layouts/admin/partials/admin_board_posts_index/_relocate_modal.json');
const detail = require('../../../layouts/admin/admin_board_post_detail.json');
const card = require('../../../layouts/admin/partials/admin_board_post_detail/_post_card_content.json');
const postTab = require('../../../layouts/admin/partials/admin_board_form/_tab_post.json');
const bulkApply = require('../../../layouts/admin/partials/admin_board_settings/_bulk_apply_modal.json');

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
const confirm = flattenNodes([modal.props?.footer ?? [], modal]).find((n: any) => n?.props?.['data-testid'] === 'admin-relocate-confirm');
const submit = flattenActions(confirm).find((a) => a.handler === 'apiCall');

describe('관리자 게시물 이동·복사', () => {
    // @scenario case=screen_buttons
    // @effects admin_relocate_buttons_gate, admin_relocate_opens_clean
    it('두 버튼은 관리 권한과 선택이 있어야 풀리고, 열기 전에 앞선 값을 비운다', () => {
        for (const action of ['move', 'copy']) {
            const button = byTestId(layout, `admin-post-bulk-${action}`);
            const locked = (canManage: boolean, ids: number[]) =>
                evaluate(button.props.disabled, { posts: { data: { abilities: { can_manage: canManage } } }, _global: { selectedIds_board_posts: ids } });
            expect([locked(true, []), locked(false, [1]), locked(true, [1])]).toEqual([true, true, false]);

            const steps = asArray(actionsOf(button)[0].actions);
            expect(steps[0].params).toMatchObject({
                target: 'global', relocateAction: action, relocateBoards: null, relocateTargetIds: [], relocatePreflight: [], relocateCategories: [], relocateSubmitting: false,
            });
            expect(steps[1]).toMatchObject({ handler: 'openModal', target: 'relocate_posts_modal' });
            expect(steps[2].actionRef).toBe('loadRelocateBoards');
        }
        expect(asArray(layout.modals).some((m: any) => JSON.stringify(m).includes('_relocate_modal'))).toBe(true);
    });

    // @scenario case=screen_target_change
    // @effects admin_relocate_preflights_on_target_change
    it('대상을 바꾸면 사전 점검을 다시 부른다 — 앞 단계가 바꾼 값으로 가르므로 switch 를 쓴다', () => {
        const preflight = layout.named_actions.runRelocatePreflight;
        expect(preflight.handler).toBe('switch');
        const call = flattenActions(preflight).find((a) => a.handler === 'apiCall');
        expect(call.target).toBe('/api/modules/sirsoft-board/admin/board/{{route.slug}}/posts/relocate-preflight');
        expect(call.params.body).toEqual({
            action: '{{_global.relocateAction}}', ids: '{{_global.selectedIds_board_posts}}', target_board_ids: '{{_global.relocateTargetIds}}',
        });
        for (const name of ['Select', 'TagInput']) {
            const field = flattenNodes(modal).find((n: any) => n.name === name);
            const steps = asArray(actionsOf(field)[0].actions);
            expect(steps[0].handler).toBe('setState');
            expect(steps[1].actionRef).toBe('runRelocatePreflight');
        }
        expect(flattenNodes(modal).find((n: any) => n.name === 'TagInput').props.maxItems).toBe(5);
    });

    // @scenario case=screen_confirm
    // @effects admin_relocate_confirm_requires_matching_preflight
    it('실행 버튼은 고른 대상의 점검 결과가 있고 처리할 글이 있을 때만 열린다', () => {
        const locked = (state: Record<string, unknown>) => evaluate(confirm.props.disabled, { _global: state });
        const result = (id: number, count = 1) => ({ board: { id }, processable_count: count });

        expect(locked({ relocateTargetIds: [] })).toBe(true);
        expect(locked({ relocateTargetIds: [2], relocatePreflight: [] })).toBe(true);
        expect(locked({ relocateTargetIds: [3], relocatePreflight: [result(2)] })).toBe(true);
        expect(locked({ relocateTargetIds: [2], relocatePreflight: [result(2, 0)] })).toBe(true);
        expect(locked({ relocateTargetIds: [2], relocatePreflight: [result(2)], relocateChecking: true })).toBe(true);
        expect(locked({ relocateTargetIds: [2], relocatePreflight: [result(2)], relocateSubmitting: true })).toBe(true);
        expect(locked({ relocateTargetIds: [2, 3], relocatePreflight: [result(2, 0), result(3)] })).toBe(false);
        expect(confirm.props.lockRepeatClick).toBe(true);
    });

    // @scenario case=screen_category_choice
    // @effects admin_relocate_sends_category_per_board
    it('대상마다 없는 분류의 처리를 따로 실어 보낸다', () => {
        expect(submit.target).toBe('/api/modules/sirsoft-board/admin/board/{{route.slug}}/posts/relocate');
        expect(submit.params.method).toBe('POST');
        const targets = evaluate(submit.params.body.targets, {
            _global: { relocateTargetIds: [2, 3, 4], relocateCategories: [{ board_id: 3, name: '잡담' }, { board_id: 4, name: '' }] },
        });
        expect(targets).toEqual([
            { board_id: 2, missing_category: null }, { board_id: 3, missing_category: '잡담' }, { board_id: 4, missing_category: null },
        ]);
        const category = flattenNodes(byTestId(modal, 'admin-relocate-category')).find((n: any) => n.name === 'Select');
        const next = evaluate(actionsOf(category)[0].params.relocateCategories, {
            _global: { relocateCategories: [{ board_id: 2, name: '옛값' }, { board_id: 3, name: '유지' }] }, target: { board: { id: 2 } }, $event: { target: { value: '새값' } },
        });
        expect(next).toEqual([{ board_id: 3, name: '유지' }, { board_id: 2, name: '새값' }]);
        expect(byTestId(modal, 'admin-relocate-category').if).toContain('missing_categories');
    });

    // @scenario case=screen_result
    // @effects admin_relocate_success_shows_skipped, admin_relocate_failure_keeps_dialog
    it('성공하면 선택을 비우고 건너뛴 글을 편다. 실패하면 창과 선택을 그대로 둔다', () => {
        const success = callbacksOf(submit, 'onSuccess');
        const state = success.find((a: any) => a.handler === 'setState').params;
        expect(state.selectedIds_board_posts).toEqual([]);
        const response = { data: { targets: [
            { board: { name: '공지' }, skipped: [{ id: 1, title: '비밀', reason_label: '사유' }] }, { board: { name: '갤러리' }, skipped: [] },
        ] } };
        expect(evaluate(state.bulkPostSkipped, { response })).toEqual([{ id: 1, title: '[공지] 비밀', reason_label: '사유' }]);
        expect(evaluate(state.bulkPostSkipped, { response: { data: { targets: [response.data.targets[0]] } } })[0].title).toBe('비밀');
        expect(success.map((a: any) => a.handler)).toEqual(['setState', 'refetchDataSource', 'toast', 'closeModal', 'openModal']);
        expect(evaluate(success[4].if, { response })).toBe(true);

        const fail = callbacksOf(submit, 'onError');
        expect(fail.map((a: any) => a.handler)).toEqual(['setState', 'openModal']);
        expect(Object.keys(fail[0].params)).toEqual(['target', 'relocateSubmitting', 'errorMessage']);
    });

    // @scenario case=screen_board_change
    // @effects admin_relocate_selection_resets_on_board_change
    it('목록 화면에 들어올 때마다 앞 게시판에서 고른 글을 비운다', () => {
        const init = flattenActions(layout.init_actions ?? layout.initActions);
        expect(init.some((a) => a.handler === 'setState' && JSON.stringify(a.params.selectedIds_board_posts) === '[]')).toBe(true);
    });

    // @scenario case=screen_admin_old_address
    // @effects admin_old_address_redirects
    it('관리자 글 보기는 새 주소가 오면 이력을 바꿔 치우며 넘어가고, 없으면 오류 화면을 낸다', () => {
        const handler = detail.data_sources.find((d: any) => d.id === 'post').errorHandling['404'];
        const branches = handler.conditions ?? flattenActions(handler).find((a) => a.conditions).conditions;
        expect(branches[0].then).toMatchObject({ handler: 'redirect', params: { url: '{{error.errors.redirect_to}}', replace: true } });
        expect(branches[1].then.handler).toBe('showErrorPage');
    });

    // @scenario case=screen_admin_show_has_no_controls
    // @effects post_screen_has_no_relocate_controls
    it('관리자 글 보기에는 이동·복사 조작을 두지 않는다', () => {
        for (const screen of [detail, card]) {
            const actions = flattenActions(screen);
            expect(actions.length).toBeGreaterThan(0);
            expect(actions.filter((a) => /relocate/.test(`${a.target ?? ''}${a.actionRef ?? ''}`))).toEqual([]);
        }
    });

    // @scenario case=screen_admin_history
    // @effects admin_shows_relocation_history, board_form_has_history_toggle
    it('글 보기에 기록 줄이 있고, 게시판 폼·일괄 적용에 표시 설정이 있다', () => {
        expect(byTestId(card, 'admin-post-relocation-history').if).toContain('relocation_history');
        expect(flattenNodes(postTab).some((n: any) => n.name === 'Toggle' && n.props?.name === 'show_relocation_history')).toBe(true);
        expect(JSON.stringify(bulkApply)).toContain("show_relocation_history:'post'");
        for (const locale of ['ko', 'en']) {
            const settings = require(`../../../lang/partial/${locale}/admin/settings.json`);
            expect(settings.bulk_apply.field_labels.show_relocation_history).toBeTruthy();
        }
    });
});
