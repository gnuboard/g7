/**
 * @file exportActionsGroupPermissionGate.test.ts
 * @description 목록 도구 줄의 내보내기 묶음(진행 표시 + [내보내기] 버튼)은 내보내기 요청 권한이 있을 때만 자리를 차지한다
 *
 * 묶음 안의 버튼만 권한 조건이면, 권한이 없는 운영자에게는 내용 없는 묶음이 도구 줄의 한 칸으로 남아 칸 간격만큼
 * 오른쪽 끝이 들여 보인다. 진행 표시는 이 화면에서 방금 요청한 작업만 보이므로(요청하려면 같은 권한이 필요하다) 묶음째
 * 같은 조건으로 감싼다. 상품·주문·마일리지 세 목록이 같은 묶음을 쓴다. 굽기 산출(`.json`)을 본다 — 런타임이 읽는 계약이다.
 *
 * @scenario-manifest tests/scenarios/export.yaml
 */

import { describe, it, expect } from 'vitest';
import productList from '../../../layouts/admin/admin_ecommerce_product_list.json';
import orderDatagrid from '../../../layouts/admin/partials/admin_ecommerce_order_list/_partial_order_datagrid.json';
import mileageList from '../../../layouts/admin/admin_ecommerce_mileage_transaction_index.json';

type Node = Record<string, any>;

/** 목록별 묶음 id·버튼 id·목록 데이터 소스 */
const LISTS: Array<{ type: string; layout: unknown; group: string; button: string; source: string }> = [
  { type: 'products', layout: productList, group: 'ecommerce_export_product_actions', button: 'ecommerce_export_product_button', source: 'products' },
  { type: 'orders', layout: orderDatagrid, group: 'ecommerce_export_order_actions', button: 'ecommerce_export_order_button', source: 'orders' },
  { type: 'mileage', layout: mileageList, group: 'ecommerce_export_mileage_actions', button: 'ecommerce_export_mileage_button', source: 'transactions' },
];

/**
 * 트리에서 id 가 같은 노드를 찾는다.
 *
 * @param node 탐색 시작 노드
 * @param id 찾을 id
 * @returns 노드 또는 undefined
 */
function findById(node: unknown, id: string): Node | undefined {
  if (Array.isArray(node)) {
    for (const child of node) {
      const found = findById(child, id);
      if (found) return found;
    }
    return undefined;
  }
  if (node === null || typeof node !== 'object') return undefined;
  if ((node as Node).id === id) return node as Node;
  for (const value of Object.values(node as Node)) {
    const found = findById(value, id);
    if (found) return found;
  }
  return undefined;
}

describe.each(LISTS)('내보내기 묶음 — $type 목록', ({ layout, group, button, source }) => {
  const gate = `{{${source}?.data?.abilities?.can_export === true}}`;

  // @scenario type=products, permission=no_export_create
  // @scenario type=orders, permission=no_export_create
  // @scenario type=mileage, permission=no_export_create
  // @effects export_actions_group_absent_without_permission
  it('묶음 자체가 내보내기 요청 권한 조건을 갖는다 — 권한이 없으면 빈 칸이 남지 않는다', () => {
    const node = findById(layout, group);

    expect(node, `${group} 묶음이 없다`).toBeDefined();
    expect(node?.if).toBe(gate);
  });

  // @scenario type=products, permission=export_create
  // @scenario type=orders, permission=export_create
  // @scenario type=mileage, permission=export_create
  // @effects export_button_shown_on_every_list
  it('묶음 안에 진행 표시와 [내보내기] 버튼이 그대로 있고 버튼 조건은 묶음과 같다', () => {
    const node = findById(layout, group) as Node;

    expect(JSON.stringify(node.children)).toContain('_partial_tracking_status');
    expect(findById(node.children, button)?.if).toBe(gate);
  });
});
