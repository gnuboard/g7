// e2e:allow 대기 중인 쓰기가 서로 취소되는지는 실제 ActionDispatcher 로 단언한다. 화면 왕복은 브라우저 실측으로 확인했다.
/**
 * debounce 로 묶어 쓰는 입력 칸이 서로의 쓰기를 취소하지 않는지 — 실물 디스패처 시험
 *
 * @description
 * 엔진은 대기 타이머를 `{name || id || 'unknown'}-{handler}-{event}` 로 구분한다. name·id 가 없던 때에는 상품 관리에서
 * 앞 칸을 치고 바로 다음 칸을 치면 앞 칸의 쓰기가 취소됐다. 레이아웃의 실제 칸을 그대로
 * 묶어, 대기 시간 안에 이어 쳐도 칸마다 한 번씩 실행되는지 본다.
 * 같은 상태 묶음을 `setState` 로 나눠 쓰는 칸은 열쇠가 달라도 나중 쓰기가 예전 묶음으로 덮으므로 debounce 자체가 없어야 한다.
 */
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ActionDispatcher } from '@core/template-engine/ActionDispatcher';

import productFilter from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_filter_section.json';
import productGrid from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_product_datagrid.json';
import productOptions from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_product_options.json';
import shippingCharge from '../../../layouts/admin/partials/admin_ecommerce_shipping_policy_form/_partial_charge_settings.json';
import shippingExtraFee from '../../../layouts/admin/partials/admin_ecommerce_shipping_policy_form/_partial_extra_fee.json';
import extraFeeTemplate from '../../../layouts/admin/partials/admin_ecommerce_shipping_policy_form/_modal_extra_fee_template.json';

/** 입력 값을 debounce 로 쓰는 칸(노드)을 모은다 */
function debouncedInputs(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => debouncedInputs(n, out));
  else if (node && typeof node === 'object') {
    const writes = (node.actions ?? []).filter?.(
      (a: any) => a.debounce && a.handler !== 'apiCall' && JSON.stringify(a).includes('$event.target.value')
    );
    if (node.name && writes?.length) out.push({ node, action: writes[0] });
    Object.entries(node).forEach(([k, v]) => k !== 'actions' && debouncedInputs(v, out));
  }
  return out;
}

const LAYOUTS: Array<[string, any, number]> = [
  ['상품 관리 검색 필터', productFilter, 1],
  ['상품 목록 표 안 수정', productGrid, 16],
  ['상품 옵션 표', productOptions, 22],
  ['배송정책 요금', shippingCharge, 11],
  ['배송정책 지역별 추가 요금', shippingExtraFee, 6],
  ['추가 요금 템플릿 창', extraFeeTemplate, 1],
];

/** 입력 값으로 `묶음.칸` 을 고치는 setState 를 모은다 */
function groupedWrites(node: any, group: string, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => groupedWrites(n, group, out));
  else if (node && typeof node === 'object') {
    const keys = Object.keys(node.params ?? {}).filter((k) => k.startsWith(`${group}.`));
    if (node.handler === 'setState' && keys.length && JSON.stringify(node.params).includes('$event.target.value')) {
      out.push({ keys, debounce: node.debounce });
    }
    Object.values(node).forEach((v) => groupedWrites(v, group, out));
  }
  return out;
}

describe('debounce 로 묶어 쓰는 입력 칸', () => {
  let dispatcher: ActionDispatcher;

  beforeEach(() => {
    vi.useFakeTimers();
    dispatcher = new ActionDispatcher({ navigate: vi.fn() } as any);
  });

  afterEach(() => {
    dispatcher.clearDebounceTimers();
    vi.useRealTimers();
  });

  // @scenario check=debounced_input_own_key
  // @effects debounced_inputs_do_not_cancel_each_other
  it.each(LAYOUTS)('%s — 이어 쳐도 칸마다 한 번씩 쓴다', (_label, layout, count) => {
    const inputs = debouncedInputs(layout);
    expect(inputs).toHaveLength(count);

    const written: string[] = [];
    dispatcher.registerHandler('test.write', ((action: any) => {
      written.push(action.params.cell);
    }) as any);

    inputs.forEach(({ node, action }, i) => {
      const bound = dispatcher.bindActionsToProps(
        {
          name: node.props?.name,
          id: node.props?.id,
          actions: [{ type: 'change', handler: 'test.write', debounce: action.debounce, params: { cell: `cell-${i}` } }],
        },
        {}
      );
      bound.onChange({ target: { value: '1' }, preventDefault: () => {}, stopPropagation: () => {}, type: 'change' });
    });
    vi.advanceTimersByTime(1000);

    expect(written.sort()).toEqual(inputs.map((_, i) => `cell-${i}`).sort());
  });

  // @scenario check=debounced_input_own_key
  // @effects debounced_inputs_do_not_cancel_each_other
  it('같은 상태 묶음을 나눠 쓰는 칸은 바로 쓴다 — 금액·재고 범위, 추가 요금 템플릿', () => {
    const range = groupedWrites(productFilter, 'filter').filter((w) => /filter\.(min|max)(Price|Stock)/.test(w.keys.join()));
    expect(range.map((w) => w.debounce)).toEqual([undefined, undefined, undefined, undefined]);

    const template = groupedWrites(extraFeeTemplate, 'templateForm');
    expect(template).toHaveLength(6);
    expect(template.every((w) => w.debounce === undefined)).toBe(true);
  });
});
