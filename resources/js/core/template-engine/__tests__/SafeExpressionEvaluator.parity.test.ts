/**
 * 브라우저 평가기 — 봇 화면 평가기와 같은 결과를 내는 공용 사례 시험 (공개 #168)
 *
 * `tests/Fixtures/seo/expression-parity-cases.json` 을 서버 시험(`tests/Unit/Seo/ExpressionEvaluatorJsParityTest.php`)과
 * 함께 읽는다. 이 시험은 사례 파일의 **기대값이 브라우저 결과와 같은지** 를 잠근다 — 실패하면 고칠 곳은 평가기가 아니라
 * 사례 파일의 기대값이다(기대값의 정본은 브라우저 평가기의 실행 결과).
 *
 * @scenario-manifest tests/scenarios/seo-expression-parity.yaml
 *
 * @since engine-v1.100.2
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { evaluateSafeExpression } from '../SafeExpressionEvaluator';

/** 공용 사례 한 건 */
type ParityCase = { group: string; expr: string; expected: unknown };

const fixture: { context: Record<string, unknown>; cases: ParityCase[] } = JSON.parse(
  readFileSync(resolve(__dirname, '../../../../../tests/Fixtures/seo/expression-parity-cases.json'), 'utf8'),
);

/**
 * 브라우저 값을 사례 파일의 표기로 바꾼다 — undefined 는 null, NaN·Infinity 는 표식 객체.
 *
 * @param value 평가 결과
 * @returns 사례 파일과 비교할 수 있는 값
 */
function normalize(value: unknown): unknown {
  if (value === undefined) return null;
  if (typeof value === 'number') {
    if (Number.isNaN(value)) return { $nan: true };
    if (!Number.isFinite(value)) return { $inf: value > 0 ? 1 : -1 };
    return value;
  }
  if (Array.isArray(value)) return value.map(normalize);
  if (value !== null && typeof value === 'object') {
    return Object.fromEntries(Object.entries(value as Record<string, unknown>).map(([k, v]) => [k, normalize(v)]));
  }
  return value;
}

describe('브라우저 평가기 — 봇 화면 평가기와 같은 결과를 내는 공용 사례', () => {
  // @scenario case=parity_fixture_browser
  // @effects browser_result_matches_fixture
  it.each(fixture.cases.map((c): [string, ParityCase] => [`[${c.group}] ${c.expr}`, c]))('%s', (_name, c) => {
    // 컨텍스트는 사례마다 새로 복제한다 — 한 식이 배열·객체를 바꿔도 다른 사례에 새지 않게
    const context = JSON.parse(JSON.stringify(fixture.context));

    expect(normalize(evaluateSafeExpression(c.expr, context))).toEqual(c.expected);
  });

  // @scenario case=parity_fixture_shape
  // @effects fixture_cases_are_unique
  it('사례 식이 겹치지 않는다', () => {
    const exprs = fixture.cases.map((c) => c.expr);

    expect(new Set(exprs).size).toBe(exprs.length);
  });
});
