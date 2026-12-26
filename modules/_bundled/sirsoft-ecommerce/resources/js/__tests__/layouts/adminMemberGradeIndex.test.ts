/**
 * 회원등급 관리 화면 구조·상호작용 식 검증
 *
 * @description
 * - 회원등급 목록(탭 4개)·등급 폼·회원 목록/상세 확장·대시보드 카드의 굽힌 JSON 을 읽어,
 *   화면이 기대는 식(computed·액션 본문·사건 처리)을 실제 값으로 평가해 본다.
 * - 엔진을 띄우지 않는다 — `{{ … }}` 식을 `$t`·`$localized` 대역과 함께 직접 평가한다.
 *
 * @vitest-environment node
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, it, expect } from 'vitest';
import { actionsOf, callbacksOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { evaluateSafeExpression, parseToAstCached } from '@core/template-engine/SafeExpressionEvaluator';

import indexLayout from '../../../layouts/admin/admin_ecommerce_member_grade_index.json';
import tabGrades from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_tab_grades.json';
import tabPending from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_tab_pending.json';
import tabStats from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_tab_stats.json';
import modalEvaluate from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_modal_evaluate.json';
import modalAssign from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_modal_assign.json';
import modalDecision from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_modal_pending_decision.json';
import modalDelete from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_modal_delete.json';
import modalMembers from '../../../layouts/admin/partials/admin_ecommerce_member_grade_index/_modal_members.json';
import formLayout from '../../../layouts/admin/admin_ecommerce_member_grade_form.json';
import cardRules from '../../../layouts/admin/partials/admin_ecommerce_member_grade_form/_card_discount_rules.json';
import modalRule from '../../../layouts/admin/partials/admin_ecommerce_member_grade_form/_modal_discount_rule.json';
import filterExt from '../../../extensions/admin-user-list-filter-grade.json';
import columnExt from '../../../extensions/admin-user-list-grade-column.json';
import userTabExt from '../../../extensions/admin-user-grade-tab.json';
import dashboardExt from '../../../extensions/admin_dashboard_commerce.json';
import { actionsFor, discountFormSave, ev, findAll, helpers, run, type Json, type RunState } from '../utils/layoutActionRunner';
import koLang from '../../../lang/partial/ko/admin/member_grade.json';
import enLang from '../../../lang/partial/en/admin/member_grade.json';

/** 노드 트리에서 조건에 맞는 첫 객체를 찾는다(배열·객체 전부 훑는다). */
function findFirst(node: any, predicate: (n: any) => boolean): any | null {
  if (node === null || typeof node !== 'object') return null;
  if (!Array.isArray(node) && predicate(node)) return node;
  for (const value of Object.values(node)) {
    const found = findFirst(value, predicate);
    if (found) return found;
  }
  return null;
}

const byId = (root: any, id: string) => findFirst(root, (n) => n.id === id);

/** `{{ … }}` 한 덩어리 식을 주어진 문맥으로 평가한다. */
/**
 * 식을 런타임과 같은 엔진 평가기(SafeExpressionEvaluator)로 계산한다 — `new Function` 으로 계산하면 엔진이 못 읽는 문법
 * (식 맨 위의 객체 나머지 구조 분해 등)도 통과해, 화면에서는 식 원문이 그대로 요청 본문으로 나가는 결함을 놓친다.
 *
 * @param expr 식 (`{{ }}` 포함 가능)
 * @param ctx 평가 문맥
 * @returns 값
 */
function evalExpr(expr: string, ctx: Record<string, unknown>): any {
  const body = expr.trim().replace(/^\{\{(?:raw:)?/, '').replace(/\}\}$/, '');
  return evaluateSafeExpression(body, ctx as any);
}

const $t = (key: string, params?: Record<string, unknown>) => (params ? `${key}|${JSON.stringify(params)}` : key);

const grades = [
  { id: 1, rank: 1, localized_name: '일반', is_signup_default: true, member_count: 90, conditions: null, condition_logic: 'and' },
  { id: 3, rank: 3, localized_name: '골드', member_count: 4, condition_logic: 'or', conditions: { purchase_amount: { enabled: true, min: 300000 }, order_count: { enabled: true, min: 5 } } },
  { id: 2, rank: 2, localized_name: '실버', member_count: 6, condition_logic: 'and', conditions: { review_count: { enabled: true, min: 3, photo_only: true } } },
  { id: 9, rank: 9, localized_name: 'VIP', is_invite_only: true, member_count: 1, conditions: null },
];

