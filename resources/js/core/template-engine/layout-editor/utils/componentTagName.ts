/**
 * componentTagName.ts — 편집기에 보이는 부품 태그 이름
 *
 * 확장 부품의 레지스트리 이름은 `{확장 식별자}.{이름}`(예 `sirsoft-ecommerce.LabelProducts`)이라, 요소 추가 카드와 끌기
 * 미리보기에 그대로 적으면 카드 폭에서 여러 줄로 접혀 읽기 어렵다. 보이는 태그는 마지막 점 뒤 이름만 쓰고, 전체 이름은
 * 마우스를 올리면 보이게(title) 한다. 검색·삽입·저장은 계속 전체 이름을 쓴다 — 이 함수는 표시에만 쓴다.
 *
 * @since engine-v1.101.1
 */

/**
 * 보이는 태그 글(`<LabelProducts>`)과 마우스를 올리면 보일 전체 이름을 돌려준다.
 *
 * @param name 레지스트리의 부품 이름
 * @return shown — 카드에 보일 글, full — 접두를 뗐을 때만 전체 이름 태그(아니면 undefined)
 */
export function componentTagName(name: string): { shown: string; full: string | undefined } {
  const dot = name.lastIndexOf('.');
  if (dot <= 0 || dot === name.length - 1) {
    return { shown: `<${name}>`, full: undefined };
  }

  return { shown: `<${name.slice(dot + 1)}>`, full: `<${name}>` };
}
