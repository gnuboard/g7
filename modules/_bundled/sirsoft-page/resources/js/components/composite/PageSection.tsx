import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
// @ts-ignore - DOMPurify 타입 정의 없음
import DOMPurify from 'dompurify';

/**
 * 문구를 현재 언어로 풉니다 — 번역이 없거나 엔진 밖이면 대체 문구를 씁니다.
 *
 * @param key 문구 키
 * @param fallback 대체 문구
 * @returns 화면에 보일 문구
 */
const tOr = (key: string, fallback: string): string => {
  const translated = (window as any).G7Core?.t?.(key);

  return typeof translated === 'string' && translated !== '' && translated !== key ? translated : fallback;
};

/**
 * 사이트가 하위 폴더에 놓였을 때의 주소 접두를 붙입니다.
 *
 * @param path `/` 로 시작하는 경로
 * @returns 접두가 붙은 경로
 */
const withSitePrefix = (path: string): string => {
  const api = (window as any).G7Core?.url?.api;

  return typeof api === 'function' ? api(path) : path;
};

/** 이 폭(px) 미만이면 좁은 화면 모양(안쪽 여백 16px)으로 그린다 — 엔진 반응형의 휴대폰 경계와 같다 */
const COMPACT_WIDTH = 768;

/** 스스로 받아 온 페이지 한 건(공개 조회 API 의 `data`) */
interface FetchedPage {
  slug: string;
  title: string;
  content: string;
  contentMode: 'html' | 'text';
}

export interface PageSectionProps {
  /**
   * 본문 (HTML 또는 일반 글). `children` 이 있으면 화면에는 `children` 을 그리고, 이 값은 본문이 비었는지 판정하는 데만 쓴다
   */
  content?: string;

  /**
   * 본문 형식 — `html` 이면 위험 요소를 걸러 그리고, `text` 면 글자 그대로(줄바꿈 보존) 그린다
   * @default "html"
   */
  contentMode?: 'html' | 'text';

  /**
   * 페이지 제목
   */
  title?: string;

  /**
   * 제목을 보일지
   * @default false
   */
  showTitle?: boolean;

  /**
   * 페이지로 가는 「더 보기」 링크를 보일지
   * @default false
   */
  showMore?: boolean;

  /**
   * 「더 보기」 링크 주소. 비우고 `slug` 를 주면 `/page/{slug}`
   */
  moreUrl?: string;

  /**
   * 접는 높이(px). 본문이 이보다 길면 이 높이에서 접고 「펼쳐 보기」 단추를 보인다. `null` 이면 제한 없음
   * @default null
   */
  maxHeight?: number | null;

  /**
   * 페이지 주소 이름(슬러그). `content` 와 `children` 없이 이 값만 주면 그 페이지를 스스로 받아 그린다
   */
  slug?: string;

  /**
   * 사용자 정의 클래스
   */
  className?: string;

  /**
   * DOM id 속성 (레이아웃 편집기 코어 일괄 ID)
   */
  id?: string;

  /**
   * 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread)
   */
  editorAttrs?: Record<string, unknown>;

  /**
   * 본문 자리에 그릴 노드. 있으면 `content` 대신 이것을 본문으로 쓴다(자리 조각이 본문 확장점을 넘기는 자리)
   */
  children?: React.ReactNode;

  /**
   * 틀(제목, 접기, 더 보기) 없이 걸러 낸 본문만 그린다 — 자리 조각 안 본문 확장점의 기본값으로 쓴다
   * @default false
   */
  bodyOnly?: boolean;
}

/** 기본 DOMPurify 설정 — 위험 태그와 속성만 막고 나머지는 둔다 */
const PURIFY_CONFIG: Record<string, any> = {
  FORBID_TAGS: [
    'script', 'noscript',
    'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'portal',
    'form', 'input', 'textarea', 'select', 'button',
    'style', 'link', 'meta', 'base',
    'body', 'head', 'html', 'title',
    'svg', 'math',
    'audio', 'video', 'source', 'track', 'canvas',
    'details', 'dialog',
    'plaintext', 'xmp', 'listing',
    'marquee', 'noframes', 'noembed', 'template', 'slot',
  ],
  FORBID_ATTR: [
    'onerror', 'onload', 'onclick', 'onmouseover', 'onfocus', 'onblur',
    'ontoggle', 'oncanplay', 'onloadstart',
    'formaction', 'xlink:href', 'action',
  ],
  ALLOW_DATA_ATTR: true,
  ADD_ATTR: ['target'],
};

