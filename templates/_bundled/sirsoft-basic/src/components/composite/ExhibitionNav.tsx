/**
 * ExhibitionNav 컴포넌트 — 기획전 상세의 따라오는 이동 줄
 *
 * 1단은 탭(탭이 있을 때만), 2단은 제목 있는 상품 묶음의 이동 단추(가로로 넘긴다)다. 스크롤하면 사이트 헤더
 * (`.g7-site-header`) 바로 아래에 붙어 따라온다. 헤더 높이는 상수로 두지 않고 화면에 보이는 헤더 요소에서 읽는다
 * (넓은 화면·좁은 화면의 헤더가 다르고, 운영자 설정에 따라 높이가 바뀐다).
 *
 * - 탭을 누르면 `onTabChange(탭 id)` 를 부른다 — 주소(`?tab=`)를 바꾸는 이동은 레이아웃이 건다.
 * - 묶음 단추를 누르면 그 구역(`{sectionIdPrefix}{section_id}` id 를 가진 요소)이 헤더·이 줄 아래에 오도록 부드럽게 옮긴다.
 * - 스크롤하면 화면 위쪽을 지난 마지막 묶음의 단추에 현재 표시를 한다.
 * - `show` 가 거짓이면, 또는 탭이 없고 묶음이 1개 이하이면 그리지 않는다(서버 `nav.show` 와 같은 규칙).
 *
 * 폭에 따른 모양은 Tailwind 반응형 접두가 아니라 엔진 폭(`useViewportWidth`·`pickByWidth`)으로 고른다 —
 * 편집기 미리보기 폭과 엔진 `responsive` 경계를 따르기 위해서다.
 */

import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Nav } from '../basic/Nav';
import { Div } from '../basic/Div';
import { Button } from '../basic/Button';
import { Span } from '../basic/Span';
import type { EditorAttrs } from '../../types';
import { pickByWidth, useViewportWidth } from '../layout/viewportWidth';

/** 탭 하나 */
export interface ExhibitionNavTab {
  id: number | string;
  name: string;
}

/** 이동 항목 하나 — 제목 있는 상품 묶음 */
export interface ExhibitionNavItem {
  section_id: number | string;
  title: string;
}

export interface ExhibitionNavProps {
  /** 탭 목록 — 비면 1단(탭 줄)을 그리지 않는다 */
  tabs?: ExhibitionNavTab[];
  /** 지금 보이는 탭 id */
  activeTabId?: number | string | null;
  /** 이동 항목 — 응답 `nav.items` */
  items?: ExhibitionNavItem[];
  /** 그릴지 — 응답 `nav.show` */
  show?: boolean;
  /** 구역 요소 id 의 앞머리 — 레이아웃이 구역마다 `data-ref="{앞머리}{구역 id}"` 를 단다 */
  sectionIdPrefix?: string;
  /** 이동 줄 이름(스크린리더) */
  ariaLabel?: string;
  /** 탭을 눌렀을 때 — 인자는 탭 id */
  onTabChange?: (tabId: number | string) => void;
  /** 추가 CSS 클래스 */
  className?: string;
  /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
  id?: string;
  /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
  editorAttrs?: EditorAttrs;
}

/** 구역을 옮긴 뒤 헤더·이 줄 아래로 띄울 여백(px) */
const SCROLL_GAP = 8;
/** 묶음 단추를 누른 뒤 부드러운 이동이 끝날 때까지 스크롤 판정을 멈추는 시간(ms) — 지나가는 묶음으로 표시가 튀지 않게 */
const CLICK_LOCK_MS = 900;

const t = (key: string): string => (window as any).G7Core?.t?.(key) ?? key;

/**
 * 화면에 보이는 사이트 헤더가 화면 위에 붙어 있으면 그 높이를 돌려준다.
 *
 * 넓은 화면 헤더와 좁은 화면 헤더가 모두 `.g7-site-header` 를 달고 있고 한쪽만 보인다. 붙어 있지 않은(sticky·fixed 가
 * 아닌) 헤더는 스크롤하면 사라지므로 0 이다.
 *
 * @returns 헤더 높이(px)
 */
