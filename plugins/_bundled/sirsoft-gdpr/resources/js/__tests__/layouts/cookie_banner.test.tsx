/**
 * 쿠키 동의 배너 Layout Extension (W-1)
 *
 * @description
 * - extension_point: user_global_overlay (sirsoft-basic _user_base 가 사전에 정의)
 * - banner_enabled === true && !has_consented && dismissedFor(닫은 주체) !== 현재 사용자 조건 표시
 * - 모두 동의 / 필수만 사용 / 환경설정 / 정책 링크 제공
 * - 환경설정은 모달이 아니라 배너 내부 인라인 펼침 패널 (gdpr_preferences_panel)
 * - banner_position 4종 분기 (bottom_bar / bottom_left_popup / bottom_right_popup / centered_modal)
 *   - bottom_bar 는 화면 하단 풀폭 팝업 카드 (bottom-4 left-4 right-4 rounded-lg)
 */

import { describe, it, expect } from 'vitest';
import extension from '../../../extensions/cookie_banner.json';
import editorSpec from '../../../../editor-spec.json';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { findById, collectHandlers, collectGdprI18nKeys, type AnyNode , serializeForSearch, pluginClassTextColors, TAILWIND_GRAY_400, TAILWIND_GRAY_500 } from './helpers';
import { asArray } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { pickLocalized } from '@core/support/localeTag';

/** 편집기 규격에서 데이터소스 견본 하나를 찾는다 */
function findSample(node: any, id: string): any {
    if (!node || typeof node !== 'object') return undefined;
    if (!Array.isArray(node) && node[id]?.data) return node[id];
    for (const v of Object.values(node)) {
        const found = findSample(v, id);
        if (found) return found;
    }
    return undefined;
}