/**
 * 본문 HTML 을 화면에 넣어도 되는 문자열로 거릅니다.
 *
 * 코어 「본문 콘텐츠」 규칙(`G7Core.contentPolicy`)이 있으면 그 규칙으로 거른다 — 운영자가 켠 그림 캡션과 동영상, 외부 영상이
 * 페이지 상세 화면과 같게 살아남는다. 규칙이 없으면(옛 코어) DOMPurify 기본 설정으로 거른다. 어느 길이든 바깥 주소 링크에는
 * `rel="noopener noreferrer"` 를 붙인다.
 *
 * @param html 거를 본문
 * @returns 거른 HTML 문자열
 */
export function sanitizePageHtml(html: string): string {
  if (!html || html.trim() === '') {
    return '';
  }

  let cleaned: string | null = null;
  try {
    const viaPolicy = (window as any).G7Core?.contentPolicy?.sanitize?.(DOMPurify, html, {
      ...PURIFY_CONFIG,
      FORBID_TAGS: [...PURIFY_CONFIG.FORBID_TAGS],
    });
    cleaned = typeof viaPolicy === 'string' ? viaPolicy : null;
  } catch {
    cleaned = null;
  }
  if (cleaned === null) {
    cleaned = String(DOMPurify.sanitize(html, { ...PURIFY_CONFIG, RETURN_DOM: false, RETURN_DOM_FRAGMENT: false }));
  }

  // 화면에 붙지 않은 문서에서 고친다 — 이 단계에서는 이미지 요청이 나가지 않는다
  const holder = new DOMParser().parseFromString(`<!DOCTYPE html><body>${cleaned}`, 'text/html').body;
  holder.querySelectorAll('a[href]').forEach((anchor) => {
    const href = anchor.getAttribute('href') ?? '';
    if ((href.startsWith('http://') || href.startsWith('https://')) && !anchor.hasAttribute('rel')) {
      anchor.setAttribute('rel', 'noopener noreferrer');
    }
  });

  return holder.innerHTML;
}

/** 글자가 없어도 보이는 매체 — 이 태그가 있으면 빈 본문이 아니다(서버 `PagePlacementService::isBlank` 와 같은 목록) */
const VISIBLE_MEDIA_PATTERN = /<(img|video|audio|iframe|svg|picture|table|hr)\b/i;

/**
 * 본문이 비었는지 판정합니다 — 태그와 빈칸(`&nbsp;` 포함)만 있으면 빈 본문이고, 매체가 있으면 아닙니다.
 *
 * 서버 빈 본문 판정과 같은 규칙이다. 자리 조각 경로는 서버가 이미 걸러 보내지만, 팔레트 경로는 공개 조회 API 를 직접 받아
 * 이 판정만 거친다 — 여기서 놓치면 운영자가 고른 빈 문서가 제목만 든 상자로 사이트에 선다.
 *
 * @param content 본문
 * @param mode 본문 형식
 * @returns 비었으면 true
 */
export function isBlankPageContent(content: string | null | undefined, mode: 'html' | 'text'): boolean {
  if (typeof content !== 'string' || content.trim() === '') {
    return true;
  }
  if (mode === 'text') {
    return content.replace(/ /g, ' ').trim() === '';
  }
  if (VISIBLE_MEDIA_PATTERN.test(content)) {
    return false;
  }
  // 화면에 붙지 않은 문서에서 글자만 뽑는다 — 이 단계에서는 이미지 요청이 나가지 않는다
  const text = new DOMParser().parseFromString(`<!DOCTYPE html><body>${content}`, 'text/html').body.textContent ?? '';

  return text.replace(/ /g, ' ').trim() === '';
}

/**
 * 공개 조회 API 로 페이지 한 건을 받습니다.
 *
 * 코어 요청기(`G7Core.api`)가 있으면 그것으로 받는다 — 지금 언어와 로그인 토큰이 함께 실린다. 없으면 `fetch` 로 받는다.
 *
 * @param slug 페이지 주소 이름
 * @returns 받은 페이지. 없거나 실패하면 null
 */
