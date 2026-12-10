/**
 * @file analyticsTrendTable.test.tsx
 * @description 방문자 통계 월·연 단위 — 추이 라벨·추이 표·기간 바 프리셋·단위별 기간 한도
 *
 * 잠그는 것: 칸 라벨이 단위마다 형식을 따른다(월 YYYY-MM, 연 YYYY — 예전엔 「11-01」「01-01」로 연도가 사라졌다),
 * 기간 일부만 합한 칸 「*」, 추이 표 합계가 칸의 합이다, 행 추이 모달·대시보드 위젯도 같은 라벨 규칙,
 * 기간 바에 12m·all 프리셋, 기간 한도 안내가 단위별 상한을 따른다.
 * 식은 굽힌 레이아웃 JSON 에 든 문자열을 그대로 평가한다 — 화면이 쓰는 식과 시험이 재는 식이 같다.
 */

import { describe, it, expect } from 'vitest';
import { loadLayout, loadLang, langValue, nodeById } from './analyticsLayoutTestUtils';
import { ANALYTICS_PERIOD_PRESETS, resolveAnalyticsPeriod } from '../../handlers/setAnalyticsPeriodHandler';

const overview = loadLayout('admin_analytics_overview.json');
const periodBar = loadLayout('partials/admin_analytics/_partial_period_bar.json');
const rowTrend = loadLayout('partials/admin_analytics/_modal_row_trend.json');
const widget = loadLayout('partials/admin_dashboard/_analytics_widget.json');

/**
 * `{{ … }}` 식 하나를 주어진 이름들로 평가한다.
 *
 * @param binding 레이아웃의 바인딩 문자열 (`{{식}}`)
 * @param scope 식이 읽는 이름과 값
 * @returns 평가 결과
 */
function evaluate(binding: string, scope: Record<string, unknown>): any {
  const match = /^\{\{([\s\S]*)\}\}$/.exec(String(binding).trim());
  expect(match, `바인딩 형식이 아니다: ${binding}`).not.toBeNull();
  const names = Object.keys(scope);
  // eslint-disable-next-line no-new-func
  return new Function(...names, `return (${match![1]});`)(...names.map((n) => scope[n]));
}

/**
 * 시계열 점 하나를 만든다.
 *
 * @param ts 칸 시작
 * @param extra 덮어쓸 값
 * @returns 점
 */
function point(ts: string, extra: Record<string, unknown> = {}): Record<string, unknown> {
  return {
    ts, visits: 10, visitors: 8, pageviews: 20, bounces: 4, total_time_seconds: 600,
    new_visitors: 2, returning_visitors: 6, bounce_rate: 40, avg_time: 60, partial: false, ...extra,
  };
}

/**
 * 개요 응답 모양으로 감싼다.
 *
 * @param unit 단위
 * @param points 점 목록
 * @returns analytics_overview 데이터소스 값
 */
function overviewData(unit: string, points: Record<string, unknown>[]) {
  return { data: { series: { unit, unit_downgraded: false, points } } };
}

/**
 * 개요의 trendRows → 차트 labels 를 계산한다.
 *
 * @param unit 단위
 * @param points 점 목록
 * @returns 차트 라벨
 */
function chartLabels(unit: string, points: Record<string, unknown>[]): string[] {
  const analytics_overview = overviewData(unit, points);
  const trendRows = evaluate(overview.computed!.trendRows as string, { analytics_overview });
  const chart = nodeById(overview, 'trend_chart');
  return evaluate(chart!.props.labels, { _computed: { trendRows }, analytics_overview });
}

