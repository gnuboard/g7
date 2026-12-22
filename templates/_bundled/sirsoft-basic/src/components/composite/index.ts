// e2e:allow 편집기 ComponentRegistry 등록맵에 SlotContainer 추가(편집기 IIFE 번들 포함 — 헤더 통화 슬롯 렌더). 편집기 캔버스 렌더는 Chrome MCP 라이브 실측 + Vitest 로 검증. 사용자 사이트 런타임 무변경.
/**
 * sirsoft-basic 템플릿 Composite 컴포넌트 등록
 *
 * 이 파일에서 모든 Composite 컴포넌트를 export합니다.
 * G7Core에서 자동으로 로드하여 레이아웃 JSON에서 사용할 수 있습니다.
 */

// 레이아웃 컴포넌트
export { default as Header } from './Header';
export { default as Footer } from './Footer';
export { default as MobileNav } from './MobileNav';
export { NotificationCenter } from './NotificationCenter';
export type { NotificationCenterProps, NotificationItem } from './NotificationCenter';

// 상품 관련 컴포넌트
export { default as ProductCard } from './ProductCard';
export { BrandMark } from './BrandMark';
export type { BrandMarkProps, BrandMarkData } from './BrandMark';
// 타임세일 카운트다운 — 서버 시각(server_time)으로 시차를 보정해 1초마다 센다
export { SaleCountdown } from './SaleCountdown';
export type { SaleCountdownProps } from './SaleCountdown';
// 회원등급 엠블럼 — 배지 아이콘을 크게, 아이콘이 없으면 등급 문구를 같은 원판에 그린다
export { GradeEmblem } from './GradeEmblem';
export type { GradeEmblemProps, GradeEmblemSize, GradeIconSpec } from './GradeEmblem';
export { default as ImageGallery } from './ImageGallery';
export { default as ProductImageViewer } from './ProductImageViewer';
export { default as QuantitySelector } from './QuantitySelector';
// 가로 상품 줄 컨테이너 — 자식 카드를 감싸 손가락 넘김·이전/다음 단추로 넘긴다
export { ProductRail } from './ProductRail';
export type { ProductRailProps } from './ProductRail';
// 분류 칩 줄 컨테이너 — 자식 칩의 폭을 재서 한 줄·두 줄 배치를 정한다
export { ChipRows } from './ChipRows';
export type { ChipRowsProps } from './ChipRows';
// 기획전 상세의 따라오는 이동 줄 — 탭과 상품 묶음 이동 단추, 사이트 헤더 아래에 붙는다
export { ExhibitionNav } from './ExhibitionNav';
export type { ExhibitionNavProps, ExhibitionNavTab, ExhibitionNavItem } from './ExhibitionNav';
// 좁은 화면 하단 구매바 — 가격과 구매 단추를 화면 아래에 고정한다
export { MobileBuyBar } from './MobileBuyBar';
export type { MobileBuyBarProps } from './MobileBuyBar';
// 좁은 화면 바텀시트 — 화면 레이아웃 안에 두는 대화 상자 컨테이너
export { BottomSheet } from './BottomSheet';
export type { BottomSheetProps } from './BottomSheet';

// 회원 항목 입력칸 (가입, 내 정보, 추가 정보 입력 공용)
export { default as MemberFieldInput } from './MemberFieldInput';
export type { MemberFieldInputProps, MemberFieldContract } from './MemberFieldInput';

// 게시판 관련 컴포넌트
export { default as RichTextEditor } from './RichTextEditor';
export { HtmlContent } from './HtmlContent';
export { HtmlEditor } from './HtmlEditor';

// 콘텐츠 유틸리티
export { ExpandableContent } from './ExpandableContent';

// 공통 컴포넌트
export { default as FileUploader } from './FileUploader';
export { ConfirmDialog } from './ConfirmDialog';
export { default as Toast } from './Toast';
export { default as PageTransitionIndicator } from './PageTransitionIndicator';
export { default as PageTransitionBlur } from './PageTransitionBlur';
export { default as PageSkeleton } from './PageSkeleton';
export { default as PageLoading } from './PageLoading';
export { default as ThemeToggle } from './ThemeToggle';
export { Pagination } from './Pagination';
export { SearchBar } from './SearchBar';
// 최근 검색어 펼침 목록을 가진 검색창 — 머리글·모바일 서랍·통합검색 화면 (엔진 G7Core.useSearchHistory)
export { RecentSearchCombobox } from './RecentSearchCombobox';
export type { RecentSearchComboboxProps, RecentSearchItem } from './RecentSearchCombobox';
export { Avatar } from './Avatar';
// 방문자 카운터 — 홈 하단 오늘·어제·최대·전체
export { VisitorCounter } from './VisitorCounter';
export type { VisitorCounterProps, VisitorCounterLabels } from './VisitorCounter';
// 인기검색어 — 사이트 어디에나 놓는 목록
export { PopularSearches } from './PopularSearches';
export type { PopularSearchesProps, PopularSearchesLabels, PopularSearchTerm } from './PopularSearches';
export { AvatarUploader } from './AvatarUploader';
export { UserInfo } from './UserInfo';
export { Modal } from './Modal';
export { TabNavigation } from './TabNavigation';
export { SlotContainer } from './SlotContainer';
// AddressSearch는 별도 컴포넌트가 아닌 sirsoft-daum_postcode 플러그인의 extension_point 방식 사용

