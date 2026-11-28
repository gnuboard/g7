/**
 * 방문자 통계 기간 프리셋 핸들러
 *
 * 통계 화면의 기간 바 프리셋(오늘·어제·7일·30일·90일·이번 달·지난달·올해·지난 12개월·전체)을
 * 시작일·종료일 **날짜 문자열(YYYY-MM-DD)** 로 계산해 돌려준다.
 *
 * `setDateRange` 를 재사용하지 않는 이유: 그 핸들러는 시·분·초가 붙은 datetime-local 문자열을
 * 돌려주는데, 통계 API 의 `from`·`to` 는 날짜만 받아 그 값을 422 로 거절한다. 「오늘」은 **사이트 표준시**의
 * 날짜다 — 서버의 프리셋 계산(`PeriodRequest::resolvedRange`, AnalyticsClock)이 사이트 표준시로 오늘을 정하므로
 * 같은 기준이어야 화면에 표시한 달력 값과 서버가 실제로 조회한 구간이 어긋나지 않는다(브라우저 시간대로 만들면
 * 둘의 날짜가 다른 시간에 하루 밀린다).
 *
 * 상태 반영은 레이아웃의 `<init>` 이 `resultTo` 로 처리한다(`_local.periodComputed`) — 아래 핸들러 주석의 예시.
 */

import { calendarDateIn, formatCalendarDate, resolveSiteTimezone } from '../utils/timezoneDate';

/**
 * 기간 프리셋 — 서버 `PeriodRequest` 의 허용값과 같다.
 */
export type AnalyticsPeriodPreset =
  | 'today'
  | 'yesterday'
  | '7d'
  | '30d'
  | '90d'
  | 'this_month'
  | 'last_month'
  | 'this_year'
  | '12m'
  | 'all';

/**
 * 프리셋 전체 목록 — 기간 바 버튼 10개와 같은 순서.
 */
export const ANALYTICS_PERIOD_PRESETS: readonly AnalyticsPeriodPreset[] = [
  'today',
  'yesterday',
  '7d',
  '30d',
  '90d',
  'this_month',
  'last_month',
  'this_year',
  '12m',
  'all',
] as const;

interface SetAnalyticsPeriodParams {
  /** 기간 프리셋 */
  preset?: AnalyticsPeriodPreset | string;
}

export interface SetAnalyticsPeriodResult {
  /** 시작일 (YYYY-MM-DD) */
  from: string;
  /** 종료일 (YYYY-MM-DD) */
  to: string;
  /** 적용된 프리셋 (모르는 값은 7d 로 떨어진다) */
  preset: AnalyticsPeriodPreset;
}

/**
 * 프리셋 값이 허용 목록에 있는지 판정한다.
 *
 * @param value 검사할 값
 * @returns 허용 프리셋이면 true
 */
export function isAnalyticsPeriodPreset(value: unknown): value is AnalyticsPeriodPreset {
  return typeof value === 'string' && (ANALYTICS_PERIOD_PRESETS as readonly string[]).includes(value);
}

/**
 * 프리셋을 시작일·종료일로 계산한다.
 *
 * @param preset 기간 프리셋
 * @param now 기준 시각 (테스트 주입용, 기본 현재)
 * @param timeZone 「오늘」을 정할 시간대 (기본 사이트 표준시, 알 수 없으면 브라우저 시간대)
 * @returns 시작일·종료일 (YYYY-MM-DD)
 */
export function resolveAnalyticsPeriod(
  preset: AnalyticsPeriodPreset,
  now: Date = new Date(),
  timeZone: string | undefined = resolveSiteTimezone(),
): { from: string; to: string } {
  // 사이트 표준시의 달력 날짜를 UTC 자정 Date 로 들고 setUTC* 로 계산한다 — 브라우저 시간대가 끼어들지 않는다.
  const today = calendarDateIn(now, timeZone);
  const start = new Date(today);
  let end = new Date(today);

  switch (preset) {
    case 'today':
      break;

    case 'yesterday':
      start.setUTCDate(start.getUTCDate() - 1);
      end = new Date(start);
      break;

    case '7d':
      // 오늘을 포함한 7일
      start.setUTCDate(start.getUTCDate() - 6);
      break;

    case '30d':
      start.setUTCDate(start.getUTCDate() - 29);
      break;

    case '90d':
      start.setUTCDate(start.getUTCDate() - 89);
      break;

    case 'this_month':
      start.setUTCDate(1);
      break;

    case 'last_month': {
      // 지난달 1일 ~ 지난달 말일. setMonth(-1) 은 31일에서 넘치면 이번 달로 되돌아오므로
      // 먼저 1일로 옮긴 뒤 달을 뺀다.
      start.setUTCDate(1);
      start.setUTCMonth(start.getUTCMonth() - 1);
      end = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + 1, 0));
      break;
    }

    case 'this_year':
      start.setUTCMonth(0, 1);
      break;

    case '12m':
      // 지난 12개월 — 11개월 전 1일 ~ 오늘(서버 PeriodRequest 의 12m 과 같다). 1일로 먼저 옮겨 말일 넘침을 피한다.
      start.setUTCDate(1);
      start.setUTCMonth(start.getUTCMonth() - 11);
      break;

    case 'all':
      // 전체 — 시작일은 서버만 안다(일 집계 첫날). 첫 응답 전에는 오늘 하루로 두고, 그 뒤 날짜 칸은 응답 meta.from 을 읽는다.
      break;
  }

  return { from: formatCalendarDate(start), to: formatCalendarDate(end) };
}

/**
 * 기간 프리셋 핸들러
 *
 * 통계 화면이 처음 열릴 때(`<init>`) 주소의 프리셋으로 한 번 호출된다. 시작일·종료일을 날짜 문자열로
 * 계산해 돌려주고, 레이아웃은 `resultTo` 로 `_local.periodComputed` 에 담아 첫 응답이 오기 전의 달력 두 칸·
 * CSV 저장 이름을 채운다. 프리셋 버튼 자체는 이 핸들러를 부르지 않고 주소(`preset`)만 바꾼다 — 서버가
 * 그 프리셋을 푼 구간을 응답에 되돌려 주므로 그 뒤의 날짜는 응답이 출처다.
 *
 * @example
 * ```html
 * <init>
 *   <action handler="setAnalyticsPeriod" preset="{{query.preset || '7d'}}">
 *     <field name="resultTo">
 *       <field name="target" value="_local"/>
 *       <field name="key" value="periodComputed"/>
 *     </field>
 *   </action>
 * </init>
 * ```
 *
 * @param action 액션 정의 (params.preset)
 * @returns 계산된 기간
 */
export function setAnalyticsPeriodHandler(
  action?: { params?: SetAnalyticsPeriodParams },
): SetAnalyticsPeriodResult {
  const raw = action?.params?.preset;
  const preset: AnalyticsPeriodPreset = isAnalyticsPeriodPreset(raw) ? raw : '7d';

  const { from, to } = resolveAnalyticsPeriod(preset);

  return { from, to, preset };
}
