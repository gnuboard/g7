/**
 * @file header-menu-exhibitions-auto-item.test.ts
 * @description 헤더 메뉴 자동 항목 「기획전」 — 메뉴 편집기 목록에 있고, 새 설치의 설정 기본값 메뉴에는 쿠폰존 바로 뒤에 있되 설정이 없을 때의 대체 메뉴에는 없으며,
 *   쇼핑몰이 꺼지면 상위·하위 메뉴에서 빠지고, 헤더 컴포넌트·모바일 서랍·검색봇 메뉴 링크가 기획전 목록 주소로 그린다.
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

describe('헤더 메뉴 자동 항목 기획전', () => {
  // @scenario case=header_menu_exhibitions
  // @effects header_menu_exhibitions_auto_item
  it('메뉴 편집기의 자동 항목 목록에 「기획전」 이 있고 다국어 키를 쓴다', () => {
    const autoItems = defaults.schema.header.menu.auto_items;
    expect(autoItems.exhibitions).toEqual({
      label: '$t:settings.header.menu.auto.exhibitions.label',
      hint: '$t:settings.header.menu.auto.exhibitions.hint',
    });
  });

  // @scenario case=header_menu_exhibitions
  // @effects header_menu_exhibitions_auto_item
  it('설정 기본값의 메뉴(새 설치)에는 쿠폰존 바로 뒤에 기획전이 있고, 설정이 없을 때의 대체 메뉴에는 없다', () => {
    const kinds = (defaults.defaults.header.menu as Array<{ kind: string }>).map((i) => i.kind);
    expect(kinds).toContain('coupons');
    expect(kinds.indexOf('exhibitions')).toBe(kinds.indexOf('coupons') + 1);
    expect(kinds.filter((k) => k === 'exhibitions')).toHaveLength(1);
    const items = dataBindingEngine.evaluateExpression(expr, { _global: { activeModules: ['sirsoft-ecommerce', 'sirsoft-board'] } } as any) as Array<{ id: string }>;
    expect(items.map((i) => i.id)).not.toContain('exhibitions');
    const fallback = header.slice(header.indexOf('export const DEFAULT_HEADER_MENU'), header.indexOf('];', header.indexOf('export const DEFAULT_HEADER_MENU')));
    expect(fallback).not.toContain('exhibitions');
  });

  // @scenario case=header_menu_exhibitions
  // @effects header_menu_exhibitions_module_off
  it('운영자가 넣으면 보이고, 쇼핑몰 모듈이 꺼지면 상위·하위 메뉴에서 빠진다', () => {
    const menu = [
      { id: 'home', kind: 'home' },
      { id: 'exhibitions', kind: 'exhibitions' },
      { id: 'more', kind: 'link', url: '/x', children: [{ id: 'ex-child', kind: 'exhibitions' }, { id: 'home-child', kind: 'home' }] },
    ];
    const on = evaluate(menu, ['sirsoft-ecommerce']);
    expect(on.map((i) => i.id)).toEqual(['home', 'exhibitions', 'more']);
    expect(on[2].children.map((c) => c.id)).toEqual(['ex-child', 'home-child']);

    const off = evaluate(menu, ['sirsoft-board']);
    expect(off.map((i) => i.id)).toEqual(['home', 'more']);
    expect(off[1].children.map((c) => c.id)).toEqual(['home-child']);
  });

  // @scenario case=header_menu_exhibitions
  // @effects header_menu_exhibitions_header_link
  it('헤더 컴포넌트가 exhibitions 항목을 기획전 목록 링크로 그리고 목록·상세에서 활성 표시한다', () => {
    expect(header).toContain("case 'exhibitions':");
    expect(header).toContain('data-testid="nav-exhibitions"');
    expect(header).toContain("'nav.exhibitions'");
    expect(header).toContain('/exhibitions`');
    expect(header).toMatch(/isExhibitionsActive[\s\S]*\/exhibition\//);
    // 쿠폰존 주석이 사실(새 설치 기본 메뉴에는 있다)과 맞다
    expect(header).not.toContain('(기본 메뉴에는 없다)');
  });

  // @scenario case=header_menu_exhibitions
  // @effects header_menu_exhibitions_mobile_and_seo
  it('모바일 서랍(상위·하위)과 검색봇 메뉴 링크가 기획전 목록 주소로 그린다 — 쇼핑몰이 꺼지면 숨는다', () => {
    const top = collect(base, (n) => typeof n?.if === 'string' && n.if.includes("item.kind === 'exhibitions'"))[0];
    const sub = collect(base, (n) => typeof n?.if === 'string' && n.if.includes("child.kind === 'exhibitions'"))[0];
    for (const node of [top, sub]) {
      expect(node).toBeTruthy();
      expect(node.props.href).toBe('{{_global.shopBase}}/exhibitions');
      expect(node.if).toContain("(_global.activeModules?.includes('sirsoft-ecommerce') ?? true)");
    }
    const ctx = (kind: string, modules: string[]) => ({ item: { kind }, child: { kind }, _global: { activeModules: modules } });
    expect(dataBindingEngine.evaluateExpression(top.if.replace(/^\{\{|\}\}$/g, ''), ctx('exhibitions', ['sirsoft-ecommerce']) as any)).toBe(true);
    expect(dataBindingEngine.evaluateExpression(top.if.replace(/^\{\{|\}\}$/g, ''), ctx('exhibitions', ['sirsoft-board']) as any)).toBe(false);

    const headerNode = collect(base, (n) => n?.name === 'Header' && n?.props?.seoMenuLinks)[0];
    const links = dataBindingEngine.evaluateExpression(String(headerNode.props.seoMenuLinks).replace(/^\{\{|\}\}$/g, ''), {
      _computed: { siteMenu: [{ id: 'exhibitions', kind: 'exhibitions', label: { ko: '이달의 기획전' }, children: [] }] },
      _global: { shopBase: '/store' },
      $locale: 'ko',
    } as any);
    expect(links).toEqual([{ href: '/store/exhibitions', label: '이달의 기획전' }]);
  });
});

