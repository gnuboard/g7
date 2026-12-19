import { AuthManager } from '../auth/AuthManager';
import { nextHistoryState } from './historyDepth';
import { createLogger } from '../utils/Logger';
import { basePrefix, stripBasePrefix, suffixed, withBasePrefix } from '../support/assetUrl';
import { isCustomRoutePath } from './CustomRouteMatcher';
import { notifyLocationReplaced } from '../template-engine/navigationLinks';
import { normalizePathname } from './normalizePathname';
import {
  consumeArmedLeaveGuardBypass,
  endLeaveApproval,
  installLeaveGuardUnloadListener,
  requestLeave,
} from './LeaveGuard';
import {
  captureBeforeLeave,
  consumePendingReturnScroll,
  installScrollMemory,
  markScrollNavigation,
  syncCommittedScrollEntry,
} from './ScrollMemory';

const logger = createLogger('Router');

/**
 * Router.navigate 옵션
 */
export interface RouterNavigateOptions {
  /** 레이아웃 이탈 가드(`meta.leave_guard`) 확인을 이번 이동에 한해 생략 (저장 성공 뒤 이동 등) @since engine-v1.82.0 */
  bypassLeaveGuard?: boolean;
  /** 호출 측 호환용 — Router 는 언제나 pushState 한다(교체는 navigate 액션의 replace 가 맡는다) */
  replace?: boolean;
  [key: string]: unknown;
}

/**
 * 지금 히스토리 항목의 위치 — Navigation API(`navigation.currentEntry.index`)가 있을 때만 안다.
 *
 * @returns 위치, 모르면 null
 */
function currentHistoryEntryIndex(): number | null {
  const index = (window as any).navigation?.currentEntry?.index;

  return typeof index === 'number' && index >= 0 ? index : null;
}

/**
 * 지금 주소(경로+쿼리+해시)
 *
 * 브라우저가 보는 주소 그대로다(하위 폴더 배치면 마운트 접두사 포함). 확정 주소 기록·popstate 복구(`pushState`)가
 * 이 값을 다시 브라우저에 넘기고, 이탈 가드는 비교 전에 양쪽 접두사를 벗긴다.
 */
function currentUrl(): string {
  // base-path:allow 브라우저 주소를 기록·복구용으로 그대로 읽는다(라우트 대조가 아니다).
  return window.location.pathname + window.location.search + window.location.hash;
}

/**
 * 라우트 메타 정보
 */
export interface RouteMeta {
  title?: string;
  [key: string]: unknown;
}

/**
 * 인증 타입
 */
export type AuthType = 'admin' | 'user';

/**
 * 라우트 인터페이스
 */
export interface Route {
  path: string;
  layout?: string;
  redirect?: string;
  endpoint?: string;
  params?: Record<string, string>;
  /** 쿼리 파라미터 (배열 쿼리 파라미터 지원: key[]=[...]) */
  query?: Record<string, string | string[]>;
  auth_required?: boolean;
  auth_type?: AuthType;
  meta?: RouteMeta;
  /**
   * 이 라우트에 필요한 활성 모듈·플러그인 식별자. 서버가 routes 응답을 만들 때 모두 활성인 라우트만 싣는다.
   * 클라이언트는 이 값을 읽지 않는다(타입 정합용).
   * @since engine-v1.84.0
   */
  requires?: { modules?: string[]; plugins?: string[] };
}

/**
 * 라우트 매칭 결과
 */
export interface RouteMatch {
  route: Route;
  params: Record<string, string>;
}

/**
 * 이벤트 핸들러 타입
 */
type EventHandler = (...args: any[]) => void;

/**
 * Router 클래스
 *
 * URL 패턴 매칭과 동적 파라미터 추출을 담당합니다.
 */
export class Router {
  private routes: Route[] = [];
  private templateIdentifier: string;
  private eventHandlers: Map<string, EventHandler[]> = new Map();
  private pendingNavigation: string | null = null;
  private isNavigating: boolean = false;
  /** 마지막으로 확정한 화면의 주소 — 이탈 가드가 popstate 를 되돌릴 때 쓴다 @since engine-v1.82.0 */
  private committedUrl: string;
  /** 마지막으로 확정한 히스토리 항목 위치(Navigation API), 모르면 null @since engine-v1.82.0 */
  private committedHistoryIndex: number | null;

