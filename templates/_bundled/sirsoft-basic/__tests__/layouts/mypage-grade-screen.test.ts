/**
 * @file mypage-grade-screen.test.ts
 * @description 마이페이지 「내 등급」 화면 본문 — 배지 카드·다음 등급까지(진행 막대 2개)·다음 산정일·강등 예상·승인제 안내·고정·전체 등급표(처음 접힘)·등급 이력([더 보기] 10건씩)
 *
 * 식은 실제 앱과 같은 식 엔진(DataBindingEngine)으로 계산한다 — 굽기 산출(layouts/mypage/grade.json)의 조건식·바인딩을 그대로 읽는다.
 *  - 계획 5-8: 배지 카드(등급 · 혜택 안내문) / 다음 등급까지(다음 등급 없으면 막대 없음, 아니면 금액·횟수 진행 막대 2개)
 *    / 다음 산정일 · 강등 예상(있을 때만) / 전체 등급표(등급 · 조건 · 혜택) / 등급 이력(날짜 · 변경 · 사유 유형).
 *  - 계획 V10: 「전체 등급 보기」 처음 접힘, 이력 [더 보기] 10건씩, 승인제 다음 등급이면 「관리자 확인 뒤 바뀌어요」.
 *  - 계획 4-B-10: 응답의 locked(고정)·demotion_forecast{grade, date}|null·progress{next_grade, remaining_amount, remaining_count}.
 */

import { describe, it, expect } from 'vitest';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';

import gradeLayout from '../../layouts/mypage/grade.json';

type Node = Record<string, any>;

const engine = new DataBindingEngine();

/** 식({{ }}) 하나를 식 엔진으로 계산한다 */
function evaluate(expression: string, context: Record<string, unknown>): any {
  expect(expression.startsWith('{{') && expression.endsWith('}}')).toBe(true);
  return engine.evaluateExpression(expression.slice(2, -2).replace(/^raw:/, ''), context);
}

/** 글 안의 바인딩을 모두 치환한다(앱이 text 를 그리는 방식과 같다) */
function render(template: string, context: Record<string, unknown>): string {
  // 번역 면제 표시(U+FDD0·FDD1)는 화면에 그릴 때 벗겨진다
  return engine.resolveBindings(template, context, { skipCache: true } as any).replace(/[\uFDD0\uFDD1]/g, '');
}

/** 객체 나무 전체(액션 포함)에서 조건에 맞는 노드를 모두 찾는다 */
function findAll(node: any, predicate: (n: any) => boolean, out: any[] = []): any[] {
  if (node == null || typeof node !== 'object') return out;
  if (!Array.isArray(node) && predicate(node)) out.push(node);
  for (const value of Object.values(node)) findAll(value, predicate, out);
  return out;
}

const findOne = (root: any, predicate: (n: any) => boolean) => findAll(root, predicate)[0];
const byId = (root: any, id: string) => findOne(root, (n) => n.id === id);
const byText = (root: any, text: string) => findOne(root, (n) => typeof n.text === 'string' && n.text.startsWith(text));

const layout = gradeLayout as Node;

/** 골드 회원 — 다음 등급 VIP 까지 금액 120,000원 · 1회 남음(계획 5-8 예시) */
const gold = (over: Record<string, unknown> = {}) => ({
  grade: { id: 3, name: '골드', badge_color: '#D97706', benefit_text: '골드 회원은 B1 브랜드 5% 할인' },
  locked: false,
  next_evaluation_date: '2027-01-01',
  demotion_forecast: null,
  metrics: { purchase_amount: 80000, purchase_amount_formatted: '80,000원', order_count: 2, period_from: '2026-01-01', period_to: '2026-12-31' },
  progress: {
    next_grade: { id: 4, name: 'VIP' },
    remaining_amount: 120000,
    remaining_amount_formatted: '120,000원',
    target_amount_formatted: '200,000원',
    remaining_count: 1,
    requires_approval: false,
  },
  grades: [
    { id: 1, name: '일반', badge_color: '#6B7280', conditions: {}, condition_logic: 'and', benefit_text: null },
    { id: 2, name: '실버', badge_color: '#9CA3AF', conditions: { purchase_amount: { enabled: true, min: 30000 } }, purchase_amount_min_formatted: '30,000원', condition_logic: 'and', benefit_text: null },
    {
      id: 3,
      name: '골드',
      badge_color: '#D97706',
      conditions: { purchase_amount: { enabled: true, min: 100000 }, order_count: { enabled: true, min: 3 }, review_count: { enabled: false, min: 9 } },
      purchase_amount_min_formatted: '100,000원',
      condition_logic: 'or',
      benefit_text: '골드 회원은 B1 브랜드 5% 할인',
      shipping_benefit_type: 'free',
    },
  ],
  ...over,
});

