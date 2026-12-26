/**
 * @file admin-personal-payment-list.test.tsx
 * @description 관리자 개인결제 목록의 배선을 굽힌 레이아웃 JSON 으로 잰다.
 *
 * 화면은 주문 목록과 같은 수준이다 — 조건 ↔ URL 쿼리, 동적 결제수단 칩, 정렬·쪽 크기, 행 메뉴의 상태별 노출,
 * 빈·오류 상태, 검색편집·열 선택, 검색 프리셋, 회원 드롭다운, 선택·일괄 동작(미리보기 → 확인 → 실행 → 결과), 내보내기.
 * 식(`{{…}}`)은 렌더 없이 같은 문맥 값을 넣어 평가해 「무엇이 보이고 무엇이 나가는지」를 잰다.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import { asArray, actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import list from '../../../layouts/admin/admin_ecommerce_personal_payment.json';
import filterSection from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_partial_filter_section.json';
import bulkSection from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_partial_bulk_action_section.json';
import datagrid from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_partial_datagrid.json';
import bulkConfirm from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_modal_bulk_confirm.json';
import bulkResult from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_modal_bulk_result.json';
import rowAction from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_modal_row_action.json';
import presetSave from '../../../layouts/admin/partials/admin_ecommerce_personal_payment/_modal_preset_save.json';

const MODULE = resolve(__dirname, '../../../..');
const LAYOUT_DIR = resolve(MODULE, 'resources/layouts/admin');
const PARTIAL_DIR = resolve(LAYOUT_DIR, 'partials/admin_ecommerce_personal_payment');
const LANG_KO = resolve(MODULE, 'resources/lang/partial/ko/admin/personal_payment.json');
const LANG_EN = resolve(MODULE, 'resources/lang/partial/en/admin/personal_payment.json');
const LANG_JA = resolve(MODULE, '../../../lang-packs/_bundled/g7-module-sirsoft-ecommerce-ja/frontend/partial/admin/personal_payment.json');

type AnyNode = Record<string, any>;

/** 트리 전체(객체·배열)를 돌며 조건에 맞는 객체를 모은다. */
function findAll(node: unknown, pred: (n: AnyNode) => boolean, out: AnyNode[] = []): AnyNode[] {
    if (Array.isArray(node)) {
        node.forEach((c) => findAll(c, pred, out));
    } else if (node && typeof node === 'object') {
        const n = node as AnyNode;
        if (pred(n)) out.push(n);
        Object.values(n).forEach((v) => findAll(v, pred, out));
    }
    return out;
}

const byId = (root: unknown, id: string) => findAll(root, (n) => n.id === id)[0];

/** `{{식}}` 하나를 주어진 문맥으로 평가한다 ($t 는 키를, $localized 는 ko 값을 돌려준다). */
function evaluate(expr: string, ctx: Record<string, unknown>): any {
    const body = expr.trim().replace(/^\{\{(?:raw:)?/, '').replace(/\}\}$/, '');
    const scope = { $t: (k: string) => k, $localized: (v: any) => (v && typeof v === 'object' ? v.ko : v), ...ctx };
    // eslint-disable-next-line no-new-func
    return new Function(...Object.keys(scope), `return (${body});`)(...Object.values(scope));
}

const computedOf = (name: string) => (list as AnyNode).computed[name] as string;

const row = (status: string, abilities: Record<string, boolean>, extra: Record<string, unknown> = {}) => ({
    id: 1,
    payment_number: 'PP20261220-0001',
    status,
    title: '추가 배송비',
    abilities,
    edit_block_reason: null,
    ...extra,
});

