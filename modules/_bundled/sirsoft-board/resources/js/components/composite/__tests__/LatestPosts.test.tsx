/**
 * @file LatestPosts.test.tsx
 * @description 최신글 위젯(모듈 기본 판본) — 형태 3종·묶음·제목 길이·비밀글·0건·토글·편집기 속성
 *
 * 이 컴포넌트는 조회를 하지 않는다 — 데이터소스가 받은 목록을 형태에 맞춰 그릴 뿐이다. 그래서
 * 시험은 받은 props 가 화면 구조로 어떻게 바뀌는지만 잰다.
 *
 * @vitest-environment jsdom
 */

import React from 'react';
import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup } from '@testing-library/react';
import { LatestPosts, truncateTitle, type LatestPostItem } from '../LatestPosts';

const ITEMS: LatestPostItem[] = [
  {
    id: 1,
    board_slug: 'free',
    board_name: '자유게시판',
    title: '첫 글',
    created_at: '1시간 전',
    comment_count: 2,
    is_new: true,
    thumbnail_url: '/api/modules/sirsoft-board/boards/free/attachment/h1/preview',
  },
  {
    id: 2,
    board_slug: 'notice',
    board_name: '공지사항',
    title: '둘째 글',
    created_at: '3시간 전',
    comment_count: 0,
    is_new: false,
    thumbnail_url: null,
  },
  {
    id: 3,
    board_slug: 'qna',
    board_name: 'Q&A',
    title: '비밀 글',
    created_at: '어제',
    comment_count: 3,
    is_secret: true,
    // 서버는 비밀글 썸네일을 싣지 않는다. 혹 실려 와도 컴포넌트가 가린다.
    thumbnail_url: '/api/modules/sirsoft-board/boards/qna/attachment/leak/preview',
  },
];

describe('LatestPosts — 형태', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects widget_renders_three_views
  it('목록 형태는 이미지 자리를 만들지 않는다', () => {
    const { container } = render(<LatestPosts posts={ITEMS} view="list" />);

    expect(container.querySelectorAll('[data-testid="lp-item"]')).toHaveLength(3);
    expect(container.querySelectorAll('[data-testid="lp-thumb"]')).toHaveLength(0);
    expect(container.querySelector('[data-testid="lp-root"]')?.className).toContain(
      'board-lp-list'
    );
  });

  // @scenario aspect=widget_render
  // @effects widget_renders_three_views
  it('썸네일 형태는 행마다 이미지 자리를 만들고 이미지가 있는 행만 img 를 그린다', () => {
    const { container } = render(<LatestPosts posts={ITEMS} view="thumbnail" />);

    // 이미지가 없는 행도 자리를 둔다 — 줄 높이가 행마다 흔들리지 않게
    expect(container.querySelectorAll('[data-testid="lp-thumb"]')).toHaveLength(3);
    expect(container.querySelectorAll('img')).toHaveLength(1);
    expect(container.querySelector('img')?.getAttribute('src')).toContain('/attachment/h1/preview');
  });

  // @scenario aspect=widget_render
  // @effects widget_renders_three_views
  it('카드 형태는 격자 클래스를 쓴다', () => {
    const { container } = render(<LatestPosts posts={ITEMS} view="card" />);

    expect(container.querySelector('[data-testid="lp-root"]')?.className).toContain(
      'board-lp-card'
    );
    expect(container.querySelectorAll('[data-testid="lp-thumb"]')).toHaveLength(3);
  });
});

describe('LatestPosts — 묶음', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects widget_renders_board_groups
  it('게시판별 묶음은 게시판 머리와 그 게시판 글만 그린다', () => {
    const { container, getAllByTestId } = render(
      <LatestPosts
        grouped
        groups={[
          { board: { slug: 'free', name: '자유게시판' }, posts: [ITEMS[0]] },
          { board: { slug: 'notice', name: '공지사항' }, posts: [ITEMS[1]] },
        ]}
      />
    );

    const titles = getAllByTestId('lp-group-title').map((el) => el.textContent);
    expect(titles).toEqual(['자유게시판', '공지사항']);
    expect(container.querySelectorAll('[data-testid="lp-group"]')).toHaveLength(2);
    expect(container.querySelectorAll('[data-testid="lp-item"]')).toHaveLength(2);
  });

  // @scenario aspect=widget_render
  // @effects widget_renders_board_groups
  it('묶음 중 한 게시판만 비어도 다른 묶음은 그린다', () => {
    const { container, getAllByTestId } = render(
      <LatestPosts
        grouped
        emptyText="아직 글이 없습니다"
        groups={[
          { board: { slug: 'free', name: '자유게시판' }, posts: [ITEMS[0]] },
          { board: { slug: 'notice', name: '공지사항' }, posts: [] },
        ]}
      />
    );

    expect(getAllByTestId('lp-group')).toHaveLength(2);
    expect(container.querySelectorAll('[data-testid="lp-item"]')).toHaveLength(1);
    expect(container.querySelector('[data-testid="lp-empty"]')).toBeNull();
  });

  // @scenario aspect=widget_render
  // @effects widget_shows_empty_text
  it('묶음 전체가 비면 빈 문구를 그린다', () => {
    const { getByTestId } = render(
      <LatestPosts
        grouped
        emptyText="아직 글이 없습니다"
        groups={[{ board: { slug: 'free', name: '자유게시판' }, posts: [] }]}
      />
    );

    expect(getByTestId('lp-empty').textContent).toBe('아직 글이 없습니다');
  });
});

