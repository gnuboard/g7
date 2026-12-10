/**
 * 팝업 노출·클릭 보고
 *
 * 공개 팝업 응답은 방문자 공용 캐시라 서버가 노출을 셀 수 없다 — 브라우저가 실제로 보인 팝업과 누른 링크를 알린다.
 *
 * - 노출: 레이어가 열려 지금 보이는 팝업(닫기·보지 않기로 걸러진 뒤 남은 팝업 중 현재 장)을 **이 마운트에서 처음 볼 때만** 한 번.
 *   여러 팝업이 한 레이어에 있으면 장을 넘겨 실제로 보인 팝업마다 센다. 자동 넘김이 여러 바퀴 돌아도 팝업별 1회,
 *   새로고침이나 다른 화면에서 돌아오면(새 마운트) 다시 센다. 쌓인 노출은 2초마다, 화면을 떠날 때 보낸다.
 * - 클릭: 팝업 링크를 누르는 순간 바로 보낸다(SPA 이동 전 — 이동을 막지 않는다). 새 창·가운데 버튼 클릭도 센다.
 * - 관리자 미리보기(`preview`)·레이아웃 편집기(`inEditor`)는 보내지 않는다(`enabled: false`).
 */

import { useCallback, useEffect, useRef } from 'react';
import { apiUrl } from '../apiUrl';

/** 보고 경로 — 앱 기준(접두사는 apiUrl 이 붙인다) */
export const TRACK_ENDPOINT = '/api/plugins/sirsoft-popup/track';

/** 쌓인 노출을 보내는 주기 (ms) */
export const FLUSH_INTERVAL_MS = 2000;

/** 서버가 한 요청에 받는 이벤트 수 상한 */
const MAX_EVENTS = 20;

/** 보고 이벤트 하나 */
export interface PopupTrackEvent {
    popup_id: number;
    type: 'impression' | 'click';
}

/**
 * 이벤트를 서버로 보냅니다 — 응답을 기다리지 않고 실패도 무시합니다.
 *
 * @param events 보낼 이벤트
 * @returns 없음
 */
export function sendPopupEvents(events: PopupTrackEvent[]): void {
    for (let i = 0; i < events.length; i += MAX_EVENTS) {
        const body = JSON.stringify({ events: events.slice(i, i + MAX_EVENTS) });

        try {
            if (typeof fetch === 'function') {
                void fetch(apiUrl(TRACK_ENDPOINT), {
                    method: 'POST',
                    keepalive: true,
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body,
                }).catch(() => {
                    // 보고 실패는 화면에 드러내지 않는다
                });
                continue;
            }

            navigator.sendBeacon?.(apiUrl(TRACK_ENDPOINT), new Blob([body], { type: 'application/json' }));
        } catch {
            // 보고 실패는 화면에 드러내지 않는다
        }
    }
}

/** 훅 입력 */
export interface UsePopupTrackingOptions {
    /** 보고를 켤지 — 관리자 미리보기·편집기면 false */
    enabled: boolean;
    /** 지금 보이는 팝업 ID (레이어가 닫혀 있으면 null) */
    shownPopupId: number | null;
}

/**
 * 팝업 노출·클릭 보고 훅.
 *
 * @param options 훅 입력
 * @returns 클릭 보고 함수 (팝업 ID)
 */
export function usePopupTracking({ enabled, shownPopupId }: UsePopupTrackingOptions): (popupId: number | null) => void {
    const seen = useRef(new Set<number>());
    const queue = useRef<PopupTrackEvent[]>([]);

    const flush = useCallback(() => {
        if (queue.current.length === 0) return;

        sendPopupEvents(queue.current.splice(0));
    }, []);

    // 지금 보이는 팝업이 바뀔 때마다(열림·장 넘김) 처음 본 팝업만 센다
    useEffect(() => {
        if (!enabled || shownPopupId === null || seen.current.has(shownPopupId)) return;

        seen.current.add(shownPopupId);
        queue.current.push({ popup_id: shownPopupId, type: 'impression' });
    }, [enabled, shownPopupId]);

    useEffect(() => {
        if (!enabled) return undefined;

        const timer = setInterval(flush, FLUSH_INTERVAL_MS);
        const onHidden = () => {
            if (document.visibilityState === 'hidden') flush();
        };

        window.addEventListener('pagehide', flush);
        document.addEventListener('visibilitychange', onHidden);

        return () => {
            clearInterval(timer);
            window.removeEventListener('pagehide', flush);
            document.removeEventListener('visibilitychange', onHidden);
            flush();
        };
    }, [enabled, flush]);

    return useCallback((popupId: number | null) => {
        if (!enabled || popupId === null) return;

        flush();
        sendPopupEvents([{ popup_id: popupId, type: 'click' }]);
    }, [enabled, flush]);
}
