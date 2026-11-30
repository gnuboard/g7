/**
 * computed 스코프 물려받기 — 반복 행 문맥 회귀 테스트
 *
 * 반복(iteration)·정렬 목록(sortable)은 행마다 `{ ...부모 문맥, 행 변수 }` 를 만들어 넘긴다. 수정 전에는
 * 물려받기 조건 (a) 「부모가 넘긴 문맥 그대로」 가 같은 객체 비교라, 행 아래 첫 렌더러마다 computed 전체를
 * 다시 계산했다. 정렬 목록에 `wrapperElement` 가 있으면 itemTemplate 의 자식(Td 등)이 각각 첫 렌더러라
 * 칸마다 계산했다(관리자 환경설정 회원 탭: 키 1개에 1,140회).
 *
 * 수정 뒤: 행 문맥이 「부모 문맥 + 행 변수」 이고 computed 정의가 그 행 변수를 읽지 않으면 부모 값을 물려받는다.
 * 읽으면(또는 판정할 수 없으면) 종전대로 행마다 계산한다.
 *
 * 횟수 세는 법: `DataBindingEngine.prototype.evaluateExpression` spy(원 구현 유지)로 computed 식의 고유
 * 표식 리터럴이 든 호출만 센다.
 *
 * @since engine-v1.99.3
 */

import React from 'react';
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import DynamicRenderer, { ComponentDefinition } from '../DynamicRenderer';
import { ComponentRegistry } from '../ComponentRegistry';
import { DataBindingEngine } from '../DataBindingEngine';
import { TranslationEngine, TranslationContext } from '../TranslationEngine';
import { ActionDispatcher } from '../ActionDispatcher';
import { __resetExpressionCompileCacheForTests } from '../ExpressionCompileCache';
import { __resetEngineFlagsForTests, setEngineFlags } from '../EngineFlags';

const Box: React.FC<{ tid?: string; children?: React.ReactNode }> = ({ tid, children }) => (
  <div data-testid={tid}>{children}</div>
);
const Probe: React.FC<{ tid?: string; value?: unknown }> = ({ tid, value }) => (
  <span data-testid={tid}>{String(value)}</span>
);
const Tbody: React.FC<{ children?: React.ReactNode }> = ({ children }) => (
  <table><tbody>{children}</tbody></table>
);
const Td: React.FC<{ tid?: string; children?: React.ReactNode }> = ({ tid, children }) => (
  <td data-testid={tid}>{children}</td>
);

const box = (id: string, children: ComponentDefinition[], extra: Partial<ComponentDefinition> = {}): ComponentDefinition => ({
  id, type: 'basic', name: 'Box', props: { tid: id }, children, ...extra,
});
const probe = (id: string, expr: string): ComponentDefinition => ({
  id, type: 'basic', name: 'Probe', props: { tid: id, value: expr },
});

const items = ['r1', 'r2', 'r3', 'r4', 'r5'].map((label, i) => ({ id: i + 1, label }));

