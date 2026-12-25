// e2e:allow ⑫⑬ 보안 수정 — 클라이언트 지정 업로드 권한 쿼리(죽은 배선) 제거만 수행. 업로드 동작·UI 불변(서버 admin 게이트 유지), 사용자 시나리오 변화 없음.
/**
 * CKEditor5 초기화 핸들러
 *
 * 컴포넌트 마운트 시 CKEditor5 인스턴스를 생성합니다.
 * 다국어(multilingual) 모드: locale별 탭 + 인스턴스 생성
 * 단일 모드: 단일 인스턴스 생성
 */

import { editorInstances, isSyncSuppressed, registerExternalSync, stopExternalSyncs } from './editorInstances';
import { attachExternalContentSync } from './externalContentSync';
import {
    CKEDITOR5_CSS_ID,
    ckeditorCssUrl,
    ckeditorTranslationUrl,
} from './ckeditorAssets';
import { ensureCkeditorGlobal } from './ckeditorGlobal';
import { EditingViewCssomStyle } from './editingViewStyle';
import { buildLocaleTabContent } from './localeLabel';
import { notifyEditorAssetFailure } from './editorFailureNotice';
import { attachReadOnlySync, readOnlyFromContainer } from './readOnlySync';
import { createG7UploadAdapterPlugin, UPLOAD_IMAGE_TYPES } from './uploadAdapter';
import { createMediaUploadButtonsPlugin, enabledMediaButtons, MEDIA_BUTTON_NAMES } from './mediaUploadButtons';
import {
    getTextareaFallbackValues,
    removeTextareaFallback,
    renderTextareaFallback,
} from './textareaFallback';
import { apiUrl, routePath } from '../apiUrl';
import { resolvePlaceholder } from './resolvePlaceholder';

/**
 * 편집기 최소 높이를 거는 컨테이너 속성·CSS 변수 — 규칙은 {@link LIBRARY_CSS}(라이브러리 DOM 보정 규칙) 4절에 있다.
 *
 * 이 플러그인이 이름을 정하는 클래스(다국어 탭·아이콘·미리보기, `ckeditor-*`)의 규칙은 플러그인 CSS 파일
 * (`resources/css/main.css` → 빌드 산출물 `dist/css/plugin.css`)에, CKEditor 라이브러리 DOM(`.ck-*`)을 꾸미는 규칙은
 * {@link LIBRARY_CSS} 를 코어 `G7Core.style.setRules` 로 싣는다. 여기서 `<style>` 요소나 `style="…"` 문자열을 만들지
 * 않는다 — 엄격한 스타일 정책(`style-src 'self'; style-src-attr 'none'`)에서 둘 다 막힌다. 실행 중에 정해지는 값은
 * `el.style.x = …`·`el.style.setProperty()` 로 싣는다.
 */
export const MIN_HEIGHT_ATTR = 'data-ckeditor5-min-height';
export const MIN_HEIGHT_VAR = '--ckeditor5-min-height';

/** 미디어 미리보기 상자·플레이어 클래스 — 규칙은 `resources/css/main.css` */
export const EMBED_PREVIEW_CLASS = 'ckeditor-embed-preview';
export const EMBED_PREVIEW_FRAME_CLASS = 'ckeditor-embed-preview__frame';

/** CKEditor 전역 객체 타입 (CDN UMD 빌드 — window.CKEDITOR) */
interface CKEditorGlobal {
    ClassicEditor: any;
    Essentials: any;
    Bold: any;
    Italic: any;
    Underline: any;
    Strikethrough: any;
    Link: any;
    Paragraph: any;
    Heading: any;
    BlockQuote: any;
    List: any;
    Alignment: any;
    Table: any;
    TableToolbar: any;
    TableProperties: any;
    TableCellProperties: any;
    Image: any;
    ImageUpload: any;
    ImageResize: any;
    ImageStyle: any;
    ImageCaption: any;
    ImageToolbar: any;
    MediaEmbed: any;
    HorizontalLine: any;
    Indent: any;
    IndentBlock: any;
    CodeBlock: any;
    SourceEditing: any;
    FontSize: any;
    FontColor: any;
    FontBackgroundColor: any;
    PasteFromOffice: any;
    GeneralHtmlSupport: any;
}

/** initEditor 파라미터 타입 */
interface InitEditorParams {
    name?: string;
    content?: string;
    multilingual?: boolean | string;
    placeholder?: string;
    readOnly?: boolean | string;
    imageUpload?: boolean | string;
    /**
     * 본문 미디어 업로드 계약 (코어 `ContentMediaUploadTarget`). 화면(확장 레이아웃)이 자기 업로드 주소·정책을 넘긴다.
     * 있으면 이 계약으로 올리고 업로드 단추도 계약 정책으로 정한다. 없으면(null·복제 템플릿) 종전 규칙 — 관리자만 이 플러그인
     * 자체 업로드다. 객체 또는 JSON 문자열.
     */
    mediaUpload?: unknown;
    height?: number | string;
    toolbar?: string;
    /**
     * 이 편집기의 입력을 "폼이 변경됨"(`_local.hasChanges`)으로 칠지 여부. 기본 `true`.
     *
     * 저장 대상이 아닌 편집기(설정 화면의 미리보기 등)는 `false` 로 선언한다. 그러지 않으면
     * 운영자가 시험 삼아 미리보기에만 글자를 쳐도 [저장] 버튼이 켜져, 바뀐 것이 없는데
     * 바뀐 것처럼 보인다. 어느 편집기가 저장 대상인지는 **레이아웃이 안다** — 그래서
     * 핸들러가 필드명을 알아보는 대신 선언으로 받는다.
     */
    trackChanges?: boolean | string;
    /**
     * 편집 결과를 어느 상태 저장소에 쓸지. 기본 `local`.
     *
     * 이 편집기는 원래 `_local.form.{name}` 한 자리에만 썼다. 그래서 상태를 `_global` 에
     * 두는 화면(알림 템플릿 편집 모달)에 슬롯만 갈아끼우면 **타이핑은 되는데 저장 payload 가
     * 빈다** — 오류도 경고도 없다. 기존 5곳(게시판·상품·페이지)의 동작을 바꾸지 않기 위해
     * 기본값은 종전 그대로다.
     */
    writeScope?: 'local' | 'global' | string;
    /**
     * 쓰기 경로(점 표기). 기본 `form.{name}`.
     *
     * 다국어 편집기는 여기에 `.{locale}` 이 덧붙는다 — 단일 편집기는 경로를 그대로 쓴다
     * (모달이 활성 언어까지 포함한 경로를 넘긴다).
     */
    writePath?: string;
}

/** 편집 결과를 쓸 상태 위치 */
interface EditorWriteTarget {
    scope: 'local' | 'global';
    path: string;
}

/** 툴바 프리셋 */
const TOOLBAR_PRESETS: Record<string, string[]> = {
    minimal: [
        'bold', 'italic', 'underline', '|',
        'link', 'uploadImage', '|',
        'undo', 'redo',
    ],
    standard: [
        'heading', '|',
        'bold', 'italic', 'underline', 'strikethrough', '|',
        'alignment', '|',
        'link', 'blockQuote', '|',
        'bulletedList', 'numberedList', 'indent', 'outdent', '|',
        'insertTable', 'uploadImage', '|',
        'undo', 'redo',
    ],
    full: [
        'heading', '|',
        'fontSize', 'fontColor', 'fontBackgroundColor', '|',
        'bold', 'italic', 'underline', 'strikethrough', '|',
        'alignment', '|',
        'link', 'blockQuote', 'insertTable', 'uploadImage', 'mediaEmbed', 'horizontalLine', '|',
        'bulletedList', 'numberedList', 'indent', 'outdent', '|',
        'codeBlock', 'sourceEditing', '|',
        'undo', 'redo',
    ],
};

/**
 * CKEditor5 번역 스크립트를 동적으로 로드합니다.
 * 영어(en)는 기본 내장이므로 로드하지 않습니다.
 *
 * 번역 실패는 **정상적인 열화**다 — UI 가 영어로 뜰 뿐 에디터는 동작한다. 그래서
 * 실패해도 resolve 하지만, 종전처럼 조용히 넘기지는 않는다(로그조차 없었다).
 *
 * @param locale 로케일 코드
 * @return Promise<void> 로드 시도 완료 시 resolve (실패해도 resolve)
 */
function loadCkeditorTranslations(locale: string): Promise<void> {
    if (locale === 'en') return Promise.resolve();
    const id = `ckeditor5-translations-${locale}`;
    if (document.getElementById(id)) return Promise.resolve();

    const loadScript = (window as any)?.G7Core?.asset?.loadScript;

    return new Promise((resolve) => {
        let url: string;

        try {
            url = ckeditorTranslationUrl(locale);
        } catch (error) {
            console.warn('[ckeditor5] 번역 URL 을 만들지 못했습니다 (영어로 동작):', error);
            resolve();

            return;
        }

        if (typeof loadScript === 'function') {
            loadScript(url, { id }, { label: `ckeditor5 translations: ${locale}`, retries: 1 })
                .catch((error: unknown) => {
                    console.warn(`[ckeditor5] 번역 로드 실패 (${locale}) — 영어로 동작합니다:`, error);
                })
                .then(() => resolve());

            return;
        }

        const script = document.createElement('script');
        script.id = id;
        script.src = url;
        script.onload = () => resolve();
        script.onerror = () => {
            console.warn(`[ckeditor5] 번역 로드 실패 (${locale}) — 영어로 동작합니다.`);
            resolve();
        };
        document.head.appendChild(script);
    });
}

/**
 * CKEditor5 CSS를 동적으로 로드합니다.
 * 이미 로드된 경우 중복 삽입하지 않습니다.
 *
 * 종전에는 `onerror` 자체가 없어 CSS 실패가 완전히 무음이었다 — 툴바·편집 영역의
 * 스타일이 통째로 빠진 화면이 오류 없이 남았다. 이제 재시도하고, 끝내 실패하면
 * 코어 안내 배너로 표면화한다.
 *
 * @return Promise<void> 로드 시도 완료 시 resolve (실패해도 resolve — 에디터 자체는 동작)
 */
async function loadCkeditorCss(): Promise<void> {
    if (document.getElementById(CKEDITOR5_CSS_ID)) {
        return;
    }

    const loadStylesheet = (window as any)?.G7Core?.asset?.loadStylesheet;

    let url: string;

    try {
        url = ckeditorCssUrl();
    } catch (error) {
        console.warn('[ckeditor5] CSS URL 을 만들지 못했습니다:', error);

        return;
    }

    if (typeof loadStylesheet !== 'function') {
        const link = document.createElement('link');
        link.id = CKEDITOR5_CSS_ID;
        link.rel = 'stylesheet';
        link.href = url;
        document.head.appendChild(link);

        return;
    }

    try {
        await loadStylesheet(url, { id: CKEDITOR5_CSS_ID }, { label: 'ckeditor5 CSS' });
    } catch (error) {
        console.warn('[ckeditor5] CSS 로드 실패:', error);
        notifyEditorAssetFailure('ckeditor5-css', t('editor.asset.style_label', '편집기 스타일'), () => loadCkeditorCss());
    }
}

