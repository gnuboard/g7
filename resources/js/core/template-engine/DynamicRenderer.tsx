// e2e:allow 자동바인딩 지연 쓰기 바탕(engine-v1.102.1)은 DynamicRenderer.autoBindingDebounceInterleave 시험과 개발 서버 S1~S8·지연 폼 8화면 재실측으로 잠근다 · _localInit 은퇴 슬롯 미적용(engine-v1.88.0) — 전환 경합 경로라 Chrome MCP 실제 키 재실측과 DynamicRenderer.localInitStaleScreenReapply 시험으로 잠근다.
/**
 * NOTE: @since versions (engine-v1.x.x) refer to internal template engine
 * development iterations, not G7 platform release versions.
 *
 * audit:allow seo-renderer-parity-sync engine-v1.72.1 는 _fromBase 저장소 A 초기화 시점(렌더 단계)만 바꿨다 —
 * 노드 키·컨텍스트 해석·SEO 봇 렌더 표면은 변경 없음
 */
/**
 * DynamicRenderer.tsx
 *
 * 그누보드7 템플릿 엔진의 동적 렌더링 컴포넌트
 *
 * 주요 기능:
 * - 재귀적 컴포넌트 렌더링 (children 지원)
 * - 반복 렌더링 (iteration 속성)
 * - 조건부 렌더링 (if 속성)
 * - ComponentRegistry 통합
 * - DataBindingEngine 통합
 * - TranslationEngine 통합
 * - ActionDispatcher 통합
 * - React.memo를 통한 성능 최적화
 * - ErrorBoundary를 통한 컴포넌트 레벨 에러 처리
 */

import React, { memo, useMemo, useState, useCallback, useEffect, useLayoutEffect, useRef, useContext, Component, ErrorInfo } from 'react';
import type { ComponentLookup } from './ComponentRegistry';
import { DataBindingEngine } from './DataBindingEngine';
import { TranslationEngine, TranslationContext } from './TranslationEngine';
import { ActionDispatcher, ActionDefinition } from './ActionDispatcher';
import { resolveIterationSource, evaluateRenderCondition, bindComponentActions, resolveClassMap, buildExtensionPointHostProps, resolveResponsiveClassMergeValue } from './helpers/RenderHelpers';
import { hasPipes } from './PipeRegistry';
import { evaluateComputedDefinitions, isInheritableDefinitions } from './helpers/ComputedEvaluator';
import { inheritsThroughIterationScope, markIterationContext } from './helpers/ComputedIterationScope';
import { splitExtensionClassPrefix, applyResponsiveClassMerge } from './helpers/StyleHelpers';
import { makeLayoutListenerResult } from './helpers/componentEventResult';
import { paramSourceOptions } from './helpers/translationParamSources';
import { toExpressionData } from './helpers/expressionData';
import { getEngineFlags } from './EngineFlags';
import {
  extractSingleBinding as canonicalExtractSingleBinding,
  isComplexExpression as canonicalIsComplexExpression,
} from './BindingShape';
import { RAW_PREFIX, RAW_MARKER_START, RAW_MARKER_END, RAW_PLACEHOLDER_MARKER, isRawWrapped, unwrapRaw, containsRawMarker, wrapRawDeep, stripRawDeep } from './rawMarkers';
import { stripTranslationParamMarkers } from './translationParamValues';
import type { ConditionsProperty } from './helpers/ConditionEvaluator';
import type { RenderEnvironment } from './helpers/RenderEnvironment';
import { useTransitionState, useIdleTransitionState } from './TransitionContext';
import { transitionManager } from './TransitionManager';
import { getLocalInitTracking, isLocalInitRetired, markLocalInitConsumed, registerTrackChangesRoot, resolveLocalInitAction, shouldResetHasChanges } from './localInitSlot';
import { useResponsive } from './ResponsiveContext';
import { createLogger } from '../utils/Logger';
import { shallowObjectEqual } from '../hooks/useControllableState';
import type { G7DevToolsInterface } from './G7CoreGlobals';
import { isDangerousScheme, isScriptScheme } from '../support/navPolicy';

const logger = createLogger('DynamicRenderer');

/**
 * `_global` 에 묶인 제어 입력의 표시용 대기 값을 버리는 시간 — 마지막 입력 뒤 이 시간 안에 상태가 따라오지 않으면 입력을 받아들이지
 * 않는 onChange 로 보고 상태 값으로 돌아간다 (engine-v1.80.1). 미뤄진 전역 다시 그리기는 보통 수십 ms 안에 온다.
 */
const HELD_INPUT_EXPIRY_MS = 1000;

/** 링크 대상 prop — 실행 스킴이면 `#` 로 무해화 (링크 모양은 유지) */
const HREF_URL_PROPS = new Set(['href', 'xlinkHref', 'xlink:href']);

/** 폼 제출·미디어 대상 prop — 실행 스킴이면 속성 자체를 제거 */
const NAV_URL_PROPS = new Set(['formAction', 'formaction', 'action', 'poster']);

/**
 * 컴포넌트가 직접 그리는 prop 키의 기본값 — 엔진은 이 키를 바인딩하지 않고 원문 정의로 넘긴다(컴포넌트별 추가는 메타데이터
 * `skipBindingKeys`). 셀 정의의 responsive 구간 추적(`collectSelfRenderedResponsiveMaps`)도 같은 키를 본다.
 */
const DEFAULT_SKIP_BINDING_KEYS = ['cellChildren', 'expandChildren', 'expandContext', 'render'];

/** 셀 정의 responsive 수집이 내려가는 최대 깊이 — 레이아웃 JSON 의 정의 중첩을 넉넉히 덮고, 순환·큰 정적 데이터에서 멈춘다 */
const SELF_RENDERED_SCAN_MAX_DEPTH = 24;

/**
 * 자동바인딩 칸 값의 표시 글자 — 객체 값(다국어 칸 등)은 내용으로 비교한다(String(객체) 는 늘 같은 글자다)
 *
 * @param v 칸 값
 * @returns 비교용 글자
 * @since engine-v1.95.0
 */
function autoBindingDisplayText(v: any): string {
  if (v !== null && typeof v === 'object') {
    try { return JSON.stringify(v); } catch { return String(v); }
  }

  return String(v ?? '');
}

/** 수집할 것이 없을 때의 공용 빈 배열 (메모 결과 참조를 고정한다) */
const NO_RESPONSIVE_MAPS: ReadonlyArray<Record<string, any>> = Object.freeze([]);

/**
 * 컴포넌트가 직접 그리는 prop(셀 정의 등) 안의 `responsive` 맵을 모두 모읍니다.
 *
 * 셀은 복합 컴포넌트가 렌더 중에 `renderItemChildren` 으로 그리고, 그 순간의 폭으로 분기를 고른다. 폭을 구독하지 않는
 * 컴포넌트는 props 가 그대로면 다시 그려지지 않으므로, 엔진이 이 맵들의 분기 판정이 바뀌는 순간(구간 경계)을 알아야 한다.
 * props 어느 깊이에 있든 직접 그리는 키(`columns[].cellChildren` 같은 중첩 포함) 아래만 본다.
 *
 * @param props 원문 props (바인딩 전)
 * @param selfRenderedKeys 컴포넌트가 직접 그리는 키
 * @returns responsive 맵 목록 (없으면 공용 빈 배열)
 * @since engine-v1.95.0
 */
function collectSelfRenderedResponsiveMaps(
  props: Record<string, any> | undefined,
  selfRenderedKeys: readonly string[],
): ReadonlyArray<Record<string, any>> {
  if (!props) return NO_RESPONSIVE_MAPS;
  const maps: Array<Record<string, any>> = [];
  const seenDefs = new WeakSet<object>();
  const seenProps = new WeakSet<object>();

  const walkDefinitions = (value: unknown, depth: number): void => {
    if (!value || typeof value !== 'object' || depth > SELF_RENDERED_SCAN_MAX_DEPTH || seenDefs.has(value)) return;
    seenDefs.add(value);
    if (Array.isArray(value)) {
      for (const item of value) walkDefinitions(item, depth + 1);
      return;
    }
    const responsive = (value as Record<string, any>).responsive;
    if (responsive && typeof responsive === 'object' && !Array.isArray(responsive)) {
      maps.push(responsive);
    }
    // responsive 분기 안의 children 에도 responsive 가 있을 수 있어 분기도 내려간다
    for (const child of Object.values(value)) walkDefinitions(child, depth + 1);
  };

  const findSelfRendered = (value: unknown, depth: number): void => {
    if (!value || typeof value !== 'object' || depth > SELF_RENDERED_SCAN_MAX_DEPTH || seenProps.has(value)) return;
    seenProps.add(value);
    if (Array.isArray(value)) {
      for (const item of value) findSelfRendered(item, depth + 1);
      return;
    }
    for (const [key, child] of Object.entries(value)) {
      if (selfRenderedKeys.includes(key)) {
        walkDefinitions(child, 0);
      } else {
        findSelfRendered(child, depth + 1);
      }
    }
  };

  findSelfRendered(props, 0);

  return maps.length > 0 ? maps : NO_RESPONSIVE_MAPS;
}

/**
 * G7Core.devTools 인터페이스 가져오기
 *
 * G7DevToolsCore.getInstance() 직접 호출 대신 G7Core.devTools를 사용합니다.
 * DevTools가 비활성화되거나 초기화되지 않은 경우 안전하게 undefined 반환
 */
function getDevTools(): G7DevToolsInterface | undefined {
  try {
    const G7Core = (window as any).G7Core;
    return G7Core?.devTools;
  } catch {
    return undefined;
  }
}

/**
 * G7 DevTools 추적이 켜져 있는가 — 추적 전용 객체·문자열을 만들지 판단한다.
 *
 * @since engine-v1.74.0
 */
function isDevToolsTracking(): boolean {
  return getDevTools()?.isEnabled?.() === true;
}

/**
 * computed 스코프 토큰 키.
 *
 * `_computed` 를 계산한 렌더러가 extendedDataContext 에 심는다. 심볼 키라 `Object.keys`·
 * `JSON.stringify`·바인딩·DevTools 덤프에 나타나지 않고, 객체 스프레드로는 자식에게 전달된다.
 *
 * @since engine-v1.74.0
 */
const COMPUTED_SCOPE = Symbol.for('g7.computedScope');

/** 계산한 렌더러가 남기는 입력 지문 — 자식은 자기 입력과 같을 때만 부모 값을 물려받는다 */
interface ComputedScopeToken {
  definitions: Record<string, unknown>;
  isolatedState: unknown;
  forcedLocalFields: unknown;
  owner: string | undefined;
}

/**
 * 그림자 검증용 깊은 비교.
 *
 * 원시값은 Object.is, 함수는 양쪽이 함수면 같다고 본다(식이 만든 클로저는 평가마다 새로 생긴다),
 * 배열·plain object 는 재귀(방문 집합으로 순환 방어), 클래스 인스턴스는 참조 비교.
 */
function isSameComputedValue(a: unknown, b: unknown, seen: Set<unknown> = new Set()): boolean {
  if (Object.is(a, b)) return true;
  if (typeof a === 'function' && typeof b === 'function') return true;
  if (a === null || b === null || typeof a !== 'object' || typeof b !== 'object') return false;
  const plain = (v: object) => Array.isArray(v) || Object.getPrototypeOf(v) === Object.prototype || Object.getPrototypeOf(v) === null;
  if (!plain(a) || !plain(b) || Array.isArray(a) !== Array.isArray(b)) return false;
  if (seen.has(a)) return true;
  seen.add(a);
  const ka = Object.keys(a as object);
  const kb = Object.keys(b as object);
  if (ka.length !== kb.length) return false;
  return ka.every((k) => isSameComputedValue((a as any)[k], (b as any)[k], seen));
}

/** 정의 키 중 물려받은 값과 계산한 값이 다른 키 목록 */
function diffComputedKeys(inherited: Record<string, any>, computed: Record<string, any>, definitions: Record<string, unknown>): string[] {
  return Object.keys(definitions).filter((key) => !isSameComputedValue(inherited?.[key], computed?.[key]));
}

/** 정의 키 전부가 같은가 */
function isSameComputed(inherited: Record<string, any>, computed: Record<string, any>, definitions: Record<string, unknown>): boolean {
  return diffComputedKeys(inherited, computed, definitions).length === 0;
}

/**
 * 값(객체/배열/문자열) 내부의 `$t:` 토큰을 재귀적으로 해석한다.
 *
 * `extensionPointProps` 처럼 일반 props 와 별도로 평가되어 자식 컴포넌트의
 * 핸들러로 전달되는 값에서 `$t:board.form.content_placeholder` 같은 평문 i18n
 * 키를 풀어준다. 일반 props 의 `resolveTranslationsDeep` 와 동일 의미.
 *
 * @param definition 해석 전 원문 — 번역 인자 식은 여기 적힌 것만 계산한다 (engine-v1.103.0)
 *
 * @since engine-v1.50.0
 */
function resolveTranslationsInValue(
  value: any,
  translationEngine: TranslationEngine,
  translationContext: TranslationContext,
  dataContext: Record<string, any>,
  definition: unknown,
): any {
  if (typeof value === 'string') {
    if (/\$t:[a-zA-Z_][a-zA-Z0-9_.\-]*/.test(value)) {
      try {
        return translationEngine.resolveTranslations(value, translationContext, dataContext, paramSourceOptions(value, definition));
      } catch {
        return value;
      }
    }
    return value;
  }
  if (Array.isArray(value)) {
    return value.map((item) => resolveTranslationsInValue(item, translationEngine, translationContext, dataContext, definition));
  }
  if (value && typeof value === 'object') {
    const result: Record<string, any> = {};
    for (const [k, v] of Object.entries(value)) {
      result[k] = resolveTranslationsInValue(v, translationEngine, translationContext, dataContext, definition);
    }
    return result;
  }
  return value;
}
import { responsiveManager } from './ResponsiveManager';
import { FormProvider, FormContextValue, useFormContext, getNestedValue, setNestedValue } from './FormContext';
import { SlotContext } from './SlotContext';
import { ExtensionIdScopeContext, scopeExtensionNodeId } from './ExtensionIdScope';
import { IsolatedStateProvider, useIsolatedState } from './IsolatedStateContext';
import { SortableContainer, SortableItemWrapper, useSortableContext, type SortableStrategy } from './sortable';
import { useParentContext } from './ParentContextProvider';
import { deepMergeState, mergeChildRenderLocal, mergeForcedRenderLocal } from './helpers/StateMerge';
import { isUrlOnlyPathAlias } from './helpers/urlOnlyPathChange';
import { isUserEnteredValue } from './helpers/userEnteredValue';

// deepMergeState 는 helpers/StateMerge 로 옮겼다 (engine-v1.81.2) — ActionDispatcher(withFlushedLocal)가 렌더러와 같은 병합을 쓰려면
// 순환 import 없이 가져와야 한다(이 파일이 ActionDispatcher 를 값으로 import 한다). 공개 이름·동작은 그대로다.
export { deepMergeState };

/** 자동바인딩 디바운스를 디스패처 debouncedCall 로 예약했다는 표식 (engine-v1.81.2) — clearTimeout 대상이 아니다 */
const AUTOBINDING_DEBOUNCE_VIA_DISPATCHER = -1 as const;
/** 자동바인딩 디바운스 예약 키 일련번호 — 입력칸 인스턴스마다 하나 (engine-v1.81.2) */
let autoBindingDebounceKeySeq = 0;

/**
 * 자동바인딩 칸 다시 마운트 판정 (engine-v1.81.2, 7.1.1)
 *
 * 렌더(`propsWithAutoBinding` useMemo)는 「버린 대기 값 기록을 보고 다시 마운트할지」 판정만 하고 ref 를 바꾸지 않는다. 판정은 그
 * useMemo 가 돌려준 props 객체에 묶어 두고, **커밋된** 렌더의 판정만 useLayoutEffect 가 반영한다(차례 +1·기록 비움). 렌더 안에서 차례를
 * 올리면 끊겨 버려지는 전환 렌더(startTransition)가 올린 차례가 남아, 그 사이 사용자가 새로 친 칸이 다음 커밋에서 다시 마운트됐다.
 */
interface AutoBindingRemountDecision {
  /** 판정한 버린 값 기록(객체 동일성으로 같은 기록인지 가린다) */
  record: { value: any };
  /** 다시 마운트할지 */
  remount: boolean;
}
const autoBindingRemountDecisions = new WeakMap<object, AutoBindingRemountDecision>();

/**
 * 지금 IME 조합 중인 입력 요소의 name (engine-v1.81.2, 7.1.1)
 *
 * 입력칸 컴포넌트는 조합 중에는 onChange 를 부르지 않아(조합이 끝나야 부른다) 「새 경로에서 다시 쳤으면 버린 값 기록을 지운다」 가
 * 조합 중에는 일어나지 않는다. 그 사이 늦은 새 화면 렌더가 칸을 다시 마운트하면 조합이 끊기고 친 글자가 사라졌다. 문서 단위 조합
 * 이벤트로 조합 중인 칸의 name 을 들고 있다가, 같은 이름의 칸은 「다시 치는 중」 으로 보고 다시 마운트하지 않는다. 기록이 처음 생길
 * 때 한 번만 단다.
 */
let composingFieldName: string | null = null;
let compositionTrackerInstalled = false;
const ensureCompositionTracker = (): void => {
  if (compositionTrackerInstalled || typeof document === 'undefined') return;
  compositionTrackerInstalled = true;
  document.addEventListener('compositionstart', (event) => {
    const target = event.target as { name?: unknown } | null;
    composingFieldName = target && typeof target.name === 'string' && target.name !== '' ? target.name : null;
  }, true);
  document.addEventListener('compositionend', () => {
    composingFieldName = null;
  }, true);
  // 조합 중에 칸이 사라지거나 포커스를 잃어 compositionend 가 오지 않으면 이름이 남는다 — 그 칸을 떠나면 지운다
  document.addEventListener('focusout', (event) => {
    const target = event.target as { name?: unknown } | null;
    if (composingFieldName !== null && target && target.name === composingFieldName) {
      composingFieldName = null;
    }
  }, true);
};

const isPlainStateObject = (value: unknown): value is Record<string, any> =>
  value !== null && typeof value === 'object' && !Array.isArray(value);

const hasOwnKey = (obj: Record<string, any>, key: string): boolean =>
  Object.prototype.hasOwnProperty.call(obj, key);

/**
 * 렌더 병합 결과에서 「늦은 B 사본에만 남은 키」 를 뺍니다 (engine-v1.81.2, 7.1.1).
 *
 * 루트급 렌더러의 화면 문맥은 `deepMergeState(dataContext._local, 저장소 A)` 다. `dataContext._local` 은 마지막 루트 다시 그리기
 * (`updateTemplateData` 가 `state.currentDataContext` 를 그 순간 사본으로 싣는다) 때의 저장소 B 사본이고, 그 뒤의 B 쓰기(setState
 * 미러·커스텀 핸들러 setLocal)는 render:false 라 이 사본은 **B 보다 늦다**. 깊은 병합은 A 의 `{}`·키를 줄인 객체로 사본의 키를 지우지
 * 못해, 핸들러가 A·B 를 모두 비운 선택(`currentSelection: {}`)이 화면에 앞 값으로 남았다. 그 화면 문맥은 다음 동작의 입력
 * (`componentContext.state`)이 되고 setLocal 의 잎 키 보충이 그 값을 B 에 되썼다(상품 상세 옵션 — 출시 전 실측 106회 중 6회 재현, 7.1.0 에도 있음).
 *
 * 그래서 **A 가 가진 객체 안에서**, 사본에는 있지만 A 의 그 객체에도 지금의 B(정본)의 그 객체에도 없는 키를 뺀다 — 정본과 A 가
 * 모두 버린 키는 사본이 늦었을 뿐이다. 정본에 그 키가 있으면(서버 값·selfManaged 플러그인 값) 그대로 둔다 — 그래서 「A 쪽 `{}` 가
 * B 의 서버 값을 지운다」 는 범용 `{}` 교체의 위험(engine-v1.81.1 금지 항목)이 생기지 않는다. A 에 없는 최상위 키·배열·`errors` 는
 * 건드리지 않는다(종전 병합과 같다). 뺄 것이 없으면 `merged` 원본 참조를 돌려준다.
 *
 * @param merged `deepMergeState(base, written)` 결과
 * @param base 렌더 사본(`dataContext._local`)
 * @param written 저장소 A(`localDynamicState`)
 * @param canonical 지금의 저장소 B(`__templateApp.getGlobalState()._local`). 객체가 아니면 아무것도 빼지 않는다
 * @returns 늦은 사본 전용 키를 뺀 결과 (변경이 없으면 `merged` 그대로)
 * @since engine-v1.81.2
 */
export const dropLaggingRenderBaseKeys = (
  merged: Record<string, any>,
  base: unknown,
  written: unknown,
  canonical: unknown
): Record<string, any> => {
  if (!isPlainStateObject(merged) || !isPlainStateObject(base) || !isPlainStateObject(written) || !isPlainStateObject(canonical)) {
    return merged;
  }

  let result: Record<string, any> | null = null;
  for (const key of Object.keys(written)) {
    if (key === 'errors') continue;
    const writtenValue = written[key];
    const baseValue = base[key];
    const canonicalValue = canonical[key];
    const mergedValue = merged[key];
    if (!isPlainStateObject(writtenValue) || !isPlainStateObject(baseValue)
      || !isPlainStateObject(canonicalValue) || !isPlainStateObject(mergedValue)) {
      continue;
    }

    let next: Record<string, any> = mergedValue;
    for (const k of Object.keys(baseValue)) {
      if (!hasOwnKey(writtenValue, k) && !hasOwnKey(canonicalValue, k) && hasOwnKey(next, k)) {
        if (next === mergedValue) next = { ...mergedValue };
        delete next[k];
      }
    }
    next = dropLaggingRenderBaseKeys(next, baseValue, writtenValue, canonicalValue);

    if (next !== mergedValue) {
      if (result === null) result = { ...merged };
      result[key] = next;
    }
  }

  return result ?? merged;
};

/** `G7Core.state.setLocal` 이 액션 밖에서 shallow·replace 로 교체한 최상위 키 표지 (`window.__g7SetLocalReplacedKeys`) */
interface SetLocalReplacedKeysMarker {
  all: boolean;
  keys: string[];
  /** 표지를 만든 경로 전환 세대 — 다른 화면으로 가면 무효 */
  generation?: number;
}

const isSetLocalReplacedKeysMarker = (value: unknown): value is SetLocalReplacedKeysMarker =>
  isPlainStateObject(value) && Array.isArray((value as any).keys);

const isReplacedKey = (marker: SetLocalReplacedKeysMarker, key: string): boolean =>
  marker.all || marker.keys.includes(key);

/**
 * 표지가 지금 경로 전환 세대의 것인지 (engine-v1.81.2) — 세대를 알 수 없으면 지금 것으로 본다
 *
 * @param marker 표지
 * @returns 다른 화면에서 만든 표지면 false
 */
export const isCurrentSetLocalReplacedKeysMarker = (marker: unknown): boolean => {
  if (!isSetLocalReplacedKeysMarker(marker)) return false;
  const now = typeof window !== 'undefined' ? (window as any).__templateApp?.getRouteChangeId?.() : undefined;

  return typeof marker.generation !== 'number' || typeof now !== 'number' || marker.generation === now;
};

/**
 * 액션 밖 shallow·replace setLocal 이 교체한 최상위 키를 화면 문맥에서 정본 B 값으로 맞춥니다 (engine-v1.81.2, 7.1.1).
 *
 * `G7Core.state.setLocal(값, { merge: 'shallow' | 'replace' })` 는 액션 문맥(`__g7ActionContext`)이 있으면 저장소 A 도 같은 방식으로
 * 고치지만, 컴포넌트 코드·타이머·웹소켓 콜백처럼 액션 밖에서 부르면 저장소 B 만 바뀐다. 그 키 아래에 저장소 A 가 setState 동작·
 * 자동바인딩으로 쓴 하위 키가 있으면 렌더 병합(`deepMergeState(사본, A)` — A 우선)이 그 하위 키를 되살려 화면이 B 와 달라졌고,
 * 다음 동작의 잎 키 보충(`addMissingLeafKeys`)이 그 값을 B 에까지 되썼다(7.1.0 에도 있음). 그래서 표지에 든 최상위 키 가운데
 * **저장소 A 가 가진 키만** 화면 값을 지금의 B(정본) 값으로 바꾼다 — 정본에 없으면 뺀다. A 에 없는 키·표지 밖 키는 그대로다.
 * 표지는 B 사본이 그 값을 따라온 뒤 {@link pruneSetLocalReplacedKeys} 가 A 를 정리하면서 지운다.
 *
 * @param merged 렌더 병합 결과(사본 ⊕ A, 늦은 사본 키 제거 뒤)
 * @param written 저장소 A(`localDynamicState`)
 * @param canonical 지금의 저장소 B(`__templateApp.getGlobalState()._local`) — 객체가 아니면 아무것도 하지 않는다
 * @param marker `window.__g7SetLocalReplacedKeys`
 * @returns 맞춘 결과 (바꿀 것이 없으면 `merged` 그대로)
 * @since engine-v1.81.2
 */
export const applySetLocalReplacedKeys = (
  merged: Record<string, any>,
  written: unknown,
  canonical: unknown,
  marker: unknown
): Record<string, any> => {
  if (!isSetLocalReplacedKeysMarker(marker) || !isCurrentSetLocalReplacedKeysMarker(marker) || !isPlainStateObject(merged)
    || !isPlainStateObject(written) || !isPlainStateObject(canonical)) {
    return merged;
  }

  let result: Record<string, any> | null = null;
  for (const key of Object.keys(written)) {
    if (!isReplacedKey(marker, key)) continue;
    if (hasOwnKey(canonical, key)) {
      if (merged[key] === canonical[key]) continue;
      if (result === null) result = { ...merged };
      result[key] = canonical[key];
    } else if (hasOwnKey(result ?? merged, key)) {
      if (result === null) result = { ...merged };
      delete result[key];
    }
  }

  return result ?? merged;
};

/**
 * 표지에 든 최상위 키를 저장소 A 에서 지웁니다 (engine-v1.81.2, {@link applySetLocalReplacedKeys} 의 뒷정리).
 *
 * B 사본이 교체된 값을 따라온 뒤에 부른다 — 그 뒤로는 화면이 사본(= B)에서 그 키를 읽는다. 지울 것이 없으면 원본 참조를 돌려준다.
 *
 * @param target 저장소 A
 * @param marker `window.__g7SetLocalReplacedKeys`
 * @returns 키를 지운 새 객체 (지울 것이 없으면 target 그대로)
 * @since engine-v1.81.2
 */
export const pruneSetLocalReplacedKeys = (
  target: Record<string, any>,
  marker: unknown
): Record<string, any> => {
  if (!isSetLocalReplacedKeysMarker(marker) || !isPlainStateObject(target)) return target;
  let result: Record<string, any> | null = null;
  for (const key of Object.keys(target)) {
    if (!isReplacedKey(marker, key)) continue;
    if (result === null) result = { ...target };
    delete result[key];
  }

  return result ?? target;
};

/**
 * 렌더 사본이 표지에 든 키의 정본 값을 따라왔는지 판정합니다 (engine-v1.81.2).
 *
 * 사본(`dataContext._local`)은 루트 다시 그리기 때의 B 사본이다. 표지 키가 모두 정본과 같은 참조(또는 둘 다 없음)일 때만
 * 저장소 A 를 정리하고 표지를 지운다 — 쓰기 전에 예약된 다시 그리기가 늦게 커밋돼 사본이 옛 값이면 정리를 미룬다(그동안 화면은
 * {@link applySetLocalReplacedKeys} 가 정본 값으로 맞춘다).
 *
 * @param base 렌더 사본
 * @param canonical 지금의 저장소 B
 * @param marker 표지
 * @returns 따라왔으면 true
 * @since engine-v1.81.2
 */
export const renderBaseCaughtUpReplacedKeys = (
  base: unknown,
  canonical: unknown,
  marker: unknown
): boolean => {
  if (!isSetLocalReplacedKeysMarker(marker) || !isPlainStateObject(base) || !isPlainStateObject(canonical)) return false;
  const keys = marker.all
    ? Array.from(new Set([...Object.keys(base), ...Object.keys(canonical)]))
    : marker.keys;

  return keys.every((key) => hasOwnKey(base, key) === hasOwnKey(canonical, key) && base[key] === canonical[key]);
};

/**
 * 자동바인딩이 `__g7PendingLocalState` 에 실을 스냅샷을 합성합니다.
 *
 * 자동바인딩의 base 는 `parentFormContext.state`(= `extendedDataContext._local`)다.
 * 그 값은 `useMemo` 결과라, memo 가 재계산되지 않은 구간에서는 **입력 이전 스냅샷으로 고정**된다.
 * `setLocal({ render:false, selfManaged:true })`(CKEditor5 등 자체 DOM 관리 플러그인)이
 * 저장소 B 에만 쓰면 React 렌더가 0회라 memo 가 갱신되지 않고, 그 뒤 memo deps 와 무관한
 * 리렌더(폭 변경 등)가 `__g7PendingLocalState` 를 null 로 지우면 base 가 stale 인 채 남는다.
 *
 * 그 stale 스냅샷을 그대로 pending 에 실으면, 이어지는 `setLocal` 이
 * `currentSnapshot = pendingState || baseLocal`(G7CoreGlobals) 로 그것을 채택해
 * 저장소 B 를 통째 교체한다 — 편집기 본문이 예외도 콘솔 에러도 없이 사라진다.
 *
 * 그래서 pending 은 **렌더러가 화면에 쓰는 것과 같은 순서**로 합성한다.
 * `extendedDataContext._local` 이 `dataContext._local → dynamicState → __g7ForcedLocalFields`
 * 순으로 합성하는 것과 동형이며, pending 은 `getLocal()` 이 읽는 "화면과 같은 전체 스냅샷"
 * 이어야 하므로 이 정합이 맞다.
 *
 * `__g7ForcedLocalFields` 는 `setLocal` 이 쓴 필드만 담고(engine-v1.17.4 · 사례 11),
 * 자동바인딩의 매 키입력이 자기 경로로 그것을 갱신하므로 stale 이 되지 않는다.
 * 방금 입력한 경로만 마지막에 다시 얹어, forced 의 직전 값이 입력을 되돌리지 못하게 한다.
 *
 * 저장소 A 경로(`parentFormContext.setState`)에는 적용하지 않는다 — 그쪽 base 를 바꾸는 것이
 * 2026-04-22 에 로그인 폼 email 손실로 철회된 수정이다(사례 36 이력).
 *
 * @param update 저장소 A 기반 전체 스냅샷 (`setNestedValue(parentFormContext.state, path, value)`)
 * @param forced `__g7ForcedLocalFields` — setLocal 이 소유한 필드만 담긴 오버레이
 * @param fullPath 방금 입력된 필드 경로 (`${dataKey}.${name}`)
 * @param newValue 방금 입력된 값
 * @returns pending 에 실을 스냅샷 (인자를 변이하지 않음)
 *
 * @since engine-v1.63.4
 */
export const composeAutoBindingPendingSnapshot = (
  update: Record<string, any>,
  forced: unknown,
  fullPath: string,
  newValue: any
): Record<string, any> => {
  if (!forced || typeof forced !== 'object' || Array.isArray(forced)) return update;
  const merged = deepMergeState(update, forced as Record<string, any>);
  return setNestedValue(merged, fullPath, newValue);
};

/**
 * setLocal()이 업데이트한 키를 localDynamicState에서 재귀적으로 제거
 *
 * setLocal()은 dataContext._local을 직접 업데이트하므로,
 * localDynamicState에 남은 stale 값이 deepMergeState에서 우선 적용되는 것을 방지합니다.
 * 객체 키는 재귀적으로 처리하고, 배열/원시값은 해당 키를 삭제합니다.
 *
 * 제거된 것이 하나도 없으면 **원본 참조를 그대로 반환**합니다 (@since engine-v1.54.8).
 * 호출부가 참조 비교로 "실제 제거 여부" 를 판정하기 때문입니다 — 내용이 같은데 사본을
 * 새로 만들면 그 판정이 거짓 양성이 되어 불필요한 상태 갱신·캐시 무효화가 상시 발생합니다.
 * 제거가 일어난 경우에도 변경이 없는 형제 가지는 참조를 보존합니다.
 *
 * @param target localDynamicState (제거 대상)
 * @param keysToRemove setLocal이 업데이트한 키 구조
 * @returns 해당 키가 제거된 새 객체 (제거가 없으면 target 원본 참조)
 */
export const removeMatchingLeafKeys = (
  target: Record<string, any>,
  keysToRemove: Record<string, any>
): Record<string, any> => {
  let result: Record<string, any> | null = null;
  const ensureCopy = (): Record<string, any> => {
    if (result === null) result = { ...target };

    return result;
  };

  for (const key of Object.keys(keysToRemove)) {
    if (!(key in target)) continue;

    const removeValue = keysToRemove[key];
    const targetValue = target[key];

    if (
      removeValue !== null &&
      typeof removeValue === 'object' &&
      !Array.isArray(removeValue) &&
      targetValue !== null &&
      typeof targetValue === 'object' &&
      !Array.isArray(targetValue)
    ) {
      // 양쪽 모두 객체: 재귀적으로 처리
      const cleaned = removeMatchingLeafKeys(targetValue, removeValue);
      // 하위에서 제거된 것이 없으면(참조 동일) 이 가지는 손대지 않는다.
      if (cleaned === targetValue) continue;

      if (Object.keys(cleaned).length === 0) {
        delete ensureCopy()[key];
      } else {
        ensureCopy()[key] = cleaned;
      }
    } else {
      // 리프 값 또는 배열: 해당 키 삭제
      delete ensureCopy()[key];
    }
  }

  return result ?? target;
};

/**
 * CSS 문자열을 React style 객체로 변환
 *
 * React에서 style prop은 객체여야 하므로, 레이아웃에서 문자열로 정의된
 * CSS 스타일을 자동으로 객체로 변환합니다.
 *
 * @param cssString CSS 문자열 (예: "background-color: #84CC16; color: red")
 * @returns React.CSSProperties 객체
 *
 * @example
 * parseCSSStringToStyleObject("background-color: #84CC16; color: red")
 * // { backgroundColor: '#84CC16', color: 'red' }
 */
const parseCSSStringToStyleObject = (cssString: string): React.CSSProperties => {
  const style: Record<string, string> = {};

  // 세미콜론으로 분리하여 각 선언 처리
  const declarations = cssString.split(';').filter(d => d.trim());

  for (const declaration of declarations) {
    const colonIndex = declaration.indexOf(':');
    if (colonIndex === -1) continue;

    const property = declaration.substring(0, colonIndex).trim();
    const value = declaration.substring(colonIndex + 1).trim();

    if (property && value) {
      // CSS 속성명을 camelCase로 변환 (background-color -> backgroundColor)
      const camelCaseProperty = property.replace(/-([a-z])/g, (_, letter) => letter.toUpperCase());
      style[camelCaseProperty] = value;
    }
  }

  return style as React.CSSProperties;
};

/**
 * ErrorBoundary Props
 */
interface ErrorBoundaryProps {
  children: React.ReactNode;
  componentId?: string;
  componentName?: string;
  fallback?: React.ReactNode;
  /**
   * 렌더 문맥의 `route` — 오류 상태일 때 값이 바뀌면 자식을 다시 그린다 (engine-v1.94.0).
   * 렌더 문맥의 객체를 그대로 넘긴다(새 객체를 만들지 않는다).
   */
  route?: unknown;
  /** 렌더 문맥의 `query` — `route` 와 같은 계약 (engine-v1.94.0) */
  query?: unknown;
}

/**
 * ErrorBoundary State
 */
interface ErrorBoundaryState {
  hasError: boolean;
  error: Error | null;
  /** 마지막으로 본 `route`·`query` 참조 — 오류가 난 렌더의 값이 남는다 (engine-v1.94.0) */
  route?: unknown;
  query?: unknown;
  /**
   * 커밋 뒤 다시 그려 볼 오류인지 (engine-v1.94.0) — 경로·쿼리가 바뀐 오류, 화면이 데이터를 받는 중(`transitionManager.getIsPending()`)에
   * 난 실패. 다시 그리기는 렌더 중이 아니라 커밋 뒤(받기가 끝났으면 곧바로, 아니면 받기 끝 알림 때) 전환 갱신으로 한다.
   */
  provisional?: boolean;
}

/**
 * 오류 경계가 경로·쿼리 변경을 판정하는 값 — 렌더 문맥의 `route`·`query` 는 문자열·배열만 담는 평범한 객체다.
 *
 * @param route 렌더 문맥의 route
 * @param query 렌더 문맥의 query
 * @returns 비교용 문자열(직렬화하지 못하면 null — 그때는 참조가 바뀐 것을 변경으로 본다)
 * @since engine-v1.94.0
 */
function routeQueryKey(route: unknown, query: unknown): string | null {
  try {
    return JSON.stringify([route ?? null, query ?? null]);
  } catch {
    return null;
  }
}

