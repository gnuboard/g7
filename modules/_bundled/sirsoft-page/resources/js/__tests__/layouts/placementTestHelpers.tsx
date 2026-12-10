/**
 * 화면 노출 레이아웃 테스트 공통 도우미 — 구운 레이아웃 JSON 에서 노드와 액션을 찾고, 식을 평가하고, 관리자 템플릿 부품의
 * 대역(탭, 스위치, 머리글, 아이콘, 창)을 만든다. 대역은 실제 부품의 겉 규칙만 흉내 낸다(탭은 `role="tab"`, 스위치는 `role="switch"`).
 */
import React from 'react';
import { createMockComponentRegistryWithBasics, type MockComponentRegistry } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import ko from '../../../lang/ko.json';
import koAdmin from '../../../lang/partial/ko/admin.json';

export type AnyNode = Record<string, any>;

/** 트리에서 조건에 맞는 노드를 모두 모은다 */
export function collect(node: unknown, test: (n: AnyNode) => boolean, out: AnyNode[] = []): AnyNode[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collect(child, test, out));
    return out;
  }
  if (node && typeof node === 'object') {
    if (test(node as AnyNode)) out.push(node as AnyNode);
    Object.values(node as AnyNode).forEach((child) => collect(child, test, out));
  }
  return out;
}

/** id 가 같은 첫 컴포넌트 노드 */
export function findById(node: unknown, id: string): AnyNode | null {
  return collect(node, (n) => n.id === id && (typeof n.name === 'string' || typeof n.type === 'string'))[0] ?? null;
}

/** `data-testid` 가 같은 첫 노드 */
export function findByTestId(node: unknown, testId: string): AnyNode | null {
  return collect(node, (n) => n.props?.['data-testid'] === testId)[0] ?? null;
}

/** 노드 아래 핸들러 이름이 같은 액션 전부 */
export function actionsOf(node: unknown, handler: string): AnyNode[] {
  return collect(node, (n) => n.handler === handler);
}

/** 트리의 문자열 값 전부 */
export function strings(node: unknown, out: string[] = []): string[] {
  if (typeof node === 'string') out.push(node);
  else if (Array.isArray(node)) node.forEach((child) => strings(child, out));
  else if (node && typeof node === 'object') Object.values(node as AnyNode).forEach((child) => strings(child, out));
  return out;
}

/** 점 경로로 값을 꺼낸다 */
export function pick(dict: unknown, dotted: string): unknown {
  return dotted.split('.').reduce<unknown>((acc, seg) => (acc && typeof acc === 'object' ? (acc as AnyNode)[seg] : undefined), dict);
}

/** 테스트용 `$t` — 키와 인자를 그대로 드러낸다 */
export const $t = (key: string, params?: unknown): string => (params ? `${key}:${JSON.stringify(params)}` : key);

/**
 * 식(`{{…}}`)을 주어진 값들로 평가한다.
 *
 * @param binding 식
 * @param scope 식이 읽는 이름들(데이터 소스, `query`, `_local`, `_global`, `route`, `row` 등)
 * @param computed `_computed` 값
 * @returns 평가 결과
 */
export function evaluate(binding: unknown, scope: Record<string, unknown> = {}, computed: Record<string, unknown> = {}): any {
  const full: Record<string, unknown> = { $t, query: {}, route: {}, _local: {}, _global: {}, ...scope };
  const expr = String(binding).trim().replace(/^\{\{/, '').replace(/\}\}$/, '');
  // eslint-disable-next-line no-new-func
  return Function(...Object.keys(full), '_computed', `return (${expr})`)(...Object.values(full), computed);
}

/**
 * 레이아웃 computed 를 선언 순서대로 평가한다 — 앞 computed 를 `_computed` 로 이어 받는 연쇄까지 실제 화면과 같이 푼다.
 *
 * @param layout 레이아웃 JSON
 * @param scope 식이 읽는 이름들. 데이터 소스 이름은 빠뜨리면 `undefined`(받는 중)로 본다
 * @param sources 이 레이아웃의 데이터 소스 이름들
 * @returns computed 값
 */
export function evaluateComputed(layout: AnyNode, scope: Record<string, unknown>, sources: string[]): Record<string, any> {
  const computed: Record<string, any> = {};
  const base: Record<string, unknown> = Object.fromEntries(sources.map((name) => [name, undefined]));
  for (const [name, source] of Object.entries(layout.computed ?? {})) {
    computed[name] = evaluate(source, { ...base, ...scope }, computed);
  }
  return computed;
}

/** 레이아웃이 쓰는 이 모듈 문구 키(`$t:`, `$t('…')`) 전부 — 값에 이어 붙이는 동적 접두는 뺀다 */
export function translationKeys(layout: unknown): string[] {
  const keys = new Set<string>();
  for (const text of strings(layout)) {
    for (const m of text.matchAll(/\$t:(?:defer:)?sirsoft-page\.([A-Za-z0-9_.]+)/g)) keys.add(m[1].replace(/\.$/, ''));
    for (const m of text.matchAll(/\$t\(['"]sirsoft-page\.([A-Za-z0-9_.]+)['"]/g)) keys.add(m[1].replace(/\.$/, ''));
  }
  return [...keys];
}

/** 렌더 테스트에 넣을 한국어 사전(모듈 문구 + 화면이 쓰는 공용 문구) */
export const koTranslations = {
  'sirsoft-page': { ...(ko as AnyNode), admin: koAdmin },
  common: { cancel: '취소', save: '저장' },
};

/**
 * 관리자 템플릿 부품 대역을 갖춘 레지스트리.
 *
 * @returns 레지스트리
 */
export function adminRegistry(): MockComponentRegistry {
  const registry = createMockComponentRegistryWithBasics();

  registry.register('composite', 'TabNavigation', (({ tabs = [], activeTabId, onTabChange, id, className, 'aria-label': ariaLabel }: AnyNode) => (
    <nav id={id} role="tablist" aria-label={ariaLabel} className={className}>
      {(tabs as AnyNode[]).map((tab) => (
        <button key={String(tab.id)} type="button" role="tab" data-tab-id={String(tab.id)} data-href={tab.href} aria-selected={tab.id === activeTabId} onClick={() => onTabChange?.(tab.id)}>
          {tab.label}
        </button>
      ))}
    </nav>
  )) as any);

  registry.register('composite', 'Toggle', (({ checked, onChange, disabled, ariaLabel, pending, id, className }: AnyNode) => (
    <button type="button" role="switch" id={id} aria-checked={checked === true} aria-label={ariaLabel} aria-busy={pending === true} disabled={disabled === true || pending === true} className={className} onClick={() => onChange?.({ target: { checked: !checked } })} />
  )) as any);

  registry.register('composite', 'PageHeader', (({ title, description, children, id }: AnyNode) => (
    <header id={id}>
      <h1>{title}</h1>
      <p>{description}</p>
      <div data-role="page-header-actions">{children}</div>
    </header>
  )) as any);

  registry.register('basic', 'Icon', (({ name }: AnyNode) => <i data-icon={name} />) as any);

  registry.register('composite', 'Modal', (({ title, children, id }: AnyNode) => (
    <div role="dialog" id={id} aria-label={title}>
      {children}
    </div>
  )) as any);

  return registry;
}
