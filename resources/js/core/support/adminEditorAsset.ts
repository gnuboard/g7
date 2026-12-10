/**
 * adminEditorAsset.ts — 레이아웃 편집기의 **관리자 인증 경로** 대체 조회 (공개 #167 묶음 D2)
 *
 * 편집기는 꺼진 템플릿도 열 수 있어야 한다(관리자가 켜기 전에 화면을 다듬는다). 그런데 편집 대상 템플릿의
 * 정의 파일을 **공개 경로**로 받고 있어, 꺼진 템플릿에서는 전부 404 가 났다:
 *  - `GET /api/templates/{id}/components.json` → 404
 *  - `GET /api/templates/{id}/lang/{locale}.json` → 404
 *  - `GET /api/templates/{id}/editor-spec` → 404 (공개 #167 묶음 D2 로 상태 게이트가 생긴 뒤)
 *  - `GET /api/templates/{id}/config.json` → 404 (`getTemplateConfigData()` 의 Active 게이트)
 *
 * 그 결과 편집기 셸은 뜨지만 캔버스에 **원인과 무관한 영문 네트워크 오류**가 떴다(실측 2026-12-01).
 * 코어는 같은 파일을 내주는 **관리자 인증 경로**를 이미 갖고 있다(`{id}/editor/...`, 편집 권한 가드).
 * 이 모듈이 그 경로를 부른다 — 공개 경로가 404 일 때만 쓰는 대체 통로다.
 *
 * 인증은 `ApiClient` 가 붙인다(Sanctum 토큰) — `<link>`·`<script>` 는 헤더를 실을 수 없어 CSS·JS 자산은
 * 이 통로를 쓸 수 없고, 그쪽은 각자 다른 계층이 처리한다.
 *
 * @since engine-v1.99.5
 */

import { getApiClient } from '../api/ApiClient';
import { suffixed, withBasePrefix } from './assetUrl';
import { createLogger } from '../utils/Logger';

const logger = createLogger('adminEditorAsset');

/** 관리자 편집기 경로의 자산 종류 */
export type AdminEditorAssetKind =
    | 'components'
    | 'config'
    | 'editor-spec'
    | `lang/${string}`
    | `layout/${string}`;

/**
 * 관리자 편집기 자산 주소를 만듭니다.
 *
 * 자산 URL 모드에 따라 `.json` 접미사가 붙거나 빠진다 — 직접 조립하면 확장자 없는 환경에서 404 가 된다.
 *
 * @param identifier 편집 대상 템플릿 식별자
 * @param kind 자산 종류
 * @returns 주소
 * @since engine-v1.99.5
 */
export function adminEditorAssetUrl(identifier: string, kind: AdminEditorAssetKind): string {
    return suffixed(
        withBasePrefix(`/api/admin/templates/${encodeURIComponent(identifier)}/editor/${kind}`),
        'json',
    );
}

/**
 * 관리자 편집기 자산을 받아 봉투 안의 `data` 를 돌려줍니다.
 *
 * 실패하면 null — 호출부는 공개 경로 실패와 같은 분기를 타게 둔다(여기서 throw 하면 대체 통로가
 * 원래 오류를 가린다).
 *
 * @param identifier 편집 대상 템플릿 식별자
 * @param kind 자산 종류
 * @returns 응답 `data` 또는 null
 * @since engine-v1.99.5
 */
export async function fetchAdminEditorJson<T = unknown>(
    identifier: string,
    kind: AdminEditorAssetKind,
): Promise<T | null> {
    try {
        const body = await getApiClient().get<{ success?: boolean; data?: T }>(adminEditorAssetUrl(identifier, kind));

        if (body && typeof body === 'object' && 'data' in body) {
            return (body.data ?? null) as T | null;
        }

        // 봉투 없이 본문을 바로 내는 경로(옛 서버)도 받아 둔다
        return (body ?? null) as T | null;
    } catch (error) {
        logger.warn(`관리자 편집기 자산 조회 실패: ${identifier} (${kind})`, error);

        return null;
    }
}

/**
 * 편집 대상 템플릿의 `template.json` 을 받습니다 — 공개 경로 먼저, 꺼진 템플릿이면 관리자 경로로.
 *
 * 편집기는 이 값에서 **세 가지**를 읽는다. 공개 경로(`templates/{id}/config.json`)는 꺼진 템플릿에 404 라
 * 세 자리가 전부 조용히 비었다(공개 #167 묶음 D2 잔여 — 라운드 2 검증에서 발견):
 *  - 최신 `cache_version` — 못 읽으면 다국어 재적재가 옛 캐시 키에 갇혀 방금 만든 문구 키가 안 보인다
 *  - `errorHandling` — 페이지 설정 창 「오류 처리」 탭의 〔템플릿〕 출처 오류 코드 목록이 빈 배열이 된다
 *  - `scroll_restoration` — 제작자가 배포한 초깃값이 미정의가 된다
 *
 * 네 호출처가 같은 폴백을 각자 갖지 않도록 **이 함수 한 자리**에 둔다. 실패하면 null — 호출부는 종전의
 * 「못 읽었다」 분기를 그대로 탄다(여기서 throw 하면 조용한 degrade 가 시끄러운 실패로 바뀐다).
 *
 * @param identifier 편집 대상 템플릿 식별자
 * @returns `template.json` + `cache_version`, 또는 null
 * @since engine-v1.99.5
 */
export async function fetchEditorTemplateConfig(
    identifier: string,
): Promise<Record<string, unknown> | null> {
    if (!identifier) return null;

    if (typeof fetch === 'function') {
        try {
            const response = await fetch(
                suffixed(withBasePrefix(`/api/templates/${encodeURIComponent(identifier)}/config`), 'json'),
                { credentials: 'same-origin', headers: { Accept: 'application/json' } },
            );

            if (response.ok) {
                const body = await response.json().catch(() => null);
                const data = (body?.data ?? body) as Record<string, unknown> | null;

                if (data && typeof data === 'object') return data;
            }
        } catch (error) {
            logger.warn(`공개 템플릿 설정 조회 실패: ${identifier}`, error);
        }
    }

    // 공개 경로가 못 내준 경우에만 관리자 경로 — 꺼진 템플릿이 여기로 온다
    return fetchAdminEditorJson<Record<string, unknown>>(identifier, 'config');
}
