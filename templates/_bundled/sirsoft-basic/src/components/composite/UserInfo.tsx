/**
 * UserInfo 컴포넌트
 *
 * 게시글 작성자 정보를 표시하고 드롭다운 메뉴를 제공하는 통합 컴포넌트입니다.
 * - 작성자 이름, 서브텍스트 표시
 * - 클릭 시 드롭다운 메뉴 (회원인 경우)
 * - 비회원인 경우 배지 표시
 * - 탈퇴한 사용자인 경우 "탈퇴한 사용자" 텍스트 표시
 *
 * ## Props 우선순위
 * 명시적으로 전달한 props가 author에서 추출한 값보다 우선합니다.
 * - 이름: text > name > author.name
 * - 사용자 ID: userId > author.id
 * - 비회원 여부: isGuest > author.is_guest
 * - 탈퇴 여부: isWithdrawn || author.status === 'withdrawn'
 *
 * @example
 * // 레이아웃 JSON에서 사용 (author 객체 전달 - 권장)
 * {
 *   "type": "composite",
 *   "name": "UserInfo",
 *   "props": {
 *     "author": "{{post.author}}",
 *     "subText": "{{post.created_at | datetime}}"
 *   }
 * }
 *
 * @example
 * // author와 개별 props 혼합 사용 (개별 props가 우선)
 * {
 *   "type": "composite",
 *   "name": "UserInfo",
 *   "props": {
 *     "author": "{{post.author}}",
 *     "name": "관리자",
 *     "subText": "{{post.created_at | datetime}}"
 *   }
 * }
 * // author.name이 "홍길동"이어도 "관리자"가 표시됨
 */

import React, { useState, useRef, useEffect, useCallback, useId } from 'react';
import { createPortal } from 'react-dom';
import { Div } from '../basic/Div';
import { Button } from '../basic/Button';
import { Span } from '../basic/Span';
import { Icon } from '../basic/Icon';
import type { EditorAttrs } from '../../types';
import { isSameOriginRequest } from '../../support/sameOriginRequest';
import { LinkButton } from '../../support/LinkButton';
import { navigateTo } from '../../support/navigationLink';
import { escapeToClose, focusMenuEdge, menuKeyDown, menuTriggerKeyDown } from '../../support/keyboardActivation';

// G7Core.t() 번역 함수 참조
const t = (key: string, params?: Record<string, string | number>) =>
  (window as any).G7Core?.t?.(key, params) ?? key;

/**
 * 메뉴 항목 설정 인터페이스
 */
export interface MenuItemConfig {
  /** 메뉴 항목 식별자 */
  key: string;
  /** 표시 텍스트 */
  label: string;
  /** 아이콘 이름 (선택) */
  icon?: string;
  /** 이동 경로 ({{userId}} 치환 지원) */
  path?: string;
  /** 커스텀 클릭 핸들러 (선택) */
  onClick?: () => void;
  /** 표시 여부 (기본: true) */
  show?: boolean;
}

/**
 * Author 객체 인터페이스
 */
export interface AuthorInfo {
  /** 사용자 ID */
  id?: string | number;
  /** 사용자 UUID */
  uuid?: string;
  /** 사용자 이름(서버가 그 영역의 표시 이름을 실어 준다). 보일 값이 없으면 null */
  name?: string | null;
  /** 아바타 URL */
  avatar?: string;
  /** 사용자 상태 */
  status?: 'active' | 'inactive' | 'blocked' | 'withdrawn' | 'dormant' | 'pending_verification';
  /** 비회원 여부 */
  is_guest?: boolean;
  /**
   * 프로필 공개 여부(게시판 글·댓글 작성자 블록, 커머스 공개 후기 user 블록, 코어 7.2.2+).
   * false 면 기본 메뉴의 [프로필 보기]·[작성 글] 을 숨긴다. 값이 없으면(옛 서버) 공개로 본다
   */
  profile_public?: boolean;
}

/** 프로필이 비공개일 때 숨기는 기본 메뉴 항목 키 — 공개 프로필·작성 글 모아보기 화면으로 가는 두 항목 */
const PRIVATE_PROFILE_HIDDEN_KEYS = ['view_profile', 'view_posts'];

export interface UserInfoProps {
  /**
   * 작성자 객체 (권장)
   * API 응답의 author 객체를 그대로 전달하면 됩니다.
   * 개별 props(name, userId 등)가 함께 전달되면 개별 props가 우선합니다.
   */
  author?: AuthorInfo;

