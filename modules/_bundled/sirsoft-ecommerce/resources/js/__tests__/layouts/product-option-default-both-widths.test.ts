/**
 * 상품 폼의 기본 옵션 라디오는 넓은 화면(표)과 좁은 화면(카드)에서 모두 그 줄을 기본으로 만든다.
 *
 * 같은 이름의 처리기가 상품 목록용과 폼용으로 둘인데 폼 라디오가 목록용을 불러, 골라도 아무 일도 없었다.
 * 그래서 처리기를 직접 부르지 않고 레이아웃이 적은 이름을 등록표에서 찾아 돌린다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/admin-product-form-layout.yaml
 */
import { describe, it, expect, afterEach } from 'vitest';
import partial from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_product_options.json';
import { handlerMap } from '../../handlers';

function radioActions(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => radioActions(n, out));
  else if (node && typeof node === 'object') {
    if (node.props?.type === 'radio' && String(node.props?.name).startsWith('default_option')) out.push(...node.actions);
    else Object.values(node).forEach((n) => radioActions(n, out));
  }
  return out;
}

describe('상품 폼 기본 옵션', () => {
  afterEach(() => { delete (window as any).G7Core; });

  /** @effects option_default_works_on_every_width */
  it('표와 카드의 라디오가 모두 누른 줄만 기본으로 만든다', () => {
    const actions = radioActions(partial);
    expect(actions).toHaveLength(2);

    for (const action of actions) {
      let local: any = { form: { selling_price: 1000, options: ['A', 'B', 'C'].map((code, i) => ({ option_code: code, selling_price: 1000 * (i + 1), price_adjustment: 1000 * i, is_default: i === 0 })) } };
      (window as any).G7Core = { state: { get: () => ({}), getLocal: () => local, setLocal: (v: any) => { local = { ...local, ...v }; } } };
      const name = String(action.handler).replace('sirsoft-ecommerce.', '');
      (handlerMap as any)[name]({ ...action, params: { index: 1 } }, {});
      expect(local.form.options.map((o: any) => o.is_default)).toEqual([false, true, false]);
      expect(local.hasChanges).toBe(true);
    }
  });
});
