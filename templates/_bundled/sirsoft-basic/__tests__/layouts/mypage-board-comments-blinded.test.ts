import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * 마이페이지 「내가 쓴 댓글」 — 블라인드(숨김) 처리된 내 댓글이 일반 댓글과 구별된다
 *
 * 응답 행에는 `is_blinded`·`status` 가 실린다(본인이라 원문도 실린다). 화면이 그 값을 쓰지 않으면 숨김 처리된 댓글이
 * 일반 댓글과 똑같이 보여, 본인은 자기 댓글이 남에게 가려져 있다는 것을 이 목록에서 알 수 없다.
 * 표시는 게시판 목록의 블라인드 글과 같은 꼴이다(눈 가림 아이콘 + 흐린 글자) — 거기에 글자 배지를 더한다.
 *
 * 시나리오 원장: tests/scenarios/mypage-board-comments-blinded.yaml
 */
describe('마이페이지 내가 쓴 댓글 — 블라인드 표시', () => {
  const base = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
  const nodes: Array<Record<string, any>> = [];
  const walk = (node: unknown): void => {
    if (Array.isArray(node)) {
      node.forEach(walk);
    } else if (node && typeof node === 'object') {
      nodes.push(node as Record<string, any>);
      Object.values(node as Record<string, unknown>).forEach(walk);
    }
  };
  walk(JSON.parse(readFileSync(resolve(base, 'layouts/partials/mypage/board/_my_comments.json'), 'utf8')));

  // @scenario comment_state=blinded
  // @effects my_blinded_comment_row_is_marked
  it('블라인드된 댓글 행에만 배지(아이콘 + 「블라인드」)가 붙는다', () => {
    const badge = nodes.find((n) => n.props?.['data-testid'] === 'my-comment-blinded-badge');

    expect(badge, '블라인드 배지 자리').toBeTruthy();
    expect(String(badge!.if)).toContain('comment.is_blinded');
    expect(JSON.stringify(badge)).toContain('$t:board.blinded');
    expect(JSON.stringify(badge)).toContain('eye-slash');
  });

  // @scenario comment_state=blinded
  // @effects my_blinded_comment_row_is_marked
  it('블라인드된 댓글의 본문은 흐린 글자로 그린다 (일반 댓글과 색이 갈린다)', () => {
    const content = nodes.find((n) => n.props?.['data-testid'] === 'my-comment-content');

    expect(content, '댓글 본문 자리').toBeTruthy();
    expect(String(content!.props.className)).toContain('comment.is_blinded');
  });

  // @scenario comment_state=blinded
  // @effects my_blinded_comment_row_is_marked
  it('배지 문구가 ko·en 사전과 일본어 팩에 있다', () => {
    for (const file of ['lang/partial/ko/board.json', 'lang/partial/en/board.json', '../../../lang-packs/_bundled/g7-template-sirsoft-basic-ja/frontend/partial/board.json']) {
      const dict = JSON.parse(readFileSync(resolve(base, file), 'utf8'));
      expect(typeof dict.blinded, `${file} — blinded`).toBe('string');
    }
  });
});
