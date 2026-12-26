/**
 * initBrandFromUrl 핸들러
 *
 * URL 쿼리 파라미터(id, mode)를 읽어서 브랜드 상태를 초기화합니다.
 * 브랜드 관리 페이지에서 URL로 직접 접근할 때 해당 브랜드를 선택 상태로 표시합니다.
 */

import { fetchPanelItem } from '../utils/fetchPanelItem';
import { watchPanelSelection } from '../utils/panelSelectionGuard';

const logger = ((window as any).G7Core?.createLogger?.('Handler:InitBrand')) ?? {
    log: (...args: unknown[]) => console.log('[Handler:InitBrand]', ...args),
    warn: (...args: unknown[]) => console.warn('[Handler:InitBrand]', ...args),
    error: (...args: unknown[]) => console.error('[Handler:InitBrand]', ...args),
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

export async function initBrandFromUrlHandler(
    _action: any,
    _context?: any
): Promise<void> {
    const g7Core = (window as any).G7Core;

    const idParam = getQueryParam('id');
    const mode = getQueryParam('mode');

    if (!idParam) {
        logger.log('[initBrandFromUrl] No id parameter in URL');
        return;
    }

    if (!g7Core?.state?.set) {
        logger.warn('[initBrandFromUrl] G7Core.state.set not available');
        return;
    }

    const selectionMoved = watchPanelSelection();

    const data = await waitForDataSource('brands', (ds) => ds?.data?.data);

    const brandId = parseInt(idParam, 10);
    // 목록은 첫 쪽만 온다 — 거기 없으면 단건으로 받는다
    const found = data?.find((item: any) => item.id === brandId) ?? (await fetchPanelItem('brands', brandId));

    if (!found) {
        logger.warn('[initBrandFromUrl] Brand not found with id:', brandId);
        return;
    }

    // 기다리는 동안 운영자가 다른 항목을 고르거나 등록을 눌렀으면 그 선택을 지킨다
    if (selectionMoved()) {
        return;
    }

    const panelMode = mode === 'edit' ? 'edit' : 'view';

    g7Core.state.set({
        selectedBrandId: found.id,
        selectedBrand: found,
        panelMode: panelMode,
    });

    logger.log('[initBrandFromUrl] Brand initialized from URL:', {
        id: brandId,
        mode: panelMode,
    });
}
