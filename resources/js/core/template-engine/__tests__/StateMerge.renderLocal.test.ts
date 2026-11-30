/**
 * helpers/StateMerge — 렌더러 화면 문맥 `_local` 합성 함수의 입력 모양별 동치 테스트
 *
 * `mergeChildRenderLocal`·`mergeForcedRenderLocal` 은 `deepMergeState` 와 같은 값을 돌려줘야 한다. 표식 있는 값은 복사를
 * 건너뛰므로, 부모 → 자식 → 손자 사슬을 종전 방식(깊이마다 deepMergeState + forced 병합)과 새 방식으로 각각 만들어
 * 깊이마다 구조·값이 같은지(toStrictEqual — 원형·undefined 키까지) 본다.
 *
 * @since engine-v1.99.4
 */

import { describe, it, expect } from 'vitest';
import {
  deepMergeState,
  isPlainOnlyState,
  isShallowCopyOf,
  mergeChildRenderLocal,
  mergeForcedRenderLocal,
} from '../helpers/StateMerge';

class Money {
  constructor(public amount: number) {}
}

/** 종전 방식: 자식마다 deepMergeState(부모, 부모 얕은 사본) 뒤 forced 병합 */
function oldChain(rootLocal: Record<string, any>, forced: Record<string, any> | undefined, depth: number) {
  const levels: Record<string, any>[] = [];
  let parent = forced ? deepMergeState(rootLocal, forced) : rootLocal;
  for (let i = 0; i < depth; i++) {
    let local = deepMergeState(parent, { ...parent });
    if (forced) local = deepMergeState(local, forced);
    levels.push(local);
    parent = local;
  }
  return levels;
}

/** 새 방식: 렌더러와 같은 순서로 mergeChildRenderLocal → mergeForcedRenderLocal */
function newChain(rootLocal: Record<string, any>, forced: Record<string, any> | undefined, depth: number) {
  const levels: Record<string, any>[] = [];
  let parent = forced ? mergeForcedRenderLocal(rootLocal, forced) : rootLocal;
  for (let i = 0; i < depth; i++) {
    let local = mergeChildRenderLocal(parent, { ...parent });
    if (forced) local = mergeForcedRenderLocal(local, forced);
    levels.push(local);
    parent = local;
  }
  return levels;
}

const SHAPES: Array<[string, () => Record<string, any>, (() => Record<string, any>) | undefined]> = [
  ['일반 객체·배열·원시값', () => ({ form: { a: 1, b: { c: 'x' }, list: [1, { d: 2 }] }, n: null, u: undefined, f: () => 1 }), undefined],
  ['errors 아래 Date·클래스 인스턴스', () => ({ errors: { when: new Date(0), m: new Money(1) }, form: { a: 1 } }), undefined],
  ['Date·Map·클래스 인스턴스·원형 없는 객체', () => ({ meta: { when: new Date(0), map: new Map([[1, 2]]), m: new Money(3), bare: Object.assign(Object.create(null), { k: 1 }) } }), undefined],
  ['숫자 키 객체', () => ({ rows: { 0: { a: 1 }, 1: { a: 2 } } }), undefined],
  ['기호 키', () => ({ [Symbol.for('g7.test')]: { s: 1 }, form: { a: 1 } }), undefined],
  ['일반 객체 forced', () => ({ form: { a: 1, b: { c: 'x' } }, hasChanges: false }), () => ({ form: { b: { c: 'y' } }, hasChanges: true })],
  ['forced 에 Date', () => ({ form: { when: 'x' } }), () => ({ form: { when: new Date(0) } })],
  ['forced 가 배열 칸을 숫자 키로', () => ({ form: { options: [{ v: 1 }, { v: 2 }] } }), () => ({ form: { options: { 1: { v: 9 } } } })],
  ['forced errors 교체', () => ({ errors: { a: ['x'] }, form: { a: 1 } }), () => ({ errors: { b: ['y'] } })],
];

