/**
 * 상품 라벨 핸들러
 *
 * 상품 폼에서 라벨 할당 관리를 위한 핸들러들입니다.
 * - toggleLabelAssignment: ChipCheckbox 클릭 시 라벨 할당/해제 토글
 * - saveLabelSettings: 라벨 설정 모달에서 name/color API 저장 + 기간 로컬 업데이트
 */

import { addCalendarDays, calendarDateIn, formatCalendarDate, resolveAccountTimezone, resolveSiteTimezone } from '../utils/timezoneDate';
import { thrownMessage } from '../utils/thrownMessage';

/**
 * 커스텀 핸들러에 전달되는 액션 객체 인터페이스
 * ActionDispatcher는 (action, context) 형태로 핸들러를 호출합니다.
 */
interface ActionWithParams {
    handler: string;
    params?: Record<string, any>;
    [key: string]: any;
}

/**
 * 액션 컨텍스트 인터페이스
 */
interface ActionContext {
    data?: any;
    state?: any;
    setState?: (updates: any) => void;
}

/**
 * 라벨 할당 데이터 인터페이스
 */
interface LabelAssignment {
    id?: number;
    label_id: number;
    start_date?: string | null;
    end_date?: string | null;
    /** 오늘(사이트 표준시) 기준 기간 상태 — 서버 응답이 싣고, 화면에서 기간을 고치면 다시 계산한다 */
    period_status?: LabelPeriodStatus;
}

/** 라벨 기간 상태 — 시작 전 · 끝남 · 유효 */
type LabelPeriodStatus = 'scheduled' | 'ended' | 'active';

/**
 * 기간을 바꾼 배정에 새 기간 상태를 붙인다.
 *
 * 뱃지를 보일지는 서버가 사이트 표준시 날짜로 판정하므로(모든 방문자가 같은 라벨을 본다) 여기서도 같은 날짜로 잰다.
 * 유효한 기간이면 상태를 붙이지 않는다 — 저장에 쓰이지 않는 표시용 값이다.
 *
 * @param assignment 기간을 바꾼 배정
 * @returns 상태를 다시 계산한 배정
 */
const withPeriodStatus = (assignment: LabelAssignment): LabelAssignment => {
    const { period_status: _previous, ...rest } = assignment;
    const today = formatCalendarDate(calendarDateIn(new Date(), resolveSiteTimezone()));

    if (rest.end_date && rest.end_date < today) {
        return { ...rest, period_status: 'ended' };
    }
    if (rest.start_date && rest.start_date > today) {
        return { ...rest, period_status: 'scheduled' };
    }

    return rest;
};

/**
 * 라벨 할당 토글 핸들러
 *
 * ChipCheckbox 클릭 시 라벨을 할당하거나 해제합니다.
 * - 이미 할당됨 → 제거
 * - 미할당 → 추가 (start_date: null, end_date: null)
 * - lastClickedLabelId를 설정하여 미리보기 영역에 반영
 *
 * @param action 액션 객체 (params.labelId 필수)
 * @param _context 액션 컨텍스트 (미사용)
 */
export const toggleLabelAssignmentHandler = (
    action: ActionWithParams,
    _context: ActionContext
): void => {
    const G7Core = (window as any).G7Core;

    // v1.17.6: getLocal()이 템플릿 엔진 레벨에서 globalLocal + pendingState를 병합하므로
    // 핸들러에서는 단순히 getLocal()만 호출하면 됨
    const localState = G7Core?.state?.getLocal?.() || {};
    const formLabelAssignments = localState.form?.label_assignments ?? [];

    const labelId = Number(action.params?.labelId);
    if (!labelId) {
        return;
    }

    const currentAssignments = [...formLabelAssignments] as LabelAssignment[];
    const existingAssignment = currentAssignments.find(a => a.label_id === labelId);

    // A31: 이미 할당된 칩 클릭 = 기간 패널 전환만 (할당 해제 안 함).
    // 기간 패널이 lastClickedLabelId 단일 슬롯에 결합되어 있어, 칩 토글이 label_assignments 를
    // 건드리면 다른 라벨로 패널을 옮길 때 의도치 않게 할당이 풀렸다.
    // 할당 해제는 미리보기의 분리된 "할당 해제" 어포던스(modal_label_uncheck_confirm)로만 수행한다.
    // ChipCheckbox checked 는 label_assignments.some(...) 파생이므로, 핸들러가 건드리지 않으면 체크 유지.
    if (existingAssignment) {
        G7Core?.state?.setLocal?.({
            'ui.lastClickedLabelId': labelId,
        });
        return;
    }

    // 미할당 → 추가 + 패널 전환
    const updatedAssignments: LabelAssignment[] = [...currentAssignments, {
        label_id: labelId,
        start_date: null,
        end_date: null,
    }];

    G7Core?.state?.setLocal?.({
        'form.label_assignments': updatedAssignments,
        'ui.lastClickedLabelId': labelId,
        hasChanges: true,
    });
};