describe('회원등급 목록 — 탭과 머리', () => {
  /**
   * @scenario case=member_grade_index_screen_01
   *
   * @effects member_grade_index_screen_01
   */
  it('@scenario 탭 네 개가 주소의 tab 으로 바뀐다 @effects navigate replace query.tab', () => {
    const tabs = byId(indexLayout, 'member_grade_tabs');
    expect(tabs.props.tabs.map((t: any) => t.id)).toEqual(['grades', 'policy', 'pending', 'stats']);
    const change = actionsOf(tabs).find((a: any) => a.event === 'onTabChange');
    expect(change.handler).toBe('navigate');
    expect(change.params.path).toBe('/admin/ecommerce/member-grades');
    expect(change.params.query.tab).toBe('{{$args[0]}}');
  });

  /**
   * @scenario case=member_grade_index_screen_02
   *
   * @effects member_grade_index_screen_02
   */
  it('@scenario 등급 수가 응답 max 에 닿으면 [등급 추가]가 잠긴다', () => {
    const expr = (indexLayout as any).computed.gradeLimitReached;
    expect(evalExpr(expr, { memberGrades: { data: { data: grades, max: 4 } } })).toBe(true);
    expect(evalExpr(expr, { memberGrades: { data: { data: grades, max: 10 } } })).toBe(false);
    const button = byId(indexLayout, 'create_grade_button');
    expect(JSON.stringify(button)).toContain('_computed.gradeLimitReached');
  });

  /**
   * @scenario case=member_grade_index_screen_03
   *
   * @effects member_grade_index_screen_03
   */
  it('탭마다 필요한 데이터 소스만 그 탭일 때 받는다', () => {
    const ds = Object.fromEntries((indexLayout as any).data_sources.map((d: any) => [d.id, d]));
    expect(ds.memberGradePolicy.if).toContain("=== 'policy'");
    expect(ds.memberGradePending.if).toContain("=== 'pending'");
    expect(ds.memberGradeStats.if).toContain("=== 'stats'");
    expect(ds.memberGradeMembers.auto_fetch).toBe(false);
    expect(ds.memberGradeEvaluateRun.auto_fetch).toBe(false);
  });

  /**
   * UTC 문자열의 앞 10자를 잘라 쓰면 자정~오전 9시(서울)에 생긴 것이 하루 앞으로 보인다 (7.2.3 실측 X2-D11)
   *
   * @scenario case=member_grade_index_screen_policy_loaded
   *
   * @effects grade_dates_formatted_in_user_timezone
   */
  it('대기 시작·배정일·가입일은 서버가 보는 관리자 시간대로 만든 날짜를 쓴다', () => {
    const json = JSON.stringify([tabPending, modalMembers]);
    for (const key of ['pending_since_formatted', 'assigned_at_formatted', 'created_at_formatted']) expect(json).toContain(`row.${key}`);
    expect(json).not.toMatch(/String\(row\.(pending_since|assigned_at|created_at)\)\.slice/);
  });

  /**
   * 데이터 소스 성공 처리기의 response.data 는 응답 봉투다 — 한 겹 덜 벗기면 저장한 정책 대신 기본값이 보인다 (7.2.3 실측 X2-D10)
   *
   * @scenario case=member_grade_index_screen_policy_loaded
   *
   * @effects member_grade_index_screen_policy_loaded
   */
  it('저장한 정책과 산정 진행값을 응답 봉투에서 꺼내 화면 상태에 담는다', () => {
    const ds = Object.fromEntries((indexLayout as any).data_sources.map((d: any) => [d.id, d]));
    const envelope = (data: unknown) => ({ response: { data: { success: true, data } }, _global: { memberGradeEvaluate: { run: { run_id: 'r1' } } } });

    const policy = { amount_basis: 'paid', timing: 'periodic_only' };
    const fill = callbacksOf(ds.memberGradePolicy, 'onSuccess').find((a: any) => a.params && 'policyForm' in a.params);
    expect(evalExpr(fill.params.policyForm, envelope({ policy }))).toEqual(policy);

    const run = callbacksOf(ds.memberGradeEvaluateRun, 'onSuccess').find((a: any) => a.params?.['memberGradeEvaluate.run']);
    expect(evalExpr(run.params['memberGradeEvaluate.run'], envelope({ status: 'running', processed: 3 }))).toEqual({ run_id: 'r1', status: 'running', processed: 3 });
  });
});

describe('등급 표 — 정렬·순서 변경·조건 요약', () => {
  const expr = (indexLayout as any).computed.gradeRows;

  /**
   * @scenario case=member_grade_index_screen_04
   *
   * @effects member_grade_index_screen_04
   */
  it('@scenario 높은 rank 가 위이고 조건 요약은 켠 조건만 묶음 말로 잇는다', () => {
    const rows = evalExpr(expr, { memberGrades: { data: { data: grades } }, _local: {}, $t });
    expect(rows.map((r: any) => r.id)).toEqual([9, 3, 2, 1]);
    expect(rows[0]._summary).toBe('sirsoft-ecommerce.admin.member_grade.condition_summary.invite_only');
    expect(rows[1]._summary).toContain('purchase_amount');
    expect(rows[1]._summary).toContain(' sirsoft-ecommerce.admin.member_grade.condition_summary.or ');
    expect(rows[2]._summary).toContain('photo_review_count');
    expect(rows[3]._summary).toBe('-');
  });

  /**
   * @scenario case=member_grade_index_screen_05
   *
   * @effects member_grade_index_screen_05
   */
  it('@scenario ↑ 를 누르면 화면 순서만 바뀌고 [순서 저장]이 그 순서를 보낸다 @effects PUT reorder ids', () => {
    const rows = evalExpr(expr, { memberGrades: { data: { data: grades } }, _local: {}, $t });
    // 「실버」(index 2)를 위로
    const upButton = findFirst(tabGrades, (n) => n.name === 'Button' && JSON.stringify(n.props ?? {}).includes('move_up'));
    const setState = actionsOf(upButton)[0];
    const newOrder = evalExpr(setState.params.gradeOrder, { _computed: { gradeRows: rows }, row: rows[2] });
    expect(newOrder).toEqual([9, 2, 3, 1]);

    const reordered = evalExpr(expr, { memberGrades: { data: { data: grades } }, _local: { gradeOrder: newOrder }, $t });
    expect(reordered.map((r: any) => r.id)).toEqual([9, 2, 3, 1]);
    const changed = evalExpr((indexLayout as any).computed.gradeOrderChanged, { memberGrades: { data: { data: grades } }, _local: { gradeOrder: newOrder } });
    expect(changed).toBe(true);

    const save = byId(tabGrades, 'save_grade_order_button');
    const api = findFirst(save, (n) => n.handler === 'apiCall');
    expect(api.target).toBe('/api/modules/sirsoft-ecommerce/admin/member-grades/reorder');
    expect(api.params.method).toBe('PUT');
    expect(evalExpr(api.params.body.ids, { _computed: { gradeRows: reordered } })).toEqual([9, 2, 3, 1]);
  });

  /**
   * @scenario case=member_grade_index_screen_06
   *
   * @effects member_grade_index_screen_06
   */
  it('가입 등급 줄에는 [삭제] 가 없다', () => {
    const del = findFirst(tabGrades, (n) => n.name === 'Button' && JSON.stringify(n.props ?? {}).includes('delete_row'));
    expect(del.if).toContain('row.is_signup_default !== true');
  });
});