const emptyHistory = { data: { data: [], next_page_url: null } };
const ctx = (data: unknown, local: Record<string, unknown> = {}, history: unknown = emptyHistory) => ({
  memberGrade: data === undefined ? undefined : { data },
  memberGradeHistory: history,
  _local: { ...(layout.initLocal ?? {}), ...local },
});

describe('마이페이지 내 등급 — 배지 카드·다음 산정일', () => {
  const card = byId(layout, 'my_grade_card');
  const badge = findOne(card, (n) => n.props?.['data-testid'] === 'my-grade-badge');
  const chips = findOne(card, (n) => n.props?.['data-testid'] === 'my-grade-benefit-chips');
  const benefit = byText(card, '{{memberGrade?.data?.grade?.benefit_text}}');
  const nextEval = byText(card, '$t:mypage.grade.next_evaluation');

  /**
   * @scenario case=mypage_grade_screen_01
   *
   * @effects mypage_grade_screen_01
   */
  it('배지 카드는 지금 등급 이름·배지 색·혜택 안내문을, 옆에 다음 산정일을 보인다', () => {
    const emblem = findOne(badge, (n) => n.name === 'GradeEmblem');
    expect(evaluate(emblem.props.name, ctx(gold()))).toBe('골드');
    expect(evaluate(emblem.props.color, ctx(gold()))).toBe('#D97706');
    expect(emblem.props.size).toBe('xl');
    // 이름은 배지 옆 글자로 따로 둔다
    expect(render(findOne(card, (n) => n.props?.['data-testid'] === 'my-grade-name').text, ctx(gold()))).toBe('골드');

    expect(evaluate(benefit.if, ctx(gold()))).toBe(true);
    expect(render(benefit.text, ctx(gold()))).toBe('골드 회원은 B1 브랜드 5% 할인');
    expect(evaluate(benefit.if, ctx(gold({ grade: { id: 3, name: '골드', benefit_text: null } })))).toBe(false);

    // 안내문이 있으면 같은 혜택을 칩으로 되풀이하지 않는다
    expect(evaluate(chips.if, ctx(gold()))).toBe(false);
    expect(evaluate(chips.if, ctx(gold({ grade: { id: 3, name: '골드', benefit_text: null } })))).toBe(true);

    expect(evaluate(nextEval.if, ctx(gold()))).toBe(true);
    expect(render(nextEval.text, ctx(gold()))).toBe('$t:mypage.grade.next_evaluation|date=2027-01-01');
    expect(evaluate(nextEval.if, ctx(gold({ next_evaluation_date: null })))).toBe(false);
  });
});

