// e2e:allow 서버 검색 칸(onInputChange)의 라벨 재필터 해제 — 단위 회귀 TagInput.serverSearch.test.tsx, 라이브는 게시판 수정 > 권한 설정 > 게시판 관리자 칸 닉네임 검색 실측. 종전: 스타일 정책 강제 시 react-select(emotion) 규칙을 생성형 시트로 — 브라우저 회귀는 tests/Playwright/specs/smoke/strict-csp.spec.ts (S) 태그 입력, 단위는 TagInput.styleCsp.test.tsx. 종전: 화면 읽기 알림의 항목 이름 추출만 고침(만들기 행 label 이 요소라 「[object Object] 선택됨」) — 보이는 화면 변화 없음, 실제 react-select 경로 회귀는 TagInput.a11yCreateAnnounce.test.tsx. 종전: 편집기 선택 결함 6 수정(react-select Fragment 루트에 id/editorAttrs 미도달 → 4개 렌더분기 Div 래핑). 라이브 검증은 Chrome MCP T1~T7(에디터 추가/선택/속성편집/저장200/reload/게스트 사용자화면)로 수행, 단위 회귀는 TagInput.test.tsx editorAttrs/id passthrough describe.
import React, { useCallback, useMemo, useState, useEffect, useRef } from 'react';
import { linkAdjacentLabel } from '../../hooks/useAdjacentLabel';
import Select, { components, createFilter, MultiValue, SingleValue, ActionMeta, InputActionMeta } from 'react-select';
import CreatableSelect from 'react-select/creatable';
import { CacheProvider } from '@emotion/react';
import { Div } from '../basic/Div';
import type { EditorAttrs } from '../../types';
import { getTagInputEmotionCache } from '../../utils/adoptedEmotionCache';

/** react-select 기본 라벨 필터 — 서버 검색 칸에서 이미 고른 항목만 이것으로 거른다(baseProps.filterOption) */
const defaultFilterOption = createFilter<TagOption>();

/**
 * react-select 의 emotion 규칙을 생성형 스타일시트로 싣는 범위.
 *
 * emotion 기본 캐시는 `<style data-emotion>` 요소를 만들고, 스타일 정책(기본 `style-src-elem 'self'`, 엄격
 * `style-src 'self'; style-src-attr 'none'`)이 그 요소를 막아 목록이 문서 흐름에 펼쳐지고 화면 낭독용 안내 문구가
 * 보였다. 생성형 시트를 지원하지 않는 환경이면 감싸지 않는다(emotion 기본 캐시 — 종전과 같다).
 */
const EmotionScope: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const cache = getTagInputEmotionCache();
  return cache ? <CacheProvider value={cache}>{children}</CacheProvider> : <>{children}</>;
};

// G7Core.t() 번역 함수 참조 — 화면 읽기 안내문·태그 지우기 버튼 이름을 화면 언어로 낸다
const t = (key: string, params?: Record<string, string | number>) =>
  (window as any).G7Core?.t?.(key, params) ?? key;

// 번역이 없으면(키가 그대로 돌아오면) 대체 문구를 쓴다
const tOr = (key: string, fallback: string): string => {
  const translated = (window as any).G7Core?.t?.(key);
  return typeof translated === 'string' && translated !== key ? translated : fallback;
};

// 「새로 만들기」 줄 문장의 값 자리 표식 — 번역 결과를 이 자리에서 쪼개 값만 굵게 그린다
const CREATE_VALUE_SLOT = '\u0000';

/**
 * 「새로 만들기」 줄 문장을 값 앞, 뒤 두 조각으로 나눈다.
 *
 * 문장 키 `common.tag_input.create_label` 은 값 자리(`{{value}}`)를 받는다 — 언어마다 어순이 달라(영어 「Add foo」,
 * 한국어 「foo 추가」, 일본어 「fooを追加」) 값 뒤에 접미사를 붙이면 영어가 「foo add」 가 된다. 번역이 없거나 값 자리가
 * 없으면 영어 「Add {값}」.
 *
 * @returns [값 앞 글자, 값 뒤 글자]
 */
const createLabelParts = (): [string, string] => {
  const translated = (window as any).G7Core?.t?.('common.tag_input.create_label', { value: CREATE_VALUE_SLOT });
  const sentence =
    typeof translated === 'string' && translated.includes(CREATE_VALUE_SLOT) ? translated : `Add ${CREATE_VALUE_SLOT}`;
  const [before, after = ''] = sentence.split(CREATE_VALUE_SLOT);

  return [before, after];
};

/**
 * 안내문에 넣을 항목 이름 — 새 값 만들기 행의 label 은 화면용 요소(createLabelFormatter 의 <span>)라 react-select 가
 * 그대로 넘기면 문자열 자리에서 「[object Object]」 로 읽혔다(본문 콘텐츠 「운영자 추가 태그」 실측). 만들기 행은
 * 친 값(value)으로, 그 밖에 문자열이 아닌 label 도 value 로 읽는다.
 */
const announceLabel = (label: unknown, option?: any): string => {
  if (option?.__isNew__) return String(option.value ?? '');
  if (typeof label === 'string' || typeof label === 'number') return String(label);
  return option?.value !== undefined && option?.value !== null ? String(option.value) : '';
};

/** 알림 대상 항목 — react-select 와 같은 순서(지운 값 → 고른 옵션 → 하나만 고르는 칸의 값). */
const announcedOption = (props: any): any =>
  props.removedValue ?? props.option ?? (Array.isArray(props.value) ? undefined : props.value);

/**
 * react-select 라이브 영역 안내문(기본값은 영어 고정)을 템플릿 다국어 키로 바꾼다.
 *
 * 라이브 실측: ko 화면에서도 「1 result available…」 「option X, selected.」 가 읽혔다.
 * 문구 키는 `common.tag_input.*` (ko·en + 번들 ja 언어팩).
 */
