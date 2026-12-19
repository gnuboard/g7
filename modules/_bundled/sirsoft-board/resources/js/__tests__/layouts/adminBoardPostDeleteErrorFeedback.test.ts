/**
 * @file adminBoardPostDeleteErrorFeedback.test.ts
 * @description 관리자 게시글 목록 — 글 하나 삭제가 실패하면 오류 안내를 띄운다 (2차 브라우저 실측 G2 전수, D27)
 *
 * 결함: 삭제 확인 창의 실패 갈래가 로딩 깃발만 내려, 권한·답글 정책 등으로 거절돼도 아무 안내가 없었다(D12 결함군).
 *
 * @scenario-manifest tests/scenarios/admin-board-post-delete-error-feedback.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const layout = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../layouts/admin/admin_board_posts_index.json'), 'utf8'));
function findApi(node: any): any {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && node.handler === 'apiCall' && /posts\/\{\{_global\.modal_data\?\.id\}\}/.test(String(node.target)) && String(node.params?.method ?? node.method).toUpperCase() === 'DELETE') return node;
  for (const v of Object.values(node)) { const hit = findApi(v); if (hit) return hit; }
  return null;
}

describe('관리자 게시글 하나 삭제 — 실패 피드백', () => {
  const api = findApi(layout);
  // @scenario result=error
  // @effects admin_board_post_delete_error_toast
  it('삭제 요청을 찾는다', () => { expect(api).toBeTruthy(); });
  // @scenario result=error
  // @effects admin_board_post_delete_error_toast
  it('실패하면 오류 알림(서버 사유)', () => { expect(JSON.stringify(api.onError)).toMatch(/"handler":\s*"toast"/); expect(JSON.stringify(api.onError)).toContain('error.message'); });
});
