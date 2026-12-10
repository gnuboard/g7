/**
 * @file template-settings-page-options-raw.test.tsx
 * @description 템플릿 설정 「문서」 탭의 페이지 고르기 후보 — 페이지 제목을 번역하지 않고 원문 그대로 넘긴다
 *
 * 페이지 제목은 운영자가 쓴 글자다. 엔진은 컴포넌트 props 를 번역 단계에 통과시키므로, 후보 목록을 보통 바인딩으로
 * 넘기면 제목 안의 `$t:키` 꼴 글자가 번역돼(예: `$t:common.save` → 「저장」) 고르기 목록에 다른 글자로 보인다.
 * 후보는 번역 면제 바인딩(`raw:`)으로 넘긴다. 설정 화면 레이아웃의 실제 바인딩 식을 엔진으로 풀어 잰다.
 *
 * @vitest-environment jsdom
 */

import React from 'react';
import { describe, it, expect, beforeEach } from 'vitest';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';

import settingsLayout from '../../settings/template_settings.json';

type Node = Record<string, any>;

/**
 * 트리에서 설정 화면 컴포넌트 노드를 찾습니다.
 *
 * @param tree 레이아웃 트리
 * @returns 노드 (없으면 undefined)
 */
function findScreen(tree: unknown): Node | undefined {
  if (Array.isArray(tree)) {
    for (const child of tree) {
      const found = findScreen(child);
      if (found) return found;
    }
    return undefined;
  }
  if (tree && typeof tree === 'object') {
    const node = tree as Node;
    if (node.props && typeof node.props.pageOptions === 'string') return node;
    for (const value of Object.values(node)) {
      const found = findScreen(value);
      if (found) return found;
    }
  }
  return undefined;
}

const TITLE = 'qa <b>특수</b> & {{x}} $t:common.save';

/**
 * 받은 후보의 제목을 그대로 적는 시험용 컴포넌트를 등록합니다.
 *
 * @returns 레지스트리
 */
function setupRegistry(): ComponentRegistry {
  const registry = ComponentRegistry.getInstance();
  (registry as any).registry = {
    Div: { component: ({ children }: { children?: React.ReactNode }) => <div>{children}</div>, metadata: { name: 'Div', type: 'basic' } },
    Fragment: { component: ({ children }: { children?: React.ReactNode }) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } },
    Probe: {
      component: (props: any) => (
        <div data-testid="probe">{JSON.stringify((props.pageOptions ?? []).map((page: any) => page.title))}</div>
      ),
      metadata: { name: 'Probe', type: 'composite' },
    },
  };
  return registry;
}

describe('템플릿 설정 — 페이지 고르기 후보는 번역하지 않는다', () => {
  beforeEach(() => {
    setupRegistry();
  });

  // @scenario case=settings_layout
  // @effects page_picker_options_keep_page_titles_untranslated
  it('설정 화면에 넘기는 페이지 후보의 제목은 `$t:키` 꼴 글자가 있어도 원문 그대로다', async () => {
    const screen = findScreen(settingsLayout);
    expect(screen, '설정 화면 컴포넌트 노드').toBeTruthy();

    const t = createLayoutTest(
      {
        version: '1.0.0',
        layout_name: 'probe',
        slots: { content: [{ type: 'basic', name: 'Div', children: [{ type: 'composite', name: 'Probe', props: { pageOptions: screen!.props.pageOptions } }] }] },
      } as any,
      {
        componentRegistry: setupRegistry(),
        translations: { common: { save: '저장' } },
        initialData: {
          document_pages: { data: { data: [{ slug: 'p4', title: TITLE, published: true }, { slug: 'about', title: '소개', published: true }] } },
          $locale: 'ko',
          $templateId: 'test-template',
        },
      },
    );
    await t.render();

    const titles = JSON.parse(document.querySelector('[data-testid="probe"]')!.textContent ?? '[]');
    expect(titles).toEqual([TITLE, '소개']);

    t.cleanup();
  });
});
