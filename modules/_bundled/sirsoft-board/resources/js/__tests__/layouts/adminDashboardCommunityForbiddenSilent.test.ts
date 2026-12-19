/**
 * @file adminDashboardCommunityForbiddenSilent.test.ts
 * @description 관리자 대시보드 「커뮤니티」 구역 — 게시판 권한이 없는 역할이면 데이터 소스 403 을 오류 알림 없이 넘긴다
 *
 * 결함(2차 브라우저 실측 D24, 같은 결함군): 대시보드 읽기 + 주문 읽기만 있는 제한 역할 관리자가 로그인하자마자 「해당 권한이 없습니다.」
 * 오류 알림이 떴다. 커뮤니티 구역의 데이터 소스 4개(개요·글 그래프·최근 글·처리 대기 신고)가 403 처리가 없어 기본 처리로 갔다.
 * 이커머스 구역은 원래 403 을 조용히 넘긴다.
 *
 * @scenario-manifest tests/scenarios/admin-dashboard-community-forbidden-silent.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const ext = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../extensions/admin_dashboard_community.json'), 'utf8'));

function collectSources(node: any, out: any[] = []): any[] {
  if (!node || typeof node !== 'object') return out;
  if (Array.isArray(node)) { node.forEach((n) => collectSources(n, out)); return out; }
  if (node.type === 'api' && typeof node.endpoint === 'string' && node.id) out.push(node);
  Object.values(node).forEach((v) => collectSources(v, out));
  return out;
}

describe('대시보드 커뮤니티 구역 데이터 소스', () => {
  const sources = collectSources(ext);
  // @scenario source=community_sources
  // @effects dashboard_community_forbidden_source_403_is_silent
  it.each(['board_overview', 'board_post_graph', 'board_recent_posts', 'board_pending_reports'])('%s 는 403 을 조용히 넘긴다', (id) => {
    const s = sources.find((x) => x.id === id);
    expect(s, id).toBeTruthy();
    expect(JSON.stringify((s.errorHandling ?? {})['403'] ?? null)).toContain('suppress');
  });
});