/**
 * 컴포넌트 레벨 에러를 처리하는 ErrorBoundary
 *
 * 렌더링 중 발생하는 에러를 캐치하여 에러 UI를 표시합니다.
 * 전체 페이지가 깨지는 것을 방지하고, 해당 컴포넌트만 에러 상태로 표시합니다.
 *
 * 오류 상태는 화면의 경로·쿼리(렌더 문맥 `route`·`query`)가 오류 때와 달라지면 풀고 자식을 다시 그린다 (engine-v1.94.0).
 * 같은 레이아웃 안의 SPA 이동(쿼리만 바꾸는 탭 전환, 같은 레이아웃의 다른 경로)은 노드를 다시 마운트하지 않아, 종전에는
 * 새 화면의 데이터가 정상이어도 「컴포넌트 로드 실패」 박스가 새로고침 전까지 남았다.
 * - 정상 경계는 손대지 않는다 — 참조만 기록하고 자식을 다시 마운트하지 않는다.
 * - 값이 같은 새 객체(같은 탭을 다시 누름)는 변경으로 보지 않는다.
 * - 다시 그리기는 렌더 중(`getDerivedStateFromProps`)에 하지 않는다. 렌더 중에는 「커밋 뒤 다시 그림」 표시만 하고, 커밋 뒤 받기가
 *   끝났으면 곧바로, 아니면 받기 끝 알림(`transitionManager`, 그 상태의 경계만 구독) 때 전환 갱신(`React.startTransition`)으로 다시
 *   그린다. 같은 화면 쿼리 이동(`handleRouteChange` 의 같은 화면 판정)은 첫 렌더에 앞 화면의 progressive 값을 이어 그린다. 그 렌더는
 *   전환 렌더라 응답이 빠르면 렌더가 끝나기 전에 응답이 모두 와 받는 중 표시가 꺼진다 — 렌더 중에 지금의 표시를 보고 다시 그리면
 *   이 렌더의 옛 값으로 던지고, React 가 예약된 새 값으로 루트를 동기로 다시 그려 회복 오류를 알린다. 커밋 뒤의 전환 갱신은
 *   받는 중 표시가 꺼지기 전에 예약된 화면 갱신(전환 갱신)과 같은 렌더에서 그려진다.
 * - 받기가 끝난 뒤(받는 중 표시가 꺼진 때)의 실패는 확정이다 — 다음 경로·쿼리 변경 전까지 다시 시도하지 않는다(루프 없음).
 * - 판정은 주소(`window.location`)가 아니라 렌더 문맥 값으로 한다 — 쿼리 갱신은 주소를 먼저 바꾸고 데이터를 받은 뒤 새 `query` 를
 *   싣는다(`TemplateApp.updateQueryParams` → `applyQueryContextToScreen`). 주소로 판정하면 옛 데이터로 먼저 다시 그린다.
 */
class ComponentErrorBoundary extends Component<ErrorBoundaryProps, ErrorBoundaryState> {
  /** 받기가 끝나기를 기다리는 구독 해제 함수 — 「커밋 뒤 다시 그림」 오류 상태일 때만 둔다 */
  private unwatchPending: (() => void) | null = null;

  constructor(props: ErrorBoundaryProps) {
    super(props);
    this.state = { hasError: false, error: null, route: props.route, query: props.query };
  }

  static getDerivedStateFromError(error: Error): Partial<ErrorBoundaryState> {
    return { hasError: true, error, provisional: transitionManager.getIsPending() };
  }

  static getDerivedStateFromProps(props: ErrorBoundaryProps, state: ErrorBoundaryState): Partial<ErrorBoundaryState> | null {
    if (props.route === state.route && props.query === state.query) {
      return null;
    }
    if (state.hasError) {
      const previousKey = routeQueryKey(state.route, state.query);
      if (previousKey === null || previousKey !== routeQueryKey(props.route, props.query)) {
        // 경로·쿼리가 바뀌었다 — 이 렌더의 값은 앞 화면 값일 수 있어 커밋 뒤에 다시 그린다
        return { route: props.route, query: props.query, provisional: true };
      }
    }

    // 정상 경계·같은 값의 새 객체 — 참조만 맞춘다
    return { route: props.route, query: props.query };
  }

  componentDidCatch(error: Error, errorInfo: ErrorInfo): void {
    logger.error(
      `컴포넌트 렌더링 에러 (ID: ${this.props.componentId}, Name: ${this.props.componentName}):`,
      error,
      errorInfo
    );
    this.syncPendingWatch();
  }

  componentDidUpdate(): void {
    this.syncPendingWatch();
  }

  componentWillUnmount(): void {
    this.stopPendingWatch();
  }

  /**
   * 「커밋 뒤 다시 그림」 오류 상태면 받기가 끝났을 때 곧바로, 아니면 받기 끝 알림 때 다시 그린다 (engine-v1.94.0).
   * 정상 경계·확정 오류 경계는 구독하지 않는다.
   */
  private syncPendingWatch(): void {
    const needed = this.state.hasError && this.state.provisional === true;
    if (!needed) {
      this.stopPendingWatch();
      return;
    }
    if (this.unwatchPending) {
      return;
    }
    this.unwatchPending = transitionManager.subscribe((isPending: boolean) => {
      if (!isPending) {
        this.retryAfterSettled();
      }
    });
    // 받는 중이 아니면(이미 끝났으면 알림이 오지 않는다) 곧바로
    if (!transitionManager.getIsPending()) {
      this.retryAfterSettled();
    }
  }

  private stopPendingWatch(): void {
    if (this.unwatchPending) {
      this.unwatchPending();
      this.unwatchPending = null;
    }
  }

  /**
   * 받기가 끝난 뒤 한 번 다시 그린다 — 전환 갱신으로 내어 받은 값의 화면 갱신(`updateTemplateData` 의 전환 갱신)과 같은 렌더에서
   * 그려지게 한다. 또 실패하면 그때는 받는 중이 아니므로 확정 오류가 된다.
   */
  private retryAfterSettled(): void {
    this.stopPendingWatch();
    React.startTransition(() => {
      this.setState((current) => (current.hasError && current.provisional
        ? { hasError: false, error: null, provisional: false }
        : null));
    });
  }

  render(): React.ReactNode {
    if (this.state.hasError) {
      // 커스텀 fallback이 있으면 사용
      if (this.props.fallback) {
        return this.props.fallback;
      }

      // 기본 에러 UI - 컴포넌트 로드 실패 메시지
      return (
        <div className="p-4 my-2 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-red-800 dark:text-red-400">
          <div className="font-semibold mb-1">
            컴포넌트 로드 실패
          </div>
          <div className="text-xs opacity-80">
            {this.props.componentName && `[${this.props.componentName}] `}
            데이터를 표시할 수 없습니다.
          </div>
          {this.state.error && (
            <details className="mt-2">
              <summary className="cursor-pointer text-xs opacity-70 hover:opacity-100">
                상세 정보
              </summary>
              <div className="mt-1 p-2 bg-red-100 dark:bg-red-900/30 rounded text-xs font-mono whitespace-pre-wrap break-all">
                {this.state.error.message}
              </div>
            </details>
          )}
        </div>
      );
    }

    return this.props.children;
  }
}

/**
 * 컴포넌트 정의 인터페이스
 */
export interface ComponentDefinition {
  /** 컴포넌트 고유 ID — 선택. 실제 레이아웃 컴포넌트 대부분은 id 없이 쓴다 */
  id?: string;

  /** 컴포넌트 타입 (basic, composite, layout, extension_point) */
  type: 'basic' | 'composite' | 'layout' | 'extension_point';

  /** 컴포넌트 이름 (ComponentRegistry에 등록된 이름 또는 extension_point 이름) */
  name: string;

  /** 컴포넌트에 전달할 props */
  props?: Record<string, any>;

  /** 데이터 바인딩 정의 */
  data_binding?: Record<string, string>;

  /** 인라인 스타일 */
  style?: React.CSSProperties;

  /** 이벤트 액션 정의 */
  actions?: any[];

  /** 자식 컴포넌트 (컴포넌트 정의 또는 텍스트 노드) */
  children?: (ComponentDefinition | string)[];

  /** 간편 텍스트 속성 (children 대신 사용 가능) */
  text?: string;

  /** 반복 렌더링 설정 */
  iteration?: {
    /** 데이터 소스 경로 (예: "products.data") */
    source: string;
    /** 반복 아이템 변수명 (예: "product") */
    item_var: string;
    /** 인덱스 변수명 (선택, 예: "index") */
    index_var?: string;
  };

  /**
   * base 컴포넌트 마킹 (extends 기반 레이아웃에서 LayoutService가 자동 설정)
   *
   * true이면 SPA 네비게이션 시 stable key → 컴포넌트 보존(update)
   * 슬롯 children(페이지 고유 컴포넌트)에는 미설정 → layout_name key → remount
   *
   * @since engine-v1.24.8
   */
  _fromBase?: boolean;

  /** 조건부 렌더링 표현식 (예: "{{user.isAdmin}}") */
  if?: string;

  /**
   * 조건부 렌더링 (if의 별칭 — 컴포넌트 내부 children에서 관례적 사용)
   * 엔진 prop 사전 해석으로 boolean이 될 수 있음
   * @since engine-v1.21.1
   */
  condition?: string | boolean;

  /**
   * 복합 조건부 렌더링 (if의 상위 호환)
   *
   * 지원 형식:
   * - 문자열: 기존 if와 동일 (예: "{{user.isAdmin}}")
   * - AND 그룹: { and: ["{{cond1}}", "{{cond2}}"] } - 모든 조건 true일 때 렌더링
   * - OR 그룹: { or: ["{{cond1}}", "{{cond2}}"] } - 하나라도 true면 렌더링
   * - if/else 체인: [{ if: "{{cond1}}" }, { if: "{{cond2}}" }] - 하나라도 true면 렌더링
   *
   * @since engine-v1.10.0
   */
  conditions?: ConditionsProperty;

  /**
   * 데이터 로딩 중 blur 효과 적용 설정
   *
   * 지원 형식:
   * - boolean: true면 모든 데이터 소스 로딩 완료까지 blur
   * - string: 표현식 (예: "{{_global.isSaving}}")이 truthy일 때 blur
   * - object: 세부 설정
   *   - enabled: blur 활성화 여부
   *   - data_sources: 특정 데이터 소스만 체크 (문자열 또는 배열)
   */
  blur_until_loaded?: boolean | string | {
    enabled: boolean;
    data_sources?: string | string[];
  };

  /**
   * 폼 자동 바인딩을 위한 데이터 키
   *
   * 이 속성이 설정되면 자식 Input/Select/Textarea 컴포넌트에서
   * name prop을 기반으로 자동 value/onChange 바인딩이 활성화됩니다.
   *
   * 예: dataKey="form" + name="email" → _local.form.email에 바인딩
   */
  dataKey?: string;

  /**
   * 변경 사항 추적 여부 (dataKey와 함께 사용)
   *
   * true이면 입력 시 _local.hasChanges를 자동으로 true로 설정
   */
  trackChanges?: boolean;

  /**
   * 자동 바인딩 debounce 설정 (dataKey와 함께 사용)
   *
   * 밀리초 단위로 설정하면 onChange 핸들러가 debounce됩니다.
   * 빈번한 입력 시 성능 최적화에 사용됩니다.
   *
   * @example
   * { "dataKey": "form", "debounce": 300 }
   */
  debounce?: number;

  /**
   * 컴포넌트 생명주기 핸들러
   *
   * 이벤트 기반 actions와 달리, 컴포넌트의 마운트/언마운트 시점에 실행됩니다.
   * form, _local 등 컴포넌트 상태에 접근할 수 있습니다.
   */
  lifecycle?: {
    /** 컴포넌트 마운트 시 실행할 액션 목록 */
    onMount?: ActionDefinition[];
    /** 컴포넌트 언마운트 시 실행할 액션 목록 */
    onUnmount?: ActionDefinition[];
  };

  /**
   * 컴포넌트 이벤트 구독 설정
   *
   * 다른 컴포넌트에서 emitEvent로 발생한 이벤트를 구독합니다.
   * 컴포넌트 마운트 시 자동 구독, 언마운트 시 자동 해제됩니다.
   *
   * 이벤트 데이터는 핸들러에서 {{_eventData}}로 접근할 수 있습니다.
   *
   * @since engine-v1.11.0
   *
   * @example
   * ```json
   * {
   *   "onComponentEvent": [
   *     {
   *       "event": "upload:site_logo",
   *       "handler": "refetchDataSource",
   *       "params": { "id": "site_settings" }
   *     },
   *     {
   *       "event": "form:submitted",
   *       "handler": "setState",
   *       "params": {
   *         "target": "_local",
   *         "value": { "showSuccess": true }
   *       }
   *     },
   *     {
   *       "event": "cart:changed",
   *       "handler": "sequence",
   *       "actions": [
   *         { "handler": "setState", "params": { "target": "local", "cartDirty": true } },
   *         { "handler": "refetchDataSource", "params": { "dataSourceId": "cart" } }
   *       ]
   *     },
   *     {
   *       "event": "order:status",
   *       "handler": "conditions",
   *       "conditions": [
   *         { "if": "{{_eventData.status === 'paid'}}", "then": { "handler": "toast", "params": { "type": "success", "message": "$t:order.paid" } } }
   *       ]
   *     }
   *   ]
   * }
   * ```
   *
   * 항목은 `event` + 일반 액션 키 전부다 — 버튼 클릭과 같이 sequence·conditions·switch·if·actionRef·
   * target·resultTo·onSuccess·onError·errorHandling 이 동작한다(engine-v1.80.0). 처리 결과는 보낸 쪽
   * `_local._eventResult` 에 담긴다. `debounce`·`key`·`stopPropagation` 은 사용자가 직접 누르는 진입점에서만
   * 효과가 있어 이 자리에서는 무시된다.
   */
  onComponentEvent?: Array<Omit<ActionDefinition, 'type'> & {
    /** 구독할 이벤트 이름 (예: "upload:site_logo", "form:submitted") */
    event: string;
    /** 형식 값 — 엔진이 `click` 으로 채운다 */
    type?: ActionDefinition['type'];
  }>;

  /**
   * 반응형 오버라이드 설정
   *
   * Breakpoint별로 props, children, text, if, iteration을 오버라이드할 수 있습니다.
   *
   * 프리셋:
   * - mobile: 0-767px
   * - tablet: 768-1023px
   * - desktop: 1024px+
   *
   * 커스텀 범위:
   * - "0-599": 0px ~ 599px
   * - "600-899": 600px ~ 899px
   * - "1200-": 1200px 이상
   * - "-599": 599px 이하
   */
  responsive?: {
    [breakpoint: string]: {
      /** 오버라이드할 props (얕은 머지: 지정한 속성만 대체) */
      props?: Record<string, any>;
      /** 완전 교체할 children */
      children?: (ComponentDefinition | string)[];
      /** 완전 교체할 text */
      text?: string;
      /** 완전 교체할 조건부 렌더링 표현식 */
      if?: string;
      /** 완전 교체할 반복 렌더링 설정 */
      iteration?: {
        source: string;
        item_var: string;
        index_var?: string;
      };
      /**
       * 구간에서 바뀐 클래스만 기본 className 에 덧붙인다 (충돌 교체형, `mergeClasses` 규칙).
       * 바인딩을 해석한 뒤 합친다. `props.className` 구간 값이 있으면 그 위에 덧붙인다.
       * @since engine-v1.98.0
       */
      classMerge?: string;
      /** 구간에서 기본 classMap 대신 쓸 classMap (@since engine-v1.98.0 — 종전에는 무시됐다) */
      classMap?: ComponentDefinition['classMap'];
    };
  };

  /**
   * 동적 슬롯 ID
   *
   * 컴포넌트를 원래 위치 대신 지정된 SlotContainer로 렌더링합니다.
   * 표현식을 지원하여 동적으로 슬롯을 결정할 수 있습니다.
   *
   * @since engine-v1.10.0
   *
   * @example
   * ```json
   * {
   *   "slot": "{{(_local.visibleFilters || []).includes('category') ? 'basic_filters' : 'detail_filters'}}"
   * }
   * ```
   */
  slot?: string;

  /**
   * 슬롯 내 정렬 순서
   *
   * 같은 슬롯에 여러 컴포넌트가 등록된 경우 정렬 순서를 결정합니다.
   * 낮은 값이 먼저 렌더링됩니다. (기본값: 0)
   *
   * @since engine-v1.10.0
   *
   * @example
   * ```json
   * {
   *   "slot": "basic_filters",
   *   "slotOrder": 1
   * }
   * ```
   */
  slotOrder?: number;

  /**
   * 컴포넌트 전용 커스텀 레이아웃 정의
   *
   * 컴포넌트 내부에서 커스텀 렌더링이 필요한 영역을 정의합니다.
   * 부모-자식 페이지 레이아웃을 위한 slots와는 별개의 용도입니다.
   *
   * 각 키는 컴포넌트에서 정의한 렌더링 영역 이름이며,
   * 값은 해당 영역에 렌더링할 컴포넌트 정의 배열입니다.
   *
   * DynamicRenderer에서 이 속성을 처리하여 컴포넌트 props로 변환합니다.
   * 예: component_layout.item → children prop (item 컨텍스트와 함께 렌더링)
   *
   * @since engine-v1.11.0
   *
   * @example
   * ```json
   * {
   *   "type": "composite",
   *   "name": "RichSelect",
   *   "props": { "options": "{{files}}" },
   *   "component_layout": {
   *     "item": [
   *       { "type": "basic", "name": "Div", "children": [...] }
   *     ],
   *     "selected": [
   *       { "type": "basic", "name": "Span", "text": "{{item.name}}" }
   *     ]
   *   }
   * }
   * ```
   */
  component_layout?: Record<string, (ComponentDefinition | string)[]>;

  /**
   * 확장 자식 컴포넌트 정의 (DataGrid 등에서 사용)
   *
   * DataGrid의 행 확장 영역에서 렌더링할 컴포넌트 정의 배열입니다.
   * 이 속성이 있는 컴포넌트에는 __componentContext prop이 자동 전달되어
   * 확장 영역 내 액션에서 부모 컴포넌트의 상태를 업데이트할 수 있습니다.
   *
   * @since engine-v1.12.0
   */
  expandChildren?: (ComponentDefinition | string)[];

  /**
   * 조건부 스타일 매핑 (classMap)
   *
   * 동적 값에 따라 다른 CSS 클래스를 적용합니다.
   * 중첩 삼항 연산자를 사용하는 복잡한 className 표현식을 대체합니다.
   *
   * @since engine-v1.13.0
   *
   * @example
   * ```json
   * {
   *   "classMap": {
   *     "base": "px-2 py-1 rounded-full text-xs font-medium",
   *     "variants": {
   *       "success": "bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400",
   *       "danger": "bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400",
   *       "warning": "bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400"
   *     },
   *     "key": "{{row.status}}",
   *     "default": "bg-gray-100 text-gray-600"
   *   }
   * }
   * ```
   */
  classMap?: {
    /** 항상 적용되는 기본 클래스 */
    base?: string;
    /** 키 값에 따른 클래스 변형 */
    variants: Record<string, string>;
    /** 변형을 결정하는 키 표현식 (예: "{{row.status}}") */
    key: string;
    /** 매칭되는 변형이 없을 때 사용할 기본 클래스 */
    default?: string;
  };

  /**
   * 격리된 상태 스코프 정의
   *
   * 이 속성이 있으면 컴포넌트가 IsolatedStateProvider로 래핑되어
   * 독립적인 상태 스코프를 가집니다. 상태 변경 시 해당 스코프 내의
   * 컴포넌트만 리렌더링됩니다.
   *
   * {{_isolated.xxx}} 바인딩으로 격리된 상태에 접근할 수 있습니다.
   *
   * @since engine-v1.12.0
   *
   * @example
   * ```json
   * {
   *   "type": "basic",
   *   "name": "Div",
   *   "isolatedState": {
   *     "selectedCategories": [null, null, null, null],
   *     "categoryStep": 1
   *   },
   *   "children": [...]
   * }
   * ```
   */
  isolatedState?: Record<string, any>;

  /**
   * 격리된 상태 스코프 ID (DevTools 식별용)
   *
   * 지정하지 않으면 자동 생성됩니다.
   * DevTools에서 격리된 상태를 식별하는 데 사용됩니다.
   *
   * @since engine-v1.12.0
   *
   * @example
   * ```json
   * {
   *   "isolatedState": { "selected": null },
   *   "isolatedScopeId": "category-selector"
   * }
   * ```
   */
  isolatedScopeId?: string;

  /**
   * 정렬 가능한 리스트 렌더링 설정
   *
   * @dnd-kit 기반의 드래그앤드롭 정렬 기능을 제공합니다.
   * iteration과 유사하게 배열 데이터를 렌더링하되, 드래그로 순서 변경이 가능합니다.
   *
   * @since engine-v1.14.0
   *
   * @example
   * ```json
   * {
   *   "sortable": {
   *     "source": "{{_local.form.additional_options}}",
   *     "itemKey": "id",
   *     "strategy": "verticalList",
   *     "handle": "[data-drag-handle]"
   *   },
   *   "itemTemplate": {
   *     "type": "basic",
   *     "name": "Div",
   *     "children": [...]
   *   },
   *   "actions": [{
   *     "event": "onSortEnd",
   *     "handler": "setState",
   *     "params": {
   *       "target": "local",
   *       "form.additional_options": "{{$sortedItems}}"
   *     }
   *   }]
   * }
   * ```
   */
  sortable?: {
    /** 데이터 소스 (배열 바인딩 표현식, 예: "{{_local.form.items}}") */
    source: string;
    /** 아이템 고유 키 필드명 (기본값: 'id') */
    itemKey?: string;
    /** 정렬 전략: verticalList | horizontalList | rectSorting (기본값: 'verticalList') */
    strategy?: 'verticalList' | 'horizontalList' | 'rectSorting';
    /** 드래그 핸들 CSS 선택자 (없으면 전체 아이템이 드래그 가능) */
    handle?: string;
    /** 아이템 변수명 (기본값: '$item') */
    itemVar?: string;
    /** 인덱스 변수명 (기본값: '$index') */
    indexVar?: string;
    /**
     * 아이템을 감쌀 HTML 요소 (예: 표 행 정렬의 "tr") — 지정하면 itemTemplate 의 children 을 이 요소 안에 바로 그린다
     */
    wrapperElement?: keyof React.JSX.IntrinsicElements;
  };

  /**
   * sortable 사용 시 각 아이템의 템플릿
   *
   * sortable과 함께 사용됩니다.
   * 아이템 컨텍스트 변수 ($item, $index)를 사용하여 각 아이템을 렌더링합니다.
   *
   * @since engine-v1.14.0
   */
  itemTemplate?: ComponentDefinition;

  /**
   * Extension Point에서 전달받은 props
   *
   * 백엔드 LayoutExtensionService에서 extension_point 컴포넌트의 props를
   * 주입된 컴포넌트에 전달할 때 사용됩니다.
   * 데이터 바인딩에서 {{extensionPointProps.xxx}}로 접근할 수 있습니다.
   *
   * @since engine-v1.15.0
   *
   * @example
   * ```json
   * // extension_point 정의 (_tab_basic_info.g7.html)
   * {
   *   "type": "extension_point",
   *   "name": "address_search_slot",
   *   "props": {
   *     "onAddressSelect": {
   *       "handler": "setState",
   *       "params": { "form.zipcode": "{{$event.zonecode}}" }
   *     }
   *   }
   * }
   *
   * // 플러그인 extension JSON에서 사용
   * {
   *   "callbackAction": "{{extensionPointProps.onAddressSelect}}"
   * }
   * ```
   */
  extensionPointProps?: Record<string, any>;

  /**
   * Extension Point에서 전달받은 콜백 액션 객체
   *
   * 백엔드 LayoutExtensionService에서 extension_point 컴포넌트의 callbacks를
   * 주입된 컴포넌트에 전달할 때 사용됩니다.
   * extensionPointProps와 달리 표현식 평가 없이 그대로 전달됩니다.
   * (ActionDispatcher가 실행 시점에 평가)
   *
   * 데이터 바인딩에서 {{extensionPointCallbacks.xxx}}로 접근할 수 있습니다.
   *
   * @since engine-v1.28.0
   */
  extensionPointCallbacks?: Record<string, any>;
}

/**
 * DynamicRenderer Props
 */
export interface DynamicRendererProps {
  /** 렌더링할 컴포넌트 정의 */
  componentDef: ComponentDefinition;

  /** 데이터 컨텍스트 (바인딩에 사용) */
  dataContext: Record<string, any>;

  /** 번역 컨텍스트 */
  translationContext: TranslationContext;

  /** 컴포넌트 레지스트리 — 이름으로 컴포넌트·메타데이터를 찾는 면만 쓴다(ComponentRegistry 인스턴스가 보통) */
  registry: ComponentLookup;

  /** DataBindingEngine 인스턴스 */
  bindingEngine: DataBindingEngine;

  /** TranslationEngine 인스턴스 */
  translationEngine: TranslationEngine;

  /** ActionDispatcher 인스턴스 */
  actionDispatcher: ActionDispatcher;

  /**
   * 부모 컴포넌트 컨텍스트 (state, setState)
   *
   * 레이아웃 수준에서 상태를 공유하기 위해 사용됩니다.
   * 전달되면 자체 상태 대신 부모의 상태를 사용합니다.
   */
  parentComponentContext?: {
    state: Record<string, any>;
    setState: (updates: Record<string, any>) => void;
    /**
     * 부모의 extendedDataContext (engine-v1.19.1). renderChildren 경로에서는 자식 dataContext 와
     * 같은 객체다 — computed 스코프 물려받기 조건 (a) 가 이 동일성을 본다(engine-v1.74.0).
     */
    parentDataContext?: Record<string, any>;
    /** 부모 렌더러의 렌더 환경 ref (engine-v1.75.2, 공개 #141) — 번역 문맥이 빠진 자식이 이어받는다 */
    renderEnvRef?: { current: RenderEnvironment | null };
  };

  /**
   * 부모 폼 컨텍스트 (prop으로 전달)
   *
   * React Context 대신 prop으로 전달하여 useMemo 타이밍 문제를 해결합니다.
   * FormProvider로 감싸기 전에 자식이 렌더링되는 문제를 우회합니다.
   */
  parentFormContextProp?: FormContextValue;

  /**
   * 부모 데이터 컨텍스트 ($parent 바인딩용)
   *
   * 모달 등 자식 레이아웃에서 부모의 상태(_local, _global, _computed)에
   * 접근할 수 있도록 부모의 extendedDataContext를 전달합니다.
   *
   * 레이아웃 JSON에서 {{$parent._local.xxx}} 형태로 사용합니다.
   *
   * @since engine-v1.16.0
   */
  parentDataContext?: Record<string, any>;

  /**
   * 루트 렌더러 여부
   *
   * 레이아웃 최상위 렌더러만 true, 자식 DynamicRenderer 에서는 false 로 전달됩니다.
   * 렌더러는 이 값을 읽지 않습니다 — 슬롯 공급자(SlotProvider)는 호출자(renderTemplate/updateTemplateData)가
   * 바깥에서 감싸고, 이중 래핑을 막으려고 여기서는 감싸지 않습니다. 호출자 호환을 위해 prop 은 남겨 둡니다.
   */
  isRootRenderer?: boolean;

  /**
   * iteration 컨텍스트 내부 여부
   *
   * true이면 props 바인딩 해석 시 캐시를 사용하지 않습니다.
   * iteration 내에서 같은 표현식이 다른 컨텍스트로 평가되어야 하므로
   * 캐시를 사용하면 첫 번째 아이템의 값이 재사용되는 버그가 발생합니다.
   *
   * @since engine-v1.15.0
   */
  isInsideIteration?: boolean;

  /**
   * 위지윅 편집 모드 여부
   *
   * true이면 컴포넌트에 data-editor-id 속성을 추가하고,
   * 편집기 오버레이가 컴포넌트를 식별할 수 있게 합니다.
   *
   * @since engine-v1.11.0
   */
  isEditMode?: boolean;

  /**
   * 편집 모드에서 컴포넌트 선택 핸들러
   *
   * 컴포넌트가 클릭되면 호출됩니다.
   * 편집기에서 해당 컴포넌트를 선택 상태로 표시합니다.
   *
   * @since engine-v1.11.0
   */
  onComponentSelect?: (componentId: string, event: React.MouseEvent) => void;

  /**
   * 편집 모드에서 컴포넌트 호버 핸들러
   *
   * 마우스가 컴포넌트 위로 이동하면 호출됩니다.
   * 편집기에서 해당 컴포넌트를 하이라이트합니다.
   *
   * @since engine-v1.11.0
   */
  onComponentHover?: (componentId: string | null, event: React.MouseEvent) => void;

  /**
   * 편집 모드에서 드래그 시작 핸들러
   *
   * 컴포넌트가 드래그되기 시작할 때 호출됩니다.
   * 프리뷰 캔버스에서 컴포넌트를 드래그하여 이동할 수 있게 합니다.
   *
   * @since engine-v1.12.0
   */
  onDragStart?: (componentId: string, event: React.DragEvent) => void;

  /**
   * 편집 모드에서 드래그 종료 핸들러
   *
   * 드래그가 종료되면 호출됩니다.
   *
   * @since engine-v1.12.0
   */
  onDragEnd?: (event: React.DragEvent) => void;

  /**
   * 컴포넌트 인덱스 경로 (WYSIWYG 편집기용)
   *
   * 레이아웃 트리에서 컴포넌트의 위치를 나타내는 경로입니다.
   * 예: "0", "0.children.2", "0.children.2.children.0"
   *
   * ID가 없는 컴포넌트를 편집할 때 경로 기반으로 식별합니다.
   *
   * @since engine-v1.13.0
   */
  componentPath?: string;

  /**
   * 레이아웃 key (SPA 네비게이션 시 children remount용)
   *
   * extends 기반 레이아웃에서 _fromBase가 아닌 children의 key에
   * suffix로 포함되어 페이지 전환 시 remount를 보장합니다.
   *
   * @since engine-v1.24.8
   */
  layoutKey?: string;
}

/**
 * DynamicRenderer 에러 클래스
 */
export class DynamicRendererError extends Error {
  constructor(
    message: string,
    public componentId?: string,
    public componentName?: string
  ) {
    super(message);
    this.name = 'DynamicRendererError';
  }
}

/**
 * DynamicRenderer 컴포넌트
 *
 * JSON 정의를 기반으로 React 컴포넌트를 동적으로 렌더링합니다.
 * 재귀적 구조, 반복, 조건부 렌더링을 지원합니다.
 */
