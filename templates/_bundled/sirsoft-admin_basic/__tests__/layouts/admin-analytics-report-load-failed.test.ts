// e2e:allow 실브라우저 API 500 변종으로 확인함(2026-12-19, 통계 9화면 실패 카드·빈 안내 0)
/**
 * 통계 리포트 화면(공용 리포트 표) — 불러오기 실패를 「선택 기간에 기록이 없습니다」로 말하지 않는다.
 *
 * 브라우저 변종 실측(2026-12-19): 리포트 API 500 에서 오류 토스트와 함께 빈 상태 「선택 기간에 기록이 없습니다」가
 * 떴다(개요 화면은 fallback 의 unavailable 표시로 「불러오지 못했습니다」 카드). 리포트 6화면도 같은 방식으로 맞춘다.
 */
import { describe, it, expect } from 'vitest';
import pages from '../../layouts/admin_analytics_pages.json';
import actions from '../../layouts/admin_analytics_actions.json';
import bots from '../../layouts/admin_analytics_bots.json';
import environment from '../../layouts/admin_analytics_environment.json';
import referrers from '../../layouts/admin_analytics_referrers.json';
import regions from '../../layouts/admin_analytics_regions.json';
import grid from '../../layouts/partials/admin_analytics/_partial_report_grid.json';
import visitors from '../../layouts/admin_analytics_visitors.json';
import realtime from '../../layouts/admin_analytics_realtime.json';
import patterns from '../../layouts/admin_analytics_patterns.json';
import visitorDetail from '../../layouts/admin_analytics_visitor_detail.json';
import diagnostics from '../../layouts/admin_analytics_diagnostics.json';
import privacyRequests from '../../layouts/admin_analytics_privacy_requests.json';

function findAll(node: unknown, pred: (n: any) => boolean, out: any[] = []): any[] {
    if (Array.isArray(node)) { node.forEach((n) => findAll(n, pred, out)); return out; }
    if (node && typeof node === 'object') {
        if (pred(node)) out.push(node);
        Object.values(node as object).forEach((v) => findAll(v, pred, out));
    }
    return out;
}

const layouts: Array<[string, any]> = [['pages', pages], ['actions', actions], ['bots', bots], ['environment', environment], ['referrers', referrers], ['regions', regions]];

describe('통계 리포트 — 불러오기 실패 표시', () => {
    // @scenario area=report
    // @effects analytics_report_failure_is_not_shown_as_empty
    it.each(layouts)('%s: analytics_report fallback 에 unavailable 표시가 있다', (_name, layout) => {
        const src = (layout.data_sources ?? []).find((d: any) => d.id === 'analytics_report');
        expect(src).toBeDefined();
        expect(src.fallback?.unavailable).toBe(true);
    });

    // @scenario area=report
    // @effects analytics_report_failure_is_not_shown_as_empty
    it('리포트 표 조각: 빈 상태는 실패가 아닐 때만, 실패면 다시 시도 카드', () => {
        const empty = findAll(grid, (n) => n.id === 'report_empty' || n.props?.['data-ref'] === 'report_empty' || (n.name === 'EmptyState' && String(n.if ?? '').includes('analytics_report')));
        expect(empty.length).toBeGreaterThan(0);
        for (const e of empty) expect(String(e.if)).toContain('unavailable');
        const failed = findAll(grid, (n) => String(n.if ?? '').includes('analytics_report?.unavailable === true'));
        expect(failed.length).toBeGreaterThan(0);
        const retry = findAll(failed, (n) => n.handler === 'refetchDataSource' && n.params?.dataSourceId === 'analytics_report');
        expect(retry.length).toBeGreaterThan(0);
    });

    // @scenario area=report
    // @effects analytics_report_failure_is_not_shown_as_empty
    it('봇 화면 자체 소스(analytics_bots)도 실패 표시·실패 카드·빈 안내 숨김', () => {
        const src = (bots.data_sources ?? []).find((d: any) => d.id === 'analytics_bots');
        expect(src?.fallback?.unavailable).toBe(true);
        const failed = findAll(bots, (n) => String(n.if ?? '').includes('analytics_bots?.unavailable === true'));
        expect(failed.length).toBeGreaterThan(0);
        const empty = findAll(bots, (n) => n.name === 'EmptyState' && String(n.if ?? '').includes('analytics_bots !== undefined'));
        for (const e of empty) expect(String(e.if)).toContain('unavailable');
        // 같은 소스의 두 표(봇 이름·최근 요청) 빈 문구도 실패면 비운다
        const grids = findAll(bots, (n) => n.name === 'DataGrid' && String(n.props?.emptyMessage ?? '').includes('analytics_bots'));
        expect(grids.length).toBe(2);
        for (const g of grids) expect(String(g.props.emptyMessage)).toContain('unavailable');
    });

    // @scenario area=report
    // @effects analytics_report_failure_is_not_shown_as_empty
    it.each([['visitors', visitors, 'analytics_visitors'], ['realtime', realtime, 'analytics_realtime'], ['patterns', patterns, 'analytics_patterns']] as const)(
        '%s: 자체 소스 실패 표시·실패 카드·빈 안내는 실패가 아닐 때만', (_n, layout: any, id) => {
            const src = (layout.data_sources ?? []).find((d: any) => d.id === id);
            expect(src?.fallback?.unavailable).toBe(true);
            expect(findAll(layout, (n) => String(n.if ?? '') === `{{${id}?.unavailable === true}}`).length).toBe(1);
            const emptyBits = findAll(layout, (n) => (n.name === 'EmptyState' && String(n.if ?? '').includes(`${id} !== undefined`)) || (n.name === 'DataGrid' && String(n.props?.emptyMessage ?? '').includes(`${id} === undefined`)));
            expect(emptyBits.length).toBeGreaterThan(0);
            for (const e of emptyBits) expect(String(e.if ?? '') + String(e.props?.emptyMessage ?? '')).toContain('unavailable');
        },
    );

    // 같은 결함이 남아 있던 세 화면 (2026-12-25 실측) — 정보주체 요청은 처리할 기록이 없다고 잘못 읽을 수 있었다
    // @scenario area=detail
    // @effects analytics_report_failure_is_not_shown_as_empty
    it.each([
        ['visitor_detail', visitorDetail, 'analytics_visitor', ['detail_grid']],
        ['privacy_requests', privacyRequests, 'analytics_subjects', ['subjects_empty', 'results_summary']],
        ['diagnostics', diagnostics, 'analytics_diagnostics', ['status_cards', 'exclusions_card']],
        ['diagnostics', diagnostics, 'analytics_archive_runs', ['archive_runs_grid']],
        ['diagnostics', diagnostics, 'analytics_collect_failures', ['collect_failures_grid']],
    ] as const)('%s: 실패면 다시 시도 카드만, 빈 안내·기본값은 숨긴다', (_n, layout: any, id, hiddenRefs) => {
        const src = (layout.data_sources ?? []).find((d: any) => d.id === id);
        expect(src?.fallback?.unavailable).toBe(true);
        const failed = findAll(layout, (n) => String(n.if ?? '') === `{{${id}?.unavailable === true}}`);
        expect(failed.length).toBe(1);
        expect(findAll(failed, (n) => n.handler === 'refetchDataSource' && n.params?.dataSourceId === id).length).toBe(1);
        for (const ref of hiddenRefs) {
            const nodes = findAll(layout, (n) => n.id === ref);
            expect(nodes.length, ref).toBe(1);
            expect(String(nodes[0].if ?? ''), ref).toMatch(new RegExp(`${id}\\??\\.unavailable !== true`));
        }
    });
});