describe('창 — 수동 지정·삭제·승인/반려·지금 산정', () => {
  /**
   * @scenario case=member_grade_index_screen_07
   *
   * @effects member_grade_index_screen_07
   */
  it('@scenario 등급 변경은 고정 끝 날짜를 고정일 때만 싣는다 @effects POST assign', () => {
    const api = findFirst(modalAssign, (n) => n.handler === 'apiCall');
    expect(api.target).toBe('/api/modules/sirsoft-ecommerce/admin/member-grades/assign');
    const base = { user_ids: [5, 6], grade_id: 3, reason: '  우수 고객  ', locked_until: '2027-01-31' };
    const unlocked = evalExpr(api.params.body, { _global: { memberGradeAssign: { ...base, lock: false } } });
    expect(unlocked).toEqual({ user_ids: [5, 6], grade_id: 3, lock: false, reason: '우수 고객' });
    const locked = evalExpr(api.params.body, { _global: { memberGradeAssign: { ...base, lock: true } } });
    expect(locked.locked_until).toBe('2027-01-31');
  });

  /**
   * @scenario case=member_grade_index_screen_25
   *
   * @effects member_grade_index_screen_25
   */
  it('@scenario 마지막 쪽 전원을 다른 등급으로 옮기면 남은 마지막 쪽으로 당긴 뒤 다시 받는다', () => {
    const api = findFirst(modalAssign, (n) => n.handler === 'apiCall');
    const success = (Array.isArray(api.onSuccess) ? api.onSuccess : [api.onSuccess]) as any[];
    const at = success.findIndex((a) => Object.keys(a.params ?? {}).includes('memberGradeMembersQuery.page'));
    expect(at).toBeGreaterThanOrEqual(0);
    // 변경 값(memberGradeAssign)을 비우기 전, 다시 받기 전에 쪽을 정한다
    expect(at).toBeLessThan(success.findIndex((a) => a.params && 'memberGradeAssign' in a.params));
    expect(at).toBeLessThan(success.findIndex((a) => a.handler === 'refetchDataSource' && a.params?.dataSourceId === 'memberGradeMembers'));
    const page = (current: number, total: number, count: number, to = 3) => {
      const ctx = {
        Math, Number,
        _global: { memberGradeMembersQuery: { grade_id: 2, page: current }, memberGradeAssign: { grade_id: to } },
        memberGradeMembers: { data: { total, per_page: 20 } },
        response: { data: { count } },
      };
      return evalExpr(success[at].if, ctx) ? evalExpr(success[at].params['memberGradeMembersQuery.page'], ctx) : current;
    };
    expect(page(3, 41, 1)).toBe(2);
    expect(page(2, 40, 3)).toBe(2);
    expect(page(1, 5, 5)).toBe(1);
    // 같은 등급으로의 변경(고정만)은 쪽을 건드리지 않는다
    expect(page(3, 41, 1, 2)).toBe(3);
  });

  /**
   * @scenario case=member_grade_index_screen_08
   *
   * @effects member_grade_index_screen_08
   */
  it('@scenario 승인·반려 본문은 ids + reason 이다(user_ids 가 아니다) @effects POST pending/approve|reject', () => {
    const api = findFirst(modalDecision, (n) => n.handler === 'apiCall');
    const ctx = (action: string) => ({ _global: { memberGradeDecision: { action, ids: [7], reason: ' ' } } });
    expect(evalExpr(`{{\`${api.target.replace(/\{\{(.+?)\}\}/g, '${$1}')}\`}}`, ctx('reject'))).toBe('/api/modules/sirsoft-ecommerce/admin/member-grades/pending/reject');
    expect(evalExpr(api.params.body, ctx('approve'))).toEqual({ ids: [7], reason: null });
  });

  /**
   * @scenario case=member_grade_index_screen_09
   *
   * @effects member_grade_index_screen_09
   */
  it('@scenario 회원이 있는 등급은 옮길 등급을 골라야 삭제된다 @effects DELETE move_to_grade_id', () => {
    const submit = byId(modalDelete, 'member_grade_delete_submit');
    const disabled = (g: any) => evalExpr(submit.props.disabled, { _global: { memberGradeDelete: g } });
    expect(disabled({ member_count: 4, move_to_grade_id: null })).toBe(true);
    expect(disabled({ member_count: 4, move_to_grade_id: 1 })).toBe(false);
    expect(disabled({ member_count: 0, move_to_grade_id: null })).toBe(false);
    const api = findFirst(submit, (n) => n.handler === 'apiCall');
    expect(evalExpr(api.params.body, { _global: { memberGradeDelete: { member_count: 4, move_to_grade_id: 1 } } })).toEqual({ move_to_grade_id: 1 });
  });

  /**
   * @scenario case=member_grade_index_screen_21
   *
   * @effects member_grade_index_screen_21
   */
  it('@scenario 삭제 창은 그 등급 전용 상품 수와 바뀌는 방향(회원 0명 = 전체 공개, 회원 이동 = 옮길 등급 전용)을 보인다', () => {
    // 표의 [삭제] 가 행의 restricted_product_count 를 작업본 product_count 로 옮긴다
    const open = findFirst(tabGrades, (n) => typeof n?.params?.memberGradeDelete === 'string' && n.params.memberGradeDelete.includes('product_count'));
    expect(open).not.toBeNull();
    const row = { id: 3, localized_name: '골드', member_count: 0, restricted_product_count: 5, discount_rules: [] };
    expect(evalExpr(open.params.memberGradeDelete, { row, memberGrades: { data: { data: grades } }, _computed: { gradeRows: grades } }).product_count).toBe(5);

    const publicNotice = byId(modalDelete, 'member_grade_delete_products_notice');
    const moveNotice = byId(modalDelete, 'member_grade_delete_products_move_notice');
    const shown = (n: any, g: any) => evalExpr(n.if, { _global: { memberGradeDelete: g } });
    expect(shown(publicNotice, { member_count: 0, product_count: 0 })).toBe(false);
    expect(shown(publicNotice, { member_count: 0, product_count: 5 })).toBe(true);
    expect(shown(moveNotice, { member_count: 0, product_count: 5 })).toBe(false);
    expect(shown(publicNotice, { member_count: 2, product_count: 5 })).toBe(false);
    expect(shown(moveNotice, { member_count: 2, product_count: 5 })).toBe(true);
    expect(publicNotice.text).toBe('$t:sirsoft-ecommerce.admin.member_grade.delete.products_public_notice|count={{_global.memberGradeDelete?.product_count ?? 0}}');
    expect(moveNotice.text).toBe('$t:sirsoft-ecommerce.admin.member_grade.delete.products_move_notice|count={{_global.memberGradeDelete?.product_count ?? 0}}');
    expect((koLang as any).delete.products_public_notice).toContain('{{count}}');
    expect((enLang as any).delete.products_public_notice_one).toContain('{{count}}');
  });

  /**
   * @scenario case=member_grade_index_screen_coupon_stop_warning
   *
   * @effects member_grade_index_screen_coupon_stop_warning
   */
  it('@scenario 삭제 창은 이 등급만 대상으로 하는 발급 중 쿠폰이 있으면 발급 중단 경고를 보인다(N3)', () => {
    // 표의 [삭제] 가 행의 sole_target_coupon_count 를 작업본 coupon_count 로 옮긴다
    const open = findFirst(tabGrades, (n) => typeof n?.params?.memberGradeDelete === 'string' && n.params.memberGradeDelete.includes('coupon_count'));
    expect(open).not.toBeNull();
    const row = { id: 3, localized_name: '골드', member_count: 0, restricted_product_count: 0, sole_target_coupon_count: 2, discount_rules: [] };
    expect(evalExpr(open.params.memberGradeDelete, { row, memberGrades: { data: { data: grades } }, _computed: { gradeRows: grades } }).coupon_count).toBe(2);

    const notice = byId(modalDelete, 'member_grade_delete_coupons_notice');
    expect(notice).not.toBeNull();
    const shown = (g: any) => evalExpr(notice.if, { _global: { memberGradeDelete: g } });
    expect(shown({ coupon_count: 0 })).toBe(false);
    expect(shown({ coupon_count: 2 })).toBe(true);
    expect(JSON.stringify(notice)).toContain('$t:sirsoft-ecommerce.admin.member_grade.delete.coupons_stop_notice|count={{_global.memberGradeDelete?.coupon_count ?? 0}}');
    expect((koLang as any).delete.coupons_stop_notice).toContain('{{count}}');
    expect((enLang as any).delete.coupons_stop_notice_one).toContain('{{count}}');
  });

  /**
   * @scenario case=member_grade_index_screen_evaluate_same_population
   *
   * @effects member_grade_index_screen_evaluate_same_population
   */
  it('@scenario 미리보기 표의 산정 후는 산정한 활성 회원 분포 + 산정 제외(활성 아닌) 회원 분포라, 승급·강등 0 이면 변화가 0 이다(지금 106 → 35)', () => {
    // 실측 재현: 일반 등급 하나, 활성 35 + 비활성 37 + 차단 34 = 목록 회원 수 106
    const g = { id: 1, member_count: 106 };
    const preview = { evaluated: 35, promoted: 0, demoted: 0, pending: 0, distribution: { 1: 35 }, excluded: 71, excluded_distribution: { 1: 71 } };
    const ctx = { g, _global: { memberGradeEvaluate: { phase: 'preview', preview } } };
    const row = findFirst(modalEvaluate, (n) => n.iteration?.item_var === 'g');
    const cells = (row.children as any[]).filter((c) => c.name === 'Td');
    expect(cells).toHaveLength(3);
    expect(evalExpr(cells[0].text, ctx)).toBe('106');
    expect(evalExpr(cells[1].text, ctx), '산정 후 = 35 + 71').toBe('106');
    expect(evalExpr(cells[2].text, ctx), '변화 0').toBe('0');
    expect(evalExpr(cells[2].props.className, ctx)).toContain('ecommerce-text-muted');

    // 산정 제외 안내 — 0 이면 숨기고, 있으면 그 수를 보인다
    const notice = byId(modalEvaluate, 'member_grade_evaluate_excluded');
    expect(evalExpr(notice.if, ctx)).toBe(true);
    expect(evalExpr(notice.if, { _global: { memberGradeEvaluate: { preview: { ...preview, excluded: 0 } } } })).toBe(false);
    expect(notice.text).toContain('evaluate.excluded');
    expect((koLang as any).evaluate.excluded).toContain('{{count}}');
    expect((enLang as any).evaluate.excluded).toContain('{{count}}');
    // 요약·끝 문구가 같은 모집단(활성 회원)을 말한다
    expect((koLang as any).evaluate.summary).toContain('활성 회원 {{evaluated}}명');
    expect((koLang as any).evaluate.done).toContain('활성 회원 {{evaluated}}명');
    expect((enLang as any).evaluate.done).toContain('{{evaluated}}');
  });

  /**
   * @scenario case=member_grade_index_screen_worker_missing
   *
   * @effects member_grade_index_screen_worker_missing_clears
   */
  it('@scenario 작업이 집혀 queued 를 벗어나면 진행 조회가 덧붙여 합친 옛 worker_missing 이 남아도 경고를 숨긴다', () => {
    // 진행 조회는 run 에 덧붙여 합치고 서버는 queued 일 때만 worker_missing 을 싣는다
    const notice = byId(modalEvaluate, 'member_grade_evaluate_worker_missing');
    const shown = (r: any) => evalExpr(notice.if, { _global: { memberGradeEvaluate: { phase: 'running', run: r } } });
    expect(shown({ worker_missing: true, status: 'queued' })).toBe(true);
    expect(shown({ worker_missing: true, status: 'running', processed: 500 })).toBe(false);
    expect(shown({ worker_missing: true, status: 'completed' })).toBe(false);
  });

  /**
   * @scenario case=member_grade_index_screen_worker_missing
   *
   * @effects member_grade_index_screen_worker_missing
   */
  it('@scenario 큐 실행에 워커가 없으면 진행 칸에 워커 없음 경고를 보이고, 진행 조회가 준 값으로 갱신된다', () => {
    const run = byId(modalEvaluate, 'member_grade_evaluate_run_button');
    expect(JSON.stringify(run)).toContain('worker_missing: response?.data?.worker_missing === true');
    const notice = byId(modalEvaluate, 'member_grade_evaluate_worker_missing');
    expect(notice).not.toBeNull();
    const shown = (r: any) => evalExpr(notice.if, { _global: { memberGradeEvaluate: { phase: 'running', run: r } } });
    expect(shown({ worker_missing: true })).toBe(true);
    expect(shown({ worker_missing: false })).toBe(false);
    expect(shown({})).toBe(false);
    expect(JSON.stringify(notice)).toContain('$t:sirsoft-ecommerce.admin.member_grade.evaluate.worker_missing');
    expect((koLang as any).evaluate.worker_missing).toBeTruthy();
    expect((enLang as any).evaluate.worker_missing).toBeTruthy();
  });

  /**
   * @scenario case=member_grade_index_screen_10
   *
   * @effects member_grade_index_screen_10
   */
  it('@scenario [실행] 이 queued 면 진행 조회를 시작하고, 진행 소스가 completed 를 받으면 멈춘다', () => {
    const run = byId(modalEvaluate, 'member_grade_evaluate_run_button');
    const json = JSON.stringify(run);
    expect(json).toContain('/evaluate/run');
    expect(json).toContain('member_grade_evaluate_poll');
    expect(json).toContain('"dataSourceId":"memberGradeEvaluateRun"');

    const ds = (indexLayout as any).data_sources.find((d: any) => d.id === 'memberGradeEvaluateRun');
    expect(ds.endpoint).toContain('/evaluate/runs/{{_global.memberGradeEvaluate?.run?.run_id}}');
    const stop = JSON.stringify(ds.onSuccess ?? ds.success ?? ds);
    expect(stop).toContain('member_grade_evaluate_poll');
    const stops = callbacksOf(ds, 'onSuccess').filter((a: any) => a.handler === 'stopInterval');
    const stopsAt = (status: string) => stops.some((a: any) => evalExpr(a.if, { response: { data: { success: true, data: { status } } } }));
    expect(['queued', 'running', 'completed', 'failed'].map(stopsAt)).toEqual([false, false, true, true]);
  });

  /**
   * @scenario case=member_grade_index_screen_evaluate_failed
   *
   * @effects member_grade_index_screen_evaluate_failed
   */
  it('@scenario 큐 산정이 실패하면 창이 오류 단계로 바뀌고 이유를 보인다', () => {
    const ds = (indexLayout as any).data_sources.find((d: any) => d.id === 'memberGradeEvaluateRun');
    const fail = callbacksOf(ds, 'onSuccess').find((a: any) => a.params?.['memberGradeEvaluate.phase'] === 'error');
    expect(['running', 'completed', 'failed'].map((status) => evalExpr(fail.if, { response: { data: { success: true, data: { status } } } }))).toEqual([false, false, true]);
    expect(fail.params['memberGradeEvaluate.error']).toContain('evaluate.failed');
    expect((koLang as any).evaluate.failed).toContain('실패');
    expect((enLang as any).evaluate.failed).toContain('failed');
  });
});

