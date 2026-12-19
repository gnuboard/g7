/**
 * 라벨 핸들러 테스트
 *
 * @description
 * - toggleLabelAssignmentHandler: ChipCheckbox 클릭 시 라벨 할당/해제 토글
 * - saveLabelSettingsHandler: 라벨 설정 모달에서 name/color API 저장 + 기간 로컬 업데이트
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, beforeEach, vi, Mock, afterEach } from 'vitest';
import {
    toggleLabelAssignmentHandler,
    saveLabelSettingsHandler,
    updateLabelPeriodInlineHandler,
    setLabelDatePresetInlineHandler,
    confirmUncheckLabelHandler,
} from '../labelHandlers';

/**
 * G7Core Mock 및 Action/Context 생성 함수
 *
 * 핸들러는 (action, context) 형태로 호출되며, G7Core API를 통해 상태를 관리합니다.
 */
const createMockSetup = (overrides?: {
    localState?: Record<string, any>;
    globalState?: Record<string, any>;
    params?: Record<string, any>;
    apiResponse?: any;
    apiError?: any;
}): { action: any; context: any; g7CoreMock: any } => {
    const localState: Record<string, any> = overrides?.localState ? { ...overrides.localState } : {};
    const globalState: Record<string, any> = overrides?.globalState ? { ...overrides.globalState } : {};

    const g7CoreMock = {
        state: {
            get: vi.fn(() => ({
                _local: localState,
                ...globalState,
            })),
            getLocal: vi.fn(() => localState),
            setLocal: vi.fn((updates: Record<string, any>) => {
                // 'form.label_assignments' 형태의 dot notation 처리
                for (const [key, value] of Object.entries(updates)) {
                    if (key.includes('.')) {
                        const parts = key.split('.');
                        let obj = localState;
                        for (let i = 0; i < parts.length - 1; i++) {
                            if (!obj[parts[i]]) obj[parts[i]] = {};
                            obj = obj[parts[i]];
                        }
                        obj[parts[parts.length - 1]] = value;
                    } else {
                        localState[key] = value;
                    }
                }
            }),
            setGlobal: vi.fn((updates: Record<string, any>) => {
                Object.assign(globalState, updates);
            }),
        },
        api: {
            put: overrides?.apiError
                ? vi.fn().mockRejectedValue(overrides.apiError)
                : vi.fn().mockResolvedValue(overrides?.apiResponse ?? { success: true }),
            post: overrides?.apiError
                ? vi.fn().mockRejectedValue(overrides.apiError)
                : vi.fn().mockResolvedValue(overrides?.apiResponse ?? { success: true }),
        },
        dataSource: {
            refetch: vi.fn(),
        },
        toast: {
            success: vi.fn(),
            error: vi.fn(),
        },
        modal: {
            open: vi.fn(),
            close: vi.fn(),
        },
        t: vi.fn((key: string) => key),
    };

    (window as any).G7Core = g7CoreMock;

    return {
        action: {
            handler: 'testHandler',
            params: overrides?.params ?? {},
        },
        context: {
            data: {
                _local: localState,
                _global: globalState,
            },
        },
        g7CoreMock,
    };
};

