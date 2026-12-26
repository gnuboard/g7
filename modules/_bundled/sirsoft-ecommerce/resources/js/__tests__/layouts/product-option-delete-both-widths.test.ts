/**
 * 상품 폼의 옵션 삭제 단추는 넓은 화면(표)과 좁은 화면(카드)에서 모두 그 줄을 지운다.
 *
 * 카드의 단추가 `index` 를 넘겼는데 처리기는 `rowIndex` 만 읽어, 휴대폰에서는 눌러도 아무 일도 없었다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/admin-product-form-layout.yaml
 */
import { describe, it, expect, afterEach, vi } from 'vitest';
import partial from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_product_options.json';
import { deleteOptionHandler } from '../../handlers/optionHandlers';

function deleteActions(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => deleteActions(n, out));
  else if (node && typeof node === 'object') {
    if (node.handler === 'sirsoft-ecommerce.deleteOption') out.push(node);
    Object.values(node).forEach((n) => deleteActions(n, out));
  }
  return out;
}

describe('상품 폼 옵션 삭제', () => {
  afterEach(() => { delete (window as any).G7Core; });

  /** @effects option_delete_works_on_every_width */
  it('표와 카드의 단추가 모두 누른 줄을 지운다', () => {
    const actions = deleteActions(partial);
    expect(actions).toHaveLength(2);

    for (const action of actions) {
      const params = Object.fromEntries(Object.entries(action.params).map(([k, v]) => [k, v === '{{optIdx}}' ? 1 : v]));
      const setLocal = vi.fn();
      const local = { form: { options: [{ option_code: 'A', stock_quantity: 1 }, { option_code: 'B', stock_quantity: 2 }, { option_code: 'C', stock_quantity: 3 }] } };
      (window as any).G7Core = { state: { getLocal: () => local, setLocal }, toast: {}, t: (k: string) => k };
      deleteOptionHandler({ ...action, params } as any, { state: local } as any);
      expect(setLocal).toHaveBeenCalled();
      const next = JSON.stringify(setLocal.mock.calls);
      expect(next).toContain('"A"');
      expect(next).toContain('"C"');
      expect(next).not.toContain('"B"');
    }
  });
});
