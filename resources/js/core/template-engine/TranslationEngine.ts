/**
 * TranslationEngine.ts
 *
 * G7 템플릿 엔진의 다국어 번역 처리 엔진
 *
 * 주요 기능:
 * - $t:key 문법 파싱 및 번역 텍스트 치환
 * - 파라미터 치환 (파이프 방식, 객체 방식)
 * - 다국어 파일 로드 및 캐싱
 * - 폴백 규칙 (ko → en → 키 자체)
 *
 * @module TranslationEngine
 */

import { createLogger } from '../utils/Logger';
import { suffixed, extStaticUrl } from '../support/assetUrl';
import { fetchStaticFirst } from '../support/fetchStaticFirst';
import { fetchAdminEditorJson } from '../support/adminEditorAsset';
// 순환 import (DataBindingEngine → TranslationEngine → DataBindingEngine) 이지만
// 양쪽 모두 모듈 평가 시점이 아니라 메서드 실행 시점에만 서로를 참조하므로
// live binding 이 채워진 뒤에 사용된다.
import { dataBindingEngine } from './DataBindingEngine';
import { hasPipes } from './PipeRegistry';
import { isLiteralExpression } from './BindingShape';
import {
  extractTranslationParamValues,
  hasTranslationParamMarker,
  restoreTranslationParamValues,
} from './translationParamValues';

const logger = createLogger('TranslationEngine');

/**
 * replaceParams 파라미터 키별 정규식 쌍(`{{key}}`, `{key}`) 캐시 — 종전에는 파라미터마다 매 호출 새로 만들었다.
 *
 * - 키를 정규식 이스케이프하지 않는 현행 동작을 그대로 둔다(`a.b` 의 `.` 은 임의 문자).
 * - `new RegExp` 가 던지는 키(`(x` 등)는 캐시에 넣지 않아 호출마다 현행과 같은 예외가 난다.
 * - `String.prototype.replace` 는 g 정규식의 lastIndex 를 시작 시 0 으로 맞추므로 재사용해도 안전하다.
 *   캐시한 정규식을 test/exec 로 쓰면 lastIndex 가 남으니 replace 전용으로만 쓴다.
 *
 * @since engine-v1.74.0
 */
export const REPLACE_PARAMS_REGEX_CACHE_LIMIT = 500;

/** separateTrailingText 의 trailing 판정 — non-global match 전용이라 상수로 공유해도 상태가 남지 않는다 */
const TRAILING_TEXT_PATTERN = /(\s+[^\p{L}\w=|&\s][^\p{L}\w=]*\s*)$/u;
const replaceParamRegexCache = new Map<string, readonly [RegExp, RegExp]>();
let replaceParamRegexHits = 0;
let replaceParamRegexMisses = 0;

function getReplaceParamPatterns(key: string): readonly [RegExp, RegExp] {
  const cached = replaceParamRegexCache.get(key);
  if (cached) {
    replaceParamRegexHits++;
    return cached;
  }
  replaceParamRegexMisses++;
  const pair = [new RegExp(`\\{\\{${key}\\}\\}`, 'g'), new RegExp(`\\{${key}\\}`, 'g')] as const;
  if (replaceParamRegexCache.size >= REPLACE_PARAMS_REGEX_CACHE_LIMIT) {
    const oldest = replaceParamRegexCache.keys().next().value;
    if (oldest !== undefined) replaceParamRegexCache.delete(oldest);
  }
  replaceParamRegexCache.set(key, pair);
  return pair;
}

/**
 * replaceParams 정규식 캐시 통계(진단용).
 *
 * @return 적중·미스 횟수와 현재 크기
 */
export function getReplaceParamsRegexCacheStats(): { hits: number; misses: number; size: number } {
  return { hits: replaceParamRegexHits, misses: replaceParamRegexMisses, size: replaceParamRegexCache.size };
}

/**
 * 테스트 간 상태 누수를 막기 위해 캐시와 통계를 비운다.
 *
 * @return void
 */
export function __resetReplaceParamsRegexCacheForTests(): void {
  replaceParamRegexCache.clear();
  replaceParamRegexHits = 0;
  replaceParamRegexMisses = 0;
}

/** 로케일별 Intl.PluralRules 캐시 — 번역마다 새로 만들지 않는다 */
const pluralRulesCache = new Map<string, Intl.PluralRules | null>();

/**
 * 해석된 번역 인자에서 복수형 선택용 수(`count`)를 꺼냅니다.
 *
 * 숫자 표기(`1`·`-2`·`1.5`)만 수로 본다. 빈 값·천 단위 구분 기호가 든 값(`1,000`)·글자는 수가 아니라서
 * 복수형 선택을 하지 않는다(기본 키 = other 꼴이 그대로 나온다).
 *
 * @param params 해석된 번역 인자
 * @return 수, 수가 아니면 undefined
 * @since engine-v1.78.7
 */
function pluralCount(params: TranslationParams): number | undefined {
  if (!Object.prototype.hasOwnProperty.call(params, 'count')) return undefined;
  const raw = params.count;
  if (typeof raw === 'number') return Number.isFinite(raw) ? raw : undefined;
  const text = String(raw).trim();
  return /^-?\d+(\.\d+)?$/.test(text) ? Number(text) : undefined;
}

/**
 * 인자 객체를 번역 인자로 바꿉니다.
 *
 * 수는 그대로(복수형 선택용), 비어 있는 값(null·undefined)은 빈 글자, 나머지는 글자로 바꾼다 — 문자열 인자의
 * `{{식}}` 이 빈 값일 때 빈 글자가 되는 것과 같다.
 *
 * @param input 인자 객체
 * @return 번역 인자
 * @since engine-v1.80.1
 */
