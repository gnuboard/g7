// e2e:allow 레이아웃 편집기 팔레트에서 놓는 표시 전용 블록 — 조회는 데이터소스가 하고 이 컴포넌트는 받은 목록을 그린다. 형태·묶음·제목 길이 분기는 LatestPosts.test.tsx 가, 편집기 삽입과 사용자 화면 렌더는 Chrome MCP 매트릭스가 덮는다
/**
 * LatestPosts.tsx — 최신글 위젯 (게시판 모듈 소유)
 *
 * 레이아웃 편집기 팔레트에서 어느 화면에나 놓는 목록 블록이다. 조회는 레이아웃 데이터소스가
 * 하고(`GET /api/modules/sirsoft-board/boards/posts/recent`), 이 컴포넌트는 받은 목록을 형태에
 * 맞춰 그린다 — 조회 조건(게시판·개수)은 데이터소스, 표시 속성(형태·제목 길이)은 노드 속성이다.
 *
 * 형태 3종(`list`·`thumbnail`·`card`)과 「게시판별로 묶기」는 독립 2축이다 — 묶음일 때 형태는
 * 각 묶음 안의 행 모양을 정한다.
 *
 * 제목 길이는 **컴포넌트가 자른다**(서버는 제목을 자르지 않는다 — 자르면 캐시 키에 길이 축이
 * 붙어 키가 쪼개진다). `0` 은 자르지 않음이다.
 *
 * 모양은 템플릿이 오버라이드 판본으로 맞춘다 — 이 기본 판본은 오버라이드가 없는 템플릿에서도
 * 읽을 수 있을 만큼만 꾸미고 자기 이름 제한 클래스(`sirsoft-board-lp-*`)만 쓴다.
 *
 * @since 1.3.2
 */

import React from 'react';

/** 최신글 한 건 — 최근글 API 응답의 항목 */
export interface LatestPostItem {
  /** 글 ID */
  id?: number | string;

  /** 게시판 슬러그 */
  board_slug?: string;

  /** 게시판 이름(요청 언어) */
  board_name?: string;

  /** 제목 */
  title?: string;

  /** 작성자 표시 이름 */
  author_name?: string | null;

  /** 표시용 작성 일시 */
  created_at?: string;

  /** 게시판 날짜 설정을 따른 작성 일시 표기 — 있으면 이것을 그리고 `created_at` 은 풍선말로 남긴다 */
  created_at_formatted?: string | null;

  /** 댓글 수 */
  comment_count?: number;

  /** 비밀글 여부 — 제목은 보이고 썸네일은 실리지 않는다 */
  is_secret?: boolean;

  /** 새 글 여부 */
  is_new?: boolean;

  /** 대표 이미지 주소 (없으면 null) */
  thumbnail_url?: string | null;
}

/** 게시판별 묶음 한 덩이 */
export interface LatestPostsGroup {
  /** 게시판 */
  board?: { slug?: string; name?: string };

  /** 그 게시판의 글 */
  posts?: LatestPostItem[];
}

/** 화면에 쓰는 문구 묶음 */
export interface LatestPostsLabels {
  /** 새 글 배지 */
  new?: string;

  /** 비밀글 표시의 화면 낭독용 설명 */
  secret?: string;

  /** 댓글 수의 화면 낭독용 설명 */
  comments?: string;
}

export interface LatestPostsProps {
  /** 통합 목록 — 데이터소스 응답의 평탄 배열 */
  posts?: LatestPostItem[];

  /** 게시판별 묶음 — `group=true` 응답 */
  groups?: LatestPostsGroup[];

  /** 형태 — 목록·썸네일·카드 */
  view?: 'list' | 'thumbnail' | 'card';

  /** 게시판별로 묶어 보일지 (`groups` 를 쓴다) */
  grouped?: boolean;

  /** 제목 최대 글자 수 — 0 은 자르지 않음 */
  titleLength?: number;

  /** 게시판 이름 표시 */
  showBoardName?: boolean;

  /** 작성 일시 표시 */
  showDate?: boolean;

  /** 댓글 수 표시 */
  showCommentCount?: boolean;

  /**
   * 목록을 아직 받는 중인가 — 참이면 빈 문구를 보이지 않는다.
   *
   * 「아직 못 받았다」와 「받았는데 0건이다」는 다른 상태다. 가르지 않으면 목록이 도착하기
   * 전까지 「아직 글이 없습니다」가 먼저 떠서, 글이 있는 사이트의 첫 화면이 빈 게시판처럼
   * 보인다(공통 사례 components-datagrid-empty-message-while-loading).
   * 레이아웃은 데이터소스가 `undefined` 인 동안을 넘긴다.
   */
  loading?: boolean;

