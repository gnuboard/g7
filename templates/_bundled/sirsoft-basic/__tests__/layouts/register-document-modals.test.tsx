/**
 * @file register-document-modals.test.tsx
 * @description 회원가입 화면의 약관·개인정보처리방침 보기 — 고정 약어(terms·privacy)가 아니라 템플릿 설정 「문서」의 주소를 따라간다.
 *
 * 결함: 본문 조회가 `…/pages/terms`·`…/pages/privacy` 로 고정이라, 운영자가 다른 약어로 문서를 만들면 문서가 있는데도
 *   창이 「등록된 내용이 없습니다」 를 띄웠다.
 *
 * 고침: 설정 주소(`documents.terms`·`documents.privacy`)에서 약어를 떼어 조회한다. 갈래는 셋이다.
 *   - 창(modal): 주소가 `/page/{약어}` 꼴이고 가용 여부가 false 가 아니다 → 종전처럼 본문을 받아 창을 연다
 *   - 새 창 링크(link): 주소가 바깥 주소이거나 `/page/` 꼴이 아니다 → 창 대신 그 주소를 새 창으로 연다
 *   - 안내(none): 주소를 비웠거나 그 문서가 가용하지 않다 → 창을 열지 않고 「등록된 …이 없습니다」 를 보인다
 *   가용 여부를 받기 전·받지 못했을 때(가용 여부 API 가 없는 옛 페이지 모듈)는 종전처럼 창 단추를 그린다.
 *
 * 검증 방식: 실제 `register.json` 의 계산값과 `_register_form.json` 의 동의 두 줄을 그대로 렌더링한다.
 *
 * @scenario-manifest tests/scenarios/page-documents.yaml
 */

import React from 'react';
import { describe, it, expect, beforeEach } from 'vitest';
import { actionsOf, asArray } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';

import register from '../../layouts/auth/register.json';
import registerForm from '../../layouts/partials/auth/_register_form.json';

type Node = Record<string, any>;

/** 노드 속성을 그대로 DOM 에 넘기는 대역 — id·href·target 을 화면에서 읽는다 */
const Passthrough =
  (Tag: keyof JSX.IntrinsicElements): React.FC<Record<string, any>> =>
  ({ children, text, ...props }) =>
    React.createElement(Tag, props, children ?? text);

const TestCheckbox: React.FC<Record<string, any>> = ({ label: _label, autoBinding: _autoBinding, ...props }) => (
  <input type="checkbox" {...props} readOnly />
);

function setupTestRegistry(): void {
  const registry = ComponentRegistry.getInstance();
  const Fragment: React.FC<{ children?: React.ReactNode }> = ({ children }) => <>{children}</>;
  (registry as any).registry = {
    Fragment: { component: Fragment, metadata: { name: 'Fragment', type: 'layout' } },
    Div: { component: Passthrough('div'), metadata: { name: 'Div', type: 'basic' } },
    Span: { component: Passthrough('span'), metadata: { name: 'Span', type: 'basic' } },
    Button: { component: Passthrough('button'), metadata: { name: 'Button', type: 'basic' } },
    A: { component: Passthrough('a'), metadata: { name: 'A', type: 'basic' } },
    Checkbox: { component: TestCheckbox, metadata: { name: 'Checkbox', type: 'basic', bindingType: 'checked' } },
  };
}

function findNode(node: unknown, predicate: (n: Node) => boolean): Node | undefined {
  if (Array.isArray(node)) {
    for (const child of node) {
      const hit = findNode(child, predicate);
      if (hit) return hit;
    }

    return undefined;
  }
  if (node && typeof node === 'object') {
    const obj = node as Node;
    if (predicate(obj)) return obj;
    for (const value of Object.values(obj)) {
      const hit = findNode(value, predicate);
      if (hit) return hit;
    }
  }

  return undefined;
}

const agreementRow = (name: string): Node =>
  findNode(registerForm, (n) => Array.isArray(n.children) && n.children.some((c: Node) => c?.name === 'Checkbox' && c.props?.name === name))!;

const PAGE_ON = ['sirsoft-page'];

interface Scene {
  documents?: Record<string, string>;
  items?: Record<string, boolean>;
  activeModules?: string[];
}

/**
 * 동의 두 줄을 실제 계산값과 함께 그린다.
 *
 * @param scene 템플릿 설정·가용 여부 응답·활성 모듈
 * @returns 렌더 결과의 뿌리 요소
 */