describe('등급 화면 문구와 API 문서 — 실제 선택지·계산·응답과 같은 말', () => {
  const root = resolve(__dirname, '../../../../../../..');
  const json = (path: string) => JSON.parse(readFileSync(resolve(root, path), 'utf8'));
  const ja = 'lang-packs/_bundled/g7-module-sirsoft-ecommerce-ja/frontend/partial/admin';
  const own = (locale: string) => `modules/_bundled/sirsoft-ecommerce/resources/lang/partial/${locale}/admin`;
  const find = (node: any, key: string): any => {
    if (!node || typeof node !== 'object') return undefined;
    return key in node ? node[key] : Object.values(node).map((v) => find(v, key)).find((v) => v !== undefined);
  };

  /**
   * @scenario case=member_grade_wording_matches_behavior
   *
   * @effects member_grade_wording_matches_behavior
   */
  it.each([['ko', own('ko'), '위에서부터'], ['en', own('en'), 'from the top'], ['ja', ja, '上から順に']])('%s — 쿠폰 안내는 실제 발급조건 이름을 적고, 규칙 안내는 순서대로 적용한다고 하지 않는다', (_locale, dir, ordered) => {
    const grade = json(`${dir}/member_grade.json`);
    const coupon = json(`${dir}/promotion_coupon.json`);
    for (const key of ['issue_condition_grade_promotion', 'issue_condition_grade_periodic']) {
      expect(find(grade, 'coupon_notice')).toContain(find(coupon, key));
    }
    expect(find(grade, 'rules_hint')).not.toContain(ordered);
    expect(find(grade, 'evaluate').failed).toBeTruthy();
  });

  /**
   * @scenario case=member_grade_wording_matches_behavior
   *
   * @effects member_grade_wording_matches_behavior
   */
  it('API 문서의 산정 상태·실행 중 응답이 실제 값이다', () => {
    const doc = readFileSync(resolve(root, 'modules/_bundled/sirsoft-ecommerce/docs/api/member-grades.md'), 'utf8');
    expect(doc).toContain('`status`(queued·running·completed·failed)');
    expect(doc).toContain('409 `member_grade_evaluation_running`');
    expect(doc).toContain('`evaluated`·`promoted`·`demoted`·`pending`·`unchanged`');
  });
});