  /** 글이 없을 때 문구 */
  emptyText?: string;

  /** 화면 문구 묶음 */
  labels?: LatestPostsLabels;

  /** DOM id */
  id?: string;

  /** 바깥에서 더하는 클래스 */
  className?: string;

  /**
   * 바깥에서 더하는 인라인 스타일
   *
   * 편집기의 「폭」 컨트롤이 이 자리로 내려온다(capability `styleControls` 의 `width` 는
   * `styleProp` 으로 적용된다). 받지 않으면 운영자가 폭을 50%·75% 로 바꿔도 아무 일이 일어나지
   * 않고, 바뀌지 않는 이유도 화면에 나오지 않는다.
   */
  style?: React.CSSProperties;

  /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 시각적 루트에 spread) */
  editorAttrs?: Record<string, unknown>;
}

/**
 * 자기 이름 공간 접두 — 확장 CSS 자기 공급 규약.
 *
 * 손으로 쓰는 확장 CSS 는 `board-…` 접두만 정의할 수 있다(감사 규칙 `extension-css-namespace`).
 * 템플릿 어휘(유틸리티)를 쓰면 템플릿마다 결과가 갈린다.
 */
const CLS = 'board-lp';

/**
 * 제목을 글자 수로 자릅니다.
 *
 * `0` 이하이거나 숫자가 아니면 자르지 않는다. 자를 때는 줄임표를 붙인다.
 *
 * @param title 원본 제목
 * @param limit 최대 글자 수
 * @return 표시할 제목
 */
export function truncateTitle(title: string, limit: number): string {
  if (!Number.isFinite(limit) || limit <= 0) return title;
  if (title.length <= limit) return title;

  return `${title.slice(0, limit)}…`;
}

/**
 * 이 목록에 보일 이미지가 하나라도 있는가.
 *
 * 썸네일·카드 형태에서 자리를 지키는 빈 네모는 **섞여 있을 때** 줄을 맞춰 주지만,
 * 하나도 없으면 회색 네모만 줄줄이 선다(실측 2026-12-05 홈). 텍스트 게시판만 쓰는
 * 사이트가 그 모양이므로, 하나도 없을 때는 칸 자체를 걷어낸다.
 *
 * 비밀글은 서버가 썸네일을 싣지 않으므로 여기서도 세지 않는다.
 *
 * @param items 평탄 목록
 * @param groups 묶음
 * @param grouped 묶음 모드인가
 * @returns 이미지가 하나라도 있으면 true
 */
function hasAnyThumbnail(
  items: LatestPostItem[],
  groups: LatestPostsGroup[],
  grouped: boolean,
): boolean {
  const shown = grouped ? groups.flatMap((group) => group.posts ?? []) : items;

  return shown.some((item) => !item?.is_secret && !!item?.thumbnail_url);
}

/**
 * 글 상세 주소를 만듭니다.
 *
 * 게시판 슬러그나 글 ID 를 알 수 없으면 null — 링크 없이 글자만 보인다.
 *
 * @param item 글 한 건
 * @return 상세 주소 또는 null
 */
function postHref(item: LatestPostItem): string | null {
  if (!item.board_slug || item.id === undefined || item.id === null || item.id === '') return null;

  return `/board/${item.board_slug}/${item.id}`;
}