function toTranslationParams(input: Record<string, unknown>): TranslationParams {
  const params: TranslationParams = {};
  for (const [name, value] of Object.entries(input)) {
    params[name] = typeof value === 'number' ? value : value == null ? '' : String(value);
  }
  return params;
}

/** replaceParams 1차 치환 자리 표식 — 번역 문구·인자 값에 나오지 않는 NUL 로 감싼다 */
const REPLACE_PARAMS_SLOT_PATTERN = /\u0000(\d+)\u0000/g;

/**
 * 로케일의 복수 범주(CLDR: zero·one·two·few·many·other)를 구합니다.
 *
 * 로케일을 모르거나 Intl.PluralRules 가 없으면 other(기본 키)로 본다.
 *
 * @param locale 사전 로케일
 * @param count 수
 * @return 복수 범주
 * @since engine-v1.78.7
 */
function pluralCategory(locale: string, count: number): string {
  let rules = pluralRulesCache.get(locale);
  if (rules === undefined) {
    try {
      rules = typeof Intl !== 'undefined' && typeof Intl.PluralRules === 'function'
        ? new Intl.PluralRules(locale)
        : null;
    } catch {
      rules = null;
    }
    pluralRulesCache.set(locale, rules);
  }
  return rules ? rules.select(count) : 'other';
}

// ============================================================================
// 타입 정의
// ============================================================================

/**
 * 다국어 번역 딕셔너리
 */
export interface TranslationDictionary {
  [key: string]: string | TranslationDictionary;
}

/**
 * 번역 파라미터
 */
export interface TranslationParams {
  [key: string]: string | number;
}

/**
 * 번역 옵션
 */
export interface TranslationOptions {
  /** 기본 로케일 (기본값: 'ko') */
  defaultLocale?: string;
  /** 폴백 로케일 (기본값: 'en') */
  fallbackLocale?: string;
  /** 캐시 만료 시간 (밀리초, 기본값: 300000 = 5분) */
  cacheTTL?: number;
}

/**
 * 문자열 번역 해석 옵션
 *
 * @since engine-v1.103.0
 */
export interface ResolveTranslationsOptions {
  /** 계산해도 되는 인자 식(`{{…}}`) 목록 — 레이아웃 원문에서 모은다(`collectParamSources`). 없으면 어떤 식도 계산하지 않는다 */
  paramSources?: ReadonlySet<string>;
}

/**
 * 캐시 엔트리
 */
interface CacheEntry {
  data: TranslationDictionary;
  timestamp: number;
}

/**
 * 번역 컨텍스트
 */
export interface TranslationContext {
  /** 템플릿 ID */
  templateId: string;
  /** 현재 로케일 */
  locale: string;
  /** API 베이스 URL */
  apiBaseUrl?: string;
}

/**
 * 번역 에러 클래스
 */
export class TranslationError extends Error {
  constructor(
    message: string,
    public key?: string,
    public locale?: string
  ) {
    super(message);
    this.name = 'TranslationError';
  }
}

// ============================================================================
// TranslationEngine 클래스
// ============================================================================

/**
 * 다국어 번역 처리 엔진 (싱글톤)
 *
 * 로케일 변경 시에도 이미 로드된 번역을 재사용합니다.
 *
 * @example
 * const engine = TranslationEngine.getInstance();
 * await engine.loadTranslations('template-1', 'ko');
 * const text = engine.translate('$t:dashboard.title'); // "대시보드"
 */
export class TranslationEngine {
  /** 싱글톤 인스턴스 */
  private static instance: TranslationEngine | null = null;

  /**
   * 번역 문법 패턴: $t:key, $t:defer:key, 또는 $t:key|param=value (공백 포함 값 지원).
   *
   * `defer:` prefix 는 인라인 형태(`{{id}} — $t:defer:key|...`) 에서도 흡수되어야 하므로
   * 키 그룹 앞에 옵셔널 매칭을 둔다 — 키 문자 클래스 [a-zA-Z0-9._-] 가 콜론을 미포함하여
   * 과거 `$t:defer` 만 매칭되고 나머지가 raw 로 남던 회귀 차단.
   */
  private static readonly TRANSLATION_PATTERN = /\$t:(?:defer:)?([a-zA-Z0-9._-]+)(\|(?:(?!\$t:).)+)?/g;

  /**
   * 파라미터 값 내 중첩 $t: 토큰 패턴
   *
   * `|status=$t:enums.issuing` 형태에서 `=$t:key` 부분을 매칭합니다.
   * TRANSLATION_PATTERN이 `$t:` 앞에서 매칭을 중단하므로,
   * 메인 해석 전에 파라미터 값 위치의 $t: 토큰을 먼저 번역합니다.
   *
   * @since engine-v1.25.0
   */
  private static readonly NESTED_TRANSLATION_PARAM_PATTERN = /=(\$t:([a-zA-Z0-9._-]+))(?=[|&\s]|$)/g;

  /** 파라미터 파싱 패턴 (|나 &로 구분된 key=value 형식) */
  private static readonly PARAM_PATTERN = /([^=|&]+)=([^|&]+)/g;

  /** 다국어 번역 캐시 */
  private cache: Map<string, CacheEntry> = new Map();

