/**
 * @file adminProductListLabel.test.tsx
 * @description 관리자 상품 목록 — 라벨 검색 조건과 일괄 라벨 창
 *
 * @scenario-manifest tests/scenarios/bulk-product-labels.yaml
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { parseToAstCached } from '@core/template-engine/SafeExpressionEvaluator';
import layout from '../../../layouts/admin/admin_ecommerce_product_list.json';
import filter from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_filter_section.json';
import grid from '../../../layouts/admin/partials/admin_ecommerce_product_list/_partial_product_datagrid.json';
import presetSave from '../../../layouts/admin/partials/admin_ecommerce_product_list/_modal_preset_save.json';
import modal from '../../../layouts/admin/partials/admin_ecommerce_product_list/_modal_bulk_label.json';
import confirmModal from '../../../layouts/admin/partials/admin_ecommerce_product_list/_modal_bulk_confirm.json';
import { setBulkLabelPeriodHandler } from '../../handlers/labelHandlers';
import { handlerMap } from '../../handlers';
import { actionsFor, byId, ev, findAll, helpers, newLog, run, type Json, type RunState } from '../utils/layoutActionRunner';

const root = layout as Json;
const labels = { data: { data: [{ id: 1, name: { ko: '신상' }, color: '#FF5733', is_active: true }, { id: 2, name: { ko: '특가' }, color: '#2563EB', is_active: false }] } };
const base = (extra: Json = {}): Json => ({ ...helpers(), query: {}, _local: {}, _global: {}, product_labels: labels, ...extra });
const g = (bulkLabel: Json): Json => base({ _global: { bulkLabel } });

afterEach(() => {
    vi.useRealTimers();
    delete (window as any).G7Core;
});

describe('상품 목록 라벨 검색 조건', () => {
    const options = byId(filter, 'label_filter_options');
    const all = findAll(options, (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
    const each = findAll(options, (n) => typeof n.iteration?.source === 'string' && n.iteration.source.includes('product_labels'))[0];
    const box = findAll(each, (n) => n.name === 'Input' && n.props?.type === 'checkbox')[0];
    const label1 = { label: labels.data.data[0] };
    const label2 = { label: labels.data.data[1] };

    /**
     * @scenario case=screen_filter
     * @effects label_filter_in_list_screen
     */
    it('전체 + 라벨마다 체크 상자이고, 꺼진 라벨에는 (꺼짐) 이 붙는다', () => {
        expect(each.iteration.source).toContain('product_labels?.data?.data');
        const text = findAll(each, (n) => n.name === 'Span')[0].text;
        expect(ev(text, base(label1))).toBe('신상');
        expect(ev(text, base(label2))).toContain('labels.inactive');
        expect(ev(all.props.checked, base({ _local: { filter: { labelIds: [] } } }))).toBe(true);
        expect(ev(all.props.checked, base({ _local: { filter: { labelIds: ['1'] } } }))).toBe(false);
    });

    /**
     * @scenario case=screen_filter
     * @effects admin_label_filter_option_spacing
     */
    it('선택지는 공용 묶음·선택지 클래스로 간격을 정하고, 안내 문구는 묶음 아래 줄에 놓이며, 행은 제목을 첫 줄에 맞춘다', () => {
        expect(options.props.className).toBe('ecommerce-filter-options');
        const choices = findAll(options, (n) => n.name === 'Label');
        expect(choices.length).toBe(2);
        expect(choices.every((l) => String(l.props?.className ?? '').split(' ')[0] === 'ecommerce-filter-option')).toBe(true);
        const hint = findAll(options, (n) => n.name === 'Span' && String(n.text ?? '').includes('label_all_hint'))[0];
        expect(hint.props.className).toBe('ecommerce-filter-hint');
        expect(options.children[options.children.length - 1]).toBe(hint);
        const row = byId(filter, 'label_filter_row');
        const wide = Object.values(row.responsive ?? {}).map((v: any) => v.props?.className as string).find((c) => c?.includes('flex-row'));
        expect(wide).toContain('ecommerce:items-start');
        expect(wide).not.toContain('items-center');
    });

    /**
     * @scenario case=screen_filter
     * @effects admin_label_filter_multi_select
     */
    it('여럿을 고르고 다시 누르면 빠지며, 전체는 비우고, 10개가 차면 남은 상자가 잠긴다', () => {
        const state: RunState = { local: { filter: { labelIds: [] } }, global: {} };
        run(actionsFor(box, 'change'), state, label1);
        run(actionsFor(box, 'change'), state, label2);
        expect(state.local.filter.labelIds).toEqual(['1', '2']);
        expect(ev(box.props.checked, base({ ...label2, _local: state.local }))).toBe(true);
        run(actionsFor(box, 'change'), state, label1);
        expect(state.local.filter.labelIds).toEqual(['2']);
        run(actionsFor(all, 'change'), state);
        expect(state.local.filter.labelIds).toEqual([]);

        const ten = Array.from({ length: 10 }, (_, i) => String(i + 10));
        expect(ev(box.props.disabled, base({ ...label1, _local: { filter: { labelIds: ten } } }))).toBe(true);
        expect(ev(box.props.disabled, base({ ...label1, _local: { filter: { labelIds: [...ten.slice(1), '1'] } } }))).toBe(false);
    });

    /**
     * @scenario case=screen_filter
     * @effects admin_label_filter_multi_select
     */
    it('[검색] 은 label_ids 로 싣고 예전 label_id 를 지운다. 주소는 label_ids[] 와 예전 label_id 를 같은 목록으로 읽는다', () => {
        const search = root.named_actions.searchProductsNavigate.params.query;
        expect(ev(search.label_ids, base({ $computed: { filterLabelIds: ['1', '2'] } }))).toEqual(['1', '2']);
        expect(ev(search.label_ids, base({ $computed: { filterLabelIds: [] } }))).toBeNull();
        expect(ev(search.label_id, base())).toBeNull();

        expect(ev(root.computed.filterLabelIds, base({ query: { 'label_ids[]': ['1', '2'] } }))).toEqual(['1', '2']);
        expect(ev(root.computed.filterLabelIds, base({ query: { 'label_ids[]': '3' } }))).toEqual(['3']);
        expect(ev(root.computed.filterLabelIds, base({ query: { label_id: 20 } }))).toEqual(['20']);
        expect(ev(root.computed.filterLabelIds, base({ _local: { filter: { labelIds: ['5'] } }, query: { label_id: 20 } }))).toEqual(['5']);

        const products = root.data_sources.find((d: Json) => d.id === 'products');
        expect(ev(products.params.label_ids, base({ query: { 'label_ids[]': ['1', '2'] } }))).toEqual(['1', '2']);
        expect(ev(products.params.label_ids, base({ query: { 'label_ids[]': '1' } }))).toEqual(['1']);
        expect(ev(products.params.label_ids, base())).toBeNull();
        expect(ev(products.params.label_id, base({ query: { label_id: '20' } }))).toBe('20');
    });

    /**
     * @scenario case=screen_filter
     * @effects admin_label_filter_multi_select
     */
    it('초기화·프리셋 저장·프리셋 적용(예전 labelId 프리셋 포함)·내보내기에도 같은 목록이 있다', () => {
        const section = JSON.stringify(filter);
        expect(section).toContain('"labelIds":[]');
        expect(JSON.stringify(presetSave)).toContain('_global.savingPresetConditions.labelIds');
        expect(JSON.stringify(root)).toContain("label_ids: [].concat(query['label_ids[]'] ?? [])");

        const presetField = findAll(filter, (n) => String(n.params?.filter?.labelIds ?? '').includes('preset.conditions'))[0].params.filter.labelIds;
        expect(ev(presetField, base({ preset: { conditions: { labelIds: ['1', '2'] } } }))).toEqual(['1', '2']);
        expect(ev(presetField, base({ preset: { conditions: { labelId: '7' } } }))).toEqual(['7']);
        expect(ev(presetField, base({ preset: { conditions: {} } }))).toEqual([]);
        const presetQuery = findAll(filter, (n) => n.handler === 'navigate' && n.params?.query?.preset_id !== undefined)[0].params.query;
        expect(ev(presetQuery.label_ids, base({ preset: { conditions: { labelId: '7' } } }))).toEqual(['7']);
        expect(ev(presetQuery.label_ids, base({ preset: { conditions: { labelIds: ['1', '2'] } } }))).toEqual(['1', '2']);
        expect(ev(presetQuery.label_ids, base({ preset: { conditions: {} } }))).toBeNull();
        expect(ev(presetQuery.label_id, base())).toBeNull();
    });

    /**
     * @scenario case=screen_filter
     * @effects label_filter_in_list_screen
     */
    it('라벨 조회 권한이 없어도 목록은 오류 화면이 되지 않는다', () => {
        const source = root.data_sources.find((d: Json) => d.id === 'product_labels');
        expect(JSON.stringify(source.errorHandling)).not.toContain('showErrorPage');
        expect(source.fallback.data.unavailable).toBe(true);
    });
});

