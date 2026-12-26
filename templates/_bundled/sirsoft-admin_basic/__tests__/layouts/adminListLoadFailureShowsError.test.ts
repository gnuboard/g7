/**
 * @file adminListLoadFailureShowsError.test.ts
 * @description 관리자 목록의 주 데이터 소스는 처음 받기 실패(500·끊김)를 빈 목록 문구가 아니라 본문 오류 화면으로 알린다 (2차 브라우저 실측 D30 — D16/N31 판정 통일)
 *
 * 결함: 목록 API 가 500 이면 「데이터가 없습니다」 같은 정상 빈 문구가 실패 대신 보였다(대부분 토스트도 없음) — 기록이 없는 것처럼 읽힌다.
 * 리뷰·주문 목록의 `default`(다시 받기 실패는 토스트, 처음 받기 실패는 본문 오류 화면)와 맞춘다.
 *
 * @scenario-manifest tests/scenarios/admin-list-load-failure-shows-error.yaml
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect } from 'vitest';

const CASES: Array<[string, string]> = [
  ['../../layouts/admin_user_list.json', 'users'],
  ['../../layouts/admin_activity_log_list.json', 'activityLogs'],
  ['../../layouts/admin_member_notification_list.json', 'memberNotifications'],
  ['../../layouts/admin_notification_log_list.json', 'notificationLogs'],
  ['../../layouts/admin_schedule_list.json', 'schedules'],
  ['../../layouts/admin_identity_logs.json', 'identityLogs'],
];

describe('관리자 목록 — 처음 받기 실패는 본문 오류 화면', () => {
  for (const [file, id] of CASES) {
    // @scenario check=default_branch
    // @effects admin_list_initial_failure_shows_error_page
    it(`${file} ${id}`, () => {
      const layout = JSON.parse(fs.readFileSync(path.resolve(__dirname, file), 'utf8'));
      const ds = (layout.data_sources ?? []).find((x: any) => x.id === id);
      expect(ds, `${id} 데이터 소스`).toBeTruthy();
      const def = JSON.stringify(ds.errorHandling?.default ?? null);
      expect(def).toContain('"handler":"showErrorPage"');
      expect(def).toContain('error.refetch');
    });
  }
});
