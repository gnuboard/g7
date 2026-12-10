/**
 * 반복 행 문맥의 computed 스코프 물려받기
 *
 * 반복(iteration)·정렬 목록(sortable)은 행마다 `{ ...부모 문맥, 행 변수 }` 를 만들어 자식 렌더러에 넘긴다.
 * 행 문맥은 부모 문맥과 다른 객체라 computed 스코프 물려받기(engine-v1.74.0)의 조건 「부모가 넘긴 문맥 그대로」 가
 * 거짓이 되어, 행 아래 첫 렌더러마다 computed 전체를 다시 계산했다. 정렬 목록에 `wrapperElement` 가 있으면
 * itemTemplate 의 자식(칸)이 각각 첫 렌더러라 칸마다 계산했다.
 *
 * 이 모듈은 행 문맥을 표시해 두고, 그 행 변수를 computed 정의가 바깥 문맥에서 읽지 않는지 판정한다.
 * 판정이 틀릴 때는 늘 "읽는다"(= 직접 계산) 쪽으로 틀린다.
 *
 * 편집기 번들은 `ComputedEvaluator` 를 직접 끌어 쓰고 바인딩 엔진·식 해석기는 코어 런타임에서 빌린다.
 * 식 해석기를 import 하는 이 판정을 `ComputedEvaluator` 와 나눠 둔 것은 편집기 번들에 해석기 사본이
 * 따로 실리지 않게 하려는 것이다(이 모듈은 DynamicRenderer 만 쓴다).
 *
 * @package G7
 * @subpackage Template Engine
 * @since engine-v1.99.3
 */

import { hasPipes } from '../PipeRegistry';
import { extractSingleBinding } from '../BindingShape';
import { collectFreeIdentifiers } from '../SafeExpressionEvaluator';
import { collectStrings } from './ComputedEvaluator';

/** 반복 행 문맥 → 그 행을 만든 부모 문맥과 행 변수 이름 */
const iterationScopes = new WeakMap<object, { base: object; names: readonly string[] }>();

/** 정의 객체 → (행 변수 이름 묶음 → 읽는지 여부) */
const readsNamesCache = new WeakMap<object, Map<string, boolean>>();

/**
 * 반복(iteration)·정렬 목록(sortable)이 만든 행 문맥을 표시한다.
 *
 * 행 문맥 객체를 키로 쓰는 WeakMap 이라 문맥이 버려지면 표시도 같이 사라지고, 스프레드로 손자 문맥에 옮겨 가지 않는다.
 *
 * @param context 행 문맥(새로 만든 객체)
 * @param base 행 문맥을 만든 부모 문맥(스프레드 원본)
 * @param names 행 문맥이 더한 변수 이름(item_var·index_var·`{item_var}_index` 등)
 * @return void
 */
export function markIterationContext(context: object, base: object, names: readonly string[]): void {
  iterationScopes.set(context, { base, names });
}

/**
 * 정규식 특수문자를 이스케이프한다.
 *
 * @param text 원문
 * @return 이스케이프한 문자열
 */
function escapeForRegExp(text: string): string {
  return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * 문자열 판정(보수적): 이름이 식별자 모양으로 나타나면 읽는다고 본다. 점 뒤 이름(`a.row`)만 뺀다.
 * 문자열 리터럴·함수 인자 안의 같은 이름도 "읽는다" 로 잡혀 물려받기를 끄는 쪽으로만 틀린다.
 *
 * @param text 정의 문자열
 * @param name 변수 이름
 * @return 나타나면 true
 */
function textMentionsName(text: string, name: string): boolean {
  return new RegExp(`(^|[^\\w$.])${escapeForRegExp(name)}(?![\\w$])`).test(text);
}

/**
 * 정의 1개가 이름 중 하나를 바깥 문맥에서 읽는지 판정한다. 확신이 없으면 true(읽는다)다.
 *
 * @param def computed 정의 1개
 * @param names 변수 이름
 * @return 읽으면(또는 판정 불가면) true
 */
function definitionReadsAnyName(def: unknown, names: readonly string[]): boolean {
  if (typeof def === 'string') {
    const trimmed = def.trim();
    // `{{ }}` 가 아닌 문자열은 원문 그대로 값이다(ComputedEvaluator 의 evaluateDefinition 과 같은 판정)
    if (!(trimmed.startsWith('{{') && trimmed.endsWith('}}'))) return false;
    const inner = extractSingleBinding(trimmed);
    if (inner !== null && !hasPipes(inner)) {
      const free = collectFreeIdentifiers(inner);
      if (free !== null) return names.some((n) => free.has(n));
    }
    return names.some((n) => textMentionsName(def, n));
  }
  if (def && typeof def === 'object') {
    // `$switch` 등 객체 정의는 키·값 문자열 전부를 보수적 문자열 판정으로 본다
    const texts: string[] = [];
    collectStrings(def, texts);
    return texts.some((t) => names.some((n) => textMentionsName(t, n)));
  }
  return false;
}

/**
 * computed 정의 중 하나라도 이름 중 하나를 바깥 문맥에서 읽는지 판정한다(정의 객체·이름 묶음별 1회 계산).
 *
 * @param definitions computed 정의 객체
 * @param names 확인할 변수 이름
 * @return 하나라도 읽으면(또는 판정 불가면) true
 */
export function definitionsReadAnyName(definitions: Record<string, unknown>, names: readonly string[]): boolean {
  const key = names.join('\u0000');
  let byNames = readsNamesCache.get(definitions);
  if (!byNames) {
    byNames = new Map();
    readsNamesCache.set(definitions, byNames);
  }
  const cached = byNames.get(key);
  if (cached !== undefined) return cached;
  const result = Object.values(definitions).some((def) => definitionReadsAnyName(def, names));
  byNames.set(key, result);
  return result;
}

/**
 * 문맥이 "부모 문맥에 행 변수만 더한 반복 행 문맥" 이고, computed 정의가 그 행 변수를 읽지 않는지 판정한다.
 *
 * 참이면 행 문맥의 computed 입력은 부모와 같다 — 행 변수를 뺀 나머지 키는 부모 문맥의 스프레드 사본이고
 * (`_local`·`_computed`·데이터 소스·스코프 토큰 포함), 정의는 행 변수를 읽지 않는다. 그래서 부모 값을 그대로 써도 결과가 같다.
 * 행 변수 이름이 부모 문맥의 키를 가리는 경우(데이터 소스와 같은 이름)도 정의가 그 이름을 읽으면 거짓이 되어 직접 계산한다.
 *
 * @param context 렌더러가 받은 문맥
 * @param parentDataContext 부모 렌더러의 확장 문맥(componentContext.parentDataContext)
 * @param definitions computed 정의 객체
 * @return 물려받아도 되면 true
 */
export function inheritsThroughIterationScope(
  context: object,
  parentDataContext: object | undefined,
  definitions: Record<string, unknown>,
): boolean {
  if (!parentDataContext) return false;
  const scope = iterationScopes.get(context);
  if (!scope || scope.base !== parentDataContext) return false;
  return !definitionsReadAnyName(definitions, scope.names);
}