describe('마이페이지 내 등급 — 다음 등급까지', () => {
  const box = byId(layout, 'my_grade_progress');
  const lockedNotice = byText(box, '$t:mypage.grade.locked_notice');
  const topGrade = byText(box, '$t:mypage.grade.top_grade');
  const progressBody = findOne(box, (n) => n.if === '{{!memberGrade?.data?.locked && !!memberGrade?.data?.progress}}');
  const title = byText(box, '$t:mypage.grade.until_next');
  const amountRow = findOne(box, (n) => typeof n.if === 'string' && n.if.startsWith('{{memberGrade?.data?.progress?.remaining_amount !== null'));
  const countRow = findOne(box, (n) => typeof n.if === 'string' && n.if.startsWith('{{memberGrade?.data?.progress?.remaining_count !== null'));
  const amountText = byText(box, '$t:mypage.grade.amount_progress');
  const countText = byText(box, '$t:mypage.grade.count_progress');
  const bars = findAll(box, (n) => n.props?.role === 'progressbar');
  const approval = byId(layout, 'my_grade_next_approval');

  /**
   * @scenario case=mypage_grade_screen_02
   *
   * @effects mypage_grade_screen_02
   */
  it('다음 등급이 있으면 「○○ 등급까지」 와 금액·횟수 진행 막대 2개가 남은 값을 보인다', () => {
    expect(evaluate(box.if, ctx(gold()))).toBe(true);
    expect(evaluate(box.if, ctx(undefined))).toBe(false);
    expect(evaluate(progressBody.if, ctx(gold()))).toBe(true);
    expect(render(title.text, ctx(gold()))).toBe('$t:mypage.grade.until_next|grade=VIP');

    expect(evaluate(amountRow.if, ctx(gold()))).toBe(true);
    expect(evaluate(countRow.if, ctx(gold()))).toBe(true);
    expect(render(amountText.text, ctx(gold()))).toBe('$t:mypage.grade.amount_progress|current=80,000원|target=200,000원|remaining=120,000원');
    expect(render(countText.text, ctx(gold()))).toBe('$t:mypage.grade.count_progress|current=2|target=3|remaining=1');
    // 조건을 이미 넘었으면 목표는 실적이 아니라 조건 값이다 (7.2.3 실측 X2-D13)
    const over = gold({ progress: { ...gold().progress, remaining_count: 0, target_count: 1 } });
    expect(render(countText.text, ctx(over))).toBe('$t:mypage.grade.count_progress|current=2|target=1|remaining=0');

    // 진행 막대 2개 — 금액 80,000/200,000 = 40%, 횟수 2/3 = 67%
    expect(bars).toHaveLength(2);
    expect(bars.map((b) => b.props['aria-label'])).toEqual(['$t:mypage.grade.purchase_amount', '$t:mypage.grade.order_count']);
    expect(evaluate(bars[0].props['aria-valuenow'], ctx(gold()))).toBe(40);
    expect(evaluate(bars[1].props['aria-valuenow'], ctx(gold()))).toBe(67);
  });

  /**
   * @scenario case=mypage_grade_screen_02
   *
   * @effects mypage_grade_screen_02
   */
  it('조건이 꺼진 항목(남은 값 null)은 그 막대 줄을 그리지 않는다', () => {
    const amountOnly = gold({ progress: { ...gold().progress, remaining_count: null } });
    expect(evaluate(amountRow.if, ctx(amountOnly))).toBe(true);
    expect(evaluate(countRow.if, ctx(amountOnly))).toBe(false);
    const countOnly = gold({ progress: { ...gold().progress, remaining_amount: null } });
    expect(evaluate(amountRow.if, ctx(countOnly))).toBe(false);
    expect(evaluate(countRow.if, ctx(countOnly))).toBe(true);
  });

  /**
   * @scenario case=mypage_grade_screen_03
   *
   * @effects mypage_grade_screen_03
   */
  it('다음 등급이 없으면(progress null — 위가 초대 전용뿐) 막대 대신 「가장 높은 등급」 안내만 보인다', () => {
    const top = gold({ progress: null });
    expect(evaluate(box.if, ctx(top))).toBe(true);
    expect(evaluate(topGrade.if, ctx(top))).toBe(true);
    expect(evaluate(progressBody.if, ctx(top))).toBe(false);
    expect(evaluate(lockedNotice.if, ctx(top))).toBeFalsy();
    // 다음 등급이 있으면 안내가 없다
    expect(evaluate(topGrade.if, ctx(gold()))).toBe(false);
  });

  /**
   * @scenario case=mypage_grade_screen_04
   *
   * @effects mypage_grade_screen_04
   */
  it('고정(locked) 회원은 다음 등급까지 대신 고정 안내를 보이고, 배지 옆에 「등급 고정」 을 붙인다', () => {
    const lockedBadge = findOne(byId(layout, 'my_grade_card'), (n) => n.if === '{{memberGrade?.data?.locked}}');
    expect(findOne(lockedBadge, (n) => n.text === '$t:mypage.grade.locked_badge')).toBeTruthy();
    expect(evaluate(lockedBadge.if, ctx(gold({ locked: true })))).toBe(true);
    expect(evaluate(lockedBadge.if, ctx(gold()))).toBe(false);

    expect(evaluate(lockedNotice.if, ctx(gold({ locked: true })))).toBe(true);
    expect(evaluate(lockedNotice.if, ctx(gold()))).toBe(false);
    expect(evaluate(progressBody.if, ctx(gold({ locked: true })))).toBe(false);
    expect(evaluate(topGrade.if, ctx(gold({ locked: true, progress: null })))).toBe(false);
  });

  /**
   * @scenario case=mypage_grade_screen_05
   *
   * @effects mypage_grade_screen_05
   */
  it('다음 등급이 승인제면 「관리자 확인 뒤 바뀌어요」 를 보이고, 자동 전환이면 보이지 않는다', () => {
    expect(findOne(approval, (n) => n.text === '$t:mypage.grade.approval_note')).toBeTruthy();
    expect(evaluate(approval.if, ctx(gold({ progress: { ...gold().progress, requires_approval: true } })))).toBe(true);
    expect(evaluate(approval.if, ctx(gold()))).toBe(false);
    expect(evaluate(approval.if, ctx(gold({ progress: { ...gold().progress, requires_approval: undefined } })))).toBe(false);
  });
});