describe('변경 대기 탭', () => {
  /**
   * @scenario case=member_grade_index_screen_11
   *
   * @effects member_grade_index_screen_11
   */
  it('@scenario 방향 칩은 주소 direction 을 바꾸고 1 쪽으로 돌아간다', () => {
    const chip = findFirst(tabPending, (n) => n.name === 'Button' && typeof n.iteration === 'object');
    const nav = findFirst(chip, (n) => n.handler === 'navigate');
    expect(nav.params.mergeQuery).toBe(true);
    expect(nav.params.query.page).toBe(1);
  });

  /**
   * 쪽 링크(href)가 지금 조건(쪽당 건수·방향·회원 한정)을 잃으면 새 탭·가운데 단추로 연 쪽이 기본 조건으로 돌아간다 —
   * 형제 목록 표(주문·상품·클레임·타임세일)처럼 쪽 링크에 지금 주소 조건을 합친다(종전에는 href 에 per_page 가 빠졌다).
   *
   * @scenario case=member_grade_pending_page_href_keeps_query
   *
   * @effects member_grade_pending_page_href_merges_query
   */
  it('변경 대기 표의 쪽 링크는 지금 주소 조건을 합친다', () => {
    const grid = findFirst(tabPending, (n) => n.name === 'DataGrid');
    expect(grid.props.pageHref).toContain('tab=pending');
    expect(grid.props.pageHrefMergeQuery).toBe(true);
  });
});

