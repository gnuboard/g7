/**
 * @file shop-reorder-result.test.ts
 * @description 재주문 결과 화면과 좁은 화면의 입력칸 + 단추 줄 회귀 테스트 (sirsoft-basic)
 *
 * - 하나도 담지 못한 재주문을 「일부 상품을 추가했습니다 … 나머지는 정상적으로 추가되었습니다」로 알리지 않는다.
 * - 입력칸(`flex-1`)이 줄어들지 못하면 390 폭에서 옆 단추가 화면 밖으로 밀려 누를 수 없다(비밀글 비밀번호 「확인」).
 */

import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

import reorder from '../../layouts/shop/reorder.json';

const LAYOUTS = path.resolve(__dirname, '../../layouts');

function flatten(node: any): any[] {
  if (!node || typeof node !== 'object') return [];
  if (Array.isArray(node)) return node.flatMap(flatten);
  return [node, ...Object.values(node).flatMap(flatten)];
}

const evaluate = (expr: string, local: any) =>
  new Function('_local', `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(local);

describe('재주문 결과 화면', () => {
  const nodes = flatten(reorder);
  const textWith = (key: string) => String(nodes.find((n) => typeof n.text === 'string' && n.text.includes(key))?.text);

  /**
   * @scenario case=none_added, case=some_added
   * @effects reorder_none_added_is_not_announced_as_partial
   */
  it('담은 상품이 없으면 담지 못했다고, 일부라도 담았으면 일부 추가로 알린다', () => {
    for (const [some, none] of [['partial_title', 'none_title'], ['partial_message', 'none_message']]) {
      const expr = textWith(some);
      expect(evaluate(expr, { addedCount: 0 })).toBe(`$t:shop.reorder.${none}`);
      expect(evaluate(expr, { addedCount: 2 })).toBe(`$t:shop.reorder.${some}`);
    }
    expect(JSON.stringify(reorder)).toContain('response.data?.added_count');
  });

  /**
   * @scenario case=none_added, case=some_added
   * @effects reorder_none_added_hides_go_cart
   */
  it('담은 상품이 없으면 장바구니 단추를 보이지 않는다', () => {
    const cart = nodes.find((n) => n.name === 'A' && String(n.props?.href).endsWith('/cart'));
    expect(evaluate(String(cart?.if), { addedCount: 0 })).toBe(false);
    expect(evaluate(String(cart?.if), { addedCount: 1 })).toBe(true);
  });
});

describe('좁은 화면의 입력칸 + 단추 줄', () => {
  /**
   * @scenario case=narrow_input_row
   * @effects flexible_inputs_can_shrink
   */
  it('늘어나는 입력칸은 모두 줄어들 수도 있어야 한다', () => {
    const files = (fs.readdirSync(LAYOUTS, { recursive: true }) as string[]).filter((f) => f.endsWith('.json'));
    const inputs = files.flatMap((f) =>
      flatten(JSON.parse(fs.readFileSync(path.join(LAYOUTS, f), 'utf8')))
        .filter((n) => n.name === 'Input' && /(^|\s)flex-1(\s|$)/.test(String(n.props?.className)))
        .map((n) => ({ f, cls: String(n.props.className) })),
    );
    expect(inputs.length).toBeGreaterThanOrEqual(3);
    expect(inputs.filter((i) => !/(^|\s)min-w-/.test(i.cls)).map((i) => i.f)).toEqual([]);
  });
});
