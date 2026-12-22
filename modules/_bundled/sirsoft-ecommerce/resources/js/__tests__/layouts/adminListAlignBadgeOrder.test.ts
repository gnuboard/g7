/**
 * #1008 표 세로 정렬 · 상태 뱃지 · 순서 끌어 놓기 가드
 *
 * @description
 * - PO 지적(2026-12-21): 회원등급 표에서 [편집] 만 세로 가운데로 보이고 나머지 칸은 위에 붙는다(DataGrid 칸은 align-top).
 *   순서를 바꾸는 줄은 상품 라벨 목록처럼 끌어 놓기 목록(줄이 items-center)으로 그리고, 손잡이 + ↑↓(키보드) + [순서 저장] 을 함께 둔다.
 * - PO 지적: 타임세일 상태 뱃지가 다른 목록과 다르다 — 세로 flex 칸에서 칩이 칸 폭 전체로 늘어났다.
 *   칩을 세로 flex 에 담으면 items-* 로 늘어남을 막는다. 등급 칩은 어디서나 md 다.
 * - 엔진을 띄우지 않고 굽힌 JSON 의 구조·식을 엔진 평가기로 평가한다.
 *
 * @vitest-environment node
 */

import { readFileSync, readdirSync } from 'node:fs';
import { resolve, join, relative } from 'node:path';
import { describe, it, expect } from 'vitest';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import tabGrades from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_tab_grades.json';
import tabStats from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_tab_stats.json';
import cardBasic from '../../../layouts/admin/partials/admin_ecommerce_member_grade_form/_card_basic.json';
import cardRules from '../../../layouts/admin/partials/admin_ecommerce_member_grade_form/_card_discount_rules.json';
import timeSaleGrid from '../../../layouts/admin/partials/admin_ecommerce_time_sale_list/_partial_datagrid.json';
import timeSaleProducts from '../../../layouts/admin/partials/admin_ecommerce_time_sale_form/_partial_products.json';

type Node = Record<string, any>;

/** 트리에서 조건에 맞는 노드를 모두 찾는다(배열·객체 전부). */
function findAll(node: any, pred: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (node === null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && pred(node)) out.push(node);
  for (const v of Object.values(node)) findAll(v, pred, out);
  return out;
}

const byId = (root: any, id: string) => findAll(root, (n) => n.id === id)[0];
const evalExpr = (expr: string, ctx: Record<string, unknown>) =>
  evaluateSafeExpression(expr.trim().replace(/^\{\{/, '').replace(/\}\}$/, ''), ctx as any);
const cls = (n: Node) => String(n?.props?.className ?? '');
const isChip = (n: Node) =>
  n?.name === 'Badge' || n?.name === 'StatusBadge' || (/rounded-full/.test(cls(n)) && /text-xs/.test(cls(n)) && /py-0\.5/.test(cls(n)));