describe('labelHandlers', () => {
    afterEach(() => {
        vi.clearAllMocks();
        delete (window as any).G7Core;
    });

    describe('toggleLabelAssignmentHandler', () => {
        describe('라벨 추가 (미할당 라벨 클릭)', () => {
            // @scenario case=form_handlers
            // @effects label_period_sent_with_server_names
            it('빈 배열에 새 라벨을 추가해야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [],
                        },
                    },
                    params: { labelId: 1 },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        {
                            label_id: 1,
                            start_date: null,
                            end_date: null,
                        },
                    ],
                    'ui.lastClickedLabelId': 1,
                    hasChanges: true,
                });
            });

            // @scenario case=form_handlers
            // @effects label_period_sent_with_server_names
            it('기존 라벨이 있는 경우 배열 끝에 추가해야 한다', () => {
                const existingAssignments = [
                    { label_id: 2, start_date: null, end_date: null },
                ];

                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: existingAssignments,
                        },
                    },
                    params: { labelId: 3 },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        ...existingAssignments,
                        {
                            label_id: 3,
                            start_date: null,
                            end_date: null,
                        },
                    ],
                    'ui.lastClickedLabelId': 3,
                    hasChanges: true,
                });
            });

            // @scenario case=form_handlers
            // @effects label_period_sent_with_server_names
            it('label_assignments가 undefined인 경우에도 정상 동작해야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {},
                    },
                    params: { labelId: 5 },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        {
                            label_id: 5,
                            start_date: null,
                            end_date: null,
                        },
                    ],
                    'ui.lastClickedLabelId': 5,
                    hasChanges: true,
                });
            });
        });

        describe('A31 — 이미 할당된 라벨 클릭 = 기간 패널 전환만 (해제 안 함)', () => {
            // @scenario chip=assigned_no_period_click
            // @effects assigned_chip_panel_switch_only, chip_checked_preserved
            it('기간 없는 할당 칩 클릭 시 label_assignments 불변 + lastClickedLabelId 만 변경', () => {
                const existingAssignments = [
                    { label_id: 1, start_date: null, end_date: null },
                    { label_id: 2, start_date: null, end_date: null },
                ];

                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: existingAssignments,
                        },
                    },
                    params: { labelId: 1 },
                });

                toggleLabelAssignmentHandler(action, context);

                // 패널 전환만 — label_assignments 미변경
                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'ui.lastClickedLabelId': 1,
                });
                // 해제(필터링)되지 않음
                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalledWith(
                    expect.objectContaining({ 'form.label_assignments': expect.anything() })
                );
            });

            // @scenario chip=assigned_with_period_click
            // @effects assigned_chip_panel_switch_only, chip_checked_preserved
            it('기간 있는 할당 칩 클릭 시에도 패널 전환만 (해제 모달 미호출)', () => {
                const existingAssignments = [
                    { label_id: 1, start_date: '2026-06-01', end_date: '2026-06-30' },
                ];

                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: existingAssignments,
                        },
                    },
                    params: { labelId: 1 },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'ui.lastClickedLabelId': 1,
                });
                // 해제 확인 모달은 더 이상 토글에서 열리지 않음 (미리보기 "할당 해제" 전용)
                expect(g7CoreMock.modal.open).not.toHaveBeenCalled();
            });

            // @scenario chip=sequential_switch
            // @effects chip_checked_preserved, last_clicked_label_id_moves
            it('다른 할당 칩으로 전환 시 둘 다 유지 + lastClickedLabelId 만 이동', () => {
                const existingAssignments = [
                    { label_id: 1, start_date: '2026-06-01', end_date: null },
                    { label_id: 2, start_date: null, end_date: null },
                ];

                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: existingAssignments,
                        },
                        ui: { lastClickedLabelId: 1 },
                    },
                    params: { labelId: 2 },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'ui.lastClickedLabelId': 2,
                });
            });
        });

        describe('유효성 검사', () => {
            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('labelId가 없으면 아무 동작도 하지 않아야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    params: {},
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
            });

            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('labelId가 null이면 아무 동작도 하지 않아야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    params: { labelId: null },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
            });

            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('labelId가 0이면 아무 동작도 하지 않아야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    params: { labelId: 0 },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
            });
        });

        describe('상태 플래그', () => {
            // @scenario chip=unassigned_click
            // @effects last_clicked_label_id_moves
            it('hasChanges 플래그가 true로 설정되어야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    params: { labelId: 1 },
                });

                toggleLabelAssignmentHandler(action, context);

                const setLocalCall = (g7CoreMock.state.setLocal as Mock).mock.calls[0];
                expect(setLocalCall[0].hasChanges).toBe(true);
            });

            // @scenario chip=unassigned_click
            // @effects last_clicked_label_id_moves
            it('lastClickedLabelId가 클릭한 라벨 ID로 설정되어야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    params: { labelId: 42 },
                });

                toggleLabelAssignmentHandler(action, context);

                const setLocalCall = (g7CoreMock.state.setLocal as Mock).mock.calls[0];
                expect(setLocalCall[0]['ui.lastClickedLabelId']).toBe(42);
            });

            // @scenario chip=unassigned_click
            // @effects last_clicked_label_id_moves
            it('문자열 labelId도 Number 변환하여 정상 동작해야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    params: { labelId: '7' },
                });

                toggleLabelAssignmentHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 7, start_date: null, end_date: null },
                    ],
                    'ui.lastClickedLabelId': 7,
                    hasChanges: true,
                });
            });
        });
    });

    describe('saveLabelSettingsHandler', () => {
        describe('성공 시나리오', () => {
            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('라벨 name/color를 API로 저장하고 기간을 로컬 업데이트해야 한다', async () => {
                const existingAssignments = [
                    { label_id: 1, start_date: null, end_date: null },
                    { label_id: 2, start_date: null, end_date: null },
                ];

                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: existingAssignments,
                        },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: '2025-01-01',
                            end_date: '2025-12-31',
                        },
                    },
                    apiResponse: { success: true },
                });

                await saveLabelSettingsHandler(action, context);

                // API 호출 확인
                expect(g7CoreMock.api.put).toHaveBeenCalledWith(
                    '/api/modules/sirsoft-ecommerce/admin/product-labels/1',
                    {
                        name: { ko: '할인', en: 'Sale' },
                        color: '#FF0000',
                    }
                );

                // 로컬 상태에서 기간 업데이트 확인
                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 1, start_date: '2025-01-01', end_date: '2025-12-31', period_status: 'ended' },
                        { label_id: 2, start_date: null, end_date: null },
                    ],
                    hasChanges: true,
                });

                // 데이터소스 리프레시 확인
                expect(g7CoreMock.dataSource.refetch).toHaveBeenCalledWith('product_labels');

                // 토스트 + 모달 닫기 확인
                expect(g7CoreMock.toast.success).toHaveBeenCalled();
                expect(g7CoreMock.modal.close).toHaveBeenCalled();
            });

            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('날짜가 없어도 저장이 가능해야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [
                                { label_id: 5, start_date: null, end_date: null },
                            ],
                        },
                    },
                    globalState: {
                        editingLabelId: 5,
                        labelFormData: {
                            name: { ko: '신상', en: 'New' },
                            color: null,
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: true },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.api.put).toHaveBeenCalledWith(
                    '/api/modules/sirsoft-ecommerce/admin/product-labels/5',
                    {
                        name: { ko: '신상', en: 'New' },
                        color: null,
                    }
                );

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 5, start_date: null, end_date: null },
                    ],
                    hasChanges: true,
                });

                expect(g7CoreMock.modal.close).toHaveBeenCalled();
            });
        });

        describe('A31 — 생성 시나리오 (editingLabelId 없음 → POST)', () => {
            // @scenario mode=create
            // @effects create_posts_and_assigns
            it('신규 라벨을 POST 로 생성하고 새 id 를 label_assignments 에 추가', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [
                                { label_id: 2, start_date: null, end_date: null },
                            ],
                        },
                    },
                    globalState: {
                        editingLabelId: null,
                        labelFormData: {
                            name: { ko: '신규라벨', en: 'New Label' },
                            color: '#6B7280',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: true, data: { id: 99 } },
                });

                await saveLabelSettingsHandler(action, context);

                // POST 호출 (name + color)
                expect(g7CoreMock.api.post).toHaveBeenCalledWith(
                    '/api/modules/sirsoft-ecommerce/admin/product-labels',
                    {
                        name: { ko: '신규라벨', en: 'New Label' },
                        color: '#6B7280',
                    }
                );
                // PUT 미호출
                expect(g7CoreMock.api.put).not.toHaveBeenCalled();

                // 새 id 가 label_assignments 에 추가 + lastClickedLabelId 설정
                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 2, start_date: null, end_date: null },
                        { label_id: 99, start_date: null, end_date: null },
                    ],
                    'ui.lastClickedLabelId': 99,
                    hasChanges: true,
                });

                expect(g7CoreMock.dataSource.refetch).toHaveBeenCalledWith('product_labels');
                expect(g7CoreMock.modal.close).toHaveBeenCalled();
            });

            // @scenario mode=create
            // @effects create_posts_and_assigns
            it('color 미지정 시 기본 색상(#6B7280)으로 보정', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: { form: { label_assignments: [] } },
                    globalState: {
                        editingLabelId: null,
                        labelFormData: {
                            name: { ko: '색상없음', en: 'No Color' },
                            color: null,
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: true, data: { id: 50 } },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.api.post).toHaveBeenCalledWith(
                    '/api/modules/sirsoft-ecommerce/admin/product-labels',
                    {
                        name: { ko: '색상없음', en: 'No Color' },
                        color: '#6B7280',
                    }
                );
            });

            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('name.ko 가 없으면 아무 동작도 하지 않는다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: { form: { label_assignments: [] } },
                    globalState: {
                        editingLabelId: null,
                        labelFormData: {
                            name: { ko: '', en: 'No Korean' },
                            color: '#6B7280',
                            start_date: null,
                            end_date: null,
                        },
                    },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.api.post).not.toHaveBeenCalled();
                expect(g7CoreMock.api.put).not.toHaveBeenCalled();
            });
        });

        describe('에러 시나리오', () => {
            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('API가 실패 응답을 반환하면 에러 토스트를 표시해야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [{ label_id: 1, start_date: null, end_date: null }],
                        },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: false, message: 'Server error' },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.toast.error).toHaveBeenCalled();
                // 로컬 상태 업데이트하지 않아야 함
                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
                // 모달 닫지 않아야 함
                expect(g7CoreMock.modal.close).not.toHaveBeenCalled();
            });

            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('API 요청이 예외를 던지면 에러 토스트를 표시해야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [{ label_id: 1, start_date: null, end_date: null }],
                        },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiError: { message: 'Network error' },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.toast.error).toHaveBeenCalled();
                expect(g7CoreMock.modal.close).not.toHaveBeenCalled();
            });
        });

        describe('유효성 검사', () => {
            // @scenario mode=create
            // @effects create_posts_and_assigns
            it('A31: editingLabelId 없음 + name.ko 있음 → 생성(POST) 경로로 동작한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    globalState: {
                        editingLabelId: null,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: true, data: { id: 7 } },
                });

                await saveLabelSettingsHandler(action, context);

                // 생성 경로 → PUT 대신 POST 호출
                expect(g7CoreMock.api.put).not.toHaveBeenCalled();
                expect(g7CoreMock.api.post).toHaveBeenCalled();
            });

            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('name.ko가 비어있으면 아무 동작도 하지 않아야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: { label_assignments: [] },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.api.put).not.toHaveBeenCalled();
                expect(g7CoreMock.state.setGlobal).not.toHaveBeenCalled();
            });
        });

        describe('저장 상태 관리', () => {
            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('저장 시작 시 isSavingLabel이 true가 되어야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [{ label_id: 1, start_date: null, end_date: null }],
                        },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: true },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.state.setGlobal).toHaveBeenCalledWith({ isSavingLabel: true });
            });

            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('저장 완료 시 isSavingLabel이 false가 되어야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [{ label_id: 1, start_date: null, end_date: null }],
                        },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiResponse: { success: true },
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.state.setGlobal).toHaveBeenCalledWith({ isSavingLabel: false });
            });

            // @scenario case=label_modal_save
            // @effects label_modal_reports_result
            it('에러 발생 시에도 isSavingLabel이 false로 복원되어야 한다', async () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [{ label_id: 1, start_date: null, end_date: null }],
                        },
                    },
                    globalState: {
                        editingLabelId: 1,
                        labelFormData: {
                            name: { ko: '할인', en: 'Sale' },
                            color: '#FF0000',
                            start_date: null,
                            end_date: null,
                        },
                    },
                    apiError: new Error('Network error'),
                });

                await saveLabelSettingsHandler(action, context);

                expect(g7CoreMock.state.setGlobal).toHaveBeenCalledWith({ isSavingLabel: false });
            });
        });
    });

    describe('A31 — 토글이 더 이상 해제/제거를 수행하지 않음 (패널 전환 전용)', () => {
        const setup = (assignment: any) => {
            const g7CoreMock = {
                state: {
                    get: vi.fn(() => ({})),
                    getLocal: vi.fn(() => ({
                        form: { label_assignments: [assignment] },
                    })),
                    setLocal: vi.fn(),
                    setGlobal: vi.fn(),
                },
                modal: { open: vi.fn() },
            };
            (window as any).G7Core = g7CoreMock;
            return g7CoreMock;
        };

        // @scenario chip=assigned_with_period_click
        // @effects assigned_chip_panel_switch_only, chip_checked_preserved
        it('기간 설정된 라벨 클릭 시 해제 모달을 열지 않는다 (패널 전환만)', () => {
            const g7CoreMock = setup({ label_id: 1, start_date: '2025-01-01', end_date: '2025-12-31' });

            toggleLabelAssignmentHandler({ handler: 'toggleLabelAssignment', params: { labelId: 1 } }, {});

            expect(g7CoreMock.modal.open).not.toHaveBeenCalled();
            expect(g7CoreMock.state.setGlobal).not.toHaveBeenCalled();
            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({ 'ui.lastClickedLabelId': 1 });
        });

        // @scenario chip=assigned_with_period_click
        // @effects assigned_chip_panel_switch_only, chip_checked_preserved
        it('start_date만 있어도 패널 전환만 (해제 모달 미호출)', () => {
            const g7CoreMock = setup({ label_id: 1, start_date: '2025-01-01', end_date: null });

            toggleLabelAssignmentHandler({ handler: 'toggleLabelAssignment', params: { labelId: 1 } }, {});

            expect(g7CoreMock.modal.open).not.toHaveBeenCalled();
            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({ 'ui.lastClickedLabelId': 1 });
        });

        // @scenario chip=assigned_no_period_click
        // @effects assigned_chip_panel_switch_only, chip_checked_preserved
        it('기간 없는 할당 라벨도 제거하지 않고 패널 전환만 한다', () => {
            const g7CoreMock = setup({ label_id: 1, start_date: null, end_date: null });

            toggleLabelAssignmentHandler({ handler: 'toggleLabelAssignment', params: { labelId: 1 } }, {});

            expect(g7CoreMock.modal.open).not.toHaveBeenCalled();
            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({ 'ui.lastClickedLabelId': 1 });
            // 제거(빈 배열) 호출 없음
            expect(g7CoreMock.state.setLocal).not.toHaveBeenCalledWith(
                expect.objectContaining({ 'form.label_assignments': [] })
            );
        });
    });

    describe('updateLabelPeriodInlineHandler', () => {
        describe('성공 시나리오', () => {
            // @scenario case=form_handlers
            // @effects label_period_sent_with_server_names
            it('start_date를 업데이트해야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [
                                { label_id: 1, start_date: null, end_date: null },
                            ],
                        },
                    },
                    params: { labelId: 1, field: 'start_date', value: '2025-01-01' },
                });

                updateLabelPeriodInlineHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 1, start_date: '2025-01-01', end_date: null },
                    ],
                    hasChanges: true,
                });
            });

            // @scenario case=form_handlers
            // @effects label_period_sent_with_server_names
            it('end_date를 업데이트해야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [
                                { label_id: 1, start_date: '2025-01-01', end_date: null },
                            ],
                        },
                    },
                    params: { labelId: 1, field: 'end_date', value: '2025-12-31' },
                });

                updateLabelPeriodInlineHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 1, start_date: '2025-01-01', end_date: '2025-12-31', period_status: 'ended' },
                    ],
                    hasChanges: true,
                });
            });

            // @scenario case=form_handlers
            // @effects label_period_sent_with_server_names
            it('value가 빈 문자열이면 null로 설정해야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [
                                { label_id: 1, start_date: '2025-01-01', end_date: null },
                            ],
                        },
                    },
                    params: { labelId: 1, field: 'start_date', value: '' },
                });

                updateLabelPeriodInlineHandler(action, context);

                expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                    'form.label_assignments': [
                        { label_id: 1, start_date: null, end_date: null },
                    ],
                    hasChanges: true,
                });
            });
        });

        describe('유효성 검사', () => {
            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('labelId가 없으면 아무 동작도 하지 않아야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: { form: { label_assignments: [] } },
                    params: { field: 'start_date', value: '2025-01-01' },
                });

                updateLabelPeriodInlineHandler(action, context);

                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
            });

            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('field가 없으면 아무 동작도 하지 않아야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: { form: { label_assignments: [] } },
                    params: { labelId: 1, value: '2025-01-01' },
                });

                updateLabelPeriodInlineHandler(action, context);

                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
            });

            // @scenario case=handler_guard
            // @effects handler_ignores_missing_target
            it('존재하지 않는 labelId면 아무 동작도 하지 않아야 한다', () => {
                const { action, context, g7CoreMock } = createMockSetup({
                    localState: {
                        form: {
                            label_assignments: [
                                { label_id: 1, start_date: null, end_date: null },
                            ],
                        },
                    },
                    params: { labelId: 999, field: 'start_date', value: '2025-01-01' },
                });

                updateLabelPeriodInlineHandler(action, context);

                expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
            });
        });
    });

    describe('setLabelDatePresetInlineHandler', () => {
        beforeEach(() => {
            vi.useFakeTimers();
            vi.setSystemTime(new Date('2025-01-28'));
        });

        afterEach(() => {
            vi.useRealTimers();
        });

        // @scenario case=form_handlers
        // @effects label_period_sent_with_server_names
        it('7d 프리셋: 오늘부터 7일 후까지 설정해야 한다', () => {
            const { action, context, g7CoreMock } = createMockSetup({
                localState: {
                    ui: { lastClickedLabelId: 1 },
                    form: {
                        label_assignments: [
                            { label_id: 1, start_date: null, end_date: null },
                        ],
                    },
                },
                params: { preset: '7d' },
            });

            setLabelDatePresetInlineHandler(action, context);

            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                'form.label_assignments': [
                    { label_id: 1, start_date: '2025-01-28', end_date: '2025-02-04' },
                ],
                hasChanges: true,
            });
        });

        // @scenario case=form_handlers
        // @effects label_period_sent_with_server_names
        it('14d 프리셋: 오늘부터 14일 후까지 설정해야 한다', () => {
            const { action, context, g7CoreMock } = createMockSetup({
                localState: {
                    ui: { lastClickedLabelId: 1 },
                    form: {
                        label_assignments: [
                            { label_id: 1, start_date: null, end_date: null },
                        ],
                    },
                },
                params: { preset: '14d' },
            });

            setLabelDatePresetInlineHandler(action, context);

            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                'form.label_assignments': [
                    { label_id: 1, start_date: '2025-01-28', end_date: '2025-02-11' },
                ],
                hasChanges: true,
            });
        });

        // @scenario case=form_handlers
        // @effects label_period_sent_with_server_names
        it('30d 프리셋: 오늘부터 30일 후까지 설정해야 한다', () => {
            const { action, context, g7CoreMock } = createMockSetup({
                localState: {
                    ui: { lastClickedLabelId: 1 },
                    form: {
                        label_assignments: [
                            { label_id: 1, start_date: null, end_date: null },
                        ],
                    },
                },
                params: { preset: '30d' },
            });

            setLabelDatePresetInlineHandler(action, context);

            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                'form.label_assignments': [
                    { label_id: 1, start_date: '2025-01-28', end_date: '2025-02-27' },
                ],
                hasChanges: true,
            });
        });

        // @scenario case=form_handlers
        // @effects label_period_sent_with_server_names
        it('permanent 프리셋: start_date만 설정하고 end_date는 null이어야 한다', () => {
            const { action, context, g7CoreMock } = createMockSetup({
                localState: {
                    ui: { lastClickedLabelId: 1 },
                    form: {
                        label_assignments: [
                            { label_id: 1, start_date: null, end_date: null },
                        ],
                    },
                },
                params: { preset: 'permanent' },
            });

            setLabelDatePresetInlineHandler(action, context);

            expect(g7CoreMock.state.setLocal).toHaveBeenCalledWith({
                'form.label_assignments': [
                    { label_id: 1, start_date: '2025-01-28', end_date: null },
                ],
                hasChanges: true,
            });
        });

        // @scenario case=handler_guard
        // @effects handler_ignores_missing_target
        it('lastClickedLabelId가 없으면 아무 동작도 하지 않아야 한다', () => {
            const { action, context, g7CoreMock } = createMockSetup({
                localState: {
                    ui: { lastClickedLabelId: null },
                    form: {
                        label_assignments: [
                            { label_id: 1, start_date: null, end_date: null },
                        ],
                    },
                },
                params: { preset: '7d' },
            });

            setLabelDatePresetInlineHandler(action, context);

            expect(g7CoreMock.state.setLocal).not.toHaveBeenCalled();
        });
    });

    describe('confirmUncheckLabelHandler', () => {
        // @scenario unassign=unassign_affordance
        // @effects unassign_affordance_separated
        it('부모 레이아웃의 label_assignments 에서 라벨을 제거해야 한다', () => {
            // 모달 partial 분리 → 모달은 isolated scope, 부모 레이아웃의 _local 을
            // 직접 수정해야 하므로 setParentLocal/getParent API 사용으로 변경됨
            const parentLocal = {
                form: {
                    label_assignments: [
                        { label_id: 1, start_date: '2025-01-01', end_date: '2025-12-31' },
                        { label_id: 2, start_date: null, end_date: null },
                    ],
                },
            };
            const g7CoreMock = {
                state: {
                    get: vi.fn(() => ({ labelToUncheckId: 1 })),
                    getParent: vi.fn(() => ({ _local: parentLocal })),
                    setParentLocal: vi.fn(),
                    setGlobal: vi.fn(),
                },
                modal: { close: vi.fn() },
            };
            (window as any).G7Core = g7CoreMock;

            confirmUncheckLabelHandler({ handler: 'confirmUncheckLabel' }, {} as any);

            expect(g7CoreMock.state.setParentLocal).toHaveBeenCalledWith({
                'form.label_assignments': [
                    { label_id: 2, start_date: null, end_date: null },
                ],
                hasChanges: true,
            });
            expect(g7CoreMock.state.setGlobal).toHaveBeenCalledWith({ labelToUncheckId: null });
            expect(g7CoreMock.modal.close).toHaveBeenCalled();
        });

        // @scenario case=handler_guard
        // @effects handler_ignores_missing_target
        it('labelToUncheckId 가 없으면 아무 동작도 하지 않아야 한다', () => {
            const g7CoreMock = {
                state: {
                    get: vi.fn(() => ({ labelToUncheckId: null })),
                    getParent: vi.fn(() => ({ _local: {} })),
                    setParentLocal: vi.fn(),
                    setGlobal: vi.fn(),
                },
                modal: { close: vi.fn() },
            };
            (window as any).G7Core = g7CoreMock;

            confirmUncheckLabelHandler({ handler: 'confirmUncheckLabel' }, {} as any);

            expect(g7CoreMock.state.setParentLocal).not.toHaveBeenCalled();
            expect(g7CoreMock.modal.close).not.toHaveBeenCalled();
        });
    });

    describe('기간 상태(예정·종료) 표시값', () => {
        afterEach(() => vi.useRealTimers());

        const change = (field: string, value: string, start: string | null, end: string | null, period_status?: string) => {
            vi.useFakeTimers();
            vi.setSystemTime(new Date(Date.UTC(2026, 11, 17, 3, 0, 0)));
            const { action, context, g7CoreMock } = createMockSetup({
                localState: { form: { label_assignments: [{ label_id: 1, start_date: start, end_date: end, ...(period_status ? { period_status } : {}) }] } },
                params: { labelId: 1, field, value },
            });
            updateLabelPeriodInlineHandler(action, context);
            return (g7CoreMock.state.setLocal as Mock).mock.calls[0][0]['form.label_assignments'][0];
        };

        // @scenario case=form_handlers
        // @effects label_period_sent_with_server_names
        it('내일 시작은 예정, 어제 끝은 종료, 오늘이 끼면 상태가 없다', () => {
            expect(change('start_date', '2026-12-18', null, null)).toEqual({ label_id: 1, start_date: '2026-12-18', end_date: null, period_status: 'scheduled' });
            expect(change('end_date', '2026-12-16', null, null)).toEqual({ label_id: 1, start_date: null, end_date: '2026-12-16', period_status: 'ended' });
            expect(change('end_date', '2026-12-17', '2026-12-17', null)).toEqual({ label_id: 1, start_date: '2026-12-17', end_date: '2026-12-17' });
        });

        // @scenario case=form_handlers
        // @effects label_period_sent_with_server_names
        it('끝난 기간을 늘리면 서버가 준 「종료」가 사라진다', () => {
            expect(change('end_date', '2026-12-31', '2026-12-01', '2026-12-10', 'ended')).not.toHaveProperty('period_status');
        });
    });
});
