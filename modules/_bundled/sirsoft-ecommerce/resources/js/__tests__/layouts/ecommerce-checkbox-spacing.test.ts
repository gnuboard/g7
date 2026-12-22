/**
 * @file ecommerce-checkbox-spacing.test.ts
 * @description 이커머스 화면의 체크박스 줄 간격·들여쓰기·세로 맞춤 계약.
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = path.resolve(__dirname, '../../../');

const LAYOUT_ROOT = path.resolve(__dirname, '../../../layouts');

/** 레이아웃 JSON 을 읽습니다. */
function read(rel: string): any {
    return JSON.parse(fs.readFileSync(path.join(ROOT, rel), 'utf8'));
}

/** 모든 노드를 부모와 함께 폅니다. */
function walk(node: any, parent: any = null, out: Array<[any, any]> = []): Array<[any, any]> {
    if (!node || typeof node !== 'object') return out;
    if (Array.isArray(node)) {
        node.forEach((child) => walk(child, parent, out));
        return out;
    }
    const isNode = typeof node.name === 'string' && ('props' in node || 'children' in node || 'type' in node);
    if (isNode) out.push([node, parent]);
    Object.values(node).forEach((value) => walk(value, isNode ? node : parent, out));
    return out;
}

/** 노드의 클래스 문자열을 돌려줍니다. */
const cls = (node: any): string => String(node?.props?.className ?? '');
/** 노드의 식별자(id·data-ref)를 돌려줍니다. */
const ref = (node: any): string => String(node?.id ?? node?.props?.['data-ref'] ?? '');

const LISTS = 'layouts/admin/partials';
const FILTERS = [
    `${LISTS}/admin_ecommerce_claim_list/_partial_filter_section.json`,
    `${LISTS}/admin_ecommerce_order_list/_partial_filter_section.json`,
    `${LISTS}/admin_ecommerce_product_list/_partial_filter_section.json`,
    `${LISTS}/admin_ecommerce_promotion_coupon_list/_partial_filter_section.json`,
    `${LISTS}/admin_ecommerce_personal_payment/_partial_filter_section.json`,
    `${LISTS}/admin_ecommerce_exhibition_list/_partial_filter.json`,
    'layouts/admin/admin_ecommerce_product_review_index.json',
];

/** 넓은 화면에서 실제로 걸리는 클래스를 돌려줍니다(구간 값이 기본 클래스를 대신한다). */
const wide = (node: any): string => {
    const entry = Object.entries(node?.responsive ?? {}).find(([key]) => /^(desktop|768-|1024-)$/.test(key))?.[1] as any;
    return String(entry?.props?.className ?? cls(node));
};

describe('이커머스 화면 — 체크박스 배치 계약', () => {
    // @scenario case=filter_edit_checkbox
    // @effects filter_edit_checkbox_on_label_line
    it.each(FILTERS)('%s: 위쪽 맞춤 조건 줄의 「검색 편집」 체크박스는 글자 높이만큼 내린다', (file) => {
        const boxes = walk(read(file)).filter(([node, parent]) =>
            node.name === 'Input' && /isEditMode/.test(cls(node)) && /ecommerce-checkbox/.test(cls(node)) && /ecommerce:items-start/.test(wide(parent)));
        expect(boxes.length).toBeGreaterThan(0);
        const wrong = boxes.filter(([node]) => !/ecommerce:mt-(0\.5|3)(?=[\s'])/.test(cls(node))).map(([node]) => node.props?.['aria-label']);
        expect(wrong).toEqual([]);
    });

    // @scenario case=copy_options
    // @effects copy_options_have_row_gap
    it.each(['admin_ecommerce_product_list', 'admin_ecommerce_product_form'])('%s: 상품 복사 창의 복사 항목은 줄 사이를 띄운다', (dir) => {
        const section = walk(read(`${LISTS}/${dir}/_modal_copy_product.json`)).find(([node]) => ref(node) === 'copy_options_section')?.[0];
        expect(cls(section)).toContain('ecommerce:space-y-2');
    });

    // @scenario case=cash_receipt_fields
    // @effects cash_receipt_fields_indented
    it('주문서 현금영수증 신청 칸은 신청 체크박스 이름 아래로 들여쓴다', () => {
        const fields = walk(read('extensions/checkout_cash_receipt.json')).find(([node]) => ref(node) === 'ext_checkout_cash_receipt_fields')?.[0];
        expect(cls(fields)).toContain('ecommerce:pl-6');
    });

    // @scenario case=notice_icon
    // @effects notice_icon_on_first_line
    it('안내 상자의 아이콘은 여러 줄 글의 첫 줄에 맞춘다', () => {
        const files = fs.readdirSync(LAYOUT_ROOT, { recursive: true }).map(String).filter((f) => f.endsWith('.json'));
        const wrong = files.flatMap((file) => walk(JSON.parse(fs.readFileSync(path.join(LAYOUT_ROOT, file), 'utf8')))
            .filter(([node, parent]) => node.name === 'Icon' && /(^|[\s:])mt-(0\.5|1)(\s|$)/.test(cls(node)) && /alert-(info|warning|danger|success)/.test(cls(parent)))
            // 아이콘에 직접 준 self-start 는 상자의 items-start 와 같은 결과다(docs/rules/frontend-actions-binding.md 「안내 문구 앞 아이콘」)
            .filter(([node, parent]) => !/items-(start|center)|flex-start/.test(cls(parent)) && !/(^|[\s:])self-start(\s|$)/.test(cls(node)))
            .map(() => file));
        expect(wrong).toEqual([]);
    });
});
