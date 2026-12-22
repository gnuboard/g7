// e2e:allow 레이아웃 계약 검증 — 글 읽기만 있는 회원의 상세 화면 실측은 실측 매트릭스(9-2)에서 한다
/**
 * @file board-show-list-gate.test.ts
 * @description 글 상세의 목록 보기 게이트와 받기 실패 처리, 글쓰기 편집기 경합 가드(D5)
 *
 * - 글 상세 데이터 소스 `navigation`(이전/다음 글)·`siblingPosts`(글 보기 아래 목록)는 받기에 실패해도 공통 오류 처리
 *   (토스트·오류 화면)로 번지지 않는다 — 둘 다 `errorHandling.default` 가 지역 상태 표시만 남긴다(결함 ⑪).
 * - `siblingPosts` 는 스스로 부르지 않고(auto_fetch false) 글 응답의 `abilities.can_list` 가 false 가 아닐 때만 부른다.
 * - 상단 [목록] 버튼은 `can_list` 가 false 면 그리지 않는다.
 * - 글쓰기: HTML 편집기 확장점은 권한 정보(`form_meta`)를 받기 전에는 세우지 않는다 — 받기 전에 CKEditor 가 먼저 서면
 *   HTML 권한 없는 사람에게 HTML 편집기가 잠깐 섰다가 바뀐다. 글자 편집기는 `can_use_html === false` 일 때만.
 *
 * @scenario-manifest tests/scenarios/board-list-read-split.yaml
 */

import { describe, it, expect } from 'vitest';
import show from '../../layouts/board/show.json';
import navigationPartial from '../../layouts/partials/board/show/_navigation.json';
import postForm from '../../layouts/partials/board/form/_post_form.json';

const collect = (root: unknown, pred: (n: any) => boolean): any[] => {
  const out: any[] = [];
  const walk = (node: unknown): void => {
    if (Array.isArray(node)) node.forEach(walk);
    else if (node && typeof node === 'object') {
      if (pred(node)) out.push(node);
      Object.values(node as Record<string, unknown>).forEach(walk);
    }
  };
  walk(root);
  return out;
};

