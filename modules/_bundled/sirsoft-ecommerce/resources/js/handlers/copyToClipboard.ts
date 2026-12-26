/**
 * 값을 클립보드에 넣는 핸들러.
 *
 * 관리자 기획전 목록의 [주소 복사] 가 쓴다. 운영자는 복사한 기획전 주소를 히어로 배너 링크 칸이나
 * 사이트 메뉴의 「주소 직접 입력」 항목에 붙여 넣는다 — 그 하나를 하려고 주소를 손으로 옮겨 적게 두지 않는다.
 *
 * 이 모듈이 직접 소유한다 — 관리자 레이아웃은 어느 관리자 템플릿으로 그려지든 같은 동작을 해야 하므로
 * 특정 템플릿이 등록한 핸들러에 기대지 않는다(게시판 모듈의 같은 이름 핸들러와 같은 이유다). 코어에는
 * 클립보드 핸들러가 없다.
 *
 * `navigator.clipboard` 는 보안 컨텍스트(HTTPS·localhost)에서만 쓸 수 있다. 사내망 http 로 관리자를 여는
 * 운영자를 위해 화면 밖 textarea + `document.execCommand('copy')` 로 내려간다. 둘 다 실패하면 false 를
 * 돌려준다 — 늘 성공 안내를 띄우면 운영자가 빈 클립보드를 붙여 넣는다. 안내는 레이아웃이 이 반환값으로 가른다.
 */

/** ActionDispatcher 가 넘기는 액션 객체 중 이 핸들러가 읽는 부분 */
interface CopyToClipboardAction {
    params?: {
        text?: unknown;
    };
}

/**
 * G7Core 초기화 전에도 동작하도록 폴백을 둔 로거. 부를 때 만든다(브라우저 밖에서 이 파일을 불러와도 깨지지 않게).
 *
 * @returns warn·error 를 가진 로거
 */
function getLogger(): { warn: (...args: unknown[]) => void; error: (...args: unknown[]) => void } {
    const core = typeof window === 'undefined' ? undefined : (window as any).G7Core;

    return core?.createLogger?.('Module:sirsoft-ecommerce:CopyToClipboard') ?? {
        warn: (...args: unknown[]) => console.warn('[Module:sirsoft-ecommerce:CopyToClipboard]', ...args),
        error: (...args: unknown[]) => console.error('[Module:sirsoft-ecommerce:CopyToClipboard]', ...args),
    };
}

/**
 * 보안 컨텍스트가 아닌 환경의 폴백 복사.
 *
 * @param text 복사할 문자열
 * @returns 복사했으면 true, 실패했으면 false
 */
function copyWithExecCommand(text: string): boolean {
    const textarea = document.createElement('textarea');

    textarea.value = text;
    // 화면 밖에 두되 `display:none` 은 쓰지 않는다 — 선택이 불가능해져 복사가 실패한다.
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.top = '-1000px';
    textarea.style.opacity = '0';

    document.body.appendChild(textarea);

    try {
        textarea.select();
        textarea.setSelectionRange(0, textarea.value.length);

        return document.execCommand('copy');
    } catch (e) {
        getLogger().error('클립보드 폴백 복사 실패:', e);

        return false;
    } finally {
        document.body.removeChild(textarea);
    }
}

/**
 * 값을 클립보드에 복사한다.
 *
 * @param action `text`(복사할 값) 파라미터를 실은 액션 객체
 * @param _context 액션 컨텍스트 (미사용)
 * @returns 복사했으면 true, 값이 비었거나 복사하지 못했으면 false
 */
export async function copyToClipboardHandler(
    action?: CopyToClipboardAction,
    _context?: unknown
): Promise<boolean> {
    const text = typeof action?.params?.text === 'string' ? action.params.text : '';

    if (text === '') {
        getLogger().warn('복사할 값이 비어 있습니다');

        return false;
    }

    if (typeof navigator !== 'undefined' && navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch (e) {
            getLogger().warn('클립보드 API 복사 실패 — 폴백으로 시도합니다:', e);
        }
    }

    return copyWithExecCommand(text);
}
