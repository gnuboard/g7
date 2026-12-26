import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

/** 상품 목록의 일괄 변경 줄은 줄별 선택과 같은 판매 상태를 모두 고를 수 있어야 한다. */
const read = (path: string) => JSON.parse(readFileSync(resolve(__dirname, '../../../layouts/admin', path), 'utf8'));

function selects(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) node.forEach((n) => selects(n, out));
  else if (node && typeof node === 'object') {
    if (typeof node.props?.name === 'string' && Array.isArray(node.props?.options)) out.push(node);
    Object.values(node).forEach((n) => selects(n, out));
  }
  return out;
}

const valuesOf = (layout: any, name: RegExp) =>
  selects(layout).find((n) => name.test(n.props.name)).props.options.map((o: any) => o.value).filter(Boolean).sort();

describe('상품 목록 일괄 변경의 판매 상태', () => {
  /** @effects bulk_sales_status_offers_every_status */
  it('줄별 선택과 같은 네 상태를 고를 수 있다', () => {
    const row = valuesOf(read('partials/admin_ecommerce_product_list/_partial_product_datagrid.json'), /^salesStatus_/);
    expect(row).toEqual(['coming_soon', 'on_sale', 'sold_out', 'suspended']);
    expect(valuesOf(read('admin_ecommerce_product_list.json'), /^bulkSalesStatus$/)).toEqual(row);
  });
});
