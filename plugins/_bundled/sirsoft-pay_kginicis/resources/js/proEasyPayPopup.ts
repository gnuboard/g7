import {
    handleStandardPaymentWindowClosed,
    isProPaymentWindowOrigin,
    markStandardPaymentCompletionStarted,
} from './paymentCloseMessageListener';

type SdkMethod = (...args: any[]) => unknown;
type CloseCallback = ((data: { P_STATUS?: string }) => unknown) | null;

interface ProPopupSdk {
    createPopup: SdkMethod;
    viewOff: SdkMethod;
    closeCallback: CloseCallback;
}

export interface ProEasyPayPopupAttempt {
    attach: (sdk: ProPopupSdk) => boolean;
    dispose: () => void;
}

// 서명·SDK 로딩을 기다리는 동안도 한 시도만 허용한다.
let activeAttempt: ProEasyPayPopupAttempt | null = null;

/**
 * PC PRO 간편결제의 닫힘·차단을 기존 주문서 닫힘 처리에 연결합니다.
 *
 * 실제 SDK의 createPopup은 동기 POPUP_FAIL 콜백을 제공하지만, 창을 닫으면 인자 없는 viewOff만
 * 호출한다. 콜백을 생성 함수 동안에만 연결해야 SDK의 기본 result 폼 제출이 그대로 작동한다.
 * SDK 자체나 window.open을 다시 로드·교체하지 않으며 시도가 끝나면 원래 메서드를 복구한다.
 *
 * @param orderNumber 결과 메시지를 대조할 주문번호
 * @param onBlocked 구매자에게 팝업 허용·재시도 안내를 표시하는 함수
 * @returns 새 시도. 이미 진행 중이면 null
 */
export function beginProEasyPayPopupAttempt(
    orderNumber: string,
    onBlocked: () => void,
): ProEasyPayPopupAttempt | null {
    if (activeAttempt) return null;

    let settled = false;
    let creating = false;
    let closedWhileCreating = false;
    let restoreSdk = (): void => {};

    const dispose = (): void => {
        if (settled) return;
        settled = true;
        restoreSdk();
        window.removeEventListener('message', onResult, true);
        window.removeEventListener('pagehide', onPageHide);
        if (activeAttempt === attempt) activeAttempt = null;
    };

    const finish = (outcome: 'closed' | 'blocked' | 'complete'): void => {
        if (settled) return;
        dispose();
        if (outcome === 'complete') {
            // SDK가 이미 인증 결과를 넘긴 시도는 뒤따르는 팝업 닫힘으로 실패 처리하면 안 된다.
            markStandardPaymentCompletionStarted();
            return;
        }
        handleStandardPaymentWindowClosed(outcome === 'blocked' ? 'inicis-pro-popup-blocked' : 'inicis-pro-close');
        if (outcome === 'blocked') onBlocked();
    };

    const onResult = (event: MessageEvent): void => {
        if (!isProPaymentWindowOrigin(event.origin) || event.data?.childData !== 'result') return;
        try {
            if (typeof event.data.form !== 'string' || JSON.parse(event.data.form)?.P_OID !== orderNumber) return;
        } catch {
            return;
        }
        // capture 단계에서 완료를 표시한다. 결과 폼은 SDK의 기존 message 리스너가 한 번 제출한다.
        finish('complete');
    };
    const onPageHide = (): void => finish('complete');

    const attach = (sdk: ProPopupSdk): boolean => {
        if (settled) return false;
        if (typeof sdk?.createPopup !== 'function' || typeof sdk?.viewOff !== 'function') {
            throw new Error('INIpay PRO popup lifecycle unavailable');
        }
        const originalCreate = sdk.createPopup;
        const originalOff = sdk.viewOff;

        const viewOff: SdkMethod = function (this: ProPopupSdk, ...args) {
            try {
                return originalOff.apply(this, args);
            } finally {
                if (creating) closedWhileCreating = true;
                else finish('closed');
            }
        };

        const createPopup: SdkMethod = function (this: ProPopupSdk, ...args) {
            const previousCallback = sdk.closeCallback;
            let blocked = false;
            creating = true;
            closedWhileCreating = false;
            sdk.closeCallback = (data) => {
                if (data?.P_STATUS === 'POPUP_FAIL') blocked = true;
                else previousCallback?.(data);
            };
            try {
                return originalCreate.apply(this, args);
            } finally {
                creating = false;
                sdk.closeCallback = previousCallback;
                if (blocked) {
                    try {
                        // 첫 생성 차단에서는 SDK가 viewOff하지 않으므로 남은 모달도 정리한다.
                        if (!closedWhileCreating) originalOff.call(sdk);
                    } finally {
                        finish('blocked');
                    }
                } else if (closedWhileCreating) {
                    finish('closed');
                }
            }
        };

        restoreSdk = (): void => {
            if (sdk.createPopup === createPopup) sdk.createPopup = originalCreate;
            if (sdk.viewOff === viewOff) sdk.viewOff = originalOff;
        };
        sdk.createPopup = createPopup;
        sdk.viewOff = viewOff;
        window.addEventListener('message', onResult, true);
        return true;
    };

    const attempt = { attach, dispose };
    activeAttempt = attempt;
    window.addEventListener('pagehide', onPageHide);
    return attempt;
}
