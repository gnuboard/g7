/**
 * @file board-user-text-raw.test.tsx
 * @description 게시판 계열 화면 — 사용자가 쓴 글자(글 제목·게시판 이름·작성자 이름)에 적힌 `$t:키` 가 번역 문구로 바뀌지 않는다
 *
 * 렌더러는 `{{…}}` 를 값으로 바꾼 뒤 문자열의 `$t:` 를 번역한다. 그래서 사용자 입력을 묶는 바인딩에 `raw:` 접두사가 없으면
 * 제목에 `$t:common.reset` 이라고 적은 글이 「초기화」 로 보인다(보는 사람 언어마다 다른 글자가 된다).
 *
 * 새글 모음 목록은 실제로 그려서(값이 비지 않고 원문 그대로 보이는지) 재고, 나머지 화면의 제목 바인딩은 구운 JSON 에서
 * `raw:` 접두사를 잠근다.
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/board-user-text-raw.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import React from 'react';
import { describe, it, expect, beforeEach } from 'vitest';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';

import listPartial from '../../layouts/partials/board/new/_list.json';
import filterPartial from '../../layouts/partials/board/new/_filter.json';
import koBoard from '../../lang/partial/ko/board.json';
import koCommon from '../../lang/partial/ko/common.json';

const LAYOUTS_DIR = path.resolve(__dirname, '../../layouts');
const PASS_PROPS = ['id', 'className', 'href', 'title', 'alt', 'aria-label', 'data-testid', 'type'];

/** 사용자가 제목·이름에 적은 글자 — 번역 키 모양과 식 모양을 함께 둔다 */
const TITLE = '$t:common.reset 그리고 {{1+1}} $t:board.new.title';
const BOARD_NAME = '$t:common.reset 게시판';
const AUTHOR_NAME = '$t:common.reset';

/**
 * 태그 하나를 그리는 시험용 컴포넌트를 만듭니다.
 *
 * @param tag HTML 태그
 * @returns 컴포넌트
 */
function element(tag: string): React.FC<any> {
  return (props: any) => {
    const dom: Record<string, unknown> = {};
    for (const key of PASS_PROPS) {
      if (props[key] !== undefined) dom[key] = props[key];
    }
    if (tag === 'input') return React.createElement(tag, { ...dom, readOnly: true });
    return React.createElement(tag, dom, props.children ?? props.text);
  };
}

/**
 * 시험용 컴포넌트 레지스트리를 만듭니다.
 *
 * @returns 레지스트리
 */
function setupRegistry(): ComponentRegistry {
  const registry = ComponentRegistry.getInstance();
  const basic = (tag: string, name: string) => ({ component: element(tag), metadata: { name, type: 'basic' } });
  const none = (name: string) => ({ component: () => null, metadata: { name, type: 'basic' } });
  (registry as any).registry = {
    Div: basic('div', 'Div'),
    Span: basic('span', 'Span'),
    P: basic('p', 'P'),
    A: basic('a', 'A'),
    Label: basic('label', 'Label'),
    Button: basic('button', 'Button'),
    Input: basic('input', 'Input'),
    Table: basic('table', 'Table'),
    Thead: basic('thead', 'Thead'),
    Tbody: basic('tbody', 'Tbody'),
    Tr: basic('tr', 'Tr'),
    Th: basic('th', 'Th'),
    Td: basic('td', 'Td'),
    Select: { component: (props: any) => <div data-testid={props['data-testid']} data-options={JSON.stringify(props.options ?? [])} />, metadata: { name: 'Select', type: 'basic' } },
    Icon: none('Icon'),
    Avatar: none('Avatar'),
    Pagination: none('Pagination'),
    // 작성자 이름 메뉴 대역 — 넘겨받은 이름을 그대로 드러낸다
    UserInfo: { component: (props: any) => <span data-testid="user-info">{String(props.author?.name ?? '')}</span>, metadata: { name: 'UserInfo', type: 'composite' } },
    Fragment: { component: ({ children }: { children?: React.ReactNode }) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } },
  };
  return registry;
}

/**
 * 조각 하나를 화면 본문으로 그립니다.
 *
 * @param partial 조각 JSON
 * @param newList 새글 모음 응답
 * @param query 주소 질의
 * @returns 하네스
 */