/** 글 한 행 */
function PostRow({
  item,
  view,
  titleLength,
  showBoardName,
  showDate,
  showCommentCount,
  labels,
  anyThumbnail,
}: {
  item: LatestPostItem;
  view: NonNullable<LatestPostsProps['view']>;
  titleLength: number;
  showBoardName: boolean;
  showDate: boolean;
  showCommentCount: boolean;
  labels: LatestPostsLabels;
  /** 이 목록에 보일 이미지가 하나라도 있는가 — 없으면 썸네일 칸을 접는다 */
  anyThumbnail: boolean;
}): React.ReactElement {
  const title = truncateTitle(String(item.title ?? ''), titleLength);
  const href = postHref(item);
  // 비밀글은 서버가 썸네일을 싣지 않는다 — 여기서도 이미지 자리를 만들지 않는다.
  const thumbnail = item.is_secret ? null : (item.thumbnail_url ?? null);
  // 형태가 썸네일·카드여도 이 목록에 보일 이미지가 하나도 없으면 칸을 접는다
  const withImage = view !== 'list' && anyThumbnail;

  const titleNode = (
    <>
      {item.is_secret && (
        <span className={`${CLS}-lock`} aria-label={labels.secret ?? undefined} role="img">
          🔒
        </span>
      )}
      <span className={`${CLS}-title-text`}>{title}</span>
    </>
  );

  return (
    <li className={`${CLS}-item`} data-testid="lp-item">
      {withImage && (
        <span className={`${CLS}-thumb`} data-testid="lp-thumb">
          {thumbnail ? (
            <img className={`${CLS}-thumb-img`} src={thumbnail} alt="" loading="lazy" />
          ) : (
            <span className={`${CLS}-thumb-blank`} aria-hidden="true" />
          )}
        </span>
      )}
      <span className={`${CLS}-body`}>
        <span className={`${CLS}-title`} data-testid="lp-title">
          {href ? (
            <a className={`${CLS}-link`} href={href}>
              {titleNode}
            </a>
          ) : (
            titleNode
          )}
          {item.is_new && (
            <span className={`${CLS}-new`} data-testid="lp-new">
              {labels.new ?? 'N'}
            </span>
          )}
          {showCommentCount && Number(item.comment_count ?? 0) > 0 && (
            <span
              className={`${CLS}-comments`}
              data-testid="lp-comments"
              aria-label={labels.comments ?? undefined}
            >
              [{item.comment_count}]
            </span>
          )}
        </span>
        {(showBoardName || showDate) && (
          <span className={`${CLS}-meta`} data-testid="lp-meta">
            {showBoardName && item.board_name && (
              <span className={`${CLS}-board`} data-testid="lp-board">
                {item.board_name}
              </span>
            )}
            {showDate && (item.created_at_formatted || item.created_at) && (
              <span className={`${CLS}-date`} data-testid="lp-date" title={item.created_at_formatted ? item.created_at : undefined}>
                {item.created_at_formatted || item.created_at}
              </span>
            )}
          </span>
        )}
      </span>
    </li>
  );
}

/**
 * 최신글 위젯.
 *
 * @param props 컴포넌트 속성
 * @return 렌더 결과
 */
export const LatestPosts: React.FC<LatestPostsProps> = ({
  posts,
  groups,
  view = 'list',
  grouped = false,
  titleLength = 0,
  showBoardName = true,
  showDate = true,
  showCommentCount = true,
  emptyText,
  loading = false,
  labels,
  id,
  className = '',
  style,
  editorAttrs,
}) => {
  const resolvedLabels = labels ?? {};
  const limit = Number(titleLength ?? 0);
  const rowProps = {
    view,
    titleLength: limit,
    // 이 목록에 보일 이미지가 하나도 없으면 행이 썸네일 칸을 접는다(제품 결정 2026-12-05)
    anyThumbnail: hasAnyThumbnail(
      Array.isArray(posts) ? posts : [],
      Array.isArray(groups) ? groups : [],
      grouped,
    ),
    showBoardName,
    showDate,
    showCommentCount,
    labels: resolvedLabels,
  };

  const safeGroups = Array.isArray(groups) ? groups : [];
  const safePosts = Array.isArray(posts) ? posts : [];

  // 묶음일 때는 어느 게시판에도 글이 없을 때만 빈 문구를 보인다 — 게시판 머리는 남겨
  // 운영자가 고른 게시판 구성이 보이게 한다.
  const hasNothing = grouped
    ? safeGroups.every((g) => !Array.isArray(g.posts) || g.posts.length === 0)
    : safePosts.length === 0;

  // 받는 중에는 빈 문구를 말하지 않는다 — 받고 나서 0건일 때만 말한다.
  const isEmpty = hasNothing && !loading;

  return (
    <div
      className={`${CLS} ${CLS}-${view}${grouped ? ` ${CLS}-grouped` : ''} ${className}`.trim()}
      id={id}
      style={style}
      data-testid="lp-root"
      {...editorAttrs}
    >
      {loading && hasNothing ? (
        /* 받는 중 — 자리만 지킨다. 문구를 넣으면 그 문구가 0건 안내와 섞인다 */
        <div data-testid="lp-loading" aria-busy="true" />
      ) : isEmpty ? (
        <p className={`${CLS}-empty`} data-testid="lp-empty">
          {emptyText}
        </p>
      ) : grouped ? (
        safeGroups.map((group, index) => (
          <section
            className={`${CLS}-group`}
            key={group.board?.slug ?? index}
            data-testid="lp-group"
          >
            <h3 className={`${CLS}-group-title`} data-testid="lp-group-title">
              {group.board?.name}
            </h3>
            <ul className={`${CLS}-list`}>
              {(group.posts ?? []).map((item, itemIndex) => (
                <PostRow key={item.id ?? itemIndex} item={item} {...rowProps} />
              ))}
            </ul>
          </section>
        ))
      ) : (
        <ul className={`${CLS}-list`}>
          {safePosts.map((item, index) => (
            <PostRow key={item.id ?? index} item={item} {...rowProps} />
          ))}
        </ul>
      )}
    </div>
  );
};

export default LatestPosts;
