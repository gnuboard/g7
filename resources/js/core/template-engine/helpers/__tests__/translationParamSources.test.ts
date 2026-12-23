// e2e:allow 순수 함수 단위 시험 — 화면 동작은 브라우저 매트릭스(M19·M35·M37·M39)로 실측한다.
/**
 * 번역 인자 식의 출처 수집 (engine-v1.103.0)
 */
import { describe, expect, it } from 'vitest';
import { collectParamSources, paramSourceOptions } from '../translationParamSources';

const list = (definition: unknown) => [...collectParamSources(definition)];

describe('collectParamSources', () => {
  // @scenario source_shape=plain
  // @effects sources_collected_from_layout_text
  it('문구에 적힌 식을 글자 그대로 모은다', () => {
    expect(list('$t:a.b|name={{user.name}}|n={{ items.length }}')).toEqual(['{{user.name}}', '{{ items.length }}']);
  });

  // @scenario source_shape=plain
  // @effects sources_skip_text_without_params
  it('번역 인자가 없는 글자는 모으지 않는다', () => {
    expect(list('{{user.name}}')).toEqual([]);
    expect(list('$t:a.b {{user.name}}')).toEqual([]);
    expect(list('$t:a.b|name=홍길동')).toEqual([]);
    expect(list(null)).toEqual([]);
    expect(list(3)).toEqual([]);
  });

  // @scenario source_shape=nested_in_expression
  // @effects nested_sources_collected
  it('조건식 안 글자에 든 안쪽 식도 모은다', () => {
    expect(list("{{ok ? '$t:a.b|name={{user.name}}' : ''}}")).toContain('{{user.name}}');
    expect(list('{{ok ? `$t:a.b|name={{user.name}}` : ""}}')).toContain('{{user.name}}');
  });

  // @scenario source_shape=escaped_quote
  // @effects escaped_source_also_collected_unescaped
  it("글자 안의 `\\'` 는 평가하면 나오는 푼 모양으로 모은다", () => {
    const found = list("{{ok ? '$t:a.b|name={{u.name ?? \\'없음\\'}}' : ''}}");
    expect(found).toContain("{{u.name ?? '없음'}}");
  });

  // @scenario source_shape=braces_in_quotes
  // @effects quoted_braces_do_not_split_source
  it('따옴표 안 중괄호와 객체 리터럴에서 끊기지 않는다', () => {
    expect(list("$t:a.b|v={{(row.meta ?? {})['}}'] || '-'}}")).toEqual(["{{(row.meta ?? {})['}}'] || '-'}}"]);
  });

  // @scenario source_shape=definition_object
  // @effects definition_result_cached
  it('정의 객체를 훑고 결과를 재사용한다', () => {
    const definition = { columns: [{ cellChildren: [{ text: '$t:defer:a.b|v={{row.v}}' }] }], options: '{{user.options}}' };
    expect(list(definition)).toEqual(['{{row.v}}']);
    expect(collectParamSources(definition)).toBe(collectParamSources(definition));
  });

  // @scenario source_shape=definition_object
  // @effects cyclic_and_runtime_objects_ignored
  it('순환 참조와 실행 중 객체에서 멈춘다', () => {
    const cyclic: Record<string, unknown> = { text: '$t:a.b|v={{x}}' };
    cyclic.self = cyclic;
    expect(list(cyclic)).toEqual(['{{x}}']);
    expect(list({ el: document.createElement('div'), when: new Date(0) })).toEqual([]);
  });

  // @scenario source_shape=plain
  // @effects options_skip_collection_without_expression
  it('번역할 글자에 식이 없으면 정의를 훑지 않는다', () => {
    expect(paramSourceOptions('$t:a.b|v=1', '$t:a.b|v={{x}}')).toBeUndefined();
    expect(paramSourceOptions('$t:a.b|v={{x}}', '$t:a.b|v={{x}}')?.paramSources.has('{{x}}')).toBe(true);
  });
});