describe('마이페이지 내 등급 — 강등 예상', () => {
  const box = byId(layout, 'my_grade_demotion');
  const text = byText(box, '$t:mypage.grade.demotion_forecast');
  const approval = byId(layout, 'my_grade_demotion_approval');
  const forecast = { grade: { id: 2, name: '실버' }, date: '2027-01-01', requires_approval: false };

  /**
   * @scenario case=mypage_grade_screen_06
   *
   * @effects mypage_grade_screen_06
   */
  it('강등 예상이 있을 때만 「지금 실적이면 {date} 산정에서 {grade} 로 바뀔 수 있어요」 를 보인다', () => {
    expect(evaluate(box.if, ctx(gold({ demotion_forecast: forecast })))).toBe(true);
    expect(render(text.text, ctx(gold({ demotion_forecast: forecast })))).toBe('$t:mypage.grade.demotion_forecast|date=2027-01-01|grade=실버');
    expect(evaluate(box.if, ctx(gold()))).toBe(false);
    expect(evaluate(box.if, ctx(gold({ demotion_forecast: undefined })))).toBe(false);

    // 강등도 승인제면 같은 안내를 덧붙인다
    expect(approval.text).toBe('$t:mypage.grade.approval_note');
    expect(evaluate(approval.if, ctx(gold({ demotion_forecast: { ...forecast, requires_approval: true } })))).toBe(true);
    expect(evaluate(approval.if, ctx(gold({ demotion_forecast: forecast })))).toBe(false);
  });
});

describe('마이페이지 내 등급 — 단계 줄', () => {
  const steps = byId(layout, 'my_grade_steps');
  const item = findOne(steps, (n) => n.name === 'Li' && n.iteration);
  const grades = [
    { id: 9, name: 'VIP', rank: 3 },
    { id: 3, name: '골드', rank: 2 },
    { id: 1, name: '일반', rank: 1 },
  ];
  const withSteps = (data: Record<string, unknown>) => {
    const base = ctx(data);
    const _computed: Record<string, unknown> = {};
    for (const key of ['gradeSteps', 'myGradeStage']) _computed[key] = evaluate((layout as any).computed[key], base);

    return { ...base, _computed };
  };

  /**
   * @scenario case=mypage_grade_screen_11
   *
   * @effects mypage_grade_screen_11
   */
  it('응답 순서와 관계없이 낮은 등급부터 단계를 세고, 배지 크기는 모두 같고 내 등급만 테두리로 가르며, 등급이 하나뿐이면 줄을 그리지 않는다', () => {
    const c = withSteps(gold({ grades }));
    expect((evaluate(item.iteration.source, c) as any[]).map((g) => g.name)).toEqual(['일반', '골드', 'VIP']);
    expect((c._computed as any).myGradeStage).toBe(2);
    expect(evaluate(steps.if, c)).toBe(true);
    expect(evaluate(steps.if, withSteps(gold({ grades: [grades[2]] })))).toBe(false);

    const emblem = findOne(item, (n) => n.name === 'GradeEmblem');
    expect(emblem.props.size).toBe('md');
    const wrap = findOne(item, (n) => n.props?.['data-testid'] === 'grade-step-badge');
    const rings = [grades[2], grades[1], grades[0]].map((stepGrade) => String(evaluate(wrap.props.className, { ...c, stepGrade })).includes('ring-2'));
    expect(rings).toEqual([false, true, false]);
    // 좁은 화면은 세로로 늘어놓는다 — 옆으로 밀어야 내 등급이 보이는 일이 없다
    const list = findOne(steps, (n) => n.name === 'Ul');
    expect(list.props.className).not.toContain('flex-col');
    expect(list.responsive.mobile.classMerge).toContain('flex-col');
    expect(JSON.stringify(steps)).not.toMatch(/overflow-x-auto|min-w-max/);
    const stage = findOne(byId(layout, 'my_grade_card'), (n) => n.props?.['data-testid'] === 'my-grade-stage');
    expect(render(stage.text, c)).toBe('$t:mypage.grade.stage_of|n=2|total=3');
  });
});