export function readStickyHeaderHeight(): number {
  if (typeof document === 'undefined') {
    return 0;
  }
  const headers = Array.from(document.querySelectorAll<HTMLElement>('.g7-site-header'));
  for (const header of headers) {
    const height = header.getBoundingClientRect().height;
    if (height <= 0) {
      continue;
    }
    const position = window.getComputedStyle(header).position;

    return position === 'sticky' || position === 'fixed' ? height : 0;
  }

  return 0;
}

/**
 * 사용자가 움직임 줄이기를 켰는지.
 *
 * @returns 켰으면 true
 */
function prefersReducedMotion(): boolean {
  return typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * 기획전 따라오는 이동 줄.
 *
 * @param props 컴포넌트 props
 * @returns 이동 줄 또는 null
 */
export const ExhibitionNav: React.FC<ExhibitionNavProps> = ({
  tabs = [],
  activeTabId = null,
  items = [],
  show = true,
  sectionIdPrefix = 'exhibition_section_',
  ariaLabel,
  onTabChange,
  className = '',
  id,
  editorAttrs,
}) => {
  const width = useViewportWidth();
  const navRef = useRef<HTMLElement | null>(null);
  const rowRef = useRef<HTMLDivElement | null>(null);
  const lockUntilRef = useRef(0);
  const [headerHeight, setHeaderHeight] = useState(0);
  const [activeSectionId, setActiveSectionId] = useState<string | null>(null);

  const safeTabs = Array.isArray(tabs) ? tabs.filter((tab) => tab && tab.id !== undefined && tab.id !== null) : [];
  const safeItems = Array.isArray(items) ? items.filter((item) => item && item.section_id !== undefined && item.section_id !== null) : [];
  const hidden = show === false || (safeTabs.length === 0 && safeItems.length <= 1);
  const itemKey = safeItems.map((item) => String(item.section_id)).join(',');

  // 헤더 높이 — 처음, 폭이 바뀔 때, 창 크기·헤더 크기가 바뀔 때 다시 잰다
  useLayoutEffect(() => {
    if (hidden) {
      return undefined;
    }
    const measure = () => setHeaderHeight(readStickyHeaderHeight());
    measure();
    window.addEventListener('resize', measure);
    let observer: ResizeObserver | undefined;
    if (typeof ResizeObserver !== 'undefined') {
      observer = new ResizeObserver(measure);
      document.querySelectorAll('.g7-site-header').forEach((header) => observer?.observe(header));
    }

    return () => {
      window.removeEventListener('resize', measure);
      observer?.disconnect();
    };
  }, [hidden, width]);

  /** 헤더와 이 줄을 합친 위쪽 가림 높이 */
  const coveredTop = useCallback((): number => {
    const navHeight = navRef.current?.getBoundingClientRect().height ?? 0;

    return readStickyHeaderHeight() + navHeight;
  }, []);

  // 스크롤하면 화면 위쪽(헤더·이 줄 아래)을 지난 마지막 묶음을 현재 묶음으로 둔다
  useEffect(() => {
    if (hidden || safeItems.length === 0) {
      return undefined;
    }
    let frame = 0;
    const update = () => {
      frame = 0;
      if (Date.now() < lockUntilRef.current) {
        return;
      }
      const limit = coveredTop() + SCROLL_GAP + 1;
      let current: string | null = null;
      for (const item of safeItems) {
        const element = document.getElementById(`${sectionIdPrefix}${item.section_id}`);
        if (element && element.getBoundingClientRect().top <= limit) {
          current = String(item.section_id);
        }
      }
      setActiveSectionId(current);
    };
    const onScroll = () => {
      if (frame === 0) {
        frame = window.requestAnimationFrame(update);
      }
    };
    update();
    window.addEventListener('scroll', onScroll, { passive: true });

    return () => {
      window.removeEventListener('scroll', onScroll);
      if (frame !== 0) {
        window.cancelAnimationFrame(frame);
      }
    };
    // 항목 목록은 내용(itemKey)으로 비교한다 — 렌더마다 새 배열이 와도 다시 걸지 않는다
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [hidden, itemKey, sectionIdPrefix, coveredTop]);

  // 현재 묶음 단추가 가로 줄 밖에 있으면 줄을 넘겨 보이게 한다(화면 세로 위치는 건드리지 않는다)
  useEffect(() => {
    const row = rowRef.current;
    if (!row || activeSectionId === null) {
      return;
    }
    const button = Array.from(row.querySelectorAll<HTMLElement>('[data-section-id]'))
      .find((element) => element.getAttribute('data-section-id') === activeSectionId);
    if (!button) {
      return;
    }
    const left = button.offsetLeft;
    const right = left + button.offsetWidth;
    if (left < row.scrollLeft || right > row.scrollLeft + row.clientWidth) {
      const target = Math.max(0, left - 16);
      if (typeof row.scrollTo === 'function') {
        row.scrollTo({ left: target, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
      } else {
        row.scrollLeft = target;
      }
    }
  }, [activeSectionId]);

  /**
   * 묶음 단추 — 그 구역을 헤더·이 줄 아래로 옮기고 현재 표시를 그 단추로 옮긴다.
   *
   * @param sectionId 구역 id
   */
  const handleItemClick = (sectionId: number | string) => {
    const key = String(sectionId);
    setActiveSectionId(key);
    const element = document.getElementById(`${sectionIdPrefix}${key}`);
    if (!element) {
      return;
    }
    lockUntilRef.current = Date.now() + CLICK_LOCK_MS;
    const top = element.getBoundingClientRect().top + window.scrollY - coveredTop() - SCROLL_GAP;
    window.scrollTo({ top: Math.max(0, top), behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
  };

  if (hidden) {
    return null;
  }

  const tabButtonClass = pickByWidth(width, 'flex-1 min-w-24 px-3 py-2.5 text-sm', { md: 'flex-1 min-w-32 px-4 py-3 text-base' });
  const itemButtonClass = pickByWidth(width, 'shrink-0 px-3 py-1.5 text-sm', { md: 'shrink-0 px-4 py-2 text-sm' });
  const rowPaddingClass = pickByWidth(width, 'px-3 py-2', { md: 'px-4 py-2.5' });
  const activeTab = activeTabId === null || activeTabId === undefined ? null : String(activeTabId);

  return (
    <Nav
      ref={navRef}
      id={id}
      aria-label={ariaLabel || t('shop.exhibitions.nav_label')}
      className={`sticky z-20 bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 ${className}`.trim()}
      style={{ top: `${headerHeight}px` }}
      data-testid="exhibition-nav"
      {...editorAttrs}
    >
      {safeTabs.length > 0 && (
        <Div role="tablist" data-testid="exhibition-nav-tabs" className="flex overflow-x-auto border-b border-gray-200 dark:border-gray-700">
          {safeTabs.map((tab) => {
            const selected = activeTab !== null && String(tab.id) === activeTab;

            return (
              <Button
                key={String(tab.id)}
                type="button"
                role="tab"
                aria-selected={selected}
                data-tab-id={String(tab.id)}
                onClick={() => onTabChange?.(tab.id)}
                className={`${tabButtonClass} border-b-2 -mb-px transition-colors cursor-pointer ${selected
                  ? 'border-gray-900 dark:border-white text-gray-900 dark:text-white font-semibold'
                  : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'}`}
              >
                <Span className="min-w-0 truncate">{tab.name}</Span>
              </Button>
            );
          })}
        </Div>
      )}
      {safeItems.length > 0 && (
        <Div ref={rowRef} data-testid="exhibition-nav-items" className={`relative flex gap-2 overflow-x-auto whitespace-nowrap ${rowPaddingClass}`}>
          {safeItems.map((item) => {
            const current = activeSectionId === String(item.section_id);

            return (
              <Button
                key={String(item.section_id)}
                type="button"
                data-section-id={String(item.section_id)}
                aria-current={current ? 'location' : undefined}
                onClick={() => handleItemClick(item.section_id)}
                className={`${itemButtonClass} max-w-64 rounded-full transition-colors cursor-pointer ${current
                  ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900 font-semibold'
                  : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'}`}
              >
                <Span className="min-w-0 truncate">{item.title}</Span>
              </Button>
            );
          })}
        </Div>
      )}
    </Nav>
  );
};

export default ExhibitionNav;
