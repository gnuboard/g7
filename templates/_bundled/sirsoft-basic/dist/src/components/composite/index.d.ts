/**
 * sirsoft-basic 템플릿 Composite 컴포넌트 등록
 *
 * 이 파일에서 모든 Composite 컴포넌트를 export합니다.
 * G7Core에서 자동으로 로드하여 레이아웃 JSON에서 사용할 수 있습니다.
 */
export { default as Header } from './Header';
export { default as Footer } from './Footer';
export { default as MobileNav } from './MobileNav';
export { NotificationCenter } from './NotificationCenter';
export type { NotificationCenterProps, NotificationItem } from './NotificationCenter';
export { default as ProductCard } from './ProductCard';
export { BrandMark } from './BrandMark';
export type { BrandMarkProps, BrandMarkData } from './BrandMark';
export { SaleCountdown } from './SaleCountdown';
export type { SaleCountdownProps } from './SaleCountdown';
export { GradeEmblem } from './GradeEmblem';
export type { GradeEmblemProps, GradeEmblemSize, GradeIconSpec } from './GradeEmblem';
export { default as ImageGallery } from './ImageGallery';
export { default as ProductImageViewer } from './ProductImageViewer';
export { default as QuantitySelector } from './QuantitySelector';
export { ProductRail } from './ProductRail';
export type { ProductRailProps } from './ProductRail';
export { ChipRows } from './ChipRows';
export type { ChipRowsProps } from './ChipRows';
export { ExhibitionNav } from './ExhibitionNav';
export type { ExhibitionNavProps, ExhibitionNavTab, ExhibitionNavItem } from './ExhibitionNav';
export { MobileBuyBar } from './MobileBuyBar';
export type { MobileBuyBarProps } from './MobileBuyBar';
export { BottomSheet } from './BottomSheet';
export type { BottomSheetProps } from './BottomSheet';
export { default as MemberFieldInput } from './MemberFieldInput';
export type { MemberFieldInputProps, MemberFieldContract } from './MemberFieldInput';
export { default as RichTextEditor } from './RichTextEditor';
export { HtmlContent } from './HtmlContent';
export { HtmlEditor } from './HtmlEditor';
export { ExpandableContent } from './ExpandableContent';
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
export { RecentSearchCombobox } from './RecentSearchCombobox';
export type { RecentSearchComboboxProps, RecentSearchItem } from './RecentSearchCombobox';
export { Avatar } from './Avatar';
export { VisitorCounter } from './VisitorCounter';
export type { VisitorCounterProps, VisitorCounterLabels } from './VisitorCounter';
export { PopularSearches } from './PopularSearches';
export type { PopularSearchesProps, PopularSearchesLabels, PopularSearchTerm } from './PopularSearches';
export { AvatarUploader } from './AvatarUploader';
export { UserInfo } from './UserInfo';
export { Modal } from './Modal';
export { TabNavigation } from './TabNavigation';
export { SlotContainer } from './SlotContainer';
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
export declare const compositeComponents: {
    Header: () => Promise<typeof import("./Header")>;
    Footer: () => Promise<typeof import("./Footer")>;
    MobileNav: () => Promise<typeof import("./MobileNav")>;
    SlotContainer: () => Promise<typeof import("./SlotContainer")>;
    NotificationCenter: () => Promise<typeof import("./NotificationCenter")>;
    ProductCard: () => Promise<typeof import("./ProductCard")>;
    BrandMark: () => Promise<typeof import("./BrandMark")>;
    SaleCountdown: () => Promise<typeof import("./SaleCountdown")>;
    GradeEmblem: () => Promise<typeof import("./GradeEmblem")>;
    ImageGallery: () => Promise<typeof import("./ImageGallery")>;
    ProductImageViewer: () => Promise<typeof import("./ProductImageViewer")>;
    QuantitySelector: () => Promise<typeof import("./QuantitySelector")>;
    ProductRail: () => Promise<typeof import("./ProductRail")>;
    ChipRows: () => Promise<typeof import("./ChipRows")>;
    MobileBuyBar: () => Promise<typeof import("./MobileBuyBar")>;
    BottomSheet: () => Promise<typeof import("./BottomSheet")>;
    MemberFieldInput: () => Promise<typeof import("./MemberFieldInput")>;
    RichTextEditor: () => Promise<typeof import("./RichTextEditor")>;
    HtmlContent: () => Promise<typeof import("./HtmlContent")>;
    HtmlEditor: () => Promise<typeof import("./HtmlEditor")>;
    ExpandableContent: () => Promise<typeof import("./ExpandableContent")>;
    FileUploader: () => Promise<typeof import("./FileUploader")>;
    ConfirmDialog: () => Promise<typeof import("./ConfirmDialog")>;
    Toast: () => Promise<typeof import("./Toast")>;
    PageTransitionIndicator: () => Promise<typeof import("./PageTransitionIndicator")>;
    PageTransitionBlur: () => Promise<typeof import("./PageTransitionBlur")>;
    PageSkeleton: () => Promise<typeof import("./PageSkeleton")>;
    PageLoading: () => Promise<typeof import("./PageLoading")>;
    ThemeToggle: () => Promise<typeof import("./ThemeToggle")>;
    Pagination: () => Promise<typeof import("./Pagination")>;
    SearchBar: () => Promise<typeof import("./SearchBar")>;
    RecentSearchCombobox: () => Promise<typeof import("./RecentSearchCombobox")>;
    Avatar: () => Promise<typeof import("./Avatar")>;
    VisitorCounter: () => Promise<typeof import("./VisitorCounter")>;
    PopularSearches: () => Promise<typeof import("./PopularSearches")>;
    AvatarUploader: () => Promise<typeof import("./AvatarUploader")>;
    UserInfo: () => Promise<typeof import("./UserInfo")>;
    Modal: () => Promise<typeof import("./Modal")>;
    TabNavigation: () => Promise<typeof import("./TabNavigation")>;
    'sirsoft-board.LatestPosts': () => Promise<typeof import("../overrides/sirsoft-board/LatestPosts")>;
    'sirsoft-ecommerce.LabelProducts': () => Promise<typeof import("../overrides/sirsoft-ecommerce/LabelProducts")>;
};
/**
 * 컴포넌트 타입 정의 (TypeScript 자동완성용)
 */
export type CompositeComponentName = keyof typeof compositeComponents;