describe('추이 라벨 — 단위별 형식', () => {
  // @scenario case=label_month
  // @effects month_label_keeps_year_and_marks_partial
  it('월 칸은 YYYY-MM 이고 기간 일부만 합한 칸 뒤에 「*」', () => {
    const labels = chartLabels('month', [
      point('2026-09-01', { partial: true }),
      point('2026-10-01'),
      point('2026-11-01', { partial: true }),
    ]);
    expect(labels).toEqual(['2026-09*', '2026-10', '2026-11*']);
  });

  // @scenario case=label_year
  // @effects year_label_is_four_digit_year
  it('연 칸은 YYYY', () => {
    expect(chartLabels('year', [point('2026-01-01', { partial: true })])).toEqual(['2026*']);
    expect(chartLabels('year', [point('2025-01-01'), point('2026-01-01')])).toEqual(['2025', '2026']);
  });

  // @scenario case=label_day_hour
  // @effects day_and_hour_labels_unchanged
  it('일·주는 MM-DD, 시간은 MM-DD HH:mm 그대로다', () => {
    expect(chartLabels('day', [point('2026-11-27')])).toEqual(['11-27']);
    expect(chartLabels('week', [point('2026-11-23')])).toEqual(['11-23']);
    expect(chartLabels('hour', [point('2026-11-27 13:00:00')])).toEqual(['11-27 13:00']);
  });

  // @scenario case=label_row_trend_widget
  // @effects row_trend_and_dashboard_widget_follow_unit
  it('행 추이 모달·대시보드 위젯도 응답 단위의 형식을 따른다', () => {
    const modalChart = nodeById(rowTrend, 'row_trend_chart') ?? findLabelled(rowTrend);
    const modalLabels = evaluate(modalChart!.props.labels, {
      analytics_row_trend: { data: { unit: 'month', points: [point('2026-10-01'), point('2026-11-01', { partial: true })] } },
    });
    expect(modalLabels).toEqual(['2026-10', '2026-11*']);

    const widgetChart = nodeById(widget, 'dashboard_analytics_chart');
    const widgetLabels = evaluate(widgetChart!.props.labels, {
      dashboard_analytics: { data: { series: { unit: 'day', points: [point('2026-11-26'), point('2026-11-27')] } } },
    });
    expect(widgetLabels).toEqual(['11-26', '11-27']);
  });
});

/**
 * labels 속성을 가진 첫 노드를 찾는다(행 추이 모달의 차트).
 *
 * @param layout 레이아웃
 * @returns 노드
 */
function findLabelled(layout: Record<string, any>): Record<string, any> | undefined {
  const stack: any[] = [layout];
  while (stack.length) {
    const node = stack.pop();
    if (node && typeof node === 'object') {
      if (node.props && typeof node.props.labels === 'string') return node;
      for (const value of Object.values(node)) stack.push(value);
    }
  }
  return undefined;
}

describe('추이 표', () => {
  // @scenario case=table_totals
  // @effects trend_table_total_row_sums_buckets
  it('합계는 칸의 합이고 이탈률·평균 체류는 합계로 다시 나눈다', () => {
    const points = [
      point('2026-10-01', { visits: 62, visitors: 42, pageviews: 194, bounces: 37, total_time_seconds: 1376, new_visitors: 11, returning_visitors: 30 }),
      point('2026-11-01', { visits: 67, visitors: 44, pageviews: 548, bounces: 29, total_time_seconds: 3277, new_visitors: 12, returning_visitors: 31, partial: true }),
    ];
    const totals = evaluate(overview.computed!.trendTotals as string, { analytics_overview: overviewData('month', points) });

    expect(totals).toMatchObject({ visits: 129, visitors: 86, pageviews: 742, new_visitors: 23, returning_visitors: 61, has_partial: true });
    expect(totals.bounce_rate).toBe(51.2);   // 66 / 129
    expect(totals.avg_time).toBe(36);        // 4653 / 129
  });

  // @scenario case=table_null
  // @effects trend_table_unknown_new_returning_is_dash
  it('신규·재방문을 모르는 기간(전부 null)은 합계도 null — 표는 「-」를 그린다', () => {
    const totals = evaluate(overview.computed!.trendTotals as string, {
      analytics_overview: overviewData('day', [point('2026-11-27', { new_visitors: null, returning_visitors: null })]),
    });
    expect(totals.new_visitors).toBeNull();
    expect(totals.returning_visitors).toBeNull();
    expect(totals.has_partial).toBe(false);
  });

  // @scenario case=table_structure
  // @effects trend_table_scrolls_and_carries_notes
  it('표는 가로 스크롤 틀 안에 있고, 순방문자 주석·합계 행·부분 칸 주석을 단다', () => {
    const scroll = nodeById(overview, 'analytics_trend_table_scroll');
    expect(scroll?.props?.className).toContain('overflow-x-auto');
    expect(nodeById(overview, 'analytics_trend_table')).toBeDefined();
    expect(nodeById(overview, 'analytics_trend_total_row')).toBeDefined();
    expect(nodeById(overview, 'trend_table_visitors_note')?.text).toBe('$t:admin.analytics.overview.visitors_daily_sum_note');
    expect(nodeById(overview, 'trend_table_partial_note')?.if).toContain('has_partial');

    const ko = loadLang('ko', 'admin');
    const en = loadLang('en', 'admin');
    for (const key of ['title', 'period', 'total', 'partial_note']) {
      expect(langValue(ko, `admin.analytics.trend_table.${key}`)).toBeTruthy();
      expect(langValue(en, `admin.analytics.trend_table.${key}`)).toBeTruthy();
    }
  });
});