  /**
   * 싱글톤 인스턴스를 반환합니다.
   *
   * @param options 번역 옵션 (최초 생성 시에만 적용)
   */
  static getInstance(options: TranslationOptions = {}): TranslationEngine {
    if (!TranslationEngine.instance) {
      TranslationEngine.instance = new TranslationEngine(options);
    }
    return TranslationEngine.instance;
  }

  /**
   * 싱글톤 인스턴스를 리셋합니다. (테스트용)
   */
  static resetInstance(): void {
    TranslationEngine.instance = null;
  }

  /** 현재 로드된 번역 딕셔너리 */
  private translations: Map<string, TranslationDictionary> = new Map();

  /** 기본 옵션 */
  private options: Required<TranslationOptions>;

  /** 확장 기능 캐시 버전 (모듈/플러그인 활성화 시 갱신됨) */
  private cacheVersion: number = 0;

  /**
   * TranslationEngine 생성자
   */
  constructor(options: TranslationOptions = {}) {
    this.options = {
      defaultLocale: options.defaultLocale || 'ko',
      fallbackLocale: options.fallbackLocale || 'en',
      cacheTTL: options.cacheTTL || 300000, // 5분
    };
  }

  /**
   * 캐시 버전 설정
   *
   * 모듈/플러그인 활성화 시 캐시 버전이 변경되어
   * 새로운 다국어 데이터를 서버에서 가져오도록 합니다.
   *
   * @param version 캐시 버전 (타임스탬프)
   *
   * @since engine-v1.38.1 활성 `translations` 맵은 비우지 않음 — 이전에는
   *   `clearCache()` 로 `translations` 까지 비웠기 때문에, `reloadExtensions`
   *   와 같은 병렬 재동기화 중 새 `loadTranslations()` 가 끝나기 전에 실행되는
   *   `translate()` 호출이 빈 사전을 만나 raw $t:key 를 반환하는 경합이 있었음.
   *   이제 TTL 캐시(`this.cache`)만 비우고, 활성 사전(`this.translations`)은
   *   `loadTranslations` 가 새 데이터를 `set()` 으로 원자 교체할 때까지 유지된다.
   */
  setCacheVersion(version: number): void {
    if (this.cacheVersion !== version) {
      logger.log('Cache version updated:', this.cacheVersion, '->', version);
      this.cacheVersion = version;
      // TTL 캐시만 클리어 → getFromCache 미스 → 다음 loadTranslations 가 새 버전 URL 로 fetch.
      // 활성 translations 맵은 fetch 완료 시 원자적으로 교체되므로 건드리지 않음.
      this.cache.clear();
    }
  }

  /**
   * 현재 캐시 버전 반환
   */
  getCacheVersion(): number {
    return this.cacheVersion;
  }

  /**
   * 템플릿의 다국어 파일을 로드합니다.
   *
   * @param templateId 템플릿 ID
   * @param locale 로케일 (예: 'ko', 'en')
   * @param apiBaseUrl API 베이스 URL (기본값: '/api')
   * @param bustCache 캐시를 무시하고 다시 받을지
   * @param options `adminFallback` — 공개 경로가 404 면 편집 권한 가드된 관리자 경로로 다시 묻는다
   *                (레이아웃 편집기만 켠다. 꺼진 템플릿은 공개 lang 경로가 404 다 — 공개 #167 묶음 D2)
   */
  async loadTranslations(
    templateId: string,
    locale: string,
    apiBaseUrl: string = '/api',
    bustCache: boolean = false,
    options: { adminFallback?: boolean } = {}
  ): Promise<TranslationDictionary> {
    const cacheKey = `${templateId}:${locale}`;

    // 캐시 확인 (bustCache가 true면 캐시 무시)
    if (!bustCache) {
      const cached = this.getFromCache(cacheKey);
      if (cached) {
        this.translations.set(cacheKey, cached);
        return cached;
      }
    }

    try {
      // API 호출 (캐시 버전 쿼리 파라미터 추가, bustCache가 true면 타임스탬프도 추가)
      // 자산 URL 모드에 따라 `.json` 접미사가 붙거나 빠진다.
      // 이 경로는 편집기 전용이 아니라 **모든 페이지가 타는 런타임 공통 경로**라,
      // 여기만 확장자를 직접 조립하면 extensionless 환경에서 다국어가 통째로 404 가 되어
      // 자산 URL 모드 문제의 원래 증상(화면이 온전히 뜨지 않음)이 다국어 계층에서 재현된다.
      const extraParams: string[] = [];
      if (bustCache) {
        extraParams.push(`_=${Date.now()}`);
      }

      const url = suffixed(
        `${apiBaseUrl}/templates/${templateId}/lang/${locale}`,
        'json',
        this.cacheVersion > 0 ? this.cacheVersion : null,
        extraParams.length > 0 ? extraParams.join('&') : undefined,
      );

      // 정적 게시본(bake) 우선 (공개 #122) — bustCache 재로드는 목적상 정적 캐시를
      // 우회해야 하므로 legacy 직행. miss 는 fetchStaticFirst 가 legacy 로 폴백.
      const staticUrl = ! bustCache && this.cacheVersion > 0
        ? extStaticUrl(`templates/${templateId}/lang/${locale}.json`, this.cacheVersion)
        : null;

      // 면제 표식은 **그 줄 자신**에 둔다 — 판정 창이 「그 줄 + 바로 윗줄」이라
      // 삼항의 첫 줄 위에 한 번만 적으면 두 분기 어느 쪽도 덮이지 않는다.
      const response = staticUrl !== null
        ? await fetchStaticFirst(staticUrl, url, { label: `lang/${locale}.json` }) // base-path:allow `staticUrl` 은 extStaticUrl(), `url` 은 suffixed() 산출물이라 접두사가 이미 붙어 있다.
        : await fetch(url); // base-path:allow `url` 은 suffixed() 산출물이라 접두사가 이미 붙어 있다.

      let result: unknown = null;

      if (!response.ok) {
        // 꺼진 템플릿은 공개 lang 경로가 404 다 — 편집기에서는 편집 권한 가드된 관리자 경로로 다시 묻는다
        // (공개 #167 묶음 D2). 그 통로가 없으면 편집기 캔버스에 원인과 무관한 네트워크 오류가 뜬다.
        if (options.adminFallback === true && response.status === 404) {
          result = await fetchAdminEditorJson<Record<string, unknown>>(templateId, `lang/${locale}`);
        }

        if (result === null) {
          throw new TranslationError(
            `Failed to load translations: ${response.statusText}`,
            undefined,
            locale
          );
        }
      } else {
        result = await response.json();
      }

      // API가 번역 데이터를 직접 반환 (result.data가 아님)
      const dictionary: TranslationDictionary = result as TranslationDictionary;

      // 캐시 저장
      this.saveToCache(cacheKey, dictionary);
      this.translations.set(cacheKey, dictionary);

      return dictionary;
    } catch (error) {
      throw new TranslationError(
        `Failed to fetch translations for ${locale}: ${
          error instanceof Error ? error.message : String(error)
        }`,
        undefined,
        locale
      );
    }
  }