/**
 * 인라인 기간 업데이트 핸들러
 *
 * 미리보기 영역의 날짜 입력 필드 변경 시 호출됩니다.
 * _local.form.label_assignments의 해당 라벨 기간을 직접 업데이트합니다.
 *
 * @param action 액션 객체 (params.labelId, params.field, params.value 필수)
 * @param _context 액션 컨텍스트 (미사용)
 */
export const updateLabelPeriodInlineHandler = (
    action: ActionWithParams,
    _context: ActionContext
): void => {
    const G7Core = (window as any).G7Core;

    // v1.17.6: getLocal()이 템플릿 엔진 레벨에서 병합 처리
    const localState = G7Core?.state?.getLocal?.() || {};
    const formLabelAssignments = localState.form?.label_assignments ?? [];

    const labelId = Number(action.params?.labelId);
    const field = action.params?.field as 'start_date' | 'end_date';
    const value = action.params?.value as string | null;

    if (!labelId || !field) {
        return;
    }

    const currentAssignments = [...formLabelAssignments] as LabelAssignment[];
    const idx = currentAssignments.findIndex(a => a.label_id === labelId);

    if (idx < 0) {
        return;
    }

    currentAssignments[idx] = withPeriodStatus({
        ...currentAssignments[idx],
        [field]: value || null,
    });

    G7Core?.state?.setLocal?.({
        'form.label_assignments': currentAssignments,
        hasChanges: true,
    });
};

/**
 * 인라인 기간 프리셋 핸들러
 *
 * 미리보기 영역의 프리셋 버튼 클릭 시 호출됩니다.
 * 현재 선택된 라벨(lastClickedLabelId)에 프리셋 기간을 적용합니다.
 *
 * @param action 액션 객체 (params.preset: '7d' | '14d' | '30d' | 'permanent')
 * @param _context 액션 컨텍스트 (미사용)
 */
export const setLabelDatePresetInlineHandler = (
    action: ActionWithParams,
    _context: ActionContext
): void => {
    const G7Core = (window as any).G7Core;

    // v1.17.6: getLocal()이 템플릿 엔진 레벨에서 병합 처리
    const localState = G7Core?.state?.getLocal?.() || {};
    const formLabelAssignments = localState.form?.label_assignments ?? [];
    const labelId = localState.ui?.lastClickedLabelId as number;
    const preset = action.params?.preset as string;

    if (!labelId || !preset) {
        return;
    }

    const currentAssignments = [...formLabelAssignments] as LabelAssignment[];
    const idx = currentAssignments.findIndex(a => a.label_id === labelId);

    if (idx < 0) {
        return;
    }

    // 시작일은 계정 시간대(회원 → 사이트 기본)의 오늘. 예전에는 `toISOString()`(UTC 날짜)라 한국 시간 오전 9시
    // 전에 누르면 시작일이 어제로 채워졌다(7.1.0).
    const today = calendarDateIn(new Date(), resolveAccountTimezone());
    const startDate = formatCalendarDate(today);
    let endDate: string | null = null;

    switch (preset) {
        case '7d':
            endDate = addCalendarDays(today, 7);
            break;
        case '14d':
            endDate = addCalendarDays(today, 14);
            break;
        case '30d':
            endDate = addCalendarDays(today, 30);
            break;
        case 'permanent':
            endDate = null;
            break;
    }

    currentAssignments[idx] = withPeriodStatus({
        ...currentAssignments[idx],
        start_date: startDate,
        end_date: endDate,
    });

    G7Core?.state?.setLocal?.({
        'form.label_assignments': currentAssignments,
        hasChanges: true,
    });
};

/**
 * 일괄 라벨 창의 빠른 기간 핸들러
 *
 * `_global.bulkLabel` 의 시작일·종료일을 정한다. 시작일은 상품 폼의 빠른 기간과 같이 계정 시간대의 오늘이고,
 * 「상시」(permanent)는 둘 다 비운다 — 아직 시작 전인 기간이 남지 않게 한다.
 *
 * @param action 액션 객체 (params.preset: '7d' | '14d' | '30d' | 'permanent')
 * @param _context 액션 컨텍스트 (미사용)
 */