  constructor(templateIdentifier: string) {
    this.templateIdentifier = templateIdentifier;
    this.committedUrl = currentUrl();
    this.committedHistoryIndex = currentHistoryEntryIndex();
    this.initPopstateListener();
    installLeaveGuardUnloadListener();
    // 뒤로/앞으로 가기·새로고침 스크롤 복원 — 브라우저 기본 복원을 끄고 항목별 위치를 기억한다 (engine-v1.85.0)
    installScrollMemory();
  }

  /**
   * 브라우저 뒤로가기/앞으로가기 이벤트 리스너 초기화
   */
  private initPopstateListener(): void {
    window.addEventListener('popstate', this.handlePopState);
  }

  /**
   * popstate 이벤트 핸들러 (화살표 함수로 this 바인딩 유지)
   *
   * popstate 는 주소가 이미 바뀐 뒤에 온다. 레이아웃 이탈 가드가 참이고 사용자가 머무르기를 고르면
   * 확정 화면의 주소를 같은 자리에서 곧바로 다시 쌓는다(`pushState`). 화면은 다시 그리지 않는다 (engine-v1.82.0)
   *
   * 이탈을 허락한 뒤 그 주소가 서버의 개발자 화면(routes/custom.php) 주소면 엔진이 그리지 않고 페이지를 다시
   * 적재해 서버가 그리게 한다 (engine-v1.92.0). `navigate` 와 같은 순서(이탈 가드 → custom 판정)다.
   * 패턴이 없으면 종전과 같다.
   */
  private handlePopState = (): void => {
    const targetIndex = currentHistoryEntryIndex();
    // 떠나는 화면의 내부 스크롤 영역 위치를 남긴다 — 창 위치는 scroll 이벤트가 이미 남겼다 (engine-v1.85.0)
    captureBeforeLeave(undefined, true);
    const bypass = consumeArmedLeaveGuardBypass();
    if (!requestLeave(currentUrl(), { bypass, fromPath: this.getCommittedUrl() })) {
      this.restoreBlockedPopState(targetIndex);

      return;
    }

    // 개발자 화면 패턴은 서버 라우트 URI 라 접두사가 없다 — 브라우저 주소의 접두사를 벗겨 대조한다.
    const poppedPath = stripBasePrefix(window.location.pathname);
    if (isCustomRoutePath(poppedPath)) {
      logger.log(`popstate to custom route — reloading: ${poppedPath}`);
      window.location.reload();
      return;
    }

    this.committedUrl = currentUrl();
    this.committedHistoryIndex = targetIndex;
    // 돌아온 항목 — 화면을 다시 그린 뒤 TemplateApp 이 기억한 위치로 되돌린다 (engine-v1.85.0)
    markScrollNavigation('pop');
    this.navigateToCurrentPath();
  };

  /**
   * 이탈 가드가 막은 popstate 를 되돌립니다 — 확정 주소를 **동기로** 다시 쌓는다.
   *
   * `history.go(차이)` 로 원래 항목에 돌아가는 방식은 쓰지 않는다. 되돌림이 비동기라 그 사이 주소가 목적지에
   * 머물고, 대기 중인 디바운스 입력의 경로 검사(`window.location.pathname`)가 머무른 화면의 입력을 「다른 경로」로
   * 보고 버린다(입력 손실 — 이 가드가 막으려는 바로 그것). 뒤로 가기를 막은 경우 기록은 [.., 목적지, 확정 화면] 이
   * 되어 다시 뒤로 가면 또 묻는다. 앞으로 가기를 막은 경우 그 뒤의 앞으로 기록은 잃는다.
   *
   * @param _targetIndex popstate 가 내려앉은 항목 위치 (진단용)
   */
  private restoreBlockedPopState(_targetIndex: number | null): void {
    // 다시 쌓은 항목도 앱 안 깊이를 이어 적는다 — navigateBack fallbackPath 판정 (engine-v1.102.0)
    // base-path:allow 확정 주소는 브라우저에서 읽은 값이라 접두사를 이미 품고 있다(currentUrl·Navigation API).
    window.history.pushState(nextHistoryState(), '', this.getCommittedUrl());
    this.committedHistoryIndex = currentHistoryEntryIndex();
    // 다시 쌓은 항목이 지금 화면이다 — 스크롤 기억도 그 항목에 이어 쓴다 (engine-v1.85.0)
    syncCommittedScrollEntry();
  }