describe('관리자 개인결제 목록 — 데이터 소스와 조건 ↔ 쿼리', () => {
    const ds = (list as AnyNode).data_sources.find((d: AnyNode) => d.id === 'personal_payments');

    // @scenario surface=data_source
    // @effects list_reads_admin_api_with_query_filters
    it('목록 API 를 부르고 쿼리의 조건 15개를 그대로 싣는다', () => {
        expect(ds.endpoint).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments');
        expect(Object.keys(ds.params).sort()).toEqual(
            ['page', 'per_page', 'sort', 'search_field', 'search_keyword', 'date_type', 'start_date', 'end_date', 'status', 'payment_method', 'min_amount', 'max_amount', 'user_uuid', 'order_link', 'recipient_type'].sort(),
        );
        expect(ds.params.status).toBe("{{query['status[]']}}");
        expect(ds.params.sort).toBe("{{query.sort || 'created_at_desc'}}");
        expect((list as AnyNode).permissions).toEqual(['sirsoft-ecommerce.personal-payments.read']);
    });

    // @scenario surface=data_source
    // @effects list_reads_admin_api_with_query_filters
    it('검색 액션이 입력 칸 값을 쿼리로 내보내고 빈 값은 빼며 쪽을 1로 되돌린다', () => {
        const nav = (list as AnyNode).named_actions.searchPersonalPayments;
        const q = nav.params.query;
        expect(nav.params.path).toBe('/admin/ecommerce/personal-payment');
        const filter = { searchField: 'payment_number', searchKeyword: 'PP1', dateType: 'paid_at', startDate: '2026-12-01', endDate: '', status: ['pending'], paymentMethods: [], minAmount: '', maxAmount: '', userUuid: 'u-1', orderLink: 'linked', recipientType: '' };
        const out = Object.fromEntries(Object.entries(q).map(([k, v]) => [k, typeof v === 'string' ? evaluate(v, { _local: { filter } }) : v]));
        expect(out.page).toBe(1);
        expect(out.search_field).toBe('payment_number');
        expect(out.search_keyword).toBe('PP1');
        expect(out.date_type).toBe('paid_at');
        expect(out.start_date).toBe('2026-12-01');
        expect(out.end_date).toBeNull();
        expect(out['status[]']).toEqual(['pending']);
        expect(out['payment_method[]']).toBeNull();
        expect(out.user_uuid).toBe('u-1');
        expect(out.order_link).toBe('linked');
        expect(out.recipient_type).toBeNull();
    });

    // @scenario surface=data_source
    // @effects list_reads_admin_api_with_query_filters
    it('진입할 때 입력 칸을 주소의 조건으로 채운다', () => {
        const init = asArray((list as AnyNode).init_actions).find((a: AnyNode) => a.handler === 'setState');
        const f = init.params._local.filter;
        const query = { 'status[]': 'paid', 'payment_method[]': ['card', 'vbank'], user_uuid: 'u-9', order_link: 'unlinked' };
        expect(evaluate(f.status, { query })).toEqual(['paid']);
        expect(evaluate(f.paymentMethods, { query })).toEqual(['card', 'vbank']);
        expect(evaluate(f.userUuid, { query })).toBe('u-9');
        expect(evaluate(f.orderLink, { query })).toBe('unlinked');
    });
});

describe('결제수단 칩·상태 칩', () => {
    // @scenario surface=filter
    // @effects payment_method_chips_follow_order_settings
    it('결제수단 칩은 목록 응답 meta.payment_methods 를 그대로 쓴다 — 서버가 고객 선택 가능 수단 전부(꺼진 수단 포함)를 싣는다', () => {
        const methods = [
            { id: 'card', name: '신용카드', is_active: true },
            { id: 'vbank', name: '가상계좌', is_active: false },
            { id: 'tosspay', name: '토스페이', is_active: true },
        ];
        const chips = evaluate(computedOf('paymentMethodChips'), { personal_payments: { data: { meta: { payment_methods: methods } } } });
        expect(chips).toEqual(methods);
        // 골격의 kakao/naver 박힘이 사라졌다
        expect(JSON.stringify(filterSection)).not.toMatch(/kakao_pay|naver_pay/);
    });

    // @scenario surface=filter
    // @effects payment_method_chips_readable_with_personal_payment_permission
    it('칩 출처가 설정 권한 게이트(쇼핑몰 설정 API)가 아니다 — 개인결제 조회 권한만으로 칩·빈 안내가 그려진다', () => {
        const ids = (list as AnyNode).data_sources.map((d: AnyNode) => d.id);
        expect(ids).not.toContain('ecommerce_settings');
        expect(JSON.stringify(list)).not.toContain('/api/modules/sirsoft-ecommerce/admin/settings');
        expect(computedOf('paymentMethodChips')).not.toContain('ecommerce_settings');
        // TagInput 선택지 — 꺼진 수단은 이름 뒤에 「(꺼짐)」·회색(gray), 켜진 수단은 파랑(blue), 값은 id.
        // 순서는 응답 그대로다 — 켜진 수단 먼저 정렬은 서버(PersonalPaymentMethodPolicy::listFilterOptions) 한 곳에서 한다
        const options = evaluate(computedOf('paymentMethodOptions'), {
            personal_payments: { data: { meta: { payment_methods: [{ id: 'card', name: '신용카드', is_active: true }, { id: 'dbank', name: '무통장입금', is_active: false }] } } },
            _local: { filter: { paymentMethods: [] } },
        });
        expect(options).toEqual([
            { value: 'card', label: '신용카드', variant: 'blue' },
            { value: 'dbank', label: '무통장입금 sirsoft-ecommerce.admin.personal_payment.filter.payment_method_inactive', variant: 'gray' },
        ]);
        // 목록 응답 전 — URL 에서 되읽은 값만큼 「…」 태그, 입력 잠금
        expect(evaluate(computedOf('paymentMethodOptions'), { personal_payments: undefined, _local: { filter: { paymentMethods: ['card'] } } })).toEqual([{ value: 'card', label: '…' }]);
        const tag = byId(filterSection, 'payment_method_tag_input');
        expect(evaluate(tag.props.disabled, { personal_payments: undefined })).toBe(true);
        expect(evaluate(tag.props.disabled, { personal_payments: { data: { meta: { payment_methods: [] } } } })).toBe(false);
        expect(tag.props.noOptionsMessage).toBe('$t:sirsoft-ecommerce.admin.personal_payment.filter.payment_method_no_options');
    });

    // @scenario surface=filter
    // @effects payment_method_chips_follow_order_settings
    it('결제수단 필터는 체크박스 나열이 아니라 TagInput 다중 선택이고, 고르면 filter.paymentMethods 에 id 배열로 담긴다', () => {
        const row = byId(filterSection, 'payment_method_filter_row');
        const checkboxes = findAll(row, (n) => n.props?.type === 'checkbox');
        // 남은 체크박스는 검색편집 모드의 「기본 필터에 보이기」 하나뿐
        expect(checkboxes.length).toBe(1);
        expect(findAll(row, (n) => typeof n.iteration?.source === 'string' && n.iteration.source.includes('paymentMethod'))).toHaveLength(0);
        const tag = byId(row, 'payment_method_tag_input');
        expect(tag.name).toBe('TagInput');
        expect(tag.props.isMulti).toBe(true);
        expect(evaluate(tag.props.value, { _local: { filter: { paymentMethods: ['card'] } } })).toEqual(['card']);
        const change = tag.actions.find((a: AnyNode) => a.type === 'change');
        expect(change.handler).toBe('setState');
        expect(evaluate(change.params['filter.paymentMethods'], { $event: { target: { value: ['card', 'vbank'] } } })).toEqual(['card', 'vbank']);
        expect(evaluate(change.params['filter.paymentMethods'], { $event: { target: { value: null } } })).toEqual([]);
    });

    // @scenario surface=filter
    // @effects status_chips_show_server_counts
    it('상태 칩 일곱 + 전체 칩이 서버 상태별 건수를 보인다', () => {
        const chip = findAll(filterSection, (n) => n.id === 'status_chip_{{statusChip.value}}')[0];
        const statuses = evaluate(`{{${chip.iteration.source}}}`, {}).map((s: AnyNode) => s.value);
        expect(statuses).toEqual(['pending', 'waiting_deposit', 'paid', 'partial_refunded', 'refunded', 'expired', 'cancelled']);
        expect(chip.props.label).toContain('status_counts?.[statusChip.value]');
        expect(byId(filterSection, 'status_chip_all').props.label).toContain('status_counts?.all');
    });
});

