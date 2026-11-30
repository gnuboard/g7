/**
 * 문자열만으로 결과가 정해지는 판정 함수의 캐시 — 결과가 캐시 전과 같은지 잠근다
 *
 * - `hasPipes`(PipeRegistry), `extractSingleBinding`(BindingShape): 같은 문자열이면 같은 결과, 긴 문자열은 캐시하지 않아도 같은 결과
 * - `mergeClasses`(StyleHelpers): 확장 앞글자 목록(`G7Config.extensionClassPrefixes`)이 바뀌면 캐시를 비우고 새 목록으로 판정한다
 *
 * @since engine-v1.99.4
 */

import { describe, it, expect, afterEach } from 'vitest';
import { hasPipes } from '../PipeRegistry';
import { extractSingleBinding } from '../BindingShape';
import { mergeClasses } from '../helpers/StyleHelpers';

describe('[case:cache-25] 문자열 판정 캐시 (engine-v1.99.4)', () => {
  afterEach(() => {
    delete (window as any).G7Config;
  });

  /**
   * @scenario layer=string_cache
   * @effects has_pipes_cache_same_result
   */
  it('hasPipes — 반복 호출과 긴 문자열에서 결과가 같다', () => {
    const cases: Array<[string, boolean]> = [
      ['a | date', true],
      ['a || b', false],
      ["fn('a|b')", false],
      ['[a | b]', false],
      ['x ?? y | number', true],
    ];
    for (let round = 0; round < 3; round++) {
      for (const [expr, expected] of cases) {
        expect(hasPipes(expr)).toBe(expected);
      }
    }
    const long = `${'a'.repeat(1200)} | date`;
    expect(hasPipes(long)).toBe(true);
    expect(hasPipes(long)).toBe(true);
    expect(hasPipes(`${'a'.repeat(1200)} || b`)).toBe(false);
  });

  /**
   * @scenario layer=string_cache
   * @effects single_binding_cache_same_result
   */
  it('extractSingleBinding — 반복 호출과 긴 문자열에서 결과가 같다(null 결과 포함)', () => {
    const cases: Array<[string, string | null]> = [
      ['{{ a.b }}', 'a.b'],
      ['{{a}} {{b}}', null],
      ["{{a['}']}}", "a['}']"],
      ['{{}}', ''],
      ['{{a} }}', null],
    ];
    for (let round = 0; round < 3; round++) {
      for (const [value, expected] of cases) {
        expect(extractSingleBinding(value)).toBe(expected);
      }
    }
    const longExpr = `a + ${'1 + '.repeat(400)}1`;
    expect(extractSingleBinding(`{{${longExpr}}}`)).toBe(longExpr);
    expect(extractSingleBinding(`{{${longExpr}}} {{b}}`)).toBe(null);
  });

  /**
   * @scenario layer=string_cache
   * @effects class_cache_invalidates_on_prefix_change
   */
  it('mergeClasses — 확장 앞글자 목록이 바뀌면 같은 토큰도 새 목록으로 판정한다', () => {
    (window as any).G7Config = { extensionClassPrefixes: ['ecommerce'] };
    expect(mergeClasses('px-4 text-sm', 'ecommerce:px-2')).toBe('text-sm ecommerce:px-2');
    expect(mergeClasses('px-4 text-sm', 'ecommerce:px-2')).toBe('text-sm ecommerce:px-2');

    // 앞글자 목록에서 빠지면 `ecommerce:` 는 변형으로도 앞글자로도 읽히지 않아 px-4 와 충돌하지 않는다
    (window as any).G7Config = { extensionClassPrefixes: [] };
    expect(mergeClasses('px-4 text-sm', 'ecommerce:px-2')).toBe('px-4 text-sm ecommerce:px-2');

    // 같은 배열을 제자리에서 바꿔도 내용으로 구분한다
    const prefixes = ['shop'];
    (window as any).G7Config = { extensionClassPrefixes: prefixes };
    expect(mergeClasses('px-4', 'ecommerce:px-2')).toBe('px-4 ecommerce:px-2');
    prefixes.push('ecommerce');
    expect(mergeClasses('px-4', 'ecommerce:px-2')).toBe('ecommerce:px-2');
  });
});