  /**
   * 확정 화면의 주소 — Navigation API 가 있으면 그 항목의 지금 주소(그 뒤 replaceState 로 바뀐 쿼리 포함)를 쓴다.
   *
   * @returns 경로+쿼리+해시
   */
  private getCommittedUrl(): string {
    const index = this.committedHistoryIndex;
    if (index !== null) {
      try {
        const entry = (window as any).navigation?.entries?.()?.[index];
        if (typeof entry?.url === 'string') {
          const url = new URL(entry.url);
          if (url.origin === window.location.origin) {
            return url.pathname + url.search + url.hash;
          }
        }
      } catch {
        // 아래 기록값으로
      }
    }

    return this.committedUrl;
  }

  /**
   * 이벤트 핸들러 등록
   */
  on(event: string, handler: EventHandler): void {
    if (!this.eventHandlers.has(event)) {
      this.eventHandlers.set(event, []);
    }
    this.eventHandlers.get(event)!.push(handler);
  }

  /**
   * 이벤트 발생 (async 핸들러 지원)
   */
  private async emit(event: string, ...args: any[]): Promise<void> {
    const handlers = this.eventHandlers.get(event);
    if (handlers) {
      // 모든 핸들러가 완료될 때까지 대기 (async 핸들러 지원)
      await Promise.all(handlers.map(handler => handler(...args)));
    }
  }

  /**
   * API에서 라우트 목록을 로드합니다.
   *
   * @param cacheVersion - 확장 캐시 버전. 전달 시 `?v=${version}` 쿼리로 부착되어
   *   백엔드 응답 캐시(PublicTemplateController::getRoutes)의 버전 키를 일치시킵니다.
   *   미전달 시 `v=0`으로 해석되어 구 버전과 TTL 공유 — 확장 라이프사이클 직후
   *   재로드 시에는 반드시 최신 cache_version을 전달해야 합니다.
   */
  async loadRoutes(cacheVersion?: number): Promise<void> {
    try {
      const version = cacheVersion !== undefined && cacheVersion > 0 ? cacheVersion : null;
      const response = await fetch(
        suffixed(`/api/templates/${this.templateIdentifier}/routes`, 'json', version),
      );

      if (!response.ok) {
        throw new Error(`Failed to load routes: ${response.statusText}`);
      }

      const result = await response.json();

      if (!result.success) {
        throw new Error('Failed to load routes from API');
      }

      // API 응답 형태: { success: true, data: { version: "1.0.0", routes: [...] } }
      if (result.data && Array.isArray(result.data.routes)) {
        this.routes = result.data.routes;
        logger.log(`Loaded ${this.routes.length} routes${cacheVersion ? ` (v=${cacheVersion})` : ''}`);
      } else {
        throw new Error('Invalid routes data format');
      }
    } catch (error) {
      logger.error('Error loading routes:', error);
      throw error;
    }
  }

  /**
   * 라우트 목록을 직접 설정합니다 (병렬 로딩용).
   *
   * @param routes - 설정할 라우트 배열
   */
  setRoutes(routes: Route[]): void {
    this.routes = routes;
    logger.log(`Set ${this.routes.length} routes`);
  }

  /**
   * 현재 경로와 매칭되는 라우트를 찾습니다.
   *
   * @param pathname - 매칭할 URL 경로
   * @returns 매칭된 라우트와 파라미터, 없으면 null
   */
  match(pathname: string): RouteMatch | null {
    return Router.matchRoutes(this.routes, pathname);
  }

