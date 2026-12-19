/**
 * 상품 줄 머리의 「더보기」 링크 (sirsoft-basic 합성 컴포넌트 공용)
 *
 * 보통 클릭은 화면 안 이동, Ctrl·가운데 클릭은 새 탭이다(`LinkButton`).
 */

import React from 'react';
import { Icon } from '../components/basic/Icon';
import { Span } from '../components/basic/Span';
import { LinkButton } from './LinkButton';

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
export const MoreLink: React.FC<MoreLinkProps> = ({ href, label = '', context }) => (
  <LinkButton
    href={href}
    onNavigate={() => (window as any).G7Core?.dispatch?.({ handler: 'navigate', params: { path: href } })}
    aria-label={[context, label].filter(Boolean).join(' ') || undefined}
    data-testid="more-link"
    className="shrink-0 gap-1 text-sm font-medium text-blue-600 dark:text-blue-400 hover:underline"
  >
    <Span>{label}</Span>
    <Icon name="chevron-right" className="text-xs" />
  </LinkButton>
);
