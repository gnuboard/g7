// e2e:allow 알림 권한 prop 의 미전달 기본값만 true 로(NotificationCenter 와 동일). 기본 레이아웃은 권한 값을 명시로 넘겨 표준 설치 화면은 불변이고, 미전달은 keep 으로 남은 옛 _user_base 에서만 생긴다 — 단위 회귀는 HeaderNotificationAbilities.test.tsx.
/**
 * Header 컴포넌트
 *
 * 사이트 상단 헤더 컴포넌트입니다.
 * 로고, 검색바, 네비게이션, 사용자 메뉴, 장바구니, 알림을 포함합니다.
 *
 * @see 화면 구성:
 * ┌─────────────────────────────────────────────────────────────────┐
 * │ [Logo] [검색바................] [🔔] [🛒(3)] [👤 닉네임 ▼]     │
 * ├─────────────────────────────────────────────────────────────────┤
 * │ [홈] [🔥인기] [🛒쇼핑] [자유게시판] [질문답변] [갤러리] [더보기▼] │
 * └─────────────────────────────────────────────────────────────────┘
 */

import { routePath } from '../../support/apiUrl';
import React, { useState, useRef, useEffect, useId } from 'react';

// 기본 컴포넌트 import
import { Div } from '../basic/Div';
import { Button } from '../basic/Button';
import { Span } from '../basic/Span';
import { Img } from '../basic/Img';
import { Icon } from '../basic/Icon';
import { Nav } from '../basic/Nav';
import { Header as HeaderBasic } from '../basic/Header';
import { Hr } from '../basic/Hr';
import { A } from '../basic/A';
import { LinkButton } from '../../support/LinkButton';

// ThemeToggle 컴포넌트 import
import { ThemeToggle } from './ThemeToggle';

// Avatar 컴포넌트 import
import { Avatar } from './Avatar';

// SlotContainer — 헤더 통화 등 모듈 주입 UI 를 떙겨 렌더 (헤더는 주입 모듈을 모름)
import { SlotContainer } from './SlotContainer';

// RecentSearchCombobox — 최근 검색어 펼침 목록을 가진 검색창
import { RecentSearchCombobox } from './RecentSearchCombobox';
import type { PopularSearchTerm } from './PopularSearches';

// NotificationCenter 컴포넌트 import
import { NotificationCenter, type NotificationItem } from './NotificationCenter';
import { getLocaleDisplayName } from '../../support/localeName';
import { useLocaleSwitchFocusReturn } from '../../support/localeSwitchFocus';
import { useHeaderOverlayController } from '../../support/headerOverlay';
import { BREAKPOINTS, containerPaddingClass, useViewportWidth } from '../layout/viewportWidth';

// G7Core.t() 번역 함수 참조
const t = (key: string, params?: Record<string, string | number>) =>
  (window as any).G7Core?.t?.(key, params) ?? key;

// G7Core.dispatch() navigate 헬퍼
const navigate = (path: string) => {
  (window as any).G7Core?.dispatch?.({
    handler: 'navigate',
    params: { path },
  });
};

interface Board {
  id: number;
  name: string;
  slug: string;
  icon?: string;
}

interface User {
  uuid: string;
  /** 실명. 이름 항목을 쓰지 않는 사이트에서는 null 이다 */
  name: string | null;
  /** 사이트 기본 영역에서 보이는 이름(표시 이름). 헤더는 이 값을 먼저 쓴다 */
  display_name?: string | null;
  avatar?: string;
  is_admin?: boolean;
}

/**
 * 헤더 메뉴 항목 — 템플릿 설정 `header.menu`. 레이아웃 계산값 `siteMenu` 가 보이기 조건·꺼진 항목을 이미 걸러서 넘긴다.
 *
 * `kind` 가 `link` 면 운영자가 적은 주소, 그 밖(`home`·`new`·`popular`·`shop`·`coupons`·`exhibitions`·`time_sales`·`boards`)은 이 컴포넌트가 그 자리에 그리는 자동 항목이다.
 */
export interface HeaderMenuItem {
  id?: string;
  kind: string;
  /** 이름 — 언어별 맵(`{ko, en}`) 또는 문자열. 자동 항목은 비우면 기본 이름 */
  label?: string | Record<string, string>;
  /** 사이트 안 경로(`/…`) 또는 http(s) 주소 — 서버가 검증한 값 */
  url?: string;
  /** 새 창으로 열기 */
  new_tab?: boolean;
  /** 하위 메뉴 (1단) */
  children?: HeaderMenuItem[];
}

/** 메뉴 값이 없을 때(편집기 미리보기 등) — 템플릿 설정 기본값과 같은 순서 */
export const DEFAULT_HEADER_MENU: HeaderMenuItem[] = [
  { id: 'home', kind: 'home' },
  { id: 'popular', kind: 'popular' },
  { id: 'shop', kind: 'shop' },
  { id: 'boards', kind: 'boards' },
];

/**
 * 언어별 이름에서 현재 언어 값을 고릅니다 — 비었으면 다른 언어의 첫 값(기본 언어 대체는 서버·엔진과 같은 규칙).
 *
 * @param label 이름
 * @param locale 현재 언어
 * @returns 표시할 이름
 */
export const pickLocalizedLabel = (label: HeaderMenuItem['label'], locale: string): string => {
  if (typeof label === 'string') {
    return label;
  }

  if (!label || typeof label !== 'object') {
    return '';
  }

  return label[locale] || Object.values(label).find((value) => typeof value === 'string' && value !== '') || '';
};

