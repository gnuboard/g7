/**
 * 값을 클립보드에 넣는 핸들러.
 *
 * 관리자 게시판 수정 화면의 「피드 주소」 칸이 쓴다. 그 주소는 슬러그에서 만들어지는 값이라
 * 사람이 고쳐 쓰는 것이 아니고(칸은 읽기 전용이다), 하는 일은 하나뿐이다 — **RSS 리더에 붙여
 * 넣는 것.** 그 하나를 하려고 칸의 글을 끝까지 끌어 선택하게 두지 않는다.
 *
 * 이 모듈이 직접 소유한다 — 관리자 레이아웃은 어느 관리자 템플릿으로 그려지고 편집되든 같은
 * 동작을 해야 하므로 특정 템플릿이 등록한 핸들러에 기대지 않는다(`downloadAttachment` 와 같은
 * 이유다). 코어에는 클립보드 핸들러가 없다.
 *
 * `navigator.clipboard` 는 **보안 컨텍스트(HTTPS·localhost)에서만** 쓸 수 있다. 사내망 http 로
 * 관리자를 여는 운영자가 실제로 있으므로, 그 경우 화면 밖 textarea + `document.execCommand('copy')`
 * 로 내려간다. 둘 다 실패하면 **false 를 돌려준다** — 조용히 성공한 척하면 운영자가 빈 클립보드를
 * 붙여넣고, 리더에는 아무 피드도 등록되지 않는다. 성공·실패 안내는 레이아웃이 이 반환값으로 가른다.
 */

/** ActionDispatcher 가 넘기는 액션 객체 중 이 핸들러가 읽는 부분 */
interface CopyToClipboardAction {
    params?: {
        text?: unknown;
    };
}

/**
 * G7Core 초기화 전에도 동작하도록 폴백을 둔 로거.
 *
 * 모듈 최상위가 아니라 **부를 때** 만든다 — 최상위에서 `window` 를 건드리면 브라우저 밖(단위 시험의
 * node 환경 등)에서 이 파일을 불러오는 것만으로 `ReferenceError` 가 난다. 레이아웃 계약 시험이
 * 핸들러 맵을 불러오는 경로가 그렇다.
 *
 * @returns warn·error 를 가진 로거
 */
function getLogger(): { warn: (...args: unknown[]) => void; error: (...args: unknown[]) => void } {
    const core = typeof window === 'undefined' ? undefined : (window as any).G7Core;

    return core?.createLogger?.('Module:sirsoft-board:CopyToClipboard') ?? {
        warn: (...args: unknown[]) => console.warn('[Module:sirsoft-board:CopyToClipboard]', ...args),
        error: (...args: unknown[]) => console.error('[Module:sirsoft-board:CopyToClipboard]', ...args),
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

    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch (e) {
            getLogger().warn('클립보드 API 복사 실패 — 폴백으로 시도합니다:', e);
        }
    }

    return copyWithExecCommand(text);
}