  /**
   * 라우트 목록에서 경로와 매칭되는 첫 라우트를 찾습니다 — 인스턴스(`match`)와 같은 규칙의 순수 함수.
   *
   * 라우터 인스턴스는 생성할 때 popstate 를 구독하므로, 라우터를 만들기 전(부팅 중 routes 를 받은 직후)에 현재 경로의
   * 레이아웃을 미리 정할 때 쓴다(`TemplateApp` 첫 레이아웃 미리 요청).
   *
   * @param routes - 라우트 목록
   * @param pathname - 매칭할 URL 경로 (사이트 마운트 접두사를 벗긴 값)
   * @returns 매칭된 라우트와 파라미터, 없으면 null
   * @since engine-v1.96.0
   */
  static matchRoutes(routes: Route[], pathname: string): RouteMatch | null {
    const normalizedPath = normalizePathname(pathname);

    for (const route of routes) {
      const params = Router.matchPattern(route.path, normalizedPath);

      if (params !== null) {
        return {
          route,
          params,
        };
      }
    }

    return null;
  }

  /**
   * URL 경로의 끝·연속 슬래시를 정규화합니다.
   *
   * 브라우저가 `/admin/` 처럼 끝 슬래시가 붙은 경로로 진입해도 끝 슬래시 없는
   * 라우트 패턴(언어 prefix 형태 포함)에 매칭되도록, 루트(`/`)를 제외한 나머지
   * 경로의 끝 슬래시를 제거한다. 라우트 패턴은 끝 슬래시 없는 형태로만 정의되므로
   * (routes.json 규약), 미정규화 시 `/admin/` 이 어떤 라우트에도 매칭되지 않아
   * 404 로 떨어지고 — 미인증 진입 시 로그인 리다이렉트 대신 404 가 노출된다.
   *
   * engine-v1.84.0 부터 중간의 연속 슬래시(`/board//free`)도 하나로 줄인다 — 규칙은
   * {@link normalizePathname}(서버 `RequestPath::normalize()` 와 같음, 공개#156).
   *
   * @param pathname 원본 URL 경로
   * @returns 끝·연속 슬래시가 정규화된 경로 (루트는 `/` 유지)
   * @since engine-v1.54.1
   */
  private normalizePathname(pathname: string): string {
    return normalizePathname(pathname);
  }