const DynamicRenderer: React.FC<DynamicRendererProps> = memo(
  ({
    componentDef,
    dataContext,
    translationContext: translationContextProp,
    registry,
    bindingEngine,
    translationEngine,
    actionDispatcher,
    parentComponentContext,
    parentFormContextProp,
    parentDataContext,
    isInsideIteration = false,
    isEditMode = false,
    onComponentSelect,
    onComponentHover,
    onDragStart,
    onDragEnd,
    componentPath,
    layoutKey,
  }) => {
    // 번역 문맥이 빠진 렌더러는 부모 렌더러의 렌더 환경에서 이어받는다 (engine-v1.95.0).
    // 컴포넌트가 배열 prop 의 정의를 엔진 렌더러로 직접 그릴 때(Modal 고정 하단 등) 번역 문맥을 못 넘기면, 식 안의 `$t:` 를 풀다가
    // getTranslation 이 templateId 를 구조 분해하며 던져 그 칸이 「컴포넌트 로드 실패」 로 그려졌다. 정의를 skipBindingKeys 로 원문 그대로
    // 넘기게 되면서(부모가 미리 풀지 않음) 드러났다
    const translationContext: TranslationContext = translationContextProp
      ?? parentComponentContext?.renderEnvRef?.current?.translationContext
      ?? { templateId: '', locale: (typeof document !== 'undefined' && document.documentElement.lang) || 'ko' };

    // 슬롯 컨텍스트는 window.__slotContextValue를 직접 사용
    // React Context 타이밍 이슈로 useSlotContext() 대신 전역 변수 사용
    // 단, 첫 렌더 패스에는 전역 값이 아직 없다(SlotProvider 가 useLayoutEffect 로 연다) — 렌더 시점 「제자리 건너뛰기」 판정만
    // React 문맥 값도 함께 본다(engine-v1.81.1, 7.1.1). 훅은 최상위에 무조건 둔다.
    const slotContextForRender = useContext(SlotContext);

    // 가장 가까운 확장점 호스트의 DOM id — 주입 조각의 정적 노드 id 를 DOM 에서 구분하는 데 쓴다 (engine-v1.99.0).
    // 훅은 최상위에 무조건 둔다.
    const extensionIdScope = useContext(ExtensionIdScopeContext);

    // 컴포넌트 동적 상태 관리 (loadingActions, apiError, 기타 동적 속성)
    const [localDynamicState, setLocalDynamicState] = useState<Record<string, any>>({
      loadingActions: {},
    });

    /**
     * 렌더 사이클 캐시 초기화 (루트 컴포넌트에서만)
     *
     * 렌더링 시작 시 DataBindingEngine의 렌더 사이클 캐시를 클리어합니다.
     * 이를 통해:
     * - 같은 렌더 사이클 내에서 동일 표현식 재평가 방지 (성능 최적화)
     * - 새 렌더 시 최신 상태값으로 평가 보장
     *
     * engine-v1.17.6: __g7ForcedLocalFields도 렌더 사이클 시작 시 클리어
     * - __g7ForcedLocalFields는 setState/setLocal 호출 시 설정됨
     * - 같은 렌더 사이클 내에서는 누적되어 dynamicState보다 우선 적용
     * - 새 렌더 사이클 시작 시 클리어하여 이전 렌더의 stale 값 제거
     * - 예: validation 실패 후 필드 수정 시 이전 값이 우선 적용되는 문제 방지
     *
     * 루트 컴포넌트 판별: parentComponentContext가 없으면 루트급 (root + modals)
     * engine-v1.17.8: __g7ForcedLocalFields 클리어 + __g7SetLocalOverrideKeys 처리 모두 isRootRenderer 조건 안에서만
     * - 모달도 parentComponentContext 없이 렌더되므로, 모달이 ROOT보다 먼저 렌더링 시
     *   forcedLocalFields를 클리어하면 ROOT가 비동기 setLocal 데이터를 받을 수 없는 문제 방지
     */
    useLayoutEffect(() => {
      if (!parentComponentContext) {
        bindingEngine.startRenderCycle();

        // engine-v1.17.11: 모든 루트급 컴포넌트에서 __g7ForcedLocalFields, __g7PendingLocalState 클리어
        //
        // engine-v1.17.8에서 isRootRenderer(index===0) 조건으로 제한했으나, 이로 인해:
        // - global_toast(index=0)만 클리어, user_layout_root(index=2)는 클리어 안 함
        // - global_toast는 user_layout_root 상태 변경 시 리렌더 안 되므로 클리어 기회 없음
        // - __g7ForcedLocalFields에 stale 값이 영구 잔존 → 커스텀 핸들러의 setState가 무시됨
        //
        // useLayoutEffect는 같은 React commit 내에서 모든 render phase 완료 후 실행되므로,
        // 모달이 먼저 클리어해도 ROOT는 이미 render phase에서 forcedLocalFields를 읽은 상태.
        // React 18+는 모든 상태 업데이트를 자동 배치하므로 동시 리렌더 보장됨.
        //
        // engine-v1.18.2: __g7ForcedLocalFields 조건부 클리어
        // - __g7SetLocalOverrideKeys 존재 = 최근 setLocal() 호출 → forcedFields 유지
        //   (dataContext._local 갱신까지 setLocal 값을 forcedFields로 보호하여 stale 중간 렌더 방지)
        // - __g7SetLocalOverrideKeys 없음 = handleSetState 등의 forcedFields → 즉시 클리어
        if (!(window as any).__g7SetLocalOverrideKeys) {
          (window as any).__g7ForcedLocalFields = undefined;
        }

        // engine-v1.17.10: __g7PendingLocalState 클리어
        // - handleSetState에서 설정한 예상 상태가 렌더 후에도 남아있으면
        //   다음 handleLocalSetState 호출 시 effectivePrev = deepMergeState(prev, pendingState)에서
        //   stale pendingState의 값이 현재 상태를 오염시킴
        // - 렌더 완료 후에는 localDynamicState가 최신 상태이므로 pendingState 불필요
        (window as any).__g7PendingLocalState = null;

        // engine-v1.18.1: __g7SetLocalOverrideKeys 처리는 별도 useLayoutEffect([dataContext._local])로 이동
        // (아래 참조) — dynamicState 클리어를 dataContext._local 갱신 시점까지 지연
      }
    });

    /**
     * engine-v1.27.0: _localInit 데이터로 __g7PendingLocalState/__g7SetLocalOverrideKeys 사전 설정
     *
     * useLayoutEffect는 모든 useEffect보다 먼저 실행됨 (React 보장).
     * _localInit(useEffect)이 localDynamicState를 갱신하기 전에 자식 useEffect가 먼저 실행되면
     * ActionDispatcher가 stale context.state 기반으로 상태 스냅샷을 생성하는 문제 방지.
     * ref 해시 추적으로 동일 데이터 재설정 방지 (사용자 입력 덮어쓰기 방지).
     */
    const localInitPendingSyncRef = useRef<string | null>(null);
    useLayoutEffect(() => {
      if (!parentComponentContext && dataContext._localInit && typeof dataContext._localInit === 'object') {
        const { _forceLocalInit, _merge: initMergeMode, ...initData } = dataContext._localInit as Record<string, any>;
        const syncKey = `${JSON.stringify(initData)}:${_forceLocalInit || 'no-force'}`;

        if (localInitPendingSyncRef.current !== syncKey) {
          localInitPendingSyncRef.current = syncKey;
          const mergeStrategy = initMergeMode || 'shallow';
          // @since engine-v1.77.2: 변경 추적 폼의 데이터를 덮는 payload 일 때만 「변경 있음」을 초기화한다
          const hasChangesReset: Record<string, any> = shouldResetHasChanges(initData) ? { hasChanges: false } : {};
          // engine-v1.49.2: pending baseline 으로 fresh globalState._local + 기존 pending 사용.
          // useLayoutEffect 클리어 직후 발화 시 pending 이 null 이면 빈 baseline 이 되어
          // globalState 의 직전 setState 결과가 흡수되지 않음. 이로 인해 후속 setLocal 의
          // mergedPending 계산에서 stale pending 우선 사용으로 globalState._local 통째 교체 시
          // 다른 키 손실. fresh globalState 위에 기존 pending 머지로 baseline 정합성 보장.
          const G7Core = (window as any).G7Core;
          const freshGlobalLocal = G7Core?.state?.get?.()?._local || {};
          const pendingState = (window as any).__g7PendingLocalState || {};
          const currentPending = { ...freshGlobalLocal, ...pendingState };

          if (mergeStrategy === 'replace') {
            (window as any).__g7PendingLocalState = {
              loadingActions: currentPending.loadingActions || {},
              ...initData,
              ...hasChangesReset,
            };
          } else if (mergeStrategy === 'deep') {
            (window as any).__g7PendingLocalState = deepMergeState(currentPending, {
              ...initData,
              ...hasChangesReset,
            });
          } else {
            (window as any).__g7PendingLocalState = {
              ...currentPending,
              ...initData,
              ...hasChangesReset,
            };
          }

          // handleLocalSetState에서 pendingToMerge = setLocalOverrides || pendingState 선택 시
          // stale overrides가 pendingState(API 데이터)를 가로채지 않도록 갱신
          const existingOverrides = (window as any).__g7SetLocalOverrideKeys;
          if (existingOverrides && typeof existingOverrides === 'object') {
            if (mergeStrategy === 'replace') {
              (window as any).__g7SetLocalOverrideKeys = { ...initData, ...hasChangesReset };
            } else {
              (window as any).__g7SetLocalOverrideKeys = deepMergeState(existingOverrides, {
                ...initData,
                ...hasChangesReset,
              });
            }
          }
        }
      }
    });

    /**
     * setLocal() 키 정리: dataContext._local 변경 시점으로 지연 (engine-v1.18.1)
     *
     * 근본 원인:
     * - setLocal()은 dataContext._local(root.render, startTransition LOW priority)과
     *   dynamicState(actionContext.setState, NORMAL priority)를 모두 업데이트
     * - React가 priority 차이로 별도 배치 처리 시:
     *   1. setState 처리 → dynamicState 갱신 + __g7ForcedLocalFields → 정확한 렌더
     *   2. useLayoutEffect: forcedFields 클리어 + (기존) removeMatchingLeafKeys → dynamicState도 클리어
     *   3. 중간 렌더: forcedFields 없음, dynamicState 클리어, dataContext._local 미갱신 → stale 값 노출 (플리커!)
     *   4. root.render 처리 → dataContext._local 갱신 → 정확한 렌더
     *
     * 수정:
     * - removeMatchingLeafKeys를 dataContext._local 변경 감지 시점으로 지연
     * - dynamicState가 dataContext._local 갱신까지 정확한 값을 유지 → 중간 stale 렌더 방지
     * - 기존 동작 보존: dataContext._local 갱신 후에는 dynamicState에서 해당 키 제거 (중복 방지)
     *
     * engine-v1.18.3: 전역 플래그 클리어를 queueMicrotask로 지연
     * - 복수의 root DynamicRenderer가 존재하는 경우 (global_toast, admin_layout_root 등)
     *   모든 root의 useLayoutEffect가 동일 commit 내에서 순차 실행됨
     * - 이전: 첫 번째 root가 __g7SetLocalOverrideKeys를 즉시 클리어 → 나머지 root는 처리 불가
     *   → _localInit에서 설정된 stale dynamicState가 정리되지 않아 모달 열기 시 이전 값 노출
     * - 수정: queueMicrotask로 클리어를 지연하여 모든 root가 독립적으로 removeMatchingLeafKeys 실행
     *   → 모든 root의 stale dynamicState가 올바르게 정리됨
     */
    useLayoutEffect(() => {
      if (!parentComponentContext) {
        const setLocalKeys = (window as any).__g7SetLocalOverrideKeys;
        if (setLocalKeys) {
          setLocalDynamicState(prev => removeMatchingLeafKeys(prev, setLocalKeys));
          // engine-v1.18.3: 전역 플래그 클리어를 queueMicrotask로 지연
          // 모든 root DynamicRenderer의 useLayoutEffect는 동일 commit phase 내에서
          // 순차적·동기적으로 실행됨. queueMicrotask는 이 동기 블록 이후에 실행되므로
          // 모든 root가 setLocalKeys를 읽고 removeMatchingLeafKeys를 완료한 뒤 클리어됨.
          // 참조 비교로 새 setLocal 호출에 의한 덮어쓰기를 보호함.
          const capturedKeys = setLocalKeys;
          const capturedForced = (window as any).__g7ForcedLocalFields;
          // engine-v1.21.2: getLocal() fallback 스냅샷도 함께 클리어
          const capturedSnapshot = (window as any).__g7LastSetLocalSnapshot;
          queueMicrotask(() => {
            if ((window as any).__g7SetLocalOverrideKeys === capturedKeys) {
              (window as any).__g7SetLocalOverrideKeys = undefined;
            }
            if ((window as any).__g7ForcedLocalFields === capturedForced) {
              (window as any).__g7ForcedLocalFields = undefined;
            }
            // dataContext._local이 갱신되었으므로 setLocal 스냅샷 불필요
            // 참조 비교로 새 setLocal 호출에 의한 덮어쓰기를 보호
            if ((window as any).__g7LastSetLocalSnapshot === capturedSnapshot) {
              (window as any).__g7LastSetLocalSnapshot = undefined;
            }
          });
        }

        // engine-v1.81.2 (7.1.1): 액션 밖 shallow·replace setLocal 의 교체 키 — 사본이 정본 값을 따라왔으면 저장소 A 에서 그 키를 지우고
        // 표지를 비운다(applySetLocalReplacedKeys 의 뒷정리). 따라오지 않았으면(쓰기 전에 예약된 다시 그리기가 늦게 커밋) 다음 사본까지 미룬다.
        // 레이아웃 루트만 — 모달 렌더러의 저장소 A 는 건드리지 않는다. 표지 비우기는 위와 같이 같은 커밋의 다른 루트가 다 정리한 뒤(microtask)
        const replacedKeysMarker = (window as any).__g7SetLocalReplacedKeys;
        if (layoutKey && replacedKeysMarker && !isCurrentSetLocalReplacedKeysMarker(replacedKeysMarker)) {
          // 다른 화면에서 만든 표지 — 이 화면의 저장소 A 는 건드리지 않고 비운다
          (window as any).__g7SetLocalReplacedKeys = undefined;
        } else if (layoutKey && replacedKeysMarker
          && renderBaseCaughtUpReplacedKeys(dataContext._local, (window as any).__templateApp?.getGlobalState?.()?._local, replacedKeysMarker)) {
          setLocalDynamicState(prev => pruneSetLocalReplacedKeys(prev, replacedKeysMarker));
          queueMicrotask(() => {
            if ((window as any).__g7SetLocalReplacedKeys === replacedKeysMarker) {
              (window as any).__g7SetLocalReplacedKeys = undefined;
            }
          });
        }
      }
    }, [dataContext._local]);

    /**
     * @since engine-v1.24.8 _fromBase 컴포넌트의 localDynamicState 초기화
     * @since engine-v1.72.1 초기화 시점을 useEffect 에서 **렌더 단계**로 앞당김
     *
     * _fromBase: true인 컴포넌트는 stable key로 SPA 네비게이션 시에도 보존(unmount/remount 없음).
     * 하지만 이전 페이지에서 설정된 localDynamicState(visibleFilters, hasChanges 등)가
     * 잔존하여 componentContext.state를 통해 모든 하위 컴포넌트에 전파되는 문제 발생.
     *
     * layoutKey(= layout_name)가 변경되면 보존된 컴포넌트의 localDynamicState를 초기화하여
     * 이전 페이지 상태가 새 페이지에 오염되는 것을 방지.
     *
     * engine-v1.24.8 은 이 초기화를 useEffect 에 두었다. useEffect 는 새 페이지의 **첫 렌더와
     * 자식들의 useEffect 뒤**에 실행되므로 두 가지가 먼저 일어난다:
     *   1. 첫 렌더의 extendedDataContext 가 deepMergeState(dataContext._local, dynamicState) 로
     *      stale 저장소 A 를 새 페이지의 `_local` 위에 덮은 컨텍스트를 자식에게 준다
     *      (`_localInit` 이 없는 목록 화면은 hasUnappliedInit 게이트에 걸리지 않는다).
     *   2. 자식의 마운트 콜백(ColumnSelector·FilterVisibilitySelector 의 init 동기화)이 그 오염값을
     *      `setState(target:"_local")` 로 되쓴다. engine-v1.50.0 부터 COMPONENT 경로 setState 가
     *      `_global._local`(저장소 B)을 동기화하므로 되쓴 값이 B 에 영구 고정된다 — 뒤늦은 A 초기화로는
     *      되돌릴 수 없다. 증상: 주문 목록 → 쿠폰 목록 이동 시 visibleColumns 가 주문 컬럼으로 남아
     *      표에 체크박스·작업 열만 남는다(트러블슈팅 state-closure 사례 4).
     *
     * 그래서 초기화를 렌더 단계에서 수행한다 — React 의 "이전 렌더 정보 저장" 패턴(렌더 중 자기 자신의
     * setState 는 허용되며 React 가 그 렌더 결과를 버리고 즉시 같은 컴포넌트를 재렌더한다). 새 페이지의
     * 자식은 오염된 컨텍스트를 단 한 번도 받지 않는다. 조건이 한 번 참이면 appliedLayoutKey 가 갱신되어
     * 다음 렌더에서는 거짓이므로 무한 루프가 아니다.
     *
     * - sidebar 메뉴 open/close: React 컴포넌트 내부 useState → localDynamicState와 무관 → 보존됨
     * - Form 자동 바인딩 값: localDynamicState에 저장 → 초기화됨 (새 페이지에서 재설정)
     * - non-_fromBase 컴포넌트: key 에 layoutKey 가 붙어 remount 되므로 이 분기와 무관
     *
     * React 는 렌더 중 setState 가 있어도 그 패스의 함수 본문을 끝까지 실행한다(결과만 버린다). 그 버려지는
     * 패스에서 이 컴포넌트 자신의 props 바인딩이 stale A 로 평가되면 DataBindingEngine 의 렌더 사이클 캐시
     * (표현식 문자열만 키, 커밋 후 startRenderCycle 에서만 비움)에 남아 재실행 패스·자식이 그 값을 받을 수
     * 있다. 그래서 `isBaseLayoutSwitch` 인 패스는 dynamicState 자체를 빈 값으로 파생시켜(아래 dynamicState
     * 정의) 버려지는 패스조차 stale A 를 한 번도 평가하지 않게 한다 — 초기화의 정합성이 React 가 첫 패스를
     * 버린다는 사실에 의존하지 않는다.
     *
     * @since engine-v1.79.0 같은 레이아웃이라도 **라우트 경로**가 바뀌면 같은 초기화를 한다.
     * 게시판 「수정」(`/admin/boards/{slug}/edit`)과 「등록」(`/admin/boards/create`)처럼 한 레이아웃이 여러 경로를
     * 겸하면 layoutKey 가 같아 위 조건이 발동하지 않는다. 상태 소유 루트의 저장소 A 에는 수정 화면에서 자동 바인딩이
     * 쓴 form 전체(`id`·`name.en` …)가 남고, 레이아웃이 init 에서 저장소 B 의 form 을 비워도 병합(A 우선)이
     * 그 값을 되살린다 — 등록 화면 영어 칸에 직전 이름이 보이고, 입력하는 순간 자동 바인딩 base 에 실려
     * `id` 가 저장 요청으로 나갔다(트러블슈팅 state-closure 「Global State 공유 충돌」 사례 5).
     * 쿼리만 바뀌는 이동(검색·쪽 번호·탭 — `updateQueryParams`)은 경로가 같아 발동하지 않는다.
     * 대상: `_fromBase` 보존 컴포넌트와 상태 소유 루트(parentComponentContext 없음). 레이아웃 루트가 아닌
     * 모달 렌더러는 layoutKey 를 받지 않으므로 대상이 아니다. 저장소 B 는 건드리지 않는다 — 같은 레이아웃의
     * `_local` 유지 계약(레이아웃이 init 으로 B 를 정리)은 그대로다.
     */
    const routePathForReset = (dataContext as any)?.route?.path as string | undefined;
    const storeResetKey = layoutKey ? `${layoutKey}::${routePathForReset ?? ''}` : undefined;
    const [appliedStoreResetKey, setAppliedStoreResetKey] = useState<string | undefined>(storeResetKey);
    const ownsResettableStore = !!componentDef._fromBase || !parentComponentContext;
    const isBaseLayoutSwitch = ownsResettableStore && !!storeResetKey && appliedStoreResetKey !== storeResetKey;
    if (isBaseLayoutSwitch) {
      setAppliedStoreResetKey(storeResetKey);
      setLocalDynamicState({ loadingActions: {} });
    }

    // _localInit 데이터의 해시값 추적 (데이터 변경 감지용)
    const localInitHashRef = useRef<string>('');

    // _forceLocalInit 강제 초기화 적용 여부 추적 (중복 실행 방지용)
    const forceInitAppliedRef = useRef<boolean>(false);

    // @since engine-v1.41.0: _localInit useEffect가 처리 완료한 dataContext._localInit 참조를 추적
    // useMemo(렌더 단계)에서 참조 비교(O(1))로 _localInit 미적용 상태를 감지하여
    // stale dynamicState(init_actions 기본값의 빈 배열 등)가 dataContext._local의
    // API 데이터를 덮어쓰는 것을 방지 (플러그인 onMount setLocal 경합 해소)
    const lastProcessedInitRef = useRef<any>(null);

    // @since engine-v1.54.7: 이 인스턴스가 마지막으로 처리한 _localInit 추적 키
    // 전역 추적(__g7LocalInitTracking)은 "payload 를 처음 관측했는가"만 판정하는데,
    // 리셋 대상인 localDynamicState(저장소 A)는 인스턴스별이다. 전역 1회 소비만으로 끝내면
    // 나머지 루트 렌더러의 저장소 A 에 stale leaf 가 영구 잔존한다 → resolveLocalInitAction 참조
    const localInitHandledKeyRef = useRef<string | null>(null);

    // 최신 _local 상태를 참조하는 ref (expandChildren 상태 동기화용)
    // useCallback으로 캐싱된 componentContext에서도 최신 상태에 접근 가능하도록 함
    const latestLocalStateRef = useRef<Record<string, any>>({});

    // 이 렌더러의 렌더 환경(폭·번역·엔진·dispatcher·레지스트리·편집 모드)을 가리키는 안정 ref.
    // 셀 렌더 함수(renderItemChildren)·G7Core 래퍼·SlotContainer 는 React Context 를 못 읽으므로
    // `__componentContext.renderEnvRef` 로 이 값을 받아 호스트 전역값 대신 쓴다(공개 #141).
    // ref 라서 identity 가 불변이다 — componentContext 를 deps 로 쓰는 곳을 폭 변화로 다시 돌리지 않는다.
    // @since engine-v1.75.2
    const renderEnvRef = useRef<RenderEnvironment | null>(null);

    // 최신 _computed 상태를 참조하는 ref (expandChildren 상태 동기화용)
    // _computed는 _local 기반으로 계산되므로 _local 변경 시 함께 업데이트
    const latestComputedRef = useRef<Record<string, any>>({});

    // 최신 부모 데이터 컨텍스트를 참조하는 ref ($parent 바인딩 stale closure 방지)
    // 모달 등에서 부모 상태 접근 시 항상 최신 값을 반환하도록 함
    const parentDataContextRef = useRef<Record<string, any> | undefined>(parentDataContext);

    // onComponentEvent 리스너가 실행 시점에 읽는 최신 데이터·컴포넌트 문맥 (engine-v1.80.0)
    const listenerContextRef = useRef<{ dataContext: Record<string, any>; componentContext: any } | null>(null);

    // 격리된 상태 컨텍스트 (IsolatedStateProvider 내부에서만 유효)
    const isolatedContext = useIsolatedState();

    // 부모 컨텍스트 훅 (ParentContextProvider 내부에서만 유효)
    // 모달에서 $parent._local 변경 시 선택적 리렌더링을 위해 사용
    const parentContextHook = useParentContext();
    // 훅에서 최신 부모 컨텍스트를 가져오거나, 없으면 prop 사용
    const effectiveParentDataContext = parentContextHook?.getParentDataContext() ?? parentDataContext;

    /**
     * _localInit 처리
     *
     * TemplateApp에서 data_sources의 initLocal 옵션으로 전달된 초기 데이터를
     * 로컬 상태에 병합합니다. 폼 편집 시 API로 받아온 데이터를 _local에 자동 복사합니다.
     *
     * 동작:
     * - dataContext._localInit가 있으면 localDynamicState에 병합
     * - 데이터 내용이 변경되면 (다른 리소스로 이동 시) 새 데이터로 덮어씀
     * - 동일한 데이터는 중복 적용하지 않음 (사용자 수정 데이터 보존)
     *
     * 페이지 전환 시 데이터 갱신:
     * - 211 유저 편집 -> 212 유저 편집 시 _localInit 데이터 해시가 변경됨
     * - 해시가 변경되면 새 데이터로 로컬 상태 초기화
     *
     * refetchOnMount 지원:
     * - _forceLocalInit 타임스탬프가 있으면 해시가 항상 달라짐
     * - 같은 리소스로 재진입해도 강제로 로컬 상태 초기화
     * - _forceLocalInit 플래그는 로컬 상태에 저장하지 않음
     */
    useEffect(() => {
      // _localInit 처리: 데이터가 있으면 컴포넌트 계층 구조와 무관하게 처리
      // 중복 방지는 전역 추적 메커니즘 (__g7LocalInitTracking)으로 처리
      //
      // 배경:
      // - extends 기반 레이아웃에서는 베이스 레이아웃의 루트와 자식 레이아웃이 분리됨
      // - 데이터소스는 자식 레이아웃에 정의되므로 _localInit이 자식 컴포넌트에 전달됨
      // - 이전에는 parentDataContext나 컴포넌트 ID로 판별했으나, extends 레이아웃에서 실패
      //
      // 해결:
      // - _localInit이 있으면 무조건 처리 시도
      // - 전역 해시 추적으로 동일 데이터 중복 적용 방지
      // - componentId 기반 키로 컴포넌트별 독립 추적

      // 화면 전환으로 은퇴한 앞 화면 슬롯은 적용하지 않는다 — 새 화면이 그려지기 전 앞 화면 트리가 다시 그려지며 새로 붙는
      // 렌더러가 그 슬롯을 적용하면 앞 화면 폼이 새 화면 _local 에 남는다 (@since engine-v1.88.0, localInitSlot.resetLocalInitTracking)
      if (isLocalInitRetired(dataContext._localInit)) {
        lastProcessedInitRef.current = dataContext._localInit;
        return;
      }

      if (dataContext._localInit && typeof dataContext._localInit === 'object') {
        // _forceLocalInit 플래그를 제외한 데이터만 로컬 상태에 병합
        // eslint-disable-next-line @typescript-eslint/no-unused-vars
        const { _forceLocalInit, ...localInitData } = dataContext._localInit;

        // 해시 계산 시 _forceLocalInit 제외 (데이터 내용만 비교)
        // _forceLocalInit 타임스탬프는 refetchOnMount 시 강제 초기화를 위해 사용되지만,
        // 해시 비교에 포함하면 매 렌더링마다 다른 해시가 생성되어 무한 루프 발생
        const currentHash = JSON.stringify(localInitData);
        const hasForceFlag = _forceLocalInit !== undefined;

        // 전역 추적: 컴포넌트와 무관하게 데이터 해시로만 추적 (같은 데이터는 한 번만 처리)
        // - extends 레이아웃에서 여러 컴포넌트가 동일한 _localInit을 받을 수 있음
        // - 컴포넌트 ID 기반 추적은 각 컴포넌트가 독립적으로 처리하여 중복 적용됨
        // - 데이터 해시만으로 추적하여, 같은 데이터는 어떤 컴포넌트에서든 한 번만 처리
        const tracking = getLocalInitTracking();

        // 추적 키는 데이터 해시 + 타임스탬프 (컴포넌트 ID 제외)
        // refetchOnMount 시 _forceLocalInit 타임스탬프가 변경되면 재적용됨
        const trackingKey = `${currentHash}:${_forceLocalInit || 'no-force'}`;

        // @since engine-v1.54.7: 적용 판정을 전역 해시 단독에서 (전역 해시 + 인스턴스 기록) 으로 확장
        // - apply: 아무도 적용하지 않은 payload → 종전과 동일 (저장소 A + B + 캐시 무효화)
        // - prune: 다른 인스턴스가 이미 적용 → 이 인스턴스의 저장소 A 에서 payload 키 공간만 제거
        // - skip : 이 인스턴스가 이미 처리 → 무동작
        const localInitAction = resolveLocalInitAction({
          globalTrackedKey: tracking.hash,
          instanceHandledKey: localInitHandledKeyRef.current,
          trackingKey,
        });
        const shouldApply = localInitAction === 'apply';

        if (shouldApply) {
          localInitHandledKeyRef.current = trackingKey;
          // 전역 추적 업데이트
          tracking.hash = trackingKey;
          tracking.timestamp = _forceLocalInit;

          // 로컬 ref도 업데이트 (같은 인스턴스 내 중복 방지)
          localInitHashRef.current = currentHash;
          if (hasForceFlag) {
            forceInitAppliedRef.current = true;
          }

          // _merge 메타데이터 추출 (병합 전략: "replace" | "shallow" | "deep", 기본값: "shallow")
          const { _merge: initMergeMode, ...initDataWithoutMeta } = localInitData as Record<string, any>;
          // @since engine-v1.77.2: 변경 추적 폼의 데이터를 덮는 payload 일 때만 「변경 있음」을 초기화한다
          // (알림 목록 페이지 정보처럼 폼과 무관한 데이터가 다시 와도 편집 중인 폼의 저장 버튼을 끄지 않는다)
          const hasChangesReset: Record<string, any> = shouldResetHasChanges(initDataWithoutMeta) ? { hasChanges: false } : {};
          const mergeStrategy = initMergeMode || 'shallow';

          // 새 데이터로 로컬 상태 병합 (기존 loadingActions 등 시스템 상태는 유지)
          // hasChanges를 false로 초기화 (폼 dirty 추적 리셋)
          setLocalDynamicState(prev => {
            if (mergeStrategy === 'replace') {
              // replace: 기존 상태 완전 교체 (loadingActions만 보존)
              return {
                loadingActions: prev.loadingActions || {},
                ...initDataWithoutMeta,
                ...hasChangesReset,
              };
            } else if (mergeStrategy === 'deep') {
              // deep: 중첩 객체 보존하면서 병합
              return deepMergeState(prev, {
                ...initDataWithoutMeta,
                ...hasChangesReset,
              });
            } else {
              // shallow (기본값): 최상위 키만 덮어쓰기 (기존 키 보존)
              return {
                ...prev,
                ...initDataWithoutMeta,
                ...hasChangesReset,
              };
            }
          });

          // 전역 상태도 함께 업데이트 (컴포넌트 로컬 상태와 전역 상태 동기화)
          // G7Core.state.get()._local에서도 데이터를 조회할 수 있도록 함
          if (dataContext._globalSetState) {
            // @since engine-v1.54.5: 병합 base 는 렌더 시점 스냅샷(dataContext._global._local)이 아니라
            // **쓰기 시점의 canonical _local(prev._local)** 이어야 한다.
            //
            // setGlobalState 는 updates 를 얕게 펼치므로 `{ _local: X }` 는 저장소 B 를 통째로 교체한다.
            // 이 effect 는 마운트 후(렌더 커밋 뒤)에 실행되는데, 그 사이에 init_actions 가 URL query 로
            // _local 을 시드해 두었다면(목록 화면의 필터·정렬 컨트롤) 렌더 시점 스냅샷을 base 로 쓴 교체가
            // 그 시드를 통째로 되돌린다 — 뒤로가기 복귀 시 URL·목록은 필터가 걸린 상태인데 필터 컨트롤만
            // 기본값으로 표시되는 결함. 함수형 업데이트로 prev 를 읽어 그 역전을 제거한다.
            dataContext._globalSetState((prev: Record<string, any>) => {
              const currentGlobalLocal = (prev as any)?._local || {};
              let globalLocalUpdate: Record<string, any>;
              if (mergeStrategy === 'replace') {
                globalLocalUpdate = { ...initDataWithoutMeta, ...hasChangesReset };
              } else if (mergeStrategy === 'deep') {
                globalLocalUpdate = deepMergeState(currentGlobalLocal, { ...initDataWithoutMeta, ...hasChangesReset });
              } else {
                globalLocalUpdate = { ...currentGlobalLocal, ...initDataWithoutMeta, ...hasChangesReset };
              }
              return { ...prev, _local: globalLocalUpdate };
            });
          }

          // _localInit 데이터가 변경되면 DataBindingEngine 캐시 무효화
          // 이전 페이지의 _local 값이 캐시에 남아있으면 새 데이터가 아닌 캐시된 값을 반환하는 버그 방지
          // 예: Guest 역할 편집 → Admin 역할 편집 시 permission_ids가 캐시된 빈 배열로 반환되는 문제
          bindingEngine.invalidateCacheByKeys(['_local']);

          logger.log('_localInit applied (data changed):', Object.keys(localInitData));
        } else if (localInitAction === 'prune') {
          // @since engine-v1.54.7
          // 다른 인스턴스가 이 payload 를 이미 적용했다. 저장소 B(globalState._local)는 갱신되어
          // 있으나, 이 인스턴스의 저장소 A(localDynamicState)에는 자동바인딩이 남긴 stale leaf 가
          // 그대로다. 병합은 A 우선(`deepMergeState(dataContext._local, dynamicState)`)이므로
          // 그대로 두면 신선한 B 를 stale A 가 덮는다 — 화면만 옛 값이 되는 조용한 결함.
          //
          // 값을 다시 쓰지 않고 payload 키 공간만 제거한다. 재적용을 택하면 늦게 마운트된
          // 인스턴스가 소비된 과거 payload 를 B 에 되쓰면서 그 사이의 사용자 편집을 되돌린다
          // (localInitSlot.ts 의 `consumed → 교체` 규칙이 막고 있는 회귀).
          localInitHandledKeyRef.current = trackingKey;

          // @since engine-v1.77.2: 적용(apply) 경로는 payload 와 함께 `hasChanges` 를 false 로 되돌린다.
          // 정리 경로가 payload 키만 지우면 자동바인딩이 저장소 A 에 남긴 `hasChanges: true` 가 살아남아
          // A 우선 병합으로 저장소 B 의 false 를 덮는다 — 탭 왕복 뒤 입력칸은 서버값인데 「저장하지 않은
          // 변경」 표시만 남는 결함. 적용과 같은 범위를 비우도록 `hasChanges` 도 정리 대상에 넣는다.
          // 단 적용과 같은 조건 — payload 가 변경 추적 폼의 데이터를 덮을 때만(`shouldResetHasChanges`).
          const { _merge: _pruneMergeMode, ...payloadKeys } = localInitData as Record<string, any>;
          const pruneKeys: Record<string, any> = shouldResetHasChanges(payloadKeys) ? { ...payloadKeys, hasChanges: false } : payloadKeys;

          // 상태 갱신은 updater 로 넘긴다 (@since engine-v1.54.8) — 같은 commit 에서
          // useLayoutEffect 가 큐에 넣은 제거가 아직 반영되기 전일 수 있으므로,
          // 커밋 시점 스냅샷을 직접 쓰면 그 제거를 되살릴 수 있다.
          // removeMatchingLeafKeys 는 제거할 것이 없으면 원본 참조를 그대로 돌려주므로,
          // no-op 일 때 React 가 바로 bail out 한다 (불필요한 리렌더 없음).
          setLocalDynamicState(prev => removeMatchingLeafKeys(prev, pruneKeys));

          // 캐시 무효화 여부는 커밋된 현재 값 기준으로 동기 판정한다 — updater 안에서
          // 플래그를 세우면 StrictMode 이중 호출과 배치 지연 때문에 신뢰할 수 없다.
          // 헬퍼가 no-op 시 원본 참조를 반환하므로 참조 비교가 곧 "실제 제거 여부" 다.
          // (내용 비교나 얕은 비교로 판정하면 중첩 경로에서 사본이 새로 생겨 거짓 양성이 된다.)
          const didPrune = removeMatchingLeafKeys(localDynamicState, pruneKeys) !== localDynamicState;

          if (didPrune) {
            // 병합 결과가 바뀌므로 _local 경로 캐시를 무효화한다. 단순 경로 바인딩
            // (`{{_local.form.x}}` 등)은 캐시 대상이라, 무효화하지 않으면 제거 후에도
            // 캐시된 옛 값이 반환되어 화면이 갱신되지 않는다 (troubleshooting-cache 사례 8·9).
            bindingEngine.invalidateCacheByKeys(['_local']);
            logger.log('_localInit pruned (applied by another renderer):', Object.keys(pruneKeys));
          }
        }

        // engine-v1.41.0: _localInit 처리 완료 후 ref 갱신
        // hash tracking에 의해 shouldApply가 false(skip)된 경우에도 갱신하여
        // extendedDataContext useMemo가 정상 병합(deepMergeState)을 재개하도록 함
        lastProcessedInitRef.current = dataContext._localInit;

        // @since engine-v1.52.2: 이 슬롯을 관측했음을 생산부(updateTemplateData)에 알림.
        // 생산부는 아직 관측되지 않은 슬롯만 누적 병합하고, 관측된 슬롯은 교체한다.
        // skip(동일 해시)된 경우에도 그 payload는 이미 _local에 반영되어 있으므로 소비된 것이다.
        markLocalInitConsumed(dataContext._localInit);
      }
    }, [dataContext._localInit, parentDataContext, bindingEngine]);

    // 페이지 전환 상태 구독 (blur_until_loaded 지원) — 흐림 판정이 있을 수 있는 렌더러만 구독한다(responsive 오버라이드가
    // blur_until_loaded 를 더할 수 있어 함께 켠다). 나머지는 전환 상태가 바뀌어도 다시 그리지 않는다 (engine-v1.82.0)
    // 두 훅 모두 문맥 읽기 하나뿐이라 렌더마다 골라 불러도 훅 순서가 같다
    const readTransitionState = (componentDef as any).blur_until_loaded || (componentDef as any).responsive
      ? useTransitionState
      : useIdleTransitionState;
    const { isTransitioning, refreshingSources } = readTransitionState();

    // 부모의 Form 컨텍스트 (자동 바인딩용)
    // prop으로 전달된 것이 있으면 우선 사용 (useMemo 타이밍 문제 해결)
    const contextFormContext = useFormContext();
    const parentFormContext = parentFormContextProp ?? contextFormContext;
    /**
     * 자동바인딩 쓰기 바탕 — 마지막으로 그린 렌더의 폼 상태 (engine-v1.102.1, 사례 59)
     *
     * 지연 칸(data-debounce)의 예약 쓰기는 예약 때 만든 클로저라 그 렌더의 parentFormContext.state 를 잡는다. 실행은 입력 뒤 300ms 이므로
     * 그 사이 다른 칸이 쓴 값(그 쓰기가 부른 다시 그리기로 이 렌더러도 다시 그려짐)을 읽으려면 실행 시점의 최신 렌더 값을 봐야 한다.
     * latestLocalStateRef 와 같은 방식(렌더 중 대입)이다.
     */
    const parentFormStateRef = useRef<Record<string, any> | undefined>(undefined);
    parentFormStateRef.current = parentFormContext?.state;

    // 반응형 상태 구독
    const { width: responsiveWidth } = useResponsive();

    // Sortable 컨텍스트 (drag handle 자동 지원용)
    const sortableContext = useSortableContext();

    /**
     * 현재 폭에 맞는 responsive 분기 키 (분기가 없으면 null)
     *
     * 병합 정의는 폭이 아니라 이 키로 다시 만든다 — 같은 구간 안의 폭 변경(1280→1300)마다 새 정의 객체가
     * 생기면, 정의 전체를 지켜보는 반복 항목 렌더가 구간이 그대로인데도 항목 전부를 다시 그린다.
     * `type: "iterator"` 변환은 responsive 를 그대로 두므로 원본 정의의 responsive 로 판정해도 같다.
     *
     * @since engine-v1.95.0
     */
    const matchedResponsiveKey = useMemo(
      () => (componentDef.responsive ? responsiveManager.getMatchingKey(componentDef.responsive, responsiveWidth) : null),
      [componentDef.responsive, responsiveWidth]
    );

    /**
     * 반응형 오버라이드가 적용된 컴포넌트 정의
     *
     * responsive 속성이 있으면 현재 화면 너비에 맞는 오버라이드를 적용합니다.
     * 처리 순서: iterator 변환 → responsive 오버라이드 → 데이터 바인딩 → 다국어 → 액션 바인딩
     */
    const effectiveComponentDef = useMemo(() => {
      // type: "iterator"를 iteration 속성으로 변환
      // JSON에서 { type: "iterator", data: "...", itemName: "..." } 형태로 정의된 경우 처리
      let baseDef = componentDef;
      if ((componentDef as any).type === 'iterator' && (componentDef as any).data) {
        const { data, itemName, indexName, ...rest } = componentDef as any;
        baseDef = {
          ...rest,
          iteration: {
            source: data,
            item_var: itemName || 'item',
            index_var: indexName,
          },
        };
      }

      if (!baseDef.responsive) {
        return baseDef;
      }

      const matchedKey = matchedResponsiveKey;
      if (!matchedKey) {
        return baseDef;
      }

      const override = baseDef.responsive[matchedKey];
      return {
        ...baseDef,
        // props는 얕은 머지 (지정한 속성만 대체, 미지정 속성 유지)
        props: { ...baseDef.props, ...override.props },
        // children, text, if, iteration은 완전 교체
        children: override.children ?? baseDef.children,
        text: override.text ?? baseDef.text,
        if: override.if ?? baseDef.if,
        iteration: override.iteration ?? baseDef.iteration,
        // 구간 classMap 은 기본 classMap 을 대신한다 — 종전에는 읽지 않아 구간 classMap 클래스가 조용히 빠졌다 (engine-v1.98.0)
        classMap: override.classMap ?? baseDef.classMap,
        // 구간 classMerge 는 바인딩·classMap 해석이 끝난 className 에 덧붙인다(props 메모 4-1단계) (engine-v1.98.0)
        __responsiveClassMerge: typeof override.classMerge === 'string' ? override.classMerge : undefined,
        // 편집기 path 발급용 — 자식이 **분기 children 으로 교체**된 경우에만 분기 키를
        // 남긴다(자식 path 에 `.responsive.{key}` prefix 를 끼워 base children 과 구분).
        // props-만 오버라이드(override.children 부재)는 base children 그대로라 base path
        // 유지.
        __responsiveChildrenKey: override.children !== undefined ? matchedKey : undefined,
      };
    }, [componentDef, matchedResponsiveKey]);

    /**
     * 컴포넌트가 직접 그리는 셀 정의 안의 responsive 맵 (props 가 바뀔 때만 다시 모은다)
     *
     * @since engine-v1.95.0
     */
    const selfRenderedResponsiveMaps = useMemo(() => {
      const componentSkipKeys: string[] = registry.getMetadata(effectiveComponentDef.name)?.skipBindingKeys || [];
      const selfRenderedKeys = componentSkipKeys.length > 0
        ? [...new Set([...DEFAULT_SKIP_BINDING_KEYS, ...componentSkipKeys])]
        : DEFAULT_SKIP_BINDING_KEYS;

      return collectSelfRenderedResponsiveMaps(effectiveComponentDef.props, selfRenderedKeys);
    }, [effectiveComponentDef.props, effectiveComponentDef.name, registry]);

    /**
     * 셀 정의 responsive 의 현재 구간 판정 — 구간 경계를 넘을 때만 값이 바뀐다
     *
     * 셀은 복합 컴포넌트가 렌더 중에 `renderItemChildren` 으로 그리므로, 컴포넌트가 폭을 구독하지 않으면 셀이 이전 구간에
     * 머문다(번들 DataGrid·CardGrid 는 스스로 구독). 이 값은 renderComponent 의존성이자 composite 에 넘기는 `__responsiveBand`
     * prop 이다 — 레지스트리가 모든 컴포넌트를 React.memo 로 감싸므로 prop 이 바뀌어야 다시 그려진다. 같은 구간 안의 폭
     * 변경에는 같은 문자열이라 다시 그리지 않는다. 셀을 폭 없는 메모로 만들어 두는 컴포넌트는 스스로 `useResponsive` 를
     * 구독해야 한다(docs/frontend/responsive-layout.md 「셀의 responsive 와 다시 그리기」).
     *
     * @since engine-v1.95.0
     */
    const selfRenderedResponsiveBand = useMemo(
      () => (selfRenderedResponsiveMaps.length === 0
        ? ''
        : selfRenderedResponsiveMaps.map((map) => responsiveManager.getMatchingKey(map, responsiveWidth) ?? '').join('|')),
      [selfRenderedResponsiveMaps, responsiveWidth]
    );

    /**
     * 로컬 상태 업데이트 핸들러
     *
     * setState 호출 시 전달된 모든 속성을 동적으로 병합합니다.
     * 객체 또는 함수형 업데이트(prev => newState)를 지원합니다.
     *
     * 병합 방식:
     * - 기본값: 깊은 병합 (deepMergeState 사용)
     * - __mergeMode: 'shallow'가 포함된 경우: 얕은 병합 (프리셋 적용, 필터 초기화 등)
     *
     * ActionDispatcher의 setState에서 merge: "shallow" 옵션을 사용하면
     * __mergeMode: 'shallow'가 payload에 포함됩니다.
     *
     * 예: setState({ apiError: '...' }), setState(prev => ({ ...prev, count: prev.count + 1 }))
     */
    const handleLocalSetState = useCallback((updates: any) => {
      // __setStateId 추출 (DevTools 렌더링 추적용)
      const setStateId = updates?.__setStateId;

      setLocalDynamicState((prev) => {
        // __g7PendingLocalState가 있으면 prev와 병합하여 최신 상태 반영
        // setParentLocal 호출 직후 함수형 업데이트가 호출되면 prev에는 아직 반영 안됨
        //
        // CRITICAL: setLocal()이 호출된 경우 __g7SetLocalOverrideKeys가 존재함.
        // 이 경우 __g7PendingLocalState는 globalState._local 기반의 전체 스냅샷이므로
        // prev에 있는 사용자 설정값(expandedRows 등 배열)을 초기값으로 덮어쓰는 문제 발생.
        // → setLocal 변경분(__g7SetLocalOverrideKeys)만 병합하여 다른 키 보존.
        // setParentLocal()은 __g7SetLocalOverrideKeys를 설정하지 않으므로 기존 동작 유지.
        const pendingState = (window as any).__g7PendingLocalState;
        const setLocalOverrides = (window as any).__g7SetLocalOverrideKeys;
        const pendingToMerge = setLocalOverrides || pendingState;
        const effectivePrev = pendingToMerge ? deepMergeState(prev, pendingToMerge) : prev;

        // 함수형 업데이트 지원: updates가 함수이면 effectivePrev를 전달하여 호출
        // 함수 결과도 깊은 병합하여 기존 상태 보존 (Form 자동 바인딩 시 다른 필드 유지)
        if (typeof updates === 'function') {
          const funcResult = updates(effectivePrev);
          // engine-v1.81.2 (7.1.1): 병합 방식을 밝힌 함수형 갱신(`__g7MergeMode` 표지 — setLocal 의 shallow·replace)은
          // 함수가 이미 그 방식으로 만든 결과를 그대로 쓴다. 다시 깊게 병합하면 shallow 의 `{}`·키를 줄인 객체가 앞 값을 지우지 못해
          // 저장소 A 에 앞 선택이 남았다(커스텀 핸들러 `currentSelection: {}` — B·getLocal 은 `{}`, 화면은 앞 선택). 표지가 없는
          // 함수형 갱신(자동바인딩·플러그인)은 종전대로 깊게 병합한다.
          const declaredMergeMode = (updates as any).__g7MergeMode;
          if ((declaredMergeMode === 'shallow' || declaredMergeMode === 'replace') && funcResult && typeof funcResult === 'object') {
            return funcResult;
          }
          const merged = deepMergeState(effectivePrev, funcResult);
          return merged;
        }

        // __mergeMode, __setStateId 확인: 'replace' | 'shallow' | 'deep' (기본값)
        const { __mergeMode, __setStateId: _, ...payload } = updates;

        let result;
        if (__mergeMode === 'replace') {
          // 완전 교체: 기존 상태 무시, payload로 완전 교체
          // 폼 초기화, 서버 데이터로 전체 교체 시 사용
          result = payload;
        } else if (__mergeMode === 'shallow') {
          // 얕은 병합: 프리셋 적용, 필터 초기화 등에서 사용
          // 기존 상태의 최상위 키만 덮어씀
          result = { ...effectivePrev, ...payload };
        } else {
          // 깊은 병합 (기본값): 중첩 객체의 기존 필드를 유지하면서 업데이트
          result = deepMergeState(effectivePrev, payload);
        }

        // engine-v1.17.9: __mergeMode가 명시된 호출(커스텀 핸들러의 명시적 setState)일 때
        // __g7ForcedLocalFields도 payload로 업데이트하여 최신 값이 우선되도록 함
        // - sequence 내 setState가 설정한 forcedLocalFields를 커스텀 핸들러가 덮어쓸 수 있게 함
        // - __mergeMode 없는 호출(deep 기본값 = handleSetState 내부 또는 Form 자동 바인딩)은 건너뜀
        //   (handleSetState는 이미 자체적으로 forcedLocalFields를 설정함)
        if (__mergeMode !== undefined) {
          const existingForced = (window as any).__g7ForcedLocalFields;
          if (existingForced) {
            (window as any).__g7ForcedLocalFields = { ...existingForced, ...payload };
          }
        }

        return result;
      });

      // DevTools: 상태 변경 완료 알림 (비동기로 렌더링 후 호출)
      if (setStateId) {
        const devTools = getDevTools();
        if (devTools?.isEnabled()) {
          // 컴포넌트 렌더링 추적
          const componentId = effectiveComponentDef.id || 'unknown';
          const componentName = effectiveComponentDef.name || 'Unknown';

          // 다음 틱에서 completeStateChange 호출 (렌더링 완료 후)
          setTimeout(() => {
            devTools.trackComponentRender?.(
              componentId,
              componentName,
              0, // 렌더링 시간은 측정하기 어려움
              ['_local'], // 접근한 상태 경로
              [] // 바인딩 표현식
            );
            devTools.completeStateChange?.(setStateId);
          }, 0);
        }
      }
    }, [effectiveComponentDef.id, effectiveComponentDef.name]);

    /**
     * 실제 사용할 상태와 setState
     *
     * parentComponentContext가 전달되면 부모의 상태를 사용하고,
     * 그렇지 않으면 자체 로컬 상태를 사용합니다.
     */
    // @since engine-v1.72.1: 레이아웃 전환 렌더(isBaseLayoutSwitch)에서는 stale 저장소 A 대신 빈 값을 쓴다.
    // @since engine-v1.79.0: 같은 레이아웃의 라우트 경로 전환도 포함한다(위 storeResetKey).
    // setLocalDynamicState 가 반영된 재실행 패스에서는 localDynamicState 자체가 이미 빈 값이다.
    const dynamicState = parentComponentContext?.state
      ?? (isBaseLayoutSwitch ? { loadingActions: {} } : localDynamicState);
    const handleSetState = parentComponentContext?.setState ?? handleLocalSetState;

    /**
     * _local을 포함한 확장된 데이터 컨텍스트
     *
     * 레이아웃 JSON에서 {{_local.xxx}} 바인딩을 사용할 수 있도록 합니다.
     * dataContext._local이 있으면 (init_actions에서 설정된 경우) 병합하여 사용합니다.
     *
     * _computedDefinitions가 있으면 최신 _local을 기반으로 _computed를 재계산합니다.
     * 이를 통해 _local 상태 변경 시 _computed 값도 자동으로 갱신됩니다.
     */
    const extendedDataContext = useMemo(() => {
      // dataContext._local이 있으면 dynamicState와 깊은 병합 (init_actions 초기값 + 컴포넌트 상태)
      // 얕은 병합({ ...a, ...b })은 form 같은 중첩 객체를 완전히 대체하여 필드 손실 발생
      // 깊은 병합(deepMergeState)은 중첩 객체의 기존 필드를 유지하면서 업데이트
      //
      // 병합 순서: dataContext._local → dynamicState → __g7ForcedLocalFields
      // 1. dataContext._local: 전역 상태에서 전달된 _local (init_actions, 일반 setLocal)
      // 2. dynamicState: 컴포넌트 로컬 상태 (Form 자동 바인딩 - 사용자 입력 우선)
      // 3. __g7ForcedLocalFields: 비동기 콜백에서 setLocal fallback으로 설정된 특정 필드만 (최우선)
      //
      // engine-v1.17.4: 비동기 콜백에서 setLocal 호출 시 dynamicState가 stale 값을 가질 수 있음
      // __g7ForcedLocalFields는 업데이트된 필드만 저장하여, 해당 필드만 우선 적용
      // 다른 필드의 사용자 입력은 dynamicState에서 보존됨
      // engine-v1.41.0: _localInit이 존재하지만 아직 localDynamicState에 반영되지 않은 경우
      // stale dynamicState(init_actions 기본값의 빈 배열 등)가 dataContext._local의
      // API 데이터를 덮어쓰는 것을 방지 (CKEditor 등 플러그인 onMount setLocal 경합 해소)
      //
      // 첫 렌더 시 dynamicState는:
      // - 신규 컴포넌트: { loadingActions: {} } (useState 초기값) → 건너뛰어도 결과 동일
      // - _fromBase 컴포넌트: 이전 페이지 stale 데이터 → 건너뛰는 것이 정확
      // dataContext._local은 handleRouteChange에서 init_actions + API 데이터가
      // 완전히 머지된 상태이므로 단독 사용 시 불완전하지 않음
      const hasUnappliedInit = dataContext._localInit
        && dataContext._localInit !== lastProcessedInitRef.current;
      let localState: Record<string, any>;
      if (hasUnappliedInit && dataContext._local) {
        // @since engine-v1.94.0: 페이지 루트는 이 렌더에서 렌더 시점의 저장소 B 를 쓴다.
        // dataContext._local 은 마지막으로 `_global` 을 실은 루트 다시 그리기 때의 B 사본이다. 입력칸의 setState·자동바인딩은
        // B 에 render:false 로 쓰므로 사본에 닿지 않고, 데이터 소스 initLocal 갱신(progressive·다시 받기·쿼리 갱신)은
        // `_global` 없이 `_localInit` 만 싣는다. 그래서 A 를 뺀 이 렌더가 늦은 사본을 그려, 같은 화면의 다른 `_local` 칸
        // (내 정보 수정의 비밀번호 확인, 주문서의 받는 분·주소 등)이 한 커밋 동안 앞 값으로 돌아가고 그 사이 친 키가 앞 글자를
        // 잃었다(engine-v1.41.0 부터). 응답 처리 때 B 를 복사해 싣지 않고 여기서 읽는 것은 응답 처리 뒤, 커밋 전에 친 키도 담기 위해서다.
        // 대상은 레이아웃 루트만이다 — 모달 렌더러(layoutKey 없음)의 상태는 모달 자신의 것이고, 레이아웃 편집기 미리보기는
        // 호스트 앱의 B 가 아니라 미리보기 문맥을 쓴다(isEditMode).
        const renderTimeLocal = (!parentComponentContext && layoutKey && !isEditMode)
          ? (window as any).__templateApp?.getGlobalState?.()?._local
          : undefined;
        localState = renderTimeLocal && typeof renderTimeLocal === 'object' && !Array.isArray(renderTimeLocal)
          ? renderTimeLocal
          : dataContext._local;
      } else {
        // @since engine-v1.99.4: 자식 렌더러는 mergeChildRenderLocal 로 합성한다 — 값은 deepMergeState 와 같고, dynamicState 가
        // 부모 _local 의 얕은 사본이며 부모 _local 이 이미 일반 객체로만 된 병합 결과면 복사하지 않고 그대로 쓴다(helpers/StateMerge 참조).
        // 렌더러마다 화면 상태 전체를 복사하던 비용(렌더러 수 × 상태 크기) 때문에 요소가 많은 화면에서 키마다 0.3~0.5초가 들었다.
        // 루트 렌더러(부모 문맥 없음)의 합성은 종전과 같다.
        localState = dataContext._local
          ? (parentComponentContext
            ? mergeChildRenderLocal(dataContext._local, dynamicState)
            : deepMergeState(dataContext._local, dynamicState))
          : dynamicState;
        // engine-v1.81.2 (7.1.1): 루트급 렌더러는 늦은 B 사본에만 남은 키(A·정본 B 가 모두 버린 키)를 뺀다 — dropLaggingRenderBaseKeys 참조.
        // 자식 렌더러는 dataContext._local·dynamicState 가 모두 부모의 같은 화면 문맥이라 해당 없다.
        if (!parentComponentContext && dataContext._local) {
          const canonicalLocal = (window as any).__templateApp?.getGlobalState?.()?._local;
          localState = dropLaggingRenderBaseKeys(
            localState,
            dataContext._local,
            dynamicState,
            canonicalLocal
          );
          // engine-v1.81.2 (7.1.1): 액션 밖 shallow·replace setLocal 이 교체한 키는 정본 B 값으로 그린다 — applySetLocalReplacedKeys 참조.
          // 레이아웃 루트(layoutKey 를 받는 페이지 루트)만 — 모달 렌더러의 저장소 A 는 모달 자신의 상태라 페이지 B 로 덮지 않는다
          if (layoutKey) {
            localState = applySetLocalReplacedKeys(
              localState,
              dynamicState,
              canonicalLocal,
              (window as any).__g7SetLocalReplacedKeys
            );
          }
        }
      }

      // __g7ForcedLocalFields가 있으면 해당 필드만 최우선으로 병합 (비동기 setLocal fallback 지원)
      const forcedLocalFields = (window as any).__g7ForcedLocalFields;
      if (forcedLocalFields) {
        // 값은 deepMergeState(localState, forcedLocalFields) 와 같다 — 일반 객체로만 된 표식을 이어 자식이 복사를 건너뛰게 한다 (engine-v1.99.4)
        localState = mergeForcedRenderLocal(localState, forcedLocalFields);
      }

      const result: Record<string, any> = {
        ...dataContext,
        _local: localState,
      };

      // _computedDefinitions가 있으면 최신 _local로 _computed 재계산
      const computedDefinitions = (dataContext as any)._computedDefinitions;
      if (computedDefinitions && Object.keys(computedDefinitions).length > 0) {
        // ── computed 스코프 물려받기 (engine-v1.74.0) ────────────────────────────────
        // 자식의 computed 입력은 부모와 같다: renderChildren 경로에서 자식 dataContext 는 부모의
        // extendedDataContext 그 자체이고(parentComponentContext.parentDataContext 와 같은 객체),
        // 자식 dynamicState 는 parentComponentContext.state = { ...부모 extendedDataContext._local } 이라
        // deepMergeState(부모 _local, 그 사본) 은 부모 _local 과 같은 값이다(둘은 부모의 같은 useMemo
        // 세대에서 만들어진다 — componentContext 의 state·parentDataContext 규칙을 바꾸면 이 전제가 깨진다).
        // 입력이 같으면 결과도 같으므로 부모 값을 그대로 쓴다. 아래 조건이 하나라도 거짓·불명이면 종전대로
        // 직접 계산한다: (a) 부모가 넘긴 컨텍스트 그대로 (b) 같은 정의 (c) 같은 격리 상태 (d) 같은 forced 필드
        // (e) 미적용 _localInit 없음 (f) 편집 모드 아님 (g) 부모 값 존재 (h) 뒤쪽 키 참조 없는 정의(D12).
        const engineFlags = getEngineFlags();
        const isolatedState = isolatedContext?.state;
        const parentScope = (dataContext as any)[COMPUTED_SCOPE] as ComputedScopeToken | undefined;
        const inheritedComputed = (dataContext as any)._computed;
        // (a) 은 부모 문맥 그대로이거나, 부모 문맥에 반복 행 변수만 더했고 정의가 그 변수를 읽지 않는 행 문맥이다
        // (engine-v1.99.3 — 행 문맥에서 거짓이던 탓에 정렬 목록·반복 행 아래 렌더러마다 computed 를 다시 계산했다).
        const canInherit = engineFlags.computedScopeInheritance
          && !!parentComponentContext
          && (parentComponentContext.parentDataContext === dataContext
            || inheritsThroughIterationScope(dataContext, parentComponentContext.parentDataContext, computedDefinitions))
          && !!parentScope
          && parentScope.definitions === computedDefinitions
          && parentScope.isolatedState === isolatedState
          && parentScope.forcedLocalFields === forcedLocalFields
          && !hasUnappliedInit
          && !isEditMode
          && inheritedComputed !== null
          && typeof inheritedComputed === 'object'
          && isInheritableDefinitions(computedDefinitions);

        if (canInherit && !engineFlags.verifyComputedInheritance) {
          // 같은 참조를 물려받는다. 부모 토큰은 스프레드(result = { ...dataContext })로 이미 실려 있다.
          result._computed = inheritedComputed;
        } else {
        // 재계산용 컨텍스트 (최신 _local, _isolated 포함)
        const computedContext = {
          ...result,
          ...(isolatedContext ? { _isolated: isolatedContext.state } : {}),
        };
        const previousComputed: Record<string, any> = (dataContext as any)._computed ?? {};

        // DevTools: 성능 최적화 - 활성화 여부를 루프 밖에서 한 번만 확인
        const devToolsForComputed = getDevTools();
        const isDevToolsEnabled = devToolsForComputed?.isEnabled() ?? false;

        // 평가 규칙(정의 순서 참조·trim·파이프·$switch·리터럴)은 공용 평가기가 정한다 — 렌더·액션·
        // 라우트 진입·편집기가 같은 구현을 쓴다. 인스턴스마다 새 엔진을 만들지 않고 공유 엔진을 쓴다
        // (evaluateExpression 에는 값 캐시가 없고, 파이프·$switch 는 skipCache 로 평가된다).
        // @since engine-v1.74.0
        const computedNow = evaluateComputedDefinitions(computedDefinitions, computedContext, bindingEngine, {
          previous: previousComputed,
          onError: 'keep-previous',
          failureLog: (key, error) => logger.warn(`Failed to recalculate computed value: ${key}`, error),
          // DevTools: Computed 추적 - 값이 변경되었거나 에러가 발생한 경우에만 추적
          track: isDevToolsEnabled && devToolsForComputed
            ? (key, expression, value, computedError, duration) => {
              const previousValue = previousComputed[key];
              if (!computedError && previousValue === value) return;
              devToolsForComputed.trackComputedProperty?.(
                key,
                typeof expression === 'string' ? expression : JSON.stringify(expression),
                // 의존성 종류는 DevTools 계약 값(state)이고 경로가 `_local` 이다
                [{ type: 'state', path: '_local', value: result._local }],
                value,
                duration ?? 0,
                effectiveComponentDef.id,
                computedError
              );
              // 값이 변경되었으면 재계산 추적
              if (previousValue !== value) {
                devToolsForComputed.trackComputedRecalc?.(
                  key,
                  'dependency-change',
                  previousValue,
                  value,
                  duration ?? 0,
                  { type: 'state', path: '_local' },
                  effectiveComponentDef.id
                );
              }
            }
            : undefined,
        });

        if (canInherit && isSameComputed(inheritedComputed, computedNow, computedDefinitions)) {
          // 그림자 검증(개발·실측 전용)에서 물려받을 값과 같으면 물려받은 참조·토큰을 그대로 쓴다.
          result._computed = inheritedComputed;
        } else {
          if (canInherit) {
            // 그림자 검증 불일치 — 물려받기 경계 조건 누락의 신호다. 계산한 값을 쓰고 새 토큰을 발행한다
            // (조상 토큰을 넘기면 자손이 다른 값을 물려받는다).
            console.error('[computed-scope-mismatch]', {
              componentId: effectiveComponentDef.id,
              keys: diffComputedKeys(inheritedComputed, computedNow, computedDefinitions),
            });
          }
          result._computed = computedNow;
          // 계산한 렌더러는 항상 새 토큰을 심는다 — 스프레드로 따라온 조상 토큰을 덮는다.
          (result as any)[COMPUTED_SCOPE] = {
            definitions: computedDefinitions,
            isolatedState,
            forcedLocalFields,
            owner: effectiveComponentDef.id,
          } satisfies ComputedScopeToken;
        }
        }
      }

      // isolatedContext가 있으면 _isolated 네임스페이스 추가
      if (isolatedContext) {
        result._isolated = isolatedContext.state;
      }

      // effectiveParentDataContext가 있으면 $parent 네임스페이스 추가
      // 모달 등에서 {{$parent._local.xxx}} 형태로 부모 상태에 접근 가능
      // ParentContextProvider 내부에서는 훅에서 최신 값을 가져옴
      if (effectiveParentDataContext) {
        result.$parent = effectiveParentDataContext;
      }

      // extensionPointProps가 있으면 데이터 컨텍스트에 추가 (표현식 평가)
      // extension_point 컴포넌트의 props가 주입된 컴포넌트에서 {{extensionPointProps.xxx}}로 접근 가능
      // LayoutExtensionService에서 extension_point의 props를 injectedComponent.extensionPointProps에 추가
      // @since engine-v1.28.0: resolveObject()로 표현식 재귀 평가 (일반 props와 동일 수준)
      // @since engine-v1.50.0: **편집 모드 전용** `$t:` 키 2차
      //   해석 — `extensionPointProps.placeholder: "$t:board.form.content_placeholder"`
      //   같은 평문 i18n 키를 핸들러(예: ckeditor5 initEditor) 가 받기 전에 풀어
      //   편집기 캔버스에서 raw 키로 노출되지 않도록 한다. 일반 사이트 렌더는
      //   `isEditMode === false` 라 본 분기 미진입 → 동작 100% 보존.
      if (componentDef.extensionPointProps) {
        const resolved = bindingEngine.resolveObject(
          componentDef.extensionPointProps,
          result,
          isInsideIteration ? { skipCache: true } : undefined
        );
        result.extensionPointProps = isEditMode && translationEngine
          ? resolveTranslationsInValue(resolved, translationEngine, translationContext, result, componentDef.extensionPointProps)
          : resolved;
      }

      // extensionPointCallbacks가 있으면 데이터 컨텍스트에 추가 (평가 없이 그대로 전달)
      // 액션 객체는 ActionDispatcher가 실행 시점에 표현식을 평가하므로 사전 평가하면 안 됨
      // @since engine-v1.28.0
      if (componentDef.extensionPointCallbacks) {
        result.extensionPointCallbacks = componentDef.extensionPointCallbacks;
      }

      // **편집 모드 전용** $templateId / $locale 자동 주입 — `{{삼항 ? '$t:A' : '$t:B'}}`
      // 같은 표현식의 `$t()` 함수가 templateId 폴백을 위해
      // `window.__templateApp.getConfig()` 를 호출하지 않고 컨텍스트에서 바로 가져올
      // 수 있도록 보장.
      //
      // 동기: 편집기 캔버스의 격리 `__templateApp` façade 에는 `getConfig` 가 없어
      // 폴백이 빈 templateId 를 반환 → 사전 조회 실패 → raw key 노출. dataContext 에
      // `$templateId` 가 미리 있으면 그 값을 우선 사용한다(DataBindingEngine 의
      // `$t` 함수 line 1145). 일반 사이트 렌더는 `isEditMode === false` 이므로 본
      // 분기 미진입 → 호스트 `window.__templateApp.getConfig()` fallback 그대로 사용.
      //
      // @since engine-v1.50.0 (라우트 10/12 글쓰기/글수정 i18n
      //   `$t:board.write` raw 키 노출 결함 수정. 호스트 사이트 영향 0)
      if (isEditMode) {
        if (result.$templateId === undefined && translationContext?.templateId) {
          result.$templateId = translationContext.templateId;
        }
        if (result.$locale === undefined && translationContext?.locale) {
          result.$locale = translationContext.locale;
        }
      }

      // computed 스코프 토큰 전달 규칙 (engine-v1.74.0): computed 블록은 위 키들이 result 에 써지기 전에
      // 돈다. 그래서 $parent·extensionPointProps·extensionPointCallbacks 가 여기서 새로 달라지면 이 렌더러의
      // computed 는 그 키 없이 계산된 값이다 — 토큰을 버려 직계 자식이 그 키를 포함한 컨텍스트로 다시 계산하게
      // 한다. (_isolated 는 computedContext 에 이미 있고 조건 (c)가, $templateId·$locale 은 편집 모드 전용이라
      // 조건 (f)가 막는다.) computed 블록 뒤에 새 컨텍스트 키를 추가하면 이 규칙과
      // __tests__/DynamicRenderer.computedLateKeys.test.ts 를 함께 갱신한다.
      if (
        result.$parent !== dataContext.$parent
        || result.extensionPointProps !== dataContext.extensionPointProps
        || result.extensionPointCallbacks !== dataContext.extensionPointCallbacks
      ) {
        (result as any)[COMPUTED_SCOPE] = undefined;
      }

      return result;
      // parentContextHook?.version: $parent._local 변경 시 useMemo 재계산 트리거
      // effectiveParentDataContext는 동일한 객체 참조를 반환할 수 있으므로
      // version 변경으로 강제 재계산
      // componentDef.extensionPointProps: extension_point props 변경 시 재계산
      // componentDef.extensionPointCallbacks: extension_point callbacks 변경 시 재계산
    }, [dataContext, dynamicState, isolatedContext?.state, effectiveParentDataContext, parentContextHook?.version, componentDef.extensionPointProps, componentDef.extensionPointCallbacks]);

    // 매 렌더링마다 최신 _local 상태를 ref에 업데이트
    // useCallback으로 캐싱된 componentContext에서도 stateRef.current로 최신 상태 접근 가능
    latestLocalStateRef.current = extendedDataContext._local;

    // 매 렌더링마다 렌더 환경을 기록 — 셀·슬롯이 호출 시점에 `.current` 를 읽는다(공개 #141)
    renderEnvRef.current = {
      responsiveWidth,
      translationContext,
      translationEngine,
      bindingEngine,
      actionDispatcher,
      componentRegistry: registry,
      isEditMode,
    };

    // 매 렌더링마다 최신 _computed 상태를 ref에 업데이트
    // expandChildren에서 _computed 기반 표현식 평가 시 최신 값 접근 가능
    latestComputedRef.current = (extendedDataContext as any)._computed || {};

    // 매 렌더링마다 최신 부모 데이터 컨텍스트를 ref에 업데이트
    // 모달 내 useCallback 등에서 stale closure 없이 최신 부모 상태 접근 가능
    parentDataContextRef.current = effectiveParentDataContext;

    /**
     * DevTools에 _local/_computed 상태 업데이트
     *
     * 모든 DynamicRenderer에서 DevTools에 상태를 등록합니다.
     * 마지막으로 업데이트된 상태가 DevTools에 표시됩니다.
     * 이를 통해 DevTools 패널에서 _local과 _computed 상태를 실시간으로 확인할 수 있습니다.
     */
    useEffect(() => {
      const devTools = getDevTools();
      if (!devTools?.isEnabled()) return;

      // _local 상태 업데이트 (extendedDataContext._local에 모든 로컬 상태가 병합되어 있음)
      const localState = extendedDataContext._local;
      if (localState) {
        devTools.updateLocalState(localState);
      }

      // _computed 상태 업데이트 (extendedDataContext에서 재계산된 값 사용)
      const computedState = (extendedDataContext as any)._computed;
      if (computedState) {
        devTools.updateComputedState(computedState);
      }

      // $parent 컨텍스트 업데이트 (모달/자식 레이아웃에서 부모 상태 접근용)
      // DevTools에서 {{$parent._local.xxx}} 형태의 바인딩 디버깅 가능
      // effectiveParentDataContext가 있는 경우에만 업데이트 (최상위 레이아웃이 덮어쓰지 않도록)
      if (effectiveParentDataContext) {
        devTools.updateParentContext?.(effectiveParentDataContext);
      }

      // 상태 계층 추적 (g7-state-hierarchy용)
      const componentId = effectiveComponentDef.id || `comp-${Date.now()}`;
      const componentName = effectiveComponentDef.name || 'Unknown';

      // 컴포넌트가 사용하는 상태 소스 추적
      const stateSource = {
        global: Object.keys(dataContext._global || {}),
        local: Object.keys(localState || {}),
        context: parentComponentContext ? Object.keys(parentComponentContext.state || {}) : [],
      };

      const stateProvider = {
        type: parentComponentContext ? 'componentContext' as const : 'dynamicState' as const,
        hasComponentContext: !!parentComponentContext,
        parentId: parentComponentContext ? 'parent' : undefined,
      };

      devTools.trackComponentStateSource?.(componentId, componentName, stateSource, stateProvider);

      // dynamicState 추적
      if (dynamicState && Object.keys(dynamicState).length > 0) {
        devTools.trackDynamicState?.(componentId, dynamicState);
      }

      // 컨텍스트 플로우 추적 (g7-context-flow용)
      const hasExpandChildren = !!(effectiveComponentDef.expandChildren || effectiveComponentDef.props?.expandChildren);
      devTools.trackContextFlow?.(
        componentId,
        componentName,
        !!parentComponentContext,  // contextReceived
        hasExpandChildren,          // passedToChildren
        true                        // usedInRender (렌더링되었으므로 true)
      );
    }, [extendedDataContext._local, dataContext, effectiveComponentDef.id, effectiveComponentDef.name, parentComponentContext, dynamicState, effectiveComponentDef.expandChildren, effectiveComponentDef.props?.expandChildren, effectiveParentDataContext]);

    /**
     * 컴포넌트 컨텍스트 (state, setState, stateRef)
     *
     * ActionDispatcher에서 deepMergeWithState 수행 시 사용되는 상태입니다.
     * extendedDataContext._local을 사용하여 init_actions에서 설정한 값과
     * 컴포넌트 로컬 상태가 모두 포함되도록 합니다.
     *
     * 이전 문제: dynamicState만 사용 → 첫 클릭 시 init_actions 값 손실
     * 해결: extendedDataContext._local 사용 → init_actions 값 + 컴포넌트 상태 병합
     *
     * localDynamicState 의존성 추가: handleLocalSetState가 호출되면 useMemo가 재실행되어
     * 새 componentContext 객체가 생성됨. 이를 통해 자식 컴포넌트(DataGrid 등)의
     * useCallback 의존성(__componentContext?.state)이 변경을 감지할 수 있음.
     *
     * 스프레드 연산자로 state를 새 객체로 생성하여 참조 변경 보장
     *
     * stateRef 추가: DataGrid의 useCallback이 componentContext를 캐싱해도
     * stateRef.current를 통해 항상 최신 _local 상태에 접근 가능.
     * renderExpandContent에서 expandChildren 렌더링 시 최신 상태 반영.
     *
     * computedRef 추가: _computed 값도 _local 기반으로 계산되므로
     * expandChildren에서 _computed 표현식 평가 시 최신 값 접근 가능.
     */
    const componentContext = useMemo(() => ({
      state: { ...extendedDataContext._local },
      setState: handleSetState,
      stateRef: latestLocalStateRef,
      computedRef: latestComputedRef,
      // 렌더 환경 ref (engine-v1.75.2, 공개 #141) — identity 불변이라 deps 에 넣지 않는다
      renderEnvRef,
      // 격리된 상태 컨텍스트 (target: "isolated" setState 지원)
      isolatedContext,
      // 부모 데이터 컨텍스트 전달 (engine-v1.19.1)
      // DataGrid 등 복합 컴포넌트의 cellChildren/footerCells/footerCardChildren에서
      // iteration 패턴 사용 시 데이터소스(order, active_carriers 등)에 접근 필요.
      // getEffectiveContext()에서 데이터소스 키를 최상위 컨텍스트에 병합함.
      parentDataContext: extendedDataContext,
      // 이 노드의 편집기 경로(`data-editor-path` 와 같은 문자열, 편집 모드가 아니면 보통 없음) (공개 #141).
      // children 이 아닌 컴포넌트 배열 prop(Modal 의 `footer`)을 컴포넌트가 직접 그릴 때
      // `${componentPath}.props.footer.${index}` 를 그 렌더러에 넘겨 편집기가 고를 수 있게 한다.
      componentPath,
    }), [extendedDataContext._local, handleSetState, localDynamicState, isolatedContext, extendedDataContext, componentPath]);

    // `<on listen>`(onComponentEvent) 리스너가 실행 시점에 읽을 최신 문맥 — 구독은 마운트 때 한 번이라
    // 콜백이 마운트 시점 문맥을 붙잡으면 `{{_local.x}}` 가 옛 값으로 읽히고, 로컬 setState 가 그 옛 스냅샷을
    // 기준으로 저장소 B 를 맞춘다(리스너가 sequence·conditions 를 실행하게 된 engine-v1.80.0 부터 드러남).
    listenerContextRef.current = { dataContext: extendedDataContext, componentContext };

    /**
     * 조건부 렌더링 평가
     *
     * effectiveComponentDef.if 또는 conditions 속성을 평가하여 렌더링 여부 결정
     * evaluateRenderCondition 함수를 사용하여 if와 conditions 모두 지원
     *
     * @since engine-v1.10.0 - conditions 속성 지원 추가
     */
    const shouldRender = useMemo(() => {
      const result = evaluateRenderCondition(
        {
          if: effectiveComponentDef.if,
          condition: effectiveComponentDef.condition,
          conditions: effectiveComponentDef.conditions,
        },
        extendedDataContext,
        bindingEngine,
        effectiveComponentDef.id
      );

      // DevTools에 조건 추적 (if 또는 condition 또는 conditions 속성이 있는 경우)
      const hasCondition = effectiveComponentDef.if || effectiveComponentDef.condition !== undefined || effectiveComponentDef.conditions;
      if (hasCondition) {
        const devTools = getDevTools();
        if (devTools?.isEnabled()) {
          // if 속성이 있으면 기존 방식으로 추적
          if (effectiveComponentDef.if) {
            devTools.trackIfCondition(
              effectiveComponentDef.id || `if-${Date.now()}`,
              effectiveComponentDef.if,
              result
            );
          }
          // TODO: conditions 속성은 DevTools Phase 5에서 별도 추적 구현 예정
        }
      }

      return result;
      // condition: 편집기가 condition 만 바꾼 정의를 끼우면(props·if 는 그대로) 종전에는 이전 판정을 그대로 썼다 (engine-v1.95.0)
    }, [effectiveComponentDef.if, effectiveComponentDef.condition, effectiveComponentDef.conditions, extendedDataContext, bindingEngine, effectiveComponentDef.id]);

    /**
     * 슬롯 ID 평가
     *
     * slot 속성이 있으면 표현식을 평가하여 실제 슬롯 ID를 결정합니다.
     * skipCache: true 옵션으로 캐시를 무시하여 항상 최신 값을 사용합니다.
     *
     * @since engine-v1.10.0
     */
    const resolvedSlotId = useMemo(() => {
      if (!effectiveComponentDef.slot) return null;

      const slotExpr = effectiveComponentDef.slot;

      // {{...}} 표현식인 경우 평가
      if (slotExpr.startsWith('{{') && slotExpr.endsWith('}}')) {
        const expr = slotExpr.slice(2, -2).trim();
        try {
          // DevTools 추적을 위한 컴포넌트 컨텍스트 정보
          const slotTrackingInfo = isDevToolsTracking() ? {
            componentId: effectiveComponentDef.id,
            componentName: effectiveComponentDef.name,
            propName: 'slot',
          } : undefined;
          // 파이프 표현식은 evaluatePipeExpression 으로 평가한다 — evaluateExpression 은
          // `|` 를 JS 비트 OR 로 보므로 결과가 문자열이 아니게 되고, 아래 `typeof result === 'string'`
          // 가드에 걸려 슬롯 미등록으로 조용히 흡수된다(컴포넌트가 화면에서 사라짐).
          // @since engine-v1.54.10
          const result = hasPipes(expr)
            ? bindingEngine.evaluatePipeExpression(expr, extendedDataContext, { skipCache: true }, slotTrackingInfo)
            : bindingEngine.evaluateExpression(expr, extendedDataContext, slotTrackingInfo);
          if (logger.isDebugEnabled?.() || isDevToolsTracking()) {
            logger.log(`[Slot] 표현식 평가: "${expr}" => "${result}" (컴포넌트: ${effectiveComponentDef.id})`);
          }
          return typeof result === 'string' ? result : null;
        } catch (error) {
          logger.warn(
            `slot 표현식 평가 실패 (컴포넌트: ${effectiveComponentDef.id}):`,
            error
          );
          return null;
        }
      }

      // 정적 슬롯 ID
      if (logger.isDebugEnabled?.() || isDevToolsTracking()) {
        logger.log(`[Slot] 정적 슬롯 ID: "${slotExpr}" (컴포넌트: ${effectiveComponentDef.id})`);
      }
      return slotExpr;
    }, [effectiveComponentDef.slot, effectiveComponentDef.id, extendedDataContext, bindingEngine]);

    /**
     * 슬롯 등록 키 (중복 등록 방지용)
     *
     * 동일한 컴포넌트가 동일한 슬롯에 중복 등록되는 것을 방지합니다.
     */
    const slotRegistrationKey = useMemo(() => {
      if (!resolvedSlotId || !effectiveComponentDef.id) return '';
      return `${effectiveComponentDef.id}-${resolvedSlotId}-${JSON.stringify(effectiveComponentDef.slotOrder ?? 0)}`;
    }, [resolvedSlotId, effectiveComponentDef.id, effectiveComponentDef.slotOrder]);

    /**
     * 이전 슬롯 ID 추적 (슬롯 변경 시 이전 슬롯에서 제거하기 위함)
     */
    const prevSlotIdRef = useRef<string | null>(null);

    /**
     * 슬롯 등록/해제 처리
     *
     * - slot 속성이 있는 컴포넌트는 원래 위치에서 렌더링되지 않음
     * - 대신 SlotContext에 등록되어 SlotContainer에서 렌더링됨
     * - 슬롯 ID가 변경되면 이전 슬롯에서 제거 후 새 슬롯에 등록
     *
     * 중요: React Context 대신 window.__slotContextValue를 직접 사용
     * - React의 리렌더링 시 Context 값이 defaultValue로 잠시 변경되는 타이밍 이슈 방지
     * - SlotProvider가 항상 전역 변수에 최신 값을 유지
     */
    useEffect(() => {
      // 전역 SlotContext 값 직접 참조 (타이밍 이슈 방지)
      const globalSlotContext = (window as any).__slotContextValue;
      const isSlotEnabled = globalSlotContext?.isEnabled ?? false;

      // 디버그: 슬롯 등록 조건 확인
      if (effectiveComponentDef.slot) {
        logger.log(`[Slot Registration] 컴포넌트: ${effectiveComponentDef.id}, isSlotEnabled: ${isSlotEnabled}, shouldRender: ${shouldRender}, resolvedSlotId: ${resolvedSlotId}`);
      }

      // 슬롯 컨텍스트가 비활성화되었거나 렌더링 조건이 false면 등록 안함
      if (!isSlotEnabled || !shouldRender) {
        if (effectiveComponentDef.slot) {
          logger.log(`[Slot Registration] 등록 스킵 - isSlotEnabled: ${isSlotEnabled}, shouldRender: ${shouldRender}`);
        }
        // 이전에 등록된 경우 해제
        if (prevSlotIdRef.current && effectiveComponentDef.id && globalSlotContext) {
          globalSlotContext.unregisterFromSlot(prevSlotIdRef.current, effectiveComponentDef.id);
          prevSlotIdRef.current = null;
        }
        return;
      }

      // 슬롯 ID가 없으면 등록 안함
      if (!resolvedSlotId || !effectiveComponentDef.id) {
        if (effectiveComponentDef.slot) {
          logger.log(`[Slot Registration] 등록 스킵 - resolvedSlotId: ${resolvedSlotId}, id: ${effectiveComponentDef.id}`);
        }
        // 이전에 등록된 경우 해제
        if (prevSlotIdRef.current && effectiveComponentDef.id && globalSlotContext) {
          globalSlotContext.unregisterFromSlot(prevSlotIdRef.current, effectiveComponentDef.id);
          prevSlotIdRef.current = null;
        }
        return;
      }

      // 슬롯 ID가 변경된 경우 이전 슬롯에서 제거
      if (prevSlotIdRef.current && prevSlotIdRef.current !== resolvedSlotId) {
        globalSlotContext.unregisterFromSlot(prevSlotIdRef.current, effectiveComponentDef.id);
      }

      // 슬롯에 등록 (slot 속성을 제거한 컴포넌트 정의)
      const componentDefWithoutSlot = {
        ...effectiveComponentDef,
        slot: undefined,
        slotOrder: undefined,
      };

      globalSlotContext.registerToSlot(resolvedSlotId, effectiveComponentDef.id, {
        componentDef: componentDefWithoutSlot,
        // 루트급 노드(parentComponentContext 없음)는 자기가 만든 화면 문맥을 넘긴다 (engine-v1.81.2, 7.1.1) — 받은 prop 은 마지막 루트
        // 다시 그리기 때의 B 사본이라, 슬롯 내용(자식 렌더러)이 그 사본과 이 노드의 상태를 다시 깊게 병합하면 이 노드가 뺀 늦은 사본 키
        // (dropLaggingRenderBaseKeys)·정본으로 맞춘 키(applySetLocalReplacedKeys)가 슬롯 안에서만 되살아났다. 자식 노드의 prop 은 이미
        // 부모의 화면 문맥이라 종전과 같다
        dataContext: parentComponentContext ? dataContext : extendedDataContext,
        order: effectiveComponentDef.slotOrder ?? 0,
        parentFormContext: parentFormContextProp ?? null,
        getParentComponentContext: () => componentContext,
        translationContext: translationContext,
        registrationKey: slotRegistrationKey,
        // 등록 렌더러의 렌더 환경 — SlotContainer 가 호스트 값 대신 이것으로 슬롯 내용을 그린다(공개 #141)
        // @since engine-v1.75.2
        getRenderEnv: () => renderEnvRef.current,
        // 슬롯 노드의 원본 편집 경로 — 편집 캔버스에서 슬롯 내용에 편집 마커가 원본 경로로 붙는다
        // @since engine-v1.75.2
        componentPath,
      });

      prevSlotIdRef.current = resolvedSlotId;

      // 클린업: 언마운트 시 슬롯에서 제거
      return () => {
        // 클린업 시에도 전역 변수에서 직접 가져옴
        const cleanupSlotContext = (window as any).__slotContextValue;
        if (resolvedSlotId && effectiveComponentDef.id && cleanupSlotContext) {
          cleanupSlotContext.unregisterFromSlot(resolvedSlotId, effectiveComponentDef.id);
        }
      };
    }, [
      // slotContext 의존성 제거 - 전역 변수 사용으로 불필요
      shouldRender,
      resolvedSlotId,
      effectiveComponentDef,
      dataContext,
      // 루트급 노드의 등록 문맥 (engine-v1.81.2) — componentContext 가 이미 이것에 따라 바뀌므로 등록 횟수는 같다
      extendedDataContext,
      parentFormContextProp,
      componentContext,
      translationContext,
      slotRegistrationKey,
      componentPath,
    ]);

    /**
     * 값에 대해 재귀적으로 다국어 번역을 처리합니다.
     *
     * $t:defer: prefix가 있는 번역 문자열은 건너뛰고 원본을 유지합니다.
     * 이 문자열은 renderItemChildren에서 올바른 iteration 컨텍스트와 함께 처리됩니다.
     *
     * `definition` 은 값의 해석 전 원문이다 — 번역 인자 식은 여기 적힌 것만 계산하고, 데이터에서 온 식은 글자 그대로 둔다
     * (engine-v1.103.0).
     *
     * @example
     * - "$t:common.hello" → 즉시 번역
     * - "$t:defer:admin.modules.vendor|vendor={{row.vendor}}" → 번역 건너뜀 (renderItemChildren에서 처리)
     */
    const resolveTranslationsDeep = useCallback((value: any, definition: unknown): any => {
      if (typeof value === 'string') {
        // raw 마커: 번역 면제 — 마커 제거 후 원본 반환
        // @since engine-v1.27.0
        if (isRawWrapped(value)) {
          return stripTranslationParamMarkers(unwrapRaw(value));
        }

        // 혼합 보간 시 raw 마커 영역 보호
        // 예: "제목: \uFDD0$t:admin.key\uFDD1 - $t:common.by"
        // 마커 내부의 $t:는 번역에서 제외, 외부의 $t:만 번역
        // @since engine-v1.27.0
        if (containsRawMarker(value)) {
          const rawSegments: string[] = [];
          const protectedValue = value.replace(
            new RegExp(`${RAW_MARKER_START}([^${RAW_MARKER_END}]*)${RAW_MARKER_END}`, 'g'),
            (_m: string, content: string) => {
              rawSegments.push(content);
              return `${RAW_PLACEHOLDER_MARKER}${rawSegments.length - 1}${RAW_PLACEHOLDER_MARKER}`;
            }
          );
          // 나머지 부분만 번역
          let translated = protectedValue;
          if (/\$t:[a-zA-Z0-9._-]+/.test(protectedValue)) {
            translated = translationEngine.resolveTranslations(
              protectedValue,
              translationContext,
              extendedDataContext,
              paramSourceOptions(protectedValue, definition)
            );
          }
          // 플레이스홀더를 원본으로 복원 (번역하지 않은 경우의 `$t:` 인자 값 보호 표식도 걷는다 — engine-v1.80.1)
          return stripTranslationParamMarkers(translated).replace(
            new RegExp(`${RAW_PLACEHOLDER_MARKER}(\\d+)${RAW_PLACEHOLDER_MARKER}`, 'g'),
            (_m: string, idx: string) => rawSegments[parseInt(idx)]
          );
        }

        // $t:defer: prefix가 있으면 번역하지 않고 원본 반환
        // renderItemChildren에서 올바른 컨텍스트와 함께 처리됨
        // 번역하지 않고 돌려주는 자리는 `$t:` 인자 값 보호 표식을 걷는다(engine-v1.80.1 — 표식은 번역 엔진만 읽는다)
        if (value.startsWith('$t:defer:')) {
          return stripTranslationParamMarkers(value);
        }
        // 문자열 내에 $t: 번역 패턴이 있는지 확인
        // $t: 뒤에 번역 키(알파벳, 숫자, 점, 대시, 언더스코어)가 오는 패턴만 매칭
        // 예: "$t:common.save", "27$t:admin.roles.form.suffix"
        if (/\$t:[a-zA-Z0-9._-]+/.test(value)) {
          // JSON 구조 문자열 내부의 $t: 토큰은 데이터 자체의 일부이므로 번역하지 않음
          // 예: CodeEditor value prop의 레이아웃 JSON 문자열 {"text":"$t:error.401.title"}
          // @since engine-v1.26.1
          const trimmed = value.trim();
          if (
            (trimmed.startsWith('{') && trimmed.endsWith('}')) ||
            (trimmed.startsWith('[') && trimmed.endsWith(']'))
          ) {
            return stripTranslationParamMarkers(value);
          }
          return translationEngine.resolveTranslations(
            value,
            translationContext,
            extendedDataContext,
            paramSourceOptions(value, definition)
          );
        }
        return value;
      }

      if (Array.isArray(value)) {
        return value.map((item) => resolveTranslationsDeep(item, definition));
      }

      if (value && typeof value === 'object') {
        // 액션 정의 객체는 미리 번역하지 않는다 — props 바인딩(DataBindingEngine.resolveObject)과 반복 렌더
        // (RenderHelpers.resolveValue)가 이미 건너뛰는 규칙을 번역 단계에도 맞춘다. 컴포넌트 정의를 담은 prop
        // (Modal `footer`·`titlePrefix` 등)의 단추 액션까지 내려가면 `$t:키|이름={{response…}}` 를 응답이 오기 전
        // 렌더 문맥(response 없음)으로 번역해 인자 자리가 빈 글자로 굳었다(설치 창 「(서명자: )」).
        // 액션 안의 `$t:` 는 실행 시점에 디스패처가 번역한다(toast·setError·showAlert·confirm, `$t:` 를 내는 식).
        // 번역은 하지 않되 원문 표식은 벗긴다 — `{{raw:식}}` 결과가 액션 모양 객체면 handler 이름까지 감싸여 있어,
        // 반복 렌더 경로(RenderHelpers 의 `stripRawDeep(finalProps)`)와 같게 표식만 걷는다.
        // @since engine-v1.96.1
        if (bindingEngine.isActionDefinition(value)) {
          return stripRawDeep(value);
        }

        const result: Record<string, any> = {};
        for (const [k, v] of Object.entries(value)) {
          result[k] = resolveTranslationsDeep(v, definition);
        }
        return result;
      }

      return value;
    }, [translationEngine, translationContext, extendedDataContext, bindingEngine]);

    /**
     * 복잡한 표현식 여부 감지
     *
     * 판정은 BindingShape 정본에 위임한다 — 종전에는 이 자리의 문자 집합이 좁아
     * `query['sales_status[]']` 같은 따옴표 키 인덱싱과 배열/객체 리터럴이
     * "단순 경로" 로 오판되어 경로 탐색으로 갔고, 결과는 조용한 undefined 였다.
     * 같은 식이 `if`(RenderHelpers 방언)에서는 정상 동작해 재현 위치를 특정하기 어려웠다.
     *
     * @since engine-v1.55.0
     */
    const isComplexExpression = useCallback(
      (expr: string): boolean => canonicalIsComplexExpression(expr),
      [],
    );

    /**
     * 단일 바인딩 표현식 추출
     *
     * 전체가 `{{...}}` 로 감싸진 식이면 내부 식을, 아니면 null 을 반환한다.
     * 판정은 BindingShape 정본에 위임한다 (따옴표·이스케이프·중괄호 균형 추적).
     *
     * @since engine-v1.55.0
     */
    const extractSingleBinding = useCallback(
      (value: string): string | null => canonicalExtractSingleBinding(value),
      [],
    );

    /**
     * `_global` 에 묶인 제어 입력의 표시용 대기 값 (engine-v1.80.1, 7.1.1 — 7.1.0 부터의 결함)
     *
     * `value="{{_global.…}}"` + `<on type="change"><set-state target="global">` 꼴의 입력칸은 키 입력마다 전역 상태를 쓰는데,
     * 전역 상태의 다시 그리기는 미뤄진다(TemplateApp.setGlobalState → 동적 import → startTransition). 이벤트 안에 바로 반영되는
     * React 갱신이 없으면 React 가 입력을 직전 렌더 값으로 되돌려, 다음 키가 미뤄진 렌더보다 먼저 오면 직전 글자가 빠졌다.
     * onChange 에서 입력 값을 잡아 이 노드만 바로 다시 그리고, 상태가 그 값이 되면 확정한다(자동바인딩 칸의 같은 처리는
     * globalAutoBindingPendingRef). 상태가 대기 전 값·이 칸이 쓴 값이 아닌 다른 값으로 바뀌거나(외부 초기화·값 가공), 마지막
     * 입력 뒤 HELD_INPUT_EXPIRY_MS 동안 상태가 따라오지 않으면(입력을 받아들이지 않는 onChange) 대기 값을 버린다.
     */
    const heldInputPendingRef = useRef<{ value: string; baseline: string; written: Set<string> } | null>(null);
    const [heldInputRenderTick, setHeldInputRenderTick] = useState(0);

    /**
     * Props 처리
     *
     * 1. 데이터 바인딩 ({{variable}})
     * 2. 다국어 번역 ($t:key) - 재귀적 처리
     * 3. 액션 바인딩 (onClick 등)
     */
    /** 정의에 자식이 있는지 — resolvedProps 가 컴포넌트 문맥 전달 여부를 정할 때 읽는다 (engine-v1.95.0) */
    const hasChildDefinitions = !!(effectiveComponentDef.children && effectiveComponentDef.children.length > 0);

    const resolvedProps = useMemo(() => {
      let props = { ...(effectiveComponentDef.props || {}) };

      // 기본 skipBindingKeys (하위 호환성)
      // 컴포넌트 내부에서 자체적으로 바인딩 처리하는 키들
      // (DEFAULT_SKIP_BINDING_KEYS — 파일 상단 상수, 셀 responsive 구간 추적과 공유)

      // 컴포넌트 메타데이터에서 skipBindingKeys 조회
      const componentMeta = registry.getMetadata(effectiveComponentDef.name);
      const componentSkipKeys = componentMeta?.skipBindingKeys || [];

      // 기본값과 컴포넌트별 설정 병합 (중복 제거)
      const skipBindingKeys = [...new Set([...DEFAULT_SKIP_BINDING_KEYS, ...componentSkipKeys])];

      // iteration 컨텍스트에서는 캐시 사용 안 함
      // 같은 표현식이 다른 아이템 컨텍스트로 평가되어야 하므로 캐시 사용 시 잘못된 값 반환
      const bindingOptions = isInsideIteration ? { skipCache: true } : undefined;

      // 중첩 객체 해석에도 컴포넌트별 skipBindingKeys 를 전달한다.
      // 종전에는 전달하지 않아 resolveObject 의 기본 4개만 적용됐고, 그래서 컴포넌트가
      // "내가 직접 반복 렌더한다" 고 선언한 키가 중첩 위치에서는 선평가됐다 —
      // 그 시점에는 항목 컨텍스트가 없으므로 표현식이 stale 값으로 고정된다.
      // 저장소 전수 스캔 기준 현재 해당 위치 0건(예방 목적). @since engine-v1.55.1
      // 문자열 보간은 아래 2단계(resolveTranslationsDeep)가 곧바로 번역하므로 `$t:키|이름={{값}}` 의 인자 자리 값을
      // 보호한다 — 값의 `&`·`|`·`=`·끝 ` /` 가 인자 구분자로 읽히지 않는다(engine-v1.80.1).
      const interpolationOptions = { ...(bindingOptions ?? {}), protectTranslationParams: true };
      const nestedBindingOptions = { ...interpolationOptions, skipBindingKeys };

      // _computed 참조 표현식의 캐시 스킵 여부를 판별하는 헬퍼
      // _computed는 컴포넌트마다 _local 기반으로 재계산되므로 컴포넌트 간 공유 캐시 사용 시
      // 먼저 렌더링된 컴포넌트의 stale 값이 이후 컴포넌트에 전파되는 버그 발생
      const getComputedAwareOptions = (expr: string) => {
        if (bindingOptions) return bindingOptions; // iteration이면 이미 skipCache
        if (expr.startsWith('_computed') || expr.startsWith('$computed')) {
          return { skipCache: true };
        }
        return undefined;
      };

      // 1. 데이터 바인딩
      // DevTools 추적 정보 객체는 추적이 켜져 있을 때만 만든다(꺼져 있으면 undefined — 수신 측은 선택 인자).
      // @since engine-v1.74.0
      const devToolsTracking = isDevToolsTracking();

      for (const [key, value] of Object.entries(props)) {
        // 특정 키는 바인딩 처리 건너뛰기
        if (skipBindingKeys.includes(key)) {
          continue;
        }
        if (typeof value === 'string') {
          // 전체가 {{expression}} 패턴인 경우 (복잡한 표현식 포함)
          const singleBindingPath = extractSingleBinding(value);
          if (singleBindingPath !== null) {
            // raw: 접두사 감지 @since engine-v1.27.0
            let isRawBinding = false;
            let effectivePath = singleBindingPath;
            if (singleBindingPath.startsWith(RAW_PREFIX)) {
              isRawBinding = true;
              effectivePath = singleBindingPath.slice(RAW_PREFIX.length);
            }

            // 복잡한 표현식(삼항 연산자, 논리 연산자 등)인 경우 evaluateExpression 사용
            // DevTools 추적을 위한 컴포넌트 컨텍스트 정보
            const trackingInfo = devToolsTracking ? {
              componentId: effectiveComponentDef.id,
              componentName: effectiveComponentDef.name,
              propName: key,
            } : undefined;

            let resolvedValue;
            if (hasPipes(effectivePath)) {
              // 파이프 표현식은 evaluatePipeExpression 으로 평가한다.
              // isComplexExpression 은 `|` 를 연산자로 보므로 그대로 두면
              // `value | pipe` 가 JS 비트 OR 로 평가된다 — text 처리와 동일 분기.
              // @since engine-v1.54.3
              // prop 값은 원본 타입이 필요하므로 문자열 서식을 거치지 않으며,
              // 캐시 옵션도 다른 분기와 동일하게 _computed 인지를 반영한다.
              // @since engine-v1.54.9
              try {
                resolvedValue = bindingEngine.evaluatePipeExpression(
                  effectivePath,
                  extendedDataContext,
                  getComputedAwareOptions(effectivePath),
                  trackingInfo,
                );
              } catch (error) {
                logger.warn(
                  `파이프 표현식 평가 실패 (컴포넌트: ${effectiveComponentDef.id}, prop: ${key}):`,
                  error
                );
                resolvedValue = undefined;
              }
            } else if (isComplexExpression(effectivePath)) {
              try {
                resolvedValue = bindingEngine.evaluateExpression(effectivePath, extendedDataContext, trackingInfo);
              } catch (error) {
                logger.warn(
                  `표현식 평가 실패 (컴포넌트: ${effectiveComponentDef.id}, prop: ${key}):`,
                  error
                );
                resolvedValue = undefined;
              }
            } else {
              resolvedValue = bindingEngine.resolve(effectivePath, extendedDataContext, getComputedAwareOptions(effectivePath), trackingInfo);
            }
            props[key] = isRawBinding && resolvedValue != null ? wrapRawDeep(resolvedValue) : resolvedValue;
          } else {
            // 문자열 보간 (예: "Hello {{name}}")
            const trackingInfo = devToolsTracking ? {
              componentId: effectiveComponentDef.id,
              componentName: effectiveComponentDef.name,
              propName: key,
            } : undefined;
            props[key] = bindingEngine.resolveBindings(value, extendedDataContext, interpolationOptions, trackingInfo);
          }
        } else if (Array.isArray(value)) {
          props[key] = value.map((item) =>
            typeof item === 'string'
              ? bindingEngine.resolveBindings(item, extendedDataContext, interpolationOptions)
              : typeof item === 'object' && item !== null
                ? bindingEngine.resolveObject(item, extendedDataContext, nestedBindingOptions)
                : item
          );
        } else if (value && typeof value === 'object') {
          props[key] = bindingEngine.resolveObject(value, extendedDataContext, nestedBindingOptions);
        }
      }


      // 2. 다국어 번역 (재귀적 처리)
      for (const [key, value] of Object.entries(props)) {
        const definition = effectiveComponentDef.props?.[key];
        // 입력칸의 값은 사용자가 쓴 글자다 — 번역하지 않고 내부 표식만 걷는다 (engine-v1.103.2)
        props[key] = isUserEnteredValue(effectiveComponentDef.name, key, definition)
          ? stripRawDeep(value)
          : resolveTranslationsDeep(value, definition);
      }

      // 2.5. style prop이 문자열인 경우 React style 객체로 변환
      // React에서 style prop은 객체여야 하므로, CSS 문자열을 자동 변환
      if (typeof props.style === 'string') {
        props.style = parseCSSStringToStyleObject(props.style);
      }

      // 2.6. URL 속성의 실행 스킴 무해화 (KVE-2026-2348)
      // 바인딩 결과가 `javascript:` 등이면 클릭 한 번으로 현재 origin 에서 코드가 돈다
      // (`<a href="{{_local.redirect_url}}">` ← query). origin 은 제한하지 않는다 —
      // 정상 외부 링크·mailto·tel 은 그대로 둔다. @since engine-v1.73.0
      for (const key of Object.keys(props)) {
        const value = props[key];
        if (typeof value !== 'string') {
          continue;
        }
        if (HREF_URL_PROPS.has(key) && isDangerousScheme(value)) {
          logger.warn(`실행 스킴 URL 을 무해화합니다 (컴포넌트: ${effectiveComponentDef.id}, prop: ${key})`);
          props[key] = '#';
        } else if (NAV_URL_PROPS.has(key) && isDangerousScheme(value)) {
          logger.warn(`실행 스킴 URL 을 제거합니다 (컴포넌트: ${effectiveComponentDef.id}, prop: ${key})`);
          props[key] = undefined;
        } else if (key === 'src' && isScriptScheme(value)) {
          // src 의 data: 는 이미지 인라인에 정당하게 쓰이므로 스크립트 스킴만 막는다
          logger.warn(`실행 스킴 src 를 제거합니다 (컴포넌트: ${effectiveComponentDef.id})`);
          props[key] = undefined;
        }
      }

      // 3. 액션 바인딩 (공유 유틸리티 함수 사용)
      //
      // 편집 모드에서는 navigate/apiCall/openModal 등 모든 액션을 발동하지
      // 않는다 — actions 를 undefined 로 넘겨 바인딩 자체를 건너뛴다. 편집 모드의
      // 클릭은 오직 "요소 선택" 만 의미하며, 액션 발동은 운영 화면에서만 일어난다.
      // (편집 모드 진입 시 actions JSON 값은 보존된 채 단지 onClick 핸들러로 변환되지
      // 않을 뿐이므로 무손실. 저장 시 그대로 직렬화됨.)
      props = bindComponentActions(
        props,
        isEditMode ? undefined : effectiveComponentDef.actions,
        extendedDataContext,
        { componentContext, actionDispatcher }
      );

      // 3.5 `_global` 에 묶인 제어 입력의 표시용 대기 값 (engine-v1.80.1 — 위 heldInputPendingRef 설명)
      // 자동바인딩 칸(name + 폼 dataKey)은 아래 propsWithAutoBinding 이 값을 정하므로 여기서 다루지 않는다.
      const rawValueProp = effectiveComponentDef.props?.value;
      if (
        typeof rawValueProp === 'string'
        && rawValueProp.includes('{{')
        && rawValueProp.includes('_global')
        && typeof props.onChange === 'function'
        && props.type !== 'checkbox'
        && props.type !== 'radio'
        && !(props.name && parentFormContext?.dataKey)
      ) {
        const boundOnChange = props.onChange;
        const baselineText = String(props.value ?? '');
        props.onChange = (...args: any[]) => {
          const target = args[0]?.target;
          if (target && typeof target.value === 'string') {
            const pending = heldInputPendingRef.current;
            const written = pending ? pending.written : new Set<string>();
            written.add(target.value);
            const next = { value: target.value, baseline: pending ? pending.baseline : baselineText, written };
            heldInputPendingRef.current = next;
            setHeldInputRenderTick((tick) => tick + 1);
            setTimeout(() => {
              if (heldInputPendingRef.current === next) {
                heldInputPendingRef.current = null;
                setHeldInputRenderTick((tick) => tick + 1);
              }
            }, HELD_INPUT_EXPIRY_MS);
          }
          return boundOnChange(...args);
        };

        const held = heldInputPendingRef.current;
        if (held) {
          const stateText = String(props.value ?? '');
          if (stateText === held.value) {
            heldInputPendingRef.current = null;
          } else if (stateText === held.baseline || held.written.has(stateText)) {
            props.value = held.value;
          } else {
            heldInputPendingRef.current = null;
          }
        }
      }

      // 4. classMap 처리 (조건부 스타일 매핑)
      // classMap이 있으면 해석하여 기존 className과 병합
      if (effectiveComponentDef.classMap) {
        const classMapResult = resolveClassMap(
          effectiveComponentDef.classMap,
          extendedDataContext,
          bindingEngine,
          { skipCache: true } // iteration 컨텍스트에서 각 row별 다른 값을 가져야 함
        );

        if (classMapResult) {
          // 기존 className과 병합
          const existingClassName = props.className || '';
          props.className = existingClassName
            ? `${existingClassName} ${classMapResult}`
            : classMapResult;
        }
      }

      // 4-1. responsive 구간 classMerge (engine-v1.98.0) — 바인딩·classMap 까지 해석된 className 에 바뀐 토큰만 덧붙인다
      const responsiveClassMerge = (effectiveComponentDef as any).__responsiveClassMerge as string | undefined;
      // className 이 문자열이 아닌 값(배열·객체 — 컴포넌트가 직접 해석하는 형식)이면 건드리지 않는다
      if (responsiveClassMerge && (props.className === undefined || typeof props.className === 'string')) {
        props.className = applyResponsiveClassMerge(
          typeof props.className === 'string' ? props.className : '',
          resolveResponsiveClassMergeValue(responsiveClassMerge, extendedDataContext, bindingEngine)
        );
      }

      // 5. 인라인 스타일 적용
      if (effectiveComponentDef.style) {
        props.style = effectiveComponentDef.style;
      }

      // 6. 동적 상태를 props로 전달
      // Basic 컴포넌트는 HTML 요소를 렌더링하므로 객체 props가 [object Object]로 변환됨
      // Composite 컴포넌트(React 컴포넌트)만 dynamicState를 props로 받을 수 있음
      if (effectiveComponentDef.actions && effectiveComponentDef.actions.length > 0) {
        const isCompositeComponent = effectiveComponentDef.type === 'composite';

        if (isCompositeComponent) {
          // Composite 컴포넌트: dynamicState 전체 전달 (loadingActions, apiError 등)
          Object.assign(props, dynamicState);
        }
        // Basic/Layout 컴포넌트: dynamicState 전달 안 함
        // (바인딩 표현식으로 필요한 값에 접근 가능: {{_local.xxx}})
      }

      // 7. component_layout 처리 (컴포넌트 전용 커스텀 레이아웃)
      // component_layout이 있으면 __componentLayoutDefs prop으로 전달
      // 컴포넌트에서 이를 사용하여 커스텀 렌더링 수행
      if (effectiveComponentDef.component_layout) {
        props.__componentLayoutDefs = effectiveComponentDef.component_layout;
      }

      // 8. componentContext 자동 전달 (Phase 1-3: 확대 적용)
      // 부모 상태(dynamicState)를 자식 컴포넌트가 접근/수정할 수 있도록
      // 다음 조건 중 하나라도 해당하면 __componentContext를 자동 전달:
      // - expandChildren: DataGrid 확장 행 (ComponentDefinition 또는 props)
      // - cellChildren: DataGrid/CardGrid 셀 렌더링 (props 전달)
      // - children: 자식 컴포넌트 렌더링
      // - component_layout: 커스텀 레이아웃 정의
      // - slot: 슬롯 지정 컴포넌트
      // - modalId: 외부 모달을 여는 컴포넌트 (engine-v1.17.3)
      // - composite 타입: 복합 컴포넌트는 내부적으로 dispatch 호출 가능성 있음 (engine-v1.17.3)
      const hasExpandChildren = effectiveComponentDef.expandChildren || effectiveComponentDef.props?.expandChildren;
      const hasCellChildren = effectiveComponentDef.props?.cellChildren;
      const hasChildren = hasChildDefinitions;
      const hasComponentLayout = effectiveComponentDef.component_layout;
      const hasSlot = effectiveComponentDef.slot;
      const hasModalId = effectiveComponentDef.props?.modalId;
      const isCompositeComponent = effectiveComponentDef.type === 'composite';

      if (hasExpandChildren || hasCellChildren || hasChildren || hasComponentLayout || hasSlot || hasModalId || isCompositeComponent) {
        props.__componentContext = componentContext;
      }

      return props;
    }, [
      effectiveComponentDef.props,
      effectiveComponentDef.actions,
      effectiveComponentDef.style,
      effectiveComponentDef.classMap,
      (effectiveComponentDef as any).__responsiveClassMerge,
      effectiveComponentDef.id,
      // 이 메모가 읽는 정의 필드 전부 — 편집기가 props 참조는 그대로 두고 아래 필드만 바꾼 정의를 끼우면 종전에는
      // 이전 결과(컴포넌트 문맥 전달 여부·component_layout·skipBindingKeys)를 그대로 썼다. children 은 개수 유무만 읽으므로
      // 불리언으로 지켜본다(같은 구간 폭 변경·데이터 갱신마다 새 배열이 와도 다시 계산하지 않게) (engine-v1.95.0)
      effectiveComponentDef.name,
      effectiveComponentDef.type,
      effectiveComponentDef.slot,
      effectiveComponentDef.component_layout,
      effectiveComponentDef.expandChildren,
      hasChildDefinitions,
      extendedDataContext,
      translationContext,
      bindingEngine,
      translationEngine,
      componentContext,
      dynamicState,
      resolveTranslationsDeep,
      isComplexExpression,
      extractSingleBinding,
      isInsideIteration,
      heldInputRenderTick,
      parentFormContext?.dataKey,
    ]);

    /**
     * resolvedProps 참조 안정화 (engine-v1.25.0)
     *
     * 상태 변경 시 resolvedProps가 재계산되지만, 해석된 값이 이전과 동일하면
     * 이전 참조를 반환하여 하위 컴포넌트의 React.memo가 실제로 작동하게 합니다.
     * shallowObjectEqual은 각 prop 값을 ===로 비교합니다.
     *
     * @since engine-v1.25.0
     */
    const previousResolvedPropsRef = useRef<Record<string, any> | null>(null);
    const stableResolvedProps = useMemo(() => {
      if (
        previousResolvedPropsRef.current &&
        shallowObjectEqual(previousResolvedPropsRef.current, resolvedProps)
      ) {
        return previousResolvedPropsRef.current;
      }
      previousResolvedPropsRef.current = resolvedProps;
      return resolvedProps;
    }, [resolvedProps]);

    /**
     * DOM id 표현식 해석 (engine-v1.50.0)
     *
     * 노드의 최상위 `id` 필드는 props 가 아니므로 props 바인딩 경로를 타지 않는다.
     * iteration 내부에서 `id: "item_{{$idx}}"` 처럼 표현식을 쓰면 각 row 마다
     * 고유 DOM id 가 되어야 하지만, 보간 없이 그대로 출력되면 같은 리터럴이
     * row 마다 반복되어 W3C HTML id 중복을 유발한다.
     *
     * `{{` 가 포함된 경우에만 extendedDataContext($idx 등 iteration 변수 포함)로
     * 문자열 보간한다. 표현식이 없는 정적 id 는 원본을 그대로 반환하여 비용을 회피한다.
     * 이 값은 DOM 출력 전용이며, slot 등록·DevTools 등 내부 식별에는 원본 id 를 계속 사용한다.
     *
     * 확장점 호스트 아래의 정적 id 는 `{id}__{호스트 DOM id}` 로 스코프한다 (engine-v1.99.0).
     * 같은 조각이 호스트 여러 곳에 주입돼도 DOM id 가 겹치지 않는다. 보간 id 와 명시 props.id 는 그대로다.
     */
    const resolvedComponentId = useMemo(() => {
      const rawId = effectiveComponentDef.id;
      if (typeof rawId !== 'string' || !rawId.includes('{{')) {
        return scopeExtensionNodeId(rawId, extensionIdScope) as typeof rawId;
      }
      const resolved = bindingEngine.resolveBindings(rawId, extendedDataContext, { skipCache: true });
      return typeof resolved === 'string' ? resolved : rawId;
    }, [effectiveComponentDef.id, extendedDataContext, bindingEngine, extensionIdScope]);

    /**
     * 자식에게 전달할 FormContext
     *
     * 현재 컴포넌트에 dataKey가 있으면 새 FormContext를 생성하여 자식에게 전달합니다.
     * 없으면 부모로부터 받은 FormContext를 그대로 전달합니다.
     * 이렇게 prop으로 전달해야 useMemo 타이밍 문제를 피할 수 있습니다.
     *
     * dataKey 형식:
     * - "formData" → _local.formData 사용
     * - "_global.formData" → _global.formData 사용
     */
    const formContextForChildren = useMemo<FormContextValue | undefined>(() => {
      // dataKey는 componentDef 레벨에 정의됨 (props가 아님)
      const dataKey = effectiveComponentDef.dataKey;
      const trackChanges = effectiveComponentDef.trackChanges;
      const debounce = effectiveComponentDef.debounce;

      // dataKey가 있으면 새 FormContext 생성
      if (dataKey) {
        // _global. 접두사 처리
        const isGlobal = dataKey.startsWith('_global.');
        const actualDataKey = isGlobal ? dataKey.slice(8) : dataKey; // "_global." 제거

        // _global 또는 _local 상태 선택
        const targetState = isGlobal
          ? (dataContext._global as Record<string, any> | undefined)
          : (extendedDataContext._local as Record<string, any> | undefined);

        // _global인 경우 globalSetState 사용, 아니면 localSetState 사용
        const targetSetState = isGlobal
          ? (updates: Record<string, any>) => {
              // _global 상태 업데이트는 actionDispatcher를 통해 수행
              // globalSetState 핸들러가 필요하므로 componentContext.setState와 다름
              // 여기서는 _global 객체를 직접 업데이트할 수 없으므로
              // dataContext를 통해 전달된 _global setState를 사용해야 함
              if (dataContext._globalSetState) {
                (dataContext._globalSetState as (updates: Record<string, any>) => void)(updates);
              } else {
                logger.warn('_global.formData 사용 시 _globalSetState가 필요합니다.');
              }
            }
          : handleSetState;

        return {
          dataKey: actualDataKey, // "_global." 접두사 제거된 실제 키
          trackChanges: trackChanges ?? false,
          debounce: debounce,
          setState: targetSetState,
          state: targetState ?? {},
          // _global 여부를 추가로 전달 (propsWithAutoBinding에서 사용)
          _isGlobal: isGlobal,
        } as FormContextValue & { _isGlobal?: boolean };
      }

      // dataKey가 없으면 부모의 FormContext를 그대로 전달 (trackChanges 포함)
      // parentFormContext가 유효하면 (dataKey가 있으면) 그대로 자식에게 전달
      if (parentFormContext.dataKey) {
        return parentFormContext;
      }

      return undefined;
    }, [effectiveComponentDef.dataKey, effectiveComponentDef.trackChanges, effectiveComponentDef.debounce, effectiveComponentDef.id, handleSetState, extendedDataContext._local, dataContext._global, dataContext._globalSetState, parentFormContext]);

    /**
     * 변경 추적 폼(컴포넌트 정의의 data-key) dataKey 등록 (@since engine-v1.77.2)
     *
     * `_localInit` 이 「변경 있음」을 초기화할지 판정하는 등록부(`shouldResetHasChanges`)에 올린다.
     * 데이터 적용 effect(useEffect)보다 먼저 돌도록 useLayoutEffect 로 등록한다.
     */
    useLayoutEffect(() => {
      if (!effectiveComponentDef.dataKey || !effectiveComponentDef.trackChanges) return undefined;

      return registerTrackChangesRoot(String(effectiveComponentDef.dataKey));
    }, [effectiveComponentDef.dataKey, effectiveComponentDef.trackChanges]);

    /**
     * 이미 remount 키가 적용된 컴포넌트 ID를 추적합니다.
     * 중복 ID가 있는 경우 첫 번째만 remount 처리하기 위함입니다.
     */
    const appliedRemountIds = useRef<Set<string>>(new Set());

    // _remountKeys가 변경될 때마다 추적 Set 초기화
    useEffect(() => {
      appliedRemountIds.current.clear();
    }, [dataContext._global?._remountKeys]);

    /**
     * 컴포넌트 ID 기반으로 React key를 생성합니다.
     *
     * _remountKeys에 해당 컴포넌트 ID의 값이 있으면 key에 포함시켜
     * remount 핸들러 호출 시 컴포넌트가 리마운트되도록 합니다.
     *
     * 중복 ID 처리:
     * - ID가 있고 처음 등장하는 경우: remount 키 적용
     * - ID가 없거나 중복되는 경우: 기존 fallback 키 사용
     *
     * @param componentId 컴포넌트 ID
     * @param fallbackKey ID가 없을 때 사용할 폴백 키
     * @returns React key 문자열
     */
    const getRemountKey = useCallback((componentId: string | undefined, fallbackKey: string): string => {
      const remountKeys = dataContext._global?._remountKeys;

      // ID가 있고, remount 키가 있고, 아직 적용되지 않은 경우에만 remount 처리
      if (componentId && remountKeys?.[componentId] && !appliedRemountIds.current.has(componentId)) {
        appliedRemountIds.current.add(componentId);
        return `${componentId}-remount-${remountKeys[componentId]}`;
      }

      // ID가 없거나 중복되는 경우 기존 방식
      return componentId || fallbackKey;
    }, [dataContext._global?._remountKeys]);

    /**
     * 자식 컴포넌트 렌더링
     */
    const renderChildren = useMemo(() => {
      // 1. text 속성이 있으면 최우선으로 사용
      if (effectiveComponentDef.text !== undefined) {
        if (typeof effectiveComponentDef.text === 'string') {
          const text = effectiveComponentDef.text;
          let resolvedText: any = text;

          // 1단계: 데이터 바인딩 처리 (props 처리와 동일한 로직)
          // skipCache: true - 반복 렌더링에서 같은 경로가 다른 값을 가져야 함
          // DevTools 추적을 위한 컴포넌트 컨텍스트 정보
          const textTrackingInfo = isDevToolsTracking() ? {
            componentId: effectiveComponentDef.id,
            componentName: effectiveComponentDef.name,
            propName: 'text',
            skipCache: true,
          } : undefined;
          const singleBindingPath = extractSingleBinding(text);

          if (singleBindingPath !== null) {
            // raw: 접두사 감지 — props 처리(위 renderProps)와 동일 규칙.
            // 접두사를 벗기지 않으면 `raw:` 의 콜론이 식의 일부로 파싱되어
            // evaluateExpression 이 `Unexpected token ':'` 로 던지고 텍스트가 통째로 사라진다.
            // @since engine-v1.54.4
            let isRawBinding = false;
            let effectivePath = singleBindingPath;
            if (singleBindingPath.startsWith(RAW_PREFIX)) {
              isRawBinding = true;
              effectivePath = singleBindingPath.slice(RAW_PREFIX.length);
            }

            // 파이프가 있는 경우 evaluatePipeExpression 사용 (파이프 체인 실행 포함).
            // 다른 두 분기(resolve/evaluateExpression)와 마찬가지로 원본 타입을 유지한다 —
            // 문자열 서식을 거치면 `first`/`filter` 같은 파이프의 결과 타입이 바뀐다.
            // @since engine-v1.54.9
            if (hasPipes(effectivePath)) {
              try {
                resolvedText = bindingEngine.evaluatePipeExpression(effectivePath, extendedDataContext, { skipCache: true }, textTrackingInfo);
              } catch (error) {
                logger.warn(
                  `text 파이프 표현식 평가 실패 (컴포넌트: ${effectiveComponentDef.id}):`,
                  error
                );
                resolvedText = '';
              }
            } else if (isComplexExpression(effectivePath)) {
              // 복잡한 표현식인 경우 evaluateExpression 사용
              try {
                resolvedText = bindingEngine.evaluateExpression(effectivePath, extendedDataContext, textTrackingInfo);
              } catch (error) {
                logger.warn(
                  `text 표현식 평가 실패 (컴포넌트: ${effectiveComponentDef.id}):`,
                  error
                );
                resolvedText = '';
              }
            } else {
              resolvedText = bindingEngine.resolve(effectivePath, extendedDataContext, { skipCache: true }, textTrackingInfo);
            }

            if (isRawBinding && resolvedText != null) {
              resolvedText = wrapRawDeep(resolvedText);
            }
          } else if (text.includes('{{')) {
            // 문자열 보간
            // 바로 아래 2단계가 번역하므로 `$t:` 인자 자리 값을 보호한다 (engine-v1.80.1)
            resolvedText = bindingEngine.resolveBindings(text, extendedDataContext, { skipCache: true, protectTranslationParams: true }, textTrackingInfo);
          }

          // 2단계: 다국어 번역 처리 (기존 헬퍼 재사용)
          resolvedText = resolveTranslationsDeep(resolvedText, text);

          return resolvedText ?? '';
        }
        return effectiveComponentDef.text;
      }

      // 2. children이 없으면 null
      if (!effectiveComponentDef.children || effectiveComponentDef.children.length === 0) {
        return null;
      }

      // 3. children 배열 렌더링
      return effectiveComponentDef.children.map((childDef, index) => {
        // 문자열인 경우 그대로 반환 (텍스트 노드)
        if (typeof childDef === 'string') {
          return childDef;
        }

        // 컴포넌트 정의인 경우 DynamicRenderer로 렌더링
        // 자식 컴포넌트에도 componentContext와 formContext를 전달하여 상태 공유
        // extendedDataContext를 전달하여 _local 상태를 자식에게도 공유
        // componentPath를 누적하여 자식에게 전달 (WYSIWYG 편집기용)
        // 자식이 responsive 분기 children 으로 교체된 경우, 편집 path 에 분기 출처를
        // 명시한다: `{부모}.responsive.{key}.children.{N}`. 그래야 편집기가 base children
        // 의 같은 인덱스 노드가 아니라 보이는 분기 노드를 정확히 선택·패치한다.
        // base children(분기 키 부재)은 종전 `.children.{N}` 형식 유지.
        const branchKey = (effectiveComponentDef as any).__responsiveChildrenKey as string | undefined;
        const childrenPathSeg = branchKey ? `responsive.${branchKey}.children` : 'children';
        const childPath = componentPath ? `${componentPath}.${childrenPathSeg}.${index}` : `${index}`;

        // @since engine-v1.24.8 _fromBase children은 stable key → 보존(update)
        // non-_fromBase children은 layoutKey suffix로 페이지 전환 시 remount 보장
        const baseChildKey = childDef._fromBase
          ? (childDef.id || `child-${index}`)
          : getRemountKey(childDef.id, `child-${index}`);
        const childKey = (!childDef._fromBase && layoutKey)
          ? `${baseChildKey}_${layoutKey}`
          : baseChildKey;

        return (
          <DynamicRenderer
            key={childKey}
            componentDef={childDef}
            dataContext={extendedDataContext}
            translationContext={translationContext}
            registry={registry}
            bindingEngine={bindingEngine}
            translationEngine={translationEngine}
            actionDispatcher={actionDispatcher}
            parentComponentContext={componentContext}
            parentFormContextProp={formContextForChildren}
            isInsideIteration={isInsideIteration}
            isEditMode={isEditMode}
            onComponentSelect={onComponentSelect}
            onComponentHover={onComponentHover}
            componentPath={childPath}
            onDragStart={onDragStart}
            onDragEnd={onDragEnd}
            layoutKey={layoutKey}
          />
        );
      });
    }, [
      effectiveComponentDef.text,
      effectiveComponentDef.children,
      effectiveComponentDef.id,
      dataContext,
      extendedDataContext,
      translationContext,
      registry,
      bindingEngine,
      translationEngine,
      actionDispatcher,
      componentContext,
      formContextForChildren,
      extractSingleBinding,
      isComplexExpression,
      resolveTranslationsDeep,
      getRemountKey,
      isInsideIteration,
      isEditMode,
      onComponentSelect,
      onComponentHover,
      componentPath,
      onDragStart,
      onDragEnd,
      layoutKey,
    ]);

    /**
     * 반복 렌더링 처리
     */
    const renderIteration = useMemo(() => {
      if (!effectiveComponentDef.iteration) {
        return null;
      }

      try {
        // 데이터 소스 가져오기 (표현식 지원)
        const dataArray = resolveIterationSource(
          effectiveComponentDef.iteration.source,
          extendedDataContext,
          bindingEngine
        );

        if (!Array.isArray(dataArray)) {
          logger.warn(
            `iteration source가 배열이 아닙니다 (컴포넌트: ${effectiveComponentDef.id}):`,
            dataArray
          );
          return null;
        }

        // DevTools에 iteration 추적
        const devTools = getDevTools();
        if (devTools?.isEnabled()) {
          devTools.trackIteration(
            effectiveComponentDef.id || `iteration-${Date.now()}`,
            effectiveComponentDef.iteration!.source,
            effectiveComponentDef.iteration!.item_var,
            effectiveComponentDef.iteration!.index_var,
            dataArray.length
          );
        }

        // 각 아이템에 대해 자식 컴포넌트 렌더링
        return dataArray.map((item, index) => {
          // 반복 컨텍스트 생성 (extendedDataContext 기반, _local 포함)
          //
          // `{item_var}_index` 자동 변수는 반복 렌더 경로(renderItemChildren)가 이미
          // 제공하던 것으로, 이 경로에만 없어서 같은 작성이 한쪽에서만 동작했다.
          // @since engine-v1.56.0
          const iterationContext: Record<string, any> = {
            ...extendedDataContext,
            [effectiveComponentDef.iteration!.item_var]: item,
            [`${effectiveComponentDef.iteration!.item_var}_index`]: index,
          };

          if (effectiveComponentDef.iteration!.index_var) {
            iterationContext[effectiveComponentDef.iteration!.index_var] = index;
          }
          // 행 변수만 더한 부모 문맥임을 표시한다 — computed 스코프 물려받기가 읽는다(engine-v1.99.3)
          markIterationContext(iterationContext, extendedDataContext, [
            effectiveComponentDef.iteration!.item_var,
            `${effectiveComponentDef.iteration!.item_var}_index`,
            ...(effectiveComponentDef.iteration!.index_var ? [effectiveComponentDef.iteration!.index_var] : []),
          ]);

          // DevTools: Nested Context 추적 (iteration) - 성능 최적화: 샘플링
          // 전체 컨텍스트 복사로 인한 성능 저하 방지를 위해 첫 번째/마지막 아이템만 추적
          const isFirstOrLast = index === 0 || index === dataArray.length - 1;
          if (devTools?.isEnabled() && isFirstOrLast) {
            devTools.trackNestedContext?.({
              componentId: `${effectiveComponentDef.id || 'unknown'}-iter-${index}`,
              componentType: 'iteration',
              parentContext: {
                available: Object.keys(extendedDataContext),
                // 성능 최적화: 전체 값 대신 키만 전달 (필요시 탭에서 조회)
                values: {},
              },
              ownContext: {
                added: [
                  effectiveComponentDef.iteration!.item_var,
                  ...(effectiveComponentDef.iteration!.index_var ? [effectiveComponentDef.iteration!.index_var] : []),
                ],
                values: {
                  [effectiveComponentDef.iteration!.item_var]: item,
                  ...(effectiveComponentDef.iteration!.index_var ? { [effectiveComponentDef.iteration!.index_var]: index } : {}),
                },
              },
              depth: 1,
            });
          }

          // iteration 없이 현재 컴포넌트를 렌더링하기 위해 iteration을 제거한 복사본 생성
          // children이 있든 없든 현재 컴포넌트(wrapper)로 감싸서 렌더링
          //
          // responsive 도 함께 제거: 부모에서 이미 해당 breakpoint 매칭으로 effectiveComponentDef
          // 가 머지된 상태이므로, 자식에서 다시 responsive 머지가 일어나면 iteration 이 부활하여
          // 무한 재귀가 발생함 (responsive.{breakpoint}.iteration 오버라이드 케이스).
          const componentDefWithoutIteration = {
            ...effectiveComponentDef,
            iteration: undefined,
            responsive: undefined,
          };

          // iteration 아이템의 경로: 부모경로.iteration.인덱스
          const iterationPath = componentPath
            ? `${componentPath}.iteration.${index}`
            : `iteration.${index}`;

          const iterKey = `${getRemountKey(effectiveComponentDef.id, 'item')}-${index}`;

          return (
            <DynamicRenderer
              key={iterKey}
              componentDef={componentDefWithoutIteration}
              dataContext={iterationContext}
              translationContext={translationContext}
              registry={registry}
              bindingEngine={bindingEngine}
              translationEngine={translationEngine}
              actionDispatcher={actionDispatcher}
              parentComponentContext={componentContext}
              parentFormContextProp={formContextForChildren}
              isInsideIteration={true}
              isEditMode={isEditMode}
              onComponentSelect={onComponentSelect}
              onComponentHover={onComponentHover}
              componentPath={iterationPath}
              onDragStart={onDragStart}
              onDragEnd={onDragEnd}
              layoutKey={layoutKey}
            />
          );
        });
      } catch (error) {
        logger.error(
          `iteration 렌더링 실패 (컴포넌트: ${effectiveComponentDef.id}):`,
          error
        );
        return null;
      }
    }, [
      // 항목 정의는 병합 정의 **전체**를 복사한다(위 componentDefWithoutIteration). 종전에는
      // iteration·children·id 만 지켜봐서, 폭이 바뀌어 반복 노드 자신의 responsive props·text·if 만
      // 달라지면 항목이 이전 구간 값을 그대로 썼다. 병합 정의는 분기 키가 바뀔 때만 새 객체가 된다.
      // @since engine-v1.95.0
      effectiveComponentDef,
      dataContext,
      extendedDataContext,
      translationContext,
      registry,
      bindingEngine,
      translationEngine,
      actionDispatcher,
      componentContext,
      formContextForChildren,
      getRemountKey,
      isEditMode,
      onComponentSelect,
      onComponentHover,
      componentPath,
      onDragStart,
      onDragEnd,
      layoutKey,
    ]);

    /**
     * 정렬 가능한 리스트 렌더링 처리 (@dnd-kit 기반)
     *
     * sortable 속성과 itemTemplate을 사용하여 드래그앤드롭으로
     * 순서를 변경할 수 있는 리스트를 렌더링합니다.
     *
     * @since engine-v1.14.0
     */
    // 정렬 버전 카운터 (useState): 정렬 완료 시 증가하여 컴포넌트 리렌더 + DndContext 리마운트 유도
    // useRef → useState 변경: ref 변경은 리렌더를 트리거하지 않아 깊은 memo 체인에서 renderSortable이 재계산되지 않는 문제 해결
    const [sortVersion, setSortVersion] = useState(0);

    const renderSortable = useMemo(() => {
      // sortable과 itemTemplate이 모두 있어야 처리
      if (!effectiveComponentDef.sortable || !effectiveComponentDef.itemTemplate) {
        return null;
      }

      const { sortable, itemTemplate } = effectiveComponentDef;

      try {
        // 데이터 소스 가져오기 (표현식 지원)
        const dataArray = resolveIterationSource(
          sortable.source,
          extendedDataContext,
          bindingEngine
        );

        if (!Array.isArray(dataArray)) {
          logger.warn(
            `sortable source가 배열이 아닙니다 (컴포넌트: ${effectiveComponentDef.id}):`,
            dataArray
          );
          return null;
        }

        // 빈 배열 처리
        if (dataArray.length === 0) {
          return null;
        }


        // 설정값 추출 (기본값 적용)
        const itemKey = sortable.itemKey || 'id';
        const strategy = (sortable.strategy || 'verticalList') as SortableStrategy;
        const itemVar = sortable.itemVar || '$item';
        const indexVar = sortable.indexVar || '$index';
        const handle = sortable.handle;
        const wrapperElement = sortable.wrapperElement;

        /**
         * 정렬 완료 핸들러
         *
         * actions에서 onSortEnd 이벤트를 찾아 실행합니다.
         * $sortedItems, $sortEvent 컨텍스트 변수를 주입합니다.
         */
        const handleSortEnd = (
          sortedItems: any[],
          event: { oldIndex: number; newIndex: number }
        ) => {

          // actions에서 onSortEnd 이벤트 찾기
          const sortEndActions = effectiveComponentDef.actions?.filter(
            (action: any) => action.event === 'onSortEnd' || action.type === 'onSortEnd'
          );

          // DndContext 리마운트를 위해 sortVersion 증가 (useState → 리렌더 트리거)
          setSortVersion(prev => prev + 1);

          if (sortEndActions && sortEndActions.length > 0 && actionDispatcher) {
            // $sortedItems, $sortEvent 컨텍스트 변수 주입
            const sortContext = {
              ...extendedDataContext,
              $sortedItems: sortedItems,
              $sortEvent: event,
            };

            // 모든 onSortEnd 액션 실행
            sortEndActions.forEach((action: any) => {
              try {
                const handler = actionDispatcher.createHandler(
                  action,
                  sortContext,
                  componentContext
                );
                // 더미 이벤트로 실행
                const sortEndEvent = new Event('sortend');
                handler(sortEndEvent);
              } catch (error) {
                logger.error(`onSortEnd action failed: ${action.handler}`, error);
              }
            });
          }
        };

        /**
         * 정렬 시작 핸들러
         */
        const handleSortStart = (event: { activeId: string | number }) => {
          const sortStartActions = effectiveComponentDef.actions?.filter(
            (action: any) => action.event === 'onSortStart' || action.type === 'onSortStart'
          );

          if (sortStartActions && sortStartActions.length > 0 && actionDispatcher) {
            const sortContext = {
              ...extendedDataContext,
              $activeId: event.activeId,
            };

            sortStartActions.forEach((action: any) => {
              try {
                const handler = actionDispatcher.createHandler(
                  action,
                  sortContext,
                  componentContext
                );
                // 더미 이벤트로 실행
                const sortStartEvent = new Event('sortstart');
                handler(sortStartEvent);
              } catch (error) {
                logger.error(`onSortStart action failed: ${action.handler}`, error);
              }
            });
          }
        };

        // 각 아이템 렌더링
        const renderItems = dataArray.map((item, index) => {
          const itemId = String(item[itemKey]);


          // 아이템 컨텍스트 생성
          const itemContext = {
            ...extendedDataContext,
            [itemVar]: item,
            [indexVar]: index,
          };
          // 행 변수만 더한 부모 문맥임을 표시한다 — computed 스코프 물려받기가 읽는다(engine-v1.99.3).
          // wrapperElement 면 itemTemplate 의 자식들(Td 등)이 각각 이 문맥의 첫 렌더러라, 표시가 없으면 칸마다 계산했다.
          markIterationContext(itemContext, extendedDataContext, [itemVar, indexVar]);

          // sortable 아이템 경로
          const sortablePath = componentPath
            ? `${componentPath}.sortable.${index}`
            : `sortable.${index}`;

          // sortVersion 포함 키: 정렬 시 sortVersionRef 변경으로 모든 아이템 강제 리마운트
          // 이를 통해 MultilingualInput 등 내부 상태를 가진 컴포넌트도 정렬된 값으로 초기화됩니다.
          const itemTemplateKey = `${getRemountKey(effectiveComponentDef.id, 'sortable-item')}-v${sortVersion}-${itemId}`;

          return (
            <SortableItemWrapper
              key={itemTemplateKey}
              id={itemId}
              handle={handle}
              {...(wrapperElement ? { as: wrapperElement } : {})}
            >
              {/* wrapperElement 지정 시 itemTemplate의 children을 직접 렌더링 (루트 요소 중복 방지) */}
              {(wrapperElement && itemTemplate.children ? itemTemplate.children : [itemTemplate]).map(
                (childDef: any, childIdx: number) => (
                  <DynamicRenderer
                    key={`${itemTemplateKey}-child-${childIdx}`}
                    componentDef={childDef}
                    dataContext={itemContext}
                    translationContext={translationContext}
                    registry={registry}
                    bindingEngine={bindingEngine}
                    translationEngine={translationEngine}
                    actionDispatcher={actionDispatcher}
                    parentComponentContext={componentContext}
                    parentFormContextProp={undefined}
                    isInsideIteration={true}
                    isEditMode={isEditMode}
                    onComponentSelect={onComponentSelect}
                    onComponentHover={onComponentHover}
                    componentPath={sortablePath}
                    onDragStart={onDragStart}
                    onDragEnd={onDragEnd}
                    layoutKey={layoutKey}
                  />
                )
              )}
            </SortableItemWrapper>
          );
        });

        // SortableContainer로 감싸서 반환
        return (
          <SortableContainer
            items={dataArray}
            itemKey={itemKey}
            strategy={strategy}
            onSortEnd={handleSortEnd}
            onSortStart={handleSortStart}
            sortVersion={sortVersion}
          >
            {renderItems}
          </SortableContainer>
        );
      } catch (error) {
        logger.error(
          `sortable 렌더링 실패 (컴포넌트: ${effectiveComponentDef.id}):`,
          error
        );
        return null;
      }
    }, [
      effectiveComponentDef.sortable,
      effectiveComponentDef.itemTemplate,
      effectiveComponentDef.actions,
      effectiveComponentDef.id,
      dataContext,
      extendedDataContext,
      translationContext,
      registry,
      bindingEngine,
      translationEngine,
      actionDispatcher,
      componentContext,
      getRemountKey,
      isEditMode,
      onComponentSelect,
      onComponentHover,
      componentPath,
      onDragStart,
      onDragEnd,
      sortVersion,
      layoutKey,
    ]);

    /**
     * Lifecycle 액션 실행을 위한 ref (중복 실행 방지)
     */
    const mountedRef = useRef(false);

    /**
     * Lifecycle onMount/onUnmount 및 onComponentEvent 처리
     *
     * 컴포넌트 마운트 시:
     * - lifecycle.onMount 액션들을 실행
     * - onComponentEvent 이벤트 구독 설정
     *
     * 컴포넌트 언마운트 시:
     * - onComponentEvent 이벤트 구독 해제
     * - lifecycle.onUnmount 액션들을 실행
     */
    useEffect(() => {
      // 이미 마운트된 경우 중복 실행 방지 (React Strict Mode 대응)
      if (mountedRef.current) {
        return;
      }
      mountedRef.current = true;

      // DevTools 마운트 추적 — id 가 있는 컴포넌트만 알린다. id 는 선택이라 없는 컴포넌트를 알리면
      // `undefined` 한 칸에 서로 덮어쓴다
      const devTools = getDevTools();
      if (componentDef.id && devTools?.isEnabled()) {
        devTools.trackMount(componentDef.id, {
          name: componentDef.name,
          type: componentDef.type || 'component',
          props: stableResolvedProps,
        });
      }

      // onMount 액션 실행
      if (componentDef.lifecycle?.onMount && componentDef.lifecycle.onMount.length > 0) {
        for (const action of componentDef.lifecycle.onMount) {
          try {
            // 핸들러 생성 및 실행
            const handler = actionDispatcher.createHandler(
              action,
              extendedDataContext,
              componentContext
            );
            // 더미 이벤트로 실행
            const mountEvent = new Event('mount');
            handler(mountEvent);
            logger.log(`Lifecycle onMount executed: ${action.handler} (Component: ${componentDef.id})`);
          } catch (error) {
            logger.error(
              `Lifecycle onMount failed: ${action.handler} (Component: ${componentDef.id})`,
              error
            );
          }
        }
      }

      // onComponentEvent 구독 설정
      const eventUnsubscribers: Array<() => void> = [];
      if (componentDef.onComponentEvent && componentDef.onComponentEvent.length > 0) {
        const G7Core = (window as any).G7Core;
        if (G7Core?.componentEvent?.on) {
          for (const eventDef of componentDef.onComponentEvent) {
            if (!eventDef.event) {
              logger.warn(`onComponentEvent: event name is required (Component: ${componentDef.id})`);
              continue;
            }

            // 로그에 쓸 리스너 이름 — handler 가 없는 모양(actionRef 만)도 있다
            const listenerLabel = eventDef.handler ?? eventDef.actionRef ?? '(sequence)';

            // 이벤트 콜백 함수 생성
            const eventCallback = async (eventData?: any) => {
              try {
                // 실행 시점의 최신 문맥 — 마운트 시점 문맥(클로저)은 그 뒤의 상태 변경을 모른다
                const latest = listenerContextRef.current;
                const listenerDataContext = latest?.dataContext ?? extendedDataContext;
                const listenerComponentContext = latest?.componentContext ?? componentContext;

                // 이벤트 데이터를 포함한 확장 컨텍스트 생성
                const eventContext = {
                  ...listenerDataContext,
                  _eventData: eventData,
                };

                // 액션 정의를 통째로 넘긴다(event 키만 뺀다) — 키를 골라 담으면 암묵 sequence·conditions·
                // switch·if·actionRef·target·resultTo 가 경고 없이 버려졌다(engine-v1.80.0).
                const { event: _eventName, ...actionDef } = eventDef;
                const handler = actionDispatcher.createHandler(
                  { ...actionDef, type: 'click' } as ActionDefinition,
                  eventContext,
                  listenerComponentContext
                );

                const result = await handler(new CustomEvent(eventDef.event, { detail: eventData }));
                logger.log(
                  `onComponentEvent "${eventDef.event}" handled: ${listenerLabel} (Component: ${componentDef.id})`,
                  { eventData, result }
                );
                // 보낸 쪽 `_local._eventResult` 가 받는 쪽의 성공·실패·결과를 알 수 있게 표식 결과로 돌려준다
                return makeLayoutListenerResult(result, { sequence: actionDef.handler === 'sequence' });
              } catch (error) {
                logger.error(
                  `onComponentEvent "${eventDef.event}" failed: ${listenerLabel} (Component: ${componentDef.id})`,
                  error
                );
                throw error;
              }
            };

            // 이벤트 구독
            const unsubscribe = G7Core.componentEvent.on(eventDef.event, eventCallback);
            eventUnsubscribers.push(unsubscribe);
            logger.log(`onComponentEvent: Subscribed to "${eventDef.event}" (Component: ${componentDef.id})`);
          }
        } else {
          logger.warn(`onComponentEvent: G7Core.componentEvent is not available (Component: ${componentDef.id})`);
        }
      }

      // cleanup 함수 (이벤트 구독 해제 + onUnmount 실행)
      return () => {
        // DevTools 언마운트 추적 — 마운트와 같이 id 가 있는 컴포넌트만
        const devToolsCleanup = getDevTools();
        if (componentDef.id && devToolsCleanup?.isEnabled()) {
          devToolsCleanup.trackUnmount(componentDef.id);
        }

        // onComponentEvent 구독 해제 (onUnmount보다 먼저 실행)
        for (const unsubscribe of eventUnsubscribers) {
          try {
            unsubscribe();
          } catch (error) {
            logger.error(`onComponentEvent: Failed to unsubscribe (Component: ${componentDef.id})`, error);
          }
        }
        if (eventUnsubscribers.length > 0) {
          logger.log(`onComponentEvent: Unsubscribed ${eventUnsubscribers.length} event(s) (Component: ${componentDef.id})`);
        }

        if (componentDef.lifecycle?.onUnmount && componentDef.lifecycle.onUnmount.length > 0) {
          for (const action of componentDef.lifecycle.onUnmount) {
            try {
              const handler = actionDispatcher.createHandler(
                action,
                extendedDataContext,
                componentContext
              );
              const unmountEvent = new Event('unmount');
              handler(unmountEvent);
              logger.log(`Lifecycle onUnmount executed: ${action.handler} (Component: ${componentDef.id})`);
            } catch (error) {
              logger.error(
                `Lifecycle onUnmount failed: ${action.handler} (Component: ${componentDef.id})`,
                error
              );
            }
          }
        }
      };
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []); // 마운트 시 한 번만 실행

    /**
     * 현재 컴포넌트의 Form 컨텍스트 값
     *
     * dataKey prop이 있으면 새로운 FormContext를 생성하고,
     * 없으면 부모의 FormContext를 그대로 사용합니다.
     */
    const currentFormContext = useMemo<FormContextValue | null>(() => {
      const dataKey = stableResolvedProps.dataKey;
      const trackChanges = stableResolvedProps.trackChanges;
      const debounce = stableResolvedProps.debounce;

      // dataKey가 없으면 null 반환 (FormProvider를 사용하지 않음)
      if (!dataKey) {
        return null;
      }

      return {
        dataKey,
        trackChanges: trackChanges ?? false,
        debounce: debounce,
        setState: handleSetState,
        state: dynamicState,
      };
    }, [stableResolvedProps.dataKey, stableResolvedProps.trackChanges, stableResolvedProps.debounce, handleSetState, dynamicState]);

    /**
     * 변경 추적 폼(props 의 dataKey) dataKey 등록 (@since engine-v1.77.2)
     *
     * `_localInit` 이 「변경 있음」을 초기화할지 판정하는 등록부(`shouldResetHasChanges`)에 올린다.
     * 데이터 적용 effect(useEffect)보다 먼저 돌도록 useLayoutEffect 로 등록한다.
     */
    useLayoutEffect(() => {
      if (!stableResolvedProps.dataKey || !stableResolvedProps.trackChanges) return undefined;

      return registerTrackChangesRoot(String(stableResolvedProps.dataKey));
    }, [stableResolvedProps.dataKey, stableResolvedProps.trackChanges]);

    /**
     * DevTools Form 추적
     *
     * dataKey가 있는 컴포넌트를 Form으로 추적합니다.
     * 마운트 시 등록하고 언마운트 시 해제합니다.
     *
     * 참고: dataKey는 레이아웃 JSON에서 컴포넌트 최상위 속성으로 정의됨
     * (props 내부가 아님)
     */
    useEffect(() => {
      // dataKey는 effectiveComponentDef 또는 stableResolvedProps에서 가져옴
      const dataKey = (effectiveComponentDef as any).dataKey || stableResolvedProps.dataKey;
      if (!dataKey) return;

      const devToolsForm = getDevTools();
      if (!devToolsForm?.isEnabled()) return;

      // Form 내부 Input들의 이름을 수집하기 위해 children을 순회
      const inputNames: { name: string; type: string }[] = [];
      const collectInputs = (children: any[]) => {
        if (!children) return;
        for (const child of children) {
          // JSON 레이아웃 구조: child.props?.name 또는 child.name (컴포넌트 타입)
          // props 안에 name이 있거나, 직접 name 속성이 있는 경우
          const inputName = child?.props?.name;
          if (inputName) {
            inputNames.push({
              name: inputName,
              type: child.name || child.type || 'unknown',
            });
          }
          // 중첩된 children도 재귀적으로 탐색
          if (child?.children) {
            collectInputs(child.children);
          }
          // slots 내부의 컴포넌트도 탐색
          if (child?.slots) {
            for (const slotChildren of Object.values(child.slots)) {
              if (Array.isArray(slotChildren)) {
                collectInputs(slotChildren);
              }
            }
          }
        }
      };
      if (componentDef.children) {
        collectInputs(componentDef.children);
      }
      // slots 내부도 탐색
      if ((componentDef as any).slots) {
        for (const slotChildren of Object.values((componentDef as any).slots)) {
          if (Array.isArray(slotChildren)) {
            collectInputs(slotChildren);
          }
        }
      }

      const formId = componentDef.id || `form-${dataKey}`;
      devToolsForm.trackForm(formId, dataKey, inputNames);

      // 클린업: 언마운트 시 Form 추적 해제
      return () => {
        devToolsForm.untrackForm(formId);
      };
    }, [effectiveComponentDef, stableResolvedProps.dataKey, componentDef.id, componentDef.children]);

    /**
     * 자동 바인딩 debounce 타이머 관리
     *
     * 컴포넌트별로 debounce 타이머를 관리하여 빈번한 상태 업데이트를 최적화합니다.
     */
    // 디스패처 예약(engine-v1.81.2)이면 표식 AUTOBINDING_DEBOUNCE_VIA_DISPATCHER — 「대기 중」 판정(!== null)은 종전과 같다
    const autoBindingDebounceTimerRef = useRef<ReturnType<typeof setTimeout> | typeof AUTOBINDING_DEBOUNCE_VIA_DISPATCHER | null>(null);
    // 디스패처 flush 레지스트리 키 — 인스턴스 고유, 첫 예약 때 정한다 (engine-v1.81.2)
    const autoBindingDebounceKeyRef = useRef<string>('');
    // debounce 대기 중 사용자 입력값 추적 (플리커 방지)
    // debounce 중 부모 리렌더링 시 stale state value 대신 pending value를 사용
    const autoBindingPendingValueRef = useRef<any>(undefined);
    /**
     * `_global` 자동바인딩 칸의 표시용 대기 값 (engine-v1.80.1, 7.1.1 — 7.1.0 부터의 결함)
     *
     * `_global.*` dataKey 칸은 입력을 `_globalSetState`(TemplateApp.setGlobalState)로 쓰는데, 이 함수는 상태만 바로 바꾸고 다시
     * 그리기는 동적 import 뒤 `startTransition` 으로 미룬다. 이벤트 안에 바로 반영되는 React 갱신이 없으니 React 가 제어 입력을
     * 직전 렌더 값으로 되돌리고, 다음 키가 미뤄진 렌더보다 먼저 오면 직전 글자가 빠졌다(12ms 입력에서 약 12%).
     * 그 칸만 이 대기 값으로 바로 다시 그린다 — 상태 쓰기는 그대로다. `baseline` 은 대기를 시작할 때 화면이 보던 상태 값(미뤄진
     * 렌더가 아직 오지 않음), `written` 은 이 칸이 대기 중에 쓴 값들(미뤄진 렌더가 중간 값을 가져와도 자기 값으로 알아본다).
     * 상태가 대기 값이 되면 확정, 둘 중 어느 것도 아닌 값으로 바뀌면(단추 초기화 등) 대기 값을 버린다.
     * 디바운스 대기 값(autoBindingPendingValueRef)과 섞지 않는다.
     */
    const globalAutoBindingPendingRef = useRef<{ value: any; baseline: string; written: Set<string> } | null>(null);
    const [globalAutoBindingRenderTick, setGlobalAutoBindingRenderTick] = useState(0);
    // 대기 값을 만든 화면 경로 (@since engine-v1.79.0) — 같은 레이아웃의 다른 경로로 옮겨도 입력칸 인스턴스는 남으므로,
    // 경로가 바뀌었으면 이전 화면의 대기 값을 새 화면에 보이지 않게 버린다
    const autoBindingPendingPathRef = useRef<string>('');
    /**
     * 경로 이동으로 버린 디바운스 대기 값과 칸 다시 마운트 차례 (engine-v1.81.2, 7.1.1 — 디바운스 자동바인딩 `8951f1faf1` 부터·7.1.0 포함)
     *
     * 디바운스 대기 중에는 렌더러가 칸을 다시 그리지 않아 칸이 받은 `value` 는 치기 전 값에 멈춰 있고, 화면 글자는 칸 컴포넌트의
     * 지역 표시값(Input·Textarea 의 localValue)이 들고 있다. 위에서 다른 경로의 대기 값을 버려도 그 지역 표시값은 남는다 — 새 화면
     * 값이 치기 전 값과 같으면 `value` 가 안 바뀌어 컴포넌트가 따라오지 않고, 다르면 포커스 중 「내가 보낸 값의 메아리」 판정에
     * 걸린다(관리자 상품 수정 → 등록 이동 뒤 정가 칸에 앞 입력이 남음). 버린 값이 새 화면 표시 값과 다를 때만 차례를 올려
     * `<Component>` 를 다시 마운트한다. 차례가 0 이면 key 를 붙이지 않는다(종전과 같은 요소).
     */
    const autoBindingDroppedPendingRef = useRef<{ value: any } | null>(null);
    /**
     * 이 칸의 대기 쓰기가 「다른 화면으로 가는 navigate」 의 반영(`ActionDispatcher.isFlushingForNavigation`)으로 실행됐는지 (engine-v1.83.0).
     *
     * 7.1.2(engine-v1.82.1) 부터 navigate 가 이동 전에 대기 디바운스를 반영해, 버릴 대기 값이 「이미 쓴 값」 으로 바뀌었다 — 그 값은
     * 아래 버림 기록 조건(타이머 대기 중)에 걸리지 않아 칸이 다시 마운트되지 않고 새 화면 칸에 이전 화면 입력이 남았다.
     * 이 표식이 서 있는 대기 값은 타이머 대기 중과 똑같이 버림 기록을 남긴다. 새 예약·기록 때 내린다.
     */
    const autoBindingFlushedForNavRef = useRef(false);
    /**
     * 이 칸의 마지막 대기 쓰기에 change 동작(onChange)이 붙어 있었는지 (engine-v1.95.0).
     *
     * 동작이 없는 칸의 쓰기는 경로를 바꿀 수 없다 — 그 칸의 「이미 쓴」 대기 값을 다른 경로의 렌더가 만났다면 그 쓰기를 확정하는 렌더가
     * 커밋되기 전에 다른 곳에서 경로가 바뀐 것이다. 입력 중 렌더러는 칸을 다시 그리지 않아(칸 지역 표시값만 친 값) 칸이 받은 value 는
     * 입력 전 값 그대로인데, 새 화면 value 가 그 값과 같으면(빈 칸 → 빈 칸) 칸이 따라오지 않아 앞 화면 입력이 남았다. 이런 대기 값은
     * 타이머 대기 중과 똑같이 버림 기록을 남겨 칸을 다시 마운트한다. 동작이 붙은 칸은 그 동작이 경로를 바꿨을 수 있어(입력 중인 칸의
     * 포커스·조합을 지킨다) 종전대로 버리기만 한다.
     */
    const autoBindingWriteHadChangeActionRef = useRef(false);
    /**
     * 칸이 마지막으로 커밋된 렌더에서 받은 value 의 표시 글자 (engine-v1.95.0).
     *
     * 입력 중에는 렌더러가 칸을 다시 그리지 않아 칸은 친 값을 지역 표시값으로만 든다. 대기 값을 「다른 값으로 다시 쓰였다」고 보고 버릴 때
     * 새 값이 이 글자와 같으면 React 가 바꿀 것이 없어 칸이 따라오지 않는다(화면 ≠ 상태) — 그때만 버림 기록을 남겨 다시 마운트한다.
     */
    const autoBindingCommittedValueRef = useRef<{ text: string } | null>(null);
    const autoBindingRemountSeqRef = useRef(0);
    // 커밋 효과가 이미 반영한 다시 마운트 판정의 기록 (engine-v1.81.2) — 같은 판정을 두 번 세지 않는다(autoBindingRemountDecisions 참조)
    const autoBindingAppliedRemountRecordRef = useRef<{ value: any } | null>(null);
    /**
     * 대기 값이 생긴 뒤 이 칸이 본 「쓰기 전 상태 값」과 쓴 값 (engine-v1.81.2, 7.1.1 — 디바운스 자동바인딩 `8951f1faf1` 부터·7.1.0 포함)
     *
     * 타이머가 쓴 뒤에도 상태가 대기 값과 같아질 때까지는 대기 값을 보인다(쓰기 ~ 반영 사이 렌더의 옛 값 깜빡임 방지). 그런데 그 칸의
     * change 동작이 같은 칸을 **다른 값으로 다시 쓰면**(대문자·숫자만·되돌리기) 상태가 대기 값이 되는 일이 없어, 칸은 친 글자를 계속
     * 보이고 상태·저장 본문은 다시 쓴 값이었다(화면 ≠ 상태). 반영 전 렌더의 상태 값은 이 묶음 안의 값이고, 그 밖의 값이거나 정본 B 의
     * 그 경로가 대기 값이 아니게 됐으면 「다시 쓰였다」 로 보고 대기 값을 버린다.
     */
    const autoBindingPendingSeenRef = useRef<Set<string> | null>(null);

    /**
     * 자동바인딩 경로 레지스트리 등록/해제 (engine-v1.43.0+)
     *
     * 이 Input/Textarea 등이 마운트되는 동안 fullPath(=`${dataKey}.${name}`)를
     * `window.__g7AutoBindingPaths` Map에 reference count로 기록한다.
     *
     * 용도: G7CoreGlobals.setLocal이 `render:false` 호출 시 업데이트 경로가
     * 레지스트리와 겹치면 render:true로 자동 승격하여 저장소 A(localDynamicState)
     * 동기화를 구조적으로 보장한다 (`options.selfManaged === true`만 예외).
     *
     * Reference count가 필요한 이유:
     * - iteration 내 동일 fullPath 중복 마운트 (여러 Input이 같은 name)
     * - React Strict Mode의 이중 마운트 (mount→cleanup→mount)
     * Set만 쓰면 첫 cleanup이 경로 제거 → 두 번째 마운트 후 stale 위험.
     *
     * 조건: 실제 자동바인딩이 활성화된 경로만 등록 (propsWithAutoBinding의 조건과 동일).
     * - name prop 존재
     * - 부모 FormContext의 dataKey/setState 존재
     * - props.autoBinding !== false
     * - 매니페스트 metadata.autoBinding !== false (engine-v1.68.1+)
     */
    useEffect(() => {
      const name = stableResolvedProps?.name;
      if (!name || !parentFormContext.dataKey || !parentFormContext.setState) return;
      if (stableResolvedProps?.autoBinding === false) return;
      if (registry.getMetadata(componentDef.name)?.autoBinding === false) return;

      const fullPath = `${parentFormContext.dataKey}.${name}`;
      // 지역명은 `pathRegistry` — 컴포넌트 레지스트리 prop(`registry`)과 이름이 겹치면
      // 같은 블록에서 prop 을 읽는 순간 TDZ 로 죽는다(engine-v1.68.1 에서 실제로 밟은 자리).
      const pathRegistry: Map<string, number> =
        ((window as any).__g7AutoBindingPaths as Map<string, number> | undefined)
        ?? new Map<string, number>();
      (window as any).__g7AutoBindingPaths = pathRegistry;
      pathRegistry.set(fullPath, (pathRegistry.get(fullPath) ?? 0) + 1);

      return () => {
        const count = pathRegistry.get(fullPath) ?? 0;
        if (count <= 1) pathRegistry.delete(fullPath);
        else pathRegistry.set(fullPath, count - 1);
      };
    }, [stableResolvedProps?.name, stableResolvedProps?.autoBinding, parentFormContext.dataKey, parentFormContext.setState, registry, componentDef.name]);

    /**
     * 폼 자동 바인딩이 적용된 props
     *
     * 부모 FormContext가 있고 name prop이 있으면:
     * 1. value/checked: dataKey 경로에서 해당 필드 값 자동 바인딩
     *    - 값이 boolean이면 checked로 바인딩 (Toggle, Checkbox 등)
     *    - 그 외는 value로 바인딩 (Input, Textarea, Select 등)
     * 2. onChange: 값 변경 시 자동으로 상태 업데이트
     * 3. trackChanges가 true이면 hasChanges도 자동 설정
     * 4. debounce가 설정되면 상태 업데이트를 지연
     *
     * props.value는 기본값으로 사용되며, 바인딩된 값이 있으면 바인딩 값이 우선합니다.
     */
    const propsWithAutoBinding = useMemo(() => {
      // dataKey, trackChanges, debounce는 컴포넌트에 전달하지 않음 (내부 처리용)
      // eslint-disable-next-line @typescript-eslint/no-unused-vars
      const { dataKey, trackChanges, debounce, ...propsWithoutFormConfig } = stableResolvedProps;

      // 자동 바인딩 조건 체크
      const name = propsWithoutFormConfig.name;
      if (!name || !parentFormContext.dataKey || !parentFormContext.setState) {
        return propsWithoutFormConfig;
      }

      // --- 자동 바인딩 대상 제한 (engine-v1.68.1) ---
      // `name` 이 폼 필드명이 아닌 컴포넌트(Icon 의 글리프 이름, Avatar/UserInfo 의 표시 이름 등)는
      // 매니페스트가 `autoBinding: false` 로 선언한다. 이 선언이 없으면 종전대로 자동 바인딩 대상이다.
      // 선언 없이 이름이 겹치면 폼 필드 값이 `value` 로 주입돼 배열/객체 필드가 DOM 에
      // `[object Object]` 로 새거나 표시가 깨진다.
      if (registry.getMetadata(componentDef.name)?.autoBinding === false) {
        return propsWithoutFormConfig;
      }

      // --- 자동 바인딩 스킵 조건 (engine-v1.17.6) ---
      // autoBinding: false 명시 시 자동 바인딩 비활성화
      // (라디오 등 auto-binding의 value 오버라이드가 유해한 컴포넌트에서 사용)
      if (propsWithoutFormConfig.autoBinding === false) {
        // eslint-disable-next-line @typescript-eslint/no-unused-vars
        const { autoBinding: _ab, ...cleanProps } = propsWithoutFormConfig;
        return cleanProps;
      }

      // 자동 바인딩 적용
      const fullPath = `${parentFormContext.dataKey}.${name}`;
      const boundValue = getNestedValue(parentFormContext.state, fullPath);

      // 바인딩된 값이 있으면 사용, 없으면 props.value를 기본값으로 사용
      const currentValue = boundValue !== undefined ? boundValue : propsWithoutFormConfig.value;

      // 컴포넌트 메타데이터 기반 바인딩 타입 결정
      // - 'checked': 항상 checked 바인딩 (Toggle, Checkbox, ChipCheckbox)
      // - 'checkable': type이 checkbox/radio일 때만 checked (Input)
      // - 미지정: 항상 value 바인딩 (RadioGroup, Select 등)
      const componentMeta = registry.getMetadata(componentDef.name);
      const metadataBindingType = componentMeta?.bindingType;
      const isCheckedBinding = typeof currentValue === 'boolean' && (
        metadataBindingType === 'checked'
        || (metadataBindingType === 'checkable'
          && ['checkbox', 'radio'].includes(propsWithoutFormConfig?.type))
      );

      // debounce 설정 가져오기
      const debounceMs = parentFormContext.debounce;

      /**
       * Form 자동바인딩 상태 업데이트 — "이중 저장소 동기화" 구조 (engine-v1.43.0+)
       *
       * ⚠️ 엔진 유지보수자 필독: 아래 구조는 단순 구현이 아니라 "단일화 시도 실패" 이력의 결과다.
       *
       * [배경]
       * 엔진은 폼 데이터를 두 저장소에 나눠 관리한다:
       *   - 저장소 A: React localDynamicState (useState)
       *              — Form 자동바인딩 쓰기, Input 컴포넌트 부분 리렌더로 빠른 반영
       *   - 저장소 B: globalState._local (TemplateApp)
       *              — G7Core.state.setLocal/getLocal, apiCall body 바인딩, 플러그인 동기화
       *
       * engine-v1.43.0 이전에는 자동바인딩이 A에만 썼다. CKEditor5 같은 플러그인이
       * setLocal({render:false})로 B에 쓸 때 mergedPending = deepMerge(globalLocal, ...)의
       * globalLocal base에 자동바인딩 값이 없어, 자동바인딩 값이 빈 초기값으로 덮이는
       * 구조적 결함이 있었다.
       *
       * [왜 저장소 A를 없애고 B로 단일화하지 않는가]
       * 1) B 단일화 = 매 키입력마다 TemplateApp.setGlobalState → root.render() 전체 리렌더.
       *    대형 폼(필드 수십 개 + 바인딩 수천 개)에서 타이핑 지연 발생 위험.
       * 2) "필요한 부분만 리렌더" 최적화 경로(경로 기반 구독 시스템)는 과거에 도입 후
       *    필터 체크박스 클릭 수백 ms 지연 이슈로 전체 롤백된 실패 경로.
       * 3) 즉 "구조 단일화 + 부분 리렌더"는 복구 경로 없는 설계. 이중 저장소를 전제로 운영한다.
       *
       * [동기화 규칙]
       * - 자동바인딩 쓰기는 A + B 양쪽에 동시에 쓴다. B 쓰기는 render:false로 리렌더 억제.
       * - A의 React useState가 해당 Input 자식 트리 리렌더를 담당 (성능 보존).
       * - B는 플러그인/핸들러가 읽는 정본(source of truth). A는 B의 캐시가 아니라 "쓰는 시점에 강제로 일치시키는" 미러.
       * - G7Core.state.setLocal({...}, {render:false}) 호출로 __g7PendingLocalState,
       *   __g7ForcedLocalFields, __g7SetLocalOverrideKeys, __g7LastSetLocalSnapshot,
       *   __g7SequenceLocalSync 보조 캐시도 모두 B와 함께 자동 갱신된다.
       *
       * [엔진 수정 시 주의]
       * - 이 동기화 규칙을 지키지 않는 새 쓰기 경로를 추가하면 자동바인딩 정합성이 깨진다.
       * - 엔진 레벨 재발 방지 장치 (같은 engine-v1.43.0 도입):
       *   · __g7AutoBindingPaths 레지스트리: 자동바인딩 마운트 중인 fullPath 추적 (아래 useEffect)
       *   · G7CoreGlobals.setLocal: render:false 호출이 레지스트리와 겹치면 render:true 자동 승격
       *   · 예외: options.selfManaged === true 인 경우 승격 제외. CKEditor5 등 자체 DOM 관리
       *     플러그인이 의도적으로 render:false를 유지하려 할 때 명시. 누락 시 엔진이 자동 승격하여
       *     정합성 보장 (safe-by-default).
       *   · 즉 플러그인이 render:false setLocal을 쓰든 자동바인딩과 충돌 시 엔진이 구조적으로 차단,
       *     selfManaged 명시한 플러그인만 예외적으로 render:false 유지.
       * - 구독 기반 선택적 리렌더는 과거에 도입 후 롤백된 경로이므로 재시도 전에
       *   반드시 관련 설계 검토 후 논의할 것.
       */
      const performStateUpdate = (newValue: any) => {
        // `_global.xxx` dataKey 칸 (engine-v1.81.1, 7.1.1 — `_global.` 접두사 지원(d392dd42cd) 부터의 결함)
        //
        // 전역 폼의 parentFormContext.state 는 「마지막 렌더 때의 dataContext._global 스냅샷」이다. 종전에는 그 위에 이번 칸만
        // 얹은 전역 전체 사본을 _globalSetState(TemplateApp.setGlobalState 의 `{...globalState, ...updates}`)로 넘겼다. 전역
        // 다시 그리기는 동적 import 뒤 startTransition 으로 미뤄지므로, 다음 칸의 첫 글자가 그 렌더보다 먼저 오면 앞 칸 값이 없는
        // 사본이 앞 칸을 지웠고(주문서 배송지 창 4칸 중 1칸만 남음), 사본에 든 `_local` 이 그사이 setLocal 로 쓴 저장소 B 도
        // 되돌렸다. 또 그 전역 사본을 지역 상태 캐시(__g7PendingLocalState)에 실어, 그 칸의 지역 setState 가 전역 키 전부를
        // `_local` 에 보충했다.
        // → 쓰기 시점 전역(prev)을 받는 함수형 갱신으로 이 칸 경로만 쓰고, 지역 상태 캐시는 건드리지 않는다. 같은 파일
        //   `_localInit` 동기화(engine-v1.54.5)와 같은 원칙이다. 전역 폼은 저장소 A/B 에 쓰지 않는다(종전과 같음).
        if ((parentFormContext as any)._isGlobal) {
          const trackGlobalChanges = parentFormContext.trackChanges;
          // audit:allow local-store-write-must-mirror 전역 폼의 setState 는 _globalSetState(TemplateApp.setGlobalState)다 — `_local` 쓰기가 아니라 저장소 A/B 미러 대상이 아니다
          parentFormContext.setState!((prev: Record<string, any>) => {
            const next = setNestedValue(prev || {}, fullPath, newValue);
            if (trackGlobalChanges) {
              next.hasChanges = true;
            }

            return next;
          });

          return;
        }

        // 중요: prev (localDynamicState) 대신 parentFormContext.state (extendedDataContext._local)를 기반으로 사용
        // 그래야 init_actions로 설정된 API 데이터가 손실되지 않음
        //
        // engine-v1.102.1 (사례 59 — `c7c6cd4791`(2026-02-05) 부터의 결함): 바탕은 **실행 시점에 커밋된 최신 렌더**의
        // parentFormContext.state 다(parentFormStateRef). 종전에는 이 함수를 만든 렌더(지연 칸이면 예약 때)의 스냅샷을 잡아, 디바운스
        // 창(300ms) 안에 바뀐 다른 칸(스위치·다른 지연 칸·선택상자)을 예약 때 값으로 되돌렸다 — A 는 깊은 병합으로, B 는 아래 setLocal 이
        // `pendingState || baseLocal` 로 그 사본을 채택해. 그 칸의 쓰기는 A·B 에 쓰고 render:true 로 승격돼 다시 그려지므로, 창이 끝날
        // 때의 최신 렌더 스냅샷은 그 값을 담고 있다. 바탕의 계열(A 우선 = dataContext._local → A → forced)·pending·저장소 A 경로는
        // 종전과 같다 — B 바탕으로 바꾸면 handleLocalSetState 의 effectivePrev 가 A 전용 값을 B 초기값으로 덮는다(사례 22·39·40),
        // A 경로 바탕을 B 로 바꾼 것은 2026-04-22 로그인 email 손실로 철회된 수정이다.
        const baseState = parentFormStateRef.current || parentFormContext.state || {};
        const update = setNestedValue(baseState, fullPath, newValue);

        // trackChanges가 true이면 hasChanges도 설정
        if (parentFormContext.trackChanges) {
          update.hasChanges = true;
        }

        // 저장소 A: React setState가 비동기이므로, 액션 핸들러에서 즉시 최신 값을 읽을 수 있도록
        // 전역 캐시(__g7PendingLocalState)에 업데이트된 상태를 저장. G7Core.state.getLocal()이 이 캐시를 우선 사용.
        //
        // engine-v1.63.4 (사례 41): `update` 를 그대로 싣지 않는다. base 인 parentFormContext.state 는
        // 재계산되지 않은 useMemo 결과일 수 있어, selfManaged 플러그인이 저장소 B 에만 쓴 편집분을
        // 담고 있지 않다. 그 stale 스냅샷이 pending 에 실리면 아래 setLocal 이 그것을 base 로 채택해
        // (`currentSnapshot = pendingState || baseLocal`) 저장소 B 를 통째 교체한다.
        // 렌더러와 같은 순서로 __g7ForcedLocalFields 를 얹어 화면과 같은 스냅샷을 싣는다.
        (window as any).__g7PendingLocalState = composeAutoBindingPendingSnapshot(
          update,
          (window as any).__g7ForcedLocalFields,
          fullPath,
          newValue
        );

        // 저장소 A: React localDynamicState — 해당 Input 트리 리렌더 (기존 경로, 성능 보존)
        parentFormContext.setState!(update);

        // _global.xxx dataKey는 _globalSetState가 이미 globalState에 직접 쓰므로 B 동기화 불필요
        if ((parentFormContext as any)._isGlobal) return;

        // 저장소 B: globalState._local — 플러그인/apiCall이 읽는 정본. render:false로 리렌더 억제
        // 이중 저장소를 늘 일치시키는 핵심 1줄. 이 경로가 빠지면 자동바인딩 정합성이 깨진다.
        const G7Core = (window as any).G7Core;
        const patch: Record<string, any> = { [fullPath]: newValue };
        if (parentFormContext.trackChanges) patch.hasChanges = true;
        // 이 호출은 자동바인딩 경로 레지스트리에 걸려 render:true 로 승격된다(G7CoreGlobals setLocal). 그 루트 다시 그리기가
        // 다른 루트에 새 B 를 싣고 override 키·forced 필드를 비운다 — selfManaged 로 승격을 빼면 다른 루트가 친 값을 못 보고,
        // 다시 받기 뒤 칸이 앞 값으로 덮이며 다음 입력이 B 에 앞 값을 되쓴다(engine-v1.99.4 검토에서 시도 후 되돌림,
        // TemplateApp.autoBindingRootRerender.test.tsx·state-setstate 사례 54 가 잠근다).
        G7Core?.state?.setLocal?.(patch, { render: false });
      };

      // debounce가 설정되면 debounced 업데이트, 아니면 즉시 업데이트
      // onComplete 콜백: 상태 업데이트 완료 후 실행 (액션 핸들러 등)
      const debouncedStateUpdate = (newValue: any, onComplete?: () => void) => {
        if (debounceMs && debounceMs > 0) {
          autoBindingFlushedForNavRef.current = false;
          // 기존 타이머 정리 (디스패처 예약이면 같은 키의 다음 debouncedCall 이 앞 타이머를 취소한다)
          if (autoBindingDebounceTimerRef.current && autoBindingDebounceTimerRef.current !== AUTOBINDING_DEBOUNCE_VIA_DISPATCHER) {
            clearTimeout(autoBindingDebounceTimerRef.current);
          }
          // 새 타이머 설정
          // @since engine-v1.79.0: 예약 때의 경로를 기억해, 대기 중에 다른 경로로 옮겼으면 버린다.
          // 같은 레이아웃의 다른 경로로 가도 입력칸 인스턴스는 남으므로 타이머가 새 화면에서 터지는데, 그 쓰기의
          // base 는 예약 때의 `_local` 전체(이전 레코드 id 등)라 비워 둔 상태 소유 루트의 저장소 A 를 다시 오염시킨다.
          // base-path:allow 경로 가드는 브라우저 주소끼리 대조한다(예약 때 주소와 지금 주소, 둘 다 접두사 포함) — 벗기지 않는다.
          const scheduledPath = typeof window !== 'undefined' ? window.location.pathname : '';
          const runScheduledWrite = () => {
            // engine-v1.81.2: 주소만 바꾼 같은 화면(navigate replace:true 로 경로가 바뀜 — 경로 전환 없음)은 다른 경로로 보지 않는다
            // base-path:allow 경로 가드는 브라우저 주소끼리 대조한다(예약 때 주소와 지금 주소, 둘 다 접두사 포함) — 벗기지 않는다.
            if (typeof window !== 'undefined' && window.location.pathname !== scheduledPath // base-path:allow 위와 같다.
              && !isUrlOnlyPathAlias(scheduledPath, window.location.pathname)) {
              autoBindingDebounceTimerRef.current = null;
              // 표시용 대기 값도 버린다 — 남기면 새 화면 칸에 이전 화면 입력이 보인다.
              // 칸 컴포넌트의 지역 표시값은 다음 렌더에서 다시 마운트 여부를 정한다 (engine-v1.81.2)
              if (autoBindingPendingValueRef.current !== undefined) {
                autoBindingDroppedPendingRef.current = { value: autoBindingPendingValueRef.current };
                ensureCompositionTracker();
              }
              autoBindingPendingValueRef.current = undefined;
              autoBindingPendingSeenRef.current = null;
              // `_global` 칸의 표시용 대기 값(같은 입력)도 버린다 — 남기면 그 값이 다시 보여 다시 마운트 비교가 늘 같다 (engine-v1.81.2)
              if ((parentFormContext as any)._isGlobal) {
                globalAutoBindingPendingRef.current = null;
              }
              return;
            }
            // engine-v1.83.0: 다른 화면으로 가는 navigate 가 앞당긴 쓰기면 새 화면에서 버림 기록 대상으로 남긴다
            autoBindingFlushedForNavRef.current = actionDispatcher?.isFlushingForNavigation?.() === true;
            performStateUpdate(newValue);
            autoBindingDebounceTimerRef.current = null;
            // 이 칸이 쓴 값 — 반영 전 렌더가 이 값을 보여도 「다시 쓰임」 이 아니다 (engine-v1.81.2, autoBindingPendingSeenRef 참조)
            autoBindingPendingSeenRef.current?.add(String(newValue ?? ''));
            // pending ref는 여기서 클리어하지 않음!
            // React setState는 비동기 배치되므로, 이 시점에서 클리어하면
            // refs 클리어 후 ~ state 반영 전 사이 렌더에서 stale 값이 표시됨 (플리커)
            // → useMemo에서 state가 pending 값과 일치하는 것을 확인한 후 클리어
            // 상태 업데이트 후 콜백 실행
            // __g7PendingLocalState 캐시를 사용하여 액션 핸들러에서 즉시 최신 값을 읽을 수 있음
            if (onComplete) {
              // engine-v1.81.2: 이 칸의 change 동작은 타이머가 낳은 것이라 다른 칸의 대기 쓰기를 앞당기지 않는다(runWithoutDebounceFlush) —
              // 사용자가 아직 치고 있는 칸의 디바운스가 깨지지 않게 한다. 디스패처가 없으면 종전대로 부른다
              if (typeof actionDispatcher?.runWithoutDebounceFlush === 'function') {
                actionDispatcher.runWithoutDebounceFlush(onComplete);
              } else {
                onComplete();
              }
              // 콜백 실행 후 캐시 정리
              (window as any).__g7PendingLocalState = null;
            }
          };
          // engine-v1.81.2 (7.1.1 자동바인딩 디바운스 `8951f1faf1` 부터·7.1.0 포함): 예약을 디스패처의 debouncedCall 로 건다.
          // 지역 setTimeout 은 「비디바운스 액션 직전 대기 중 디바운스 실행」(flushPendingDebounceTimers) 대상이 아니어서, 300ms 안에
          // 누른 「저장」 이 마지막 입력 없이 나갔다(관리자 상품 정가·쿠폰 최소주문금액). 키는 인스턴스 고유라 컴포넌트 id 접두 정리
          // (clearDebounceTimers(componentId)) 대상이 아니다 — 종전처럼 언마운트 뒤에도 실행된다. 실행 본문은 같다.
          if (typeof actionDispatcher?.debouncedCall === 'function') {
            if (!autoBindingDebounceKeyRef.current) {
              autoBindingDebounceKeyRef.current = `__g7AutoBindingDebounce:${++autoBindingDebounceKeySeq}`;
            }
            autoBindingDebounceTimerRef.current = AUTOBINDING_DEBOUNCE_VIA_DISPATCHER;
            actionDispatcher.debouncedCall(autoBindingDebounceKeyRef.current, debounceMs, runScheduledWrite);
          } else {
            autoBindingDebounceTimerRef.current = setTimeout(runScheduledWrite, debounceMs);
          }
        } else {
          performStateUpdate(newValue);
          // debounce가 없어도 동일하게 처리
          if (onComplete) {
            onComplete();
            // 콜백 실행 후 캐시 정리
            (window as any).__g7PendingLocalState = null;
          }
        }
      };

      if (isCheckedBinding) {
        // checked 바인딩 (Toggle, Checkbox 등) - debounce 미적용 (토글은 즉시 반영)
        const autoOnChange = (e: React.ChangeEvent<HTMLInputElement> | { target: { checked: boolean } }) => {
          const newValue = e.target.checked;
          performStateUpdate(newValue);

          // 기존 onChange가 있으면 호출
          if (propsWithoutFormConfig.onChange) {
            propsWithoutFormConfig.onChange(e as any);
          }
        };

        return {
          ...propsWithoutFormConfig,
          checked: currentValue,  // 체크박스는 checked prop 사용
          onChange: autoOnChange,
        };
      } else {
        // value 바인딩 (Input, Textarea, Select, IconSelect, MultilingualInput 등)
        // 이벤트 객체 형태 { target: { value } } 또는 직접 값 전달 둘 다 지원
        const autoOnChange = (eventOrValue: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement> | { target: { value: any } } | any) => {
          // 이벤트 객체인지 직접 값인지 판단
          const newValue = eventOrValue?.target?.value !== undefined
            ? eventOrValue.target.value
            : eventOrValue;

          // debounce 활성 시 pending value 즉시 저장 (플리커 방지)
          // useMemo 재계산 시 stale state value 대신 이 값을 사용
          if (debounceMs && debounceMs > 0) {
            // 대기가 새로 시작되면 지금 칸이 보던 상태 값부터 기록한다 (engine-v1.81.2, autoBindingPendingSeenRef 참조)
            if (autoBindingPendingValueRef.current === undefined || autoBindingPendingSeenRef.current === null) {
              autoBindingPendingSeenRef.current = new Set([String(currentValue ?? '')]);
            }
            autoBindingPendingValueRef.current = newValue;
            autoBindingWriteHadChangeActionRef.current = typeof propsWithoutFormConfig.onChange === 'function';
            // base-path:allow 경로 가드는 브라우저 주소끼리 대조한다(예약 때 주소와 지금 주소, 둘 다 접두사 포함) — 벗기지 않는다.
            autoBindingPendingPathRef.current = typeof window !== 'undefined' ? window.location.pathname : '';
            // 새 경로에서 다시 쳤으면 지금 화면 글자가 사용자 입력이다 — 앞서 버린 값의 다시 마운트 기록은 버린다
            // (늦은 새 화면 렌더가 입력 중인 칸을 다시 마운트해 포커스·조합을 끊지 않게, engine-v1.81.2)
            // 기록이 있었으면 이 칸을 바로 다시 그린다 — 기록을 보고 「다시 마운트」 로 판정한 전환 렌더가 양보 중이면 그 렌더를 끊고
            // 다시 판정하게 한다(디바운스 입력은 상태를 바꾸지 않아, 그대로 두면 끊김 없이 이어져 옛 판정으로 커밋된다)
            if (autoBindingDroppedPendingRef.current !== null) {
              autoBindingDroppedPendingRef.current = null;
              setGlobalAutoBindingRenderTick((tick) => tick + 1);
            }
          }

          // `_global` 칸: 표시용 대기 값을 잡고 이 칸만 바로 다시 그린다 — 전역 상태의 다시 그리기는 미뤄지므로, 그대로 두면
          // React 가 이벤트 끝에 입력을 옛 값으로 되돌려 다음 키에서 글자가 빠진다 (engine-v1.80.1)
          if ((parentFormContext as any)._isGlobal) {
            const pending = globalAutoBindingPendingRef.current;
            const written = pending ? pending.written : new Set<string>();
            written.add(String(newValue ?? ''));
            globalAutoBindingPendingRef.current = {
              value: newValue,
              baseline: pending ? pending.baseline : String(currentValue ?? ''),
              written,
            };
            setGlobalAutoBindingRenderTick((tick) => tick + 1);
          }

          // debounce 콜백에서 사용할 이벤트 복사본 생성
          // React SyntheticEvent는 비동기적으로 접근하면 속성이 null이 되므로
          // 필요한 값을 미리 복사해둠 (300ms debounce 후에도 값에 접근 가능)
          //
          // engine-v1.81.1 (7.1.1): 동작이 붙은 칸이면 target 을 표현식용 요소 스냅샷(toExpressionData — 자동바인딩이 없는
          // 칸의 `$event` 와 같은 변환기)으로 시작한다. 종전 사본은 value·name·type·checked 만 실어, change 동작의
          // `$event.target.selectedOptions[0]?.dataset?.url`·`$event.target.dataset`·`files` 가 늘 비었다(관리자 메뉴 폼의
          // 「사용자 정의 메뉴」 선택칸이 주소 칸을 못 채움). 아래 네 키는 종전 값 그대로 덮는다.
          const targetSnapshot = propsWithoutFormConfig.onChange && eventOrValue?.target
            && typeof eventOrValue.target === 'object'
            ? toExpressionData(eventOrValue.target)
            : null;
          const eventCopy = eventOrValue?.target
            ? {
                target: {
                  ...(targetSnapshot && typeof targetSnapshot === 'object' ? targetSnapshot as Record<string, unknown> : {}),
                  value: newValue,
                  name: eventOrValue.target.name,
                  type: eventOrValue.target.type,
                  checked: eventOrValue.target.checked,
                },
                currentTarget: eventOrValue.currentTarget ? {
                  value: newValue,
                  name: eventOrValue.currentTarget.name,
                } : undefined,
              }
            : eventOrValue;

          // debounce가 설정되면 debounced 업데이트
          // 상태 업데이트 완료 후 기존 onChange(액션 핸들러) 호출
          debouncedStateUpdate(newValue, () => {
            if (propsWithoutFormConfig.onChange) {
              propsWithoutFormConfig.onChange(eventCopy);
            }
          });
        };

        // debounce 대기 중 또는 debounce 완료 직후 pending value 사용 (플리커 방지)
        // 부모 리렌더링 시 currentValue는 stale state에서 읽힌 값일 수 있음
        // pending ref는 debounce 콜백에서 클리어하지 않고, state가 확정된 후 여기서 클리어
        let effectiveValue: any;
        // @since engine-v1.79.0: 다른 경로에서 만든 대기 값은 이 화면의 값이 아니다 — 버리고 지금 상태를 쓴다
        if (autoBindingPendingValueRef.current !== undefined
          && typeof window !== 'undefined'
          // base-path:allow 경로 가드는 브라우저 주소끼리 대조한다(예약 때 주소와 지금 주소, 둘 다 접두사 포함) — 벗기지 않는다.
          && autoBindingPendingPathRef.current !== window.location.pathname
          // engine-v1.81.2: 주소만 바꾼 같은 화면(navigate replace:true 로 경로가 바뀜)은 다른 경로로 보지 않는다
          // base-path:allow 경로 가드는 브라우저 주소끼리 대조한다(예약 때 주소와 지금 주소, 둘 다 접두사 포함) — 벗기지 않는다.
          && !isUrlOnlyPathAlias(autoBindingPendingPathRef.current, window.location.pathname)) {
          // 다시 마운트 기록은 타이머가 아직 실행되지 않은(쓰기가 실제로 버려지는) 대기 값만 한다 (engine-v1.81.2).
          // 쓰기를 마친 대기 값은 확정 렌더 전까지 남아 있는데(위 runScheduledWrite 주석), 그 칸의 change 동작이 다른 경로로
          // 옮기면 여기서 보인다 — 이미 옛 경로에서 실행된 쓰기라 버리기만 한다(engine-v1.79.0 과 같음). 기록하면 입력 중인 칸이
          // 다시 마운트돼 포커스·조합이 끊긴다
          // engine-v1.83.0: 다른 화면으로 가는 navigate 가 앞당겨 쓴 대기 값도 같다(autoBindingFlushedForNavRef)
          // engine-v1.95.0: change 동작이 없는 칸의 쓴 대기 값도 같다 — 그 쓰기는 경로를 바꿀 수 없으므로 확정 렌더 전에 다른 곳에서 경로가
          // 바뀐 것이고, 칸은 앞 화면 입력을 지역 표시값으로 들고 있다(autoBindingWriteHadChangeActionRef)
          if (autoBindingDebounceTimerRef.current !== null || autoBindingFlushedForNavRef.current || !autoBindingWriteHadChangeActionRef.current) {
            autoBindingDroppedPendingRef.current = { value: autoBindingPendingValueRef.current };
            ensureCompositionTracker();
          }
          autoBindingFlushedForNavRef.current = false;
          autoBindingPendingValueRef.current = undefined;
          autoBindingPendingSeenRef.current = null;
          // `_global` 칸의 표시용 대기 값(같은 입력)도 버린다 — 남기면 아래에서 그 값을 다시 보여 화면 ≠ 상태가 남는다 (engine-v1.81.2).
          // 쓰기가 실제로 버려지는(타이머 대기 중) 때만 — 이미 전역에 쓴 값이면 그 표시 대기 값은 늦은 전역 렌더 전 깜빡임을 막는 그대로 둔다
          if ((parentFormContext as any)._isGlobal && autoBindingDebounceTimerRef.current !== null) {
            globalAutoBindingPendingRef.current = null;
          }
        }
        if (autoBindingPendingValueRef.current !== undefined) {
          if (autoBindingDebounceTimerRef.current !== null) {
            // 타이머 실행 중 → 사용자 입력 중, pending value 사용
            effectiveValue = autoBindingPendingValueRef.current;
            // 쓰기 전 렌더가 본 상태 값 — 쓰기 뒤 반영 전 렌더가 이 값을 보여도 「다시 쓰임」 이 아니다 (engine-v1.81.2)
            autoBindingPendingSeenRef.current?.add(String(currentValue ?? ''));
          } else {
            // 타이머 완료 (null) → state 반영 대기 중
            // state가 pending 값과 일치하면 확정 → pending 클리어
            const currentText = String(currentValue ?? '');
            // null 대기 값(「전체」 같은 null 선택지)은 상태 쪽과 같은 규칙으로 빈 글자로 본다 (engine-v1.81.2)
            const pendingText = String(autoBindingPendingValueRef.current ?? '');
            if (currentText === pendingText) {
              autoBindingPendingValueRef.current = undefined;
              autoBindingPendingSeenRef.current = null;
              effectiveValue = currentValue ?? '';
            } else {
              // engine-v1.81.2 (7.1.1): 그 칸의 change 동작 등이 같은 칸을 다른 값으로 다시 썼으면 대기 값을 버린다 — autoBindingPendingSeenRef 참조.
              // ① 정본 B 의 그 경로가 대기 값이 아니다(이 칸의 쓰기는 B 에 동기로 들어가므로, 다르면 그 뒤 누가 다시 썼다 — 전역 칸·B 를 못 읽는
              //    환경·경로가 없는 B 는 판정하지 않는다) ② 상태 값이 대기 중에 본 값·이 칸이 쓴 값 어느 것도 아니다(모달처럼 B 밖 저장소)
              const seen = autoBindingPendingSeenRef.current;
              const liveLocal = (parentFormContext as any)._isGlobal
                ? undefined
                : (window as any).__templateApp?.getGlobalState?.()?._local;
              const liveValue = liveLocal && typeof liveLocal === 'object' ? getNestedValue(liveLocal, fullPath) : undefined;
              const rewritten = (liveValue !== undefined && String(liveValue ?? '') !== pendingText)
                || (seen !== null && !seen.has(currentText));
              if (rewritten) {
                // engine-v1.95.0: 새 값이 칸이 마지막으로 받은 value 와 같으면 칸이 따라오지 않는다 — 쓰기를 확정하는 렌더보다
                // 같은 칸을 되돌리는 쓰기(주소만 바꾼 이동의 다시 받기 initLocal 등)가 먼저 커밋되면, 칸이 받은 value 는 입력 전 값 그대로라
                // 되돌린 값과 같아 친 값이 칸에 남았다. 그때만 버림 기록을 남겨 다시 마운트한다. 새 값이 받은 value 와 다르면(포맷팅 등)
                // React 가 칸을 바꾸므로 종전대로 두어 입력 중인 칸의 포커스를 지킨다
                const committed = autoBindingCommittedValueRef.current;
                const nextText = autoBindingDisplayText(currentValue ?? '');
                if (committed !== null && committed.text === nextText
                  && autoBindingDisplayText(autoBindingPendingValueRef.current) !== nextText) {
                  autoBindingDroppedPendingRef.current = { value: autoBindingPendingValueRef.current };
                  ensureCompositionTracker();
                }
                autoBindingPendingValueRef.current = undefined;
                autoBindingPendingSeenRef.current = null;
                effectiveValue = currentValue ?? '';
              } else {
                // state가 아직 반영되지 않음 → pending value 유지 (플리커 방지)
                effectiveValue = autoBindingPendingValueRef.current;
              }
            }
          }
        } else {
          effectiveValue = currentValue ?? '';
        }

        // `_global` 칸의 표시용 대기 값: 상태가 대기 값이 되면 확정, 이 칸이 쓴 중간 값이면 대기 값 유지,
        // 그 밖의 값으로 바뀌었으면(외부 초기화) 버리고 상태 값을 쓴다
        const globalPending = (parentFormContext as any)._isGlobal ? globalAutoBindingPendingRef.current : null;
        if (globalPending) {
          const stateText = String(currentValue ?? '');
          if (stateText === String(globalPending.value ?? '')) {
            globalAutoBindingPendingRef.current = null;
          } else if (stateText === globalPending.baseline || globalPending.written.has(stateText)) {
            // 미뤄진 렌더가 아직 오지 않았거나(입력 전 값) 이 칸이 쓴 중간 값을 가져왔다 — 대기 값을 보인다.
            // 디바운스 대기 값이 있으면 그쪽이 이미 더 새 값을 보이고 있으므로 그대로 둔다
            //
            // 단, 바깥이 이 칸을 **입력 전 값으로 되돌린** 경우도 상태가 baseline 과 같아 이 분기로 온다(engine-v1.81.1,
            // 7.1.1 — 종전에는 대기 값이 시한 없이 남아 「화면 = 입력한 글자, 상태 = 빈 값」 이 계속됐다). 디바운스 없는
            // 칸은 같은 이벤트 안에서 입력 값을 동기로 쓰므로, 쓰기 정본의 그 경로가 **입력 전 값(baseline)이나 이 칸이 쓴 중간
            // 값으로 돌아가 있으면** 「마지막 입력 뒤 바깥이 되돌림」 이다. 정본이 대기 값이면 「렌더만 늦음」 이고, 정본이 그 밖의
            // 값이면(같은 칸의 change 동작이 가공해 다시 씀 — 대문자·숫자만 등) 종전처럼 미뤄진 렌더를 기다린다 — 여기서 버리면
            // 렌더 전 키 입력이 옛 값에 붙어 손실이 되살아난다. 정본(TemplateApp)을 못 읽는 환경이면 종전 판정을 쓴다.
            const liveGlobal = !(debounceMs && debounceMs > 0)
              ? (window as any).__templateApp?.getGlobalState?.()
              : undefined;
            const liveText = liveGlobal && typeof liveGlobal === 'object'
              ? String(getNestedValue(liveGlobal, fullPath) ?? '')
              : null;
            if (liveText !== null
              && liveText !== String(globalPending.value ?? '')
              && (liveText === globalPending.baseline || globalPending.written.has(liveText))) {
              globalAutoBindingPendingRef.current = null;
            } else if (autoBindingPendingValueRef.current === undefined) {
              effectiveValue = globalPending.value;
            }
          } else {
            // 상태가 이 칸이 쓰지 않은 값으로 바뀌었다(외부 초기화 등) — 대기 값을 버리고 상태 값을 쓴다
            globalAutoBindingPendingRef.current = null;
          }
        }

        // 경로 이동으로 버린 대기 값이 이번 표시 값과 다르면 칸을 다시 마운트한다 — 칸 컴포넌트의 지역 표시값에 남은
        // 이전 화면 입력을 새 화면 값으로 다시 잡게 한다 (engine-v1.81.2, 위 autoBindingDroppedPendingRef 설명)
        if (autoBindingDroppedPendingRef.current) {
          // 객체 값(다국어 칸 등)은 내용으로 비교한다 — String(객체) 는 늘 같은 글자라 다시 마운트하지 못한다
          const displayText = (v: any): string => {
            if (v !== null && typeof v === 'object') {
              try { return JSON.stringify(v); } catch { return String(v); }
            }

            return String(v ?? '');
          };
          // 판정만 한다 — 차례 +1·기록 비움은 이 렌더가 커밋된 뒤 효과에서 (engine-v1.81.2, autoBindingRemountDecisions 참조).
          // 같은 이름의 칸에서 IME 조합 중이면 사용자가 새 화면에서 다시 치는 중이다 — 다시 마운트하지 않는다(조합이 끊긴다)
          const record = autoBindingDroppedPendingRef.current;
          const remount = !(composingFieldName !== null && composingFieldName === name)
            && displayText(record.value) !== displayText(effectiveValue);
          const autoBoundProps: Record<string, any> = {
            ...propsWithoutFormConfig,
            value: effectiveValue,
            onChange: autoOnChange,
          };
          autoBindingRemountDecisions.set(autoBoundProps, { record, remount });

          return autoBoundProps;
        }

        return {
          ...propsWithoutFormConfig,
          value: effectiveValue,
          onChange: autoOnChange,
        };
      }
    }, [stableResolvedProps, parentFormContext, parentFormContext.state, parentFormContext.debounce, registry, componentDef.name, globalAutoBindingRenderTick, actionDispatcher]);

    /**
     * 커밋된 렌더의 다시 마운트 판정을 반영한다 (engine-v1.81.2, 7.1.1 — autoBindingRemountDecisions 참조)
     *
     * 효과는 커밋된 렌더의 props 만 본다. 다시 마운트였으면 차례를 올리고, 판정한 기록이 아직 그대로면 비운다. 끊겨 버려진 렌더의 판정은
     * 여기 오지 않으므로, 그 사이 사용자가 다시 친 칸(기록이 지워짐)은 다음 렌더에서 다시 판정돼 다시 마운트되지 않는다. 무조건 호출 훅.
     */
    useLayoutEffect(() => {
      const decision = autoBindingRemountDecisions.get(propsWithAutoBinding);
      if (!decision || decision.record === autoBindingAppliedRemountRecordRef.current) return;
      autoBindingAppliedRemountRecordRef.current = decision.record;
      if (decision.remount) {
        autoBindingRemountSeqRef.current += 1;
      }
      if (autoBindingDroppedPendingRef.current === decision.record) {
        autoBindingDroppedPendingRef.current = null;
      }
    }, [propsWithAutoBinding]);

    /**
     * 커밋된 렌더에서 칸이 받은 value 를 기억한다 (engine-v1.95.0 — autoBindingCommittedValueRef 참조). 무조건 호출 훅.
     */
    useLayoutEffect(() => {
      const committed = (propsWithAutoBinding as any)?.value;
      autoBindingCommittedValueRef.current = committed === undefined ? null : { text: autoBindingDisplayText(committed) };
    }, [propsWithAutoBinding]);

    /**
     * 같은 칸에서 IME 조합이 시작되면 버린 값 기록을 지운다 (engine-v1.81.2, 7.1.1 — composingFieldName 참조)
     *
     * 조합 중에는 입력칸이 onChange 를 부르지 않아 autoOnChange 의 기록 지움이 없다. 조합 시작 때 이 칸의 기록을 지우고 이 칸을 다시
     * 그려, 기록을 보고 「다시 마운트」 로 판정한 전환 렌더가 있으면 끊고 다시 판정하게 한다. 디바운스 폼의 이름 있는 칸만 듣는다. 무조건 호출 훅.
     */
    const autoBindingFieldName = typeof stableResolvedProps?.name === 'string' ? stableResolvedProps.name : '';
    const autoBindingFormDebounce = parentFormContext?.debounce;
    useEffect(() => {
      if (!autoBindingFieldName || !(autoBindingFormDebounce && autoBindingFormDebounce > 0) || typeof document === 'undefined') {
        return undefined;
      }
      const onCompositionStart = (event: Event): void => {
        const target = event.target as { name?: unknown } | null;
        if (!target || target.name !== autoBindingFieldName || autoBindingDroppedPendingRef.current === null) return;
        autoBindingDroppedPendingRef.current = null;
        setGlobalAutoBindingRenderTick((tick) => tick + 1);
      };
      document.addEventListener('compositionstart', onCompositionStart, true);

      return () => document.removeEventListener('compositionstart', onCompositionStart, true);
    }, [autoBindingFieldName, autoBindingFormDebounce]);

    /**
     * 메인 렌더링 로직
     */
    const renderComponent = useMemo(() => {
      // DevTools 렌더 추적
      const devToolsRender = getDevTools();
      if (devToolsRender?.isEnabled()) {
        devToolsRender.trackRender(componentDef.name);
      }

      // 조건부 렌더링 체크
      //
      // iteration 이 있으면 여기서 끊지 않는다. `if` 가 항목 변수(`{{user.is_active}}` 등)를
      // 참조하는 경우 이 시점의 컨텍스트에는 그 변수가 없어 조건이 항상 false 가 되고,
      // **목록 전체가 렌더되지 않는다**(에러도 경고도 없음). 반복 렌더 경로
      // (renderItemChildren)는 항목별 컨텍스트에서 평가하므로 같은 작성이 정상 동작했다 —
      // 그 비대칭을 없앤다. 항목별 재평가는 자식 DynamicRenderer 가 수행한다
      // (iteration 만 제거한 정의를 넘기므로 `if` 는 그대로 남는다).
      // @since engine-v1.56.0
      if (!shouldRender) {
        if (!effectiveComponentDef.iteration) {
          return null;
        }
        return renderIteration;
      }

      // 정렬 가능 리스트 렌더링 체크 (sortable은 iteration보다 우선)
      if (effectiveComponentDef.sortable && effectiveComponentDef.itemTemplate) {
        return renderSortable;
      }

      // 반복 렌더링 체크
      if (effectiveComponentDef.iteration) {
        return renderIteration;
      }

      // Extension Point 타입 처리
      // 백엔드에서 이미 children에 컴포넌트를 주입한 상태로 전달됩니다.
      // 프론트엔드에서는 단순히 컨테이너로 렌더링하고 children을 출력합니다.
      if (effectiveComponentDef.type === 'extension_point') {
        /**
         * 호스트 `<div>` 에는 **DOM 표준 속성만** 남긴다 (engine-v1.68.1+)
         *
         * extension_point 의 props 는 통째로 **주입된 자식의** 페이로드다 — 백엔드가
         * `LayoutExtensionService` 에서 이 props 를 주입 컴포넌트의 `extensionPointProps`
         * 로 복사하고, 자식은 `{{extensionPointProps.xxx}}` 로 읽는다(위 참조). 호스트는
         * 단순 래퍼라 이 페이로드를 실을 이유가 없다.
         *
         * 종전에는 남은 props 를 그대로 spread 해서 두 갈래로 샜다:
         *   - 객체·배열 → `targetfields="[object Object]"` (주소 검색 영역)
         *   - 원시값   → `content="..."` `ishtml="true"` `rows="10"` (글 편집기 영역).
         *     React 도 `multilingual`·`disabled` 를 무효 속성으로 경고하던 자리다.
         *
         * 그래서 차단 목록이 아니라 **허용 목록**으로 뒤집는다 — 페이로드 키는 확장마다
         * 늘어나므로 열거할 수 없지만, 호스트가 받아야 할 DOM 속성은 닫힌 집합이다.
         * 번들 코퍼스 실측(확장점 42노드 / props 키 14종)에 `data-*`·`aria-*` 는 0건이라
         * 이 전환으로 막히는 정상 사용은 없고, 앞으로의 탈출구만 열어 둔다.
         */
        // 규칙은 반복 컨텍스트(renderItemChildren)의 확장점과 공유한다 (engine-v1.73.0).
        // 평가·번역을 마친 props 로 만든다 — 반복 컨텍스트는 처음부터 평가한 props 를 넘겼는데 이 경로만 원본을 넘겨,
        // className·data-*·aria-* 의 `{{…}}` 가 식 원문 그대로 붙었다(게시판 관리자 글 상세 본문 래퍼, engine-v1.94.0).
        const host = buildExtensionPointHostProps(stableResolvedProps);

        // 주입 조각의 정적 노드 id 는 이 호스트 id 로 스코프한다 (engine-v1.99.0).
        // 호스트 id 가 없으면 Provider 를 두지 않아 바깥 scope 를 그대로 물려준다. 중첩 확장점은 가장 가까운 호스트가 이긴다.
        return (
          <div
            id={resolvedComponentId}
            className={host.className}
            {...host.attrs}
          >
            {resolvedComponentId ? (
              <ExtensionIdScopeContext.Provider value={resolvedComponentId}>
                {renderChildren}
              </ExtensionIdScopeContext.Provider>
            ) : renderChildren}
          </div>
        );
      }

      // ComponentRegistry에서 컴포넌트 조회
      const Component = registry.getComponent(effectiveComponentDef.name);

      if (!Component) {
        logger.error(
          `컴포넌트를 찾을 수 없습니다: ${effectiveComponentDef.name} (ID: ${effectiveComponentDef.id})`,
          'componentDef:', JSON.stringify(effectiveComponentDef, null, 2)
        );
        return null;
      }

      // 컴포넌트에 전달할 최종 props 구성
      // - 컴포넌트 정의의 id를 DOM id로 전달 (showErrorPage의 containerId로 사용 가능)
      // - props에 이미 id가 명시적으로 지정되어 있으면 그것을 우선 사용
      // - cellChildren이 있는 컴포넌트는 _remountKeys 변경 시 리렌더링되어야 함
      const remountKeys = dataContext._global?._remountKeys;
      const finalProps: Record<string, any> = {
        ...propsWithAutoBinding,
        id: propsWithAutoBinding.id ?? resolvedComponentId,
        // _remountKeys가 변경되면 React가 props 변경을 감지하여 컴포넌트 리렌더링
        // cellChildren 내부의 컴포넌트가 새 key를 받을 수 있도록 함
        ...(remountKeys && Object.keys(remountKeys).length > 0 && {
          __remountTrigger: JSON.stringify(remountKeys),
        }),
        // 셀 정의 responsive 의 구간 판정 — 레지스트리가 모든 컴포넌트를 React.memo 로 감싸므로 요소만 새로 만들어서는
        // 다시 그려지지 않는다. 이 값이 구간 경계에서만 바뀌어 memo 비교를 깨고, 폭을 구독하지 않는 컴포넌트도 셀을 새 폭으로
        // 다시 그린다. 셀 responsive 가 없으면 싣지 않는다. basic·layout 은 아래에서 `__` 키를 걸러낸다 (engine-v1.95.0)
        ...(selfRenderedResponsiveBand !== '' && {
          __responsiveBand: selfRenderedResponsiveBand,
        }),
      };

      // Sortable drag handle 자동 적용
      // data-drag-handle 속성이 있고 sortableContext가 있으면 listeners 적용
      if (sortableContext?.listeners && sortableContext.handle) {
        const hasDragHandle = propsWithAutoBinding['data-drag-handle'] !== undefined;
        if (hasDragHandle) {
          // listeners를 finalProps에 병합
          Object.assign(finalProps, sortableContext.listeners);
          // 드래그 커서 스타일 추가
          finalProps.style = {
            ...finalProps.style,
            cursor: sortableContext.isDragging ? 'grabbing' : 'grab',
          };
        }
      }

      // 편집 모드일 때 data-editor-* 표식 + 선택/hover 핸들러 주입
      //
      // @since engine-v1.50.0 — 주입분을 단일 `editorAttrs` 객체로도 묶어
      //   전달한다. composite/layout 컴포넌트는 도메인 prop 만 명시 구조분해하고 미명시
      //   props 를 DOM 으로 흘리지 않으므로, 개별 키 주입만으로는 `data-editor-*`/핸들러가
      //  유실되어 그 노드가 편집기의 드롭 슬롯/선택/드래그 대상에서 누락됐다.
      //   각 nesting 컴포넌트가 `editorAttrs` 를 받아 시각적 루트에 spread 하면 유실이 해소된다.
      //   basic 컴포넌트(`{...props}` 패스스루)는 아래 개별 키 주입으로 종전대로 동작하며,
      //   `editorAttrs` 객체 키는 basic/layout DOM-safe 필터(아래)에서 제외해 DOM 누출을 막는다.
      if (isEditMode) {
        // id가 없는 컴포넌트에 자동 ID 생성 (컴포넌트 타입과 랜덤 문자열 기반)
        const editorId =
          effectiveComponentDef.id ||
          `auto_${effectiveComponentDef.name || effectiveComponentDef.type || 'unknown'}_${Math.random().toString(36).substring(2, 8)}`;

        // 편집 모드 클릭 핸들러 
        // - 편집 모드에서는 그 컴포넌트의 모든 액션이 발동되지 않는다 (위에서
        //   bindComponentActions 에 actions=undefined 전달로 가로채짐).
        // - 추가로 `<a href>` 의 기본 브라우저 네비게이션을 막기 위해 preventDefault.
        // - 클릭 의미는 오직 "요소 선택" — onComponentSelect 만 호출.
        const editorOnClick = (e: React.MouseEvent) => {
          // <a href> 기본 네비게이션 차단 — 전체 페이지 리로드 방지
          // (편집 모드에서 전체 화면 리프레시가 일어나서는 안 된다)
          if (typeof e.preventDefault === 'function') {
            e.preventDefault();
          }
          if (onComponentSelect) {
            e.stopPropagation();
            onComponentSelect(editorId, e);
          }
        };

        // editorAttrs 단일 객체 — composite/layout 컴포넌트가 명시 수신 후 루트에 spread.
        const editorAttrs: Record<string, unknown> = {
          'data-editor-id': editorId,
          'data-editor-name': effectiveComponentDef.name,
          'data-editor-type': effectiveComponentDef.type,
          onClick: editorOnClick,
        };
        // 인덱스 경로 추가 (ID 없는 컴포넌트 편집용)
        if (componentPath) {
          editorAttrs['data-editor-path'] = componentPath;
        }
        // 슬롯 마커 — 공통(base) 레이아웃 편집 시 자식 콘텐츠가 삽입될 슬롯
        // 위치(`slot: "content"` 등)를 편집기 오버레이/CSS 가 시각화할 수 있도록 슬롯 이름을
        // DOM 속성으로 노출한다. base 편집 캔버스는 슬롯 노드가 SlotContext 의 원위치 미렌더
        // (`return null`)에 걸리지 않도록 PreviewCanvas 가 `slot` 키를 표시 마커
        // `__editorSlotName` 으로 치환해 공급하므로 마커를 우선 읽는다. 편집 모드(editorAttrs
        // 부여 시)에만 추가 — 운영 렌더 영향 0.
        const slotMarker =
          (effectiveComponentDef as { __editorSlotName?: unknown }).__editorSlotName ??
          (effectiveComponentDef as { slot?: unknown }).slot;
        if (typeof slotMarker === 'string') {
          editorAttrs['data-editor-slot'] = slotMarker;
        }

        // 편집 모드 호버 핸들러
        // onMouseMove + stopPropagation을 사용하여 가장 안쪽(자식) 컴포넌트가 우선 하이라이트되도록 함
        if (onComponentHover) {
          editorAttrs.onMouseMove = (e: React.MouseEvent) => {
            e.stopPropagation(); // 부모 컴포넌트로 이벤트 전파 방지
            onComponentHover(editorId, e);
          };
          editorAttrs.onMouseLeave = (e: React.MouseEvent) => {
            onComponentHover(null, e);
          };
        }

        // (1) basic 컴포넌트(`{...props}` 패스스루)용 — 개별 키 주입 유지.
        Object.assign(finalProps, editorAttrs);
        // (2) composite/layout 컴포넌트용 — 단일 객체 주입(명시 수신 → 루트 spread).
        finalProps.editorAttrs = editorAttrs;

        // 드래그(draggable/onDragStart/onDragEnd) props 주입은 제거됨.
        //   - 끌어 이동은 `DndCanvasLayer` 가 `[data-editor-path]` 를 DOM 쿼리해 투명 드래그
        //  핸들 오버레이를 얹고 dnd-kit PointerSensor 로 처리한다.
        //   - `PreviewCanvas` 는 DynamicRenderer 에 onDragStart/onDragEnd 를 전달하지 않으므로
        //     기존 `if (onDragStart)` 블록은 이미 죽은 경로였고, native `draggable=true` 는
        //     HTML5 drag 와 dnd-kit pointer drag 가 동시에 걸리는 충돌 표면일 뿐이었다.
        //   호출 그래프 전수 확인 후 제거(engine-regression-code-first 규율). @since engine-v1.50.0
      }

      // 컴포넌트 렌더링
      // Basic/Layout 컴포넌트는 HTML 요소를 직접 렌더링하므로
      // 내부 props(__componentContext 등)를 DOM에 전달하면 [object Object]로 노출됨
      // Composite 컴포넌트(React 컴포넌트)는 내부 props를 직접 처리하므로 그대로 전달
      //
      // @since engine-v1.50.0 `__` 시작 키 일괄 차단 안전망.
      // 백엔드가 `with_source_meta=1` 옵션 응답에 `__source` 메타를 부여할 수 있으며,
      // 일반 사이트 렌더에도 만일의 누수가 발생해도 React props 로 전달되지 않도록 차단.
      const isBasicComponent = effectiveComponentDef.type === 'basic';
      const isLayoutComponent = effectiveComponentDef.type === 'layout';
      const isBasicOrLayoutComponent = isBasicComponent || isLayoutComponent;
      const propsForRendering = isBasicOrLayoutComponent
        ? (() => {
            const domSafeProps: Record<string, any> = {};
            for (const [key, value] of Object.entries(finalProps)) {
              // `__` 접두사는 G7 내부 메타 전용 약속 — DOM 노출 차단(basic/layout 공통)
              if (key.startsWith('__')) {
                continue;
              }
              // `editorAttrs` 객체 키 처리 — **타입별로 다르다**:
              //   - **basic**: `{...props}` 패스스루라 `editorAttrs` 가 그대로 DOM 에 흘러
              //     `<div editorAttrs={..}>` 누출 + React 경고 → **제거**. 편집 표식은
              //     위 Object.assign 으로 주입한 개별 `data-editor-*` 키가 담당(basic 이 spread).
              //   - **layout**: Container/Flex/Grid 등은 도메인 prop 만 명시 구조분해하고
              //     `{...props}` 패스스루를 **안 하므로** 개별 `data-editor-*` 키가 DOM 에
              //     도달하지 못한다. 대신 `editorAttrs` 를 **명시 수신해 루트에 spread** 하므로
              //     이 키를 **남겨야** 한다(제거하면 layout 노드가 편집기에서 누락 — 컨테이너
              //  바깥 드롭존 소실의 원인.). DOM 누출은 컴포넌트가 editorAttrs 만
              //     spread 하고 객체 자체를 DOM 에 안 흘리므로 발생하지 않는다.
              // @since engine-v1.50.0
              if (key === 'editorAttrs' && isBasicComponent) {
                continue;
              }
              domSafeProps[key] = value;
            }
            return domSafeProps;
          })()
        : finalProps;

      // 경로 이동으로 디바운스 대기 값을 버린 칸만 key 를 바꿔 다시 마운트한다 — 차례가 0 이면 key 없음(종전과 같은 요소) (engine-v1.81.2)
      // 차례 = 커밋된 차례 + 이 렌더의 판정(아직 효과가 반영하지 않은 판정만) — 버려진 렌더의 판정은 남지 않는다 (engine-v1.81.2)
      const remountDecision = autoBindingRemountDecisions.get(propsWithAutoBinding);
      const autoBindingRemountSeq = autoBindingRemountSeqRef.current
        + (remountDecision?.remount && remountDecision.record !== autoBindingAppliedRemountRecordRef.current ? 1 : 0);
      const autoBindingRemountKey = autoBindingRemountSeq > 0
        ? `__g7AutoBindingRemount:${autoBindingRemountSeq}`
        : undefined;
      let componentElement: React.ReactNode;
      if (autoBindingRemountKey !== undefined && Object.prototype.hasOwnProperty.call(propsForRendering, 'key')) {
        // 레이아웃이 칸에 `key` prop 을 주었으면 펼친 props 의 key 가 다시 마운트 key 를 덮는다 — 둘을 합친다 (engine-v1.81.2).
        // 차례가 0 이면 아래 종전 요소 그대로(레이아웃 key 만)
        const { key: layoutComponentKey, ...propsWithoutKey } = propsForRendering as Record<string, any>;
        componentElement = (
          <Component key={`${String(layoutComponentKey)}::${autoBindingRemountKey}`} {...propsWithoutKey}>{renderChildren}</Component>
        );
      } else {
        componentElement = <Component key={autoBindingRemountKey} {...propsForRendering}>{renderChildren}</Component>;
      }

      // dataKey가 있으면 FormProvider로 감싸기
      // formContextForChildren은 effectiveComponentDef.dataKey를 사용 (componentDef 레벨)
      // currentFormContext는 stableResolvedProps.dataKey를 사용하므로 맞지 않음 (props 내부에 dataKey가 없음)
      if (formContextForChildren) {
        componentElement = (
          <FormProvider value={formContextForChildren}>
            {componentElement}
          </FormProvider>
        );
      }

      // isolatedState가 있으면 IsolatedStateProvider로 감싸기
      // IsolatedStateProvider는 가장 바깥에 위치하여 독립된 상태 스코프 생성
      if (effectiveComponentDef.isolatedState) {
        const baseIsolatedState = typeof effectiveComponentDef.isolatedState === 'object'
          ? effectiveComponentDef.isolatedState
          : {};

        // _isolatedInit가 있으면 초기 상태와 병합 (data_sources의 initIsolated 옵션 지원)
        const isolatedInitData = (dataContext as any)?._isolatedInit;
        const initialIsolatedState = isolatedInitData
          ? { ...baseIsolatedState, ...isolatedInitData }
          : baseIsolatedState;

        componentElement = (
          <IsolatedStateProvider
            initialState={initialIsolatedState}
            scopeId={effectiveComponentDef.isolatedScopeId}
          >
            {componentElement}
          </IsolatedStateProvider>
        );
      }

      return componentElement;
    }, [
      shouldRender,
      effectiveComponentDef.iteration,
      effectiveComponentDef.sortable,
      effectiveComponentDef.itemTemplate,
      effectiveComponentDef.type,
      effectiveComponentDef.name,
      effectiveComponentDef.id,
      // DOM id (보간·확장점 scope 반영) — scope 가 바뀌면 다시 그린다 (engine-v1.99.0)
      resolvedComponentId,
      effectiveComponentDef.props,
      effectiveComponentDef.isolatedState,
      effectiveComponentDef.isolatedScopeId,
      registry,
      propsWithAutoBinding,
      renderChildren,
      renderIteration,
      renderSortable,
      sortableContext,
      currentFormContext,
      isEditMode,
      onComponentSelect,
      onComponentHover,
      onDragStart,
      onDragEnd,
      componentPath,
      // cellChildren이 있는 컴포넌트가 _remountKeys 변경 시 리렌더링되도록 의존성 추가
      dataContext._global?._remountKeys,
      // 셀 정의 responsive 의 구간이 바뀌면 요소를 새로 만들어, 폭을 구독하지 않는 컴포넌트도 셀을 다시 그리게 한다 (engine-v1.95.0)
      selfRenderedResponsiveBand,
    ]);

    /**
     * blur_until_loaded 적용 여부 결정
     *
     * blur_until_loaded는 다음 형식을 지원합니다:
     * - boolean true: 모든 데이터 소스 로딩 완료까지 blur
     * - string: 표현식 (예: "{{_global.isSaving}}")이 truthy일 때 blur
     * - object: { enabled: boolean, data_sources?: string | string[] }
     *   - enabled: blur 활성화 여부
     *   - data_sources: 특정 데이터 소스만 체크 (지정하지 않으면 모든 데이터 소스 체크)
     *
     * blur 적용 조건:
     * 1. 페이지 전환 중 (isTransitioning === true)
     * 2. 지정된 데이터 소스가 아직 로드되지 않음 (undefined)
     */
    const shouldApplyBlur = useMemo(() => {
      const blurConfig = effectiveComponentDef.blur_until_loaded;

      if (!blurConfig) {
        return false;
      }

      // 프리뷰 모드에서는 blur 비활성화 — 시각적 확인이 목적이므로
      // @since engine-v1.26.1
      if (dataContext?._global?.__isPreview) {
        return false;
      }

      // 표현식 문자열인 경우 (예: "{{_global.isSaving}}")
      if (typeof blurConfig === 'string') {
        const singleBindingPath = extractSingleBinding(blurConfig);
        if (singleBindingPath !== null) {
          try {
            // DevTools 추적을 위한 컴포넌트 컨텍스트 정보
            const blurTrackingInfo = {
              componentId: effectiveComponentDef.id,
              componentName: effectiveComponentDef.name,
              propName: 'blur_until_loaded',
            };
            // blur_until_loaded 는 truthiness 게이트다. 파이프를 resolveBindings 로
            // 위임하면 결과가 항상 문자열이 되어 "false"/"0" 도 truthy 가 되므로
            // 여기서는 파이프 분기를 두지 않는다(블러가 영구히 켜지는 편이 더 나쁘다).
            // 파이프는 값 서식용이므로 이 속성에 쓰이지 않는다.
            const result = bindingEngine.evaluateExpression(singleBindingPath, extendedDataContext, blurTrackingInfo);
            return Boolean(result);
          } catch (error) {
            logger.warn(
              `blur_until_loaded 표현식 평가 실패 (컴포넌트: ${effectiveComponentDef.id}):`,
              error
            );
            return false;
          }
        }
        return false;
      }

      // 객체 형태인 경우: { enabled: boolean, data_sources?: string | string[] }
      if (typeof blurConfig === 'object' && blurConfig !== null) {
        if (!blurConfig.enabled) {
          return false;
        }

        // data_sources가 지정된 경우 해당 데이터 소스만 체크 (isTransitioning 무시)
        // 받기 전(undefined)이거나, 앞 값을 둔 채 다시 받는 중(같은 화면 쪽 넘김·검색 — 엔진이 알림)이면 흐린다 (engine-v1.82.0).
        // 종전에는 같은 목록의 쪽 넘김·검색 동안 앞 값이 그대로라 흐림이 서지 않아 받는 중 표시가 없었다.
        if (blurConfig.data_sources) {
          const targetSources = Array.isArray(blurConfig.data_sources)
            ? blurConfig.data_sources
            : [blurConfig.data_sources];
          return targetSources.some((key: string) => dataContext[key] === undefined || refreshingSources?.has(key) === true);
        }

        // data_sources가 없으면 페이지 전환 상태 또는 모든 데이터 소스 체크
        if (isTransitioning) {
          return true;
        }

        const systemKeys = ['route', 'query', '_global', '_local', '_dataSourceErrors'];
        const dataSourceKeys = Object.keys(dataContext).filter(
          key => !systemKeys.includes(key) && !key.startsWith('_')
        );
        return dataSourceKeys.some(key => dataContext[key] === undefined);
      }

      // boolean true인 경우

      // 1. 페이지 전환 중이면 blur 적용
      if (isTransitioning) {
        return true;
      }

      // 2. 모든 데이터 소스 상태 체크
      const systemKeys = ['route', 'query', '_global', '_local', '_dataSourceErrors'];
      const dataSourceKeys = Object.keys(dataContext).filter(
        key => !systemKeys.includes(key) && !key.startsWith('_')
      );
      return dataSourceKeys.some(key => dataContext[key] === undefined);
    }, [effectiveComponentDef.blur_until_loaded, effectiveComponentDef.id, isTransitioning, refreshingSources, dataContext, extendedDataContext, bindingEngine, extractSingleBinding]);

    // DEBUG: blur 적용 시 로깅
    if (shouldApplyBlur) {
      const blurConfig = effectiveComponentDef.blur_until_loaded;
      if (typeof blurConfig === 'object' && blurConfig?.data_sources) {
        const targetSources = Array.isArray(blurConfig.data_sources)
          ? blurConfig.data_sources
          : [blurConfig.data_sources];
        const dataSourceStatus = targetSources.reduce((acc, key) => {
          acc[key] = dataContext[key] === undefined ? 'UNDEFINED' : 'LOADED';
          return acc;
        }, {} as Record<string, string>);
        // dataContext에 있는 모든 키도 출력
        const allDataContextKeys = Object.keys(dataContext).filter(k => !k.startsWith('_'));
        logger.log(`[BLUR APPLIED] Component: ${effectiveComponentDef.id}, data_sources status:`, dataSourceStatus, 'Available keys:', allDataContextKeys);
      } else {
        logger.log(`[BLUR APPLIED] Component: ${effectiveComponentDef.id}, blur_until_loaded:`, blurConfig);
      }
    }

    /**
     * blur_until_loaded 래퍼에 전달할 그리드 아이템 클래스 추출
     *
     * CSS Grid에서 col-span, row-span 등은 그리드 컨테이너의 직접 자식에만 적용됩니다.
     * blur_until_loaded가 래퍼 div를 생성하면 그리드 레이아웃이 깨지므로,
     * 그리드 아이템 관련 클래스를 래퍼로 전달합니다.
     *
     * @since engine-v1.17.6
     *
     * 중요: Rules of Hooks 준수 — 아래 early return(slot 조건) 보다 먼저 호출되어야 함.
     * 같은 컴포넌트에서 렌더 경로가 달라지더라도 hook 호출 순서/개수가 일관되어야 한다.
     */
    const getBlurWrapperClasses = useMemo(() => {
      if (!effectiveComponentDef.blur_until_loaded) {
        return { wrapperClasses: '', innerClasses: '' };
      }

      const className = resolvedProps?.className || '';
      if (!className) {
        return { wrapperClasses: '', innerClasses: '' };
      }

      // 그리드 아이템/플렉스 아이템 관련 클래스 패턴
      // - col-span-*, row-span-*: 그리드 셀 확장
      // - col-start-*, col-end-*, row-start-*, row-end-*: 그리드 위치
      // - self-*, place-self-*: 아이템 정렬
      // - order-*: 순서
      // - flex-shrink-*, flex-grow-*, flex-*: 플렉스 아이템
      // 반응형 접두사 포함: sm:, md:, lg:, xl:, 2xl:
      const gridItemPatterns = [
        /^(sm:|md:|lg:|xl:|2xl:)?(col-span-|row-span-|col-start-|col-end-|row-start-|row-end-)/,
        /^(sm:|md:|lg:|xl:|2xl:)?(self-|place-self-|order-)/,
        /^(sm:|md:|lg:|xl:|2xl:)?(flex-shrink|flex-grow|flex-\d|basis-)/,
      ];

      const classes = className.split(/\s+/).filter(Boolean);
      const wrapperClassList: string[] = [];
      const innerClassList: string[] = [];

      for (const cls of classes) {
        // 확장 접두 빌드 클래스(`ecommerce:col-span-2`)도 같은 뜻으로 판정한다 (engine-v1.94.0)
        const bare = splitExtensionClassPrefix(cls).rest;
        const isGridItemClass = gridItemPatterns.some(pattern => pattern.test(bare));
        if (isGridItemClass) {
          wrapperClassList.push(cls);
        } else {
          innerClassList.push(cls);
        }
      }

      return {
        wrapperClasses: wrapperClassList.join(' '),
        innerClasses: innerClassList.join(' '),
      };
    }, [effectiveComponentDef.blur_until_loaded, resolvedProps?.className]);

    /**
     * slot 속성이 있는 컴포넌트는 원래 위치에서 렌더링하지 않음
     *
     * SlotContext에 등록되어 SlotContainer에서 렌더링됩니다.
     * useEffect에서 이미 등록 처리가 완료되었으므로 여기서는 null 반환만 합니다.
     *
     * 중요: React Context 대신 window.__slotContextValue를 직접 확인
     * - 타이밍 이슈로 slotContext.isEnabled가 false일 수 있음
     */
    // engine-v1.81.1 (7.1.1): 전역 값은 SlotProvider 의 useLayoutEffect 가 첫 커밋 **뒤에** 열어, 첫 렌더 패스에서는
    // 슬롯 노드가 제자리(관리자·사용자 _base 의 주입 앵커 — 문서 앞)에도 그려졌다. 등록(useEffect)은 정상이라 SlotContainer 에도
    // 한 벌 — 다음 다시 그리기까지 같은 단추가 둘(Tab 순서 맨 앞 사본). SlotProvider 의 문맥 값은 첫 렌더부터 있으므로 OR 로 본다.
    // 문맥이 기본값(SlotProvider 밖·잠시 기본값)이면 종전처럼 전역 값으로만 판정한다.
    const globalSlotContextForRender = (window as any).__slotContextValue;
    if (resolvedSlotId && (globalSlotContextForRender?.isEnabled || slotContextForRender?.isEnabled)) {
      return null;
    }

    // 기본 렌더링 결과
    const renderedContent = (
      <ComponentErrorBoundary
        componentId={componentDef.id}
        componentName={componentDef.name}
        route={dataContext?.route}
        query={dataContext?.query}
      >
        {/* 그릴 내용이 없으면(`if` 거짓 등) 흐림 래퍼도 그리지 않는다 — 빈 div 가 flex 자식으로 남아
            양 끝 정렬의 값이 가운데로 밀렸다(환경설정 정보 탭 메모리·디스크, engine-v1.99.2) */}
        {effectiveComponentDef.blur_until_loaded && renderComponent != null ? (
          <div className={[
            getBlurWrapperClasses.wrapperClasses,
            shouldApplyBlur ? "opacity-50 blur-sm transition-all duration-300 pointer-events-none" : undefined
          ].filter(Boolean).join(' ') || undefined}>
            {renderComponent}
          </div>
        ) : (
          renderComponent
        )}
      </ComponentErrorBoundary>
    );

    // 외부(renderTemplate/updateTemplateData)에서 SlotProvider를 제공하므로
    // isRootRenderer에서의 추가 SlotProvider 래핑 불필요 (이중 래핑 방지)
    return renderedContent;
  }
);

DynamicRenderer.displayName = 'DynamicRenderer';

/**
 * DynamicRenderer를 전역에 노출
 *
 * SlotContainer 등 외부 컴포넌트에서 G7Core.getDynamicRenderer()로 접근할 수 있도록 합니다.
 */
if (typeof window !== 'undefined') {
  (window as any).__DynamicRenderer = DynamicRenderer;
}

export default DynamicRenderer;
