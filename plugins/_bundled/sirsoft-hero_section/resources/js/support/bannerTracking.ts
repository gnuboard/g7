/**
 * 배너 노출·클릭 보고
 *
 * 공개 배너 응답은 방문자 공용 캐시라 서버가 노출을 셀 수 없다 — 브라우저가 실제로 보인 배너와 누른 배너를 알린다.
 *
 * - 노출: 슬라이더가 화면에 절반 이상 보이는 동안 활성 슬라이드의 배너를 **이 마운트에서 처음 볼 때만** 한 번(페이지 진입당 배너별 1회).
 *   자동 슬라이드가 여러 바퀴 돌아도 1회, 새로고침이나 다른 화면에서 돌아오면(새 마운트) 다시 센다.
 *   쌓인 노출은 2초마다, 그리고 화면을 떠날 때(`pagehide`·탭 숨김) 한 번에 보낸다.
 * - 클릭: 슬라이드 링크를 누르는 순간 바로 보낸다(이동을 막지 않는다 — `preventDefault` 하지 않는다). 가운데 버튼 클릭도 센다.
 * - 전송: `keepalive` fetch(페이지를 떠나는 중에도 전달), 없으면 `sendBeacon`. 실패는 무시한다(화면에 드러내지 않는다).
 * - 관리자 미리보기·레이아웃 편집기는 보내지 않는다(`enabled: false`).
 */

import { useCallback, useEffect, useRef } from 'react';
import { apiUrl } from '../apiUrl';

/** 보고 경로 — 앱 기준(접두사는 apiUrl 이 붙인다) */
export const TRACK_ENDPOINT = '/api/plugins/sirsoft-hero_section/track';

/** 쌓인 노출을 보내는 주기 (ms) */
export const FLUSH_INTERVAL_MS = 2000;

/** 노출로 셀 최소 가시 비율 */
export const VISIBLE_THRESHOLD = 0.5;

/** 서버가 한 요청에 받는 이벤트 수 상한 */
const MAX_EVENTS = 20;

/** 보고 이벤트 하나 */
export interface BannerTrackEvent {
    banner_id: number;
    type: 'impression' | 'click';
}

/**
 * 이벤트를 서버로 보냅니다 — 응답을 기다리지 않고 실패도 무시합니다.
 *
 * @param events 보낼 이벤트
 * @returns 없음
 */
export function sendBannerEvents(events: BannerTrackEvent[]): void {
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
export interface UseBannerTrackingOptions {
    /** 보고를 켤지 — 관리자 미리보기·편집기·위치 없음이면 false */
    enabled: boolean;
    /** 슬라이더 루트(가시 판정 대상) */
    rootRef: React.RefObject<Element | null>;
    /** 지금 활성 슬라이드의 배너 ID (없으면 null) */
    activeBannerId: number | null;
}

/**
 * 배너 노출·클릭 보고 훅.
 *
 * @param options 훅 입력
 * @returns 클릭 보고 함수 (배너 ID)
 */
export function useBannerTracking({ enabled, rootRef, activeBannerId }: UseBannerTrackingOptions): (bannerId: number | null) => void {
    const seen = useRef(new Set<number>());
    const queue = useRef<BannerTrackEvent[]>([]);
    const visible = useRef(false);
    const active = useRef<number | null>(activeBannerId);
    active.current = activeBannerId;

    const flush = useCallback(() => {
        if (queue.current.length === 0) return;

        const events = queue.current.splice(0);
        sendBannerEvents(events);
    }, []);

    const noteImpression = useCallback(() => {
        const id = active.current;

        if (!enabled || !visible.current || id === null || seen.current.has(id)) return;

        seen.current.add(id);
        queue.current.push({ banner_id: id, type: 'impression' });
    }, [enabled]);

    // 화면에 절반 이상 보이는지 — 보이기 시작하면 지금 활성 배너를 센다.
    // 슬라이더는 배너를 받는 동안 스켈레톤(루트 없음)을 먼저 그리고 나중에 루트를 붙인다 — ref 객체는 그대로라
    // 의존 배열로는 다시 돌지 않으므로, 렌더마다 지금 루트가 관찰 중인 요소와 다른지 보고 다시 건다.
    const observer = useRef<IntersectionObserver | null>(null);
    const observed = useRef<Element | null>(null);

    useEffect(() => {
        const root = enabled && typeof IntersectionObserver !== 'undefined' ? rootRef.current : null;

        if (root === observed.current) return;

        observer.current?.disconnect();
        observer.current = null;
        observed.current = root;
        visible.current = false;

        if (!root) return;

        observer.current = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                visible.current = entry.isIntersecting && entry.intersectionRatio >= VISIBLE_THRESHOLD;
            }
            noteImpression();
        }, { threshold: [0, VISIBLE_THRESHOLD, 1] });
        observer.current.observe(root);
    });

    useEffect(() => () => {
        observer.current?.disconnect();
        observer.current = null;
        observed.current = null;
    }, []);

    // 슬라이드가 바뀌면(자동·손) 새 활성 배너를 센다 — 이미 본 배너는 다시 세지 않는다
    useEffect(() => {
        noteImpression();
    }, [activeBannerId, noteImpression]);

    // 2초마다·떠날 때 보낸다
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

    return useCallback((bannerId: number | null) => {
        if (!enabled || bannerId === null) return;

        // 클릭으로 화면이 바뀌기 전에 쌓인 노출도 함께 보낸다
        flush();
        sendBannerEvents([{ banner_id: bannerId, type: 'click' }]);
    }, [enabled, flush]);
}