describe('검색편집·열 선택', () => {
    const rowsBySlot = (visibleFilters: string[]) =>
        Object.fromEntries(
            findAll(filterSection, (n) => typeof n.slot === 'string' && n.slot.includes('visibleFilters')).map((n) => [n.id, evaluate(n.slot, { _local: { visibleFilters } })]),
        );

    // @scenario surface=filter_visibility
    // @effects hidden_filters_move_to_detail_slot
    it('기본 보이는 칸은 상태·결제수단·기간이고 숨긴 칸은 상세 필터 슬롯으로 간다', () => {
        const defaults = findAll(filterSection, (n) => n.name === 'FilterVisibilitySelector')[0];
        expect(defaults.props.id).toBe('admin_ecommerce_personal_payment_filters');
        expect(defaults.props.defaultFilters).toEqual(['searchField', 'searchKeyword', 'status', 'paymentMethod', 'date']);
        const slots = rowsBySlot(defaults.props.defaultFilters);
        expect(slots).toEqual({
            date_filter_row: 'basic_filters',
            status_filter_row: 'basic_filters',
            payment_method_filter_row: 'basic_filters',
            amount_filter_row: 'detail_filters',
            member_filter_row: 'detail_filters',
            order_link_filter_row: 'detail_filters',
            recipient_type_filter_row: 'detail_filters',
        });
        // 상세 필터 슬롯은 상세검색을 펼쳤을 때만 그려진다
        expect(byId(filterSection, 'detail_filter_wrapper').if).toBe('{{_local.showDetailFilter}}');
    });

    // @scenario surface=column_selector
    // @effects grid_renders_only_visible_columns
    it('열 선택기의 열·기본 열이 표의 열·초기 상태와 같고 표는 고른 열만 그린다', () => {
        const selector = findAll(filterSection, (n) => n.name === 'ColumnSelector')[0];
        const grid = findAll(datagrid, (n) => n.name === 'DataGrid')[0];
        const gridFields = (grid.columns ?? grid.props.columns).map((c: AnyNode) => c.field);
        expect(selector.props.columns.map((c: AnyNode) => c.field).sort()).toEqual([...gridFields].sort());
        expect(selector.props.defaultColumns).toEqual((list as AnyNode).initLocal.visibleColumns);
        for (const extra of ['refunded_amount', 'pg_provider', 'transaction_id', 'creator', 'tax_type', 'mileage_used', 'mileage_earn']) {
            expect(gridFields).toContain(extra);
            expect(selector.props.defaultColumns).not.toContain(extra);
        }
        expect(grid.props.visibleColumns).toBe('{{_local.visibleColumns || []}}');
    });
});

