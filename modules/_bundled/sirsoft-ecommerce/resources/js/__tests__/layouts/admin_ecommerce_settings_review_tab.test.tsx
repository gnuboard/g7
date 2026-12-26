// @vitest-environment jsdom
import '@testing-library/jest-dom';

/**
 * 환경설정 리뷰 탭 레이아웃 렌더링 테스트
 *
 * @description
 * - _tab_review_settings.json 렌더링 검증
 * - 3개 Input(작성기간, 최대이미지수, 최대용량) 구조 및 setState 검증
 * - 다국어 키 네임스페이스 검증
 */
import React from 'react';
import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { createLayoutTest, screen } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';
import tabReviewSettings from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_review_settings.json';

// ─── 테스트용 컴포넌트 ───

const TestDiv: React.FC<{ className?: string; children?: React.ReactNode; 'data-testid'?: string }> =
    ({ className, children, 'data-testid': testId }) => (
        <div className={className} data-testid={testId}>{children}</div>
    );

const TestSpan: React.FC<{ className?: string; children?: React.ReactNode; text?: string }> =
    ({ className, children, text }) => <span className={className}>{children || text}</span>;

const TestH3: React.FC<{ className?: string; children?: React.ReactNode; text?: string }> =
    ({ className, children, text }) => <h3 className={className}>{children || text}</h3>;

const TestP: React.FC<{ className?: string; children?: React.ReactNode; text?: string }> =
    ({ className, children, text }) => <p className={className}>{children || text}</p>;

const TestInput: React.FC<{
    type?: string; value?: string | number; min?: string | number; max?: string | number;
    step?: string | number; className?: string; disabled?: boolean;
    onChange?: (e: React.ChangeEvent<HTMLInputElement>) => void; 'data-testid'?: string; name?: string;
}> = ({ type, value, min, max, className, disabled, onChange, 'data-testid': testId, name }) => (
    <input
        type={type} value={value} min={min} max={max}
        className={className} disabled={disabled}
        onChange={onChange} data-testid={testId} name={name}
    />
);

const TestFragment: React.FC<{ children?: React.ReactNode }> = ({ children }) => <>{children}</>;

function setupTestRegistry(): ComponentRegistry {
    const registry = ComponentRegistry.getInstance();
    (registry as any).registry = {
        Div: { component: TestDiv, metadata: { name: 'Div', type: 'basic' } },
        Span: { component: TestSpan, metadata: { name: 'Span', type: 'basic' } },
        H3: { component: TestH3, metadata: { name: 'H3', type: 'basic' } },
        P: { component: TestP, metadata: { name: 'P', type: 'basic' } },
        Input: { component: TestInput, metadata: { name: 'Input', type: 'basic' } },
        Fragment: { component: TestFragment, metadata: { name: 'Fragment', type: 'layout' } },
    };
    return registry;
}

// ─── 다국어 ───

const translations = {
    'sirsoft-ecommerce': {
        admin: {
            settings: {
                review_settings: {
                    title: '리뷰 설정',
                    description: '리뷰 관련 설정을 관리합니다.',
                    write_deadline_days_label: '리뷰 작성 가능 기간',
                    write_deadline_days_hint: '구매확정 후 작성 가능한 기간입니다.',
                    max_images_label: '이미지 최대 업로드 수',
                    max_images_hint: '리뷰 당 업로드 가능한 최대 이미지 수입니다.',
                    max_image_size_mb_label: '이미지 최대 크기',
                    max_image_size_mb_hint: '업로드 가능한 이미지 최대 크기입니다.',
                    days_unit: '일',
                    images_unit: '장',
                },
            },
        },
    },
};

// ─── Partial 래퍼 레이아웃 ───
// Partial은 단독 렌더링 불가 — 최소한의 래퍼 레이아웃에 포함해서 테스트
const wrapperLayout = {
    version: '1.0.0',
    layout_name: 'test_review_settings_wrapper',
    components: [
        {
            id: 'wrapper',
            type: 'basic',
            name: 'Div',
            props: { 'data-testid': 'wrapper' },
            children: [tabReviewSettings],
        },
    ],
};

