/**
 * 입력칸 값의 번역 면제 판정
 *
 * 입력칸에 든 글자는 사용자가 쓴 것이라 `$t:키` 모양이어도 번역하지 않는다. 번역하면 칸에 다른 문구가 보이고, 그대로 저장하면
 * 원래 글자가 그 문구로 바뀐다. 다만 화면 정의가 안내 문구를 값으로 직접 적은 식(`{{켜짐 ? '$t:a' : '$t:b'}}`)은 번역한다.
 *
 * 선택 칸(`Select`·`RadioGroup`)과 보이기용 복합 컴포넌트는 넣지 않는다 — 값이 항목 표나 이름표라 언어 파일의 키일 수 있다.
 * 목록에 없는 컴포넌트에서 사용자 글자를 값으로 넘길 때는 `{{raw:식}}` 을 쓴다.
 *
 * @since engine-v1.103.2
 */

/** 사용자가 글자를 치는 컴포넌트 */
const TEXT_ENTRY_COMPONENTS: ReadonlySet<string> = new Set(['Input', 'Textarea', 'PasswordInput', 'MultilingualInput', 'HtmlEditor']);

/**
 * 이 prop 의 해석 결과를 번역하지 않고 그대로 둘지 판정합니다.
 *
 * @param componentName 컴포넌트 이름
 * @param propName prop 이름
 * @param definition 해석 전 원문
 * @returns 입력칸의 값이고 원문에 `$t:` 가 직접 적혀 있지 않으면 true
 */
export function isUserEnteredValue(componentName: string | undefined, propName: string, definition: unknown): boolean {
  return (propName === 'value' || propName === 'defaultValue')
    && typeof definition === 'string'
    && definition.includes('{{')
    && !definition.includes('$t:')
    && TEXT_ENTRY_COMPONENTS.has(componentName ?? '');
}