const ariaLiveMessages = {
  guidance: (props: any): string => {
    switch (props.context) {
      case 'menu':
        return t('common.tag_input.guidance_menu');
      case 'input':
        if (!props.isInitialFocus) return '';
        return [
          t('common.tag_input.guidance_input', { label: props['aria-label'] || t('common.tag_input.default_label') }),
          props.isMulti ? t('common.tag_input.guidance_input_multi') : '',
        ].filter(Boolean).join(', ');
      case 'value':
        return t('common.tag_input.guidance_value');
      default:
        return '';
    }
  },
  onChange: (props: any): string => {
    const label = announceLabel(props.label, announcedOption(props));
    switch (props.action) {
      case 'deselect-option':
      case 'pop-value':
      case 'remove-value':
        return t('common.tag_input.deselected', { label });
      case 'clear':
        return t('common.tag_input.cleared');
      case 'initial-input-focus':
        return t('common.tag_input.selected', { label: (props.labels ?? []).map((item: unknown) => announceLabel(item)).filter(Boolean).join(', ') });
      case 'select-option':
        return props.isDisabled ? t('common.tag_input.disabled_option', { label }) : t('common.tag_input.selected', { label });
      default:
        return '';
    }
  },
  onFocus: (props: any): string => {
    const { context, focused, options, selectValue } = props;
    const label = announceLabel(props.label, focused);
    if (context === 'value' && selectValue) {
      return t('common.tag_input.focus_value', { label, index: selectValue.indexOf(focused) + 1, total: selectValue.length });
    }
    if (context === 'menu' && props.isAppleDevice) {
      const state = `${props.isSelected ? t('common.tag_input.state_selected') : ''}${props.isDisabled ? t('common.tag_input.state_disabled') : ''}`;
      return t('common.tag_input.focus_option', { label, state, index: (options ?? []).indexOf(focused) + 1, total: (options ?? []).length });
    }
    return '';
  },
  onFilter: (props: any): string =>
    props.inputValue
      ? t('common.tag_input.filtered', { term: props.inputValue, results: props.resultsMessage })
      : props.resultsMessage,
};

/**
 * 여러 개를 새로 만드는 칸의 안내문 — 이미 붙은 행을 다시 골라도 태그를 그대로 두므로(handleMultiChange), react-select 가
 * 그 고르기를 「해제」(deselect-option)로 알리는 대신 「선택됨」 으로 읽는다. 실제로 태그가 남아 있다.
 */
const createMultiAriaLiveMessages = {
  ...ariaLiveMessages,
  onChange: (props: any): string =>
    props.action === 'deselect-option'
      ? t('common.tag_input.selected', { label: announceLabel(props.label, announcedOption(props)) })
      : ariaLiveMessages.onChange(props),
};

/** 검색 결과 수 안내(react-select 기본값 「N results available」). */
const screenReaderStatus = ({ count }: { count: number }): string => t('common.tag_input.results', { count });

/** 태그 지우기 버튼 — react-select 가 붙이는 영어 이름(「Remove X」)을 화면 언어 이름으로 바꾼다. */
const LocalizedMultiValueRemove = (props: any) => (
  <components.MultiValueRemove
    {...props}
    innerProps={{ ...props.innerProps, 'aria-label': t('common.tag_input.remove', { label: props.data?.label ?? '' }) }}
  />
);

export interface TagOption {
  value: string | number;
  label: string;
  count?: number;
  isDisabled?: boolean;
  /** 그룹명 (드롭다운에서 그룹 헤더로 표시) */
  group?: string;
  /** 상세 설명 (옵션 아래에 작은 글씨로 표시) */
  description?: string;
  /**
   * 이 선택지의 색 — 드롭다운 행 이름 글자색과 고른 태그(칩) 색에 함께 쓴다. 없으면 종전대로(행은 기본 글자색,
   * 칩은 tagVariants → defaultVariant). tagVariants 에 같은 값이 있으면 칩은 tagVariants 가 우선한다.
   * 예: 결제수단 필터의 켜진 수단 blue·꺼진 수단 gray.
   */
  variant?: TagVariant;
}

export interface GroupedOption {
  label: string;
  options: TagOption[];
}

export type TagVariant = 'blue' | 'green' | 'amber' | 'red' | 'purple' | 'gray';

export interface TagInputProps {
  /** 선택된 값 (멀티: 배열, 싱글: 단일 값 또는 배열) */
  value: (string | number)[] | string | number | null;
  /** 선택 가능한 옵션 목록 */
  options?: TagOption[];
  /** 값 변경 콜백 (이벤트 객체 또는 배열) */
  onChange: ((event: any) => void) | ((values: (string | number)[] | string | number | null) => void);
  /** 새 항목 추가 가능 여부 */
  creatable?: boolean;
  /** 입력창 placeholder */
  placeholder?: string;
  /** 검색 결과 없을 때 메시지 */
  noOptionsMessage?: string;
  /** 새 항목 추가 라벨 (문자열 또는 생성 함수) */
  formatCreateLabel?: string | ((inputValue: string) => string);
  /** 새 항목 추가 접미사 — 넘기면 값 뒤에 붙인다. 생략하면 화면 언어의 문장 `common.tag_input.create_label`(값 자리 `{{value}}`) */
  createLabelSuffix?: string;
  /** 최대 선택 개수 (멀티 모드에서만 유효) */
  maxItems?: number;
  /** 비활성화 여부 (boolean 또는 문자열 "true"/"false") */
  disabled?: boolean | string;
  /** 삭제 전 확인 콜백 (true: 허용, string: 불가 + 메시지) */
  onBeforeRemove?: (option: TagOption) => boolean | string;
  /** 새 옵션 생성 시 콜백 */
  onCreateOption?: (inputValue: string) => void;
  /** 추가 className */
  className?: string;
  /** 태그 값별 variant 맵핑 */
  tagVariants?: Record<string | number, TagVariant>;
  /** 기본 variant (지정되지 않은 태그) */
  defaultVariant?: TagVariant;
  /** 폼 필드 이름 (템플릿 엔진용) */
  name?: string;
  /** 다중 선택 여부 (기본값: true) */
  isMulti?: boolean;
  /** 선택 해제 가능 여부 (싱글 모드에서 유효, 기본값: true) */
  isClearable?: boolean;
  /** 검색 가능 여부 (기본값: true) */
  isSearchable?: boolean;
  /** 태그 구분자 배열 (creatable 모드에서 입력 시 자동 분리, 기본값: [',']) */
  delimiters?: string[];
  /** 붙여넣기 시 자동 분리 여부 (기본값: true) */
  splitOnPaste?: boolean;
  /** 검색 입력 변경 콜백 (비동기 검색용, 매 키 입력 시 호출) */
  onInputChange?: (event: any) => void;
  /**
   * 지금 `options` 의 (고르지 않은) 후보가 어느 검색어의 결과인지 — 서버 검색 칸(`onInputChange`)이 함께 준다.
   * 주면 입력칸의 검색어와 같은 검색어의 결과만 보이고, 그 결과가 아직 없으면 「받는 중」으로 보인다.
   * 아직 검색한 적이 없거나 결과를 비웠으면 빈 문자열을 준다. 주지 않으면 종전처럼 선택지가 바뀔 때까지 라벨로 거른다.
   */
  searchResultsFor?: string;
  /** 요소 ID (레이아웃 편집기 elemId / DOM id) */
  id?: string;
  /** 레이아웃 편집기 주입 속성 (data-editor-* 등 — 편집 모드 선택용) */
  editorAttrs?: EditorAttrs;
  /** 입력칸 접근 가능한 이름 — 있으면 곁 라벨을 잇지 않는다 */
  'aria-label'?: string;
  /** 입력칸 이름이 될 요소 id — 있으면 곁 라벨을 잇지 않는다 */
  'aria-labelledby'?: string;
  /** 시험 식별자 — 바깥 상자에 그대로 단다(레이아웃의 `data-testid` 가 DOM 에 닿지 않던 것을 고침) */
  'data-testid'?: string;
}