/**
 * 폴백 상태에서 편집기 초기화를 다시 시도합니다.
 *
 * 성공하면 폴백에 입력해 둔 내용을 편집기로 승계한다 — 재시도가 사용자의 작성물을
 * 지워버리면 [다시 시도] 버튼은 누를 수 없는 버튼이 된다.
 *
 * @param action 원래 액션 정의
 * @param context 원래 컨텍스트
 * @param container 편집기 컨테이너
 * @param multilingual 다국어 모드 여부
 * @param name 폼 필드명
 * @return Promise<void>
 * @throws Error 재시도 후에도 편집기를 세우지 못한 경우 (배너가 유지된다)
 */
async function retryEditorInit(
    action: { params?: InitEditorParams; [key: string]: any },
    context: unknown,
    container: HTMLElement,
    multilingual: boolean,
    name: string
): Promise<void> {
    const carried = getTextareaFallbackValues(container);

    if (!(await ensureCkeditorGlobal())) {
        throw new Error('[sirsoft-ckeditor5] 편집기 본체를 여전히 불러올 수 없습니다.');
    }

    removeTextareaFallback(container);

    // 승계할 내용을 액션 파라미터에 실어 초기화가 그 값을 초기 콘텐츠로 쓰게 한다
    const retryAction = {
        ...action,
        params: {
            ...(action.params ?? {}),
            content: multilingual
                ? (carried as Record<string, string> | null) ?? {}
                : ((carried as string | null) ?? ''),
        },
    };

    await initEditorHandler(retryAction as any, context);

    if (!name) {
        return;
    }

    // 폴백이 남긴 `_mode: 'text'` 를 편집기 계약으로 되돌린다
    const G7Core = (window as any).G7Core;
    G7Core?.state?.setLocal?.({ [`form.${name}_mode`]: 'html' });
}

/**
 * 번역 문자열을 얻습니다.
 *
 * 배너 문구를 한국어로 박아 두면 다른 로케일에서 그 문구만 한국어로 남는다 — 실패를
 * 알리는 화면이 정작 읽히지 않는 상태가 된다.
 *
 * @param key 번역 키 (플러그인 네임스페이스 이하)
 * @param fallback 번역 엔진 부재 시 사용할 문구
 * @return string 번역된 문자열
 */
function t(key: string, fallback: string): string {
    const translate = (window as any)?.G7Core?.t;

    if (typeof translate !== 'function') {
        return fallback;
    }

    const full = `sirsoft-ckeditor5.${key}`;
    const result = translate(full);

    return typeof result === 'string' && result !== full ? result : fallback;
}

/**
 * CKEditor 라이브러리 DOM(`.ck-*`·`.ck-content`) 보정 규칙 — 본문·편집 영역 공통 보정, 읽기 화면 보정, 편집기 다크 모드,
 * 편집기 최소 높이.
 *
 * 라이브러리가 정한 클래스라 플러그인 CSS 파일(`resources/css/main.css`)에 둘 수 없다 — 확장 CSS 는 자기 이름공간
 * (`ckeditor-*`·`ckeditor:*`) 선택자만 싣는다(감사 룰 `extension-css-namespace`). 그렇다고 `<style>` 요소로 실으면
 * 엄격한 스타일 정책(`style-src 'self'; style-src-attr 'none'`)에서 막히므로, 코어 `G7Core.style.setRules`(생성형
 * 스타일시트 `document.adoptedStyleSheets` — 이 정책에 걸리지 않는다)로 싣는다.
 *
 * - 생성형 시트는 문서의 스타일시트들 뒤에 적용된다. 편집기·본문이 뜰 때 뒤늦게 실리는 동봉 CKEditor CSS 와 같은
 *   우선순위여도 이 규칙이 이기고, `:root ` 접두는 그 위에 한 단계를 더 얹는다.
 * - 다크 규칙은 중립 표식 `html[data-g7-color-scheme="dark"]` 로 스코프한다 — 관측자 없이 전환을 따라간다. CKEditor
 *   변수는 동봉 CSS 가 `:root` 에 선언하므로 요소 + 속성이어야 이긴다.
 * - 「읽기 화면 전용」 규칙은 `:where(:not(.ck-editor__editable))` 로 편집 영역을 뺀다.
 * - 본문의 사용자 서식(`style` 속성)을 고르는 `[style*="float"]` 선택자는 그대로 쓴다 — 서식을 `el.style.cssText`
 *   로 입혀도 `style` 속성으로 비치므로 매칭된다.
 */
export const LIBRARY_STYLE_KEY = 'sirsoft-ckeditor5-library';