/** `{{식}}` 를 주어진 이름들로 평가한다. */
const evalExpr = (expr: string, scope: Record<string, unknown>): unknown => {
  const names = Object.keys(scope);
  return new Function(...names, `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(...names.map((n) => scope[n]));
};

const dataSource = (id: string): any => (show as any).data_sources.find((d: any) => d.id === id);

/** 공통 오류 처리로 번지는 핸들러 — 받기 실패 처리가 이것을 쓰면 오류가 화면으로 번진다 */
const SPREADING_HANDLERS = ['toast', 'showErrorPage', 'redirect', 'redirectToLoginWithReturn', 'openModal'];

describe('글 상세 — 이전/다음 글·아래 목록 받기 실패 (결함 ⑪)', () => {
  // @scenario surface=board_show, access=denied
  // @effects board_show_sibling_sources_fail_silently
  it.each([
    ['navigation', 'navigationFailed'],
    ['siblingPosts', 'siblingPostsFailed'],
  ])('%s 는 errorHandling.default 로 지역 상태(%s)만 남기고 공통 오류 처리로 번지지 않는다', (id, flag) => {
    const ds = dataSource(id);
    expect(ds).toBeTruthy();
    expect(ds.errorHandling).toBeTruthy();
    // 상태 코드별 분기 없이 기본 하나로 모든 실패(401·403·500·네트워크)를 받는다
    expect(Object.keys(ds.errorHandling)).toEqual(['default']);
    const handler = ds.errorHandling.default;
    expect(handler.handler).toBe('setState');
    expect(handler.params.target).toBe('local');
    expect(handler.params[flag]).toBe(true);
    const handlersUsed = collect(ds.errorHandling, (n) => typeof n.handler === 'string').map((n) => n.handler);
    for (const h of SPREADING_HANDLERS) expect(handlersUsed).not.toContain(h);
  });

  // @scenario surface=board_show, access=denied
  // @effects board_show_list_gate
  it('siblingPosts 는 스스로 부르지 않고, 글 응답의 can_list 가 false 가 아닐 때만 부른다', () => {
    const ds = dataSource('siblingPosts');
    expect(ds.auto_fetch).toBe(false);
    // 글 상세 레이아웃 안에서 siblingPosts 를 부르는 곳은 post 성공 처리 한 곳뿐이다
    const callers = collect(show, (n) => n.handler === 'refetchDataSource' && n.params?.dataSourceId === 'siblingPosts');
    expect(callers).toHaveLength(1);
    const post = dataSource('post');
    const gate = collect(post.onSuccess, (n) => n.then?.params?.dataSourceId === 'siblingPosts');
    expect(gate).toHaveLength(1);
    const cond = gate[0].if as string;
    expect(cond).toContain('abilities?.can_list !== false');
    const response = (abilities: Record<string, unknown>) => ({
      data: { data: { board: { use_list_view: true }, abilities } },
    });
    expect(evalExpr(cond, { response: response({ can_list: false, can_read: true }) })).toBe(false);
    expect(evalExpr(cond, { response: response({ can_list: true, can_read: true }) })).toBe(true);
    // 게시판 설정 「글 보기 아래 목록」을 끈 게시판은 can_list 와 무관하게 부르지 않는다
    expect(
      evalExpr(cond, { response: { data: { data: { board: { use_list_view: false }, abilities: { can_list: true } } } } }),
    ).toBe(false);
  });

  // @scenario surface=board_show, access=allowed
  // @effects board_show_list_gate
  it('[목록] 버튼은 can_list 가 false 면 그리지 않는다', () => {
    const buttons = collect(navigationPartial, (n) => n.id === 'nav_list_button');
    expect(buttons).toHaveLength(1);
    const cond = buttons[0].if as string;
    expect(cond).toBe('{{post?.data?.abilities?.can_list !== false}}');
    expect(evalExpr(cond, { post: { data: { abilities: { can_list: false } } } })).toBe(false);
    expect(evalExpr(cond, { post: { data: { abilities: { can_list: true } } } })).toBe(true);
  });
});

describe('글쓰기 — HTML 편집기 경합 가드 (D5)', () => {
  const htmlEditor = collect(postForm, (n) => n.type === 'extension_point' && n.name === 'html_editor');
  const textEditor = collect(
    postForm,
    (n) => n.name === 'HtmlEditor' && String(n.id ?? '').startsWith('content_text_editor_'),
  );
  const scope = (formMeta: unknown) => ({ form_meta: formMeta, content_media_target: { data: {} } });
  const meta = (canUseHtml: boolean) => ({ data: { board: { user_abilities: { can_use_html: canUseHtml } } } });

  // @scenario surface=board_form, access=allowed, access=denied
  // @effects board_form_editor_waits_for_form_meta
  it('HTML 편집기 확장점은 권한 정보(form_meta)를 받기 전에는 세우지 않는다', () => {
    expect(htmlEditor).toHaveLength(1);
    const cond = htmlEditor[0].if as string;
    expect(cond).toContain('form_meta !== undefined');
    expect(cond).toContain('can_use_html !== false');
    expect(evalExpr(cond, scope(undefined))).toBe(false);
    expect(evalExpr(cond, scope(meta(false)))).toBe(false);
    expect(evalExpr(cond, scope(meta(true)))).toBe(true);
  });

  // @scenario surface=board_form, access=denied
  // @effects board_form_text_editor_without_html_permission
  it('글자 편집기는 can_use_html === false 일 때만 서고, 두 편집기는 함께 서지 않는다', () => {
    expect(textEditor).toHaveLength(1);
    const cond = textEditor[0].if as string;
    expect(cond).toContain('can_use_html === false');
    expect(textEditor[0].props.isHtml).toBe(false);
    expect(textEditor[0].props.showHtmlModeToggle).toBe(false);
    expect(evalExpr(cond, scope(undefined))).toBe(false);
    expect(evalExpr(cond, scope(meta(false)))).toBe(true);
    expect(evalExpr(cond, scope(meta(true)))).toBe(false);
    for (const m of [undefined, meta(false), meta(true)]) {
      const both = Boolean(evalExpr(htmlEditor[0].if, scope(m))) && Boolean(evalExpr(cond, scope(m)));
      expect(both).toBe(false);
    }
  });
});