describe('[case:cache-23] DynamicRenderer — 반복 행 문맥의 computed 물려받기', () => {
  let registry: ComponentRegistry;
  let bindingEngine: DataBindingEngine;
  let translationEngine: TranslationEngine;
  let actionDispatcher: ActionDispatcher;
  let translationContext: TranslationContext;
  let spy: ReturnType<typeof vi.spyOn>;

  const count = (marker: string) => spy.mock.calls.filter((c: unknown[]) => c[0] === marker).length;

  const el = (def: ComponentDefinition, dataContext: any) => (
    <DynamicRenderer
      componentDef={def}
      dataContext={dataContext}
      translationContext={translationContext}
      registry={registry}
      bindingEngine={bindingEngine}
      translationEngine={translationEngine}
      actionDispatcher={actionDispatcher}
    />
  );

  /** iteration 5항목 × 자식 2(computed 소비 1 + 행 값 1) */
  const iterTree = (): ComponentDefinition => box('root', [
    {
      id: 'item', type: 'basic', name: 'Box', props: { tid: 'item' },
      iteration: { source: '_local.items', item_var: 'row', index_var: 'rowIdx' },
      children: [probe('ia', '{{_computed.c}}'), probe('ib', '{{row.label}}')],
    } as any,
  ]);

  /** sortable(wrapperElement=tr) 5행 × Td 3 — 회원 탭 회원 항목 표와 같은 모양 */
  const sortableTree = (): ComponentDefinition => ({
    id: 'tbody', type: 'basic', name: 'Tbody',
    sortable: { source: '{{_local.items}}', itemVar: 'row', itemKey: 'id', indexVar: 'rowIdx', wrapperElement: 'tr' },
    itemTemplate: {
      type: 'basic', name: 'Fragment',
      children: ['a', 'b', 'c'].map((k) => ({
        type: 'basic', name: 'Td', props: { tid: `td-${k}` },
        children: [probe(`v-${k}`, '{{_computed.c}}')],
      })),
    },
  } as any);

  const rerenderWith = (def: ComponentDefinition, definitions: Record<string, unknown>, extraLocal: Record<string, any> = {}) => {
    const ctx = { _local: { n: 1, items, ...extraLocal }, _computedDefinitions: definitions, _computed: {} };
    const { rerender } = render(el(def, ctx));
    spy.mockClear();
    rerender(el(def, { ...ctx, _local: { ...ctx._local, n: 2 } }));
  };

  beforeEach(() => {
    delete (window as any).__g7ForcedLocalFields;
    __resetExpressionCompileCacheForTests();
    __resetEngineFlagsForTests();
    registry = ComponentRegistry.getInstance();
    (registry as any).registry = {
      Box: { component: Box, metadata: { name: 'Box', type: 'basic' } },
      Probe: { component: Probe, metadata: { name: 'Probe', type: 'basic' } },
      Tbody: { component: Tbody, metadata: { name: 'Tbody', type: 'basic' } },
      Td: { component: Td, metadata: { name: 'Td', type: 'basic' } },
    };
    bindingEngine = new DataBindingEngine();
    translationEngine = new TranslationEngine();
    actionDispatcher = new ActionDispatcher({ navigate: vi.fn() });
    translationContext = { templateId: 'test-template', locale: 'ko' };
    spy = vi.spyOn(DataBindingEngine.prototype, 'evaluateExpression');
  });

  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
    __resetEngineFlagsForTests();
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_inherited_through_iteration_row
   */
  it('① iteration: 행 변수를 읽지 않는 computed 는 루트 1회만 계산하고 모든 행이 같은 값을 그린다', () => {
    const M = '_local.n + 9100001';
    rerenderWith(iterTree(), { c: `{{${M}}}` });

    expect(count(M)).toBe(1); // 수정 전: 루트 1 + 항목 루트 5 = 6
    expect(screen.getAllByTestId('ia').map((e) => e.textContent)).toEqual(Array(5).fill('9100003'));
    expect(screen.getAllByTestId('ib').map((e) => e.textContent)).toEqual(['r1', 'r2', 'r3', 'r4', 'r5']);
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_inherited_through_sortable_row
   */
  it('② sortable(wrapperElement): 5행 × Td 3 이어도 computed 는 루트 1회만 계산한다', () => {
    const M = '_local.n + 9100002';
    rerenderWith(sortableTree(), { c: `{{${M}}}` });

    expect(count(M)).toBe(1); // 수정 전: 루트 1 + Td 15 = 16
    for (const k of ['a', 'b', 'c']) {
      expect(screen.getAllByTestId(`v-${k}`).map((e) => e.textContent)).toEqual(Array(5).fill('9100004'));
    }
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_reading_row_var_recomputes
   */
  it('③ 행 변수(item_var)를 읽는 computed 는 종전대로 행마다 계산해 행별 값을 그린다', () => {
    const M = "(row ? row.label : 'none') + '#9100005'";
    rerenderWith(iterTree(), { c: `{{${M}}}` });

    expect(count(M)).toBe(6); // 루트 1 + 항목 5
    expect(screen.getAllByTestId('ia').map((e) => e.textContent))
      .toEqual(['r1#9100005', 'r2#9100005', 'r3#9100005', 'r4#9100005', 'r5#9100005']);
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_reading_index_var_recomputes
   */
  it('④ 순번 변수(index_var)와 자동 변수({item_var}_index)를 읽는 computed 도 행마다 계산한다', () => {
    const MA = "(rowIdx ?? -1) + 9100006";
    const MB = "(row_index ?? -1) + 9100007";
    rerenderWith(iterTree(), { c: `{{${MA}}}`, d: `{{${MB}}}` });

    expect(count(MA)).toBe(6);
    expect(count(MB)).toBe(6);
    expect(screen.getAllByTestId('ia').map((e) => e.textContent))
      .toEqual(['9100006', '9100007', '9100008', '9100009', '9100010']);
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_function_param_named_like_row_still_inherits
   */
  it('⑤ 식 안 함수 인자 이름이 행 변수와 같아도(바깥 row 를 읽지 않음) 물려받는다 — 회원 탭 thumbnailPresetErrors 모양', () => {
    const M = "_local.items.map(function(row) { return row.label; }).join(',') + _local.n + '#9100011'";
    rerenderWith(sortableTree(), { c: `{{${M}}}` });

    expect(count(M)).toBe(1);
    expect(screen.getAllByTestId('v-a').map((e) => e.textContent)).toEqual(Array(5).fill('r1,r2,r3,r4,r52#9100011'));
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_shadowed_context_key_recomputes
   */
  it('⑥ 행 변수가 부모 문맥 키를 가리고 computed 가 그 이름을 읽으면 행마다 계산한다(가려진 값이 행 값)', () => {
    const M = "(row && row.label ? row.label : 'outer') + '#9100012'";
    const def = iterTree();
    const ctx = { row: { label: 'outer' }, _local: { n: 1, items }, _computedDefinitions: { c: `{{${M}}}` }, _computed: {} };
    const { rerender } = render(el(def, ctx));
    spy.mockClear();
    rerender(el(def, { ...ctx, _local: { n: 2, items } }));

    expect(count(M)).toBe(6);
    expect(screen.getAllByTestId('ia').map((e) => e.textContent))
      .toEqual(['r1#9100012', 'r2#9100012', 'r3#9100012', 'r4#9100012', 'r5#9100012']);
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_unanalyzable_definition_recomputes
   */
  it('⑦ 판정할 수 없는 정의(파이프·$switch)가 행 변수 이름을 담으면 보수적으로 행마다 계산한다', () => {
    const MP = "row.label + '#9100013' | uppercase";
    rerenderWith(iterTree(), { c: `{{${MP}}}` });
    // 파이프 식은 evaluatePipeExpression 경로라 evaluateExpression 으로 세지 않고, 화면 값으로 행별 계산을 확인한다
    expect(screen.getAllByTestId('ia').map((e) => e.textContent))
      .toEqual(['R1#9100013', 'R2#9100013', 'R3#9100013', 'R4#9100013', 'R5#9100013']);

    cleanup();
    const SW = { $switch: '{{row.label}}', $cases: { r1: 'first' }, $default: 'other' };
    rerenderWith(iterTree(), { c: SW });
    expect(screen.getAllByTestId('ia').map((e) => e.textContent)).toEqual(['first', 'other', 'other', 'other', 'other']);
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_inheritance_flag_off_restores_old_path
   */
  it('⑧ 안전 스위치(computedScopeInheritance)를 끄면 종전처럼 행마다 계산한다', () => {
    setEngineFlags({ computedScopeInheritance: false });
    const M = '_local.n + 9100014';
    rerenderWith(sortableTree(), { c: `{{${M}}}` });

    expect(count(M)).toBe(31); // 스위치를 끄면 물려받기 자체가 없어 루트 1 + Td 15 + 칸 안 Probe 15
    expect(screen.getAllByTestId('v-b').map((e) => e.textContent)).toEqual(Array(5).fill('9100016'));
  });

  /**
   * @scenario layer=render_scope
   * @effects computed_shadow_verification_matches_on_iteration
   */
  it('⑨ 그림자 검증(verifyComputedInheritance)에서 행 문맥 물려받기가 계산값과 어긋나지 않는다', () => {
    setEngineFlags({ verifyComputedInheritance: true });
    const errorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
    rerenderWith(sortableTree(), { c: '{{_local.n + 9100017}}', d: "{{_local.items.map(function(row) { return row.id; }).length}}" });

    expect(errorSpy.mock.calls.filter((c) => String(c[0]).includes('computed-scope-mismatch'))).toHaveLength(0);
    expect(screen.getAllByTestId('v-c').map((e) => e.textContent)).toEqual(Array(5).fill('9100019'));
  });
});
