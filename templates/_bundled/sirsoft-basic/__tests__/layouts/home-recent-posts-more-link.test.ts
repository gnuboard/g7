import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 홈 「최신 게시글」 카드의 [더보기] 목적지
 *
 * 이 카드는 **새로 올라온 순서**를 보인다. 종전 링크는 인기글(`/boards/popular`, 조회·반응 순)로 가,
 * 더 보려고 누른 사람이 다른 정렬의 목록을 받았다 — 화면이 거짓말을 하지는 않지만 약속을 깬다.
 * 새글 모음(`/boards/new`)이 같은 정렬의 전체 목록이므로 그쪽으로 보낸다.
 *
 * 인기글 카드의 [더보기]는 그대로 인기글로 가야 한다 — 두 카드가 같은 곳으로 가면 카드가 둘인 이유가
 * 없어진다. 그래서 이 시험은 「새 링크가 맞다」와 「다른 카드가 끌려오지 않았다」를 함께 잰다.
 */
describe('홈 최신 게시글 [더보기] 링크', () => {
  const layoutsDir = resolve(dirname(fileURLToPath(import.meta.url)), '../../layouts');

  const read = (relative: string): string => readFileSync(resolve(layoutsDir, relative), 'utf8');

  const recentPosts = read('partials/home/_recent_posts.json');

  // @scenario surface=entry_point
  // @effects board_new_entry_point_points_at_new_list
  it('최신 게시글 카드의 [더보기]가 새글 모음으로 간다', () => {
    expect(recentPosts).toContain('/boards/new');
    expect(recentPosts).not.toContain('/boards/popular');
  });

  // @scenario surface=entry_point
  // @effects board_new_entry_point_points_at_new_list
  it('홈의 인기글 진입점은 그대로 인기글로 남는다 (대조군)', () => {
    // 홈 본문에는 인기글로 가는 자리가 따로 있다 — 두 자리가 같은 곳으로 가면 둘인 이유가 없어진다.
    const home = read('home.json');

    expect(home).toContain('/boards/popular');
  });
});
