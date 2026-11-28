// e2e:allow 단위 시험 파일 — 브라우저 축은 팝업 노출·클릭 보고 Playwright 실측이 덮는다
/**
 * @file usePopupTracking.test.ts
 * @description 팝업 노출·클릭 보고 훅
 *
 * 잠그는 것: 열려 보이는 팝업을 마운트 하나에서 팝업별 1회 센다(장을 넘겨 보인 팝업마다, 자동 넘김 여러 바퀴여도 1회),
 * 레이어가 닫혀 있으면 세지 않는다, 클릭은 keepalive 로 바로 보낸다, 미리보기·편집기(enabled false)는 보내지 않는다.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { renderHook } from '@testing-library/react';
import { FLUSH_INTERVAL_MS, TRACK_ENDPOINT, usePopupTracking } from '../lib/popupTracking';

describe('usePopupTracking', () => {
    let fetchMock: ReturnType<typeof vi.fn>;

    /** 보고 경로로 나간 이벤트 전부 */
    const sent = (): Array<{ popup_id: number; type: string }> => fetchMock.mock.calls
        .filter(([url]) => String(url).includes(TRACK_ENDPOINT))
        .flatMap(([, init]) => JSON.parse(init.body).events);

    beforeEach(() => {
        vi.useFakeTimers();
        fetchMock = vi.fn().mockResolvedValue({ ok: true });
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    // @scenario case=shown_once
    // @effects popup_impression_once_per_popup_per_mount
    it('열려 보이는 팝업을 마운트 하나에서 팝업별 한 번 센다 — 장을 넘겨 보인 팝업마다', () => {
        const { rerender } = renderHook(({ id }) => usePopupTracking({ enabled: true, shownPopupId: id }), { initialProps: { id: 10 as number | null } });

        for (const id of [11, 10, 11, 10]) {
            rerender({ id });
        }
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS);

        expect(sent().map((e) => `${e.type}:${e.popup_id}`).sort()).toEqual(['impression:10', 'impression:11']);
    });

    // @scenario case=closed
    // @effects popup_closed_layer_counts_nothing
    it('레이어가 닫혀 있으면(보지 않기로 걸러짐) 세지 않는다', () => {
        renderHook(() => usePopupTracking({ enabled: true, shownPopupId: null }));
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS * 2);

        expect(fetchMock).not.toHaveBeenCalled();
    });

    // @scenario case=click
    // @effects popup_click_sent_immediately_with_keepalive
    it('클릭은 keepalive 로 바로 보낸다', () => {
        const { result } = renderHook(() => usePopupTracking({ enabled: true, shownPopupId: 3 }));

        result.current(3);

        expect(sent()).toEqual([{ popup_id: 3, type: 'impression' }, { popup_id: 3, type: 'click' }]);
        expect(fetchMock.mock.calls.every(([, init]) => init.keepalive === true)).toBe(true);
    });

    // @scenario case=pagehide
    // @effects popup_queue_flushed_on_pagehide
    it('화면을 떠날 때(pagehide) 쌓인 노출을 주기를 기다리지 않고 바로 보낸다', () => {
        renderHook(() => usePopupTracking({ enabled: true, shownPopupId: 7 }));
        expect(fetchMock, '주기(2초) 전에는 아직 보내지 않는다').not.toHaveBeenCalled();

        window.dispatchEvent(new Event('pagehide'));

        expect(sent()).toEqual([{ popup_id: 7, type: 'impression' }]);
        expect(fetchMock.mock.calls[0][1].keepalive).toBe(true);

        vi.advanceTimersByTime(FLUSH_INTERVAL_MS * 2);
        expect(sent(), '이미 보낸 노출을 다시 보내지 않는다').toHaveLength(1);
    });

    // @scenario case=disabled
    // @effects popup_preview_and_editor_send_nothing
    it('미리보기·편집기(enabled false)는 아무것도 보내지 않는다', () => {
        const { result } = renderHook(() => usePopupTracking({ enabled: false, shownPopupId: 3 }));
        result.current(3);
        vi.advanceTimersByTime(FLUSH_INTERVAL_MS * 2);
        window.dispatchEvent(new Event('pagehide'));

        expect(fetchMock).not.toHaveBeenCalled();
    });
});