describe('LatestPosts — 제목 길이', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects widget_truncates_title
  it('0 은 자르지 않는다', () => {
    expect(truncateTitle('열두글자가되는제목이다', 0)).toBe('열두글자가되는제목이다');

    const { getByTestId } = render(
      <LatestPosts posts={[{ id: 1, board_slug: 'free', title: '열두글자가되는제목이다' }]} titleLength={0} />
    );
    expect(getByTestId('lp-title').textContent).toContain('열두글자가되는제목이다');
  });

  // @scenario aspect=widget_render
  // @effects widget_truncates_title
  it('1 은 한 글자와 줄임표를 남긴다', () => {
    expect(truncateTitle('열두글자가되는제목이다', 1)).toBe('열…');
  });

  // @scenario aspect=widget_render
  // @effects widget_truncates_title
  it('제목보다 긴 값은 자르지 않는다', () => {
    expect(truncateTitle('짧은제목', 40)).toBe('짧은제목');
  });

  // 계획 8절이 지정한 「제목 길이 0·40·초과」의 40 축 — 40 자를 넘는 제목이 실제로 40 자에서
  // 잘리는지. 「제목보다 긴 값」 케이스는 자르지 않는 쪽만 재므로 이 축을 대신하지 못한다.
  // @scenario aspect=widget_render
  // @effects widget_truncates_title
  it('40 은 40 자를 넘는 제목을 40 자와 줄임표로 자른다', () => {
    const long = '가'.repeat(41);

    expect(truncateTitle(long, 40)).toBe(`${'가'.repeat(40)}…`);
    expect(truncateTitle('가'.repeat(40), 40)).toBe('가'.repeat(40));

    const { getByTestId } = render(
      <LatestPosts posts={[{ id: 1, board_slug: 'free', title: long }]} titleLength={40} />
    );
    const drawn = getByTestId('lp-title').textContent ?? '';

    expect(drawn).toContain(`${'가'.repeat(40)}…`);
    expect(drawn).not.toContain('가'.repeat(41));
  });

  // @scenario aspect=widget_render
  // @effects widget_truncates_title
  it('숫자가 아닌 값은 자르지 않는다', () => {
    expect(truncateTitle('열두글자가되는제목이다', Number.NaN)).toBe('열두글자가되는제목이다');
  });
});