  /**
   * 이미 받아 둔 사전에 **네임스페이스 하나를 덧붙입니다** (공개 #167).
   *
   * 템플릿 설정 화면 문구(`{소유 템플릿}.{묶음}`)를 위한 것이다. 종전에는 그 문구가 공개 다국어 응답에 설치된 전
   * 템플릿분 함께 실려 왔지만, 무인증 경로라 꺼진 템플릿의 존재와 문구가 밖으로 나갔다. 이제 설정 화면이 묶음
   * 지연 적재와 같은 시점에 관리자 인증 경로로 그 템플릿 문구만 받아 여기로 합친다.
   *
   * 최상위 키만 덮어쓴다 — 코어·템플릿·모듈·플러그인 문구가 쓰는 다른 최상위 키는 건드리지 않는다. 사전이 아직
   * 없으면 만든다(설정 화면 진입이 첫 화면인 경우).
   *
   * HTTP 캐시에 남기지 않는다 — 이 문구는 권한 가드된 응답이고, 사전 캐시는 로케일 단위라 섞이면 꺼진 템플릿
   * 문구가 공개 경로 응답의 캐시에 얹힌다.
   *
   * @param templateId 호스트 템플릿 식별자 (사전 키)
   * @param locale 로케일
   * @param namespaces 덧붙일 최상위 네임스페이스 묶음 (`{ '{소유}': { settings: {...} } }`)
   * @returns 없음
   * @since engine-v1.99.5
   */
  mergeNamespaces(
    templateId: string,
    locale: string,
    namespaces: Record<string, unknown>
  ): void {
    if (!namespaces || typeof namespaces !== 'object' || Array.isArray(namespaces)) {
      return;
    }

    const cacheKey = `${templateId}:${locale}`;
    const dict = (this.translations.get(cacheKey) ?? {}) as Record<string, unknown>;

    for (const [key, value] of Object.entries(namespaces)) {
      if (value !== null && typeof value === 'object') {
        dict[key] = value;
      }
    }

    this.translations.set(cacheKey, dict as TranslationDictionary);
  }

  /**
   * 문자열 내 모든 번역 표현식을 치환합니다.
   *
   * 인자 값의 `{{식}}` 은 `options.paramSources`(레이아웃 원문에 적힌 식 목록 — `collectParamSources`)에 글자 그대로 있을 때만
   * 계산한다. 데이터에서 온 식과, 목록을 넘기지 않은 호출의 식은 글자 그대로 남는다(engine-v1.103.0).
   *
   * @param text 번역할 텍스트
   * @param context 번역 컨텍스트
   * @param dataContext 데이터 컨텍스트 (파라미터 바인딩용)
   * @param options 해석 옵션
   * @returns 번역한 텍스트
   */
  resolveTranslations(
    text: string,
    context: TranslationContext,
    dataContext?: any,
    options?: ResolveTranslationsOptions
  ): string {
    // 0단계: 바인딩 해석이 `$t:` 인자 자리에 넣은 값(보호 구간)을 자리 번호로 바꾼다 (engine-v1.80.1).
    // 값에 든 `&`·`|`·`=`·끝 ` /`·`$t:`·줄바꿈이 인자 분리·문장 꼬리·토큰 경계 판정에 끼지 않게 하고,
    // 인자를 나눈 뒤(parseParams) 값으로 되돌린다. 값이 `$t:키` 하나면 종전처럼 그 키를 번역해 넣는다.
    let protectedValues: string[] | undefined;
    let processed = text;
    if (hasTranslationParamMarker(processed)) {
      const extracted = extractTranslationParamValues(processed);
      processed = extracted.text;
      protectedValues = extracted.values.map((value) => {
        const token = value.match(/^\$t:(?:defer:)?([a-zA-Z0-9._-]+)$/);
        return token ? this.translate(token[1], context, undefined, dataContext) : value;
      });
    }

    // 1단계: 파라미터 값 내 중첩 $t: 토큰을 먼저 해석 (engine-v1.25.0)
    // 예: |status=$t:enums.coupon_issue_status.issuing → |status=발급중
    // TRANSLATION_PATTERN이 $t: 앞에서 매칭을 중단하므로, 사전 해석 필요
    // 루프: 해석 결과에 다시 =$t:가 포함될 수 있으므로 변화 없을 때까지 반복 (깊이 제한)
    const MAX_NESTED_DEPTH = 5;
    let depth = 0;
    while (depth < MAX_NESTED_DEPTH && processed.includes('=$t:')) {
      const prev = processed;
      processed = processed.replace(
        TranslationEngine.NESTED_TRANSLATION_PARAM_PATTERN,
        (_match, _fullToken, key) => {
          return '=' + this.translate(key, context, undefined, dataContext);
        }
      );
      if (processed === prev) break; // 변화 없으면 종료 (무한 루프 방지)
      depth++;
    }

    // 2단계: 메인 $t: 해석
    const resolved = processed.replace(
      TranslationEngine.TRANSLATION_PATTERN,
      (_match, key, paramsStr) => {
        // 파라미터에서 trailing 비파라미터 텍스트 분리
        const { cleanedParams, trailing } = this.separateTrailingText(paramsStr);

        // 번역 수행 후 trailing 텍스트 붙이기
        return this.translateWithParamString(key, context, cleanedParams, dataContext, protectedValues, options?.paramSources) + trailing;
      }
    );

    // 인자로 쓰이지 않은 보호 구간(토큰 밖·문장 꼬리)은 값 글자로 되돌리고 표식을 걷는다 — 표식은 화면에 남지 않는다
    return protectedValues ? restoreTranslationParamValues(resolved, protectedValues) : resolved;
  }

