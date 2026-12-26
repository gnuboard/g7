/**
 * 번역 인자 식의 출처 목록
 *
 * 번역 엔진은 `$t:키|이름={{식}}` 의 인자 식을 계산한다. 렌더러는 바인딩을 값으로 바꾼 **뒤** 번역하므로, 데이터(회원 이름·
 * 게시글 제목 등)에 같은 모양의 글자가 들어 있으면 그 식까지 계산됐다. 그래서 계산할 수 있는 식을 레이아웃 원문에 글자 그대로
 * 적힌 것으로 한정한다. 이 모듈은 컴포넌트·액션 정의에서 그 목록을 모은다.
 *
 * 반드시 **해석 전 원문**을 넘긴다. 바인딩 결과나 행 데이터를 넘기면 막으려던 식이 출처가 된다.
 *
 * 목록에는 식 글자만 담고 값은 담지 않는다 — 화면이 바뀌어도 비울 필요가 없다.
 *
 * @since engine-v1.103.0
 */

import { scanBindings } from '../BindingShape';

/** 빈 목록 — 출처가 없는 정의가 함께 쓴다 */
const EMPTY_SOURCES: ReadonlySet<string> = new Set<string>();

/** 정의 객체별 결과 */
const definitionCache = new WeakMap<object, ReadonlySet<string>>();

/** 원문 문자열별 결과 (같은 원문을 행마다 다시 훑지 않는다) */
const stringCache = new Map<string, ReadonlySet<string>>();
const STRING_CACHE_LIMIT = 2000;

/**
 * 원문에서 `{{…}}` 조각을 모읍니다. 식 안의 글자에 든 안쪽 조각도 모은다.
 *
 * @param source 원문 (또는 식)
 * @param out 모을 곳
 * @returns void
 */
function collectFragments(source: string, out: Set<string>): void {
  for (const binding of scanBindings(source)) {
    out.add(source.slice(binding.start, binding.end));
    if (!binding.expr.includes('{{')) continue;
    collectFragments(binding.expr, out);
    // 글자 안의 `\'` 는 평가하면 `'` 가 된다 — 번역 엔진이 받는 모양도 함께 넣는다
    if (binding.expr.includes('\\')) {
      collectFragments(binding.expr.replace(/\\(.)/gs, '$1'), out);
    }
  }
}

/**
 * 원문 문자열 하나의 출처 목록을 구합니다.
 *
 * @param source 원문
 * @returns 출처 목록
 */
function collectFromString(source: string): ReadonlySet<string> {
  if (!source.includes('{{') || !source.includes('|') || !source.includes('$t:')) return EMPTY_SOURCES;
  const cached = stringCache.get(source);
  if (cached) return cached;

  const found = new Set<string>();
  collectFragments(source, found);
  if (stringCache.size >= STRING_CACHE_LIMIT) stringCache.clear();
  stringCache.set(source, found);
  return found;
}

/**
 * 정의(문자열·배열·객체)를 훑어 출처를 모읍니다.
 *
 * @param definition 해석 전 정의
 * @param out 모을 곳
 * @param visited 이미 훑은 객체 (순환 참조 방지)
 * @returns void
 */
function collectInto(definition: unknown, out: Set<string>, visited: Set<object>): void {
  if (typeof definition === 'string') {
    collectFromString(definition).forEach((fragment) => out.add(fragment));
    return;
  }
  if (!isPlainContainer(definition) || visited.has(definition)) return;
  visited.add(definition);
  for (const value of Object.values(definition)) collectInto(value, out, visited);
}

/**
 * 배열이나 일반 객체인지 봅니다 — DOM·React 요소·File 같은 실행 중 객체로 내려가지 않는다.
 *
 * @param value 대상
 * @returns 훑을 수 있으면 true
 */
function isPlainContainer(value: unknown): value is object {
  if (value === null || typeof value !== 'object') return false;
  if (Array.isArray(value)) return true;
  const proto = Object.getPrototypeOf(value);
  return (proto === Object.prototype || proto === null) && !('$$typeof' in value);
}

/**
 * 해석 전 정의에서 번역 인자로 계산해도 되는 식 목록을 구합니다.
 *
 * @param definition 해석 전 원문 — 문자열, 또는 props·액션 같은 정의 객체
 * @returns `{{…}}` 조각 목록 (글자 그대로)
 */
export function collectParamSources(definition: unknown): ReadonlySet<string> {
  if (typeof definition === 'string') return collectFromString(definition);
  if (!isPlainContainer(definition)) return EMPTY_SOURCES;

  const cached = definitionCache.get(definition);
  if (cached) return cached;
  const found = new Set<string>();
  collectInto(definition, found, new Set());
  const result = found.size > 0 ? found : EMPTY_SOURCES;
  definitionCache.set(definition, result);
  return result;
}

/**
 * 번역 엔진에 넘길 옵션을 만듭니다. 번역할 글자에 식이 없으면 정의를 훑지 않는다.
 *
 * @param text 번역할 글자
 * @param definition 해석 전 원문
 * @returns 번역 옵션, 식이 없으면 undefined
 */
export function paramSourceOptions(
  text: string,
  definition: unknown,
): { paramSources: ReadonlySet<string> } | undefined {
  return text.includes('{{') ? { paramSources: collectParamSources(definition) } : undefined;
}

/** 식에 적힌 번역 문구의 머리 — 뒤를 이어 붙이는 `'$t:' + 키`·`'$t:키|이름=' + 값` 도 머리로 알아본다 */
const AUTHORED_TOKEN = /\$t:[\w.:-]*/g;

/**
 * 식의 결과로 나온 번역 문구가 그 식에 적힌 것인지 봅니다.
 *
 * 액션 인자는 상태·요청 본문에 값으로 담긴다. 회원 이름·검색어 같은 데이터가 통째로 `$t:키` 모양이어도 작성자가 적은
 * 문구가 아니므로 번역하지 않는다.
 *
 * @param text 식의 결과 (`$t:` 로 시작하는 글자)
 * @param expression 해석 전 식
 * @returns 식에 적힌 문구로 시작하면 true
 */
export function isAuthoredTranslation(text: string, expression: string): boolean {
  return (expression.match(AUTHORED_TOKEN) ?? []).some((token) => text.startsWith(token));
}
