/**
 * useEditorTemplateAssets.ts — 편집 대상 템플릿의 자산 부트로더
 *
 * 편집기 진입 시 호스트 페이지(`/admin/...`)에는 호스트 템플릿의 ComponentRegistry/
 * TranslationEngine 만 로드되어 있다. 편집 대상 템플릿(예: `sirsoft-basic`)을
 * 캔버스에 렌더하려면 그 템플릿의 IIFE 번들 + lang dictionary 를 동적으로
 * 로드해 격리 인스턴스에 등록해야 한다.
 *
 * 본 hook 은:
 *  1. `/api/admin/templates/{identifier}/editor-assets` 로 IIFE/CSS URL 조회
 *  2. <script>/<link> 동적 주입 (이미 로드된 자산은 중복 주입 회피)
 *  3. 격리 ComponentRegistry 인스턴스 생성 + `loadComponents()` 호출
 *  4. 독립 TranslationEngine 인스턴스 생성 + `loadTranslations()` 호출
 *
 * 반환값:
 *  - `componentRegistry` / `translationEngine` — PreviewCanvas 가 DynamicRenderer
 *    에 주입하는 격리 인스턴스
 *  - `isReady` — 모든 자산 로드 완료 여부
 *  - `error` — 로드 실패 메시지
 *
 * @since engine-v1.50.0
 */

import { useEffect, useState } from 'react';
import { ComponentRegistry } from '../../ComponentRegistry';
import { TranslationEngine } from '../../TranslationEngine';
import {
  buildEditorAccessError,
  buildNetworkError,
  isEditorAccessError,
  type EditorAccessError,
} from '../types/editorErrors';
import { reseedPendingIntoEngine } from './pendingCustomTranslations';
import { withBasePrefix } from '../../../support/assetUrl';
import { fetchEditorTemplateConfig } from '../../../support/adminEditorAsset';
import { isAllowedScriptSrc, getTrustedScriptHosts } from '../../../support/scriptSrcPolicy';
import { has as hasRules, setRules } from '../../../style/RuntimeStyleSheet';
import { createLogger } from '../../../utils/Logger';

const logger = createLogger('useEditorTemplateAssets');

/**
 * 편집기 CSS 자산의 런타임 시트 키(표식 요소의 id).
 *
 * @param href CSS URL
 * @returns 규칙 묶음 키
 */
export function editorAssetStyleKey(href: string): string {
  return `g7le-asset:${href}`;
}

export interface EditorTemplateAssetsState {
  componentRegistry: ComponentRegistry | null;
  translationEngine: TranslationEngine | null;
  isReady: boolean;
  /** 자산 로드 실패 (null = 정상) — AccessErrorPanel 이 구조화 분기 렌더 */
  error: EditorAccessError | null;
}

interface EditorAssetsManifest {
  identifier: string;
  js: string[];
  css: string[];
  manifest_present: boolean;
}

/**
 * 전역 `window` 에 대상 IIFE 번들 변수가 노출됐는지 확인.
 * ComponentRegistry.loadComponentBundle 의 동작과 동일한 변수명 규칙.
 */
function getGlobalVarName(templateId: string): string {
  return templateId
    .split(/[-_]/)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1).toLowerCase())
    .join('');
}

/**
 * 자산 매니페스트 fetch — admin 권한 가드 통과 필요.
 *
 * 실패 시 호출자가 status 별 분기 처리 가능하도록 EditorAccessError 를 throw.
 */
async function fetchEditorAssets(identifier: string): Promise<EditorAssetsManifest> {
  const token =
    typeof window !== 'undefined' ? window.localStorage?.getItem('auth_token') : null;
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }
  const response = await fetch(
    withBasePrefix(`/api/admin/templates/${encodeURIComponent(identifier)}/editor-assets`),
    { headers, credentials: 'same-origin' },
  );
  if (!response.ok) {
    const body = await response.json().catch(() => null);
    // throw 한 객체를 catch 블록이 그대로 setState 한다 (kind/status/메시지 보존).
    throw buildEditorAccessError(response.status, body, 'assets');
  }
  const body = await response.json();
  return (body.data || body) as EditorAssetsManifest;
}

