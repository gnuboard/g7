import { default as React } from 'react';
export interface MoreLinkProps {
    /** 이동할 주소 */
    href: string;
    /** 보이는 글자 */
    label?: string;
    /** 무엇의 더보기인지 — 읽어 주는 이름 앞에 붙는다 */
    context?: string;
}
/**
 * 「더보기」 링크를 그립니다.
 *
 * @param props 링크 속성
 * @return 링크
 */
export declare const MoreLink: React.FC<MoreLinkProps>;
