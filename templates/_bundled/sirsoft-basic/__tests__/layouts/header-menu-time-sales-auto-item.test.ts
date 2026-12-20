/**
 * @file header-menu-time-sales-auto-item.test.ts
 * @description 헤더 메뉴 자동 항목 「타임세일」 — 메뉴 편집기 목록에 있고, 새 설치의 설정 기본값 메뉴에는 기획전 바로 뒤에 있되 설정이 없을 때의 대체 메뉴에는 없으며,
 *   쇼핑몰이 꺼지면 상위·하위 메뉴에서 빠지고, 헤더 컴포넌트·모바일 서랍·검색봇 메뉴 링크가 타임세일 목록 주소(/time-sales)로 그린다.
 *   메뉴를 저장해 둔 사이트에 업데이트로 들어오는 자리·중복·지운 항목은 코어 설정 병합 시험(TemplateMenuSettingsMergeTest)이 잠근다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-exhibition.yaml
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { dataBindingEngine } from '@core/template-engine/DataBindingEngine';

const ROOT = path.resolve(__dirname, '../..');
const base = JSON.parse(fs.readFileSync(path.join(ROOT, 'layouts/_user_base.json'), 'utf8'));
const defaults = JSON.parse(fs.readFileSync(path.join(ROOT, 'config/settings/defaults.json'), 'utf8'));
const header = fs.readFileSync(path.join(ROOT, 'src/components/composite/Header.tsx'), 'utf8');
const expr = String(base.computed.siteMenu).replace(/^\{\{/, '').replace(/\}\}$/, '');

const evaluate = (menu: unknown, activeModules: string[]) =>
  dataBindingEngine.evaluateExpression(expr, {
    _global: { activeModules, templateSettings: { header: { menu } } },
  } as any) as Array<{ id: string; children: Array<{ id: string }> }>;

/**
 * 트리에서 조건에 맞는 노드를 모두 찾는다.
 *
 * @param node 시작 노드
 * @param match 조건
 * @param out 결과
 * @returns 찾은 노드
 */
function collect(node: any, match: (n: any) => boolean, out: any[] = []): any[] {
  if (!node || typeof node !== 'object') return out;
  if (Array.isArray(node)) {
    node.forEach((n) => collect(n, match, out));
    return out;
  }
  if (match(node)) out.push(node);
  Object.values(node).forEach((v) => collect(v, match, out));
  return out;
}

describe('헤더 메뉴 자동 항목 타임세일', () => {
  // @scenario case=header_menu_time_sales
  // @effects header_menu_time_sales_auto_item
  it('메뉴 편집기의 자동 항목 목록에 「타임세일」 이 있고 다국어 키를 쓴다', () => {
    const autoItems = defaults.schema.header.menu.auto_items;
    expect(autoItems.time_sales).toEqual({
      label: '$t:settings.header.menu.auto.time_sales.label',
      hint: '$t:settings.header.menu.auto.time_sales.hint',
    });
    const keys = Object.keys(autoItems);
    expect(keys.indexOf('time_sales')).toBe(keys.indexOf('exhibitions') + 1);
  });

  // @scenario case=header_menu_time_sales
  // @effects header_menu_time_sales_auto_item
  it('설정 기본값의 메뉴(새 설치)에는 기획전 바로 뒤에 타임세일이 한 번 있고, 설정이 없을 때의 대체 메뉴에는 없다', () => {
    const items = defaults.defaults.header.menu as Array<{ id: string; kind: string; is_active: boolean; visibility: string }>;
    const kinds = items.map((i) => i.kind);
    expect(kinds.indexOf('time_sales')).toBe(kinds.indexOf('exhibitions') + 1);
    expect(kinds.filter((k) => k === 'time_sales')).toHaveLength(1);
    const item = items.find((i) => i.kind === 'time_sales')!;
    expect(item).toMatchObject({ id: 'time_sales', is_active: true, visibility: 'all' });
    const fallback = header.slice(header.indexOf('export const DEFAULT_HEADER_MENU'), header.indexOf('];', header.indexOf('export const DEFAULT_HEADER_MENU')));
    expect(fallback).not.toContain('time_sales');
  });

  // @scenario case=header_menu_time_sales
  // @effects header_menu_time_sales_module_off
  it('운영자가 넣으면 보이고, 쇼핑몰 모듈이 꺼지면 상위·하위 메뉴에서 빠진다', () => {
    const menu = [
      { id: 'home', kind: 'home' },
      { id: 'time_sales', kind: 'time_sales' },
      { id: 'more', kind: 'link', url: '/x', children: [{ id: 'ts-child', kind: 'time_sales' }, { id: 'home-child', kind: 'home' }] },
    ];
    const on = evaluate(menu, ['sirsoft-ecommerce']);
    expect(on.map((i) => i.id)).toEqual(['home', 'time_sales', 'more']);
    expect(on[2].children.map((c) => c.id)).toEqual(['ts-child', 'home-child']);

    const off = evaluate(menu, ['sirsoft-board']);
    expect(off.map((i) => i.id)).toEqual(['home', 'more']);
    expect(off[1].children.map((c) => c.id)).toEqual(['home-child']);
  });

  // @scenario case=header_menu_time_sales
  // @effects header_menu_time_sales_header_link
  it('헤더 컴포넌트가 time_sales 항목을 타임세일 목록 링크로 그리고 그 화면에서 활성 표시한다', () => {
    expect(header).toContain("case 'time_sales':");
    expect(header).toContain('data-testid="nav-time-sales"');
    expect(header).toContain("'nav.time_sales'");
    expect(header).toContain('/time-sales`');
    expect(header).toMatch(/isTimeSalesActive[\s\S]*\/time-sales/);
  });

  // @scenario case=header_menu_time_sales
  // @effects header_menu_time_sales_mobile_and_seo
  it('모바일 서랍(상위·하위)과 검색봇 메뉴 링크가 타임세일 목록 주소로 그린다 — 쇼핑몰이 꺼지면 숨는다', () => {
    const top = collect(base, (n) => typeof n?.if === 'string' && n.if.includes("item.kind === 'time_sales'"))[0];
    const sub = collect(base, (n) => typeof n?.if === 'string' && n.if.includes("child.kind === 'time_sales'"))[0];
    for (const node of [top, sub]) {
      expect(node).toBeTruthy();
      expect(node.props.href).toBe('{{_global.shopBase}}/time-sales');
      expect(node.if).toContain("(_global.activeModules?.includes('sirsoft-ecommerce') ?? true)");
    }
    const ctx = (kind: string, modules: string[]) => ({ item: { kind }, child: { kind }, _global: { activeModules: modules } });
    expect(dataBindingEngine.evaluateExpression(top.if.replace(/^\{\{|\}\}$/g, ''), ctx('time_sales', ['sirsoft-ecommerce']) as any)).toBe(true);
    expect(dataBindingEngine.evaluateExpression(top.if.replace(/^\{\{|\}\}$/g, ''), ctx('time_sales', ['sirsoft-board']) as any)).toBe(false);

    const headerNode = collect(base, (n) => n?.name === 'Header' && n?.props?.seoMenuLinks)[0];
    const links = dataBindingEngine.evaluateExpression(String(headerNode.props.seoMenuLinks).replace(/^\{\{|\}\}$/g, ''), {
      _computed: { siteMenu: [{ id: 'time_sales', kind: 'time_sales', label: {}, children: [] }] },
      _global: { shopBase: '/store' },
      $locale: 'ko',
      $t: (k: string) => k,
    } as any);
    expect(links).toEqual([{ href: '/store/time-sales', label: 'user.nav.time_sales' }]);
  });
});
