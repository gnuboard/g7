/**
 * LatestPosts(sirsoft-basic 판본) — 「받는 중」과 「0건」을 가른다
 *
 * 홈 최근 글 카드가 손으로 짠 행 대신 이 위젯을 쓰게 바뀌면서(제품 결정 2026-12-04), 레이아웃 조각이
 * 하던 세 상태 판정이 위젯으로 넘어왔다. 그 판정이 없으면 목록이 닿기 전까지 「아직 글이 없습니다」가
 * 먼저 떠서, 글이 있는 사이트의 첫 화면이 빈 게시판처럼 보인다(공통 사례
 * components-datagrid-empty-message-while-loading · 실측 2026-12-05 재현).
 *
 * 레이아웃에서 재던 같은 보호를 여기서 잠근다 — 빈 안내가 위젯 안에 있어 레이아웃 JSON 에서는
 * 더 찾을 수 없기 때문이다. 홈 조각이 `loading` 을 실제로 넘기는지도 같이 본다(한쪽만 맞으면 무용하다).
 */

import fs from 'node:fs';
import path from 'node:path';
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { LatestPosts } from '../LatestPosts';

const POSTS = [
  { id: 1, title: '첫 글', board_slug: 'free', board_name: '자유게시판', created_at: '2026-12-05' },
  { id: 2, title: '둘째 글', board_slug: 'qna', board_name: 'Q&A', created_at: '2026-12-04' },
];

const EMPTY_TEXT = '아직 글이 없습니다';

describe('LatestPosts — 받는 중·0건·행 있음 세 상태', () => {
  /**
   * @scenario aspect=widget_render
   * @effects loading_hides_empty_notice
   */
  it('받는 중에는 빈 안내를 말하지 않는다', () => {
    render(<LatestPosts posts={[]} loading emptyText={EMPTY_TEXT} />);

    expect(screen.queryByTestId('lp-empty')).toBeNull();
    expect(screen.queryByText(EMPTY_TEXT)).toBeNull();
    expect(screen.getByTestId('lp-loading').getAttribute('aria-busy')).toBe('true');
  });

  /**
   * @scenario aspect=widget_render
   * @effects loaded_empty_shows_notice
   */
  it('받은 뒤 0건이면 빈 안내가 보인다', () => {
    render(<LatestPosts posts={[]} emptyText={EMPTY_TEXT} />);

    expect(screen.getByTestId('lp-empty').textContent).toBe(EMPTY_TEXT);
    expect(screen.queryByTestId('lp-loading')).toBeNull();
  });

  /**
   * @scenario aspect=widget_render
   * @effects loaded_rows_hide_notice
   */
  it('받은 뒤 행이 있으면 빈 안내도 받는 중 자리도 없다', () => {
    render(<LatestPosts posts={POSTS} emptyText={EMPTY_TEXT} />);

    expect(screen.queryByTestId('lp-empty')).toBeNull();
    expect(screen.queryByTestId('lp-loading')).toBeNull();
    expect(screen.getByText('첫 글')).toBeTruthy();
  });

  /**
   * @scenario aspect=widget_render
   * @effects loading_with_rows_keeps_showing_rows
   */
  it('받는 중이어도 이미 받은 행이 있으면 그 행을 계속 보인다 — 화면이 깜빡이지 않게', () => {
    render(<LatestPosts posts={POSTS} loading emptyText={EMPTY_TEXT} />);

    expect(screen.getByText('첫 글')).toBeTruthy();
    expect(screen.queryByTestId('lp-loading')).toBeNull();
  });

  /**
   * @scenario aspect=widget_render
   * @effects grouped_loading_hides_empty_notice
   */
  it('게시판별 묶음에서도 받는 중에는 빈 안내를 말하지 않는다', () => {
    render(<LatestPosts groups={[]} grouped loading emptyText={EMPTY_TEXT} />);

    expect(screen.queryByTestId('lp-empty')).toBeNull();
    expect(screen.getByTestId('lp-loading')).toBeTruthy();
  });

  /**
   * @scenario aspect=widget_render
   * @effects empty_thumbnail_column_collapses
   */
  it('목록에 이미지가 하나도 없으면 썸네일 칸을 접는다', () => {
    render(<LatestPosts posts={POSTS} view="thumbnail" emptyText={EMPTY_TEXT} />);

    // 회색 빈 네모가 줄줄이 서는 것을 막는다(실측 2026-12-05 홈 · 제품 결정)
    expect(screen.queryAllByTestId('lp-thumb')).toHaveLength(0);
    expect(screen.getByText('첫 글')).toBeTruthy();
  });

  /**
   * @scenario aspect=widget_render
   * @effects mixed_thumbnails_keep_the_column
   */
  it('하나라도 이미지가 있으면 없는 글도 자리를 지킨다 — 줄이 들쭉날쭉해지지 않게', () => {
    const mixed = [{ ...POSTS[0], thumbnail_url: 'https://example.test/a.jpg' }, POSTS[1]];
    render(<LatestPosts posts={mixed} view="thumbnail" emptyText={EMPTY_TEXT} />);

    expect(screen.queryAllByTestId('lp-thumb')).toHaveLength(2);
    expect(screen.queryAllByTestId('lp-thumb-img')).toHaveLength(1);
  });

  /**
   * @scenario aspect=widget_render
   * @effects widget_date_follows_board_date_setting
   */
  it('날짜는 게시판 날짜 설정을 따른 값을 그리고, 그 값이 없을 때만 원시 시각을 쓴다', () => {
    const { rerender } = render(
      <LatestPosts posts={[{ ...POSTS[0], created_at: '2026-12-03 20:00:37', created_at_formatted: '12-03' }]} />,
    );

    expect(screen.getByTestId('lp-date').textContent).toBe('12-03');
    expect(screen.getByTestId('lp-date').getAttribute('title')).toBe('2026-12-03 20:00:37');

    rerender(<LatestPosts posts={[POSTS[0]]} />);
    expect(screen.getByTestId('lp-date').textContent).toBe('2026-12-05');
  });
  /**
   * @scenario aspect=widget_wiring
   * @effects home_partial_passes_loading_to_widget
   */
  it('홈 조각이 데이터소스의 받는 중 여부를 위젯에 넘긴다', () => {
    const partial = JSON.parse(
      fs.readFileSync(path.resolve(__dirname, '../../../../../layouts/partials/home/_recent_posts.json'), 'utf8'),
    ) as Record<string, unknown>;

    const found: Record<string, unknown>[] = [];
    const walk = (node: unknown): void => {
      if (Array.isArray(node)) {
        node.forEach(walk);

        return;
      }
      if (!node || typeof node !== 'object') return;
      const record = node as Record<string, unknown>;
      if (record.name === 'sirsoft-board.LatestPosts') found.push(record);
      Object.values(record).forEach(walk);
    };
    walk(partial);

    expect(found.length, '홈 조각에 최신글 위젯 노드가 없다').toBe(1);

    const props = (found[0].props ?? {}) as Record<string, unknown>;
    // 받는 중은 「값이 아직 없다」로만 가를 수 있다 — `?? []` 로 기본값을 씌우면 0건과 섞인다
    expect(String(props.loading ?? ''), '위젯에 받는 중 여부를 넘기지 않는다').toContain('recent_posts === undefined');
  });
});