describe('정렬·쪽 크기·빈/오류 상태', () => {
    // @scenario surface=table_header
    // @effects sort_and_per_page_write_query
    it('정렬 다섯·쪽 크기 넷이 주소로 나가고 쪽을 1로 되돌린다', () => {
        const sort = byId(datagrid, 'sort_select');
        expect(sort.props.options.map((o: AnyNode) => o.value)).toEqual(['created_at_desc', 'created_at_asc', 'amount_desc', 'amount_asc', 'expires_at_asc']);
        const sortNav = findAll(actionsOf(sort), (n) => n.handler === 'navigate')[0];
        expect(sortNav.params.query).toEqual({ sort: '{{$event.target.value}}', page: 1 });
        const per = byId(datagrid, 'per_page_select');
        expect(per.props.options.map((o: AnyNode) => o.value)).toEqual(['10', '20', '50', '100']);
        expect(findAll(actionsOf(per), (n) => n.handler === 'navigate')[0].params.query).toEqual({ per_page: '{{$event.target.value}}', page: 1 });
    });

    // @scenario surface=table_body
    // @effects empty_and_error_states
    it('받기 전엔 빈 안내가 없고, 조건이 있으면 「조건에 맞는 건 없음」, 없으면 「아직 없음」', () => {
        const grid = findAll(datagrid, (n) => n.name === 'DataGrid')[0];
        const empty = (ctx: Record<string, unknown>) => evaluate(grid.props.emptyMessage, ctx);
        expect(empty({ personal_payments: undefined, query: {} })).toBe('');
        expect(empty({ personal_payments: { data: { data: [] } }, query: {} })).toBe('sirsoft-ecommerce.admin.personal_payment.table.empty');
        expect(empty({ personal_payments: { data: { data: [] } }, query: { search_keyword: 'x' } })).toBe('sirsoft-ecommerce.admin.personal_payment.table.empty_filtered');
        const ds = (list as AnyNode).data_sources.find((d: AnyNode) => d.id === 'personal_payments');
        expect(JSON.stringify(ds.errorHandling)).toContain('showErrorPage');
    });
});

describe('행 메뉴 (작업 메뉴 8항목)', () => {
    const menu = findAll(datagrid, (n) => n.name === 'ActionMenu' && Array.isArray(n.props?.items) && n.props.items.some((i: AnyNode) => i.id === 'extend'))[0];
    const visibleIds = (r: AnyNode) => menu.props.items.filter((i: AnyNode) => i.if === undefined || evaluate(i.if, { row: r })).map((i: AnyNode) => i.id);

    // @scenario surface=row_menu
    // @effects row_menu_follows_row_abilities
    it('결제 대기 건은 여덟 항목, 결제 완료 건은 상세·수정(잠김)·복제만', () => {
        const pending = row('pending', { can_edit: true, can_copy: true, can_send: true, can_copy_link: true, can_extend: true, can_cancel: true, can_delete: true });
        expect(visibleIds(pending)).toEqual(['view_detail', 'edit', 'copy', 'copy_link', 'send', 'extend', 'cancel', 'delete']);
        const paid = row('paid', { can_edit: false, can_copy: true, can_send: false, can_copy_link: false, can_extend: false, can_cancel: false, can_delete: false }, { edit_block_reason: 'status_paid' });
        expect(visibleIds(paid)).toEqual(['view_detail', 'edit', 'copy']);
        const edit = menu.props.items.find((i: AnyNode) => i.id === 'edit');
        expect(evaluate(edit.disabled, { row: paid })).toBe(true);
        expect(evaluate(edit.disabledReason, { row: paid })).toBe('sirsoft-ecommerce.admin.personal_payment.common.edit_block_reason.status_paid');
        // 조회만 가진 운영자 — 수정·복제도 없다
        expect(visibleIds(row('pending', { can_copy: false }))).toEqual(['view_detail']);
    });

    // @scenario surface=row_menu
    // @effects row_menu_follows_row_abilities
    it('항목별 이동·호출 — 수정·복제·보내기 주소, 링크 복사는 상세를 받아 복사, 취소·삭제·연장은 확인 창', () => {
        const cases = findAll(actionsOf(menu), (n) => n.handler === 'switch')[0].cases;
        expect(findAll(cases.edit, (n) => n.handler === 'navigate')[0].params.path).toBe('/admin/ecommerce/personal-payment/{{row.payment_number}}/edit');
        expect(findAll(cases.copy, (n) => n.handler === 'navigate')[0].params.query).toEqual({ copy: '{{row.payment_number}}' });
        expect(findAll(cases.send, (n) => n.handler === 'navigate')[0].params.query).toEqual({ open: 'send' });
        const copyLink = findAll(cases.copy_link, (n) => n.handler === 'apiCall')[0];
        expect(copyLink.target).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments/{{row.payment_number}}');
        expect(JSON.stringify(copyLink.onSuccess)).toContain('sirsoft-ecommerce.copyToClipboard');
        for (const a of ['extend', 'cancel', 'delete']) {
            expect(findAll(cases[a], (n) => n.handler === 'openModal')[0].target).toBe('modal_pp_row_action');
        }
    });

    // @scenario surface=row_menu
    // @effects row_actions_call_their_endpoints
    it('확인 창이 동작별 API 를 부른다 — 연장은 한 건짜리 일괄 연장', () => {
        const sw = findAll(rowAction, (n) => n.handler === 'switch')[0].cases;
        expect(findAll(sw.cancel, (n) => n.handler === 'apiCall')[0]).toMatchObject({ target: '/api/modules/sirsoft-ecommerce/admin/personal-payments/{{_global.ppRowAction?.payment_number}}/cancel', params: { method: 'POST' } });
        expect(findAll(sw.delete, (n) => n.handler === 'apiCall')[0].params.method).toBe('DELETE');
        const ext = findAll(sw.extend, (n) => n.handler === 'apiCall')[0];
        expect(ext.target).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments/bulk/extend');
        expect(evaluate(ext.params.body.expires_at, { _global: { ppRowAction: { expires_date: '2026-12-31', expires_time: '18:00' } } })).toBe('2026-12-31 18:00');
    });
});

