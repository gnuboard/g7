/**
 * @file visitorCounter.test.tsx
 * @description 홈 방문자 카운터 조각·데이터소스의 런타임 계약
 *
 * 잠그는 것: 공개 요약·현재 접속자 소스가 각 설정이 켜졌을 때만 받고 404 를 삼키는 것, 조각이 둘 중 하나라도 켬 + 응답 도착일 때만\n * 그려지는 것(꺼졌거나 실패하면 0 대신 숨김), 꺼진 쪽 칸은 null 로 넘겨 그리지 않는 것, 라벨 키가 ko/en 에 있는 것.
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';
import { scanBindings } from '@core/template-engine/BindingShape';

const here = path.dirname(fileURLToPath(import.meta.url));
const T = path.resolve(here, '../..');
const read = (rel: string): any => JSON.parse(fs.readFileSync(path.join(T, rel), 'utf8'));

const home = read('layouts/home.json');
const partial = read('layouts/partials/_visitor_counter.json');

function collect(root: unknown): Record<string, any>[] {
  const out: Record<string, any>[] = [];
  const walk = (cur: unknown): void => {
    if (Array.isArray(cur)) { cur.forEach(walk); return; }
    if (cur && typeof cur === 'object') { out.push(cur as any); Object.values(cur as any).forEach(walk); }
  };
  walk(root);
  return out;
}

describe('홈 방문자 카운터', () => {
  // @scenario screen=home_widget, state=normal, viewport=1440, locale=ko
  // @effects home_counter_source_is_gated_by_setting
  it('공개 요약 소스는 설정이 켜졌을 때만 background 로 받고 404 를 삼킨다', () => {
    const ds = (home.data_sources ?? []).find((d: any) => d.id === 'visitor_summary');
    expect(ds?.endpoint).toBe('/api/analytics/summary');
    // [case:components-misc-global-settings-prefix]
    // 공개 설정은 `_global.settings` 로 읽는다 — 접두사가 빠지면 조건이 늘 거짓이라
    // 요청도 오류도 없이 카운터가 통째로 사라진다(브라우저 실측 M10-T1).
    expect(ds?.if).toBe('{{_global.settings?.analytics?.public_summary_enabled === true}}');
    expect(ds?.loading_strategy).toBe('background');
    expect(ds?.auth_required).toBeUndefined();
    expect(JSON.stringify(ds?.errorHandling)).toContain('"404"');
    expect(JSON.stringify(ds?.errorHandling)).toContain('"handler":"suppress"');
    // fallback 을 두지 않는다 — 0 으로 채우면 요청이 실패한 방문자에게 「오늘 0명」이 그려진다.
    // 응답이 없을 때는 조각의 `if` 가 카운터를 숨긴다(아래 진리표).
    expect(ds?.fallback).toBeUndefined();
    expect(JSON.stringify(home)).toContain('partials/_visitor_counter.json');
  });

  /**
   * 조각의 식 하나를 평가한다.
   *
   * @param binding `{{식}}` 문자열
   * @param scope 식이 읽는 값
   * @returns 평가 결과
   */
  const evalBinding = (binding: unknown, scope: Record<string, unknown>): unknown => {
    const [expr] = scanBindings(String(binding ?? '')).map((b) => b.expr);
    expect(expr, `바인딩: ${String(binding)}`).toBeTruthy();
    return evaluateSafeExpression(expr, scope);
  };

  const summary = { data: { today: 1, yesterday: 2, max: 3, total: 4 } };
  const online = { data: { count: 7 } };
  // 응답 값은 인자 개수로 가린다 — 기본 매개변수는 undefined 를 넘기면 기본값으로 바뀌어 「응답 전」을 잴 수 없다
  const scope = (summaryOn: unknown, onlineOn: unknown, ...responses: unknown[]) => ({
    _global: { settings: { analytics: { public_summary_enabled: summaryOn, public_online_enabled: onlineOn } } },
    visitor_summary: responses.length > 0 ? responses[0] : summary,
    visitor_online: responses.length > 1 ? responses[1] : online,
  });

  // @scenario screen=home_widget, state=normal, viewport=1440, locale=ko
  // @effects home_online_source_is_gated_by_setting
  it('현재 접속자 소스는 표시 설정이 켜졌을 때만 background 로 받고 404 를 삼킨다', () => {
    const ds = (home.data_sources ?? []).find((d: any) => d.id === 'visitor_online');
    expect(ds?.endpoint).toBe('/api/analytics/online');
    expect(ds?.if).toBe('{{_global.settings?.analytics?.public_online_enabled === true}}');
    expect(ds?.loading_strategy).toBe('background');
    expect(JSON.stringify(ds?.errorHandling)).toContain('"404"');
    expect(JSON.stringify(ds?.errorHandling)).toContain('"handler":"suppress"');
    expect(ds?.fallback).toBeUndefined();
  });

  // @scenario screen=home_widget, state=collection_off, viewport=1440, locale=ko
  // @effects home_counter_hides_when_disabled_or_failed
  it('조각은 요약·현재 중 하나라도 켬 + 응답 도착일 때만 그려진다 (0 을 그리지 않는다)', () => {
    const root = collect(partial).find((o) => o.id === 'visitor_counter_section');
    const shown = (s: Record<string, unknown>): boolean => !!evalBinding(root?.if, s);

    expect(shown(scope(true, false)), '요약만 켜짐 + 응답').toBe(true);
    expect(shown(scope(false, true)), '현재만 켜짐 + 응답').toBe(true);
    expect(shown(scope(true, true)), '둘 다 켜짐').toBe(true);
    expect(shown(scope(false, false)), '둘 다 꺼짐 — 카운터 영역 자체가 없음').toBe(false);
    expect(shown(scope(undefined, undefined)), '설정 값을 모름').toBe(false);
    expect(shown(scope('1', '1')), '정확히 true 만').toBe(false);
    expect(shown(scope(true, false, undefined)), '요약 응답 전').toBe(false);
    expect(shown(scope(true, false, null)), '요약 실패(404 를 삼킨 뒤)').toBe(false);
    expect(shown(scope(false, true, summary, null)), '현재 실패').toBe(false);
  });

  // @scenario screen=home_widget, state=normal, viewport=390, locale=en
  // @effects home_counter_labels_exist_in_ko_and_en
  it('켜진 쪽 칸만 숫자를 받고 꺼진 쪽 칸은 null — 라벨 키는 ko/en 에 있다', () => {
    const node = collect(partial).find((o) => o.name === 'VisitorCounter');
    const value = (key: string, s: Record<string, unknown>) => evalBinding(node?.props?.[key], s);

    const both = scope(true, true);
    expect(['today', 'yesterday', 'max', 'total', 'online'].map((k) => value(k, both))).toEqual([1, 2, 3, 4, 7]);

    const onlyOnline = scope(false, true);
    expect(['today', 'yesterday', 'max', 'total'].map((k) => value(k, onlyOnline)), '요약 꺼짐 — 네 칸 없음').toEqual([null, null, null, null]);
    expect(value('online', onlyOnline)).toBe(7);

    const onlySummary = scope(true, false);
    expect(value('online', onlySummary), '현재 꺼짐 — 칸 없음').toBeNull();
    expect(value('today', scope(true, false, { data: { today: null } })), '응답 칸이 비면 0').toBe(0);

    expect(node?.props?.layout).toBe('row');
    const labels = node?.props?.labels ?? {};
    const ko = read('lang/partial/ko/user.json');
    const en = read('lang/partial/en/user.json');
    for (const k of ['today', 'yesterday', 'max', 'total', 'online']) {
      expect(labels[k], k).toBe(`$t:user.visitor_counter.${k}`);
      expect(typeof ko.visitor_counter?.[k], k).toBe('string');
      expect(typeof en.visitor_counter?.[k], k).toBe('string');
    }
  });
});