  /**
   * 번역 키를 실제 번역 텍스트로 변환합니다.
   *
   * 인자를 객체로 받으면 문자열로 풀지 않고 값을 글자 그대로 치환한다 — 값에 든 `|`·`&`·`=`·`{{…}}`·끝 ` /` 가
   * 구분자·식·문장 꼬리로 읽히지 않는다. 식 도우미 `$t(키, 인자)`·`G7Core.t`·`useTranslation().t` 가 이 경로를 쓴다.
   *
   * @param key 번역 키 (예: 'dashboard.title')
   * @param context 번역 컨텍스트
   * @param paramsStr 파라미터 문자열 (예: '|count=5') 또는 인자 객체 (예: { count: 5 })
   * @param dataContext 데이터 컨텍스트 (문자열 인자의 `{{…}}` 해석용)
   * @param options 해석 옵션 (문자열 인자의 `{{…}}` 는 `paramSources` 에 있을 때만 계산한다 — engine-v1.103.0)
   * @returns 번역한 텍스트
   * @since engine-v1.80.1 인자 객체
   */
  translate(
    key: string,
    context: TranslationContext,
    paramsStr?: string | Record<string, unknown>,
    dataContext?: any,
    options?: ResolveTranslationsOptions
  ): string {
    if (paramsStr !== null && typeof paramsStr === 'object') {
      const params = toTranslationParams(paramsStr);
      return this.replaceParams(this.getTranslation(key, context, pluralCount(params)), params);
    }

    return this.translateWithParamString(key, context, paramsStr, dataContext, undefined, options?.paramSources);
  }

  /**
   * 파라미터 문자열(`|이름=값…`)로 번역합니다.
   *
   * @param key 번역 키
   * @param context 번역 컨텍스트
   * @param paramsStr 파라미터 문자열
   * @param dataContext 데이터 컨텍스트 (`{{…}}` 해석용)
   * @param protectedValues 보호 구간 값 목록 — 자리 번호(resolveTranslations 0단계)를 되돌릴 값
   * @param paramSources 계산해도 되는 인자 식 목록 (없으면 계산하지 않는다)
   * @returns 번역 문구
   */
  private translateWithParamString(
    key: string,
    context: TranslationContext,
    paramsStr?: string,
    dataContext?: any,
    protectedValues?: readonly string[],
    paramSources?: ReadonlySet<string>
  ): string {
    // 파라미터 문자열의 trailing 비파라미터 텍스트 정리
    const cleanedParamsStr = paramsStr ? this.cleanParamsStr(paramsStr) : paramsStr;

    // 파라미터 치환
    if (cleanedParamsStr) {
      const params = this.parseParams(cleanedParamsStr, dataContext, protectedValues, paramSources);
      // 복수형 선택은 해석된 `count` 값으로 한다(engine-v1.78.7).
      const text = this.getTranslation(key, context, pluralCount(params));
      return this.replaceParams(text, params);
    }

    // 번역 텍스트 조회 (폴백 포함)
    return this.getTranslation(key, context);
  }

  /**
   * 번역 텍스트 조회 (폴백 규칙 적용)
   *
   * `count` 가 수이면 사전마다 그 사전 로케일의 복수 범주로 `키_{범주}` 를 먼저 찾고, 없으면 기본 키를
   * 쓴다. 기본 키가 other 꼴이라 `_other` 는 찾지 않는다. 현재 로케일 사전에 기본 키가 있으면 폴백 사전의
   * 변형으로 넘어가지 않는다(문구는 언제나 한 로케일에서 나온다).
   *
   * @param key 번역 키
   * @param context 번역 컨텍스트
   * @param count 복수형 선택에 쓸 수 (없으면 복수형 선택 안 함)
   * @since engine-v1.78.7 count 복수형 선택
   */
  private getTranslation(
    key: string,
    context: TranslationContext,
    count?: number
  ): string {
    const { templateId, locale } = context;

    // 1. 현재 로케일에서 조회
    const currentKey = `${templateId}:${locale}`;
    const current = this.translations.get(currentKey);
    if (current) {
      const value = this.lookupWithPlural(current, key, locale, count);
      // 빈 문자열도 유효한 번역 값이므로 !== null 체크
      if (value !== null) return value;
    }

    // 2. 폴백 로케일에서 조회
    if (locale !== this.options.fallbackLocale) {
      const fallbackKey = `${templateId}:${this.options.fallbackLocale}`;
      const fallback = this.translations.get(fallbackKey);
      if (fallback) {
        const value = this.lookupWithPlural(fallback, key, this.options.fallbackLocale, count);
        if (value !== null) return value;
      }
    }

    // 3. 키 자체 반환 (번역 없음)
    return key;
  }