/**
 * 컴포넌트 등록 맵
 *
 * G7Core 템플릿 엔진에서 레이아웃 JSON의 컴포넌트 이름을
 * 실제 컴포넌트로 매핑할 때 사용합니다.
 *
 * @example
 * // 레이아웃 JSON에서 사용
 * {
 *   "type": "composite",
 *   "name": "Header",
 *   "props": { ... }
 * }
 */
export const compositeComponents = {
  // 레이아웃
  Header: () => import('./Header'),
  Footer: () => import('./Footer'),
  MobileNav: () => import('./MobileNav'),
  // 슬롯 컨테이너 — 모듈 주입 UI(헤더 통화 셀렉터 등)를 떙겨 렌더. 등록맵 누락 시
  // 편집기 캔버스 IIFE 번들에 포함되지 않아 "Component not found in bundle" 로 렌더 실패한다
  // (운영 사이트는 별도 등록 경로라 정상이나 편집기 미리보기에서만 슬롯이 통째로 비는 회귀).
  SlotContainer: () => import('./SlotContainer'),
  NotificationCenter: () => import('./NotificationCenter'),

  // 상품
  ProductCard: () => import('./ProductCard'),
  // 결제 브랜드 마크(배지/SVG) — 카탈로그 _cached_brand_mark 를 데이터 기반 렌더
  BrandMark: () => import('./BrandMark'),
  // 타임세일 카운트다운 — 등록맵에 없으면 편집기 캔버스 번들에서 빠진다
  SaleCountdown: () => import('./SaleCountdown'),
  GradeEmblem: () => import('./GradeEmblem'),
  ImageGallery: () => import('./ImageGallery'),
  ProductImageViewer: () => import('./ProductImageViewer'),
  QuantitySelector: () => import('./QuantitySelector'),
  ProductRail: () => import('./ProductRail'),
  ChipRows: () => import('./ChipRows'),
  MobileBuyBar: () => import('./MobileBuyBar'),
  BottomSheet: () => import('./BottomSheet'),

  // 회원 항목
  MemberFieldInput: () => import('./MemberFieldInput'),

  // 게시판
  RichTextEditor: () => import('./RichTextEditor'),
  HtmlContent: () => import('./HtmlContent'),
  HtmlEditor: () => import('./HtmlEditor'),

  // 콘텐츠 유틸리티
  ExpandableContent: () => import('./ExpandableContent'),

  // 공통
  FileUploader: () => import('./FileUploader'),
  ConfirmDialog: () => import('./ConfirmDialog'),
  Toast: () => import('./Toast'),
  PageTransitionIndicator: () => import('./PageTransitionIndicator'),
  PageTransitionBlur: () => import('./PageTransitionBlur'),
  PageSkeleton: () => import('./PageSkeleton'),
  PageLoading: () => import('./PageLoading'),
  ThemeToggle: () => import('./ThemeToggle'),
  Pagination: () => import('./Pagination'),
  SearchBar: () => import('./SearchBar'),
  // 최근 검색어 검색창 — 등록맵에 없으면 편집기 캔버스 번들에서 빠진다
  RecentSearchCombobox: () => import('./RecentSearchCombobox'),
  Avatar: () => import('./Avatar'),
  // 방문자 카운터 — 등록맵에 없으면 편집기 캔버스 번들에서 빠진다
  VisitorCounter: () => import('./VisitorCounter'),
  // 인기검색어 — 등록맵에 없으면 편집기 캔버스 번들에서 빠진다
  PopularSearches: () => import('./PopularSearches'),
  AvatarUploader: () => import('./AvatarUploader'),
  UserInfo: () => import('./UserInfo'),
  Modal: () => import('./Modal'),
  TabNavigation: () => import('./TabNavigation'),
  // 최신글 위젯(게시판 모듈 컴포넌트의 템플릿 대체본) — 등록맵에 없으면 편집기 캔버스 번들에서 빠진다.
  // 좌표는 레지스트리 키와 같은 `sirsoft-board.LatestPosts` 다.
  'sirsoft-board.LatestPosts': () => import('../overrides/sirsoft-board/LatestPosts'),
  // 라벨 상품 진열(이커머스 모듈 컴포넌트의 템플릿 대체본) — 위와 같은 까닭으로 등재한다
  'sirsoft-ecommerce.LabelProducts': () => import('../overrides/sirsoft-ecommerce/LabelProducts'),
  // AddressSearch는 sirsoft-daum_postcode 플러그인의 extension_point 방식 사용
};

/**
 * 컴포넌트 타입 정의 (TypeScript 자동완성용)
 */
export type CompositeComponentName = keyof typeof compositeComponents;
