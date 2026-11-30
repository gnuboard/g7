import { default as React } from 'react';
import { EditorAttrs } from '../../types';
export interface HtmlContentProps {
    /**
     * 콘텐츠 (HTML 또는 일반 텍스트)
     */
    content?: string;
    /**
     * 콘텐츠가 HTML 형식인지 여부
     * - true: HTML 렌더링 (DOMPurify 적용, prose 스타일)
     * - false: 일반 텍스트 (whitespace-pre-wrap으로 줄바꿈 보존)
     * @default true
     */
    isHtml?: boolean;
    /**
     * 사용자 정의 클래스
     */
    className?: string;
    /**
     * DOMPurify 설정 오버라이드 (isHtml=true일 때만 사용)
     */
    purifyConfig?: any;
    /**
     * 본문 이미지 srcset 의 `sizes` 값 (isHtml=true일 때만 사용)
     * 본문 칸 너비가 레이아웃마다 달라, 브라우저가 고를 후보 폭을 레이아웃이 바꿀 수 있게 연다.
     * @default "(min-width: 1024px) 768px, 100vw"
     */
    imageSizes?: string;
    /**
     * 레이아웃 JSON에서 text 속성으로 전달되는 콘텐츠
     * content보다 우선순위가 높음
     */
    text?: string;
    /**
     * 회원이 쓴 본문(게시판 글·답글·리뷰 등)의 링크 rel 을 다시 정한다 (isHtml=true일 때만 사용)
     * - 다른 호스트의 http(s) 링크: 작성자가 적은 rel 을 덮어 `noopener noreferrer nofollow ugc`
     * - 같은 호스트·상대 주소(그 밖의 스킴 포함): 작성자 rel 을 지운다. 단 `target="_blank"` 면 `noopener noreferrer`
     * 같은 호스트 판정은 `window.location.host`. 운영자가 쓴 본문(페이지·상품 상세·약관)에는 켜지 않는다 — 사이트 자체 링크까지
     * nofollow 가 붙는다. 봇 화면 짝은 HtmlSanitizer::sanitizeContent 의 ugcLinks 다.
     * @default false (종전 동작: 외부 http(s) 링크에 rel 이 없을 때만 `noopener noreferrer`)
     */
    ugcLinks?: boolean;
    /**
   * DOM id 속성 (레이아웃 편집기 코어 일괄 ID)
   */
    id?: string;
    /**
       * 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread)
       */
    editorAttrs?: EditorAttrs;
}
/**
 * HtmlContent 콘텐츠 렌더링 컴포넌트
 *
 * HTML과 일반 텍스트를 안전하게 렌더링하는 범용 composite 컴포넌트입니다.
 * - isHtml=true: DOMPurify를 사용하여 XSS 공격 방지
 * - isHtml=false: 일반 텍스트로 렌더링 (줄바꿈 보존)
 *
 * @example
 * // HTML 렌더링 (기본값)
 * <HtmlContent content="<p>안녕하세요</p>" />
 *
 * // 일반 텍스트 렌더링
 * <HtmlContent
 *   content="안녕하세요\n줄바꿈이 보존됩니다"
 *   isHtml={false}
 * />
 *
 * // 커스텀 클래스 적용
 * <HtmlContent
 *   content="<p>게시글 내용</p>"
 *   className="prose dark:prose-invert"
 * />
 *
 * // DOMPurify 설정 커스터마이징 (HTML 모드)
 * <HtmlContent
 *   content="<p>내용</p>"
 *   purifyConfig={{ ALLOWED_TAGS: ['p', 'br', 'strong', 'em'] }}
 * />
 */
export declare const HtmlContent: React.FC<HtmlContentProps>;