describe('등급 폼 — 상시할인 규칙과 저장', () => {
  const listener = (cardRules as any).onComponentEvent[0];
  const apply = (rules: any[], eventData: any) =>
    evalExpr(listener.params['form.discount_rules'], { _local: { form: { discount_rules: rules } }, _eventData: eventData });

  /**
   * @scenario case=member_grade_index_screen_12
   *
   * @effects member_grade_index_screen_12
   */
  it('@scenario 창의 [적용] 사건이 새 규칙은 끝에 붙이고 기존 규칙은 그 자리를 바꾼다', () => {
    const a = { name: { ko: 'A' }, discount_value: 5 };
    expect(apply([], { index: -1, rule: a })).toEqual([a]);
    expect(apply([a], { index: 0, rule: { discount_value: 7 } })).toEqual([{ name: { ko: 'A' }, discount_value: 7 }]);
    const twenty = Array.from({ length: 20 }, (_, i) => ({ name: { ko: `r${i}` } }));
    expect(apply(twenty, { index: -1, rule: a })).toHaveLength(20);
  });

  /**
   * @scenario case=member_grade_index_screen_13
   *
   * @effects member_grade_index_screen_13
   */
  it('@scenario [저장] 은 추가면 POST, 수정이면 PUT 이고 규칙 순서를 sort_order 로 싣는다', () => {
    const api = findFirst(discountFormSave(formLayout), (n) => n.handler === 'apiCall');
    expect(evalExpr(api.params.method, { route: { id: 3 } })).toBe('PUT');
    expect(evalExpr(api.params.method, { route: {} })).toBe('POST');
    const body = evalExpr(api.params.body, {
      _local: { form: { name: { ko: '골드' }, discount_rules: [{ _key: 'x', name: { ko: 'A' } }, { name: { ko: 'B' } }] } },
    });
    expect(body.discount_rules).toEqual([
      { name: { ko: 'A' }, sort_order: 0 },
      { name: { ko: 'B' }, sort_order: 1 },
    ]);
  });

  /**
   * @scenario case=member_grade_index_screen_14
   *
   * @effects member_grade_index_screen_14
   */
  it('추가 진입은 가장 높은 rank + 1 로 순위를 채운다', () => {
    const ds = (formLayout as any).data_sources.find((d: any) => d.id === 'memberGradeList');
    const set = findFirst(ds, (n) => n.handler === 'setState');
    expect(evalExpr(set.params['form.rank'], { response: { data: { data: grades } } })).toBe(10);
  });

  /**
   * 등급 목록(blocking)이 init 보다 먼저 도착하면 목록 성공 처리가 채운 순위를 init 의 작업본 기본값이 null 로 덮었다 —
   * 추가 화면 [저장]이 늘 422(순위 필수)였다. init 도 같은 식으로 채우고, 목록이 아직 없을 때만 null 이다.
   *
   * @scenario case=member_grade_form_rank_init_order
   *
   * @effects member_grade_form_rank_survives_init
   */
  it('추가 진입 init 은 이미 받은 등급 목록으로 순위를 채우고, 목록 전이면 null 로 남겨 성공 처리에 맡긴다', () => {
    const init = (formLayout as any).init_actions.find((a: any) => a.handler === 'setState' && a.params?.form?.badge_color);
    const rank = init.params.form.rank;
    expect(evalExpr(rank, { memberGradeList: { data: { data: grades } } })).toBe(10);
    expect(evalExpr(rank, { memberGradeList: undefined })).toBeNull();
  });
});

describe('회원 목록·상세 확장과 대시보드 카드', () => {
  /**
   * @scenario case=member_grade_index_screen_15
   *
   * @effects member_grade_index_screen_15
   */
  it('@scenario 등급 칩은 grade_ids 묶음에 넣고 뺀다 @effects ext_filters sirsoft-ecommerce.grade_ids', () => {
    const chip = findFirst(filterExt, (n) => n.name === 'Button' && typeof n.iteration === 'object');
    const act = findFirst(chip, (n) => n.handler === 'sirsoft-ecommerce.setUserFilterExt');
    expect(act.params.key).toBe('sirsoft-ecommerce.grade_ids');
    const next = (current: string[], id: number) => evalExpr(act.params.value, { _local: { userFilterExtraQuery: current }, g: { id } });
    expect(next([], 3)).toBe('3');
    expect(next(['sirsoft-ecommerce.grade_ids=3,5'], 5)).toBe('3');
    expect(next(['sirsoft-ecommerce.grade_ids=3'], 7)).toBe('3,7');
  });

  /**
   * @scenario case=member_grade_index_screen_16
   *
   * @effects member_grade_index_screen_16
   */
  it('회원 목록에 등급 열과 열 선택기 항목을 함께 얹는다', () => {
    const json = JSON.stringify(columnExt);
    expect(json).toContain('"target_id":"users_data_grid"');
    expect(json).toContain('"target_id":"column_selector"');
    expect(json).toContain('ecommerce_grade');
  });

  /**
   * @scenario case=member_grade_index_screen_17
   *
   * @effects member_grade_index_screen_17
   */
  it('회원 상세 등급 탭은 탭 id 와 본문 id 가 같다', () => {
    const json = JSON.stringify(userTabExt);
    expect(json).toContain('"id":"ext_member_grade"');
    expect(findFirst(userTabExt, (n) => n.id === 'ext_member_grade_content')?.props?.id).toBe('ext_member_grade');
  });

  /**
   * @scenario case=member_grade_index_screen_18
   *
   * @effects member_grade_index_screen_18
   */
  it('@scenario 대시보드 회원 등급 카드는 등급 조회 권한이 없으면 그리지 않고, 화면 진입 때 등급을 부른다', () => {
    const card = byId(dashboardExt, 'member_grades_card');
    // 권한은 서버가 거르는 <permissions> 로 건다 — current_user 식이면 편집기(샘플 관리자)에서 카드가 사라진다
    expect(card.permissions).toEqual(['sirsoft-ecommerce.member-grades.read']);
    expect(card.if).toBeUndefined();
    const ds = (dashboardExt as any).data_sources.find((d: any) => d.id === 'commerce_member_grades');
    // 데이터소스 조건은 화면 진입 때 한 번만 고른다 — 그때는 current_user 응답이 아직 없다. 권한을 조건으로 걸면
    // 권한이 있어도 부르지 않아 카드가 흐린 채 멈춘다. 권한이 없는 관리자의 403 은 삼킨다
    expect(ds.if === undefined || evalExpr(ds.if, { _global: {} }) === true).toBe(true);
    expect(ds.errorHandling['403']).toEqual({ handler: 'suppress' });
    const pending = byId(dashboardExt, 'member_grades_card_pending');
    expect(evalExpr(pending.if, { _global: {}, commerce_member_grades: { data: { pending_count: 0 } } })).toBe(false);
    expect(evalExpr(pending.if, { _global: {}, commerce_member_grades: { data: { pending_count: 2 } } })).toBe(true);
  });
});

describe('다국어', () => {
  /**
   * @scenario case=member_grade_index_screen_19
   *
   * @effects member_grade_index_screen_19
   */
  it('ko·en 키 구조가 같고 라우트 제목 키가 있다', () => {
    const flat = (o: any, p = ''): string[] =>
      Object.entries(o).flatMap(([k, v]) => (v && typeof v === 'object' ? flat(v, `${p}${k}.`) : [`${p}${k}`]));
    // en 은 단수형(`_one`)을 더 가진다 — 번역 엔진이 count 가 1 일 때 고른다
    expect(flat(enLang).filter((k) => !k.endsWith('_one')).sort()).toEqual(flat(koLang).sort());
    expect((koLang as any).title).toBe('회원등급');
    expect((koLang as any).form.title_create).toBeTruthy();
    expect((koLang as any).form.title_edit).toBeTruthy();
  });
});