describe('회원등급 표 — 끌어 놓기 목록(세로 가운데)', () => {
  const sortable = byId(tabGrades, 'member_grades_sortable');

  /**
   * @scenario case=list_align_grade_items_center
   *
   * @effects list_align_grade_items_center
   */
  it('DataGrid(칸 align-top) 대신 sortable 목록이고, 줄이 items-center 라 칸 내용이 세로 가운데다', () => {
    expect(findAll(tabGrades, (n) => n.name === 'DataGrid')).toHaveLength(0);
    expect(sortable.sortable).toMatchObject({ source: '{{_computed.gradeRows ?? []}}', itemVar: 'row', itemKey: 'id', handle: '[data-drag-handle]' });
    expect(cls(sortable.itemTemplate)).toMatch(/(^| )ecommerce:items-center( |$)/);
    // 머리 줄과 데이터 줄은 같은 칸 너비를 쓴다
    const head = byId(tabGrades, 'member_grades_head');
    const grid = (s: string) => s.match(/ecommerce:grid-cols-\[[^\]]+\]/)?.[0];
    expect(grid(cls(head))).toBe(grid(cls(sortable.itemTemplate)));
    // 칸 감싸개도 items-center 거나 글 칸이다(위로 붙는 칸이 없다)
    for (const cell of sortable.itemTemplate.children) {
      const c = cls(cell);
      expect(c.includes('items-center') || c.includes('break-words'), `칸 ${cell.props?.['data-col']}`).toBe(true);
    }
  });

  /**
   * @scenario case=list_align_grade_drag_handle
   *
   * @effects list_align_grade_drag_handle
   */
  it('손잡이는 수정 권한이 있을 때만 놓이고, 휴대폰 손가락 끌기를 위해 터치 동작을 끈다', () => {
    const handle = findAll(sortable, (n) => n.props?.['data-drag-handle'] === true)[0];
    expect(handle.if).toBe('{{_computed.canUpdateGrade}}');
    expect(handle.props['aria-hidden']).toBe('true');
    expect(cls(handle)).toContain('ecommerce:touch-none');
  });

  /**
   * @scenario case=list_align_grade_arrows_kept
   *
   * @effects list_align_grade_arrows_kept
   */
  it('↑↓(키보드 대체)는 그대로 남는다', () => {
    const labels = findAll(sortable, (n) => n.name === 'Button').map((b) => String(b.props?.['aria-label'] ?? ''));
    expect(labels.some((l) => l.includes('move_up'))).toBe(true);
    expect(labels.some((l) => l.includes('move_down'))).toBe(true);
  });

  /**
   * @scenario case=list_order_drag_grade_index
   *
   * @effects list_order_drag_grade_index
   */
  it('@scenario 끌어 놓으면 화면 순서(gradeOrder)만 바뀌고 [순서 저장]이 그 순서를 보낸다 @effects onSortEnd gradeOrder', () => {
    const action = actionsOf(sortable).find((a: Node) => a.event === 'onSortEnd');
    expect(action).toMatchObject({ handler: 'setState', params: { target: 'local' } });
    const sorted = [{ id: 3 }, { id: 9 }, { id: 1 }];
    expect(evalExpr(action.params.gradeOrder, { $sortedItems: sorted })).toEqual([3, 9, 1]);
    const save = byId(tabGrades, 'save_grade_order_button');
    const api = findAll(save, (n) => n.handler === 'apiCall')[0];
    expect(evalExpr(api.params.body.ids, { _computed: { gradeRows: sorted } })).toEqual([3, 9, 1]);
  });
});

describe('순서 조정이 있는 새 화면 — 손잡이 + ↑↓', () => {
  /**
   * @scenario case=list_order_drag_grade_rules
   *
   * @effects list_order_drag_grade_rules
   */
  it('@scenario 등급 폼 할인 규칙 표: 끌어 놓은 순서가 원본 규칙(정렬용 _key·_ri 없이)으로 작업본에 들어간다', () => {
    const tbody = byId(cardRules, 'member_grade_rules_tbody');
    expect(tbody.sortable).toMatchObject({ itemVar: 'rule', itemKey: '_key', indexVar: 'ri', wrapperElement: 'tr', handle: '[data-drag-handle]' });
    const rules = [{ id: 5, name: 'a' }, { name: 'b' }, { id: 7, name: 'c' }];
    const items = evalExpr(tbody.sortable.source, { _local: { form: { discount_rules: rules } } });
    expect(items.map((r: Node) => r._key)).toEqual(['r5', 'n1', 'r7']);
    const action = actionsOf(tbody).find((a: Node) => a.event === 'onSortEnd');
    const next = evalExpr(action.params['form.discount_rules'], { $sortedItems: [items[2], items[0], items[1]], _local: { form: { discount_rules: rules } } });
    expect(next).toEqual([rules[2], rules[0], rules[1]]);
    expect(next.some((r: Node) => '_key' in r || '_ri' in r)).toBe(false);
    expect(action.params.hasChanges).toBe(true);
    // 수정 창에는 정렬용 값이 섞이지 않은 원본을 싣는다
    expect(JSON.stringify(cardRules)).not.toContain('JSON.stringify(rule)');
    const handle = findAll(tbody, (n) => n.props?.['data-drag-handle'] === true)[0];
    expect(handle.if).toBe('{{!_computed.isReadOnly}}');
    expect(cls(handle)).toContain('ecommerce:touch-none');
  });

  /**
   * @scenario case=list_order_drag_time_sale_products
   *
   * @effects list_order_drag_time_sale_products
   */
  it('@scenario 타임세일 대상 상품: 끌어 놓은 순서로 작업본 상품이 바뀌고 저장 대기가 켜진다', () => {
    const list = byId(timeSaleProducts, 'time_sale_products_sortable');
    expect(list.sortable).toMatchObject({ itemVar: 'tsp', itemKey: 'product_id', handle: '[data-drag-handle]' });
    const products = [{ product_id: 11 }, { product_id: 12 }, { product_id: 13 }];
    const items = evalExpr(list.sortable.source, { _local: { form: { products } } });
    const action = actionsOf(list).find((a: Node) => a.event === 'onSortEnd');
    const next = evalExpr(action.params['form.products'], { $sortedItems: [items[1], items[2], items[0]], _local: { form: { products } } });
    expect(next).toEqual([products[1], products[2], products[0]]);
    expect(action.params.hasChanges).toBe(true);
    expect(cls(findAll(list, (n) => n.props?.['data-drag-handle'] === true)[0])).toContain('ecommerce:touch-none');
  });
});