describe('리뷰 설정 탭 (_tab_review_settings.json) 렌더링', () => {
    let testUtils: ReturnType<typeof createLayoutTest>;
    let registry: ComponentRegistry;

    beforeEach(() => {
        registry = setupTestRegistry();
        testUtils = createLayoutTest(wrapperLayout as any, {
            auth: {
                isAuthenticated: true,
                user: { id: 1, name: 'Admin', role: 'super_admin' },
                authType: 'admin',
            },
            translations,
            locale: 'ko',
            initialState: {
                _global: {
                    // partial 의 if 조건은 _global.activeEcommerceSettingsTab 를 참조
                    activeEcommerceSettingsTab: 'review_settings',
                },
                _local: {
                    form: {
                        review_settings: {
                            write_deadline_days: 90,
                            max_images: 5,
                            max_image_size_mb: 10,
                        },
                    },
                    isReadOnly: false,
                },
            },
            componentRegistry: registry,
        });
    });

    afterEach(() => {
        testUtils.cleanup();
    });

    // ─── JSON 구조 검증 (렌더링 전) ───

    describe('JSON 구조 검증', () => {
        /**
         * @scenario setting=tab_structure
         * @effects review_tab_structure_and_card_locked
         */
        it('is_partial 메타데이터가 설정되어 있다', () => {
            expect((tabReviewSettings as any).meta.is_partial).toBe(true);
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_tab_structure_and_card_locked
         */
        it('tab_content_review_settings ID를 가진다', () => {
            expect((tabReviewSettings as any).id).toBe('tab_content_review_settings');
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_tab_structure_and_card_locked
         */
        it('review_settings 탭 활성화 조건이 있다', () => {
            expect((tabReviewSettings as any).if).toContain('review_settings');
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_tab_structure_and_card_locked
         */
        it('review_settings_card 카드가 맨 앞에 1개 있고, 그 뒤에 작성자 표시 이름 카드가 온다', () => {
            // 작성자 표시 이름은 별도 카드다 — 리뷰 설정 카드는 그대로 하나다
            expect((tabReviewSettings as any).children.map((c: any) => c.id)).toEqual(['review_settings_card', 'review_display_name_card']);
            expect((tabReviewSettings as any).children[0].id).toBe('review_settings_card');
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_settings_items_separated_by_row_stack_only
         */
        it('카드 본문에 5개 설정 섹션이 있다', () => {
            const cardBody = (tabReviewSettings as any).children[0].children[2];
            // 설정 5개(작성 기한·사진 수·사진 용량·관리자 승인 뒤 노출·작성자 이름 가림)와 승인 스위치의 오류 줄. 항목 사이 구분선은 row-stack 이 그린다(따로 둔 구분선 div 는 선이 이중이라 걷어냈다).
            expect(cardBody.children.length).toBe(6);
            expect(cardBody.children[3].id).toBe('review_require_approval');
            // 마지막 칸이 작성자 이름 가림 선택이다
            expect(JSON.stringify(cardBody.children[5])).toContain('review_settings.author_name_masking');
        });

        /**
         * @scenario setting=write_deadline_days
         * @effects review_setting_input_binds_server_limits
         */
        it('write_deadline_days Input 범위가 서버 한계값을 바인딩한다', () => {
            const cardBody = (tabReviewSettings as any).children[0].children[2];
            const deadlineSection = cardBody.children[0];
            const input = deadlineSection.children.find((c: any) => c.name === 'Input');
            expect(input).toBeDefined();
            expect(String(input.props.min)).toContain('limits?.write_deadline_days_min');
            expect(String(input.props.max)).toContain('limits?.write_deadline_days_max');
            expect(String(input.props.min)).toContain('?? 1');
            expect(String(input.props.max)).toContain('?? 365');
        });

        // 경계값은 서버 검증(StoreEcommerceSettingsRequest)이 SSoT — 화면이 더 좁으면 저장 가능한
        // 값을 입력조차 못 하고, 더 넓으면 저장 단계에서만 실패한다.
        /**
         * @scenario setting=max_images
         * @effects review_setting_input_binds_server_limits
         */
        it('max_images Input 범위가 서버 한계값을 바인딩한다', () => {
            const cardBody = (tabReviewSettings as any).children[0].children[2];
            const maxImagesSection = cardBody.children[1];
            const input = maxImagesSection.children.find((c: any) => c.name === 'Input');
            expect(input).toBeDefined();
            expect(String(input.props.min)).toContain('limits?.max_images_min');
            expect(String(input.props.max)).toContain('limits?.max_images_max');
            expect(String(input.props.min)).toContain('?? 0');
            expect(String(input.props.max)).toContain('?? 20');
        });

        /**
         * @scenario setting=max_image_size_mb
         * @effects review_setting_input_binds_server_limits
         */
        it('max_image_size_mb Input 범위가 서버 한계값을 바인딩한다', () => {
            const cardBody = (tabReviewSettings as any).children[0].children[2];
            const maxSizeSection = cardBody.children[2];
            const input = maxSizeSection.children.find((c: any) => c.name === 'Input');
            expect(input).toBeDefined();
            expect(String(input.props.min)).toContain('limits?.max_image_size_mb_min');
            expect(String(input.props.max)).toContain('limits?.max_image_size_mb_max');
            expect(String(input.props.min)).toContain('?? 1');
            expect(String(input.props.max)).toContain('?? 50');
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_setting_change_writes_form_and_marks_dirty
         */
        it('모든 Input의 onChange가 setState + hasChanges: true를 사용한다', () => {
            const cardBody = (tabReviewSettings as any).children[0].children[2];
            const inputSections = [cardBody.children[0], cardBody.children[1], cardBody.children[2]];
            for (const section of inputSections) {
                const input = section.children.find((c: any) => c.name === 'Input');
                if (!input) continue;
                const action = input.actions?.[0];
                expect(action?.handler).toBe('setState');
                expect(action?.params?.hasChanges).toBe(true);
                expect(action?.params?.target).toBe('local');
            }
        });
    });

    // ─── 렌더링 검증 ───

    describe('렌더링 검증', () => {
        /**
         * @scenario setting=tab_structure
         * @effects review_tab_renders_without_validation_errors
         */
        it('레이아웃이 정상 렌더링된다', async () => {
            const { container } = await testUtils.render();
            expect(container.innerHTML.length).toBeGreaterThan(0);
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_setting_texts_use_review_namespace_keys
         */
        it('리뷰 설정 제목이 렌더링된다', async () => {
            const { container } = await testUtils.render();
            // i18n 키 치환 결과가 자식 노드로 분리될 수 있어 단순 getByText 매칭이
            // 실패할 수 있음. card-title 클래스 H3 의 textContent 로 직접 검증한다
            const titleNode = container.querySelector('h3.ecommerce-card-title');
            expect(titleNode).not.toBeNull();
            expect(titleNode?.textContent ?? '').toContain('리뷰 설정');
        });

        /**
         * @scenario setting=tab_structure
         * @effects review_tab_renders_without_validation_errors
         */
        it('레이아웃 검증 오류가 없어야 한다', async () => {
            await testUtils.render();
            expect(() => testUtils.assertNoValidationErrors()).not.toThrow();
        });
    });

    // ─── 상태 변경 검증 ───

    describe('상태 변경 검증', () => {
        /**
         * @scenario setting=write_deadline_days
         * @effects review_setting_change_writes_form_and_marks_dirty
         */
        it('write_deadline_days 상태를 변경할 수 있다', async () => {
            await testUtils.render();
            testUtils.setState('form.review_settings.write_deadline_days', 60, 'local');
            const state = testUtils.getState();
            expect(state._local.form?.review_settings?.write_deadline_days).toBe(60);
        });

        /**
         * @scenario setting=max_images
         * @effects review_setting_change_writes_form_and_marks_dirty
         */
        it('max_images 상태를 변경할 수 있다', async () => {
            await testUtils.render();
            testUtils.setState('form.review_settings.max_images', 3, 'local');
            const state = testUtils.getState();
            expect(state._local.form?.review_settings?.max_images).toBe(3);
        });

        /**
         * @scenario setting=max_image_size_mb
         * @effects review_setting_change_writes_form_and_marks_dirty
         */
        it('max_image_size_mb 상태를 변경할 수 있다', async () => {
            await testUtils.render();
            testUtils.setState('form.review_settings.max_image_size_mb', 5, 'local');
            const state = testUtils.getState();
            expect(state._local.form?.review_settings?.max_image_size_mb).toBe(5);
        });
    });
});