async function renderPartial(partial: any, newList: Record<string, unknown>, query: Record<string, string> = {}) {
  const { meta: _meta, ...node } = partial;
  const t = createLayoutTest(
    { version: '1.0.0', layout_name: 'board/new', slots: { content: [node] } } as any,
    {
      componentRegistry: setupRegistry(),
      translations: { board: koBoard, common: koCommon },
      queryParams: query,
      initialData: { newList: { data: newList }, $locale: 'ko', $templateId: 'test-template' },
    },
  );
  await t.render();
  return t;
}

const ROW = {
  id: 1,
  type: 'post',
  target_id: 10,
  board_slug: 'free',
  board_name: BOARD_NAME,
  post_id: 10,
  title: TITLE,
  url: '/board/free/10',
  is_secret: false,
  is_reply: false,
  comment_count: 0,
  author: { uuid: 'u-1', name: AUTHOR_NAME, avatar: null, status: 'active', profile_public: true, is_guest: false },
  created_at_formatted: '방금',
  is_new: false,
};

describe('새글 모음 — 사용자가 쓴 글자는 번역되지 않고 원문 그대로 보인다', () => {
  beforeEach(() => {
    setupRegistry();
  });

  // @scenario surface=user_new_list
  // @effects user_text_with_translation_token_is_shown_verbatim
  it('제목·게시판 이름·작성자 이름이 `$t:` 를 담아도 원문 그대로 그려진다 (빈 값도 아니다)', async () => {
    const t = await renderPartial(listPartial, { data: [ROW], abilities: { can_manage: true }, pagination: { current_page: 1, last_page: 1 } });

    const text = (testId: string): string => document.querySelector(`[data-testid="${testId}"]`)?.textContent?.trim() ?? '';

    // 대조군 — 레이아웃이 적어 둔 번역 키는 번역된다
    expect(document.body.textContent).toContain(koBoard.new.table.title);

    expect(text('new-title-link')).toBe(TITLE);
    expect(text('new-title-link-m')).toBe(TITLE);
    expect(text('new-board-link')).toBe(BOARD_NAME);
    expect(text('new-board-m')).toBe(BOARD_NAME);
    expect(document.querySelector('[data-testid="new-title-link"]')?.getAttribute('title')).toBe(TITLE);
    expect(document.querySelector('[data-testid="new-board-link"]')?.getAttribute('title')).toBe(BOARD_NAME);

    const authors = Array.from(document.querySelectorAll('[data-testid="user-info"]')).map((el) => el.textContent);
    expect(authors.length).toBeGreaterThan(0);
    for (const name of authors) {
      expect(name).toBe(AUTHOR_NAME);
    }

    // 표식 글자(번역 면제 표식)가 화면에 남지 않는다
    expect(document.body.innerHTML).not.toMatch(/[﷐-﷔]/);

    t.cleanup();
  });

  // @scenario surface=user_new_list
  // @effects user_text_with_translation_token_is_shown_verbatim
  it('행 선택 칸의 이름표(번역 문구의 매개변수 자리)에도 제목이 원문 그대로 들어간다', async () => {
    const t = await renderPartial(listPartial, { data: [ROW], abilities: { can_manage: true }, pagination: { current_page: 1, last_page: 1 } });

    const label = document.querySelector('[data-testid="new-select-row"]')?.getAttribute('aria-label') ?? '';
    expect(label).toBe(koCommon.select_item.replace('{{name}}', TITLE));

    t.cleanup();
  });

  // @scenario surface=user_new_filter
  // @effects user_text_with_translation_token_is_shown_verbatim
  it('회원 필터 칩의 이름이 원문 그대로 보인다', async () => {
    const t = await renderPartial(
      filterPartial,
      { data: [], query: { user: 'u-1', user_name: AUTHOR_NAME }, available_boards: [], pagination: { total: 0 } },
      { user: 'u-1' },
    );

    const chip = document.querySelector('[data-testid="new-user-chip-label"]')?.textContent?.trim() ?? '';
    expect(chip).toBe(koBoard.new.filter.by_author.replace('{name}', AUTHOR_NAME));

    t.cleanup();
  });
});