async function renderRows(scene: Scene): Promise<HTMLElement> {
  const layout = {
    version: '1.0.0',
    layout_name: 'register_document_modals_test',
    computed: { documentRefs: (register as Node).computed.documentRefs },
    components: [
      { type: 'basic', name: 'Div', props: { 'data-testid': 'rows' }, children: [agreementRow('agree_terms').children[1], agreementRow('agree_privacy').children[1]] },
      // 안내 줄은 동의 줄의 형제다 — 줄 묶음째 한 번 더 그려 함께 본다
      { type: 'basic', name: 'Div', props: { 'data-testid': 'groups' }, children: [findParent('agree_terms'), findParent('agree_privacy')] },
    ],
  };
  const t = createLayoutTest(layout as any, {
    initialState: {
      _local: { registerForm: {} },
      _global: {
        activeModules: scene.activeModules ?? PAGE_ON,
        templateSettings: scene.documents ? { documents: scene.documents } : {},
      },
    },
    initialData: scene.items ? { pageAvailability: { data: { items: scene.items } } } : {},
  });
  const { container } = await t.render();

  return container as HTMLElement;
}

/** 동의 줄(체크박스 줄 + 안내·오류 줄)을 감싼 묶음 */
function findParent(name: string): Node {
  const row = agreementRow(name);

  return findNode(registerForm, (n) => Array.isArray(n.children) && n.children.includes(row))!;
}

const el = (root: HTMLElement, id: string): HTMLElement | null => root.querySelector(`[data-testid="groups"] #${id}`);

/** `{{식}}` 이 섞인 문자열을 주어진 문맥으로 평가한다. */
const evaluate = (template: string, scope: Record<string, unknown>): string =>
  template.replace(/\{\{([\s\S]+?)\}\}/g, (_, body) => String(new Function(...Object.keys(scope), `return (${body});`)(...Object.values(scope))));

const source = (id: string): Node => (register as Node).data_sources.find((s: Node) => s.id === id);