describe('검색 프리셋·회원 드롭다운', () => {
    // @scenario surface=preset
    // @effects presets_are_scoped_to_personal_payments
    it('프리셋 받기·저장이 대상 화면 personal_payments 를 쓰고 이 화면의 조건을 남긴다', () => {
        const ds = (list as AnyNode).data_sources.find((d: AnyNode) => d.id === 'presets');
        expect(ds.params).toEqual({ target_screen: 'personal_payments' });
        const save = findAll(presetSave, (n) => n.handler === 'apiCall')[0];
        expect(save.params.body.target_screen).toBe('personal_payments');
        expect(Object.keys(save.params.body.conditions)).toEqual(['searchField', 'searchKeyword', 'dateType', 'startDate', 'endDate', 'dateQuick', 'status', 'paymentMethods', 'minAmount', 'maxAmount', 'userUuid', 'orderLink', 'recipientType']);
        // 프리셋 버튼은 조건을 통째로 갈아끼운다(병합하지 않음)
        const presetNav = findAll(filterSection, (n) => n.handler === 'navigate' && n.params?.query?.preset_id)[0];
        expect(presetNav.params.mergeQuery).toBe(false);
        // 관리 창·저장 창이 레이아웃에 실려 있다
        const modals = (list as AnyNode).modals.map((m: AnyNode) => m.partial);
        for (const name of ['_modal_preset_manage', '_modal_preset_save', '_modal_preset_edit', '_modal_preset_delete_confirm']) {
            expect(modals).toContain(`partials/admin_ecommerce_personal_payment/${name}.json`);
        }
    });

    // @scenario surface=preset
    // @effects preset_manage_add_new_saves_current_conditions
    it('관리 창을 여는 두 버튼이 지금 조건을 _global.savingPresetConditions 에 담는다 — 관리 창 [새로 추가] 가 그 값을 저장한다', () => {
        for (const [root, id] of [[filterSection, 'preset_manage_button'], [list, 'mobile_preset_manage_button']] as const) {
            const acts = findAll(actionsOf(byId(root, id)), (n) => typeof n.handler === 'string');
            const setIdx = acts.findIndex((a) => a.handler === 'setState' && a.params?.target === 'global' && a.params?.savingPresetConditions === '{{_local.filter}}');
            const openIdx = acts.findIndex((a) => a.handler === 'openModal' && a.target === 'modal_preset_manage');
            expect(setIdx, id).toBeGreaterThanOrEqual(0);
            expect(openIdx, id).toBeGreaterThan(setIdx);
        }
        // [새로 추가] 는 저장 창을 열고, 저장 창은 _global.savingPresetConditions 를 조건으로 보낸다
        const manage = JSON.parse(readFileSync(resolve(PARTIAL_DIR, '_modal_preset_manage.json'), 'utf-8'));
        expect(findAll(manage, (n) => n.handler === 'openModal' && n.target === 'modal_preset_save').length).toBe(1);
        const save = findAll(presetSave, (n) => n.handler === 'apiCall')[0];
        expect(evaluate(save.params.body.conditions.status, { _global: { savingPresetConditions: { status: ['paid'] } } })).toEqual(['paid']);
    });

    // @scenario surface=member_filter
    // @effects member_dropdown_searches_core_users_api
    it('회원 드롭다운이 코어 회원 검색을 300ms 묶어 부르고 uuid 로 거른다', () => {
        const dd = byId(filterSection, 'member_searchable_dropdown');
        const call = findAll(actionsOf(dd), (n) => n.handler === 'apiCall')[0];
        expect(call.target).toBe('/api/admin/users/search');
        expect(call.debounce).toBe(300);
        expect(call.params.query).toEqual({ keyword: '{{$args[0]}}' });
        expect(evaluate(call.if, { $args: ['  '] })).toBe(false);
        const change = findAll(actionsOf(dd), (n) => n.handler === 'setState' && n.params?.['filter.userUuid'])[0];
        expect(change.params['filter.userUuid']).toBe('{{$args[0]}}');
    });
});

