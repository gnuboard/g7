/**
 * 기획전 [분류 관리] 창의 저장 핸들러.
 *
 * 창은 분류 줄을 작업본(`_global.exhibitionCategoryDraft`)으로 고친다 — 추가·이름·사용 여부·순서·삭제. 서버 API 는
 * 분류 하나씩 다루므로(추가 POST · 고침 PUT · 삭제 DELETE · 순서 PUT order) [저장] 한 번에 여러 요청을 정해진
 * 순서로 보내야 한다. 레이아웃 액션만으로는 줄마다 요청을 돌리고 새 분류의 id 를 모아 순서에 끼울 수 없어 이
 * 핸들러가 맡는다.
 *
 * 순서: ① 지운 분류 삭제 → ② 바뀐 기존 분류 고침(이름·사용 여부가 처음과 다를 때만) → ③ 새 분류 추가(응답 id
 * 수집) → ④ 화면 순서대로 id 를 모아 순서 저장. 지우기를 먼저 하는 것은 남은 분류만으로 순서를 저장하기 위해서다.
 * 중간에 실패하면 거기서 멈추고 실패를 돌려준다 — 이미 끝난 요청은 되돌리지 않는다(창을 다시 열면 서버 상태가 보인다).
 *
 * 레이아웃이 결과로 안내를 가르도록 예외를 던지지 않고 `{ ok, message, errors }` 를 돌려준다.
 */

import { thrownMessage } from '../utils/thrownMessage';

/** 작업본 분류 한 줄 */
export interface ExhibitionCategoryDraftRow {
    id: number | null;
    key?: string;
    name: Record<string, string>;
    is_active: boolean;
}

/** 핸들러 결과 */
export interface SaveExhibitionCategoriesResult {
    ok: boolean;
    message?: string | null;
    errors?: Record<string, string[]> | null;
    ids?: number[];
}

interface SaveAction {
    params?: {
        rows?: unknown;
        deletedIds?: unknown;
        original?: unknown;
    };
}

const BASE = '/api/modules/sirsoft-ecommerce/admin/exhibition-categories';

/**
 * 오류 객체에서 서버 문구·검증 오류를 꺼낸다.
 *
 * @param error API 오류
 * @returns 문구와 검증 오류
 */
function failureOf(error: any): { message: string | null; errors: Record<string, string[]> | null } {
    const data = error?.response?.data ?? error?.data ?? {};
    const message = typeof data?.message === 'string' && data.message !== ''
        ? data.message
        : (thrownMessage(error) ?? null);
    const errors = data?.errors && typeof data.errors === 'object' ? data.errors : null;

    return { message, errors };
}

/**
 * 두 다국어 값이 같은지 본다(빈 문자열 칸은 없는 것으로 친다).
 *
 * @param a 값 A
 * @param b 값 B
 * @returns 같으면 true
 */
function sameName(a: Record<string, string> | null | undefined, b: Record<string, string> | null | undefined): boolean {
    const norm = (v: Record<string, string> | null | undefined) => Object.fromEntries(
        Object.entries(v ?? {}).filter(([, t]) => typeof t === 'string' && t.trim() !== '').sort(([x], [y]) => x.localeCompare(y))
    );

    return JSON.stringify(norm(a)) === JSON.stringify(norm(b));
}

/**
 * [분류 관리] 창의 작업본을 서버에 반영한다.
 *
 * @param action rows(화면 순서의 작업본)·deletedIds(지운 기존 분류 id)·original(창을 열 때의 분류)
 * @param _context 액션 컨텍스트 (미사용)
 * @returns 성공 여부와 실패 문구·검증 오류, 성공 시 최종 순서의 id
 */
export async function saveExhibitionCategoriesHandler(
    action?: SaveAction,
    _context?: unknown
): Promise<SaveExhibitionCategoriesResult> {
    const G7Core = typeof window === 'undefined' ? undefined : (window as any).G7Core;
    if (!G7Core?.api) {
        return { ok: false, message: null, errors: null };
    }

    const rows = (Array.isArray(action?.params?.rows) ? action?.params?.rows : []) as ExhibitionCategoryDraftRow[];
    const deletedIds = (Array.isArray(action?.params?.deletedIds) ? action?.params?.deletedIds : []) as number[];
    const original = (Array.isArray(action?.params?.original) ? action?.params?.original : []) as ExhibitionCategoryDraftRow[];

    try {
        for (const id of deletedIds) {
            await G7Core.api.delete(`${BASE}/${id}`);
        }

        const ids: number[] = [];
        for (const row of rows) {
            if (row.id != null) {
                const before = original.find((o) => o.id === row.id);
                if (!before || !sameName(before.name, row.name) || Boolean(before.is_active) !== Boolean(row.is_active)) {
                    await G7Core.api.put(`${BASE}/${row.id}`, { name: row.name ?? {}, is_active: Boolean(row.is_active) });
                }
                ids.push(Number(row.id));
            } else {
                const response = await G7Core.api.post(BASE, { name: row.name ?? {}, is_active: Boolean(row.is_active) });
                const newId = Number(response?.data?.id ?? response?.data?.data?.id);
                if (!Number.isFinite(newId)) {
                    return { ok: false, message: response?.message ?? null, errors: null };
                }
                ids.push(newId);
            }
        }

        if (ids.length > 0) {
            await G7Core.api.put(`${BASE}/order`, { ids });
        }

        return { ok: true, message: null, errors: null, ids };
    } catch (error) {
        const { message, errors } = failureOf(error);

        return { ok: false, message, errors };
    }
}
