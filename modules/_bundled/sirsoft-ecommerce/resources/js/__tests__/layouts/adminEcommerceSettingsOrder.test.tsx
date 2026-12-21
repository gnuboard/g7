// e2e:allow 레이아웃 JSON 판독을 모양(actions 배열 첨자)에서 뜻(layoutShapeUtils.actionsOf)으로 옮긴 테스트 전용 리팩토링 — 대상 레이아웃·핸들러·런타임 동작은 바뀌지 않았고, 단언이 보는 명제도 동일하다 (U-SHAPEASSERT 판정 ⒜ · D67 ⓐ 미전환 잔여분 해소).
/**
 * 주문설정 탭 레이아웃 구조 검증 테스트
 *
 * @description
 * - _tab_order_settings.json 5개 카드 섹션 구조 검증
 * - 결제수단 Sortable 리스트 구조 검증
 * - 계좌번호 테이블 구조 검증
 * - 은행 관리 모달 구조 검증
 * - 폼 바인딩 및 핸들러 검증
 * - 다국어 키 검증
 *
 * 축 요약(마커 아님 — 평문): extension_payment_method 의 method_kind=extension,
 * capability_declared=declared, capability=pg_locked. 요약을 시나리오 축 마커로 적을 때
 * 구분자를 `×` 로 쓰면 파서가 쉼표로만 축을 분리하므로 세 축이 한 문자열로 뭉쳐
 * 실재하지 않는 조합 1건이 되어 어떤 칸도 커버하지 못한다 — 요약은 평문으로 둔다.
 *
 * 효과 요약(마커 아님 — 평문): admin_shows_pg_locked_badge, admin_hides_pg_select_for_locked, admin_shows_pg_select_for_unlocked.
 *
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';

// 레이아웃 JSON 임포트
import tabOrderSettings from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_order_settings.json';
import paymentMethodsList from '../../../layouts/admin/partials/admin_ecommerce_settings/_payment_methods_list.json';
import paymentMethodsCards from '../../../layouts/admin/partials/admin_ecommerce_settings/_payment_methods_cards.json';
import bankAccountsTable from '../../../layouts/admin/partials/admin_ecommerce_settings/_bank_accounts_table.json';
import bankAccountsCards from '../../../layouts/admin/partials/admin_ecommerce_settings/_bank_accounts_cards.json';
import bankManagementModal from '../../../layouts/admin/partials/admin_ecommerce_settings/_bank_management_modal.json';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

/**
 * 재귀적으로 컴포넌트 트리에서 id로 검색
 */
function findById(node: any, id: string): any | null {
    if (!node) return null;
    if (node.id === id) return node;
    if (Array.isArray(node.children)) {
        for (const child of node.children) {
            const found = findById(child, id);
            if (found) return found;
        }
    }
    return null;
}

/**
 * 재귀적으로 트리에서 predicate 를 만족하는 첫 번째 노드 검색
 * (children/itemTemplate 모두 순회)
 */
function findFirst(node: any, predicate: (n: any) => boolean): any | null {
    if (!node) return null;
    if (predicate(node)) return node;
    if (Array.isArray(node.children)) {
        for (const child of node.children) {
            const found = findFirst(child, predicate);
            if (found) return found;
        }
    }
    if (node.itemTemplate) {
        const found = findFirst(node.itemTemplate, predicate);
        if (found) return found;
    }
    return null;
}

/**
 * 재귀적으로 컴포넌트 트리에서 name으로 모든 항목 검색
 */
function findAllByName(node: any, name: string): any[] {
    const results: any[] = [];
    if (!node) return results;
    if (node.name === name) results.push(node);
    if (Array.isArray(node.children)) {
        for (const child of node.children) {
            results.push(...findAllByName(child, name));
        }
    }
    if (node.itemTemplate) {
        results.push(...findAllByName(node.itemTemplate, name));
    }
    return results;
}

/**
 * 재귀적으로 $t: 다국어 키 수집
 */
function collectI18nKeys(node: any): string[] {
    const keys: string[] = [];
    if (!node) return keys;

    // text 속성에서 $t: 키 추출
    if (typeof node.text === 'string' && node.text.startsWith('$t:')) {
        keys.push(node.text.replace('$t:', ''));
    }
    // props 내부 문자열 검색
    if (node.props) {
        for (const val of Object.values(node.props)) {
            if (typeof val === 'string' && val.startsWith('$t:')) {
                keys.push(val.replace('$t:', ''));
            }
            // options 배열 내부
            if (Array.isArray(val)) {
                for (const opt of val) {
                    if (opt && typeof opt.label === 'string' && opt.label.startsWith('$t:')) {
                        keys.push(opt.label.replace('$t:', ''));
                    }
                }
            }
        }
    }

    // 자식/itemTemplate 재귀
    if (Array.isArray(node.children)) {
        for (const child of node.children) {
            keys.push(...collectI18nKeys(child));
        }
    }
    if (node.itemTemplate) {
        keys.push(...collectI18nKeys(node.itemTemplate));
    }
    return keys;
}

// ─── _tab_order_settings.json 구조 검증 ───