interface HeaderProps {
  /** 사이트 로고 URL */
  logo?: string;
  /** 다크 모드 로고 URL — 있으면 어두운 화면에서 사이트 로고 대신 보인다(템플릿 설정 `branding.logo_dark`) */
  logoDark?: string;
  /** 테마(라이트/다크) 단추를 보일지 — 기본 true (템플릿 설정 `header.show_theme_toggle`) */
  showThemeToggle?: boolean;
  /** 헤더 메뉴 — 템플릿 설정 `header.menu` 를 보이기 조건으로 거른 값(레이아웃 `_computed.siteMenu`). 없으면 기본 메뉴 */
  menu?: HeaderMenuItem[] | null;
  /**
   * 봇 화면 전용 — `menu` 를 펴서 링크로 만든 목록(`{href, label}`). 검색봇 HTML 매핑(`seo-config.json` header_nav)이
   * 1단 순회만 하므로 레이아웃이 미리 펴서 넘긴다. 사람 화면 렌더에는 쓰지 않는다.
   */
  seoMenuLinks?: Array<{ href: string; label: string }>;
  /**
   * 봇 화면 전용 — `"false"` 면 `seo-config.json` 의 옛 고정 링크(홈·인기글·쇼핑·게시판 목록)를 끈다. 이 prop 이 없는
   * keep 된 옛 레이아웃은 종전대로 고정 링크가 나간다.
   */
  seoLegacyNav?: string;
  /** 사이트 이름 */
  siteName?: string;
  /** 현재 로그인된 사용자 */
  user?: User | null;
  /**
   * 로그인 사용자 정보를 받는 중인가 — true 면 사용자 메뉴 자리에 빈 자리(회색 원 + 이름 막대)를 그리고
   * 로그인·회원가입·주문조회·사용자 메뉴는 그리지 않는다(이름 길이에 따라 받은 뒤 폭이 조금 달라질 수 있다). 레이아웃이 `{{_global.currentUser === undefined}}` 로 넘긴다.
   * 받는 중을 비회원으로 읽으면 회원이 새로고침할 때 「로그인·회원가입」이 잠깐 보였다가 바뀌고 검색창이 출렁였다.
   * 기본값 false — 편집기 미리보기·바인딩이 없는 옛 레이아웃은 지금처럼 그린다.
   */
  userLoading?: boolean;
  /** 장바구니 아이템 수 */
  cartCount?: number;
  /** 읽지 않은 알림 수 */
  notificationCount?: number;
  /** 게시판 목록 */
  boards?: Board[];
  /** 탭에 표시할 최대 게시판 수 */
  maxVisibleBoards?: number;
  /** 모바일 메뉴 열기 콜백 */
  onMobileMenuOpen?: () => void;
  /** 사용 가능한 언어 목록 */
  availableLocales?: string[];
  /** 현재 언어 */
  currentLocale?: string;
  /** 쇼핑몰 기본 경로 (예: "/shop", "/") */
  shopBase?: string;
  /** 일반 회원가입을 받는지 — false 면 비로그인 헤더의 회원가입 버튼을 숨긴다 (기본 true, 7.2.0) */
  registrationEnabled?: boolean;
  /**
   * 게시판 모듈이 켜져 있는가 — false 면 「인기글」 탭과 게시판 탭·더보기를 그리지 않는다.
   * 기본값 true: 레이아웃이 `_global.activeModules` 로 판정해 넘긴다. 값이 오지 않는 경우(루트 레이아웃을 keep 으로
   * 업데이트해 새 바인딩이 없는 사이트)에는 지금처럼 보인다.
   */
  boardEnabled?: boolean;
  /** 쇼핑몰 모듈이 켜져 있는가 — false 면 장바구니 단추·「쇼핑」 탭·회원 메뉴의 주문내역·위시리스트·비회원 「주문조회」를 그리지 않는다. 기본값 true(위와 같은 이유) */
  shopEnabled?: boolean;
  /** 검색칸을 그리는가 — 레이아웃은 게시판·쇼핑몰·페이지 중 하나라도 켜져 있으면 true 를 넘긴다(검색 공급자가 없으면 숨김). 기본값 true */
  searchEnabled?: boolean;
  /**
   * 검색칸의 최근 검색어 범위 — 같은 범위를 쓰는 검색창(모바일 서랍·통합검색 화면)과 목록을 공유한다.
   * 기본값 `core.site`(코어 통합검색). 엔진이 그 범위를 쓸 수 없다고 답하면 펼침 목록 없이 평범한 검색칸이다
   */
  searchHistoryScope?: string;
  /**
   * 머리글 검색칸의 인기검색어 목록 — 배열을 주면 펼침 목록에 「인기검색어」 탭이 생긴다.
   * 조회는 레이아웃 데이터소스(`popular_searches`)가 하고 머리글은 받은 목록을 넘기기만 한다.
   * 운영자가 끄면 레이아웃이 넘기지 않으므로(null) 탭도 생기지 않는다
   */
  popularSearches?: PopularSearchTerm[] | null;
  /**
   * 봇 화면(seo-config header_nav)의 「쇼핑」 링크 주소(예: "/shop/products") — 이 컴포넌트는 읽지 않는다(화면은 shopBase 로 만든다).
   * 옛 코어(7.1.3 이하)의 봇 렌더가 `{shopBase}/products` 같은 섞인 attrs 패턴을 치환하지 못해 레이아웃이 완성된 주소를 넘긴다.
   */
  shopProductsHref?: string;
  /**
   * 봇 화면(seo-config header_nav)의 「리뷰」 링크 주소(예: "/shop/reviews") — 이 컴포넌트는 읽지 않는다(화면은 shopBase 로 만든다)
   */
  shopReviewsHref?: string;
  /** 추가 CSS 클래스 */
  className?: string;
  /** 레이아웃 편집기 식별 속성(data-editor-*) — 시각적 루트에 spread */
  editorAttrs?: Record<string, unknown>;

  // ===== 알림센터 드롭다운 Props =====
  /** 알림 목록 (NotificationCenter에 전달) */
  notifications?: NotificationItem[];
  /** 더 불러올 페이지 존재 여부 */
  notificationHasMore?: boolean;
  /** 알림 로딩 상태 */
  notificationLoading?: boolean;
  /** "안 읽은 알림만" 필터 상태 */
  notificationUnreadOnly?: boolean;
  /**
   * 알림 읽음 처리 권한 — false 면 [모두 읽음] 숨김·닫을 때 읽음 처리 생략.
   * 기본값 true(NotificationCenter 와 같음): 권한이 없으면 레이아웃이 abilities 를 읽어 false 를 명시한다.
   * 값이 오지 않는 경우(루트 레이아웃을 keep 으로 업데이트해 바인딩이 없는 사이트)에 기능을 숨기지 않으며, 최종 방어선은 서버 403.
   */
  notificationCanUpdate?: boolean;
  /** 알림 삭제 권한 — false 면 [모두 삭제]·개별 삭제 숨김. 기본값 true(위와 같은 이유) */
  notificationCanDelete?: boolean;
  /** 알림 드롭다운 제목 */
  notificationTitleText?: string;
  /** 알림 없음 텍스트 */
  notificationEmptyText?: string;
  /** "모두 읽음" 텍스트 */
  notificationMarkAllReadText?: string;
  /** "모두 삭제" 텍스트 */
  notificationDeleteAllText?: string;
  /** "안 읽은 알림만" 체크박스 텍스트 */
  notificationUnreadOnlyText?: string;
  /** 알림 드롭다운 닫힐 때 (뷰포트에 보인 미읽음 ID 배열 전달) */
  onNotificationClose?: (visibleUnreadIds: (string | number)[]) => void;
  /** 개별 알림 클릭 */
  onNotificationClick?: (notification: NotificationItem) => void;
  /** 무한 스크롤: 추가 로드 */
  onNotificationLoadMore?: () => void;
  /** "모두 읽음" 처리 */
  onNotificationMarkAllRead?: () => void;
  /** "모두 삭제" 요청 (모달 오픈) */
  onNotificationDeleteAll?: () => void;
  /** 개별 알림 삭제 */
  onNotificationDelete?: (notification: NotificationItem) => void;
  /** "안 읽은 알림만" 체크박스 토글 */
  onNotificationUnreadOnlyToggle?: (checked: boolean) => void;
}

/**
 * 사이트 헤더 컴포넌트
 *
 * @example
 * ```json
 * // 레이아웃 JSON에서 사용
 * {
 *   "type": "composite",
 *   "name": "Header",
 *   "props": {
 *     "logo": "{{_global.settings.site_logo}}",
 *     "siteName": "{{_global.settings.site_name}}",
 *     "user": "{{_global.currentUser}}",
 *     "cartCount": "{{_global.cartCount}}",
 *     "notificationCount": "{{_global.notificationCount}}",
 *     "boards": "{{boards.data}}",
 *     "maxVisibleBoards": 5
 *   }
 * }
 * ```
 */
