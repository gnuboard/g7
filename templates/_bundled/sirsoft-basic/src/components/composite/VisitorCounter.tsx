// e2e:allow 타입 판정만 바꾼 수정(동작 같음) — 칸 표시는 VisitorCounter.test.tsx 와 Playwright 실측이 덮는다
import React from 'react';
import type { EditorAttrs } from '../../types';
import { gridColsClass, resolveGridCols } from '../layout/gridColumns';
import { useViewportWidth } from '../layout/viewportWidth';

/**
 * 방문자 카운터 라벨 — 레이아웃이 `$t:` 로 번역해 넘긴다(컴포넌트는 번역하지 않는다).
 */
export interface VisitorCounterLabels {
  /** 카운터 묶음 전체의 이름 — 스크린리더가 숫자 넷을 무엇의 묶음으로 읽을지 정한다 */
  title?: string;
  today?: string;
  yesterday?: string;
  max?: string;
  total?: string;
  /** 현재 접속자 칸 라벨 */
  online?: string;
}

export interface VisitorCounterProps {
  /** 오늘 방문자 */
  today?: number | string;
  /** 어제 방문자 */
  yesterday?: number | string;
  /** 하루 최대 방문자 */
  max?: number | string;
  /** 전체 방문자(일별 순방문자 합) */
  total?: number | string;
  /**
   * 현재 접속자 — 최근 N분 안에 화면을 본 방문자 수(공개 API `GET /api/analytics/online`). 운영자가 켜야 값이 온다.
   * null·undefined 면 그 칸을 그리지 않는다(다른 네 칸도 같은 규칙 — 요약이 꺼지고 현재만 켜진 사이트).
   */
  online?: number | string | null;
  /** 배치 — `row` 는 보이는 칸 수만큼 한 줄(모바일 2열), `column` 은 세로 나열 */
  layout?: 'row' | 'column';
  /** 항목 라벨 (없으면 영문 기본값) */
  labels?: VisitorCounterLabels;
  /** 추가 CSS 클래스 */
  className?: string;
  /**
   * 편집기 스타일 컨트롤이 내려 주는 인라인 스타일 (루트에 적용)
   *
   * capability 가 「폭」을 `styleProp` 으로 선언하므로 이 prop 으로만 내려온다 — 받지 않으면
   * 운영자가 폭을 50%·75% 로 바꿔도 아무 일이 일어나지 않고 이유도 화면에 나오지 않는다.
   * 여백은 클래스로 적용돼 영향이 없어 더 알기 어렵다.
   */
  style?: React.CSSProperties;
  /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
  id?: string;
  /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
  editorAttrs?: EditorAttrs;
}

const DEFAULT_LABELS: Required<VisitorCounterLabels> = {
  title: 'Visitors',
  today: 'Today',
  yesterday: 'Yesterday',
  max: 'Peak',
  total: 'Total',
  online: 'Online',
};

/**
 * 숫자를 로케일 천 단위 구분으로 표시한다. 숫자가 아니면 0 으로 본다 — 카운터에 NaN 이 떠서는 안 된다.
 *
 * @param value 표시할 값
 * @returns 포맷된 문자열
 */
function formatCount(value: number | string | undefined): string {
  const n = typeof value === 'number' ? value : Number(value ?? 0);
  return Number.isFinite(n) ? Math.max(0, Math.round(n)).toLocaleString() : '0';
}

/**
 * VisitorCounter 컴포넌트
 *
 * 사이트 홈에 놓는 방문자 카운터(오늘·어제·최대·전체·현재). 순수 표시 컴포넌트라 데이터를 스스로
 * 받지 않는다 — 레이아웃 데이터소스(`GET /api/analytics/summary`·`GET /api/analytics/online`)가 숫자를 넘긴다.
 * 값이 null·undefined 인 칸은 그리지 않는다 — 운영자가 끈 항목을 0 으로 그리면 아무도 오지 않은 것처럼 읽힌다.
 * 다크 모드 변형을 함께 두고, `row` 배치는 768px 미만(엔진 폭, 편집기 미리보기에서는 기기 폭)에서 2열로 접힌다.
 *
 * @example
 * // 레이아웃 JSON 사용 예시
 * {
 *   "name": "VisitorCounter",
 *   "props": {
 *     "today": "{{visitor_summary?.data?.today ?? 0}}",
 *     "yesterday": "{{visitor_summary?.data?.yesterday ?? 0}}",
 *     "max": "{{visitor_summary?.data?.max ?? 0}}",
 *     "total": "{{visitor_summary?.data?.total ?? 0}}",
 *     "online": "{{visitor_online?.data?.count ?? null}}",
 *     "layout": "row",
 *     "labels": { "today": "$t:user.visitor_counter.today" }
 *   }
 * }
 */
export const VisitorCounter: React.FC<VisitorCounterProps> = ({
  today,
  yesterday,
  max,
  total,
  online,
  layout = 'row',
  labels,
  className = '',
  style,
  id,
  editorAttrs,
}) => {
  const l = { ...DEFAULT_LABELS, ...(labels ?? {}) };
  const all: Array<{ key: keyof VisitorCounterLabels; label: string; value: number | string | null | undefined; accent: string }> = [
    { key: 'today', label: l.today, value: today, accent: 'text-blue-600 dark:text-blue-400' },
    { key: 'yesterday', label: l.yesterday, value: yesterday, accent: 'text-gray-900 dark:text-white' },
    { key: 'max', label: l.max, value: max, accent: 'text-gray-900 dark:text-white' },
    { key: 'total', label: l.total, value: total, accent: 'text-gray-900 dark:text-white' },
    { key: 'online', label: l.online, value: online, accent: 'text-emerald-600 dark:text-emerald-400' },
  ];
  // 값이 없는 칸(운영자가 끈 항목)은 그리지 않는다
  const items = all.filter((item): item is (typeof all)[number] & { value: number | string } => item.value !== null && item.value !== undefined);

  // row 배치는 768px 미만 2열·이상 보이는 칸 수만큼 한 줄 — 엔진 폭으로 골라 편집기 미리보기 폭도 따른다(예전 Tailwind 반응형 접두와 같은 경계)
  const viewportWidth = useViewportWidth();
  const gridClass = layout === 'column'
    ? 'grid grid-cols-1 gap-3'
    : `grid ${gridColsClass(resolveGridCols(Math.min(2, Math.max(1, items.length)), { md: Math.max(1, items.length) }, viewportWidth))} gap-3`;

  if (items.length === 0) return null;

  return (
    <div
      className={`visitor-counter bg-white dark:bg-gray-800 rounded-xl p-4 shadow-sm border border-gray-100 dark:border-gray-700 ${className}`}
      style={style}
      id={id}
      data-visitor-counter=""
      role="group"
      aria-label={l.title}
      {...editorAttrs}
    >
      {/* 라벨과 숫자를 dt/dd 로 묶는다 — span 두 개로는 스크린리더가 「오늘」과 「1,284」를 잇지 못하고
          숫자 넷을 맥락 없이 읽는다. */}
      <dl className={gridClass}>
        {items.map((item) => (
          <div key={item.key} className="flex flex-col items-center text-center" data-visitor-counter-item={item.key}>
            <dt className="text-xs text-muted">{item.label}</dt>
            <dd className={`text-xl font-bold ${item.accent}`} data-visitor-counter-value={item.key}>
              {formatCount(item.value)}
            </dd>
          </div>
        ))}
      </dl>
    </div>
  );
};

export default VisitorCounter;
