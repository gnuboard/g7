// e2e:allow 저장 요청을 메모리로 받는 브라우저 실측(응답 지연 0·0.8·1.5·2.5초, 숫자 칸 7개를 이어 저장)으로 확인했다(2026-12-25)
/**
 * 이커머스 환경설정 — 저장한 뒤 이어서 고친 칸이 사라지지 않는가
 *
 * 회귀 배경(7.2.3 브라우저 실측 X3-D2): 저장 뒤 설정을 다시 받으면 도착한 값(initLocal)이 폼을 통째로 덮었다.
 * 응답이 0.8초만 걸려도 그 사이 고친 칸이 저장 요청에 실리지 않았고, 1.5초에서는 다음 저장이 앞서 저장한 값을
 * 옛값으로 되돌렸다. 저장 응답이 이미 전체 설정을 돌려주므로 그 값으로 폼과 데이터소스를 바로 맞춘다.
 */
import { describe, expect, it } from 'vitest';

import layout from '../../../layouts/admin/admin_ecommerce_settings.json';
import bankModal from '../../../layouts/admin/partials/admin_ecommerce_settings/_bank_management_modal.json';

/** 노드 안의 모든 액션을 모은다. */
function collect(node: any, pred: (n: any) => boolean, out: any[] = []): any[] {
    if (!node || typeof node !== 'object') return out;
    if (pred(node)) out.push(node);
    Object.values(node).forEach((value) => collect(value, pred, out));
    return out;
}

/** `{{ … }}` 식을 주어진 문맥으로 평가한다. */
function evaluate(expression: string, context: Record<string, any>): any {
    const body = expression.trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
    // eslint-disable-next-line no-new-func
    return new Function(...Object.keys(context), `return (${body});`)(...Object.values(context));
}

describe('이커머스 환경설정 저장 — 이어서 고친 칸', () => {
    const call = collect(layout, (n) => n.handler === 'apiCall' && n.target === '/api/modules/sirsoft-ecommerce/admin/settings' && n.params?.method === 'PUT');
    const success = [call[0]?.onSuccess].flat();
    const context = {
        _local: {},
        settings: { success: true, data: { abilities: { can_update: true }, _meta: { limits: {} }, order_settings: { cart_expiry_days: 30 } } },
        response: { data: { order_settings: { cart_expiry_days: 31 } } },
    };
    const expected = { abilities: { can_update: true }, _meta: { limits: {} }, order_settings: { cart_expiry_days: 31 } };

    // @scenario save_follow_up=edit_next_field
    // @effects ecommerce_settings_save_does_not_refetch_form
    it('저장 뒤 폼을 채우는 설정을 다시 받지 않는다', () => {
        expect(call).toHaveLength(1);
        const source = (layout as any).data_sources.find((s: any) => s.id === 'settings');
        expect(source.initLocal).toBe('form');
        expect(success.filter((a) => a.handler === 'refetchDataSource' && a.params.dataSourceId === 'settings')).toEqual([]);
    });

    // @scenario save_follow_up=stay
    // @effects ecommerce_settings_form_follows_save_response
    it('저장 응답으로 폼을 통째로 맞추고 권한·한도는 지킨다', () => {
        const fill = success.filter((a) => a.handler === 'setState' && typeof a.params.form === 'string');
        expect(fill).toHaveLength(1);
        expect(fill[0].params).toMatchObject({ target: 'local', merge: 'shallow' });
        expect(evaluate(fill[0].params.form, context)).toEqual(expected);
    });

    // 응답 처리는 요청을 보낼 때의 폼으로 다시 쓰인다 — 도는 동안의 입력을 막지 않으면 고친 칸이 조용히 옛값으로 돌아간다
    // @scenario save_follow_up=edit_while_saving
    // @effects settings_inputs_locked_while_saving
    it('저장 요청이 도는 동안 탭 본문을 잠그고, 끝나면 푼다', () => {
        const [content] = collect(layout, (n) => n.id === 'ecommerce_settings_tab_content');
        expect(evaluate(content.props.inert, { _local: { isSaving: true } })).toBe(true);
        expect(evaluate(content.props.inert, { _local: { isSaving: false } })).toBe(false);
        expect(evaluate(content.props.inert, { _local: {} })).toBe(false);
        const fail = [call[0].onError].flat();
        expect(fail.some((a) => a.handler === 'setState' && a.params.isSaving === false)).toBe(true);
    });

    // @scenario save_follow_up=stay
    // @effects ecommerce_settings_source_follows_save_response
    it('같은 값을 설정 데이터소스에도 넣어 저장값과 견주는 안내가 새 값을 본다', () => {
        const update = success.filter((a) => a.handler === 'updateDataSource');
        expect(update).toHaveLength(1);
        expect(update[0].params.dataSourceId).toBe('settings');
        expect(evaluate(update[0].params.data, context)).toEqual({ success: true, data: expected });
    });

    // 주문설정 칸을 고치고 저장하지 않은 채 은행 관리 창에서 확인을 누르면, 다시 받은 설정이 고친 칸을 지웠다
    // @scenario save_follow_up=bank_modal_with_unsaved_edits
    // @effects bank_modal_save_keeps_unsaved_settings
    it('은행 관리 창의 저장은 은행 목록만 폼에 옮기고 설정을 다시 받지 않는다', () => {
        const put = collect(bankModal, (n) => n.handler === 'apiCall' && String(n.target).endsWith('/admin/settings/banks'));
        expect(put).toHaveLength(1);
        const done = [put[0].onSuccess].flat();
        expect(done.filter((a) => a.handler === 'refetchDataSource')).toEqual([]);
        expect(done[0].params['form.order_settings.banks']).toContain('response.data?.order_settings?.banks');
    });
});
