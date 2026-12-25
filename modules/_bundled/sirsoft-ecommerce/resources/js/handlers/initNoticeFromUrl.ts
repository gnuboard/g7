/**
 * initNoticeFromUrl 핸들러
 *
 * URL 쿼리 파라미터(id, mode)를 읽어서 상품정보제공고시 상태를 초기화합니다.
 * 상품정보제공고시 관리 페이지에서 URL로 직접 접근할 때 해당 템플릿을 선택 상태로 표시합니다.
 */

import { fetchPanelItem } from '../utils/fetchPanelItem';
import { watchPanelSelection } from '../utils/panelSelectionGuard';

const logger = ((window as any).G7Core?.createLogger?.('Handler:InitNotice')) ?? {
    log: (...args: unknown[]) => console.log('[Handler:InitNotice]', ...args),
    warn: (...args: unknown[]) => console.warn('[Handler:InitNotice]', ...args),
    error: (...args: unknown[]) => console.error('[Handler:InitNotice]', ...args),
};

function getQueryParam(paramName: string): string | null {
    const urlParams = new URLSearchParams(window.location.search);
    return urlParams.get(paramName);
}

function getDataSource(dataSourceId: string): any {
    const g7Core = (window as any).G7Core;
    return g7Core?.state?.getDataSource?.(dataSourceId);
}

async function waitForDataSource(
    dataSourceId: string,
    dataPath: (ds: any) => any[] | undefined,
    maxAttempts: number = 30,
    interval: number = 100
): Promise<any[] | null> {
    for (let i = 0; i < maxAttempts; i++) {
        const dataSource = getDataSource(dataSourceId);
        const data = dataPath(dataSource);
        if (Array.isArray(data) && data.length > 0) {
            return data;
        }
        await new Promise((resolve) => setTimeout(resolve, interval));
    }
    return null;
}

export async function initNoticeFromUrlHandler(
    _action: any,
    _context?: any
): Promise<void> {
    const g7Core = (window as any).G7Core;

    const idParam = getQueryParam('id');
    const mode = getQueryParam('mode');

    if (!idParam) {
        logger.log('[initNoticeFromUrl] No id parameter in URL');
        return;
    }

    if (!g7Core?.state?.set) {
        logger.warn('[initNoticeFromUrl] G7Core.state.set not available');
        return;
    }

    const selectionMoved = watchPanelSelection();

    // 목록은 응답 본문의 data.data 다(레이아웃 목록 `templates?.data?.data` 와 같은 경로) — `ds.data` 는 목록·쪽 정보를
    // 담은 객체라 배열이 아니어서 기다리다 포기했다(주소 직접 진입·새 탭에서 빈 패널)
    const data = await waitForDataSource('templates', (ds) => ds?.data?.data);

    const templateId = parseInt(idParam, 10);
    // 목록은 첫 쪽만 온다 — 거기 없으면 단건으로 받는다
    const found = data?.find((item: any) => item.id === templateId) ?? (await fetchPanelItem('product-notice-templates', templateId));

    if (!found) {
        logger.warn('[initNoticeFromUrl] Template not found with id:', templateId);
        return;
    }

    // 기다리는 동안 운영자가 다른 항목을 고르거나 등록을 눌렀으면 그 선택을 지킨다
    if (selectionMoved()) {
        return;
    }

    const panelMode = mode === 'edit' ? 'edit' : 'view';

    g7Core.state.set({
        selectedTemplateId: found.id,
        selectedTemplate: found,
        panelMode: panelMode,
    });

    logger.log('[initNoticeFromUrl] Template initialized from URL:', {
        id: templateId,
        mode: panelMode,
    });
}