  /**
   * 사용자 이름 (author.name보다 우선). null 이면 author.name 으로 넘어간다
   */
  name?: string | null;

  /**
   * 사용자 ID (author.id보다 우선)
   */
  userId?: string | number;

  /**
   * 표시할 서브 텍스트 (날짜, 시간 등)
   */
  subText?: string;

  /**
   * 서브 텍스트의 title 속성 (tooltip용 원본 datetime)
   */
  subTextTitle?: string;

  /**
   * 비회원 여부 (author.is_guest보다 우선)
   * @default false
   */
  isGuest?: boolean;

  /**
   * 탈퇴한 사용자 여부 (author.status === 'withdrawn'과 OR 조건)
   * @default false
   */
  isWithdrawn?: boolean;

  /**
   * 드롭다운 표시 여부
   * @default true
   */
  showDropdown?: boolean;

  /**
   * 프로필 클릭 가능 여부 (드롭다운이 없을 때)
   * @default true
   */
  clickable?: boolean;

  /**
   * 사용자 프로필 경로 패턴
   * @default '/users/{userId}'
   */
  profilePath?: string;

  /**
   * 추가 className
   */
  className?: string;

  /**
   * 레이아웃 방향
   * @default 'vertical'
   */
  layout?: 'vertical' | 'horizontal';

  /**
   * 레이아웃 JSON에서 text 속성으로 전달되는 이름
   * name보다 우선순위가 높음
   */
  text?: string;

  /**
   * 이벤트 버블링 방지 여부
   * @default false
   */
  stopPropagation?: boolean;

  // 메뉴 커스터마이징
  /** 커스텀 메뉴 항목 (지정 시 기본 메뉴 대체) */
  menuItems?: MenuItemConfig[];
  /** 숨길 기본 메뉴 항목 키 배열 */
  hideMenuItems?: string[];
  /** 기본 메뉴에 추가할 항목 */
  appendMenuItems?: MenuItemConfig[];

    /**
   * DOM id 속성 (레이아웃 편집기 코어 일괄 ID)
   */
  id?: string;
/**
   * 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread)
   */
  editorAttrs?: EditorAttrs;
}

// 레이아웃별 컨테이너 클래스
const LAYOUT_CLASSES = {
  horizontal: 'flex items-center gap-1.5',
  vertical: 'flex flex-col items-start',
} as const;

// 기본 메뉴 항목 생성
const createDefaultMenuItems = (): MenuItemConfig[] => [
  {
    key: 'view_profile',
    label: t('userinfo.view_profile'),
    icon: 'user',
    path: '/users/{{userId}}',
  },
  {
    key: 'view_posts',
    label: t('userinfo.view_posts'),
    icon: 'file-lines',
    path: '/users/{{userId}}/posts',
  },
];

/**
 * 서브텍스트 렌더링 컴포넌트
 */
const SubText: React.FC<{ text?: string; title?: string }> = ({ text, title }) => {
  if (!text) return null;
  return (
    <Span className="text-sm text-muted" title={title}>
      {text}
    </Span>
  );
};

/**
 * UserInfo 컴포넌트
 */