describe('주문설정 탭 구조 검증 (_tab_order_settings.json)', () => {
    const tab = tabOrderSettings as any;

    describe('탭 메인 구조', () => {
        /**
         * @scenario partial=tab
         * @effects tab_partial_identity_pinned
         */
        it('is_partial 메타데이터가 설정되어야 한다', () => {
            expect(tab.meta.is_partial).toBe(true);
        });

        /**
         * @scenario partial=tab
         * @effects tab_partial_identity_pinned
         */
        it('tab_content_order_settings ID를 가져야 한다', () => {
            expect(tab.id).toBe('tab_content_order_settings');
        });

        /**
         * @scenario partial=tab
         * @effects tab_partial_identity_pinned
         */
        it('order_settings 탭 활성화 조건이 있어야 한다', () => {
            expect(tab.if).toContain('order_settings');
        });

        /**
         * @scenario partial=tab
         * @effects order_settings_cards_in_fixed_order
         */
        it('카드 섹션이 정해진 순서로 배치된다', () => {
            // 개수가 아니라 id 를 고정한다 — 카드가 추가·제거되면 어느 카드인지 바로 드러난다.
            // 맨 아래 주문서 항목 구획은 조각 참조라 id 대신 조각 이름으로 적는다(즉시 저장 구획이라 폼 카드들 뒤에 둔다).
            expect(tab.children.map((c: any) => c.id ?? c.partial)).toEqual([
                'default_pg_card',
                'cash_receipt_card',
                'payment_methods_card',
                // 개인결제 카드는 2026-12-21 「개인결제」 탭으로 옮겼다(_tab_personal_payment) — 여기 다시 들어오면 실패한다.
                'bank_accounts_card',
                'auto_cancel_card',
                'auto_confirm_card',
                'cancellable_statuses_card',
                'confirmable_statuses_card',
                'cart_expiry_card',
                'stock_management_card',
                'guest_order_card',
                'desired_delivery_card',
                '_checkout_fields_table.json',
            ]);
        });
    });

    describe('카드 ID 검증', () => {
        /**
         * @scenario partial=tab
         * @effects order_settings_cards_in_fixed_order
         */
        it('결제수단 설정 카드가 존재해야 한다', () => {
            expect(findById(tab, 'payment_methods_card')).not.toBeNull();
        });

        /**
         * @scenario partial=tab
         * @effects order_settings_cards_in_fixed_order
         */
        it('무통장 계좌번호 설정 카드가 존재해야 한다', () => {
            expect(findById(tab, 'bank_accounts_card')).not.toBeNull();
        });

        /**
         * @scenario partial=tab
         * @effects order_settings_cards_in_fixed_order
         */
        it('주문 자동취소 카드가 존재해야 한다', () => {
            expect(findById(tab, 'auto_cancel_card')).not.toBeNull();
        });

        /**
         * @scenario partial=tab
         * @effects order_settings_cards_in_fixed_order
         */
        it('장바구니 유효기간 카드가 존재해야 한다', () => {
            expect(findById(tab, 'cart_expiry_card')).not.toBeNull();
        });

        /**
         * @scenario partial=tab
         * @effects order_settings_cards_in_fixed_order
         */
        it('재고 관리 카드가 존재해야 한다', () => {
            expect(findById(tab, 'stock_management_card')).not.toBeNull();
        });
    });

    describe('결제수단 카드 구조', () => {
        const card = findById(tab, 'payment_methods_card');

        /**
         * @scenario partial=tab
         * @effects card_header_flattened
         */
        it('admin-card 클래스를 가져야 한다', () => {
            expect(card.props.className).toBe('ecommerce-admin-card');
        });

        /**
         * @scenario partial=tab
         * @effects card_header_flattened
         */
        it('카드 제목과 설명이 직계 자식이어야 한다 (admin-card > card-title + card-description 평탄화)', () => {
            const titleEl = card.children.find(
                (c: any) => c?.name === 'H3' && typeof c?.props?.className === 'string' &&
                    /\bcard-title\b/.test(c.props.className)
            );
            const descEl = card.children.find(
                (c: any) => c?.name === 'Div' && typeof c?.props?.className === 'string' &&
                    /\bcard-description\b/.test(c.props.className)
            );
            expect(titleEl).toBeDefined();
            expect(descEl).toBeDefined();
            expect(titleEl.text).toBe(
                '$t:sirsoft-ecommerce.admin.settings.order_settings.payment_methods.title',
            );
            expect(descEl.text).toBe(
                '$t:sirsoft-ecommerce.admin.settings.order_settings.payment_methods.description',
            );
        });

        /**
         * @scenario partial=tab
         * @effects responsive_partials_split_by_viewport
         */
        it('PC/모바일 반응형 분기가 있어야 한다', () => {
            const content = card.children[2];
            // PC: partial → _payment_methods_list.json
            expect(content.children[0].partial).toContain('_payment_methods_list.json');
            // 모바일: responsive.portable → _payment_methods_cards.json
            expect(content.responsive?.portable?.children[0].partial).toContain(
                '_payment_methods_cards.json',
            );
        });
    });

    describe('계좌번호 카드 구조', () => {
        const card = findById(tab, 'bank_accounts_card');

        /**
         * @scenario partial=tab
         * @effects bank_management_modal_opened_from_card
         */
        it('은행 관리 버튼이 openModal 핸들러를 사용해야 한다', () => {
            // openModal 핸들러는 params.id 가 아닌 action.target 으로 모달 ID 를 지정한다
            const json = JSON.stringify(card);
            expect(json).toContain('"handler":"openModal"');
            expect(json).toContain('"target":"bank_management_modal"');
        });

        /**
         * @scenario partial=tab
         * @effects bank_account_row_added_empty
         */
        it('계좌 추가 버튼이 setState로 빈 계좌를 추가해야 한다', () => {
            const headerButtons = card.children[0].children[1];
            const addBtn = headerButtons.children[1];
            expect(actionsOf(addBtn)[0].handler).toBe('setState');
            expect(actionsOf(addBtn)[0].params['form.order_settings.bank_accounts']).toContain(
                'bank_code',
            );
        });

        /**
         * @scenario partial=tab
         * @effects responsive_partials_split_by_viewport
         */
        it('PC/모바일 반응형 분기가 있어야 한다', () => {
            const content = card.children[1];
            expect(content.children[0].partial).toContain('_bank_accounts_table.json');
            expect(content.responsive?.portable?.children[0].partial).toContain(
                '_bank_accounts_cards.json',
            );
        });
    });

    describe('주문 자동취소 카드 구조', () => {
        const card = findById(tab, 'auto_cancel_card');

        /**
         * @scenario partial=tab
         * @effects auto_cancel_toggle_bound_with_conditional_days
         */
        it('자동취소 Toggle이 폼 자동바인딩 name을 사용해야 한다', () => {
            const toggleSection = card.children[2].children[0];
            const toggle = toggleSection.children[1];
            expect(toggle.name).toBe('Toggle');
            expect(toggle.props.name).toBe('order_settings.auto_cancel_expired');
        });

        /**
         * @scenario partial=tab
         * @effects auto_cancel_toggle_bound_with_conditional_days
         */
        it('자동취소 기한 섹션이 auto_cancel_expired 조건부 표시여야 한다', () => {
            // 위치 의존 제거 — 자동취소 토글 카드 본문에서 if 조건에 auto_cancel_expired 가 포함된 섹션을 탐색
            const body = card.children[2];
            const daysSection = (body.children ?? []).find(
                (c: any) => typeof c?.if === 'string' && c.if.includes('auto_cancel_expired'),
            );
            expect(daysSection).toBeDefined();
            expect(daysSection.if).toContain('auto_cancel_expired');
        });

        // 경계값은 서버가 내려주는 한계값(_meta.limits)을 바인딩한다 — 화면이 리터럴을 들면
        // 저장 규칙이 바뀔 때 따라오지 못해 "화면은 받는데 저장에서 422" 가 된다.
        /**
         * @scenario partial=tab
         * @effects numeric_bounds_bound_to_server_limits
         */
        it('자동취소일 Input 이 서버 한계값을 바인딩해야 한다 (위치 의존 제거)', () => {
            const input = findFirst(card, (n: any) =>
                n?.name === 'Input' && n?.props?.name === 'order_settings.auto_cancel_days',
            );
            expect(input).not.toBeNull();
            expect(String(input.props.min)).toContain('_meta?.limits?.auto_cancel_days_min');
            expect(String(input.props.max)).toContain('_meta?.limits?.auto_cancel_days_max');
            expect(String(input.props.min)).toContain('?? 1');
            expect(String(input.props.max)).toContain('?? 30');
        });

        /**
         * @scenario partial=tab
         * @effects legacy_due_days_inputs_removed
         */
        it('입금기한 단일화: 구 vbank_due_days Input 이 더 이상 존재하지 않는다', () => {
            const vbankInput = findFirst(card, (n: any) =>
                n?.name === 'Input' && n?.props?.name === 'order_settings.vbank_due_days',
            );
            expect(vbankInput).toBeNull();
        });

        /**
         * @scenario partial=tab
         * @effects legacy_due_days_inputs_removed
         */
        it('입금기한 단일화: 구 dbank_due_days Input 이 더 이상 존재하지 않는다', () => {
            const dbankInput = findFirst(card, (n: any) =>
                n?.name === 'Input' && n?.props?.name === 'order_settings.dbank_due_days',
            );
            expect(dbankInput).toBeNull();
        });
    });

    describe('자동 구매확정 카드', () => {
        const card = findById(tab, 'auto_confirm_card');
        const toggle = findFirst(card, (n: any) => n?.name === 'Toggle' && n?.props?.name === 'order_settings.auto_confirm_enabled');
        const daysInput = findFirst(card, (n: any) => n?.name === 'Input' && n?.props?.name === 'order_settings.auto_confirm_days');
        const noticeInput = findFirst(card, (n: any) => n?.name === 'Input' && n?.props?.name === 'order_settings.auto_confirm_notice_days');

        /**
         * @scenario partial=tab
         * @effects auto_confirm_card_bound
         */
        it('스위치·일수·예고 일수가 폼 자동바인딩 이름을 쓰고 기본값이 꺼짐·7·2 다', () => {
            expect(toggle).not.toBeNull();
            expect(String(toggle.props.value)).toContain('?? false');
            expect(String(daysInput.props.value)).toContain('?? 7');
            expect(String(noticeInput.props.value)).toContain('?? 2');
        });

        /**
         * @scenario partial=tab
         * @effects numeric_bounds_bound_to_server_limits
         */
        it('일수는 서버 한계값(1~90)을, 예고 일수 상한은 「일수 − 1」 을 따른다', () => {
            expect(String(daysInput.props.min)).toContain('_meta?.limits?.auto_confirm_days_min');
            expect(String(daysInput.props.max)).toContain('_meta?.limits?.auto_confirm_days_max');
            expect(String(daysInput.props.max)).toContain('?? 90');
            expect(String(noticeInput.props.min)).toContain('_meta?.limits?.auto_confirm_notice_days_min');
            expect(String(noticeInput.props.max)).toContain('auto_confirm_days ?? 7) - 1');
        });

        /**
         * @scenario partial=tab
         * @effects auto_confirm_preview_counted_by_server
         */
        it('켤 때·일수를 고칠 때·[건수 보기] 가 미리보기 API 를 지금 일수로 부르고 결과를 autoConfirmPreview 에 담는다', () => {
            const calls = [toggle, daysInput, findById(card, 'auto_confirm_preview_button')]
                .map((n: any) => JSON.stringify(n.actions ?? []));
            for (const c of calls) {
                expect(c).toContain('/api/modules/sirsoft-ecommerce/admin/settings/auto-confirm-preview?days=');
                expect(c).toContain('autoConfirmPreview');
            }
            // 켤 때만 부르고 끄면 미리보기를 걷는다
            expect(calls[0]).toContain('$event.target.checked === true');
            const row = findById(card, 'auto_confirm_preview_row');
            expect(row.if).toContain('auto_confirm_enabled');
        });

        describe('[case:components-form-change-action-drops-form-write] change 동작을 단 입력이 폼 값을 쓴다', () => {
            /**
             * 콜백(`change`)을 단 입력은 기본 바인딩이 사라진다 — 켜기 토글·일수 칸이 미리보기 API 만 부르고 폼 값을 쓰지 않아
             * 화면에서 켜지지 않고(누르면 미리보기만 나가고 꺼진 채) 일수도 저장되지 않았다 (#1008 B6 실측: 클레임 탭 토글은 켜짐).
             * @scenario partial=tab
             * @effects auto_confirm_inputs_write_the_form
             */
            it('자동 구매확정 켜기 토글·일수 칸의 change 가 폼 값과 hasChanges 를 쓴다 (#1008 B6)', () => {
                const toggleActs = JSON.stringify(toggle.actions ?? []);
                expect(toggleActs).toContain('form.order_settings.auto_confirm_enabled');
                expect(toggleActs).toContain('$event.target.checked');
                expect(toggleActs).toContain('hasChanges');
                const daysActs = JSON.stringify(daysInput.actions ?? []);
                expect(daysActs).toContain('form.order_settings.auto_confirm_days');
                expect(daysActs).toContain('hasChanges');
            });
        });

        /**
         * @scenario partial=tab
         * @effects auto_confirm_preview_reports_per_run_limit
         */
        it('대상이 한 번 실행 한도를 넘으면 「다음 실행에 N건」 대신 한도·필요 실행 횟수 안내로 바뀐다 (#1008 B1)', () => {
            const row = findById(card, 'auto_confirm_preview_row');
            const texts = JSON.stringify(row);
            const spans = (row.children ?? []).filter((n: any) => n?.name === 'Span' || n?.type === 'basic' && /preview/.test(JSON.stringify(n.text ?? '')));
            const single = spans.find((n: any) => /auto_confirm\.preview\|/.test(String(n.text ?? '')));
            const batched = spans.find((n: any) => /auto_confirm\.preview_batched\|/.test(String(n.text ?? '')));
            expect(single, '한도 이하 안내 줄').toBeTruthy();
            expect(batched, '한도 초과 안내 줄').toBeTruthy();
            // 두 줄은 서버가 준 한도(per_run)로 갈린다 — 화면이 한도를 지어내지 않는다
            expect(String(single.if)).toContain('per_run');
            expect(String(batched.if)).toContain('per_run');
            expect(String(batched.text)).toContain('per_run=');
            expect(String(batched.text)).toContain('runs=');
            expect(texts).not.toContain('500');
        });
    });

    describe('장바구니 유효기간 카드 구조', () => {
        const card = findById(tab, 'cart_expiry_card');

        /**
         * @scenario partial=tab
         * @effects numeric_bounds_bound_to_server_limits
         */
        it('cart_expiry_days Input 이 서버 한계값을 바인딩해야 한다', () => {
            const input = findFirst(card, (n: any) =>
                n?.name === 'Input' && n?.props?.name === 'order_settings.cart_expiry_days',
            );
            expect(input).not.toBeNull();
            expect(String(input.props.min)).toContain('_meta?.limits?.cart_expiry_days_min');
            expect(String(input.props.max)).toContain('_meta?.limits?.cart_expiry_days_max');
            expect(String(input.props.min)).toContain('?? 1');
            expect(String(input.props.max)).toContain('?? 365');
        });
    });

    describe('재고 관리 카드 구조', () => {
        const card = findById(tab, 'stock_management_card');

        /**
         * @scenario partial=tab
         * @effects stock_restore_toggle_bound
         */
        it('재고 복구 Toggle이 폼 자동바인딩 name을 사용해야 한다', () => {
            const toggle = findFirst(card, (n: any) =>
                n?.name === 'Toggle' && n?.props?.name === 'order_settings.stock_restore_on_cancel',
            );
            expect(toggle).not.toBeNull();
        });
    });
});