// Tailwind 스타일 클래스 상수
const STYLES = {
  control: 'input-tag',
  valueContainer: 'gap-1 flex flex-wrap',
  multiValue: {
    blue: 'bg-blue-100 dark:bg-blue-900/20 rounded px-1.5 py-0.5 flex items-center gap-1',
    green: 'bg-green-100 dark:bg-green-900/20 rounded px-1.5 py-0.5 flex items-center gap-1',
    amber: 'bg-amber-100 dark:bg-amber-900/20 rounded px-1.5 py-0.5 flex items-center gap-1',
    red: 'bg-red-100 dark:bg-red-900/20 rounded px-1.5 py-0.5 flex items-center gap-1',
    purple: 'bg-purple-100 dark:bg-purple-900/20 rounded px-1.5 py-0.5 flex items-center gap-1',
    gray: 'bg-gray-100 dark:bg-gray-700/50 rounded px-1.5 py-0.5 flex items-center gap-1',
  },
  // ←·→ 로 고른 태그 표시 — Backspace·Delete 가 지울 태그다. unstyled 라 react-select 기본 표시가 없어, 키보드로
  // 태그를 지우는 사람이 무엇이 지워질지 볼 수 없었다(× 단추는 포인터용이라 키보드 지우기는 이 길뿐이다)
  multiValueFocused: 'ring-2 ring-blue-600 dark:ring-blue-400',
  multiValueLabel: {
    blue: 'text-blue-700 dark:text-blue-300 text-xs',
    green: 'text-green-700 dark:text-green-300 text-xs font-semibold',
    amber: 'text-amber-700 dark:text-amber-300 text-xs font-semibold',
    red: 'text-red-700 dark:text-red-300 text-xs font-semibold',
    purple: 'text-purple-700 dark:text-purple-300 text-xs font-semibold',
    gray: 'text-gray-700 dark:text-gray-300 text-xs',
  },
  multiValueRemove: {
    blue: 'text-blue-700 dark:text-blue-300 hover:bg-red-100 dark:hover:bg-red-900/30 hover:text-red-700 dark:hover:text-red-400 rounded px-1',
    green: 'text-green-700 dark:text-green-300 hover:bg-red-100 dark:hover:bg-red-900/30 hover:text-red-700 dark:hover:text-red-400 rounded px-1',
    amber: 'text-amber-700 dark:text-amber-300 hover:bg-red-100 dark:hover:bg-red-900/30 hover:text-red-700 dark:hover:text-red-400 rounded px-1',
    red: 'text-red-700 dark:text-red-300 hover:bg-red-100 dark:hover:bg-red-900/30 hover:text-red-700 dark:hover:text-red-400 rounded px-1',
    purple: 'text-purple-700 dark:text-purple-300 hover:bg-red-100 dark:hover:bg-red-900/30 hover:text-red-700 dark:hover:text-red-400 rounded px-1',
    gray: 'text-gray-700 dark:text-gray-300 hover:bg-red-100 dark:hover:bg-red-900/30 hover:text-red-700 dark:hover:text-red-400 rounded px-1',
  },
  input: 'text-gray-900 dark:text-white text-sm',
  placeholder: 'text-gray-600 dark:text-gray-300 text-sm',
  menu: 'mt-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg',
  menuList: 'py-1',
  option: {
    base: 'px-3 py-2 cursor-pointer text-gray-900 dark:text-white text-[13px]',
    selected: 'bg-blue-100 dark:bg-blue-900/20',
    focused: 'bg-gray-100 dark:bg-gray-700',
    default: 'bg-white dark:bg-gray-800',
  },
  // 선택지에 variant 를 준 행의 이름 글자색 — 칩 글자색(multiValueLabel)과 같은 색조라 메뉴와 칩이 같은 뜻으로 읽힌다.
  // gray 는 흰 바탕·포커스 바탕(gray-100) 위에서도 4.5:1 이상인 600 을 쓴다.
  optionLabel: {
    blue: 'text-blue-700 dark:text-blue-300',
    green: 'text-green-700 dark:text-green-300',
    amber: 'text-amber-700 dark:text-amber-300',
    red: 'text-red-700 dark:text-red-300',
    purple: 'text-purple-700 dark:text-purple-300',
    gray: 'text-gray-600 dark:text-gray-400',
  },
  noOptionsMessage: 'px-3 py-2 text-muted text-[13px]',
  checkbox: {
    base: 'w-4 h-4 rounded border flex items-center justify-center text-white text-[10px] shrink-0',
    selected: 'bg-blue-500 border-blue-500',
    unselected: 'border-gray-400 dark:border-gray-500',
  },
} as const;

// 옵션 컴포넌트 (체크박스 스타일 + description 지원)
const CustomOption = (props: any) => {
  const { data, isSelected } = props;
  return (
    <components.Option {...props}>
      <div className="flex items-center gap-2">
        <span className={`${STYLES.checkbox.base} ${isSelected ? STYLES.checkbox.selected : STYLES.checkbox.unselected}`}>
          {isSelected ? '✓' : ''}
        </span>
        <div className="flex-1 min-w-0">
          <div className="flex items-center gap-1">
            <span className={data.variant && STYLES.optionLabel[data.variant as TagVariant] ? `text-[13px] ${STYLES.optionLabel[data.variant as TagVariant]}` : 'text-[13px]'}>{data.label}</span>
            {data.count !== undefined && data.count > 0 && (
              <span className="text-muted text-[10px]">({data.count})</span>
            )}
          </div>
          {data.description && (
            <p className="text-xs text-muted truncate">{data.description}</p>
          )}
        </div>
      </div>
    </components.Option>
  );
};

