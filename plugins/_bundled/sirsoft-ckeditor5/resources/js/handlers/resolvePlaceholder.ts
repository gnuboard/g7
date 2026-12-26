/**
 * 편집기 자리 글을 화면 문구로 바꿉니다.
 *
 * 편집기 자리를 여는 화면은 자리 글을 `$t:키` 로 넘긴다. 엔진은 액션 인자에 실려 온 값의 `$t:` 를 번역하지 않으므로
 * (사용자가 쓴 글자가 문구로 바뀌지 않게, engine-v1.103.0) 받는 쪽인 여기서 키 하나로 된 값만 번역한다.
 *
 * @param value 화면이 넘긴 자리 글
 * @returns 번역한 자리 글. 키 하나가 아니거나 번역 함수가 없으면 받은 글자
 */
export function resolvePlaceholder(value: unknown): string {
    if (typeof value !== 'string') return '';

    const key = value.match(/^\$t:([a-zA-Z0-9._-]+)$/)?.[1];
    if (!key) return value;

    const translate = (window as any).G7Core?.t;

    return typeof translate === 'function' ? String(translate(key)) : value;
}
