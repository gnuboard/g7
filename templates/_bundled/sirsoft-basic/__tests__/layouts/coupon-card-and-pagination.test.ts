// e2e:allow 표시 클래스·조건 시험 — 화면 축은 쿠폰존 브라우저 실측(라이트·다크·좁은 화면)으로 잰다
/**
 * @file coupon-card-and-pagination.test.ts
 * @description 쿠폰 카드의 혜택 종류·할인 형태·등급 전용·받음 구분과, 사용자 화면 쪽 나누기의 가운데 정렬.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/coupon-card-and-grade-emblem.yaml
 */
import { describe, expect, it } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const root = path.resolve(__dirname, '../../layouts');
const load = (rel: string): any => JSON.parse(fs.readFileSync(path.join(root, rel), 'utf8'));
const all = (node: any, match: (n: any) => boolean, out: any[] = []): any[] => {
  if (!node || typeof node !== 'object') return out;
  if (!Array.isArray(node) && match(node)) out.push(node);
  Object.values(node).forEach((v) => all(v, match, out));
  return out;
};
const byTestId = (node: any, id: string) => all(node, (n) => n.props?.['data-testid'] === id)[0];
const ev = (expr: string, ctx: Record<string, unknown>) => dataBindingEngine.evaluateExpression(expr.replace(/^\{\{|\}\}$/g, ''), { _local: {}, _global: {}, ...ctx } as any);

const head = load('partials/shop/coupons/_benefit_head.json');
const map = all(head, (n) => !!n.classMap)[0].classMap;
const classOf = (coupon: any, local: any = {}) => map.variants[ev(map.key, { coupon, _local: local }) as string] ?? map.default;

describe('쿠폰 혜택 머리', () => {
  // @scenario case=coupon_kind_has_own_color
  // @effects coupon_kind_has_own_color
  it('상품·주문·배송비 쿠폰의 색과 아이콘이 서로 다르다', () => {
    const kinds = ['product_amount', 'order_amount', 'shipping_fee'];
    expect(kinds.map((k) => classOf({ target_type: k }).match(/bg-(\w+)-50/)?.[1])).toEqual(['teal', 'blue', 'orange']);
    const icon = all(byTestId(head, 'coupon-target-type'), (n) => n.name === 'Icon')[0];
    expect(kinds.map((k) => ev(icon.props.name, { coupon: { target_type: k } }))).toEqual(['tag', 'receipt', 'truck']);
  });

  // @scenario case=coupon_discount_type_has_own_shape
  // @effects coupon_discount_type_has_own_shape
  it('정율은 둥근 칩, 정액은 네모 칩이고 하나만 보인다', () => {
    const rate = byTestId(head, 'coupon-discount-rate');
    const fixed = byTestId(head, 'coupon-discount-fixed');
    expect(rate.props.className).toContain('rounded-full');
    expect(fixed.props.className).not.toContain('rounded-full');
    for (const type of ['rate', 'fixed']) {
      expect([ev(rate.if, { coupon: { discount_type: type } }), ev(fixed.if, { coupon: { discount_type: type } })]).toEqual([type === 'rate', type === 'fixed']);
    }
  });

  // @scenario case=coupon_downloaded_is_gray
  // @effects coupon_downloaded_is_gray
  it('받은 쿠폰은 종류와 관계없이 회색이고 다운로드 완료 표시가 붙는다 — 이 화면에서 방금 받은 쿠폰도 같다', () => {
    const mark = byTestId(head, 'coupon-downloaded-mark');
    const coupon = { coupon_id: 7, target_type: 'shipping_fee', is_downloaded: false };
    expect(ev(mark.if, { coupon })).toBe(false);
    for (const [c, local] of [[{ ...coupon, is_downloaded: true }, {}], [coupon, { downloadedIds: [7] }]] as const) {
      expect(classOf(c, local)).toContain('bg-gray-100');
      expect(ev(mark.if, { coupon: c, _local: local })).toBe(true);
    }
  });

  // @scenario case=coupon_surfaces_share_head
  // @effects coupon_surfaces_share_head
  it('쿠폰존·기획전 카드와 받기 창이 같은 머리와 등급 전용 표시를 쓴다', () => {
    for (const file of ['partials/shop/coupons/_card.json', 'partials/shop/_modal_coupon_download.json']) {
      const layout = load(file);
      expect(all(layout, (n) => n.partial === 'partials/shop/coupons/_benefit_head.json')).toHaveLength(1);
      expect(all(byTestId(layout, 'coupon-grade-only'), (n) => n.name === 'GradeEmblem')).toHaveLength(1);
    }
    expect(byTestId(load('partials/mypage/coupons/_list.json'), 'coupon-type-mark')).toBeTruthy();
  });
});

const moduleRoot = path.resolve(__dirname, '../../../../../modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/partials');
const loadAdmin = (rel: string): any => JSON.parse(fs.readFileSync(path.join(moduleRoot, rel), 'utf8'));
const KINDS = { product_amount: ['tag', 'teal'], order_amount: ['receipt', 'blue'], shipping_fee: ['truck', 'orange'] } as const;