describe('회원등급 레이아웃 식 — 엔진 평가기', () => {
  /**
   * @scenario case=member_grade_layouts_parse_with_engine
   *
   * @effects member_grade_layouts_parse_with_engine
   */
  it('목록·폼·창·확장 조각의 모든 식이 엔진 평가기로 파싱된다', () => {
    const bad: string[] = [];
    const visit = (v: unknown): void => {
      if (typeof v === 'string') {
        for (const m of v.matchAll(/\{\{([\s\S]*?)\}\}(?!\})/g)) {
          // 끝의 `| number` 같은 표시 필터는 바인딩 엔진이 식 밖에서 처리한다 — 식 본문만 잰다
          const expr = m[1].replace(/^\s*raw:/, '').replace(/\s\|\s*[a-zA-Z]+(?::[^|]*)?\s*$/, '');
          try {
            parseToAstCached(expr);
          } catch {
            bad.push(m[1].slice(0, 80));
          }
        }
      } else if (Array.isArray(v)) v.forEach(visit);
      else if (v && typeof v === 'object') Object.values(v).forEach(visit);
    };
    [indexLayout, tabGrades, tabPending, modalEvaluate, modalAssign, modalDecision, modalDelete, modalMembers, formLayout, cardRules, filterExt, columnExt, userTabExt, dashboardExt].forEach(visit);
    expect(bad).toEqual([]);
  });
});

describe('회원 상세 등급 탭 — 이력 날짜', () => {
  /**
   * @scenario case=member_grade_index_screen_20
   *
   * @effects member_grade_index_screen_20
   */
  it('@scenario 이력 날짜는 서버가 사용자 시간대로 만든 created_at_formatted 를 그린다(UTC 원본을 자르지 않는다)', () => {
    const json = JSON.stringify(userTabExt);
    expect(json).toContain('h.created_at_formatted');
    expect(json).not.toMatch(/h\.created_at \?\?/);
  });
});

describe('등급 상시할인 정액 단위 표기', () => {
  /**
   * @scenario case=member_grade_index_screen_22
   *
   * @effects member_grade_index_screen_22
   */
  it('@scenario 정액은 1개당 금액 × 수량이라 방식 선택과 규칙 표 문구가 ko·en 모두 「1개당」을 보인다', () => {
    expect((koLang as any).rule.type_fixed).toContain('1개당');
    expect((koLang as any).form.rule_fixed).toContain('1개당');
    expect((enLang as any).rule.type_fixed).toContain('per item');
    expect((enLang as any).form.rule_fixed).toContain('per item');
    // 규칙 표 칸은 정액 줄에 rule_fixed 문구를 쓴다
    expect(JSON.stringify(cardRules)).toContain('member_grade.form.rule_fixed');
  });

  /**
   * @scenario case=member_grade_index_screen_22b
   *
   * @effects member_grade_index_screen_22b
   */
  it('@scenario 등급 적립 정액은 주문상품 줄마다 붙으므로(S26) 방식 선택이 ko·en·ja 모두 「주문당」이 아니라 주문상품마다라고 적는다', () => {
    const jaLang = JSON.parse(readFileSync(resolve(__dirname, '../../../../../../..', 'lang-packs/_bundled/g7-module-sirsoft-ecommerce-ja/frontend/partial/admin/member_grade.json'), 'utf8'));
    expect((koLang as any).form.earn_bonus_options.fixed).toContain('주문상품마다');
    expect((enLang as any).form.earn_bonus_options.fixed).toContain('per order item');
    expect(jaLang.form.earn_bonus_options.fixed).toContain('注文商品ごと');
  });
});

describe('등급별 회원 창', () => {
  /**
   * @scenario case=member_grade_index_screen_23
   *
   * @effects member_grade_index_screen_23
   */
  it('@scenario 회원 수를 누르면 조회 조건·권한·등급 선택지를 담고 다시 받은 뒤 창을 띄운다(아래 인라인 표는 없다) @effects openModal member_grade_members_modal', () => {
    // 인라인 패널은 걷어냈다 — 등급 탭에 회원 표가 남아 있으면 창과 표가 둘 다 뜬다
    expect(byId(tabGrades, 'grade_members_section')).toBeNull();
    expect(byId(tabGrades, 'grade_members_datagrid')).toBeNull();
    expect(JSON.stringify(indexLayout.modals)).toContain('_modal_members.json');

    const seq = actionsOf(findFirst(tabGrades, (n) => String(n.id ?? '').startsWith('open_members_button')))[0];
    const steps = seq.actions;
    expect(steps.map((a: any) => a.handler)).toEqual(['setState', 'refetchDataSource', 'openModal']);
    expect(steps[1].params.dataSourceId).toBe('memberGradeMembers');
    expect(steps[2].target).toBe('member_grade_members_modal');
    expect(byId(modalMembers, 'member_grade_members_modal')?.name).toBe('Modal');

    const rows = [{ id: 3, localized_name: '골드', is_invite_only: false }, { id: 9, localized_name: 'VIP', is_invite_only: true }];
    const query = evalExpr(steps[0].params.memberGradeMembersQuery, {
      row: { id: 3, localized_name: '골드', member_count: 4 },
      _computed: { canAssignGrade: true, canExport: false, gradeRows: rows },
    });
    expect(query).toEqual({
      grade_id: 3, grade_name: '골드', member_count: 4, search: '', page: 1, can_assign: true, can_export: false,
      grades: [{ id: 3, name: '골드', is_invite_only: false }, { id: 9, name: 'VIP', is_invite_only: true }],
    });
    // 열 때마다 앞 등급의 선택·검색어를 비운다
    expect(steps[0].params.memberGradeMembersSelectedIds).toEqual([]);
    expect(steps[0].params.memberGradeMembersKeyword).toBe('');
  });

  /**
   * @scenario case=member_grade_index_screen_24
   *
   * @effects member_grade_index_screen_24
   */
  it('@scenario 창은 화면 _local·_computed 를 읽지 않고 _global 선택으로 [등급 변경]을 켜며, 변경 창 기본 등급은 열린 등급이 아니다', () => {
    const json = JSON.stringify(modalMembers);
    expect(json).not.toMatch(/_local\.|_computed\./);

    const assign = byId(modalMembers, 'assign_grade_button');
    const grades = [{ id: 3, name: '골드', is_invite_only: false }, { id: 2, name: '실버', is_invite_only: false }];
    const ctx = (selected: number[], canAssign = true) => ({ _global: { memberGradeMembersSelectedIds: selected, memberGradeMembersQuery: { grade_id: 3, can_assign: canAssign, grades } } });
    expect(evalExpr(assign.props.disabled, ctx([]))).toBe(true);
    expect(evalExpr(assign.props.disabled, ctx([11, 12]))).toBe(false);
    expect(evalExpr(assign.props.disabled, ctx([11], false))).toBe(true);

    const work = evalExpr(actionsOf(assign)[0].actions[0].params.memberGradeAssign, ctx([11, 12]));
    expect(work.user_ids).toEqual([11, 12]);
    expect(work.grade_id).toBe(2);

    // 표의 선택은 전역에 담기고, 등급 변경 창이 끝나면(사건) 비운다
    const grid = byId(modalMembers, 'grade_members_datagrid');
    expect(grid.props.selectedIds).toContain('_global.memberGradeMembersSelectedIds');
    expect(json).toContain('sirsoft-ecommerce:member-grade-assigned');
    // 내보내기는 열 때 담은 권한을 따른다
    expect(byId(modalMembers, 'export_members_button').if).toContain('can_export');
  });
});

