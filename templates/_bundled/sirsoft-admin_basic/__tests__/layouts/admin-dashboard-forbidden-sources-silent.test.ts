/**
 * @file admin-dashboard-forbidden-sources-silent.test.ts
 * @description 관리자 대시보드 — 역할이 읽을 수 없는 구역의 데이터 소스가 403 이면 오류 알림 없이 조용히 비운다
 *
 * 결함(2차 브라우저 실측 D24): 대시보드 읽기 + 주문 읽기만 있는 제한 역할 관리자가 로그인하자마자 「해당 권한이 없습니다.」 오류 알림이 떴다.
 * 대시보드의 구역별 데이터 소스 중 회원 그래프·최근 회원·알림·통계는 403 을 조용히 넘기는데, 활동·모듈·플러그인·템플릿·최근 알림 발송은
 * 403 처리가 없어 기본 처리(오류 알림)로 갔다. 권한이 없는 구역은 그리지 않으므로 그 데이터는 비어도 된다.
 *
 * @scenario-manifest tests/scenarios/admin-dashboard-forbidden-sources-silent.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const layout = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../layouts/admin_dashboard.json'), 'utf8'));

describe('관리자 대시보드 — 권한 없는 구역 데이터 소스', () => {
  const sources = (layout.data_sources ?? []).filter((s: any) => s.type === 'api' && (s.auth_required === true || s.auth_mode === 'required'));

  // @scenario source=dashboard_sources
  // @effects dashboard_forbidden_source_403_is_silent
  it('인증 api 데이터 소스가 있다', () => {
    expect(sources.length).toBeGreaterThan(5);
  });

  // @scenario source=dashboard_sources
  // @effects dashboard_forbidden_source_403_is_silent
  it.each(['dashboard_activities', 'dashboard_modules', 'dashboard_plugins', 'dashboard_templates', 'dashboard_recent_notifications', 'dashboard_user_graph', 'dashboard_recent_users', 'dashboard_alerts', 'dashboard_analytics'])('%s 는 403 을 조용히 넘긴다', (id) => {
    const s = sources.find((x: any) => x.id === id);
    expect(s, id).toBeTruthy();
    const h = s.errorHandling ?? s.error_handling ?? {};
    const on403 = h['403'] ?? h[403];
    expect(on403, `${id} 403 처리`).toBeTruthy();
    expect(JSON.stringify(on403)).toContain('suppress');
  });
});