describe('기간 바 — 12m·all 프리셋과 단위별 한도', () => {
  // @scenario case=preset_buttons
  // @effects period_bar_offers_12m_and_all
  it('프리셋 버튼 12m·all 이 있고 핸들러 목록과 같다', () => {
    expect(ANALYTICS_PERIOD_PRESETS).toContain('12m');
    expect(ANALYTICS_PERIOD_PRESETS).toContain('all');
    expect(nodeById(periodBar, 'preset_12m')).toBeDefined();
    expect(nodeById(periodBar, 'preset_all')).toBeDefined();

    // 서울 2026-11-27 → 지난 12개월 = 2025-12-01 ~ 2026-11-27
    expect(resolveAnalyticsPeriod('12m', new Date('2026-11-27T03:00:00Z'), 'Asia/Seoul')).toEqual({ from: '2025-12-01', to: '2026-11-27' });
    // 3월 31일에서 11개월을 빼도 달이 넘치지 않는다
    expect(resolveAnalyticsPeriod('12m', new Date('2026-03-31T03:00:00Z'), 'UTC')).toEqual({ from: '2025-04-01', to: '2026-03-31' });

    for (const locale of ['ko', 'en'] as const) {
      const lang = loadLang(locale, 'admin');
      expect(langValue(lang, 'admin.analytics.period.presets.12m')).toBeTruthy();
      expect(langValue(lang, 'admin.analytics.period.presets.all')).toBeTruthy();
    }
  });

  // @scenario case=range_error
  // @effects range_error_follows_unit_cap
  it('기간 한도 안내가 단위별 상한을 따른다', () => {
    const node = nodeById(periodBar, 'period_range_error')!;
    const shown = (query: Record<string, string>, showUnit: boolean) => evaluate(node.if, { query, _local: { showUnit } });

    // 개요(showUnit) — 월 단위 10년 안쪽은 통과, 밖은 안내
    expect(shown({ from: '2017-01-01', to: '2026-11-27', unit: 'month' }, true)).toBe(false);
    expect(shown({ from: '2015-01-01', to: '2026-11-27', unit: 'month' }, true)).toBe(true);
    // 자동 단위는 기간 길이로 월이 되어 월 상한
    expect(shown({ from: '2017-01-01', to: '2026-11-27' }, true)).toBe(false);
    // 일 단위는 366일
    expect(shown({ from: '2025-01-01', to: '2026-11-27', unit: 'day' }, true)).toBe(true);
    // 단위 칸이 없는 리포트 화면은 366일
    expect(shown({ from: '2025-01-01', to: '2026-11-27' }, false)).toBe(true);
    expect(shown({ from: '2026-01-01', to: '2026-11-27' }, false)).toBe(false);

    const days = /days=(\{\{[\s\S]*\}\})$/.exec(String(node.text))![1];
    expect(evaluate(days, { query: { from: '2015-01-01', to: '2026-11-27', unit: 'month' }, _local: { showUnit: true } })).toBe(3660);
    expect(evaluate(days, { query: { from: '2025-01-01', to: '2026-11-27', unit: 'week' }, _local: { showUnit: true } })).toBe(731);
  });
});
