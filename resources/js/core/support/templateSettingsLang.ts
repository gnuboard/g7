/**
 * templateSettingsLang.ts — 설정 화면 문구를 관리자 인증 경로로 받아 엔진 사전에 등록 (공개 #167)
 *
 * 설정 화면 부품은 그 템플릿 것이고, 문구도 그 템플릿 것이다(`{소유 템플릿}.{묶음}` 네임스페이스).
 * 종전에는 서버가 그 문구를 **무인증 공개** 다국어 응답(`GET /api/templates/{관리자템플릿}/lang/{locale}.json`)에
 * 설치된 전 템플릿분 한꺼번에 실어, 꺼진 템플릿의 존재와 문구가 그대로 밖으로 나갔다.
 *
 * 이제 설정 화면이 **진입할 때** 부품 묶음 지연 적재와 같은 시점에 관리자 인증 경로
 * (`GET /api/admin/templates/{식별자}/settings/lang/{locale}`)로 그 템플릿 문구만 받아 호스트 사전에 합친다.
 * 꺼진 템플릿도 받는다 — 설정 화면은 꺼진 템플릿도 열 수 있어야 한다.
 *
 * 실패해도 throw 하지 않는다 — 문구가 없으면 키가 그대로 보일 뿐이고, 그 때문에 화면 전환을 멈추지 않는다.
 *
 * @since engine-v1.99.5
 */

import { getApiClient } from '../api/ApiClient';
import { TranslationEngine } from '../template-engine/TranslationEngine';
import { suffixed } from './assetUrl';
import { createLogger } from '../utils/Logger';

const logger = createLogger('templateSettingsLang');

/** 이미 받은 `{식별자}|{로케일}` — 같은 화면을 다시 열 때 두 번 받지 않는다 */
const loaded = new Set<string>();

/** 진행 중인 요청 — 같은 키로 들어온 동시 호출은 그 약속을 공유한다 */
const inFlight = new Map<string, Promise<void>>();

/**
 * 받은 네임스페이스를 호스트 사전에 합칩니다.
 *
 * @param hostTemplateId 호스트(지금 그려지는) 템플릿 식별자
 * @param locale 로케일
 * @param namespaces 서버가 돌려준 `{소유}: { 묶음: {...} }`
 * @returns 없음
 */
function register(hostTemplateId: string, locale: string, namespaces: Record<string, unknown>): void {
    TranslationEngine.getInstance().mergeNamespaces(hostTemplateId, locale, namespaces);
}

/**
 * 설정 화면 문구를 받아 등록합니다 (멱등).
 *
 * @param ownerIdentifier 설정 화면을 공급하는 템플릿 식별자
 * @param hostTemplateId 지금 그려지는 템플릿 식별자 (사전 키)
 * @param locale 로케일
 * @returns Promise<void>
 * @since engine-v1.99.5
 */
export async function loadTemplateSettingsLanguage(
    ownerIdentifier: string,
    hostTemplateId: string,
    locale: string,
): Promise<void> {
    if (!ownerIdentifier || !hostTemplateId || !locale) {
        return;
    }

    const key = `${ownerIdentifier}|${hostTemplateId}|${locale}`;

    if (loaded.has(key)) {
        return;
    }

    const existing = inFlight.get(key);

    if (existing) {
        return existing;
    }

    const attempt = (async () => {
        try {
            // 자산 URL 모드에 따라 `.json` 접미사가 붙거나 빠진다 — 직접 조립하면 확장자 없는 환경에서 404 가 된다
            const url = suffixed(
                `/api/admin/templates/${encodeURIComponent(ownerIdentifier)}/settings/lang/${encodeURIComponent(locale)}`,
                'json',
            );
            const response = await getApiClient().get<{ data?: Record<string, unknown> }>(url);
            const namespaces = response?.data;

            if (namespaces && typeof namespaces === 'object') {
                register(hostTemplateId, locale, namespaces);
            }

            loaded.add(key);
        } catch (error) {
            // 문구가 없으면 키가 그대로 보일 뿐이다 — 화면 전환을 멈추지 않는다
            logger.warn(`Template settings language failed to load: ${ownerIdentifier} (${locale})`, error);
        } finally {
            inFlight.delete(key);
        }
    })();

    inFlight.set(key, attempt);

    return attempt;
}

/**
 * 받은 기록을 비웁니다 — 언어 전환으로 엔진을 다시 올릴 때·단위 시험에서 쓴다.
 *
 * @returns 없음
 * @since engine-v1.99.5
 */
export function resetTemplateSettingsLanguageCache(): void {
    loaded.clear();
    inFlight.clear();
}