describe('선택·일괄 동작', () => {
    // @scenario surface=selection
    // @effects selection_maps_ids_to_payment_numbers
    it('표는 행 id 로 고르고, 일괄 API 로는 그 쪽 행의 결제번호를 보낸다', () => {
        const grid = findAll(datagrid, (n) => n.name === 'DataGrid')[0];
        expect(grid.props.selectable).toBe(true);
        expect(grid.props.idField).toBe('id');
        expect(findAll(actionsOf(grid), (n) => n.event === 'onSelectionChange')[0].params).toMatchObject({ selectedItems: '{{$args[0]}}' });
        const numbers = evaluate(computedOf('selectedPaymentNumbers'), {
            personal_payments: { data: { data: [{ id: 1, payment_number: 'PP-1' }, { id: 2, payment_number: 'PP-2' }, { id: 3, payment_number: 'PP-3' }] } },
            _local: { selectedItems: [1, 3] },
        });
        expect(numbers).toEqual(['PP-1', 'PP-3']);
    });

    // @scenario surface=selection
    // @effects select_all_selects_current_page_rows
    it('「전체 선택」 은 지금 쪽의 행 전부를 고르고, 그 쪽 결제번호 전부가 일괄 대상이 된다', () => {
        const grid = findAll(datagrid, (n) => n.name === 'DataGrid')[0];
        // 머리 체크칸(전체 선택)은 표가 그리는 것이고 범위는 지금 쪽이다 — 다른 쪽에 남은 선택은 표가 버린다
        expect(grid.props.selectable).toBe(true);
        expect(grid.props.selectionScope).toBe('page');
        const rows = [{ id: 11, payment_number: 'PP-11' }, { id: 12, payment_number: 'PP-12' }, { id: 13, payment_number: 'PP-13' }];
        expect(evaluate(grid.props.data, { personal_payments: { data: { data: rows } } })).toEqual(rows);
        // 전체 선택 → 표가 그 쪽 행 id 전부를 onSelectionChange 로 올린다 → 지역 상태 selectedItems
        const change = findAll(actionsOf(grid), (n) => n.event === 'onSelectionChange')[0];
        const allIds = rows.map((r) => r.id);
        const selectedItems = evaluate(change.params.selectedItems, { $args: [allIds] });
        expect(selectedItems).toEqual([11, 12, 13]);
        // 표의 체크 상태(selectedIds)가 그 값을 되읽어 머리 체크칸이 켜진다
        expect(evaluate(grid.props.selectedIds, { _local: { selectedItems } })).toEqual([11, 12, 13]);
        const ctx = { personal_payments: { data: { data: rows } }, _local: { selectedItems, bulkAction: 'cancel' } };
        expect(evaluate(computedOf('selectedPaymentNumbers'), ctx)).toEqual(['PP-11', 'PP-12', 'PP-13']);
        expect(evaluate(computedOf('bulkApplyDisabled'), ctx)).toBe(false);
        // 전체 해제 → 빈 선택, 적용 잠김
        const cleared = evaluate(change.params.selectedItems, { $args: [[]] });
        expect(evaluate(computedOf('bulkApplyDisabled'), { _local: { selectedItems: cleared, bulkAction: 'cancel' } })).toBe(true);
    });

    // @scenario surface=table_body
    // @effects order_link_navigates_in_app
    it('원 주문 번호는 결제번호 링크처럼 화면 안 이동(navigate)으로 주문 상세에 간다', () => {
        const link = findAll(datagrid, (n) => n.name === 'A' && String(n.props?.href ?? '').startsWith('/admin/ecommerce/orders/'))[0];
        expect(link.props.href).toBe('/admin/ecommerce/orders/{{row.order?.order_number}}');
        const nav = findAll(actionsOf(link), (n) => n.handler === 'navigate')[0];
        expect(nav.params.path).toBe('/admin/ecommerce/orders/{{row.order?.order_number}}');
    });

    // @scenario surface=bulk_bar
    // @effects bulk_bar_shows_extra_fields_and_locks_apply
    it('동작 선택지는 권한을 따르고(삭제 권한 없으면 삭제 없음) 보내기엔 채널, 연장엔 날짜·시각 칸이 같은 줄에 나온다', () => {
        const sel = byId(bulkSection, 'bulk_action_select');
        const values = (abilities: AnyNode) => evaluate(sel.props.options, { personal_payments: { data: { abilities } } }).map((o: AnyNode) => o.value);
        expect(values({ can_update: true, can_delete: true })).toEqual(['send', 'cancel', 'extend', 'delete']);
        expect(values({ can_update: true, can_delete: false })).toEqual(['send', 'cancel', 'extend']);
        expect(values({ can_update: false, can_delete: true })).toEqual(['delete']);
        expect(evaluate(byId(bulkSection, 'bulk_channels').if, { _local: { bulkAction: 'send' } })).toBe(true);
        expect(evaluate(byId(bulkSection, 'bulk_extend_fields').if, { _local: { bulkAction: 'send' } })).toBe(false);
        expect(evaluate(byId(bulkSection, 'bulk_extend_fields').if, { _local: { bulkAction: 'extend' } })).toBe(true);
        const locked = (l: AnyNode) => evaluate(computedOf('bulkApplyDisabled'), { _local: l });
        expect(locked({ selectedItems: [], bulkAction: 'cancel' })).toBe(true);
        expect(locked({ selectedItems: [1], bulkAction: 'cancel' })).toBe(false);
        expect(locked({ selectedItems: [1], bulkAction: 'send', bulkChannels: [] })).toBe(true);
        expect(locked({ selectedItems: [1], bulkAction: 'send', bulkChannels: ['sms'] })).toBe(false);
        expect(locked({ selectedItems: [1], bulkAction: 'extend', bulkExpiresDate: '', bulkExpiresTime: '23:59' })).toBe(true);
    });

    // @scenario surface=bulk_bar
    // @effects bulk_preview_before_execute
    it('[적용] 은 확인 창을 열고 같은 본문에 preview:true 를 실어 미리보기를 부른다', () => {
        const apply = byId(bulkSection, 'bulk_apply_button');
        const handlers = actionsOf(actionsOf(apply)[0]).map((a: AnyNode) => a.handler);
        expect(handlers).toEqual(['setState', 'openModal', 'apiCall']);
        const call = actionsOf(actionsOf(apply)[0])[2];
        expect(call.target).toBe('/api/modules/sirsoft-ecommerce/admin/personal-payments/bulk/{{_local.bulkAction}}');
        expect(call.params.body.preview).toBe(true);
        expect(evaluate(call.params.body.expires_at, { _local: { bulkAction: 'extend', bulkExpiresDate: '2027-01-05', bulkExpiresTime: '10:30' } })).toBe('2027-01-05 10:30');
    });

    // @scenario surface=bulk_confirm
    // @effects bulk_confirm_shows_target_and_skipped
    it('확인 창이 대상 수와 건너뛸 건의 사유별 수를 보이고, 대상 0건이면 실행을 잠근다', () => {
        const text = JSON.stringify(bulkConfirm);
        expect(text).toContain('confirm_target|selected={{(_global.ppBulk?.payment_numbers ?? []).length}}|target={{_global.ppBulkPreview?.target ?? 0}}');
        const group = findAll(bulkConfirm, (n) => n.iteration?.item_var === 'skipGroup' || (n.iteration && String(n.iteration.source).includes('reduce')))[0];
        const groups = evaluate(`{{${group.iteration.source}}}`, { _global: { ppBulkPreview: { skipped: [{ payment_number: 'A', reason: 'not_pending' }, { payment_number: 'B', reason: 'not_pending' }, { payment_number: 'C', reason: 'in_progress' }] } } });
        expect(groups).toEqual([['not_pending', 2], ['in_progress', 1]]);
        const exec = byId(bulkConfirm, 'bulk_execute_button');
        const g = (preview: AnyNode) => evaluate(exec.props.disabled, { _global: { ppBulkPreview: preview, ppBulkPreviewLoading: false } });
        expect(g({ target: 0, skipped: [] })).toBe(true);
        expect(g({ target: 2, skipped: [] })).toBe(false);
    });

    // @scenario surface=bulk_confirm
    // @effects bulk_execute_clears_selection_and_shows_result
    it('실행 뒤 목록 선택을 비우고 목록을 다시 받은 뒤 결과 창(처리·건너뜀·번호별 사유)을 연다', () => {
        const call = findAll(bulkConfirm, (n) => n.handler === 'apiCall')[0];
        expect(call.params.body.preview).toBeUndefined();
        const success = JSON.stringify(call.onSuccess);
        expect(success).toContain('"target":"$parent._local","selectedItems":[]');
        expect(success).toContain('"dataSourceId":"personal_payments"');
        expect(success).toContain('"target":"modal_pp_bulk_result"');
        const result = JSON.stringify(bulkResult);
        expect(result).toContain('result_summary|processed={{_global.ppBulkResult?.processed ?? 0}}|skipped={{(_global.ppBulkResult?.skipped ?? []).length}}');
        expect(result).toContain('skippedRow.payment_number');
        // 한 채널만 건너뛴 건(다른 채널은 나감)은 처리에 들고 따로 보인다 — 결과 값에도 실어 둔다
        expect(success).toContain('channel_skipped: response.data?.channel_skipped ?? []');
        expect(result).toContain('"source":"_global.ppBulkResult?.channel_skipped ?? []","item_var":"channelRow"');
        expect(result).toContain('channelRow.payment_number');
        // 서버가 문장으로 준 사유(코어 발송 보고)는 키로 감싸지 않는다
        expect(result).toContain('.includes(skippedRow.reason) ?');
    });
});