describe('회원가입 — 약관·개인정보처리방침 보기는 템플릿 설정 「문서」 주소를 따라간다', () => {
  beforeEach(() => setupTestRegistry());

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('본문 조회 주소는 설정 주소에서 약어를 떼어 만든다 — 설정이 없으면 종전 약어(terms·privacy)', () => {
    const scope = (documents?: Record<string, string>) => ({ _global: { templateSettings: documents ? { documents } : undefined, activeModules: PAGE_ON } });

    expect(evaluate(source('termsContent').endpoint, scope())).toBe('/api/modules/sirsoft-page/pages/terms');
    expect(evaluate(source('privacyContent').endpoint, scope())).toBe('/api/modules/sirsoft-page/pages/privacy');

    const custom = scope({ terms: '/page/service-terms', privacy: '/page/privacy-policy?from=register' });
    expect(evaluate(source('termsContent').endpoint, custom)).toBe('/api/modules/sirsoft-page/pages/service-terms');
    expect(evaluate(source('privacyContent').endpoint, custom)).toBe('/api/modules/sirsoft-page/pages/privacy-policy');
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('본문 데이터소스는 페이지 모듈이 켜져 있고 주소가 /page/{약어} 꼴일 때만 둔다(404 삼킴 유지)', () => {
    const allowed = (id: string, documents: Record<string, string> | undefined, modules = PAGE_ON) =>
      evaluate(source(id).if, { _global: { templateSettings: documents ? { documents } : undefined, activeModules: modules } });

    for (const [id, key] of [['termsContent', 'terms'], ['privacyContent', 'privacy']] as const) {
      expect(source(id).if).toContain("_global.activeModules?.includes('sirsoft-page') ?? true");
      expect(source(id).errorHandling?.['404']?.handler).toBe('suppress');
      expect(source(id).auto_fetch).toBe(false);

      expect(allowed(id, undefined)).toBe('true');
      expect(allowed(id, { [key]: '/page/my-doc' })).toBe('true');
      expect(allowed(id, { [key]: '' })).toBe('false');
      expect(allowed(id, { [key]: 'https://example.com/doc' })).toBe('false');
      expect(allowed(id, { [key]: '/board/notice/1' })).toBe('false');
      expect(allowed(id, undefined, ['sirsoft-board'])).toBe('false');
    }
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it.each([
    ['설정도 가용 여부 응답도 없다(옛 코어, 옛 페이지 모듈)', {}],
    ['다른 약어의 /page/ 주소를 골랐다', { documents: { terms: '/page/service-terms', privacy: '/page/privacy-policy' } }],
    ['가용 여부가 true 다', { items: { '/page/terms': true, '/page/privacy': true } }],
  ] as Array<[string, Scene]>)('창 단추를 그린다 — %s', async (_name, scene) => {
    const root = await renderRows(scene);

    for (const kind of ['terms', 'privacy']) {
      expect(el(root, `register_${kind}_view_button`)?.tagName, `${kind} 단추`).toBe('BUTTON');
      expect(el(root, `register_${kind}_view_link`)).toBeNull();
      expect(el(root, `register_${kind}_label`)).toBeNull();
      expect(el(root, `register_${kind}_missing_notice`)).toBeNull();
    }
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('창 단추는 종전처럼 본문을 받은 뒤 창을 연다', () => {
    for (const [kind, ds, modal] of [['terms', 'termsContent', 'termsModal'], ['privacy', 'privacyContent', 'privacyModal']]) {
      const button = findNode(registerForm, (n) => n.id === `register_${kind}_view_button`)!;
      const click = actionsOf(button).find((a: Node) => a.type === 'click')!;
      const steps = asArray<Node>(click.actions);

      expect(click.handler).toBe('sequence');
      expect(steps.map((a: Node) => a.handler)).toEqual(['refetchDataSource', 'openModal']);
      expect(steps[0].params.dataSourceId).toBe(ds);
      expect(steps[1].target).toBe(modal);
    }
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('주소를 비우면 창 단추 대신 글자와 「등록된 문서가 없습니다」 안내를 그린다', async () => {
    const root = await renderRows({ documents: { terms: '', privacy: '' } });

    for (const kind of ['terms', 'privacy']) {
      expect(el(root, `register_${kind}_view_button`)).toBeNull();
      expect(el(root, `register_${kind}_view_link`)).toBeNull();
      expect(el(root, `register_${kind}_label`)).not.toBeNull();
      expect(el(root, `register_${kind}_missing_notice`)).not.toBeNull();
    }
    // 동의 체크박스는 그대로다(문서가 없어도 동의 항목은 서버 계약)
    expect(root.querySelectorAll('[data-testid="groups"] input[type="checkbox"]')).toHaveLength(2);
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('가용 여부가 false 인 문서도 안내로 바뀐다 — true 인 쪽은 창 단추 그대로', async () => {
    const root = await renderRows({ items: { '/page/terms': false, '/page/privacy': true } });

    expect(el(root, 'register_terms_view_button')).toBeNull();
    expect(el(root, 'register_terms_label')).not.toBeNull();
    expect(el(root, 'register_terms_missing_notice')).not.toBeNull();

    expect(el(root, 'register_privacy_view_button')).not.toBeNull();
    expect(el(root, 'register_privacy_missing_notice')).toBeNull();
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('바깥 주소·/page/ 꼴이 아닌 주소는 창 대신 새 창 링크로 그린다', async () => {
    const root = await renderRows({ documents: { terms: 'https://policy.example.com/terms', privacy: '/board/notice/7' } });

    const terms = el(root, 'register_terms_view_link')!;
    expect(terms.tagName).toBe('A');
    expect(terms.getAttribute('href')).toBe('https://policy.example.com/terms');
    expect(terms.getAttribute('target')).toBe('_blank');
    expect(terms.getAttribute('rel')).toBe('noopener noreferrer');
    expect(el(root, 'register_terms_view_button')).toBeNull();
    expect(el(root, 'register_terms_missing_notice')).toBeNull();

    const privacy = el(root, 'register_privacy_view_link')!;
    expect(privacy.getAttribute('href')).toBe('/board/notice/7');
    expect(privacy.getAttribute('target')).toBe('_blank');
    expect(el(root, 'register_privacy_view_button')).toBeNull();
  });

  // @scenario case=register_document_modals
  // @effects register_document_follows_setting
  it('페이지 모듈이 꺼져 있으면 /page/ 문서는 종전처럼 글자만(안내 없음), 바깥 주소 링크는 그대로 그린다', async () => {
    const root = await renderRows({ activeModules: ['sirsoft-board'], documents: { terms: '/page/terms', privacy: 'https://policy.example.com/privacy' } });

    expect(el(root, 'register_terms_view_button')).toBeNull();
    expect(el(root, 'register_terms_label')).not.toBeNull();
    expect(el(root, 'register_terms_missing_notice')).toBeNull();
    expect(el(root, 'register_privacy_view_link')?.getAttribute('href')).toBe('https://policy.example.com/privacy');
  });
});