export const setBulkLabelPeriodHandler = (
    action: ActionWithParams,
    _context: ActionContext
): void => {
    const state = (window as any).G7Core?.state;
    const preset = action.params?.preset as string;
    const days: Record<string, number | null> = { '7d': 7, '14d': 14, '30d': 30, permanent: null };

    if (!state?.setGlobal || !(preset in days)) {
        return;
    }

    const today = calendarDateIn(new Date(), resolveAccountTimezone());
    const length = days[preset];

    state.setGlobal({
        bulkLabel: {
            ...(state.getGlobal?.()?.bulkLabel ?? {}),
            preset,
            start_date: length === null ? null : formatCalendarDate(today),
            end_date: length === null ? null : addCalendarDays(today, length),
        },
    });
};

/**
 * 라벨 체크해제 확인 핸들러
 *
 * 기간이 설정된 라벨의 체크해제 확인 모달에서 "해제" 클릭 시 호출됩니다.
 * _global.labelToUncheckId 라벨을 부모 레이아웃의 label_assignments에서 제거합니다.
 *
 * v1.16.0부터 $parent 바인딩 컨텍스트를 사용하여 부모의 _local을 직접 수정합니다.
 * - 이전: _global.labelAssignmentsSnapshot 사용 (복사 후 필터링)
 * - 현재: G7Core.state.getParent()._local 직접 접근 + setParentLocal() 수정
 *
 * @param _action 액션 객체 (미사용)
 * @param _context 액션 컨텍스트 (미사용)
 */
export const confirmUncheckLabelHandler = (
    _action: ActionWithParams,
    _context: ActionContext
): void => {
    const G7Core = (window as any).G7Core;
    const currentState = G7Core?.state?.get() || {};

    const labelId = currentState.labelToUncheckId as number;
    if (!labelId) {
        return;
    }

    // $parent 바인딩 컨텍스트를 통해 부모의 _local에서 직접 읽기
    const parentContext = G7Core?.state?.getParent?.();
    const parentLocal = parentContext?._local || {};
    const currentAssignments = [...(parentLocal.form?.label_assignments ?? [])] as LabelAssignment[];

    // 해당 라벨 필터링
    const updatedAssignments = currentAssignments.filter(a => a.label_id !== labelId);

    // 부모의 _local 직접 수정
    G7Core?.state?.setParentLocal?.({
        'form.label_assignments': updatedAssignments,
        hasChanges: true,
    });

    // _global 정리 (labelToUncheckId만 사용, 날짜는 $parent에서 직접 조회)
    G7Core?.state?.setGlobal?.({
        labelToUncheckId: null,
    });

    // 모달 닫기
    G7Core?.modal?.close?.();
};

/**
 * 라벨 설정 저장 핸들러
 *
 * 모달에서 편집한 라벨 정보를 저장합니다.
 * - name/color → PUT API로 product_labels 원본 즉시 수정 (모든 상품에 반영)
 * - start_date/end_date → 로컬 상태의 form.label_assignments 업데이트 (상품 저장 시 반영)
 * - 성공 시 product_labels 데이터소스 리프레시 + 토스트 + 모달 닫기
 *
 * @param action 액션 객체
 * @param _context 액션 컨텍스트 (미사용)
 */
/**
 * 라벨 삭제 핸들러
 *
 * 라벨을 DB에서 완전히 삭제합니다.
 * - DELETE API 호출로 product_labels 테이블에서 삭제
 * - 성공 시: product_labels 데이터소스 리프레시, 로컬 label_assignments에서 제거, 모달 닫기
 *
 * @param _action 액션 객체 (미사용)
 * @param _context 액션 컨텍스트 (미사용)
 */
export const deleteLabelHandler = async (
    _action: ActionWithParams,
    _context: ActionContext
): Promise<void> => {
    const G7Core = (window as any).G7Core;
    const currentState = G7Core?.state?.get() || {};

    // v1.17.6: getLocal()이 템플릿 엔진 레벨에서 병합 처리
    const localState = G7Core?.state?.getLocal?.() || {};
    const formLabelAssignments = localState.form?.label_assignments ?? [];

    const labelToDeleteId = currentState.labelToDeleteId as number | null;
    if (!labelToDeleteId) {
        return;
    }

    G7Core?.state?.setGlobal?.({ isDeletingLabel: true });

    try {
        // 1. API 호출로 DB에서 삭제
        const response = await G7Core.api.delete(
            `/api/modules/sirsoft-ecommerce/admin/product-labels/${labelToDeleteId}`
        );

        if (!response?.success) {
            throw new Error(response?.message || 'Failed to delete label');
        }

        // 2. 로컬 상태에서 해당 라벨 제거
        const currentAssignments = [...formLabelAssignments] as LabelAssignment[];
        const updatedAssignments = currentAssignments.filter(a => a.label_id !== labelToDeleteId);

        G7Core?.state?.setLocal?.({
            'form.label_assignments': updatedAssignments,
            'ui.lastClickedLabelId': null,
        });

        // 3. 데이터소스 리프레시
        await G7Core?.dataSource?.refetch?.('product_labels');

        G7Core?.toast?.success?.(
            G7Core.t?.('sirsoft-ecommerce.admin.product.labels.delete_success') ?? 'Label deleted.'
        );
        G7Core?.modal?.close?.();
    } catch (error: any) {
        G7Core?.toast?.error?.(
            error?.response?.data?.message
            || thrownMessage(error)
            || G7Core.t?.('sirsoft-ecommerce.admin.product.labels.delete_error')
            || 'Failed to delete label.'
        );
    } finally {
        G7Core?.state?.setGlobal?.({ isDeletingLabel: false, labelToDeleteId: null });
    }
};

