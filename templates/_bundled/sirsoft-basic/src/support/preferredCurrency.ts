/**
 * 선호 통화 구독 — 상품 카드와 라벨 상품 진열의 목록 줄이 함께 쓴다
 */

import { useEffect, useState } from 'react';

/**
 * 선호 통화를 전역 상태에서 읽고, 변경을 구독하는 훅.
 *
 * 회귀 배경: 종전 `G7Core.state.get('preferredCurrency')` 는 key 를 무시하고
 * _global 전체 객체를 반환해(G7CoreGlobals: get: () => getGlobalState()) 통화 코드가
 * 아닌 객체가 들어가 multi_currency 조회가 항상 KRW 폴백되었고, 단발 get 이라 헤더에서
 * 통화를 바꿔도 카드가 리렌더되지 않았다(상품 리스트/검색/캐러셀 KRW 고정 결함).
 * → 전체 객체에서 `.preferredCurrency` 키로 접근 + state.subscribe 로 리렌더한다.
 *
 * 표시 통화 미설정 시에는 쇼핑몰 기본 통화로 폴백한다 — 특정 통화를 못 박으면
 * 그 통화를 쓰지 않는 상점에서 multi_currency 조회가 늘 빗나가 기준통화 폴백이 된다.
 *
 * @returns 현재 선호 통화 코드 (없으면 기본 통화, 그것도 없으면 빈 문자열)
 */
export const usePreferredCurrency = (): string => {
  const read = (): string => {
    const state = (window as any).G7Core?.state?.get?.();
    return (state && (state.preferredCurrency || state.defaultCurrency)) || '';
  };
  const [currency, setCurrency] = useState<string>(read);

  useEffect(() => {
    const subscribe = (window as any).G7Core?.state?.subscribe;
    // 구독 시점과 마운트 사이 변경분 보정
    setCurrency(read());
    if (typeof subscribe !== 'function') return;
    const unsubscribe = subscribe((state: Record<string, any>) => {
      setCurrency((state && (state.preferredCurrency || state.defaultCurrency)) || '');
    });
    return typeof unsubscribe === 'function' ? unsubscribe : undefined;
  }, []);

  return currency;
};