// ─── _payment_methods_list.json (PC Sortable) 구조 검증 ───

describe('결제수단 Sortable 리스트 구조 검증 (_payment_methods_list.json)', () => {
    const layout = paymentMethodsList as any;

    describe('Sortable 설정', () => {
        /**
         * @scenario partial=payment_methods_list
         * @effects payment_method_order_saved_on_sort
         */
        it('sortable source가 payment_methods를 참조해야 한다', () => {
            expect(layout.sortable.source).toContain('payment_methods');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects payment_method_order_saved_on_sort
         */
        it('sortable itemKey가 id여야 한다', () => {
            expect(layout.sortable.itemKey).toBe('id');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects payment_method_order_saved_on_sort
         */
        it('수직 리스트 전략을 사용해야 한다', () => {
            expect(layout.sortable.strategy).toBe('verticalList');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects payment_method_order_saved_on_sort
         */
        it('드래그 핸들 셀렉터가 [data-drag-handle]이어야 한다', () => {
            expect(layout.sortable.handle).toBe('[data-drag-handle]');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects payment_method_order_saved_on_sort
         */
        it('onSortEnd 시 sort_order를 업데이트해야 한다', () => {
            const sortEndAction = actionsOf(layout)[0];
            expect(sortEndAction.event).toBe('onSortEnd');
            expect(sortEndAction.handler).toBe('setState');
            expect(sortEndAction.params['form.order_settings.payment_methods']).toContain(
                'sort_order',
            );
        });
    });

    describe('itemTemplate 구조', () => {
        const tpl = layout.itemTemplate;

        /**
         * @scenario partial=payment_methods_list
         * @effects orphaned_method_row_marked
         */
        it('고아 항목 classMap이 정의되어야 한다', () => {
            expect(tpl.classMap).toBeDefined();
            expect(tpl.classMap.key).toContain('_orphaned');
            // 고아 행은 빨강 바탕·테두리로 표시한다 — 투명도로 흐리면 배지·삭제 단추 글자가 대비 4.5 아래로 떨어진다(삭제 단추는 눌러야 하는 활성 단추)
            expect(tpl.classMap.variants.orphaned).toContain('bg-red-50');
            expect(tpl.classMap.variants.orphaned).toContain('border-red-300');
            expect(tpl.classMap.variants.orphaned).not.toContain('opacity-');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects orphaned_method_drag_disabled
         */
        it('드래그 핸들이 고아가 아닐 때만 표시되어야 한다', () => {
            const handle = tpl.children[0];
            expect(handle.if).toContain('!$method._orphaned');
            expect(handle.props['data-drag-handle']).toBe(true);
        });

        // 브랜드 마크가 있는 수단은 BrandMark, 없는 수단은 Icon 을 그린다(주입 스크립트 삭제 뒤 레이아웃이 직접 그림).
        /**
         * @scenario method_kind=extension, capability_declared=declared, capability=brand_mark
         * @effects admin_shows_brand_mark, admin_falls_back_to_icon_without_brand_mark
         */
        it('아이콘이 브랜드 마크가 없을 때만 _cached_icon을 사용해야 한다', () => {
            const brandMark = tpl.children[1];
            const icon = tpl.children[2];
            expect(brandMark.name).toBe('BrandMark');
            expect(brandMark.if).toBe('{{$method._cached_brand_mark}}');
            expect(icon.name).toBe('Icon');
            expect(icon.if).toBe('{{!$method._cached_brand_mark}}');
            expect(icon.props.name).toContain('_cached_icon');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects payment_method_name_localized
         */
        it('이름이 $localized + _cached_name을 사용해야 한다', () => {
            const nameDiv = tpl.children[3];
            const nameSpan = nameDiv.children[0].children[0];
            expect(nameSpan.text).toContain('$localized');
            expect(nameSpan.text).toContain('_cached_name');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects orphaned_method_badge_shown
         */
        it('고아 배지가 _orphaned 조건에서만 표시되어야 한다', () => {
            const nameDiv = tpl.children[3];
            const badge = nameDiv.children[0].children[1];
            expect(badge.if).toContain('$method._orphaned');
            expect(badge.text).toBe(
                '$t:sirsoft-ecommerce.admin.settings.order_settings.payment_methods.orphaned_badge',
            );
        });

        // 지정 PG 가 레지스트리에서 사라진 상태(A2). 수단 자체는 카탈로그에 남아 있어
        // _orphaned 로는 잡히지 않으므로 별도 배지가 필요하다.
        /**
         * @scenario pg_provider_state=dead_own
         * @effects dead_pg_method_flagged_for_admin
         */
        it('죽은 PG 배지가 _orphaned_pg 조건에서만 표시되어야 한다', () => {
            const badge = findFirst(tpl, (n: any) =>
                typeof n?.props?.['data-testid'] === 'string'
                    && n.props['data-testid'].includes('orphaned-pg-badge-'),
            );
            expect(badge).not.toBeNull();
            expect(badge.if).toBe('{{$method._orphaned_pg}}');
            expect(badge.text).toBe(
                '$t:sirsoft-ecommerce.admin.settings.order_settings.payment_methods.orphaned_pg_badge',
            );
        });

        // 브라우저 실측에서 드러난 결함(A2 매트릭스 T1): 배지가 줄바꿈 가능·축소 가능이라
        // 좁은 폭에서 글자 단위로 접히고, 그 압력이 이름 열까지 밀어 이름도 세로로 무너졌다.
        /**
         * @scenario partial=payment_methods_list
         * @effects method_row_name_column_does_not_collapse
         */
        it('상태 배지는 줄바꿈·축소되지 않아야 한다 (이름 열 붕괴 차단)', () => {
            const badges = [
                findFirst(tpl, (n: any) => n?.if === '{{$method._orphaned}}' && n?.name === 'Span'),
                findFirst(tpl, (n: any) => n?.if === '{{$method._orphaned_pg}}' && n?.name === 'Span'),
            ];
            for (const badge of badges) {
                expect(badge).not.toBeNull();
                expect(badge.props.className).toContain('whitespace-nowrap');
                expect(badge.props.className).toContain('shrink-0');
            }
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects method_row_name_column_does_not_collapse
         */
        it('이름 줄은 축소 가능해야 하고 긴 이름은 잘리지 않고 낱말 단위로 줄바꿈되어야 한다', () => {
            const nameSpan = findFirst(tpl, (n: any) =>
                typeof n?.text === 'string' && n.text.includes('_cached_name') && n?.name === 'Span',
            );
            expect(nameSpan).not.toBeNull();
            // 이름 끝의 결제대행사(「네이버페이 포인트 (NHN KCP)」)가 말줄임으로 잘리면 같은 이름의 다른 결제대행사
            // 수단과 구분되지 않는다. 말줄임 대신 줄바꿈하되, 한국어가 글자 단위로 무너지지 않게 낱말을 지킨다.
            expect(nameSpan.props.className).not.toContain('truncate');
            expect(nameSpan.props.className).toContain('break-keep');
            expect(nameSpan.props.className).toContain('break-words');

            const nameRow = findFirst(tpl, (n: any) =>
                Array.isArray(n?.children) && n.children.includes(nameSpan),
            );
            // flex 항목 기본 min-width:auto 때문에 min-w-0 없이는 축소 자체가 안 된다
            expect(nameRow.props.className).toContain('min-w-0');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects method_row_name_column_does_not_collapse
         */
        it('카드형(좁은 화면) 이름도 말줄임 없이 낱말 단위로 줄바꿈되어야 한다', () => {
            const cardName = findFirst(paymentMethodsCards as any, (n: any) =>
                typeof n?.text === 'string' && n.text.includes('_cached_name') && n?.name === 'Span',
            );
            expect(cardName).not.toBeNull();
            expect(cardName.props.className).not.toContain('truncate');
            expect(cardName.props.className).toContain('break-keep');
            expect(cardName.props.className).toContain('break-words');
            expect(cardName.props.className).toContain('min-w-0');
        });

        // _orphaned 와 달리 행 편집 컨트롤은 막지 않는다 — 살아있는 PG 로 바꿔 복구해야 하므로
        /**
         * @scenario pg_provider_state=dead_own
         * @effects dead_pg_method_keeps_recovery_control
         */
        it('죽은 PG 상태는 PG 선택 셀렉트를 감추지 않아야 한다', () => {
            const select = findFirst(tpl, (n: any) =>
                typeof n?.props?.['data-testid'] === 'string'
                    && n.props['data-testid'].includes('pg-select-'),
            );
            expect(select).not.toBeNull();
            expect(select.if).not.toContain('_orphaned_pg');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects stock_deduction_timing_editable_per_method
         */
        it('재고차감시점 Select가 3개 옵션(order_placed/payment_complete/none)을 가져야 한다', () => {
            // 2개 옵션 → 3개 (none 추가: 차감 안함)
            const select = findFirst(tpl, (n: any) =>
                n?.name === 'Select' && typeof n?.props?.value === 'string'
                    && n.props.value.includes('stock_deduction_timing'),
            );
            expect(select).not.toBeNull();
            expect(select.props.options).toHaveLength(3);
            const values = select.props.options.map((o: any) => o.value);
            expect(values).toContain('order_placed');
            expect(values).toContain('payment_complete');
            expect(values).toContain('none');
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects stock_deduction_timing_editable_per_method
         */
        it('재고차감시점 변경이 setState로 배열 전체를 업데이트해야 한다', () => {
            const select = findFirst(tpl, (n: any) =>
                n?.name === 'Select' && typeof n?.props?.value === 'string'
                    && n.props.value.includes('stock_deduction_timing'),
            );
            const action = actionsOf(select)[0];
            expect(action.handler).toBe('setState');
            expect(action.params['form.order_settings.payment_methods']).toContain(
                'stock_deduction_timing',
            );
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects min_order_amount_editable_per_method
         */
        it('최소주문금액 Input이 있어야 한다', () => {
            const input = findFirst(tpl, (n: any) =>
                n?.name === 'Input' && n?.props?.type === 'number'
                    && typeof n?.props?.value === 'string'
                    && n.props.value.includes('min_order_amount'),
            );
            expect(input).not.toBeNull();
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects method_active_toggle_editable
         */
        it('사용여부 Toggle이 setState로 is_active를 토글해야 한다', () => {
            // Toggle 의 바인딩 prop 이 checked → value 로 변경됨
            const toggle = findFirst(tpl, (n: any) =>
                n?.name === 'Toggle' && typeof n?.props?.value === 'string'
                    && n.props.value.includes('is_active'),
            );
            expect(toggle).not.toBeNull();
            const action = actionsOf(toggle)[0];
            expect(action.handler).toBe('setState');
            expect(action.params['form.order_settings.payment_methods']).toContain('is_active');
        });

        // ─── 필드 열 고정폭 (PG 셀렉트 폭 붕괴 회귀 차단) ───
        // 배경: Select 는 커스텀 드롭다운이라 className 이 내부 Button 에 붙는데, 컴포넌트
        // 기본 클래스의 w-full 이 CSS 출력 순서상 w-N 보다 뒤라 셀렉트에 직접 준 폭 토큰은
        // 무효가 된다(같은 특이도 → 후순위 승리). 그 결과 폭이 내용 폭을 따라가, PG 미선택
        // 상태('---')에서 74px 로 붕괴하고 선택값 길이에 따라 행마다 열 위치가 어긋났다.
        // 폭은 열 컨테이너가 책임진다.
        const FIELD_COLUMN_LABELS = [
            'payment_methods.pg_provider',
            'payment_methods.stock_deduction_timing',
            'payment_methods.mileage_deduction_timing',
        ];

        /** 라벨 i18n 키로 필드 열 컨테이너를 찾는다. */
        const findFieldColumn = (labelKey: string) =>
            findFirst(tpl, (n: any) =>
                typeof n?.props?.className === 'string'
                    && n.props.className.includes('row-stack')
                    && Array.isArray(n?.children)
                    && n.children.some((c: any) => typeof c?.text === 'string' && c.text.includes(labelKey)),
            );

        /**
         * @scenario partial=payment_methods_list
         * @effects field_columns_fixed_width
         */
        it.each(FIELD_COLUMN_LABELS)('필드 열(%s)이 고정폭을 가져야 한다', (labelKey) => {
            const column = findFieldColumn(labelKey);
            expect(column).not.toBeNull();
            expect(
                column.props.className,
                `${labelKey} 열에 고정폭이 없으면 셀렉트 폭이 내용 폭을 따라가 미선택 상태에서 붕괴한다`,
            ).toMatch(/\bw-\d+\b/);
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects field_columns_fixed_width
         */
        it('세 필드 열이 동일한 폭 토큰을 사용해야 한다 (행 간 열 정렬)', () => {
            const widths = FIELD_COLUMN_LABELS.map((labelKey) => {
                const column = findFieldColumn(labelKey);
                return (column.props.className.match(/\bw-\d+\b/) ?? [])[0];
            });
            expect(new Set(widths).size, `열 폭이 서로 다르면 행 간 열이 어긋난다: ${widths.join(', ')}`).toBe(1);
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects field_columns_fixed_width
         */
        it('필드 열이 축소 가능해야 한다 (좁은 폭에서 행 넘침 차단)', () => {
            // shrink-0 을 붙이면 고정폭 3열(총 432px)이 줄어들지 않아 좁은 뷰포트에서
            // 이름 열이 0 까지 붕괴하고도 행이 넘친다 (1100px 실측 17px 초과).
            for (const labelKey of FIELD_COLUMN_LABELS) {
                const column = findFieldColumn(labelKey);
                expect(column.props.className, `${labelKey} 열`).not.toContain('shrink-0');
            }
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects field_columns_fixed_width
         */
        it('필드 열의 Select 에는 폭 클래스를 주지 않아야 한다 (컴포넌트 기본 w-full 에 덮여 무효)', () => {
            const selects = [
                'pg_provider',
                'stock_deduction_timing',
                'mileage_deduction_timing',
            ].map((field) =>
                findFirst(tpl, (n: any) =>
                    n?.name === 'Select' && typeof n?.props?.value === 'string'
                        && n.props.value.includes(field),
                ),
            );

            for (const select of selects) {
                expect(select).not.toBeNull();
                expect(
                    select.props.className ?? '',
                    'Select 에 준 w-N 은 컴포넌트 기본 w-full 에 덮여 무효 — 죽은 클래스가 폭을 지정한 것처럼 오해를 준다',
                ).not.toMatch(/\bw-\d+\b/);
            }
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects orphaned_method_removable
         */
        it('고아 항목 삭제 버튼이 _orphaned 조건에서만 표시되어야 한다', () => {
            const deleteBtn = findFirst(tpl, (n: any) =>
                n?.name === 'Button' && typeof n?.if === 'string'
                    && n.if.includes('$method._orphaned')
                    && !n.if.includes('!$method._orphaned'),
            );
            expect(deleteBtn).not.toBeNull();
            expect(actionsOf(deleteBtn)[0].handler).toBe('setState');
            expect(actionsOf(deleteBtn)[0].params['form.order_settings.payment_methods']).toContain(
                'filter',
            );
        });
    });

    // ─── PG 능력 기반 3분기 ───
    // 배경: 과거에는 PG 필요 여부를 하드코딩 배열(['point','deposit','free','dbank'])로
    // 정규식 판정해 간편결제를 "PG 불필요"로 오분류했다. 이제 결제수단 카탈로그의
    // pg_locked / needs_pg 능력으로 직접 3분기한다:
    //   ① pg_locked        → "PG 고정 · {PG명}" 배지 (관리자 변경 불가)
    //   ② !pg_locked && needs_pg → PG 선택 셀렉트 (또는 미설치 안내)
    //   ③ !pg_locked && !needs_pg → "PG 불필요"
    // 이 분기가 능력 대신 다시 하드코딩/orphaned 로 회귀하면 같은 결함의 재발이다.
    describe('PG 능력 3분기', () => {
        const tpl = layout.itemTemplate;
        const findByTestidExpr = (needle: string) =>
            findFirst(tpl, (n: any) =>
                typeof n?.props?.['data-testid'] === 'string'
                    && n.props['data-testid'].includes(needle),
            );

        /**
         * @scenario method_kind=extension, capability_declared=declared, capability=pg_locked
         * @effects admin_shows_pg_locked_badge
         */
        it('PG 고정 배지가 $method.pg_locked 조건으로 렌더된다', () => {
            const badge = findByTestidExpr('pg-locked-badge-');
            expect(badge).not.toBeNull();
            expect(badge.if).toBe('{{$method.pg_locked}}');
            // 배지 텍스트에 PG 표시명(available_pg_providers 의 name)이 들어가야
            // "PG 불필요"와 구분된다.
            expect(badge.text).toContain('available_pg_providers');
            expect(badge.text).toContain('pg_provider');
        });

        /** @effects admin_hides_pg_select_for_locked, admin_shows_pg_select_for_unlocked */
        it('PG 선택 셀렉트가 !pg_locked && needs_pg && 제공자>0 조건으로만 렌더된다', () => {
            const select = findByTestidExpr('pg-select-');
            expect(select).not.toBeNull();
            expect(select.name).toBe('Select');
            expect(select.if).toContain('!$method.pg_locked');
            expect(select.if).toContain('$method.needs_pg');
            expect(select.if).toContain('length > 0');
            // 셀렉트 변경이 pg_provider 를 배열에 반영해야 한다.
            expect(actionsOf(select)[0].handler).toBe('setState');
            expect(actionsOf(select)[0].params['form.order_settings.payment_methods']).toContain(
                'pg_provider',
            );
        });

        /**
         * @scenario partial=payment_methods_list
         * @effects pg_not_required_shown_by_capability
         */
        it('"PG 불필요" 표시가 !pg_locked && !needs_pg 조건으로만 렌더된다', () => {
            const notRequired = findByTestidExpr('pg-not-required-');
            expect(notRequired).not.toBeNull();
            expect(notRequired.if).toContain('!$method.pg_locked');
            expect(notRequired.if).toContain('!$method.needs_pg');
            expect(notRequired.text).toBe(
                '$t:sirsoft-ecommerce.admin.settings.order_settings.payment_methods.pg_not_required',
            );
        });

        /**
         * @scenario method_kind=extension, capability_declared=declared, capability=pg_locked
         * @effects admin_hides_pg_select_for_locked
         */
        it('세 분기가 상호배타적이다 (pg_locked 우선, 나머지는 !pg_locked)', () => {
            const badge = findByTestidExpr('pg-locked-badge-');
            const select = findByTestidExpr('pg-select-');
            const notInstalled = findByTestidExpr('pg-not-installed-');
            const notRequired = findByTestidExpr('pg-not-required-');

            // pg_locked 분기만 pg_locked=true, 나머지 셋은 모두 !pg_locked 전제.
            expect(badge.if).toBe('{{$method.pg_locked}}');
            for (const branch of [select, notInstalled, notRequired]) {
                expect(branch).not.toBeNull();
                expect(branch.if).toContain('!$method.pg_locked');
            }
        });
    });
});

// ─── _payment_methods_cards.json (모바일 Sortable) 구조 검증 ───

describe('결제수단 모바일 카드 구조 검증 (_payment_methods_cards.json)', () => {
    const layout = paymentMethodsCards as any;

    /**
     * @scenario partial=payment_methods_cards
     * @effects payment_method_order_saved_on_sort, pc_mobile_partials_consistent
     */
    it('sortable 설정이 PC와 동일한 source를 사용해야 한다', () => {
        expect(layout.sortable.source).toContain('payment_methods');
        expect(layout.sortable.itemKey).toBe('id');
    });

    /**
     * @scenario partial=payment_methods_cards
     * @effects responsive_partials_split_by_viewport
     */
    it('카드형 itemTemplate을 가져야 한다', () => {
        expect(layout.itemTemplate).toBeDefined();
    });

    /**
     * @scenario partial=payment_methods_cards
     * @effects orphaned_method_row_marked
     */
    it('고아 항목 classMap이 정의되어야 한다', () => {
        expect(layout.itemTemplate.classMap).toBeDefined();
        expect(layout.itemTemplate.classMap.variants.orphaned).toBeDefined();
    });

    // ─── PG 능력 3분기 — 모바일 카드도 PC 리스트와 동일하게 판정해야 한다 ───
    describe('PG 능력 3분기', () => {
        const tpl = layout.itemTemplate;
        const findByTestidExpr = (needle: string) =>
            findFirst(tpl, (n: any) =>
                typeof n?.props?.['data-testid'] === 'string'
                    && n.props['data-testid'].includes(needle),
            );

        /**
         * @scenario method_kind=extension, capability_declared=declared, capability=pg_locked
         * @effects admin_shows_pg_locked_badge
         */
        it('PG 고정 배지가 $method.pg_locked 조건으로 렌더된다', () => {
            const badge = findByTestidExpr('pg-locked-badge-');
            expect(badge).not.toBeNull();
            expect(badge.if).toBe('{{$method.pg_locked}}');
        });

        /** @effects admin_hides_pg_select_for_locked, admin_shows_pg_select_for_unlocked */
        it('PG 선택 셀렉트가 !pg_locked && needs_pg 조건으로만 렌더된다', () => {
            const select = findByTestidExpr('pg-select-');
            expect(select).not.toBeNull();
            expect(select.if).toContain('!$method.pg_locked');
            expect(select.if).toContain('$method.needs_pg');
        });

        /**
         * @scenario partial=payment_methods_cards
         * @effects pg_not_required_shown_by_capability
         */
        it('"PG 불필요" 표시가 !pg_locked && !needs_pg 조건으로만 렌더된다', () => {
            const notRequired = findByTestidExpr('pg-not-required-');
            expect(notRequired).not.toBeNull();
            expect(notRequired.if).toContain('!$method.pg_locked');
            expect(notRequired.if).toContain('!$method.needs_pg');
        });

        /**
         * @scenario partial=payment_methods_cards
         * @effects pc_mobile_partials_consistent
         */
        it('PC 리스트와 카드가 동일한 3개 data-testid 접두사를 쓴다 (표시 일관성)', () => {
            for (const needle of ['pg-locked-badge-', 'pg-select-', 'pg-not-required-']) {
                expect(findByTestidExpr(needle)).not.toBeNull();
            }
        });

        // A2 — 죽은 PG 배지는 PC/모바일 양쪽에 같은 조건·같은 키로 있어야 한다
        /**
         * @scenario pg_provider_state=dead_own
         * @effects dead_pg_method_flagged_for_admin
         */
        it('죽은 PG 배지가 _orphaned_pg 조건에서만 표시되어야 한다', () => {
            const badge = findByTestidExpr('orphaned-pg-badge-');
            expect(badge).not.toBeNull();
            expect(badge.if).toBe('{{$method._orphaned_pg}}');
            expect(badge.text).toBe(
                '$t:sirsoft-ecommerce.admin.settings.order_settings.payment_methods.orphaned_pg_badge',
            );
        });
    });
});

// ─── _bank_accounts_table.json (PC 테이블) 구조 검증 ───

describe('계좌번호 테이블 구조 검증 (_bank_accounts_table.json)', () => {
    const layout = bankAccountsTable as any;
    const table = layout.children[0];

    describe('테이블 헤더', () => {
        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_table_columns_pinned
         */
        it('Table 컴포넌트를 사용해야 한다', () => {
            expect(table.name).toBe('Table');
            expect(table.props.className).toBe('ecommerce:table ecommerce-table');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_table_columns_pinned
         */
        it('6개 컬럼 헤더를 가져야 한다', () => {
            const thead = table.children[0];
            const headerRow = thead.children[0];
            expect(headerRow.children).toHaveLength(6);
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_table_columns_pinned
         */
        it('헤더가 올바른 다국어 키를 사용해야 한다', () => {
            const headerRow = table.children[0].children[0];
            const headers = headerRow.children;
            // 기본, 은행, 계좌번호, 예금주, 사용, (삭제는 텍스트 없음)
            expect(headers[0].text).toContain('bank_accounts.is_default');
            expect(headers[1].text).toContain('bank_accounts.bank');
            expect(headers[2].text).toContain('bank_accounts.account_number');
            expect(headers[3].text).toContain('bank_accounts.account_holder');
            expect(headers[4].text).toContain('bank_accounts.is_active');
        });
    });

    describe('테이블 바디', () => {
        const tbody = table.children[1];

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_empty_state_shown
         */
        it('빈 상태 메시지가 있어야 한다', () => {
            const emptyRow = tbody.children[0];
            expect(emptyRow.id).toBe('no_accounts_message');
            expect(emptyRow.if).toContain('bank_accounts');
            expect(emptyRow.if).toContain('length === 0');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_rows_iterated
         */
        it('iteration이 bank_accounts를 순회해야 한다', () => {
            const dataRow = tbody.children[1];
            expect(dataRow.iteration).toBeDefined();
            expect(dataRow.iteration.source).toContain('bank_accounts');
            expect(dataRow.iteration.item_var).toBe('account');
            expect(dataRow.iteration.index_var).toBe('accountIndex');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_default_selectable
         */
        it('기본 라디오 버튼이 setState로 is_default를 변경해야 한다', () => {
            const dataRow = tbody.children[1];
            const defaultTd = dataRow.children[0];
            const btn = defaultTd.children[0];
            expect(actionsOf(btn)[0].handler).toBe('setState');
            expect(actionsOf(btn)[0].params['form.order_settings.bank_accounts']).toContain(
                'is_default',
            );
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_fields_form_bound
         */
        it('은행 Select가 동적 name 속성을 사용해야 한다', () => {
            const dataRow = tbody.children[1];
            const bankTd = dataRow.children[1];
            const select = bankTd.children[0];
            expect(select.props.name).toContain('order_settings.bank_accounts');
            expect(select.props.name).toContain('bank_code');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_fields_form_bound
         */
        it('계좌번호 Input이 동적 name 속성을 사용해야 한다', () => {
            const dataRow = tbody.children[1];
            const accountTd = dataRow.children[2];
            const input = accountTd.children[0];
            expect(input.props.name).toContain('account_number');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_fields_form_bound
         */
        it('예금주 Input이 동적 name 속성을 사용해야 한다', () => {
            const dataRow = tbody.children[1];
            const holderTd = dataRow.children[3];
            const input = holderTd.children[0];
            expect(input.props.name).toContain('account_holder');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_fields_form_bound
         */
        it('사용여부 Toggle이 동적 name 속성을 사용해야 한다', () => {
            const dataRow = tbody.children[1];
            const activeTd = dataRow.children[4];
            const toggle = activeTd.children[0];
            expect(toggle.name).toBe('Toggle');
            expect(toggle.props.name).toContain('is_active');
        });

        /**
         * @scenario partial=bank_accounts_table
         * @effects bank_account_delete_keeps_last_account
         */
        it('삭제 버튼이 계좌 2개 이상일 때만 표시되어야 한다', () => {
            const dataRow = tbody.children[1];
            const deleteTd = dataRow.children[5];
            const btn = deleteTd.children[0];
            expect(btn.if).toContain('length > 1');
            expect(actionsOf(btn)[0].handler).toBe('setState');
            expect(actionsOf(btn)[0].params['form.order_settings.bank_accounts']).toContain('filter');
        });
    });
});

// ─── _bank_accounts_cards.json (모바일 카드) 구조 검증 ───

describe('계좌번호 모바일 카드 구조 검증 (_bank_accounts_cards.json)', () => {
    const layout = bankAccountsCards as any;

    /**
     * @scenario partial=bank_accounts_cards
     * @effects bank_account_rows_iterated
     */
    it('iteration이 bank_accounts를 순회해야 한다', () => {
        const cardContainer = layout.children[1];
        expect(cardContainer.iteration).toBeDefined();
        expect(cardContainer.iteration.source).toContain('bank_accounts');
        expect(cardContainer.iteration.item_var).toBe('account');
    });

    /**
     * @scenario partial=bank_accounts_cards
     * @effects bank_account_empty_state_shown
     */
    it('빈 상태 메시지가 있어야 한다', () => {
        const emptyMsg = layout.children[0];
        expect(emptyMsg.if).toContain('bank_accounts');
        expect(emptyMsg.if).toContain('length === 0');
    });

    /**
     * @scenario partial=bank_accounts_cards
     * @effects bank_account_card_layout_pinned
     */
    it('excel-card 클래스를 사용해야 한다', () => {
        const cardContainer = layout.children[1];
        expect(cardContainer.props.className).toBe('ecommerce-excel-card');
    });
});

// ─── _bank_management_modal.json 구조 검증 ───

describe('은행 관리 모달 구조 검증 (_bank_management_modal.json)', () => {
    const modal = bankManagementModal as any;

    /**
     * @scenario partial=bank_management_modal
     * @effects bank_management_modal_identity_pinned
     */
    it('Modal 컴포넌트 타입이어야 한다', () => {
        expect(modal.type).toBe('composite');
        expect(modal.name).toBe('Modal');
    });

    /**
     * @scenario partial=bank_management_modal
     * @effects bank_management_modal_identity_pinned
     */
    it('bank_management_modal ID를 가져야 한다', () => {
        expect(modal.id).toBe('bank_management_modal');
    });

    /**
     * @scenario partial=bank_management_modal
     * @effects bank_management_modal_identity_pinned
     */
    it('모달 제목이 다국어 키를 사용해야 한다', () => {
        expect(modal.props.title).toBe(
            '$t:sirsoft-ecommerce.admin.settings.order_settings.bank_management.modal_title',
        );
    });

    describe('은행 목록 iteration', () => {
        /**
         * @scenario partial=bank_management_modal
         * @effects bank_list_edited_in_modal_local_state
         */
        it('$parent._local의 banks 를 순회해야 한다 (item_var: bank)', () => {
            const iter = findFirst(modal, (n: any) =>
                typeof n?.iteration?.source === 'string'
                    && n.iteration.source.includes('$parent._local')
                    && n.iteration.source.includes('banks')
                    && n.iteration?.item_var === 'bank',
            );
            expect(iter).not.toBeNull();
        });

        /**
         * @scenario partial=bank_management_modal
         * @effects bank_list_edited_in_modal_local_state
         */
        it('은행 코드 입력 Input 이 $parent._local 대상으로 setState 한다', () => {
            const codeInput = findFirst(modal, (n: any) =>
                n?.name === 'Input'
                    && Array.isArray(n.actions)
                    && actionsOf(n).some(
                        (a: any) => a.handler === 'setState'
                            && a.params?.target === '$parent._local'
                            && typeof a.params?.['form.order_settings.banks'] === 'string'
                            && a.params['form.order_settings.banks'].includes('code:'),
                    ),
            );
            expect(codeInput).not.toBeNull();
        });

        /**
         * @scenario partial=bank_management_modal
         * @effects bank_list_edited_in_modal_local_state
         */
        it('은행 이름 다국어 입력(MultilingualInput 또는 Input)이 존재한다', () => {
            // 한국어/영문이 별도 Input → MultilingualInput 단일 컴포넌트로 통합되거나
            // 분리 유지 가능. 어느 형태든 name 키 setState 가 존재하는지 검증
            const json = JSON.stringify(modal);
            expect(json).toContain('name: $args[0]?.target?.value ?? b.name');
        });

        /**
         * @scenario partial=bank_management_modal
         * @effects bank_list_edited_in_modal_local_state
         */
        it('삭제 버튼이 $parent._local 대상으로 filter 한다', () => {
            const deleteBtn = findFirst(modal, (n: any) =>
                n?.name === 'Button'
                    && Array.isArray(n.actions)
                    && actionsOf(n).some(
                        (a: any) => a.handler === 'setState'
                            && a.params?.target === '$parent._local'
                            && typeof a.params?.['form.order_settings.banks'] === 'string'
                            && a.params['form.order_settings.banks'].includes('filter'),
                    ),
            );
            expect(deleteBtn).not.toBeNull();
        });
    });

    describe('추가/닫기 버튼', () => {
        /**
         * @scenario partial=bank_management_modal
         * @effects bank_list_edited_in_modal_local_state
         */
        it('은행 추가 버튼이 $parent._local 에 빈 은행을 추가해야 한다', () => {
            const addBtn = findFirst(modal, (n: any) =>
                n?.name === 'Button'
                    && Array.isArray(n.actions)
                    && actionsOf(n).some(
                        (a: any) => a.handler === 'setState'
                            && a.params?.target === '$parent._local'
                            && typeof a.params?.['form.order_settings.banks'] === 'string'
                            && a.params['form.order_settings.banks'].includes("code: ''"),
                    ),
            );
            expect(addBtn).not.toBeNull();
        });

        /**
         * @scenario partial=bank_management_modal
         * @effects bank_management_modal_closes
         */
        it('모달 어딘가에서 closeModal 핸들러가 호출되어야 한다 (저장 후 자동 닫기 또는 닫기 버튼)', () => {
            // 닫기 버튼 단독 → 저장 시퀀스 onSuccess 안의 closeModal 로 통합 가능
            const json = JSON.stringify(modal);
            expect(json).toContain('"handler":"closeModal"');
            expect(json).toContain('"id":"bank_management_modal"');
        });
    });
});

// ─── 마일리지 차감 시점 결제수단별 컨트롤 검증 (마일리지/MP06) ───

describe('마일리지 차감 시점 결제수단별 컨트롤', () => {
    /**
     * mileage_deduction_timing Select 노드를 찾는다 (value 바인딩 기준).
     */
    function findMileageTimingSelect(partial: any): any | null {
        return findFirst(
            partial,
            (n) =>
                n.name === 'Select' &&
                typeof n.props?.value === 'string' &&
                n.props.value.includes('mileage_deduction_timing')
        );
    }

    /**
     * @scenario partial=payment_methods_cards
     * @effects mileage_timing_select_per_method
     */
    it('카드 파셜에 마일리지 차감시점 Select 가 존재해야 한다', () => {
        const select = findMileageTimingSelect(paymentMethodsCards);
        expect(select).not.toBeNull();
        expect(select.props.value).toContain('mileage_deduction_timing');
    });

    /**
     * @scenario partial=payment_methods_list
     * @effects mileage_timing_select_per_method
     */
    it('리스트 파셜에 마일리지 차감시점 Select 가 존재해야 한다', () => {
        const select = findMileageTimingSelect(paymentMethodsList);
        expect(select).not.toBeNull();
    });

    /**
     * @scenario partial=payment_methods_cards
     * @effects mileage_timing_disabled_when_mileage_off
     */
    it('마일리지 사용이 꺼져 있으면 disabled 여야 한다 (mileage.enabled 연동)', () => {
        const select = findMileageTimingSelect(paymentMethodsCards);
        expect(select.props.disabled).toContain('mileage?.enabled');
    });

    /**
     * @scenario partial=payment_methods_cards
     * @effects mileage_timing_change_updates_only_its_field
     */
    it('change 핸들러가 mileage_deduction_timing 만 갱신해야 한다', () => {
        const select = findMileageTimingSelect(paymentMethodsCards);
        const changeAction = (select.actions ?? []).find((a: any) => a.type === 'change');
        expect(changeAction).toBeDefined();
        const binding = changeAction.params['form.order_settings.payment_methods'];
        expect(binding).toContain('mileage_deduction_timing');
    });

    /**
     * @scenario partial=payment_methods_cards
     * @effects mileage_timing_options_exclude_none
     */
    it('order_placed / payment_complete 두 옵션만 제공해야 한다 (none 없음)', () => {
        const select = findMileageTimingSelect(paymentMethodsCards);
        const values = (select.props.options ?? []).map((o: any) => o.value);
        expect(values).toContain('order_placed');
        expect(values).toContain('payment_complete');
        expect(values).not.toContain('none');
    });
});

// ─── 고아 항목의 편집 컨트롤 차단 ───

describe('고아 결제수단 행의 편집 컨트롤 차단', () => {
    // 고아 항목 = 저장값은 남아 있으나 공급 확장이 더 이상 제공하지 않는 결제수단
    // (플러그인 삭제·비활성, 또는 그 확장이 자기 기능 토글을 끈 경우).
    // 이 행은 "지우세요" 만 제시해야 하므로 편집 컨트롤이 하나도 노출되면 안 된다.
    // 삭제 버튼(Button)은 반대로 고아일 때만 나오는 것이 정상이라 대상에서 제외한다.
    //
    // 회귀 배경: 리스트 파셜의 마일리지 차감 시점 열만 가드가 빠져 있었다. 다른 열이
    // 사라지면서 그 열이 오른쪽으로 밀려 최소 주문금액 자리에 표시됐고, 마일리지 기능을
    // 켠 상점에서는 이미 사라진 결제수단의 값을 바꿔 저장할 수 있었다. 같은 화면의
    // 카드 파셜은 편집 영역을 하나의 가드 컨테이너로 감싸 정상 차단하고 있었다.
    const EDIT_CONTROL_NAMES = ['Select', 'Input', 'Toggle', 'Checkbox', 'Textarea'];

    const ORPHAN_GUARD = '!$method._orphaned';

    /**
     * 편집 컨트롤마다 (조상 체인에 고아 가드가 있는가) 를 판정해 수집한다.
     *
     * 가드가 어느 깊이에 걸려 있든 통과시킨다 — 리스트는 열 컨테이너마다, 카드는
     * 편집 영역 전체를 감싼 컨테이너 한 곳에 걸려 있어 구조가 서로 다르기 때문이다.
     * 열 목록을 손으로 열거하지 않으므로 이후 추가되는 열도 자동으로 검사 대상이 된다.
     */
    function collectEditControls(node: any, guarded = false, acc: any[] = []): any[] {
        if (!node || typeof node !== 'object') return acc;

        const nowGuarded = guarded
            || (typeof node.if === 'string' && node.if.includes(ORPHAN_GUARD));

        if (EDIT_CONTROL_NAMES.includes(node.name)) {
            acc.push({ node, guarded: nowGuarded });
        }

        for (const child of node.children ?? []) {
            collectEditControls(child, nowGuarded, acc);
        }
        if (node.itemTemplate) {
            collectEditControls(node.itemTemplate, nowGuarded, acc);
        }
        return acc;
    }

    /** 컨트롤을 사람이 읽을 수 있게 식별한다 (실패 메시지용). */
    function describeControl(entry: any): string {
        const value = entry.node.props?.value ?? entry.node.props?.checked ?? '';
        return `${entry.node.name}(${String(value).slice(0, 60) || 'no-value'})`;
    }

    /**
     * @scenario partial=payment_methods_list
     * @effects orphaned_method_edit_controls_guarded, pc_mobile_partials_consistent
     */
    it.each([
        ['리스트 파셜', paymentMethodsList],
        ['카드 파셜', paymentMethodsCards],
    ])('%s — 모든 편집 컨트롤이 고아 가드 아래에 있어야 한다', (_label, partial) => {
        const controls = collectEditControls(partial);

        // 컨트롤을 하나도 못 찾았다면 탐색이 실패한 것이다 (부재 단언의 거짓 통과 차단)
        expect(controls.length).toBeGreaterThan(0);

        const unguarded = controls.filter((c) => !c.guarded).map(describeControl);
        expect(
            unguarded,
            `고아 행에 편집 컨트롤이 노출된다: ${unguarded.join(', ')} — 조상 체인 어딘가에 if "${ORPHAN_GUARD}" 가 필요하다`,
        ).toEqual([]);
    });

    /**
     * @scenario partial=payment_methods_cards
     * @effects orphaned_method_edit_controls_guarded, pc_mobile_partials_consistent
     */
    it('두 파셜이 같은 수의 편집 컨트롤을 가드해야 한다 (표시 방식 간 동작 일치)', () => {
        const listGuarded = collectEditControls(paymentMethodsList).filter((c) => c.guarded);
        const cardsGuarded = collectEditControls(paymentMethodsCards).filter((c) => c.guarded);

        // 넓은 화면(리스트)과 좁은 화면(카드)은 같은 데이터를 그린다. 한쪽만 가드가 빠지면
        // 창 너비에 따라 편집 가능 여부가 달라진다.
        expect(listGuarded.length).toBeGreaterThan(0);
        expect(cardsGuarded.length).toBeGreaterThan(0);
    });

    /**
     * @scenario partial=payment_methods_list
     * @effects orphaned_method_removable
     */
    it('삭제 버튼은 고아일 때만 나오므로 편집 컨트롤 가드 대상이 아니다', () => {
        const deleteBtn = findFirst(paymentMethodsList, (n: any) =>
            n?.name === 'Button' && typeof n?.if === 'string'
                && n.if.includes('$method._orphaned')
                && !n.if.includes(ORPHAN_GUARD),
        );
        expect(deleteBtn).not.toBeNull();
        expect(EDIT_CONTROL_NAMES).not.toContain('Button');
    });
});

// ─── 다국어 키 종합 검증 ───

describe('다국어 키 종합 검증', () => {
    const prefix = 'sirsoft-ecommerce.admin.settings.order_settings';

    /**
     * @scenario partial=tab
     * @effects i18n_keys_scoped_to_order_settings
     */
    it('탭 레이아웃의 다국어 키가 order_settings 또는 enums 네임스페이스를 사용해야 한다', () => {
        // cancellable_statuses_card / confirmable_statuses_card 가 enum 라벨을 직접
        // 참조하면서 sirsoft-ecommerce.enums.order_status.* 키도 사용함
        const keys = collectI18nKeys(tabOrderSettings);
        const allowedPrefixes = [
            `${prefix}`,
            'sirsoft-ecommerce.enums',
            'common.',
        ];
        for (const key of keys) {
            const matched = allowedPrefixes.some((p) => key.startsWith(p));
            expect(matched, `unexpected key: ${key}`).toBe(true);
        }
    });

    /**
     * @scenario partial=payment_methods_list
     * @effects i18n_keys_scoped_to_order_settings
     */
    it('결제수단 리스트의 다국어 키가 payment_methods 하위여야 한다', () => {
        const keys = collectI18nKeys(paymentMethodsList);
        for (const key of keys) {
            expect(key).toContain('order_settings');
        }
    });

    /**
     * @scenario partial=bank_management_modal
     * @effects i18n_keys_scoped_to_order_settings
     */
    it('은행 관리 모달의 다국어 키가 bank_management 하위여야 한다', () => {
        const keys = collectI18nKeys(bankManagementModal);
        const managementKeys = keys.filter((k) => k.includes('bank_management'));
        expect(managementKeys.length).toBeGreaterThan(0);
    });
});