/** {@link LIBRARY_STYLE_KEY} 로 싣는 규칙 본문 */
export const LIBRARY_CSS = `
/* ==========================================================================
 * 1. 본문·편집 영역 공통 보정 (라이트)
 * ========================================================================== */

/* 표 너비 인라인 스타일 무력화 - 컨테이너에 맞게 100% (prose 와의 충돌 방지) */
:root .ck-content figure.table { width: 100%; }
:root .ck-content figure.table table { width: 100%; }
/* 표 tr 배경색 초기화 */
:root .ck-content table tr { background-color: unset; }
/* 표 col 절대 px 너비 무력화 - 컨테이너에 맞게 비율로 */
:root .ck-content table col { width: auto !important; }

/* 표 정렬 보정: CKEditor5 기본 CSS 의 margin-left:auto 를 float 으로 덮어씀 */
:root .ck-content figure.table[style*="float:left"],
:root .ck-content figure.table[style*="float: left"] {
    margin-left: 0 !important;
    margin-right: 1em !important;
}
:root .ck-content figure.table[style*="float:right"],
:root .ck-content figure.table[style*="float: right"] {
    margin-left: 1em !important;
    margin-right: 0 !important;
}

/* 이미지 캡션 - 라이트 모드 */
:root .ck-content .image > figcaption {
    background-color: #f3f4f6;
    color: #374151;
    font-size: 0.875em;
    padding: 4px 8px;
    text-align: center;
}

/* 목록 마커 및 들여쓰기 복원 (Tailwind preflight reset 대응) */
:root .ck.ck-editor__editable ul,
:root .ck-content ul {
    list-style-type: disc;
    padding-left: 2em;
}
:root .ck.ck-editor__editable ol,
:root .ck-content ol {
    list-style-type: decimal;
    padding-left: 2em;
}
:root .ck.ck-editor__editable ul ul,
:root .ck-content ul ul {
    list-style-type: circle;
    padding-left: 2em;
}
:root .ck.ck-editor__editable ul ul ul,
:root .ck-content ul ul ul {
    list-style-type: square;
    padding-left: 2em;
}
:root .ck.ck-editor__editable ol ol,
:root .ck-content ol ol {
    list-style-type: lower-alpha;
    padding-left: 2em;
}
:root .ck.ck-editor__editable ol ol ol,
:root .ck-content ol ol ol {
    list-style-type: lower-roman;
    padding-left: 2em;
}

/* ==========================================================================
 * 2. 읽기 화면(방문자가 보는 본문) 전용 보정 — 편집 영역에는 걸지 않는다
 * ========================================================================== */

/* figure.table 전체 너비 - prose 와의 충돌 방지 */
:root .ck-content:where(:not(.ck-editor__editable)) figure.table { display: table; margin: 1em 0; }

/* 이미지 인라인/정렬 - Tailwind preflight img:block 대응 */
:root .ck-content:where(:not(.ck-editor__editable)) img { display: inline; margin: 0; max-width: 100%; }
:root .ck-content:where(:not(.ck-editor__editable)) p:has(img) { line-height: 0; }
:root .ck-content:where(:not(.ck-editor__editable)) p:has(img[style*="float"]) { overflow: hidden; }

/* 이미지 캡션 - 다크 모드 (동봉 CSS 미지원) */
html[data-g7-color-scheme="dark"] .ck-content:where(:not(.ck-editor__editable)) .image > figcaption { color: hsl(0, 0%, 80%); background-color: hsl(0, 0%, 15%); }

/* 표 - 다크 모드 (동봉 CSS 미지원) */
html[data-g7-color-scheme="dark"] .ck-content:where(:not(.ck-editor__editable)) figure.table table { border-color: hsl(0, 0%, 35%); }
html[data-g7-color-scheme="dark"] .ck-content:where(:not(.ck-editor__editable)) figure.table table tr { background-color: unset; }
html[data-g7-color-scheme="dark"] .ck-content:where(:not(.ck-editor__editable)) figure.table table td,
html[data-g7-color-scheme="dark"] .ck-content:where(:not(.ck-editor__editable)) figure.table table th { border-color: hsl(0, 0%, 30%); color: hsl(0, 0%, 90%); background-color: unset; }
html[data-g7-color-scheme="dark"] .ck-content:where(:not(.ck-editor__editable)) figure.table table th { background-color: hsl(215, 20%, 25%); }

/* ==========================================================================
 * 3. 편집기 다크 모드 — CKEditor 변수와 UI 색 덮어쓰기
 * ========================================================================== */

/* CSS 변수 — 동봉 CSS 의 :root 선언을 이기도록 html[data-g7-color-scheme="dark"] */
html[data-g7-color-scheme="dark"] {
    --ck-color-base-foreground: #1f2937;
    --ck-color-base-background: #1f2937;
    --ck-color-base-border: #374151;
    --ck-color-text: #f3f4f6;
    --ck-color-toolbar-background: #111827;
    --ck-color-toolbar-border: #374151;
    --ck-color-button-default-background: transparent;
    --ck-color-button-default-hover-background: #374151;
    --ck-color-button-default-active-background: #4b5563;
    --ck-color-button-on-background: #374151;
    --ck-color-button-on-hover-background: #4b5563;
    --ck-color-focus-border: #3b82f6;
    --ck-color-input-background: #1f2937;
    --ck-color-input-text: #f3f4f6;
    --ck-color-input-border: #374151;
    --ck-color-panel-background: #1f2937;
    --ck-color-panel-border: #374151;
    --ck-color-list-button-hover-background: #374151;
    --ck-color-list-button-on-background: #3b82f6;
    --ck-color-list-button-on-color: #f3f4f6;
    --ck-color-list-button-on-hover-background: #4b5563;
    --ck-color-labeled-field-label-background: #1f2937;
    --ck-color-link-default: #60a5fa;
    --ck-color-link-selected-background: rgba(96, 165, 250, 0.1);
    --ck-color-table-focused-cell-background: rgba(59, 130, 246, 0.1);
}
/* 에디터 본문 */
html[data-g7-color-scheme="dark"] .ck.ck-editor__editable_inline {
    background-color: #1f2937 !important;
    color: #f3f4f6 !important;
    border-color: #374151 !important;
}
/* 메인 툴바 */
html[data-g7-color-scheme="dark"] .ck.ck-toolbar {
    background-color: #111827 !important;
    border-color: #374151 !important;
}
/* 모든 버튼 텍스트 */
html[data-g7-color-scheme="dark"] .ck.ck-button,
html[data-g7-color-scheme="dark"] .ck.ck-button .ck-button__label {
    color: #f3f4f6 !important;
}
/* 모든 SVG 아이콘 (툴바, 드롭다운 화살표 포함) */
html[data-g7-color-scheme="dark"] .ck.ck-icon,
html[data-g7-color-scheme="dark"] .ck .ck-icon,
html[data-g7-color-scheme="dark"] .ck.ck-button .ck-icon,
html[data-g7-color-scheme="dark"] .ck.ck-dropdown__arrow {
    color: #f3f4f6 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-button:hover,
html[data-g7-color-scheme="dark"] .ck.ck-button.ck-on {
    background-color: #374151 !important;
}
/* 툴팁 (호버 시 버튼 설명) */
html[data-g7-color-scheme="dark"] .ck.ck-tooltip .ck-tooltip__text {
    background-color: #1f2937 !important;
    color: #f3f4f6 !important;
}
/* 드롭다운 패널 / 리스트 / balloon 팝업 공통 */
html[data-g7-color-scheme="dark"] .ck.ck-dropdown__panel,
html[data-g7-color-scheme="dark"] .ck.ck-list,
html[data-g7-color-scheme="dark"] .ck.ck-balloon-panel {
    background-color: #1f2937 !important;
    border-color: #374151 !important;
}
/* 리스트 아이템 */
html[data-g7-color-scheme="dark"] .ck.ck-list__item .ck-button,
html[data-g7-color-scheme="dark"] .ck.ck-list__item .ck-button .ck-button__label {
    color: #f3f4f6 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-list__item .ck-button:hover {
    background-color: #374151 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-list__item .ck-button.ck-disabled .ck-button__label {
    color: #6b7280 !important;
}
/* 링크 팝업 / form */
html[data-g7-color-scheme="dark"] .ck.ck-link-form,
html[data-g7-color-scheme="dark"] .ck.ck-link-actions {
    background-color: #1f2937 !important;
    border-color: #374151 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-input-text {
    background-color: #111827 !important;
    color: #f3f4f6 !important;
    border-color: #374151 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-labeled-field-view__label {
    background-color: #1f2937 !important;
    color: #9ca3af !important;
}
/* 테이블 속성/셀 속성 폼 */
html[data-g7-color-scheme="dark"] .ck.ck-table-form,
html[data-g7-color-scheme="dark"] .ck.ck-table-cell-properties-form,
html[data-g7-color-scheme="dark"] .ck.ck-table-properties-form {
    background-color: #1f2937 !important;
    border-color: #374151 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-table-form .ck-label,
html[data-g7-color-scheme="dark"] .ck.ck-table-cell-properties-form .ck-label,
html[data-g7-color-scheme="dark"] .ck.ck-table-properties-form .ck-label {
    color: #d1d5db !important;
}
/* 색상 선택 패널 */
html[data-g7-color-scheme="dark"] .ck.ck-color-table,
html[data-g7-color-scheme="dark"] .ck.ck-color-grid {
    background-color: #1f2937 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-color-table .ck-color-table__remove-color,
html[data-g7-color-scheme="dark"] .ck.ck-color-table .ck-color-table__remove-color .ck-button__label {
    color: #f3f4f6 !important;
}
/* 헤딩/폰트 드롭다운 라벨 */
html[data-g7-color-scheme="dark"] .ck.ck-heading_paragraph,
html[data-g7-color-scheme="dark"] .ck.ck-heading_heading1,
html[data-g7-color-scheme="dark"] .ck.ck-heading_heading2,
html[data-g7-color-scheme="dark"] .ck.ck-heading_heading3 {
    color: #f3f4f6 !important;
}
/* 이미지 선택 시 balloon toolbar (floating) */
html[data-g7-color-scheme="dark"] .ck.ck-toolbar_floating {
    background-color: #111827 !important;
    border-color: #374151 !important;
}
/* 이미지 정렬 툴바 아이콘 */
html[data-g7-color-scheme="dark"] .ck.ck-toolbar .ck-button .ck-icon {
    color: #f3f4f6 !important;
}
/* 이미지 리사이즈 드롭다운 버튼 라벨 (25%, 50% 등) */
html[data-g7-color-scheme="dark"] .ck.ck-dropdown .ck-button__label {
    color: #f3f4f6 !important;
}
/* 이미지 리사이즈 드롭다운 내 선택 리스트 */
html[data-g7-color-scheme="dark"] .ck.ck-resize-image-form,
html[data-g7-color-scheme="dark"] .ck.ck-image-resize-form {
    background-color: #1f2937 !important;
    border-color: #374151 !important;
    color: #f3f4f6 !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-resize-image-form .ck-label,
html[data-g7-color-scheme="dark"] .ck.ck-image-resize-form .ck-label {
    color: #d1d5db !important;
}
html[data-g7-color-scheme="dark"] .ck.ck-resize-image-form .ck-input-text,
html[data-g7-color-scheme="dark"] .ck.ck-image-resize-form .ck-input-text {
    background-color: #111827 !important;
    color: #f3f4f6 !important;
    border-color: #374151 !important;
}

/*
 * 편집 영역 안 본문 — 읽기 화면의 다크 규칙(2절)을 덮지 않도록 편집 영역(.ck-editor__editable)으로 좁힌다.
 * 종전에는 편집기를 한 번 띄우면 이 규칙들이 읽기 화면에도 남았다.
 */
/* 이미지 캡션 */
html[data-g7-color-scheme="dark"] .ck-content.ck-editor__editable .image > figcaption {
    background-color: #374151 !important;
    color: #d1d5db !important;
}
/* 이미지 리사이즈 핸들 */
html[data-g7-color-scheme="dark"] .ck-content.ck-editor__editable .image.ck-widget_selected .ck-widget__resizer__handle {
    background-color: #3b82f6 !important;
    border-color: #1d4ed8 !important;
}
/* 표 안 에디터 내용 (다크 배경) */
html[data-g7-color-scheme="dark"] .ck-content.ck-editor__editable table tr {
    background-color: unset;
}
html[data-g7-color-scheme="dark"] .ck-content.ck-editor__editable table td,
html[data-g7-color-scheme="dark"] .ck-content.ck-editor__editable table th {
    border-color: #4b5563;
    color: #f3f4f6 !important;
}
/* 목록 마커 색상 - 다크모드 */
html[data-g7-color-scheme="dark"] .ck.ck-editor__editable ul,
html[data-g7-color-scheme="dark"] .ck.ck-editor__editable ol {
    color: #f3f4f6;
}
html[data-g7-color-scheme="dark"] .ck.ck-editor__editable li::marker {
    color: #d1d5db;
}

/* ==========================================================================
 * 4. 편집기 최소 높이 — 값은 핸들러가 컨테이너에 CSS 변수로 싣는다
 * ========================================================================== */

/*
 * 편집 영역의 인라인 스타일은 포커스 때 CKEditor 가 다시 쓰므로 규칙으로 강제한다.
 * 핸들러는 컨테이너에 data-ckeditor5-min-height 속성과 --ckeditor5-min-height 변수만 단다.
 */
[data-ckeditor5-min-height] .ck-editor__editable {
    min-height: var(--ckeditor5-min-height) !important;
}
`;

/**
 * 라이브러리 DOM 보정 규칙을 문서에 싣습니다. 이미 실렸으면 다시 싣지 않습니다(같은 key 는 교체되므로 한 벌만 남는다).
 * 코어 API 가 없으면(옛 코어·대역 환경) 아무것도 하지 않습니다 — `<style>` 요소로 되돌아가지 않습니다.
 *
 * @returns 반환값 없음
 */
export function applyLibraryStyles(): void {
    const style = (window as any)?.G7Core?.style;
    if (typeof style?.setRules !== 'function') {
        return;
    }
    if (typeof style.has === 'function' && style.has(LIBRARY_STYLE_KEY)) {
        return;
    }
    style.setRules(LIBRARY_STYLE_KEY, LIBRARY_CSS);
}

/**
 * 지원 locale 목록을 반환합니다.
 * localStorage의 g7_locale 값과 서버 설정을 활용합니다.
 */
function getSupportedLocales(): string[] {
    const G7Core = (window as any).G7Core;
    if (G7Core?.locale?.supported) {
        return G7Core.locale.supported();
    }
    // 폴백: 현재 locale만 사용
    const currentLocale = localStorage.getItem('g7_locale') || 'ko';
    return [currentLocale];
}

/**
 * 현재 locale을 반환합니다.
 * G7Core.locale.current() 우선, 폴백으로 localStorage 사용.
 */
function getCurrentLocale(): string {
    const G7Core = (window as any).G7Core;
    return G7Core?.locale?.current?.() ?? localStorage.getItem('g7_locale') ?? 'ko';
}

/**
 * CKEditor 플러그인 목록을 toolbar 타입에 따라 반환합니다.
 */
function getPlugins(CKEDITOR: CKEditorGlobal, toolbarType: string, withImageUpload: boolean, withMediaEmbed = false): any[] {
    const base = [
        CKEDITOR.Essentials,
        CKEDITOR.Bold,
        CKEDITOR.Italic,
        CKEDITOR.Underline,
        CKEDITOR.Strikethrough,
        CKEDITOR.Link,
        CKEDITOR.Paragraph,
        CKEDITOR.Heading,
        CKEDITOR.BlockQuote,
        CKEDITOR.List,
        CKEDITOR.Alignment,
        CKEDITOR.Table,
        CKEDITOR.TableToolbar,
        CKEDITOR.TableProperties,
        CKEDITOR.TableCellProperties,
        CKEDITOR.Indent,
        CKEDITOR.IndentBlock,
        CKEDITOR.PasteFromOffice,
        CKEDITOR.GeneralHtmlSupport,
        // 이미지 플러그인은 업로드 여부와 무관하게 항상 포함 (기존 이미지 크기 조정/정렬 지원)
        CKEDITOR.Image,
        CKEDITOR.ImageResize,
        CKEDITOR.ImageStyle,
        CKEDITOR.ImageCaption,
        CKEDITOR.ImageToolbar,
    ];

    if (toolbarType === 'full') {
        base.push(
            CKEDITOR.MediaEmbed,
            CKEDITOR.HorizontalLine,
            CKEDITOR.CodeBlock,
            CKEDITOR.SourceEditing,
            CKEDITOR.FontSize,
            CKEDITOR.FontColor,
            CKEDITOR.FontBackgroundColor,
        );
    }

    // 코어 「본문 콘텐츠」가 외부 영상 삽입을 켜면 표준 툴바에도 미디어 삽입을 싣는다
    if (withMediaEmbed && toolbarType !== 'full') {
        base.push(CKEDITOR.MediaEmbed);
    }

    if (withImageUpload) {
        // 업로드 어댑터는 CDN 의 SimpleUploadAdapter 가 아니라 이 플러그인의 어댑터(코어 API 클라이언트 경유)다 —
        // createEditorInstance 의 extraPlugins 로 붙인다.
        base.push(CKEDITOR.ImageUpload);
    }

    return base;
}

