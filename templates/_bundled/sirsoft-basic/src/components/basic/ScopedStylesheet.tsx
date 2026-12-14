/**
 * ScopedStylesheet 컴포넌트
 *
 * 받은 주소의 스타일 파일을 문서 머리(`<head>`)에 `<link rel="stylesheet">` 하나로 붙이고, 이 컴포넌트가 화면에서
 * 사라지거나 주소가 바뀌면 그 링크를 뗀다. 기획전 본문 구역처럼 운영자가 쓴 스타일을 서버가 구역 안으로 가둬
 * 같은 출처의 스타일 파일로 내줄 때 쓴다.
 *
 * 페이지 안에 `<style>` 요소를 만들지 않는다 — 코어 콘텐츠 보안 정책(CSP)이 `style-src-elem 'self'` 로 페이지 안
 * `<style>` 요소를 막고, 같은 출처의 스타일 파일은 허용하기 때문이다.
 *
 * 주소는 같은 출처일 때만 붙인다. 주소가 레이아웃 prop 이라 레이아웃 편집으로 바깥 주소를 넣을 수 있는데, 바깥
 * 스타일 파일은 선택자로 화면 값을 읽어 내보낼 수 있다(CSS 주입). 판정은 `isSameOriginRequest`(코어 판정 우선).
 *
 * 그리는 것은 없다(`null`).
 */

import React, { useEffect } from 'react';
import { isSameOriginRequest } from '../../support/sameOriginRequest';

/** 이 컴포넌트가 붙인 링크 표식 — 시험·진단에서 다른 스타일 링크와 가른다 */
export const SCOPED_STYLESHEET_ATTR = 'data-g7-scoped-stylesheet';

export interface ScopedStylesheetProps {
  /** 스타일 파일 주소 (같은 출처). 비우면 아무것도 붙이지 않는다 */
  href?: string | null;
  /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) — 그릴 요소가 없어 쓰지 않는다 */
  id?: string;
}

/**
 * 스타일 파일 링크를 문서 머리에 붙였다 떼는 컴포넌트.
 *
 * @param props 컴포넌트 props
 * @returns 그리는 것 없음
 */
export const ScopedStylesheet: React.FC<ScopedStylesheetProps> = ({ href }) => {
  useEffect(() => {
    if (typeof href !== 'string' || href.trim() === '' || typeof document === 'undefined') {
      return undefined;
    }
    if (!isSameOriginRequest(href)) {
      return undefined;
    }

    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.setAttribute(SCOPED_STYLESHEET_ATTR, '');
    document.head.appendChild(link);

    return () => {
      link.remove();
    };
  }, [href]);

  return null;
};

export default ScopedStylesheet;