describe('쿠폰이 나오는 모든 자리의 종류 색·아이콘', () => {
  // @scenario case=coupon_rows_share_kind_mark
  // @effects coupon_rows_share_kind_mark
  it.each([
    ['장바구니 요약', load('partials/shop/_cart_summary.json'), 2],
    ['주문서 요약', load('partials/shop/_checkout_summary.json'), 3],
    ['주문서 자동 쿠폰(켬·끔)', load('partials/shop/_checkout_auto_coupons.json'), 2],
    ['상품 상세 쿠폰 적용가', load('partials/shop/detail/_benefit_price.json'), 1],
    ['주문 상세 상품 줄', load('partials/mypage/orders/_items.json'), 1],
    ['취소·반품 신청 비교', load('partials/mypage/claims/_apply_comparison.json'), 3],
    ['관리자 기획전 쿠폰 구역', loadAdmin('admin_ecommerce_exhibition_form/_section_coupons.json'), 1],
    ['관리자 주문 상품 줄', loadAdmin('admin_ecommerce_order_detail/_partial_order_info.json'), 1],
    ['관리자 취소 창의 되돌려 주는 쿠폰', loadAdmin('admin_ecommerce_order_detail/_modal_cancel_order.json'), 1],
    ['관리자 발급내역 창', loadAdmin('admin_ecommerce_promotion_coupon_list/_modal_issue_history.json'), 1],
  ])('%s', (_name, layout, count) => {
    const icons = all(layout, (n) => n.name === 'Icon' && /target_type === 'shipping_fee' \? 'truck'/.test(String(n.props?.name)));
    expect(icons).toHaveLength(count);
    for (const icon of icons) {
      const path_ = String(icon.props.name).match(/([\w.?]+)\?*\.target_type/)![1].replace(/\?$/, '');
      for (const [type, [name, color]] of Object.entries(KINDS)) {
        const value = { target_type: type };
        const ctx = path_.startsWith('_global') ? { _global: { [path_.split('.')[1]]: value } } : { [path_]: value };
        expect(ev(icon.props.name, ctx)).toBe(name);
        expect(ev(icon.props.className, ctx)).toContain(`text-${color}-600`);
      }
    }
  });

  // @scenario case=admin_coupon_list_separates_kind_and_shape
  // @effects admin_coupon_list_separates_kind_and_shape
  it('관리자 쿠폰 목록 — 종류는 색 배지와 아이콘, 형태는 무채색 칩 모양, 등급 전용은 엠블럼', () => {
    const grid = loadAdmin('admin_ecommerce_promotion_coupon_list/_partial_coupon_datagrid.json');
    const badge = all(grid, (n) => n.name === 'Badge' && String(n.props?.color).includes('target_type_badge_color'))[0];
    for (const [type, [name]] of Object.entries(KINDS)) expect(ev(badge.props.icon, { row: { target_type: type } })).toBe(name);
    const chip = byTestId(grid, 'coupon-discount-type');
    const cls = (t: string) => String(ev(chip.props.className, { row: { discount_type: t } }));
    const chipIcon = all(chip, (n) => n.name === 'Icon')[0].props.name;
    expect(['rate', 'fixed'].map((t) => ev(chipIcon, { row: { discount_type: t } }))).toEqual(['percent', 'coins']);
    expect(cls('rate')).toContain('rounded-full');
    expect(cls('fixed')).not.toContain('rounded-full');
    for (const t of ['rate', 'fixed']) expect(cls(t)).not.toMatch(/teal|blue|orange/);
    expect(all(byTestId(grid, 'coupon-grade-only'), (n) => n.name === 'GradeEmblem')).toHaveLength(1);
  });

  // @scenario case=admin_coupon_form_previews_benefit
  // @effects admin_coupon_form_previews_benefit
  it('관리자 쿠폰 등록·수정 — 고른 종류·할인 방식대로 미리보기가 바뀐다', () => {
    const box = byTestId(loadAdmin('admin_ecommerce_promotion_coupon_form/_partial_benefit_settings.json'), 'coupon-benefit-preview');
    for (const [type, [name, color]] of Object.entries(KINDS)) {
      const ctx = { _local: { form: { target_type: type, discount_type: 'rate' } } };
      expect(box.classMap.variants[ev(box.classMap.key, ctx) as string] ?? box.classMap.default).toContain(`bg-${color}-50`);
      expect(all(box, (n) => n.name === 'Icon').map((i) => ev(i.props.name, ctx))).toEqual([name, 'percent']);
    }
    expect(ev(all(box, (n) => n.name === 'Icon')[1].props.name, { _local: { form: { discount_type: 'fixed' } } })).toBe('coins');
  });
});

describe('쪽 나누기 정렬', () => {
  // @scenario case=pagination_is_centered
  // @effects pagination_is_centered
  it('사용자 화면의 쪽 나누기는 모두 가운데 정렬이다', () => {
    const files = (fs.readdirSync(root, { recursive: true }) as string[]).filter((f) => f.endsWith('.json'));
    const left: string[] = [];
    let count = 0;
    const walk = (node: any, centered: boolean, file: string) => {
      if (!node || typeof node !== 'object') return;
      if (Array.isArray(node)) return node.forEach((n) => walk(n, centered, file));
      const cls = String(node.props?.className ?? '');
      if (node.name === 'Pagination') {
        count++;
        if (!centered && !cls.includes('justify-center')) left.push(file);
      }
      Object.values(node).forEach((v) => walk(v, cls ? cls.includes('justify-center') : centered && !node.name, file));
    };
    files.forEach((f) => walk(load(f), false, f));
    expect(count).toBeGreaterThan(9);
    expect(left).toEqual([]);
  });
});
