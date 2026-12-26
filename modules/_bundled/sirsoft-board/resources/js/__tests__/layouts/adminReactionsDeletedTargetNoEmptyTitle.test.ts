/**
 * @file adminReactionsDeletedTargetNoEmptyTitle.test.ts
 * @description 관리자 반응 목록 — 원글이 사라진(게시판째 삭제) 반응 행에서 제목이 없으면 줄 그은 제목 칸을 그리지 않는다 (2차 브라우저 실측 D31, D15 결함군)
 *
 * 결함: 게시판을 지운 뒤 반응 행에 「게시글」 배지 옆 0×0 빈 span(줄 그은 제목)이 flex gap 을 차지했다. 스크랩 목록(D15)은 `!!row.post_title` 로 막았다.
 *
 * @scenario-manifest tests/scenarios/admin-reactions-deleted-target.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const layout = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../layouts/admin/admin_board_reactions_index.json'), 'utf8'));
const found: any[] = [];
(function walk(n: any) { if (!n || typeof n !== 'object') return; if (Array.isArray(n)) { n.forEach(walk); return; } if (typeof n.props?.className === 'string' && n.props.className.includes('board:line-through')) found.push(n); Object.values(n).forEach(walk); })(layout);

describe('관리자 반응 — 사라진 원글 행의 줄 그은 제목', () => {
  // @scenario check=span_present
  // @effects deleted_target_row_has_no_empty_title_span
  it('줄 그은 제목 칸이 있다', () => { expect(found.length).toBeGreaterThan(0); });
  // @scenario check=empty_title_guard
  // @effects deleted_target_row_has_no_empty_title_span
  it('제목이 비면 그리지 않는다(!!row.target_title)', () => { for (const n of found) expect(String(n.if)).toContain('!!row.target_title'); });
});
