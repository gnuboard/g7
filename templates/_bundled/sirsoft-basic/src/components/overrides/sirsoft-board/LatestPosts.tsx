// e2e:allow 템플릿 오버라이드 판본 — 모양만 바꾼 표시 전용 컴포넌트. 분기는 LatestPosts.override.test.tsx 가, 편집기 삽입과 사용자 화면 렌더는 Chrome MCP 매트릭스가 덮는다
/**
 * LatestPosts.tsx — 최신글 위젯의 sirsoft-basic 판본 (게시판 모듈 컴포넌트 대체)
 *
 * 게시판 모듈(`sirsoft-board`)이 제공하는 `LatestPosts` 를 이 템플릿의 디자인 토큰으로 갈아끼운
 * 판본이다. 등재는 `components.json` 의 `overrides`(`target: "sirsoft-board"`)이고, 코어
 * 레지스트리가 그 선언을 보고 모듈의 자가등록보다 이 판본을 앞세운다 — 대체 권한은 템플릿에만 있다.
 *
 * **계약(props)은 모듈 판본과 같아야 한다.** 레이아웃·편집기 팔레트는 모듈이 선언한 props 로
 * 노드를 만들기 때문에, 여기서 이름이나 뜻을 바꾸면 편집기에서 고른 값이 조용히 버려진다.
 * 모양만 바꾼다.
 *
 * @since 1.4.2
 */

import React from 'react';
import type { EditorAttrs } from '../../../types';
import { gridColsClass, resolveGridCols } from '../../layout/gridColumns';
import { useViewportWidth } from '../../layout/viewportWidth';

/** 최신글 한 건 — 최근글 조회 응답의 항목 */
export interface LatestPostsItem {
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
export interface LatestPostsBoardGroup {
  /** 게시판 */
  board?: { slug?: string; name?: string };

  /** 그 게시판의 글 */
  posts?: LatestPostsItem[];
}

/** 화면에 쓰는 문구 묶음 — 레이아웃이 `$t:` 로 번역해 넘긴다(컴포넌트는 번역하지 않는다) */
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
  posts?: LatestPostsItem[];

  /** 게시판별 묶음 — `group=true` 응답 */
  groups?: LatestPostsBoardGroup[];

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

  /** DOM id 속성 (레이아웃 편집기 코어 일괄 ID) */
  id?: string;

  /** 추가 CSS 클래스 */
  className?: string;

  /**
   * 추가 인라인 스타일
   *
   * 편집기의 「폭」 컨트롤이 이 자리로 내려온다(capability `styleControls` 의 `width` 는
   * `styleProp` 으로 적용된다). 받지 않으면 운영자가 폭을 바꿔도 아무 일이 일어나지 않고
   * 바뀌지 않는 이유도 화면에 나오지 않는다. 모듈 기본 판본과 같은 계약이다.
   */
  style?: React.CSSProperties;

  /** 레이아웃 편집기 주입 속성 (편집 모드 전용, 루트에 spread) */
  editorAttrs?: EditorAttrs;
}

/**
 * 제목을 글자 수로 자릅니다.
 *
 * `0` 이하이거나 숫자가 아니면 자르지 않는다. 자를 때는 줄임표를 붙인다. 모듈 판본과 같은 규칙이다.
 *
 * @param title 원본 제목
 * @param limit 최대 글자 수
 * @return 표시할 제목
 */
function truncate(title: string, limit: number): string {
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
  items: LatestPostsItem[],
  groups: LatestPostsBoardGroup[],
  grouped: boolean,
): boolean {
  const shown = grouped ? groups.flatMap((group) => group.posts ?? []) : items;

  return shown.some((item) => !item?.is_secret && !!item?.thumbnail_url);
}

/**
 * 글 상세 주소를 만듭니다.
 *
 * @param item 글 한 건
 * @return 상세 주소 또는 null (슬러그·ID 를 알 수 없으면 링크 없이 글자만)
 */