describe('내보내기·머리 버튼', () => {
    // @scenario surface=export
    // @effects export_button_passes_list_scope
    it('[내보내기] 는 can_export 일 때만 보이고 유형·지금 조건·선택 id·보이는 열을 공용 창에 넘긴다', () => {
        const wrapper = byId(datagrid, 'ecommerce_export_personal_payment_actions');
        expect(wrapper.if).toBe('{{personal_payments?.data?.abilities?.can_export === true}}');
        const button = byId(datagrid, 'ecommerce_export_personal_payment_button');
        const setCtx = findAll(actionsOf(button), (n) => n.handler === 'setState' && n.params?.ecommerceExportContext)[0];
        expect(setCtx.params.merge).toBe('shallow');
        const ctx = evaluate(setCtx.params.ecommerceExportContext, {
            query: { 'status[]': ['paid'], user_uuid: 'u-1', search_keyword: '' },
            _local: { selectedItems: [7], visibleColumns: ['payment_number', 'status'] },
            personal_payments: { data: { pagination: { total: 3 } } },
        });
        expect(ctx.type).toBe('personal_payments');
        expect(ctx.filters).toEqual({ status: ['paid'], user_uuid: 'u-1' });
        expect(ctx.selected_ids).toEqual([7]);
        expect(ctx.screen_columns).toEqual(['payment_number', 'status']);
        expect(findAll(actionsOf(button), (n) => n.handler === 'openModal')[0].target).toBe('ecommerce_export_request_modal');
    });

    // @scenario surface=header
    // @effects create_button_follows_can_create
    it('[개인결제 만들기] 는 can_create 일 때만 작성 화면으로 간다', () => {
        const btn = byId(list, 'create_button');
        expect(btn.if).toBe('{{personal_payments?.data?.abilities?.can_create === true}}');
        // 링크(A href)다 — 새 탭으로도 열리고, 보통 클릭은 path 없는 navigate 가 그 href 로 옮긴다
        expect(btn.name).toBe('A');
        expect(btn.props.href).toBe('/admin/ecommerce/personal-payment-create');
        expect(findAll(actionsOf(btn), (n) => n.handler === 'navigate')).toHaveLength(1);
    });
});

