/**
 * @file admin-member-summary.test.tsx
 * @description 회원 현황 — 대시보드 「회원 현황」 구획(요약 줄 · 가입/탈퇴 그래프 · 최근 가입 회원)과
 * 회원 목록 요약 줄 검증 
 *
 * 핵심 계약: 요약 칸의 숫자와 칸을 누른 뒤 목록이 같은 기간을 가리켜야 한다 — 그래서 칸의 링크는 화면에서
 * 날짜를 계산하지 않고 서버가 숫자와 함께 준 `periods` 를 그대로 필터 값으로 싣는다.
 */

import React from 'react';
import { describe, it, expect } from 'vitest';
import {
  createLayoutTest,
  createMockComponentRegistryWithBasics,
  screen,
} from '@core/template-engine/__tests__/utils/layoutTestUtils';
import adminDashboardLayout from '../../layouts/admin_dashboard.json';
import adminUserListLayout from '../../layouts/admin_user_list.json';
import adminKo from '../../lang/partial/ko/admin.json';

const TestIcon: React.FC<{ name?: string; className?: string }> = ({ name, className }) => (
  <span className={className} data-icon={name} />
);

const chartProps: Array<{ labels?: string[]; datasets?: Array<{ label: string; data: number[] }> }> = [];
const TestBarChart: React.FC<{ labels?: string[]; datasets?: Array<{ label: string; data: number[] }> }> = (props) => {
  chartProps.push(props);

  return <div data-testid="bar-chart" />;
};

function createRegistry() {
  const registry = createMockComponentRegistryWithBasics();
  registry.register('basic', 'Icon', TestIcon);
  registry.register('composite', 'BarChart', TestBarChart);

  return registry;
}

function findById(node: unknown, id: string): any {
  if (!node || typeof node !== 'object') {
    return undefined;
  }
  const value = node as { id?: string; [key: string]: unknown };
  if (value.id === id) {
    return value;
  }
  for (const child of Object.values(value)) {
    const items = Array.isArray(child) ? child : [child];
    for (const item of items) {
      const found = findById(item, id);
      if (found) {
        return found;
      }
    }
  }

  return undefined;
}

const PERIODS = {
  today: { start_date: '2026-11-28', end_date: '2026-11-28' },
  week: { start_date: '2026-11-23', end_date: '2026-11-28' },
  month: { start_date: '2026-11-01', end_date: '2026-11-28' },
};

const DASHBOARD_STATS = {
  data: {
    total_users: {
      count: 248,
      change_percent: 67.6,
      change_display: '+100',
      trend: 'up',
      today: 2,
      this_week: 48,
      this_month: 100,
      active_this_week: 12,
      periods: PERIODS,
    },
    installed_modules: { total: 0, active: 0 },
    active_plugins: { total: 0, active: 0 },
    installed_templates: { total: 0, active: 0 },
    language_packs: { total: 0, active: 0 },
    system_status: { label: '정상' },
  },
};

const USER_GRAPH = {
  data: {
    days: [
      { date: '2026-11-22', joined: 0, withdrawn: 0 },
      { date: '2026-11-23', joined: 0, withdrawn: 1 },
      { date: '2026-11-24', joined: 4, withdrawn: 0 },
      { date: '2026-11-25', joined: 18, withdrawn: 0 },
      { date: '2026-11-26', joined: 0, withdrawn: 0 },
      { date: '2026-11-27', joined: 26, withdrawn: 0 },
      { date: '2026-11-28', joined: 0, withdrawn: 0 },
    ],
    total_joined: 48,
    total_withdrawn: 1,
    joined_change: -5.9,
    withdrawn_change: null,
  },
};

function hrefOf(text: string): string | null {
  return screen.getByText(text).closest('a')?.getAttribute('href') ?? null;
}

