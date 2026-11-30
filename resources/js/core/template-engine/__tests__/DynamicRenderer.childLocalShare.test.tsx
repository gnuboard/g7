/**
 * 자식 렌더러 화면 문맥 `_local` 합성 — 같은 값 복사 줄이기 회귀 테스트
 *
 * 자식 렌더러는 `deepMergeState(부모 _local, 부모 _local 의 얕은 사본)` 으로 화면 문맥을 만든다. 값은 부모와 같은데
 * 렌더러마다 화면 상태의 일반 객체를 전부 새로 복사해, 렌더러가 많은 화면(관리자 환경설정 회원 탭 1,737개)에서
 * 키 1개에 이 병합만 0.3~0.5초가 들었다.
 *
 * 수정 뒤: 부모 `_local` 이 이미 「일반 객체로만 된」 병합 결과이고 dynamicState 가 그 얕은 사본이면 복사하지 않고
 * 부모 `_local` 을 그대로 쓴다. 루트 바로 아래 자식은 종전처럼 실제 병합을 한다(다시 그릴 때마다 새 객체).
 *
 * 잠그는 것:
 *  - 루트 바로 아래보다 깊은 렌더러는 같은 `_local` 객체를 함께 쓴다(수정 전: 렌더러마다 다른 복사본 — fail-first)
 *  - 모든 깊이에서 값은 종전 병합과 같다(일반 객체, 배열 참조, errors, forced 필드, Date 같은 일반 객체 아닌 값)
 *  - 다시 그리면 루트 바로 아래 자식이 새로 복사하므로 깊은 렌더러의 참조도 바뀐다
 *
 * 관찰 방법: 컴포넌트가 받는 props 는 바인딩으로 풀린 값이라 배열·객체가 새로 만들어져 참조 공유를 볼 수 없다.
 * 그래서 렌더러가 실제로 들고 있는 화면 문맥은 React 의 현재 fiber 트리에서 읽는다 — 자식 렌더러는 부모의
 * `extendedDataContext` 를 `dataContext` props 로 받으므로(DynamicRenderer renderChildren), 렌더러 X 의
 * `dataContext._local` 은 X 의 부모 렌더러가 합성한 `_local` 이다.
 *
 * @since engine-v1.99.4
 */

import React from 'react';
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { render, cleanup } from '@testing-library/react';
import DynamicRenderer, { ComponentDefinition } from '../DynamicRenderer';
import { ComponentRegistry } from '../ComponentRegistry';
import { DataBindingEngine } from '../DataBindingEngine';
import { TranslationEngine, TranslationContext } from '../TranslationEngine';
import { ActionDispatcher } from '../ActionDispatcher';
import { __resetExpressionCompileCacheForTests } from '../ExpressionCompileCache';
import { __resetEngineFlagsForTests } from '../EngineFlags';

/** 렌더마다 받은 value 를 tid 별로 모은다 */
const seen: Record<string, unknown[]> = {};

const Box: React.FC<{ tid?: string; children?: React.ReactNode }> = ({ tid, children }) => (
  <div data-testid={tid}>{children}</div>
);
const ObjProbe: React.FC<{ tid: string; value?: unknown }> = ({ tid, value }) => {
  (seen[tid] ||= []).push(value);
  return <span data-testid={tid}>{JSON.stringify(value)}</span>;
};

const box = (id: string, children: ComponentDefinition[]): ComponentDefinition => ({
  id, type: 'basic', name: 'Box', props: { tid: id }, children,
});
const probe = (id: string, expr: string): ComponentDefinition => ({
  id, type: 'basic', name: 'ObjProbe', props: { tid: id, value: expr },
});

/**
 * root ─┬─ p0                  (루트 바로 아래 자식: 실제 병합)
 *       └─ l1 ─┬─ p1           (깊이 2: 복사 생략)
 *              └─ l2 ── p2     (깊이 3: 복사 생략)
 */
const tree = (expr: string): ComponentDefinition => box('root', [
  probe('p0', expr),
  box('l1', [probe('p1', expr), box('l2', [probe('p2', expr)])]),
]);

const last = (tid: string) => {
  const list = seen[tid] || [];
  return list[list.length - 1];
};

/**
 * 현재 커밋된 fiber 트리에서 componentDef.id 별 렌더러 props 를 모은다.
 * 컨테이너가 가리키는 HostRoot fiber 는 처음 만든 것이라 다시 그린 뒤에는 alternate 일 수 있다 — FiberRoot.current 에서 시작한다.
 */
function rendererPropsById(container: HTMLElement): Map<string, any> {
  const key = Object.keys(container).find((k) => k.startsWith('__reactContainer$'));
  const hostRoot = key ? (container as any)[key] : null;
  const current = hostRoot?.stateNode?.current ?? hostRoot;
  const out = new Map<string, any>();
  const stack: any[] = current ? [current] : [];
  while (stack.length) {
    const fiber = stack.pop();
    const props = fiber.memoizedProps;
    const id = props?.componentDef?.id;
    if (id && props.dataContext && !out.has(id)) out.set(id, props);
    if (fiber.sibling) stack.push(fiber.sibling);
    if (fiber.child) stack.push(fiber.child);
  }
  return out;
}