describe('번역 키·예시 값', () => {
    const files = [resolve(LAYOUT_DIR, 'admin_ecommerce_personal_payment.g7.html'), ...readdirSync(PARTIAL_DIR).filter((f) => f.endsWith('.g7.html')).map((f) => resolve(PARTIAL_DIR, f))];
    const source = files.map((f) => readFileSync(f, 'utf8')).join('\n');

    // @scenario surface=i18n
    // @effects no_sample_values_and_keys_exist
    it('예시 값(admin.sample.*)을 쓰지 않는다', () => {
        expect(source).not.toMatch(/admin\.sample\./);
    });

    // @scenario surface=i18n
    // @effects no_sample_values_and_keys_exist
    it('정적으로 쓴 개인결제 키가 ko·en·ja 에 모두 있다', () => {
        const keys = [...new Set([...source.matchAll(/sirsoft-ecommerce\.admin\.personal_payment\.([a-z0-9_.]+[a-z0-9_])/g)].map((m) => m[1]))].filter((k) => !k.endsWith('.'));
        for (const [name, file] of [['ko', LANG_KO], ['en', LANG_EN], ['ja', LANG_JA]] as const) {
            const lang = JSON.parse(readFileSync(file, 'utf8'));
            const get = (k: string) => k.split('.').reduce((o: any, p) => (o == null ? undefined : o[p]), lang);
            for (const k of keys) {
                // `'…bulk.action.' + 값` 처럼 동적으로 잇는 앞부분은 묶음(객체)이다 — 그 안의 키는 아래에서 값별로 본다
                const v = get(k);
                expect(typeof v === 'string' || (v !== null && typeof v === 'object'), `${name}: ${k}`).toBe(true);
            }
            for (const a of ['cancel', 'delete', 'extend']) {
                for (const s of ['title', 'message', 'confirm']) expect(typeof get(`row_confirm.${a}_${s}`), `${name}: row_confirm.${a}_${s}`).toBe('string');
                expect(typeof get(`bulk.action.${a}`)).toBe('string');
            }
            for (const st of ['pending', 'waiting_deposit', 'paid', 'partial_refunded', 'refunded', 'expired', 'cancelled']) {
                expect(typeof get(`common.status.${st}`), `${name}: common.status.${st}`).toBe('string');
            }
            for (const r of ['not_pending', 'not_cancellable', 'in_progress', 'has_payment', 'expired', 'waiting_deposit', 'pg_close_failed', 'not_found', 'no_recipient_mail', 'no_recipient_sms', 'no_recipient_alimtalk']) {
                expect(typeof get(`bulk.skip_reason.${r}`), `${name}: bulk.skip_reason.${r}`).toBe('string');
            }
        }
    });
});