describe('대시보드 회원 현황 구획', () => {
  // @scenario case=layout_contract
  // @effects member_section_gated_by_users_read
  it('구획 전체가 회원 조회 권한(core.users.read)으로 묶여 있다 — 목적지가 회원 목록이다', () => {
    const wrapper = findById(adminDashboardLayout, 'member_section_wrapper');
    expect(wrapper).toBeDefined();
    expect(wrapper.permissions).toEqual(['core.users.read']);
  });

  // @scenario case=layout_contract
  // @effects member_sources_suppress_403
  it('그래프·최근 가입 데이터소스는 권한 없는 403 을 삼킨다(토스트 금지)', () => {
    const sources = (adminDashboardLayout as any).data_sources as Array<any>;
    for (const id of ['dashboard_user_graph', 'dashboard_recent_users']) {
      const ds = sources.find((s) => s.id === id);
      expect(ds, id).toBeDefined();
      expect(JSON.stringify(ds.errorHandling ?? ds.error_handling ?? {})).toContain('403');
    }
    const recent = sources.find((s) => s.id === 'dashboard_recent_users');
    expect(recent.endpoint).toBe('/api/admin/users');
    expect(recent.params).toMatchObject({ sort_by: 'created_at', sort_order: 'desc', per_page: '5' });
  });

  // @scenario case=members_tab
  // @effects summary_links_carry_server_periods,graph_renders_join_withdraw_series
  it('요약 다섯 칸 · 그래프 합계/증감 · 최근 가입 회원을 그리고, 칸 링크는 서버 기간을 그대로 싣는다', async () => {
    chartProps.length = 0;
    const testUtils = createLayoutTest(adminDashboardLayout as any, {
      componentRegistry: createRegistry() as any,
      translations: { admin: adminKo },
      templateId: 'sirsoft-admin_basic',
      locale: 'ko',
    });
    testUtils.mockApi('dashboard_stats', { response: DASHBOARD_STATS });
    testUtils.mockApi('dashboard_user_graph', { response: USER_GRAPH });
    testUtils.mockApi('dashboard_recent_users', {
      response: {
        data: {
          data: [
            { uuid: 'u-1', name: '나보미', email: 'rcho@example.com', created_at: '2026-11-27' },
            { uuid: 'u-2', name: '정형철', email: null, created_at: '2026-11-26' },
          ],
        },
      },
    });

    await testUtils.render();

    expect(hrefOf('전체 248명')).toBe('/admin/users');
    expect(hrefOf('오늘 가입 2')).toBe('/admin/users?start_date=2026-11-28&end_date=2026-11-28');
    expect(hrefOf('이번 주 가입 48')).toBe('/admin/users?start_date=2026-11-23&end_date=2026-11-28');
    expect(hrefOf('이번 달 가입 100')).toBe('/admin/users?start_date=2026-11-01&end_date=2026-11-28');
    expect(hrefOf('이번 주 로그인 12')).toBe('/admin/users?last_login_start=2026-11-23&last_login_end=2026-11-28');

    expect(screen.getByText('최근 7일 가입')).toBeInTheDocument();
    expect(screen.getByText('-5.9%')).toBeInTheDocument();
    // 직전 기간이 0 이면 비교할 수 없어 「—」
    expect(screen.getByText('—')).toBeInTheDocument();

    const chart = chartProps[chartProps.length - 1];
    expect(chart.labels).toEqual(['11/22', '11/23', '11/24', '11/25', '11/26', '11/27', '11/28']);
    expect(chart.datasets?.map((d) => d.label)).toEqual(['가입', '탈퇴']);
    expect(chart.datasets?.[0].data).toEqual([0, 0, 4, 18, 0, 26, 0]);
    expect(chart.datasets?.[1].data).toEqual([0, 1, 0, 0, 0, 0, 0]);

    expect(screen.getByText('나보미').closest('a')?.getAttribute('href')).toBe('/admin/users/u-1');
    expect(screen.getByText('rcho@example.com · 2026-11-27')).toBeInTheDocument();
    // 이메일이 가려진 회원은 가입일만
    expect(screen.getByText('2026-11-26')).toBeInTheDocument();

    testUtils.cleanup();
  });

  // @scenario case=members_tab_empty
  // @effects recent_users_empty_notice
  it('최근 가입 회원이 없으면 빈 안내를 보인다', async () => {
    const testUtils = createLayoutTest(adminDashboardLayout as any, {
      componentRegistry: createRegistry() as any,
      translations: { admin: adminKo },
      templateId: 'sirsoft-admin_basic',
      locale: 'ko',
    });
    testUtils.mockApi('dashboard_stats', { response: DASHBOARD_STATS });
    testUtils.mockApi('dashboard_user_graph', { response: USER_GRAPH });
    testUtils.mockApi('dashboard_recent_users', { response: { data: { data: [] } } });

    await testUtils.render();

    expect(screen.getByText('아직 가입한 회원이 없습니다.')).toBeInTheDocument();

    testUtils.cleanup();
  });
});