/** 렌더러 tid 가 부모 렌더러에게서 받은 화면 문맥 `_local` (= 부모 렌더러가 합성한 `_local`) */
const receivedLocal = (container: HTMLElement, tid: string) => rendererPropsById(container).get(tid)?.dataContext?._local;

describe('[case:cache-25] DynamicRenderer — 자식 렌더러 _local 합성의 같은 값 복사 생략 (engine-v1.99.4)', () => {
  let registry: ComponentRegistry;
  let bindingEngine: DataBindingEngine;
  let translationEngine: TranslationEngine;
  let actionDispatcher: ActionDispatcher;
  let translationContext: TranslationContext;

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

  beforeEach(() => {
    for (const k of Object.keys(seen)) delete seen[k];
    delete (window as any).__g7ForcedLocalFields;
    __resetExpressionCompileCacheForTests();
    __resetEngineFlagsForTests();
    registry = ComponentRegistry.getInstance();
    (registry as any).registry = {
      Box: { component: Box, metadata: { name: 'Box', type: 'basic' } },
      ObjProbe: { component: ObjProbe, metadata: { name: 'ObjProbe', type: 'basic' } },
    };
    bindingEngine = new DataBindingEngine();
    translationEngine = new TranslationEngine();
    actionDispatcher = new ActionDispatcher({ navigate: vi.fn() });
    translationContext = { templateId: 'test-template', locale: 'ko' };
  });

  afterEach(() => {
    cleanup();
    delete (window as any).__g7ForcedLocalFields;
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_shared_below_first_level
   */
  it('깊이 2 이하 렌더러는 같은 _local 객체를 함께 쓰고, 값은 루트 _local 과 같다', () => {
    const local = { form: { member: { max: 8, tags: ['a'] }, title: 't' }, items: [1, 2] };
    const { container } = render(el(tree('{{_local.form}}'), { _local: local }));

    // 컴포넌트가 받는 값은 모든 깊이에서 루트와 같다
    for (const tid of ['p0', 'p1', 'p2']) {
      expect(last(tid)).toStrictEqual(local.form);
    }

    const rootLocal = receivedLocal(container, 'p0'); // root 가 합성한 _local
    const l1Local = receivedLocal(container, 'p1'); // l1(루트 바로 아래 자식)이 합성한 _local
    const l2Local = receivedLocal(container, 'p2'); // l2(깊이 2)가 합성한 _local
    expect(rootLocal).toBeTruthy();
    // 루트 바로 아래 자식은 종전처럼 실제로 병합해 새 객체를 만든다
    expect(l1Local).not.toBe(rootLocal);
    expect(l1Local.form).not.toBe(rootLocal.form);
    // 깊이 2 는 l1 이 만든 _local 을 그대로 쓴다 — 수정 전에는 렌더러마다 다른 복사본이었다(fail-first)
    expect(l2Local).toBe(l1Local);
    // 값은 모든 깊이에서 같고, 배열은 종전처럼 깊이마다 같은 참조로 내려간다
    expect(l2Local).toStrictEqual(rootLocal);
    expect(l2Local.form.member.tags).toBe(rootLocal.form.member.tags);
    expect(l2Local.items).toBe(rootLocal.items);
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_fresh_on_rerender
   */
  it('다시 그리면 루트 바로 아래 자식이 새로 복사하므로 깊은 렌더러의 참조도 바뀐다', () => {
    const def = tree('{{_local.form}}');
    const local = { form: { member: { max: 8 } } };
    const { container, rerender } = render(el(def, { _local: local }));
    const before = receivedLocal(container, 'p2');
    rerender(el(def, { _local: { form: { member: { max: 9 } } } }));
    const after = receivedLocal(container, 'p2');
    expect(after).not.toBe(before);
    expect(after.form).not.toBe(before.form);
    expect(after.form.member.max).toBe(9);
    expect((last('p2') as any).member.max).toBe(9);
    // 다시 그린 뒤에도 깊이 2 는 l1 의 새 _local 을 함께 쓴다
    expect(after).toBe(receivedLocal(container, 'p1'));
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_iteration_rows_same_values
   */
  it('반복 행 아래 렌더러도 행 변수와 _local 값을 종전처럼 받고, 행 문맥의 _local 은 l1 이 만든 것을 함께 쓴다', () => {
    const def = box('root', [
      box('l1', [{
        id: 'row', type: 'basic', name: 'Box', props: { tid: 'row' },
        iteration: { source: '{{_local.rows}}', item_var: 'r', index_var: 'i' },
        children: [{ id: 'cell', type: 'basic', name: 'ObjProbe', props: { tid: 'cell', value: '{{[r.v, i, _local.form.title]}}' } }],
      }]),
    ]);
    const { container } = render(el(def, { _local: { rows: [{ v: 'a' }, { v: 'b' }], form: { title: 't' } } }));
    expect(seen.cell?.slice(-2)).toStrictEqual([['a', 0, 't'], ['b', 1, 't']]);
    // cell 렌더러가 받은 행 문맥의 _local 은 l1 이 만든 _local 과 같은 객체다(행 문맥은 부모 문맥에 행 변수만 더한 사본)
    const l1Local = receivedLocal(container, 'row');
    expect(receivedLocal(container, 'cell')).toBe(l1Local);
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_mismatched_generation_merges
   */
  it('dataContext 와 세대가 다른 componentContext 를 받은 렌더러(슬롯 등록 문맥 + 지금 문맥)는 종전처럼 병합한다', () => {
    // 표식이 붙은 _local 을 얻는다 — l1(루트 바로 아래 자식)이 합성한 값
    const { container } = render(el(tree('{{_local.form}}'), { _local: { form: { title: 't', keep: 1 } } }));
    const marked = receivedLocal(container, 'p1');
    cleanup();
    for (const k of Object.keys(seen)) delete seen[k];

    // SlotContainer 처럼 등록 때 붙잡은 dataContext 와 다른 세대의 componentContext.state 를 함께 넘긴다
    const otherState = { ...marked, form: { title: 'newer' } };
    render(
      <DynamicRenderer
        componentDef={probe('slotProbe', '{{_local.form}}')}
        dataContext={{ _local: marked }}
        parentComponentContext={{ state: otherState, setState: vi.fn() }}
        translationContext={translationContext}
        registry={registry}
        bindingEngine={bindingEngine}
        translationEngine={translationEngine}
        actionDispatcher={actionDispatcher}
        isRootRenderer={false}
      />
    );
    // 종전 병합: deepMergeState(marked, otherState) — state 값이 앞서고 base 에만 있는 키는 남는다
    expect(last('slotProbe')).toStrictEqual({ title: 'newer', keep: 1 });
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_forced_fields_applied
   */
  it('forced 필드가 있으면 모든 깊이에서 forced 값이 보이고 나머지 값은 그대로다', () => {
    (window as any).__g7ForcedLocalFields = { form: { member: { max: 'forced' } } };
    const local = { form: { member: { max: 8, min: 1 }, title: 't' } };
    render(el(tree('{{_local.form}}'), { _local: local }));
    for (const tid of ['p0', 'p1', 'p2']) {
      expect(last(tid)).toStrictEqual({ member: { max: 'forced', min: 1 }, title: 't' });
    }
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_errors_reference_kept
   */
  it('errors 는 종전처럼 같은 참조로 내려간다', () => {
    const errors = { 'form.title': ['필수'] };
    const { container } = render(el(tree('{{_local.errors}}'), { _local: { errors, form: { title: '' } } }));
    const rootErrors = receivedLocal(container, 'p0').errors;
    expect(rootErrors).toStrictEqual(errors);
    for (const tid of ['p0', 'p1', 'p2']) {
      expect(last(tid)).toStrictEqual(errors);
      // 렌더러가 들고 있는 errors 는 깊이마다 같은 참조다(병합이 errors 아래로 들어가지 않는다 — 종전과 같다)
      expect(receivedLocal(container, tid).errors).toBe(rootErrors);
    }
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_non_plain_converted_as_before
   */
  it('Date 같은 일반 객체가 아닌 값은 종전처럼 루트 아래 첫 병합에서 일반 객체로 바뀐다 — 모든 깊이 같은 모양', () => {
    const when = new Date(0);
    render(el(tree('{{_local.meta.when}}'), { _local: { meta: { when } } }));
    for (const tid of ['p0', 'p1', 'p2']) {
      const v = last(tid);
      expect(v instanceof Date).toBe(false);
      expect(v).toStrictEqual({});
    }
  });

  /**
   * @scenario layer=render_local
   * @effects child_local_forced_non_plain_falls_back
   */
  it('forced 필드에 일반 객체가 아닌 값이 있으면 그 아래 자식은 종전처럼 실제 병합한다 — 값이 종전과 같다', () => {
    const when = new Date(0);
    (window as any).__g7ForcedLocalFields = { meta: { when } };
    render(el(tree('{{_local.meta.when}}'), { _local: { meta: { when: 'x' } } }));
    // 루트·p0: forced 의 Date 가 원시값 자리에 그대로 들어간다. 그 아래 자식은 얕은 사본 병합이 Date 를 {} 로 바꾼 뒤 다시 forced 를 얹는다
    // (대상이 객체 {} 이고 forced 값이 Date 라 깊은 병합이 {} 를 펼친다 — 종전 동작)
    const p0 = last('p0');
    const p1 = last('p1');
    const p2 = last('p2');
    expect(p0).toStrictEqual({});
    expect(p1).toStrictEqual(p0);
    expect(p2).toStrictEqual(p0);
  });
});
