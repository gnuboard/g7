/**
 * 최신글 위젯 — sirsoft-basic 오버라이드 판본
 *
 * 이 판본은 게시판 모듈 컴포넌트를 **대체**한다. 그래서 세 가지를 잠근다.
 *  - props 계약이 모듈 판본과 같다(이름·뜻이 어긋나면 편집기에서 고른 값이 조용히 버려진다).
 *  - 모양은 이 템플릿의 디자인 토큰(Tailwind)으로 낸다.
 *  - 등재가 셋 다 있다 — `components.json` 의 `overrides`, 번들 전역 내보내기, 지연 임포트 맵.
 *    지연 맵이 빠지면 **편집기 캔버스 번들에서만** 사라지고 오류가 남지 않는다.
 *
 * 조합 요약(마커 아님, 평문): view=list|thumbnail|card, grouped=on|off, secret=on|off
 * 효과 요약(마커 아님, 평문): override_registered_in_three_places, override_uses_template_tokens, override_keeps_module_prop_contract
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect, afterEach } from 'vitest';
import { render, cleanup } from '@testing-library/react';
import { LatestPosts, type LatestPostsItem } from '../sirsoft-board/LatestPosts';

const TEMPLATE_ROOT = path.resolve(__dirname, '../../../..');

const ITEMS: LatestPostsItem[] = [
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
    board_slug: 'qna',
    board_name: 'Q&A',
    title: '비밀 글',
    created_at: '어제',
    comment_count: 0,
    is_secret: true,
    thumbnail_url: '/api/modules/sirsoft-board/boards/qna/attachment/leak/preview',
  },
];

describe('오버라이드 등재 — 세 자리', () => {
  // @scenario aspect=widget_wiring
  // @effects override_registered_in_three_places
  it('components.json 의 overrides 가 이 판본을 가리킨다', () => {
    const manifest = JSON.parse(
      fs.readFileSync(path.join(TEMPLATE_ROOT, 'components.json'), 'utf-8')
    ) as { overrides?: Array<Record<string, string>> };

    const declaration = (manifest.overrides ?? []).find(
      (entry) => entry.target === 'sirsoft-board' && entry.name === 'LatestPosts'
    );

    expect(declaration).toBeTruthy();
    expect(declaration?.type).toBe('composite');
    expect(declaration?.path).toContain('overrides/sirsoft-board/LatestPosts.tsx');
  });

  // @scenario aspect=widget_wiring
  // @effects override_registered_in_three_places
  it('번들 전역에 LatestPosts 로 내보낸다 — 레지스트리가 그 이름으로 찾는다', () => {
    const entry = fs.readFileSync(path.join(TEMPLATE_ROOT, 'src/index.ts'), 'utf-8');

    expect(entry).toContain("export { LatestPosts } from './components/overrides/sirsoft-board/LatestPosts'");
  });

  // @scenario aspect=widget_wiring
  // @effects override_registered_in_three_places
  it('지연 임포트 맵에 레지스트리 키로 등재한다 — 빠지면 편집기 캔버스에서만 사라진다', () => {
    const map = fs.readFileSync(
      path.join(TEMPLATE_ROOT, 'src/components/composite/index.ts'),
      'utf-8'
    );

    expect(map).toContain("'sirsoft-board.LatestPosts': () => import('../overrides/sirsoft-board/LatestPosts')");
  });
});

describe('오버라이드 판본 — 템플릿 토큰', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects override_uses_template_tokens
  it('목록은 구분선 토큰을, 카드는 격자 토큰을 쓴다', () => {
    const { container, rerender } = render(<LatestPosts posts={ITEMS} view="list" />);
    expect(container.querySelector('ul')?.className).toContain('divide-y');

    rerender(<LatestPosts posts={ITEMS} view="card" />);
    expect(container.querySelector('ul')?.className).toContain('grid');
  });

  // @scenario aspect=widget_render
  // @effects card_columns_resolved_by_engine_width
  it('카드의 열 수는 Tailwind 반응형 변형이 아니라 엔진 폭으로 갈린다', () => {
    // 변형(`sm:`·`lg:`)은 브라우저 창 폭을 본다 — 편집기 미리보기에서 기기를 모바일로 바꿔도
    // 창이 넓으면 그대로 3열로 남는다. 그래서 열 수는 엔진 폭(useViewportWidth)으로 고른다.
    // 규정: docs/frontend/responsive-layout.md (감사 `component-tsx-no-tailwind-breakpoint-variant`)
    const { container } = render(<LatestPosts posts={ITEMS} view="card" />);
    const className = container.querySelector('ul')?.className ?? '';

    expect(className).not.toMatch(/\b(sm|md|lg|xl):/);
    // 한 구간의 열 수만 한 벌 실린다 — 구간마다 통째로 고른 결과다
    expect(className.match(/grid-cols-\d+/g)).toHaveLength(1);
  });

  // @scenario aspect=widget_render
  // @effects override_uses_template_tokens
  it('다크 짝을 함께 준다', () => {
    const { container } = render(<LatestPosts posts={ITEMS} />);

    expect(container.querySelector('[data-testid="lp-title"]')?.className).toContain('dark:text-gray-100');
    expect(container.querySelector('[data-testid="lp-meta"]')?.className).toContain('dark:text-gray-400');
  });

  // @scenario aspect=widget_render
  // @effects widget_passes_editor_attrs
  it('editorAttrs 가 루트에 그대로 실린다', () => {
    const { container } = render(
      <LatestPosts posts={ITEMS} editorAttrs={{ 'data-editor-path': '0.2' }} />
    );

    expect(container.querySelector('[data-testid="lp-root"]')?.getAttribute('data-editor-path')).toBe('0.2');
  });
});

describe('오버라이드 판본 — 모듈과 같은 계약', () => {
  afterEach(() => cleanup());

  // @scenario aspect=widget_render
  // @effects override_keeps_module_prop_contract
  it('형태 3종이 각각 다른 구조를 낸다', () => {
    const { container, rerender } = render(<LatestPosts posts={ITEMS} view="list" />);
    expect(container.querySelectorAll('[data-testid="lp-thumb"]')).toHaveLength(0);

    rerender(<LatestPosts posts={ITEMS} view="thumbnail" />);
    expect(container.querySelectorAll('[data-testid="lp-thumb"]')).toHaveLength(2);

    rerender(<LatestPosts posts={ITEMS} view="card" />);
    expect(container.querySelectorAll('[data-testid="lp-thumb"]')).toHaveLength(2);
  });

  // @scenario aspect=widget_render
  // @effects override_keeps_module_prop_contract
  it('묶음은 게시판 머리와 그 게시판 글만 그린다', () => {
    const { getAllByTestId, container } = render(
      <LatestPosts
        grouped
        groups={[
          { board: { slug: 'free', name: '자유게시판' }, posts: [ITEMS[0]] },
          { board: { slug: 'qna', name: 'Q&A' }, posts: [ITEMS[1]] },
        ]}
      />
    );

    expect(getAllByTestId('lp-group-title').map((el) => el.textContent)).toEqual(['자유게시판', 'Q&A']);
    expect(container.querySelectorAll('[data-testid="lp-item"]')).toHaveLength(2);
  });

  // @scenario aspect=widget_render
  // @effects override_keeps_module_prop_contract
  it('제목 길이 0 은 자르지 않고, 1 은 한 글자와 줄임표를 남긴다', () => {
    const long = [{ id: 1, board_slug: 'free', title: '열두글자가되는제목이다' }];

    const { getByTestId, rerender } = render(<LatestPosts posts={long} titleLength={0} />);
    expect(getByTestId('lp-title').textContent).toContain('열두글자가되는제목이다');

    rerender(<LatestPosts posts={long} titleLength={1} />);
    expect(getByTestId('lp-title').textContent).toContain('열…');
  });

  // @scenario aspect=widget_render
  // @effects widget_hides_secret_thumbnail
  it('비밀글은 제목과 자물쇠를 보이고 썸네일 주소를 내보내지 않는다', () => {
    const { container } = render(
      <LatestPosts posts={[ITEMS[1]]} view="thumbnail" labels={{ secret: '비밀글' }} />
    );

    expect(container.querySelector('[role="img"][aria-label="비밀글"]')).toBeTruthy();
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
  // @effects widget_display_toggles
  it('표시 토글 셋이 각각 걸린다', () => {
    const { container, rerender } = render(<LatestPosts posts={[ITEMS[0]]} />);

    expect(container.querySelector('[data-testid="lp-board"]')).toBeTruthy();
    expect(container.querySelector('[data-testid="lp-date"]')).toBeTruthy();
    expect(container.querySelector('[data-testid="lp-comments"]')).toBeTruthy();

    rerender(
      <LatestPosts posts={[ITEMS[0]]} showBoardName={false} showDate={false} showCommentCount={false} />
    );

    expect(container.querySelector('[data-testid="lp-meta"]')).toBeNull();
    expect(container.querySelector('[data-testid="lp-comments"]')).toBeNull();
  });

  // @scenario aspect=widget_render
  // @effects widget_links_to_post_detail
  it('게시판 슬러그와 글 ID 로 상세 주소를 만든다', () => {
    const { container } = render(<LatestPosts posts={[ITEMS[0]]} />);

    expect(container.querySelector('a')?.getAttribute('href')).toBe('/board/free/1');
  });
});