describe('등급 폼 — 상시할인 규칙 창', () => {
  const start = (rule: Json = {}): RunState => ({
    local: {},
    global: { memberGradeRule: { index: 1, error: null, rule: { id: 7, name: { ko: '골드 할인' }, discount_type: 'rate', discount_value: 10, max_discount_amount: null, conditions: { target: { product_ids: [5] }, weekdays: [1, 2], min_amount: 10000 }, ...rule } } },
  });
  const input = (value: unknown, extra: Json = {}) => ({ ...helpers(), ...extra, $event: { target: { value, checked: value } } });
  /** 이 창의 입력칸은 라벨 연결용 id 를 속성(props.id)에 둔다 */
  const field = (id: string): Json => findAll(modalRule, (n) => n.props?.id === id)[0];
  const apply = (s: RunState) => run(actionsFor(byId(modalRule, 'member_grade_rule_apply'), 'click'), s, helpers());

  /**
   * @scenario case=member_grade_discount_rule_modal
   *
   * @effects member_grade_discount_rule_modal
   */
  it('방식·값·최대 할인액이 작업본을 고치고, 정율일 때만 값 칸에 100 상한이 있다', () => {
    const s = start();
    const value = field('mg_rule_value');
    expect(ev(value.props.max, { _global: s.global })).toBe(100);
    run(actionsFor(field('mg_rule_type'), 'change'), s, input('fixed'));
    expect(ev(value.props.max, { _global: s.global })).toBeUndefined();
    run(actionsFor(value, 'input'), s, input('2500'));
    run(actionsFor(field('mg_rule_max'), 'input'), s, input('5000'));
    expect(s.global.memberGradeRule.rule).toMatchObject({ id: 7, discount_type: 'fixed', discount_value: 2500, max_discount_amount: 5000 });
    run(actionsFor(field('mg_rule_max'), 'input'), s, input(''));
    expect(s.global.memberGradeRule.rule.max_discount_amount).toBeNull();
  });

  /**
   * @scenario case=member_grade_discount_rule_modal
   *
   * @effects member_grade_discount_rule_modal
   */
  it('조건은 이 창이 아는 키만 바꾸고 나머지(대상 상품·요일)는 남긴다', () => {
    const s = start();
    const cond = findAll(modalRule, (n) => !!n.iteration && JSON.stringify(n.iteration).includes('max_discount_per_member_month'))[0];
    const condInput = findAll(cond, (n) => n.name === 'Input')[0];
    run(actionsFor(condInput, 'input'), s, input('3', { ck: 'min_quantity' }));
    run(actionsFor(condInput, 'input'), s, input('', { ck: 'min_amount' }));
    expect(s.global.memberGradeRule.rule.conditions).toEqual({ target: { product_ids: [5] }, weekdays: [1, 2], min_amount: null, min_quantity: 3 });
  });

  /**
   * @scenario case=member_grade_discount_rule_modal
   *
   * @effects member_grade_discount_rule_modal
   */
  it('[적용] 은 이름이 없거나 값이 비었거나 정율이 100 을 넘으면 오류를 보이고 창을 닫지 않는다', () => {
    for (const bad of [{ name: { ko: '  ' } }, { discount_value: '' }, { discount_value: -1 }, { discount_value: 101 }]) {
      const s = start(bad);
      const log = apply(s);
      expect(log.events).toEqual([]);
      expect(log.modals).toEqual([]);
      expect(s.global.memberGradeRule.error).toContain('rule.invalid');
    }
  });

  /**
   * @scenario case=member_grade_discount_rule_modal
   *
   * @effects member_grade_discount_rule_modal
   */
  it('[적용] 이 되면 폼에 규칙을 돌려주고 닫는다 — 정액은 100 을 넘어도 되고 최대 할인액 0 은 무제한(null)이다', () => {
    const s = start({ discount_type: 'fixed', discount_value: 2500, max_discount_amount: 0 });
    const log = apply(s);
    expect(log.events).toHaveLength(1);
    expect(log.events[0].event).toBe('sirsoft-ecommerce:member-grade-rule-save');
    expect(log.events[0].data).toMatchObject({ index: 1, rule: { id: 7, discount_type: 'fixed', discount_value: 2500, max_discount_amount: null, conditions: { target: { product_ids: [5] }, weekdays: [1, 2], min_amount: 10000 } } });
    expect(log.modals.map((m) => m.op)).toEqual(['close']);
    expect(s.global.memberGradeRule).toBeNull();
  });
});

describe('회원등급 현황 탭 — 집계 시각', () => {
    /**
     * 집계 시각은 서버가 보는 관리자 시간대로 만든 표기를 그대로 보인다. ISO(UTC)를 잘라 보이면 「09:32 기준」처럼 9시간 이르게 떴다.
     * @scenario case=grade_stats_generated_at_user_timezone
     * @effects grade_stats_generated_at_formatted_in_user_timezone
     */
    it('member_grade_index_screen_stats_generated_at_uses_server_formatted', () => {
        const text = JSON.stringify(tabStats);
        expect(text).toContain('generated_at_formatted');
        expect(text).not.toMatch(/generated_at\)\.replace\('T'/);
    });
});