  /**
   * 한 사전에서 복수형 변형을 먼저, 없으면 기본 키를 찾습니다.
   *
   * 변형은 기본 키가 있을 때만 쓴다 — `키_one` 만 있고 `키` 가 없는 사전은 그 키를 갖지 않은 것으로 보고
   * 다음 사전(폴백)으로 넘긴다. 이렇게 해야 「현재 로케일에 없음 → 폴백」 판정이 종전과 같다.
   *
   * @param dict 번역 사전
   * @param key 기본 키
   * @param locale 이 사전의 로케일 (복수 범주 계산용)
   * @param count 복수형 선택에 쓸 수
   * @return 찾은 문구, 없으면 null
   * @since engine-v1.78.7
   */
  private lookupWithPlural(
    dict: TranslationDictionary,
    key: string,
    locale: string,
    count?: number
  ): string | null {
    const base = this.getNestedValue(dict, key);
    if (base === null || count === undefined) return base;
    const category = pluralCategory(locale, count);
    if (category === 'other') return base;
    const variant = this.getNestedValue(dict, `${key}_${category}`);
    return variant !== null ? variant : base;
  }

  /**
   * 중첩된 객체에서 값을 조회합니다.
   *
   * @param obj 번역 딕셔너리
   * @param path 경로 (예: 'dashboard.title')
   */
  private getNestedValue(
    obj: TranslationDictionary,
    path: string
  ): string | null {
    const keys = path.split('.');
    let current: any = obj;

    for (const key of keys) {
      if (current == null || typeof current !== 'object') {
        return null;
      }
      current = current[key];
    }

    // 빈 문자열('')도 유효한 번역 값으로 처리
    return typeof current === 'string' ? current : null;
  }

  /**
   * 단일 번역 키 값을 활성 사전에 낙관적으로 주입합니다.
   *
   * 레이아웃 편집기 인라인 편집으로 커스텀 키를 생성/수정한 직후, 서버 lang 을 재fetch 하는
   * 비동기 동안 캔버스가 그 키를 raw(또는 옛 값)로 렌더하지 않도록, 입력한 값을 즉시 사전에
   * 반영한다. 점선 경로(`custom.layout.2`)를 중첩 객체로 풀어 set 하며, 사전이 아직 없으면
   * 생성한다. 이후 `loadTranslations(...,true)` 가 서버 권위 값으로 사전을 원자 교체한다.
   *
   * 사용자 페이지(비편집)에는 호출되지 않는다 — 편집기 전용 낙관적 경로.
   *
   * @param templateId 템플릿 식별자
   * @param locale 대상 로케일
   * @param key 번역 키 (점선 경로, `$t:` 접두 없이)
   * @param value 주입할 값
   * @return 없음
   */
  setTranslationValue(
    templateId: string,
    locale: string,
    key: string,
    value: string
  ): void {
    const cacheKey = `${templateId}:${locale}`;
    const dict = this.translations.get(cacheKey) ?? {};
    const parts = key.split('.');
    let cursor: Record<string, unknown> = dict as Record<string, unknown>;
    for (let i = 0; i < parts.length - 1; i += 1) {
      const seg = parts[i];
      const existing = cursor[seg];
      if (existing == null || typeof existing !== 'object' || Array.isArray(existing)) {
        cursor[seg] = {};
      }
      cursor = cursor[seg] as Record<string, unknown>;
    }
    cursor[parts[parts.length - 1]] = value;
    this.translations.set(cacheKey, dict as TranslationDictionary);
  }