  /**
   * 패턴과 경로를 매칭하고 파라미터를 추출합니다.
   *
   * 지원되는 패턴:
   * - /admin - 정확한 매칭
   * - /admin/users/:id - 동적 파라미터 (:id)
   * - * /admin - 언어 prefix 지원 (/admin, /ko/admin, /en/admin)
   *
   * @param pattern - 라우트 패턴
   * @param pathname - 실제 URL 경로
   * @returns 추출된 파라미터 객체, 매칭 실패 시 null
   */
  private static matchPattern(pattern: string, pathname: string): Record<string, string> | null {
    // 파라미터 이름 추출
    const paramNames: string[] = [];

    // 패턴을 정규식으로 변환
    let regexPattern = pattern
      // :id 형태의 동적 파라미터를 캡처 그룹으로 변환
      .replace(/:([^/]+)/g, (_, paramName) => {
        paramNames.push(paramName);
        return '([^/]+)';
      });

    // 패턴 시작의 */를 optional 언어 prefix로 변환 (예: /ko, /en)
    // */admin → /admin 또는 /ko/admin 또는 /en/admin
    if (regexPattern.startsWith('*/')) {
      regexPattern = '(?:/[^/]+)?' + regexPattern.slice(1);
    }

    // 특수 문자 이스케이프
    regexPattern = regexPattern.replace(/\//g, '\\/');

    // 정규식 생성 (전체 문자열 매칭)
    const regex = new RegExp(`^${regexPattern}$`);
    const match = pathname.match(regex);

    if (!match) {
      return null;
    }

    // 파라미터 추출
    const params: Record<string, string> = {};
    paramNames.forEach((name, index) => {
      params[name] = match[index + 1];
    });

    return params;
  }

  /**
   * 현재 로드된 라우트 목록을 반환합니다.
   */
  getRoutes(): Route[] {
    return [...this.routes];
  }

  /**
   * 경로 기반 인증 타입 판단
   *
   * @param route - 라우트 정보
   * @param pathname - URL 경로
   * @returns 인증 타입
   */
  private getAuthType(route: Route, pathname: string): AuthType {
    // 1. 라우트에 명시된 경우 사용
    if (route.auth_type) {
      return route.auth_type;
    }

    // 2. 경로 기반 자동 판단
    if (pathname.startsWith('/admin')) {
      return 'admin';
    }

    return 'user';
  }

  /**
   * 현재 URL 경로를 처리하여 매칭되는 라우트를 찾고 이벤트를 발생시킵니다.
   *
   * 첫 진입·뒤로/앞으로·`navigate()` 가 모두 지나가는 단일 지점이다. 끝·연속 슬래시 주소면 먼저 주소창을
   * 정규형으로 바꾸고(`replaceState` — 히스토리 항목 수는 그대로, 쿼리·해시 보존) 이후 매칭·로그인 복귀 주소·
   * `routeChange.path` 에 정규형만 쓴다. 원본(`/x/`)이 남으면 화면 동일성 판정이 `/x` 와 다른 화면으로 본다 (engine-v1.84.0, 공개#156)
   */
  async navigateToCurrentPath(): Promise<void> {
    // 주소창 정규화는 접두사를 품은 전체 경로로 한다 — 주소창에 쓰는 값이므로 `/g7/x/` 는 `/g7/x` 가 된다.
    // base-path:allow 주소창 정규화용 원본이다 — 라우트 대조용 접두사는 아래에서 정규형에 대해 벗긴다.
    const rawPathname = window.location.pathname;
    let normalizedPathname = this.normalizePathname(rawPathname);
    // 하위 폴더 마운트 루트는 끝 슬래시 형태(`/g7/`)가 서버 정본이다 — 웹서버가 폴더 주소를
    // `/g7` → `/g7/` 로 돌려보낸다(Apache DirectorySlash). 여기서 `/g7` 로 접어 쓰면 새로고침·
    // 북마크·공유 때마다 301 이 한 번 더 난다. 그 밖의 경로는 끝 슬래시 없는 형태가 정본이다.
    const mountRoot = basePrefix();
    if (mountRoot !== '' && normalizedPathname === mountRoot) {
      normalizedPathname = mountRoot + '/';
    }
    if (normalizedPathname !== rawPathname) {
      // 정규형은 늘 `/` 하나로 시작하므로 교차 출처 주소(`//host`)가 될 수 없다
      // base-path:allow 브라우저에서 읽은 접두사 포함 주소를 슬래시만 정규화해 그대로 되쓴다(접두사를 다시 붙이면 이중이 된다).
      window.history.replaceState(window.history.state, '', normalizedPathname + window.location.search + window.location.hash);
      notifyLocationReplaced();
      this.committedUrl = currentUrl();
    }
    // 정규형에서 사이트 마운트 접두사를 벗긴다. 라우트 패턴은
    // 언제나 접두사 없이 등록되므로, 하위 폴더 배치(`/g7/board/free`)에서 벗기지
    // 않으면 어떤 패턴에도 맞지 않아 전 화면이 「없는 페이지」가 된다.
    const pathname = stripBasePrefix(normalizedPathname);
    const search = window.location.search;
    const matchResult = this.match(pathname);

    if (!matchResult) {
      logger.warn(`No route matched for path: ${pathname}`);
      // 새 화면(오류 화면)으로 넘어간다 — 이탈 승인은 여기까지 (engine-v1.82.0)
      endLeaveApproval();
      this.emit('routeNotFound', pathname);
      return;
    }

    // 리다이렉트 라우트인 경우 처리
    if (matchResult.route.redirect) {
      logger.log(`Redirecting from ${pathname} to ${matchResult.route.redirect}`);
      this.navigate(matchResult.route.redirect);
      return;
    }

    // 인증 검증
    if (matchResult.route.auth_required) {
      const authType = this.getAuthType(matchResult.route, pathname);
      const authManager = AuthManager.getInstance();

      // 이미 인증 상태가 확인된 경우 API 호출 스킵
      let isAuthenticated = authManager.isAuthenticated() && authManager.getAuthType() === authType;

      // 인증 상태가 없거나 타입이 다른 경우에만 API 호출
      // 방금(부팅 preloadAuth 등) 재시도 끝에 「확인 불가」로 끝났으면 다시 묻지 않는다 — 같은 장애에 재시도를 한 번 더 하면
      // 백지가 두 배로 길어진다. 유효 시간은 AuthManager.UNAVAILABLE_REUSE_MS (설계 확정 2026-11-08, engine-v1.95.0)
      if (!isAuthenticated && !authManager.isRecentlyUnavailable(authType)) {
        isAuthenticated = await authManager.checkAuth(authType);
      }

      // 인증 확인을 기다리는 동안 더 새 이동이 대기열에 들어왔으면 이 경로는 그리지 않는다 (engine-v1.82.0)
      if (this.isNavigating && this.pendingNavigation !== null) {
        logger.log(`Route ${pathname} superseded while checking auth`);
        return;
      }

      // 서버 일시 오류(5xx·네트워크)로 인증 여부를 알 수 없다 — 유효한 토큰을 가진 사람을 로그인 화면으로 보내지 않는다.
      // 받는 쪽(TemplateApp 의 중립 오류 화면)이 없으면 종전처럼 로그인으로 보낸다(빈 화면으로 멈추지 않게) (engine-v1.95.0)
      if (
        !isAuthenticated
        && authManager.getLastCheckStatus(authType) === 'unavailable'
        && (this.eventHandlers.get('authUnavailable')?.length ?? 0) > 0
      ) {
        // 재시도하는 사이 뒤로 가기(popstate)로 다른 주소가 이미 그려졌으면 그 위를 덮지 않는다 — popstate 는 navigate 대기열을
        // 거치지 않아 위의 대체 판정에 걸리지 않는다
        // base-path:allow 접두사를 품은 원본 주소끼리 같은지만 본다(라우트 대조가 아니다)
        if (window.location.pathname !== normalizedPathname) {
          logger.log(`Route ${pathname} left while checking auth`);
          return;
        }
        logger.warn(`Auth check unavailable for ${pathname} — not redirecting to login`);
        endLeaveApproval();
        await this.emit('authUnavailable', { path: pathname, authType });
        return;
      }

      if (!isAuthenticated) {
        const loginUrl = authManager.getLoginRedirectUrl(authType, pathname + search);
        logger.log(`Not authenticated, redirecting to: ${loginUrl}`);
        // base-path:allow getLoginRedirectUrl() 가 접두사를 붙인 값이다.
        window.location.href = loginUrl;
        return;
      }
    }

    // query 파라미터 파싱 (배열 쿼리 파라미터 지원)
    const queryParams = new URLSearchParams(search);
    const query: Record<string, string | string[]> = {};

    // 모든 키를 순회하며 배열 값 처리
    for (const key of queryParams.keys()) {
      // 이미 처리된 키는 스킵
      if (key in query) continue;

      const values = queryParams.getAll(key);
      if (values.length > 1) {
        // 여러 값이 있으면 배열로 저장
        query[key] = values;
      } else if (values.length === 1) {
        // key[]로 끝나면 단일 값도 배열로 저장 (일관성 유지)
        if (key.endsWith('[]')) {
          query[key] = values;
        } else {
          query[key] = values[0];
        }
      }
    }

    // 라우트 변경 이벤트 발생 (핸들러가 완료될 때까지 대기)
    try {
      await this.emit('routeChange', {
        path: pathname,
        layout: matchResult.route.layout,
        endpoint: matchResult.route.endpoint,
        params: { ...(matchResult.route.params || {}), ...matchResult.params },
        query,
        auth_required: matchResult.route.auth_required,
        auth_type: matchResult.route.auth_type,
        meta: matchResult.route.meta,
      });
    } finally {
      // 새 화면이 그려졌다 — 다음 이탈부터 그 화면의 가드로 다시 묻는다 (engine-v1.82.0)
      endLeaveApproval();
    }
  }

  /**
   * 지정된 경로로 이동합니다.
   *
   * 동시에 여러 navigate 호출이 발생할 경우, 마지막 요청만 처리합니다.
   * 이전 navigate가 진행 중이면 `navigationSuperseded` 를 알려 그 화면 처리를 멈추게 하고(engine-v1.82.0),
   * 그 처리가 물러나는 대로 최신 경로로 이동합니다.
   *
   * 지금 화면 레이아웃이 `meta.leave_guard` 를 선언했고 그 식이 참이면 주소를 바꾸기 **전에** 확인을 묻고,
   * 머무르기를 고르면 아무것도 하지 않는다(pushState·routeChange 0). 같은 경로(쿼리·해시만 다름)는 묻지 않는다.
   *
   * @param path - 이동할 경로 (예: '/admin/dashboard')
   * @param options - `bypassLeaveGuard: true` 면 이탈 확인 생략 (engine-v1.82.0)
   * @returns 이동을 시작(또는 대기열에 넣음)했으면 true, 이탈 가드에서 머무르기를 골랐으면 false (engine-v1.82.0 — 종전 void)
   */
  navigate(path: string, options?: RouterNavigateOptions): boolean {
    // 이탈 가드 — 대기열에 넣기 전에도 판정한다 (engine-v1.82.0)
    if (!requestLeave(path, { bypass: options?.bypassLeaveGuard === true })) {
      logger.log(`Navigation to ${path} cancelled by leave guard`);
      return false;
    }

    // 떠나는 화면의 위치와, 이동 액션이 맡긴 돌아올 때 동작(`returnScroll`)을 그 항목에 남긴다 (engine-v1.85.0)
    captureBeforeLeave(consumePendingReturnScroll());

    // 이미 navigate가 진행 중이면 대기열에 추가
    if (this.isNavigating) {
      this.pendingNavigation = path;
      // 진행 중인 이동은 이제 낡았다 — 구독자(TemplateApp)가 그 화면 처리를 멈추게 알린다 (engine-v1.82.0).
      // 종전에는 앞 이동을 끝까지(앞 화면 데이터 응답·렌더·progressive 받기까지) 마친 뒤에야 이 이동을 시작해,
      // 사용자가 이미 떠난 화면(글 수정)이 그려지고 늦은 응답이 들어간 뒤 새 화면(새 글)으로 넘어갔다.
      void this.emit('navigationSuperseded', path);
      return true;
    }

    this.executeNavigation(path);

    return true;
  }

  /**
   * 실제 navigate 실행
   */
  private async executeNavigation(path: string): Promise<void> {
    // 서버의 개발자 화면(routes/custom.php) 주소는 엔진이 그리지 않는다 — 전체 페이지 이동으로 서버에 넘긴다
    // (engine-v1.92.0). `pushState` 하지 않으므로 히스토리·대기열·라우트 이벤트에 아무 흔적도 남기지 않는다.
    if (isCustomRoutePath(path)) {
      logger.log(`navigate to custom route — full page load: ${path}`);
      this.pendingNavigation = null;
      // 이동 경로는 앱 기준(접두사 없음)이다 — 브라우저가 그대로 여는 주소라 마운트 접두사를 붙인다.
      window.location.assign(withBasePrefix(path));
      return;
    }

    this.isNavigating = true;
    this.pendingNavigation = null;

    try {
      // URL 변경 (브라우저 히스토리에 추가). 히스토리에 실리는 값은 **브라우저가
      // 보는 주소**이므로 접두사를 붙인다 — 붙이지 않으면 하위 폴더 배치에서 주소창이
      // 사이트 밖을 가리키게 되고, 그 상태로 새로고침하면 설치 밖으로 나간다.
      // state 에 앱 안 깊이를 적는다 — 바로 연 화면의 「뒤로」가 사이트 밖으로 나가지 않게 navigateBack fallbackPath 이 읽는다 (engine-v1.102.0)
      window.history.pushState(nextHistoryState(), '', withBasePrefix(path));
      // 새 항목 — 복원하지 않는다(도착 위치는 navigate 액션의 `scroll` 이 정한다) (engine-v1.85.0)
      markScrollNavigation('push');
      // 같은 레이아웃으로 쿼리만 바뀌는 이동에서도 `:mergeQuery` 링크가 새 주소로 다시 그려지게 알린다 (engine-v1.82.1)
      notifyLocationReplaced();
      this.committedUrl = currentUrl();
      this.committedHistoryIndex = currentHistoryEntryIndex();

      // 라우트 매칭 및 렌더링 (완료까지 대기)
      await this.navigateToCurrentPath();
    } catch (error) {
      // 화면을 바꾸지 못했다 — 이탈 승인을 남겨 두면 지금 화면의 가드가 꺼진 채 남는다 (engine-v1.82.0)
      endLeaveApproval();
      throw error;
    } finally {
      this.isNavigating = false;

      // 대기 중인 navigate가 있으면 실행
      if (this.pendingNavigation) {
        const nextPath = this.pendingNavigation;
        this.executeNavigation(nextPath);
      }
    }
  }
}