describe('마이페이지 내 등급 — 전체 등급표', () => {
  const card = byId(layout, 'my_grade_table');
  const toggle = findOne(card, (n) => n.name === 'Button');
  const tableWrap = findOne(card, (n) => n.if === '{{!!_local.gradeTableOpen}}');
  const row = findOne(card, (n) => n.name === 'Tr' && n.iteration);
  const cells = row.children.filter((c: Node) => c.name === 'Td');
  const mine = findOne(row, (n) => n.text === '$t:mypage.grade.mine');

  /**
   * @scenario case=mypage_grade_screen_07
   *
   * @effects mypage_grade_screen_07
   */
  it('「전체 등급 보기」 는 처음 접혀 있고, 누르면 펼친다(등급 · 조건 · 혜택 3열)', () => {
    expect(evaluate(card.if, ctx(gold()))).toBe(true);
    expect(evaluate(card.if, ctx(gold({ grades: [] })))).toBe(false);
    expect(findOne(toggle, (n) => n.text === '$t:mypage.grade.all_grades')).toBeTruthy();

    // 처음 접힘 — initLocal.gradeTableOpen=false
    expect(layout.initLocal.gradeTableOpen).toBe(false);
    expect(evaluate(tableWrap.if, ctx(gold()))).toBe(false);
    expect(evaluate(toggle.props['aria-expanded'], ctx(gold()))).toBe(false);

    const click = actionsOf(toggle).find((a: Node) => a.type === 'click');
    expect(click.handler).toBe('setState');
    expect(click.params.target).toBe('local');
    expect(evaluate(click.params.gradeTableOpen, ctx(gold()))).toBe(true);
    expect(evaluate(click.params.gradeTableOpen, ctx(gold(), { gradeTableOpen: true }))).toBe(false);
    expect(evaluate(tableWrap.if, ctx(gold(), { gradeTableOpen: true }))).toBe(true);

    const heads = findAll(tableWrap, (n) => n.name === 'Th').map((n) => n.text);
    expect(heads).toEqual(['$t:mypage.grade.col_grade', '$t:mypage.grade.col_conditions', '$t:mypage.grade.col_benefits']);
  });

  /**
   * @scenario case=mypage_grade_screen_08
   *
   * @effects mypage_grade_screen_08
   */
  it('등급표 줄은 응답의 전체 등급을 돌며 켜진 조건만 묶음(그리고/또는)으로 잇고, 내 등급에 표시를 붙인다', () => {
    expect(row.iteration.item_var).toBe('gradeRow');
    expect(evaluate(row.iteration.source, ctx(gold()))).toHaveLength(3);

    const data = gold();
    const rowCtx = (g: Node) => ({ ...ctx(data), gradeRow: g });
    const [, silver, goldRow] = data.grades as Node[];
    // 조건 칸 — 켜진 항목만(꺼진 리뷰 조건 제외), or 묶음
    // (시험 환경의 $t 는 키를 그대로 돌려준다)
    expect(render(cells[1].text, rowCtx(goldRow))).toBe('mypage.grade.cond_purchase_amountmypage.grade.logic_ormypage.grade.cond_order_count');
    expect(render(cells[1].text, rowCtx({ ...goldRow, condition_logic: 'and' }))).toBe('mypage.grade.cond_purchase_amountmypage.grade.logic_andmypage.grade.cond_order_count');
    expect(render(cells[1].text, rowCtx(goldRow))).not.toContain('review_count');
    expect(render(cells[1].text, rowCtx(silver))).toContain('mypage.grade.cond_purchase_amount');
    // 조건 없는 가입 등급은 「-」
    expect(render(cells[1].text, rowCtx((data.grades as Node[])[0]))).toBe('-');
    // 혜택 칸 — 안내문이 있으면 그 글만(같은 혜택을 설정값으로 되풀이하지 않는다), 없으면 설정값으로 만든 문구
    expect(render(cells[2].text, rowCtx(goldRow))).toBe('골드 회원은 B1 브랜드 5% 할인');
    expect(render(cells[2].text, rowCtx({ ...goldRow, benefit_text: null }))).toBe('mypage.grade.shipping_free');
    expect(render(cells[2].text, rowCtx(silver))).toBe('-');
    // 등급 칸 — 단계(고정 폭) · 배지 · 이름(고정 폭) 순서라 줄마다 같은 자리에서 시작한다
    const [stageCell, emblemCell, nameCell] = cells[0].children[0].children;
    expect(stageCell.props.className).toMatch(/w-12 shrink-0/);
    expect(emblemCell).toMatchObject({ name: 'GradeEmblem', props: { size: 'md' } });
    expect(emblemCell.props.namePlacement).toBeUndefined();
    expect(nameCell.props.className).toMatch(/w-32 shrink-0/);
    expect(render(nameCell.children[0].text, rowCtx(goldRow))).toBe('골드');
    // 내 등급 표시
    expect(evaluate(mine.if, rowCtx(goldRow))).toBe(true);
    expect(evaluate(mine.if, rowCtx(silver))).toBe(false);
    expect(evaluate(mine.if, rowCtx({ id: 4, name: 'VIP', conditions: {} }))).toBe(false);
  });
});