describe('[case:cache-25] StateMerge 렌더 문맥 합성 — 입력 모양별로 종전 병합과 같은 값 (engine-v1.99.4)', () => {
  for (const [label, makeLocal, makeForced] of SHAPES) {
    /**
     * @scenario layer=state_merge
     * @effects render_local_shape_chain_equivalence
     */
    it(`${label}: 깊이 1~4 모두 종전 사슬과 구조·값이 같다`, () => {
      const local = makeLocal();
      const forced = makeForced?.();
      const before = oldChain(local, forced, 4);
      const after = newChain(local, forced, 4);
      for (let i = 0; i < 4; i++) {
        expect(after[i]).toStrictEqual(before[i]);
      }
    });
  }

  /**
   * @scenario layer=state_merge
   * @effects render_local_marked_parent_returned
   */
  it('표식 있는 부모와 얕은 사본이면 복사하지 않고 부모를 그대로 돌려준다', () => {
    const root = { form: { a: 1 } };
    const level1 = mergeChildRenderLocal(root, { ...root });
    expect(level1).not.toBe(root);
    const level2 = mergeChildRenderLocal(level1, { ...level1 });
    expect(level2).toBe(level1);
  });

  /**
   * @scenario layer=state_merge
   * @effects render_local_unmarked_merges
   */
  it('표식이 없는 값(루트 합성 결과 등)은 얕은 사본이어도 실제로 병합한다', () => {
    const root = { form: { a: 1 } };
    expect(mergeChildRenderLocal(root, { ...root })).not.toBe(root);
  });

  /**
   * @scenario layer=state_merge
   * @effects render_local_non_copy_state_merges
   */
  it('dynamicState 가 얕은 사본이 아니면 종전대로 병합하고 표식도 달지 않는다', () => {
    const root = { form: { a: 1 } };
    const level1 = mergeChildRenderLocal(root, { ...root });
    const stale = { ...level1, form: { a: 2 } };
    const merged = mergeChildRenderLocal(level1, stale);
    expect(merged).toStrictEqual(deepMergeState(level1, stale));
    expect(merged.form.a).toBe(2);
    // 표식이 없으므로 그 아래 자식은 다시 실제로 병합한다
    expect(mergeChildRenderLocal(merged, { ...merged })).not.toBe(merged);
  });

  /**
   * @scenario layer=state_merge
   * @effects shallow_copy_predicate
   */
  it('isShallowCopyOf — 같은 키 집합·같은 참조만 참', () => {
    const base = { a: { x: 1 }, b: 2 };
    expect(isShallowCopyOf({ ...base }, base)).toBe(true);
    expect(isShallowCopyOf(base, base)).toBe(true);
    expect(isShallowCopyOf({ ...base, c: 1 }, base)).toBe(false);
    expect(isShallowCopyOf({ a: base.a }, base)).toBe(false);
    expect(isShallowCopyOf({ ...base, a: { x: 1 } }, base)).toBe(false);
    const hidden = { a: 1 };
    Object.defineProperty(hidden, 'b', { value: 2, enumerable: false });
    expect(isShallowCopyOf({ b: 2 }, hidden)).toBe(false);
    expect(isShallowCopyOf(null, base)).toBe(false);
    expect(isShallowCopyOf([1], [1])).toBe(false);
  });

  /**
   * @scenario layer=state_merge
   * @effects plain_only_predicate
   */
  it('isPlainOnlyState — 일반 객체 경로의 원형만 본다(배열 안·errors 아래 제외)', () => {
    expect(isPlainOnlyState({ a: { b: [new Date(0)] } })).toBe(true);
    expect(isPlainOnlyState({ errors: { when: new Date(0) } })).toBe(true);
    expect(isPlainOnlyState({ a: { when: new Date(0) } })).toBe(false);
    expect(isPlainOnlyState({ a: new Money(1) })).toBe(false);
    expect(isPlainOnlyState({ a: Object.create(null) })).toBe(false);
    const cyclic: Record<string, any> = { a: {} };
    cyclic.a.self = cyclic;
    expect(isPlainOnlyState(cyclic)).toBe(false);
  });
});