describe('상태·등급 뱃지 규격', () => {
  /**
   * @scenario case=badge_time_sale_status_no_stretch
   *
   * @effects badge_time_sale_status_no_stretch
   */
  it('타임세일 상태 칩은 세로 칸에서 늘어나지 않는다(기획전 목록과 같은 sm 글자 폭)', () => {
    const status = findAll(timeSaleGrid, (n) => n.field === 'status_label' && Array.isArray(n.cellChildren))[0];
    const wrap = status.cellChildren[0];
    expect(cls(wrap)).toContain('ecommerce:flex-col');
    expect(cls(wrap)).toContain('ecommerce:items-start');
    expect(wrap.children[0]).toMatchObject({ name: 'Badge', props: { size: 'sm' } });
  });

  /**
   * @scenario case=badge_grade_chip_md
   *
   * @effects badge_grade_chip_md
   */
  it('등급 엠블럼은 목록·현황 모두 md 다', () => {
    const gradeChips = [...findAll(tabGrades, (n) => n.name === 'GradeEmblem'), ...findAll(tabStats, (n) => n.name === 'GradeEmblem')];
    expect(gradeChips.length).toBeGreaterThanOrEqual(2);
    for (const b of gradeChips) expect(b.props.size).toBe('md');
    // 목록은 배지 칸 바로 다음이 이름 칸이다(머리 칸도 같은 순서)
    const cols = findAll(tabGrades, (n) => typeof n.props?.['data-col'] === 'string').map((n) => n.props['data-col']);
    expect(cols.slice(0, 3)).toEqual(['order', 'badge', 'localized_name']);
    const heads = findAll(tabGrades, (n) => n.name === 'Span' && /member_grade\.columns\.(badge|name)$/.test(n.text ?? '') && !n.responsive && !String(n.props?.className ?? '').includes('hidden')).map((n) => n.text.split('.').pop());
    expect(heads).toEqual(['badge', 'name']);
  });

  /**
   * @scenario case=emblem_form_preview_same_disc
   *
   * @effects emblem_form_preview_same_disc
   */
  it('등록·수정 미리보기도 같은 원에 그리고, 이름은 배지 옆 글자로 둔다', () => {
    const [preview] = findAll(cardBasic, (n) => n.name === 'GradeEmblem');
    expect(preview.props).toMatchObject({ size: 'lg', namePlacement: 'right' });
    expect(preview.props.textMode).toBeUndefined();
  });

  /**
   * @scenario case=badge_flex_col_chip_guard
   *
   * @effects badge_flex_col_chip_guard
   */
  it('관리자 이커머스 레이아웃 전수 — 세로 flex 에 칩을 담으면 items-* 로 늘어남을 막는다', () => {
    const root = resolve(__dirname, '../../../layouts/admin');
    const files: string[] = [];
    const walk = (d: string) => readdirSync(d, { withFileTypes: true }).forEach((e) => (e.isDirectory() ? walk(join(d, e.name)) : e.name.endsWith('.json') && files.push(join(d, e.name))));
    walk(root);
    const bad: string[] = [];
    for (const f of files) {
      const doc = JSON.parse(readFileSync(f, 'utf8'));
      // 세로 flex — 유틸리티 flex-col 또는 세로 flex 의미 클래스(ecommerce-admin-card = flex-direction: column)
      for (const n of findAll(doc, (x) => /(^| |:)flex-col( |$)|(^| )ecommerce-admin-card( |$)/.test(cls(x)) && !/items-(start|center|end|baseline)/.test(cls(x)))) {
        // 칩 스스로 폭을 잡으면(w-fit·self-*) 늘어나지 않는다
        const own = (k: Node) => `${cls(k)} ${String(k?.props?.className ?? '')}`;
        if ((n.children ?? []).some((k: Node) => isChip(k) && !/(^| |:)(w-fit|self-(start|center|end))( |$)/.test(own(k)))) bad.push(relative(root, f));
      }
    }
    // develop(개인결제) 소속 조각 — 이번 브랜치 밖이라 고치지 않고 표식에 보고만 한다(늘어나면 여기서 드러난다)
    expect(bad).toEqual(['partials/admin_ecommerce_order_detail/_partial_personal_payments.json']);
  });
});