/**
 * 편집 대상 템플릿의 최신 `cache_version` 을 config.json(비캐시)에서 읽는다.
 *
 * `serveLanguage` 는 `template.language.{id}.{locale}.v{cacheVersion}` 키로 HTTP 캐시되므로,
 * 독립 TranslationEngine 이 버전 없이 `lang/{locale}.json` 을 fetch 하면 신규 다국어 키가
 * 누락된 옛 스냅샷을 받는다. config.json 은 비캐시라 항상 최신 버전을 노출한다 —
 * 그 버전을 엔진에 주입해 신선한 lang 을 받게 한다. 조회 실패 시 0(버전 없음 — 기존 동작).
 *
 * 꺼진 템플릿은 공개 config 경로가 404 라 `fetchEditorTemplateConfig` 가 관리자 경로로 폴백한다
 * (공개 #167 — 폴백이 없을 때 꺼진 템플릿 편집기에서 방금 만든 문구 키가 안 보였다).
 *
 * @param identifier 편집 대상 템플릿 식별자
 * @return 최신 cache_version (실패 시 0)
 */
async function fetchLatestCacheVersion(identifier: string): Promise<number> {
  const cfg = await fetchEditorTemplateConfig(identifier);
  const v = cfg?.cache_version;

  return typeof v === 'number' && v > 0 ? v : 0;
}

/**
 * <script src="..."> 를 head 에 주입하고 로드 완료를 기다린다.
 * 이미 같은 src 가 등록되어 있으면 그 기존 태그를 재사용.
 */
function injectScript(src: string): Promise<void> {
  return new Promise((resolve, reject) => {
    if (typeof document === 'undefined') {
      reject(new Error('document undefined'));
      return;
    }
    // 출처 게이트 — 이 src 는 서버 응답(editor-assets manifest)이 지시하는 값이고,
    // 붙는 자리는 관리자 document 다. 확장 자산 재로드(reloadModuleHandlers)·프리뷰 캔버스와
    // 같은 판정을 받는다. 정상 템플릿 자산 URL 은 전부 `/api/...` same-origin 이다.
    if (!isAllowedScriptSrc(src, getTrustedScriptHosts())) {
      reject(
        new Error(
          `Blocked untrusted script src (same-origin path or declared trusted host required): ${src}`,
        ),
      );
      return;
    }
    const existing = document.querySelector(`script[data-g7le-asset="${src}"]`);
    if (existing) {
      // 이미 로드된 상태로 간주 (실패한 경우라도 재시도는 페이지 새로고침으로)
      resolve();
      return;
    }
    const script = document.createElement('script');
    script.src = src;
    script.async = false;
    script.setAttribute('data-g7le-asset', src);
    script.addEventListener('load', () => resolve());
    script.addEventListener('error', () => reject(new Error(`script load failed: ${src}`)));
    document.head.appendChild(script);
  });
}

/**
 * 편집기 CSS 주입. 권한 가드된 admin 엔드포인트(`/api/admin/...`)는 `<link>` 태그가
 * Authorization 헤더를 못 실어 401/리다이렉트(500)로 떨어지므로, Bearer 토큰을 실은
 * fetch 로 텍스트를 받아 런타임 시트로 붙인다(다크 격리 CSS 가
 * 편집 권한 가드 엔드포인트로 이동). `<style>` 요소를 만들지 않는다 — 엄격한 스타일
 * 정책(`style-src 'self'`)에서도 적용되게 `RuntimeStyleSheet`(키 `g7le-asset:{href}`)를 쓴다.
 * 공개 자산(`/api/templates/assets/...`)이나 외부 URL 은 종전대로 `<link>` 로 주입(인증 불필요).
 *
 * @param href CSS URL
 */
async function injectStylesheet(href: string): Promise<void> {
  if (typeof document === 'undefined') return;
  const key = editorAssetStyleKey(href);
  if (hasRules(key)) return;
  for (const link of Array.from(document.querySelectorAll('link[data-g7le-asset]'))) {
    if (link.getAttribute('data-g7le-asset') === href) return;
  }

  // 권한 가드된 admin CSS 엔드포인트는 Bearer fetch → 런타임 시트
  const isGuardedAdminCss = href.includes('/api/admin/');
  if (isGuardedAdminCss) {
    try {
      const token =
        typeof window !== 'undefined' ? window.localStorage?.getItem('auth_token') : null;
      const headers: Record<string, string> = { Accept: 'text/css' };
      if (token) headers.Authorization = `Bearer ${token}`;
      const res = await fetch(withBasePrefix(href), { headers, credentials: 'same-origin' });
      if (res.ok) {
        const css = await res.text();
        // 생성형 시트의 replaceSync 는 @import 를 무시한다 — 조용히 빠지지 않게 알린다
        if (/@import\b/i.test(css)) {
          logger.warn(`[g7le] 편집기 CSS 의 @import 는 적용되지 않습니다: ${href}`);
        }
        setRules(key, css, { markerAttrs: { 'data-g7le-asset': href } });
        return;
      }
      // 실패 시 <link> 폴백(공개 변종이 가능하면 동작)
    } catch {
      // 네트워크 실패 → <link> 폴백
    }
  }

  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = href;
  link.setAttribute('data-g7le-asset', href);
  document.head.appendChild(link);
}