// 그룹 헤더 컴포넌트
const GroupHeading = (props: any) => {
  return (
    <components.GroupHeading {...props}>
      <div className="px-3 py-1.5 text-xs font-medium text-muted bg-gray-50 dark:bg-gray-800/50 border-b border-gray-200 dark:border-gray-700">
        {props.data.label}
      </div>
    </components.GroupHeading>
  );
};

// 다중 값 라벨 컴포넌트 (count 표시)
const CustomMultiValueLabel = (props: any) => {
  const { data } = props;
  return (
    <components.MultiValueLabel {...props}>
      <span>{data.label}</span>
      {data.count !== undefined && data.count > 0 && (
        <span className="text-xs opacity-60 ml-1">({data.count})</span>
      )}
    </components.MultiValueLabel>
  );
};

/**
 * 태그 입력 컴포넌트
 *
 * 다중 선택이 가능한 태그 입력 컴포넌트입니다.
 * isMulti=false로 설정하면 단일 선택 모드로 동작합니다.
 * creatable 모드에서는 새 항목 추가가 가능합니다.
 */
export const TagInput: React.FC<TagInputProps> = ({
  value: valueProp,
  options = [],
  onChange,
  creatable = false,
  placeholder: placeholderProp,
  noOptionsMessage: noOptionsMessageProp,
  formatCreateLabel,
  createLabelSuffix: createLabelSuffixProp,
  maxItems,
  disabled: disabledProp = false,
  onBeforeRemove,
  onCreateOption,
  className = '',
  tagVariants,
  defaultVariant = 'blue',
  name,
  isMulti = true,
  isClearable = true,
  isSearchable = true,
  delimiters = [','],
  splitOnPaste = true,
  onInputChange: onInputChangeProp,
  searchResultsFor,
  id,
  editorAttrs,
  'aria-label': ariaLabel,
  'aria-labelledby': ariaLabelledBy,
  'data-testid': testId,
}) => {
  // disabled prop을 boolean으로 정규화 (문자열 "true"/"false" 처리)
  const disabled = disabledProp === true || disabledProp === 'true';

  // 레이아웃이 안내 문구를 줬는지는 아래 빈 메뉴 판정이 본다 — 그래서 기본값을 구조 분해에 두지 않는다
  // 기본 문구는 화면 언어로 — 종전 한국어 고정 문구(「검색 또는 입력...」 등)는 영어, 일본어 화면에서도 한국어로 보였다
  // 번역이 없거나 엔진 밖(단위 테스트)이면 영어 대체 문구를 쓴다(컴포넌트 기본값은 영어 — data-binding-i18n.md)
  const placeholder = placeholderProp ?? tOr('common.tag_input.placeholder', 'Search or type...');
  const noOptionsMessage = noOptionsMessageProp ?? tOr('common.tag_input.no_options', 'No results found');
  const loadingMessage = tOr('common.loading', 'Loading...');

  // valueProp을 내부 배열 형태로 정규화
  // 빈 문자열·공백만 있는 항목은 태그가 아니다 — 폼 자동 바인딩은 상태 값이 null·undefined 인 칸에 '' 를 넘기므로
  // 그대로 감싸면 내용 없는 태그가 그려지고(상품 SEO 키워드가 null 인 상품), 그 칸에 태그를 더하면 저장 배열에 '' 가 섞였다.
  // 단, '' 가 실제 옵션 값이면(단일 선택의 「전체」 등) 고른 값으로 둔다.
  const normalizeValue = useCallback((val: typeof valueProp): (string | number)[] => {
    if (val === null || val === undefined) return [];
    const list = Array.isArray(val) ? val : [val];
    return list.filter((v) => typeof v !== 'string' || v.trim() !== '' || options.some((opt) => opt.value === v));
  }, [options]);

  // 내부 상태로 관리 (비제어 컴포넌트 패턴)
  const [value, setValue] = useState<(string | number)[]>(() => normalizeValue(valueProp));

  // 입력값 상태 (구분자 감지를 위한 제어 컴포넌트)
  const [inputValue, setInputValue] = useState('');

  // 서버 검색 칸(onInputChange) — 검색어를 바꾼 뒤 새 선택지가 오기 전까지는 «이전 검색의 결과»가 남아 있다.
  // 응답이 2~3초 걸리는 서버에서 그 사이 이전 결과를 그대로 보이면 지금 검색어와 무관한 사람을 고를 수 있으므로,
  // 새 선택지가 올 때까지만 종전처럼 라벨로 거른다(baseProps.filterOption). 같은 결과가 다시 와 선택지 참조가
  // 안 바뀌어도 라벨 필터로 남을 뿐이라 종전 동작보다 나빠지지 않는다.
  const [awaitingSearchResults, setAwaitingSearchResults] = useState(false);
  const optionsSeenRef = useRef(options);
  useEffect(() => {
    if (optionsSeenRef.current !== options) {
      optionsSeenRef.current = options;
      setAwaitingSearchResults(false);
    }
  }, [options]);

  // 메뉴 열림 여부 — 이 부품이 쥔다(menuIsOpen 제어). react-select 가 열고 닫을 때 콜백으로 맞추고,
  // 새 태그를 만든 뒤에는 이 부품이 닫는다(handleCreate 주석). ref 는 Enter 를 react-select 에 맡길지
  // 정하는 키 처리기가 같은 틱에 읽는다.
  const [menuIsOpen, setMenuIsOpen] = useState(false);
  const menuOpenRef = useRef(false);
  const handleMenuOpen = useCallback(() => {
    menuOpenRef.current = true;
    setMenuIsOpen(true);
  }, []);
  const handleMenuClose = useCallback(() => {
    menuOpenRef.current = false;
    setMenuIsOpen(false);
  }, []);

  // 이전 valueProp 값을 추적하여 실제 값 변경만 감지
  const prevValueRef = useRef<(string | number)[] | undefined>(undefined);

  // props 변경 시 내부 상태 동기화 (배열 내용 변경만 감지)
  useEffect(() => {
    // 배열 내용 비교 헬퍼 함수
    const arraysEqual = (a: (string | number)[] | undefined, b: (string | number)[] | undefined): boolean => {
      if (!a && !b) return true;
      if (!a || !b) return false;
      if (a.length !== b.length) return false;
      return a.every((val, idx) => val === b[idx]);
    };

    const normalizedValue = normalizeValue(valueProp);
    // 실제 값이 변경된 경우에만 상태 업데이트
    if (!arraysEqual(normalizedValue, prevValueRef.current)) {
      setValue(normalizedValue);
      prevValueRef.current = normalizedValue;
    }
  }, [valueProp, normalizeValue]);

  // formatCreateLabel을 함수로 정규화
  const createLabelFormatter = useMemo(() => {
    // 함수가 제공된 경우
    if (formatCreateLabel) {
      if (typeof formatCreateLabel === 'string') {
        return (inputValue: string) => `${formatCreateLabel} "${inputValue}"`;
      }
      return formatCreateLabel;
    }

    // 접미사를 넘겼으면 종전처럼 값 뒤에 붙인다
    if (createLabelSuffixProp !== undefined) {
      return (inputValue: string) => (
        <span className="text-[13px]">
          <strong>{inputValue}</strong> {createLabelSuffixProp}
        </span>
      );
    }

    // 기본 동작: 값 자리를 받는 화면 언어 문장(어순은 언어 파일이 정한다)
    const [before, after] = createLabelParts();
    return (inputValue: string) => (
      <span className="text-[13px]">
        {before}
        <strong>{inputValue}</strong>
        {after}
      </span>
    );
  }, [formatCreateLabel, createLabelSuffixProp]);

  // 서버 검색 칸이 결과의 검색어(searchResultsFor)를 함께 주면 검색어별로 결과를 기억해 두고, 입력칸의 검색어와
  // 같은 검색어의 결과만 선택지로 쓴다. 선택지 배열의 참조가 바뀐 것만으로는 「새 결과 도착」을 알 수 없다 —
  // 요청이 시작될 때 부모가 다시 그려지면 내용이 같은 새 배열이 오고(그 순간 이전 결과가 다시 보였다), 같은 결과가
  // 다시 오면 내용이 그대로다. 검색어별로 기억하므로 앞 검색어의 응답이 늦게 와도 지금 검색어의 결과를 덮지 않는다.
  const termSearch = !!onInputChangeProp && typeof searchResultsFor === 'string';
  const searchResultsRef = useRef<Map<string, TagOption[]>>(new Map());
  if (termSearch && searchResultsFor !== '') {
    const cache = searchResultsRef.current;
    cache.delete(searchResultsFor);
    cache.set(searchResultsFor, options.filter((opt) => !value.includes(opt.value)));
    // 한 칸에서 친 검색어 수만큼만 쌓인다 — 오래된 것부터 버린다
    if (cache.size > 30) cache.delete(cache.keys().next().value as string);
  }
  const currentSearchResults = termSearch ? searchResultsRef.current.get(inputValue) : undefined;
  // 받는 중 — 검색어를 쳤고(공백만이면 요청하지 않는다) 그 검색어의 결과가 아직 없다
  const searchPending = termSearch && inputValue.trim() !== '' && currentSearchResults === undefined;
  const menuOptions = useMemo(() => {
    if (!termSearch) return options;
    const chosen = options.filter((opt) => value.includes(opt.value));
    const chosenValues = new Set(chosen.map((opt) => opt.value));

    return [...chosen, ...(currentSearchResults ?? []).filter((opt) => !chosenValues.has(opt.value))];
  }, [termSearch, options, value, currentSearchResults]);

  // 선택된 값들을 TagOption 배열로 변환
  const selectedOptions = useMemo(() => {
    if (!value || !Array.isArray(value)) return [];

    return value
      .map((v) => {
        const existingOption = options.find((opt) => opt.value === v);
        return existingOption || { value: v, label: String(v) };
      })
      .filter((opt): opt is TagOption => opt !== undefined);
  }, [value, options]);

  // 드롭다운에 표시할 전체 옵션 (선택된 값 포함, 그룹 지원)
  // 여러 개를 새로 만드는 칸은 직접 친 태그(옵션 목록에 없는 값)를 메뉴 행으로 되풀이하지 않는다. 그 행은 이미
  // 칸에 태그로 보이는 값이고, 다시 고르면 react-select 가 해제한다. 칸에 포커스만 줘도 메뉴가 이 행들을 펼쳐
  // 아래 칸을 덮었고, 아래 칸을 누르려던 클릭이 행에 닿아 기존 태그가 지워졌다(IP 규칙 편집 창). 레이아웃이 준
  // 제안 옵션은 체크 표시와 함께 그대로 둔다(체크된 제안 행을 다시 골라도 태그는 남는다 — handleMultiChange).
  const allOptions = useMemo(() => {
    const existingValues = new Set(menuOptions.map(opt => opt.value));
    const additionalOptions: TagOption[] = value && !(creatable && isMulti)
      ? value
          .filter(v => !existingValues.has(v))
          .map(v => ({ value: v, label: String(v) }))
      : [];

    const mergedOptions: TagOption[] = [...menuOptions, ...additionalOptions];

    // 그룹이 있는 옵션이 하나라도 있으면 그룹화
    const hasGroups = mergedOptions.some(opt => opt.group);
    if (!hasGroups) {
      return mergedOptions;
    }

    // 그룹별로 옵션 분류
    const groupMap = new Map<string, TagOption[]>();
    const ungroupedOptions: TagOption[] = [];

    mergedOptions.forEach(opt => {
      if (opt.group) {
        const groupOptions = groupMap.get(opt.group) || [];
        groupOptions.push(opt);
        groupMap.set(opt.group, groupOptions);
      } else {
        ungroupedOptions.push(opt);
      }
    });

    // 그룹화된 옵션 배열 생성
    const groupedOptions: GroupedOption[] = [];
    groupMap.forEach((groupOptions, groupLabel) => {
      groupedOptions.push({
        label: groupLabel,
        options: groupOptions,
      });
    });

    // 그룹이 없는 옵션이 있으면 별도 그룹으로 추가
    if (ungroupedOptions.length > 0) {
      groupedOptions.push({
        label: '',
        options: ungroupedOptions,
      });
    }

    return groupedOptions;
  }, [menuOptions, value, creatable, isMulti]);

  // 여러 개를 새로 만드는 칸에 제안 옵션도, 레이아웃이 준 안내 문구도 없으면 빈 입력일 때 메뉴에 보일 것이 없다.
  // 그대로 열면 「검색 결과가 없습니다」 한 줄이 아래 칸을 덮고, 화면에 메뉴가 없는데 칸은 「펼쳐짐」 으로 읽혀
  // 창의 Esc 를 가로챈다. 이때는 열지 않고, 글자를 치면 「… 추가」 항목과 함께 연다.
  const hideBlankMenu = creatable && isMulti && options.length === 0 && noOptionsMessageProp === undefined;
  const menuShown = menuIsOpen && !(hideBlankMenu && inputValue === '');

  // 템플릿 엔진용 가짜 이벤트 생성 헬퍼
  const createFakeEvent = useCallback((outputValue: (string | number)[] | string | number | null) => ({
    target: { value: outputValue },
    currentTarget: { value: outputValue },
    preventDefault: () => {}, // ActionDispatcher의 isStandardEvent 체크를 통과하기 위해 필요
    stopPropagation: () => {},
  } as any), []);

  // 구분자로 입력값 분리 함수
  const splitByDelimiters = useCallback((input: string): string[] => {
    if (!delimiters?.length) return [input.trim()].filter(Boolean);
    // 구분자를 정규식 패턴으로 변환 (특수문자 이스케이프)
    const escapedDelimiters = delimiters.map(d => d.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    const pattern = new RegExp(`[${escapedDelimiters.join('')}]`);
    return input.split(pattern).map(s => s.trim()).filter(Boolean);
  }, [delimiters]);

  // 입력 변경 핸들러 - 구분자 감지 시 태그 생성 + 외부 onInputChange 콜백
  const handleInputChange = useCallback((newValue: string, actionMeta: InputActionMeta) => {
    if (actionMeta.action !== 'input-change') {
      setInputValue(newValue);
      return;
    }

    // 외부 onInputChange 콜백 호출 (비동기 검색용)
    if (onInputChangeProp) {
      setAwaitingSearchResults(true);
      onInputChangeProp(createFakeEvent(newValue));
    }

    // 구분자 포함 여부 확인
    const hasDelimiter = delimiters?.some(d => newValue.includes(d));
    if (!hasDelimiter || !creatable || !isMulti) {
      setInputValue(newValue);
      return;
    }

    // 구분자로 분리하여 태그 생성
    const parts = splitByDelimiters(newValue);
    const newTags = parts.filter(p => p && !value.includes(p));

    if (newTags.length > 0) {
      // 최대 개수 제한 확인
      const availableSlots = maxItems ? maxItems - value.length : Infinity;
      const tagsToAdd = newTags.slice(0, availableSlots);

      if (tagsToAdd.length > 0) {
        const newValues = [...value, ...tagsToAdd];
        setValue(newValues);
        onChange(createFakeEvent(newValues));
      }
    }
    setInputValue('');
    // 구분자로 만든 뒤에도 메뉴를 닫는다(handleCreate 주석 참조)
    handleMenuClose();
  }, [delimiters, creatable, isMulti, splitByDelimiters, value, maxItems, onChange, createFakeEvent, onInputChangeProp, handleMenuClose]);

  // 붙여넣기 핸들러
  const handlePaste = useCallback((e: React.ClipboardEvent) => {
    if (!splitOnPaste || !creatable || !isMulti) return;

    const pastedText = e.clipboardData.getData('text');
    const parts = splitByDelimiters(pastedText);

    // 여러 항목이 있을 때만 처리 (단일 항목은 기본 동작)
    if (parts.length <= 1) return;

    e.preventDefault();
    const newTags = parts.filter(p => p && !value.includes(p));

    if (newTags.length > 0) {
      // 최대 개수 제한 확인
      const availableSlots = maxItems ? maxItems - value.length : Infinity;
      const tagsToAdd = newTags.slice(0, availableSlots);

      if (tagsToAdd.length > 0) {
        const newValues = [...value, ...tagsToAdd];
        setValue(newValues);
        onChange(createFakeEvent(newValues));
        // 붙여넣어 만든 뒤에도 메뉴를 닫는다(handleCreate 주석 참조). 먼저 쳐 둔 글자가 남아 있으면 그 글자의
        // 「… 추가」 항목이 메뉴에 있어야 Enter 로 만들 수 있으므로 열어 둔다.
        if (!inputValue) handleMenuClose();
      }
    }
  }, [splitOnPaste, creatable, isMulti, splitByDelimiters, value, maxItems, onChange, createFakeEvent, inputValue, handleMenuClose]);

  // 변경 핸들러 (멀티 모드)
  const handleMultiChange = useCallback(
    (newValue: MultiValue<TagOption>, actionMeta: ActionMeta<TagOption>) => {
      // 삭제 작업 시 onBeforeRemove 검증
      if ((actionMeta.action === 'remove-value' || actionMeta.action === 'pop-value') && actionMeta.removedValue && onBeforeRemove) {
        const result = onBeforeRemove(actionMeta.removedValue);
        if (result !== true) {
          const message = typeof result === 'string' ? result : `"${actionMeta.removedValue.label}"은(는) 제거할 수 없습니다.`;
          alert(message);
          return;
        }
      }

      // 여러 개를 새로 만드는 칸에서 이미 붙은 행(✓)을 다시 고르면 react-select 는 그 태그를 해제한다(deselect-option).
      // 마우스·화살표+Enter·친 글자에 맞은 행 Enter 어느 길이든 사용자가 고른 것이 사라지므로 그대로 둔다(이미 있으면 그대로).
      // 태그를 빼는 길은 태그의 × 와 ←·→ 뒤 Backspace·Delete 다. 고르기 전용 칸은 체크 목록이라 다시 고르면 해제(종전).
      if (creatable && actionMeta.action === 'deselect-option') return;

      // 최대 개수 제한
      if (maxItems && newValue.length > maxItems) return;

      const newValues = newValue.map((opt) => opt.value);
      setValue(newValues);
      onChange(createFakeEvent(newValues));
    },
    [onChange, onBeforeRemove, maxItems, createFakeEvent, creatable]
  );

  // 변경 핸들러 (싱글 모드)
  const handleSingleChange = useCallback(
    (newValue: SingleValue<TagOption>, actionMeta: ActionMeta<TagOption>) => {
      // 삭제 작업 시 onBeforeRemove 검증
      if (actionMeta.action === 'clear' && value.length > 0 && onBeforeRemove) {
        const currentOption = options.find(opt => opt.value === value[0]) || { value: value[0], label: String(value[0]) };
        const result = onBeforeRemove(currentOption);
        if (result !== true) {
          const message = typeof result === 'string' ? result : `"${currentOption.label}"은(는) 제거할 수 없습니다.`;
          alert(message);
          return;
        }
      }

      const outputValue = newValue ? newValue.value : null;
      const internalValue = newValue ? [newValue.value] : [];
      setValue(internalValue);
      onChange(createFakeEvent(outputValue));
    },
    [onChange, onBeforeRemove, value, options, createFakeEvent]
  );

  // 새 옵션 생성 핸들러
  const handleCreate = useCallback(
    (inputValue: string) => {
      if (onCreateOption) onCreateOption(inputValue);

      const newValues = [...(value || []), inputValue];
      setValue(newValues);
      onChange(createFakeEvent(newValues));
      // 만든 뒤 메뉴를 닫는다 — 여러 개 고르는 칸은 고른 뒤 메뉴를 열어 두는데(closeMenuOnSelect=false),
      // 새 값 만들기도 같은 「고르기」 경로라 메뉴가 남았다. 입력이 비면 메뉴는 붙은 태그 전부를 펼쳐 아래 칸을
      // 덮고 클릭을 가로챘다(IP 규칙 편집 창의 메모 칸 실측). 다음 값을 치면 react-select 가 다시 연다.
      handleMenuClose();
    },
    [onChange, onCreateOption, value, createFakeEvent, handleMenuClose]
  );

  // 새 옵션 유효성 검사 (중복 방지)
  const isValidNewOption = useCallback(
    (inputValue: string) => {
      if (!inputValue || !inputValue.trim()) return false;
      return !value?.includes(inputValue.trim());
    },
    [value]
  );

  // 곁 라벨을 입력칸 이름으로 잇는다 — 라벨과 형제로 놓여 이름 없는 combobox 로 읽혔다(7.1.0 실측)
  const rootRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    // 레이아웃이 이름을 줬으면 그것이 이름이다 — 종전에는 aria-label 을 받지 않아 레이아웃이 줘도 버려졌다
    if (ariaLabel || ariaLabelledBy) return;
    // react-select 입력칸은 여러 겹 안쪽이라 라벨 탐색은 이 부품의 루트에서 시작한다
    linkAdjacentLabel(rootRef.current?.querySelector<HTMLInputElement>('input:not([type="hidden"])') ?? null, false, rootRef.current);
  });

  // Enter/Tab 키 처리 (태그 생성 또는 잘못된 동작 방지)
  const handleKeyDown = useCallback(
    (event: React.KeyboardEvent<HTMLDivElement>) => {
      const currentInput = inputValue.trim();

      // Tab 키: 현재 입력값으로 태그 생성 (creatable 모드)
      if (event.key === 'Tab' && creatable && isMulti && currentInput) {
        if (!value.includes(currentInput)) {
          // 최대 개수 제한 확인
          if (!maxItems || value.length < maxItems) {
            event.preventDefault();
            const newValues = [...value, currentInput];
            setValue(newValues);
            onChange(createFakeEvent(newValues));
            setInputValue('');
            // Tab 기본 동작을 막아 포커스가 칸에 남으므로 메뉴도 남는다 — 만든 뒤 닫는다(handleCreate 주석 참조)
            handleMenuClose();
          }
        } else {
          // 중복 시 입력만 초기화
          event.preventDefault();
          setInputValue('');
        }
        return;
      }

      // Enter 키:
      // 1) 친 값이 이미 태그면 아무것도 하지 않는다 — react-select 는 선택된 옵션을 다시 고르면 해제하므로,
      //    막지 않으면 같은 값을 한 번 더 입력하는 순간 기존 태그가 사라진다.
      // 2) 메뉴가 열려 있으면 react-select 가 포커스된 옵션을 고르거나 새 값을 만든다 — 가로채지 않는다.
      //    비-creatable 모드는 입력값을 제어하지 않아 inputValue 가 늘 빈 값이므로, 이 값만 보고 막으면
      //    검색어를 친 뒤·화살표로 옮긴 뒤의 Enter 선택이 모두 사라진다.
      // 3) 메뉴가 닫힌 빈 입력의 Enter 는 폼 제출로 번지지 않게 막는다.
      if (event.key === 'Enter') {
        if (currentInput && value && value.includes(currentInput)) {
          event.preventDefault();
          event.stopPropagation();
          return;
        }
        // 빈 입력이라 메뉴를 그리지 않은 칸(hideBlankMenu)은 닫힌 것으로 본다 — 맡기면 폼 제출로 번진다
        if (menuOpenRef.current && !(hideBlankMenu && !inputValue)) {
          return;
        }
        if (!currentInput) {
          event.preventDefault();
          event.stopPropagation();
        }
      }
    },
    [value, inputValue, creatable, isMulti, maxItems, onChange, createFakeEvent, handleMenuClose, hideBlankMenu]
  );

  // 태그 variant 가져오기 헬퍼 — tagVariants(값별 맵) → 선택지의 variant → defaultVariant 순
  const getTagVariant = useCallback(
    (tagValue: string | number, option?: Partial<TagOption>): TagVariant => {
      if (tagVariants && tagVariants[tagValue]) {
        return tagVariants[tagValue];
      }
      if (option?.variant && option.variant in STYLES.multiValue) {
        return option.variant;
      }
      return defaultVariant;
    },
    [tagVariants, defaultVariant]
  );

  // react-select 공통 스타일 설정
  const commonClassNames = {
    control: () => `${STYLES.control} ${className} ${disabled ? 'opacity-60 cursor-not-allowed' : ''}`,
    valueContainer: () => STYLES.valueContainer,
    multiValue: (state: any) => {
      const variant = getTagVariant(state.data.value, state.data);
      return state.isFocused ? `${STYLES.multiValue[variant]} ${STYLES.multiValueFocused}` : STYLES.multiValue[variant];
    },
    multiValueLabel: (state: any) => {
      const variant = getTagVariant(state.data.value, state.data);
      return STYLES.multiValueLabel[variant];
    },
    multiValueRemove: (state: any) => {
      const variant = getTagVariant(state.data.value, state.data);
      return `${STYLES.multiValueRemove[variant]} ${disabled ? 'pointer-events-none' : ''}`;
    },
    singleValue: () => 'text-gray-900 dark:text-white text-sm',
    input: () => STYLES.input,
    placeholder: () => STYLES.placeholder,
    menu: () => STYLES.menu,
    menuList: () => STYLES.menuList,
    menuPortal: () => 'z-[9999]',
    option: (state: any) =>
      `${STYLES.option.base} ${
        state.isSelected
          ? STYLES.option.selected
          : state.isFocused
            ? STYLES.option.focused
            : STYLES.option.default
      }`,
    noOptionsMessage: () => STYLES.noOptionsMessage,
    loadingMessage: () => STYLES.noOptionsMessage,
    loadingIndicator: () => 'hidden',
    clearIndicator: () => 'text-muted hover:text-gray-600 dark:hover:text-gray-300 cursor-pointer px-1',
    dropdownIndicator: () => 'text-muted px-1',
  };

  // 공통 props
  const baseProps = {
    options: allOptions,
    onKeyDown: handleKeyDown,
    onMenuOpen: handleMenuOpen,
    onMenuClose: handleMenuClose,
    placeholder,
    noOptionsMessage: () => noOptionsMessage,
    isDisabled: disabled,
    isSearchable,
    menuIsOpen: menuShown,
    openMenuOnClick: true,
    openMenuOnFocus: true,
    // 메뉴가 열린 채 Tab 으로 칸을 떠날 때 포커스된 옵션을 고르지 않는다(react-select 기본값은 고른다).
    // 회원 역할 칸에서 Tab 한 번에 「관리자」 가 붙을 수 있었다(7.1.0 실측). 만들기 칸의 Tab 태그화는 handleKeyDown 이 따로 처리.
    tabSelectsValue: false,
    // 드롭다운 메뉴를 body에 포탈로 렌더링하여 부모 컨테이너의 overflow에 의해 잘리지 않도록 함
    menuPortalTarget: typeof document !== 'undefined' ? document.body : null,
    menuPosition: 'fixed' as const,
    classNamePrefix: 'tag-input',
    'aria-label': ariaLabel,
    'aria-labelledby': ariaLabelledBy,
    ariaLiveMessages: creatable && isMulti ? createMultiAriaLiveMessages : ariaLiveMessages,
    screenReaderStatus,
    unstyled: true,
    classNames: commonClassNames,
    // react-select 는 menuPortal 에 zIndex:1 을 인라인 스타일로 강제 주입한다.
    // classNames.menuPortal(Tailwind 클래스)는 인라인 스타일에 밀려 무력화되므로
    // styles.menuPortal 로 직접 오버라이드해야 sticky 푸터(z-10) 등에 가려지지 않는다.
    styles: {
      menuPortal: (base: any) => ({ ...base, zIndex: 9999 }),
    },
    // 구분자 기반 태그 분리 또는 외부 onInputChange 콜백이 있을 때 제어 컴포넌트 설정
    ...((creatable && isMulti) || onInputChangeProp ? {
      inputValue,
      onInputChange: handleInputChange,
    } : {}),
    // 서버가 검색하는 칸(onInputChange 로 API 를 부르는 칸)은 서버가 돌려준 후보를 라벨로 다시 거르지 않는다.
    // 회원 검색은 닉네임·휴대폰·식별자로도 찾지만 라벨은 「이름 (이메일)」이라, 기본 필터가 응답에 있는 회원을
    // 「검색 결과가 없습니다」로 가렸다(2026-12-08 실측 — 게시판 수정 > 권한 설정 > 게시판 관리자 칸).
    // 이미 고른 항목은 검색 결과가 아니므로 종전처럼 라벨로 거른다 — 안 거르면 어떤 검색어에도 고른 사람이 늘 뜬다.
    // 새 검색어의 결과를 기다리는 동안에는 이전 결과도 라벨로 거른다(awaitingSearchResults 주석).
    // 결과의 검색어를 함께 받는 칸(searchResultsFor)은 선택지가 이미 지금 검색어의 결과뿐이라 기다림을 보지 않는다.
    ...(onInputChangeProp ? {
      filterOption: (option: Parameters<typeof defaultFilterOption>[0], input: string) =>
        (!termSearch && awaitingSearchResults) || value.includes(option.data.value) ? defaultFilterOption(option, input) : true,
    } : {}),
    // 받는 중에는 「검색 결과가 없습니다」 대신 받는 중 문구를 보인다 — 둘이 같게 보이면 결과가 오기 전에 없다고 읽힌다.
    ...(termSearch ? {
      isLoading: searchPending,
      loadingMessage: () => loadingMessage,
    } : {}),
  };

  // hidden input 값 계산
  const hiddenValue = isMulti ? value.join(',') : (value[0] ?? '');

  // 싱글 모드
  if (!isMulti) {
    const singleProps = {
      ...baseProps,
      isMulti: false as const,
      value: selectedOptions[0] || null,
      onChange: handleSingleChange,
      isClearable,
      closeMenuOnSelect: true,
      components: {
        Option: CustomOption,
        GroupHeading,
        IndicatorSeparator: () => null,
        ...(isClearable ? {} : { ClearIndicator: () => null }),
      },
    };

    if (creatable) {
      return (
        <Div ref={rootRef} id={id} data-testid={testId} {...editorAttrs}>
          {name && <input type="hidden" name={name} value={hiddenValue} />}
          <EmotionScope>
            <CreatableSelect<TagOption, false>
              {...singleProps}
              onCreateOption={handleCreate}
              formatCreateLabel={createLabelFormatter}
              isValidNewOption={isValidNewOption}
              createOptionPosition="first"
            />
          </EmotionScope>
        </Div>
      );
    }

    return (
      <Div ref={rootRef} id={id} data-testid={testId} {...editorAttrs}>
        {name && <input type="hidden" name={name} value={hiddenValue} />}
        <EmotionScope>
          <Select<TagOption, false> {...singleProps} />
        </EmotionScope>
      </Div>
    );
  }

  // 멀티 모드
  const multiProps = {
    ...baseProps,
    isMulti: true as const,
    value: selectedOptions,
    onChange: handleMultiChange,
    closeMenuOnSelect: false,
    hideSelectedOptions: false,
    backspaceRemovesValue: false,
    isClearable: false,
    components: {
      Option: CustomOption,
      GroupHeading,
      MultiValueLabel: CustomMultiValueLabel,
      MultiValueRemove: LocalizedMultiValueRemove,
      ClearIndicator: () => null,
      DropdownIndicator: () => null,
      IndicatorSeparator: () => null,
    },
  };

  if (creatable) {
    return (
      <Div ref={rootRef} id={id} data-testid={testId} {...editorAttrs} onPaste={handlePaste}>
        {name && <input type="hidden" name={name} value={hiddenValue} />}
        <EmotionScope>
          <CreatableSelect<TagOption, true>
            {...multiProps}
            onCreateOption={handleCreate}
            formatCreateLabel={createLabelFormatter}
            isValidNewOption={isValidNewOption}
            createOptionPosition="first"
          />
        </EmotionScope>
      </Div>
    );
  }

  return (
    <Div ref={rootRef} id={id} data-testid={testId} {...editorAttrs}>
      {name && <input type="hidden" name={name} value={hiddenValue} />}
      <EmotionScope>
        <Select<TagOption, true> {...multiProps} />
      </EmotionScope>
    </Div>
  );
};