describe('extensions/cookie_banner.json — 쿠키 동의 배너', () => {
    const root = extension as unknown as AnyNode & {
        extension_point?: string;
        mode?: string;
        components?: AnyNode[];
        modals?: AnyNode[];
        priority?: number;
    };

    describe('시각 편집기 상태 견본', () => {
        /**
         * 편집기 견본 사용자는 로그인한 회원이다 — 견본 동의 응답이 비회원이면 배너 조건(응답 주체 = 지금 사용자)이 거짓이라 골라도 그려지지 않는다.
         *
         * @scenario surface=extension_meta
         * @effects editor_banner_state_draws_banner
         */
        it('「쿠키 배너 표시」 상태의 견본은 로그인한 견본 사용자에게 배너를 그린다', () => {
            const states: any[] = [];
            const walk = (n: any): void => {
                if (Array.isArray(n)) n.forEach(walk);
                else if (n && typeof n === 'object') {
                    if (n.id === 'gdpr_cookie_banner_visible') states.push(n);
                    Object.values(n).forEach(walk);
                }
            };
            walk(editorSpec);
            expect(states).toHaveLength(1);
            const base = findSample(editorSpec, 'gdprPublicSettings');
            const samples = { gdprPublicSettings: base, ...states[0].sampleDataOverrides.byDataSourceId };
            const banner = findById(root, 'gdpr_cookie_banner') as { if?: string };
            const visible = (user: unknown) => new DataBindingEngine().evaluateExpression(String(banner.if).slice(2, -2), { ...samples, _global: { currentUser: user } });
            expect(visible({ uuid: 'sample-uuid-current-user' })).toBe(true);
        });
    });

    describe('Extension 메타데이터', () => {
        /**
         * @scenario surface=extension_meta
         * @effects banner_extension_injects_overlay_with_data_sources
         */
        it('extension_point 가 user_global_overlay 이다 (sirsoft-basic _user_base 가 사전 정의)', () => {
            expect(root.extension_point).toBe('user_global_overlay');
        });

        /** @effects banner_extension_injects_overlay_with_data_sources */
        it('mode 는 append (default 컴포넌트 뒤에 추가)', () => {
            expect(root.mode).toBe('append');
        });

        /** @effects banner_extension_injects_overlay_with_data_sources */
        it('priority 는 50 (높은 우선순위)', () => {
            expect(root.priority).toBe(50);
        });

        /** @effects banner_extension_injects_overlay_with_data_sources */
        it('gdprPublicSettings 데이터소스가 포함된다', () => {
            const ds = (root as { data_sources?: AnyNode[] }).data_sources ?? [];
            const settings = ds.find((d) => d.id === 'gdprPublicSettings');
            expect(settings).toBeTruthy();
            expect((settings as { auth_required?: boolean }).auth_required).toBe(false);
        });

        /** @effects banner_extension_injects_overlay_with_data_sources */
        it('gdprMyConsent 데이터소스가 포함된다 (현재 방문자 동의 완료 여부, auth_mode:optional)', () => {
            // 회귀 가드: 새로고침 후에도 배너 재출력 방지를 위한 서버 조회 데이터소스.
            // /api/plugins/sirsoft-gdpr/consent/cookie/status — 회원/게스트 통합 응답.
            // auth_mode:optional 은 회원 토큰이 있으면 함께 전송하여 서버가 회원 동의 상태를 반환하게 한다.
            // 토큰을 보내지 않으면 (auth_required:false) 서버 라우트 optional.sanctum 가 항상 게스트로 인식
            // → 회원 컨텍스트 누락으로 has_consented:false 가 잘못 반환되어 배너가 다시 뜸.
            const ds = (root as { data_sources?: AnyNode[] }).data_sources ?? [];
            const myConsent = ds.find((d) => d.id === 'gdprMyConsent');
            expect(myConsent).toBeTruthy();
            expect((myConsent as { endpoint?: string }).endpoint).toBe(
                '/api/plugins/sirsoft-gdpr/consent/cookie/status'
            );
            expect((myConsent as { auth_mode?: string }).auth_mode).toBe('optional');
        });

        /** @effects banner_extension_injects_overlay_with_data_sources */
        it('modals 섹션이 없다 (환경설정은 인라인 펼침으로 처리)', () => {
            // 회귀 가드: 이전엔 gdpr_preferences_modal 모달을 분리 정의했으나
            // 배너 내부 인라인 펼침 패널(gdpr_preferences_panel)로 통합됨.
            expect(root.modals ?? []).toHaveLength(0);
        });
    });

    describe('주입 컴포넌트', () => {
        /** @effects banner_component_injected_first */
        it('components 배열의 첫 컴포넌트가 gdpr_cookie_banner', () => {
            const first = root.components?.[0];
            expect((first as { id?: string })?.id).toBe('gdpr_cookie_banner');
        });
    });

    describe('배너 표시 조건', () => {
        const banner = findById(root, 'gdpr_cookie_banner');

        /**
         * @scenario surface=visibility
         * @effects banner_shows_until_current_subject_dismisses
         */
        it('배너 컴포넌트가 존재한다', () => {
            expect(banner).toBeTruthy();
        });

        /** @effects banner_shows_until_current_subject_dismisses */
        it('banner_enabled + 받는 중 가드 + 신원 일치 + has_consented + dismissedFor 조건 — 데이터소스 경로는 한 단계 (?.data?.<key>)', () => {
            // 회귀 가드:
            // 1. ResponseHelper::success($msg, $data) 응답은 데이터소스에서 그대로 보존되므로 단일 객체 응답은 `<id>.data.<key>` 한 단계 경로.
            //    과거 통합본에서 `?.data?.data?` 두 단계로 작성되어 항상 undefined → if false → 배너 미출력 사고.
            // 2. _global.gdprBannerDismissedFor 만으로는 새로고침 시 휘발 — 서버 조회 (gdprMyConsent.has_consented) 가 우선이며 클릭 직후 즉시 사라지는 효과만 글로벌 상태가 보장.
            // 3. needs_renewal=true 일 때도 배너만 노출 (모달 폐기 — 결정 모달/배너 중복 제거). 배너 본문에 사유 안내 + 회원 한정 "현 상태 유지" 액션 통합.
            // 4. dismissedFor 는 "누가 닫았는지"(uuid|'guest') 를 저장해 현재 사용자(_global.currentUser?.uuid)와 비교한다.
            //    boolean(gdprBannerDismissed) 만 저장하던 이전 방식은 게스트로 닫은 뒤 미동의 계정으로 로그인해도
            //    배너가 계속 숨겨지는 회귀가 있었다 (닫은 주체를 구분하지 않았기 때문).
            // 5. 동의 상태를 받는 중(undefined)이면 띄우지 않는다 — 설정 응답이 먼저 오면 동의를 마친 방문자에게도
            //    배너가 잠깐 보였다. 받기에 실패(null)하면 동의를 다시 받도록 띄운다.
            // 6. 동의 상태가 지금 사용자의 것(is_member 와 로그인 여부 일치)일 때만 판정한다 — 로그인 직후 앞 게스트의 값을 잇지 않는다.
            expect(banner?.if).toBe(
                "{{gdprPublicSettings?.data?.banner_enabled === true && gdprMyConsent !== undefined && (gdprMyConsent === null || (gdprMyConsent?.data?.is_member === true) === !!_global.currentUser?.uuid) && gdprMyConsent?.data?.has_consented !== true && _global.gdprBannerDismissedFor !== (_global.currentUser?.uuid ?? 'guest')}}"
            );
        });

        /**
         * 회귀 가드 — 게스트로 배너를 닫은 뒤 미동의 계정으로 로그인해도 배너가 계속
         * 숨겨지던 결함. banner.if 표현식을 실제 JS 로 평가해 각 시나리오의 최종
         * 노출 여부를 직접 검증한다 (문자열 일치만으로는 실제 평가 결과를 보장하지 못함).
         */
        describe('닫은 주체(dismissedFor) vs 현재 사용자 비교 — 실제 평가', () => {
            const evaluateBannerIf = (
                gdprMyConsent: { data?: { has_consented?: boolean; is_member?: boolean; needs_renewal?: boolean } } | null | undefined,
                _global: { gdprBannerDismissedFor?: string; currentUser?: { uuid?: string } }
            ): boolean => {
                const gdprPublicSettings = { data: { banner_enabled: true } };
                const expr = (banner?.if ?? '').replace(/^\{\{/, '').replace(/\}\}$/, '');
                // eslint-disable-next-line no-new-func
                const fn = new Function('gdprPublicSettings', 'gdprMyConsent', '_global', `return (${expr});`);
                return fn(gdprPublicSettings, gdprMyConsent, _global) as boolean;
            };

            /** @effects banner_shows_until_current_subject_dismisses */
            it('게스트로 배너를 닫으면(dismissedFor="guest") 같은 게스트 방문에는 배너가 다시 뜨지 않는다', () => {
                const shown = evaluateBannerIf(
                    { data: { has_consented: false, is_member: false } },
                    { gdprBannerDismissedFor: 'guest', currentUser: undefined }
                );
                expect(shown).toBe(false);
            });

            /** @effects banner_shows_until_current_subject_dismisses */
            it('게스트로 배너를 닫은 뒤 미동의 계정으로 로그인하면 배너가 다시 뜬다 (회귀 재현 케이스)', () => {
                const shown = evaluateBannerIf(
                    { data: { has_consented: false, is_member: true } },
                    { gdprBannerDismissedFor: 'guest', currentUser: { uuid: 'user-uuid-1' } }
                );
                expect(shown).toBe(true);
            });

            /** @effects banner_shows_until_current_subject_dismisses */
            it('회원 A 가 닫은 뒤 같은 세션에서 회원 A 로 계속 조회하면 배너가 다시 뜨지 않는다', () => {
                const shown = evaluateBannerIf(
                    { data: { has_consented: false, is_member: true } },
                    { gdprBannerDismissedFor: 'user-uuid-1', currentUser: { uuid: 'user-uuid-1' } }
                );
                expect(shown).toBe(false);
            });

            /** @effects banner_shows_until_current_subject_dismisses */
            it('회원 A 가 닫은 뒤 (동일 세션에서) 회원 B 로 전환되면 배너가 다시 뜬다', () => {
                const shown = evaluateBannerIf(
                    { data: { has_consented: false, is_member: true } },
                    { gdprBannerDismissedFor: 'user-uuid-1', currentUser: { uuid: 'user-uuid-2' } }
                );
                expect(shown).toBe(true);
            });

            /** @effects banner_shows_until_current_subject_dismisses */
            it('회원이 닫은 뒤 로그아웃하면(게스트로 전환) 배너가 다시 뜬다', () => {
                // currentUser 가 undefined 로 바뀌므로 식별자는 fallback 'guest' 로 평가된다.
                // dismissedFor 는 이전 회원 uuid 로 남아있어 'guest' 와 불일치 → 재노출(안전측 동작).
                const shown = evaluateBannerIf(
                    { data: { has_consented: false, is_member: false } },
                    { gdprBannerDismissedFor: 'user-uuid-1', currentUser: undefined }
                );
                expect(shown).toBe(true);
            });

            /** @effects banner_shows_until_current_subject_dismisses */
            it('서버가 이미 동의 완료(has_consented=true)로 응답하면 dismissedFor 값과 무관하게 배너를 띄우지 않는다', () => {
                const shown = evaluateBannerIf(
                    { data: { has_consented: true } },
                    { gdprBannerDismissedFor: 'guest', currentUser: { uuid: 'user-uuid-1' } }
                );
                expect(shown).toBe(false);
            });

            /**
             * 받는 중 — 설정 응답이 먼저 와도 동의 상태(undefined)를 받기 전에는 띄우지 않는다(동의를 마친 방문자의 새로고침 깜빡임).
             *
             * @scenario surface=visibility
             * @effects banner_waits_for_consent_status
             */
            it('동의 상태를 받는 중이면(undefined) 배너를 띄우지 않는다 — 게스트·회원 모두', () => {
                expect(evaluateBannerIf(undefined, { currentUser: undefined })).toBe(false);
                expect(evaluateBannerIf(undefined, { currentUser: { uuid: 'user-uuid-1' } })).toBe(false);
            });

            /**
             * 받기 실패(null) — 동의 여부를 모르면 동의를 다시 받도록 띄운다(안전한 쪽).
             *
             * @scenario surface=visibility
             * @effects banner_shows_when_status_fails
             */
            it('동의 상태를 받지 못하면(null) 배너를 띄운다 — 신원 판정 없이', () => {
                expect(evaluateBannerIf(null, { currentUser: undefined })).toBe(true);
                expect(evaluateBannerIf(null, { currentUser: { uuid: 'user-uuid-1' } })).toBe(true);
            });

            /**
             * 신원 불일치 — 회원 응답인데 로그인 사용자를 아직 모르거나, 게스트 응답인데 로그인해 있으면 판정하지 않는다
             * (로그인 직후 앞 게스트의 동의 상태로 배너가 남던 경우).
             *
             * @scenario surface=visibility
             * @effects banner_hidden_on_identity_mismatch
             */
            it('동의 상태가 지금 사용자의 것이 아니면 배너를 띄우지 않는다', () => {
                // 회원 응답 + 사용자 정보 받는 중
                expect(evaluateBannerIf({ data: { has_consented: false, is_member: true } }, { currentUser: undefined })).toBe(false);
                // 게스트 응답 + 회원으로 로그인됨(앞 게스트 값을 이어 쓰는 중)
                expect(evaluateBannerIf({ data: { has_consented: false, is_member: false } }, { currentUser: { uuid: 'user-uuid-1' } })).toBe(false);
                // 회원 응답 + 같은 회원 — 판정한다
                expect(evaluateBannerIf({ data: { has_consented: false, is_member: true } }, { currentUser: { uuid: 'user-uuid-1' } })).toBe(true);
                // 게스트 응답 + 비회원(엔진이 실패 대체값 [] 를 넣는다) — 판정한다
                expect(evaluateBannerIf({ data: { has_consented: false, is_member: false } }, { currentUser: [] as unknown as { uuid?: string } })).toBe(true);
            });

            /**
             * 재동의 회원(⑦)의 버튼 구성은 받은 뒤 한 번에 그려진다 — 「모두 동의」는 배너 안에 있어 받는 중에는 배너째 없다.
             *
             * @scenario surface=visibility
             * @effects banner_waits_for_consent_status
             */
            it('「모두 동의」 버튼은 배너 안에 있다 — 동의 상태를 받기 전에는 먼저 보이지 않는다', () => {
                const accept = JSON.stringify(banner).includes('!(gdprMyConsent?.data?.is_member === true && gdprMyConsent?.data?.needs_renewal === true)');
                expect(accept).toBe(true);
                expect(evaluateBannerIf(undefined, { currentUser: { uuid: 'user-uuid-1' } })).toBe(false);
                expect(evaluateBannerIf({ data: { has_consented: false, is_member: true, needs_renewal: true } }, { currentUser: { uuid: 'user-uuid-1' } })).toBe(true);
            });

            /** @effects banner_shows_until_current_subject_dismisses */
            it('dismissedFor 가 아직 설정되지 않은 최초 방문(게스트)에는 배너가 뜬다', () => {
                const shown = evaluateBannerIf(
                    { data: { has_consented: false, is_member: false } },
                    { gdprBannerDismissedFor: undefined, currentUser: undefined }
                );
                expect(shown).toBe(true);
            });
        });

        /** @effects banner_renewal_button_for_members_only */
        it('needs_renewal 강제 모달 (gdpr_needs_renewal_modal) 이 더 이상 존재하지 않는다 (결정 — 배너 통합)', () => {
            // 모달 폐기 회귀 가드: 모달과 배너의 시각적 중복 + UX 혼란 + dark pattern 회피 위해
            // 모달 통째 제거하고 배너에 사유 안내 + 회원 한정 "현 상태 유지" 액션 통합.
            const modal = findById(root, 'gdpr_needs_renewal_modal');
            expect(modal).toBeNull();
        });

        /** @effects banner_renewal_button_for_members_only */
        it('회원 + needs_renewal=true 한정 「현재 동의 갱신」 버튼이 배너 액션 영역에 노출 (POST /consent/renew-all)', () => {
            const keepBtn = findById(root, 'gdpr_keep_consent_button');
            expect(keepBtn).not.toBeNull();
            // 회원/게스트 식별은 status 응답의 is_member 필드 — G7 layout 컨텍스트엔 auth 변수가
            // 존재하지 않아 옛 auth?.user?.id 패턴은 항상 undefined 로 평가되던 회귀 회피.
            expect(keepBtn?.if).toContain('gdprMyConsent?.data?.is_member === true');
            expect(keepBtn?.if).toContain('needs_renewal === true');
            const json = JSON.stringify(keepBtn);
            expect(json).toContain('/api/plugins/sirsoft-gdpr/consent/renew-all');
            // 라벨은 마이페이지 amber 박스와 의미 일치하는 신 키 사용 (banner.btn_renew_consent)
            expect(json).toContain('sirsoft-gdpr.banner.btn_renew_consent');
            // onSuccess 에 toast 핸들러 — 마이페이지 amber 박스와 동일 lang 키 (renew_all_success)
            // 사용자 피드백 일관성 + 토큰 {renewed} 보간으로 갱신 항목 수 안내
            expect(json).toContain('sirsoft-gdpr.mypage.privacy.renew_all_success');
            expect(json).toContain('|renewed=');
        });

        /** @effects banner_renewal_button_for_members_only */
        it('게스트 전용 갱신 버튼 (gdpr_keep_consent_button_guest) 은 더 이상 존재하지 않는다 (결정 — 게스트는 status 미사용 + history 기반이라 이전 의사 자동 복원 인프라 부재 → "모두 동의" 그대로 사용)', () => {
            const guestBtn = findById(root, 'gdpr_keep_consent_button_guest');
            expect(guestBtn).toBeNull();
        });

        /** @effects banner_renewal_button_for_members_only */
        it('옛 banner.keep_label 키는 더 이상 참조되지 않는다 (회귀 가드 — 신 키 banner.btn_renew_consent 로 통일)', () => {
            const text = serializeForSearch(root);
            expect(text).not.toContain('banner.keep_label');
        });

        /** @effects banner_shows_until_current_subject_dismisses */
        it('master_switch 표현식 미사용 (v1.1.0)', () => {
            expect(banner?.if ?? '').not.toContain('master_switch');
        });
    });

    describe('banner_position 분기', () => {
        const banner = findById(root, 'gdpr_cookie_banner');
        const className = (banner?.props as { className?: string })?.className ?? '';

        /**
         * @scenario surface=position
         * @effects banner_position_variants_render_as_popup_box
         */
        it.each([
            'bottom_left_popup',
            'bottom_right_popup',
            'centered_modal',
        ])('%s 위치를 className에서 분기 처리', (position) => {
            expect(className).toContain(`'${position}'`);
        });

        /** @effects banner_position_variants_render_as_popup_box */
        it('기본(bottom_bar) 위치는 풀폭 팝업 카드 (bottom-4 left-4 right-4 rounded-lg)', () => {
            // 회귀 가드: 이전엔 화면 하단에 딱 붙는 띠(bottom-0)였지만,
            // 설계 결정으로 화면에서 살짝 떠 있는 풀폭 카드 형태로 변경됨.
            expect(className).toContain('gdpr:bottom-4 gdpr:left-4 gdpr:right-4 gdpr:rounded-lg');
        });

        /** @effects banner_position_variants_render_as_popup_box */
        it('top_bar 분기는 제거되어 있다', () => {
            // 회귀 가드: 설계 결정으로 banner_position 옵션에서 top_bar 제거됨.
            expect(className).not.toContain("'top_bar'");
        });

        /** @effects banner_position_variants_render_as_popup_box */
        it('centered_modal 분기는 다른 팝업과 동일한 박스 형태 — 중앙 정렬만 다름', () => {
            // 누적 검토 12: 이전 구현은 외곽 Div 에 inset-0 + bg-black/40 (전체 화면 dim) +
            // 자식 Div 에 별도 bg-white 박스. 외곽 className 이 'fixed ... bg-white' 와 'bg-black/40'
            // 두 배경을 동시에 가져 Tailwind 빌드 후 뒤에 오는 bg-white 가 이김 → 화면 전체가 흰 박스.
            // 수정 후 다른 3종 팝업과 동일한 max-w-md 박스 + top-1/2 -translate-y-1/2 + inset-x-4 mx-auto
            // (모바일 1rem gutter, 데스크탑 max-width 까지 가로 중앙) 패턴.
            expect(className).toContain('top-1/2');
            expect(className).toContain('-translate-y-1/2');
            expect(className).toContain('inset-x-4');
            expect(className).toContain('mx-auto');
            // 4종 위치 모두 max-w-md 박스 cap (bottom_bar 는 left-4 right-4 로 풀폭이므로 제외)
            // 정규식: 위치 키 ↔ 따옴표 사이 분기 분리자 (`) ? ' ... '` 또는 `? ' ... '`) 허용
            const popupPositions = ['bottom_left_popup', 'bottom_right_popup', 'centered_modal'];
            for (const pos of popupPositions) {
                expect(className).toMatch(new RegExp(`'${pos}'[^']*\\?\\s*'[^']*max-w-md`));
            }
        });

        /** @effects banner_position_variants_render_as_popup_box */
        it('centered_modal 에서 dim 오버레이를 사용하지 않는다 (의도: 다른 팝업과 동일 외형)', () => {
            // 회귀 가드: 이전 구현은 외곽에 bg-black/40 dim 을 깔았으나 자식 박스가 dim 위에 떠야 하는
            // 구조 — 외곽이 bg-white 와 함께 정의되어 dim 의도가 깨졌었다. dim 강제 모달이 아닌
            // 단순 중앙 배치만 원하므로 dim 클래스 자체를 제거.
            expect(className).not.toContain('bg-black/40');
            expect(className).not.toContain('bg-black/50');
            expect(className).not.toContain('bg-black/60');
            expect(className).not.toContain('bg-black/70');
            // inset-0 (화면 전체 덮기) 사용도 금지 — centered_modal 분기 한정으로 확인
            expect(className).not.toMatch(/'centered_modal'\s*\?\s*'[^']*inset-0/);
        });

        /** @effects banner_layout_uses_safelisted_classes */
        it('Tailwind 임의값(arbitrary value) 미사용 — safelist 규정 준수', () => {
            // 회귀 가드: w-[calc(100%-2rem)] 같은 임의값은 safelist 미등록 시 빌드에서 제외되어
            // 클래스 미적용. memory/feedback_layout_tailwind_arbitrary_values.md 규정.
            expect(className).not.toMatch(/\[\S+\]/);
        });

        /** @effects banner_position_variants_render_as_popup_box */
        it('자식 Div 에 centered_modal 분기 className 이 남아 있지 않다 (이중 박스 회귀 가드)', () => {
            // 회귀 가드: 이전 구현은 자식 Div 에도
            // 'bg-white dark:bg-gray-800 rounded-lg max-w-lg w-full mx-4 shadow-xl' 를 centered_modal
            // 일 때 추가로 입혔다 — 외곽이 박스 시각 속성을 갖게 되면서 자식의 분기는 이중 적용 회귀 원인.
            // 자식 Div 는 패딩만 담당해야 한다.
            const child = banner?.children?.[0] as { props?: { className?: string } } | undefined;
            const childClassName = child?.props?.className ?? '';
            expect(childClassName).not.toContain('centered_modal');
            expect(childClassName).not.toContain('shadow-xl');
            expect(childClassName).not.toContain('max-w-lg');
        });
    });

    describe('동의 액션 3종', () => {
        const banner = findById(root, 'gdpr_cookie_banner');
        const text = serializeForSearch(banner);

        /**
         * @scenario surface=consent_actions
         * @effects consent_actions_post_expected_categories
         */
        it('"모두 동의" 시 모든 카테고리 true로 POST (cookie_ prefix)', () => {
            // 백엔드 화이트리스트는 cookie_necessary / cookie_functional / cookie_analytics / cookie_marketing
            // (CookieCategoryService::getAllConsentKeys 가 'cookie_' . c.key 반환).
            // Phase 1: functional 카테고리 추가 — iteration 기반이라 카테고리 데이터에 functional 가 있으면 자동 노출
            expect(text).toContain("['cookie_' + c.key]: true");
            expect(text).toContain('/api/plugins/sirsoft-gdpr/consent/cookie');
        });

        /** @effects consent_actions_post_expected_categories */
        it('Phase 1: iteration 이 gdprPublicSettings.data.cookie_categories 기반이라 functional 등 4종 카테고리가 자동 토글 노출', () => {
            // 카테고리 토글은 cookie_categories 데이터를 iteration 으로 렌더 → 서버 응답에 functional 가 있으면 자동 노출.
            // 별도 분기 추가 불필요. 회귀 가드: iteration source 가 cookie_categories 전체 사용.
            expect(text).toContain("gdprPublicSettings?.data?.cookie_categories");
            // 필수 표시는 c.required === true 기반 — necessary 만 lock
            expect(text).toContain('c.required === true');
        });

        /** @effects consent_actions_post_expected_categories, banner_renewal_button_for_members_only */
        it('"모두 동의" 버튼은 회원 + needs_renewal=true 일 때만 미노출 (GDPR Art.7(3) 자유 변경권 보호 — 이전 철회 의사 덮어쓰기 방지)', () => {
            // 회원: 옆 keep_consent 버튼이 활성 동의만 신정책으로 갱신 → "모두 동의" 숨김.
            // 게스트: status 미사용 + history 기반이라 이전 의사 자동 복원 인프라 부재 → "모두 동의" 그대로 사용.
            // 회원 식별은 status 응답의 is_member 필드 (G7 layout 컨텍스트엔 auth 변수 없음 — 옛 패턴 회귀).
            expect(text).toContain('!(gdprMyConsent?.data?.is_member === true && gdprMyConsent?.data?.needs_renewal === true)');
        });

        /** @effects consent_actions_post_expected_categories */
        it('"동의하지 않고 계속하기"(거부) 시 required 카테고리만 true (cookie_ prefix)', () => {
            // 기존 '필수만 사용'(reject_all) 을 거부 버튼으로 대체. body 는 필수만 true 로 재활용.
            expect(text).toContain("['cookie_' + c.key]: c.required === true");
        });

        /**
         * @scenario entry=reject, subject=member, category=optional
         * @effects banner_reject_button_sends_intent_reject
         */
        it('거부 버튼은 POST body 에 intent:\'reject\' 신호를 실어 보낸다', () => {
            // 서버가 선택형 미동의 항목을 is_rejected=true 로 저장하도록 하는 명시적 거부 신호.
            expect(text).toContain("intent: 'reject'");
        });

        /** @effects consent_actions_post_expected_categories */
        it('거부 버튼 라벨은 banner.reject_continue, 기존 banner.reject_all 은 제거됨', () => {
            expect(text).toContain('sirsoft-gdpr.banner.reject_continue');
            expect(text).not.toContain('sirsoft-gdpr.banner.reject_all');
        });

        /**
         * @scenario entry=reject, subject=member, category=optional
         * @effects banner_reject_toast_uses_rejected_saved
         */
        it('거부 버튼 성공 토스트는 consent.rejected_saved 를 쓴다 (거부인데 "동의가 저장" 오표기 정정)', () => {
            // 거부 버튼 apiCall 노드를 격리해 검증 — 배너 전체 text 에는 다른 버튼의 consent.granted 도 있으므로
            // intent:'reject' 를 body 에 가진 apiCall 서브트리 안에서만 rejected_saved 를 확인한다.
            const findRejectApiCall = (node: unknown): Record<string, unknown> | null => {
                if (!node || typeof node !== 'object') return null;
                const obj = node as Record<string, unknown>;
                const body = (obj.params as { body?: string } | undefined)?.body;
                if (obj.handler === 'apiCall' && typeof body === 'string' && body.includes("intent: 'reject'")) {
                    return obj;
                }
                for (const value of Object.values(obj)) {
                    if (Array.isArray(value)) {
                        for (const item of value) {
                            const found = findRejectApiCall(item);
                            if (found) return found;
                        }
                    } else if (value && typeof value === 'object') {
                        const found = findRejectApiCall(value);
                        if (found) return found;
                    }
                }
                return null;
            };

            const rejectApiCall = findRejectApiCall(banner);
            expect(rejectApiCall).toBeTruthy();
            const rejectSubtree = serializeForSearch(rejectApiCall);
            expect(rejectSubtree).toContain('sirsoft-gdpr.consent.rejected_saved');
            // 거부 버튼 서브트리에는 "동의가 저장"(consent.granted) 토스트가 남아있지 않아야 함
            expect(rejectSubtree).not.toContain('$t:sirsoft-gdpr.consent.granted"');
        });

        /** @effects consent_actions_post_expected_categories */
        it('POST body 키는 백엔드 검증 규칙(StoreCookieConsentRequest)과 일치 — consents + source 사용', () => {
            // 회귀 가드: 백엔드는 consents (객체, cookie_ prefix 키) + source ("banner") 를 요구한다.
            // 과거 categories / policy_version 으로 잘못 보내서 422 "유효하지 않은 동의 항목입니다." 반환됨.
            expect(text).toContain('consents:');
            expect(text).toContain("source: 'banner'");
            expect(text).not.toContain('categories:');
        });

        /** @effects consent_save_refreshes_consent_state */
        it('동의 저장 직후 onSuccess 에서 gdprMyConsent 를 refetch (3개 버튼 모두)', () => {
            // 회귀 가드: 동의 후 새로고침 시 배너 재출력을 막으려면 서버 동의 상태를 다시 조회해야 함.
            // setState gdprBannerDismissedFor=<uuid|'guest'> 만으로는 글로벌 상태가 새로고침 시 휘발됨.
            const refetchOccurrences = (text.match(/"handler":\s*"refetchDataSource"/g) ?? []).length;
            expect(refetchOccurrences).toBeGreaterThanOrEqual(3);
            expect(text).toContain('"dataSourceId": "gdprMyConsent"');
        });

        /** @effects consent_save_refreshes_consent_state */
        it('동의 저장 apiCall 3건 모두 auth_mode:optional (회원 토큰 전달)', () => {
            // 회귀 가드: 회원이 로그인 상태로 배너에서 동의해도 토큰을 보내지 않으면
            // 서버 라우트 optional.sanctum 가 항상 게스트로 인식 → g7_gdpr_user_consents 에 저장 안 되고
            // history 에만 user_id=NULL 로 기록됨. 클라이언트도 토큰을 같이 보내야 회원 동의로 저장됨.
            // 이전 구현(auth_required:false)은 토큰 미전송 → 회원 동의가 누락되는 회귀의 직접 원인.
            const optionalOccurrences = (text.match(/"auth_mode":\s*"optional"/g) ?? []).length;
            expect(optionalOccurrences).toBeGreaterThanOrEqual(3);
            expect(text).not.toContain('"auth_required": false,\n                                                            "target": "/api/plugins/sirsoft-gdpr/consent/cookie"');
        });

        /** @effects consent_save_refreshes_consent_state */
        it('동의 저장 직후 onSuccess 에서 코어 refreshConsent 핸들러를 호출 (3개 버튼 모두)', () => {
            // 회귀 가드: 동의 저장 직후 코어 동의 런타임을 다시 읽지 않으면 consent:changed 가 오지 않아
            // 자동 차단 엔진 캐시가 그대로다 — G-4 시나리오(분석/마케팅 스크립트 동의 직후 즉시 로드)가
            // 작동 안 함. 옛 플러그인 전용 syncConsent 는 코어 내장 핸들러로 대체됐다.
            const refreshOccurrences = (text.match(/"handler":\s*"refreshConsent"/g) ?? []).length;
            expect(refreshOccurrences).toBeGreaterThanOrEqual(3);
            expect(text).not.toContain('sirsoft-gdpr.syncConsent');
        });

        /** @effects banner_preferences_toggle_inline */
        it('"환경설정" 클릭 시 인라인 펼침 토글 (모달 미사용)', () => {
            // 회귀 가드: 이전엔 openModal handler 로 별도 모달을 열었으나,
            // 배너 내부 인라인 펼침으로 변경되어 setState 로 _global.gdprPreferencesOpen 토글.
            const toggleBtn = findById(banner ?? null, 'gdpr_preferences_toggle_button');
            expect(toggleBtn).toBeTruthy();

            const toggleText = serializeForSearch(toggleBtn);
            expect(toggleText).toContain('"handler": "setState"');
            expect(toggleText).toContain('"gdprPreferencesOpen"');
            expect(toggleText).not.toContain('openModal');
        });

        /** @effects banner_buttons_disable_only_clicked */
        it('배너 4버튼은 gdprBannerSubmittingAction 식별자 패턴으로 클릭한 버튼만 spinner + 다른 버튼은 원래 라벨 유지', () => {
            // 회귀 가드: 피드백 — 단일 boolean 플래그면 모든 버튼이 "동의 중..." 으로 동시 변경되어
            // 어느 버튼을 클릭했는지 시각적으로 알 수 없음. 식별자 string 으로 변경하여 클릭한 버튼만
            // 스피너 + 라벨 변경, 다른 버튼은 disabled + 원래 라벨 유지.
            // 4 action 식별자: accept_all / reject / save_selection / renew_consent
            // (reject_all 식별자를 reject 로 정리)
            expect(text).toContain('"gdprBannerSubmittingAction": "accept_all"');
            expect(text).toContain('"gdprBannerSubmittingAction": "reject"');
            expect(text).toContain('"gdprBannerSubmittingAction": "save_selection"');
            expect(text).toContain('"gdprBannerSubmittingAction": "renew_consent"');

            // disabled 는 4버튼 모두 같은 truthy 가드 (다른 버튼 진행 중에도 disabled)
            const disabledMatches = text.match(/!!_global\.gdprBannerSubmittingAction/g) ?? [];
            expect(disabledMatches.length).toBeGreaterThanOrEqual(4);

            // 스피너 if 가드는 자기 식별자와 정확히 일치할 때만 노출
            expect(text).toContain("_global.gdprBannerSubmittingAction === 'accept_all'");
            expect(text).toContain("_global.gdprBannerSubmittingAction === 'reject'");
            expect(text).toContain("_global.gdprBannerSubmittingAction === 'save_selection'");
            expect(text).toContain("_global.gdprBannerSubmittingAction === 'renew_consent'");

            // 동작별 라벨 (granting / renewing) 모두 사용
            expect(text).toContain('"name": "spinner"');
            expect(text).toContain('"spin": true');
            expect(text).toContain('sirsoft-gdpr.consent.granting');
            expect(text).toContain('sirsoft-gdpr.consent.renewing');

            // 옛 단일 boolean 플래그 패턴 회귀 차단
            expect(text).not.toContain('"gdprBannerSubmitting": true');
        });

        /**
         * @scenario entry=reject, subject=member, category=optional
         * @effects banner_button_order_reject_accept_preferences
         */
        it('버튼 순서: 거부 → 선택 동의 토글 → 모두 동의', () => {
            // 제보자 예시/업계 관행 (거부 → 선택 → 전체) 순서.
            // reject_continue(거부) → preferences(선택 동의 토글) → accept_all(모두 동의) 순으로 등장해야 한다.
            const rejectIdx = text.indexOf('sirsoft-gdpr.banner.reject_continue');
            const prefIdx = text.indexOf('sirsoft-gdpr.banner.preferences');
            const acceptIdx = text.indexOf('sirsoft-gdpr.banner.accept_all');

            expect(rejectIdx).toBeGreaterThanOrEqual(0);
            expect(prefIdx).toBeGreaterThanOrEqual(0);
            expect(acceptIdx).toBeGreaterThanOrEqual(0);

            expect(rejectIdx).toBeLessThan(prefIdx);
            expect(prefIdx).toBeLessThan(acceptIdx);
        });
    });

    describe('환경설정 인라인 펼침 패널', () => {
        const banner = findById(root, 'gdpr_cookie_banner');
        const panel = findById(banner ?? null, 'gdpr_preferences_panel');

        /**
         * @scenario surface=preferences_panel
         * @effects banner_preferences_panel_inline_saves_consent
         */
        it('gdpr_preferences_panel 이 배너 내부에 존재한다', () => {
            expect(panel).toBeTruthy();
        });

        /** @effects banner_preferences_panel_inline_saves_consent */
        it('_global.gdprPreferencesOpen === true 일 때만 표시된다', () => {
            expect(panel?.if).toBe('{{_global.gdprPreferencesOpen === true}}');
        });

        /** @effects banner_preferences_panel_inline_saves_consent */
        it('필수 카테고리 토글은 disabled', () => {
            const text = serializeForSearch(panel);
            expect(text).toContain('"disabled": "{{category?.required === true}}"');
        });

        /** @effects banner_category_label_uses_current_locale */
        it('카테고리 라벨·설명은 현재 로케일($locale)을 먼저 본다', () => {
            const text = serializeForSearch(panel);

            // 엔진의 $localized() 가 현재 로케일($locale) → 사이트 기본 언어 → 영어 순으로 고른다(공개 #148).
            // _global.locale 은 심는 곳이 없어 항상 undefined 이고, 그러면 **모든 언어에서 한국어**가 나간다.
            expect(text).toContain('$localized(category?.label)');
            expect(text).toContain('$localized(category?.description)');
            expect(text).not.toContain('_global.locale');
            expect(text).not.toContain('_global?.locale');
        });

        /** @effects banner_preferences_panel_inline_saves_consent */
        it('저장 버튼 클릭 시 POST /consent/cookie + 배너 dismissedFor 갱신 + 성공 토스트', () => {
            const text = serializeForSearch(panel);
            expect(text).toContain('/api/plugins/sirsoft-gdpr/consent/cookie');
            expect(text).toContain('"gdprBannerDismissedFor": "{{_global.currentUser?.uuid ?? \'guest\'}}"');
            expect(text).toContain('"gdprPreferencesOpen": false');
            expect(text).toContain('sirsoft-gdpr.consent.granted');
        });
    });

    /**
     * 처리방침 링크 — 운영자가 설정에 적은 주소를 그대로 쓴다. 1.0.x 는 페이지 모듈 주소 규칙
     * (`/page/{slug}`)으로 화면에서 조합해, 페이지 모듈이 없거나 주소 규칙이 바뀌면 404 로 이어졌다.
     * 마킹은 각 it 앞에 있다.
     */
    describe('정책 링크', () => {
        /**
         * @scenario surface=public_show
         * @effects banner_links_operator_privacy_policy_url
         */
        it('privacy_policy_available일 때만 링크 표시', () => {
            const text = serializeForSearch(extension);
            expect(text).toContain('privacy_policy_available === true');
        });

        /**
         * @scenario surface=public_show
         * @effects banner_links_operator_privacy_policy_url
         */
        it('링크 href 는 공개 설정의 privacy_policy_url 을 그대로 쓰고 /page/ 를 조합하지 않는다', () => {
            const text = JSON.stringify(extension);
            expect(text).toContain(`"href":"{{gdprPublicSettings?.data?.privacy_policy_url ?? ''}}"`);
            expect(text).not.toContain('/page/{{');
            expect(text).not.toContain('privacy_policy_slug');
        });
    });

    describe('환경설정 펼침 — 카테고리 정보 영역 (14 사용자 친화 표현)', () => {
        const banner = findById(root, 'gdpr_cookie_banner');
        const panel = findById(banner ?? null, 'gdpr_preferences_panel');
        const text = serializeForSearch(panel);
        const fullText = serializeForSearch(extension);

        /**
         * @scenario surface=category_info
         * @effects banner_category_info_user_friendly
         */
        it('운영자용 info.{key}.{scope|tools|legal_basis} 키를 직접 참조하지 않는다', () => {
            // 누적 검토 14: 사용자(게스트) 측은 운영자 측과 동일한 info.* 키를 그대로 노출하던 회귀.
            // 운영자 측 info 는 분류 결정에 필요한 기술/법규 상세 (자동 차단 대상, GDPR Art.6(1)(a) 등)
            // 가 포함되어 사용자 입장에서는 과도/난해.
            expect(text).not.toContain('cookie_categories.info.necessary.scope');
            expect(text).not.toContain('cookie_categories.info.necessary.tools');
            expect(text).not.toContain('cookie_categories.info.necessary.legal_basis');
            expect(text).not.toContain('cookie_categories.info.analytics.scope');
            expect(text).not.toContain('cookie_categories.info.analytics.tools');
            expect(text).not.toContain('cookie_categories.info.analytics.legal_basis');
            expect(text).not.toContain('cookie_categories.info.marketing.scope');
            expect(text).not.toContain('cookie_categories.info.marketing.tools');
            expect(text).not.toContain('cookie_categories.info.marketing.legal_basis');
        });

        /** @effects banner_category_info_user_friendly */
        it('"자세히 보기" 토글 + 펼침 영역이 통째로 제거되었다 (카테고리 description 한 줄로 일원화)', () => {
            // 설계 결정: 펼침 영역의 user_info description 이 카테고리 카드 자체의 description 과
            // 의미상 중복 → "자세히 보기" 토글 자체를 없애고, 카테고리 description 을 사용자 친화
            // 표현으로 갈아끼움 (시더 plugin.php / CookieCategoryService 의 기본값 갱신).
            expect(text).not.toContain('banner.category_details_expand');
            expect(text).not.toContain('banner.category_details_collapse');
            expect(text).not.toContain('gdprBannerExpandedCategoryIdx');
            expect(text).not.toContain('"chevron-down"');
            expect(text).not.toContain('"chevron-up"');
        });

        /** @effects banner_category_info_user_friendly */
        it('사용자 측에서 user_info.* 키 참조가 모두 제거되었다 (description 시더로 이전됨)', () => {
            // 펼침 영역과 함께 user_info.* 키 참조도 통째로 제거. 사용자 친화 description 은
            // 카테고리 데이터의 description 필드에 직접 들어감 (시더 디폴트).
            expect(fullText).not.toContain('cookie_categories.user_info');
        });

        /** @effects banner_category_info_user_friendly */
        it('legal_basis / scope / tools / description 라벨 키 참조 모두 제거', () => {
            // 회귀 가드: 일반 사용자에게 "GDPR Art.6(1)(a)" 등 법조항 / 운영자용 분류 라벨 노출 금지.
            expect(fullText).not.toContain('banner.category_legal_basis_label');
            expect(fullText).not.toContain('banner.category_scope_label');
            expect(fullText).not.toContain('banner.category_tools_label');
            expect(fullText).not.toContain('banner.category_description_label');
            expect(fullText).not.toContain('banner.category_examples_label');
            // 펼침 영역에 사용되던 아이콘들도 제거
            expect(fullText).not.toContain('"scale-balanced"');
            expect(fullText).not.toContain('"shield-halved"');
            expect(fullText).not.toContain('"screwdriver-wrench"');
            expect(fullText).not.toContain('"list-ul"');
            expect(fullText).not.toContain('"circle-info"');
        });
    });

    describe('카테고리 카드 — 임의값 회귀 가드 (14 글씨 키우기)', () => {
        // 설계 결정: 카테고리 카드 자체의 보조 텍스트 (필수 배지, 카테고리 설명) 도 너무 작아
        // 가독성 저하. 임의값 text-[10px] 11건을 모두 표준 text-xs 로 통일.
        /** @effects banner_layout_uses_safelisted_classes */
        it('cookie_banner.json 전체에서 text-[10px] 임의값이 사용되지 않는다', () => {
            const fullText = serializeForSearch(extension);
            expect(fullText).not.toMatch(/text-\[10px\]/);
        });
    });

    describe('운영 주체 + 저장 위치 푸터 라인 (EDPB §64 + GDPR Art.13(1)(f))', () => {
        const banner = findById(root, 'gdpr_cookie_banner');
        const footer = findById(banner ?? null, 'gdpr_banner_operator_footer');

        /**
         * @scenario surface=operator_footer
         * @effects banner_operator_footer_line_variants
         */
        it('gdpr_banner_operator_footer 가 배너 내부에 존재한다', () => {
            // EDPB Guidelines 05/2020 §64: controller identity 가 동의 1차 화면에서 즉시 식별 가능해야
            // informed consent 의 유효성을 입증할 수 있다. 처리방침 링크 뒤로 숨기는 구조는 불충분.
            expect(footer).toBeTruthy();
        });

        /** @effects banner_operator_footer_line_variants */
        it('둘 다 비면 푸터 라인 전체 숨김 — 어느 한 값만 있어도 노출', () => {
            expect(footer?.if).toBe(
                '{{!!gdprPublicSettings?.data?.legal_entity_name || !!gdprPublicSettings?.data?.data_storage_location}}'
            );
        });

        /** @effects banner_operator_footer_line_variants */
        it('3-case 분기: 둘 다 / 운영자만 / 저장위치만 — 동시 노출 회피를 위해 각 케이스 if 가 상호 배타적', () => {
            // 한국어 조사 분기 + 자연어 한 줄 표현을 위해 ko/en lang 에 3종 키를 두고 if 가드로 분기.
            const children = asArray(footer?.children) as AnyNode[];
            const both = children.find((c) =>
                String(c.text ?? '').includes('operator_and_storage_line')
            );
            const operatorOnly = children.find((c) =>
                String(c.text ?? '').includes('operator_only_line')
            );
            const storageOnly = children.find((c) =>
                String(c.text ?? '').includes('storage_only_line')
            );

            // 케이스 1: 둘 다 (entity && location)
            expect(both?.if).toBe(
                '{{!!gdprPublicSettings?.data?.legal_entity_name && !!gdprPublicSettings?.data?.data_storage_location}}'
            );
            // 케이스 2: 운영자만 (entity && !location)
            expect(operatorOnly?.if).toBe(
                '{{!!gdprPublicSettings?.data?.legal_entity_name && !gdprPublicSettings?.data?.data_storage_location}}'
            );
            // 케이스 3: 저장위치만 (!entity && location)
            expect(storageOnly?.if).toBe(
                '{{!gdprPublicSettings?.data?.legal_entity_name && !!gdprPublicSettings?.data?.data_storage_location}}'
            );
        });

        /** @effects banner_operator_footer_line_variants */
        it('각 케이스의 다국어 키 + 토큰 보간 사용 (entity/location 자연어 분기)', () => {
            const text = serializeForSearch(footer);
            expect(text).toContain('sirsoft-gdpr.banner.operator_and_storage_line|entity=');
            expect(text).toContain('|location=');
            expect(text).toContain('sirsoft-gdpr.banner.operator_only_line|entity=');
            expect(text).toContain('sirsoft-gdpr.banner.storage_only_line|location=');
        });

        /** @effects banner_operator_footer_line_variants */
        it('푸터 라인은 시각적 무게 최소화 — 작은 보조 텍스트 (공통 Tailwind 코어 클래스) + 상단 구분선', () => {
            // 동의 행위 자체에 시선이 가도록 운영 주체는 부드러운 보조 정보로 처리.
            // 배너는 user 페이지에 렌더되므로 admin 전용 시맨틱(.text-tertiary)은 미해석.
            // 동등한 공통 Tailwind 코어 클래스로 치환 (회귀 수정).
            // 인라인 짝(gray-500 / 다크 gray-400)이 플러그인 의미 클래스 사본 `gdpr-text-muted` 로 묶였다.
            // 이름만 보지 않고 플러그인 생성 CSS 가 같은 두 색을 정의하는지까지 확인한다.
            const className = (footer?.props as { className?: string })?.className ?? '';
            const tokens = className.split(/\s+/);
            expect(className).toContain('text-xs');
            expect(tokens).toContain('gdpr-text-muted');
            expect(pluginClassTextColors('gdpr-text-muted')).toEqual({ light: TAILWIND_GRAY_500, dark: TAILWIND_GRAY_400 });
            expect(className).not.toContain('text-tertiary');
            expect(className).toContain('border-t');
            expect(/text-tertiary|text-gray-|text-xs/.test(className)).toBe(true);
        });
    });

    describe('규정 준수', () => {
        /**
         * @scenario surface=compliance
         * @effects banner_uses_builtin_handlers_and_prefixed_keys
         */
        it('핸들러는 G7 내장 핸들러만 사용 (이 플러그인은 핸들러를 등록하지 않는다)', () => {
            // 플러그인 전용 syncConsent 가 코어 내장 refreshConsent 로 대체돼 이 플러그인은
            // ActionDispatcher 에 핸들러를 등록하지 않는다(plugin.json assets.handlers=false).
            const allowedBuiltins = [
                'apiCall', 'setState', 'sequence', 'toast', 'refetchDataSource', 'refreshConsent',
            ];
            for (const h of collectHandlers(extension)) {
                expect(allowedBuiltins).toContain(h);
            }
        });

        /** @effects banner_uses_builtin_handlers_and_prefixed_keys */
        it('i18n 키 prefix 검증', () => {
            for (const k of collectGdprI18nKeys(extension)) {
                expect(k).toMatch(/^\$t:sirsoft-gdpr\./);
            }
        });
    });
    /**
     * 카테고리 라벨의 로케일 해석 — **배포되는 표현식을 그대로 꺼내** 평가한다.
     *
     * 표현식을 여기에 다시 옮겨 적지 않는 이유: 옮겨 적으면 소스가 바뀌어도 테스트는
     * 옛 문자열을 계속 통과시킨다. 같은 파일의 dismissedFor 분기가 쓰는 방식과 동일하게
     * cookie_banner.json 에서 뽑아 평가한다.
     *
     * E2E(cookie-banner-category-label-locale.spec.ts) 가 못 덮는 축을 여기서 덮는다 —
     * 코어 supported_locales 가 [ko, en] 이고 시드 카테고리 4종이 전부 ko·en 을 모두 가져
     * 브라우저에서는 `label[$locale]` 이 비는 상태 자체를 만들 수 없다.
     */
    describe('카테고리 라벨 로케일 해석 — 실제 표현식 평가', () => {
        /** 배포되는 JSON 트리에서 카테고리 라벨 표현식을 가진 노드의 text 를 찾는다. */
        const findLabelExpression = (): string => {
            const stack: unknown[] = [extension];
            while (stack.length) {
                const node = stack.pop();
                if (Array.isArray(node)) {
                    stack.push(...node);
                    continue;
                }
                if (!node || typeof node !== 'object') continue;
                const text = (node as { text?: unknown }).text;
                if (typeof text === 'string' && text.includes('$localized(category?.label)')) return text;
                stack.push(...Object.values(node as Record<string, unknown>));
            }
            throw new Error('카테고리 라벨 표현식을 cookie_banner.json 에서 찾지 못했다');
        };

        const renderLabel = (
            category: { key?: string; label?: Record<string, string> },
            locale: string,
        ): string => {
            const expr = findLabelExpression().replace(/^\{\{/, '').replace(/\}\}$/, '');
            // 엔진 $localized 와 같은 규칙(코어 pickLocalized) — 사이트 기본 언어 ko 인 사이트
            (window as any).G7Config = { appConfig: { siteLocale: 'ko' } };
            const $localized = (value: unknown): string =>
                value == null ? '' : typeof value === 'string' ? value : (pickLocalized(value, locale) ?? '');
            // eslint-disable-next-line no-new-func
            const fn = new Function('category', '$locale', '$localized', 'return (' + expr + ');');
            const result = fn(category, locale, $localized) as string;
            delete (window as any).G7Config;
            return result;
        };

        const BOTH = { key: 'analytics', label: { ko: '분석 쿠키', en: 'Analytics' } };

        /**
         * @scenario visitor_locale=en, category_label=present_for_locale
         * @effects banner_category_label_uses_current_locale
         */
        it('영어 방문자에게는 en 라벨이 나간다 (ko 를 먼저 집지 않는다)', () => {
            expect(renderLabel(BOTH, 'en')).toBe('Analytics');
        });

        /**
         * @scenario visitor_locale=ko, category_label=present_for_locale
         * @effects banner_category_label_uses_current_locale
         */
        it('한국어 방문자에게는 ko 라벨이 나간다', () => {
            expect(renderLabel(BOTH, 'ko')).toBe('분석 쿠키');
        });

        /**
         * @scenario visitor_locale=en, category_label=missing_for_locale
         * @effects banner_category_label_falls_back_when_locale_missing
         */
        it('en 라벨이 없으면 ko 로 내려간다 (빈 문자열·키 노출이 아니다)', () => {
            expect(renderLabel({ key: 'analytics', label: { ko: '분석 쿠키' } }, 'en')).toBe('분석 쿠키');
        });

        /**
         * @scenario visitor_locale=ko, category_label=missing_for_locale
         * @effects banner_category_label_falls_back_when_locale_missing
         */
        it('ko 라벨이 없으면 en 으로 내려간다', () => {
            expect(renderLabel({ key: 'analytics', label: { en: 'Analytics' } }, 'ko')).toBe('Analytics');
        });
    });
});
