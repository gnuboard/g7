import React from 'react';

export interface FragmentProps {
  children?: React.ReactNode;
}

/**
 * Fragment 기본 컴포넌트 — 감싸는 DOM 요소 없이 자식만 그린다.
 *
 * 조각(partial)의 뿌리는 노드 하나여야 해서, 여러 형제 노드를 다른 화면과 함께 쓰려면 감싸개가 필요하다.
 * 감싸개 `div` 를 두면 그 자리의 DOM 구조(자식 수·flex 항목)가 바뀌므로 이 컴포넌트로 감싼다
 * (쿠폰 카드 본문 조각). 반복(`data-each`)에 쓰면 반복마다 감싸개 없이 자식들이 부모 안에 바로 놓인다
 * (기획전 상세의 구역 목록 — 따라오는 이동 줄이 구역 감싸개가 아니라 본문 칸을 기준으로 붙어 있게 한다).
 * 검색 봇 화면은 `seo-config.json` 의 `Fragment: { tag: "" }` 로 같은 결과를 낸다.
 *
 * @example
 * <fragment data-each="item in {{items}}">
 *   <span>{{item.name}}</span>
 * </fragment>
 */
export const Fragment: React.FC<FragmentProps> = ({ children }) => <>{children}</>;