async function fetchPage(slug: string): Promise<FetchedPage | null> {
  const path = `/api/modules/sirsoft-page/pages/${encodeURIComponent(slug)}`;
  try {
    const api = (window as any).G7Core?.api;
    let body: any;
    if (typeof api?.get === 'function') {
      body = await api.get(path);
    } else {
      const response = await fetch(withSitePrefix(path), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      if (!response.ok) {
        return null;
      }
      body = await response.json();
    }
    const data = body?.data;
    if (!data || typeof data !== 'object') {
      return null;
    }

    return {
      slug: String(data.slug ?? slug),
      title: typeof data.title === 'string' ? data.title : '',
      content: typeof data.content === 'string' ? data.content : '',
      contentMode: data.content_mode === 'text' ? 'text' : 'html',
    };
  } catch {
    return null;
  }
}

/**
 * 걸러 낸 본문만 그립니다(틀 없음).
 *
 * @param props 본문, 형식, 클래스, DOM id, 편집기 속성
 * @returns 본문 요소. 본문이 비면 null
 */
const PageSectionContent: React.FC<{
  content: string;
  contentMode: 'html' | 'text';
  className?: string;
  id?: string;
  editorAttrs?: Record<string, unknown>;
}> = ({ content, contentMode, className = '', id, editorAttrs }) => {
  const sanitized = useMemo(() => (contentMode === 'html' ? sanitizePageHtml(content) : ''), [content, contentMode]);
  // React 19 는 dangerouslySetInnerHTML 을 객체 동일성으로 비교한다 — 본문이 바뀔 때만 새 객체를 만든다
  const innerHtml = useMemo(() => ({ __html: sanitized }), [sanitized]);

  if (!content || content.trim() === '') {
    return null;
  }

  if (contentMode === 'text') {
    return (
      <div id={id} className={`page-section__content page-section__content--text ${className}`.trim()} {...editorAttrs}>
        {content}
      </div>
    );
  }

  return (
    <div
      id={id}
      className={`page-section__content page-section__content--html ${className}`.trim()}
      dangerouslySetInnerHTML={innerHtml}
      {...editorAttrs}
    />
  );
};

/**
 * 페이지 본문을 다른 화면의 한 칸으로 그리는 틀 컴포넌트.
 *
 * 쓰는 길이 둘이다.
 * - 자리 조각: 운영자가 「페이지 › 화면 노출」에서 올린 항목을 공개 API 가 내주고, 조각이 항목마다 이 틀을 그린다. 본문은
 *   `children`(본문 확장점)으로 받아 편집기 플러그인의 본문 서식을 그대로 쓴다.
 * - 레이아웃 편집기 팔레트: 운영자가 원하는 줄에 이 틀을 놓고 `slug` 만 고른다. 틀이 그 페이지를 스스로 받아 그린다.
 *
 * 본문이 비면(0글자, 없는 페이지, 받기 실패) 아무것도 그리지 않는다 — 빈 상자와 여백을 남기지 않는다. 편집기 캔버스에서는
 * 선택할 수 있도록 자리 표시를 그린다.
 *
 * @example
 * // 자리 조각 안에서 — 본문은 확장점으로
 * <sirsoft-page.page-section data-type="composite" title="{{item.title}}" showTitle="{{item.show_title}}" maxHeight="{{item.max_height}}">
 *   <extension-point name="html_content" data-ref="…" content="{{item.content}}"/>
 * </sirsoft-page.page-section>
 *
 * // 팔레트에서 놓았을 때 — 슬러그만
 * <sirsoft-page.page-section data-type="composite" slug="about" :showTitle="true"/>
 */
export const PageSection: React.FC<PageSectionProps> = ({
  content,
  contentMode = 'html',
  title,
  showTitle = false,
  showMore = false,
  moreUrl,
  maxHeight = null,
  slug,
  className = '',
  id,
  editorAttrs,
  children,
  bodyOnly = false,
}) => {
  // 좁은 화면 판정은 엔진 반응형 폭을 따른다 — 레이아웃 편집기의 기기 미리보기 폭에서도 같은 모양이 된다
  const responsive = (window as any).G7Core?.useResponsive?.();
  const compact = (responsive?.width ?? (typeof window !== 'undefined' ? window.innerWidth : 1024)) < COMPACT_WIDTH;
  const hasChildren = React.Children.count(children) > 0;
  const editing = !!editorAttrs;
  const normalizedSlug = typeof slug === 'string' ? slug.trim() : '';
  // 본문을 넘겨받지 않고 슬러그만 받았을 때만 스스로 받는다
  const selfFetch = !hasChildren && content === undefined && normalizedSlug !== '';

  const [fetched, setFetched] = useState<FetchedPage | null>(null);
  const [fetching, setFetching] = useState<boolean>(selfFetch);
  useEffect(() => {
    if (!selfFetch) {
      setFetched(null);
      setFetching(false);

      return undefined;
    }
    let alive = true;
    setFetching(true);
    fetchPage(normalizedSlug).then((page) => {
      // 슬러그가 바뀐 뒤 도착한 앞 응답은 버린다
      if (alive) {
        setFetched(page);
        setFetching(false);
      }
    });

    return () => {
      alive = false;
    };
  }, [selfFetch, normalizedSlug]);

  const bodyContent = selfFetch ? (fetched?.content ?? '') : (content ?? '');
  const bodyMode: 'html' | 'text' = selfFetch ? (fetched?.contentMode ?? 'html') : (contentMode === 'text' ? 'text' : 'html');
  const shownTitle = (title ?? '') !== '' ? String(title) : (fetched?.title ?? '');
  // 본문을 children 으로 받아도 content 가 함께 오면 그것으로 빈 본문을 가린다(조각이 둘 다 넘긴다)
  const empty = hasChildren
    ? (typeof content === 'string' && isBlankPageContent(content, bodyMode))
    : isBlankPageContent(bodyContent, bodyMode);

  const limit = typeof maxHeight === 'number' && Number.isFinite(maxHeight) && maxHeight > 0 ? maxHeight : null;
  const bodyRef = useRef<HTMLDivElement>(null);
  const [overflowing, setOverflowing] = useState(false);
  const [expanded, setExpanded] = useState(false);

  // 접는 높이보다 본문이 길 때만 접는다 — 짧은 본문에 흐림과 단추가 붙지 않게 실제 높이를 잰다.
  // 본문 이미지가 늦게 실리면 높이가 늘어나므로 크기 변화를 지켜본다.
  useLayoutEffect(() => {
    const element = bodyRef.current;
    if (!element || limit === null) {
      setOverflowing(false);

      return undefined;
    }
    const measure = () => setOverflowing(element.scrollHeight > limit + 1);
    measure();
    if (typeof ResizeObserver !== 'function') {
      return undefined;
    }
    const inner = element.firstElementChild;
    const observer = new ResizeObserver(measure);
    observer.observe(inner ?? element);

    return () => observer.disconnect();
  }, [limit, bodyContent, hasChildren, empty]);

  // 틀 없이 본문만 — 본문 확장점의 기본값
  if (bodyOnly) {
    return <PageSectionContent content={bodyContent} contentMode={bodyMode} className={className} id={id} editorAttrs={editorAttrs} />;
  }

  if (empty) {
    // 사이트에서는 아무것도 그리지 않는다. 편집기 캔버스에서는 고를 수 있게 자리 표시를 둔다
    if (!editing) {
      return null;
    }

    return (
      <section id={id} className={`page-section page-section--placeholder${compact ? ' page-section--compact' : ''} ${className}`.trim()} data-page-slug={normalizedSlug || undefined} {...editorAttrs}>
        <p className="page-section__placeholder">
          {fetching
            ? tOr('sirsoft-page.section.loading', '페이지를 받는 중입니다')
            : normalizedSlug === ''
              ? tOr('sirsoft-page.section.placeholder', '보여 줄 페이지를 고르세요')
              : tOr('sirsoft-page.section.placeholder_missing', '이 페이지는 지금 보일 내용이 없습니다')}
        </p>
      </section>
    );
  }

  const clamped = limit !== null && overflowing && !expanded;
  const linkUrl = (moreUrl ?? '') !== '' ? String(moreUrl) : (normalizedSlug !== '' ? withSitePrefix(`/page/${encodeURIComponent(normalizedSlug)}`) : '');
  const showLink = showMore && linkUrl !== '';
  const showToggle = limit !== null && overflowing;
  const bodyId = id ? `${id}__body` : undefined;

  return (
    <section id={id} className={`page-section${compact ? ' page-section--compact' : ''} ${className}`.trim()} data-page-slug={normalizedSlug || undefined} {...editorAttrs}>
      {showTitle && shownTitle !== '' && <h2 className="page-section__title">{shownTitle}</h2>}
      <div
        ref={bodyRef}
        id={bodyId}
        className={`page-section__body${clamped ? ' page-section__body--clamped' : ''}`}
        style={clamped ? { maxHeight: `${limit}px` } : undefined}
      >
        {hasChildren ? children : <PageSectionContent content={bodyContent} contentMode={bodyMode} />}
        {clamped && <div className="page-section__fade" aria-hidden="true" />}
      </div>
      {(showToggle || showLink) && (
        <div className="page-section__actions">
          {showToggle && (
            <button
              type="button"
              className="page-section__toggle"
              aria-expanded={expanded}
              aria-controls={bodyId}
              onClick={() => setExpanded((value) => !value)}
            >
              {expanded ? tOr('sirsoft-page.section.collapse', '접기') : tOr('sirsoft-page.section.expand', '펼쳐 보기')}
            </button>
          )}
          {showLink && (
            <a className="page-section__more" href={linkUrl}>
              <span>{tOr('sirsoft-page.section.more', '더 보기')}</span>
              <span aria-hidden="true">→</span>
            </a>
          )}
        </div>
      )}
    </section>
  );
};