describe('회원 목록 요약 줄', () => {
  // @scenario case=user_list
  // @effects summary_links_carry_server_periods
  it('목록 응답 statistics 로 다섯 칸을 그리고, 칸 링크는 statistics.periods 를 그대로 싣는다', async () => {
    const testUtils = createLayoutTest(adminUserListLayout as any, {
      componentRegistry: createRegistry() as any,
      translations: { admin: adminKo },
      templateId: 'sirsoft-admin_basic',
      locale: 'ko',
    });
    testUtils.mockApi('users', {
      response: {
        data: {
          data: [],
          statistics: {
            total_users: 248,
            users_today: 2,
            users_this_week: 48,
            users_this_month: 100,
            active_users_this_week: 12,
            periods: PERIODS,
          },
          abilities: {},
          pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
        },
      },
    });
    testUtils.mockApi('roles', { response: { data: { data: [] } } });

    await testUtils.render();

    expect(hrefOf('전체 248명')).toBe('/admin/users');
    expect(hrefOf('오늘 가입 2')).toBe('/admin/users?start_date=2026-11-28&end_date=2026-11-28');
    expect(hrefOf('이번 주 가입 48')).toBe('/admin/users?start_date=2026-11-23&end_date=2026-11-28');
    expect(hrefOf('이번 달 가입 100')).toBe('/admin/users?start_date=2026-11-01&end_date=2026-11-28');
    expect(hrefOf('이번 주 로그인 12')).toBe('/admin/users?last_login_start=2026-11-23&last_login_end=2026-11-28');
    expect(screen.getByText(adminKo.users.summary.calendar_hint)).toBeInTheDocument();

    testUtils.cleanup();
  });
});

describe('회원 현황 요약 칸 — 수를 받는 동안', () => {
  const LABELS = ['전체', '오늘 가입', '이번 주 가입', '이번 달 가입', '이번 주 로그인'];

  function render(layout: unknown) {
    return createLayoutTest(layout as any, {
      componentRegistry: createRegistry() as any,
      translations: { admin: adminKo },
      templateId: 'sirsoft-admin_basic',
      locale: 'ko',
    });
  }

  /** 받는 중 칸 — 수 자리가 「-」 이고 링크가 아니다. 0 은 어디에도 그려지지 않는다. */
  function expectPending() {
    for (const text of ['전체 -명', '오늘 가입 -', '이번 주 가입 -', '이번 달 가입 -', '이번 주 로그인 -']) {
      const chip = screen.getByText(text);
      expect(chip.closest('a'), `${text} 가 링크다 — 누르면 날짜 없는 목록으로 간다`).toBeNull();
    }
    for (const label of LABELS) {
      expect(screen.queryByText(new RegExp(`^${label} 0`)), `${label} 칸이 받기 전에 0 을 그렸다`).toBeNull();
    }
    expect(document.querySelector('a[href*="start_date=&"], a[href*="last_login_start=&"]')).toBeNull();
  }

  // @scenario case=members_tab_pending
  // @effects summary_pending_shows_dash_without_link
  it('대시보드 — 통계 응답 전에는 다섯 칸이 「-」 이고 누를 수 없다', async () => {
    const t = render(adminDashboardLayout);
    await t.render();
    expectPending();
    t.cleanup();
  });

  // @scenario case=user_list_pending
  // @effects summary_pending_shows_dash_without_link
  it('회원 목록 — 목록 응답 전에는 다섯 칸이 「-」 이고 누를 수 없다', async () => {
    const t = render(adminUserListLayout);
    t.mockApi('roles', { response: { data: { data: [] } } });
    await t.render();
    expectPending();
    t.cleanup();
  });

  // @scenario case=members_tab_zero
  // @effects summary_real_zero_is_shown_as_zero_with_link
  it('대시보드 — 응답이 온 뒤의 진짜 0 은 0 으로 보이고 그 기간 목록으로 간다', async () => {
    const t = render(adminDashboardLayout);
    t.mockApi('dashboard_stats', {
      response: { data: { ...DASHBOARD_STATS.data, total_users: { ...DASHBOARD_STATS.data.total_users, count: 0, today: 0, this_week: 0, this_month: 0, active_this_week: 0 } } },
    });
    await t.render();
    expect(hrefOf('전체 0명')).toBe('/admin/users');
    expect(hrefOf('오늘 가입 0')).toBe('/admin/users?start_date=2026-11-28&end_date=2026-11-28');
    expect(hrefOf('이번 주 로그인 0')).toBe('/admin/users?last_login_start=2026-11-23&last_login_end=2026-11-28');
    t.cleanup();
  });

  // @scenario case=user_list_zero
  // @effects summary_real_zero_is_shown_as_zero_with_link
  it('회원 목록 — 응답이 온 뒤의 진짜 0 은 0 으로 보이고 그 기간 목록으로 간다', async () => {
    const t = render(adminUserListLayout);
    t.mockApi('users', {
      response: {
        data: {
          data: [],
          statistics: { total_users: 0, users_today: 0, users_this_week: 0, users_this_month: 0, active_users_this_week: 0, periods: PERIODS },
          abilities: {},
          pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
        },
      },
    });
    t.mockApi('roles', { response: { data: { data: [] } } });
    await t.render();
    expect(hrefOf('전체 0명')).toBe('/admin/users');
    expect(hrefOf('이번 달 가입 0')).toBe('/admin/users?start_date=2026-11-01&end_date=2026-11-28');
    t.cleanup();
  });
});