export const UserInfo: React.FC<UserInfoProps> = ({
  author,
  name,
  userId,
  subText,
  subTextTitle,
  isGuest = false,
  isWithdrawn = false,
  showDropdown = true,
  clickable = true,
  profilePath = '/users/{userId}',
  className = '',
  layout = 'vertical',
  text,
  stopPropagation = false,
  menuItems,
  hideMenuItems = [],
  appendMenuItems = [],
  id,
  editorAttrs,
}) => {
  // 명시적 props > author 추출값 순서로 결정
  const actualUserId = userId ?? author?.uuid;
  const actualIsGuest = isGuest || author?.is_guest || false;
  // 회원 번호는 남았는데 계정이 지워진 작성자 — 서버가 `{uuid: null, is_guest: false}` 로 준다(관리자가 삭제한 회원의 글·댓글).
  // uuid 가 없다고 비회원으로 보면 이름 빈 칸 + 「비회원」 배지가 된다 — 탈퇴한 사용자처럼 그린다.
  const accountGone = !isGuest && author?.is_guest === false && !actualUserId;
  const actualIsWithdrawn = isWithdrawn || author?.status === 'withdrawn' || accountGone;

  // 이름 우선순위: text > name > author.name
  // 탈퇴한 사용자는 "탈퇴한 사용자" 텍스트 표시
  const actualName = actualIsWithdrawn
    ? t('userinfo.withdrawn_user')
    : (text ?? name ?? author?.name ?? '');

  // 드롭다운 상태
  const [showMenu, setShowMenu] = useState(false);
  const [menuPosition, setMenuPosition] = useState({ top: 0, left: 0 });
  const containerRef = useRef<HTMLDivElement>(null);
  const dropdownRef = useRef<HTMLDivElement>(null);
  const buttonRef = useRef<HTMLButtonElement>(null);
  // 키보드로 연 메뉴가 열린 뒤 포커스를 옮길 끝(첫 항목, 마지막 항목). 마우스로 열면 비어 있어 포커스를 옮기지 않는다
  const pendingEdgeRef = useRef<'first' | 'last' | null>(null);
  const menuId = `userinfo-menu-${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;

  // 프로필 경로 생성
  const actualProfilePath = profilePath.replace('{userId}', String(actualUserId ?? ''));

  // 컨테이너 클래스
  const containerClass = `${LAYOUT_CLASSES[layout]} ${className}`;

  // 메뉴 외부 클릭 시 닫기 + 스크롤/리사이즈 시 닫기
  useEffect(() => {
    if (!showMenu) return;

    const handleClickOutside = (event: MouseEvent) => {
      const target = event.target as Node;
      const isInsideContainer = containerRef.current?.contains(target);
      const isInsideDropdown = dropdownRef.current?.contains(target);

      if (!isInsideContainer && !isInsideDropdown) {
        setShowMenu(false);
      }
    };

    const handleScrollOrResize = () => setShowMenu(false);

    document.addEventListener('mousedown', handleClickOutside);
    window.addEventListener('scroll', handleScrollOrResize, true);
    window.addEventListener('resize', handleScrollOrResize);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      window.removeEventListener('scroll', handleScrollOrResize, true);
      window.removeEventListener('resize', handleScrollOrResize);
    };
  }, [showMenu]);

  // 최종 메뉴 항목 계산
  const getMenuItems = useCallback((): MenuItemConfig[] => {
    // 커스텀 메뉴가 지정된 경우 그대로 사용
    if (menuItems && menuItems.length > 0) {
      return menuItems.filter((item) => item.show !== false);
    }

    // 기본 메뉴에서 숨길 항목 제거 — 작성자가 프로필을 비공개로 했으면(`profile_public === false`) 프로필·작성 글 두 항목도 뺀다.
    // 두 화면과 그 API 가 비공개 회원을 막으므로(403) 눌러도 갈 곳이 없다. 값이 없는 옛 응답은 그대로 보인다
    const isProfilePrivate = author?.profile_public === false;
    const defaultItems = createDefaultMenuItems();
    let items = defaultItems.filter(
      (item) => !hideMenuItems.includes(item.key)
        && item.show !== false
        && !(isProfilePrivate && PRIVATE_PROFILE_HIDDEN_KEYS.includes(item.key))
    );

    // 추가 항목 병합
    if (appendMenuItems && appendMenuItems.length > 0) {
      items = [...items, ...appendMenuItems.filter((item) => item.show !== false)];
    }

    return items;
  }, [menuItems, hideMenuItems, appendMenuItems, author?.profile_public]);

  // 드롭다운 위치 계산 (뷰포트 기준 fixed 위치 — Portal 사용)
  const updateMenuPosition = useCallback(() => {
    if (buttonRef.current) {
      const buttonRect = buttonRef.current.getBoundingClientRect();
      setMenuPosition({
        top: buttonRect.bottom + 4,
        left: buttonRect.left,
      });
    }
  }, []);

  // 키보드로 연 메뉴는 열린 직후 첫 항목(ArrowUp 이면 마지막)으로 포커스를 옮긴다 — 메뉴가 포털로 문서 끝에 붙어,
  // 옮기지 않으면 Tab 이 메뉴 밖 다음 글로 가고 화살표가 움직이지 않았다(8차 8부)
  useEffect(() => {
    if (!showMenu || !pendingEdgeRef.current) return;
    const edge = pendingEdgeRef.current;
    pendingEdgeRef.current = null;
    focusMenuEdge(dropdownRef.current, edge);
  }, [showMenu]);

  // 메뉴 항목 클릭 핸들러
  const handleMenuItemClick = useCallback((item: MenuItemConfig, e: React.MouseEvent) => {
    e.stopPropagation();
    e.preventDefault();
    setShowMenu(false);

    if (item.onClick) {
      item.onClick();
    } else if (item.path) {
      const path = item.path.replace(/\{\{userId\}\}/g, String(actualUserId ?? ''));
      // 보안: 같은 출처 경로로만 이동한다(메뉴 데이터의 외부 주소 차단). 이동은 엔진 navigate 핸들러로 —
      // 코어에는 `G7Core.navigate` 가 없다(종전 호출은 아무 일도 하지 않거나 전체 다시 부르기로 떨어졌다)
      if (isSameOriginNavPath(path)) navigateTo(path);
    }
  }, [actualUserId]);

  // 클릭 핸들러 (드롭다운 또는 프로필 이동)
  const handleClick = useCallback((e: React.MouseEvent) => {
    e.preventDefault();

    if (stopPropagation) {
      e.stopPropagation();
    }

    // 비회원이거나 userId가 없으면 아무 동작 안 함
    if (actualIsGuest || !actualUserId) {
      return;
    }

    // 드롭다운이 활성화된 경우
    if (showDropdown) {
      if (!showMenu) {
        updateMenuPosition();
      }
      setShowMenu((prev) => !prev);
    }
    // 드롭다운이 비활성화되고 클릭 가능한 경우
    else if (clickable) {
      navigateTo(actualProfilePath);
    }
  }, [stopPropagation, actualIsGuest, actualUserId, showDropdown, showMenu, updateMenuPosition, clickable, actualProfilePath]);

  // 비회원인 경우 — 이름은 회원 이름과 같이 한 줄 … (최대 8rem), 「비회원」 배지는 줄지 않는다. 좁은 줄(320px 인기글)에서
  // 이름·배지가 「관리/자」「비회/원」 으로 글자 단위로 접혔다(7.1.1).
  if ((actualIsGuest || !actualUserId) && !accountGone) {
    return (
      <Div className={containerClass} id={id} {...editorAttrs}>
        <Div className="flex items-center gap-1.5 min-w-0 text-muted">
          {actualName && <Span className="min-w-0 truncate max-w-32" title={actualName}>{actualName}</Span>}
          <Span className="shrink-0 whitespace-nowrap text-xs px-1.5 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded">
            {t('userinfo.guest_badge')}
          </Span>
        </Div>
        <SubText text={subText} title={subTextTitle} />
      </Div>
    );
  }

  // 탈퇴한 사용자인 경우
  if (actualIsWithdrawn) {
    return (
      <Div className={containerClass} id={id} {...editorAttrs}>
        <Span className="text-muted line-through">
          {actualName}
        </Span>
        <SubText text={subText} title={subTextTitle} />
      </Div>
    );
  }

  // 회원인 경우
  const finalMenuItems = getMenuItems();
  // className에 text- 색상 클래스가 있으면 nameButtonClass의 기본 색상을 대체
  const hasCustomColor = /\btext-\S+/.test(className);
  const defaultColorClass = hasCustomColor ? '' : 'text-gray-900 dark:text-white';
  // 이름은 한 줄 … 로 최대 8rem — 공백 없는 긴 이름이 작성일·버튼을 밀어내지 않는다(공개 #143).
  const nameButtonClass = (showDropdown || clickable)
    ? `${defaultColorClass} hover:text-blue-600 dark:hover:text-blue-400 cursor-pointer font-medium truncate max-w-32`.trim()
    : `${defaultColorClass} font-medium truncate max-w-32`.trim();

  // 비공개 프로필이라 드롭다운에 남은 항목이 없으면 이름을 누를 수 없는 글로 그린다 — 빈 메뉴를 여는 단추(aria-haspopup)를 두지 않는다
  if (showDropdown && author?.profile_public === false && finalMenuItems.length === 0) {
    return (
      <Div className={`relative inline-block ${className}`} id={id} {...editorAttrs}>
        <Div className={LAYOUT_CLASSES[layout]}>
          <Span className={`${defaultColorClass} font-medium truncate max-w-32`.trim()} title={actualName} data-testid="userinfo-name-private">
            {actualName}
          </Span>
          <SubText text={subText} title={subTextTitle} />
        </Div>
      </Div>
    );
  }

  return (
    // 메뉴(포털) 안 어디에서든 Esc 로 닫고 이름 단추로 돌아간다 — 종전에는 바깥 클릭과 스크롤로만 닫혔다
    <Div ref={containerRef} className={`relative inline-block ${className}`} id={id} {...editorAttrs} onKeyDown={escapeToClose(showMenu, () => setShowMenu(false), buttonRef)}>
      <Div className={LAYOUT_CLASSES[layout]}>
        {/* 드롭다운 없이 프로필로 가는 이름은 링크 — 새 탭으로 열 수 있다. 드롭다운을 여는 이름은 단추 그대로 */}
        {!showDropdown && clickable ? (
          <LinkButton
            href={actualProfilePath}
            onNavigate={() => navigateTo(actualProfilePath)}
            stopPropagation={stopPropagation}
            className={nameButtonClass}
          >
            {actualName}
          </LinkButton>
        ) : (
          <Button
            ref={buttonRef}
            onClick={handleClick}
            {...(showDropdown
              ? {
                  'aria-haspopup': 'menu' as const,
                  'aria-expanded': showMenu,
                  'aria-controls': showMenu ? menuId : undefined,
                  onKeyDown: menuTriggerKeyDown(
                    showMenu,
                    (open: boolean) => {
                      if (open) updateMenuPosition();
                      setShowMenu(open);
                    },
                    pendingEdgeRef,
                    dropdownRef
                  ),
                }
              : {})}
            className={nameButtonClass}
          >
            {actualName}
          </Button>
        )}
        <SubText text={subText} title={subTextTitle} />
      </Div>

      {/* 드롭다운 메뉴 - Portal로 document.body에 fixed 배치 (overflow-hidden 부모 회피) */}
      {showDropdown && showMenu && finalMenuItems.length > 0 && createPortal(
        <Div
          ref={dropdownRef}
          id={menuId}
          role="menu"
          onKeyDown={menuKeyDown(dropdownRef, buttonRef, () => setShowMenu(false))}
          className="fixed w-40 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg py-1 z-[9999]"
          style={{ top: menuPosition.top, left: menuPosition.left }}
          data-testid="author-dropdown-menu"
        >
          {finalMenuItems.map((item) => {
            const menuItemClass = 'flex items-center justify-start gap-2 w-full text-left px-3 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 focus:bg-gray-100 dark:focus:bg-gray-700 focus:outline-none cursor-pointer';
            // 주소로 가는 항목은 링크(새 탭 열기). 동작을 부르는 항목(onClick)은 단추 그대로
            if (!item.onClick && item.path) {
              const path = item.path.replace(/\{\{userId\}\}/g, String(actualUserId ?? ''));
              if (isSameOriginNavPath(path)) {
                return (
                  <LinkButton
                    key={item.key}
                    href={path}
                    onNavigate={() => {
                      setShowMenu(false);
                      navigateTo(path);
                    }}
                    stopPropagation
                    className={menuItemClass}
                    role="menuitem"
                    tabIndex={-1}
                    data-testid={`menu-item-${item.key}`}
                  >
                    {item.icon && <Icon name={item.icon} className="w-4 h-4" />}
                    <Span>{item.label}</Span>
                  </LinkButton>
                );
              }
            }

            return (
              <Button
                key={item.key}
                onClick={(e) => handleMenuItemClick(item, e)}
                className={menuItemClass}
                role="menuitem"
                tabIndex={-1}
                data-testid={`menu-item-${item.key}`}
              >
                {item.icon && <Icon name={item.icon} className="w-4 h-4" />}
                <Span>{item.label}</Span>
              </Button>
            );
          })}
        </Div>,
        document.body
      )}
    </Div>
  );
};

/**
 * 이동 폴백이 따라가도 되는 같은 출처 주소인지 판정합니다.
 *
 * `/` 하나로 시작하는 경로(`//`·`/\` 제외)는 문서 주소와 무관하게 같은 출처이고, 그 밖의 주소는 출처를 비교한다.
 *
 * @param target 이동할 주소
 * @returns 같은 출처면 true
 */
function isSameOriginNavPath(target: unknown): boolean {
  if (typeof target === 'string' && /^\/(?![/\\])/.test(target)) {
    return true;
  }

  return isSameOriginRequest(target);
}