describe('상품명 아래 라벨 뱃지', () => {
    const wrap = findAll(grid, (n) => typeof n.id === 'string' && n.id.startsWith('row_labels_'))[0];
    const chip = findAll(wrap, (n) => n.name === 'Button')[0];
    const state = findAll(chip, (n) => n.name === 'Span')[0];
    const row = (label_assignments: Json[] | undefined) => ({ row: { id: 9, label_assignments } });
    const la = (extra: Json = {}): Json => ({ label_id: 3, slug: 'new', name: '신상', color: '#FF5733', is_active: true, period_status: 'active', ...extra });

    /**
     * @scenario case=list_row_labels
     * @effects admin_list_row_shows_all_attached_labels
     */
    it('붙은 라벨이 있을 때만 줄이 생기고, 라벨마다 뱃지 하나가 그 색으로 보인다', () => {
        expect(ev(wrap.if, base(row([])))).toBe(false);
        expect(ev(wrap.if, base(row(undefined)))).toBe(false);
        expect(ev(wrap.if, base(row([la()])))).toBe(true);
        expect(ev(chip.iteration.source, base(row([la(), la({ label_id: 4 })])))).toHaveLength(2);
        const badge = findAll(chip, (n) => n.name === 'Badge')[0];
        expect(ev(badge.props.customColor, base({ la: la() }))).toBe('#FF5733');
        expect(ev(badge.props.customColor, base({ la: la({ color: null }) }))).toBe('#6B7280');
        expect(ev(badge.text, base({ la: la() }))).toBe('신상');
    });

    /**
     * @scenario case=list_row_labels
     * @effects admin_list_row_shows_all_attached_labels
     */
    it('지금 보이지 않는 라벨은 상태가 붙는다 — 꺼짐이 기간보다 앞선다', () => {
        expect(ev(state.if, base({ la: la() }))).toBe(false);
        expect(ev(state.text, base({ la: la({ period_status: 'scheduled' }) }))).toContain('labels.period_scheduled');
        expect(ev(state.text, base({ la: la({ period_status: 'ended' }) }))).toContain('labels.period_ended');
        expect(ev(state.text, base({ la: la({ is_active: false, period_status: 'scheduled' }) }))).toContain('labels.inactive');
        expect(ev(state.if, base({ la: la({ is_active: false }) }))).toBe(true);
    });

    /**
     * @scenario case=list_row_labels
     * @effects admin_list_row_label_adds_to_filter
     */
    it('누르면 그 라벨이 라벨 조건에 더해져 바로 거른다 — 이미 있으면 그대로, 예전 label_id 주소도 이어받는다', () => {
        const click = (query: Json, local: Json = { filter: {}, visibleFilters: ['label'], showDetailFilter: false }) => {
            const st: RunState = { local, global: {} };
            const log = run(actionsFor(chip, 'click'), st, { query, la: la() });

            return { st, log };
        };
        const first = click({});
        expect(first.st.local.filter.labelIds).toEqual(['3']);
        expect(first.log.navigations[0]).toEqual({ path: '/admin/ecommerce/products', query: { page: 1, label_ids: ['3'], label_id: null } });
        // 펼쳐 둔 옵션 행 상태를 비운 뒤 이동한다(검색과 같은 진입 순서)
        expect(JSON.stringify(actionsFor(chip, 'click'))).toContain('{"actionRef":"resetExpandedOptionState"}');

        expect(click({ 'label_ids[]': ['1'] }).log.navigations[0].query.label_ids).toEqual(['1', '3']);
        expect(click({ 'label_ids[]': '1' }).log.navigations[0].query.label_ids).toEqual(['1', '3']);
        expect(click({ label_id: '20' }).log.navigations[0].query.label_ids).toEqual(['20', '3']);
        expect(click({ 'label_ids[]': ['3', '1'] }).log.navigations[0].query.label_ids).toEqual(['3', '1']);
        const ten = Array.from({ length: 10 }, (_, i) => String(i + 10));
        expect(click({ 'label_ids[]': ten }).log.navigations[0].query.label_ids).toEqual(ten);

        // 라벨 조건이 상세 검색에 있으면 상세 검색을 펼쳐 더해진 조건이 보이게 한다
        expect(click({}, { filter: {}, visibleFilters: [], showDetailFilter: false }).st.local.showDetailFilter).toBe(true);
        expect(click({}).st.local.showDetailFilter).toBe(false);
        expect(ev(chip.props['aria-pressed'], base({ la: la(), query: { 'label_ids[]': ['3'] } }))).toBe(true);
        expect(ev(chip.props['aria-label'], base({ la: la() }))).toContain('table.label_filter');
    });
});

