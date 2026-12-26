/**
 * @file productFormLabelPeriod.test.tsx
 * @description 상품 폼 라벨 구획 — 저장된 기간이 칸·칩에 보이고, 화면과 서버가 같은 칸 이름(start_date·end_date)을 쓴다
 *
 * 화면이 서버와 다른 이름을 쓰면 넣은 기간이 저장되지 않는다(서버는 모르는 칸을 버린다). 예정·종료 연결도 칩이
 * 켜진 채 보여야 저장할 때 그 연결이 사라지지 않는다. 식은 굽힌 레이아웃 JSON 의 것을 엔진 평가기로 그대로 계산한다.
 *
 * @scenario-manifest tests/scenarios/product-label-fixes.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect } from 'vitest';
import otherInfo from '../../../layouts/admin/partials/admin_ecommerce_product_form/_partial_other_info.json';
import uncheckModal from '../../../layouts/admin/partials/admin_ecommerce_product_form/_modal_label_uncheck_confirm.json';
import productForm from '../../../layouts/admin/admin_ecommerce_product_form.json';
import { actionsFor, byId, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';

const root = otherInfo as Json;
const P = 'sirsoft-ecommerce.admin.product.labels';
const labels = { data: { data: [{ id: 1, name: { ko: '신상' }, color: '#FF5733' }], abilities: { can_update: true } } };

/** 서버 상세 응답의 라벨 줄을 그대로 심은 화면 문맥 */
const ctx = (assignment: Json | null): Json => ({
    ...helpers(),
    _local: { form: { label_assignments: assignment ? [assignment] : [] }, ui: { lastClickedLabelId: 1 } },
    _computed: { isReadOnly: false },
    product_labels: labels,
    label: labels.data.data[0],
});
const chip = findAll(root, (n) => n.name === 'ChipCheckbox')[0];
const dates = findAll(root, (n) => n.name === 'Input' && n.props?.type === 'date');

describe('상품 폼 라벨 기간', () => {
    // @scenario case=form_period_shown
    // @effects label_period_shown_after_reload
    it('서버가 준 기간이 시작일·종료일 칸과 칩 문구에 보인다', () => {
        const c = ctx({ label_id: 1, start_date: '2026-12-16', end_date: '2026-12-18', period_status: 'active' });

        expect(dates.map((d) => ev(d.props.value, c))).toEqual(['2026-12-16', '2026-12-18']);
        expect(ev(chip.props.checked, c)).toBe(true);
        expect(ev(chip.props.label, c)).toBe('신상 (12-16~12-18)');
        expect(ev(byId(root, 'label_period_text').if, c)).toBeTruthy();
        expect(ev(byId(root, 'label_period_status').if, c)).toBe(false);
    });

    // @scenario case=form_scheduled_ended
    // @effects scheduled_and_ended_labels_stay_selected
    it('예정·종료 연결은 칩이 켜진 채 「예정」·「종료」가 붙는다', () => {
        const scheduled = ctx({ label_id: 1, start_date: '2026-12-18', end_date: '2026-12-24', period_status: 'scheduled' });
        expect(ev(chip.props.checked, scheduled)).toBe(true);
        expect(ev(chip.props.label, scheduled)).toBe(`신상 (12-18~12-24) · ${P}.period_scheduled`);
        expect(ev(byId(root, 'label_period_status').text, scheduled)).toBe(`${P}.period_scheduled`);

        const ended = ctx({ label_id: 1, start_date: null, end_date: '2026-12-16', period_status: 'ended' });
        expect(ev(chip.props.checked, ended)).toBe(true);
        expect(ev(chip.props.label, ended)).toBe(`신상 (~12-16) · ${P}.period_ended`);
        expect(ev(byId(root, 'label_period_status').text, ended)).toBe(`${P}.period_ended`);
    });

    // @scenario case=form_period_shown
    // @effects label_period_shown_after_reload
    it('기간이 없으면 칩은 이름만, 구획은 「기간 없음」을 보인다', () => {
        const c = ctx({ label_id: 1, start_date: null, end_date: null });

        expect(ev(chip.props.label, c)).toBe('신상');
        expect(ev(byId(root, 'label_period_text').if, c)).toBeFalsy();
        expect(dates.map((d) => ev(d.props.value, c))).toEqual(['', '']);
    });

    // @scenario case=form_handlers
    // @effects label_period_sent_with_server_names
    it('날짜 칸은 서버와 같은 칸 이름으로 기간 핸들러를 부르고, 화면 어디에도 옛 이름으로 읽고 쓰는 자리가 없다', () => {
        const fields = dates.map((d) => {
            const s: RunState = { local: { ui: { lastClickedLabelId: 1 }, form: {} }, global: {} };

            return run(actionsFor(d, 'change'), s, { $event: { target: { value: '2026-12-20' } } }).handlers[0];
        });
        expect(fields.map((h) => [h.handler, h.params.field])).toEqual([
            ['sirsoft-ecommerce.updateLabelPeriodInline', 'start_date'],
            ['sirsoft-ecommerce.updateLabelPeriodInline', 'end_date'],
        ]);

        for (const tree of [otherInfo, uncheckModal]) {
            expect(JSON.stringify(tree).replace(/labels\.(started|ended)_at/g, '')).not.toMatch(/started_at|ended_at/);
        }
    });

    // @scenario case=form_copy
    // @effects copy_keeps_label_shape
    it('수정 진입은 상세 응답을, 복사 진입은 복사 응답을 폼에 통째로 심는다', () => {
        const sources = (productForm as Json).data_sources as Json[];

        expect(sources.find((d) => d.id === 'product')!.initLocal).toBe('form');
        expect(sources.find((d) => d.id === 'copy_source')!.initLocal).toEqual({ _merge: 'replace', form: '{{data}}' });
    });

    // @scenario case=form_copy
    // @effects copy_keeps_label_shape
    it('복사 응답의 라벨 값은 수정 진입과 같은 칸 이름이라 기간이 칩과 날짜 칸에 그대로 보인다', () => {
        // ProductService 복사 응답의 label_assignments 한 줄(label_id·start_date·end_date)
        const copied = ctx({ label_id: 1, start_date: '2026-12-16', end_date: '2026-12-18' });

        expect(ev(chip.props.checked, copied)).toBe(true);
        expect(ev(chip.props.label, copied)).toBe('신상 (12-16~12-18)');
        expect(dates.map((d) => ev(d.props.value, copied))).toEqual(['2026-12-16', '2026-12-18']);
    });

    // @scenario case=form_handlers
    // @effects label_period_sent_with_server_names
    it('저장 본문의 label_assignments 는 폼의 값 그대로 label_id·start_date·end_date 모양이다', () => {
        const save = findAll(productForm, (n) => n.handler === 'apiCall' && String(n.target ?? '').includes("'/api/modules/sirsoft-ecommerce/admin/products/' + route.itemCode"));
        expect(save.length).toBeGreaterThan(0);

        const rows = [{ label_id: 1, start_date: '2026-12-16', end_date: null }, { label_id: 2, start_date: null, end_date: null }];
        for (const itemCode of ['P-1', undefined]) {
            const c = { ...helpers(), route: { itemCode }, _local: { form: { label_assignments: rows }, ui: {} } };
            for (const call of save) {
                expect(ev(call.params.body, c).label_assignments).toEqual(rows);
            }
        }
    });
});
