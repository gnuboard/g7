// e2e:allow 전환 때 떠나는 화면 _localInit 슬롯 은퇴 전달(engine-v1.88.0) — Chrome MCP 실제 키 재실측과 DynamicRenderer.localInitStaleScreenReapply 시험으로 잠근다.
/**
 * TemplateApp 클래스
 * 템플릿 엔진의 모든 모듈을 통합하고 초기화하는 메인 애플리케이션 클래스
 */

import React from 'react';
import { flushSync } from 'react-dom';
import { createRoot as createReactRoot } from 'react-dom/client';
import { Router } from './routing/Router';
import type { Route } from './routing/Router';
import { normalizePathname } from './routing/normalizePathname';
import { documentTitle, type SeoTitlePayload } from './routing/DocumentTitle';
import { LayoutLoader, LayoutLoaderError } from './template-engine/LayoutLoader';
import { TEMPLATE_BOOT_CONFIG_KEYS, hasInlineTemplateConfigKeys, readInlineTemplateConfig } from './template-engine/inlineTemplateConfig';
import type { InitActionDefinition, LayoutScript, ComputedSwitchDefinition } from './template-engine/LayoutLoader';
import { BINDING_CACHE_EPOCH, DataBindingEngine } from './template-engine/DataBindingEngine';
import { evaluateComputedDefinitions } from './template-engine/helpers/ComputedEvaluator';
import { extractSingleBinding } from './template-engine/BindingShape';
import { hasPipes } from './template-engine/PipeRegistry';
import { evaluateRenderCondition } from './template-engine/helpers/RenderHelpers';
import { ComponentRegistry } from './template-engine/ComponentRegistry';
import { DataSourceManager } from './template-engine/DataSourceManager';
import { initTemplateEngine, renderTemplate, destroyTemplate, releaseTemplateRoot, getState, updateTemplateData } from './template-engine';
import { checkLayoutEditorMode } from './template-engine/layout-editor/hooks/useEditorMode';
import { ErrorDisplay } from './template-engine/ErrorDisplay';
import { notifyLocationReplaced } from './template-engine/navigationLinks';
import { toTemplateEngineError, TemplateEngineError } from './template-engine/TemplateEngineError';
import { ErrorPageHandler } from './template-engine/ErrorPageHandler';
import { AuthManager, type AuthType } from './auth/AuthManager';
import { getApiClient } from './api/ApiClient';
import { transitionManager } from './template-engine/TransitionManager';
import { getErrorHandlingResolver } from './error';
import type { ErrorHandlingMap } from './types/ErrorHandling';
import { createLogger, Logger } from './utils/Logger';
import { webSocketManager } from './websocket/WebSocketManager';
import { getModuleAssetLoader, parseModuleAssetsFromConfig, parsePluginAssetsFromConfig, parseBundleUrlsFromConfig } from './modules';
import { getColorSchemeSignal } from './theme/ColorSchemeSignal';
import { SystemBannerManager } from './template-engine/SystemBannerManager';
import {
    installUnloadGuard,
    isDocumentUnloading,
    loadScriptWithRetry,
    markDocumentLeaving,
} from './template-engine/networkResilience';
import { notifyAssetFailure, clearAssetFailure, assetText } from './assets/AssetFailureNotice';
import {
    convertToCurrentMode,
    extStaticUrl,
    stripBasePrefix,
    suffixed,
    withBasePrefix,
} from './support/assetUrl';
import { templateSettingsOwnerFromLayout } from './support/templateSettingsLayout';
import { loadTemplateSettingsLanguage } from './support/templateSettingsLang';
import { fetchStaticFirst } from './support/fetchStaticFirst';
import { resolveUsableLocale } from './support/localeTag';
import {
    isAllowedScriptSrc as isAllowedScriptSrcImpl,
} from './support/scriptSrcPolicy';
import { resetLocalInitTracking } from './template-engine/localInitSlot';
import { buildProgressiveDataInit, isSameScreen, type RenderedScreen } from './template-engine/helpers/dataContextCarryOver';
import { paramSourceOptions } from './template-engine/helpers/translationParamSources';
import { beginLocaleSwitchHandoff, closeLocaleSwitchHandoff, clearLocaleSwitchHandoff } from './template-engine/localeSwitchHandoff';
import { createPublicApi, createTracker, type TrackerHandle } from './analytics';
import { defaultConsentRuntimeDeps, getConsentRuntime, installConsentRuntime } from './consent';
import { defaultSearchHistoryRuntimeDeps, installSearchHistoryRuntime } from './searchHistory';
import { setRules as setRuntimeStyleRules, remove as removeRuntimeStyleRules } from './style/RuntimeStyleSheet';
import {
    mergeScrollRestorationConfig,
    notifyScrollRestoreDataReady,
    resumeScrollSaving,
    runScrollRestore,
    setActiveScrollContainers,
    setScrollMemoryDisabled,
    takeScrollRestoreTicket,
    type ScrollRestorationConfig,
    type ScrollRestoreTicket,
} from './routing/ScrollMemory';
import {
    captureGrownDataSources,
    markDataSourceGrown,
    mergeSnapshotWithFresh,
    unmarkDataSourceGrown,
    takeDataSourceSnapshots,
    type TakenSnapshot,
} from './template-engine/dataSourceSnapshot';
/**
 * DevTools 추적 - G7DevToolsCore.getInstance() 직접 호출 대신 G7Core.devTools를 사용합니다.
 */

const logger = createLogger('TemplateApp');

/**
 * URLSearchParams를 배열 쿼리 파라미터를 지원하는 객체로 변환합니다.
 *
 * 일반 Object.fromEntries(params.entries())는 같은 키의 여러 값 중 마지막 값만 반환합니다.
 * 이 함수는 `key[]` 형태의 키를 배열로 올바르게 파싱합니다.
 *
 * @param params URLSearchParams 객체
 * @returns 파싱된 쿼리 객체 (배열 키는 실제 배열로 변환)
 *
 * @example
 * // URL: ?sales_status[]=on_sale&sales_status[]=sold_out&page=1
 * parseQueryParams(params)
 * // → { 'sales_status[]': ['on_sale', 'sold_out'], page: '1' }
 */
function parseQueryParams(params: URLSearchParams): Record<string, string | string[]> {
    const result: Record<string, string | string[]> = {};

    // 모든 키를 순회
    for (const key of params.keys()) {
        // 이미 처리된 키는 스킵
        if (key in result) continue;

        // 해당 키의 모든 값을 가져옴
        const values = params.getAll(key);

        if (values.length > 1) {
            // 여러 값이 있으면 배열로 저장
            result[key] = values;
        } else if (values.length === 1) {
            // 단일 값
            // key[]로 끝나면 배열로 저장 (URL에서 단일 배열 요소 전송 시)
            if (key.endsWith('[]')) {
                result[key] = values;
            } else {
                result[key] = values[0];
            }
        }
    }

    return result;
}

/**
 * WebSocket(Reverb) 설정 인터페이스
 */
export interface WebSocketConfig {
    /** Reverb 앱 키 */
    appKey: string;
    /** WebSocket 호스트 (기본값: localhost) */
    host?: string;
    /** WebSocket 포트 (기본값: 80) */
    port?: number;
    /** 스키마 (http 또는 https, 기본값: https) */
    scheme?: 'http' | 'https';
}

export interface TemplateAppConfig {
    templateId: string;
    templateType: 'admin' | 'user';
    locale: string;
    debug: boolean;
    /** WebSocket(Reverb) 설정 (선택적) */
    websocket?: WebSocketConfig;
    /**
     * 언어 변경 API 엔드포인트 (선택적)
     *
     * 설정하지 않으면 템플릿 타입에 따라 기본값 사용:
     * - admin: { endpoint: '/api/admin/users/me/language', method: 'PATCH' }
     * - user: { endpoint: '/api/user/profile/update-language', method: 'POST' }
     */
    localeApi?: {
        endpoint: string;
        method: 'POST' | 'PATCH' | 'PUT';
    };
}

/**
 * 업로드 설정 인터페이스
 */
export interface UploadSettings {
    /** 최대 파일 크기 (MB) */
    max_file_size: number;
    /** 허용 확장자 (예: 'jpg,jpeg,png') */
    allowed_extensions: string;
    /** 허용 확장자 포맷 (예: '.jpg,.jpeg,.png') */
    allowed_extensions_formatted: string;
    /** 이미지 최대 너비 */
    image_max_width: number;
    /** 이미지 최대 높이 */
    image_max_height: number;
    /** 이미지 품질 (1-100) */
    image_quality: number;
    /** 썸네일 기능 사용 여부 */
    thumbnail_enabled?: boolean;
    /** 본문 이미지 규격 이름 (기본 lg) */
    thumbnail_content_preset?: string;
    /** 공개 규격 목록 (서버 계산 필드 — 사용 중인 규격만) @since engine-v1.95.0 */
    thumbnail_presets_public?: import('./support/thumbnailUrl').ThumbnailPresetInfo[];
    /** `size` 를 붙여도 되는 서빙 경로 패턴 (서버 계산 필드 — 꺼짐이면 빈 배열) @since engine-v1.95.0 */
    thumbnail_url_patterns?: string[];
}

/**
 * 일반 설정 인터페이스
 */
export interface GeneralSettings {
    site_name: string;
    site_url: string;
    site_description: string;
    admin_email: string;
    language: string;
    timezone: string;
}

/**
 * SEO 설정 인터페이스
 */
export interface SeoSettings {
    [key: string]: any;
}

/**
 * 보안 설정 인터페이스
 */
export interface SecuritySettings {
    force_https: boolean;
    login_attempt_enabled: boolean;
    auth_token_lifetime: number;
    max_login_attempts: number;
    login_lockout_time: number;
}

/**
 * 고급 설정 인터페이스
 */
export interface AdvancedSettings {
    cache_enabled: boolean;
    layout_cache_enabled: boolean;
    layout_cache_ttl: number;
    stats_cache_enabled: boolean;
    stats_cache_ttl: number;
    seo_cache_enabled: boolean;
    seo_cache_ttl: number;
    debug_mode: boolean;
}

/**
 * 프론트엔드 전역 설정 인터페이스
 *
 * admin.blade.php에서 window.G7Config.settings로 주입되어
 * TemplateApp에서 _global.settings로 로드됩니다.
 *
 * config/settings/defaults.json의 frontend_schema에 정의된 카테고리가
 * 동적으로 포함됩니다. 아래는 기본 카테고리들이며,
 * 새로운 카테고리가 추가되어도 인덱스 시그니처로 수용 가능합니다.
 */
export interface FrontendSettings {
    general?: GeneralSettings;
    upload?: UploadSettings;
    seo?: SeoSettings;
    security?: SecuritySettings;
    advanced?: AdvancedSettings;
    /** 동적 카테고리 지원을 위한 인덱스 시그니처 */
    [key: string]: Record<string, any> | undefined;
}

/**
 * 전역 상태 인터페이스
 */
export interface GlobalState {
    sidebarOpen: boolean;
    /** 전체 환경설정 (환경설정에서 관리) */
    settings?: FrontendSettings;
    /** @deprecated uploadSettings 대신 settings.upload 사용을 권장합니다 */
    uploadSettings?: UploadSettings;
    [key: string]: any;
}

/**
 * 서버에서 주입된 에러 정보 인터페이스
 *
 * 미들웨어에서 의존성 미충족 등으로 에러 상태가 감지되면
 * window.G7Error에 에러 정보를 주입합니다.
 */
export interface G7ErrorInfo {
    /** HTTP 에러 코드 (예: 503) */
    code: number;
    /** 렌더링할 에러 레이아웃 경로 (예: 'errors/503') */
    layout: string;
    /** 에러 관련 추가 데이터 (예: 미충족 의존성 목록) */
    data?: any;
}

declare global {
    interface Window {
        __templateApp?: TemplateApp;
        /** 서버에서 주입된 에러 정보 (미들웨어에서 설정) */
        G7Error?: G7ErrorInfo;
    }
}

export class TemplateApp {
    private router: Router | null = null;

    /**
     * 방문자 통계 트래커
     *
     * 사용자 템플릿에서만 만들어집니다 — 관리자 화면까지 세면 인기 페이지 1위가
     * 관리자 대시보드가 되어 통계가 쓸모없어집니다.
     *
     * @since engine-v1.72.0
     */
    private analytics: TrackerHandle | null = null;
    private layoutLoader: LayoutLoader | null = null;
    private errorPageHandler: ErrorPageHandler | null = null;
    private config: TemplateAppConfig;
    private static readonly LOCALE_STORAGE_KEY = 'g7_locale';
    /** 레이아웃을 받는 동안 덮개를 띄우기까지 기다리는 시간(ms) — 캐시된 레이아웃처럼 빠른 전환에서는 띄우지 않는다 @since engine-v1.81.2 */
    private static readonly EARLY_SPINNER_DELAY_MS = 150;
    /** 렌더 뒤 스피너가 새 대상에 붙어 있는지 다시 확인하는 횟수(프레임 단위) @since engine-v1.81.2 */
    private static readonly SPINNER_REATTACH_CHECKS = 3;
    private static readonly CACHE_VERSION_STORAGE_KEY = 'g7_cache_version';
    private globalState: GlobalState;
    private globalStateListeners: Set<(state: GlobalState) => void> = new Set();
    /** 현재 진행 중인 라우트 변경 요청 ID (새 요청 시 이전 요청 무시용) */
    private currentRouteChangeId: number = 0;
    /**
     * 렌더 전 init_actions 실행 깊이 — 0 보다 크면 이 경로의 첫 렌더가 아직 시작되지 않았다 (engine-v1.80.1)
     */
    private preRenderInitDepth: number = 0;
    /**
     * 이 경로의 첫 렌더 뒤로 미룬 동작 — init 단계의 showErrorPage 처럼 렌더가 만들 컨테이너를 기다리는 동작이
     * init 체인(=렌더 시작)을 막지 않게 한다. 경로가 바뀌면 버린다 (engine-v1.80.1)
     */
    private afterRenderTasks: Array<{ routeChangeId: number; run: () => Promise<void> | void; drop: () => void }> = [];
    /**
     * 재시도까지 실패한 레이아웃 스크립트 id 집합.
     *
     * 실패를 어딘가에 남기지 않으면 그 스크립트가 등록하는 핸들러가 전부 미등록이어도
     * 화면에는 "버튼이 안 눌린다" 로만 나타난다. `ModuleAssetLoader` 의 `failedJsAssets`
     * 와 같은 역할이다.
     */
    private failedLayoutScripts: Set<string> = new Set();
    /** 현재 레이아웃의 데이터 소스 정의 (if 조건으로 필터링된 결과 — refetch용) */
    private currentDataSources: any[] = [];
    /**
     * 현재 레이아웃의 원본 데이터 소스 정의 (if 필터링 전 전체).
     *
     * replace:true navigate(탭 전환/필터 변경)로 진입하는 updateQueryParams 경로는
     * 변경된 query 컨텍스트로 데이터소스 if 를 재평가해야 한다. currentDataSources(필터링된
     * 스냅샷)만으로는 직전 진입 시점 조건에 고정되어, 탭 전환 시 다른 탭의 데이터소스가
     * 잘못 선택되는 회귀가 발생한다. 원본을 보존해 재평가 가능하게 한다.
     */
    private currentRawDataSources: any[] = [];
    /** updateQueryParams 호출 번호 발급기 @since engine-v1.79.0 */
    private queryUpdateSeq: number = 0;
    /**
     * 데이터 소스별로 가장 최근에 재조회를 시작한 updateQueryParams 호출 번호.
     * 응답은 이 번호의 호출만 화면에 적용한다 — 탭을 빠르게 오가 호출이 겹칠 때, 늦게 끝난 옛 호출이
     * 새 쿼리 화면의 폼(initLocal)을 옛 응답으로 되돌리지 않게 한다. @since engine-v1.79.0
     */
    private queryUpdateLatestBySource: Map<string, number> = new Map();
    /** 진행 중인 updateQueryParams 호출 번호 → 재조회 중인 데이터 소스 id 목록 @since engine-v1.79.0 */
    private queryUpdateInFlight: Map<number, string[]> = new Map();
    /** 마지막으로 시작한 화면 전환(handleRouteChange)이 끝나면 풀리는 약속 @since engine-v1.79.0 */
    private routeChangeSettled: Promise<void> = Promise.resolve();
    /**
     * 언어 전환이 엔진을 내렸다 올리는 동안만 있는 대기 — 그 사이 시작한 화면 전환은 새 엔진·핸들러가
     * 준비될 때까지 기다린다 (로그인 직후 언어 전환과 홈 이동의 경쟁) @since engine-v1.79.0
     */
    private localeSwitchEngineReady: Promise<void> | null = null;
    /** 현재 라우트 파라미터 (refetch용) */
    private currentRouteParams: Record<string, string> = {};
    /** 현재 쿼리 파라미터 (refetch용) */
    private currentQueryParams: URLSearchParams = new URLSearchParams();
    /** 현재 fetch된 데이터 (refetch 및 get용) */
    private currentFetchedData: Record<string, any> = {};
    /** 현재 레이아웃 이름 (레이아웃 전환 감지용) */
    private currentLayoutName: string = '';
    /**
     * 지금 데이터 컨텍스트를 그린 화면(경로·레이아웃 이름·파라미터·쿼리·데이터소스 정의) — 다음 화면 전환이
     * 앞 화면 값을 이어 쓸지 가리는 기준. 렌더 직전에 기록한다 — `currentRoutePath`·`currentDataSources` 는
     * blocking fetch 전에 바뀌어, 중간에 취소된 전환이면 그려진 화면과 어긋난다 (@since engine-v1.81.2)
     */
    private renderedScreen: RenderedScreen | null = null;
    /**
     * `currentFetchedData` 를 마지막으로 새로 시작한 화면(경로·레이아웃 이름). init 을 기다리다 취소된 전환은
     * `renderedScreen` 을 바꾸지 않지만 받아 둔 데이터는 이미 그 화면 것으로 바꿔 두므로, 그린 화면 판정만으로
     * 이어 쓰면 취소된 화면의 같은 id 값이 돌아온 화면 첫 렌더에 심긴다 (@since engine-v1.82.0)
     */
    private fetchedDataScreen: { path: string; layoutName: string } | null = null;
    /**
     * 지금 화면의 데이터소스 오류 기록(`_dataSourceErrors` 의 원본) — 화면 전환마다 새 객체. 처음 받기(blocking·progressive)와
     * 다시 받기가 같은 객체에 써서 서로의 기록을 덮지 않는다 (@since engine-v1.81.2)
     */
    private routeDataSourceErrors: Record<string, { message: string; status?: number }> = {};
    /** 지금 화면 레이아웃의 transition_overlay 설정 — 다음 전환의 레이아웃을 받는 동안 덮개를 앞당겨 띄울 때 쓴다 (@since engine-v1.81.2) */
    private renderedTransitionOverlay: any = null;
    /** 레이아웃을 받는 동안 덮개를 띄우는 예약 (@since engine-v1.81.2) */
    private earlySpinnerTimer: ReturnType<typeof setTimeout> | null = null;
    /** 앞당겨 띄운 덮개가 보이는 중인지 (@since engine-v1.81.2) */
    private earlySpinnerVisible = false;
    /** 인증 확인 중 표시 띄우기 예약 (engine-v1.95.0, installAuthCheckIndicator 참조) */
    private authCheckIndicatorTimer: ReturnType<typeof setTimeout> | null = null;
    /**
     * 인증 확인이 이 시간 안에 끝나지 않으면 확인 중 표시를 띄운다(ms) — 보통의 빠른 확인에서는 깜빡이지 않을 만큼, 첫 요청이 늦는
     * 서버 일시 오류에서는 백지로 느껴지기 전에 (설계 확정 2026-11-08, 브라우저 실측)
     */
    private static readonly AUTH_CHECK_INDICATOR_DELAY_MS = 500;
    /** 포커스 가능한 요소 (언어 전환 뒤 포커스 되돌리기, engine-v1.95.0) */
    private static readonly FOCUSABLE_SELECTOR = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';
    /** 언어 전환 뒤 포커스 자리를 다시 보는 최대 횟수(16ms 간격) — 다시 그린 화면의 커밋·지연 부품 로드를 기다린다 */
    private static readonly LOCALE_FOCUS_RESTORE_ATTEMPTS = 30;
    /**
     * 다시 받기로 받은 값의 요청 주소 경로(데이터 소스 id 별) — 다른 경로로 다시 받기를 시작하면 앞 값을 받기 전으로
     * 돌리는 기준. 화면 전환마다 비운다 (@since engine-v1.81.2)
     */
    private refetchPathBySource: Map<string, string> = new Map();
    /** 데이터 소스별 마지막으로 시작한 다시 받기 번호 — 겹친 다시 받기는 마지막 것만 화면에 적용한다 (@since engine-v1.81.2) */
    private refetchSeqBySource: Map<string, number> = new Map();
    /** 다시 받기 번호 발급기 (@since engine-v1.81.2) */
    private refetchSeq = 0;
    /**
     * 진행 중인 화면 처리(handleRouteChange)가 더 새 이동에 밀렸음을 알리는 약속 — Router 가 대기열에 새 이동을 넣으면 푼다.
     * 화면 처리는 오래 기다리는 자리(blocking·progressive 응답)에서 이것과 경주해 곧바로 물러난다 (@since engine-v1.82.0)
     */
    private routeSupersede: { routeChangeId: number; promise: Promise<'superseded'>; resolve: () => void } | null = null;
    /** 화면을 옮기는 동안 입력을 막으려고 `inert` 를 건 요소 (@since engine-v1.82.0) */
    private routeInertElements: HTMLElement[] = [];
    /**
     * 같은 화면 쿼리 갱신이 다시 받는 중인 데이터 소스 id(값은 그대로 둔 채) — 흐림 판정이 「받는 중」으로 보게
     * 전환 상태에 알린다 (@since engine-v1.82.0)
     */
    private queryRefetchingSources: Set<string> = new Set();
    /**
     * 화면 처리가 시작돼 새 화면을 아직 그리지 않았는지 — 그동안 끝난 다시 받기가 전환 상태(흐림)를 끄지 않게 한다 (@since engine-v1.82.0)
     */
    private routeChangeInFlight = false;
    /**
     * 새 화면을 그리기 전(미룬 blocking onSuccess·init_actions)에 다시 받은 소스의 initLocal 수집 상자 (@since engine-v1.95.0).
     * 종전에는 그 다시 받기가 initLocal 을 `_localInit` 갱신으로만 넘겨, SPA 진입이면 떠나는 화면 문맥에 적용됐다가 새 화면 렌더가
     * 버렸고, 첫 진입이면 대기열을 거쳐 첫 렌더 뒤 적용되며 그 사이 init_actions 가 같은 키에 쓴 값을 통째로 덮었다. 상자가 열려 있으면
     * 받는 즉시 정본 `_local` 에 쓰고(뒤이은 setState 가 그 위에 쌓인다) 키만 적어 두며, 렌더 직전에 닫으면서 그 키의 현재 값을 첫 렌더
     * 상태(`_local`·`_localInit`)에 싣는다.
     */
    private preRenderInitCollector: { keys: Set<string>; force?: unknown } | null = null;
    /**
     * 언어 전환으로 같은 화면을 다시 그릴 때 이어 쓸 화면 상태 (@since engine-v1.79.0)
     * - path: 전환을 시작한 경로 (다른 경로로 가면 쓰지 않는다)
     * - local: 전환 직전 `_local` — 재진입의 init·initLocal 대신 이 값으로 그린다
     */
    private pendingLocaleSwitch: { path: string; local: Record<string, any> } | null = null;
    /** 데이터 소스 정의(currentDataSources)를 마지막으로 채운 라우트 경로 — 오류 화면 등 다른 화면에서 쓰지 않게 대조 (@since engine-v1.79.0) */
    private currentRoutePath: string | null = null;
    /** 이번 언어 전환 재진입이 전환 직전 상태를 실제로 소비했는지 — 재진입이 중간에 실패하면 수동 소스를 다시 받지 않는다 (@since engine-v1.79.0) */
    private localeSwitchConsumed = false;
    /** 템플릿 레벨 에러 핸들링 설정 */
    private templateErrorHandling: ErrorHandlingMap | null = null;
    /** 템플릿 config.json 의 `scroll_restoration` (뒤로/앞으로 가기·새로고침 스크롤 기본값) @since engine-v1.85.0 */
    private templateScrollRestoration: unknown = null;
    /** 지금 화면의 합친 스크롤 복원 설정 — 떠날 때 스냅샷과 함께 기억할 상태 경로를 읽는다 @since engine-v1.85.0 */
    private currentScrollConfig: ScrollRestorationConfig | null = null;
    /**
     * 인증 확인 불가 화면이 스크롤 기억을 멈춘 채 두었는지 — 그 화면은 뒤로 가기·새로고침 표시가 멈춘 저장을 다시 켜지 않는다(오류 화면
     * 위치가 그 히스토리 항목의 기억을 덮지 않게). 이동 표시 없이 이어지는 다음 화면 처리(언어 전환 재진입)가 저장을 다시 켜며,
     * 저장을 실제로 켠 자리에서만 내린다(화면 처리가 밀려 켜지 못하면 다음 처리로 넘어간다)
     * @since engine-v1.95.0
     */
    private scrollSavingHeldByErrorScreen = false;
    /** 현재 WebSocket 구독 키 (라우트 변경 시 해제용) */
    private currentWebSocketSubscriptions: string[] = [];
    /** 확장 기능 캐시 버전 (모듈/플러그인 활성화 시 갱신됨) */
    private extensionCacheVersion: number = 0;
    /** 현재 레이아웃의 전역 헤더 규칙 (API 호출 시 자동 적용) */
    private currentGlobalHeaders: any[] = [];
    /**
     * 전환 오버레이 — target 미지정 시의 덮개 `<div>`, 또는 target 지정 시 런타임 규칙 핸들.
     * 둘 다 `remove()` 로 걷는다(engine-v1.91.0: `<style>` 요소 대신 `RuntimeStyleSheet` 핸들).
     * @since engine-v1.23.0
     */
    private transitionOverlayEl: { remove(): void } | null = null;
    /** 스켈레톤 오버레이 React 루트 @since engine-v1.24.0 */
    private skeletonOverlayRoot: any = null;
    /** 스켈레톤 오버레이 컨테이너 DOM 요소 @since engine-v1.24.0 */
    private skeletonOverlayContainer: HTMLDivElement | null = null;
    /** spinner 재생성용 상태 (renderTemplate 후 새 DOM에 재마운트) @since engine-v1.29.0 */
    private _spinnerState: {
        target: string;
        fallbackTarget?: string;
        spinnerConfig?: { component?: string; text?: string };
        resolvedText: string;
    } | null = null;

    /**
     * 모달 데이터 소스 레지스트리
     *
     * 모달이 열릴 때 ModalDataSourceWrapper가 등록하고,
     * 닫힐 때 해제합니다. refetchDataSource에서 currentDataSources에
     * 없는 데이터 소스를 여기서 검색합니다.
     *
     * @since 1.18.0
     */
    private modalDataSources: Map<string, any[]> = new Map();

    /**
     * 서버가 이 요청에 정한 로케일 — 저장된 언어가 꺼진 언어일 때 사이트 기본 언어 다음 후보.
     *
     * @since engine-v1.81.0
     */
    private serverLocale: string | undefined;

    constructor(config: TemplateAppConfig) {
        // 전역 상태 초기화
        this.globalState = {
            sidebarOpen: false,
        };

        // window.G7Config에서 초기 설정값 로드
        this.loadG7Config();

        // 레거시 로케일 키 마이그레이션
        this.migrateLocaleStorage();

        // 로케일 우선순위:
        // 1. localStorage g7_locale 값 (사용자가 명시적으로 선택한 언어)
        // 2. 서버에서 전달한 로케일 (로그인 사용자의 users.language 값)
        // 3. 기본값 ('ko')
        // 로그인 상태면 init() 이 인증 프리로드 뒤 첫 렌더 전에 회원 언어(users.language)로 다시 맞춘다
        // — alignLocaleWithMemberLanguage (engine-v1.79.0)
        //
        // SetLocale 미들웨어 우선순위:
        // - 로그인 사용자: users.language (최우선)
        // - 비로그인 사용자: Accept-Language 헤더
        // - 기본값: config('app.locale')
        //
        // 저장된 언어가 꺼진 언어(언어팩 비활성 등)면 주 언어가 같은 지원 언어 → 사이트 기본 언어 → 서버 언어 순으로
        // 연다 — 종전에는 꺼진 언어로 부팅해 화면이 영어로 떨어졌다 (engine-v1.81.0, 공개 #148 D8). 저장값(g7_locale)은
        // 고쳐 쓰지 않는다: 언어팩 업데이트·잠깐 끄기 동안 들어온 비회원의 선택이 지워지지 않고, 팩이 다시 켜지면
        // 다음 방문부터 그 언어로 돌아온다(설계 확정 2026-10-19). 지원 목록을 모르면 종전대로.
        this.serverLocale = config.locale;
        const savedLocale = this.loadLocaleFromStorage();
        const finalLocale = savedLocale
            ? resolveUsableLocale(savedLocale, this.globalState.appConfig, config.locale ?? null) || config.locale || 'ko'
            : config.locale || 'ko';

        this.config = {
            ...config,
            locale: finalLocale,
        };

        if (savedLocale && savedLocale !== finalLocale) {
            logger.log('Saved locale is not an active locale, opening with:', savedLocale, '→', finalLocale);
        }

        // localStorage 값이 없을 때만 서버 설정을 저장
        // (사용자가 선택한 언어를 보존)
        if (!savedLocale && config.locale) {
            this.saveLocaleToStorage(config.locale);
        }

        // 서버가 찍은 <html lang> 은 요청 언어 기준이라 사용자가 고른 언어와 다를 수 있다
        this.syncDocumentLang(finalLocale);
    }

    /**
     * window.G7Config에서 초기 설정값을 전역 상태에 로드합니다.
     *
     * admin.blade.php에서 주입된 G7Config.settings, plugins, modules를
     * _global로 로드하여 프론트엔드 전역에서 사용할 수 있게 합니다.
     *
     * 하위 호환성을 위해 _global.uploadSettings도 함께 설정합니다.
     */
    private loadG7Config(): void {
        if (typeof window !== 'undefined' && (window as any).G7Config) {
            const g7Config = (window as any).G7Config;

            // 전체 settings 로드
            if (g7Config.settings) {
                this.globalState.settings = g7Config.settings;
                logger.log('Loaded settings from G7Config:', Object.keys(g7Config.settings));

                // 하위 호환성: uploadSettings도 설정 (deprecated)
                if (g7Config.settings.upload) {
                    this.globalState.uploadSettings = g7Config.settings.upload;
                }
            }

            // 플러그인 설정 로드
            if (g7Config.plugins) {
                this.globalState.plugins = g7Config.plugins;
                logger.log('Loaded plugin settings from G7Config:', Object.keys(g7Config.plugins));
            }

            // 모듈 설정 로드
            if (g7Config.modules) {
                this.globalState.modules = g7Config.modules;
                logger.log('Loaded module settings from G7Config:', Object.keys(g7Config.modules));
            }

            // 활성 템플릿 공개 설정 로드 (engine-v1.94.0) — 이 화면 종류(사용자·관리자)의 활성 템플릿 하나의
            // `frontend_schema` 노출값(평면 객체). `_global.plugins` 대칭. 키가 없는 옛 코어에서는 만들지 않는다.
            if (g7Config.templateSettings && typeof g7Config.templateSettings === 'object') {
                this.globalState.templateSettings = g7Config.templateSettings;
                logger.log('Loaded template settings from G7Config:', Object.keys(g7Config.templateSettings));
            }

            // 앱 config 로드 (config() 기반 설정값)
            if (g7Config.appConfig) {
                this.globalState.appConfig = g7Config.appConfig;
                logger.log('Loaded appConfig from G7Config:', Object.keys(g7Config.appConfig));
            }

            // 활성 모듈·플러그인 식별자 목록 (engine-v1.84.0)
            // `_global.modules` 는 공개 설정이 있는 활성 모듈만 담아 「켜져 있나」를 판정할 수 없다. 레이아웃은
            // `{{_global.activeModules?.includes('id') ?? true}}` 로 판정한다 — 이 키가 없는 옛 코어에서는 `?? true` 로
            // 「켜짐」이 된다. 원본 G7Config.activeModules(메타 객체 배열)는 편집기·핸들러 대기가 읽으므로 그대로 둔다.
            this.loadActiveExtensionIdentifiers(g7Config, 'activeModules');
            this.loadActiveExtensionIdentifiers(g7Config, 'activePlugins');
        }
    }

    /**
     * G7Config 의 활성 확장 메타 배열에서 식별자만 뽑아 같은 이름의 전역 상태로 싣는다.
     *
     * 배열이 아니면(옛 서버·키 없음) 전역 상태를 만들지 않는다 — 가드 식의 `?? true` 가 「켜짐」으로 읽게.
     * 빈 배열은 「켜진 확장 없음」이므로 빈 배열로 싣는다.
     *
     * @param g7Config window.G7Config
     * @param key activeModules | activePlugins
     * @since engine-v1.84.0
     */
    private loadActiveExtensionIdentifiers(g7Config: any, key: 'activeModules' | 'activePlugins'): void {
        const list = g7Config?.[key];
        if (!Array.isArray(list)) {
            return;
        }

        this.globalState[key] = list
            .map((meta: any) => (typeof meta === 'string' ? meta : meta?.identifier))
            .filter((identifier: unknown): identifier is string => typeof identifier === 'string' && identifier !== '');
    }

    /**
     * routes.json의 path/redirect 문자열 내 {{expression}}을 평가합니다.
     * 레이아웃 JSON과 동일한 표현식 문법을 지원합니다.
     *
     * 컨텍스트: { _global: this.globalState } (loadG7Config()으로 채워진 상태)
     */
    private resolveRouteExpressions(routes: Route[]): Route[] {
        const bindingEngine = new DataBindingEngine();
        const context = { _global: this.globalState };

        return routes.map(route => {
            const updated = { ...route };

            if (updated.path && updated.path.includes('{{')) {
                const originalPath = updated.path;
                updated.path = bindingEngine.resolveBindings(updated.path, context);
                // 이중 슬래시 정리 (빈 값 치환 시 //cart → /cart)
                updated.path = updated.path.replace(/\/\/+/g, '/') || '/';

                // 안전장치: 치환 실패로 {{...}} 잔존 시 경고 + 표현식 제거 fallback
                if (updated.path.includes('{{')) {
                    logger.warn('Route expression resolution failed, using fallback:', originalPath);
                    updated.path = originalPath.replace(/\{\{[^}]+\}\}/g, '').replace(/\/\/+/g, '/') || '/';
                }
            }
            if (updated.redirect && updated.redirect.includes('{{')) {
                const originalRedirect = updated.redirect;
                updated.redirect = bindingEngine.resolveBindings(updated.redirect, context);
                updated.redirect = updated.redirect.replace(/\/\/+/g, '/') || '/';

                if (updated.redirect.includes('{{')) {
                    logger.warn('Route redirect expression resolution failed:', originalRedirect);
                    updated.redirect = originalRedirect.replace(/\{\{[^}]+\}\}/g, '').replace(/\/\/+/g, '/') || '/';
                }
            }

            return updated;
        });
    }

    /**
     * 첫 화면 레이아웃을 미리 요청합니다 (@since engine-v1.96.0).
     *
     * 부팅은 routes 를 받은 뒤 확장 번들을 다 싣고서야 첫 라우트를 처리해, 레이아웃 PHP 왕복이 번들 로드 뒤에 시작됐다.
     * routes 를 받은 직후 현재 경로의 레이아웃을 `LayoutLoader.prefetchLayout()` 으로 요청해 두면, 첫 라우트 처리
     * (`handleRouteChange` → `loadLayout`)는 Promise 캐시로 같은 요청을 쓴다. 실패하면 캐시에서 지워져 본 호출이 다시 받는다.
     *
     * 리다이렉트·인증 필요(가드)·미리보기(`__preview__`)·매칭 없음·서버 오류 셸(`G7Error`)·레이아웃 편집기 경로는 요청하지
     * 않는다 — 쓰지 않을 요청을 만들지 않는다. 미리 요청은 첫 렌더를 바꾸지 않는 최적화라 어떤 실패도 부팅을 막지 않는다.
     *
     * @param routesData routes 응답의 data (`{ routes: Route[] }`)
     */
    private prefetchInitialLayout(routesData: { routes?: unknown } | null | undefined): void {
        try {
            if (typeof window === 'undefined' || !this.layoutLoader || !Array.isArray(routesData?.routes)) {
                return;
            }
            if ((window as any).G7Error || checkLayoutEditorMode(window.location.pathname)) {
                return;
            }
            const routes = this.resolveRouteExpressions(routesData.routes as Route[]);
            // base-path:allow 라우트 대조용으로 접두사를 벗긴다(navigateToCurrentPath 와 같은 순서)
            const matched = Router.matchRoutes(routes, stripBasePrefix(normalizePathname(window.location.pathname)));
            const route = matched?.route;
            if (!route || route.redirect || route.auth_required || !route.layout || route.layout.startsWith('__preview__')) {
                return;
            }
            logger.log('Prefetching initial layout:', route.layout);
            this.layoutLoader.prefetchLayout(this.config.templateId, route.layout).catch((error) => {
                logger.warn('Initial layout prefetch failed (route change will retry):', error);
            });
        } catch (error) {
            logger.warn('Initial layout prefetch skipped:', error);
        }
    }

    /**
     * 레거시 로케일 키를 새 키로 마이그레이션
     *
     * 기존 'locale', 'g7_template_locale' 키를 'g7_locale'로 통일합니다.
     */
    private migrateLocaleStorage(): void {
        const legacyKeys = ['locale', 'g7_template_locale'];

        for (const legacyKey of legacyKeys) {
            try {
                const value = localStorage.getItem(legacyKey);
                if (value && value !== localStorage.getItem(TemplateApp.LOCALE_STORAGE_KEY)) {
                    // 새 키로 복사
                    localStorage.setItem(TemplateApp.LOCALE_STORAGE_KEY, value);
                    logger.log(`Migrated locale from '${legacyKey}' to '${TemplateApp.LOCALE_STORAGE_KEY}'`);
                }
                // 레거시 키 제거
                localStorage.removeItem(legacyKey);
            } catch (error) {
                logger.warn(`Failed to migrate locale key '${legacyKey}':`, error);
            }
        }
    }

    /**
     * 애플리케이션 초기화
     */
    async init(): Promise<void> {
        try {
            // 디버그 모드 설정
            Logger.getInstance().setDebug(this.config.debug);
            logger.log('Initializing with config:', this.config);

            // 문서 이탈 감지 가드 설치 — 새로고침으로 버려지는 문서의 요청 실패에
            // 에러 화면을 그리지 않기 위함 (@since engine-v1.53.0)
            installUnloadGuard();

            // 색상 테마 중립 표식 — 확장 CSS 가 템플릿 다크 방식과 무관하게 `<html data-g7-color-scheme>` 만
            // 보도록, 확장 자산을 싣기 전에 관찰을 시작한다 (@since engine-v1.94.0)
            this.startColorSchemeSignal();

            // 1. 템플릿 엔진 초기화, ComponentRegistry, routes.json, 사용자 정보를 병렬 로딩
            const componentRegistry = ComponentRegistry.getInstance();
            const authManager = AuthManager.getInstance();
            // 인증 확인을 다시 묻는 동안(서버 일시 오류) 백지 대신 확인 중 표시 — preloadAuth 보다 먼저 구독한다 (설계 확정 2026-11-08)
            this.installAuthCheckIndicator(authManager);

            // 캐시 버전 시드 — blade 주입값(현재 렌더와 동일 버전) 우선, 부재 시 localStorage 폴백.
            // localStorage 만 보면 stale 버전으로 첫 burst 가 나가고 config 핸드셰이크가
            // routes + lang 을 통째로 재로드하는 이중 로드가 발생한다 (공개 #122, @since engine-v1.61.0)
            const injectedCacheVersion =
                typeof window !== 'undefined' ? Number((window as any).G7Config?.cache_version) || 0 : 0;
            const storedCacheVersion =
                injectedCacheVersion > 0 ? injectedCacheVersion : this.loadCacheVersionFromStorage() || 0;

            // 템플릿 설정 — 셸이 template.json 의 `expose` 선언 키를 실었고 부팅이 읽는 키가 모두 있으면 config API 를
            // 부르지 않는다(첫 화면 전 PHP 1왕복 제거). 캐시 버전은 셸 주입값(API 응답의 cache_version 과 같은 서버 값)이다.
            // 키가 하나라도 빠졌거나 주입 버전이 없으면 종전처럼 API (@since engine-v1.96.0)
            const inlineTemplateConfig = readInlineTemplateConfig();
            const useInlineTemplateConfig = injectedCacheVersion > 0
                && hasInlineTemplateConfigKeys(inlineTemplateConfig, TEMPLATE_BOOT_CONFIG_KEYS);

            // 3. LayoutLoader 초기화 (캐시 버전 설정) — routes 를 받는 즉시 첫 레이아웃을 미리 요청하려고 병렬 로딩 전에 만든다
            // (@since engine-v1.96.0). 캐시 버전이 아래 핸드셰이크로 바뀌면 setCacheVersion 이 미리 받은 것을 비운다
            // 셸 주입 버전(렌더 시점 서버 값)만 먼저 건다 — 저장소 버전은 낡았을 수 있고, config 가 버전을 주지 못하면 종전처럼
            // 버전 없이 받아야 한다(낡은 `?v` 가 세션 내내 남지 않게)
            this.layoutLoader = new LayoutLoader(componentRegistry);
            if (injectedCacheVersion > 0) {
                this.layoutLoader.setCacheVersion(injectedCacheVersion);
            }
            const authPreload = authManager.preloadAuth(this.config.templateType === 'admin' ? 'admin' : 'user');

            const [_, __, routesData, ___, templateConfig] = await Promise.all([
                // 템플릿 엔진 초기화 (다국어 파일 병렬 로드)
                initTemplateEngine({
                    templateId: this.config.templateId,
                    templateType: this.config.templateType,
                    locale: this.config.locale,
                    debug: this.config.debug,
                    cacheVersion: storedCacheVersion,
                }),
                // ComponentRegistry 로딩 (components.json)
                componentRegistry.loadComponents(
                    this.config.templateId,
                    this.config.templateType,
                    storedCacheVersion
                ),
                // routes.json 로딩 (저장된 캐시 버전 사용)
                // 정적 게시본(bake) 우선 — miss 면 즉시 종전 API 로 폴백 (공개 #122).
                // legacy 측은 네트워크 일시 실패(응답 없음)에만 재시도. HTTP 에러는 아래 체인이 종전대로 throw.
                // base-path:allow 첫 인자는 `extStaticUrl()` 산출물 아니면 null 이다 — 삼항이라 게이트가 형태를 읽지 못한다.
                fetchStaticFirst(
                    storedCacheVersion > 0
                        ? extStaticUrl(`templates/${this.config.templateId}/routes.json`, storedCacheVersion)
                        : null,
                    suffixed(`/api/templates/${this.config.templateId}/routes`, 'json', storedCacheVersion > 0 ? storedCacheVersion : null),
                    { label: 'routes.json' }
                )
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`Failed to load routes: ${response.statusText}`);
                        }
                        return response.json();
                    })
                    .then(result => {
                        if (!result.success) {
                            throw new Error('Failed to load routes from API');
                        }
                        // 첫 레이아웃 미리 요청 — 인증 확인이 끝난 뒤(토큰이 정해진 뒤) 시작하고 기다리지 않는다.
                        // 레이아웃은 인증 헤더에 따라 걸러지고, 401 이면 토큰을 지우고 다시 받으므로 부팅 인증 확인과 겹치지 않게 한다.
                        // 캐시 버전이 셸 주입값(렌더 시점 서버 값)일 때만 한다 — 저장소 버전은 낡았을 수 있어 아래 핸드셰이크가
                        // 버전을 바꾸면 옛 버전 요청이 늦게 끝나며 현재 레이아웃 기록·캐시 항목을 건드릴 수 있다
                        // 토큰이 있는데 인증 확인이 통과하지 못했으면(만료·서버 오류) 미리 요청하지 않는다 — 그 요청이 401 → 토큰 제거 →
                        // 토큰 없이 재시도의 첫 시도가 되면, 실패가 캐시에서 지워진 뒤 본 요청은 「토큰이 있었다」 표시(hadToken →
                        // 세션 만료 안내) 없이 끝난다. 종전 경로(첫 라우트 처리)에 맡긴다
                        if (injectedCacheVersion > 0) {
                            void authPreload.then((authenticated) => {
                                if (!authenticated && getApiClient().getToken()) {
                                    return;
                                }
                                this.prefetchInitialLayout(result.data);
                            });
                        }
                        return result.data;
                    })
                    .catch(error => {
                        logger.error('Error loading routes:', error);
                        throw error;
                    }),
                // 사용자 정보 프리로드 (에러 발생 시 무시)
                authPreload,
                // 템플릿 config.json 로딩 (errorHandling 파싱) — 셸에 실렸으면 그 값
                useInlineTemplateConfig
                    ? Promise.resolve({ ...inlineTemplateConfig, cache_version: injectedCacheVersion })
                    : fetch(suffixed(`/api/templates/${this.config.templateId}/config`, 'json'))
                    .then(response => {
                        if (!response.ok) {
                            // config.json 로드 실패는 무시 (선택적)
                            return null;
                        }
                        return response.json();
                    })
                    .then(result => {
                        if (!result?.success || !result?.data) {
                            return null;
                        }
                        return result.data;
                    })
                    .catch(error => {
                        logger.warn('Error loading template config:', error);
                        return null;
                    }),
            ]);

            logger.log('Template Engine initialized');
            logger.log('ComponentRegistry loaded');
            logger.log('Routes data loaded');
            logger.log('User info preloaded');

            // 로그인 상태면 화면 언어를 회원이 설정한 언어(users.language)에 맞춘다 (@since engine-v1.79.0).
            // 이 브라우저에 남은 언어(g7_locale)가 회원 언어와 다르면(다른 기기에서 언어를 바꾼 경우 등) 화면은 브라우저 언어,
            // 서버(필수 언어 검증·확장 목록 이름)는 회원 언어로 섞였다. 첫 렌더 전에 맞춰 다시 그리지 않게 한다.
            await this.alignLocaleWithMemberLanguage(authManager, storedCacheVersion);
            logger.log('Template config loaded:', templateConfig);

            // 확장 기능 캐시 버전 저장 (모듈/플러그인 활성화 시 갱신됨)
            if (templateConfig?.cache_version !== undefined) {
                // 재로드 판정 기준은 "이번 burst 가 실제 사용한 버전" — stale localStorage 와
                // 비교하면 blade 시드로 이미 최신 URL 을 쓴 경우에도 재로드가 발화한다 (공개 #122)
                const previousVersion = storedCacheVersion > 0 ? storedCacheVersion : null;
                this.extensionCacheVersion = templateConfig.cache_version;
                this.saveCacheVersionToStorage(this.extensionCacheVersion);
                logger.log('Extension cache version:', this.extensionCacheVersion);

                // 캐시 버전이 변경된 경우 routes.json 재로드 필요
                if (previousVersion !== null && previousVersion !== this.extensionCacheVersion) {
                    logger.log('Cache version changed, reloading routes...');
                    // routes.json을 새 캐시 버전으로 다시 로드
                    // 재로드는 **새 버전** 정적 경로를 조합한다 — 아직 미게시면 404 →
                    // fetchStaticFirst 가 legacy 로 즉시 폴백 (공개 #122)
                    const newRoutesData = await fetchStaticFirst(
                        extStaticUrl(`templates/${this.config.templateId}/routes.json`, this.extensionCacheVersion),
                        suffixed(`/api/templates/${this.config.templateId}/routes`, 'json', this.extensionCacheVersion),
                        { label: 'routes.json (reload)' }
                    )
                        .then(response => {
                            if (!response.ok) {
                                throw new Error(`Failed to reload routes: ${response.statusText}`);
                            }
                            return response.json();
                        })
                        .then(result => {
                            if (!result.success) {
                                throw new Error('Failed to reload routes from API');
                            }
                            return result.data;
                        });

                    // Router에 새 routes 설정 (아래에서 Router 초기화 후 적용됨)
                    if (Array.isArray(newRoutesData.routes)) {
                        newRoutesData.routes = this.resolveRouteExpressions(newRoutesData.routes);
                        // routesData를 갱신 (const 변수이므로 객체 속성만 변경)
                        Object.assign(routesData, newRoutesData);
                        logger.log('Routes reloaded with new cache version');
                    }

                    // 다국어 데이터도 새 캐시 버전으로 재로드
                    try {
                        const { TranslationEngine } = await import('./template-engine/TranslationEngine');
                        const translationEngine = TranslationEngine.getInstance();
                        translationEngine.setCacheVersion(this.extensionCacheVersion);
                        const locale = this.config.locale || 'ko';
                        const fallbackLocale = 'en';
                        await translationEngine.loadTranslations(this.config.templateId, locale, '/api', true);
                        if (locale !== fallbackLocale) {
                            await translationEngine.loadTranslations(this.config.templateId, fallbackLocale, '/api', true);
                        }
                        logger.log('Translations reloaded with new cache version');
                    } catch (translationError) {
                        logger.error('Failed to reload translations:', translationError);
                    }
                }
            }

            // 템플릿 레벨 스크롤 복원 기본값 (@since engine-v1.85.0) — 레이아웃 meta·이동 액션이 덮어쓴다
            this.templateScrollRestoration = templateConfig?.scroll_restoration ?? null;

            // 템플릿 레벨 에러 핸들링 설정 저장 및 ErrorHandlingResolver에 등록
            if (templateConfig?.errorHandling) {
                this.templateErrorHandling = templateConfig.errorHandling;
                const errorHandlingResolver = getErrorHandlingResolver();
                errorHandlingResolver.setTemplateConfig(this.templateErrorHandling);

                logger.log('Template errorHandling registered:', this.templateErrorHandling);
            }

            // 2. AuthManager 이벤트 핸들러 등록
            authManager.on('logout', () => {
                logger.log('User logged out');
            });

            authManager.on('authStateChange', (state) => {
                logger.log('Auth state changed:', state);
            });

            logger.log('AuthManager event handlers registered');

            // 2.1 방문자 동의 런타임 (사용자 템플릿 전용, engine-v1.78.0)
            //
            // `preloadAuth` 가 끝난 뒤에 시작한다 — 인증 여부가 정해져야 조회 방식을 고를 수 있다. 비인증이면 토큰
            // 없이 부른다(서버에서 폐기된 토큰이 남은 방문자가 그 토큰으로 부르면 401 → 공개 페이지에서 로그인 화면으로
            // 튕긴다 — 방어는 defaultConsentRuntimeDeps.fetchSnapshot). 확장 에셋보다 먼저 세워 확장이 부팅 때
            // `_global.consent` 와 `G7Core.consent` 를 바로 읽을 수 있게 한다. 첫 조회는 기다리지 않는다.
            if (this.config.templateType === 'user') {
                installConsentRuntime(
                    defaultConsentRuntimeDeps(
                        (snapshot) => this.setGlobalState({ consent: snapshot }),
                        // `_global` 사본 전체를 되쓰는 쓰기가 consent 를 옛 값으로 되돌리면 런타임이 되싣는다
                        (listener) => this.onGlobalStateChange((state) => listener((state as any).consent)),
                    ),
                    (window as any).G7Config?.consentInitial,
                );

                // 2.2 최근 검색어 런타임 (사용자 템플릿 전용, engine-v1.87.0)
                // 동의 런타임과 같은 자리 — `preloadAuth` 뒤라 회원 여부가 정해져 있다. 이미 회원이면 브라우저(비회원)
                // 목록을 서버에 병합하고, 이후 로그인(authStateChange false→true)마다 같은 병합을 한다. 기다리지 않는다.
                installSearchHistoryRuntime(defaultSearchHistoryRuntimeDeps());
            }

            // 2.5 ApiClient에 onUnauthorized 콜백 설정
            // 토큰 갱신 실패 시 로그인 페이지로 리다이렉트
            const apiClient = getApiClient();
            const authType = this.config.templateType === 'admin' ? 'admin' : 'user';

            apiClient.setOnUnauthorized(() => {
                logger.log('Unauthorized - redirecting to login page');

                // 토큰 삭제
                apiClient.removeToken();

                // onUnauthorized 콜백이 발동했다는 것은 토큰이 서버에서 거부되었다는 의미
                // (토큰을 싣지 않고 보낸 요청의 401 은 ApiClient 가 걸러 호출자에게 돌려주므로 이 콜백까지 오지 않는다
                // — engine-v1.88.2. 데이터소스는 토큰이 없으면 required 요청을 아예 보내지 않는다).
                // 즉 사용자는 로그인된 상태였다가 세션이 만료된 케이스이므로
                // reason='session_expired' 를 부여해 로그인 페이지에서 안내 토스트가 노출되도록 한다.
                // base-path:allow 복귀 주소는 브라우저가 그대로 열 값이라 접두사를 품은 원본을 쓴다
                const returnUrl = window.location.pathname + window.location.search;
                const loginUrl = authManager.getLoginRedirectUrl(
                    authType as AuthType,
                    returnUrl,
                    'session_expired'
                );
                // 이동 응답이 오기 전(수백 ms)에 같은 401 로 실패한 데이터소스·액션이 떠날 화면에 오류 토스트를
                // 그리지 않도록 이탈 가드를 미리 켠다(engine-v1.78.2).
                markDocumentLeaving();
                // base-path:allow getLoginRedirectUrl() 가 접두사를 붙인 값이다.
                window.location.href = loginUrl;
            });

            logger.log('ApiClient onUnauthorized callback registered');

            // 3. LayoutLoader 캐시 버전 확정 — 병렬 로딩 전에 만든 인스턴스를 쓴다. 버전이 같으면 미리 요청한 레이아웃을 그대로 둔다
            if (this.extensionCacheVersion > 0) {
                this.layoutLoader.setCacheVersion(this.extensionCacheVersion);
            }

            logger.log('LayoutLoader initialized:', this.layoutLoader);

            // 3.5 ErrorPageHandler 초기화 (DataSourceManager 의존성 주입)
            this.errorPageHandler = this.createErrorPageHandler();

            logger.log('ErrorPageHandler initialized with DataSourceManager');

            // 3.6 서버에서 주입된 에러 상태 확인 (503 의존성 미충족 등)
            // window.G7Error가 있으면 에러 페이지만 렌더링하고 초기화 종료
            if (await this.handleServerError()) {
                logger.log('Server error handled, skipping normal initialization');
                return;
            }

            // 4. Router 초기화 및 라우트 설정
            this.router = new Router(this.config.templateId);

            if (Array.isArray(routesData.routes)) {
                const resolvedRoutes = this.resolveRouteExpressions(routesData.routes);
                this.router.setRoutes(resolvedRoutes);
            } else {
                throw new Error('Invalid routes data format');
            }

            logger.log('Router initialized:', this.router);
            logger.log('Routes set:', this.router.getRoutes());

            // 6. ActionDispatcher에 navigate 함수 및 setGlobalState 주입
            const { getActionDispatcher } = await import('./template-engine');
            const actionDispatcher = getActionDispatcher();

            if (actionDispatcher) {
                actionDispatcher.setDefaultContext({
                    navigate: (path: string) => this.router?.navigate(path),
                });
                this.bindLoginPathResolver(actionDispatcher);

                // setGlobalState 함수 주입
                actionDispatcher.setGlobalStateUpdater((updates: any, opts?: { render?: boolean }) => this.setGlobalState(updates, opts));

                logger.log('Navigate function and setGlobalState injected to ActionDispatcher');
            }

            // 7. 모듈/플러그인 에셋 로드 (핸들러 등록 위해 초기 라우트 처리 전에 실행)
            await this.loadExtensionAssets();

            // 7.5 템플릿 핸들러 등록 (window.G7TemplateHandlers에서)
            // components.iife.js의 initTemplate()은 window.load 이벤트에서 핸들러를 등록하지만,
            // app.init()은 DOMContentLoaded에서 시작되므로 init_actions가 window.load 전에 실행될 수 있음.
            // 이를 방지하기 위해 초기화 시점에 직접 등록합니다.
            this.reinitializeTemplateHandlers();

            // 8. 라우트 변경 이벤트 핸들러 등록
            // 진행 중 화면 전환의 끝을 기록한다 — 언어 전환이 엔진을 내리기 전에 기다린다 (engine-v1.79.0)
            this.router.on('routeChange', (route: Route) => {
                const run = this.handleRouteChange(route);
                this.routeChangeSettled = run.then(() => undefined, () => undefined);
                return run;
            });

            // 진행 중인 이동 뒤에 새 이동이 대기열에 들어왔다 — 진행 중인 화면 처리는 낡았다 (@since engine-v1.82.0).
            // 세대를 올려 그 화면의 늦은 응답(성공 처리·오류 처리·initLocal·렌더)을 모두 버리게 하고, 기다리는 자리에서
            // 곧바로 물러나게 해 Router 가 새 이동을 바로 시작하게 한다.
            this.router.on('navigationSuperseded', () => this.supersedeRouteChange());

            // 8.1 방문자 통계 트래커
            //
            // 라우터가 핸들러들을 Promise.all 로 기다리므로 이 구독은 **동기로 반환**한다.
            // 트래커 내부가 전송을 다음 틱으로 미루기 때문에 화면 전환이 비콘만큼
            // 늦어지지 않는다.
            this.setupAnalytics();

            // 8.5 routeNotFound 이벤트 핸들러 등록 (404 에러 페이지 처리)
            this.router.on('routeNotFound', (path: string) => this.handleRouteNotFound(path));

            // 8.5.1 인증 확인 불가(서버 일시 오류) — 로그인 화면 대신 503 오류 화면 (engine-v1.95.0)
            this.router.on('authUnavailable', ({ path }: { path: string }) => this.handleAuthUnavailable(path));

            // 8.6 레이아웃 편집기 모드 가드
            //
            // URL 이 `/admin/layout-editor/:identifier` 패턴이면 라우터 매칭을 건너뛰고
            // 직접 renderTemplate 호출 — template-engine.ts 의 checkLayoutEditorMode 분기가
            // LayoutEditorChrome 을 같은 reactRoot + 코어 컨텍스트 안에서 렌더한다.
            //
            // 이 가드가 없으면 `/admin/layout-editor/...` 가 일반 라우트에 매칭되지 않아
            // routeNotFound → 404 페이지 렌더 흐름을 타게 되고, 그 안의 renderTemplate
            // 호출에서야 비로소 편집기 분기가 작동한다. 결과적으로 화면은 정상이지만
            // 콘솔에 `[Router] No route matched` 워닝 + 불필요한 `/api/layouts/.../404.json`
            // fetch 가 발생하며, 후속 Phase 에서 라우트 의존 기능 도입 시 회귀 위험이 있다.
            if (typeof window !== 'undefined' && checkLayoutEditorMode(window.location.pathname)) {
                logger.log('Layout editor mode detected — skipping router match');
                // 편집 모드에서는 스크롤 기억·복원을 끈다 — 편집 중 위치가 튀지 않게 (@since engine-v1.85.0)
                setScrollMemoryDisabled(true);
                await renderTemplate({
                    containerId: 'app',
                    layoutJson: { components: [] } as any,
                    dataContext: {},
                    translationContext: {
                        templateId: this.config.templateId,
                        locale: this.config.locale,
                    },
                });
                logger.log('Template App initialized in layout editor mode');
                return;
            }

            // 8.7 브라우저 탭 제목 — 사용자 템플릿은 검색엔진 제목과 같은 규칙으로 document.title 을 정한다 (@since engine-v1.86.0).
            // 관리자 템플릿은 「{화면 제목} - {사이트 이름} 관리자」(@since engine-v1.88.0). 레이아웃 편집기는 위에서 돌아갔고,
            // 사용자 템플릿이 편집 중 경로가 되면 isSuppressed 가 막는다.
            this.configureDocumentTitle();

            // 9. 초기 라우트 처리
            this.router.navigateToCurrentPath();

            logger.log('Template App initialized successfully');
        } catch (error) {
            logger.error('Initialization failed:', error);
            this.showInitError(error as Error);
        }
    }

    /**
     * 모듈/플러그인 에셋 로드 (서버측 병합 번들)
     *
     * window.G7Config.bundleUrls 에서 병합 번들 URL 을 읽어 모듈 번들 →
     * 플러그인 번들 순으로 로드한다. 각 번들은 활성 확장 IIFE 를 priority 순으로
     * 이어붙인 단일 파일이며, 로드 즉시 각 IIFE 가 자가등록(핸들러/리스너)을
     * 실행한다. 개별 로딩(loadActiveExtensionAssets)과 실행 계약은 동일하다.
     *
     * 모듈 → 플러그인 순서를 유지하는 이유: gdpr preblocker 등 인터셉터가
     * 플러그인 번들 내 priority 최상단으로 오되 모듈보다는 뒤에 실행된다
     * (2번들 구조). bundleUrls 가 없으면(구버전 blade) 개별 로딩으로 폴백한다.
     *
     * @since engine-v1.52.0 (서버측 번들 로딩으로 전환)
     */
    private async loadExtensionAssets(): Promise<void> {
        try {
            const moduleAssetLoader = getModuleAssetLoader();
            const bundleUrls = parseBundleUrlsFromConfig();

            // bundleUrls 부재 시 개별 로딩 폴백 (회귀 안전)
            if (!bundleUrls) {
                await this.loadExtensionAssetsIndividually();
                // 설정 화면 묶음은 부팅 때 싣지 않는다 — 그 화면에 들어갈 때 그 템플릿 것만 싣는다(공개 #167).
                await moduleAssetLoader.loadExtensionCssOverrides();
                await moduleAssetLoader.loadCustomAssets();

                return;
            }

            // 모듈 번들 → 플러그인 번들 순서 (gdpr 는 플러그인 번들 내 최상단)
            await moduleAssetLoader.loadBundle('module', bundleUrls.moduleJs, bundleUrls.moduleCss);
            await moduleAssetLoader.loadBundle('plugin', bundleUrls.pluginJs, bundleUrls.pluginCss);

            // 템플릿이 공급한 설정 화면 부품 묶음은 **여기서 싣지 않는다** (공개 #167).
            //
            // 종전에는 설치된 전 템플릿(꺼진 것 포함)의 묶음을 부팅 때 한꺼번에 실어, 관리자 화면 어디서나
            // 다른 템플릿의 `settings.css` 가 함께 실렸다. 그 CSS 의 범위 제한 없는 Tailwind 유틸리티가
            // 활성 관리자 템플릿의 반응형 변형 규칙을 이겼다. 이제는 설정 화면 레이아웃으로 이동할 때
            // `handleRouteChange()` 가 **그 템플릿 것만** 싣는다.
            //
            // 템플릿의 확장 CSS 덮기 파일은 확장 번들 뒤에 붙인다 — 같은 특이도의 확장 규칙을
            // 나중에 와서 덮는다(engine-v1.94.0). 운영자 자산보다는 앞이다.
            await moduleAssetLoader.loadExtensionCssOverrides();

            // 운영자가 덧붙인 자산은 **마지막**에 붙인다 — CSS 는 나중에 온 규칙이 이기므로,
            // 확장 번들보다 뒤에 와야 재정의가 성립한다.
            await moduleAssetLoader.loadCustomAssets();

            logger.log('Extension bundle assets loaded successfully');
        } catch (error) {
            // 에셋 로드 실패는 경고만 출력하고 앱 계속 진행
            logger.warn('Failed to load extension assets:', error);
        }
    }

    /**
     * 색상 테마 중립 표식 관찰을 시작하고 `G7Core.colorScheme` 을 노출한다.
     *
     * 선언은 서버가 활성 템플릿 `template.json` 의 `features.color_scheme` 을 `G7Config.colorScheme` 으로
     * 넣어 준다. 실패해도 부팅을 막지 않는다 — 표식이 없으면 확장 CSS 는 라이트 모양으로 남을 뿐이다.
     *
     * @returns 없음
     * @since engine-v1.94.0
     */
    private startColorSchemeSignal(): void {
        try {
            const signal = getColorSchemeSignal();
            signal.start();

            (window as any).G7Core = (window as any).G7Core || {};
            (window as any).G7Core.colorScheme = {
                get: () => signal.get(),
                getDeclaration: () => signal.getDeclaration(),
            };
        } catch (error) {
            logger.warn('Failed to start color scheme signal:', error);
        }
    }

    /**
     * 개별 확장 에셋 로드 (bundleUrls 부재 시 폴백)
     *
     * window.G7Config.moduleAssets/pluginAssets 에서 확장별 개별 URL 을 읽어
     * priority 순으로 각각 로드한다. 서버측 번들이 준비되지 않은 구버전 blade
     * 환경 회귀 안전용.
     */
    private async loadExtensionAssetsIndividually(): Promise<void> {
        const moduleAssetLoader = getModuleAssetLoader();

        const moduleAssets = parseModuleAssetsFromConfig();
        if (moduleAssets.length > 0) {
            logger.log('Loading module assets (individual fallback):', moduleAssets.map(m => m.identifier));
            await moduleAssetLoader.loadActiveExtensionAssets(moduleAssets);
        }

        const pluginAssets = parsePluginAssetsFromConfig();
        if (pluginAssets.length > 0) {
            logger.log('Loading plugin assets (individual fallback):', pluginAssets.map(p => p.identifier));
            await moduleAssetLoader.loadActiveExtensionAssets(pluginAssets);
        }
    }

    /**
     * 방문자 통계 트래커를 켭니다.
     *
     * 관리자 템플릿에서는 만들지 않습니다 — 관리자가 사용자 사이트를 볼 때의 방문은
     * 사용자 템플릿에서 잡히고, 관리자 화면 자체는 통계 대상이 아닙니다.
     *
     * @returns 없음
     *
     * @since engine-v1.72.0
     */
    private setupAnalytics(): void {
        try {
            if (this.config.templateType !== 'user') return;

            const config = (window as any).G7Config ?? {};
            const settings = config.settings?.analytics;

            if (!settings || settings.enabled === false) return;

            this.analytics = createTracker({
                settings,
                // 동의 관리 제공자가 있는지는 서버가 계산해 싣는다(동의 제공자 선택 상태가 none 이 아님) —
                // 코어는 동의를 관리하는 확장이 무엇인지 모른다.
                consentPluginActive: settings.consent_provider === true,
                // 판정 출처는 코어 동의 런타임이다 — 방문자 통계는 범용 방문자 동의 계약의 소비자다.
                consentSource: getConsentRuntime(),
                locale: this.config.locale,
                getAuthToken: () => {
                    try {
                        return localStorage.getItem('auth_token');
                    } catch {
                        return null;
                    }
                },
                translate: (key: string) => (window as any).G7Core?.t?.(key) ?? key,
            });

            if (!this.analytics) return;

            (window as any).G7Core = (window as any).G7Core || {};
            (window as any).G7Core.analytics = createPublicApi(this.analytics);

            // 첫 화면도 라우터가 `navigateToCurrentPath()` 로 routeChange 를 한 번 낸다. 아래에서
            // 직접 알린 그 한 번을 거르지 않으면 모든 첫 로드가 페이지뷰 2건이 되고, 한 쪽만
            // 보고 떠난 방문이 이탈로 잡히지 않는다. 그 뒤의 이동은 전부 그대로 센다.
            // 라우터가 알리는 `route.path` 는 끝·연속 슬래시를 정규형으로 바꾸고 접두사를 벗긴 앱 기준 경로다 — 같은
            // 기준으로 맞춘다. 원본 주소로 비교하면 `/x/` 진입이나 하위 폴더 배치에서 첫 알림을 거르지 못해 첫 화면
            // 페이지뷰가 2건이 된다 (engine-v1.84.0)
            const initialPath = stripBasePrefix(normalizePathname(window.location.pathname));
            let initialRouteChangeSeen = false;

            // 라우트 구독은 동기로 반환한다 — 라우터가 핸들러를 기다리기 때문이다.
            this.router?.on('routeChange', (route: Route) => {
                if (!initialRouteChangeSeen) {
                    initialRouteChangeSeen = true;

                    if ((route as any)?.path === initialPath) return;
                }

                this.analytics?.tracker.trackPageview(route);
            });

            // 404 등 라우터가 routeChange 를 내지 않는 경우까지 첫 화면을 세려면 여기서 한 번
            // 알려야 한다. 매칭이 안 되면 라우트 없이 보낸다 — 제목은 경로로 떨어진다.
            const initialMatch = this.router?.match(stripBasePrefix(window.location.pathname));
            this.analytics.tracker.trackPageview(initialMatch?.route ?? null);
        } catch (error) {
            // 통계 초기화 실패가 사이트 부팅을 막지 않는다.
            logger.warn('Analytics tracker initialization skipped:', error);
        }
    }

    /**
     * 라우트 변경 핸들러
     */
    private async handleRouteChange(route: Route): Promise<void> {
        // 이 이동의 스크롤 복원 정보(뒤로/앞으로 가기·새로고침이면 기억한 위치) — 라우터가 표시한 직후 동기로 가져간다 (@since engine-v1.85.0)
        const scrollTicket = takeScrollRestoreTicket();
        // 인증 확인 불가 화면이 멈춘 채 둔 스크롤 기억 — 이동 표시 없이 온 화면 처리(언어 전환 재진입)가 끝에서 다시 켠다. 여기서는
        // 내리지 않는다: 이 처리가 더 새 처리에 밀리면 끝에서 켜지 못하므로, 실제로 켠 처리가 내려야 뒤 처리가 이어받는다.
        // 표시가 있으면 그 이동이 정한다(새 이동은 라우터가 이미 켰고, 뒤로 가기·새로고침은 복원이 켠다) (@since engine-v1.95.0)
        if (scrollTicket !== null) {
            this.scrollSavingHeldByErrorScreen = false;
        }
        let scrollConfig: ScrollRestorationConfig | null = null;
        // 떠나는 화면에서 더보기로 늘어난 데이터소스를 그 항목 키로 기억한다 — 돌아오면 그 데이터로 먼저 그린다 (@since engine-v1.85.0)
        if (scrollTicket !== null) {
            captureGrownDataSources(
                scrollTicket.fromKey,
                (id) => this.currentFetchedData[id],
                this.currentScrollConfig?.snapshot.state ?? [],
                (path) => this.readScrollStatePath(path),
                this.scrollSnapshotContext(),
            );
        }
        let dataSnapshots: TakenSnapshot = { sources: new Map(), state: {} };
        /** 스냅샷이 있으면 다시 받은 값에 반영한다(revalidate 끄면 스냅샷 그대로) */
        const applySnapshot = (id: string, fresh: unknown): unknown => {
            const snapshot = dataSnapshots.sources.get(id);
            if (!snapshot || scrollConfig === null) {
                return fresh;
            }
            return scrollConfig.snapshot.revalidate
                ? mergeSnapshotWithFresh(snapshot, fresh, scrollConfig.snapshot.item_key)
                : snapshot.data;
        };
        let scrollRestoreStarted = false;
        const startScrollRestore = (ticket: ScrollRestoreTicket | null, config: ScrollRestorationConfig | null): void => {
            // 더 새 화면 처리가 시작됐으면 이 화면의 복원으로 새 화면 스크롤을 옮기지 않는다
            if (scrollRestoreStarted || ticket === null || config === null || routeChangeId !== this.currentRouteChangeId) {
                return;
            }
            scrollRestoreStarted = true;
            void runScrollRestore(ticket, config);
        };

        // 언어 전환이 엔진을 다시 올리는 중이면 새 엔진·핸들러 준비를 기다린다 (engine-v1.79.0) —
        // 기다리지 않으면 내려간 엔진에 데이터 갱신과 init_actions 가 닿는다
        if (this.localeSwitchEngineReady) {
            await this.localeSwitchEngineReady;
        }

        // 새 요청 ID 생성 (이전 요청 무시용)
        const routeChangeId = ++this.currentRouteChangeId;

        // 브라우저 탭 제목 — 이동을 시작한 순간 새 라우트 제목(+접미사)으로 바꾸고 앞 화면 레이아웃과의 연결을 끊는다.
        // 데이터를 받으면 bind/recompute 가 같은 규칙으로 바꾼다 — 앞 화면 제목이 남지 않는다 (@since engine-v1.86.0)
        documentTitle.beginRoute(route);

        // 이 화면 처리가 대기열의 새 이동에 밀렸음을 알릴 약속 (@since engine-v1.82.0)
        {
            let resolveSupersede: () => void = () => undefined;
            const supersedePromise = new Promise<'superseded'>((resolve) => {
                resolveSupersede = () => resolve('superseded');
            });
            this.routeSupersede = { routeChangeId, promise: supersedePromise, resolve: resolveSupersede };
        }
        // 앞 화면 처리가 걸어 둔 입력 잠금·쿼리 갱신 대기 표시·폼 시딩 요청 기록을 걷는다 (@since engine-v1.82.0)
        this.releaseRouteInert();
        this.setQueryRefetchingSources([], true);

        // 화면을 옮기기 시작한 순간부터 「받는 중」이다 (@since engine-v1.82.0) — 종전에는 레이아웃·blocking 응답을 다 받은 뒤
        // (렌더 직전)에야 전환 상태를 켜, 그동안 앞 화면이 흐림 없이 그대로 조작됐다(글 수정 → 새 글에서 응답 전까지 앞 글 폼).
        // 첫 진입(그린 화면 없음)은 종전대로 렌더 직전에 켠다.
        if (this.renderedScreen) {
            transitionManager.setPending(true);
            this.routeChangeInFlight = true;
        }

        // 앞 경로가 렌더 전에 미뤄 둔 동작(init 의 showErrorPage 등)은 새 화면에 쓰지 않는다 (engine-v1.80.1)
        this.dropAfterRenderTasks();

        // 진행 중인 쿼리 갱신(updateQueryParams)의 기록을 비운다 — 늦게 끝난 그 호출의 응답이 새 화면의
        // 같은 id 소스에 적용되거나 덮개·대기 표시를 붙잡지 않게 한다 (engine-v1.79.0)
        this.queryUpdateLatestBySource.clear();
        this.queryUpdateInFlight.clear();
        // 앞 화면의 다시 받기 기록도 비운다 — 늦게 끝난 앞 화면 다시 받기를 버리고, 새 화면의 같은 id 와 대상 비교를 하지 않는다 (engine-v1.81.2)
        this.refetchPathBySource.clear();
        this.refetchSeqBySource.clear();

        // engine-v1.17.4: 페이지 전환 시 전역 상태 컨텍스트 초기화
        // - __g7ForcedLocalFields: 비동기 setLocal fallback에서 설정된 강제 필드
        // - __g7ActionContext: 이전 페이지의 액션 컨텍스트 (stale setState 방지)
        // - __g7PendingLocalState: 이전 페이지의 pending 상태
        (window as any).__g7ForcedLocalFields = undefined;
        (window as any).__g7ActionContext = undefined;
        (window as any).__g7PendingLocalState = undefined;
        // 밀려서 렌더까지 가지 못한 앞 화면 처리의 렌더 전 수집 상자를 닫는다 — 새 처리는 자기 상자를 연다 (@since engine-v1.95.0)
        this.preRenderInitCollector = null;
        // engine-v1.24.6: 추가 전역 변수 초기화 (이전 페이지 잔존 방지)
        // - __g7LastSetLocalSnapshot: getLocal() fallback — 이전 페이지 setLocal 스냅샷 잔존
        // - __g7SetLocalOverrideKeys: setLocal override 키 — useLayoutEffect 미처리 시 잔존
        // - __g7SequenceLocalSync: sequence 핸들러 동기화 — 이전 페이지 sequence 상태 잔존
        (window as any).__g7LastSetLocalSnapshot = undefined;
        (window as any).__g7SetLocalOverrideKeys = undefined;
        (window as any).__g7SequenceLocalSync = undefined;
        // [engine-v1.43.0+] 자동바인딩 경로 레지스트리 — 이전 페이지 컴포넌트의 언마운트가 라우트 전환과
        // 경쟁할 수 있으므로 강제 재초기화. undefined 대신 빈 Map을 써서 경쟁 상태의 이전 페이지 cleanup이
        // 이후에 registry.delete() 시도할 때 참조 오류 방지.
        (window as any).__g7AutoBindingPaths = new Map<string, number>();

        try {
            logger.log('Route changed:', route, 'requestId:', routeChangeId);

            // 설정 화면 CSS 적용 범위는 **아래 두 throw 보다 먼저** 바꾼다 (공개 #167).
            //
            // `LayoutLoader` 미초기화·`route.layout` 부재는 catch 로 떨어져 `showRouteError()` 가 새 오류
            // 화면을 그린다. 그 길이 토글 뒤에 있으면 앞 화면(설정 화면)의 CSS 가 켜진 채 그 화면에 남는다.
            // 레이아웃 이름이 없으면 소유자는 어차피 `null` 이라 여기서 불러도 판정이 같다.
            // (@since engine-v1.99.5)
            const settingsOwner = templateSettingsOwnerFromLayout(route.layout);

            // 지금 보는 설정 화면의 주인이 아닌 설정 CSS 는 **끈다**. 적재를 지연시켜도 한 번 실은 `<link>` 는
            // 문서에 남으므로, 가두기가 적용되지 않은 제3자 템플릿의 설정 화면을 한 번 열면 그 뒤 관리자 화면이
            // 계속 덮인다(실측 2026-12-01). 번들 템플릿은 가둬져 있어 무해하지만 같은 규칙으로 다룬다.
            getModuleAssetLoader().applyTemplateSettingsCssScope(settingsOwner);

            if (!this.layoutLoader) {
                throw new Error('LayoutLoader is not initialized');
            }

            // 0. 레이아웃을 받는 동안의 덮개 — 앞 화면의 덮개 설정(베이스 레이아웃 공통)으로 잠시 뒤 띄운다 (@since engine-v1.81.2).
            // 종전에는 덮개를 새 레이아웃을 받은 뒤에야 띄워, 서버가 느리면 주소만 바뀐 채 앞 화면이 표시도 없이 수 초 남았다.
            this.scheduleEarlySpinner(routeChangeId);

            // 1. 레이아웃 JSON 로드
            if (!route.layout) {
                throw new Error('Route layout is not defined');
            }

            // 1-1. 템플릿 설정 화면이면 **그 템플릿** 부품 묶음을 싣는다 (공개 #167).
            //
            // 종전에는 설치된 전 템플릿의 묶음을 부팅 때 전부 실어, 다른 템플릿의 `settings.css` 가
            // 관리자 화면 전체의 반응형 유틸리티를 덮었다. 이제 이 화면에 들어올 때 하나만 싣는다.
            //
            // 레이아웃을 받는 동안 **함께** 받고 렌더 전에 기다린다 — 부품 등록이 끝난 뒤 그려야
            // 설정 화면이 빈 화면으로 한 번 깜빡이지 않는다. 적재 함수는 실패해도 reject 하지 않고
            // 기존 자산 실패 안내(「다시 시도」)를 띄우므로, 묶음이 없는 템플릿이어도 화면 전환은 끝난다.
            //
            // 적재 함수는 스스로 실패를 삼키지만, 여기서도 한 번 더 받아 둔다 — 그 약속이 reject 하면
            // 이 화면 처리 전체가 오류 화면으로 떨어져 「설정 화면 하나가 관리자 화면을 멈춘다」가 된다.
            //
            // 문구도 **같은 시점에** 받는다 — 그 템플릿 설정 문구는 공개 다국어 응답에서 빠졌고(꺼진 템플릿의 존재와
            // 문구가 무인증으로 나갔다), 이제 관리자 인증 경로로 그 템플릿 것만 받아 `{소유}.{묶음}` 으로 등록한다.
            const settingsBundleReady = settingsOwner !== null
                ? Promise.all([
                    getModuleAssetLoader().loadTemplateSettingsBundle(settingsOwner),
                    loadTemplateSettingsLanguage(settingsOwner, this.config.templateId, this.config.locale),
                ]).then(() => {
                    // 방금 실은 장도 이 화면의 것으로 켠다 — 적재가 끝난 뒤에야 `<link>` 가 생긴다.
                    //
                    // **더 새 이동에 밀렸으면 건드리지 않는다.** 밀린 처리가 늦게 끝나면서 적용 범위를 자기
                    // 주인으로 되돌리면, 이미 새 화면을 그린 뒤에 앞 화면 CSS 가 켜지고 새 화면 CSS 가 꺼진다.
                    //
                    // 세대 비교만으로는 모자라다 — 「경로 없음」·「인증 확인 불가」 화면은 세대를 올리지 않아
                    // (`handleRouteChange` 가 아니다) 뒤로 가기로 없는 주소에 닿는 사이 이 약속이 끝나면
                    // 비교가 그대로 통과한다. 그래서 적용 범위의 주인이 그대로인지도 로더가 함께 본다.
                    if (routeChangeId === this.currentRouteChangeId) {
                        getModuleAssetLoader().reapplyTemplateSettingsCssScope(settingsOwner);
                    }
                }).catch((error) => {
                    logger.warn('Template settings bundle load rejected:', error);
                })
                : null;

            // 시스템 레이아웃: __preview__ 는 프리뷰 API 엔드포인트로 매핑
            let layoutPath = route.layout;
            const isPreviewMode = layoutPath === '__preview__';
            if (isPreviewMode && route.params?.token) {
                layoutPath = `__preview__/${route.params.token}`;
            }

            const layoutData = await this.layoutLoader.loadLayout(
                this.config.templateId,
                layoutPath
            );

            if (settingsBundleReady !== null) {
                await settingsBundleReady;
            }

            // 새 요청이 들어왔으면 현재 요청 무시
            if (routeChangeId !== this.currentRouteChangeId) {
                logger.log('Route change cancelled (newer request exists):', routeChangeId);
                return;
            }

            logger.log('Layout loaded:', layoutData);

            // 스크롤 복원 설정 — 템플릿 기본값 위에 이 화면의 meta 를 덮어쓴다(이동 액션 returnScroll 은 기억에 실려 온다) (@since engine-v1.85.0)
            scrollConfig = mergeScrollRestorationConfig(this.templateScrollRestoration, (layoutData as any)?.meta?.scroll_restoration);
            setActiveScrollContainers(scrollConfig.containers);
            this.currentScrollConfig = scrollConfig;
            // 뒤로/앞으로 가기로 돌아온 화면 — 유효 시간 안의 더보기 스냅샷을 가져온다 (@since engine-v1.85.0)
            if (scrollTicket !== null && scrollTicket.type === 'pop' && scrollConfig.snapshot.enabled && scrollConfig.mode !== 'none') {
                dataSnapshots = takeDataSourceSnapshots(scrollTicket.key, scrollConfig.snapshot.ttl_seconds, this.scrollSnapshotContext());
            }

            // 1.4 확장 컴포넌트 등록 누락 관측 (렌더 전에 원인을 가리킨다)
            this.reportMissingExtensionComponents(layoutData);

            // 1.5 레이아웃 레벨 에러 핸들링 설정을 ErrorHandlingResolver에 등록
            const errorHandlingResolver = getErrorHandlingResolver();
            if (layoutData.errorHandling) {
                errorHandlingResolver.setLayoutConfig(layoutData.errorHandling);

                logger.log('Layout errorHandling registered:', layoutData.errorHandling);
            } else {
                // 이전 레이아웃의 설정 초기화
                errorHandlingResolver.clearLayoutConfig();
            }

            // 2. data_sources 조건부 필터링 및 분류
            const rawDataSources = layoutData.data_sources || [];

            // Router에서 전달받은 query 정보 사용 (window.location.search 대신)
            // 배열 쿼리 파라미터 지원 (key[]=[...] 형태)
            const queryObject: Record<string, string | string[]> = route.query || {};

            // queryObject를 URLSearchParams로 변환 (배열 값 지원)
            const queryParams = new URLSearchParams();
            for (const [key, value] of Object.entries(queryObject)) {
                if (Array.isArray(value)) {
                    for (const item of value) {
                        queryParams.append(key, item);
                    }
                } else {
                    queryParams.set(key, value);
                }
            }

            // 조건 평가용 컨텍스트 구성 (route, query, _global)
            const conditionContext = {
                route: route.params || {},
                query: queryObject,
                _global: this.globalState,
            };

            // 2.5 외부 스크립트 로드 (scripts 속성 처리)
            if (layoutData.scripts && Array.isArray(layoutData.scripts)) {
                await this.loadLayoutScripts(layoutData.scripts, conditionContext);
            }

            // DataSourceManager를 사용하여 조건부 필터링
            const { DataSourceManager, getActionDispatcher } = await import('./template-engine');

            // 스크립트·모듈을 기다리는 동안 새 요청이 들어왔으면 이 화면의 상태(데이터 소스 정의·경로·named_actions)를
            // 심지 않는다 — 늦게 깨어난 앞 요청이 새 화면의 값을 덮었다 (@since engine-v1.82.0)
            if (routeChangeId !== this.currentRouteChangeId) {
                logger.log('Route change cancelled after layout scripts (newer request exists):', routeChangeId);
                return;
            }
            const dataSourceManager = new DataSourceManager();

            // 프리뷰 모드 설정: ActionDispatcher에 억제 모드 적용 + 전역 상태 플래그 + 배너 표시
            // @since engine-v1.26.1
            if (isPreviewMode) {
                const actionDispatcher = getActionDispatcher();
                if (actionDispatcher) {
                    actionDispatcher.setPreviewMode(true);
                }

                // _global.__isPreview 플래그 주입 (레이아웃 JSON에서 조건부 렌더링에 사용 가능)
                this.setGlobalState({ __isPreview: true });

                // 프리뷰 안내 배너 표시
                SystemBannerManager.show({
                    id: 'preview-mode',
                    message: {
                        ko: '\u26a0 미리보기 모드 — 페이지 이동이 비활성화됩니다',
                        en: '\u26a0 Preview Mode — Navigation is disabled',
                    },
                    background: 'linear-gradient(90deg, #f59e0b, #d97706)',
                    color: 'white',
                });

                logger.log('Preview mode activated');
            } else {
                // 프리뷰 모드 해제 (이전 프리뷰 상태가 남아있을 수 있으므로)
                const actionDispatcher = getActionDispatcher();
                if (actionDispatcher?.isPreviewMode()) {
                    actionDispatcher.setPreviewMode(false);
                    SystemBannerManager.hide('preview-mode');
                }
            }

            // globalHeaders 설정 (레이아웃에서 정의한 전역 헤더)
            // 클래스 속성에 저장하여 refetchDataSource에서도 사용
            this.currentGlobalHeaders = layoutData.globalHeaders || [];
            if (this.currentGlobalHeaders.length > 0) {
                dataSourceManager.setGlobalHeaders(this.currentGlobalHeaders);
                // ActionDispatcher에도 globalHeaders 설정
                const actionDispatcher = getActionDispatcher();
                if (actionDispatcher) {
                    actionDispatcher.setGlobalHeaders(this.currentGlobalHeaders);
                }
                logger.log('globalHeaders set:', this.currentGlobalHeaders.map((h: any) => h.pattern));
            }

            // named_actions 설정 (레이아웃에서 정의한 재사용 가능 액션)
            if (layoutData.named_actions && Object.keys(layoutData.named_actions).length > 0) {
                const actionDispatcher = getActionDispatcher();
                if (actionDispatcher) {
                    actionDispatcher.setNamedActions(layoutData.named_actions);
                }
            }

            // if 조건에 따라 데이터 소스 필터링 (같은 id 중 조건 만족하는 첫 번째만 선택)
            const dataSources = dataSourceManager.filterByCondition(rawDataSources, conditionContext);

            if (rawDataSources.length !== dataSources.length) {
                logger.log('Data sources filtered by condition:', {
                    before: rawDataSources.map((s: any) => s.id),
                    after: dataSources.map((s: any) => s.id),
                });
            }

            const blockingSources = dataSources.filter(
                (source: any) => source.loading_strategy === 'blocking'
            );
            // WebSocket 소스는 이벤트 리스너(실시간 알림)이지 데이터 제공자가 아님
            // Step 6에서 별도로 구독 처리되므로 progressive 목록에서 제외
            // 포함 시 progressiveDataInit에서 undefined로 초기화되어 blur_until_loaded가 영구 블러됨
            const progressiveAndBackgroundSources = dataSources.filter(
                (source: any) => (source.loading_strategy || 'progressive') !== 'blocking' && source.type !== 'websocket'
            );

            // 2.5 transition 오버레이: blocking 데이터 fetch 전 또는 wait_for 명시 시 표시 (@since engine-v1.24.0, wait_for engine-v1.30.0)
            // blocking 데이터 로딩 대기 시간 또는 progressive 데이터 fetch 완료까지 skeleton/spinner UI 표시
            // 3단계 타겟팅: target → fallback_target → fullpage (@since engine-v1.24.2)
            //
            // wait_for: progressive 데이터소스를 명시적으로 spinner 가드 대상으로 등록
            // - background/websocket 데이터소스는 의도상 사용자 차단 불가 → 자동 무시
            // - 존재하지 않는 ID 도 자동 무시 (검증은 백엔드 UpdateLayoutContentRequest 에서 수행)
            const waitForIds: string[] = Array.isArray((layoutData.transition_overlay as any)?.wait_for)
                ? ((layoutData.transition_overlay as any).wait_for as string[])
                : [];
            const waitForActive = waitForIds.length > 0 && dataSources.some((source: any) =>
                waitForIds.includes(source.id)
                && source.type !== 'websocket'
                && (source.loading_strategy || 'progressive') !== 'background'
            );
            // 앞당겨 띄운 덮개 예약은 여기서 끝낸다. 새 레이아웃에 덮개 설정이 없으면 걷고, 있으면 아래 표시나 렌더 직전 표시가 이어받는다
            this.cancelEarlySpinnerTimer();
            if (this.earlySpinnerVisible) {
                this.earlySpinnerVisible = false;
                const nextOverlay: any = layoutData.transition_overlay;
                if (!nextOverlay || (typeof nextOverlay === 'object' && !nextOverlay.enabled)) {
                    this.hideTransitionOverlay();
                }
            }
            if ((blockingSources.length > 0 || waitForActive) && layoutData.transition_overlay) {
                const overlayConfig: any = typeof layoutData.transition_overlay === 'boolean'
                    ? { enabled: layoutData.transition_overlay, style: 'opaque' }
                    : layoutData.transition_overlay;
                if (overlayConfig.enabled && overlayConfig.style === 'skeleton' && overlayConfig.skeleton?.component && overlayConfig.target) {
                    this.renderSkeletonOverlay(overlayConfig.target, overlayConfig.skeleton, layoutData, overlayConfig.fallback_target);
                } else if (overlayConfig.enabled && overlayConfig.style === 'spinner' && overlayConfig.target) {
                    this.renderSpinnerOverlay(overlayConfig.target, overlayConfig.spinner, overlayConfig.fallback_target);
                }
            }

            // 3. blocking 데이터 소스 먼저 fetch (렌더링 전에 완료 필요)
            let blockingData: Record<string, any> = {};
            // 이 화면의 데이터소스 오류 기록 — 다시 받기(refetchDataSource)도 같은 객체에 쓴다 (@since engine-v1.81.2)
            const dataSourceErrors: Record<string, { message: string; status?: number }> = {};
            this.routeDataSourceErrors = dataSourceErrors;
            // initLocal 옵션으로 초기화할 로컬 상태
            let localInit: Record<string, any> = {};
            // initIsolated 옵션으로 초기화할 격리된 상태
            let isolatedInit: Record<string, any> = {};
            // 다른 화면으로 옮길 때 새 화면 상태를 세운 뒤 돌릴 blocking onSuccess (@since engine-v1.95.0)
            let deferredBlockingOnSuccess: Array<() => Promise<void>> = [];

            // 이전 WebSocket 구독 해제
            if (this.currentWebSocketSubscriptions.length > 0) {
                logger.log('Unsubscribing previous WebSocket subscriptions:', this.currentWebSocketSubscriptions);
                dataSourceManager.unsubscribeWebSockets(this.currentWebSocketSubscriptions);
                this.currentWebSocketSubscriptions = [];
            }

            // 현재 데이터 소스 정보 저장 (refetch용)
            this.currentDataSources = dataSources;
            // 원본(if 필터링 전) 보존 — updateQueryParams(replace:true) 의 if 재평가용
            this.currentRawDataSources = rawDataSources;
            this.currentRouteParams = route.params || {};
            const previousRoutePath = this.currentRoutePath;
            this.currentRoutePath = route.path;
            this.currentQueryParams = queryParams;

            // 새 레이아웃 이름 — 아래 같은 화면 판정·레이아웃 전환 감지(`_local` 초기화)가 함께 쓴다
            const newLayoutName = layoutData.layout_name || route.layout;
            // 같은 화면(경로·레이아웃 이름이 같고 쿼리만 다름)인지 — 앞 화면 값 이어 쓰기 기준 (@since engine-v1.81.2)
            const sameScreen = isSameScreen(this.renderedScreen, route.path, newLayoutName);
            // 다른 화면(다른 레이아웃 또는 같은 레이아웃의 다른 경로)으로 옮기는지 — 첫 진입은 아님 (@since engine-v1.81.2)
            const screenChanged = this.currentLayoutName !== '' && (this.currentLayoutName !== newLayoutName || !sameScreen);

            // DEBUG: queryParams 로깅
            logger.log(`handleRouteChange #${routeChangeId} - queryObject:`, queryObject);
            logger.log(`handleRouteChange #${routeChangeId} - queryParams:`, queryParams.toString());

            // 새 화면의 폼을 blocking 응답의 initLocal 로 통째로 채우는 이동이면, 받는 동안 앞 화면 입력을 막는다 (@since engine-v1.82.0).
            // 그 응답이 폼을 갈아 끼우므로 그사이 앞 화면(앞 대상 값)에 친 글자는 어차피 남지 않고, 남아 있는 앞 대상 값(id 등)으로
            // Enter 제출·단축키 저장이 나가면 앞 대상이 바뀐다. 덮개 대상(transition_overlay.target)의 내용만 잠근다 — 머리글·메뉴는
            // 그대로 눌린다. blocking initLocal 이 없는 이동(같은 레이아웃 등록 화면 등)은 종전대로 친 글자·포커스를 지킨다.
            const replacesForm = screenChanged && blockingSources.some((source: any) => !!source.initLocal);
            if (replacesForm) {
                this.applyRouteInert();
            }

            if (blockingSources.length > 0) {
                logger.log('Fetching blocking data sources:', blockingSources.map((s: any) => s.id));

                // fetchDataSourcesWithResults를 사용하여 에러 상태도 추적
                // 대기열에 새 이동이 들어오면 응답을 기다리지 않고 물러난다 — 늦게 온 응답은 세대 판정으로 버려진다 (@since engine-v1.82.0)
                // 다른 화면으로 옮기면 onSuccess 를 미룬다 (@since engine-v1.95.0) — 여기는 아직 앞 화면 상태 위라, 종전에는 그 `_local` 쓰기가
                // 아래 레이아웃 전환 초기화에 지워지고 그 안의 다시 받기 결과도 렌더 문맥 재구성에 버려졌다. 첫 진입(비울 앞 화면 없음)은
                // 결과가 남아 같은 주소를 바로 열면 되고 SPA 로 들어오면 빈 화면이었다(클레임 신청 「신청할 수 있는 상품이 없습니다」,
                // 신청 상세 원 주문 카드). 같은 화면(쿼리만 다름)은 상태를 비우지 않으므로 종전대로 여기서 돌린다
                const blockingOutcome = await this.awaitUnlessSuperseded(routeChangeId, dataSourceManager.fetchDataSourcesWithResults(
                    blockingSources,
                    route.params || {},
                    queryParams,
                    undefined,
                    undefined,
                    screenChanged ? { deferOnSuccess: true } : undefined
                ));

                // 새 요청이 들어왔으면 응답을 이 화면에 심지 않는다 — 종전에는 이 판정이 initLocal 계산·받은 데이터 기록 뒤에 있어
                // 앞 요청의 응답이 새 화면의 받은 데이터(currentFetchedData)를 덮었다 (@since engine-v1.82.0)
                if (blockingOutcome === 'superseded' || routeChangeId !== this.currentRouteChangeId) {
                    logger.log('Route change cancelled during blocking data (newer request exists):', routeChangeId);
                    this.releaseRouteInert();
                    return;
                }
                const results = blockingOutcome;

                // 결과를 데이터와 에러로 분리
                results.forEach((result) => {
                    if (result.runOnSuccess) {
                        deferredBlockingOnSuccess.push(result.runOnSuccess);
                    }
                    if (result.state === 'success' && result.data !== undefined) {
                        blockingData[result.id] = result.data;
                    } else if (result.state === 'error' && result.error) {
                        // Axios 에러인 경우 response.data.message에서 실제 API 응답 메시지 추출
                        const axiosError = result.error as any;
                        const apiMessage = axiosError.response?.data?.message;
                        dataSourceErrors[result.id] = {
                            message: apiMessage || result.error.message,
                            status: axiosError.response?.status || (axiosError as any).status,
                        };
                    }
                });

                // 더보기 스냅샷 — 다시 받은 첫 묶음을 스냅샷 목록에 반영해 늘어난 길이로 그린다 (@since engine-v1.85.0)
                // 받기에 실패해 대체 값(kept: 마지막 값·fallback)을 받은 소스는 스냅샷을 버린다 — 권한이 바뀐 뒤 앞 계정 목록을
                // 다시 그리지 않게(트러블슈팅 cache 사례 21 과 같은 축)
                for (const [id, snapshot] of [...dataSnapshots.sources]) {
                    const result = results.find((r) => r.id === id);
                    if (blockingData[id] === undefined || result?.kept) {
                        dataSnapshots.sources.delete(id);
                        continue;
                    }
                    blockingData[id] = applySnapshot(id, blockingData[id]);
                    markDataSourceGrown(id, snapshot.path, snapshot.savedAt);
                }

                // initLocal/initGlobal/initIsolated 처리 (blocking 데이터 소스)
                // 다른 화면이면 앞 화면 _local 과 병합하지 않는다 — 이 시점에는 아직 _local 을 비우기 전이라, 종전에는
                // 앞 화면 폼(같은 키 form 등)이 새 화면 blocking 응답에 깊게 섞였다 (@since engine-v1.81.2)
                this.processInitOptions(blockingSources, blockingData, localInit, isolatedInit, screenChanged ? {} : undefined);

                // fetch된 데이터 저장 (refetch 및 get용)
                this.currentFetchedData = { ...blockingData };
                this.fetchedDataScreen = { path: route.path, layoutName: newLayoutName };

                logger.log('Blocking data loaded:', Object.keys(blockingData));
                if (Object.keys(dataSourceErrors).length > 0) {
                    logger.log('Data source errors:', dataSourceErrors);
                }
                if (Object.keys(localInit).length > 0) {
                    logger.log('Local state init (blocking):', Object.keys(localInit));
                }
                if (Object.keys(isolatedInit).length > 0) {
                    logger.log('Isolated state init (blocking):', Object.keys(isolatedInit));
                }
            }

            // 4. progressive + background 데이터가 있으면 Transition 시작 (렌더링 전)
            // blur_until_loaded 컴포넌트가 blur 효과를 적용할 수 있도록 renderTemplate 전에 설정
            const hasProgressiveData = progressiveAndBackgroundSources.length > 0;
            if (hasProgressiveData) {
                transitionManager.setPending(true);
                logger.log('Transition started before rendering');
            }

            // 새 요청이 들어왔으면 현재 요청 무시 (blocking 데이터 로드 후)
            if (routeChangeId !== this.currentRouteChangeId) {
                logger.log('Route change cancelled after blocking data (newer request exists):', routeChangeId);
                return;
            }

            // 5. 초기 렌더링 (blocking 데이터 + 라우트 파라미터 + 쿼리 파라미터 + 전역 상태)
            // progressive 데이터 소스가 있을 때 이전 데이터 컨텍스트 유지
            // blur_until_loaded 컴포넌트가 이전 데이터를 보여주면서 blur 효과 적용
            const { getState } = await import('./template-engine');
            const previousDataContext = getState().currentDataContext || {};

            // progressive 데이터 소스 ID 목록 추출
            const progressiveDataSourceIds = progressiveAndBackgroundSources.map((s: any) => s.id);

            // progressive 데이터 소스 초기화 (blur_until_loaded가 개별 위젯에서 작동하도록)
            // 각 데이터 소스 키를 undefined로 초기화하여 dataContext에 존재하게 함
            // 이렇게 해야 blur_until_loaded가 자신의 data_sources만 체크할 수 있음
            //
            // 앞 화면 값은 같은 화면(쿼리만 다름)이거나 같은 요청(같은 정의·같은 경로 파라미터·쿼리 — 베이스
            // 레이아웃의 메뉴·현재 사용자 등)일 때만 이어 쓴다 (@since engine-v1.81.2). 종전에는 id 만 같으면
            // 다른 화면 값도 이어 써서, 새 화면이 받기 전부터 앞 화면 목록을 「받음」으로 보고 흐림·빈 문구
            // 조건이 풀렸다(모양이 다르면 0행·「없음」 문구, 같으면 앞 화면 행이 먼저 그려짐).
            let progressiveDataInit: Record<string, any> = {};
            if (hasProgressiveData) {
                progressiveDataInit = buildProgressiveDataInit({
                    previous: this.renderedScreen,
                    previousContext: previousDataContext,
                    sources: progressiveAndBackgroundSources,
                    path: route.path,
                    layoutName: newLayoutName,
                    routeParams: route.params || {},
                    query: queryObject,
                }).init;

                const preservedKeys = Object.keys(progressiveDataInit).filter(
                    id => progressiveDataInit[id] !== undefined
                );
                if (preservedKeys.length > 0) {
                    logger.log('Preserving previous progressive data:', preservedKeys);
                }
                logger.log('Progressive data sources initialized:', progressiveDataSourceIds);
            }

            // 다른 화면이면 blocking 이 없어도 받아 둔 데이터를 새로 시작한다 (@since engine-v1.81.2).
            // 종전에는 `currentFetchedData` 를 blocking 화면에서만 새로 만들어, blocking 없는 화면을 거치는 동안 앞 화면들이
            // 받은 값이 쌓였고 init_actions 뒤 병합(아래)이 그 값을 새 화면 첫 렌더에 심었다 — 위 초기값이 `undefined` 여도
            // 덮였다(상품 목록 → 쿠폰 목록 → 배송정책 목록에서 상품 목록의 `shipping_policies` 로 받기 전 「없음」 문구).
            // 같은 화면(쿼리만 다름)은 종전 그대로다. 단 받아 둔 데이터가 다른 화면 것이면(init 을 기다리다 취소된 전환이
            // 바꿔 둠) 같은 화면이어도 새로 시작한다 (@since engine-v1.82.0)
            if (blockingSources.length === 0) {
                const fetchedDataIsThisScreen = this.fetchedDataScreen?.path === route.path
                    && this.fetchedDataScreen?.layoutName === newLayoutName;
                if (!sameScreen || !fetchedDataIsThisScreen) {
                    this.currentFetchedData = {};
                }
                this.fetchedDataScreen = { path: route.path, layoutName: newLayoutName };
            }

            // 주의: initialDataContext 생성 시점에 this.globalState를 참조
            // navigate와 toast가 동시에 실행되는 경우, toast가 setGlobalState를 호출하여
            // this.globalState.toasts가 설정될 수 있음. 이를 반영하기 위해
            // renderTemplate 직전에 _global을 다시 갱신함

            // defines 처리: 레이아웃에 정의된 정적 상수를 _defines에 주입
            const definesData = layoutData.defines || {};

            const initialDataContext = {
                ...progressiveDataInit,  // progressive 데이터 소스 초기화 (blur_until_loaded 지원)
                ...route.params,
                ...blockingData,
                route: { ...(route.params || {}), path: route.path },
                query: queryObject,
                _global: { ...this.globalState },  // 나중에 갱신됨
                // Form dataKey="_global.xxx" 지원.
                // @since engine-v1.54.5: 함수형 업데이트도 그대로 위임한다 — 소비부(DynamicRenderer 의
                // _localInit 동기화)가 렌더 시점 스냅샷 대신 쓰기 시점 prev 를 base 로 쓰기 위함.
                _globalSetState: (updates: Partial<GlobalState> | ((prev: GlobalState) => GlobalState)) => this.setGlobalState(updates),
                _dataSourceErrors: Object.keys(dataSourceErrors).length > 0 ? dataSourceErrors : undefined,
                // initLocal 옵션으로 초기화할 로컬 상태 (DynamicRenderer에서 처리)
                _localInit: Object.keys(localInit).length > 0 ? localInit : undefined,
                // initIsolated 옵션으로 초기화할 격리된 상태 (IsolatedStateProvider에서 처리)
                _isolatedInit: Object.keys(isolatedInit).length > 0 ? isolatedInit : undefined,
                // defines: 레이아웃에 정의된 정적 상수 (변경 불가)
                _defines: Object.keys(definesData).length > 0 ? definesData : undefined,
            };

            // computed 처리: 레이아웃에 정의된 파생 상태 계산
            if (layoutData.computed && Object.keys(layoutData.computed).length > 0) {
                const computedData = this.calculateComputed(layoutData.computed, initialDataContext);
                if (Object.keys(computedData).length > 0) {
                    (initialDataContext as any)._computed = computedData;
                    // globalState에도 _computed 저장 (DataGrid expandChildren 등에서 접근 가능하도록)
                    this.globalState._computed = computedData;
                    logger.log('Computed values calculated:', Object.keys(computedData));
                }
                // computed 정의를 dataContext에 저장 (DynamicRenderer에서 _local 변경 시 재계산용)
                (initialDataContext as any)._computedDefinitions = layoutData.computed;
            }

            // 레이아웃 전환 감지: 다른 레이아웃이면 _local 완전 초기화
            // (initLocal 유무와 무관하게 항상 실행되어야 함) — newLayoutName 은 위(같은 화면 판정)에서 구했다
            // @since engine-v1.81.2: 레이아웃 이름이 같아도 라우트의 레이아웃 키가 다르면 다른 레이아웃이다 — 플러그인 설정은
            // 모두 layout_name 이 plugin_settings 라, 플러그인 A 설정의 폼(_local)이 B 설정 화면에 남았다. 같은 레이아웃 키의
            // 다른 경로(글 수정 → 새 글)는 종전 계약대로 _local 을 유지한다(레이아웃이 init 으로 정리, 보기 방식 등 유지).
            const previousRouteLayout = this.renderedScreen?.routeLayout;
            const isLayoutChanged = this.currentLayoutName !== ''
                && (this.currentLayoutName !== newLayoutName
                    || (previousRouteLayout !== undefined && previousRouteLayout !== route.layout));

            if (isLayoutChanged) {
                // 다른 레이아웃으로 전환 → _local 완전 초기화 (이전 레이아웃 잔존값 제거)
                logger.log('_local reset due to layout change:', { from: this.currentLayoutName, to: newLayoutName, routeLayout: route.layout });
                this.globalState._local = {};

                // @since engine-v1.52.2: _localInit 추적 레지스트리도 함께 초기화.
                // _local 을 비웠는데 추적 해시가 남아 있으면, 새 레이아웃의 _localInit payload 가
                // 이전 레이아웃과 우연히 동일할 때 "이미 적용됨"으로 오판되어 건너뛴다.
                // @since engine-v1.88.0: 떠나는 화면의 _localInit 슬롯은 은퇴로 표시한다 — 새 화면이 그려지기 전 앞 화면 트리가
                // 다시 그려지며 새로 붙는 렌더러가 그 슬롯을 적용하면 앞 화면 폼·hasChanges 가 새 _local 에 남았다(상품 수정 → 뒤로)
                resetLocalInitTracking((previousDataContext as any)._localInit);
            } else if (previousRoutePath !== null && previousRoutePath !== route.path) {
                // @since engine-v1.79.0: 같은 레이아웃의 다른 경로도 `_localInit` 추적을 초기화한다.
                // 경로가 바뀌면 상태 소유 루트의 저장소 A 를 비우는데(DynamicRenderer storeResetKey), 추적이 남아 있으면
                // 「수정 → 등록 → 뒤로 가기」처럼 같은 payload 로 돌아왔을 때 「이미 적용됨」으로 건너뛰어 빈 A 를
                // 다시 채우지 못한다(트러블슈팅 cache 사례 8 의 같은 레이아웃 판). 떠나는 경로의 슬롯도 은퇴로 표시한다 (engine-v1.88.0)
                resetLocalInitTracking((previousDataContext as any)._localInit);
            }

            this.currentLayoutName = newLayoutName;

            // 레이아웃 레벨 상태 초기화 (정적 초기값 설정)
            // 실행 순서: initLocal/initGlobal/initIsolated → 데이터소스 initLocal/initGlobal/initIsolated → initActions
            // initLocal 또는 state (하위 호환) 처리
            const layoutInitLocal = layoutData.initLocal || layoutData.state;
            if (layoutInitLocal && Object.keys(layoutInitLocal).length > 0) {
                // _local 상태가 없으면 초기화
                if (!this.globalState._local) {
                    this.globalState._local = {};
                }

                // initLocal 블록의 값을 _local에 병합
                // 기존 _local 값이 있으면 유지하고, 없는 키만 initLocal에서 가져옴
                for (const [key, value] of Object.entries(layoutInitLocal)) {
                    if (this.globalState._local[key] === undefined) {
                        this.globalState._local[key] = JSON.parse(JSON.stringify(value));
                    }
                }

                // dataContext에도 반영
                (initialDataContext as any)._local = { ...this.globalState._local };
                logger.log('initLocal applied to _local:', Object.keys(layoutInitLocal));
            }

            // initGlobal 처리 (레이아웃 레벨 _global 초기값)
            if (layoutData.initGlobal && Object.keys(layoutData.initGlobal).length > 0) {
                // initGlobal 블록의 값을 _global에 깊은 병합
                // 기존 _global 값이 있으면 유지하고, 없는 키만 initGlobal에서 가져옴
                for (const [key, value] of Object.entries(layoutData.initGlobal)) {
                    if (this.globalState[key] === undefined) {
                        this.globalState[key] = JSON.parse(JSON.stringify(value));
                    }
                }

                logger.log('initGlobal applied to _global:', Object.keys(layoutData.initGlobal));
            }

            // initIsolated 처리 (레이아웃 레벨 _isolated 초기값)
            // isolatedInit에 저장하여 DynamicRenderer에서 IsolatedStateProvider에 전달
            if (layoutData.initIsolated && Object.keys(layoutData.initIsolated).length > 0) {
                // 기존 isolatedInit과 병합
                for (const [key, value] of Object.entries(layoutData.initIsolated)) {
                    if (isolatedInit[key] === undefined) {
                        isolatedInit[key] = JSON.parse(JSON.stringify(value));
                    }
                }

                logger.log('initIsolated applied:', Object.keys(layoutData.initIsolated));
            }

            // 이제부터 렌더 전까지(미룬 onSuccess·init_actions) 다시 받은 소스의 initLocal 을 정본에 바로 쓰고 키를 모은다 (@since engine-v1.95.0)
            const preRenderInit: { keys: Set<string>; force?: unknown } = { keys: new Set<string>() };
            this.preRenderInitCollector = preRenderInit;

            // 미뤄 둔 blocking onSuccess — 새 화면 `_local` 을 세운 뒤(레이아웃 initLocal 다음, init_actions 앞) 돌린다 (@since engine-v1.95.0).
            // 첫 진입과 같은 결과가 되게 한다: 그 `_local` 쓰기는 정본 B 에 남고, 그 안의 다시 받기 결과는 첫 렌더 문맥에 싣는다.
            if (deferredBlockingOnSuccess.length > 0) {
                if (isLayoutChanged) {
                    // 받는 동안 앞 화면이 남긴 반영 대기 값을 기준으로 쓰지 않게 비운다 — 경로 시작 때 비운 것과 같은 묶음
                    (window as any).__g7PendingLocalState = undefined;
                    (window as any).__g7ForcedLocalFields = undefined;
                    (window as any).__g7LastSetLocalSnapshot = undefined;
                    (window as any).__g7SetLocalOverrideKeys = undefined;
                }
                // 이제부터의 `_local` 쓰기는 새 화면 몫이다 — 그 안 요청을 기다리는 동안 떠나는 화면에 친 입력이 새 화면 `_local` 에
                // 남지 않게 덮개 대상 내용을 잠근다(렌더 뒤 종전 해제 경로가 푼다). 이미 잠갔으면(blocking initLocal 이동) 그대로 둔다
                if (this.routeInertElements.length === 0) {
                    this.applyRouteInert();
                }
                // 받기 안에서 돌던 때와 같이 소스끼리 함께 돌리고 다음 이동과 경주한다 — 느리거나 끝나지 않는 다시 받기가 다음 이동을 막지 않게
                const deferredOutcome = await this.awaitUnlessSuperseded(
                    routeChangeId,
                    Promise.all(deferredBlockingOnSuccess.map((runOnSuccess) => runOnSuccess()))
                );
                deferredBlockingOnSuccess = [];

                if (deferredOutcome === 'superseded' || routeChangeId !== this.currentRouteChangeId) {
                    logger.log('Route change cancelled after deferred blocking onSuccess (newer request exists):', routeChangeId);
                    this.releaseRouteInert();
                    return;
                }

                (initialDataContext as any)._local = { ...(this.globalState._local || {}) };
                // onSuccess 안 다시 받기의 값·오류 기록 — 렌더 전 갱신은 렌더가 문맥을 새로 세우며 사라진다(init_actions 뒤 병합과 같은 이유)
                for (const [dsId, dsData] of Object.entries(this.currentFetchedData)) {
                    (initialDataContext as any)[dsId] = dsData;
                }
                if (Object.keys(this.routeDataSourceErrors).length > 0) {
                    (initialDataContext as any)._dataSourceErrors = { ...this.routeDataSourceErrors };
                }
                logger.log('Deferred blocking onSuccess executed for the new screen');
            }

            // _global을 최신 상태로 갱신 (initLocal/initGlobal/initIsolated 처리 이후)
            // _local 리셋 및 layoutInitLocal 적용이 완료된 상태에서 스냅샷해야
            // SPA 네비게이션 시 이전 페이지의 stale _local 키가 _global._local에 남지 않음
            initialDataContext._global = {
                ...this.globalState,
                // 레이아웃 경고를 _global에 주입 (베이스 레이아웃에서 LayoutWarnings 컴포넌트가 사용)
                layoutWarnings: layoutData.warnings || [],
            };

            // initActions 또는 init_actions 실행 (렌더링 전에 실행하여 _local/_global 초기값 설정)
            // initActions가 우선, init_actions는 하위 호환을 위해 지원
            const initActionsToExecute = layoutData.initActions || layoutData.init_actions;
            if (initActionsToExecute && initActionsToExecute.length > 0) {
                await this.executeInitActions(initActionsToExecute, initialDataContext);
                logger.log('initActions executed before render');

                // init 을 기다리는 동안 새 요청이 들어왔으면 이 화면을 그리지 않는다 — 종전에는 그대로 렌더해 새 화면 처리
                // 사이에 낡은 화면이 한 번 그려졌다 (@since engine-v1.82.0)
                if (routeChangeId !== this.currentRouteChangeId) {
                    logger.log('Route change cancelled after initActions (newer request exists):', routeChangeId);
                    this.releaseRouteInert();
                    return;
                }

                // initActions에서 설정한 상태를 dataContext에 반영
                const globalState = this.globalState;

                // _local 상태 반영
                if (globalState._local) {
                    // initActions에서 설정한 _local과 processInitOptions에서 설정한 localInit 병합
                    // localInit가 우선 (API 데이터가 init_actions 기본값을 덮어씀)
                    // 이 병합이 없으면 첫 번째 렌더링에서 init_actions의 빈 배열이 사용됨
                    if (Object.keys(localInit).length > 0) {
                        for (const [key, value] of Object.entries(localInit)) {
                            if (globalState._local[key] !== undefined) {
                                globalState._local[key] = this.deepMerge(globalState._local[key], value);
                            } else {
                                globalState._local[key] = value;
                            }
                        }
                        logger.log('localInit merged into _local after initActions:', Object.keys(localInit));
                    }
                    (initialDataContext as any)._local = globalState._local;
                    logger.log('_local merged into dataContext:', globalState._local);
                }

                // _global 상태 반영 (dataKey="_global.xxx" 지원)
                // initActions에서 setState target: "global"로 설정한 값들을 반영
                initialDataContext._global = {
                    ...this.globalState,
                    layoutWarnings: layoutData.warnings || [],
                };
                logger.log('_global merged into dataContext after initActions');

                // initActions 실행 후 computed 재계산 (initActions에서 설정한 _local/_global 값 반영)
                if (layoutData.computed && Object.keys(layoutData.computed).length > 0) {
                    const computedData = this.calculateComputed(layoutData.computed, initialDataContext);
                    if (Object.keys(computedData).length > 0) {
                        (initialDataContext as any)._computed = computedData;
                        this.globalState._computed = computedData;
                        logger.log('Computed values recalculated after init_actions:', Object.keys(computedData));
                    }
                }

                // initActions에서 refetchDataSource로 로드된 데이터소스 데이터를 dataContext에 반영
                // 이 처리가 없으면 refetchDataSource가 updateTemplateData를 호출해도
                // renderTemplate에서 dataContext가 새로 설정되면서 데이터 손실 발생
                // (troubleshooting-state-global.md 사례 3 참조)
                if (Object.keys(this.currentFetchedData).length > 0) {
                    for (const [dsId, dsData] of Object.entries(this.currentFetchedData)) {
                        (initialDataContext as any)[dsId] = dsData;
                    }
                    logger.log('Fetched data sources merged into dataContext after initActions:', Object.keys(this.currentFetchedData));
                }

                // initActions 안 다시 받기가 실패해 남긴 오류 기록도 첫 렌더에 싣는다 — 렌더 전 갱신은 렌더가 컨텍스트를
                // 새로 세우며 사라진다 (@since engine-v1.81.2)
                if (Object.keys(this.routeDataSourceErrors).length > 0) {
                    (initialDataContext as any)._dataSourceErrors = { ...this.routeDataSourceErrors };
                }
            }

            // 렌더 전 다시 받기의 initLocal 을 첫 렌더 상태에 싣는다 (@since engine-v1.95.0) — 받을 때 정본 B 에 이미 썼으므로(그 뒤
            // init_actions 의 setState 가 그 위에 쌓였다) 그 키의 지금 B 값을 문맥 `_local`(첫 그림·핸들러)과 `_localInit`(마운트 뒤 저장소 A
            // 반영)에 싣는다. initGlobal 은 다시 받기가 정본 `_global` 에 바로 쓰고 위 init 뒤 스냅샷이 싣는다. 언어 전환 재진입은 아래에서
            // 전환 직전 `_local` 로 바꾸고 `_localInit` 을 비운다(종전 계약)
            this.preRenderInitCollector = null;
            if (preRenderInit.keys.size > 0) {
                const carried: Record<string, any> = {};
                for (const key of preRenderInit.keys) {
                    carried[key] = this.globalState._local?.[key];
                }
                if (preRenderInit.force !== undefined) {
                    carried._forceLocalInit = preRenderInit.force;
                }
                (initialDataContext as any)._local = { ...(this.globalState._local || {}) };
                (initialDataContext as any)._localInit = {
                    ...((initialDataContext as any)._localInit ?? {}),
                    ...carried,
                };
                initialDataContext._global = {
                    ...this.globalState,
                    layoutWarnings: layoutData.warnings || [],
                };
                if (layoutData.computed && Object.keys(layoutData.computed).length > 0) {
                    const computedData = this.calculateComputed(layoutData.computed, initialDataContext);
                    if (Object.keys(computedData).length > 0) {
                        (initialDataContext as any)._computed = computedData;
                        this.globalState._computed = computedData;
                    }
                }
                logger.log('Pre-render refetch initLocal carried into the first render:', Array.from(preRenderInit.keys));
            }

            // 언어 전환 재진입 — 같은 화면의 표시 언어만 바뀐다 (@since engine-v1.79.0)
            // 언어 전환은 엔진을 다시 띄우고 같은 경로로 재진입한다. 그대로 두면 레이아웃 init(생성 모드의
            // form 초기화 등)과 데이터소스 initLocal 이 다시 돌아 저장하지 않은 입력(제목·본문·고른 첨부 등)이
            // 사라진다. 데이터소스는 새 언어로 다시 받되(위 blocking·아래 progressive 경로 그대로), `_local` 은
            // 전환 직전 값으로 그리고 initLocal 은 적용하지 않는다.
            const localeSwitchState = this.consumeLocaleSwitchState(route.path);
            if (localeSwitchState) {
                this.localeSwitchConsumed = true;
                // `_local` 을 통째로 바꾸므로, 그사이 늦게 도착한 setLocal 이 남긴 내부 캐시도 함께 비운다(교체 값과 어긋남 방지)
                (window as any).__g7ForcedLocalFields = undefined;
                (window as any).__g7SetLocalOverrideKeys = undefined;
                (window as any).__g7PendingLocalState = undefined;
                (window as any).__g7LastSetLocalSnapshot = undefined;
                this.globalState._local = localeSwitchState.local;
                (initialDataContext as any)._local = this.globalState._local;
                (initialDataContext as any)._localInit = undefined;
                initialDataContext._global = {
                    ...this.globalState,
                    layoutWarnings: layoutData.warnings || [],
                };
                if (layoutData.computed && Object.keys(layoutData.computed).length > 0) {
                    const computedData = this.calculateComputed(layoutData.computed, initialDataContext);
                    if (Object.keys(computedData).length > 0) {
                        (initialDataContext as any)._computed = computedData;
                        this.globalState._computed = computedData;
                    }
                }
                logger.log('Locale switch: _local restored, initLocal skipped for', route.path);
            }

            // 같은 레이아웃 재진입에서 레이아웃이 `_local` 을 선언하지 않았어도(initLocal·state·init_actions 없음)
            // 렌더 컨텍스트에 저장소 B 를 싣는다 (@since engine-v1.79.0).
            // 경로가 바뀌면 상태 소유 루트의 저장소 A 를 비우는데(DynamicRenderer storeResetKey), 컨텍스트에 `_local` 이
            // 없으면 화면의 `_local` 이 A 하나뿐이라 B 에 남은 값(목록 보기 방식 등)이 다음 갱신까지 보이지 않고
            // A/B 가 어긋난다. 다른 레이아웃 전환은 위에서 B 를 비웠으므로 그대로다.
            if ((initialDataContext as any)._local === undefined && !isLayoutChanged && this.globalState._local) {
                (initialDataContext as any)._local = this.globalState._local;
            }

            // transition_overlay: 레이아웃 전환 시 stale DOM 방지 오버레이 (@since engine-v1.23.0)
            // skeleton 스타일은 blocking fetch 전에 이미 표시됨 (step 2.5)
            // 여기서는 non-skeleton 스타일(opaque/blur/fade)만 처리
            if (layoutData.transition_overlay && !this.skeletonOverlayContainer) {
                this.showTransitionOverlay(layoutData.transition_overlay, layoutData);
            }

            // 이 화면이 데이터 컨텍스트를 그린다 — 다음 화면 전환의 이어 쓰기 판정 기준 (@since engine-v1.81.2)
            this.renderedScreen = {
                path: route.path,
                layoutName: newLayoutName,
                routeLayout: route.layout,
                routeParams: route.params || {},
                query: queryObject,
                sources: dataSources,
            };
            this.renderedTransitionOverlay = layoutData.transition_overlay ?? null;

            // 더보기 스냅샷과 함께 기억한 진행 상태(다음 쪽 번호 등)를 되돌린다 — 화면 초기화(init_global·init_local·init_actions)가
            // 끝난 뒤라야 초기화가 덮지 않는다. 되살린 목록 길이와 맞춰 다음 더보기가 받은 쪽을 다시 받지 않게 (@since engine-v1.85.0)
            // 더보기 스냅샷 — progressive 소스는 받기 전부터 스냅샷 데이터로 그려 높이를 확보한다(받으면 반영). init 이 끝난 이 자리에서
            // 심어 init_actions 는 앞으로 가기와 같은 값(받기 전)을 본다. 자동으로 받지 않는 소스(auto_fetch:false)는 다시 받지 않아 갱신·
            // 대상 비교를 거치지 못하므로 심지 않는다 (@since engine-v1.85.0)
            for (const [id, snapshot] of [...dataSnapshots.sources]) {
                const source = progressiveAndBackgroundSources.find((s: any) => s.id === id);
                if (!source || source.auto_fetch === false) {
                    if (!blockingSources.some((s: any) => s.id === id)) {
                        dataSnapshots.sources.delete(id);
                    }
                    continue;
                }
                (initialDataContext as any)[id] = snapshot.data;
                this.currentFetchedData[id] = snapshot.data;
                markDataSourceGrown(id, snapshot.path, snapshot.savedAt);
            }

            if (Object.keys(dataSnapshots.state).length > 0 && dataSnapshots.sources.size > 0) {
                this.applyScrollSnapshotState(dataSnapshots.state);
                (initialDataContext as any)._global = { ...this.globalState, layoutWarnings: layoutData.warnings || [] };
                if (this.globalState._local) {
                    (initialDataContext as any)._local = this.globalState._local;
                }
                // 첫 렌더에 실린 `_localInit`(blocking initLocal, 렌더 전 다시 받기의 initLocal)이 같은 `_local` 키를 품고 있으면 그 자리에도
                // 되돌린 값을 싣는다 — 싣지 않으면 마운트 뒤 `_localInit` 적용이 저장소 A·B 를 초기화 값으로 되돌려, 되살린 목록 길이와
                // 진행 상태가 어긋난다(다음 더보기가 받은 쪽을 다시 받음) (@since engine-v1.95.0)
                (initialDataContext as any)._localInit = this.carryScrollSnapshotStateIntoLocalInit(
                    (initialDataContext as any)._localInit,
                    dataSnapshots.state,
                );
            }

            // 바인딩 값 캐시는 경로 글자가 키라 컨텍스트가 바뀌어도 그대로 맞는다 — 새 화면을 그리기 직전에 비운다.
            // 종전에는 같은 레이아웃의 다른 대상(클레임 A → B)으로 가면 props 의 `{{claim.data.order_number}}` 가
            // 30초 동안 앞 대상 값이었다. 받는 동안(blocking·init_actions 대기) 떠나는 화면이 전환 상태로 다시 그려지며
            // 앞 값을 다시 채울 수 있어 대기 뒤인 이 자리에서 비우고, 렌더 사이클 캐시도 함께 비운다 (engine-v1.82.1)
            // 비운 뒤에도 떠나는 화면의 다시 그리기(받는 동안 전역 상태가 바뀌어 startTransition 으로 예약된 것)가 늦게 처리되면 앞 대상
            // 문맥으로 평가한 값을 비운 캐시에 다시 채웠다 — 새 세대를 열고 새 화면 문맥에 그 번호를 실어, 앞 세대 문맥의 평가가 캐시를
            // 읽지도 쓰지도 않게 한다 (engine-v1.95.0, BINDING_CACHE_EPOCH)
            const routeBindingEngine = getState().bindingEngine;
            if (routeBindingEngine) {
                (initialDataContext as Record<symbol, unknown>)[BINDING_CACHE_EPOCH] = routeBindingEngine.startCacheEpoch();
                routeBindingEngine.startRenderCycle();
            }

            await renderTemplate({
                containerId: 'app',
                layoutJson: layoutData,
                dataContext: initialDataContext,
                translationContext: {
                    templateId: this.config.templateId,
                    locale: this.config.locale,
                },
            });

            logger.log('Initial render complete with blocking data');

            // 화면이 그려졌다 — 인증 확인 불가 뒤에도 공개 화면이면 오류 화면이 오지 않으므로 확인 중 표시를 여기서 걷는다 (engine-v1.95.0)
            this.hideAuthCheckIndicator();

            // 브라우저 탭 제목 — 이 화면 레이아웃에 연결하고 지금 데이터로 계산한다. 이후 데이터 갱신(updateTemplateData)은
            // 같은 레이아웃 객체일 때만 다시 계산한다 (@since engine-v1.86.0)
            if (routeChangeId === this.currentRouteChangeId) {
                documentTitle.bind(layoutData, getState().currentDataContext);
            }

            // 새 화면이 그려졌다 — 받는 동안 걸어 둔 앞 화면 입력 잠금은 커밋 뒤에 푼다(renderTemplate 은 커밋 전에 돌아온다 — 바로
            // 풀면 커밋 전 앞 화면이 잠깐 다시 조작된다) (@since engine-v1.82.0)
            this.releaseRouteInertAfterCommit(routeChangeId);
            this.routeChangeInFlight = false;

            // init 단계에서 렌더 뒤로 미룬 동작(showErrorPage 등)을 실행한다 — 기다리지 않는다(컨테이너 대기는
            // 동작 자신이 한다). 그사이 경로가 바뀌었으면 버린다 (engine-v1.80.1)
            void this.flushAfterRenderTasks(routeChangeId);

            // 스크롤 복원 — 높이 대기면 첫 렌더 직후 시작해 데이터가 오며 문서가 자라는 동안 맞춘다 (@since engine-v1.85.0)
            if (scrollConfig?.wait !== 'data') {
                startScrollRestore(scrollTicket, scrollConfig);
            }

            // renderTemplate이 #app DOM을 교체하면 타겟 내부의 spinner도 사라짐
            // 새 DOM의 타겟에 spinner를 재생성 (@since engine-v1.29.0)
            this.reattachSpinnerOverlay();

            // 덮개는 새 화면이 커밋되고, 레이아웃이 기다리라고 선언한 소스(transition_overlay.wait_for)가 오면 걷는다 (@since engine-v1.82.0).
            // 종전에는 progressive·background 소스를 모두 받을 때까지 남아, 이미 그려진 목록 위에 보조 소스(프리셋·브랜드 등)를
            // 기다리는 덮개가 수백 ms~수 초 더 남아 조작을 막았다. 각 progressive 소스의 받는 중 표시는 그 소스의
            // blur_until_loaded·`=== undefined` 조건이 맡는다.
            const overlayWaitIds = new Set(
                progressiveAndBackgroundSources
                    .filter((source: any) => waitForIds.includes(source.id) && (source.loading_strategy || 'progressive') !== 'background')
                    .map((source: any) => source.id as string)
            );
            if (overlayWaitIds.size === 0) {
                this.hideTransitionOverlayAfterCommit(routeChangeId);
            }
            if (!hasProgressiveData) {
                transitionManager.setPending(false);
            }

            // 6. progressive + background 데이터 소스 fetch (렌더링 후)
            if (progressiveAndBackgroundSources.length > 0) {
                // 새 요청이 들어왔으면 현재 요청 무시 (progressive fetch 전)
                if (routeChangeId !== this.currentRouteChangeId) {
                    logger.log('Route change cancelled before progressive fetch (newer request exists):', routeChangeId);
                    // transition 상태도 정리
                    transitionManager.setPending(false);
                    this.hideTransitionOverlay();
                    return;
                }

                logger.log('Fetching progressive/background data sources:',
                    progressiveAndBackgroundSources.map((s: any) => s.id));

                const { updateTemplateData, getState } = await import('./template-engine');

                try {
                    // progressive/background 데이터를 개별적으로 fetch하고 완료될 때마다 업데이트
                    // 각 데이터 소스가 완료되면 해당 위젯의 blur만 해제됨
                    // 같은 화면(쿼리만 바뀜 — 쪽 넘김·검색)에서 앞 값을 이어 둔 소스는 받는 동안 「다시 받는 중」으로 알린다 — 값이 있어
                    // `data_sources` 를 지정한 흐림이 서지 않던 것을 세운다 (@since engine-v1.82.0). 다른 화면으로 옮기며 이어 쓴 베이스
                    // 소스(메뉴·현재 사용자 등 같은 요청)는 알리지 않는다 — 소스마다 해제가 전환 문맥을 바꿔 트리 전체를 다시 그려 렌더
                    // 주기가 늘었다(최종 번들 실측 +60~100%, 잠금 「렌더 주기」)
                    const carriedIds = sameScreen
                        ? Object.keys(progressiveDataInit).filter((id) => progressiveDataInit[id] !== undefined)
                        : [];
                    if (carriedIds.length > 0) {
                        this.markRefreshingSources(carriedIds, true);
                    }
                    const fetchPromises = progressiveAndBackgroundSources.map(async (source: any) => {
                        try {
                            const results = await dataSourceManager.fetchDataSourcesWithResults(
                                [source],
                                route.params || {},
                                queryParams,
                                this.globalState  // blocking 데이터 소스의 initGlobal로 설정된 값 접근 지원
                            );

                            const result = results[0];

                            // 결과가 없으면 무시 (websocket 타입 등 fetch 대상이 아닌 경우)
                            if (!result) {
                                logger.log(`Data source ${source.id} skipped (no fetch result)`);
                                return;
                            }

                            // 새 요청이 들어왔으면 현재 요청 무시
                            if (routeChangeId !== this.currentRouteChangeId) {
                                logger.log(`Data source ${source.id} fetch cancelled (newer request exists)`);
                                return;
                            }

                            if (result.state === 'success' && result.data !== undefined) {
                                // 개별 데이터 소스 로드 완료 - 즉시 업데이트하여 해당 위젯 blur 해제
                                logger.log(`Progressive data source loaded: ${source.id}`);

                                // 더보기 스냅샷이 있으면 다시 받은 첫 묶음을 스냅샷 목록에 반영한다 (@since engine-v1.85.0)
                                if (dataSnapshots.sources.has(source.id)) {
                                    if (result.kept) {
                                        // 대체 값 — 스냅샷을 버리고 그 값으로 그린다(다시 떠나도 스냅샷으로 남지 않게)
                                        dataSnapshots.sources.delete(source.id);
                                        unmarkDataSourceGrown(source.id);
                                    } else {
                                        result.data = applySnapshot(source.id, result.data);
                                    }
                                }

                                // fetch된 데이터 업데이트
                                this.currentFetchedData[source.id] = result.data;

                                // initLocal/initGlobal 처리
                                const singleLocalInit: Record<string, any> = {};
                                this.processInitOptions([source], { [source.id]: result.data }, singleLocalInit);

                                // 캐시 무효화
                                const state = getState();
                                if (state.bindingEngine) {
                                    const keysToInvalidate = [source.id];
                                    // initGlobal이 있으면 _global 키도 무효화
                                    if (source.initGlobal) {
                                        keysToInvalidate.push('_global');
                                    }
                                    // initLocal이 있으면 _local 키도 무효화
                                    if (source.initLocal) {
                                        keysToInvalidate.push('_local');
                                    }
                                    state.bindingEngine.invalidateCacheByKeys(keysToInvalidate);
                                }

                                // 개별 데이터 소스 업데이트 (해당 위젯 blur 해제)
                                const singleUpdateData: Record<string, any> = {
                                    [source.id]: result.data,
                                };

                                // initLocal이 있으면 추가 — 언어 전환 재진입은 전환 직전 `_local` 을 유지한다 (@since engine-v1.79.0)
                                if (Object.keys(singleLocalInit).length > 0 && !localeSwitchState) {
                                    singleUpdateData._localInit = singleLocalInit;
                                    Object.assign(localInit, singleLocalInit);
                                }

                                // initGlobal이 있으면 _global 상태도 업데이트
                                if (source.initGlobal) {
                                    singleUpdateData._global = { ...this.globalState };
                                }

                                updateTemplateData(singleUpdateData);

                            } else if (result.state === 'error' && result.error) {
                                // 스냅샷으로 그렸던 소스가 다시 받기에 실패했다 — 스냅샷을 버려 다시 떠날 때 유효 시간이 연장되지 않게 (@since engine-v1.85.0)
                                if (dataSnapshots.sources.has(source.id)) {
                                    dataSnapshots.sources.delete(source.id);
                                    unmarkDataSourceGrown(source.id);
                                    delete this.currentFetchedData[source.id];
                                }
                                // 에러 처리
                                const axiosError = result.error as any;
                                const apiMessage = axiosError.response?.data?.message;
                                dataSourceErrors[source.id] = {
                                    message: apiMessage || result.error.message,
                                    status: axiosError.response?.status || (axiosError as any).status,
                                };
                                logger.log(`Progressive data source error: ${source.id}`, dataSourceErrors[source.id]);

                                // 성공 분기와 같이 이 소스·오류 기록의 영구 바인딩 캐시를 비운다 (@since engine-v1.83.0) — 같은 화면 쿼리 이동은
                                // 앞 쪽 값을 이어 그려 그 값이 캐시에 남고, 실패해 null 이 돼도 단순 경로가 앞 쪽 값으로 그려졌다
                                getState().bindingEngine?.invalidateCacheByKeys([source.id, '_dataSourceErrors']);

                                // 에러가 발생해도 undefined가 아닌 에러 상태로 표시하여 blur 해제
                                // _dataSourceErrors를 업데이트하여 컴포넌트에서 에러 상태 확인 가능
                                updateTemplateData({
                                    [source.id]: null, // null로 설정하여 로딩 완료 표시 (에러 상태)
                                    _dataSourceErrors: { ...dataSourceErrors },
                                });
                            }
                        } catch (error) {
                            logger.error(`Failed to fetch data source: ${source.id}`, error);
                        } finally {
                            if (routeChangeId === this.currentRouteChangeId) {
                                this.markRefreshingSources([source.id], false);
                            }
                        }
                    });

                    // 덮개가 기다리는 소스(wait_for)가 다 오면 덮개를 걷는다 — 나머지 소스는 각자의 받는 중 표시로 (@since engine-v1.82.0)
                    if (overlayWaitIds.size > 0) {
                        const waitPromises = progressiveAndBackgroundSources
                            .map((source: any, index: number) => overlayWaitIds.has(source.id) ? fetchPromises[index] : null)
                            .filter((promise: Promise<void> | null): promise is Promise<void> => promise !== null);
                        void Promise.all(waitPromises).then(() => this.hideTransitionOverlayAfterCommit(routeChangeId));
                    }

                    // 모든 fetch 완료 대기 — 대기열에 새 이동이 들어오면 기다리지 않고 물러난다 (@since engine-v1.82.0)
                    const progressiveOutcome = await this.awaitUnlessSuperseded(routeChangeId, Promise.all(fetchPromises));

                    // 새 요청이 들어왔으면 현재 요청 무시 (progressive fetch 후)
                    if (progressiveOutcome === 'superseded' || routeChangeId !== this.currentRouteChangeId) {
                        logger.log('Route change cancelled after progressive fetch (newer request exists):', routeChangeId);
                        return;
                    }

                    logger.log('All progressive data sources loaded');
                } finally {
                    // Transition 종료 (isPending = false) — 밀렸거나 새 화면 처리가 시작됐으면 전환 상태·덮개는 다음 화면 처리(또는 경로 없음
                    // 처리)가 정리한다. 밀린 처리가 여기서 끄면 다음 처리가 다시 켤 때까지 흐림이 한 번 깜빡인다 (@since engine-v1.82.0)
                    if (routeChangeId === this.currentRouteChangeId) {
                        transitionManager.setPending(false);
                        this.hideTransitionOverlay();
                    }
                }
            } else {
                // progressive 데이터가 없으면 즉시 오버레이 제거
                this.hideTransitionOverlay();
            }

            // 7. WebSocket 데이터 소스 구독 (실시간 업데이트용)
            // progressive fetch 완료 후 구독: channel/event 표현식이 fetched 데이터(current_user 등) 참조 가능
            const webSocketSources = dataSources.filter((s: any) => s.type === 'websocket');
            if (webSocketSources.length > 0) {
                logger.log('Subscribing WebSocket data sources:', webSocketSources.map((s: any) => s.id));

                const { updateTemplateData: wsUpdateData, getState: wsGetState } = await import('./template-engine');

                // 채널/이벤트 표현식 평가 컨텍스트
                // blocking + progressive 데이터 모두 포함 (표현식이 fetched 데이터 참조 가능)
                const wsBindingContext = {
                    ...this.currentFetchedData,
                    ...route.params,
                    route: { ...(route.params || {}), path: route.path },
                    query: queryObject,
                    _global: { ...this.globalState },
                };

                // 디버깅: WebSocket 구독 직전 컨텍스트 키 로깅
                // 표현식 평가 실패 시 어떤 키가 누락되었는지 확인용
                logger.log('WebSocket binding context keys:', Object.keys(wsBindingContext));

                const webSocketSubscriptions = dataSourceManager.subscribeWebSockets(
                    dataSources,
                    (sourceId: string, data: unknown) => {
                        // WebSocket에서 데이터 수신 시 템플릿 업데이트
                        logger.log(`WebSocket data received for: ${sourceId}`, data);

                        // fetch된 데이터 업데이트
                        this.currentFetchedData[sourceId] = data;

                        // 타겟 데이터 소스 정의 찾기 (initGlobal/initLocal 캐시 무효화용)
                        const targetSource = dataSources.find((s: any) => s.id === sourceId);

                        // 캐시 무효화
                        const state = wsGetState();
                        if (state.bindingEngine) {
                            const keysToInvalidate = [sourceId];
                            // 타겟 데이터 소스에 initGlobal이 있으면 _global 키도 무효화
                            if (targetSource?.initGlobal) {
                                keysToInvalidate.push('_global');
                            }
                            // 타겟 데이터 소스에 initLocal이 있으면 _local 키도 무효화
                            if (targetSource?.initLocal) {
                                keysToInvalidate.push('_local');
                            }
                            state.bindingEngine.invalidateCacheByKeys(keysToInvalidate);
                        }

                        // 템플릿 업데이트
                        wsUpdateData({ [sourceId]: data });

                        // engine-v1.33.0: WebSocket 데이터 소스의 onReceive 액션 실행
                        // websocket 소스 정의(원본)에서 onReceive 배열을 찾음
                        // sourceId는 target_source가 적용된 ID이므로 원본 websocket 소스를 별도로 찾음
                        const websocketSource = dataSources.find(
                            (s: any) => s.type === 'websocket' && (s.target_source || s.id) === sourceId
                        );
                        void this.runWebSocketOnReceive(sourceId, websocketSource?.onReceive, data);
                    },
                    wsBindingContext
                );

                // 구독을 준비하는 사이(모듈 import 대기) 새 화면 전환이 시작됐으면, 새 전환은 이미 해제 목록을 비운
                // 뒤라 이 구독은 아무도 해제하지 않는다. 같은 channel:event 다중 구독이 각각 수신되는 지금은(engine-v1.94.0)
                // 그대로 두면 새 화면 구독과 겹쳐 같은 이벤트를 두 번 받는다 — 바로 해제하고 목록에 싣지 않는다.
                if (routeChangeId !== this.currentRouteChangeId) {
                    logger.log('Route changed while subscribing WebSocket sources — releasing stale subscriptions:', webSocketSubscriptions);
                    dataSourceManager.unsubscribeWebSockets(webSocketSubscriptions);
                } else {
                    this.currentWebSocketSubscriptions = webSocketSubscriptions;
                    logger.log('WebSocket subscriptions established:', this.currentWebSocketSubscriptions);
                }
            }

            // 스크롤 복원 — 이 화면의 데이터를 다 받았다. 높이 대기 복원에 알려 이제부터 높이가 안정되면 끝내게 하고, 데이터 기준이면
            // 지금 한 번 시작한다 (@since engine-v1.85.0)
            if (routeChangeId === this.currentRouteChangeId) {
                notifyScrollRestoreDataReady();
            }
            startScrollRestore(scrollTicket, scrollConfig);

            logger.log('Layout rendered successfully');
        } catch (error) {
            logger.error('Route change handling failed:', error);
            // 경로 처리가 실패하면 미뤄 둔 동작은 실행하지 않는다 — 경로 오류 화면이 대신 뜬다 (engine-v1.80.1)
            this.dropAfterRenderTasks();
            this.cancelEarlySpinnerTimer();
            this.earlySpinnerVisible = false;
            this.hideTransitionOverlay();
            // 화면 처리 시작부터 켠 전환 상태·입력 잠금을 푼다 (@since engine-v1.82.0)
            this.releaseRouteInert();
            if (routeChangeId === this.currentRouteChangeId) {
                this.routeChangeInFlight = false;
                transitionManager.setPending(false);

                // **이 길의 오류 화면도 설정 CSS 를 끈 채 받는다** (공개 #167).
                //
                // 위에서 적용 범위를 「들어가려는 화면의 주인」으로 켠 뒤 레이아웃·데이터 단계가 throw 하면,
                // 지금 그려지는 것은 그 설정 화면이 아니라 오류 화면이다. 끄지 않으면 가두기가 적용되지 않은
                // 제3자 템플릿의 설정 CSS 가 그 오류 화면의 배치를 덮는다. 또 `showRouteError()` 는 화면 전환
                // 세대를 올리지 않으므로, 끄지 않은 채로는 늦게 끝난 적재의 재적용(위 `settingsBundleReady`)이
                // 세대·주인 비교를 모두 통과해 **오류 화면 위에 다시 켠다**.
                //
                // 밀린 처리에서는 건드리지 않는다 — 더 새 이동이 이미 자기 주인을 선언했고, 여기서 끄면
                // 그 새 화면의 설정 CSS 를 대신 꺼 버린다. 그래서 세대 비교 안에 둔다.
                getModuleAssetLoader().applyTemplateSettingsCssScope(null);
            }
            this.showRouteError(error as Error);
        } finally {
            // 복원을 시작하지 못하고 끝났다(밀림·실패) — 이 화면에서 스크롤 기억을 다시 켠다 (@since engine-v1.85.0).
            // 인증 확인 불가 화면이 멈춘 채 둔 기억도 이동 표시 없이 온 이 화면에서 다시 켠다 — 밀린 처리는 켜지 않고 표시를 남겨
            // 최신 처리가 켠다 (@since engine-v1.95.0)
            if (!scrollRestoreStarted && (scrollTicket !== null || this.scrollSavingHeldByErrorScreen) && routeChangeId === this.currentRouteChangeId) {
                this.scrollSavingHeldByErrorScreen = false;
                resumeScrollSaving();
            }
        }
    }

    /**
     * 화면을 옮기는 동안 앞 화면 입력을 막습니다 — 덮개 대상(지금 화면 transition_overlay 의 target → fallback_target) 안의
     * 내용에 `inert` 를 건다. 덮개 컨테이너(`#g7-skeleton-overlay`)는 빼서 받는 중 안내는 보조기기에 남긴다.
     * 대상이 없으면(덮개 설정 없는 템플릿) 아무것도 하지 않는다 — 머리글·메뉴까지 막지 않는다.
     *
     * @return void
     * @since engine-v1.82.0
     */
    private applyRouteInert(): void {
        if (typeof document === 'undefined') return;
        this.releaseRouteInert();
        const config: any = this.renderedTransitionOverlay;
        if (!config || typeof config !== 'object' || !config.target) return;
        const target = document.getElementById(config.target)
            ?? (config.fallback_target ? document.getElementById(config.fallback_target) : null);
        if (!target) return;
        const locked: HTMLElement[] = [];
        for (const child of Array.from(target.children)) {
            if (!(child instanceof HTMLElement)) continue;
            if (child.id === 'g7-skeleton-overlay' || child.hasAttribute('inert')) continue;
            child.setAttribute('inert', '');
            child.setAttribute('data-g7-route-inert', '');
            locked.push(child);
        }
        this.routeInertElements = locked;
    }

    /**
     * 새 화면 커밋 뒤(두 프레임) 입력 잠금을 풉니다 — 그사이 다른 화면 처리가 시작됐으면 그쪽이 맡는다.
     *
     * @param routeChangeId 잠금을 건 화면 처리의 세대
     * @return void
     * @since engine-v1.82.0
     */
    private releaseRouteInertAfterCommit(routeChangeId: number): void {
        if (this.routeInertElements.length === 0) return;
        const release = (): void => {
            if (routeChangeId !== this.currentRouteChangeId) return;
            this.releaseRouteInert();
        };
        if (typeof requestAnimationFrame === 'function') {
            requestAnimationFrame(() => requestAnimationFrame(release));
        } else {
            setTimeout(release, 32);
        }
    }

    /**
     * {@link applyRouteInert} 가 건 입력 잠금을 풉니다(이미 DOM 에서 빠진 요소는 건너뛴다).
     *
     * @return void
     * @since engine-v1.82.0
     */
    private releaseRouteInert(): void {
        if (this.routeInertElements.length === 0) return;
        for (const element of this.routeInertElements) {
            if (element.hasAttribute('data-g7-route-inert')) {
                element.removeAttribute('inert');
                element.removeAttribute('data-g7-route-inert');
            }
        }
        this.routeInertElements = [];
    }

    /**
     * 새 화면이 커밋된 뒤 덮개를 걷습니다 — 그사이 다른 화면 처리가 시작됐으면 건드리지 않는다.
     *
     * `renderTemplate` 은 React 커밋 전에 돌아오므로 다음 두 프레임 뒤에 걷는다(커밋 전에 걷으면 앞 화면이 비친다).
     *
     * @param routeChangeId 덮개를 띄운 화면 처리의 세대
     * @return void
     * @since engine-v1.82.0
     */
    private hideTransitionOverlayAfterCommit(routeChangeId: number): void {
        const hide = (): void => {
            if (routeChangeId !== this.currentRouteChangeId) return;
            this.cancelEarlySpinnerTimer();
            this.earlySpinnerVisible = false;
            this.hideTransitionOverlay();
        };
        if (typeof requestAnimationFrame === 'function') {
            requestAnimationFrame(() => requestAnimationFrame(hide));
        } else {
            setTimeout(hide, 32);
        }
    }

    /**
     * 값을 그대로 둔 채 다시 받는 중인 데이터 소스를 전환 상태에 알립니다 — 흐림(`blur_until_loaded` 의 `data_sources`)이
     * 앞 값이 있어도 「받는 중」으로 서게 한다.
     *
     * @param ids 데이터 소스 id
     * @param refreshing 받는 중이면 true, 끝났으면 false
     * @return void
     * @since engine-v1.82.0
     */
    private markRefreshingSources(ids: string[], refreshing: boolean): void {
        let changed = false;
        for (const id of ids) {
            if (refreshing && !this.queryRefetchingSources.has(id)) {
                this.queryRefetchingSources.add(id);
                changed = true;
            } else if (!refreshing && this.queryRefetchingSources.delete(id)) {
                changed = true;
            }
        }
        if (changed) {
            const ids = Array.from(this.queryRefetchingSources);
            if (refreshing) {
                transitionManager.setRefreshingSources?.(ids);
            } else {
                // 해제는 받은 값의 화면 갱신(updateTemplateData — startTransition 갱신)과 같은 갈래로 묶는다 — 따로 내면 소스마다
                // 렌더 주기가 한 번 더 돌았다(잠금 「렌더 주기」) (@since engine-v1.82.0)
                React.startTransition(() => {
                    transitionManager.setRefreshingSources?.(ids);
                });
            }
        }
    }

    /**
     * 다시 받는 중 소스 목록을 통째로 바꿉니다(화면 전환 때 비움).
     *
     * @param ids 데이터 소스 id
     * @param reset 기존 목록을 버리면 true
     * @return void
     * @since engine-v1.82.0
     */
    private setQueryRefetchingSources(ids: string[], reset: boolean): void {
        if (reset) {
            if (this.queryRefetchingSources.size === 0 && ids.length === 0) return;
            this.queryRefetchingSources = new Set(ids);
            transitionManager.setRefreshingSources?.(ids);
            return;
        }
        this.markRefreshingSources(ids, true);
    }


    /**
     * initLocal/initGlobal/initIsolated 옵션 처리
     *
     * 데이터 소스의 initLocal/initGlobal/initIsolated 옵션에 따라
     * 응답 데이터를 로컬/전역/격리된 상태에 복사합니다.
     *
     * initLocalDefaults 지원:
     * - initLocalDefaults 객체의 각 키-값을 기본값으로 사용
     * - API 응답 데이터와 병합하여 API 값이 없으면 기본값 사용
     * - 값이 {{...}} 표현식이면 fetchedData를 컨텍스트로 평가
     *
     * refetchOnMount: true인 데이터 소스가 있으면 _forceLocalInit 플래그를 추가하여
     * DynamicRenderer에서 해시 비교 없이 강제로 로컬 상태를 초기화하도록 합니다.
     *
     * @param dataSources 데이터 소스 배열
     * @param fetchedData fetch된 데이터 (sourceId -> data)
     * @param localInit 로컬 상태 초기화 객체 (mutate됨)
     * @param isolatedInit 격리된 상태 초기화 객체 (선택적, mutate됨)
     * @param baseLocal 병합 기준 _local (생략하면 현재 _local)
     */
    private processInitOptions(
        dataSources: any[],
        fetchedData: Record<string, any>,
        localInit: Record<string, any>,
        isolatedInit?: Record<string, any>,
        baseLocal?: Record<string, any>
    ): void {
        // 병합 기준 _local — 다른 화면의 blocking 응답은 앞 화면 _local 과 섞지 않는다(호출부가 빈 객체를 넘김) (@since engine-v1.81.2)
        const currentLocal = baseLocal ?? this.globalState._local;

        // refetchOnMount: true인 데이터 소스가 있는지 확인
        const hasRefetchOnMount = dataSources.some(
            (source: any) => source.refetchOnMount === true && source.initLocal
        );

        // refetchOnMount가 있으면 강제 초기화 플래그 추가
        if (hasRefetchOnMount) {
            localInit._forceLocalInit = Date.now();
            logger.log('refetchOnMount detected, forcing local state init');
        }

        dataSources.forEach((source: any) => {
            const data = fetchedData[source.id];
            if (!data) {
                return;
            }

            // API 응답에서 실제 데이터 추출 (data.data 또는 data 자체)
            const actualData = data.data ?? data;

            // initLocal 처리: _local[key]에 데이터 복사 (깊은 병합)
            // 레이아웃 레벨 initLocal 기본값이 있으면 유지하고, 데이터소스 값과 병합
            // 문자열 형태: 전체 데이터 저장
            // 객체 형태 { key, path }: 특정 필드만 저장
            // 맵 형태 { targetKey: pathOrExpression }: 여러 필드를 각각 저장 (engine-v1.7.0+)
            if (source.initLocal) {
                if (typeof source.initLocal === 'string') {
                    let mergedData = actualData;

                    // initLocalDefaults가 있으면 기본값과 병합
                    if (source.initLocalDefaults && typeof source.initLocalDefaults === 'object') {
                        const defaults = this.evaluateDefaults(source.initLocalDefaults, fetchedData);
                        // 기본값을 먼저 적용하고, API 데이터로 덮어쓰기 (API 값 우선)
                        mergedData = { ...defaults, ...actualData };

                        logger.log(`initLocalDefaults applied for ${source.initLocal}:`, Object.keys(defaults));
                    }

                    // 레이아웃 레벨 initLocal 기본값과 깊은 병합
                    // 기존 _local[key] 값이 있으면 기본값으로 유지, API 응답 값과 병합
                    const existingValue = currentLocal?.[source.initLocal];
                    if (existingValue !== undefined && typeof existingValue === 'object' && typeof mergedData === 'object') {
                        localInit[source.initLocal] = this.deepMerge(existingValue, mergedData);
                        logger.log(`initLocal (merged): ${source.id}.data -> _local.${source.initLocal}`);
                    } else {
                        localInit[source.initLocal] = mergedData;
                        logger.log(`initLocal: ${source.id}.data -> _local.${source.initLocal}`);
                    }
                } else if (typeof source.initLocal === 'object' && source.initLocal.key) {
                    // 레거시 형식: { key: "targetKey", path: "data.path" }
                    const { key, path } = source.initLocal;
                    // path가 지정되면 해당 경로의 데이터만 추출 (표현식 지원)
                    let targetData = path ? this.extractValueByPathOrExpression(actualData, path, source.id) : actualData;

                    // initLocalDefaults가 있으면 기본값과 병합
                    if (source.initLocalDefaults && typeof source.initLocalDefaults === 'object') {
                        const defaults = this.evaluateDefaults(source.initLocalDefaults, fetchedData);
                        targetData = { ...defaults, ...targetData };

                        logger.log(`initLocalDefaults applied for ${key}:`, Object.keys(defaults));
                    }

                    // 레이아웃 레벨 initLocal 기본값과 깊은 병합
                    const existingValue = currentLocal?.[key];
                    if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                        localInit[key] = this.deepMerge(existingValue, targetData);
                        logger.log(`initLocal (merged): ${source.id}.data${path ? '.' + path : ''} -> _local.${key}`);
                    } else {
                        localInit[key] = targetData;
                        logger.log(`initLocal: ${source.id}.data${path ? '.' + path : ''} -> _local.${key}`);
                    }
                } else if (typeof source.initLocal === 'object') {
                    // 맵 형식 (engine-v1.7.0+): 다양한 표기법 지원
                    // 1. 평탄 맵: { "selectedItems": "data.item_ids" }
                    // 2. dot notation 타겟: { "checkout.item_coupons": "data.promotions.item_coupons" }
                    // 3. 중첩 객체: { "checkout": { "item_coupons": "data.promotions.item_coupons" } }
                    // 4. 병합 전략: { "_merge": "deep" | "shallow" | "replace", "key": "path" }

                    // 병합 전략 추출 (기본값: deep)
                    const mergeStrategy = (source.initLocal._merge as 'deep' | 'shallow' | 'replace') || 'deep';

                    // 중첩 객체 표기법을 dot notation으로 평탄화
                    const mappings = this.flattenNestedObjectToMappings(source.initLocal);

                    for (const { targetPath, sourcePath } of mappings) {
                        // 경로 또는 표현식에서 값 추출
                        const targetData = this.extractValueByPathOrExpression(actualData, sourcePath, source.id);

                        // dot notation 경로 처리
                        if (targetPath.includes('.')) {
                            // 중첩 경로: 기존 _local 값을 먼저 복사 후 setValueAtPath로 병합
                            const rootKey = targetPath.split('.')[0];

                            // localInit에 rootKey가 없으면 기존 _local 값 복사
                            if (localInit[rootKey] === undefined && currentLocal?.[rootKey] !== undefined) {
                                // 기존 _local 값을 깊은 복사하여 localInit에 설정
                                localInit[rootKey] = JSON.parse(JSON.stringify(currentLocal[rootKey]));
                            }

                            // 이제 setValueAtPath로 중첩 경로에 값 설정
                            this.setValueAtPath(localInit, targetPath, targetData, mergeStrategy);
                            logger.log(`initLocal map (${mergeStrategy}): ${source.id} ${sourcePath} -> _local.${targetPath}`);
                        } else {
                            // 단일 키: 기존 로직 (레이아웃 레벨 기본값과 병합)
                            const existingValue = currentLocal?.[targetPath];
                            if (mergeStrategy === 'replace') {
                                localInit[targetPath] = targetData;
                                logger.log(`initLocal map (replace): ${source.id} ${sourcePath} -> _local.${targetPath}`);
                            } else if (mergeStrategy === 'shallow') {
                                if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                                    localInit[targetPath] = { ...existingValue, ...targetData };
                                    logger.log(`initLocal map (shallow): ${source.id} ${sourcePath} -> _local.${targetPath}`);
                                } else {
                                    localInit[targetPath] = targetData;
                                    logger.log(`initLocal map: ${source.id} ${sourcePath} -> _local.${targetPath}`);
                                }
                            } else {
                                // deep merge (기본값)
                                if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                                    localInit[targetPath] = this.deepMerge(existingValue, targetData);
                                    logger.log(`initLocal map (deep): ${source.id} ${sourcePath} -> _local.${targetPath}`);
                                } else {
                                    localInit[targetPath] = targetData;
                                    logger.log(`initLocal map: ${source.id} ${sourcePath} -> _local.${targetPath}`);
                                }
                            }
                        }
                    }
                }
            }

            // initGlobal 처리: _global[key]에 데이터 복사 (깊은 병합)
            // 레이아웃 레벨 initGlobal 기본값이 있으면 유지하고, 데이터소스 값과 병합
            // 배열 형태: 여러 전역 상태 동시 초기화
            // 문자열 형태: 전체 데이터 저장
            // 객체 형태 { key, path }: 특정 필드만 저장
            // 맵 형태 { targetKey: pathOrExpression }: 여러 필드를 각각 저장 (engine-v1.7.0+)
            if (source.initGlobal) {
                // 맵 형식인지 확인: 배열이 아니고, 객체이고, 'key' 프로퍼티가 없음
                const isMapFormat = typeof source.initGlobal === 'object' &&
                    !Array.isArray(source.initGlobal) &&
                    !('key' in source.initGlobal);

                if (isMapFormat) {
                    // 맵 형식 (engine-v1.7.0+): { targetKey1: pathOrExpression1, targetKey2: pathOrExpression2 }
                    for (const [targetKey, pathOrExpression] of Object.entries(source.initGlobal as Record<string, string>)) {
                        if (typeof pathOrExpression !== 'string') {
                            logger.warn(`initGlobal map value must be string, got ${typeof pathOrExpression} for key ${targetKey}`);
                            continue;
                        }

                        // 경로 또는 표현식에서 값 추출
                        const targetData = this.extractValueByPathOrExpression(actualData, pathOrExpression, source.id);

                        // 레이아웃 레벨 initGlobal 기본값과 깊은 병합
                        const existingValue = this.globalState[targetKey];
                        if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                            this.globalState[targetKey] = this.deepMerge(existingValue, targetData);
                            logger.log(`initGlobal map (merged): ${source.id} ${pathOrExpression} -> _global.${targetKey}`);
                        } else {
                            this.globalState[targetKey] = targetData;
                            logger.log(`initGlobal map: ${source.id} ${pathOrExpression} -> _global.${targetKey}`);
                        }
                    }
                } else {
                    // 기존 형식: 배열 또는 단일 값
                    const initGlobalItems = Array.isArray(source.initGlobal)
                        ? source.initGlobal
                        : [source.initGlobal];

                    for (const item of initGlobalItems) {
                        if (typeof item === 'string') {
                            // 레이아웃 레벨 initGlobal 기본값과 깊은 병합
                            const existingValue = this.globalState[item];
                            if (existingValue !== undefined && typeof existingValue === 'object' && typeof actualData === 'object') {
                                this.globalState[item] = this.deepMerge(existingValue, actualData);
                                logger.log(`initGlobal (merged): ${source.id}.data -> _global.${item}`);
                            } else {
                                this.globalState[item] = actualData;
                                logger.log(`initGlobal: ${source.id}.data -> _global.${item}`);
                            }
                        } else if (typeof item === 'object' && item.key) {
                            const { key, path } = item;
                            // path가 지정되면 해당 경로의 데이터만 추출 (표현식 지원)
                            const targetData = path ? this.extractValueByPathOrExpression(actualData, path, source.id) : actualData;

                            // 레이아웃 레벨 initGlobal 기본값과 깊은 병합
                            const existingValue = this.globalState[key];
                            if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                                this.globalState[key] = this.deepMerge(existingValue, targetData);
                                logger.log(`initGlobal (merged): ${source.id}.data${path ? '.' + path : ''} -> _global.${key}`);
                            } else {
                                this.globalState[key] = targetData;
                                logger.log(`initGlobal: ${source.id}.data${path ? '.' + path : ''} -> _global.${key}`);
                            }
                        }
                    }
                }
            }

            // initIsolated 처리: _isolated[key]에 데이터 복사 (깊은 병합)
            // 레이아웃 레벨 initIsolated 기본값이 있으면 유지하고, 데이터소스 값과 병합
            // isolatedState 속성이 정의된 컴포넌트에서만 유효
            // 맵 형태 { targetKey: pathOrExpression }: 여러 필드를 각각 저장 (engine-v1.7.0+)
            if (isolatedInit && source.initIsolated) {
                if (typeof source.initIsolated === 'string') {
                    // 레이아웃 레벨 initIsolated 기본값과 깊은 병합
                    const existingValue = isolatedInit[source.initIsolated];
                    if (existingValue !== undefined && typeof existingValue === 'object' && typeof actualData === 'object') {
                        isolatedInit[source.initIsolated] = this.deepMerge(existingValue, actualData);
                        logger.log(`initIsolated (merged): ${source.id}.data -> _isolated.${source.initIsolated}`);
                    } else {
                        isolatedInit[source.initIsolated] = actualData;
                        logger.log(`initIsolated: ${source.id}.data -> _isolated.${source.initIsolated}`);
                    }
                } else if (typeof source.initIsolated === 'object' && source.initIsolated.key) {
                    // 레거시 형식: { key: "targetKey", path: "data.path" }
                    const { key, path } = source.initIsolated;
                    // path가 지정되면 해당 경로의 데이터만 추출 (표현식 지원)
                    const targetData = path ? this.extractValueByPathOrExpression(actualData, path, source.id) : actualData;

                    // 레이아웃 레벨 initIsolated 기본값과 깊은 병합
                    const existingValue = isolatedInit[key];
                    if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                        isolatedInit[key] = this.deepMerge(existingValue, targetData);
                        logger.log(`initIsolated (merged): ${source.id}.data${path ? '.' + path : ''} -> _isolated.${key}`);
                    } else {
                        isolatedInit[key] = targetData;
                        logger.log(`initIsolated: ${source.id}.data${path ? '.' + path : ''} -> _isolated.${key}`);
                    }
                } else if (typeof source.initIsolated === 'object') {
                    // 맵 형식 (engine-v1.7.0+): { targetKey1: pathOrExpression1, targetKey2: pathOrExpression2 }
                    for (const [targetKey, pathOrExpression] of Object.entries(source.initIsolated)) {
                        if (typeof pathOrExpression !== 'string') {
                            logger.warn(`initIsolated map value must be string, got ${typeof pathOrExpression} for key ${targetKey}`);
                            continue;
                        }

                        // 경로 또는 표현식에서 값 추출
                        const targetData = this.extractValueByPathOrExpression(actualData, pathOrExpression, source.id);

                        // 레이아웃 레벨 initIsolated 기본값과 깊은 병합
                        const existingValue = isolatedInit[targetKey];
                        if (existingValue !== undefined && typeof existingValue === 'object' && typeof targetData === 'object') {
                            isolatedInit[targetKey] = this.deepMerge(existingValue, targetData);
                            logger.log(`initIsolated map (merged): ${source.id} ${pathOrExpression} -> _isolated.${targetKey}`);
                        } else {
                            isolatedInit[targetKey] = targetData;
                            logger.log(`initIsolated map: ${source.id} ${pathOrExpression} -> _isolated.${targetKey}`);
                        }
                    }
                }
            }
        });
    }

    /**
     * initLocalDefaults의 각 값을 평가
     *
     * {{...}} 표현식이면 fetchedData를 컨텍스트로 평가하고,
     * 그렇지 않으면 원본 값을 그대로 사용합니다.
     *
     * @param defaults 기본값 객체
     * @param fetchedData fetch된 데이터 (표현식 평가 컨텍스트)
     * @returns 평가된 기본값 객체
     */
    private evaluateDefaults(
        defaults: Record<string, any>,
        fetchedData: Record<string, any>
    ): Record<string, any> {
        const result: Record<string, any> = {};

        for (const [key, value] of Object.entries(defaults)) {
            if (typeof value === 'string' && value.startsWith('{{') && value.endsWith('}}')) {
                // {{...}} 표현식 평가
                const expression = value.slice(2, -2).trim();
                result[key] = this.evaluateExpression(expression, fetchedData);
            } else {
                // 그대로 사용
                result[key] = value;
            }
        }

        return result;
    }

    /**
     * 간단한 표현식 평가
     *
     * 점(.) 표기법과 옵셔널 체이닝(?.)을 지원하며,
     * nullish 병합 연산자(??)도 지원합니다.
     *
     * @param expression 평가할 표현식 (예: "board_config?.data?.defaults?.type ?? 'basic'")
     * @param context 평가 컨텍스트
     * @returns 평가 결과
     */
    private evaluateExpression(expression: string, context: Record<string, any>): any {
        try {
            // nullish 병합 연산자 처리
            const nullishParts = expression.split('??').map(p => p.trim());

            for (const part of nullishParts) {
                // 리터럴 값 체크 (따옴표로 감싸진 문자열, 숫자, boolean)
                if (/^['"].*['"]$/.test(part)) {
                    return part.slice(1, -1); // 따옴표 제거
                }
                if (part === 'true') return true;
                if (part === 'false') return false;
                if (/^-?\d+(\.\d+)?$/.test(part)) return Number(part);

                // 경로 평가
                const value = this.getNestedValue(context, part);
                if (value !== undefined && value !== null) {
                    return value;
                }
            }

            return undefined;
        } catch (error) {
            logger.warn(`Expression evaluation failed: ${expression}`, error);
            return undefined;
        }
    }

    /**
     * 중첩 객체에서 값 가져오기
     *
     * 점(.) 표기법과 옵셔널 체이닝(?.)을 지원합니다.
     *
     * @param obj 대상 객체
     * @param path 경로 (예: "board_config?.data?.defaults?.type")
     * @returns 찾은 값 또는 undefined
     */
    private getNestedValue(obj: any, path: string): any {
        // ?. 를 . 로 정규화
        const normalizedPath = path.replace(/\?\./g, '.');

        let current = obj;

        // 경로를 파싱하여 각 부분 추출 (배열 인덱스 포함)
        // "[0].name" → ["[0]", "name"]
        // "data[0].name" → ["data", "[0]", "name"]
        // "items[0][1].value" → ["items", "[0]", "[1]", "value"]
        const parts = normalizedPath.split(/\.(?![^\[]*\])/).flatMap(part => {
            // 배열 인덱스 분리: "data[0]" → ["data", "[0]"]
            const matches = part.match(/^([^\[]*)((?:\[\d+\])*)$/);
            if (matches) {
                const [, base, indices] = matches;
                const result: string[] = [];
                if (base) result.push(base);
                // "[0][1]" → ["[0]", "[1]"]
                const indexMatches = indices.match(/\[\d+\]/g);
                if (indexMatches) result.push(...indexMatches);
                return result;
            }
            return [part];
        }).filter(p => p !== '');

        for (const part of parts) {
            if (current === undefined || current === null) {
                return undefined;
            }

            // 배열 인덱스 처리: "[0]" → 0
            if (part.startsWith('[') && part.endsWith(']')) {
                const index = parseInt(part.slice(1, -1), 10);
                current = current[index];
            } else {
                current = current[part];
            }
        }

        return current;
    }

    /**
     * 경로 또는 표현식에서 값 추출
     *
     * 경로가 {{...}} 형식이면 표현식으로 평가하고,
     * 그렇지 않으면 일반 경로로 처리합니다.
     *
     * @param obj 대상 객체 (API 응답 데이터)
     * @param pathOrExpression 경로 또는 표현식
     * @param sourceId 데이터 소스 ID (로깅용)
     * @returns 추출된 값
     *
     * @example
     * // 일반 경로
     * extractValueByPathOrExpression(data, "data.items", "cart")
     *
     * @example
     * // 표현식
     * extractValueByPathOrExpression(data, "{{data.items.map(i => i.id)}}", "cart")
     */
    private extractValueByPathOrExpression(obj: any, pathOrExpression: string, sourceId: string): any {
        // 단일 바인딩 판정은 BindingShape 정본을 쓴다. 종전 greedy 정규식
        // `^\{\{(.+)\}\}$` 은 `"{{a}}-{{b}}"` 같은 보간 문자열까지 단일 바인딩으로 오판해
        // `a}}-{{b` 를 식으로 평가하려 했고, 그 결과는 조용한 undefined 였다.
        // @since engine-v1.55.0
        const expression = extractSingleBinding(pathOrExpression);

        if (expression !== null) {
            const bindingEngine = new DataBindingEngine();

            // 컨텍스트 구성: data 변수로 API 응답 접근 가능
            const context: Record<string, any> = {
                data: obj,
                // _global, _local도 컨텍스트에 추가
                _global: this.globalState,
                _local: this.globalState._local || {},
            };

            try {
                // 파이프 표현식은 evaluatePipeExpression 으로 평가한다 — evaluateExpression 은
                // `|` 를 JS 비트 OR 로 본다. @since engine-v1.55.0
                const result = hasPipes(expression)
                    ? bindingEngine.evaluatePipeExpression(expression, context, { skipCache: true })
                    : bindingEngine.evaluateExpression(expression, context);
                logger.log(`initLocal/initGlobal expression evaluated: ${pathOrExpression} -> `, result);
                return result;
            } catch (error) {
                logger.warn(`initLocal/initGlobal expression evaluation failed for ${sourceId}:`, pathOrExpression, error);
                return undefined;
            }
        }

        // 일반 경로로 처리
        return this.getNestedValue(obj, pathOrExpression);
    }

    /**
     * 레이아웃이 쓰는 확장 컴포넌트 중 등록되지 않은 것을 보고합니다.
     *
     * 확장 번들 로드는 초기 라우트 처리 **전에** await 되므로(init 7 → 8) 등록이 첫 렌더보다
     * 늦는 일은 구조적으로 없다. 그러나 번들 로드 자체가 실패하면 등록은 영영 오지 않고,
     * 그때 DynamicRenderer 는 노드마다 null 을 반환해 화면에서 조용히 사라진다.
     *
     * 노드별 에러는 "이 컴포넌트가 없다" 까지만 말하고 원인(번들 실패)을 가리키지 못하므로,
     * 레이아웃 단위로 모아 한 번에 보고한다 — 확장 컴포넌트가 통째로 빠졌다는 사실 자체가
     * 곧 원인을 지목한다.
     *
     * @param layout 로드된 레이아웃 JSON
     */
    private reportMissingExtensionComponents(layout: any): void {
        const COMPONENT_NODE_TYPES = new Set(['basic', 'composite', 'layout']);
        const usedNames = new Set<string>();

        // 자식 운반 키(children/slots/cellChildren…)를 열거하지 않고 전 구조를 훑는다.
        // 열거하면 새 키가 생길 때 그 가지가 조용히 검사에서 빠진다.
        const walk = (value: any): void => {
            if (Array.isArray(value)) {
                value.forEach(walk);

                return;
            }

            if (value === null || typeof value !== 'object') {
                return;
            }

            // 컴포넌트 노드는 name + 컴포넌트 타입을 함께 갖는다. `type` 만 보면 폼 필드 props
            // (`{ name: "mail.host", type: "text" }`)가 같은 모양이라 대량 오검출된다.
            if (typeof value.name === 'string' && COMPONENT_NODE_TYPES.has(value.type)) {
                usedNames.add(value.name);
            }

            Object.values(value).forEach(walk);
        };

        walk(layout);

        const missing = ComponentRegistry.getInstance().getMissingExtensionComponents([...usedNames]);

        if (missing.length === 0) {
            return;
        }

        logger.error(
            '확장 컴포넌트가 등록되지 않았습니다 — 해당 확장의 번들 로드가 실패했을 수 있습니다. '
            + '이 컴포넌트들은 화면에서 렌더되지 않습니다:',
            missing
        );
    }

    /**
     * 레이아웃의 외부 스크립트 로드
     *
     * scripts 속성에 정의된 외부 스크립트를 동적으로 로드합니다.
     * if 조건이 있는 경우 조건을 평가하여 조건을 만족할 때만 로드합니다.
     * 이미 로드된 스크립트(같은 id)는 중복 로드하지 않습니다.
     *
     * @param scripts 스크립트 정의 배열
     * @param conditionContext 조건 평가를 위한 컨텍스트 (route, query, _global)
     */
    private async loadLayoutScripts(
        scripts: LayoutScript[],
        conditionContext: Record<string, any>
    ): Promise<void> {
        const loadPromises: Promise<void>[] = [];
        // 조건 평가용 바인딩 엔진. TemplateApp 에는 bindingEngine 필드가 없어 종전의 `this.bindingEngine` 은
        // undefined 였고, `{{...}}` 조건은 평가 중 예외로 늘 거짓이 되어 스크립트가 로드되지 않았다
        const conditionBindingEngine = new DataBindingEngine();

        for (const script of scripts) {
            // 조건 체크 (if 또는 conditions)
            // evaluateRenderCondition은 if가 우선, 둘 다 없으면 true 반환
            if (script.if !== undefined || script.conditions !== undefined) {
                const shouldLoad = evaluateRenderCondition(
                    { if: script.if, conditions: script.conditions },
                    conditionContext,
                    conditionBindingEngine,
                    `script:${script.id}`
                );
                if (!shouldLoad) {
                    logger.log(`Script skipped (condition not met): ${script.id}`);
                    continue;
                }
            }

            // 이미 로드된 스크립트는 건너뛰기
            const existingScript = document.getElementById(script.id);
            if (existingScript) {
                logger.log(`Script already loaded: ${script.id}`);
                continue;
            }

            // 원격 스크립트 차단 (KVE-2026-1915 B-2 + 신뢰 출처 허용목록): src 는 same-origin
            // path-only 이거나, 확장이 manifest 로 선언한 신뢰 호스트(G7Config.trustedScriptHosts)에
            // 속한 외부 스크립트만 허용한다. 미선언 외부 origin(`//`·scheme 포함)은 원격 코드
            // 로드 경로이므로 skip + 경고. (AuthManager.updateConfig loginPath same-origin 정책과 동형)
            if (!this.isAllowedScriptSrc(script.src)) {
                logger.warn(
                    `Blocked untrusted external script src (same-origin path or declared trusted host required): ${script.id} (${script.src})`
                );
                continue;
            }

            loadPromises.push(this.loadLayoutScript(script));
        }

        // 모든 스크립트 로드 완료 대기
        if (loadPromises.length > 0) {
            await Promise.all(loadPromises);
            logger.log(`All scripts loaded: ${scripts.filter(s => !document.getElementById(s.id) || loadPromises.length > 0).map(s => s.id).join(', ')}`);
        }
    }

    /**
     * 레이아웃 스크립트 1건을 로드합니다 (재시도 + 실패 표면화).
     *
     * 종전에는 `onerror` 에서 `resolve()` 로 삼켜, 실패가 로그 한 줄 말고는 어디에도
     * 남지 않았다. 그 스크립트가 등록하는 핸들러가 전부 미등록이 되어도 사용자에게는
     * "버튼이 안 눌린다" 로만 나타났다. 같은 저장소의 `ModuleAssetLoader.loadJS` 는
     * 이미 재시도 + 실패 목록 계층을 갖고 있다 — 이 경로만 그 계층이 없었다.
     *
     * `convertToCurrentMode` 를 거치는 이유: 레이아웃 JSON 의 `src` 는 확장자 형태로
     * 굳어 있는데, 확장자를 정적 location 이 가로채는 서버(자산 URL 이중 모드)에서는
     * 그 형태가 404 다. 서버가 굳혀 내려준 다른 자산 URL 들과 같은 보정을 받아야 한다.
     *
     * 실패해도 reject 하지 않는다 — 한 스크립트의 실패가 나머지 스크립트 로드를 막지
     * 않는다는 기존 계약을 유지한다. 대신 `failedLayoutScripts` 와 안내 배너로 표면화한다.
     *
     * 모드 보정 전에 사이트 마운트 접두사를 붙인다(`withBasePrefix()`, 이미 붙은 값·`//host` 는
     * 그대로). 레이아웃이 적은 루트 상대 주소는 그 값을 쓰는 쪽이 접두사를 붙인다는 규칙
     * (`A`·`Img` 컴포넌트, `apiCall` 타깃)과 같다 — 붙이지 않으면 하위 폴더 설치에서 확장자 방식일 때
     * 요청이 사이트 밖으로 나가 404 가 된다(확장자 없는 방식은 모드 변환이 접두사를 붙여 가려졌다).
     *
     * @param script 스크립트 정의
     * @returns Promise<void> 성공·실패 모두 resolve
     */
    private async loadLayoutScript(script: LayoutScript): Promise<void> {
        const url = script.src.startsWith('/') ? convertToCurrentMode(withBasePrefix(script.src)) : script.src;

        try {
            await loadScriptWithRetry(
                url,
                { id: script.id },
                { label: `layout-script:${script.id}` }
            );

            this.failedLayoutScripts.delete(script.id);
            clearAssetFailure(`layout-script:${script.id}`);
            logger.log(`Script loaded successfully: ${script.id}`);
        } catch (error) {
            this.failedLayoutScripts.add(script.id);
            logger.warn(`Failed to load script after retries: ${script.id} (${url})`, error);

            notifyAssetFailure({
                id: `layout-script:${script.id}`,
                label: this.layoutScriptLabel(script),
                retry: async () => {
                    document.getElementById(script.id)?.remove();
                    await loadScriptWithRetry(
                        url,
                        { id: script.id },
                        { label: `layout-script:${script.id}` }
                    );
                    this.failedLayoutScripts.delete(script.id);
                },
            });
        }
    }

    /**
     * 레이아웃 스크립트 실패 안내에 쓸 사람이 읽는 이름을 고릅니다.
     *
     * 레이아웃·확장이 `label` 로 선언한 이름(`$t:키` 면 번역)을 쓰고, 없거나 번역이 풀리지 않으면
     * 일반 이름(「화면 기능 스크립트」)을 쓴다. 종전에는 스크립트 id 를 그대로 넘겨
     * 「daum_postcode_script을(를) 불러오지 못했습니다.」처럼 내부 식별자가 보였다(7.1.0 실측 M1F-10).
     *
     * @param script 스크립트 정의
     * @returns 안내에 쓸 이름
     * @since engine-v1.79.0
     */
    private layoutScriptLabel(script: LayoutScript): string {
        const generic = assetText('core.assets.layout_script', '화면 기능 스크립트');
        const declared = typeof script.label === 'string' ? script.label.trim() : '';

        if (declared === '') {
            return generic;
        }

        if (declared.startsWith('$t:')) {
            const key = declared.slice(3);
            const translated = assetText(key, '');

            return translated !== '' && translated !== key ? translated : generic;
        }

        return declared;
    }

    /**
     * 끝내 로드하지 못한 레이아웃 스크립트 id 목록을 돌려줍니다.
     *
     * @returns 실패한 스크립트 id 배열
     */
    public getFailedLayoutScripts(): string[] {
        return Array.from(this.failedLayoutScripts);
    }

    /**
     * 레이아웃 스크립트 src 가 로드 허용 대상인지 판정합니다
     * (KVE-2026-1915 B-2 + 신뢰 출처 허용목록).
     *
     * 허용:
     *  1. `/` 로 시작하는 same-origin 절대 경로.
     *  2. 확장이 manifest(`trusted_script_hosts`)로 선언한 신뢰 호스트에 속한 외부 스크립트
     *     — 코어가 집계해 `window.G7Config.trustedScriptHosts` 로 노출한다. 예: CKEditor5
     *     (cdn.ckeditor.com), Daum 우편번호(t1.daumcdn.net).
     * 차단: 그 외 `//`(protocol-relative)·scheme 포함 외부 origin(미선언 원격 코드 로드).
     *
     * 판정식 자체는 `support/scriptSrcPolicy` 가 SSoT 다 — 같은 판정을 쓰는 주입 경로가
     * 레이아웃 `scripts[]` 말고도 여럿(loadScript 액션·확장 핸들러 재로드·편집기 프리뷰·
     * `G7Core.asset.loadScript`)이라, 사본이 생기면 그 차집합이 우회로가 된다.
     *
     * @param src 스크립트 src 문자열
     * @returns 로드 허용이면 true
     */
    private isAllowedScriptSrc(src: string): boolean {
        return isAllowedScriptSrcImpl(src);
    }

    /**
     * 초기화 에러 화면 표시
     *
     * 문서 이탈 중(새로고침으로 버려지는 문서)에는 렌더하지 않는다. 사용자가 이미
     * 떠난 화면에 에러를 그려봐야 다음 문서가 그 위를 덮을 뿐이고, 새로고침 연타 시
     * "초기화 실패" 가 번쩍이는 원인이 된다.
     *
     * @param error 초기화 중 발생한 에러
     * @return void
     * @since engine-v1.53.0 (이탈 가드 추가)
     */
    private showInitError(error: Error): void {
        // 초기화 오류 화면이 대신 그려진다 — 확인 중 표시를 남기지 않는다 (engine-v1.95.0)
        this.hideAuthCheckIndicator();
        if (isDocumentUnloading()) {
            logger.warn('Init failed while document is unloading — skipping error screen', error);
            return;
        }

        // Error를 TemplateEngineError로 변환
        const templateError = toTemplateEngineError(error);

        // 오류 화면이 #app 을 덮기 전에 React 루트를 내려놓는다 — 그대로 두면 지워진 노드에 토스트 등이
        // 다시 그려지며 NotFoundError 가 수백 건 쌓인다 (engine-v1.79.0)
        releaseTemplateRoot();

        // ErrorDisplay를 사용하여 렌더링
        // 원본 에러도 전달하여 상세 메시지 추출 가능하도록 함
        ErrorDisplay.renderFromError(
            'app',
            templateError,
            ErrorDisplay.text('core.errors.init_failed'),
            this.config.debug,
            {
                templateId: this.config.templateId,
                locale: this.config.locale,
            },
            undefined, // translationEngine
            error // originalError
        );
    }

    /**
     * 레이아웃 전환 오버레이 표시 (순수 DOM 조작)
     *
     * React 렌더 사이클과 무관하게 즉시 적용됩니다.
     *
     * @since engine-v1.23.0
     */
    private showTransitionOverlay(config: boolean | { enabled: boolean; style?: string; target?: string; skeleton?: { component: string; animation?: string; iteration_count?: number }; spinner?: { component?: string; text?: string } }, layoutData?: any): void {
        // config 정규화
        const normalized = typeof config === 'boolean'
            ? { enabled: config, style: 'opaque' as const, target: undefined as string | undefined, skeleton: undefined as any, spinner: undefined as any }
            : { enabled: config.enabled, style: config.style || 'opaque', target: config.target, skeleton: (config as any).skeleton, spinner: (config as any).spinner, fallback_target: (config as any).fallback_target as string | undefined };

        if (!normalized.enabled) return;

        // 기존 오버레이가 있으면 제거
        this.hideTransitionOverlay();

        // skeleton 스타일: React 기반 스켈레톤 UI 렌더링 (@since engine-v1.24.0)
        // 3단계 타겟팅: target → fallback_target → fullpage (@since engine-v1.24.2)
        if (normalized.style === 'skeleton' && normalized.skeleton?.component && normalized.target && layoutData) {
            this.renderSkeletonOverlay(normalized.target, normalized.skeleton, layoutData, normalized.fallback_target);
            return;
        }

        // spinner 스타일: 커스텀 로딩 컴포넌트 또는 기본 스피너 렌더링 (@since engine-v1.29.0)
        // skeleton과 동일한 3단계 타겟팅 지원
        if (normalized.style === 'spinner' && normalized.target) {
            this.renderSpinnerOverlay(normalized.target, normalized.spinner, normalized.fallback_target);
            return;
        }

        // 다크 모드 감지 — 템플릿이 선언한 방식(클래스·시스템 설정)을 따르는 중립 표식으로 본다 (engine-v1.101.0)
        const isDark = getColorSchemeSignal().get() === 'dark';

        // 스타일별 CSS 생성
        let bgCss: string;
        let extraCss = '';
        switch (normalized.style) {
            case 'blur':
                bgCss = isDark ? 'rgba(17,24,39,0.3)' : 'rgba(255,255,255,0.3)';
                extraCss = 'backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);';
                break;
            case 'fade':
                bgCss = isDark ? 'rgba(17,24,39,0.8)' : 'rgba(255,255,255,0.8)';
                break;
            case 'skeleton':
                // skeleton 스타일이지만 필수 조건 미충족 시 opaque 폴백
                bgCss = isDark ? 'rgb(17,24,39)' : 'rgb(249,250,251)';
                break;
            case 'opaque':
            default:
                bgCss = isDark ? 'rgb(17,24,39)' : 'rgb(249,250,251)';
                break;
        }

        if (normalized.target) {
            // 런타임 CSS 규칙 + ::after 의사 요소 방식
            // - 문서 수준 규칙 → React 렌더 트리 외부 (재렌더 시 소멸하지 않음)
            // - ::after는 부모의 스태킹 컨텍스트 내부 → 형제 요소(header 등) 가림 불가
            // - React가 DOM 교체해도 같은 ID에 CSS 규칙 재매칭
            // - <style> 요소를 만들지 않는다 — 엄격한 스타일 정책에서 막혀 덮개가 사라진다(공개 #163).
            //   <head> 에는 같은 id 의 표식 요소가 남는다(덮개 생존 신호 계약).
            const selector = `#${CSS.escape(normalized.target)}`;
            this.transitionOverlayEl = setRuntimeStyleRules(
                'g7-transition-overlay',
                `${selector}{position:relative;z-index:0;}${selector}::after{content:'';position:absolute;inset:0;background:${bgCss};${extraCss}z-index:2147483647;pointer-events:none;}`
            );
        } else {
            // 폴백: target 미지정 시 전체 화면 DOM 오버레이
            const overlay = document.createElement('div');
            overlay.id = 'g7-transition-overlay';
            overlay.setAttribute('aria-hidden', 'true');
            // cssText 일괄 설정 대신 개별 속성으로 — backdrop-filter 같은 미지원 프로퍼티가
            // 한 선언 블록에 섞이면 일부 CSS 파서(jsdom 테스트 환경)가 그 블록 전체를 거부해
            // 앞선 background 까지 무효화한다. 개별 setProperty 는 미지원 속성만 무시되고
            // background 등 나머지는 보존된다(실제 브라우저 동작은 cssText 일괄과 동일).
            overlay.style.position = 'fixed';
            overlay.style.inset = '0';
            overlay.style.zIndex = '9999';
            overlay.style.pointerEvents = 'none';
            overlay.style.background = bgCss;
            // blur 스타일의 backdrop-filter — `prop:value;` 쌍을 분해해 개별 적용(브라우저에선
            // 적용, 미지원 파서에선 무시되어도 background 보존).
            for (const decl of extraCss.split(';')) {
                const idx = decl.indexOf(':');
                if (idx === -1) continue;
                overlay.style.setProperty(decl.slice(0, idx).trim(), decl.slice(idx + 1).trim());
            }
            document.body.appendChild(overlay);
            this.transitionOverlayEl = overlay;
        }
    }

    /**
     * 레이아웃 전환 오버레이 제거
     *
     * @since engine-v1.23.0
     */
    private hideTransitionOverlay(): void {
        if (this.transitionOverlayEl) {
            this.transitionOverlayEl.remove();
            this.transitionOverlayEl = null;
        }
        this.hideSkeletonOverlay();
    }

    /**
     * 스켈레톤 오버레이 React 렌더링
     *
     * React 트리 외부(#app의 형제)에 absolute positioned 컨테이너를 생성하고,
     * target 요소의 위치/크기를 기반으로 정확히 오버레이합니다.
     * 컴포넌트 레지스트리에서 스켈레톤 컴포넌트를 조회하여
     * 레이아웃의 components 트리를 props로 전달합니다.
     *
     * 설계 원칙:
     * - React 트리 외부 배치: renderTemplate()이 #app을 재렌더해도 스켈레톤 유지
     * - position: absolute (not fixed): 스크롤 상태에서도 header 가림 없음
     * - 동기 렌더: blocking data fetch 대기 시간에 즉시 표시
     *
     * @param target - 오버레이를 삽입할 컨테이너 요소 ID
     * @param skeletonConfig - 스켈레톤 설정 (component, animation, iteration_count)
     * @param layoutData - 현재 레이아웃 데이터 (components 트리 포함)
     * @since engine-v1.24.0
     */
    /**
     * 3단계 스켈레톤 오버레이 렌더링 (@since engine-v1.24.2)
     *
     * 네비게이션 컨텍스트에 따라 스켈레톤 범위가 달라집니다:
     * 1. target DOM 존재     → 해당 영역만 (페이지 내부 전환, 예: 마이페이지 탭)
     * 2. fallback_target 존재 → 해당 영역만 (페이지 전환, 예: 헤더에서 네비게이트)
     * 3. 둘 다 미존재 (초기 로드) → 전체 페이지 스켈레톤
     */
    private renderSkeletonOverlay(
        target: string,
        skeletonConfig: { component: string; animation?: string; iteration_count?: number },
        layoutData: any,
        fallbackTarget?: string
    ): void {
        const registry = ComponentRegistry.getInstance();
        const SkeletonComponent = registry.getComponent(skeletonConfig.component);

        if (!SkeletonComponent) {
            logger.log(`Skeleton component "${skeletonConfig.component}" not found in registry, falling back to opaque overlay`);
            this.showTransitionOverlay({ enabled: true, style: 'opaque', target });
            return;
        }

        // 3단계 fallback chain: target → fallback_target → #app (fullpage)
        let targetEl = document.getElementById(target);
        let skeletonScope: 'target' | 'fallback' | 'fullpage' = 'target';

        if (!targetEl && fallbackTarget) {
            targetEl = document.getElementById(fallbackTarget);
            skeletonScope = 'fallback';
        }
        if (!targetEl) {
            targetEl = document.getElementById('app');
            skeletonScope = 'fullpage';
        }
        if (!targetEl) {
            logger.log(`Skeleton overlay: no target found (target="#${target}", fallback="${fallbackTarget || 'none'}"), falling back to opaque overlay`);
            this.showTransitionOverlay({ enabled: true, style: 'opaque', target });
            return;
        }

        // 기존 스켈레톤 오버레이 제거
        this.hideSkeletonOverlay();

        const isDark = getColorSchemeSignal().get() === 'dark';
        const bgColor = isDark ? 'rgb(17,24,39)' : 'rgb(249,250,251)';

        // Step 1: 런타임 CSS 규칙으로 즉시 이전 컨텐츠 가림 (동기, 즉시 반영 — <style> 요소 없이, 공개 #163)
        // ::after 의사 요소는 React 렌더와 무관하게 즉시 적용됨
        // renderTemplate()이 #app DOM을 교체해도 새 #target에 ::after가 재매칭됨
        const cssTargetId = skeletonScope === 'fullpage' ? 'app'
            : skeletonScope === 'fallback' ? fallbackTarget!
            : target;
        const selector = `#${CSS.escape(cssTargetId)}`;
        this.transitionOverlayEl = setRuntimeStyleRules(
            'g7-skeleton-overlay-style',
            `${selector}{position:relative;z-index:0;}${selector}::after{content:'';position:absolute;inset:0;background:${bgColor};z-index:2147483646;pointer-events:none;}`
        );

        // Step 2: 스켈레톤 React 컨테이너를 document.body에 생성 (React 관리 #app 외부)
        // renderTemplate()이 #app 내부 DOM을 교체해도 body 직속 컨테이너는 파괴되지 않음
        // z-index: 20 — 헤더(z-30~50)보다 낮아 헤더를 가리지 않고, 컨텐츠(z-auto)보다 높아 커버
        const container = document.createElement('div');
        container.id = 'g7-skeleton-overlay';
        container.setAttribute('role', 'status');
        container.setAttribute('aria-busy', 'true');
        // 화면 언어 문구로 읽힌다 — 템플릿 번역 nav.loading(스피너 덮개와 같은 키), 없으면 영문 (engine-v1.79.0)
        const translatedLoading = (window as any).G7Core?.t?.('nav.loading');
        container.setAttribute('aria-label', typeof translatedLoading === 'string' && translatedLoading !== '' && translatedLoading !== 'nav.loading' ? translatedLoading : 'Loading...');

        if (skeletonScope === 'fullpage') {
            // 초기 로드: #app이 비어있어 getBoundingClientRect() height=0
            // → fixed 포지션으로 전체 뷰포트 커버
            container.style.cssText = [
                'position:fixed',
                'inset:0',
                'z-index:20',
                'overflow:hidden',
                'pointer-events:none',
                `background:${bgColor}`,
            ].join(';') + ';';
        } else {
            // target/fallback: DOM이 존재 → 해당 영역 크기/위치에 맞춤
            const rect = targetEl.getBoundingClientRect();
            const scrollX = window.scrollX || document.documentElement.scrollLeft;
            const scrollY = window.scrollY || document.documentElement.scrollTop;
            container.style.cssText = [
                'position:absolute',
                `top:${rect.top + scrollY}px`,
                `left:${rect.left + scrollX}px`,
                `width:${rect.width}px`,
                `height:${rect.height}px`,
                'z-index:20',
                'overflow:hidden',
                'pointer-events:none',
                `background:${bgColor}`,
            ].join(';') + ';';
        }

        document.body.appendChild(container);
        this.skeletonOverlayContainer = container;

        // 스켈레톤 컴포넌트 트리 결정 (scope에 따라 다름)
        // fullpage: 전체 컴포넌트 트리 → 헤더+컨텐츠+푸터 모두 스켈레톤
        // fallback: fallback_target의 자식만 → 컨텐츠 영역만 스켈레톤
        // target: target의 자식만 → 탭 컨텐츠 등 좁은 영역만 스켈레톤
        const components = layoutData.components || [];
        let targetComponents: any[];
        if (skeletonScope === 'fullpage') {
            targetComponents = components;
        } else {
            const searchId = skeletonScope === 'fallback' ? fallbackTarget! : target;
            targetComponents = this.findComponentChildrenById(components, searchId);
        }

        // React root 생성 및 스켈레톤 동기 렌더
        // flushSync: React 18+의 비동기 스케줄링을 강제 동기화
        // blocking fetch 대기 전에 DOM에 즉시 반영되어야 함
        const root = createReactRoot(container);
        this.skeletonOverlayRoot = root;

        flushSync(() => {
            root.render(
                React.createElement(SkeletonComponent, {
                    components: targetComponents,
                    options: {
                        animation: skeletonConfig.animation || 'pulse',
                        iteration_count: skeletonConfig.iteration_count || 5,
                    },
                })
            );
        });

        // 스켈레톤 컴포넌트가 자체 상태 영역(role="status")을 그리면 바깥 컨테이너의 역할·이름을 걷어
        // 화면 읽기 프로그램이 상태 영역을 두 번 읽지 않게 한다 (engine-v1.79.0)
        if (container.querySelector('[role="status"]')) {
            container.removeAttribute('role');
            container.removeAttribute('aria-label');
        }

        const scopeLabel = skeletonScope === 'fullpage' ? 'fullpage (#app)'
            : skeletonScope === 'fallback' ? `fallback (#${fallbackTarget})`
            : `target (#${target})`;
        logger.log(`Skeleton overlay rendered [${scopeLabel}] with "${skeletonConfig.component}" (${targetComponents.length} components)`);
    }

    /**
     * 컴포넌트 트리에서 특정 ID를 가진 컴포넌트의 children을 찾습니다.
     *
     * @param components - 검색할 컴포넌트 배열
     * @param targetId - 찾을 컴포넌트 ID
     * @returns 해당 ID 컴포넌트의 children 배열 (미발견 시 전체 트리 반환)
     * @since engine-v1.24.0
     */
    private findComponentChildrenById(components: any[], targetId: string): any[] {
        const search = (nodes: any[]): any[] | null => {
            for (const comp of nodes) {
                if (comp.id === targetId) {
                    return comp.children || [];
                }
                if (comp.children && Array.isArray(comp.children)) {
                    const found = search(comp.children);
                    if (found !== null) return found;
                }
            }
            return null;
        };
        // 미발견 시 전체 트리 반환 (폴백)
        return search(components) || components;
    }

    /**
     * 레이아웃을 받는 동안 덮개를 띄우도록 예약합니다.
     *
     * 앞 화면 레이아웃의 transition_overlay 가 spinner 이고 대상이 있으면, 잠시(빠른 전환에서 깜빡이지 않을 만큼) 뒤
     * 그 설정으로 스피너를 띄운다. 새 레이아웃을 받으면 2.5 단계가 이어받거나 걷는다.
     *
     * @param routeChangeId 이 화면 전환의 요청 ID
     * @return void
     * @since engine-v1.81.2
     */
    private scheduleEarlySpinner(routeChangeId: number): void {
        this.cancelEarlySpinnerTimer();
        const config: any = this.renderedTransitionOverlay;
        if (!config || typeof config !== 'object' || !config.enabled || config.style !== 'spinner' || !config.target) {
            return;
        }
        this.earlySpinnerTimer = setTimeout(() => {
            this.earlySpinnerTimer = null;
            if (routeChangeId !== this.currentRouteChangeId) {
                return;
            }
            this.renderSpinnerOverlay(config.target, config.spinner, config.fallback_target);
            this.earlySpinnerVisible = true;
        }, TemplateApp.EARLY_SPINNER_DELAY_MS);
    }

    /**
     * 덮개 예약을 취소합니다(이미 띄운 덮개는 그대로).
     *
     * @return void
     * @since engine-v1.81.2
     */
    private cancelEarlySpinnerTimer(): void {
        if (this.earlySpinnerTimer !== null) {
            clearTimeout(this.earlySpinnerTimer);
            this.earlySpinnerTimer = null;
        }
    }

    /**
     * 스피너 오버레이 렌더링 (@since engine-v1.29.0)
     *
     * 2단계 패턴:
     * Step 1: CSS ::after 주입으로 이전 콘텐츠 즉시 가림
     * Step 2: 타겟 요소 내부에 spinner 컨테이너 삽입 (position:absolute; inset:0)
     *
     * 컨테이너는 타겟 요소 내부에 삽입되어 문서 흐름에 따라 자연스럽게 스크롤됩니다.
     * renderTemplate이 DOM을 교체하면 컨테이너도 함께 사라지므로,
     * reattachSpinnerOverlay()로 새 DOM의 타겟에 재생성합니다.
     *
     * 3단계 fallback chain: target → fallback_target → #app (fullpage)
     *
     * @param target - 오버레이를 삽입할 컨테이너 요소 ID
     * @param spinnerConfig - 스피너 설정 (component, text)
     * @param fallbackTarget - target 미발견 시 폴백 타겟 ID
     */
    private renderSpinnerOverlay(
        target: string,
        spinnerConfig?: { component?: string; text?: string },
        fallbackTarget?: string
    ): void {
        // 3단계 fallback chain: target → fallback_target → #app (fullpage)
        let targetEl = document.getElementById(target);
        let spinnerScope: 'target' | 'fallback' | 'fullpage' = 'target';

        if (!targetEl && fallbackTarget) {
            targetEl = document.getElementById(fallbackTarget);
            spinnerScope = 'fallback';
        }
        if (!targetEl) {
            targetEl = document.getElementById('app');
            spinnerScope = 'fullpage';
        }
        if (!targetEl) {
            logger.log(`Spinner overlay: no target found (target="#${target}", fallback="${fallbackTarget || 'none'}"), falling back to opaque overlay`);
            this.showTransitionOverlay({ enabled: true, style: 'opaque', target });
            return;
        }

        // 기존 오버레이 제거
        this.hideSkeletonOverlay();

        // 런타임 CSS 규칙 — 타겟에 position:relative만 설정한다.
        // 회전 keyframes(`g7-spin`)는 코어 정적 CSS(g7-core.css)에 있다 — 번들 템플릿 PageLoading 이 그 이름에 기댄다(공개 #163).
        // 비주얼 스타일(배경색, z-index 등)은 컴포넌트가 결정
        const cssTargetId = spinnerScope === 'fullpage' ? 'app'
            : spinnerScope === 'fallback' ? fallbackTarget!
            : target;
        const selector = `#${CSS.escape(cssTargetId)}`;
        this.transitionOverlayEl = setRuntimeStyleRules('g7-skeleton-overlay-style', `${selector}{position:relative;}`);

        // 번역 텍스트를 미리 해석 (flushSync 내에서 G7Core.t()가 동작하지 않을 수 있음)
        const resolvedText = spinnerConfig?.text
            || (window as any).G7Core?.t?.('nav.loading')
            || '';

        // spinner 상태 저장 (renderTemplate 후 재생성용)
        this._spinnerState = {
            target,
            fallbackTarget,
            spinnerConfig,
            resolvedText,
        };

        // 타겟 요소 내부에 spinner 컨테이너 삽입
        this._mountSpinnerInTarget(targetEl);

        const scopeLabel = spinnerScope === 'fullpage' ? 'fullpage (#app)'
            : spinnerScope === 'fallback' ? `fallback (#${fallbackTarget})`
            : `target (#${target})`;
        const componentName = spinnerConfig?.component || 'default spinner';
        logger.log(`Spinner overlay rendered [${scopeLabel}] with "${componentName}"`);
    }

    /**
     * spinner 컨테이너를 타겟 요소 내부에 마운트
     *
     * 엔진은 빈 컨테이너만 제공합니다.
     * 포지셔닝, 배경, z-index, 다크모드 등 모든 비주얼 스타일은
     * 컴포넌트(또는 기본 폴백)가 결정합니다.
     *
     * @since engine-v1.29.0
     */
    private _mountSpinnerInTarget(
        targetEl: HTMLElement
    ): void {
        if (!this._spinnerState) return;

        const { spinnerConfig, resolvedText } = this._spinnerState;

        // 기존 spinner 정리
        if (this.skeletonOverlayRoot) {
            try { this.skeletonOverlayRoot.unmount(); } catch { /* DOM 이미 제거됨 */ }
            this.skeletonOverlayRoot = null;
        }
        if (this.skeletonOverlayContainer) {
            try { this.skeletonOverlayContainer.remove(); } catch { /* DOM 이미 제거됨 */ }
            this.skeletonOverlayContainer = null;
        }

        // 엔진은 빈 컨테이너만 삽입 — 스타일 없음, 컴포넌트가 모든 비주얼 결정
        const container = document.createElement('div');
        container.id = 'g7-skeleton-overlay';
        container.setAttribute('role', 'status');
        container.setAttribute('aria-busy', 'true');
        targetEl.appendChild(container);
        this.skeletonOverlayContainer = container;

        // 커스텀 로딩 컴포넌트 지정 시: React 렌더링 (컴포넌트가 자체 레이아웃/스타일 결정)
        if (spinnerConfig?.component) {
            const registry = ComponentRegistry.getInstance();
            const LoadingComponent = registry.getComponent(spinnerConfig.component);
            if (LoadingComponent) {
                const root = createReactRoot(container);
                this.skeletonOverlayRoot = root;
                flushSync(() => {
                    root.render(
                        React.createElement(LoadingComponent, {
                            options: { text: resolvedText },
                        })
                    );
                });
                return;
            }
            logger.log(`Spinner component "${spinnerConfig.component}" not found in registry, using default spinner`);
        }

        // 기본 스피너 폴백 (커스텀 컴포넌트 미지정 시) — 커스텀 컴포넌트 사용 시 이 코드는 실행되지 않음.
        // 모양은 코어 정적 CSS(g7-core.css)의 클래스로 준다. HTML 문자열의 style 속성은 엄격한 스타일 정책에서
        // 막혀 스피너가 보이지 않는다(공개 #163). 색은 종전대로 CSS 변수 --g7-overlay-bg·--g7-spinner-color 로 바꾼다.
        // 배경 기본값은 다른 덮개와 같은 판정으로 다크 모드면 gray-900 이다 — 수식 클래스 g7-spinner-overlay--dark 의
        // 규칙(g7-core.css)이 준다. --g7-overlay-bg 를 정의하는 곳이 없어 종전에는 다크 모드에서도 밝은 회색이 그려졌다
        const isDark = getColorSchemeSignal().get() === 'dark';
        const fallbackOverlay = document.createElement('div');
        fallbackOverlay.className = isDark ? 'g7-spinner-overlay g7-spinner-overlay--dark' : 'g7-spinner-overlay';
        const fallbackSpinner = document.createElement('div');
        fallbackSpinner.className = 'g7-spinner';
        fallbackOverlay.appendChild(fallbackSpinner);
        container.replaceChildren(fallbackOverlay);
    }

    /**
     * renderTemplate 후 새 DOM의 타겟 요소에 spinner 재생성
     *
     * renderTemplate이 #app 내부 DOM을 교체하면 타겟 내부의 spinner도 함께 사라집니다.
     * 이 메서드는 새 DOM에서 타겟을 찾아 spinner를 재생성합니다.
     *
     * @since engine-v1.29.0
     */
    private reattachSpinnerOverlay(attempt: number = 0): void {
        if (!this._spinnerState) return;

        const newTarget = this.findSpinnerTarget();
        if (!newTarget) return;

        // 이미 지금 대상에 붙어 있으면 그대로 둔다(커밋 뒤 확인에서 다시 마운트해 깜빡이지 않게)
        if (attempt === 0 || !(this.skeletonOverlayContainer?.isConnected && this.skeletonOverlayContainer.parentElement === newTarget)) {
            this._mountSpinnerInTarget(newTarget);
            logger.log(`Spinner overlay reattached to new DOM target`);
        }

        // renderTemplate 은 React 커밋 전에 돌아온다 — 대상이 새 화면에서 다시 만들어지면 여기서 붙인 스피너가 앞 화면 DOM 과
        // 함께 사라진다(데이터를 받는 동안 덮개 0). 커밋 뒤 대상을 다시 찾아, 떨어져 있으면 다시 붙인다 (@since engine-v1.81.2)
        if (attempt < TemplateApp.SPINNER_REATTACH_CHECKS) {
            const next = (): void => this.reattachSpinnerOverlay(attempt + 1);
            if (typeof requestAnimationFrame === 'function') {
                requestAnimationFrame(next);
            } else {
                setTimeout(next, 16);
            }
        }
    }

    /**
     * 스피너를 붙일 대상을 찾습니다(target → fallback_target → #app).
     *
     * @return 대상 요소 또는 null
     * @since engine-v1.81.2
     */
    private findSpinnerTarget(): HTMLElement | null {
        if (!this._spinnerState) return null;
        const { target, fallbackTarget } = this._spinnerState;

        return document.getElementById(target)
            ?? (fallbackTarget ? document.getElementById(fallbackTarget) : null)
            ?? document.getElementById('app');
    }

    /**
     * 스켈레톤 오버레이 제거
     *
     * @since engine-v1.24.0
     */
    private hideSkeletonOverlay(): void {
        if (this.skeletonOverlayRoot) {
            try {
                this.skeletonOverlayRoot.unmount();
            } catch {
                // renderTemplate()이 DOM을 교체하면서 이미 제거된 경우 무시
            }
            this.skeletonOverlayRoot = null;
        }
        if (this.skeletonOverlayContainer) {
            try {
                if (this.skeletonOverlayContainer.parentNode) {
                    this.skeletonOverlayContainer.remove();
                }
            } catch {
                // 이미 제거된 경우 무시
            }
            this.skeletonOverlayContainer = null;
        }
        // 스켈레톤 전용 런타임 규칙 제거 (hideTransitionOverlay에서 못 잡은 경우)
        removeRuntimeStyleRules('g7-skeleton-overlay-style');
        // spinner 재생성 상태 초기화
        this._spinnerState = null;
    }

    /**
     * 라우트 에러 화면 표시
     */
    private showRouteError(error: Error): void {
        // 레이아웃 fetch 401 가드: 토큰 만료 등으로 권한이 사라진 상태에서
        // 레이아웃을 받지 못하면 코어가 로그인 페이지로 자동 리다이렉트한다.
        // ( — 사용자 인식 문제 해결: 시스템 장애 화면 대신 안내 토스트)
        //
        // hadToken 판정 (reason='session_expired' 부여 여부):
        //   - 현재 apiClient 가 토큰을 보유했거나
        //   - LayoutLoader 가 첫 401 시점에 토큰을 보유했었다는 마킹(details.hadToken)이 있으면
        //     세션이 거부된 케이스로 간주 → reason 부여 (토스트 노출)
        //   - 둘 다 false 면 익명 사용자의 인증 필요 페이지 진입 → reason 미부여
        //
        // LayoutLoader 는 401 응답 시 토큰을 자동 제거하고 재시도하므로 가드 진입
        // 시점에 apiClient.getToken() 만 보면 항상 null 이다. 따라서 LayoutLoader 가
        // details.hadToken=true 로 마킹하는 정보를 함께 사용해야 한다.
        if (error instanceof LayoutLoaderError && error.details?.status === 401) {
            const templateId = this.config.templateId || '';
            // 인증 타입 판정은 **라우트 기준 경로**로 한다 — 하위 폴더 배치에서
            // `location.pathname` 은 `/g7/admin/…` 이라 `/admin` 접두 검사가 거짓이
            // 되고, 관리자 화면의 세션 만료가 사용자 로그인으로 흘러간다.
            // 복귀 주소는 브라우저가 그대로 열 값이므로 벗기지 않은 원본을 쓴다.
            const pathname = stripBasePrefix(window.location.pathname);
            const authType: AuthType =
                templateId.includes('admin') || pathname.startsWith('/admin') ? 'admin' : 'user';
            // base-path:allow 복귀 주소는 브라우저가 그대로 열 값이라 접두사를 품은 원본을 쓴다
            const returnUrl = window.location.pathname + window.location.search;
            const hadToken =
                !!getApiClient().getToken() || error.details?.hadToken === true;
            const loginUrl = AuthManager.getInstance().getLoginRedirectUrl(
                authType,
                returnUrl,
                hadToken ? 'session_expired' : undefined
            );
            // base-path:allow getLoginRedirectUrl() 가 접두사를 붙인 값이다.
            window.location.href = loginUrl;
            return;
        }

        // Error를 TemplateEngineError로 변환
        // 레이아웃 403·404 는 개발자용 원문(「Failed to fetch layout: 403 Forbidden」) 대신 사람이 읽는 문구를
        // 화면 언어로 싣는다 — 서버가 준 사유(필요 권한 등)는 아래 상세 줄에 그대로 남는다(engine-v1.78.5).
        const layoutStatus = error instanceof LayoutLoaderError ? error.details?.status : undefined;
        const templateError =
            layoutStatus === 403 || layoutStatus === 404
                ? new TemplateEngineError(
                      'LAYOUT_LOAD_ERROR',
                      ErrorDisplay.text(layoutStatus === 403 ? 'core.errors.layout_forbidden' : 'core.errors.layout_not_found'),
                      {
                          showStack: false,
                          icon: layoutStatus === 403 ? 'fa-lock' : 'fa-circle-question',
                          recoverable: true,
                      }
                  )
                : toTemplateEngineError(error);

        // 브라우저 탭 제목 — 오류 화면 제목(+접미사). 경로 없음(404)은 handleRouteNotFound 가 이미 정했다 (@since engine-v1.86.0)
        if (!(error instanceof Error && error.message.startsWith('Page not found:'))) {
            documentTitle.showError(ErrorDisplay.text('core.errors.page_load_failed'));
        }

        // 오류 화면이 #app 을 덮기 전에 React 루트를 내려놓는다 — 그대로 두면 지워진 노드에 토스트 등이
        // 다시 그려지며 NotFoundError 가 수백 건 쌓인다 (engine-v1.79.0)
        releaseTemplateRoot();

        // ErrorDisplay를 사용하여 렌더링
        // 원본 에러도 전달하여 상세 메시지 추출 가능하도록 함
        ErrorDisplay.renderFromError(
            'app',
            templateError,
            ErrorDisplay.text('core.errors.page_load_failed'),
            this.config.debug,
            {
                templateId: this.config.templateId,
                locale: this.config.locale,
            },
            undefined, // translationEngine
            error // originalError
        );
    }

    /**
     * 시스템 기본 401 처리(`navigate {{auth.loginPath}}`)가 쓸 로그인 주소를 ActionDispatcher 에 알려 줍니다.
     *
     * 이 템플릿의 인증 종류(관리자/사용자) 로그인 화면으로, 현재 주소를 복귀 경로로 싣는다. 주입하지 않으면 경로가
     * 빈 값으로 풀려 이동이 실패하고 그 실패가 「네트워크 실패」 토스트로 보였다(engine-v1.78.2).
     *
     * @param actionDispatcher 대상 ActionDispatcher
     * @return void
     */
    private bindLoginPathResolver(actionDispatcher: { setLoginPathResolver?: (resolver: () => string) => void }): void {
        const authType: AuthType = this.config.templateType === 'admin' ? 'admin' : 'user';

        actionDispatcher.setLoginPathResolver?.(() =>
            AuthManager.getInstance().getLoginRedirectUrl(
                authType,
                // base-path:allow 복귀 주소는 브라우저가 그대로 열 값이라 접두사를 품은 원본을 쓴다
                window.location.pathname + window.location.search
            )
        );
    }

    /**
     * 서버에서 주입된 에러 상태 처리 (503 의존성 미충족 등)
     *
     * 미들웨어에서 의존성 미충족 등을 감지하면 window.G7Error에 에러 정보를 주입합니다.
     * 이 메서드는 해당 에러를 감지하고 ErrorPageHandler를 통해 에러 페이지를 렌더링합니다.
     *
     * handleRouteNotFound와 동일한 패턴을 사용하여 일관된 에러 처리를 보장합니다.
     *
     * @returns 에러가 처리되었으면 true, 에러가 없거나 처리 실패 시 false
     */
    private async handleServerError(): Promise<boolean> {
        // window.G7Error 확인
        const errorInfo = window.G7Error;
        if (!errorInfo) {
            return false;
        }

        logger.warn('Server error detected:', errorInfo);

        try {
            // ErrorPageHandler를 통해 에러 페이지 렌더링 시도
            if (this.errorPageHandler) {
                // 에러 데이터를 전역 상태에 주입 (레이아웃에서 접근 가능하도록)
                if (errorInfo.data) {
                    this.globalState.errorData = errorInfo.data;
                }

                // 최신 전역 상태 전달
                this.errorPageHandler.updateGlobalState(this.globalState);

                // 최신 로케일 전달
                this.errorPageHandler.updateLocale(this.config.locale);

                const rendered = await this.errorPageHandler.renderError(errorInfo.code, 'app');

                if (rendered) {
                    logger.log(`${errorInfo.code} error page rendered successfully`);
                    return true;
                }
            }

            // 폴백: 기존 ErrorDisplay 사용
            logger.log(`Falling back to ErrorDisplay for ${errorInfo.code}`);
            this.showInitError(new Error(`Service unavailable (${errorInfo.code})`));
            return true;
        } catch (error) {
            logger.error(`Failed to render ${errorInfo.code} page:`, error);
            // 최종 폴백: 기존 ErrorDisplay 사용
            this.showInitError(new Error(`Service unavailable (${errorInfo.code})`));
            return true;
        }
    }

    /**
     * 라우트를 찾을 수 없을 때 처리 (404 에러 페이지)
     *
     * ErrorPageHandler를 통해 에러 레이아웃을 로드하고 렌더링합니다.
     * 에러 레이아웃이 없으면 기존 ErrorDisplay 폴백을 사용합니다.
     *
     * @param path 찾을 수 없는 경로
     */
    private async handleRouteNotFound(path: string): Promise<void> {
        logger.warn('Route not found:', path);
        // 경로 없음 화면이 그려진다 — 확인 중 표시를 남기지 않는다 (engine-v1.95.0)
        this.hideAuthCheckIndicator();

        // 브라우저 탭 제목 — 템플릿의 404 화면 라우트 제목(+접미사), 없으면 사이트 이름 (@since engine-v1.86.0)
        documentTitle.showError(this.notFoundTitle());

        // 경로 없음 화면 — 복원할 화면이 없으니 이 이동의 복원 정보를 버리고 스크롤 기억을 다시 켠다 (@since engine-v1.85.0)
        // 인증 확인 불가 화면이 멈춘 채 둔 기억도 여기서 다시 켠다 (@since engine-v1.95.0)
        if (takeScrollRestoreTicket() !== null || this.scrollSavingHeldByErrorScreen) {
            this.scrollSavingHeldByErrorScreen = false;
            resumeScrollSaving();
        }

        // 밀린 화면 처리(대기열의 새 이동이 경로 없음으로 끝남)가 켜 둔 전환 상태·입력 잠금·덮개를 걷는다 — 이 경로는 화면 처리
        // (handleRouteChange)를 거치지 않아, 걷지 않으면 흐림이 남고 뒤이은 다시 받기도 끄지 못한다 (@since engine-v1.82.0)
        this.releaseRouteInert();
        if (this.routeChangeInFlight) {
            this.routeChangeInFlight = false;
            transitionManager.setPending(false);
            this.cancelEarlySpinnerTimer();
            this.earlySpinnerVisible = false;
            this.hideTransitionOverlay();
        }

        // 설정 화면에서 없는 주소로 온 경우 — 그 템플릿 설정 CSS 를 끈다. 라우터는 `routeChange` 와 `routeNotFound` 를
        // **배타적으로** 발행하므로(`Router.executeNavigation()` 의 `if (!matchResult) { emit('routeNotFound'); return; }`)
        // 이 길로 온 이동은 `handleRouteChange()` 의 적용 범위 전환을 한 번도 거치지 않는다. 걷지 않으면 가두기가
        // 적용되지 않은 제3자 템플릿의 설정 CSS 가 켜진 채 오류 화면을 덮는다 — 공개 #167 과 같은 기전이다.
        // (@since engine-v1.99.5)
        getModuleAssetLoader().applyTemplateSettingsCssScope(null);

        try {
            // ErrorPageHandler를 통해 404 에러 페이지 렌더링 시도
            if (this.errorPageHandler) {
                // 최신 전역 상태 전달 (사이드바 상태, 사용자 정보 등)
                this.errorPageHandler.updateGlobalState(this.globalState);

                // 최신 로케일 전달 (언어 변경 반영)
                this.errorPageHandler.updateLocale(this.config.locale);

                const rendered = await this.errorPageHandler.renderError(404, 'app');

                if (rendered) {
                    logger.log('404 error page rendered successfully');
                    return;
                }
            }

            // 폴백: 기존 ErrorDisplay 사용
            logger.log('Falling back to ErrorDisplay for 404');
            this.showRouteError(new Error(`Page not found: ${path}`));
        } catch (error) {
            logger.error('Failed to render 404 page:', error);
            // 최종 폴백: 기존 ErrorDisplay 사용
            this.showRouteError(new Error(`Page not found: ${path}`));
        }
    }

    /**
     * 인증 확인이 서버 일시 오류로 끝났을 때 처리 (중립 오류 화면)
     *
     * 라우트 캐시 재생성처럼 서버가 잠깐 5xx 를 내면 사용자 조회가 실패한다. 이를 인증 실패로 보고 로그인 화면으로
     * 보내면 유효한 토큰을 가진 사람이 다시 로그인해야 한다. 그래서 토큰은 그대로 두고 「잠시 뒤 다시 시도」 안내와
     * 새로고침 단추만 그린다 — 서버가 돌아오면 새로고침으로 같은 화면이 이어진다.
     *
     * 템플릿 오류 레이아웃(503)은 쓰지 않는다. 그 레이아웃은 base 를 상속해 머리글이 `current_user` 로 로그인 분기를
     * 하는데, 서버가 계속 실패하면 그 조회도 실패해 로그인돼 있는 사람에게 비로그인 머리글(로그인 단추)을 보인다. 로그인
     * 여부를 모르는 상태이므로 로그인 상태를 단정하는 요소가 없는 코어 기본 오류 표시가 맞다. 실패할 base 데이터 소스와
     * 오류 레이아웃 적재 요청을 서버에 더 보내지도 않는다. 템플릿 503 은 서버가 정한 의존 확장 미충족 화면으로 남는다.
     *
     * @param path 인증을 확인하던 경로
     * @since engine-v1.95.0
     */
    private async handleAuthUnavailable(path: string): Promise<void> {
        logger.warn('Auth check unavailable:', path);

        // 재시도하는 사이 사용자가 문서를 떠나고 있으면 떠나는 문서에 오류 화면을 그리지 않는다(networkResilience 원칙)
        if (isDocumentUnloading()) {
            return;
        }

        // 이 이동의 스크롤 복원 정보는 버린다 — 남기면 다음 화면 처리가 가져가 엉뚱한 화면을 복원한다. 경로 없음과 달리 스크롤 기억은
        // 다시 켜지 않는다: 이 화면은 「새로고침하면 같은 화면이 이어진다」가 설계라, 뒤로 가기·새로고침 표시가 멈춘 저장을 켜면 오류 화면의
        // 위치(맨 위)가 그 히스토리 항목의 기억을 덮어(스크롤 이벤트, 새로고침의 pagehide) 복구 뒤 새로고침이 원래 위치로 돌아오지 못한다.
        // 새 이동(push)으로 온 경우는 라우터가 이미 저장을 켰고 그 항목은 새 항목이라 덮을 기억이 없다. 멈춘 저장은 다음 이동 표시
        // (새 이동은 켜고, 뒤로 가기는 복원이 켠다)나 이동 표시 없는 다음 화면 처리(언어 전환 재진입)가 다시 켠다
        const droppedScrollTicket = takeScrollRestoreTicket();
        if (droppedScrollTicket !== null) {
            this.scrollSavingHeldByErrorScreen = droppedScrollTicket.type === 'pop' || droppedScrollTicket.type === 'reload';
        }

        // 경로 없음과 같다 — 이 경로도 화면 처리(handleRouteChange)를 거치지 않으므로 밀린 화면 처리가 켜 둔 전환 상태를 걷는다
        this.releaseRouteInert();
        if (this.routeChangeInFlight) {
            this.routeChangeInFlight = false;
            transitionManager.setPending(false);
            this.cancelEarlySpinnerTimer();
            this.earlySpinnerVisible = false;
            this.hideTransitionOverlay();
        }

        // 경로 없음과 같다 — 설정 화면에서 이 길로 온 이동도 적용 범위 전환을 거치지 않으므로 그 템플릿 설정 CSS 를 끈다.
        // (@since engine-v1.99.5)
        getModuleAssetLoader().applyTemplateSettingsCssScope(null);

        this.showRouteError(
            new TemplateEngineError('AUTH_CHECK_UNAVAILABLE', ErrorDisplay.text('core.errors.api_request_failed'), {
                showStack: false,
                icon: 'fa-triangle-exclamation',
                recoverable: true,
            })
        );
        // 오류 화면이 그려졌다 — 확인 중 표시는 여기서 걷는다(확인 불가 결론 뒤로 이 화면까지 유지했다)
        this.hideAuthCheckIndicator();
    }

    /**
     * 인증 확인이 늦거나 다시 묻는 동안, 그리고 확인 불가로 끝나 오류 화면을 그릴 때까지 확인 중 표시를 띄웁니다.
     *
     * 확인을 시작한 뒤 `AUTH_CHECK_INDICATOR_DELAY_MS` 안에 끝나지 않거나 재시도가 시작되면 화면 위쪽에 코어 기본 표시(role=status,
     * 화면 언어 문구)를 띄운다. 빨리 끝나는 보통의 확인에서는 띄우지 않는다. 결론이 인증·미인증이면 바로 걷고, 확인 불가면 걷지 않는다 —
     * 그 뒤 라우터가 결론을 재사용해 오류 화면을 그리기까지(부팅의 나머지 단계 포함) 백지가 되지 않게 `handleAuthUnavailable` 이 오류 화면을
     * 그린 뒤 걷는다. 확인 불가였지만 공개 화면이 그려지면 화면 처리가 걷는다(`hideAuthCheckIndicator`). #app 을 건드리지 않는 고정 위치
     * 요소라 보던 화면을 지우지 않고, 로그인 상태를 단정하지 않는다.
     *
     * 종전(engine-v1.95.0 첫 판)은 재시도에서만 띄우고 재시도가 끝나면 걷어, 첫 요청이 늦는 동안과 확인 불가 뒤 오류 화면 전까지가 백지였다
     * (브라우저 실측: 표시 3.1초에 뜸, 걷힌 뒤 오류 화면까지 ko 2.6초·en 2.2초·ja 1.5초).
     *
     * @param authManager 인증 관리자
     * @since engine-v1.95.0
     */
    private installAuthCheckIndicator(authManager: AuthManager): void {
        authManager.on('authCheckStart', () => {
            if (this.authCheckIndicatorTimer !== null || this.findAuthCheckIndicator()) {
                return;
            }
            this.authCheckIndicatorTimer = setTimeout(() => {
                this.authCheckIndicatorTimer = null;
                this.showAuthCheckIndicator();
            }, TemplateApp.AUTH_CHECK_INDICATOR_DELAY_MS);
        });
        authManager.on('authCheckRetry', () => {
            this.cancelAuthCheckIndicatorTimer();
            this.showAuthCheckIndicator();
        });
        authManager.on('authCheckEnd', ({ status }: { status?: string } = {}) => {
            this.cancelAuthCheckIndicatorTimer();
            if (status === 'unavailable') {
                // 오류 화면을 그릴 때까지 둔다 — 아직 띄우지 않았으면 지금 띄운다(라우터 재사용·오류 화면 준비 동안 백지 방지)
                this.showAuthCheckIndicator();
                return;
            }
            this.hideAuthCheckIndicator();
        });
    }

    /**
     * 확인 중 표시를 띄운다(이미 있으면 그대로).
     *
     * @since engine-v1.95.0
     */
    private showAuthCheckIndicator(): void {
        if (typeof document === 'undefined' || !document.body || this.findAuthCheckIndicator()) {
            return;
        }
        const indicator = document.createElement('div');
        indicator.setAttribute('data-g7-auth-check-indicator', '');
        indicator.setAttribute('role', 'status');
        indicator.setAttribute('aria-live', 'polite');
        // 중립 표식이 아니라 시스템 설정을 본다 — 인증 확인 중에는 템플릿 JS 가 아직 다크 클래스를 달기 전이라 선언을 따를 수 없다
        const isDark = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches;
        indicator.style.cssText = [
            'position:fixed', 'top:16px', 'left:50%', 'transform:translateX(-50%)', 'z-index:2147483646',
            'max-width:calc(100% - 32px)', 'padding:10px 16px', 'border-radius:8px',
            'font:14px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif', 'text-align:center',
            'box-shadow:0 4px 12px rgba(0,0,0,0.12)',
            isDark ? 'background:#1f2937;color:#f3f4f6;border:1px solid #374151' : 'background:#ffffff;color:#1f2937;border:1px solid #e5e7eb',
        ].join(';');
        indicator.textContent = ErrorDisplay.text('core.errors.auth_checking');
        document.body.appendChild(indicator);
    }

    /**
     * 확인 중 표시와 띄우기 예약을 걷는다 — 오류 화면을 그렸거나 화면 처리가 화면을 그렸을 때.
     *
     * @since engine-v1.95.0
     */
    private hideAuthCheckIndicator(): void {
        this.cancelAuthCheckIndicatorTimer();
        if (typeof document === 'undefined') {
            return;
        }
        document.querySelectorAll('[data-g7-auth-check-indicator]').forEach((el) => el.remove());
    }

    /**
     * 확인 중 표시 띄우기 예약을 취소한다.
     *
     * @since engine-v1.95.0
     */
    private cancelAuthCheckIndicatorTimer(): void {
        if (this.authCheckIndicatorTimer !== null) {
            clearTimeout(this.authCheckIndicatorTimer);
            this.authCheckIndicatorTimer = null;
        }
    }

    /**
     * 지금 떠 있는 확인 중 표시
     *
     * @returns 표시 요소, 없으면 null
     */
    private findAuthCheckIndicator(): Element | null {
        return typeof document === 'undefined' ? null : document.querySelector('[data-g7-auth-check-indicator]');
    }

    /**
     * Router 인스턴스 반환
     */
    getRouter(): Router | null {
        return this.router;
    }

    /**
     * 현재 설정 반환
     */
    getConfig(): TemplateAppConfig {
        return this.config;
    }

    /**
     * LayoutLoader 인스턴스 반환
     */
    getLayoutLoader(): LayoutLoader | null {
        return this.layoutLoader;
    }

    /**
     * 확장 상태(routes/translations/layouts/module assets) 원자적 재동기화
     *
     * 모듈/플러그인/템플릿의 install/activate/deactivate/uninstall 직후 호출되어
     * 전체 새로고침 없이 변경된 확장 상태를 즉시 반영합니다.
     *
     * 동작 순서:
     *   1. `/api/templates/{id}/config.json` 에서 최신 cache_version 획득
     *   2. 변경이 있으면 `this.extensionCacheVersion` 및 localStorage 갱신
     *   3. `router.loadRoutes(newVersion)` — 새 버전 쿼리로 routes 재fetch
     *   4. LayoutLoader.setCacheVersion + clear — 다음 레이아웃 로드부터 신 버전 사용
     *   5. TranslationEngine.setCacheVersion + loadTranslations(true) — 다국어 재로드
     *
     * 각 단계는 try/catch 로 격리되어 한 단계의 실패가 다른 단계를 막지 않습니다.
     *
     * @since engine-v1.19.0
     */
    async reloadExtensionState(): Promise<void> {
        logger.log('reloadExtensionState: start');

        // 1. 최신 cache_version 획득 (브라우저 캐시 우회용 `_` 쿼리 포함)
        let newVersion: number | undefined;
        try {
            const configResponse = await fetch(
                suffixed(`/api/templates/${this.config.templateId}/config`, 'json', null, `_=${Date.now()}`)
            );
            if (configResponse.ok) {
                const configResult = await configResponse.json();
                if (configResult?.success && configResult?.data?.cache_version !== undefined) {
                    newVersion = configResult.data.cache_version;
                }
            }
        } catch (error) {
            logger.warn('reloadExtensionState: failed to fetch config.json', error);
        }

        // 2. 버전 상태 갱신
        if (newVersion !== undefined && newVersion !== this.extensionCacheVersion) {
            logger.log(
                `reloadExtensionState: cache version ${this.extensionCacheVersion} -> ${newVersion}`
            );
            this.extensionCacheVersion = newVersion;
            this.saveCacheVersionToStorage(newVersion);
        }

        // 3. Router routes 재로드 (버전 쿼리 부착 필수)
        try {
            if (this.router) {
                await this.router.loadRoutes(this.extensionCacheVersion);
                logger.log('reloadExtensionState: routes reloaded');
            }
        } catch (error) {
            logger.error('reloadExtensionState: routes reload failed', error);
        }

        // 4. LayoutLoader 버전 갱신 + 캐시 클리어
        try {
            if (this.layoutLoader) {
                if (this.extensionCacheVersion > 0) {
                    this.layoutLoader.setCacheVersion(this.extensionCacheVersion);
                }
                this.layoutLoader.clear();
                logger.log('reloadExtensionState: layout cache cleared');
            }
        } catch (error) {
            logger.error('reloadExtensionState: layout cache clear failed', error);
        }

        // 5. 다국어 재로드 — 활성 translations 맵은 loadTranslations 가 원자적으로 교체할 때까지
        //    유지되므로 병렬 `toast($t:...)` 와 경합하지 않음. 명시적 clearCache() 호출 금지
        //    (engine-v1.38.1 참고: setCacheVersion 이 TTL 캐시만 비움).
        try {
            const { TranslationEngine } = await import('./template-engine/TranslationEngine');
            const translationEngine = TranslationEngine.getInstance();
            if (this.extensionCacheVersion > 0) {
                translationEngine.setCacheVersion(this.extensionCacheVersion);
            }
            const locale = this.config.locale || 'ko';
            const fallbackLocale = 'en';
            await translationEngine.loadTranslations(this.config.templateId, locale, '/api', true);
            if (locale !== fallbackLocale) {
                await translationEngine.loadTranslations(this.config.templateId, fallbackLocale, '/api', true);
            }
            logger.log('reloadExtensionState: translations reloaded');
        } catch (error) {
            logger.error('reloadExtensionState: translations reload failed', error);
        }

        // 6. 활성 로케일 목록 갱신 — 언어팩 설치/활성화 직후
        //    `_global.appConfig.supportedLocales` 가 즉시 반영되도록 한다.
        //    이 값은 template-engine.ts:createGlobalVariables() 의 `$locales` 의 SSoT 로,
        //    UserProfile 등 언어 셀렉터 컴포넌트가 새로고침 없이 재렌더링한다.
        try {
            const localesResponse = await fetch(withBasePrefix(`/api/locales/active?_=${Date.now()}`));
            if (localesResponse.ok) {
                const localesResult = await localesResponse.json();
                const locales = localesResult?.data?.locales;
                if (Array.isArray(locales) && locales.length > 0) {
                    const currentAppConfig = this.globalState.appConfig ?? {};
                    // `$locales` 는 `$` 루트라 단순 경로(`{{$locales.length}}`)가 영구 캐시에 남는다 — 새 목록으로 그리기 전에 비운다 (@since engine-v1.83.0)
                    getState().bindingEngine?.invalidateCacheByKeys(['$locales', '$templateLocales']);
                    this.setGlobalState({
                        appConfig: { ...currentAppConfig, supportedLocales: locales },
                    });
                    logger.log('reloadExtensionState: supportedLocales refreshed', locales);
                }
            }
        } catch (error) {
            logger.warn('reloadExtensionState: supportedLocales refresh failed', error);
        }

        logger.log('reloadExtensionState: done');
    }

    /**
     * ActionDispatcher 인스턴스 반환
     *
     * 템플릿 컴포넌트에서 액션을 실행할 때 사용합니다.
     */
    getActionDispatcher() {
        // 이미 import된 getState를 사용하여 ActionDispatcher 반환
        const state = getState();
        return state.actionDispatcher;
    }

    /**
     * 로케일 변경
     *
     * @param locale 새로운 로케일 (예: 'ko', 'en')
     * @param options persist: false 면 로그인 회원의 언어를 저장하지 않는다 — 호출자(관리자 헤더 언어 선택 등)가
     *   이미 저장한 경우 저장 요청이 두 번 나가지 않게 한다 (@since engine-v1.79.0)
     */
    async changeLocale(locale: string, options?: { persist?: boolean }): Promise<void> {
        const persist = options?.persist !== false;
        let releaseEngineReady: (() => void) | null = null;
        try {
            logger.log('Changing locale to:', locale);

            // 로케일이 동일하면 화면은 그대로 두되, 로그인 회원의 언어는 저장한다 (@since engine-v1.79.0).
            // 회원 언어가 세션 중 다른 기기에서 바뀌어 화면 언어와 갈렸어도(이 화면은 그 사실을 모른다) 같은 언어를
            // 다시 고르면 회원 언어가 이 언어로 맞춰진다(결정 2026-10-08). 비로그인은 saveLocaleToDatabase 가 건너뛴다.
            if (this.config.locale === locale) {
                logger.log('Locale is already', locale);
                if (persist) {
                    await this.saveLocaleToDatabase(locale);
                }
                return;
            }

            // 로케일 업데이트
            this.config.locale = locale;

            // 같은 화면을 다시 그릴 때 이어 쓸 상태 (@since engine-v1.79.0)
            // - `_local`: 저장하지 않은 입력(제목·본문 등) — 재진입의 init·initLocal 대신 이 값으로 그린다
            // - 수동으로 받은 데이터소스(auto_fetch=false — 탭을 열 때 받은 목록 등): 재진입이 다시 받지 않으므로
            //   아래에서 새 언어로 다시 받는다
            // - 인계 저장소: 컴포넌트 안에만 있는 저장 전 상태(업로더의 대기 파일 등)를 재마운트 너머로 넘긴다
            // 대기 중인 디바운스 쓰기(CKEditor 본문 등)를 먼저 실행해 스냅샷에 담는다 — 엔진을 내린 뒤 옛 디스패처의
            // 타이머가 늦게 실행되면 재진입의 `_local` 교체와 어긋난다
            getState().actionDispatcher?.flushPendingDebounceTimers?.();
            // 재진입 대조(`consumeLocaleSwitchState(route.path)`)의 상대는 라우터가 정규화하고 접두사를 벗긴 앱 기준
            // 경로다 — 주소만 바꾸는 이동이 끝 슬래시 주소를 써 둔 채 전환해도, 하위 폴더 배치여도 같은 화면으로
            // 인계되게 같은 기준으로 남긴다 (engine-v1.84.0)
            this.pendingLocaleSwitch = { path: stripBasePrefix(normalizePathname(window.location.pathname)), local: this.snapshotLocalForLocaleSwitch() };
            const loadedManualSourceIds = this.collectLoadedManualDataSourceIds();
            beginLocaleSwitchHandoff();
            this.localeSwitchConsumed = false;

            // localStorage에 저장
            this.saveLocaleToStorage(locale);

            // 문서 언어(<html lang>)도 맞춘다 — 페이지를 다시 받지 않으므로 서버 값이 그대로 남는다
            this.syncDocumentLang(locale);

            // 로그인한 사용자인 경우 DB에 저장 (실패해도 UI는 변경) — 호출자가 이미 저장했으면 건너뛴다 (engine-v1.79.0)
            if (persist) {
                await this.saveLocaleToDatabase(locale);
            }

            // 레이아웃 캐시 클리어 (새 로케일로 레이아웃 재로드 필요)
            if (this.layoutLoader) {
                this.layoutLoader.clear();
                logger.log('Layout cache cleared');
            }

            // ErrorPageHandler의 로케일도 업데이트
            if (this.errorPageHandler) {
                this.errorPageHandler.updateLocale(locale);
                logger.log('ErrorPageHandler locale updated');
            }

            // 진행 중인 화면 전환(로그인 직후 홈으로 이동 등)이 끝난 뒤에 엔진을 내린다 — 내려간 엔진에 그 전환의
            // 데이터 갱신·init_actions 가 닿아 「템플릿 엔진이 초기화되지 않았습니다」·Unknown action handler 가 났다 (engine-v1.79.0)
            await this.routeChangeSettled;
            // 엔진이 내려가 있는 동안 시작된 화면 전환은 새 엔진·핸들러가 준비될 때까지 기다린다
            this.localeSwitchEngineReady = new Promise<void>((resolve) => { releaseEngineReady = resolve; });

            // 포커스 자리를 맡긴다 — 다시 그리면 포커스가 body 로 빠지므로 같은 요소로 되돌린다 (engine-v1.95.0, captureFocusForLocaleSwitch)
            const focusTarget = this.captureFocusForLocaleSwitch();

            // 기존 템플릿 엔진 정리 — 언마운트되는 컴포넌트가 인계 저장소에 맡긴 뒤 맡기기를 닫는다
            destroyTemplate();
            closeLocaleSwitchHandoff();

            // 템플릿 엔진 재초기화 (캐시 버전 유지)
            await initTemplateEngine({
                templateId: this.config.templateId,
                templateType: this.config.templateType,
                locale: locale,
                debug: this.config.debug,
                cacheVersion: this.extensionCacheVersion,
            });

            logger.log('Template Engine re-initialized with new locale');

            // ActionDispatcher에 navigate 함수 및 setGlobalState 재주입
            // (initTemplateEngine에서 새로운 ActionDispatcher 인스턴스가 생성되므로 재주입 필요)
            const { getActionDispatcher } = await import('./template-engine');
            const actionDispatcher = getActionDispatcher();

            if (actionDispatcher) {
                actionDispatcher.setDefaultContext({
                    navigate: (path: string) => this.router?.navigate(path),
                });
                this.bindLoginPathResolver(actionDispatcher);

                actionDispatcher.setGlobalStateUpdater((updates: any, opts?: { render?: boolean }) => this.setGlobalState(updates, opts));

                logger.log('Navigate function and setGlobalState re-injected to ActionDispatcher');
            }

            // 핸들러 재등록 — ActionDispatcher 가 새로 생성되었으므로 모두 다시 등록해야 한다.
            // 순서는 부트와 같게 모듈 → 플러그인 → 템플릿이다(부트: loadExtensionAssets → reinitializeTemplateHandlers).
            // 종전에는 모듈 → 템플릿 → 플러그인이라 같은 이름이면 전환 전에는 템플릿, 전환 뒤에는 플러그인이 이겼다 (engine-v1.94.0)
            this.reinitializeModuleHandlers();
            logger.log('Module handlers re-initialized');

            this.reinitializePluginHandlers();
            logger.log('Plugin handlers re-initialized');

            this.reinitializeTemplateHandlers();
            logger.log('Template handlers re-initialized');

            // 새 엔진·핸들러 준비 완료 — 기다리던 화면 전환을 놓아준다 (engine-v1.79.0)
            this.releaseLocaleSwitchEngineReady(releaseEngineReady);
            releaseEngineReady = null;

            // 현재 라우트 재렌더링 — 재진입이 끝나야 수동 데이터소스를 다시 받을 수 있다 (@since engine-v1.79.0 await)
            if (this.router) {
                await this.router.navigateToCurrentPath();
            }

            // 맡겨 둔 포커스 자리로 되돌린다 — 다시 그린 화면이 커밋될 때까지 몇 프레임 기다린다 (engine-v1.95.0)
            this.restoreFocusAfterLocaleSwitch(focusTarget);

            // 수동으로 받아 둔 데이터소스를 새 언어로 다시 받는다 — 사용자 입력(`_local`)은 덮지 않는다
            // 재진입이 레이아웃 로드 실패 등으로 전환 상태를 소비하지 못했으면 옛 정의로 다시 받지 않는다
            if (this.localeSwitchConsumed) {
                await this.refetchManualDataSourcesAfterLocaleSwitch(loadedManualSourceIds);
            }

            logger.log('Locale changed successfully to', locale);
        } catch (error) {
            logger.error('Failed to change locale:', error);
            throw error;
        } finally {
            // 재진입이 소비하지 못한 상태(경로가 바뀐 경우 등)는 버린다
            this.pendingLocaleSwitch = null;
            closeLocaleSwitchHandoff();
            // 실패로 끝나도 기다리던 화면 전환을 묶어 두지 않는다 (engine-v1.79.0)
            this.releaseLocaleSwitchEngineReady(releaseEngineReady);
        }
    }

    /**
     * 언어 전환 직전 포커스 요소의 안정된 식별자를 잡습니다 (engine-v1.95.0).
     *
     * 언어 전환은 엔진을 내리고 같은 화면을 새로 마운트하므로 포커스가 body 로 빠진다. 레이아웃의 `<set-locale>` 단추(모바일 서랍
     * 언어 칩 등)와 서드파티 레이아웃은 부품 훅(`G7Core.locale.handoff`)이 닿지 않으므로 엔진이 맡는다. 식별자는 렌더러가 DOM 에 싣는
     * 노드 id 다 — 요소에 id 가 없으면 id 가 있는 가장 가까운 조상과 그 안 포커스 가능한 요소의 순번을 쓴다. 화면 밖(#app 밖) 포커스와
     * body 는 맡기지 않는다.
     *
     * @returns 맡길 자리, 없으면 null
     */
    private captureFocusForLocaleSwitch(): { id: string | null; index: number; element: HTMLElement } | null {
        if (typeof document === 'undefined') return null;
        const active = document.activeElement as HTMLElement | null;
        const app = document.getElementById('app');
        if (!active || active === document.body || !app || !app.contains(active) || active === app) return null;
        if (active.id) return { id: active.id, index: -1, element: active };
        const anchor = active.parentElement?.closest('[id]') as HTMLElement | null;
        if (!anchor || anchor === app || !app.contains(anchor)) return { id: null, index: -1, element: active };
        const focusables = Array.from(anchor.querySelectorAll<HTMLElement>(TemplateApp.FOCUSABLE_SELECTOR));

        return { id: anchor.id, index: focusables.indexOf(active), element: active };
    }

    /**
     * 언어 전환으로 다시 그린 뒤 맡겨 둔 자리로 포커스를 되돌립니다 (engine-v1.95.0).
     *
     * 다시 그린 화면은 비동기로 커밋되므로 요소가 나타날 때까지 `LOCALE_FOCUS_RESTORE_ATTEMPTS` 프레임까지 다시 본다. 끝내 없으면 본문
     * 시작점(`main`·`[role=main]`·`#main_content`, 없으면 #app)으로 보낸다. 매 시도마다 포커스가 body 일 때만 움직인다 — 그 사이 사용자가
     * 다른 곳으로 옮겼거나 부품 훅(언어 메뉴의 `useLocaleSwitchFocusReturn`)이 이미 되돌렸으면 건드리지 않아 두 번 옮기지 않는다.
     *
     * @param target 맡긴 자리
     * @param attempt 지금까지 본 횟수
     */
    private restoreFocusAfterLocaleSwitch(target: { id: string | null; index: number; element: HTMLElement } | null, attempt = 0): void {
        if (!target || typeof document === 'undefined') return;
        const active = document.activeElement;
        // 맡긴 요소가 그대로 문서에 남아 포커스를 가졌으면(다시 그리며 노드를 유지) 할 일이 없다. 문서에서 빠진 요소(내려간 옛 노드)에
        // 남은 포커스는 아무 데도 없는 것과 같다. 그 밖의 요소에 포커스가 있으면 사용자·부품 훅이 옮긴 것이라 건드리지 않는다
        if (active === target.element) {
            if (active.isConnected) return;
        } else if (active && active !== document.body && active.isConnected) {
            return;
        }

        const anchor = target.id ? document.getElementById(target.id) : null;
        let el: HTMLElement | null = null;
        if (anchor) {
            el = target.index >= 0
                ? (anchor.querySelectorAll<HTMLElement>(TemplateApp.FOCUSABLE_SELECTOR)[target.index] ?? null)
                : (anchor.matches(TemplateApp.FOCUSABLE_SELECTOR) ? anchor : anchor.querySelector<HTMLElement>(TemplateApp.FOCUSABLE_SELECTOR));
        }
        if (el) {
            el.focus({ preventScroll: true });
            return;
        }
        if (attempt < TemplateApp.LOCALE_FOCUS_RESTORE_ATTEMPTS) {
            setTimeout(() => this.restoreFocusAfterLocaleSwitch(target, attempt + 1), 16);
            return;
        }
        const start = document.querySelector<HTMLElement>('main, [role="main"], #main_content') ?? document.getElementById('app');
        if (start) {
            if (!start.hasAttribute('tabindex')) start.setAttribute('tabindex', '-1');
            start.focus({ preventScroll: true });
        }
    }

    /**
     * 브라우저 탭 제목 컨트롤러를 켭니다.
     *
     * 사용자 템플릿은 검색엔진 제목과 같은 규칙, 관리자 템플릿은 레이아웃 화면 제목 → 라우트 제목에 관리자 접미사
     * (`{화면 제목} - {사이트 이름} 관리자`, 셸이 언어별로 넘긴다 — engine-v1.88.0). 서버가 넘긴 제목 계산 값
     * (`G7Config.seoTitle`)이 없으면 켜지 않는다 — 종전처럼 셸 제목이 남는다(옛 서버).
     *
     * @returns void
     * @since engine-v1.86.0
     */
    private configureDocumentTitle(): void {
        if (typeof window === 'undefined') {
            return;
        }
        const isAdmin = this.config.templateType === 'admin';
        const payload = (window as any).G7Config?.seoTitle as SeoTitlePayload | null | undefined;
        documentTitle.configure({
            payload,
            mode: isAdmin ? 'admin' : 'user',
            getLocale: () => this.config.locale ?? null,
            translate: (text, context, source) => {
                const state = getState();
                if (!state.translationEngine || !state.translationContext) {
                    return null;
                }
                return state.translationEngine.resolveTranslations(text, state.translationContext, context, paramSourceOptions(text, source));
            },
            // 사용자 템플릿: 레이아웃 편집기(캔버스) 경로에서는 관리자 편집기 탭 제목을 바꾸지 않는다.
            // 관리자 템플릿: 편집기 경로로 부팅하면 위 편집기 모드에서 이미 돌아가 이 컨트롤러가 켜지지 않는다.
            isSuppressed: isAdmin ? undefined : () => checkLayoutEditorMode(window.location.pathname) !== null,
        });
    }

    /**
     * 경로 없음(404) 화면의 탭 제목 — 템플릿이 `/404` 라우트에 둔 제목.
     *
     * 코어에는 404 제목 번역 키가 없다(내장 문구는 문장형 안내다). 템플릿의 404 화면 라우트 제목을 쓰고, 없으면 빈 값
     * (제목 규칙이 사이트 이름으로 채운다).
     *
     * @returns 제목 원값 (`$t:` 키 허용)
     * @since engine-v1.86.0
     */
    private notFoundTitle(): string {
        const title = this.router?.match('/404')?.route?.meta?.title;

        return typeof title === 'string' ? title : '';
    }

    /**
     * 문서 언어(`<html lang>`)를 앱 로케일에 맞춥니다.
     *
     * 서버 템플릿과 같은 변환(밑줄 → 하이픈)을 쓴다. 화면 읽기 프로그램·번역 제안·하이픈 처리가
     * 이 값을 기준으로 언어를 판단한다.
     *
     * @param locale 앱 로케일 (예: 'ko', 'en', 'zh_CN')
     */
    private syncDocumentLang(locale: string): void {
        if (typeof document === 'undefined' || !document.documentElement || !locale) {
            return;
        }
        document.documentElement.lang = locale.replace(/_/g, '-');
    }

    /**
     * 언어 전환 중 엔진 준비 대기를 풀어 기다리던 화면 전환을 진행시킵니다.
     *
     * @param release 대기를 푸는 함수 (이미 풀었으면 null)
     * @since engine-v1.79.0
     */
    private releaseLocaleSwitchEngineReady(release: (() => void) | null): void {
        if (release) {
            release();
            this.localeSwitchEngineReady = null;
        }
    }

    /**
     * 언어 전환 직전 `_local` 의 사본을 만듭니다.
     *
     * 같은 이벤트 루프의 최신 값(자동 바인딩 대기분)까지 담는 `G7Core.state.getLocal()` 을 우선 쓴다.
     * 깊은 사본을 만들 수 없는 값(함수 등)이 있으면 최상위만 복사한다.
     *
     * @returns `_local` 사본
     * @since engine-v1.79.0
     */
    private snapshotLocalForLocaleSwitch(): Record<string, any> {
        const current = (window as any).G7Core?.state?.getLocal?.() ?? this.globalState._local ?? {};
        try {
            return structuredClone(current);
        } catch {
            return { ...current };
        }
    }

    /**
     * 수동으로 받아 둔 데이터소스(auto_fetch=false) 중 이미 데이터가 있는 것의 ID 를 모읍니다.
     *
     * auto_fetch 소스는 같은 경로 재진입이 다시 받으므로 제외한다.
     *
     * @returns 데이터소스 ID 목록
     * @since engine-v1.79.0
     */
    private collectLoadedManualDataSourceIds(): string[] {
        // 지금 화면이 그 데이터 소스 정의를 채운 경로가 아니면(없는 주소의 오류 화면 등) 모으지 않는다.
        // `currentRoutePath` 는 앱 기준 경로(`route.path`)라 브라우저 주소의 접두사를 벗겨 대조한다.
        if (this.currentRoutePath !== stripBasePrefix(window.location.pathname)) {
            return [];
        }
        return (this.currentDataSources || [])
            .filter((ds: any) => ds && ds.auto_fetch === false
                && (ds.type === undefined || ds.type === 'api')
                && this.currentFetchedData[ds.id] !== undefined)
            .map((ds: any) => ds.id);
    }

    /**
     * 언어 전환 뒤 수동 데이터소스를 다시 받습니다 (initLocal 미적용).
     *
     * @param sourceIds 전환 직전에 데이터가 있던 수동 데이터소스 ID
     * @since engine-v1.79.0
     */
    private async refetchManualDataSourcesAfterLocaleSwitch(sourceIds: string[]): Promise<void> {
        const targets = sourceIds.filter(id => (this.currentDataSources || []).some((ds: any) => ds.id === id));
        if (targets.length === 0) {
            return;
        }
        logger.log('Locale switch: refetching manual data sources', targets);
        await Promise.allSettled(targets.map(id => this.refetchDataSource(id, { skipInitLocal: true })));
    }

    /**
     * 언어 전환 재진입이면 전환 직전 상태를 꺼냅니다 (한 번만).
     *
     * 언어 전환이 아닌 화면 이동이면 남은 인계 값을 버린다.
     *
     * @param path 재진입하는 경로
     * @returns 전환 직전 상태 (언어 전환 재진입이 아니면 null)
     * @since engine-v1.79.0
     */
    private consumeLocaleSwitchState(path: string): { path: string; local: Record<string, any> } | null {
        const pending = this.pendingLocaleSwitch;
        this.pendingLocaleSwitch = null;
        if (pending && pending.path === path) {
            return pending;
        }
        clearLocaleSwitchHandoff();

        return null;
    }

    /**
     * localStorage에서 저장된 로케일 로드
     */
    private loadLocaleFromStorage(): string | null {
        try {
            return localStorage.getItem(TemplateApp.LOCALE_STORAGE_KEY);
        } catch (error) {
            logger.warn('Failed to load locale from storage:', error);
            return null;
        }
    }

    /**
     * localStorage에 로케일 저장
     *
     * @param locale 저장할 로케일
     */
    private saveLocaleToStorage(locale: string): void {
        try {
            localStorage.setItem(TemplateApp.LOCALE_STORAGE_KEY, locale);
        } catch (error) {
            logger.warn('Failed to save locale to storage:', error);
        }
    }

    /**
     * 로그인 상태면 화면 언어를 회원이 설정한 언어(users.language)에 맞춥니다.
     *
     * 부팅 때 화면 언어는 이 브라우저에 남은 `g7_locale` 이 정하는데, 서버는 로그인 회원의 요청 언어로
     * users.language 를 쓴다. 둘이 갈리면(다른 기기에서 언어를 바꾼 경우 등) 화면 문구는 브라우저 언어,
     * 필수 언어 검증 문구와 확장 목록 이름은 회원 언어로 섞였다(결정 2026-10-08: 회원이 설정한 언어 기준).
     * 첫 렌더 전(디스패처 문맥·핸들러 등록 전)에 엔진을 회원 언어로 다시 초기화해 다시 그리지 않는다.
     * 비로그인, 회원 언어 없음이면 종전대로 둔다. 회원 언어가 꺼진 언어면 사이트 기본 언어로 맞춘다 —
     * 회원 정보(users.language)는 다시 쓰지 않는다(언어팩을 잠깐 껐다 켜도 회원 선택이 남도록, engine-v1.81.0).
     *
     * @param authManager 인증 관리자 (프리로드가 끝난 상태)
     * @param cacheVersion 다국어 파일 캐시 버전
     * @since engine-v1.79.0
     */
    private async alignLocaleWithMemberLanguage(authManager: AuthManager, cacheVersion: number): Promise<void> {
        const authState = authManager.getState();
        const memberLocale = authState.isAuthenticated ? authState.user?.language : undefined;
        if (typeof memberLocale !== 'string' || memberLocale === '') {
            return;
        }

        const target = resolveUsableLocale(memberLocale, this.globalState?.appConfig, this.serverLocale ?? null);
        if (target === this.config.locale) {
            return;
        }
        if (target !== memberLocale) {
            logger.log('Member language is not an active locale, switching to site default:', memberLocale, '→', target);
        }

        logger.log('Aligning locale with member language:', this.config.locale, '→', target);
        this.config.locale = target;
        this.saveLocaleToStorage(target);
        // 문서 언어도 회원 언어로 — 생성자가 맞춘 값은 브라우저 저장 언어 기준이라 그대로 두면 화면은 회원 언어,
        // <html lang> 은 저장 언어로 갈린다(셸 요청에는 토큰이 없어 서버도 회원 언어를 모른다, 7.1.1)
        this.syncDocumentLang(target);

        destroyTemplate();
        await initTemplateEngine({
            templateId: this.config.templateId,
            templateType: this.config.templateType,
            locale: target,
            debug: this.config.debug,
            cacheVersion,
        });
    }

    /**
     * 로그인한 사용자의 언어 설정을 DB에 저장합니다.
     *
     * config.localeApi가 설정되어 있으면 해당 설정 사용,
     * 없으면 템플릿 타입에 따라 기본값 사용:
     * - admin: /api/admin/users/me/language (PATCH)
     * - user: /api/user/profile/update-language (POST)
     *
     * @param locale 저장할 로케일
     */
    private async saveLocaleToDatabase(locale: string): Promise<void> {
        // Bearer 토큰이 없으면 비로그인 상태 → DB 저장 스킵
        const bearerToken = localStorage.getItem('auth_token');
        if (!bearerToken) {
            logger.log('No auth token, skipping DB locale save');
            return;
        }

        // API 엔드포인트 결정: config.localeApi 우선, 없으면 템플릿 타입에 따라 기본값
        let endpoint: string;
        let method: string;

        if (this.config.localeApi) {
            endpoint = this.config.localeApi.endpoint;
            method = this.config.localeApi.method;
        } else {
            const isAdmin = this.config.templateType === 'admin';
            endpoint = isAdmin
                ? '/api/admin/users/me/language'
                : '/api/user/profile/update-language';
            method = isAdmin ? 'PATCH' : 'POST';
        }

        try {
            // XSRF 토큰 가져오기
            const xsrfToken = this.getXsrfToken();

            // 하위 폴더 배치에서 사이트 밖으로 나가지 않도록 접두사를 거친다.
            // (헬퍼는 멱등이라 이미 접두사가 붙은 값도 안전하다.)
            const response = await fetch(withBasePrefix(endpoint), {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(xsrfToken && { 'X-XSRF-TOKEN': xsrfToken }),
                    Authorization: `Bearer ${bearerToken}`,
                },
                credentials: 'include',
                body: JSON.stringify({ language: locale }),
            });

            if (!response.ok) {
                logger.warn('Failed to save locale to DB (UI will still change):', response.statusText);
            } else {
                logger.log('Locale saved to DB:', locale);
            }
        } catch (error) {
            logger.warn('Failed to call locale API (UI will still change):', error);
        }
    }

    /**
     * 쿠키에서 XSRF 토큰 읽기
     */
    private getXsrfToken(): string | null {
        if (typeof document === 'undefined') {
            return null;
        }
        const value = `; ${document.cookie}`;
        const parts = value.split(`; XSRF-TOKEN=`);
        if (parts.length === 2) {
            return decodeURIComponent(parts.pop()?.split(';').shift() || '');
        }
        return null;
    }

    /**
     * localStorage에서 저장된 캐시 버전 로드
     *
     * @returns 저장된 캐시 버전 또는 null
     */
    private loadCacheVersionFromStorage(): number | null {
        try {
            const value = localStorage.getItem(TemplateApp.CACHE_VERSION_STORAGE_KEY);
            return value ? parseInt(value, 10) : null;
        } catch (error) {
            logger.warn('Failed to load cache version from storage:', error);
            return null;
        }
    }

    /**
     * localStorage에 캐시 버전 저장
     *
     * @param version 저장할 캐시 버전
     */
    private saveCacheVersionToStorage(version: number): void {
        try {
            localStorage.setItem(TemplateApp.CACHE_VERSION_STORAGE_KEY, String(version));
        } catch (error) {
            logger.warn('Failed to save cache version to storage:', error);
        }
    }

    /**
     * 모듈 핸들러 재초기화
     *
     * ActionDispatcher가 새로 생성된 후 모듈들이 핸들러를 다시 등록할 수 있도록
     * window 전역 객체에서 모듈의 initModule 함수를 찾아 호출합니다.
     *
     * 모듈은 window.__[ModuleName] = { initModule: Function } 형태로 노출되어야 합니다.
     */
    private reinitializeModuleHandlers(): void {
        if (typeof window === 'undefined') {
            return;
        }

        // window 객체에서 __로 시작하는 모듈 객체를 찾아 initModule 호출
        const modulePrefix = '__';
        const windowObj = window as any;

        Object.keys(windowObj).forEach((key) => {
            if (key.startsWith(modulePrefix) && typeof windowObj[key]?.initModule === 'function') {
                try {
                    windowObj[key].initModule();
                    logger.log(`Module handler re-initialized: ${key}`);
                } catch (error) {
                    logger.warn(`Failed to re-initialize module handlers for ${key}:`, error);
                }
            }
        });
    }

    /**
     * 템플릿 핸들러를 재등록합니다.
     *
     * 템플릿 JS(components.iife.js)에서 window.G7TemplateHandlers로 핸들러 맵을 노출하고,
     * 이 메서드에서 ActionDispatcher에 재등록합니다.
     *
     * 로케일 변경 시 ActionDispatcher가 새로 생성되므로 템플릿 핸들러도 재등록해야 합니다.
     */
    private reinitializeTemplateHandlers(): void {
        if (typeof window === 'undefined') {
            return;
        }

        const templateHandlers = (window as any).G7TemplateHandlers;
        if (!templateHandlers) {
            logger.warn('Template handlers not found on window.G7TemplateHandlers');
            return;
        }

        const actionDispatcher = this.getActionDispatcher();
        if (!actionDispatcher) {
            logger.warn('ActionDispatcher not available for template handler registration');
            return;
        }

        // 등록자를 활성 템플릿 식별자로 표시한다 — 다른 주인의 이름을 덮으면 엔진이 경고로 드러낸다 (engine-v1.94.0)
        const source = this.config.templateId
            || document.getElementById('app')?.getAttribute('data-template-id')
            || 'unknown';
        Object.entries(templateHandlers).forEach(([name, handler]) => {
            actionDispatcher.registerHandler(name, handler as any, { category: 'custom', source });
        });

        logger.log(`${Object.keys(templateHandlers).length} template handler(s) re-registered:`, Object.keys(templateHandlers));
    }

    /**
     * 플러그인 핸들러 재초기화
     *
     * ActionDispatcher가 새로 생성된 후 플러그인들이 핸들러를 다시 등록할 수 있도록
     * window 전역 객체에서 플러그인의 initPlugin 함수를 찾아 호출합니다.
     *
     * 플러그인은 window.__[PluginName] = { initPlugin: Function } 형태로 노출되어야 합니다.
     */
    private reinitializePluginHandlers(): void {
        if (typeof window === 'undefined') {
            return;
        }

        // window 객체에서 __로 시작하는 플러그인 객체를 찾아 initPlugin 호출
        const pluginPrefix = '__';
        const windowObj = window as any;

        Object.keys(windowObj).forEach((key) => {
            if (key.startsWith(pluginPrefix) && typeof windowObj[key]?.initPlugin === 'function') {
                try {
                    windowObj[key].initPlugin();
                    logger.log(`Plugin handler re-initialized: ${key}`);
                } catch (error) {
                    logger.warn(`Failed to re-initialize plugin handlers for ${key}:`, error);
                }
            }
        });
    }

    /**
     * 현재 로케일 반환
     */
    getLocale(): string {
        return this.config.locale;
    }

    /**
     * ErrorPageHandler 반환
     *
     * ActionDispatcher에서 showErrorPage 핸들러 실행 시 사용합니다.
     *
     * @returns ErrorPageHandler 인스턴스 또는 null
     */
    getErrorPageHandler(): ErrorPageHandler | null {
        return this.errorPageHandler;
    }

    /**
     * 오류 화면 핸들러를 만든다.
     *
     * 상태를 생성 때 넘기지 않고 그릴 때마다 읽는 함수를 넘긴다 (@since engine-v1.83.0) — 전역 상태는 바꿀 때마다 새 객체라
     * 생성 때 넘긴 참조는 곧 옛 값이 됐고(오류 화면의 `{{_global.*}}`), route·query·전역 헤더도 오류 화면에 닿지 않았다.
     * 같은 화면에서 오류 화면을 연속으로 그릴 때 앞 오류 코드가 남지 않게 그리기 직전에 바인딩 캐시를 비운다.
     *
     * @returns 오류 화면 핸들러
     */
    private createErrorPageHandler(): ErrorPageHandler {
        const errorDataSourceManager = new DataSourceManager({
            onUnauthorized: () => {
                logger.warn('Unauthorized request in error page');
            },
        });

        return new ErrorPageHandler({
            templateId: this.config.templateId,
            layoutLoader: this.layoutLoader!,
            locale: this.config.locale,
            debug: this.config.debug,
            renderFunction: renderTemplate,
            dataSourceManager: errorDataSourceManager,
            globalState: this.globalState,
            getGlobalState: () => this.globalState,
            getRouteContext: () => ({
                route: { ...(this.currentRouteParams || {}), ...(this.currentRoutePath ? { path: this.currentRoutePath } : {}) },
                query: parseQueryParams(this.currentQueryParams ?? new URLSearchParams()),
            }),
            getGlobalHeaders: () => this.currentGlobalHeaders,
            clearBindingCache: () => {
                const bindingEngine = getState().bindingEngine;
                // 화면 전환과 같이 새 세대를 연다 — 오류 화면으로 가는 동안 늦게 처리된 앞 화면의 렌더(앞 세대 문맥)가 비운 캐시를
                // 다시 채우지 않게 한다. 오류 화면 문맥은 표지가 없어 종전처럼 캐시를 쓴다 (engine-v1.95.0, BINDING_CACHE_EPOCH)
                bindingEngine?.startCacheEpoch();
                bindingEngine?.startRenderCycle();
            },
            // 템플릿에 그 코드의 오류 레이아웃도 default 도 없으면 엔진 내장 오류 화면 (engine-v1.95.0) — 종전에는 아무것도
            // 그리지 않아 화면이 오류 전 모습으로 남았다. 레이아웃 적재 실패 화면과 같이 React 루트를 내려놓고 #app 을 덮는다
            renderBuiltinFallback: (errorCode: number) => {
                releaseTemplateRoot();
                ErrorDisplay.render('app', {
                    title: `${ErrorDisplay.text('core.errors.page_load_failed')} (${errorCode})`,
                    message: ErrorDisplay.text('core.errors.api_request_failed'),
                    icon: 'fas fa-triangle-exclamation',
                    showStack: false,
                    showReloadButton: true,
                    debug: this.config.debug,
                });
            },
        });
    }

    /**
     * 전역 상태 반환
     */
    getGlobalState(): GlobalState {
        return { ...this.globalState };
    }

    /**
     * 전역 상태 업데이트
     *
     * @param updates 업데이트할 상태 객체 또는 함수형 업데이트 (prev => newState)
     * @param options.render false이면 상태 업데이트만 수행하고 React 렌더링을 건너뜀 (engine-v1.42.0+)
     */
    setGlobalState(updates: Partial<GlobalState> | ((prev: GlobalState) => GlobalState), options?: { render?: boolean }): void {
        // DevTools: 이전 상태 저장
        const prevState = { ...this.globalState };
        // 함수형 업데이트 지원 (Form dataKey="_global.xxx" 자동 바인딩에서 사용)
        if (typeof updates === 'function') {
            this.globalState = updates(this.globalState);
        } else {
            this.globalState = {
                ...this.globalState,
                ...updates,
            };
        }

        logger.log('Global state updated:', this.globalState);

        // DevTools: 상태 스냅샷 캡처 (G7Core.devTools 통합 인터페이스 사용)
        const G7Core = (window as any).G7Core;
        G7Core?.devTools?.captureStateSnapshot?.({
            source: 'setGlobalState',
            prev: prevState,
            next: this.globalState,
        });

        // 리스너들에게 상태 변경 알림
        this.globalStateListeners.forEach(listener => {
            listener(this.globalState);
        });

        // engine-v1.42.0: render: false이면 상태 업데이트만 수행, React 렌더링 건너뛰기
        // 값은 this.globalState에 저장되므로 getLocal()/getState()로 최신 값 접근 가능
        // 플러그인(CKEditor 등)이 자체 DOM을 관리하는 경우, React 리렌더 없이 값만 저장
        if (options?.render === false) return;

        // 전역 상태만 업데이트 (라우트 재로딩 없이)
        // 렌더링 완료 여부 확인 후 updateTemplateData 호출
        // init_actions에서 setGlobalState가 호출될 때는 아직 renderTemplate 전이므로
        // updateTemplateData가 실패할 수 있음 (reactRoot가 없음)
        import('./template-engine').then(({ updateTemplateData, getState }) => {
            const engineState = getState();
            // 렌더링이 완료된 경우에만 updateTemplateData 호출
            if (engineState.reactRoot && engineState.currentLayoutJson) {
                // engine-v1.17.3: _local도 함께 업데이트하여 비동기 콜백에서 setState 호출 시 UI 갱신 보장
                // globalStateUpdater({ _local: ... }) 호출 시 this.globalState._local이 업데이트되지만,
                // DynamicRenderer는 dataContext._local을 직접 접근하므로 _local도 별도로 전달해야 함
                updateTemplateData({
                    _global: { ...this.globalState },
                    _local: this.globalState._local || {},
                });
            }
        });
    }

    /**
     * 전역 상태 변경 리스너 등록
     *
     * 해제 함수를 돌려줍니다. 화면 컴포넌트는 언마운트 때 이 함수를 불러야 리스너가 쌓이지 않습니다 —
     * 종전에는 `undefined` 를 돌려줘, 반환값을 해제 함수로 쓰던 호출부(상품 카드·관리자 사이드바·본인인증
     * 실행기)가 화면을 떠날 때마다 리스너를 남겼습니다(실측: 상품 목록 왕복 20회에 29 → 281).
     *
     * @param listener 상태 변경 시 호출될 콜백 함수
     * @returns 구독 해제 함수
     */
    onGlobalStateChange(listener: (state: GlobalState) => void): () => void {
        this.globalStateListeners.add(listener);

        return () => this.offGlobalStateChange(listener);
    }

    /**
     * 전역 상태 변경 리스너 제거
     *
     * @param listener 제거할 콜백 함수
     */
    offGlobalStateChange(listener: (state: GlobalState) => void): void {
        this.globalStateListeners.delete(listener);
    }

    /**
     * 특정 데이터 소스를 다시 fetch
     *
     * 모듈 설치/활성화 후 사이드바 메뉴 갱신 등에 사용합니다.
     * blur_until_loaded가 설정된 컴포넌트는 refetch 중 blur 효과가 적용됩니다.
     *
     * @param dataSourceId 데이터 소스 ID (예: 'modules', 'sidebar_menus')
     * @param options refetch 옵션 (sync: true면 startTransition 없이 즉시 렌더링)
     * @returns fetch된 데이터 또는 undefined
     */
    async refetchDataSource(dataSourceId: string, options?: { sync?: boolean; globalStateOverride?: Record<string, any>; localStateOverride?: Record<string, any>; isolatedStateOverride?: Record<string, any>; skipInitLocal?: boolean }): Promise<any> {
        // 시작 시점의 렌더 전 수집 상자 — 응답 때도 같은 상자가 열려 있을 때만 그 initLocal 을 첫 렌더 몫으로 모은다 (@since engine-v1.95.0).
        // 앞 화면에서 시작한 다시 받기(상자 없음)나 다른 화면 처리가 새로 연 상자에는 쓰지 않는다
        const preRenderCollector = this.preRenderInitCollector;

        // 데이터 소스 정의 찾기 (페이지 레벨 → 모달 레벨 순서로 검색)
        let dataSourceDef = this.currentDataSources.find((ds: any) => ds.id === dataSourceId);

        // 페이지 레벨에서 못 찾으면 모달 데이터 소스에서 검색
        if (!dataSourceDef) {
            for (const [, sources] of this.modalDataSources) {
                const found = sources.find((ds: any) => ds.id === dataSourceId);
                if (found) {
                    dataSourceDef = found;
                    break;
                }
            }
        }

        if (!dataSourceDef) {
            logger.warn(`Data source not found: ${dataSourceId}`);
            return undefined;
        }

        logger.log(`Refetching data source: ${dataSourceId}`, options?.sync ? '(sync mode)' : '', options?.globalStateOverride ? '(with global override)' : '', options?.localStateOverride ? '(with local override)' : '');

        // blur_until_loaded 지원: refetch 시작 시 transition 상태를 pending으로 설정
        // DynamicRenderer에서 isTransitioning을 확인하여 blur 효과 적용
        transitionManager.setPending(true);

        try {
            const dataSourceManager = new DataSourceManager();

            // globalHeaders 설정 (레이아웃에서 정의한 전역 헤더)
            if (this.currentGlobalHeaders.length > 0) {
                dataSourceManager.setGlobalHeaders(this.currentGlobalHeaders);
            }

            // _global 상태 가져오기 (endpoint 표현식에서 {{_global.xxx}} 접근 지원)
            // globalStateOverride가 있으면 기존 상태와 병합 (sequence에서 setState 후 업데이트된 값 반영)
            // engine-v1.95.0 (4부 17): 다시 그리기 전 화면 문맥이 아니라 정본 최신 상태를 기준으로 쓴다 — `G7Core.state.set` 은
            // 정본(this.globalState)을 바로 바꾸는데 화면 문맥은 다시 그린 뒤에야 바뀌어, state.set 직후의 다시 받기가 앞 값으로 나갔다
            // (늦게 받은 장바구니 키를 싣고 바로 다시 받으면 키 없이 400). 레이아웃 refetchDataSource 핸들러와 handleApiCall 은 이미 최신
            // 상태를 쓴다. 화면 문맥에만 있는 값(layoutWarnings 등)은 남기고 정본이 이긴다. override 는 그대로 우선한다
            const currentGlobalState = this.latestGlobalForRequest();
            const globalState = options?.globalStateOverride
                ? { ...currentGlobalState, ...options.globalStateOverride }
                : currentGlobalState;

            // _local 상태 가져오기 (params 표현식에서 {{_local.xxx}} 접근 지원)
            // localStateOverride가 있으면 기존 상태와 병합 (sequence에서 setState local 후 업데이트된 값 반영)
            // engine-v1.95.0: 기준은 페이지 `_local` 정본 B 와 아직 반영 대기 중인 값(latestLocalForRequest). 화면 문맥의 `_local` 도
            // 페이지 루트 범위라 범위가 같고, 모달·격리 범위의 값은 종전처럼 호출부가 override(refetchDataSource 핸들러의 동작 문맥
            // `_local`, isolatedStateOverride)로 넘긴다
            const currentLocalState = this.latestLocalForRequest();
            const localState = options?.localStateOverride
                ? { ...currentLocalState, ...options.localStateOverride }
                : currentLocalState;

            // 다른 대상으로 다시 받기를 시작하면 앞 값을 받기 전(undefined)으로 돌린다 (@since engine-v1.81.2).
            // 같은 id 를 대상(주소 경로)만 바꿔 다시 받는 창(쿠폰 A → B 발급 내역, 보유기간 대상 작성 IP → 비회원)은 응답 전까지
            // 앞 대상의 행이 「받은 값」으로 보였다 — 레이아웃이 받는 중(`=== undefined`)을 가를 수 없었다. 같은 경로(쪽 이동·
            // 같은 대상 재조회·폴링)는 종전대로 앞 값을 두고 받는 동안 흐림으로 보인다.
            const refetchSeq = ++this.refetchSeq;
            this.refetchSeqBySource.set(dataSourceId, refetchSeq);
            // 격리 상태 안에서 부른 다시 받기는 그 상태를 `{{_isolated.*}}` 로 요청 식에 싣는다 (@since engine-v1.83.0) — refetchDataSource
            // 핸들러가 넘기던 값을 종전에는 받지 않아 버렸다
            const isolatedState = options?.isolatedStateOverride;
            const requestPath = dataSourceManager.resolveRequestPath(
                dataSourceDef, this.currentRouteParams, this.currentQueryParams, globalState, localState, isolatedState
            );
            const previousPath = this.refetchPathBySource.get(dataSourceId);
            if (previousPath !== undefined && previousPath !== requestPath) {
                delete this.currentFetchedData[dataSourceId];
                const clearData: Record<string, any> = { [dataSourceId]: undefined };
                if (this.routeDataSourceErrors[dataSourceId] !== undefined) {
                    delete this.routeDataSourceErrors[dataSourceId];
                    clearData._dataSourceErrors = Object.keys(this.routeDataSourceErrors).length > 0
                        ? { ...this.routeDataSourceErrors }
                        : undefined;
                }
                getState().bindingEngine?.invalidateCacheByKeys([dataSourceId, '_dataSourceErrors']);
                updateTemplateData(clearData, options?.sync ? { sync: true } : undefined);
            }
            this.refetchPathBySource.set(dataSourceId, requestPath);

            // 단일 데이터 소스 fetch
            // ignoreAutoFetch: true - auto_fetch: false인 데이터 소스도 강제 fetch
            // localState: sequence 내 setState local 후 {{_local.xxx}} 표현식 지원
            const results = await dataSourceManager.fetchDataSourcesWithResults(
                [dataSourceDef],
                this.currentRouteParams,
                this.currentQueryParams,
                globalState,
                localState,
                // refetch: 오류 처리기가 「다시 받기 실패」를 가를 수 있게 문맥에 `error.refetch` 를 싣는다 (@since engine-v1.82.0) —
                // 이 화면에서 이미 값을 받은 소스만 「다시 받기」다. 다시 받기로만 받는 소스(auto_fetch:false — 편집기 확장 본문·창 목록)의
                // 첫 받기 실패는 처음 받기와 같이 다룬다(오류 화면으로 빈 폼 저장을 막는 레이아웃 계약을 지킨다)
                { ignoreAutoFetch: true, refetch: (source: any) => this.hasReceivedOnScreen(source.id), ...(isolatedState ? { isolatedState } : {}) }
            );

            const result = results[0];

            // 그사이 같은 소스의 다시 받기가 새로 시작됐으면(다른 대상을 빠르게 연 경우) 이 응답은 버린다 (@since engine-v1.81.2)
            if (this.refetchSeqBySource.get(dataSourceId) !== refetchSeq) {
                logger.log(`Refetch result discarded (newer refetch started): ${dataSourceId}`);
                return undefined;
            }

            if (result.state === 'success' && result.data !== undefined) {
                // 캐시 업데이트
                this.currentFetchedData[dataSourceId] = result.data;

                // initGlobal/initLocal 처리
                // processInitOptions에서 this.globalState가 업데이트됨
                // 받기에 실패해 같은 요청의 마지막 값을 돌려받은 경우는 다시 심지 않는다 (@since engine-v1.82.0) — 새 값이 아니라,
                // 다시 심으면 사용자가 방금 바꾼 선택·입력이 그 값으로 되돌아간다(장바구니 선택 해제 → 다시 받기 500 → 선택 복귀).
                const localInit: Record<string, any> = {};
                if (result.kept !== 'last') {
                    this.processInitOptions([dataSourceDef], { [dataSourceId]: result.data }, localInit);
                }

                // BindingEngine 캐시 무효화
                const state = getState();
                if (state.bindingEngine) {
                    const keysToInvalidate = [dataSourceId];
                    // initGlobal이 있으면 _global 키도 무효화
                    if (dataSourceDef.initGlobal) {
                        keysToInvalidate.push('_global');
                    }
                    // initLocal이 있으면 _local 키도 무효화
                    if (dataSourceDef.initLocal) {
                        keysToInvalidate.push('_local');
                    }
                    state.bindingEngine.invalidateCacheByKeys(keysToInvalidate);
                }

                // 데이터 컨텍스트 업데이트 (sync 옵션 전달)
                const updateData: Record<string, any> = {
                    [dataSourceId]: result.data,
                };

                // initLocal이 있으면 추가 — skipInitLocal(언어 전환 재조회)은 사용자 입력을 덮지 않는다 (@since engine-v1.79.0)
                if (Object.keys(localInit).length > 0 && !options?.skipInitLocal) {
                    if (preRenderCollector && this.preRenderInitCollector === preRenderCollector) {
                        // 새 화면을 그리기 전이다 (@since engine-v1.95.0) — 정본 B(와 반영 대기 값)에 바로 써서 뒤이은 setState 가 그 위에
                        // 쌓이게 하고, 키만 적어 두면 렌더 직전에 그 키의 지금 값을 첫 렌더 상태(`_local`·`_localInit`)에 싣는다. `_localInit`
                        // 갱신으로 넘기면 떠나는 화면 문맥(SPA)이나 첫 렌더 뒤 대기열(첫 진입)로 가서 버려지거나 뒤 값을 덮는다
                        const { _forceLocalInit: forceFlag, ...fields } = localInit;
                        this.globalState._local = { ...(this.globalState._local || {}), ...fields };
                        const pendingLocal = (window as any).__g7PendingLocalState;
                        if (pendingLocal && typeof pendingLocal === 'object') {
                            (window as any).__g7PendingLocalState = { ...pendingLocal, ...fields };
                        }
                        for (const key of Object.keys(fields)) {
                            preRenderCollector.keys.add(key);
                        }
                        if (forceFlag !== undefined) {
                            preRenderCollector.force = forceFlag;
                        }
                    } else {
                        updateData._localInit = localInit;
                    }
                }

                // initGlobal이 있으면 _global도 업데이트
                // processInitOptions에서 this.globalState가 업데이트되었으므로 React 상태에도 반영
                if (dataSourceDef.initGlobal && result.kept !== 'last') {
                    updateData._global = { ...this.globalState };
                }

                // 앞서 실패해 남은 이 소스의 오류 기록을 지운다 (@since engine-v1.81.2) — 마지막 값으로 버틴 실패는 새 성공이 아니므로 그대로 둔다
                if (result.kept !== 'last' && this.routeDataSourceErrors[dataSourceId] !== undefined) {
                    delete this.routeDataSourceErrors[dataSourceId];
                    updateData._dataSourceErrors = Object.keys(this.routeDataSourceErrors).length > 0
                        ? { ...this.routeDataSourceErrors }
                        : undefined;
                    state.bindingEngine?.invalidateCacheByKeys(['_dataSourceErrors']);
                }

                updateTemplateData(updateData, options?.sync ? { sync: true } : undefined);

                logger.log(`Data source refetched successfully: ${dataSourceId}`);

                return result.data;
            } else if (result.state === 'error') {
                logger.error(`Failed to refetch data source: ${dataSourceId}`, result.error);

                // 처음 받기 실패와 같은 계약으로 둔다 (@since engine-v1.81.2) — 값은 null(받기 끝 · 실패),
                // `_dataSourceErrors` 에 기록. 같은 요청의 마지막 값·fallback 이 있으면 DataSourceManager 가
                // 이미 성공으로 돌려주므로 여기 오는 것은 「다른 요청」(다른 대상·쿼리)이거나 처음 받기·권한 오류다.
                // 종전에는 값을 그대로 두어, 다른 대상을 연 창에 앞 대상의 값이 남거나(쿠폰 A → B 발급 내역)
                // 처음 여는 창이 받는 중(undefined)에 머물렀다.
                // 받아 둔 값에도 null 을 둔다 — 렌더 전 init_actions 안 다시 받기의 실패도 init 뒤 병합으로 첫 렌더에 닿는다.
                // 오류 기록은 화면의 공유 기록(처음 받기와 같은 객체)에 쓴다 — 렌더 전이면 init 뒤 병합이 첫 렌더에 싣는다.
                const failure = result.error as any;
                this.currentFetchedData[dataSourceId] = null;
                this.routeDataSourceErrors[dataSourceId] = {
                    message: failure?.response?.data?.message || failure?.message || 'Unknown error',
                    status: failure?.response?.status || failure?.status || result.errorCode,
                };
                getState().bindingEngine?.invalidateCacheByKeys([dataSourceId, '_dataSourceErrors']);
                updateTemplateData({
                    [dataSourceId]: null,
                    _dataSourceErrors: { ...this.routeDataSourceErrors },
                }, options?.sync ? { sync: true } : undefined);

                return undefined;
            }
        } catch (error) {
            logger.error(`Error refetching data source: ${dataSourceId}`, error);
            return undefined;
        } finally {
            // blur_until_loaded 지원: refetch 완료 후 transition 상태 해제 — 화면을 옮기는 중이면(새 화면 init 안 다시 받기 등)
            // 새 화면 렌더가 끈다 (@since engine-v1.82.0)
            if (!this.routeChangeInFlight) {
                transitionManager.setPending(false);
            }
        }
    }

    /**
     * 모달 데이터 소스를 레지스트리에 등록
     *
     * ModalDataSourceWrapper가 마운트될 때 호출합니다.
     * 등록된 데이터 소스는 refetchDataSource에서 검색 가능해집니다.
     *
     * @param modalId 모달 ID
     * @param dataSources 해당 모달의 data_sources 배열
     * @since 1.18.0
     */
    registerModalDataSources(modalId: string, dataSources: any[]): void {
        this.modalDataSources.set(modalId, dataSources);
        logger.log(`Modal data sources registered: ${modalId} (${dataSources.length} sources)`);
    }

    /**
     * 모달 데이터 소스를 레지스트리에서 해제
     *
     * ModalDataSourceWrapper가 언마운트되거나 모달이 닫힐 때 호출합니다.
     *
     * @param modalId 모달 ID
     * @since 1.18.0
     */
    unregisterModalDataSources(modalId: string): void {
        this.modalDataSources.delete(modalId);
        logger.log(`Modal data sources unregistered: ${modalId}`);
    }

    /**
     * 더보기 스냅샷 문맥 — 언어와 계정이 같을 때만 되살린다
     *
     * @returns `{로케일}|{사용자 id 또는 guest}`
     * @since engine-v1.85.0
     */
    private scrollSnapshotContext(): string {
        const user = AuthManager.getInstance().getUser() as { id?: unknown } | null;

        return `${this.config.locale}|${user?.id ?? 'guest'}`;
    }

    /**
     * 스냅샷과 함께 기억할 상태 경로 값을 읽습니다 (`_global.…` · `_local.…`)
     *
     * `_local` 은 화면이 쓰는 저장소(G7Core.state.getLocal)에서 읽는다 — 떠나는 화면이 아직 마운트된 시점에 부른다.
     *
     * @param path 상태 경로
     * @returns 값 (없으면 undefined)
     * @since engine-v1.85.0
     */
    private readScrollStatePath(path: string): unknown {
        const [root, ...rest] = path.split('.');
        let current: any = root === '_local'
            ? ((window as any).G7Core?.state?.getLocal?.() ?? this.globalState._local)
            : this.globalState;
        for (const part of rest) {
            if (current === null || typeof current !== 'object') {
                return undefined;
            }
            current = current[part];
        }

        return current;
    }

    /**
     * 스냅샷과 함께 기억한 상태를 되돌립니다 — 첫 렌더 직전, 레이아웃 init 과 같은 경로(`globalState`·`globalState._local`)로.
     *
     * @param state 경로 → 값
     * @since engine-v1.85.0
     */
    private applyScrollSnapshotState(state: Record<string, unknown>): void {
        for (const [path, value] of Object.entries(state)) {
            const [root, ...rest] = path.split('.');
            if (rest.length === 0) {
                continue;
            }
            let target: any;
            if (root === '_local') {
                if (!this.globalState._local || typeof this.globalState._local !== 'object') {
                    this.globalState._local = {};
                }
                target = this.globalState._local;
            } else {
                target = this.globalState;
            }
            const last = rest.pop() as string;
            for (const part of rest) {
                if (target[part] === null || typeof target[part] !== 'object') {
                    target[part] = {};
                }
                target = target[part];
            }
            target[last] = value;
        }
        logger.log('Scroll snapshot state restored:', Object.keys(state));
    }

    /**
     * 스냅샷과 함께 되돌린 `_local.…` 상태를, 첫 렌더에 실릴 `_localInit` 이 같은 최상위 키를 품고 있으면 그 경로에도 싣습니다.
     *
     * `_localInit` 은 마운트 뒤 저장소 A·B 에 최상위 키 단위로 적용된다. 같은 키가 초기화 값(데이터소스 initLocal)을 품은 채면
     * {@link applyScrollSnapshotState} 가 정본 B 에 되돌린 값을 그 적용이 다시 덮는다. `_localInit` 에 없는 키는 건드리지 않는다
     * (없는 키를 만들면 initLocal 을 선언하지 않은 화면에 `_localInit` 적용이 새로 생긴다). 값은 받은 응답 객체일 수 있어 제자리에서
     * 고치지 않고 경로를 따라 얕게 복사한다.
     *
     * @param localInit 첫 렌더에 실릴 `_localInit` (없으면 그대로 돌려준다)
     * @param state 되돌린 상태 경로 → 값
     * @returns 되돌린 값을 실은 `_localInit` (바뀐 것이 없으면 받은 객체 그대로)
     * @since engine-v1.95.0
     */
    private carryScrollSnapshotStateIntoLocalInit(localInit: unknown, state: Record<string, unknown>): unknown {
        if (!localInit || typeof localInit !== 'object') {
            return localInit;
        }
        const writeAt = (node: unknown, parts: string[], value: unknown): unknown => {
            if (parts.length === 0) {
                return value;
            }
            const [head, ...tail] = parts;
            const copy: any = Array.isArray(node) ? [...node] : (node !== null && typeof node === 'object' ? { ...(node as object) } : {});
            copy[head] = writeAt(copy[head], tail, value);

            return copy;
        };
        let next = localInit as Record<string, unknown>;
        for (const [path, value] of Object.entries(state)) {
            const [root, ...rest] = path.split('.');
            if (root !== '_local' || rest.length === 0 || !Object.prototype.hasOwnProperty.call(next, rest[0])) {
                continue;
            }
            next = writeAt(next, rest, value) as Record<string, unknown>;
        }

        return next;
    }

    /**
     * 현재 fetch된 데이터 소스 데이터 반환
     *
     * @param dataSourceId 데이터 소스 ID
     * @returns 캐시된 데이터 또는 undefined
     */
    getDataSource(dataSourceId: string): any {
        return this.currentFetchedData[dataSourceId];
    }

    /**
     * 데이터 소스 값을 설정하고 UI를 리렌더링합니다.
     *
     * 서버 refetch 없이 클라이언트 측에서 데이터 소스를 직접 업데이트할 때 사용합니다.
     * DataGrid 인라인 편집, 폼 데이터 수정 등에서 활용됩니다.
     *
     * @param dataSourceId 데이터 소스 ID
     * @param data 설정할 데이터 (전체 교체)
     * @param options 옵션
     * @param options.merge true면 기존 데이터와 병합 (기본값: false, 전체 교체)
     * @param options.sync true면 동기 업데이트 (기본값: false)
     *
     * @example
     * // 데이터 전체 교체
     * G7Core.dataSource.set('products', { data: updatedProducts, meta: {...} });
     *
     * // 기존 데이터와 병합
     * G7Core.dataSource.set('products', { data: updatedProducts }, { merge: true });
     */
    setDataSource(
        dataSourceId: string,
        data: any,
        options?: { merge?: boolean; sync?: boolean }
    ): void {
        if (!dataSourceId) {
            logger.warn('setDataSource: dataSourceId is required');
            return;
        }

        const { merge = false, sync = false } = options || {};

        // 데이터 업데이트
        if (merge && this.currentFetchedData[dataSourceId]) {
            // 병합 모드: 기존 데이터와 shallow merge
            this.currentFetchedData[dataSourceId] = {
                ...this.currentFetchedData[dataSourceId],
                ...data,
            };
        } else {
            // 교체 모드: 전체 교체
            this.currentFetchedData[dataSourceId] = data;
        }

        // 이 소스의 영구 바인딩 캐시를 비운다 (@since engine-v1.83.0) — 단순 경로(`{{x.data.total}}`)는 경로 글자를 키로
        // 30초 캐시에 남아, 화면 전환 없이 값만 바꾸면(글 보기 비밀번호 확인 → updateDataSource·appendDataSource) 옛 값으로 그려졌다
        getState().bindingEngine?.invalidateCacheByKeys([dataSourceId]);

        // UI 리렌더링 트리거
        import('./template-engine').then(({ updateTemplateData }) => {
            updateTemplateData(
                { [dataSourceId]: this.currentFetchedData[dataSourceId] },
                sync ? { sync: true } : undefined
            );
        });

        logger.log(`setDataSource: Updated ${dataSourceId}`, merge ? '(merged)' : '(replaced)');
    }

    /**
     * 데이터 소스 내 특정 배열 아이템만 업데이트합니다.
     *
     * 전체 데이터소스를 교체하지 않고 특정 아이템만 수정하여
     * 불필요한 리렌더링을 방지합니다.
     *
     * @param dataSourceId 데이터 소스 ID
     * @param itemPath 배열 경로 (예: "data.data", "data.data[0].options")
     * @param itemId 업데이트할 아이템의 ID
     * @param updates 업데이트할 필드들
     * @param options 옵션
     * @returns 성공 여부
     */
    updateDataSourceItem(
        dataSourceId: string,
        itemPath: string,
        itemId: string | number,
        updates: Record<string, any>,
        options?: {
            idField?: string;
            merge?: boolean;
            skipRender?: boolean;
        }
    ): boolean {
        const { idField = 'id', merge = true, skipRender = false } = options || {};

        // 1. 현재 데이터 소스 가져오기
        const currentData = this.currentFetchedData[dataSourceId];
        if (!currentData) {
            logger.warn(`updateDataSourceItem: DataSource '${dataSourceId}' not found`);
            return false;
        }

        // 2. itemPath로 배열 찾기
        const pathParts = this.parseItemPath(itemPath);
        let target: any = currentData;

        for (const part of pathParts) {
            target = target?.[part];
            if (target === undefined) {
                logger.warn(`updateDataSourceItem: Path '${itemPath}' not found in dataSource`);
                return false;
            }
        }

        // 3. 배열인지 확인
        if (!Array.isArray(target)) {
            logger.warn(`updateDataSourceItem: Target at '${itemPath}' is not an array`);
            return false;
        }

        // 4. 아이템 찾기 및 업데이트
        const itemIndex = target.findIndex((item: any) =>
            String(item[idField]) === String(itemId)
        );

        if (itemIndex === -1) {
            logger.warn(`updateDataSourceItem: Item with ${idField}='${itemId}' not found`);
            return false;
        }

        // 5. 아이템 업데이트 (원본 배열 직접 수정 - 참조 유지)
        if (merge) {
            // 깊은 병합
            target[itemIndex] = this.deepMerge(target[itemIndex], updates);
        } else {
            // 얕은 병합
            target[itemIndex] = { ...target[itemIndex], ...updates };
        }

        // DevTools 추적
        const devTools = (window as any).G7Core?.devTools;
        if (devTools?.isEnabled?.()) {
            devTools.trackDataSourceUpdate?.({
                dataSourceId,
                updateType: 'partial',
                itemPath,
                itemId,
                updates,
                timestamp: Date.now(),
            });
        }

        // 항목을 제자리에서 고쳤으므로 이 소스의 영구 바인딩 캐시를 비운다 — `{{x.data.0.name}}` 같은 스칼라 경로가 옛 값으로
        // 남는다. 렌더를 건너뛰어도 다음 렌더가 새 값을 읽도록 비운다 (@since engine-v1.83.0)
        getState().bindingEngine?.invalidateCacheByKeys([dataSourceId]);

        // 6. 변경 알림 (선택적 렌더링)
        if (!skipRender) {
            import('./template-engine').then(({ updateTemplateData }) => {
                updateTemplateData(
                    { [dataSourceId]: this.currentFetchedData[dataSourceId] },
                    { sync: false }
                );
            });
        }

        logger.log(`updateDataSourceItem: Updated ${dataSourceId}.${itemPath}[${idField}=${itemId}]`);
        return true;
    }

    /**
     * itemPath를 파싱하여 경로 배열로 변환합니다.
     *
     * @example
     * parseItemPath("data.data[0].options") → ["data", "data", 0, "options"]
     */
    private parseItemPath(path: string): (string | number)[] {
        const result: (string | number)[] = [];
        const regex = /([^\.\[\]]+)|\[(\d+)\]/g;
        let match;

        while ((match = regex.exec(path)) !== null) {
            if (match[1] !== undefined) {
                result.push(match[1]);
            } else if (match[2] !== undefined) {
                result.push(parseInt(match[2], 10));
            }
        }

        return result;
    }

    /**
     * 깊은 병합을 수행합니다.
     *
     * 배열은 병합하지 않고 교체합니다.
     */
    private deepMerge(target: any, source: any): any {
        if (source === null || source === undefined) return target;
        if (typeof source !== 'object') return source;
        if (Array.isArray(source)) return source;

        const result = { ...target };
        for (const key of Object.keys(source)) {
            if (typeof source[key] === 'object' && source[key] !== null && !Array.isArray(source[key])) {
                result[key] = this.deepMerge(result[key] || {}, source[key]);
            } else {
                result[key] = source[key];
            }
        }
        return result;
    }

    /**
     * dot notation 경로에 값을 설정합니다.
     *
     * 중첩된 객체 경로를 자동으로 생성하며, 기존 값과 병합합니다.
     *
     * @param obj 대상 객체
     * @param path dot notation 경로 (예: "checkout.item_coupons")
     * @param value 설정할 값
     * @param mergeStrategy 병합 전략 ("deep" | "shallow" | "replace")
     *
     * @example
     * setValueAtPath({}, "checkout.item_coupons", { "1": 100 }, "deep")
     * // → { checkout: { item_coupons: { "1": 100 } } }
     */
    private setValueAtPath(obj: any, path: string, value: any, mergeStrategy: 'deep' | 'shallow' | 'replace' = 'deep'): void {
        const keys = path.split('.');
        let current = obj;

        // 마지막 키 전까지 경로 생성
        for (let i = 0; i < keys.length - 1; i++) {
            const key = keys[i];
            if (current[key] === undefined || current[key] === null || typeof current[key] !== 'object') {
                current[key] = {};
            }
            current = current[key];
        }

        // 마지막 키에 값 설정 (병합 전략 적용)
        const lastKey = keys[keys.length - 1];
        const existingValue = current[lastKey];

        if (mergeStrategy === 'replace' || existingValue === undefined) {
            current[lastKey] = value;
        } else if (mergeStrategy === 'shallow') {
            if (typeof existingValue === 'object' && typeof value === 'object' && !Array.isArray(value)) {
                current[lastKey] = { ...existingValue, ...value };
            } else {
                current[lastKey] = value;
            }
        } else {
            // deep merge (기본값)
            if (typeof existingValue === 'object' && typeof value === 'object' && !Array.isArray(value)) {
                current[lastKey] = this.deepMerge(existingValue, value);
            } else {
                current[lastKey] = value;
            }
        }
    }

    /**
     * 중첩된 객체 표기법을 dot notation 매핑으로 평탄화합니다.
     *
     * @param obj 중첩된 객체
     * @param prefix 현재 경로 접두사
     * @returns dot notation 키-값 쌍 배열
     *
     * @example
     * flattenNestedObjectToMappings({
     *   checkout: {
     *     item_coupons: "data.promotions.item_coupons",
     *     use_points: "data.use_points"
     *   }
     * })
     * // → [
     * //   { targetPath: "checkout.item_coupons", sourcePath: "data.promotions.item_coupons" },
     * //   { targetPath: "checkout.use_points", sourcePath: "data.use_points" }
     * // ]
     */
    private flattenNestedObjectToMappings(
        obj: Record<string, any>,
        prefix: string = ''
    ): Array<{ targetPath: string; sourcePath: string }> {
        const result: Array<{ targetPath: string; sourcePath: string }> = [];

        for (const [key, value] of Object.entries(obj)) {
            // _merge는 예약된 키 → 스킵
            if (key === '_merge') continue;

            const currentPath = prefix ? `${prefix}.${key}` : key;

            if (typeof value === 'string') {
                // 문자열 값 = 소스 경로
                result.push({ targetPath: currentPath, sourcePath: value });
            } else if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
                // 중첩 객체 = 재귀 처리
                result.push(...this.flattenNestedObjectToMappings(value, currentPath));
            }
        }

        return result;
    }

    /**
     * 쿼리 파라미터를 업데이트하고 auto_fetch 데이터 소스를 refetch합니다.
     *
     * 같은 페이지에서 검색/필터 변경 시 컴포넌트 리마운트 없이
     * URL과 데이터만 갱신할 때 사용합니다.
     *
     * navigate 핸들러에서 replace: true 옵션 사용 시 자동 호출됩니다.
     *
     * @param newPath 새 경로 (쿼리스트링 포함)
     * @param options 선택 옵션
     *   - transitionOverlayTarget: 이 호출에 한해 transition_overlay.target 을 동적으로 override
     *     (탭 안의 서브 탭, 목록 페이지네이션 등 부분 영역만 spinner 가 표시되어야 할 때 사용)
     *     @since engine-v1.36.0
     *   - refetchDataSourceIds: 이 호출에서 다시 받을 데이터 소스 id 목록. 주면 그 소스만 다시 받는다
     *     (같은 탭 안 목록의 검색·필터·쪽 넘김이 같은 화면의 설정 폼 소스를 다시 받아 고친 값을 덮지 않게).
     *     생략하면 종전대로 auto_fetch 소스 전부 @since engine-v1.79.0
     * @returns refetch 완료 후 resolve되는 Promise
     *
     * 호출이 겹치면(탭을 빠르게 오감) 소스마다 가장 최근에 재조회를 시작한 호출의 응답만 적용하고,
     * 덮개·대기 표시는 현재 화면 소스의 최신 재조회를 가진 호출이 모두 끝난 뒤 걷는다 (engine-v1.79.0).
     *
     * @example
     * // ActionDispatcher에서 호출
     * G7Core.updateQueryParams('/admin/products?status=active&page=2');
     * G7Core.updateQueryParams('/admin/settings?tab=notification&channel=email', { transitionOverlayTarget: 'notif_channel_content' });
     * G7Core.updateQueryParams('/admin/settings?tab=identity&page=2', { refetchDataSourceIds: ['policies'] });
     */
    async updateQueryParams(newPath: string, options?: { transitionOverlayTarget?: string; refetchDataSourceIds?: string[] }): Promise<void> {
        logger.log('updateQueryParams:', newPath);

        // 호출 번호 (engine-v1.79.0) — 겹친 호출 사이의 응답 적용·덮개 해제 판정에 쓴다
        const queryUpdateId = ++this.queryUpdateSeq;

        // URL 파싱
        const url = new URL(newPath, window.location.origin);
        const newQueryParams = new URLSearchParams(url.search);

        // 1. URL 업데이트 (히스토리 교체, 리로드 없음)
        //
        // 히스토리에 싣는 값은 브라우저가 보는 주소이므로 접두사를 붙인다 — 형제
        // `ActionDispatcher.handleReplaceUrl`(withBasePrefix) · `Router.executeNavigation`
        // 과 같은 규칙이다. 그 둘을 고칠 때 이 한 곳이 빠져 있었고, 목록 화면의
        // 검색·정렬·페이지 이동(`navigate` + `replace: true`)이 전부 이 경로라 하위 폴더
        // 배치에서 주소창만 마운트 밖으로 교체됐다(새로고침·북마크 시 다른 사이트가
        // 열린다). `withBasePrefix` 는 멱등이라 이미 붙은 값이 와도 안전하다.
        // 항목 state(앱 안 깊이 `g7Depth`)는 그대로 둔다 — 지우면 navigateBack fallbackPath 이 바로 연 화면으로 오판한다 (engine-v1.102.0)
        window.history.replaceState(window.history.state, '', withBasePrefix(newPath));
        // 주소를 읽어 href 를 만드는 `:mergeQuery` 링크가 props 변화 없이도 다시 그려지게 알린다 (engine-v1.82.1)
        notifyLocationReplaced();
        logger.log('URL updated via replaceState');

        // 2. 내부 쿼리 컨텍스트 업데이트
        this.currentQueryParams = newQueryParams;
        logger.log('currentQueryParams updated:', Object.fromEntries(newQueryParams.entries()));

        // 3. 데이터소스 if 재평가
        // replace:true navigate(탭 전환/필터 변경)는 query 컨텍스트가 바뀌므로, 직전 진입 시점에
        // 필터링된 currentDataSources 스냅샷을 재사용하면 다른 탭의 데이터소스가 잘못 선택된다.
        // 원본(currentRawDataSources)을 변경된 query + 최신 _global 로 다시 filterByCondition 한다.
        // 원본 미보존(구버전 캐시 등) 시 기존 currentDataSources 로 안전 폴백.
        const reevalManager = new DataSourceManager();
        // engine-v1.95.0 (ρ 9부): 다시 받기(refetchDataSource)와 같은 기준 — 정본 최신 `_global`
        const latestGlobal = this.latestGlobalForRequest();
        const reevalContext = {
            route: this.currentRouteParams || {},
            query: parseQueryParams(this.currentQueryParams),
            _global: latestGlobal,
        };
        const reevaluatedSources = Array.isArray(this.currentRawDataSources) && this.currentRawDataSources.length > 0
            ? reevalManager.filterByCondition(this.currentRawDataSources, reevalContext as any)
            : this.currentDataSources;
        // 재평가 결과를 현재 데이터소스로 갱신 (이후 wait_for 판정/refetchDataSource 가 참조)
        this.currentDataSources = reevaluatedSources;
        // 그린 화면 기록의 쿼리·정의도 맞춘다 — 다음 화면 전환의 「같은 요청」 판정이 바뀐 쿼리로 받은 값을
        // 옛 쿼리 값으로 오인하지 않게 (@since engine-v1.81.2)
        if (this.renderedScreen && this.renderedScreen.path === url.pathname) {
            this.renderedScreen = {
                ...this.renderedScreen,
                query: parseQueryParams(newQueryParams),
                sources: reevaluatedSources,
            };
        }

        // 4. auto_fetch: true인 데이터 소스들 refetch
        // WebSocket 소스는 이벤트 리스너(실시간 알림)이지 fetch 대상이 아님 (engine-v1.32.2 정책)
        // handleRouteChange progressive 경로와 동일하게 호출 전에 필터링하여 계약 일관성 확보
        // refetchDataSourceIds 를 주면 그 소스만 다시 받는다 (engine-v1.79.0)
        const onlyIds = Array.isArray(options?.refetchDataSourceIds) && options!.refetchDataSourceIds.length > 0
            ? new Set(options!.refetchDataSourceIds)
            : null;
        const autoFetchDataSources = reevaluatedSources.filter(
            (ds: any) => ds.auto_fetch !== false && ds.type !== 'websocket' && (!onlyIds || onlyIds.has(ds.id))
        );

        if (autoFetchDataSources.length === 0) {
            logger.log('No auto_fetch data sources to refetch');
            // 다시 받을 소스가 없어도 화면의 `query` 는 새 주소 값이어야 한다 — 종전에는 여기서 돌아가
            // `{{query.*}}`·query 에서 나온 `_computed` 가 옛 쿼리로 남았다 (engine-v1.82.1)
            this.applyQueryContextToScreen({});
            return;
        }

        logger.log(`Refetching ${autoFetchDataSources.length} auto_fetch data sources`);

        // 이 호출이 다시 받는 소스의 최신 재조회 권한을 가진다 — 겹친 옛 호출의 같은 소스 응답은 버려진다 (engine-v1.79.0)
        const refetchIds = autoFetchDataSources.map((ds: any) => ds.id as string);
        // 받는 동안 「다시 받는 중」 — 값은 그대로 두고 흐림(`data_sources` 를 지정한 blur_until_loaded)이 서게 한다 (@since engine-v1.82.0)
        this.markRefreshingSources(refetchIds, true);
        for (const id of refetchIds) {
            this.queryUpdateLatestBySource.set(id, queryUpdateId);
        }
        // 다른 진행 중 호출이 현재 화면 소스를 아직 받고 있으면 그 호출의 덮개를 유지한다(더 좁은 대상으로 바꾸지 않음)
        const othersStillLoading = this.isQueryUpdateLoadingCurrentSources();

        try {
            // 진행 중 등록은 try 안에서 — 덮개 렌더가 예외를 던져도 finally 가 등록을 지운다 (engine-v1.79.0)
            this.queryUpdateInFlight.set(queryUpdateId, refetchIds);

            // blur_until_loaded 지원: transition 상태를 pending으로 설정
            transitionManager.setPending(true);

            // transition_overlay spinner: wait_for 에 명시된 progressive 데이터소스가 refetch 대상이면 오버레이 표시
            // navigate replace:true(탭 전환 등)로 이 경로에 진입했을 때 handleRouteChange step 2.5 와 동일 동작 (@since engine-v1.35.0)
            // options.transitionOverlayTarget 으로 호출별 target 동적 override 지원 (탭 안의 서브 탭/페이지네이션 등) (@since engine-v1.36.0)
            const layoutJson = getState().currentLayoutJson as any;
            const overlayConfig = layoutJson?.transition_overlay;
            const waitForIds: string[] = Array.isArray(overlayConfig?.wait_for) ? overlayConfig.wait_for : [];
            const blockingRefetch = autoFetchDataSources.some((s: any) => (s.loading_strategy || 'progressive') === 'blocking');
            const waitForActive = waitForIds.length > 0 && autoFetchDataSources.some((s: any) =>
                waitForIds.includes(s.id)
                && s.type !== 'websocket'
                && (s.loading_strategy || 'progressive') !== 'background'
            );
            if ((blockingRefetch || waitForActive) && overlayConfig && typeof overlayConfig === 'object'
                && !(othersStillLoading && this.transitionOverlayEl)) {
                const effectiveTarget = options?.transitionOverlayTarget || overlayConfig.target;
                if (overlayConfig.enabled && overlayConfig.style === 'skeleton' && overlayConfig.skeleton?.component && effectiveTarget) {
                    this.renderSkeletonOverlay(effectiveTarget, overlayConfig.skeleton, layoutJson, overlayConfig.fallback_target);
                } else if (overlayConfig.enabled && overlayConfig.style === 'spinner' && effectiveTarget) {
                    this.renderSpinnerOverlay(effectiveTarget, overlayConfig.spinner, overlayConfig.fallback_target);
                }
            }

            const dataSourceManager = new DataSourceManager();

            // globalHeaders 설정 (레이아웃에서 정의한 전역 헤더)
            if (this.currentGlobalHeaders.length > 0) {
                dataSourceManager.setGlobalHeaders(this.currentGlobalHeaders);
            }

            // _global 상태 가져오기 — engine-v1.95.0 (ρ 9부): 다시 받기(refetchDataSource)와 같은 기준인 정본 최신 `_global`.
            // 종전에는 다시 그리기 전 화면 문맥을 써서 state.set 직후의 쿼리 갱신이 앞 값으로 요청됐다
            const state = getState();
            const globalState = this.latestGlobalForRequest();

            // 모든 auto_fetch 데이터 소스 fetch
            const results = await dataSourceManager.fetchDataSourcesWithResults(
                autoFetchDataSources,
                this.currentRouteParams,
                this.currentQueryParams,
                globalState,
                undefined,  // localState: 초기 fetch에서는 _local 불필요
                { ignoreAutoFetch: false, refetch: (source: any) => this.hasReceivedOnScreen(source.id) }
            );

            // 기다리는 동안 새 호출(다른 탭·필터)이 같은 소스를 다시 받기 시작했으면 이 호출의 그 응답은 낡았다.
            // 적용하면 새 쿼리 화면의 initLocal 폼을 옛 응답으로 되돌리므로 버린다 (engine-v1.79.0)
            // 지금 쿼리에서 고르지 않은 소스(옛 탭 전용)의 응답도 버린다 — 그 initLocal 이 새 탭 폼을 덮지 않게
            const currentSourceIds = new Set((this.currentDataSources || []).map((ds: any) => ds.id));
            const freshResults = results.filter((r) => this.queryUpdateLatestBySource.get(r.id) === queryUpdateId && currentSourceIds.has(r.id));
            if (freshResults.length < results.length) {
                logger.log('updateQueryParams stale results discarded (newer query update exists):', results.filter((r) => !freshResults.includes(r)).map((r) => r.id));
            }

            // 결과 처리 및 UI 업데이트
            // result.id 기반 조회로 매핑 (handleRouteChange blocking 경로와 동일 패턴)
            // 인덱스 기반 매핑은 fetchDataSourcesWithResults가 내부에서 소스를 필터링할 경우
            // autoFetchDataSources와 results의 인덱스가 어긋나 데이터가 잘못된 키에 기록됨
            const updateData: Record<string, any> = {};
            const localInit: Record<string, any> = {};
            const sourceById = new Map(autoFetchDataSources.map((ds: any) => [ds.id, ds]));
            // 이 호출로 오류 기록(`_dataSourceErrors`)이 바뀌었는지 — 다시 받기 실패·성공 분기와 같은 계약 (@since engine-v1.83.0)
            let errorsChanged = false;

            for (const result of freshResults) {
                const dataSourceDef = sourceById.get(result.id);
                if (!dataSourceDef) {
                    logger.warn(`Refetch result id not found in autoFetchDataSources: ${result.id}`);
                    continue;
                }
                const dataSourceId = result.id;

                if (result.state === 'success' && result.data !== undefined) {
                    // 캐시 업데이트
                    this.currentFetchedData[dataSourceId] = result.data;
                    updateData[dataSourceId] = result.data;

                    // initGlobal/initLocal 처리 — 쿼리 갱신(탭 전환) 재조회는 편집 중이어도 서버 값으로 되돌린다(계약 — 저장은 지금 탭 구획만
                    // 보내므로 다른 탭의 미저장 편집을 남기지 않는다, TemplateApp.updateQueryParams.dirtyForm 잠금). 실패해 마지막 값으로 버틴
                    // 결과도 같은 계약으로 그 값을 심는다
                    this.processInitOptions([dataSourceDef], { [dataSourceId]: result.data }, localInit);

                    // 앞서 실패해 남은 이 소스의 오류 기록을 지운다 — 마지막 값으로 버틴 실패는 새 성공이 아니므로 그대로 둔다
                    if (result.kept !== 'last' && this.routeDataSourceErrors[dataSourceId] !== undefined) {
                        delete this.routeDataSourceErrors[dataSourceId];
                        errorsChanged = true;
                    }

                    logger.log(`Data source refetched: ${dataSourceId}`);
                } else if (result.state === 'error') {
                    logger.error(`Failed to refetch data source: ${dataSourceId}`, result.error);

                    // refetchDataSource 실패 분기와 같은 계약으로 둔다 (@since engine-v1.83.0) — 값은 null(받기 끝 · 실패), 오류는
                    // `_dataSourceErrors` 에 기록한다. 종전에는 로그만 남겨 옛 쿼리의 결과가 새 쿼리의 결과처럼 남았고 오류 표시도 없었다.
                    // 같은 요청의 마지막 값·fallback 이 있으면 DataSourceManager 가 이미 성공으로 돌려주므로 여기 오는 것은 다른 요청이다.
                    // 데이터 소스 errorHandling·onError 는 DataSourceManager 가 이미 실행했다.
                    const failure = result.error as any;
                    this.currentFetchedData[dataSourceId] = null;
                    updateData[dataSourceId] = null;
                    this.routeDataSourceErrors[dataSourceId] = {
                        message: failure?.response?.data?.message || failure?.message || 'Unknown error',
                        status: failure?.response?.status || failure?.status || result.errorCode,
                    };
                    errorsChanged = true;
                }
            }

            if (errorsChanged) {
                updateData._dataSourceErrors = Object.keys(this.routeDataSourceErrors).length > 0
                    ? { ...this.routeDataSourceErrors }
                    : undefined;
            }

            // BindingEngine 캐시 무효화
            if (state.bindingEngine) {
                const keysToInvalidate = Object.keys(updateData);
                // query 관련 키도 무효화
                keysToInvalidate.push('query');
                state.bindingEngine.invalidateCacheByKeys(keysToInvalidate);
            }

            // initLocal이 있으면 추가
            if (Object.keys(localInit).length > 0) {
                updateData._localInit = localInit;
            }

            // UI 업데이트 — 다시 받기가 모두 실패해 바뀐 값이 없어도 `query` 는 새 주소 값으로 그린다.
            // 종전에는 `updateData` 가 비면 건너뛰어 화면의 `query` 가 옛 쿼리로 남았다. 겹친 뒤 호출에 밀려 적용할
            // 값이 없는 앞 호출은 그리지 않는다 — 뒤 호출이 새 쿼리를 그린다 (engine-v1.82.1)
            if (Object.keys(updateData).length > 0 || queryUpdateId === this.queryUpdateSeq) {
                this.applyQueryContextToScreen(updateData);
            }
        } catch (error) {
            logger.error('Error in updateQueryParams:', error);
        } finally {
            this.queryUpdateInFlight.delete(queryUpdateId);
            for (const id of refetchIds) {
                if (this.queryUpdateLatestBySource.get(id) === queryUpdateId) {
                    this.queryUpdateLatestBySource.delete(id);
                    // 이 소스를 다시 받는 최신 호출이 끝났다 — 「다시 받는 중」 해제 (@since engine-v1.82.0)
                    this.markRefreshingSources([id], false);
                }
            }
            // 덮개·대기 표시는 현재 화면 소스를 아직 받고 있는 호출이 없을 때만 걷는다 (engine-v1.79.0).
            // 겹친 새 호출이 설정(blocking·initLocal) 등을 받는 중이면 그 호출이 끝날 때 걷는다.
            if (!this.isQueryUpdateLoadingCurrentSources() && !this.routeChangeInFlight) {
                // transition 상태 해제
                transitionManager.setPending(false);
                // transition_overlay spinner 해제 (@since engine-v1.35.0)
                this.hideTransitionOverlay();
            }
        }
    }

    /**
     * 같은 화면 쿼리 갱신(`navigate replace`)의 결과를 화면에 반영한다 — 새 `query` 와 그로부터 다시 계산한
     * `_computed` 를 다시 받은 값(`updateData`)과 함께 그린다.
     *
     * `route`·`query` 는 렌더 사이클 캐시만 쓰므로(engine-v1.82.1) 앞 커밋 뒤 자식만 다시 그려지며 채운 옛 쿼리
     * 값이 남지 않게 렌더 사이클을 새로 시작한다.
     *
     * @param updateData 다시 받은 데이터 소스 값(`_localInit` 포함 가능). 이 함수가 `query`·`_computed` 를 채운다
     * @since engine-v1.82.1
     */
    private applyQueryContextToScreen(updateData: Record<string, any>): void {
        const state = getState();
        // query 컨텍스트도 업데이트 (배열 쿼리 파라미터 지원)
        updateData.query = parseQueryParams(this.currentQueryParams);

        // computed 재계산: 현재 레이아웃에 computed 정의가 있으면 재계산
        // (navigate replace: true 시 _local 상태가 변경되면 $computed도 갱신되어야 함)
        if (state.currentLayoutJson?.computed && Object.keys(state.currentLayoutJson.computed).length > 0) {
            // 재계산에 필요한 컨텍스트 구성
            const computeContext = {
                ...state.currentDataContext,
                ...updateData,
                query: updateData.query,
            };
            const computedData = this.calculateComputed(state.currentLayoutJson.computed, computeContext);
            if (Object.keys(computedData).length > 0) {
                updateData._computed = computedData;
                this.globalState._computed = computedData;
                logger.log('Computed values recalculated in updateQueryParams:', Object.keys(computedData));
            }
        }

        state.bindingEngine?.startRenderCycle();
        updateTemplateData(updateData, { sync: true });
        logger.log('Template data updated with new query params');
    }

    /**
     * 진행 중인 updateQueryParams 호출 가운데 현재 화면(현재 쿼리로 고른 데이터 소스)의 소스를
     * 가장 최근에 다시 받기 시작한 호출이 남아 있는지 판정한다.
     *
     * 남아 있으면 그 응답이 아직 화면(폼 initLocal 포함)에 적용되지 않았으므로 덮개·대기 표시를 유지한다.
     * 옛 쿼리에만 있던 소스나 새 호출이 가져간 소스만 받는 옛 호출은 판정에서 빠진다.
     *
     * @returns 현재 화면 소스를 받는 중인 호출이 있으면 true
     * @since engine-v1.79.0
     */
    private isQueryUpdateLoadingCurrentSources(): boolean {
        if (this.queryUpdateInFlight.size === 0) {
            return false;
        }
        const currentIds = new Set((this.currentDataSources || []).map((ds: any) => ds.id));
        for (const [callId, ids] of this.queryUpdateInFlight) {
            if (ids.some((id) => currentIds.has(id) && this.queryUpdateLatestBySource.get(id) === callId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * computed 값 계산
     *
     * 레이아웃에 정의된 computed 표현식을 평가하여 결과 객체를 반환합니다.
     * 각 computed 값은 dataContext를 기반으로 계산됩니다.
     * 문자열 표현식과 $switch 객체 표현식 모두 지원합니다.
     *
     * @param computed computed 정의 객체 (key: 이름, value: 표현식 문자열 또는 $switch 객체)
     * @param dataContext 표현식 평가에 사용할 데이터 컨텍스트
     * @returns 계산된 값 객체
     *
     * @example
     * // 레이아웃 JSON의 computed 정의
     * {
     *   "computed": {
     *     "fullName": "{{user.firstName}} {{user.lastName}}",
     *     "isAdmin": "{{user.role === 'admin'}}",
     *     "statusClass": {
     *       "$switch": "{{status}}",
     *       "$cases": { "active": "text-green-500", "inactive": "text-gray-500" },
     *       "$default": "text-gray-400"
     *     }
     *   }
     * }
     */
    private calculateComputed(
        computed: Record<string, string | ComputedSwitchDefinition>,
        dataContext: Record<string, any>
    ): Record<string, any> {
        // 렌더·액션 경로와 같은 공용 평가기를 쓴다 — 파이프·$t·$localized·정의 순서 참조가 진입 시점에도
        // 동작하고, $switch 는 $cases 없이도($default) 평가한다. 실패 키는 undefined(종전 정책 유지).
        // @since engine-v1.74.0
        return evaluateComputedDefinitions(computed, dataContext, new DataBindingEngine(), {
            previous: dataContext._computed ?? {},
            onError: 'undefined',
            failureLog: (key, error) => logger.warn(`Failed to calculate computed value: ${key}`, error),
        });
    }

    /**
     * 초기화 액션 실행
     *
     * 레이아웃 로드 후 init_actions에 정의된 핸들러를 순차적으로 실행합니다.
     * 정적 바인딩을 지원합니다 (route, query, _global, blocking 데이터 등).
     *
     * 중요: 각 액션 실행 후 데이터 컨텍스트를 갱신하여 이전 핸들러가 설정한
     * 상태(_global, _local)를 다음 핸들러에서 참조할 수 있도록 합니다.
     *
     * @param initActions 초기화 액션 목록
     * @param dataContext 바인딩에 사용할 데이터 컨텍스트
     */
    private async executeInitActions(
        initActions: InitActionDefinition[],
        dataContext: Record<string, any> = {}
    ): Promise<void> {
        const { getActionDispatcher } = await import('./template-engine');
        const actionDispatcher = getActionDispatcher();

        if (!actionDispatcher) {
            logger.warn('ActionDispatcher not available for init_actions');
            return;
        }

        logger.log('Executing init_actions:', initActions.map(a => a.handler ?? a.actionRef));
        logger.log('Init actions dataContext:', dataContext);
        logger.log('Init actions dataContext._global:', dataContext._global);

        // 모듈/플러그인 핸들러(네임스페이스가 있는 핸들러)가 등록될 때까지 대기.
        // conditions·sequence·switch·onSuccess·actionRef 안에 있는 것까지 모은다 — 최상위만 보면 중첩된 확장
        // 핸들러가 등록 전에 실행돼 미등록 핸들러로 조용히 건너뛰어졌다. handler 없는 항목(actionRef 만)이
        // 하나라도 있으면 `a.handler.includes` 가 TypeError 로 화면 진입 자체를 실패시켰다(engine-v1.80.0).
        try {
            const moduleHandlers = this.dropInactiveExtensionHandlers(
                TemplateApp.collectNamespacedHandlers(initActions, actionDispatcher.getNamedActions?.() ?? {})
            );
            if (moduleHandlers.length > 0) {
                await this.waitForHandlers(actionDispatcher, moduleHandlers);
            }
        } catch (error) {
            logger.warn('Failed to wait for extension handlers before init_actions:', error);
        }

        // 현재 데이터 컨텍스트 (각 액션 실행 후 갱신됨)
        // 이 init 이 속한 경로 세대를 문맥에 남긴다 (engine-v1.91.1) — init 안에서 등록한 `startInterval` 이 화면 소속 타이머임을
        // 알아보고, 이 세대가 끝나면(다른 화면으로 옮기면) 스스로 멈추게 한다. init 이 await 하는 사이 경로가 바뀌어도(뒤로 가기 경합)
        // 등록 시점이 아니라 init 을 시작한 세대로 판정해야 앞 화면 타이머가 새 세대에 붙지 않는다.
        let currentDataContext: Record<string, any> = { ...dataContext, __initRouteGeneration: this.currentRouteChangeId };

        // 렌더 전 단계 표시 — 이 안에서 부른 showErrorPage 는 렌더 뒤로 미뤄진다 (isRunningPreRenderInit)
        this.preRenderInitDepth++;
        try {
            for (const initAction of initActions) {
                const label = initAction.handler ?? initAction.actionRef;
                try {
                    // init 항목을 통째로 넘긴다 — 키를 골라 담으면 sequence(actions)·switch(cases)·actionRef·
                    // errorHandling·identity_target 이 탈락했다(engine-v1.80.0). type 은 형식 값이다.
                    const actionDef = { ...initAction, type: 'click' as const } as any;

                    // 핸들러 직접 호출 (최신 데이터 컨텍스트 전달)
                    const handler = actionDispatcher.createHandler(actionDef, currentDataContext);

                    // 더미 이벤트 생성하여 핸들러 실행
                    const dummyEvent = new Event('init');
                    await handler(dummyEvent);

                    logger.log(`Init action executed: ${label}`);

                    // 액션 실행 후 데이터 컨텍스트 갱신 (다음 액션에서 최신 상태 사용)
                    // 이전 핸들러가 G7Core.state.set()으로 설정한 _global 값을 다음 핸들러가 참조할 수 있도록 함
                    const updatedGlobalState = this.globalState;
                    currentDataContext = {
                        ...currentDataContext,
                        _global: { ...updatedGlobalState },
                        _local: updatedGlobalState._local || currentDataContext._local || {},
                    };
                    logger.log(`Data context refreshed after ${label}:`, {
                        cartKey: currentDataContext._global?.cartKey,
                    });
                } catch (error) {
                    logger.error(`Failed to execute init action: ${label}`, error);
                }
            }
        } finally {
            this.preRenderInitDepth--;
        }
    }

    /**
     * 렌더 전 init_actions 실행 중인지 반환합니다.
     *
     * 이 동안에는 이 경로의 화면(`#main_content` 등)이 아직 없다. 앞 화면의 컨테이너가 DOM 에 남아 있어도 곧
     * 새 화면 렌더가 덮는다. 렌더가 만든 컨테이너를 기다리는 동작은 {@see deferUntilRendered} 로 미룬다.
     *
     * @returns 렌더 전 init 단계면 true
     * @since engine-v1.80.1
     */
    isRunningPreRenderInit(): boolean {
        return this.preRenderInitDepth > 0;
    }

    /**
     * 화면 처리 밖의 데이터 요청(다시 받기, 쿼리 갱신 재조회)에 쓸 `_global` — 정본 최신 상태 (engine-v1.95.0).
     *
     * `G7Core.state.set` 은 정본(this.globalState)을 바로 바꾸지만 화면 문맥(`currentDataContext._global`)은 다시 그린 뒤에야 바뀐다.
     * 화면 문맥에만 있는 값(layoutWarnings 등)은 남기고 정본이 이긴다.
     *
     * @returns 요청 식에 쓸 `_global`
     */
    private latestGlobalForRequest(): Record<string, any> {
        return { ...(getState().currentDataContext?._global || {}), ...this.globalState };
    }

    /**
     * 화면 처리 밖의 데이터 요청에 쓸 페이지 `_local` — 정본 B 위에 아직 반영 대기 중인 값(`__g7PendingLocalState`)만 얹는다
     * (engine-v1.95.0).
     *
     * `G7Core.state.getLocal()` 은 마지막 setLocal 사본(`__g7LastSetLocalSnapshot`)이 B 와 다르면 그 사본을 B 위에 덮는데, 그 사본은
     * 렌더에서 지워지지 않아 setLocal 뒤 사본을 지우지 않는 B 쓰기가 있으면 낡은 값이 된다. 반영 대기 값은 렌더마다 비워져 B 보다
     * 늦은 값만 담는다. 정본 B 가 없으면 화면 문맥의 `_local`.
     *
     * @returns 요청 식에 쓸 `_local`
     */
    private latestLocalForRequest(): Record<string, any> {
        const canonical = this.globalState._local;
        const base = canonical && typeof canonical === 'object' ? canonical : (getState().currentDataContext?._local || {});
        const pending = typeof window !== 'undefined' ? (window as any).__g7PendingLocalState : undefined;

        return pending && typeof pending === 'object' ? this.deepMerge(base, pending) : base;
    }

    /**
     * 현재 경로 전환 세대를 반환합니다 — 경로 전환이 시작될 때마다 1 씩 늘어난다.
     *
     * 늦게 끝나는 동작(showErrorPage 의 컨테이너 대기·오류 레이아웃 적재, 앞 화면 데이터 소스의 오류 처리)이 부른 시점의
     * 세대와 지금 세대를 비교해, 이미 다른 화면으로 옮겼으면 그 화면을 덮지 않게 한다 (7.1.1).
     *
     * @returns 경로 전환 세대
     * @since engine-v1.80.1
     */
    getRouteChangeId(): number {
        return this.currentRouteChangeId;
    }

    /**
     * 이 화면에서 그 데이터 소스 값을 이미 받았는지 — 오류 처리기 문맥 `error.refetch`(다시 받기 실패) 판정 기준.
     *
     * 받은 값(성공·fallback·마지막 값)이 있으면 참. 아직 받지 않았거나(`undefined`) 받기에 실패한 상태(`null`)면 거짓 —
     * 그때의 실패는 「처음 받기 실패」다.
     *
     * @param dataSourceId 데이터 소스 id
     * @returns 이미 받았으면 true
     * @since engine-v1.82.0
     */
    private hasReceivedOnScreen(dataSourceId: string): boolean {
        const value = this.currentFetchedData?.[dataSourceId];

        return value !== undefined && value !== null;
    }

    /**
     * 진행 중인 화면 처리를 낡은 것으로 만듭니다 — Router 가 진행 중인 이동 뒤에 새 이동을 대기열에 넣었을 때.
     *
     * 세대를 올려(다음 화면 처리 전이라도) 진행 중인 화면의 늦은 응답·성공 처리·오류 처리·렌더를 모두 버리게 하고,
     * 그 화면 처리가 기다리는 자리에서 곧바로 물러나게 한다. 다음 화면 처리가 세대를 다시 올린다.
     *
     * @return void
     * @since engine-v1.82.0
     */
    private supersedeRouteChange(): void {
        const pending = this.routeSupersede;
        if (!pending || pending.routeChangeId !== this.currentRouteChangeId) {
            return;
        }
        logger.log('Route change superseded by a queued navigation:', pending.routeChangeId);
        this.currentRouteChangeId++;
        this.routeSupersede = null;
        pending.resolve();
    }

    /**
     * 화면 처리의 긴 기다림을 새 이동과 경주시킵니다 — 새 이동에 밀리면 `'superseded'` 로 곧바로 끝난다.
     *
     * 밀린 뒤에도 원래 작업(응답 받기)은 뒤에서 끝까지 돈다. 그 결과는 세대 판정으로 버려진다.
     *
     * @param routeChangeId 이 화면 처리의 세대
     * @param work 기다릴 작업
     * @returns 작업 결과 또는 `'superseded'`
     * @since engine-v1.82.0
     */
    private async awaitUnlessSuperseded<T>(routeChangeId: number, work: Promise<T>): Promise<T | 'superseded'> {
        const pending = this.routeSupersede;
        if (!pending || pending.routeChangeId !== routeChangeId) {
            // 이미 밀렸거나 경주할 약속이 없다 — 밀렸으면 곧바로 물러난다
            if (routeChangeId !== this.currentRouteChangeId) {
                work.catch(() => undefined);
                return 'superseded';
            }
            return work;
        }
        work.catch(() => undefined);

        return Promise.race([work, pending.promise]);
    }

    /**
     * 동작을 현재 경로의 첫 렌더 뒤로 미룹니다.
     *
     * init 체인은 이 동작을 기다리지 않는다. 렌더 전에 다른 경로로 바뀌거나 경로 처리가 실패하면 실행하지 않고
     * `drop` 을 부른다(호출자가 잡아 둔 상태를 풀 수 있게).
     *
     * @param run 렌더 뒤 실행할 동작
     * @param drop 실행하지 않고 버릴 때 부를 정리 함수
     * @returns 없음
     * @since engine-v1.80.1
     */
    deferUntilRendered(run: () => Promise<void> | void, drop: () => void = () => {}): void {
        this.afterRenderTasks.push({ routeChangeId: this.currentRouteChangeId, run, drop });
    }

    /**
     * 그 경로의 렌더가 끝난 뒤 미뤄 둔 동작을 실행합니다. 다른 경로의 동작은 버립니다.
     *
     * 동작의 실패는 경로 처리로 번지지 않는다(로그만).
     *
     * @param routeChangeId 렌더를 마친 경로 요청 ID
     * @returns 미룬 동작이 모두 끝나면 이행되는 약속
     * @since engine-v1.80.1
     */
    private async flushAfterRenderTasks(routeChangeId: number): Promise<void> {
        const tasks = this.afterRenderTasks;
        this.afterRenderTasks = [];
        await Promise.all(tasks.map(async (task) => {
            if (task.routeChangeId !== routeChangeId || routeChangeId !== this.currentRouteChangeId) {
                task.drop();
                return;
            }
            try {
                await task.run();
            } catch (error) {
                logger.error('Deferred after-render action failed:', error);
            }
        }));
    }

    /**
     * 미뤄 둔 동작을 실행하지 않고 모두 버립니다 (새 경로 전환 시작·경로 처리 실패).
     *
     * @returns 없음
     * @since engine-v1.80.1
     */
    private dropAfterRenderTasks(): void {
        const tasks = this.afterRenderTasks;
        this.afterRenderTasks = [];
        tasks.forEach((task) => task.drop());
    }

    /**
     * init 항목에서 등록을 기다릴 확장 핸들러 이름을 모은다.
     *
     * 최상위 `handler` 뿐 아니라 `actions`·`params.actions`·`conditions[].then`·`cases` 값·`onSuccess`·
     * `onError`·`errorHandling` 값·`onLoad`(loadScript)·`params.callbackAction`(callExternal, @since engine-v1.83.0) 안까지,
     * `actionRef` 는 레이아웃 `named_actions` 를 따라 내려간다
     * (순환 참조는 한 번만 본다). 이름은 문자열이고 `.` 이 있으며 `{{` 가 없는 것만 — 동적 핸들러 이름은
     * 실행 시점에야 정해지므로 기다릴 수 없다. `handler` 가 없거나 문자열이 아닌 항목은 건너뛴다.
     *
     * @param actions init 항목(들)
     * @param namedActions 레이아웃 named_actions
     * @returns 중복 없는 확장 핸들러 이름 목록
     * @since engine-v1.80.0
     */
    private static collectNamespacedHandlers(
        actions: unknown,
        namedActions: Record<string, unknown>
    ): string[] {
        const found = new Set<string>();
        const visitedRefs = new Set<string>();

        const visit = (node: unknown): void => {
            if (Array.isArray(node)) {
                node.forEach(visit);
                return;
            }
            if (!node || typeof node !== 'object') {
                return;
            }
            const action = node as Record<string, any>;

            if (typeof action.handler === 'string' && action.handler.includes('.') && !action.handler.includes('{{')) {
                found.add(action.handler);
            }
            if (typeof action.actionRef === 'string' && !visitedRefs.has(action.actionRef)) {
                visitedRefs.add(action.actionRef);
                visit(namedActions[action.actionRef]);
            }

            visit(action.actions);
            visit(action.params?.actions);
            if (Array.isArray(action.conditions)) {
                action.conditions.forEach((branch: any) => visit(branch?.then));
            }
            if (action.cases && typeof action.cases === 'object') {
                Object.values(action.cases).forEach(visit);
            }
            visit(action.onSuccess);
            visit(action.onError);
            if (action.errorHandling && typeof action.errorHandling === 'object') {
                Object.values(action.errorHandling).forEach(visit);
            }
            // 엔진이 실행하는 나머지 중첩 키 — loadScript 의 onLoad, callExternal·callExternalEmbed 의 콜백 액션 (@since engine-v1.83.0)
            visit(action.onLoad);
            if (action.params?.callbackAction && typeof action.params.callbackAction === 'object') {
                visit(action.params.callbackAction);
            }
            // navigate 의 미등록 경로 대체 동작 — 객체는 통째로, 문자열은 그 이름의 핸들러로 실행된다(resolveNavigateFallback)
            const fallback = action.handler === 'navigate' ? action.params?.fallback : undefined;
            if (typeof fallback === 'string') {
                visit({ handler: fallback });
            } else if (fallback && typeof fallback === 'object') {
                visit(fallback);
            }
        };

        visit(actions);

        return [...found];
    }

    /**
     * 활성 확장도 현재 템플릿도 아닌 네임스페이스의 핸들러를 대기 목록에서 뺀다.
     *
     * 비활성·미설치 확장의 핸들러는 영원히 등록되지 않는다 — 기다리면 `waitForHandlers` 가 최대 5초를
     * 폴링하고 그동안 화면이 비어 있다(트러블슈팅 network 사례 3). 대기 대상을 분기(conditions·switch·
     * onError 등) 안까지 모으면서 실행되지 않을 분기에 적힌 선택 확장의 핸들러도 대상이 됐다(engine-v1.80.0).
     * 활성 목록(`G7Config.activeModules`·`activePlugins`)을 모르면(비었거나 없음) 걸러내지 않는다.
     *
     * @param handlerNames 기다릴 핸들러 이름 목록
     * @returns 활성 확장·현재 템플릿 네임스페이스의 핸들러만 남긴 목록
     * @since engine-v1.80.0
     */
    private dropInactiveExtensionHandlers(handlerNames: string[]): string[] {
        const config = typeof window !== 'undefined' ? (window as any).G7Config : undefined;
        const identifiers = [config?.activeModules, config?.activePlugins]
            .flatMap((list) => (Array.isArray(list) ? list : []))
            .map((meta: any) => meta?.identifier)
            .filter((identifier: unknown): identifier is string => typeof identifier === 'string');

        if (identifiers.length === 0) {
            return handlerNames;
        }

        const known = new Set([...identifiers, this.config.templateId]);
        const kept = handlerNames.filter((name) => known.has(name.slice(0, name.indexOf('.'))));

        if (kept.length !== handlerNames.length) {
            logger.log('Not waiting for handlers of inactive extensions:', handlerNames.filter((name) => !kept.includes(name)));
        }

        return kept;
    }

    /**
     * 액션 목록 자리에 온 값을 목록으로 맞춘다 — 배열은 그대로, 액션 객체 하나는 한 개짜리 목록, 그 밖은 빈 목록.
     *
     * 웹소켓 `onReceive` 는 배열일 때만 실행해 단일 객체로 적은 수신 동작이 조용히 무시됐다(engine-v1.80.0).
     *
     * @param value 액션 목록 자리의 값
     * @returns 액션 목록
     * @since engine-v1.80.0
     */
    private static toActionList(value: unknown): any[] {
        if (Array.isArray(value)) {
            return value;
        }

        return value && typeof value === 'object' ? [value] : [];
    }

    /**
     * 웹소켓 데이터 소스의 `onReceive` 동작을 순서대로 실행한다(engine-v1.33.0).
     *
     * 단일 객체도 한 개짜리 목록으로 실행한다(engine-v1.80.0). 각 동작은 `$args[0]`·`$event` 로 수신 페이로드를 읽는다.
     * 한 동작이 실패해도 다음 동작은 이어서 실행한다.
     *
     * @param sourceId 갱신 대상 데이터 소스 id (로그용)
     * @param onReceive 웹소켓 소스의 `onReceive` 원본 값(배열·객체·없음)
     * @param data 수신 페이로드
     * @returns 모든 동작 실행이 끝나면 resolve
     */
    private async runWebSocketOnReceive(sourceId: string, onReceive: unknown, data: unknown): Promise<void> {
        const onReceiveActions = TemplateApp.toActionList(onReceive);
        if (onReceiveActions.length === 0 || !(window as any).G7Core?.dispatch) {
            return;
        }

        for (const action of onReceiveActions) {
            try {
                // dispatchAction에 직접 호출하여 $args 컨텍스트 주입
                const actionDispatcher = this.getActionDispatcher?.();
                if (actionDispatcher) {
                    await actionDispatcher.dispatchAction(action, {
                        navigate: this.getRouter?.() ? (path: string, opts?: any) =>
                            this.getRouter()?.navigate(path, opts) : undefined,
                        setState: (updates: any) => this.setGlobalState(updates),
                        state: this.globalState,
                        data: { ...this.globalState, $args: [data], $event: data },
                        _isDispatchFallbackContext: true,
                    });
                }
            } catch (err) {
                logger.error(`WebSocket onReceive action failed for ${sourceId}:`, err);
            }
        }
    }

    /**
     * 핸들러가 등록될 때까지 대기
     *
     * 모듈/플러그인 핸들러는 에셋 로드 후에 등록되므로, init_actions 실행 전에 대기합니다.
     *
     * 확장 번들 로드가 이미 **실패로 확정**된 경우에는 기다리지 않고 즉시 반환한다.
     * 그 확장의 핸들러는 영원히 등록되지 않으므로, `maxWait` 만큼 폴링하는 것은 순수한
     * 낭비이며 그 시간 동안 렌더가 시작되지 않아 사용자에게는 백지로 보인다.
     * (@since engine-v1.53.0)
     *
     * @param actionDispatcher ActionDispatcher 인스턴스
     * @param handlerNames 대기할 핸들러 이름 목록
     * @param maxWait 최대 대기 시간 (ms)
     * @return Promise<void>
     */
    private async waitForHandlers(
        actionDispatcher: any,
        handlerNames: string[],
        maxWait: number = 5000
    ): Promise<void> {
        const startTime = Date.now();
        const checkInterval = 50; // 50ms마다 체크

        const allHandlersRegistered = () => {
            return handlerNames.every(name =>
                actionDispatcher.customHandlers?.has(name)
            );
        };

        // 이미 모두 등록되어 있으면 즉시 반환
        if (allHandlersRegistered()) {
            logger.log('All module handlers already registered');
            return;
        }

        // 대기 중인 핸들러를 실어올 JS 가 **실패로 확정**됐다면 그 핸들러는 영원히 오지 않는다.
        // 오지 않을 것을 기다리지 않는다 (5초 백지 제거).
        //
        // 실패 키는 두 형태다:
        //   - 병합 번들 경로: 'module' / 'plugin'  (확장 전체가 한 파일)
        //   - 개별 로딩 경로: 확장 식별자 (예: 'sirsoft-ecommerce')
        // 핸들러 이름은 `{확장식별자}.{핸들러}` 이므로, 개별 로딩 실패는 접두사로 대조한다.
        // 병합 번들이 죽으면 그 번들에 속한 확장을 여기서 알 수 없으므로 전체 포기가 맞다
        // (그 파일 하나가 통째로 없다).
        //
        // 반대로 실패를 특정 핸들러에 귀속시킬 수 없으면 **기다린다** — 무관한 확장의 실패로
        // 정상 로드 중인 확장의 핸들러 대기까지 포기하면 멀쩡한 기능이 조용히 사라진다.
        // (@since engine-v1.53.0)
        const failedAssets = getModuleAssetLoader().getFailedJsAssets();
        if (failedAssets.length > 0) {
            const bundleFailed = failedAssets.some(key => key === 'module' || key === 'plugin');
            const pending = handlerNames.filter(
                name => !actionDispatcher.customHandlers?.has(name)
            );
            const allPendingAreDead =
                pending.length > 0 &&
                pending.every(name =>
                    failedAssets.some(key => name.startsWith(`${key}.`))
                );

            if (bundleFailed || allPendingAreDead) {
                logger.warn(
                    'Extension asset load failed — not waiting for handlers that will never register:',
                    { pending, failedAssets }
                );
                return;
            }
        }

        logger.log('Waiting for module handlers:', handlerNames);

        return new Promise((resolve) => {
            const check = () => {
                if (allHandlersRegistered()) {
                    logger.log('All module handlers now registered');
                    resolve();
                    return;
                }

                if (Date.now() - startTime >= maxWait) {
                    const missing = handlerNames.filter(name =>
                        !actionDispatcher.customHandlers?.has(name)
                    );
                    logger.warn('Timeout waiting for handlers:', missing);
                    resolve(); // 타임아웃이어도 계속 진행
                    return;
                }

                setTimeout(check, checkInterval);
            };

            check();
        });
    }
}

/**
 * TemplateApp 인스턴스 생성 및 초기화 헬퍼 함수
 */
export function initTemplateApp(config: TemplateAppConfig): TemplateApp {
    const app = new TemplateApp(config);

    // WebSocket 설정이 전달된 경우 WebSocketManager에 설정
    if (config.websocket) {
        webSocketManager.configure(config.websocket);
        logger.log('WebSocket 설정 완료');
    }

    // DOMContentLoaded 이벤트에서 자동 초기화
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            app.init();
            window.__templateApp = app;
        });
    } else {
        // 이미 DOMContentLoaded가 완료된 경우 즉시 초기화
        app.init();
        window.__templateApp = app;
    }

    return app;
}

/**
 * 전역 객체에 노출 (TemplateApp 모듈 자체에서 처리)
 */
if (typeof window !== 'undefined') {
    (window as any).G7Core = (window as any).G7Core || {};

    // 직접 할당 (getter 방식은 template-engine.ts와 충돌 발생)
    (window as any).G7Core.initTemplateApp = initTemplateApp;

    // G7Core.dataSource API 노출
    // TemplateApp 인스턴스의 refetchDataSource, getDataSource 메서드에 접근
    (window as any).G7Core.dataSource = {
        /**
         * 특정 데이터 소스를 다시 fetch
         *
         * @param dataSourceId 데이터 소스 ID (예: 'modules', 'sidebar_menus')
         * @param options refetch 옵션
         *   - sync: true면 startTransition 없이 즉시 렌더링
         *   - globalStateOverride: endpoint 표현식에서 사용할 _global 상태 오버라이드 (sequence 내 setState 후 업데이트된 값 반영)
         * @returns Promise<any> fetch된 데이터 또는 undefined
         */
        refetch: async (dataSourceId: string, options?: { sync?: boolean; globalStateOverride?: Record<string, any> }): Promise<any> => {
            const app = window.__templateApp;
            if (!app) {
                logger.warn('TemplateApp not initialized (G7Core.dataSource.refetch)');
                return undefined;
            }
            return app.refetchDataSource(dataSourceId, options);
        },

        /**
         * 현재 fetch된 데이터 소스 데이터 반환
         *
         * @param dataSourceId 데이터 소스 ID
         * @returns 캐시된 데이터 또는 undefined
         */
        get: (dataSourceId: string): any => {
            const app = window.__templateApp;
            if (!app) {
                logger.warn('TemplateApp not initialized (G7Core.dataSource.get)');
                return undefined;
            }
            return app.getDataSource(dataSourceId);
        },
    };
}