/**
 * 이미지 업로드 URL을 생성합니다.
 * 인가는 서버 라우트 게이트(auth:sanctum + admin)가 전담하므로 쿼리 파라미터는 붙이지 않습니다.
 */
function buildUploadUrl(): string {
    // CKEditor 의 `simpleUpload` 는 이 주소로 **자기가 직접** 요청을 보낸다 — `fetch(` 를
    // 거치지 않으므로 주소 게이트의 수집기에 잡히지 않았고, 하위 폴더 배치에서 에디터
    // 이미지 업로드만 사이트 밖으로 나갔다.
    return apiUrl('/api/plugins/sirsoft-ckeditor5/upload');
}

/**
 * 코어 「본문 콘텐츠」 규칙의 편집기 제약 — 서비스 목록·금지 태그·업로드 동영상/오디오 허용. 규칙이 없으면(옛 코어) null.
 *
 * @return 제약 또는 null
 */
/**
 * 화면이 허용한 태그를 금지 목록에서 뺍니다 — 기획전 본문 구역처럼 서버가 그 태그를 따로 처리하는 편집기만 넘긴다
 * (예: `<style>` 은 저장 때 떼어 구역 안으로 가둔다). 다른 금지 태그는 그대로 둔다.
 *
 * @param constraints 코어 규칙(없으면 null)
 * @param allowTags 화면이 허용한 태그 이름
 * @return 허용 태그가 빠진 규칙
 */
export function withAllowedTags(constraints: any | null, allowTags: string[]): any | null {
    const allowed = new Set((Array.isArray(allowTags) ? allowTags : []).filter((t) => typeof t === 'string' && /^[a-z0-9-]+$/i.test(t)).map((t) => t.toLowerCase()));
    if (!constraints || allowed.size === 0 || !Array.isArray(constraints.forbidTags)) {
        return constraints;
    }

    return { ...constraints, forbidTags: constraints.forbidTags.filter((t: string) => !allowed.has(String(t).toLowerCase())) };
}

export function contentEditorConstraints(): any | null {
    try {
        return (window as any)?.G7Core?.contentPolicy?.editorConstraints?.() ?? null;
    } catch {
        return null;
    }
}

/**
 * 외부 영상 서비스를 CKEditor `mediaEmbed.extraProviders` 로 바꿉니다 — 서버가 컴파일한 정규식·플레이어 주소만 쓴다.
 *
 * CKEditor 기본 제공자는 쓰지 않는다(표시 허용 목록과 어긋나지 않게). 맞지 않는 주소는 CKEditor 가 「지원하지 않는 주소」로 알린다.
 *
 * @param providers 규칙의 서비스 목록
 * @return CKEditor 제공자 정의
 */
