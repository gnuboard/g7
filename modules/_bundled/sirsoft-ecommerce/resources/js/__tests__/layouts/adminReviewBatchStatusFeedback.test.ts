/**
 * @file adminReviewBatchStatusFeedback.test.ts
 * @description 관리자 리뷰 일괄 상태 변경 창 — 성공하면 서버 안내를, 실패하면 오류 안내를 띄운다 (2차 브라우저 실측 D26)
 *
 * 결함: 「숨김」·「전시중」 일괄 적용이 성공해도 알림이 없고(목록만 바뀜), 실패하면 진행 깃발만 내려 아무 안내 없이 끝났다(D12 결함군).
 *
 * @scenario-manifest tests/scenarios/admin-review-batch-status-feedback.yaml
 */
import { describe, it, expect } from 'vitest';
import modal from '../../../layouts/admin/partials/admin_ecommerce_product_review_index/_modal_status_change.json';

function findApi(node: any): any {
  if (!node || typeof node !== 'object') return null;
  if (!Array.isArray(node) && node.handler === 'apiCall' && String(node.target).includes('/admin/reviews/bulk')) return node;
  for (const v of Object.values(node)) { const hit = findApi(v); if (hit) return hit; }
  return null;
}
const api = findApi(modal);
const toastsOf = (branch: any) => JSON.stringify(branch ?? null).match(/"handler":\s*"toast"[^}]*"type":\s*"(\w+)"|"type":\s*"(\w+)"[^}]*"handler":\s*"toast"/g) ?? [];

describe('리뷰 일괄 상태 변경 — 피드백', () => {
  // @scenario result=success
  // @effects review_batch_status_success_toast
  it('일괄 요청을 찾는다', () => { expect(api).toBeTruthy(); });
  // @scenario result=success
  // @effects review_batch_status_success_toast
  it('성공하면 성공 알림(서버 안내)', () => { expect(JSON.stringify(api.onSuccess)).toMatch(/"handler":\s*"toast"[^}]*"success"|"success"[^}]*"handler":\s*"toast"/); expect(JSON.stringify(api.onSuccess)).toContain('response.message'); });
  // @scenario result=error
  // @effects review_batch_status_error_toast
  it('실패하면 오류 알림', () => { expect(JSON.stringify(api.onError)).toMatch(/"handler":\s*"toast"/); expect(JSON.stringify(api.onError)).toContain('error.message'); expect(toastsOf(api.onError).length).toBeGreaterThan(0); });
});