describe('마이페이지 내 등급 — 등급 이력', () => {
  const section = byId(layout, 'my_grade_history');
  const list = findOne(section, (n) => n.name === 'Ul');
  const item = findOne(list, (n) => n.name === 'Li' && n.iteration);
  const [changeSpan, metaSpan] = item.children;
  const empty = byId(layout, 'my_grade_history_empty');
  const moreWrap = findOne(section, (n) => typeof n.if === 'string' && n.if.includes('next_page_url'));
  const more = byId(layout, 'my_grade_history_more');
  const historyDs = (layout.data_sources as Node[]).find((d) => d.id === 'memberGradeHistory')!;
  const firstPage = {
    data: {
      data: [
        { from_grade_name: { ko: '실버' }, to_grade_name: { ko: '골드' }, created_at: '2026-11-30T18:30:00.000000Z', created_date_formatted: '2026-12-01', reason_type: 'promoted' },
        { from_grade_name: null, to_grade_name: { ko: '일반' }, created_at: '2026-01-05T00:00:00.000000Z', created_date_formatted: '2026-01-05', reason_type: 'initial' },
      ],
      next_page_url: '/api/modules/sirsoft-ecommerce/user/member-grade/history?page=2',
    },
  };

  /**
   * @scenario case=mypage_grade_screen_09
   *
   * @effects mypage_grade_screen_09
   */
  it('이력 줄은 변경(이전 → 다음)·날짜·사유 유형을 보이고, 없으면 빈 안내를 보인다', () => {
    expect(evaluate(list.if, ctx(gold(), {}, firstPage))).toBe(true);
    expect(evaluate(item.iteration.source, ctx(gold(), {}, firstPage))).toHaveLength(2);
    const [promoted, initial] = firstPage.data.data;
    const rowCtx = (h: unknown) => ({ ...ctx(gold(), {}, firstPage), historyRow: h });
    expect(render(changeSpan.text, rowCtx(promoted))).toBe('실버 → 골드');
    expect(render(changeSpan.text, rowCtx(initial))).toBe('일반');
    expect(render(metaSpan.text, rowCtx(promoted))).toBe('2026-12-01 · mypage.grade.reason_promoted');
    expect(render(metaSpan.text, rowCtx(initial))).toBe('2026-01-05 · mypage.grade.reason_initial');

    expect(evaluate(empty.if, ctx(gold(), {}, firstPage))).toBe(false);
    expect(empty.text).toBe('$t:mypage.grade.history_empty');
    expect(evaluate(empty.if, ctx(gold()))).toBe(true);
    expect(evaluate(list.if, ctx(gold()))).toBe(false);
    // 아직 받지 않았으면(undefined) 빈 안내도 내지 않는다
    expect(evaluate(empty.if, { ...ctx(gold()), memberGradeHistory: undefined })).toBe(false);
  });

  /**
   * @scenario case=mypage_grade_screen_10
   *
   * @effects mypage_grade_screen_10
   */
  it('[더 보기] 는 다음 쪽이 있을 때만 보이고, 10건씩 다음 쪽을 받아 목록 뒤에 붙인다', () => {
    expect(historyDs.params).toEqual({ per_page: 10, page: 1 });
    expect(more.children[0].text).toBe('$t:mypage.grade.history_more');

    expect(evaluate(moreWrap.if, ctx(gold(), {}, firstPage))).toBe(true);
    expect(evaluate(moreWrap.if, ctx(gold(), {}, { data: { ...firstPage.data, next_page_url: null } }))).toBe(false);
    // 2쪽 이후는 받은 응답의 next_page_url 로 가른다
    expect(evaluate(moreWrap.if, ctx(gold(), { gradeHistoryPage: 2, gradeHistoryNextUrl: null }, firstPage))).toBe(false);
    expect(evaluate(moreWrap.if, ctx(gold(), { gradeHistoryPage: 2, gradeHistoryNextUrl: '/x?page=3' }, firstPage))).toBe(true);

    const click = actionsOf(more).find((a: Node) => a.type === 'click');
    const apiCall = findOne(click, (n) => n.handler === 'apiCall');
    expect(apiCall.auth_mode).toBe('required');
    expect(render(apiCall.target, ctx(gold(), {}, firstPage))).toBe('/api/modules/sirsoft-ecommerce/user/member-grade/history?per_page=10&page=2');
    expect(render(apiCall.target, ctx(gold(), { gradeHistoryPage: 2 }, firstPage))).toBe('/api/modules/sirsoft-ecommerce/user/member-grade/history?per_page=10&page=3');

    const done = apiCall.onSuccess;
    const extra = [{ to_grade_name: { ko: '실버' }, reason_type: 'demoted' }];
    const response = { data: { data: extra, current_page: 2, next_page_url: null } };
    expect(evaluate(done.params.gradeHistoryExtra, { ...ctx(gold(), {}, firstPage), response })).toEqual(extra);
    expect(evaluate(done.params.gradeHistoryPage, { ...ctx(gold(), {}, firstPage), response })).toBe(2);
    expect(evaluate(done.params.gradeHistoryNextUrl, { ...ctx(gold(), {}, firstPage), response })).toBeNull();
    // 붙인 줄이 첫 쪽 뒤에 이어진다
    expect(evaluate(item.iteration.source, ctx(gold(), { gradeHistoryExtra: extra }, firstPage))).toHaveLength(3);
  });

  /**
   * @scenario case=mypage_grade_shipping_threshold_note
   *
   * @effects threshold_shipping_benefit_scope_is_explained
   */
  it('금액 기준 무료배송은 조건부 무료배송 상품에만 듣는다는 안내를, 그런 등급이 있을 때만 적는다', () => {
    const note = findOne(gradeLayout, (n) => n.props?.['data-testid'] === 'my-grade-shipping-note');
    expect(note.text).toBe('$t:mypage.grade.shipping_threshold_note');
    const shown = (grade: Node | null, grades: Node[]) => evaluate(note.if, { memberGrade: { data: { grade, grades } } });
    expect(shown({ shipping_benefit_type: 'threshold' }, [])).toBe(true);
    // 내 등급에는 없어도 아래 등급표에 있으면 읽는 사람에게 필요하다
    expect(shown({ shipping_benefit_type: 'none' }, [{ shipping_benefit_type: 'threshold' }])).toBe(true);
    // 언제나 무료이거나 배송 혜택이 없으면 적지 않는다
    expect(shown({ shipping_benefit_type: 'free' }, [{ shipping_benefit_type: 'none' }])).toBe(false);
    expect(shown(null, [])).toBe(false);
  });
});