describe('LatestPosts — 비밀글·0건·토글', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects widget_hides_secret_thumbnail
  it('비밀글은 제목과 자물쇠를 보이고 썸네일은 그리지 않는다', () => {
    const { container, getAllByTestId } = render(
      <LatestPosts posts={[ITEMS[2]]} view="thumbnail" labels={{ secret: '비밀글' }} />
    );

    expect(getAllByTestId('lp-title')[0].textContent).toContain('비밀 글');
    expect(container.querySelector('[role="img"][aria-label="비밀글"]')).toBeTruthy();
    // 이미지 자리는 있으나 img 는 없다 — 첨부 해시가 화면에 나가지 않는다
    expect(container.querySelectorAll('img')).toHaveLength(0);
    expect(container.innerHTML).not.toContain('/attachment/leak/preview');
  });

  // @scenario aspect=widget_render
  // @effects widget_shows_empty_text
  it('0건이면 빈 문구만 그린다', () => {
    const { getByTestId, container } = render(<LatestPosts posts={[]} emptyText="아직 글이 없습니다" />);

    expect(getByTestId('lp-empty').textContent).toBe('아직 글이 없습니다');
    expect(container.querySelectorAll('[data-testid="lp-item"]')).toHaveLength(0);
  });

  // @scenario aspect=widget_render
  // @effects widget_shows_empty_text
  it('posts 가 배열이 아니어도 빈 목록으로 본다(응답 변조·초기 미도착)', () => {
    const { getByTestId } = render(
      <LatestPosts posts={undefined as never} emptyText="아직 글이 없습니다" />
    );

    expect(getByTestId('lp-empty')).toBeTruthy();
  });

  // @scenario aspect=widget_render
  // @effects widget_date_follows_board_date_setting
  it('날짜는 게시판 날짜 설정을 따른 값을 그리고, 그 값이 없을 때만 원시 시각을 쓴다', () => {
    const formatted: LatestPostItem = { ...ITEMS[0], created_at: '2026-12-03 20:00:37', created_at_formatted: '12-03' };
    const { container, rerender } = render(<LatestPosts posts={[formatted]} />);

    const date = container.querySelector('[data-testid="lp-date"]');
    expect(date?.textContent).toBe('12-03');
    // 정확한 시각은 풍선말로 남긴다 — 목록에는 설정한 짧은 표기만 보인다
    expect(date?.getAttribute('title')).toBe('2026-12-03 20:00:37');

    rerender(<LatestPosts posts={[{ ...ITEMS[0], created_at: '1시간 전' }]} />);
    expect(container.querySelector('[data-testid="lp-date"]')?.textContent).toBe('1시간 전');
  });
  // @scenario aspect=widget_render
  // @effects widget_display_toggles
  it('게시판 이름·날짜·댓글 수 토글이 각각 걸린다', () => {
    const { container, rerender } = render(<LatestPosts posts={[ITEMS[0]]} />);

    expect(container.querySelector('[data-testid="lp-board"]')?.textContent).toBe('자유게시판');
    expect(container.querySelector('[data-testid="lp-date"]')?.textContent).toBe('1시간 전');
    expect(container.querySelector('[data-testid="lp-comments"]')?.textContent).toBe('[2]');

    rerender(
      <LatestPosts posts={[ITEMS[0]]} showBoardName={false} showDate={false} showCommentCount={false} />
    );

    expect(container.querySelector('[data-testid="lp-board"]')).toBeNull();
    expect(container.querySelector('[data-testid="lp-date"]')).toBeNull();
    expect(container.querySelector('[data-testid="lp-comments"]')).toBeNull();
    // 두 메타가 다 꺼지면 메타 줄 자체를 그리지 않는다
    expect(container.querySelector('[data-testid="lp-meta"]')).toBeNull();
  });

  // @scenario aspect=widget_render
  // @effects widget_display_toggles
  it('댓글이 0건이면 댓글 수를 그리지 않는다', () => {
    const { container } = render(<LatestPosts posts={[ITEMS[1]]} />);

    expect(container.querySelector('[data-testid="lp-comments"]')).toBeNull();
  });

  // @scenario aspect=widget_render
  // @effects widget_display_toggles
  it('새 글 배지는 is_new 인 행에만 붙는다', () => {
    const { container } = render(<LatestPosts posts={ITEMS} labels={{ new: 'N' }} />);

    expect(container.querySelectorAll('[data-testid="lp-new"]')).toHaveLength(1);
  });
});

describe('LatestPosts — 링크와 편집기 속성', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects widget_links_to_post_detail
  it('게시판 슬러그와 글 ID 가 있으면 상세로 링크한다', () => {
    const { container } = render(<LatestPosts posts={[ITEMS[0]]} />);

    expect(container.querySelector('a')?.getAttribute('href')).toBe('/board/free/1');
  });

  // @scenario aspect=widget_render
  // @effects widget_links_to_post_detail
  it('슬러그나 ID 를 알 수 없으면 링크 없이 글자만 그린다', () => {
    const { container } = render(<LatestPosts posts={[{ title: '주소를 알 수 없는 글' }]} />);

    expect(container.querySelector('a')).toBeNull();
    expect(container.querySelector('[data-testid="lp-title"]')?.textContent).toContain(
      '주소를 알 수 없는 글'
    );
  });

  // @scenario aspect=widget_render
  // @effects widget_links_to_post_detail
  it('특수문자·태그가 섞인 제목은 글자로 이스케이프된다', () => {
    const title = '<script>alert(1)</script> & "인용"';
    const { container } = render(<LatestPosts posts={[{ id: 1, board_slug: 'free', title }]} />);

    expect(container.querySelector('script')).toBeNull();
    expect(container.querySelector('[data-testid="lp-title"]')?.textContent).toContain(title);
  });

  // @scenario aspect=widget_render
  // @effects widget_passes_editor_attrs
  it('editorAttrs 가 시각적 루트에 그대로 실린다', () => {
    const { container } = render(
      <LatestPosts posts={ITEMS} editorAttrs={{ 'data-editor-path': '0.1', 'data-editor-id': 'n1' }} />
    );

    const root = container.querySelector('[data-testid="lp-root"]');
    expect(root?.getAttribute('data-editor-path')).toBe('0.1');
    expect(root?.getAttribute('data-editor-id')).toBe('n1');
  });

  // @scenario aspect=widget_render
  // @effects widget_passes_editor_attrs
  it('id·className 이 루트에 걸린다', () => {
    const { container } = render(<LatestPosts posts={ITEMS} id="lp1" className="extra" />);

    const root = container.querySelector('[data-testid="lp-root"]');
    expect(root?.getAttribute('id')).toBe('lp1');
    expect(root?.className).toContain('extra');
  });
});
