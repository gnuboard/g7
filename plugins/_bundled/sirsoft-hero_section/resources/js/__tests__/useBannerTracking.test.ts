/**
 * @file useBannerTracking.test.ts
 * @description 배너 노출·클릭 보고 훅
 *
 * 잠그는 것: 슬라이더가 화면에 절반 이상 보일 때만 노출을 센다, 마운트 하나에서 배너별 1회(자동 슬라이드 2바퀴여도),
 * 클릭은 keepalive 로 즉시 보낸다, 꺼져 있으면(미리보기·편집기·위치 없음) 아무것도 보내지 않는다, pagehide 때 쌓인 노출을 비운다.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { renderHook } from '@testing-library/react';
import { FLUSH_INTERVAL_MS, TRACK_ENDPOINT, useBannerTracking } from '../support/bannerTracking';

type ObserverCallback = (entries: Array<{ isIntersecting: boolean; intersectionRatio: number }>) => void;

let observerCallback: ObserverCallback | null = null;

/** IntersectionObserver 흉내 — 테스트가 가시 비율을 직접 알린다 */
class FakeObserver {
    /**
     * @param callback 가시 변화 콜백
     */
    constructor(callback: ObserverCallback) {
        observerCallback = callback;
    }

    /** 관찰 시작 */
    observe(): void {}

    /** 관찰 해제 */
    disconnect(): void {}
}

/**
 * 가시 비율을 알린다.
 *
 * @param ratio 보이는 비율
 */
const showRatio = (ratio: number): void => observerCallback?.([{ isIntersecting: ratio > 0, intersectionRatio: ratio }]);

describe('useBannerTracking', () => {
    let fetchMock: ReturnType<typeof vi.fn>;
    const root = { current: document.createElement('section') };

    /** 보고 경로로 나간 이벤트 전부 */
    const sent = (): Array<{ banner_id: number; type: string }> => fetchMock.mock.calls
        .filter(([url]) => String(url).includes(TRACK_ENDPOINT))
        .flatMap(([, init]) => JSON.parse(init.body).events);

    beforeEach(() => {
        vi.useFakeTimers();
        fetchMock = vi.fn().mockResolvedValue({ ok: true });
        vi.stubGlobal('fetch', fetchMock);
        vi.stubGlobal('IntersectionObserver', FakeObserver);
        observerCallback = null;
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    // @scenario case=visible_half
    // @effects impression_only_when_half_visible
    it('화면에 절반 이상 보일 때만 활성 배너의 노출을 센다', () => {
        renderHook(() => useBannerTracking({ enabled: true, rootRef: root, activeBannerId: 1 }));

        showRatio(0.3);
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS);
        expect(sent()).toEqual([]);

        showRatio(0.6);
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS);
        expect(sent()).toEqual([{ banner_id: 1, type: 'impression' }]);
    });

    // @scenario case=once_per_mount
    // @effects impression_once_per_banner_per_mount
    it('자동 슬라이드가 두 바퀴 돌아도 마운트 하나에서 배너별 한 번이다', () => {
        const { rerender } = renderHook(({ id }) => useBannerTracking({ enabled: true, rootRef: root, activeBannerId: id }), { initialProps: { id: 1 } });
        showRatio(1);

        for (const id of [2, 3, 1, 2, 3, 1]) {
            rerender({ id });
        }
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS);

        expect(sent().filter((e) => e.type === 'impression').map((e) => e.banner_id).sort()).toEqual([1, 2, 3]);

        // 새 마운트(새로고침·다른 화면에서 돌아옴)는 다시 센다
        renderHook(() => useBannerTracking({ enabled: true, rootRef: root, activeBannerId: 1 }));
        showRatio(1);
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS);
        expect(sent().filter((e) => e.banner_id === 1)).toHaveLength(2);
    });

    // @scenario case=visible_half
    // @effects impression_counted_when_root_mounts_after_skeleton
    it('받는 동안 스켈레톤(루트 없음)을 먼저 그리고 나중에 슬라이더가 붙어도 관찰을 건다', () => {
        const late = { current: null as Element | null };
        const { rerender } = renderHook(({ id }) => useBannerTracking({ enabled: true, rootRef: late, activeBannerId: id }), { initialProps: { id: null as number | null } });

        // 배너가 도착해 실제 슬라이더가 그려진다 — 같은 ref 객체에 요소가 붙는다
        late.current = document.createElement('section');
        rerender({ id: 9 });
        showRatio(0.8);
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS);

        expect(sent()).toEqual([{ banner_id: 9, type: 'impression' }]);
    });

    // @scenario case=click
    // @effects click_sent_immediately_with_keepalive
    it('클릭은 keepalive 로 바로 보낸다', () => {
        const { result } = renderHook(() => useBannerTracking({ enabled: true, rootRef: root, activeBannerId: 5 }));

        result.current(5);

        expect(sent()).toEqual([{ banner_id: 5, type: 'click' }]);
        const init = fetchMock.mock.calls[0][1];
        expect(init.keepalive).toBe(true);
        expect(init.method).toBe('POST');
    });

    // @scenario case=disabled
    // @effects disabled_sends_nothing
    it('꺼져 있으면(관리자 미리보기·편집기·위치 없음) 아무것도 보내지 않는다', () => {
        const { result } = renderHook(() => useBannerTracking({ enabled: false, rootRef: root, activeBannerId: 1 }));
        showRatio(1);
        result.current(1);
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS * 3);
        window.dispatchEvent(new Event('pagehide'));

        expect(fetchMock).not.toHaveBeenCalled();
    });

    // @scenario case=pagehide
    // @effects pagehide_flushes_queue
    it('화면을 떠날 때(pagehide) 쌓인 노출을 바로 보낸다', () => {
        renderHook(() => useBannerTracking({ enabled: true, rootRef: root, activeBannerId: 7 }));
        showRatio(1);

        window.dispatchEvent(new Event('pagehide'));

        expect(sent()).toEqual([{ banner_id: 7, type: 'impression' }]);
    });
});