export function mediaEmbedProviders(providers: any[]): Array<{ name: string; url: RegExp[]; html: (match: RegExpMatchArray) => string }> {
    return (providers ?? []).map((provider: any) => ({
        name: String(provider.id),
        url: (provider.patterns ?? []).map((p: string) => {
            try {
                return new RegExp(p, 'i');
            } catch {
                return null;
            }
        }).filter((re: RegExp | null): re is RegExp => re !== null),
        html: (match: RegExpMatchArray) => {
            const id = match?.groups?.id ?? '';
            const src = String(provider.player_url ?? '').replace('{id}', encodeURIComponent(id)).replace(/"/g, '&quot;');

            // 미리보기는 편집 화면에만 그려진다(저장 내용에는 `<oembed url>` 하나). 모양은 클래스로 건다 —
            // CKEditor 는 편집 화면에 그릴 때 `on*`·`srcdoc`·`javascript:` 만 걸러 내고 class 는 그대로 둔다.
            return `<div class="${EMBED_PREVIEW_CLASS}">`
                + `<iframe src="${src}" class="${EMBED_PREVIEW_FRAME_CLASS}" allowfullscreen></iframe></div>`;
        },
    })).filter((p) => p.url.length > 0);
}

/**
 * 화면이 넘긴 본문 미디어 계약을 코어 런타임으로 정규화합니다 — 형식이 틀리거나 다른 출처면 null.
 *
 * @param raw `mediaUpload` 값 (객체 또는 JSON 문자열)
 * @return 정규화한 계약 또는 null
 */
export function resolveMediaUploadTarget(raw: unknown): any | null {
    let value = raw;
    if (typeof value === 'string') {
        const trimmed = value.trim();
        if (trimmed === '' || trimmed === 'null' || trimmed === 'undefined' || trimmed.startsWith('{{')) {
            return null;
        }
        try {
            value = JSON.parse(trimmed);
        } catch {
            return null;
        }
    }
    if (value === null || value === undefined || typeof value !== 'object') {
        return null;
    }

    const normalize = (window as any)?.G7Core?.contentMedia?.normalizeTarget;

    return typeof normalize === 'function' ? (normalize(value) ?? null) : null;
}

/**
 * 계약 이미지 확장자를 CKEditor `image.upload.types`(MIME 하위 형식)로 바꿉니다.
 *
 * @param extensions 확장자 목록
 * @return 형식 목록
 */
export function uploadTypesFromExtensions(extensions: readonly string[]): string[] {
    const map: Record<string, string> = { jpg: 'jpeg', jpeg: 'jpeg', png: 'png', gif: 'gif', webp: 'webp', avif: 'avif' };
    const types = extensions.map((e) => map[String(e).toLowerCase()]).filter((t): t is string => !!t);

    return Array.from(new Set(types));
}

/**
 * 만드는 사이 화면을 떠나 컨테이너가 문서에서 떨어진 편집기를 해제합니다 — 해제 실패는 무시한다(이미 화면 밖이다).
 *
 * @param editor 방금 만든 편집기
 */
async function discardDetachedEditor(editor: unknown): Promise<void> {
    try {
        await (editor as any)?.destroy?.();
    } catch {
        // 떨어져 나간 편집기 — 해제 실패가 새 화면에 영향을 주지 않는다
    }
}

/**
 * 떠난 화면 편집기의 등록을 거둡니다 — 등록부 키(`ckeditor5-{name}`)는 화면이 달라도 같으므로, 그 사이 같은 이름으로
 * 선 다음 화면 편집기가 등록을 바꿔 놓았으면 건드리지 않는다(지우면 해제·읽기 전용 전환이 그 편집기에 닿지 않는다).
 *
 * @param containerId 등록부 키
 * @param instanceMap 떠난 화면이 등록한 편집기 묶음
 */
function releaseDetachedRegistration(containerId: string, instanceMap: Map<string, unknown>): void {
    if (editorInstances.get(containerId) === instanceMap) {
        editorInstances.delete(containerId);
    }
}

/**
 * 지금 보는 사람이 관리자인지 판정합니다 — 이 플러그인의 업로드 주소(관리자 전용)를 쓸 수 있는지.
 *
 * 부팅 때 받아 둔 인증 사용자(`AuthManager.getUser()`, 사용자·관리자 템플릿 공통)를 먼저 보고, 없으면 사용자 템플릿의
 * `_global.currentUser` 를 본다. 둘 다 없으면(비회원·옛 코어) 관리자가 아니다.
 *
 * @param globalState `G7Core.state.get()` 결과
 * @return 관리자면 true
 */
export function viewerIsAdmin(globalState: Record<string, any>): boolean {
    let authUser: any = null;
    try {
        authUser = (window as any)?.G7Core?.AuthManager?.getInstance?.()?.getUser?.() ?? null;
    } catch {
        authUser = null;
    }

    const user = authUser ?? globalState?._global?.currentUser ?? globalState?.currentUser;

    return user?.is_admin === true;
}

/**
 * 편집기 경고 알림(업로드 실패 등)을 코어 토스트로 보냅니다.
 *
 * CKEditor 의 Notification 플러그인은 경고를 네이티브 `alert` 로 띄운다 — 탭 전체가 멈추고, 자동화 도구도
 * 대화상자에 걸려 진행하지 못했다. 듣는 쪽이 `evt.stop()` 하면 기본 alert 가 뜨지 않는다.
 * 코어 토스트가 없으면(옛 코어) 손대지 않아 종전 alert 가 그대로 뜬다.
 *
 * @param editor 방금 만든 편집기
 */
function routeWarningsToToast(editor: any): void {
    const toastError = (window as any)?.G7Core?.toast?.error;
    if (typeof toastError !== 'function') {
        return;
    }

    let notification: any;
    try {
        notification = editor?.plugins?.get?.('Notification');
    } catch {
        return;
    }

    notification?.on?.('show:warning', (evt: any, data: { message?: unknown; title?: unknown }) => {
        const message = typeof data?.message === 'string' && data.message !== ''
            ? data.message
            : (typeof data?.title === 'string' ? data.title : '');
        if (message !== '') {
            toastError(message);
        }
        evt.stop();
    }, { priority: 'high' });
}

/**
 * 단일 CKEditor 인스턴스를 생성합니다.
 */
async function createEditorInstance(
    element: HTMLElement,
    options: {
        initialContent: string;
        placeholder: string;
        readOnly: boolean;
        imageUpload: boolean;
        height: number;
        toolbar: string;
        containerId: string;
        mediaTarget?: any | null;
        allowTags?: string[];
    }
): Promise<unknown> {
    const CKEDITOR = (window as any).CKEDITOR as CKEditorGlobal;
    if (!CKEDITOR) {
        throw new Error('[sirsoft-ckeditor5] CKEDITOR 전역 객체를 찾을 수 없습니다. CDN 스크립트가 로드되었는지 확인하세요.');
    }

    const toolbarItems = TOOLBAR_PRESETS[options.toolbar] || TOOLBAR_PRESETS.standard;

    // 이미지 업로드 비활성화 시 uploadImage 버튼 제거
    const constraints = withAllowedTags(contentEditorConstraints(), options.allowTags ?? []);
    const withMediaEmbed = constraints?.allowExternalEmbed === true;
    let baseToolbar = options.imageUpload
        ? toolbarItems
        : toolbarItems.filter(item => item !== 'uploadImage');
    if (withMediaEmbed && !baseToolbar.includes('mediaEmbed')) {
        const at = baseToolbar.indexOf('insertTable');
        baseToolbar = [...baseToolbar.slice(0, at + 1), 'mediaEmbed', ...baseToolbar.slice(at + 1)];
    }
    if (constraints && !withMediaEmbed) {
        // 외부 영상 삽입이 꺼져 있으면 넣어도 표시에서 사라진다 — 단추를 주지 않는다
        baseToolbar = baseToolbar.filter(item => item !== 'mediaEmbed');
    }

    // 계약 정책이 동영상·오디오를 켰으면 이미지 업로드 단추 옆에 단추를 더한다
    const mediaButtons = enabledMediaButtons(options.mediaTarget ?? null);
    const mediaItems = mediaButtons.map((kind) => MEDIA_BUTTON_NAMES[kind]);
    const anchorIndex = baseToolbar.indexOf('uploadImage') >= 0 ? baseToolbar.indexOf('uploadImage') : baseToolbar.indexOf('insertTable');
    const finalToolbar = mediaItems.length > 0
        ? [...baseToolbar.slice(0, anchorIndex + 1), ...mediaItems, ...baseToolbar.slice(anchorIndex + 1)]
        : baseToolbar;

    const editorConfig: Record<string, any> = {
        initialData: options.initialContent,
        plugins: getPlugins(CKEDITOR, options.toolbar, options.imageUpload, withMediaEmbed),
        toolbar: { items: finalToolbar },
        table: {
            contentToolbar: [
                'tableColumn', 'tableRow', 'mergeTableCells',
                '|', 'tableProperties', 'tableCellProperties',
            ],
            tableProperties: {
                defaultProperties: {
                    borderStyle: 'solid',
                    borderColor: '#d1d5db',
                    borderWidth: '1px',
                    alignment: 'left',
                },
            },
            tableCellProperties: {
                defaultProperties: {
                    borderStyle: 'solid',
                    borderColor: '#d1d5db',
                    borderWidth: '1px',
                    padding: '8px',
                },
            },
        },
        image: {
            toolbar: [
                'imageStyle:inline',
                'imageStyle:alignLeft',
                'imageStyle:alignCenter',
                'imageStyle:alignRight',
                '|',
                'toggleImageCaption',
                '|',
                'resizeImage',
            ],
            resizeOptions: [
                { name: 'resizeImage:original', label: 'Original', value: null },
                { name: 'resizeImage:25', label: '25%', value: '25' },
                { name: 'resizeImage:50', label: '50%', value: '50' },
                { name: 'resizeImage:75', label: '75%', value: '75' },
            ],
            resizeUnit: '%' as const,
            // 파일 선택 창 accept·끌어 놓기 필터를 서버가 받는 형식으로 좁힌다(기본값은 bmp·tiff 포함)
            // 계약이 있으면 그 정책의 이미지 형식, 없으면 이 플러그인 업로드가 받는 형식
            upload: {
                types: options.mediaTarget
                    ? uploadTypesFromExtensions(options.mediaTarget.policy?.image?.extensions ?? [])
                    : [...UPLOAD_IMAGE_TYPES],
            },
        },
        indentBlock: {
            offset: 40,
            unit: 'px',
        },
        link: {
            defaultProtocol: 'https://',
            decorators: {
                openInNewTab: {
                    mode: 'automatic' as const,
                    callback: (url: string) => url.startsWith('http://') || url.startsWith('https://'),
                    attributes: {
                        target: '_blank',
                        rel: 'noopener noreferrer',
                    },
                },
            },
        },
        htmlSupport: {
            allow: [
                { name: /.*/, attributes: true, classes: true, styles: true },
            ],
            // 표시 규칙이 지울 태그는 편집기도 받지 않는다 — 저장 뒤 사라지는 내용을 남기지 않게
            ...(constraints && (constraints.forbidTags ?? []).length > 0
                ? { disallow: [{ name: new RegExp(`^(${(constraints.forbidTags as string[]).map((t) => t.replace(/[^a-z0-9-]/gi, '')).join('|')})$`) }] }
                : {}),
        },
        placeholder: options.placeholder,
        language: getCurrentLocale(),
    };

    if (constraints) {
        // 미디어 삽입 저장 형식은 지금과 같은 `<figure class="media"><oembed url>` — 표시기가 정해진 플레이어로 바꾼다
        editorConfig.mediaEmbed = {
            previewsInData: false,
            providers: [],
            extraProviders: mediaEmbedProviders(constraints.providers ?? []),
        };
    }

    // 편집 화면의 서식(style)을 CSSOM 으로 입힌다 — 스타일 정책이 속성 쓰기를 막아도 정렬·색·표·이미지 크기가 보인다.
    // 정책을 켰는지와 무관하게 항상 싣는다(같은 화면이 두 갈래로 그려지지 않게).
    const extraPlugins: any[] = [EditingViewCssomStyle];
    if (options.imageUpload) {
        // Bearer 부착·401 처리는 G7Core.api 가 맡는다 — 로그인 토큰을 여기서 읽지 않는다.
        // 계약이 있으면 계약 경로(화면이 정한 주소·정책), 없으면 종전 경로
        extraPlugins.push(options.mediaTarget
            ? createG7UploadAdapterPlugin({ target: options.mediaTarget, legacyUrl: buildUploadUrl() })
            : createG7UploadAdapterPlugin(buildUploadUrl()));
    }
    if (mediaButtons.length > 0) {
        extraPlugins.push(createMediaUploadButtonsPlugin(options.mediaTarget, mediaButtons));
    }
    editorConfig.extraPlugins = extraPlugins;

    const editor = await CKEDITOR.ClassicEditor.create(element, editorConfig);

    routeWarningsToToast(editor);

    // 높이 설정: 편집 영역의 인라인 스타일은 포커스 시 CKEditor 내부에서 초기화될 수 있으므로 CSS 규칙으로 강제한다.
    // 규칙(`[data-ckeditor5-min-height] .ck-editor__editable`)은 플러그인 CSS 파일에 있고, 여기서는 컨테이너에
    // 속성과 값(CSS 변수)만 단다 — remount 시 같은 컨테이너에 덮어쓴다.
    const heightHost = document.getElementById(options.containerId);
    if (heightHost) {
        heightHost.setAttribute(MIN_HEIGHT_ATTR, '');
        heightHost.style.setProperty(MIN_HEIGHT_VAR, `${options.height}px`);
    }

    if (options.readOnly) {
        editor.enableReadOnlyMode('read-only');
    }

    return editor;
}

/**
 * 다국어 탭 UI를 생성합니다.
 */
function createMultilingualTabs(
    container: HTMLElement,
    locales: string[],
    activeLocale: string,
    onTabActivate?: (locale: string) => Promise<void>,
    getEditorData?: (locale: string) => string | null
): { tabsEl: HTMLElement; contentEls: Map<string, HTMLElement>; updateCheckIcons: () => void } {
    const tabsEl = document.createElement('div');
    tabsEl.className = 'ckeditor-locale-tabs';

    const contentEls = new Map<string, HTMLElement>();

    // 에디터 컨텐츠 영역 먼저 생성
    // CKEditor ClassicEditor.create(element)는 element를 숨기고 nextSibling 위치에
    // .ck-editor를 삽입하므로, wrapper div로 감싸서 display:none을 wrapper에 적용해야
    // 비활성 locale의 에디터가 보이지 않음
    locales.forEach(locale => {
        const wrapperEl = document.createElement('div');
        wrapperEl.dataset.locale = locale;
        if (locale !== activeLocale) {
            wrapperEl.style.cssText = 'display:none;';
        }
        const contentEl = document.createElement('div');
        wrapperEl.appendChild(contentEl);
        contentEls.set(locale, contentEl);
    });

    /**
     * 비활성 탭의 체크 아이콘을 갱신합니다.
     * 에디터에 값이 있으면 체크 아이콘을 표시하고, 없으면 제거합니다.
     */
    const updateCheckIcons = () => {
        if (!getEditorData) return;
        tabsEl.querySelectorAll('button').forEach(btn => {
            const btnLocale = (btn as HTMLButtonElement).dataset.locale;
            if (!btnLocale || btn.classList.contains('ckeditor-locale-tab--active')) {
                // 활성 탭은 체크 아이콘 제거
                const existing = btn.querySelector('.ckeditor-check');
                if (existing) existing.remove();
                return;
            }
            const data = getEditorData(btnLocale);
            const hasValue = Boolean(data?.trim());
            const existing = btn.querySelector('.ckeditor-check');
            if (hasValue && !existing) {
                const icon = document.createElement('i');
                icon.className = 'ckeditor-icon ckeditor-icon--check ckeditor-check';
                btn.appendChild(icon);
            } else if (!hasValue && existing) {
                existing.remove();
            }
        });
    };

    // 탭 버튼 생성
    const defaultLocale = locales[0];
    locales.forEach(locale => {
        const isDefault = locale === defaultLocale;
        const isActive = locale === activeLocale;
        const tab = document.createElement('button');
        tab.type = 'button';
        tab.dataset.locale = locale;
        tab.className = ['ckeditor-locale-tab', isActive ? 'ckeditor-locale-tab--active' : '', isDefault ? 'ckeditor-locale-tab--default' : ''].filter(Boolean).join(' ');
        // 언어 이름(언어팩 문자열)은 textContent 로만 넣는다 — innerHTML 금지 (공개 #148 F5x)
        buildLocaleTabContent(tab, locale, isDefault);
        tab.addEventListener('click', async () => {
            // 탭 활성화 전환 (에디터 생성 전에 먼저 실행)
            tabsEl.querySelectorAll('button').forEach(btn => {
                const btnLocale = (btn as HTMLButtonElement).dataset.locale;
                const btnIsActive = btnLocale === locale;
                btn.classList.toggle('ckeditor-locale-tab--active', btnIsActive);
            });
            // 에디터 컨텐츠 영역 전환 (새 locale만 표시, 나머지 숨김)
            // wrapperEl(contentEl.parentElement)에 display를 적용해야
            // CKEditor가 삽입한 .ck-editor sibling도 함께 숨겨짐
            contentEls.forEach((el, elLocale) => {
                const wrapperEl = el.parentElement;
                if (wrapperEl) {
                    wrapperEl.style.display = elLocale === locale ? 'block' : 'none';
                }
            });
            // lazy 에디터 생성 (아직 없는 경우, display 전환 후 실행)
            if (onTabActivate) {
                await onTabActivate(locale);
            }
            // 탭 전환 완료 후 체크 아이콘 갱신
            updateCheckIcons();
        });
        tabsEl.appendChild(tab);
    });

    container.appendChild(tabsEl);
    contentEls.forEach(el => {
        if (el.parentElement) {
            container.appendChild(el.parentElement);
        }
    });

    return { tabsEl, contentEls, updateCheckIcons };
}

/**
 * 폼 데이터 업데이트를 위해 G7Core setState를 호출합니다.
 *
 * 테스트를 위해 export 한다 — `hasChanges` 를 본문과 분리해 보내는 계약은 화면에서
 * "저장 버튼이 계속 비활성" 으로만 드러나므로 단위 테스트로 잠근다
 * (`resolveSingleContent` 와 같은 선례).
 *
 * @param name 폼 필드명
 * @param locale 이 값이 속한 로케일 (다국어 모드에서만 경로에 반영)
 * @param value 편집기가 내놓은 HTML
 * @param isMultilingual 다국어 편집기 여부 (`form.{name}.{locale}` vs `form.{name}`)
 * @param tracksChanges 이 입력을 폼 변경(`_local.hasChanges`)으로 칠지 여부. 기본 `true`
 * @param target 쓰기 위치. 기본(null)은 종전대로 `_local.form.{name}`
 * @return void
 */
export function syncToForm(
    name: string,
    locale: string,
    value: string,
    isMultilingual: boolean,
    tracksChanges: boolean = true,
    target: EditorWriteTarget | null = null
): void {
    // setData() 호출 중 change:data 재진입 방지
    if (isSyncSuppressed()) return;

    const G7Core = (window as any).G7Core;
    if (!G7Core?.state?.setLocal) {
        return;
    }

    // `hasChanges` 는 아래 본문 배치와 함께 보내면 안 된다.
    //
    // 그 배치는 `render: false` + `selfManaged: true` 라 React 렌더를 일으키지 않는다(성능 —
    // 37,000+ 바인딩 재평가 회피). 그런데 저장 버튼의 활성 조건이 `{{!_local.hasChanges || ...}}`
    // 처럼 이 플래그를 읽는 화면에서는, 플래그가 저장소 B 에만 들어가고 React 가 다시 그리지
    // 않아 **버튼이 계속 비활성으로 남는다** — 본문만 고친 운영자는 저장 자체를 할 수 없다.
    // (관리자 게시글 수정 화면에서 실측 재현. 제목 등 다른 입력을 함께 건드리면 그 입력의
    //  자동바인딩이 렌더를 일으켜 가려지므로, 화면·보드에 따라 드러나기도 하고 아니기도 한다.)
    //
    // 이 플래그는 스칼라 한 개라 본문과 달리 성능 사유가 없다. 그래서 렌더를 일으키는 일반
    // setLocal 로 분리하되, **false → true 로 처음 넘어갈 때만** 보낸다. 이미 true 면 건너뛰므로
    // 편집 세션당 추가 렌더는 최대 1회다.
    //
    // 저장 대상이 아닌 편집기(설정 화면의 미리보기 등)는 `tracksChanges:false` 로 이 축에서
    // 빠진다 — 그러지 않으면 시험 입력만으로 [저장] 이 켜져 바뀐 것이 없는데 바뀐 것처럼 보인다.
    // 본문 동기화는 그런 편집기도 그대로 수행한다(미리보기 렌더가 그 값을 읽는다).
    if (tracksChanges && G7Core.state.getLocal?.()?.hasChanges !== true) {
        G7Core.state.setLocal({ hasChanges: true });
    }

    // 쓰기 대상이 `_global` 이면 그 저장소에 경로 그대로 쓴다. `form.{name}_mode` 는
    // `_local.form` 계약의 일부라 함께 보내지 않는다 — 남의 저장소에 그 키를 남기면
    // 저장 payload 에 정체 모를 필드가 섞인다.
    if (target && target.scope === 'global') {
        const path = isMultilingual ? `${target.path}.${locale}` : target.path;

        (window as any).G7Core?.state?.set?.({ [path]: value });

        return;
    }

    const basePath = target?.path ?? `form.${name}`;
    const updates: Record<string, any> = {
        [`form.${name}_mode`]: 'html',
    };

    if (isMultilingual) {
        updates[`${basePath}.${locale}`] = value;
    } else {
        updates[basePath] = value;
    }

    // G7 표준 debounce + render: false + selfManaged: true (engine-v1.43.0+)
    // - debounce: ActionDispatcher 타이머 인프라 활용, 컴포넌트 언마운트 시 자동 정리
    // - render: false: CKEditor가 자체 DOM을 관리하므로 React 리렌더 불필요
    //   타이핑 중 전체 폼 트리 리렌더 방지 (37,000+ 바인딩 평가 제거)
    // - selfManaged: true: engine-v1.43.0 자동 승격 예외 명시. HtmlEditor 내부 Textarea가
    //   form.content에 자동바인딩되어 레지스트리에 등록되지만, CKEditor는 자체 DOM 관리이므로
    //   render:false를 유지해야 성능 이점(37,000+ 바인딩 재평가 방지) 보존.
    // - 저장 시: flushPendingDebounceTimers → globalStateUpdater({}) 강제 렌더 1회
    G7Core.state.setLocal(updates, {
        debounce: 300,
        debounceKey: `ckeditor-sync-${name}`,
        render: false,
        selfManaged: true,
    });
}


/**
 * initEditor 핸들러
 *
 * onMount 시 CKEditor5 인스턴스를 초기화합니다.
 * multilingual=true 시 locale별 탭 UI와 별도 인스턴스를 생성합니다.
 *
 * @param params 핸들러 파라미터
 * @param context 액션 컨텍스트
 */
/**
 * 초기 본문 해석이 **호출 시점의** 폼 상태를 읽어야 하는 이유.
 *
 * `params.content` 는 컴포넌트가 처음 렌더될 때 캡처된 값이다. 작성 화면은 그 값이 비어 있는
 * 것이 정상이지만, **수정 화면**은 폼 데이터(`.../posts/form-data`)가 도착하기 전에 첫 렌더가
 * 일어나므로 캡처값이 빈 문자열이 된다. 편집기 확보(`ensureCkeditorGlobal`)는 await 이라
 * 그 사이에 데이터가 도착하는데, 캡처값을 그대로 쓰면 도착한 본문을 보지 못한다.
 *
 * 빈 문자열은 `'{{'` 로 시작하지 않으므로 "해석된 값" 처럼 보인다 — 그래서 빈 값도 미해석과
 * 동일하게 취급해 라이브 상태로 내려가야 한다. 이 함수들을 쓰는 쪽은 **await 이후에** 부르는
 * 것이 중요하다. 그렇지 않으면 도착 전 상태를 다시 읽을 뿐이다.
 *
 * @param params 핸들러 파라미터
 * @param name 폼 필드명
 * @return 단일 모드 초기 본문 (없으면 빈 문자열)
 */
export function resolveSingleContent(params: Record<string, any>, name: string): string {
    const G7Core = (window as any).G7Core;
    const rawContent = typeof params.content === 'string' ? params.content : '';
    const isUnresolvedExpression = rawContent.startsWith('{{') && rawContent.endsWith('}}');
    let initialContent = isUnresolvedExpression ? '' : rawContent;

    if (!initialContent && name) {
        const localState = G7Core?.state?.getLocal?.() ?? {};
        const formValue = localState?.form?.[name];
        if (typeof formValue === 'string' && formValue) {
            initialContent = formValue;
        }
    }

    return initialContent;
}

/**
 * 다국어 초기 본문 맵을 해석합니다. 해석 시점 규칙은 {@link resolveSingleContent} 와 같다.
 *
 * @param params 핸들러 파라미터
 * @param name 폼 필드명
 * @return 로케일 → 본문 맵 (없으면 빈 객체)
 */
export function resolveContentMap(params: Record<string, any>, name: string): Record<string, string> {
    const G7Core = (window as any).G7Core;
    let contentMap: Record<string, string> = {};

    try {
        if (typeof params.content === 'string' && params.content.startsWith('{') && !params.content.startsWith('{{')) {
            contentMap = JSON.parse(params.content);
        } else if (typeof params.content === 'object' && params.content !== null) {
            contentMap = params.content as unknown as Record<string, string>;
        }
    } catch {
        contentMap = {};
    }

    // contentMap이 비어있으면 G7Core.state.getLocal().form[name]에서 폴백
    if (Object.keys(contentMap).length === 0 && name) {
        const localState = G7Core?.state?.getLocal?.() ?? {};
        const formValue = localState?.form?.[name];
        // 배열은 content 미설정 상태(API 기본값 [])이므로 무시
        if (formValue && typeof formValue === 'object' && !Array.isArray(formValue)) {
            contentMap = formValue as Record<string, string>;
        } else if (typeof formValue === 'string' && formValue) {
            // 단일 문자열인 경우 현재 로케일에 매핑
            contentMap = { [getCurrentLocale()]: formValue };
        }
        // form[name]도 비어있으면 _global.selectedItem[name]에서 추가 폴백
        if (Object.keys(contentMap).length === 0) {
            const globalState = G7Core?.state?.get?.() ?? {};
            const selectedItem = globalState?._global?.selectedItem ?? globalState?.selectedItem;
            const selectedValue = selectedItem?.[name];
            if (selectedValue && typeof selectedValue === 'object' && !Array.isArray(selectedValue)) {
                contentMap = selectedValue as Record<string, string>;
            }
        }
    }

    return contentMap;
}

export async function initEditorHandler(
    action: { params?: InitEditorParams; [key: string]: any },
    _context: unknown
): Promise<void> {
    // ActionHandler 시그니처: (action: ActionDefinition, context: ActionContext)
    // action.params에 실제 파라미터가 있음 (ActionDispatcher에서 resolveParams 후 전달)
    const params: InitEditorParams = (action.params as InitEditorParams) ?? {};
    // 컨테이너 ID: html-editor.g7.html의 props.id와 동일한 패턴으로 계산
    // 동일 페이지에 에디터가 여러 개 있을 때 충돌 방지
    const editorName = (params.name as string) ?? 'content';
    const containerId = `ckeditor5-${editorName}`;

    // 마운트한 화면의 경로와 그 화면의 본문 — 아래 await(이전 인스턴스 정리·번역·본체 확보·생성) 동안 같은 레이아웃의
    // 다른 경로로 옮기면, 편집기(평문 입력칸)는 앞 화면 값으로 서면 안 된다. {@link planSeed} 참조.
    // 경로는 앱 기준(마운트 접두사를 벗긴 값)으로 잰다 — 이 파일과 externalContentSync 의 경로 대조가 모두 같은 기준을 쓴다.
    const seedPath = routePath(location.pathname);
    const mountMultilingual = params.multilingual === true || params.multilingual === 'true';
    const mountSingle = mountMultilingual ? '' : resolveSingleContent(params, editorName);
    const mountMap = mountMultilingual ? resolveContentMap(params, editorName) : {};

    // 기존 인스턴스가 있으면 먼저 정리 (외부 재동기화 타이머도 함께 멈춘다)
    stopExternalSyncs(containerId);
    const existing = editorInstances.get(containerId);
    if (existing && existing.size > 0) {
        const destroyPromises: Promise<void>[] = [];
        existing.forEach((editor: any) => {
            if (editor && typeof editor.destroy === 'function') {
                destroyPromises.push(editor.destroy().catch(() => {}));
            }
        });
        await Promise.allSettled(destroyPromises);
        editorInstances.delete(containerId);
    }

    // 컨테이너 DOM 찾기
    const container = document.getElementById(containerId);
    if (!container) {
        console.warn(`[sirsoft-ckeditor5] 컨테이너 엘리먼트를 찾을 수 없습니다: #${containerId}`);
        return;
    }

    // CKEditor CSS 동적 로드 — 다국어 탭 규칙은 플러그인 CSS 파일이, 라이브러리 DOM 보정·다크 모드 규칙
    // (`html[data-g7-color-scheme="dark"]` 스코프)은 applyLibraryStyles 가 생성형 스타일시트로 맡는다
    loadCkeditorCss();
    applyLibraryStyles();

    // 번역 파일 로드 (에디터 생성 전 완료되어야 함)
    await loadCkeditorTranslations(getCurrentLocale());

    // 플러그인 설정을 G7Core 전역 상태에서 직접 읽기 (params 바인딩 실패 대비 폴백)
    const G7Core = (window as any).G7Core;
    const globalState = G7Core?.state?.get() || {};
    // getGlobalState()는 { sidebarOpen, plugins, ... } 구조를 반환
    // _global 래퍼가 있는 경우와 없는 경우 모두 처리
    const pluginSettings = globalState._global?.plugins?.['sirsoft-ckeditor5']
        ?? globalState.plugins?.['sirsoft-ckeditor5']
        ?? {};

    // 파라미터 파싱 (params 바인딩 성공 시 우선 사용, 실패(undefined) 시 플러그인 설정 폴백)
    const name = params.name ?? 'content';
    const isMultilingual = params.multilingual === true || params.multilingual === 'true';
    const isReadOnly = params.readOnly === true || params.readOnly === 'true';
    // 초기화 값은 마운트 시점 한 번의 평가다. 권한 확인처럼 로드 뒤에 바뀌는 값은 조각 컨테이너의
    // 상태 표식(`data-readonly="true|false"`)으로 따라간다 — 편집기를 만드는 순간에도 그 값을 쓴다.
    const readOnlyNow = (): boolean => readOnlyFromContainer(container, isReadOnly);
    const requestedImageUpload = params.imageUpload !== undefined
        ? (params.imageUpload === true || params.imageUpload === 'true')
        : (pluginSettings.imageUpload === true || pluginSettings.imageUpload === 'true');
    // 이 플러그인의 업로드 주소는 관리자 전용이다(서버 auth:sanctum + admin). 관리자가 아닌 사람에게 단추를 주면
    // 누르는 순간 401·403 으로 실패한다(비회원은 종전에 로그인 화면으로 옮겨져 쓰던 글이 사라졌다).
    // 판정은 부팅 때 받아 둔 인증 사용자(AuthManager — 두 템플릿 공통)로 한다. `_global.currentUser` 는 사용자 템플릿에만
    // 있고 그마저 화면이 그려진 뒤에 도착할 수 있어, 그것만 보면 관리자 화면의 업로드 단추까지 사라진다.
    // 화면이 본문 미디어 계약을 넘기면 업로드 여부는 계약 정책(이미지 허용)이 정한다 — 비회원·일반 회원도 그 화면의
    // 업로드 주소로 올린다. 계약이 없으면 종전 규칙(관리자만 이 플러그인 자체 업로드).
    const mediaTarget = resolveMediaUploadTarget(params.mediaUpload);
    const withImageUpload = mediaTarget
        ? mediaTarget.policy?.image?.enabled === true
        : requestedImageUpload && viewerIsAdmin(globalState);
    const placeholder = resolvePlaceholder(params.placeholder);
    const height = params.height !== undefined ? (Number(params.height) || 400) : (Number(pluginSettings.editorHeight) || 400);
    const toolbarType = (params.toolbar !== undefined ? (params.toolbar as string) : (pluginSettings.toolbar as string)) ?? 'standard';
    // 화면이 허용한 태그(금지 목록에서 뺄 것) — 배열이 아니면(미평가 표현식 등) 무시한다
    const allowTags = Array.isArray(params.allowTags) ? (params.allowTags as string[]) : [];
    // 기본은 true — 저장 대상이 아닌 편집기만 레이아웃이 명시적으로 끈다.
    // 미평가 표현식(`{{...}}`)이 그대로 들어와도 truthy 문자열이라 기본값 쪽으로 떨어진다.
    const tracksChanges = !(params.trackChanges === false || params.trackChanges === 'false');

    // 쓰기 타깃. 선언이 없으면 종전 그대로 `_local.form.{name}` 이다 — 미평가 표현식
    // (`{{...}}`)이 그대로 들어오는 경우도 있어 알 수 없는 값은 기본 쪽으로 떨어뜨린다.
    const writeScope = params.writeScope === 'global' ? 'global' : 'local';
    const writePath = typeof params.writePath === 'string' && params.writePath.trim() !== ''
        && !params.writePath.includes('{{')
        ? params.writePath.trim()
        : null;
    const writeTarget: EditorWriteTarget | null = writePath === null
        ? null
        : { scope: writeScope, path: writePath };

    /**
     * 쓰기 타깃에서 현재 값을 읽습니다. (편집 대상 교체 감지용)
     *
     * @param locale 이 편집기가 맡은 로케일
     * @param isMultilingual 다국어 편집기 여부
     * @return 문자열 값, 읽을 수 없으면 undefined
     */
    const readFromTarget = (locale: string, isMultilingual: boolean): string | undefined => {
        if (!writeTarget) return undefined;

        const G7Core = (window as any).G7Core;
        const root = writeTarget.scope === 'global'
            ? G7Core?.state?.get?.()
            : G7Core?.state?.getLocal?.();

        const path = isMultilingual ? `${writeTarget.path}.${locale}` : writeTarget.path;
        const value = path.split('.').reduce((acc: any, key: string) => acc?.[key], root);

        return typeof value === 'string' ? value : undefined;
    };

    /**
     * 지금 폼(또는 쓰기 대상)에 있는 이 칸의 값을 읽습니다.
     *
     * @param locale 로케일
     * @param multilingual 다국어 여부
     * @return 값 (없으면 undefined)
     */
    const readCurrent = (locale: string, multilingual: boolean): string | undefined => {
        if (writeTarget) return readFromTarget(locale, multilingual);
        const form = (window as any).G7Core?.state?.getLocal?.()?.form;
        const value = multilingual ? form?.[name]?.[locale] : form?.[name];

        return typeof value === 'string' ? value : undefined;
    };

    /**
     * 편집기(평문 입력칸)에 넣을 초기값과 그 값이 속한 화면 경로를 정합니다.
     *
     * 마운트 뒤 기다리는 사이 주소가 그대로면 종전대로 지금 해석한 값(수정 화면은 그 사이 도착한 본문)을 쓴다.
     * 주소가 바뀌었으면 마운트 때 받은 값(`params.content`)은 **앞 화면** 것이다 — 그 값으로 세우고 재동기화를 지금 경로에
     * 붙이면 새 화면 값으로 영영 다시 서지 않는다(편집기 본체 404 로 평문 입력칸이 몇 초 뒤에 서는 동안 글 수정 → 새 글
     * 쓰기: 새 글 입력칸·폼에 앞 글 본문). 그래서 지금 폼 값을 쓰되, 그 값이 아직 마운트 때 값과 같으면(새 폼을 받는 중)
     * 앞 화면 경로에 속한 값으로 표시해 재동기화가 새 값을 기다리게 한다.
     *
     * @param locale 로케일
     * @param multilingual 다국어 여부
     * @param resolveNow 주소가 그대로일 때 쓸 값
     * @param mountValue 마운트 때 그 화면의 값
     * @return 초기값과 그 값이 속한 경로
     */
    const planSeed = (
        locale: string,
        multilingual: boolean,
        resolveNow: () => string,
        mountValue: string
    ): { value: string; path: string } => {
        if (routePath(location.pathname) === seedPath) {
            return { value: resolveNow(), path: seedPath };
        }

        const current = readCurrent(locale, multilingual) ?? '';

        return current !== mountValue
            ? { value: current, path: routePath(location.pathname) }
            : { value: current, path: seedPath };
    };

    // content 파싱: 다국어 시 객체, 단일 시 문자열
    // extensionPointProps를 통해 전달되는 경우 표현식이 평가되지 않고 raw 문자열로 전달될 수 있음
    // 이 경우 G7Core.state.getLocal().form[name] 폴백 사용
    let contentMap: Record<string, string> = isMultilingual ? resolveContentMap(params, name) : {};

    // 편집기 본체 확보 — 실패하면 평문 입력으로 내려앉는다.
    // `html-editor.json` 이 `mode: "replace"` 라 코어 HtmlEditor 도 렌더되지 않으므로,
    // 여기서 폴백을 세우지 않으면 사용자에게는 빈 div 만 남아 글을 쓸 수 없다.
    const editorReady = await ensureCkeditorGlobal();

    // 기다리는 사이 컴포넌트가 해제됐으면(레이아웃 편집기 미리보기가 스크립트 목록을 다시 정하며 다시
    // 마운트하는 경우 등) 떨어져 나간 옛 컨테이너에 편집기도 폴백도 세우지 않는다 — 다시 마운트된 쪽이 초기화한다.
    if (!container.isConnected) {
        return;
    }

    // 읽기 전용 값 변화 추종 — 컨테이너의 상태 표식 `data-readonly` 가 바뀌면 붙어 있는 편집기(와 평문 폴백)의 잠금을 맞춘다.
    // 외부 재동기화 핸들로 등록해 두므로 재초기화·해제(stopExternalSyncs) 때 함께 멈춘다.
    registerExternalSync(
        containerId,
        attachReadOnlySync(container, () => editorInstances.get(containerId)?.values() ?? [], isReadOnly)
    );

    if (!editorReady) {
        // 자산 확보 시도(await) 동안 폼 데이터가 도착했을 수 있으므로 **여기서 다시** 해석한다.
        // await 이전에 캡처된 값을 그대로 쓰면 수정 화면에서 폴백이 빈 채로 서고, 폴백이
        // `form.{name}` 에 빈 문자열을 써 넣어 저장된 본문이 조용히 지워진다.
        const fallbackLocales = isMultilingual ? getSupportedLocales() : [];
        const fallbackPlans = isMultilingual
            ? fallbackLocales.map((locale) => {
                const latest = resolveContentMap(params, name);

                return { locale, ...planSeed(locale, true, () => latest[locale] ?? '', mountMap[locale] ?? '') };
            })
            : [{ locale: '', ...planSeed(getCurrentLocale(), false, () => resolveSingleContent(params, name), mountSingle) }];
        const fallbackOptions = {
            container,
            name,
            height,
            readOnly: readOnlyNow(),
            placeholder,
            trackChanges: tracksChanges,
            multilingual: isMultilingual,
            locales: isMultilingual ? fallbackLocales : undefined,
            activeLocale: getCurrentLocale(),
            contentMap: isMultilingual
                ? Object.fromEntries(fallbackPlans.map((plan) => [plan.locale, plan.value]))
                : undefined,
            initialContent: isMultilingual ? undefined : fallbackPlans[0].value,
            // 한 칸이라도 앞 화면 값이면 앞 화면 경로로 붙인다(다국어 입력칸은 칸을 묶어 보낸다)
            seedPath: fallbackPlans.find((plan) => plan.path !== routePath(location.pathname))?.path,
        };

        renderTextareaFallback(fallbackOptions);
        notifyEditorAssetFailure(
            `ckeditor5-editor:${containerId}`,
            t('editor.asset.label', '편집기'),
            () => retryEditorInit(action, _context, container, fallbackOptions.multilingual, name),
            t('editor.asset.fallback_notice', '편집기를 불러오지 못했습니다. 임시 입력창으로 전환했습니다. 작성한 내용은 그대로 저장됩니다.')
        );

        return;
    }

    const instanceMap = new Map<string, unknown>();
    editorInstances.set(containerId, instanceMap);

    const editorOptions = {
        placeholder,
        // 편집기를 만드는 순간의 값 — 다국어 탭은 나중에 만들어지므로 그때 다시 읽는다
        get readOnly(): boolean {
            return readOnlyNow();
        },
        imageUpload: withImageUpload,
        height,
        toolbar: toolbarType,
        containerId,
        mediaTarget,
        allowTags,
    };

    if (isMultilingual) {
        const locales = getSupportedLocales();
        const activeLocale = getCurrentLocale();

        // createLocaleEditor ↔ createMultilingualTabs 순환 참조를 끊기 위한 ref
        const contentElsRef = { current: new Map<string, HTMLElement>() };
        const updateCheckIconsRef = { current: () => {} };

        // 에디터 인스턴스 생성 헬퍼
        const createLocaleEditor = async (locale: string) => {
            if (instanceMap.has(locale)) return; // 이미 생성된 경우 skip
            const contentEl = contentElsRef.current.get(locale);
            if (!contentEl) return;

            const seed = planSeed(locale, true, () => contentMap[locale] ?? '', mountMap[locale] ?? '');
            const initialContent = seed.value;

            try {
                const editor = await createEditorInstance(contentEl, {
                    ...editorOptions,
                    initialContent,
                });

                // 만드는 사이 화면을 떠났으면(컨테이너가 문서에서 떨어짐) 편집기를 해제하고 폼에 쓰지 않는다 — 그때의 _local 은
                // 새 화면 것이라 `form.{name}_mode` 가 목록 화면 상태에 남았다
                if (!container.isConnected) {
                    await discardDetachedEditor(editor);
                    return;
                }

                instanceMap.set(locale, editor);

                // 초기화 중 change:data 이벤트 억제 (CKEditor 내부 initialData 처리 시 발생 가능)
                let isInitializing = true;

                // 단일 모드와 같은 이유 — 같은 레이아웃 안에서 편집 대상이 바뀌어도
                // onMount 가 다시 발화하지 않으므로 로케일마다 외부 값을 지켜본다.
                const externalSync = attachExternalContentSync(editor as any, {
                    name,
                    locale,
                    multilingual: true,
                    readExternal: writeTarget ? () => readFromTarget(locale, true) : undefined,
                    seedPath: seed.path,
                    seedValue: initialContent,
                });
                registerExternalSync(containerId, externalSync);

                (editor as any).model.document.on('change:data', () => {
                    if (isInitializing) return;
                    if (!externalSync.shouldEmit()) return;
                    const html = (editor as any).getData();
                    externalSync.noteEmitted(html);
                    syncToForm(name, locale, html, true, tracksChanges, writeTarget);
                    updateCheckIconsRef.current();
                });

                isInitializing = false;

                // 초기 콘텐츠 재동기화 제거 — initLocal이 이미 form state에 반영
                // mode만 설정 (create 모드에서 _mode 미설정 방지)
                // hasChanges는 설정하지 않음 (사용자 변경 아님)
                if (name) {
                    const G7Core = (window as any).G7Core;
                    const local = G7Core?.state?.getLocal?.() ?? {};
                    if (local.form?.[`${name}_mode`] !== 'html') {
                        G7Core.state.setLocal({ [`form.${name}_mode`]: 'html' });
                    }
                }
            } catch (err) {
                console.error(`[sirsoft-ckeditor5] 에디터 초기화 오류 (locale: ${locale}):`, err);
            }
        };

        // instanceMap에서 에디터 데이터를 반환하는 콜백
        const getEditorData = (locale: string): string | null => {
            const editor = instanceMap.get(locale);
            if (!editor) return null;
            return (editor as any).getData?.() ?? null;
        };

        // 탭 클릭 시 lazy 생성 콜백을 전달하여 탭 UI 생성
        const { contentEls, updateCheckIcons } = createMultilingualTabs(container, locales, activeLocale, createLocaleEditor, getEditorData);
        contentElsRef.current = contentEls;
        updateCheckIconsRef.current = updateCheckIcons;

        // 활성 locale 에디터 먼저 생성
        await createLocaleEditor(activeLocale);

        // 만드는 사이 화면을 떠났으면 평문 폴백도 세우지 않는다 — 폴백이 `form.{name}_mode` 를 새 화면 _local 에 쓴다
        if (!container.isConnected) {
            releaseDetachedRegistration(containerId, instanceMap);
            return;
        }

        // 활성 locale 조차 세우지 못했으면 자산은 있어도 편집기를 쓸 수 없는 상태다.
        // 나머지 locale 을 계속 시도해봐야 같은 이유로 실패하므로 평문 입력으로 내려앉는다.
        if (!instanceMap.has(activeLocale)) {
            editorInstances.delete(containerId);
            renderTextareaFallback({
                container,
                name,
                height,
                readOnly: readOnlyNow(),
                placeholder,
                multilingual: true,
                locales,
                activeLocale,
                contentMap,
                trackChanges: tracksChanges,
            });
            notifyEditorAssetFailure(
                `ckeditor5-editor:${containerId}`,
                t('editor.asset.label', '편집기'),
                () => retryEditorInit(action, _context, container, true, name),
                t('editor.asset.fallback_notice', '편집기를 불러오지 못했습니다. 임시 입력창으로 전환했습니다. 작성한 내용은 그대로 저장됩니다.')
            );

            return;
        }

        // 나머지 locale 에디터 백그라운드에서 미리 생성 (탭 전환 시 딜레이 제거)
        // setTimeout으로 지연하여 활성 에디터 초기 입력 반응성 확보
        setTimeout(() => {
            locales.filter(l => l !== activeLocale).forEach(locale => {
                createLocaleEditor(locale);
            });
        }, 2000);

    } else {
        // 단일 에디터 모드
        // params.content가 빈 문자열이거나 미평가 표현식({{...}})인 경우
        // onMount 타이밍 문제로 _local.form이 아직 미적용된 것일 수 있음
        // G7Core.state.getLocal()로 현재 상태를 직접 읽어 폴백
        const seed = planSeed(getCurrentLocale(), false, () => resolveSingleContent(params, name), mountSingle);
        const initialContent = seed.value;
        const editorEl = document.createElement('div');
        container.appendChild(editorEl);

        try {
            const editor = await createEditorInstance(editorEl, {
                ...editorOptions,
                initialContent,
            });

            // 다국어 갈래와 같은 이유 — 만드는 사이 화면을 떠났으면 해제하고 폼에 쓰지 않는다
            if (!container.isConnected) {
                await discardDetachedEditor(editor);
                releaseDetachedRegistration(containerId, instanceMap);
                return;
            }

            const singleLocale = getCurrentLocale();
            instanceMap.set(singleLocale, editor);

            // 초기화 중 change:data 이벤트 억제 (CKEditor 내부 initialData 처리 시 발생 가능)
            let isInitializing = true;

            // change:data 이벤트 → 폼 상태 동기화 (디바운스는 setLocal 내부에서 처리)
            // 같은 레이아웃 안에서 편집 대상이 바뀌면(글 A 수정 → 글 B 수정) onMount 가
            // 다시 발화하지 않는다. 그 창에서 편집기 내용이 폼으로 새는 것을 막고, 새 본문이
            // 도착하면 편집기를 다시 세운다.
            const externalSync = attachExternalContentSync(editor as any, {
                name,
                locale: singleLocale,
                multilingual: false,
                readExternal: writeTarget ? () => readFromTarget(singleLocale, false) : undefined,
                seedPath: seed.path,
                seedValue: initialContent,
            });
            registerExternalSync(containerId, externalSync);

            (editor as any).model.document.on('change:data', () => {
                if (isInitializing) return;
                if (!externalSync.shouldEmit()) return;
                const html = (editor as any).getData();
                externalSync.noteEmitted(html);
                syncToForm(name, singleLocale, html, false, tracksChanges, writeTarget);
            });

            isInitializing = false;

            // 초기값 강제 설정 (initialData가 무시되는 경우 대비)
            if (initialContent) {
                const currentData = (editor as any).getData();
                if (!currentData || currentData.trim() === '') {
                    (editor as any).setData(initialContent);
                }
                // 초기 콘텐츠 재동기화 제거 — initLocal이 이미 form state에 반영
            }

            // mode만 설정 (create 모드에서 _mode 미설정 방지)
            if (name) {
                const G7Core = (window as any).G7Core;
                const local = G7Core?.state?.getLocal?.() ?? {};
                if (local.form?.[`${name}_mode`] !== 'html') {
                    G7Core.state.setLocal({ [`form.${name}_mode`]: 'html' });
                }
            }

            // 같은 레이아웃 경로 이동(글 수정 → 새 글 쓰기 등)의 폼 교체는 위 externalSync 가 따라간다
        } catch (err) {
            console.error('[sirsoft-ckeditor5] 에디터 초기화 오류:', err);
            editorInstances.delete(containerId);

            // 편집기를 세우지 못했으므로 평문 입력으로 내려앉는다 (빈 div 로 두지 않는다)
            renderTextareaFallback({
                container,
                name,
                height,
                readOnly: readOnlyNow(),
                placeholder,
                multilingual: false,
                activeLocale: getCurrentLocale(),
                initialContent,
                trackChanges: tracksChanges,
                seedPath: seed.path,
            });
            notifyEditorAssetFailure(
                `ckeditor5-editor:${containerId}`,
                t('editor.asset.label', '편집기'),
                () => retryEditorInit(action, _context, container, false, name),
                t('editor.asset.fallback_notice', '편집기를 불러오지 못했습니다. 임시 입력창으로 전환했습니다. 작성한 내용은 그대로 저장됩니다.')
            );
        }
    }
}
