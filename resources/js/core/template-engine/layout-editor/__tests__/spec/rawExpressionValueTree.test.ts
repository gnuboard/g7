// e2e:allow 편집기 값 해석 단위 — 실제 편집기 저장·재열기는 구·신 번들을 바꿔 끼워 브라우저로 쟀다
/**
 * rawExpressionValueTree.test.ts — 조건·이어 붙이기가 든 번역 면제 식(`{{raw:…}}`)의 조각별 편집을 잠근다
 *
 * `raw:` 는 결과를 번역하지 않는다. 조각 편집이 문구를 `'$t:키|이름={{값}}'` 글자로 저장하면 화면에 키 글자가 그대로 보이므로,
 * 저장할 때 `$t('키', { 이름: 값 })` 호출로 적는다.
 */
import { readFileSync } from 'node:fs';
import { execSync } from 'node:child_process';
import path from 'node:path';
import { describe, expect, it } from 'vitest';
import { collectReferencedCustomKeys } from '../../utils/customTranslations';
import { classifyValueShape, parseExpressionValue, serializeValueNode, type ValueNode } from '../../spec/expressionValueTree';

const save = (value: string, edit: (node: ValueNode) => void = () => {}): string => {
  const parsed = parseExpressionValue(value);
  expect(parsed.decomposed).toBe(true);
  edit(parsed.node);
  return serializeValueNode(parsed.node, false, parsed.raw);
};

describe('번역 면제 식의 조각별 편집', () => {
  // @scenario place=editor_raw_expression
  // @effects editor_opens_raw_expression_in_parts
  it('조건·폴백·이어 붙이기로 열리고, 고치지 않으면 뜻이 같은 raw 식으로 저장된다', () => {
    expect(classifyValueShape("{{raw:a.name ? a.name : b.name}}")).toBe('expression');
    expect(parseExpressionValue('{{raw:a.name ? a.name : b.name}}')).toMatchObject({ decomposed: true, raw: true, node: { kind: 'conditional' } });
    expect(parseExpressionValue("{{raw:a.name + ' / ' + b.name}}")).toMatchObject({ decomposed: true, raw: true, node: { kind: 'concat' } });
    expect(save('{{raw:a.name ? a.name : b.name}}')).toBe('{{raw:a.name ? a.name : b.name}}');
    expect(save("{{raw:a.name + ' / ' + b.name}}")).toBe("{{raw:a.name + ' / ' + b.name}}");
  });

  // @scenario place=editor_raw_expression
  // @effects raw_expression_text_saved_as_translate_call
  it('조각에 넣은 문구는 `$t()` 호출로 저장된다 — 데이터 칩이 든 문구도 같다', () => {
    const put = (text: string) => save('{{raw:a.name ? a.name : b.name}}', (node) => {
      if (node.kind === 'conditional') node.else = { kind: 'leaf', text };
    });
    expect(put('$t:custom.home.1')).toBe("{{raw:a.name ? a.name : $t('custom.home.1')}}");
    expect(put('$t:custom.home.1|p0={{b.name}}')).toBe("{{raw:a.name ? a.name : $t('custom.home.1', { p0: b.name })}}");
    expect(put('$t:custom.home.1|p0={{b.name}}')).not.toMatch(/['"]\$t:/);
  });

  // @scenario place=editor_raw_expression
  // @effects raw_expression_reopens_in_parts
  it('저장한 문구를 다시 열면 같은 조각으로 읽힌다', () => {
    const saved = "{{raw:a.name ? a.name : $t('custom.home.1', { p0: b.name })}}";
    expect(parseExpressionValue(saved)).toMatchObject({ decomposed: true, raw: true, node: { else: { kind: 'leaf', text: '$t:custom.home.1|p0={{b.name}}' } } });
    expect(save(saved)).toBe(saved);
  });

  // @scenario place=editor_raw_expression
  // @effects raw_expression_text_saved_as_translate_call
  it('일반 식에 번역 면제 데이터가 든 조각을 넣으면 식 전체가 raw 가 된다', () => {
    const out = save("{{a.on ? '$t:common.on' : '$t:common.off'}}", (node) => {
      if (node.kind === 'conditional') node.then = { kind: 'leaf', text: '{{raw:a.name}}' };
    });
    expect(out).toBe("{{raw:a.on ? a.name : $t('common.off')}}");
  });

  // @scenario place=editor_raw_expression
  // @effects raw_expression_reopens_in_parts
  it('줄바꿈 글자와 `??`·`||` 섞기가 저장 뒤에도 같은 식이다', () => {
    expect(save("{{raw:a.name + '\\n' + b.name}}")).toBe("{{raw:a.name + '\\n' + b.name}}");
    const out = save("{{raw:(a.name ?? b.name) || '-'}}");
    expect(new Function('a', 'b', `return ${out.slice(6, -2)}`)({ name: '' }, { name: 'x' })).toBe('-');
  });

  // @scenario place=editor_raw_expression
  // @effects raw_expression_text_saved_as_translate_call
  it('번역 면제 식의 `$t()` 호출도 참조로 센다', () => {
    const keys = collectReferencedCustomKeys([{ text: "{{raw:a ? $t('custom.home.4', { p0: b.name }) : $t(\"custom.home.5\")}}" }, { text: "{{raw:$t('common.save')}}" }]);
    expect([...keys].sort()).toEqual(['custom.home.4', 'custom.home.5']);
  });
});

describe('번들 화면의 번역 면제 식 전수', () => {
  const root = path.resolve(__dirname, '../../../../../../..');
  const files = execSync("git ls-files '*/_bundled/*.json' | grep -E '/(layouts|extensions)/'", { cwd: root, encoding: 'utf8', maxBuffer: 1 << 26 }).trim().split('\n');
  const tokens = new Set<string>();
  const walk = (value: unknown): void => {
    if (typeof value === 'string') for (const m of value.match(/\{\{raw:(?:[^}]|\}(?!\}))*\}\}/g) ?? []) tokens.add(m);
    else if (value && typeof value === 'object') Object.values(value).forEach(walk);
  };
  for (const file of files) walk(JSON.parse(readFileSync(path.join(root, file), 'utf8')));

  // @scenario place=editor_raw_expression
  // @effects editor_opens_raw_expression_in_parts, raw_expression_reopens_in_parts
  it('`raw:` 를 뺀 식이 열리면 붙은 식도 열리고, 저장·재열기에서 raw 와 구조를 지킨다', () => {
    expect(tokens.size).toBeGreaterThan(200);
    const problems: string[] = [];
    let opened = 0;
    for (const token of tokens) {
      const parsed = parseExpressionValue(token);
      if (!parsed.decomposed) {
        if (parseExpressionValue(`{{${token.slice(6)}`).decomposed) problems.push(`잠김: ${token}`);
        continue;
      }
      opened++;
      const saved = serializeValueNode(parsed.node, false, parsed.raw);
      const again = parseExpressionValue(saved);
      if (!saved.startsWith('{{raw:') || /['"]\$t:/.test(saved)) problems.push(`표기: ${token} → ${saved}`);
      if (!again.decomposed || serializeValueNode(again.node, false, again.raw) !== saved) problems.push(`재열기: ${token} → ${saved}`);
    }
    expect(problems).toEqual([]);
    expect(opened).toBeGreaterThan(50);
  });
});