const Header: React.FC<HeaderProps> = ({
  logo,
  logoDark,
  showThemeToggle = true,
  menu,
  siteName = '그누보드7',
  user,
  userLoading = false,
  cartCount = 0,
  notificationCount = 0,
  boards = [],
  maxVisibleBoards = 5,
  onMobileMenuOpen,
  availableLocales = [],
  currentLocale = 'ko',
  shopBase = '/shop',
  registrationEnabled = true,
  boardEnabled = true,
  shopEnabled = true,
  searchEnabled = true,
  searchHistoryScope = 'core.site',
  popularSearches,
  className = '',
  editorAttrs,
  // 알림센터
  notifications = [],
  notificationHasMore = false,
  notificationLoading = false,
  notificationUnreadOnly = false,
  notificationCanUpdate = true,
  notificationCanDelete = true,
  notificationTitleText,
  notificationEmptyText,
  notificationMarkAllReadText,
  notificationDeleteAllText,
  notificationUnreadOnlyText,
  onNotificationClose,
  onNotificationClick,
  onNotificationLoadMore,
  onNotificationMarkAllRead,
  onNotificationDeleteAll,
  onNotificationDelete,
  onNotificationUnreadOnlyToggle,
}) => {
  const [showUserMenu, setShowUserMenu] = useState(false);
  // 헤더에 보일 이름: 표시 이름이 먼저이고, 없으면(옛 응답) 실명, 둘 다 없으면 빈 글자
  const userShownName = user?.display_name ?? user?.name ?? '';
  const [showMoreBoards, setShowMoreBoards] = useState(false);
  // 하위 메뉴가 열린 상위 항목 id 와 그 펼침 위치 — 탭 줄이 가로 스크롤이라 펼침은 fixed 로 띄운다(더보기와 같은 방식)
  const [openMenuId, setOpenMenuId] = useState<string | null>(null);
  const [menuDropdownPosition, setMenuDropdownPosition] = useState<{ top: number; left: number }>({ top: 0, left: 0 });
  const [showLangMenu, setShowLangMenu] = useState(false);
  const [dropdownPosition, setDropdownPosition] = useState<{ top: number; left: number }>({ top: 0, left: 0 });
  const [currentPath, setCurrentPath] = useState(routePath(window.location.pathname));
  const userMenuRef = useRef<HTMLDivElement>(null);
  const moreButtonRef = useRef<HTMLDivElement>(null);
  const menuNavRef = useRef<HTMLDivElement>(null);
  const langMenuRef = useRef<HTMLDivElement>(null);
  // 언어 메뉴는 listbox 패턴이다(7.1.0, 관리자 템플릿 LanguageSelector 와 같은 계약) — 단추가 aria-controls 로
  // 목록을 가리키고, 열면 현재 언어 항목에 초점을 두며 ↓/↑/Home/End 로 옮기고 Enter 로 고른다. Esc 는 닫고 단추로.
  const langListboxId = `${useId()}-language-listbox`;
  const langTriggerRef = useRef<HTMLButtonElement>(null);
  // 언어 전환이 끝날 때까지 참 — 그 사이에는 목록을 다시 열지 않는다(곧 화면 전체가 다시 그려져 연 목록이 사라진다)
  const [switchingLocale, setSwitchingLocale] = useState(false);
  const langOptionRefs = useRef<(HTMLButtonElement | null)[]>([]);
  const langPendingFocusRef = useRef<number | null>(null);
  // 언어 전환은 같은 화면을 새로 마운트한다 — 고른 뒤 언어 단추에 있던 포커스를 새 헤더의 단추로 돌린다
  useLocaleSwitchFocusReturn('site-header:language', langMenuRef, () => langTriggerRef.current);

  // 메뉴 겹침 — 화면 맨 위 배너가 `data-header-overlay` 로 알리면 헤더 높이를 알리고 맨 위에서만 투명하게 한다(모바일 툴바 포함, main.css)
  useHeaderOverlayController();

  // 엔진 폭 구독 (G7 표준 — 위지윅 overrideWidth 호환). 여백·이름 표시도 이 폭으로 고른다 — Tailwind 반응형
  // 접두는 창 폭으로 판정되어 편집기 미리보기 폭을 따르지 못한다(폭을 모르면 엔진 기본 폭 1024).
  const viewportWidth = useViewportWidth();
  const isMobile = viewportWidth < BREAKPOINTS.md;
  const containerPadding = containerPaddingClass(viewportWidth);

  // 경로 변경 감지 (SPA 네비게이션 대응)
  useEffect(() => {
    const handlePopState = () => setCurrentPath(routePath(window.location.pathname));
    window.addEventListener('popstate', handlePopState);

    // G7Core의 navigate 이벤트 감지
    const originalPushState = history.pushState;
    // audit:allow extension-private-core-internals reason: 템플릿 자기 컴포넌트가 원본 pushState 를 그대로 호출하고 현재 경로만 갱신하는 래퍼
    history.pushState = function(...args) {
      originalPushState.apply(this, args);
      setCurrentPath(routePath(window.location.pathname));
    };

    return () => {
      window.removeEventListener('popstate', handlePopState);
      // audit:allow extension-private-core-internals reason: 템플릿 자기 컴포넌트가 언마운트 시 위 래퍼를 걷어 원본 pushState 를 되돌린다
      history.pushState = originalPushState;
    };
  }, []);

  // 경로 매칭 헬퍼 함수
  const isActiveRoute = (path: string, exact = false): boolean => {
    if (exact) {
      return currentPath === path;
    }
    return currentPath === path || currentPath.startsWith(path + '/');
  };

  // 쇼핑 관련 경로 체크 (products, cart, checkout, category 등)
  const isShopActive = (): boolean => {
    const base = shopBase === '/' ? '' : shopBase;
    return currentPath.startsWith(`${base}/products`) ||
           currentPath.startsWith(`${base}/cart`) ||
           currentPath.startsWith(`${base}/checkout`) ||
           currentPath.startsWith(`${base}/category`);
  };

  // 리뷰 모아보기 화면인지
  const isReviewsActive = (): boolean => {
    const base = shopBase === '/' ? '' : shopBase;
    return currentPath.startsWith(`${base}/reviews`);
  };

  // 쿠폰존 화면인지
  const isCouponsActive = (): boolean => {
    const base = shopBase === '/' ? '' : shopBase;
    return currentPath.startsWith(`${base}/coupons`);
  };

  // 기획전 목록·상세 화면인지(목록 `/exhibitions`, 상세 `/exhibition/:slug` 둘 다 이 메뉴가 활성)
  const isExhibitionsActive = (): boolean => {
    const base = shopBase === '/' ? '' : shopBase;
    return currentPath.startsWith(`${base}/exhibitions`) || currentPath.startsWith(`${base}/exhibition/`);
  };

  // 타임세일 화면인지(진행 중·예정 탭이 같은 주소 `/time-sales` 에 있다)
  const isTimeSalesActive = (): boolean => {
    const base = shopBase === '/' ? '' : shopBase;
    return currentPath.startsWith(`${base}/time-sales`);
  };

  // 네비게이션 버튼 스타일
  const getNavButtonClass = (isActive: boolean): string => {
    const baseClass = 'px-3 py-2 text-sm font-medium whitespace-nowrap cursor-pointer rounded-lg transition-colors';
    if (isActive) {
      return `${baseClass} bg-gray-900 text-white dark:bg-white dark:text-gray-900`;
    }
    return `${baseClass} text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-800`;
  };

  // 메뉴 외부 클릭 시 닫기
  useEffect(() => {
    const handleClickOutside = (event: MouseEvent) => {
      if (userMenuRef.current && !userMenuRef.current.contains(event.target as Node)) {
        setShowUserMenu(false);
      }
      if (moreButtonRef.current && !moreButtonRef.current.contains(event.target as Node)) {
        setShowMoreBoards(false);
      }
      if (langMenuRef.current && !langMenuRef.current.contains(event.target as Node)) {
        setShowLangMenu(false);
      }
      if (menuNavRef.current && !menuNavRef.current.contains(event.target as Node)) {
        setOpenMenuId(null);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  // 열린 하위 메뉴는 Esc 로 닫는다
  useEffect(() => {
    if (!openMenuId) {
      return undefined;
    }

    const handleKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpenMenuId(null);
      }
    };
    document.addEventListener('keydown', handleKey);
    return () => document.removeEventListener('keydown', handleKey);
  }, [openMenuId]);

  // 게시판 모듈이 꺼져 있으면 게시판 탭·더보기를 비운다(목록이 남아 있어도 — 옛 응답이 캐시에 남은 경우)
  const navBoards = boardEnabled ? boards : [];
  const visibleBoards = navBoards.slice(0, maxVisibleBoards);
  // 넘친 게시판의 「더보기」는 게시판 전체(자동)가 상위 메뉴에 있을 때만 — 하위 메뉴에 두면 그 펼침 메뉴가 전부 보인다
  const boardsAtTop = (Array.isArray(menu) ? menu : DEFAULT_HEADER_MENU).some((item) => item?.kind === 'boards');
  const hiddenBoards = boardsAtTop ? navBoards.slice(maxVisibleBoards) : [];

  const navMenu: HeaderMenuItem[] = Array.isArray(menu) ? menu : DEFAULT_HEADER_MENU;
  const shopProductsPath = `${shopBase === '/' ? '' : shopBase}/products`;
  const shopReviewsPath = `${shopBase === '/' ? '' : shopBase}/reviews`;
  const shopCouponsPath = `${shopBase === '/' ? '' : shopBase}/coupons`;
  const shopExhibitionsPath = `${shopBase === '/' ? '' : shopBase}/exhibitions`;
  const shopTimeSalesPath = `${shopBase === '/' ? '' : shopBase}/time-sales`;
  const dropdownItemClass = (active: boolean) =>
    `block w-full text-left px-4 py-2 text-sm cursor-pointer ${active ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900' : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'}`;
  const isInternalPath = (url: string) => url.startsWith('/') && !url.startsWith('//');
  const autoLabel = (item: HeaderMenuItem, fallbackKey: string) => pickLocalizedLabel(item.label, currentLocale) || t(fallbackKey);

  /**
   * 운영자 링크 하나 — 사이트 안 경로는 SPA 이동, 바깥 주소·새 창은 일반 링크(새 창이면 opener 를 끊는다).
   */
  const renderLink = (item: HeaderMenuItem, key: string, inDropdown: boolean) => {
    const label = pickLocalizedLabel(item.label, currentLocale);
    const url = String(item.url ?? '');

    if (!url) {
      return null;
    }

    const active = isInternalPath(url) && isActiveRoute(url);
    const className = inDropdown ? dropdownItemClass(active) : `flex items-center gap-1 max-w-xs ${getNavButtonClass(active)}`;

    return isInternalPath(url) && !item.new_tab ? (
      <LinkButton key={key} href={url} onNavigate={() => { navigate(url); setOpenMenuId(null); }} className={className} data-testid="nav-menu-link" aria-current={active ? 'page' : undefined}>
        <Span className="min-w-0 truncate">{label}</Span>
      </LinkButton>
    ) : (
      <A key={key} href={url} target={item.new_tab ? '_blank' : undefined} rel={item.new_tab ? 'noopener noreferrer' : undefined} className={className} data-testid="nav-menu-link">
        <Span className="min-w-0 truncate">{label}</Span>
        {item.new_tab && <Icon name="arrow-up-right-from-square" className="w-3 h-3 ml-1" />}
      </A>
    );
  };

  /**
   * 자동 항목 하나 — 홈·새글 모음·인기글·쇼핑·쿠폰존·기획전·게시판 전체. 해당 모듈이 꺼져 있으면 그리지 않는다.
   * 게시판 전체는 상위에서는 「게시판 메뉴 개수」만큼 탭으로 펴고 나머지를 더보기로, 펼침 메뉴 안에서는 전부 나열한다.
   */
  const renderAuto = (item: HeaderMenuItem, key: string, inDropdown: boolean): React.ReactNode => {
    const close = () => setOpenMenuId(null);

    switch (item.kind) {
      case 'home':
        return (
          <LinkButton key={key} href="/" onNavigate={() => { navigate('/'); close(); }} className={inDropdown ? dropdownItemClass(isActiveRoute('/', true)) : getNavButtonClass(isActiveRoute('/', true))} data-testid="nav-home" aria-current={isActiveRoute('/', true) ? 'page' : undefined}>
            {autoLabel(item, 'nav.home')}
          </LinkButton>
        );
      case 'new':
        // 새글 모음 — 전체 게시판의 새 글·댓글을 모아 보는 화면. 게시판 모듈이 꺼져 있으면 그리지 않는다.
        return boardEnabled ? (
          <LinkButton key={key} href="/boards/new" onNavigate={() => { navigate('/boards/new'); close(); }} className={inDropdown ? dropdownItemClass(isActiveRoute('/boards/new')) : `flex items-center gap-1 ${getNavButtonClass(isActiveRoute('/boards/new'))}`} data-testid="nav-new" aria-current={isActiveRoute('/boards/new') ? 'page' : undefined}>
            {autoLabel(item, 'nav.new')}
          </LinkButton>
        ) : null;
      case 'popular':
        return boardEnabled ? (
          <LinkButton key={key} href="/boards/popular" onNavigate={() => { navigate('/boards/popular'); close(); }} className={inDropdown ? dropdownItemClass(isActiveRoute('/boards/popular')) : `flex items-center gap-1 ${getNavButtonClass(isActiveRoute('/boards/popular'))}`} data-testid="nav-popular" aria-current={isActiveRoute('/boards/popular') ? 'page' : undefined}>
            <Span className="text-orange-500">🔥</Span>
            {autoLabel(item, 'nav.popular')}
          </LinkButton>
        ) : null;
      case 'shop':
        // 쇼핑 항목은 「쇼핑」 바로 뒤에 「리뷰 모아보기」 탭을 함께 편다 — 쇼핑몰 모듈이 꺼져 있으면 둘 다 숨긴다
        return shopEnabled ? (
          <React.Fragment key={key}>
            <LinkButton href={shopProductsPath} onNavigate={() => { navigate(shopProductsPath); close(); }} className={inDropdown ? dropdownItemClass(isShopActive()) : `flex items-center gap-1 ${getNavButtonClass(isShopActive())}`} data-testid="nav-shop" aria-current={isShopActive() ? 'page' : undefined}>
              <Span>🛒</Span>
              {autoLabel(item, 'nav.shop')}
            </LinkButton>
            <LinkButton href={shopReviewsPath} onNavigate={() => { navigate(shopReviewsPath); close(); }} className={inDropdown ? dropdownItemClass(isReviewsActive()) : `flex items-center gap-1 ${getNavButtonClass(isReviewsActive())}`} data-testid="nav-reviews" aria-current={isReviewsActive() ? 'page' : undefined}>
              {t('nav.reviews')}
            </LinkButton>
          </React.Fragment>
        ) : null;
      case 'coupons':
        // 쿠폰존 — 새 설치의 메뉴 설정 기본값(config/settings/defaults.json 의 header.menu)에는 들어 있고, 메뉴 설정이 아예 없을 때 쓰는
        // 대체 메뉴(DEFAULT_HEADER_MENU)에는 없다. 그 밖에는 운영자가 메뉴 편집기에서 넣어야 보인다. 쇼핑몰 모듈이 꺼져 있으면 숨긴다
        return shopEnabled ? (
          <LinkButton key={key} href={shopCouponsPath} onNavigate={() => { navigate(shopCouponsPath); close(); }} className={inDropdown ? dropdownItemClass(isCouponsActive()) : `flex items-center gap-1 ${getNavButtonClass(isCouponsActive())}`} data-testid="nav-coupons" aria-current={isCouponsActive() ? 'page' : undefined}>
            {autoLabel(item, 'nav.coupons')}
          </LinkButton>
        ) : null;
      case 'exhibitions':
        // 기획전 — 쿠폰존처럼 새 설치의 메뉴 설정 기본값에는 쿠폰존 바로 뒤에 들어 있고(메뉴를 저장해 둔 사이트는 업데이트의 설정 병합이 같은 자리에 넣는다),
        // 메뉴 설정이 아예 없을 때 쓰는 대체 메뉴(DEFAULT_HEADER_MENU)에는 없다. 쇼핑몰 모듈이 꺼져 있으면 숨긴다
        return shopEnabled ? (
          <LinkButton key={key} href={shopExhibitionsPath} onNavigate={() => { navigate(shopExhibitionsPath); close(); }} className={inDropdown ? dropdownItemClass(isExhibitionsActive()) : `flex items-center gap-1 ${getNavButtonClass(isExhibitionsActive())}`} data-testid="nav-exhibitions" aria-current={isExhibitionsActive() ? 'page' : undefined}>
            {autoLabel(item, 'nav.exhibitions')}
          </LinkButton>
        ) : null;
      case 'time_sales':
        // 타임세일 — 기획전처럼 새 설치의 메뉴 설정 기본값에는 기획전 바로 뒤에 들어 있고(메뉴를 저장해 둔 사이트는 업데이트의 설정 병합이 같은 자리에 넣는다),
        // 메뉴 설정이 아예 없을 때 쓰는 대체 메뉴(DEFAULT_HEADER_MENU)에는 없다. 쇼핑몰 모듈이 꺼져 있으면 숨긴다
        return shopEnabled ? (
          <LinkButton key={key} href={shopTimeSalesPath} onNavigate={() => { navigate(shopTimeSalesPath); close(); }} className={inDropdown ? dropdownItemClass(isTimeSalesActive()) : `flex items-center gap-1 ${getNavButtonClass(isTimeSalesActive())}`} data-testid="nav-time-sales" aria-current={isTimeSalesActive() ? 'page' : undefined}>
            {autoLabel(item, 'nav.time_sales')}
          </LinkButton>
        ) : null;
      case 'boards': {
        const list = inDropdown ? navBoards : visibleBoards;

        return (
          <React.Fragment key={key}>
            {/* 게시판 탭은 최대 20rem 에서 이름을 한 줄 … 로 자른다 — 긴 이름 탭 하나가 줄 전체(768px)를 차지했다(공개 #143). */}
            {list.map((board) => (
              <LinkButton
                key={board.id}
                href={`/board/${board.slug}`}
                onNavigate={() => { navigate(`/board/${board.slug}`); close(); }}
                className={inDropdown ? dropdownItemClass(isActiveRoute(`/board/${board.slug}`)) : `flex items-center max-w-xs ${getNavButtonClass(isActiveRoute(`/board/${board.slug}`))}`}
                aria-current={isActiveRoute(`/board/${board.slug}`) ? 'page' : undefined}
              >
                {board.icon && <Span className="mr-1">{board.icon}</Span>}
                <Span className={inDropdown ? 'block min-w-0 truncate' : 'min-w-0 truncate'}>{board.name}</Span>
              </LinkButton>
            ))}
          </React.Fragment>
        );
      }
      default:
        return null;
    }
  };

  const renderItem = (item: HeaderMenuItem, key: string, inDropdown: boolean) =>
    item.kind === 'link' ? renderLink(item, key, inDropdown) : renderAuto(item, key, inDropdown);

  /**
   * 상위 항목 — 하위 메뉴가 있는 링크면 펼침 단추, 아니면 탭 하나.
   */
  const renderTopItem = (item: HeaderMenuItem, index: number): React.ReactNode => {
    const key = item.id ?? `menu-${index}`;
    const children = (item.children ?? []).filter(Boolean);

    if (item.kind !== 'link' || children.length === 0) {
      return renderItem(item, key, false);
    }

    const open = openMenuId === key;
    const parentUrl = String(item.url ?? '');
    const childActive = children.some((child) => child.kind === 'link' && isInternalPath(String(child.url ?? '')) && isActiveRoute(String(child.url)))
      || (parentUrl !== '' && isInternalPath(parentUrl) && isActiveRoute(parentUrl));

    return (
      <Div key={key} className="relative">
        <Button
          type="button"
          aria-haspopup="true"
          aria-expanded={open}
          data-testid="nav-menu-parent"
          onClick={(event: React.MouseEvent<HTMLButtonElement>) => {
            if (!open) {
              const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
              setMenuDropdownPosition({ top: rect.bottom + 4, left: rect.left });
            }
            setOpenMenuId(open ? null : key);
          }}
          className={`flex items-center gap-1 max-w-xs ${getNavButtonClass(childActive)}`}
        >
          <Span className="min-w-0 truncate">{pickLocalizedLabel(item.label, currentLocale)}</Span>
          <Icon name="chevron-down" className="w-4 h-4" />
        </Button>
        {open && (
          <Div
            className="fixed w-56 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg py-1 z-50"
            style={{ top: `${menuDropdownPosition.top}px`, left: `${menuDropdownPosition.left}px` }}
            data-testid="nav-menu-dropdown"
          >
            {parentUrl !== '' && renderLink({ ...item, children: [] }, `${key}-self`, true)}
            {children.map((child, childIndex) => renderItem(child, child.id ?? `${key}-${childIndex}`, true))}
          </Div>
        )}
      </Div>
    );
  };

  // 검색 — 최근 검색어 기록은 검색창이 기다리지 않고 맡고, 여기서는 통합검색 화면으로만 옮긴다
  const handleSearch = (keyword: string) => {
    navigate(`/search?q=${encodeURIComponent(keyword)}`);
  };

  const handleLogout = async () => {
    // G7Core.dispatch를 사용하여 logout 핸들러 호출
    // AuthManager가 토큰 삭제, 상태 초기화, 리다이렉트를 처리
    (window as any).G7Core?.dispatch?.({
      handler: 'logout',
    });
  };

  // 언어 메뉴가 열린 뒤 맡겨 둔 항목으로 초점을 옮긴다
  useEffect(() => {
    if (!showLangMenu || langPendingFocusRef.current === null) return;
    langOptionRefs.current[langPendingFocusRef.current]?.focus();
    langPendingFocusRef.current = null;
  }, [showLangMenu]);

  // 언어 메뉴를 연다 — 초점은 현재 언어 항목(없으면 where 쪽 끝 항목)
  const openLangMenu = (where: 'first' | 'last' = 'first') => {
    if (switchingLocale) return;
    const locales = availableLocales ?? [];
    const selected = locales.indexOf(currentLocale);
    const index = selected >= 0 ? selected : (where === 'last' ? locales.length - 1 : 0);
    if (showLangMenu) {
      langOptionRefs.current[index]?.focus();
      return;
    }
    langPendingFocusRef.current = index;
    setShowLangMenu(true);
  };

  // 언어 메뉴를 닫는다(returnFocus 면 단추로 초점)
  const closeLangMenu = (returnFocus: boolean) => {
    setShowLangMenu(false);
    if (returnFocus) langTriggerRef.current?.focus();
  };

  // 언어 단추 키보드 — ↓/↑ 는 목록을 열고 항목으로 들어간다(Enter·Space 는 단추 기본 동작인 클릭)
  const handleLangTriggerKeyDown = (event: React.KeyboardEvent<HTMLButtonElement>) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      openLangMenu(event.key === 'ArrowUp' ? 'last' : 'first');
    }
  };

  // 언어 목록 키보드 — 항목 사이 이동, Esc 로 닫기, Tab 으로 벗어나면 닫기
  const handleLangListboxKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
    const count = availableLocales?.length ?? 0;
    if (count === 0) return;
    const current = langOptionRefs.current.findIndex((el) => el === document.activeElement);
    let next: number | null = null;
    switch (event.key) {
      case 'ArrowDown':
        next = current < 0 ? 0 : (current + 1) % count;
        break;
      case 'ArrowUp':
        next = current < 0 ? count - 1 : (current - 1 + count) % count;
        break;
      case 'Home':
        next = 0;
        break;
      case 'End':
        next = count - 1;
        break;
      case 'Escape':
        event.preventDefault();
        event.stopPropagation();
        closeLangMenu(true);
        return;
      case 'Tab':
        closeLangMenu(false);
        return;
      default:
        return;
    }
    event.preventDefault();
    langOptionRefs.current[next]?.focus();
  };

  // 언어 변경 핸들러 — 헤더 독립 언어 버튼(코어 기능)에서 호출. setLocale 은 비회원도 동작.
  const handleLocaleChange = (locale: string) => {
    const pending = (window as any).G7Core?.dispatch?.({
      handler: 'setLocale',
      target: locale,
    });
    if (locale !== currentLocale) {
      setSwitchingLocale(true);
      // 전환이 실패하거나 화면을 다시 그리지 않고 끝나면 다시 열 수 있게 푼다(다시 그리면 새 인스턴스라 상관없다)
      void Promise.resolve(pending).finally(() => setSwitchingLocale(false));
    }
    // 고른 뒤 초점은 언어 단추로 돌린다(목록 항목이 사라지며 초점이 문서 맨 위로 빠지지 않게)
    closeLangMenu(true);
  };

  // 로케일 코드 → 표시명 (활성 언어팩 native_name 우선, 폴백 사전 — 공개 #148: state.get(경로) 는 인자를 받지 않아 언어팩 이름을 못 읽었다)
  const getLocaleName = (locale: string): string => getLocaleDisplayName(locale);

  return (
    <HeaderBasic
      {...((editorAttrs ?? {}) as Record<string, never>)}
      className={`g7-site-header sticky top-0 z-50 bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-800 ${className}`}
    >
      {/* 상단 바 */}
      <Div className={`max-w-7xl mx-auto ${containerPadding}`}>
        <Div className="flex items-center justify-between h-16">
          {/* 로고 — 이름이 길면 이 칸이 먼저 줄어들고(shrink-1000, 최소 6rem) 최대 20rem 에서 이름이 한 줄 … 로 잘린다.
              검색창은 32rem 을 기준 폭으로 잡고(basis-lg) 줄어드는 몫은 로고·회원 이름이 먼저 진다 — 이름 길이와 무관하게 검색창 폭이
              같다(공개 #143). 종전에는 검색창이 남는 폭만 받아(flex-1) 이름이 길수록 좁아졌다(1024px 329→192·1280px 512→345 실측). */}
          <LinkButton href="/" onNavigate={() => navigate('/')} className="justify-start flex items-center gap-2 min-w-24 max-w-xs shrink-1000 cursor-pointer">
            {/* 다크 로고가 있으면 어두운 화면에서는 그것만 보인다 — 밝은 화면은 사이트 로고(없으면 이름) */}
            {logo ? (
              // 로고는 첫 화면이라 지연 로딩하지 않는다(Img 기본 lazy). 높이 32px — md(가로 640)면 충분하다
              <Img src={logo} alt={siteName} className={`h-8 max-w-full object-contain object-left ${logoDark ? 'dark:hidden' : ''}`} thumbPreset="md" loading="eager" />
            ) : (
              <Span className={`text-xl font-bold text-gray-900 dark:text-white truncate ${logoDark ? 'dark:hidden' : ''}`}>{siteName}</Span>
            )}
            {logoDark && <Img src={logoDark} alt={siteName} className="hidden dark:block h-8 max-w-full object-contain object-left" thumbPreset="md" loading="eager" data-testid="header-logo-dark" />}
          </LinkButton>

          {/* 검색바 (데스크톱 전용) — 검색 공급자가 하나도 없으면(searchEnabled=false) 숨긴다 */}
          {!isMobile && searchEnabled && (
            <RecentSearchCombobox
              data-testid="header-search"
              scope={searchHistoryScope || 'core.site'}
              name="q"
              resultPath="/search"
              placeholder={t('common.search_placeholder')}
              popularTerms={popularSearches}
              onSearch={handleSearch}
              className="flex basis-lg min-w-48 max-w-lg mx-8"
              inputClassName="w-full px-4 py-2 pl-10 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
            />
          )}

          {/* 우측 액션 버튼들 — 회원 이름만 줄어들 수 있고(최소 3rem) 나머지 단추는 제 폭을 지킨다. 줄어드는 몫은 로고와 이 묶음이
              먼저 지고(shrink-1000) 검색창은 그 뒤에 준다. 묶음의 최소 폭은 안쪽 글의 최소 폭이라, 글이 든 단추는 줄바꿈하지 않는다(whitespace-nowrap). */}
          <Div className="flex items-center gap-2 shrink-1000">
            {/* 다크모드 전환 — 템플릿 설정에서 끌 수 있다 */}
            {showThemeToggle && (
              <ThemeToggle
                autoText={t('common.theme.auto')}
                lightText={t('common.theme.light')}
                darkText={t('common.theme.dark')}
              />
            )}

            {/* 알림센터 드롭다운 — 로그인 사용자에게만 노출. 사용자 정보를 받는 동안에는 같은 크기의 빈 자리(받은 뒤 회원이면
                종 단추가 같은 크기로 들어온다 — 받는 사람은 사실상 회원뿐이다) */}
            {userLoading && <Span aria-hidden="true" className="block w-9 h-9" data-skeleton="notification" />}
            {!userLoading && user?.uuid && (
              <NotificationCenter
                notifications={notifications}
                unreadCount={notificationCount}
                hasMore={notificationHasMore}
                loading={notificationLoading}
                unreadOnly={notificationUnreadOnly}
                canUpdate={notificationCanUpdate}
                canDelete={notificationCanDelete}
                titleText={notificationTitleText ?? t('mypage.notifications.title')}
                emptyText={notificationEmptyText ?? t('mypage.notifications.empty')}
                markAllReadText={notificationMarkAllReadText ?? t('mypage.notifications.mark_all_read')}
                deleteAllText={notificationDeleteAllText ?? t('mypage.notifications.delete_all')}
                unreadOnlyText={notificationUnreadOnlyText ?? t('mypage.notifications.unread_only')}
                onClose={onNotificationClose}
                onNotificationClick={onNotificationClick}
                onLoadMore={onNotificationLoadMore}
                onMarkAllRead={onNotificationMarkAllRead}
                onDeleteAll={onNotificationDeleteAll}
                onDelete={onNotificationDelete}
                onUnreadOnlyToggle={onNotificationUnreadOnlyToggle}
                dropdownAlign="right"
              />
            )}

            {/* 장바구니 — 쇼핑몰 모듈이 꺼져 있으면 숨긴다 */}
            {shopEnabled && (
              <LinkButton href={`${shopBase}/cart`} onNavigate={() => navigate(`${shopBase}/cart`)} data-testid="header-cart" aria-label={t('nav.cart_with_count', { count: cartCount })} className="relative p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white cursor-pointer">
                <Icon name="shopping-cart" className="w-5 h-5" />
                {cartCount > 0 && (
                  <Span className="absolute -top-1 -right-1 min-w-5 h-5 px-1 flex items-center justify-center text-xs bg-blue-600 dark:bg-blue-600 text-white rounded-full">
                    {cartCount > 99 ? '99+' : cartCount}
                  </Span>
                )}
              </LinkButton>
            )}

            {/* 언어 선택 — 헤더 독립 버튼(코어 기능, 비회원 포함 전체 노출). 공간 절약 위해 아이콘+로케일 코드만.
                언어는 항상 존재(이커머스 무관) → 템플릿 헤더 내장. */}
            {availableLocales && availableLocales.length > 1 && (
              <Div ref={langMenuRef} className="relative">
                <Button
                  ref={langTriggerRef}
                  onClick={() => (showLangMenu ? closeLangMenu(false) : openLangMenu())}
                  onKeyDown={handleLangTriggerKeyDown}
                  aria-busy={switchingLocale || undefined}
                  className="flex items-center gap-1.5 px-2.5 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg cursor-pointer transition-colors"
                  aria-haspopup="listbox"
                  aria-expanded={showLangMenu}
                  aria-controls={showLangMenu ? langListboxId : undefined}
                  aria-label={t('common.language')}
                >
                  <Icon name="globe" className="w-4 h-4" />
                  <Span className="font-medium uppercase">{currentLocale}</Span>
                  <Icon name="chevron-down" className="w-3 h-3" />
                </Button>
                {showLangMenu && (
                  <Div
                    id={langListboxId}
                    role="listbox"
                    aria-label={t('common.language')}
                    onKeyDown={handleLangListboxKeyDown}
                    className="absolute right-0 mt-2 w-44 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg py-1 z-50 overflow-hidden"
                  >
                    {availableLocales.map((locale, index) => {
                      const isActive = locale === currentLocale;
                      return (
                        <Button
                          key={locale}
                          ref={(el: HTMLButtonElement | null) => { langOptionRefs.current[index] = el; }}
                          type="button"
                          role="option"
                          aria-selected={isActive}
                          tabIndex={isActive ? 0 : -1}
                          onClick={() => handleLocaleChange(locale)}
                          className={`justify-start w-full px-4 py-2.5 text-left text-sm flex items-center gap-3 cursor-pointer transition-colors ${
                            isActive
                              ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-600 dark:text-blue-400'
                              : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
                          }`}
                        >
                          <Icon name="globe" className="w-4 h-4" />
                          <Span className="flex-1 font-medium">{getLocaleName(locale)}</Span>
                          {isActive && <Icon name="check" className="w-4 h-4" />}
                        </Button>
                      );
                    })}
                  </Div>
                )}
              </Div>
            )}

            {/* 통화 선택 — 이커머스 모듈이 'header_currency' 슬롯에 주입(layout_extensions).
                헤더는 슬롯 이름만 알고 통화/모듈을 모름. 모듈 비활성 시 빈 슬롯 → 미렌더(인프라 자동 게이트).
                id 지정 필수 — 같은 슬롯이 모바일 헤더 SlotContainer 와 동시 렌더되므로 주입 컴포넌트
                root id 가 컨테이너별로 스코프되도록(SlotContainer 가 id 로 자식 root id 를 고유화) 한다. */}
            <SlotContainer slotId="header_currency" id="header_currency_slot_desktop" className="flex items-center" />

            {/* 사용자 메뉴 — 사용자 정보를 받는 동안에는 회원 단추 모양의 빈 자리(아바타 sm 원 + 이름 막대 + 펼침 표시 자리 — 이름 길이에 따라 받은 뒤 폭이 조금 달라질 수 있다).
                받는 중을 비회원으로 읽으면 회원에게 로그인·회원가입이 잠깐 보였다 */}
            {userLoading ? (
              <Div role="status" aria-label={t('common.loading')} className="flex items-center gap-2 p-2" data-testid="header-user-skeleton">
                <Span aria-hidden="true" data-skeleton="avatar" className="block w-8 h-8 rounded-full bg-gray-200 dark:bg-gray-700 animate-pulse" />
                <Span
                  aria-hidden="true"
                  data-skeleton="name"
                  className={
                    viewportWidth >= BREAKPOINTS.sm
                      ? 'block h-4 w-20 max-w-32 rounded bg-gray-200 dark:bg-gray-700 animate-pulse'
                      : 'hidden h-4 w-20 max-w-32 rounded bg-gray-200 dark:bg-gray-700 animate-pulse'
                  }
                />
                <Span aria-hidden="true" className="block w-4 h-4" />
              </Div>
            ) : user?.uuid ? (
              <Div ref={userMenuRef} className="relative">
                <Button
                  onClick={() => setShowUserMenu(!showUserMenu)}
                  className="flex items-center gap-2 p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white"
                >
                  <Avatar
                    avatar={user.avatar}
                    name={userShownName}
                    size="sm"
                  />
                  {/* 이름은 한 줄 … (최대 8rem). truncate(nowrap)는 최소 폭이 이름 전체라 묶음이 줄지 못한다 — 줄바꿈을 허용하고(break-all)
                      한 줄만 보이게(line-clamp-1) 해 최소 폭을 3rem 으로 낮춘다. 이름이 길어도 검색창이 좁아지지 않는다(공개 #143). */}
                  <Span
                    className={
                      viewportWidth >= BREAKPOINTS.sm
                        ? 'line-clamp-1 break-all text-sm font-medium max-w-32 min-w-12'
                        : 'hidden break-all text-sm font-medium max-w-32 min-w-12'
                    }
                    title={userShownName}
                    data-testid="header-user-name"
                  >{userShownName}</Span>
                  <Icon name="chevron-down" className="w-4 h-4" />
                </Button>

                {/* 드롭다운 메뉴 */}
                {showUserMenu && (
                  <Div className="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg py-1 z-50">
                    {/* 사용자 정보 헤더 */}
                    <Div className="px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                      <Div className="flex items-center gap-3">
                        <Avatar
                          avatar={user.avatar}
                          name={userShownName}
                          size="md"
                        />
                        <Div className="min-w-0">
                          <Div className="text-sm font-medium text-gray-900 dark:text-white truncate">{userShownName}</Div>
                          <Div className="text-xs text-muted">{t('common.member')}</Div>
                        </Div>
                      </Div>
                    </Div>

                    {/* 메뉴 항목 */}
                    <Div className="py-1">
                      {/* 관리자 메뉴 (is_admin일 때만 표시) - 하이퍼링크로 전체 페이지 새로고침 */}
                      {user.is_admin && (
                        <>
                          <A
                            href="/admin"
                            className="block w-full text-left px-4 py-2 text-sm text-blue-600 dark:text-blue-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer font-medium"
                          >
                            <Icon name="settings" className="inline w-4 h-4 mr-2" />
                            {t('common.admin_menu')}
                          </A>
                          <Hr className="my-1 border-gray-200 dark:border-gray-700" />
                        </>
                      )}
                      <LinkButton href="/mypage" onNavigate={() => { navigate('/mypage'); setShowUserMenu(false); }} className="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer">
                        <Icon name="user" className="inline w-4 h-4 mr-2" />
                        {t('common.mypage')}
                      </LinkButton>
                      {/* 주문내역·위시리스트 — 쇼핑몰 모듈이 꺼져 있으면 숨긴다 */}
                      {shopEnabled && (
                        <>
                          <LinkButton href="/mypage/orders" onNavigate={() => { navigate('/mypage/orders'); setShowUserMenu(false); }} className="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer">
                            <Icon name="shopping-bag" className="inline w-4 h-4 mr-2" />
                            {t('mypage.tabs.orders')}
                          </LinkButton>
                          <LinkButton href="/mypage/wishlist" onNavigate={() => { navigate('/mypage/wishlist'); setShowUserMenu(false); }} className="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer">
                            <Icon name="heart" className="inline w-4 h-4 mr-2" />
                            {t('mypage.tabs.wishlist')}
                          </LinkButton>
                        </>
                      )}
                    </Div>

                    {/* 언어 선택은 헤더 독립 버튼으로 일원화(드롭다운에서 제거) — 비회원도 헤더에서 전환 가능 */}

                    <Hr className="my-1 border-gray-200 dark:border-gray-700" />
                    <Button
                      onClick={handleLogout}
                      className="block w-full text-left px-4 py-2 text-sm text-red-700 dark:text-red-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                    >
                      <Icon name="right-from-bracket" className="inline w-4 h-4 mr-2" />
                      {t('auth.logout')}
                    </Button>
                  </Div>
                )}
              </Div>
            ) : (
              <Div className="flex items-center gap-1.5 whitespace-nowrap">
                {/* 주문조회(쇼핑몰 모듈이 켜져 있을 때만) — 로그인 페이지로 진입. 회원은 로그인 후 redirect 파라미터로 마이페이지 주문 내역으로 이동, 비회원은 로그인 페이지의 '비회원 주문 조회' 링크로 폼 진입. 로그아웃된 회원이 비회원 페이지에서 막다른 길에 빠지는 케이스를 차단한다. */}
                {shopEnabled && (
                  <LinkButton
                    href="/login?redirect=/mypage/orders"
                    onNavigate={() => navigate('/login?redirect=/mypage/orders')}
                    className="px-2.5 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white cursor-pointer"
                  >
                    {t('shop.guest_order_form.nav_link')}
                  </LinkButton>
                )}
                <LinkButton
                  href="/login"
                  onNavigate={() => navigate('/login')}
                  className="px-2.5 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white cursor-pointer"
                >
                  {t('auth.login')}
                </LinkButton>
                {registrationEnabled && (
                  <LinkButton
                    href="/register"
                    onNavigate={() => navigate('/register')}
                    className="ml-1 px-3 py-2 text-sm font-medium text-white bg-emerald-700 dark:bg-emerald-700 rounded-lg hover:bg-emerald-800 dark:hover:bg-emerald-800 cursor-pointer"
                  >
                    {t('auth.register_link')}
                  </LinkButton>
                )}
              </Div>
            )}

            {/* 모바일 햄버거 메뉴 (모바일 전용) */}
            {isMobile && (
              <Button
                onClick={onMobileMenuOpen}
                aria-label={t('user.menu')}
                className="p-2 text-gray-600 dark:text-gray-400"
              >
                <Icon name="menu" className="w-6 h-6 text-2xl leading-none" />
              </Button>
            )}
          </Div>
        </Div>
      </Div>

      {/* 탭 네비게이션 (데스크톱 전용) */}
      {!isMobile && (
      <Nav className="border-t border-gray-200 dark:border-gray-800">
        <Div className={`max-w-7xl mx-auto ${containerPadding}`}>
          <Div ref={menuNavRef} className="flex items-center gap-1 h-12 overflow-x-auto" data-testid="header-menu-nav">
            {navMenu.map((item, index) => renderTopItem(item, index))}

            {/* 더보기 드롭다운 */}
            {hiddenBoards.length > 0 && (
              <Div ref={moreButtonRef} className="relative">
                <Button
                  onClick={() => {
                    if (!showMoreBoards && moreButtonRef.current) {
                      const rect = moreButtonRef.current.getBoundingClientRect();
                      setDropdownPosition({
                        top: rect.bottom + 4,
                        left: rect.left,
                      });
                    }
                    setShowMoreBoards(!showMoreBoards);
                  }}
                  className="flex items-center gap-1 px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white"
                >
                  {t('nav.more')}
                  <Icon name="chevron-down" className="w-4 h-4" />
                </Button>
                {showMoreBoards && (
                  <Div
                    className="fixed w-48 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg py-1 z-50"
                    style={{ top: `${dropdownPosition.top}px`, left: `${dropdownPosition.left}px` }}
                  >
                    {hiddenBoards.map((board) => {
                      const isActive = isActiveRoute(`/board/${board.slug}`);
                      return (
                        <LinkButton
                          key={board.id}
                          href={`/board/${board.slug}`}
                          onNavigate={() => {
                            navigate(`/board/${board.slug}`);
                            setShowMoreBoards(false);
                          }}
                          className={`block w-full text-left px-4 py-2 text-sm cursor-pointer ${
                            isActive
                              ? 'bg-gray-900 text-white dark:bg-white dark:text-gray-900'
                              : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
                          }`}
                          aria-current={isActive ? 'page' : undefined}
                        >
                          {board.icon && <Span className="mr-1">{board.icon}</Span>}
                          <Span className="block min-w-0 truncate">{board.name}</Span>
                        </LinkButton>
                      );
                    })}
                  </Div>
                )}
              </Div>
            )}
          </Div>
        </Div>
      </Nav>
      )}
    </HeaderBasic>
  );
};

export default Header;