describe('게시판 화면 — 글 제목 바인딩은 번역 면제(raw:)로 묶는다', () => {
  /** 글 제목을 글자로 그리는 자리 (구운 JSON 기준, 화면별) */
  const TITLE_BINDINGS: Array<[string, string[]]> = [
    ['partials/board/types/basic/index.json', ['{{raw:post?.title}}']],
    ['partials/board/types/card/index.json', ["{{raw:post?.title ?? ''}}"]],
    ['partials/board/types/gallery/index.json', ['{{raw:post?.title}}']],
    ['partials/board/types/basic/show.json', ["{{raw:post?.data?.title ?? ''}}", "{{raw:post?.data?.parent?.title ?? ''}}"]],
    ['partials/board/show/_reply_section.json', ["{{raw:reply?.title ?? ''}}"]],
    ['partials/board/show/_sibling_list.json', ['{{raw:sibling.title}}']],
    ['partials/board/popular/_popular_item.json', ['{{raw:post.title}}']],
    ['partials/home/_board_summary.json', ['{{raw:post.title}}']],
    ['partials/board/form/_parent_post.json', ['{{raw:form_meta?.data?.parent_post?.title}}']],
  ];

  // @scenario surface=user_board_screens
  // @effects post_title_bindings_are_raw
  it.each(TITLE_BINDINGS)('%s 의 제목 글자 바인딩에 raw: 가 붙어 있다', (file, bindings) => {
    const raw = fs.readFileSync(path.resolve(LAYOUTS_DIR, file), 'utf8');

    for (const binding of bindings) {
      expect(raw).toContain(JSON.stringify(binding).slice(1, -1));
    }
    // 글자 노드(text)에 raw 없는 제목 바인딩이 남아 있지 않다
    expect(raw).not.toMatch(/"text": "\{\{(?!raw:)[^"]*\btitle\b(?! *[=!]=)[^"]*\}\}"/);
  });
});

describe('홈 최근 게시글 카드 — 위젯에 넘기는 글 목록', () => {
  // @scenario surface=user_board_screens
  // @effects widget_post_list_prop_is_raw
  it('최신글 위젯의 posts 를 번역 면제(raw:)로 넘긴다', () => {
    // 엔진은 컴포넌트 props 를 번역 단계에 통과시킨다 — 위젯 안에서 제목을 그리기 전에 줄 데이터의 `$t:` 가 번역돼 버리므로
    // 글 목록을 넘기는 prop 자체를 raw 로 묶는다(위젯이 그리는 글자는 전부 사용자 입력이다).
    const raw = fs.readFileSync(path.resolve(LAYOUTS_DIR, 'partials/home/_recent_posts.json'), 'utf8');

    expect(raw).toContain('"posts": "{{raw:recent_posts.data ?? []}}"');
  });
});

describe('인기 검색어·글쓰기 안내 — 방문자·회원이 정한 글자', () => {
  // @scenario surface=user_board_screens
  // @effects popular_search_term_props_are_raw
  it.each([
    ['partials/_popular_searches.json', 'terms', 1],
    ['partials/search/_search_input.json', 'popularTerms', 1],
    ['_user_base.json', 'popularTerms', 1],
    ['_user_base.json', 'popularSearches', 1],
  ] as Array<[string, string, number]>)('%s 의 %s 는 검색어 목록을 raw: 로 넘긴다', (file, prop, count) => {
    const raw = fs.readFileSync(path.resolve(LAYOUTS_DIR, file), 'utf8');
    const values = [...raw.matchAll(new RegExp(`"${prop}": "(\\{\\{[^"]*popular_searches\\?\\.data[^"]*)"`, 'g'))].map((m) => m[1]);

    expect(values).toHaveLength(count);
    values.forEach((value) => expect(value).toMatch(/^\{\{raw:/));
  });

  // @scenario surface=user_board_screens
  // @effects author_display_notice_is_raw
  it('글쓰기 화면의 보이는 이름 안내를 raw: 로 묶는다', () => {
    const raw = fs.readFileSync(path.resolve(LAYOUTS_DIR, 'partials/board/form/_post_form.json'), 'utf8');
    const values = [...raw.matchAll(/"text": "(\{\{[^"]*board\.author_display\.notice[^"]*)"/g)].map((m) => m[1]);

    expect(values).toHaveLength(1);
    expect(values[0]).toMatch(/^\{\{raw:/);
  });
});