/**
 * 대상 템플릿의 자산을 격리 인스턴스에 부트스트랩.
 *
 * @param templateIdentifier 편집 대상 템플릿 식별자
 * @param locale 컨텐츠 로케일 (lang dictionary)
 * @param templateType admin 또는 user (Phase 1 의 셸은 user 가 기본 — admin 편집 시 변경 가능)
 */
export function useEditorTemplateAssets(
  templateIdentifier: string,
  locale: string,
  templateType: 'admin' | 'user' = 'user',
): EditorTemplateAssetsState {
  const [state, setState] = useState<EditorTemplateAssetsState>({
    componentRegistry: null,
    translationEngine: null,
    isReady: false,
    error: null,
  });

  useEffect(() => {
    let cancelled = false;
    (async () => {
      setState((prev) => ({ ...prev, isReady: false, error: null }));

      try {
        // 1. 자산 매니페스트 fetch
        const manifest = await fetchEditorAssets(templateIdentifier);
        if (cancelled) return;

        // 2. CSS 주입 — 권한 가드된 admin CSS 는 Bearer fetch→런타임 시트(다크 격리),
        //    공개/외부 URL 은 <link>. 가드 CSS fetch 가 캔버스 다크 스타일을 좌우하므로 await.
        for (const href of manifest.css ?? []) {
          await injectStylesheet(href);
          if (cancelled) return;
        }

        // 3. IIFE 번들 주입 — 이미 호스트 페이지가 같은 템플릿을 로드한 경우
        //    (예: admin 화면이 같은 admin 템플릿을 편집할 때) 전역 변수가 이미
        //    있으므로 추가 주입 없이 통과.
        const globalVarName = getGlobalVarName(templateIdentifier);
        const alreadyLoaded =
          typeof window !== 'undefined' && typeof (window as any)[globalVarName] === 'object';
        if (!alreadyLoaded) {
          for (const src of manifest.js ?? []) {
            await injectScript(src);
            if (cancelled) return;
          }
        }

        // 4. 격리 ComponentRegistry 인스턴스 + loadComponents
        //
        // 서버가 번들 주소를 **아예 내지 않았으면**(꺼 둔 템플릿 — 공개 #167 묶음 D3) 전역
        // 변수는 설계상 없다. 그 경우까지 `BUNDLE_NOT_LOADED` 로 던지게 두면 캔버스 대신
        // 「네트워크 연결을 확인해 주세요」 오류 패널이 떠 편집이 통째로 막혔다(실측
        // 2026-12-03: 꺼진 템플릿 `g7le-access-error` 실재·캔버스 부재 ↔ 켜진 템플릿 캔버스
        // 835요소). 골격·화면 목록·속성·문구는 관리자 경로로 이미 오므로, 매니페스트만으로
        // 끝내고 그 템플릿 부품만 비운다 — 「부품의 실제 모양은 켠 뒤에 보인다」가 그 화면의
        // 계약이다.
        //
        // **주소가 왔는데 주입이 실패한 경우에는 켜지 않는다** — 그때는 종전대로 오류를 올려야
        // 원인이 드러난다. 그래서 판정 근거를 「주입을 시도했는가」로 둔다.
        // (@since engine-v1.99.5)
        const bundleAddressed = alreadyLoaded || (manifest.js ?? []).length > 0;

        const componentRegistry = ComponentRegistry.createIsolatedInstance();
        await componentRegistry.loadComponents(templateIdentifier, templateType, 0, {
          adminFallback: true,
          allowMissingBundle: !bundleAddressed,
        });
        if (cancelled) return;

        // 4-1. 확장이 제공한 컴포넌트를 이 인스턴스에도 반영.
        //
        // 확장 IIFE 는 호스트 페이지 부팅 때 한 번 실행되며 그때 싱글톤에만 등록한다. 이
        // 격리 인스턴스는 그보다 나중에 만들어지므로, 부르지 않으면 확장 컴포넌트를 쓰는
        // 노드가 캔버스에서 조용히 사라진다(미발견 컴포넌트는 null 렌더).
        //
        // 판본 선택이 호스트와 갈릴 수 있다는 점이 이 호출의 요점이다 — admin 템플릿을 띄운
        // 채 user 템플릿을 편집하면 호스트는 기본 판본을, 캔버스는 user 전용 판본을 써야
        // 한다. 그래서 싱글톤의 결과를 복사하지 않고 선언에서 다시 고른다.
        //
        // loadComponents 뒤에 두는 이유: 템플릿의 오버라이드 선언을 먼저 알아야 확장의
        // 원본이 그것을 되덮지 않는다.
        componentRegistry.applyExtensionComponents();

        // 5. 독립 TranslationEngine 인스턴스 + loadTranslations
        //
        // 캐시 버전 동기 — 독립 엔진은 cacheVersion 기본값 0 이라
        // `loadTranslations` 가 버전 파라미터 없이 `lang/{locale}.json` 을 fetch 한다.
        // 서버 `serveLanguage` 는 `template.language.{id}.{locale}.v{cacheVersion}` 키로
        // HTTP 캐시하므로, 버전 없는(또는 stale 버전) 요청은 **신규 다국어 키가 누락된
        // 옛 스냅샷**을 받는다(편집기 진입 초기 로드 경로엔 cacheVersion 주입이 없어
        // editor-spec 라벨/formErrors 의 신규 `editor.*` 키가 raw 로 표시되던 결함).
        // config.json(비캐시)이 노출하는 최신 cache_version 을 읽어 fetch 전에 주입한다.
        // (useInlineEdit.bustTranslationCache 와 동일 SSoT — 초기 로드로 확장 적용.)
        const cacheVersion = await fetchLatestCacheVersion(templateIdentifier);
        if (cancelled) return;
        const translationEngine = new TranslationEngine({ defaultLocale: locale });
        if (cacheVersion > 0) translationEngine.setCacheVersion(cacheVersion);
        await translationEngine.loadTranslations(templateIdentifier, locale, '/api', false, { adminFallback: true });
        if (cancelled) return;
        // 콘텐츠 언어 전환으로 사전을 새로 로드하면 저장-지연 버퍼(pending)로 seed 했던 키 값이
        // 서버 스냅샷으로 덮어써진다. 버퍼를 다시 주입해 레이아웃 [저장] 전에도 전 로케일에서
        // 새 키 값(`{pN}`)이 캔버스에 반영되게 한다.
        reseedPendingIntoEngine(translationEngine, templateIdentifier);

        // 5-b. 호스트 TranslationEngine 싱글톤에도 대상 템플릿 사전을 누적 로드 —
        //      DynamicRenderer 의 `resolveTranslationsDeep` 가 호스트 엔진 인스턴스
        //      (`TranslationEngine.getInstance()`)를 통해 `$t:board.write` 같은
        //      표현식 결과 토큰을 해석할 수 있도록 보장. 일반 사이트 렌더 시 호스트
        //      엔진은 자기 템플릿(admin) 사전만 가지므로 편집 대상 사전이 누적되어도
        //      cacheKey(`{templateId}:{locale}`)가 분리되어 호스트 admin 사전 조회에
        //  영향 없음. (라우트 10/12 글쓰기/글 수정 h1
        //      "board.write" raw 키 노출 결함 수정)
        try {
          const hostEngine = TranslationEngine.getInstance();
          // 호스트 엔진도 동일 최신 버전으로 — TemplateApp 초기화 시점의 버전이 stale 일 수
          // 있어(편집기 진입 후 키 추가), 누적 로드 전에 최신 버전을 보장한다.
          if (cacheVersion > hostEngine.getCacheVersion()) {
            hostEngine.setCacheVersion(cacheVersion);
          }
          await hostEngine.loadTranslations(templateIdentifier, locale, '/api', false, { adminFallback: true });
          // 호스트 싱글톤(DynamicRenderer 가 $t: 토큰 해석에 사용)에도 pending 재주입 — 격리 엔진과
          // 동일하게 언어 전환 후 저장 전 키 값을 라이브 반영.
          reseedPendingIntoEngine(hostEngine, templateIdentifier);
        } catch {
          // 호스트 엔진 사전 누적 실패는 격리 인스턴스만으로 폴백
        }
        if (cancelled) return;

        setState({
          componentRegistry,
          translationEngine,
          isReady: true,
          error: null,
        });
      } catch (err: unknown) {
        if (cancelled) return;
        // fetchEditorAssets 가 throw 한 EditorAccessError 는 그대로 전달.
        // 그 외(스크립트 로드 실패, ComponentRegistry/TranslationEngine 예외) 는
        // network 종류로 wrap — kind 별 안내 문구를 분기할 수 있도록 보장.
        const error: EditorAccessError =
          isEditorAccessError(err) ? err : buildNetworkError(err, 'assets');
        setState({
          componentRegistry: null,
          translationEngine: null,
          isReady: false,
          error,
        });
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [templateIdentifier, locale, templateType]);

  return state;
}