  /**
   * 파라미터 문자열을 파싱합니다.
   *
   * `{{...}}` 내부의 `|`와 `&`는 구분자로 취급하지 않습니다.
   * 이를 통해 `||`, `&&` 등의 JavaScript 연산자를 표현식 내에서 사용할 수 있습니다.
   *
   * 바인딩 해석이 넣은 보호 구간 값(자리 번호)은 식으로 다시 평가하지 않고 글자 그대로 쓴다(engine-v1.80.1).
   *
   * @param paramsStr 파라미터 문자열 (예: '|count=5&name=홍길동')
   * @param dataContext 데이터 컨텍스트
   * @param protectedValues 보호 구간 값 목록 (자리 번호 → 값)
   * @param paramSources 계산해도 되는 인자 식 목록
   */
  private parseParams(
    paramsStr: string,
    dataContext?: any,
    protectedValues?: readonly string[],
    paramSources?: ReadonlySet<string>
  ): TranslationParams {
    const params: TranslationParams = {};

    // 파이프 제거
    const cleanStr = paramsStr.startsWith('|')
      ? paramsStr.slice(1)
      : paramsStr;

    // {{...}} 표현식을 임시로 치환하여 내부의 |와 &를 보호
    // 패턴: {{ 로 시작하고 }} 로 끝나며, 내부에 단독 }는 허용
    const placeholders: string[] = [];
    const protectedStr = cleanStr.replace(/\{\{(?:[^}]|\}(?!\}))*\}\}/g, (match) => {
      placeholders.push(match);
      return `__PLACEHOLDER_${placeholders.length - 1}__`;
    });

    // 파라미터 추출
    const matches = protectedStr.matchAll(TranslationEngine.PARAM_PATTERN);
    for (const match of matches) {
      const [, key, value] = match;
      // placeholder를 원래 표현식으로 복원
      const restoredValue = value.replace(/__PLACEHOLDER_(\d+)__/g, (_, idx) => {
        return placeholders[parseInt(idx, 10)];
      });
      const trimmedValue = restoredValue.trim();
      params[key.trim()] = protectedValues && hasTranslationParamMarker(trimmedValue)
        ? restoreTranslationParamValues(trimmedValue, protectedValues)
        : this.resolveParamValue(trimmedValue, dataContext, paramSources);
    }

    return params;
  }

  /**
   * 파라미터 값을 해석합니다.
   *
   * @param value 파라미터 값 (예: '{{user.name}}' 또는 '홍길동')
   * @param dataContext 데이터 컨텍스트
   * @param paramSources 계산해도 되는 인자 식 목록
   */
  private resolveParamValue(value: string, dataContext?: any, paramSources?: ReadonlySet<string>): string {
    // {{variable}} 패턴 처리
    if (value.startsWith('{{') && value.endsWith('}}')) {
      // 레이아웃 원문에 없는 식은 데이터(사용자 입력)에서 온 글자다 — 계산하지 않고 그대로 보여 준다 (engine-v1.103.0)
      if (!paramSources?.has(value)) return value;

      const expression = value.slice(2, -2).trim();

      // 파이프 필터(`{{x | datetime}}`)는 표현식 평가기가 모른다 — `|` 를 비트 연산자로
      // 읽어 평가에 실패하고, 아래 catch 가 빈 문자열을 돌려주므로 문장에서 값만 조용히
      // 사라진다("유효시간  까지"). 파이프 전용 평가기로 먼저 처리한다.
      // @since engine-v1.65.0
      if (hasPipes(expression) && dataContext) {
        try {
          const piped = dataBindingEngine.evaluatePipeExpression(expression, dataContext);
          return String(piped ?? '');
        } catch (error) {
          logger.error('Pipe expression evaluation failed:', expression, error);
          return '';
        }
      }

      // 복잡한 표현식인지 확인 (연산자, 괄호, 메서드 호출 등 포함)
      // 산술 연산자(+, -, *, /, %), 비교 연산자(<, >, =), 논리 연산자, 공백(피연산자 분리)도 포함
      // 리터럴만 있는 식(`1`·`'abc'`·`true`)도 값으로 평가한다 — 경로로 찾으면 빈 글자가 된다(engine-v1.80.1)
      const isComplexExpression = /[|&()[\]!?:+\-*/%<>=\s]/.test(expression) || isLiteralExpression(expression);

      if (isComplexExpression && dataContext) {
        // 평가는 엔진에 위임한다. 종전에는 `new Function(...Object.keys(dataContext))` 로
        // 자체 평가해 `$localized(...)`/`$t(...)`/`$uuid()` 헬퍼와 optional chaining 전처리,
        // 표현식 함수 캐시를 쓰지 못했다. 실패 시 조용히 빈 문자열이 되어 번역 문구에서
        // 값만 사라졌다.
        // (컨텍스트 키가 식별자가 아닐 때의 실패는 엔진 쪽 문제였고 engine-v1.56.2 에서
        //  DataBindingEngine 이 그런 키를 제외하도록 고쳤다.)
        // @since engine-v1.56.1
        try {
          const resolved = dataBindingEngine.evaluateExpression(expression, dataContext);
          return String(resolved ?? '');
        } catch (error) {
          logger.error('Expression evaluation failed:', expression, error);
          return '';
        }
      } else {
        // 단순 경로로 처리
        const resolved = this.getNestedDataValue(dataContext, expression);
        return String(resolved ?? '');
      }
    }

    return value;
  }

  /**
   * 파라미터 문자열에서 trailing 비파라미터 텍스트를 분리합니다.
   *
   * 파라미터 형식(key=value)이 아닌 마지막 부분을 trailing으로 분리합니다.
   * 단, 파라미터 값 내의 공백은 값의 일부로 취급합니다.
   *
   * 예: "|value1=A / " -> { cleanedParams: "|value1=A", trailing: " / " }
   * 예: "|name=Admin Basic" -> { cleanedParams: "|name=Admin Basic", trailing: "" }
   * 예: "|name=Admin Basic / " -> { cleanedParams: "|name=Admin Basic", trailing: " / " }
   *
   * `{{...}}` 내부의 텍스트는 trailing으로 처리하지 않습니다.
   *
   * @param paramsStr 파라미터 문자열
   * @returns 정리된 파라미터와 trailing 텍스트
   */
  private separateTrailingText(paramsStr?: string): {
    cleanedParams: string | undefined;
    trailing: string;
  } {
    if (!paramsStr) {
      return { cleanedParams: undefined, trailing: '' };
    }

    // {{...}}로 끝나는 경우 trailing 처리하지 않음
    if (paramsStr.trimEnd().endsWith('}}')) {
      return { cleanedParams: paramsStr, trailing: '' };
    }

    // 파이프 제거 후 분석
    const cleanStr = paramsStr.startsWith('|') ? paramsStr.slice(1) : paramsStr;

    // key=value 패턴이 없으면 전체가 trailing
    if (!cleanStr.includes('=')) {
      return { cleanedParams: undefined, trailing: paramsStr };
    }

    // 마지막 = 이후의 값에서 | 또는 & 뒤에 key= 형식이 아닌 텍스트가 있는지 확인
    // 예: "name=Admin Basic / " 에서 " / "를 분리
    // 단, "name=Admin Basic" 에서 " Basic"은 값의 일부이므로 분리하지 않음

    // trailing은 마지막 파라미터 값 뒤에 separator(|, &) 없이
    // 다른 key=가 오지 않는 텍스트만 해당
    // 예: "|a=1 / " -> trailing은 " / " (= 없고, | & 뒤가 아님)

    // 간단한 휴리스틱: 마지막에 공백 + 특수문자(/, \, 등)로 끝나면 trailing
    // \p{L}을 사용하여 유니코드 문자(한글 등)도 단어 문자로 인식
    const trailingMatch = paramsStr.match(TRAILING_TEXT_PATTERN);
    if (trailingMatch) {
      return {
        cleanedParams: paramsStr.slice(0, -trailingMatch[1].length),
        trailing: trailingMatch[1],
      };
    }

    return { cleanedParams: paramsStr, trailing: '' };
  }

  /**
   * 파라미터 문자열에서 trailing 비파라미터 텍스트를 제거합니다.
   *
   * @param paramsStr 파라미터 문자열
   * @returns 정리된 파라미터 문자열
   */
  private cleanParamsStr(paramsStr: string): string {
    return this.separateTrailingText(paramsStr).cleanedParams || '';
  }

  /**
   * 데이터 컨텍스트에서 중첩된 값을 조회합니다.
   *
   * @param context 데이터 컨텍스트
   * @param path 경로
   */
  private getNestedDataValue(context: any, path: string): any {
    if (!context) return undefined;

    const keys = path.split('.');
    let current = context;

    for (const key of keys) {
      if (current == null) return undefined;
      current = current[key];
    }

    return current;
  }

  /**
   * 번역 텍스트 내 파라미터를 치환합니다.
   *
   * 자리표시자를 먼저 자리 표식으로 바꾼 뒤 값을 한 번에 넣는다. 값은 글자 그대로 들어간다 — 값의 `$&`·`$'` 가
   * 바꿈 패턴으로, 값에 든 다른 인자의 자리표시자(`{{column}}`)가 다음 치환 대상으로 읽히지 않는다(engine-v1.80.1).
   *
   * @param text 번역 텍스트 (예: '총 {count}개의 상품' 또는 '총 {{count}}개의 상품')
   * @param params 파라미터 맵
   */
  private replaceParams(
    text: string,
    params: TranslationParams
  ): string {
    let result = text;
    const values: string[] = [];

    for (const [key, value] of Object.entries(params)) {
      const [doublePattern, singlePattern] = getReplaceParamPatterns(key);
      const slot = `\u0000${values.length}\u0000`;
      values.push(String(value));

      // {{key}} 형식 (이중 중괄호) 먼저 치환
      result = result.replace(doublePattern, () => slot);

      // {key} 형식 (단일 중괄호) 치환
      result = result.replace(singlePattern, () => slot);
    }

    return values.length > 0
      ? result.replace(REPLACE_PARAMS_SLOT_PATTERN, (match, index: string) => values[Number(index)] ?? match)
      : result;
  }

  /**
   * 캐시에서 번역 딕셔너리를 조회합니다.
   *
   * @param key 캐시 키
   */
  private getFromCache(key: string): TranslationDictionary | null {
    const entry = this.cache.get(key);
    if (!entry) return null;

    // 캐시 만료 확인
    const now = Date.now();
    if (now - entry.timestamp > this.options.cacheTTL) {
      this.cache.delete(key);
      return null;
    }

    return entry.data;
  }

  /**
   * 번역 딕셔너리를 캐시에 저장합니다.
   *
   * @param key 캐시 키
   * @param data 번역 딕셔너리
   */
  private saveToCache(key: string, data: TranslationDictionary): void {
    this.cache.set(key, {
      data,
      timestamp: Date.now(),
    });
  }

  /**
   * 캐시를 초기화합니다.
   */
  clearCache(): void {
    this.cache.clear();
    this.translations.clear();
  }

  /**
   * 만료된 캐시 엔트리를 제거합니다.
   */
  pruneCache(): void {
    const now = Date.now();
    const expiredKeys: string[] = [];

    for (const [key, entry] of this.cache.entries()) {
      if (now - entry.timestamp > this.options.cacheTTL) {
        expiredKeys.push(key);
      }
    }

    for (const key of expiredKeys) {
      this.cache.delete(key);
    }
  }

  /**
   * 캐시 통계를 조회합니다.
   */
  getCacheStats(): { size: number; expired: number } {
    const now = Date.now();
    let expired = 0;

    for (const entry of this.cache.values()) {
      if (now - entry.timestamp > this.options.cacheTTL) {
        expired++;
      }
    }

    return {
      size: this.cache.size,
      expired,
    };
  }
}

/**
 * 싱글톤 인스턴스 생성 헬퍼
 */
let instance: TranslationEngine | null = null;

export function getTranslationEngine(
  options?: TranslationOptions
): TranslationEngine {
  if (!instance) {
    instance = new TranslationEngine(options);
  }
  return instance;
}
