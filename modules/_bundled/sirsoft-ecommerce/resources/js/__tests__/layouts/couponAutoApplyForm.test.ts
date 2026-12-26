/**
 * @file couponAutoApplyForm.test.ts
 * @description 쿠폰 폼 「자동 적용」·등급 조건 분기
 *
 * - 발급 방식 선택지 「자동 적용」은 권한(abilities.can_auto_apply)이 없으면 잠기고 안내가 보인다
 * - 자동 적용을 고르면 발급 조건(자동·수동)·유효기간·발급 알림 칸이 숨고, 대상 등급·자동 적용 안내가 보이며,
 *   발급 설정 세 칸이 전체 사용 한도·적용 기간·회원별 사용 한도로 읽힌다
 * - 자동 발급의 등급 정기 지급은 주기 기본값(매월 1일)을 세우고 주기 칸·대상 등급을 보인다
 * - 저장 본문에 target_grade_ids·conditions·allow_on_sale_discounted·periodic_cycle 이 정리되어 실린다
 * - 판매가 할인 상품 허용 체크와 목록 필터의 자동 적용·등급 조건 선택지
 */

import { describe, it, expect } from 'vitest';
import formLayout from '../../../layouts/admin/admin_ecommerce_promotion_coupon_form.json';
import basicInfo from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_form/_partial_basic_info.json';
import benefitSettings from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_form/_partial_benefit_settings.json';
import issueSettings from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_form/_partial_issue_settings.json';
import notificationSettings from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_form/_partial_notification_settings.json';
import usageConditions from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_form/_partial_usage_conditions.json';
import listFilter from '../../../layouts/admin/partials/admin_ecommerce_promotion_coupon_list/_partial_filter_section.json';
import { actionsFor, byId, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';

const ctx = (extra: Json = {}) => ({ ...helpers(), route: {}, query: {}, _computed: {}, ...extra });
const visible = (node: Json, local: Json) => (node.if === undefined ? true : !!ev(node.if, ctx({ _local: local })));
const issueMethodRadio = () => findAll(byId(basicInfo, 'field_issue_method'), (n) => n.name === 'RadioGroup')[0];

describe('발급 방식 「자동 적용」 권한 잠금', () => {
    const computed = (formLayout as Json).computed;

    /**
     * @scenario case=coupon_auto_apply_form_screen_01
     *
     * @effects coupon_auto_apply_form_screen_01
     */
    it('권한 계산값은 등록·수정 각 응답의 abilities.can_auto_apply 가 true 일 때만 참이다', () => {
        expect(ev(computed.canAutoApply, ctx({ route: { id: 3 }, coupon: { data: { abilities: { can_auto_apply: true } } } }))).toBe(true);
        expect(ev(computed.canAutoApply, ctx({ route: {}, coupon_abilities: { data: { abilities: { can_auto_apply: true } } } }))).toBe(true);
        // 키가 없으면(백엔드가 아직 안 실음) 잠긴 쪽
        expect(ev(computed.canAutoApply, ctx({ route: {}, coupon_abilities: { data: { abilities: { can_create: true } } } }))).toBe(false);
        // 공용 조건 조각의 잠금은 폼 잠금과 같다
        expect(computed.conditionsReadOnly).toBe(computed.isReadOnly);
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_02
     *
     * @effects coupon_auto_apply_form_screen_02
     */
    it('권한이 없으면 자동 적용 선택지가 잠기고 안내가 보인다', () => {
        const options = ev(issueMethodRadio().props.options, ctx({ _computed: { canAutoApply: false } }));
        expect(options.find((o: Json) => o.value === 'auto_apply').disabled).toBe(true);
        expect(options.filter((o: Json) => o.value !== 'auto_apply').every((o: Json) => !o.disabled)).toBe(true);
        const hint = byId(basicInfo, 'auto_apply_forbidden_hint');
        expect(ev(hint.if, ctx({ _computed: { canAutoApply: false } }))).toBe(true);
        expect(ev(hint.if, ctx({ _computed: { canAutoApply: true } }))).toBe(false);
    });
});

describe('자동 적용을 고르면', () => {
    const s: RunState = { local: { form: { issue_method: 'download', issue_condition: 'manual', notify_enabled: true, periodic_cycle: { type: 'weekday', day: 3 } } }, global: {} };
    run(actionsFor(issueMethodRadio(), 'change'), s, { $event: { target: { value: 'auto_apply' } } });
    const local = { ...s.local, form: { ...s.local.form, issue_method: 'auto_apply' } };

    /**
     * @scenario case=coupon_auto_apply_form_screen_03
     *
     * @effects coupon_auto_apply_form_screen_03
     */
    it('발급 조건은 수동, 발급 알림은 꺼지고 정기 주기는 비워진다', () => {
        expect(s.local.form.issue_condition).toBe('manual');
        expect(s.local.form.notify_enabled).toBe(false);
        expect(s.local.form.periodic_cycle).toBeNull();
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_04
     *
     * @effects coupon_auto_apply_form_screen_04
     */
    it('발급 조건·유효기간·발급 알림 칸이 숨고 대상 등급·안내가 보인다', () => {
        expect(visible(byId(basicInfo, 'field_issue_condition_auto'), local)).toBe(false);
        expect(visible(byId(basicInfo, 'field_issue_condition_manual'), local)).toBe(false);
        expect(visible(byId(benefitSettings, 'field_valid_type'), local)).toBe(false);
        expect(visible(byId(notificationSettings, 'notification_settings_section'), local)).toBe(false);
        expect(visible(byId(basicInfo, 'field_target_grades'), local)).toBe(true);
        expect(visible(byId(basicInfo, 'auto_apply_guide'), local)).toBe(true);
        expect(visible(byId(issueSettings, 'auto_apply_limit_guide'), local)).toBe(true);
        // 직접 발급으로 돌아가면 대상 등급은 숨는다
        expect(visible(byId(basicInfo, 'field_target_grades'), { form: { issue_method: 'direct' } })).toBe(false);
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_05
     *
     * @effects coupon_auto_apply_form_screen_05
     */
    it('발급 설정 세 칸이 전체 사용 한도·적용 기간·회원별 사용 한도로 읽힌다', () => {
        const label = (id: string, method: string) => ev(byId(issueSettings, id).props.label, ctx({ _local: { form: { issue_method: method } } }));
        expect(label('field_issue_quantity', 'auto_apply')).toBe('$t:sirsoft-ecommerce.admin.promotion_coupon.form.field.total_use_limit');
        expect(label('field_issue_period', 'auto_apply')).toBe('$t:sirsoft-ecommerce.admin.promotion_coupon.form.field.apply_period');
        expect(label('field_reissue', 'auto_apply')).toBe('$t:sirsoft-ecommerce.admin.promotion_coupon.form.field.per_user_use_limit');
        expect(label('field_reissue', 'download')).toBe('$t:sirsoft-ecommerce.admin.promotion_coupon.form.field.reissue');
        expect(visible(byId(issueSettings, 'field_reissue'), local)).toBe(true);
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_06
     *
     * @effects coupon_auto_apply_form_screen_06
     */
    it('대상 등급 선택지는 등급 목록 응답으로 만들고, 비울 때 안내가 비회원 포함으로 읽힌다', () => {
        const tag = byId(basicInfo, 'target_grades_taginput');
        const options = ev(tag.props.options, ctx({ memberGrades: { data: { data: [{ id: 2, localized_name: '골드' }, { id: '5', localized_name: 'VIP' }] } } }));
        expect(options).toEqual([{ value: 2, label: '골드' }, { value: 5, label: 'VIP' }]);
        expect(ev(tag.props.placeholder, ctx({ _local: local }))).toBe('sirsoft-ecommerce.admin.promotion_coupon.form.placeholder.target_grades_all_with_guest');
        const st: RunState = { local: { form: {} }, global: {} };
        run(actionsFor(tag, 'change'), st, { $event: { target: { value: ['2', 5] } } });
        expect(st.local.form.target_grade_ids).toEqual([2, 5]);
    });
});

describe('자동 발급 등급 정기 지급', () => {
    const conditionRadio = findAll(byId(basicInfo, 'field_issue_condition_auto'), (n) => n.name === 'RadioGroup')[0];

    /**
     * @scenario case=coupon_auto_apply_form_screen_07
     *
     * @effects coupon_auto_apply_form_screen_07
     */
    it('등급 정기 지급을 고르면 주기 기본값(매월 1일)이 서고 주기 칸·대상 등급이 보인다', () => {
        const s: RunState = { local: { form: { issue_method: 'auto', issue_condition: 'signup', periodic_cycle: null } }, global: {} };
        run(actionsFor(conditionRadio, 'change'), s, { $event: { target: { value: 'grade_periodic' } } });
        expect(s.local.form.periodic_cycle).toEqual({ type: 'monthly_day', day: 1 });
        const local = { form: { ...s.local.form, issue_condition: 'grade_periodic' } };
        expect(visible(byId(basicInfo, 'field_periodic_cycle'), local)).toBe(true);
        expect(visible(byId(basicInfo, 'field_target_grades'), local)).toBe(true);
        // 승급 축하는 주기 없이 대상 등급만
        const promo = { form: { issue_method: 'auto', issue_condition: 'grade_promotion' } };
        expect(visible(byId(basicInfo, 'field_periodic_cycle'), promo)).toBe(false);
        expect(visible(byId(basicInfo, 'field_target_grades'), promo)).toBe(true);
        // 다른 조건으로 바꾸면 주기를 비운다
        run(actionsFor(conditionRadio, 'change'), s, { $event: { target: { value: 'birthday' } } });
        expect(s.local.form.periodic_cycle).toBeNull();
    });
});

describe('저장 본문', () => {
    const save = byId(formLayout, 'footer_save_button');
    const send = (form: Json) => {
        const s: RunState = { local: { form }, global: {} };
        const log = run(actionsFor(save, 'click'), s, { route: {} });

        return log.requests[0].body;
    };

    /**
     * @scenario case=coupon_auto_apply_form_screen_08
     *
     * @effects coupon_auto_apply_form_screen_08
     */
    it('자동 적용 — 대상 등급·조건·판매가 할인 허용을 싣고 유효기간을 비운다(서버가 적용 기간으로 채운다)', () => {
        const conditions = { min_amount: 30000, devices: ['mobile'] };
        const body = send({ issue_method: 'auto_apply', issue_condition: 'manual', target_grade_ids: ['3'], conditions, allow_on_sale_discounted: false, valid_type: 'days_from_issue', valid_days: 7, valid_from: '2026-01-01', notify_enabled: true, periodic_cycle: { type: 'weekday', day: 2 } });
        expect(body).toMatchObject({ issue_method: 'auto_apply', target_grade_ids: [3], conditions, allow_on_sale_discounted: false, valid_type: 'period', valid_from: null, valid_to: null, valid_days: null, notify_enabled: false, periodic_cycle: null });
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_09
     *
     * @effects coupon_auto_apply_form_screen_09
     */
    it('등급 정기 지급 — 주기를 싣는다', () => {
        const body = send({ issue_method: 'auto', issue_condition: 'grade_periodic', target_grade_ids: [1], periodic_cycle: { type: 'monthly_day', day: 15 } });
        expect(body).toMatchObject({ target_grade_ids: [1], periodic_cycle: { type: 'monthly_day', day: 15 }, conditions: null, allow_on_sale_discounted: true });
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_10
     *
     * @effects coupon_auto_apply_form_screen_10
     */
    it('다운로드 쿠폰 — 고른 대상 등급과 조건을 싣고 숨은 주기는 비워 보낸다', () => {
        const body = send({ issue_method: 'download', issue_condition: 'manual', target_grade_ids: ['4'], periodic_cycle: { type: 'weekday', day: 1 }, conditions: { exclude_already_discounted: true }, valid_from: '2026-01-01' });
        expect(body).toMatchObject({ target_grade_ids: [4], periodic_cycle: null, conditions: { exclude_already_discounted: true }, valid_from: '2026-01-01' });
        // 대상 등급이 숨는 방식(직접 발급·등급 조건이 아닌 자동 발급)은 비워 보낸다
        expect(send({ issue_method: 'direct', target_grade_ids: [4] }).target_grade_ids).toEqual([]);
        expect(send({ issue_method: 'auto', issue_condition: 'birthday', target_grade_ids: [4] }).target_grade_ids).toEqual([]);
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_14
     *
     * @effects coupon_auto_apply_form_screen_14
     */
    it('다운로드 쿠폰도 대상 등급 칸이 보이고, 고르면 그 등급 회원에게만 보인다고 안내한다', () => {
        const field = byId(basicInfo, 'field_target_grades');
        const local = { form: { issue_method: 'download', issue_condition: 'manual' } };
        expect(visible(field, local)).toBe(true);
        const hint = findAll(field, (n) => String(n.text ?? '').includes('hint.target_grades_'))[0];
        expect(ev(hint.text, ctx({ _local: local }))).toBe('$t:sirsoft-ecommerce.admin.promotion_coupon.form.hint.target_grades_download');
        expect(ev(byId(basicInfo, 'target_grades_taginput').props.placeholder, ctx({ _local: local }))).toContain('target_grades_all');
        expect(visible(field, { form: { issue_method: 'auto', issue_condition: 'birthday' } })).toBe(false);
    });

    /**
     * @scenario case=coupon_auto_apply_form_screen_11
     *
     * @effects coupon_auto_apply_form_screen_11
     */
    it('공용 조건 조각을 사용 조건 구역 뒤에 붙인다', () => {
        expect(JSON.stringify(formLayout)).toContain('partials/common/_discount_conditions');
    });
});

describe('판매가 할인 상품 허용', () => {
    /**
     * @scenario case=coupon_auto_apply_form_screen_12
     *
     * @effects coupon_auto_apply_form_screen_12
     */
    it('체크가 boolean 으로 담기고 기본은 켜짐이다', () => {
        const field = byId(usageConditions, 'field_allow_on_sale_discounted');
        const box = findAll(field, (n) => n.name === 'Input' || n.name === 'input')[0] ?? findAll(field, (n) => n.props?.type === 'checkbox')[0];
        expect(ev(box.props.checked, ctx({ _local: { form: {} } }))).toBe(true);
        const s: RunState = { local: { form: { allow_on_sale_discounted: true } }, global: {} };
        run(actionsFor(box, 'change'), s, { $event: { target: { checked: false } } });
        expect(s.local.form.allow_on_sale_discounted).toBe(false);
        expect((formLayout as Json).initLocal.form.allow_on_sale_discounted).toBe(true);
    });
});

describe('상품 화면 표시', () => {
    /**
     * @scenario case=coupon_show_in_product_price_form
     *
     * @effects coupon_show_in_product_price_form
     */
    it('체크가 boolean 으로 담기고 기본은 켜짐이며, 배송비 쿠폰에는 칸이 없다', () => {
        const field = byId(usageConditions, 'field_show_in_product_price');
        const box = findAll(field, (n) => n.props?.type === 'checkbox')[0];
        expect(ev(box.props.checked, ctx({ _local: { form: {} } }))).toBe(true);
        const s: RunState = { local: { form: { show_in_product_price: true } }, global: {} };
        run(actionsFor(box, 'change'), s, { $event: { target: { checked: false } } });
        expect(s.local.form.show_in_product_price).toBe(false);
        expect((formLayout as Json).initLocal.form.show_in_product_price).toBe(true);
        expect(ev(field.if, ctx({ _local: { form: { target_type: 'shipping_fee' } } }))).toBe(false);
        expect(ev(field.if, ctx({ _local: { form: { target_type: 'order_amount' } } }))).toBe(true);
    });
});

describe('쿠폰 목록 필터', () => {
    /**
     * @scenario case=coupon_auto_apply_form_screen_13
     *
     * @effects coupon_auto_apply_form_screen_13
     */
    it('발급 방식에 자동 적용, 발급 조건에 등급 정기 지급·승급 축하가 있다', () => {
        const radios = findAll(listFilter, (n) => n.props?.type === 'radio');
        const values = (name: string) => radios.filter((r) => r.props.name === name).map((r) => r.props.value);
        expect(values('issueMethod')).toEqual(['all', 'direct', 'download', 'auto', 'auto_apply']);
        expect(values('issueCondition')).toEqual(['all', 'manual', 'signup', 'first_purchase', 'birthday', 'grade_periodic', 'grade_promotion']);
    });
});

describe('주문금액·배송비 쿠폰의 적용 범위', () => {
    /**
     * @scenario case=coupon_order_level_scope_hidden
     *
     * @effects order_level_coupon_form_hides_scope
     */
    it('상품금액 쿠폰에서만 적용 대상을 고르고, 나머지 종류는 안내를 보인다', () => {
        const scoped = { form: { target_type: 'product_amount', target_scope: 'products' } };
        expect(visible(byId(usageConditions, 'field_target_scope'), scoped)).toBe(true);
        expect(visible(byId(usageConditions, 'target_products_section'), scoped)).toBe(true);
        expect(visible(byId(usageConditions, 'order_level_scope_hint'), scoped)).toBe(false);
        for (const target_type of ['order_amount', 'shipping_fee']) {
            for (const target_scope of ['products', 'categories']) {
                const local = { form: { target_type, target_scope } };
                for (const id of ['field_target_scope', 'target_products_section', 'target_categories_section']) {
                    expect(visible(byId(usageConditions, id), local)).toBe(false);
                }
                expect(visible(byId(usageConditions, 'order_level_scope_hint'), local)).toBe(true);
            }
        }
    });

    /**
     * @scenario case=coupon_order_level_scope_hidden
     *
     * @effects legacy_order_level_scope_is_noticed
     */
    it('예전에 상품을 골라 저장한 주문금액 쿠폰이면 저장할 때 바뀐다고 알린다', () => {
        const notice = byId(usageConditions, 'legacy_scope_notice');
        const at = (type: string, saved: Json) => !!ev(notice.if, ctx({ _local: { form: { target_type: type } }, coupon: { data: saved } }));
        expect(at('order_amount', { target_type: 'order_amount', target_scope: 'products' })).toBe(true);
        expect(at('shipping_fee', { target_type: 'shipping_fee', target_scope: 'categories' })).toBe(true);
        expect(at('order_amount', { target_type: 'order_amount', target_scope: 'all' })).toBe(false);
        expect(at('order_amount', { target_type: 'product_amount', target_scope: 'products' })).toBe(false);
        expect(!!ev(notice.if, ctx({ _local: { form: { target_type: 'order_amount' } } }))).toBe(false);
    });

    /**
     * @scenario case=coupon_order_level_scope_hidden
     *
     * @effects order_level_coupon_body_sends_all
     */
    it('저장 본문은 전체 상품으로 보내고 골라 둔 상품을 비운다', () => {
        const save = findAll(formLayout, (n) => n.handler === 'apiCall' && String(n.params?.body ?? '').includes('target_grade_ids'))[0];
        const picked = { target_scope: 'products', products: [{ id: 1, type: 'include' }], categories: [{ id: 2, type: 'include' }] };
        const body = (target_type: string) => ev(save.params.body, ctx({ _local: { form: { target_type, ...picked } } }));
        expect(body('order_amount')).toMatchObject({ target_scope: 'all', products: [], categories: [] });
        expect(body('shipping_fee')).toMatchObject({ target_scope: 'all', products: [], categories: [] });
        expect(body('product_amount')).toMatchObject(picked);
    });

    /**
     * @scenario case=coupon_fixed_per_item_hint
     *
     * @effects fixed_product_coupon_form_says_per_item
     */
    it('상품금액 정액 쿠폰에만 「상품 1개당」 안내가 보인다', () => {
        const hint = byId(benefitSettings, 'fixed_per_item_hint');
        expect(visible(hint, { form: { target_type: 'product_amount', discount_type: 'fixed' } })).toBe(true);
        expect(visible(hint, { form: { target_type: 'product_amount', discount_type: 'rate' } })).toBe(false);
        expect(visible(hint, { form: { target_type: 'order_amount', discount_type: 'fixed' } })).toBe(false);
    });
});