function postHref(item: LatestPostsItem): string | null {
  if (!item.board_slug || item.id === undefined || item.id === null || item.id === '') return null;

  return `/board/${item.board_slug}/${item.id}`;
}

/**
 * 형태별 목록 클래스.
 *
 * 카드의 열 수는 **엔진 폭**으로 가른다(`useViewportWidth`) — Tailwind 반응형 변형(`sm:`·`lg:`)은
 * 브라우저 창 폭을 보므로, 편집기 미리보기에서 기기를 모바일로 바꿔도 창이 넓으면 3열로 남는다.
 * 규정: docs/frontend/responsive-layout.md
 *
 * @param view 형태
 * @param width 판정 폭(px) — 편집기 미리보기에서는 기기 폭
 * @return 목록 요소에 걸 클래스
 */
function listClass(view: NonNullable<LatestPostsProps['view']>, width: number): string {
  if (view === 'list') return 'flex flex-col divide-y divide-gray-100 dark:divide-gray-700';
  if (view === 'thumbnail') return 'flex flex-col gap-3';

  const cols = resolveGridCols(1, { sm: 2, lg: 3 }, width);

  return `grid ${gridColsClass(cols)} gap-4`;
}

/** 글 한 행 */
function Row({
  item,
  view,
  titleLength,
  showBoardName,
  showDate,
  showCommentCount,
  labels,
  anyThumbnail,
}: {
  item: LatestPostsItem;
  view: NonNullable<LatestPostsProps['view']>;
  titleLength: number;
  showBoardName: boolean;
  showDate: boolean;
  showCommentCount: boolean;
  labels: LatestPostsLabels;
  /** 이 목록에 보일 이미지가 하나라도 있는가 — 없으면 썸네일 칸을 접는다 */
  anyThumbnail: boolean;
}): React.ReactElement {
  const title = truncate(String(item.title ?? ''), titleLength);
  const href = postHref(item);
  // 비밀글은 서버가 썸네일을 싣지 않는다 — `<img>` 를 그리지 않고 자물쇠만 보인다. 다만
  // 썸네일·카드 형태에서는 **빈 자리는 남긴다**(아래 `lp-thumb`) — 자리까지 없애면 그 줄만
  // 폭이 달라져 목록이 들쭉날쭉해진다.
  const thumbnail = item.is_secret ? null : (item.thumbnail_url ?? null);
  // 형태가 썸네일·카드여도 이 목록에 보일 이미지가 하나도 없으면 칸을 접는다
  const withImage = view !== 'list' && anyThumbnail;
  const isCard = view === 'card';

  const titleBody = (
    <>
      {item.is_secret && (
        <span className="shrink-0 text-xs" role="img" aria-label={labels.secret ?? undefined}>
          🔒
        </span>
      )}
      <span className="truncate">{title}</span>
    </>
  );

  return (
    <li
      className={[
        isCard
          ? 'flex flex-col gap-2 rounded-lg border border-gray-200 p-3 dark:border-gray-700'
          : 'flex items-start gap-3',
        view === 'list' ? 'py-2 first:pt-0 last:pb-0' : '',
      ]
        .filter(Boolean)
        .join(' ')}
      data-testid="lp-item"
    >
      {withImage && (
        <span
          className={`shrink-0 overflow-hidden rounded bg-gray-100 dark:bg-gray-800 ${isCard ? 'h-28 w-full' : 'h-14 w-14'}`}
          data-testid="lp-thumb"
        >
          {thumbnail ? (
            <img
              className="h-full w-full object-cover"
              src={thumbnail}
              alt=""
              loading="lazy"
              data-testid="lp-thumb-img"
            />
          ) : (
            <span className="block h-full w-full" aria-hidden="true" />
          )}
        </span>
      )}
      <span className="flex min-w-0 flex-1 flex-col gap-0.5">
        <span
          className="flex min-w-0 items-center gap-1 text-sm text-gray-900 dark:text-gray-100"
          data-testid="lp-title"
        >
          {href ? (
            <a className="flex min-w-0 items-center gap-1 hover:underline" href={href}>
              {titleBody}
            </a>
          ) : (
            titleBody
          )}
          {item.is_new && (
            <span
              className="shrink-0 text-[10px] font-bold text-red-600 dark:text-red-400"
              data-testid="lp-new"
            >
              {labels.new ?? 'N'}
            </span>
          )}
          {showCommentCount && Number(item.comment_count ?? 0) > 0 && (
            <span
              className="shrink-0 text-xs text-gray-500 dark:text-gray-400"
              data-testid="lp-comments"
              aria-label={labels.comments ?? undefined}
            >
              [{item.comment_count}]
            </span>
          )}
        </span>
        {(showBoardName || showDate) && (
          <span
            className="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400"
            data-testid="lp-meta"
          >
            {/* 게시판 이름이 길면 칸을 밀어내지 않고 말줄임한다 — 폭 상한이 없으면
                이름 하나가 줄 전체를 먹는다(실측 2026-10-13 결함군) */}
            {showBoardName && item.board_name && (
              <span className="truncate max-w-32" data-testid="lp-board">
                {item.board_name}
              </span>
            )}
            {showBoardName && item.board_name && showDate && (item.created_at_formatted || item.created_at) && (
              <span aria-hidden="true">·</span>
            )}
            {showDate && (item.created_at_formatted || item.created_at) && (
              <span className="shrink-0" data-testid="lp-date" title={item.created_at_formatted ? item.created_at : undefined}>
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
 * 최신글 위젯 — sirsoft-basic 판본.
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
  const rowProps = {
    view,
    titleLength: Number(titleLength ?? 0),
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

  const viewportWidth = useViewportWidth();
  const listCls = listClass(view, viewportWidth);

  const safeGroups = Array.isArray(groups) ? groups : [];
  const safePosts = Array.isArray(posts) ? posts : [];

  // 묶음일 때는 어느 게시판에도 글이 없을 때만 빈 문구를 보인다 — 게시판 머리는 남겨
  // 운영자가 고른 게시판 구성이 보이게 한다(모듈 판본과 같은 규칙).
  const hasNothing = grouped
    ? safeGroups.every((group) => !Array.isArray(group.posts) || group.posts.length === 0)
    : safePosts.length === 0;

  // 받는 중에는 빈 문구를 말하지 않는다 — 받고 나서 0건일 때만 말한다.
  const isEmpty = hasNothing && !loading;

  return (
    <div className={className} id={id} style={style} data-testid="lp-root" {...editorAttrs}>
      {loading && hasNothing ? (
        /* 받는 중 — 자리만 지킨다. 문구를 넣으면 그 문구가 0건 안내와 섞인다 */
        <div data-testid="lp-loading" aria-busy="true" />
      ) : isEmpty ? (
        <p className="text-sm text-gray-500 dark:text-gray-400" data-testid="lp-empty">
          {emptyText}
        </p>
      ) : grouped ? (
        <div className="flex flex-col gap-5">
          {safeGroups.map((group, index) => (
            <section key={group.board?.slug ?? index} data-testid="lp-group">
              <h3
                className="mb-1.5 text-sm font-bold text-gray-900 dark:text-gray-100"
                data-testid="lp-group-title"
              >
                {group.board?.name}
              </h3>
              <ul className={listCls}>
                {(group.posts ?? []).map((item, itemIndex) => (
                  <Row key={item.id ?? itemIndex} item={item} {...rowProps} />
                ))}
              </ul>
            </section>
          ))}
        </div>
      ) : (
        <ul className={listCls}>
          {safePosts.map((item, index) => (
            <Row key={item.id ?? index} item={item} {...rowProps} />
          ))}
        </ul>
      )}
    </div>
  );
};

export default LatestPosts;