export const saveLabelSettingsHandler = async (
    _action: ActionWithParams,
    _context: ActionContext
): Promise<void> => {
    const G7Core = (window as any).G7Core;
    const currentState = G7Core?.state?.get() || {};

    // v1.17.6: getLocal()이 템플릿 엔진 레벨에서 병합 처리
    const localState = G7Core?.state?.getLocal?.() || {};
    const formLabelAssignments = localState.form?.label_assignments ?? [];

    const editingLabelId = currentState.editingLabelId as number | null;
    const labelFormData = currentState.labelFormData as {
        name: { ko: string; en: string };
        color: string | null;
        start_date: string | null;
        end_date: string | null;
    };

    // A31: 생성/수정 겸용 — name.ko 만 필수 (editingLabelId 유무로 분기)
    if (!labelFormData?.name?.ko) {
        return;
    }

    G7Core?.state?.setGlobal?.({ isSavingLabel: true });

    try {
        if (editingLabelId) {
            // 수정: 라벨 원본 업데이트 (name, color) - API 즉시 저장
            const response = await G7Core.api.put(
                `/api/modules/sirsoft-ecommerce/admin/product-labels/${editingLabelId}`,
                {
                    name: labelFormData.name,
                    color: labelFormData.color,
                }
            );

            if (!response?.success) {
                throw new Error(response?.message || 'Failed to update label');
            }

            // 로컬 상태에서 기간 업데이트 (상품 저장 시 반영)
            const currentAssignments = [...formLabelAssignments] as LabelAssignment[];
            const updatedAssignments = currentAssignments.map(a => {
                if (a.label_id === editingLabelId) {
                    return withPeriodStatus({
                        ...a,
                        start_date: labelFormData.start_date || null,
                        end_date: labelFormData.end_date || null,
                    });
                }
                return a;
            });

            G7Core?.state?.setLocal?.({
                'form.label_assignments': updatedAssignments,
                hasChanges: true,
            });
        } else {
            // 생성: POST 로 신규 라벨 생성 + 새 id 를 form.label_assignments 에 추가
            const response = await G7Core.api.post(
                '/api/modules/sirsoft-ecommerce/admin/product-labels',
                {
                    name: labelFormData.name,
                    color: labelFormData.color || '#6B7280',
                }
            );

            if (!response?.success) {
                throw new Error(response?.message || 'Failed to create label');
            }

            const newId = Number(response?.data?.id);
            if (newId) {
                const currentAssignments = [...formLabelAssignments] as LabelAssignment[];
                const updatedAssignments = [...currentAssignments, {
                    label_id: newId,
                    start_date: null,
                    end_date: null,
                }];

                G7Core?.state?.setLocal?.({
                    'form.label_assignments': updatedAssignments,
                    'ui.lastClickedLabelId': newId,
                    hasChanges: true,
                });
            }
        }

        // 데이터소스 리프레시 (칩 표시에 변경/추가된 name/color 반영)
        await G7Core?.dataSource?.refetch?.('product_labels');

        G7Core?.toast?.success?.(
            editingLabelId
                ? (G7Core.t?.('sirsoft-ecommerce.admin.product.labels.save_success') ?? 'Label saved.')
                : (G7Core.t?.('sirsoft-ecommerce.admin.product.labels.create_success') ?? 'Label created.')
        );
        G7Core?.modal?.close?.();
    } catch (error: any) {
        G7Core?.toast?.error?.(
            error?.response?.data?.message
            || thrownMessage(error)
            || G7Core.t?.('sirsoft-ecommerce.admin.product.labels.save_error')
            || 'Failed to save label.'
        );
    } finally {
        G7Core?.state?.setGlobal?.({ isSavingLabel: false });
    }
};