describe('대시보드 구역 바로가기 탭', () => {
  function tabNav(): any {
    return findById(adminDashboardLayout, 'dashboard_tabs');
  }

  // @scenario case=layout_contract
  // @effects core_tabs_with_permission_gates
  it('코어 탭은 개요·회원·방문자 통계이고, 회원·방문자는 각자 조회 권한이 있을 때만 보인다', () => {
    const items: Array<{ id: string; href?: string; if?: string }> = tabNav().props.tabs;
    expect(items.map((t) => t.id)).toEqual(['overview', 'members', 'analytics']);
    // 스크롤 탭이라 주소로 가지 않는다
    expect(items.every((t) => t.href === undefined)).toBe(true);
    expect(items[1].if).toContain('canReadUsers');
    expect(items[2].if).toContain('canReadAnalytics');
  });

  // @scenario case=layout_contract
  // @effects tab_scrolls_to_section
  it('탭은 스크롤 추적형이고 dashboard_section_{탭 id} 구역으로 간다 — 구역은 숨기지 않는다', () => {
    const nav = tabNav();
    expect(nav.name).toBe('TabNavigationScroll');
    expect(nav.props.enableScrollSpy).toBe(true);
    expect(nav.props.sectionIdPrefix).toBe('dashboard_section_');
    for (const id of ['overview', 'members', 'analytics']) {
      const section = findById(adminDashboardLayout, `dashboard_section_${id}`);
      expect(section, id).toBeDefined();
      expect(section.props.id).toBe(`dashboard_section_${id}`);
      expect(section.if, `${id} 구역은 늘 보인다`).toBeUndefined();
    }
  });

  // @scenario case=layout_contract
  // @effects extension_tab_anchor_and_legacy_points
  it('구역 순서는 개요 → 회원 → 방문자 통계 → 확장 구역 자리 → 운영 현황이고, 예전 확장점은 개요 구역 안에 남는다', () => {
    const json = JSON.stringify(adminDashboardLayout);
    const order = ['"dashboard_section_overview"', '"dashboard_section_members"', '"dashboard_section_analytics"', '"dashboard_extension_tab_content"', '"middle_section_grid"'].map((k) => json.indexOf(k));
    expect(order.every((v) => v > -1)).toBe(true);
    expect([...order].sort((a, b) => a - b)).toEqual(order);

    const overview = JSON.stringify(findById(adminDashboardLayout, 'dashboard_section_overview'));
    expect(overview).toContain('"admin_dashboard_commerce"');
    expect(overview).toContain('"admin_dashboard_community"');
    expect(overview).toContain('"admin_dashboard_quick_menu"');
    expect(JSON.stringify(findById(adminDashboardLayout, 'dashboard_section_analytics'))).toContain('"admin_dashboard_analytics"');
  });

  // @scenario case=overview_default
  // @effects all_sections_on_first_screen
  it('첫 화면에 바로가기와 회원 현황이 함께 그려진다(탭으로 숨기지 않는다)', async () => {
    const t = createLayoutTest(adminDashboardLayout as any, {
      componentRegistry: createRegistry() as any,
      translations: { admin: adminKo },
      templateId: 'sirsoft-admin_basic',
      locale: 'ko',
    });
    t.mockApi('dashboard_stats', { response: DASHBOARD_STATS });
    await t.render();
    expect(screen.getByText('이번 주 가입 48')).toBeInTheDocument();
    expect(screen.getByText(adminKo.dashboard.quick_menu.users)).toBeInTheDocument();
    t.cleanup();
  });
});
