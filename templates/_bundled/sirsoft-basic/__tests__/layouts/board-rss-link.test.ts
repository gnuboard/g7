import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 게시판 RSS 피드 링크 계약
 *
 * 피드 주소(`board.rss_url`)가 **노출 조건이자 목적지**다. 조건을 `use_rss` 같은 별도 값으로 두면
 * 「주소는 비었는데 아이콘만 남는」 조합이 생겨 운영자가 끈 게시판에서 404 로 가는 링크가 보인다.
 * 그래서 조건과 href 가 같은 값을 읽는지, 그리고 세 게시판 유형(기본·카드·갤러리)이 모두
 * 같은 조각을 쓰는지를 잠근다 — 유형 하나만 고치면 나머지 두 화면에서 아이콘이 사라진다.
 */
describe('게시판 RSS 피드 링크', () => {
  const layoutsDir = resolve(dirname(fileURLToPath(import.meta.url)), '../../layouts');

  const read = (relative: string): string => readFileSync(resolve(layoutsDir, relative), 'utf8');

  // @scenario surface=user_screen
  // @effects board_rss_link_follows_board_setting
  it('노출 조건과 목적지가 같은 값(rss_url)을 읽는다', () => {
    const serialized = JSON.stringify(JSON.parse(read('partials/board/index/_rss_link.json')) as Record<string, unknown>);

    expect(serialized).toContain('board-rss-link');
    expect(serialized).toMatch(/"(if|data-if)":"\{\{posts\?\.data\?\.board\?\.rss_url\}\}"/);
    expect(serialized).toContain('posts?.data?.board?.rss_url');
    expect(serialized).toContain('noopener');
  });

  // @scenario surface=user_screen
  // @effects board_rss_link_follows_board_setting
  it('게시판 세 유형이 모두 같은 조각을 포함한다', () => {
    for (const type of ['basic', 'card', 'gallery']) {
      const source = read(`partials/board/types/${type}/index.g7.html`);

      expect(source, `${type} 유형에 RSS 조각이 빠졌다`).toContain('../../index/_rss_link.g7.html');
    }
  });
  // @scenario surface=user_screen
  // @effects board_rss_link_follows_board_setting
  it('아이콘만 두고 글자를 함께 그리지 않는다', () => {
    for (const file of ['partials/board/index/_rss_link.json', 'board/new.json']) {
      const serialized = JSON.stringify(JSON.parse(read(file)) as Record<string, unknown>);
      const testid = file.includes('new.json') ? 'new-feed-link' : 'board-rss-link';
      const marker = serialized.indexOf(testid);

      expect(marker, `${file} 에 ${testid} 가 없다`).toBeGreaterThan(-1);
      // 링크 안에 번역 라벨을 다시 그리면 단추처럼 커진다 — 이름은 aria-label·title 로만 준다.
      const scope = serialized.slice(marker, marker + 1200);
      expect(scope, `${file} 의 링크에 글자 라벨이 들어갔다`).not.toContain('board.rss.label');
      expect(scope).toContain('board.rss.');
    }
  });
});