describe('일괄 라벨 단추와 창', () => {
    const button = byId(root, 'bulk_label_button');
    const apply = byId(modal, 'bulk_label_apply');
    const chip = findAll(modal, (n) => n.name === 'ChipCheckbox')[0];

    // @scenario case=screen_open
    // @effects bulk_label_button_gate
    it('[라벨] 은 고른 상품과 수정 권한이 있어야 열리고, 대상과 처음 값을 담는다', () => {
        const locked = (selectedItems: number[], can: boolean) => ev(button.props.disabled, base({ _local: { selectedItems }, products: { data: { abilities: { can_update: can } } } }));
        expect([locked([], true), locked([1], false), locked([1], true)]).toEqual([true, true, false]);

        const state: RunState = { local: { selectedItems: [5, 6] }, global: { bulkLabel: { ids: [1], label_ids: [9] } } };
        const log = run(actionsFor(button, 'click'), state);
        expect(log.modals).toEqual([{ op: 'open', target: 'modal_bulk_label' }]);
        expect(state.global.bulkLabel).toEqual({ ids: [5, 6], action: 'attach', label_ids: [], start_date: null, end_date: null, preset: 'permanent' });

        // 이미 담아 둔 조건이 있으면 다시 열어도 고른 값이 남는다(대상만 지금 체크로 바뀐다)
        const kept: RunState = { local: { selectedItems: [7] }, global: { bulkLabel: { ids: [1], action: 'detach', label_ids: [9] }, bulkLabelCondition: '신상 떼기' } };
        run(actionsFor(button, 'click'), kept);
        expect(kept.global.bulkLabel).toEqual({ ids: [7], action: 'detach', label_ids: [9] });
    });

    // @scenario case=screen_choose
    // @effects bulk_label_choice_rules
    it('라벨은 10개까지 고르고, 탭을 바꿔도 고른 라벨이 남으며 떼기에는 기간이 없다', () => {
        const ten = Array.from({ length: 10 }, (_, i) => i + 10);
        const item = (label_ids: number[]) => ({ ...g({ label_ids }), label: labels.data.data[0] });
        expect(ev(chip.props.disabled, item(ten))).toBe(true);
        expect(ev(chip.props.disabled, item([...ten.slice(1), 1]))).toBe(false);
        expect(ev(chip.props.disabled, item(ten.slice(1)))).toBe(false);

        const state: RunState = { local: {}, global: { bulkLabel: { ids: [5], action: 'attach', label_ids: [2] } } };
        run(actionsFor(chip, 'change'), state, { label: labels.data.data[0] });
        expect(state.global.bulkLabel.label_ids).toEqual([2, 1]);
        run(actionsFor(chip, 'change'), state, { label: labels.data.data[1] });
        expect(state.global.bulkLabel.label_ids).toEqual([1]);

        run(actionsFor(byId(modal, 'bulk_label_tabs'), 'onTabChange'), state, { $args: ['detach'] });
        expect(state.global.bulkLabel).toMatchObject({ action: 'detach', label_ids: [1], ids: [5] });
        expect(ev(byId(modal, 'bulk_label_period').if, base({ _global: state.global }))).toBe(false);
        expect(ev(byId(modal, 'bulk_label_period').if, g({ action: 'attach' }))).toBe(true);
    });

    // @scenario case=screen_period
    // @effects bulk_label_period_presets
    it('빠른 기간 4종 — 오늘부터 n일, 상시는 비운다. 날짜를 직접 고치면 빠른 기간 표시가 풀린다', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-17T03:00:00Z'));
        let global: Json = { bulkLabel: { ids: [5], label_ids: [1], start_date: '2020-01-01' } };
        (window as any).G7Core = { state: { getGlobal: () => global, setGlobal: (p: Json) => { global = { ...global, ...p }; }, get: () => global } };
        const period = (preset: string) => {
            setBulkLabelPeriodHandler({ handler: 'x', params: { preset } }, {});

            return [global.bulkLabel.start_date, global.bulkLabel.end_date, global.bulkLabel.preset];
        };
        expect(period('7d')).toEqual(['2026-12-17', '2026-12-24', '7d']);
        expect(period('14d')).toEqual(['2026-12-17', '2026-12-31', '14d']);
        expect(period('30d')).toEqual(['2026-12-17', '2027-01-16', '30d']);
        expect(period('permanent')).toEqual([null, null, 'permanent']);
        expect(period('nope')).toEqual([null, null, 'permanent']);
        expect(global.bulkLabel.ids).toEqual([5]);
        expect((handlerMap as Json).setBulkLabelPeriod).toBe(setBulkLabelPeriodHandler);

        const state: RunState = { local: {}, global: { bulkLabel: { preset: '7d', start_date: '2026-12-17', end_date: '2026-12-24' } } };
        run(actionsFor(byId(modal, 'bulk_label_end'), 'change'), state, { $event: { target: { value: '2026-12-20' } } });
        expect(state.global.bulkLabel).toEqual({ preset: null, start_date: '2026-12-17', end_date: '2026-12-20' });
    });

    // @scenario case=screen_apply
    // @effects bulk_label_condition_only
    it('창의 [변경] 은 아무것도 보내지 않고 조건만 담아 닫는다. 목록 단추 옆에 그 조건이 보인다', () => {
        const pick = (bulkLabel: Json) => {
            const state: RunState = { local: {}, global: { bulkLabel } };
            const log = run(actionsFor(apply, 'click'), state, { product_labels: labels }, newLog(), () => ({ ok: true }));

            return { state, log };
        };
        const attach = pick({ ids: [5, 6], action: 'attach', label_ids: [1, 2], start_date: '2026-12-17', end_date: '2027-01-16', preset: '30d' });
        expect(attach.log.requests).toEqual([]);
        expect(attach.log.modals).toEqual([{ op: 'close' }]);
        expect(attach.state.global.bulkLabelCondition).toContain('bulk_label.condition_attach');
        expect(attach.state.global.bulkLabelCondition).toContain('신상, 특가');
        expect(attach.state.global.bulkLabelCondition).toContain('2026-12-17 ~ 2027-01-16');
        // 상시 — 기간 대신 「상시」
        expect(pick({ ids: [5], action: 'attach', label_ids: [1], start_date: null, end_date: null }).state.global.bulkLabelCondition).toContain('bulk_label.always');
        // 떼기 — 기간을 싣지 않는다
        const detach = pick({ ids: [5], action: 'detach', label_ids: [2], start_date: '2026-12-17' }).state.global.bulkLabelCondition;
        expect(detach).toContain('bulk_label.condition_detach');
        expect(detach).not.toContain('2026-12-17');
        // 다 빼고 [변경] — 조건을 지운다(이미 담은 조건이 있을 때만 누를 수 있다)
        expect(pick({ ids: [5], action: 'attach', label_ids: [] }).state.global.bulkLabelCondition).toBeNull();
        expect(ev(apply.props.disabled, g({ label_ids: [] }))).toBe(true);
        expect(ev(apply.props.disabled, base({ _global: { bulkLabel: { label_ids: [] }, bulkLabelCondition: 'x' } }))).toBe(false);
        expect(ev(apply.props.disabled, g({ label_ids: [1] }))).toBe(false);

        const shown = byId(root, 'bulk_label_condition_label');
        expect(ev(shown.if, base({ _global: { bulkLabelCondition: '신상 붙이기 (상시)' } }))).toBe(true);
        expect(ev(shown.if, base())).toBe(false);
    });

    // @scenario case=screen_bulk_apply
    // @effects bulk_label_confirmed_with_bulk_apply
    it('[일괄 적용] 확인 창의 일괄 변경 조건에 라벨 변경이 보인다', () => {
        const li = findAll(confirmModal, (n) => String(n.text ?? '').includes('bulk_confirm.label_change'))[0];
        expect(li).toBeDefined();
        expect(ev(li.if, base({ _global: { bulkLabelCondition: '신상 붙이기 (상시)' } }))).toBe(true);
        expect(ev(li.if, base())).toBe(false);
    });

    // @scenario case=screen_choose
    // @effects bulk_label_choice_rules
    it('창의 모든 식이 엔진 평가기로 읽힌다', () => {
        const walk = (n: unknown): void => {
            if (typeof n === 'string') {
                const t = n.trim();
                if (t.startsWith('{{') && t.endsWith('}}') && t.indexOf('{{', 2) === -1) expect(() => parseToAstCached(t.slice(2, -2).replace(/^raw:/, '')), t).not.toThrow();
            } else if (n && typeof n === 'object') Object.values(n).forEach(walk);
        };
        walk(modal);
    });
});
