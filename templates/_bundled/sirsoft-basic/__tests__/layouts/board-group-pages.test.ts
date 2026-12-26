// e2e:allow 레이아웃 계약(데이터 소스·구획 계산·분기) 검증 — 화면 동작은 게시판 모듈 1.3.3 브라우저 실측이 본다
/**
 * @file board-group-pages.test.ts
 * @description 게시판 그룹 사용자 화면 — 그룹 메인(/boards/group/:slug)과 게시판 모음(/boards)의 그룹 구획
 *
 * - 그룹 메인: 그룹 API 와 그룹 최근글 API(board_group=slug, group=true), 401 로그인 유도·403/404 오류 화면
 * - 게시판 모음: 그룹이 없으면(meta.groups 없음) 지금까지의 한 덩어리 격자 그대로, 있으면 그룹 순서 + 「기타」, 빈 구획 생략
 *
 * @scenario-manifest modules/_bundled/sirsoft-board/tests/scenarios/board-group-public.yaml
 */

import { describe, it, expect } from 'vitest';
import groupLayout from '../../layouts/board/group.json';
import boardsLayout from '../../layouts/board/boards.json';
import boardCard from '../../layouts/partials/board/group/_board_latest_card.json';
import routes from '../../routes.json';

type Node = Record<string, any>;

/** 트리에서 조건에 맞는 노드를 모두 모은다 */
function collect(node: unknown, pred: (n: Node) => boolean, out: Node[] = []): Node[] {
  if (Array.isArray(node)) {
    node.forEach((v) => collect(v, pred, out));
    return out;
  }
  if (node && typeof node === 'object') {
    if (pred(node as Node)) out.push(node as Node);
    Object.values(node).forEach((v) => collect(v, pred, out));
  }
  return out;
}

/** `{{ ... }}` 표현식을 주어진 이름들로 평가한다 */
function evaluate(raw: unknown, scope: Record<string, unknown>): unknown {
  const expr = String(raw).trim().replace(/^\{\{(raw:)?/, '').replace(/\}\}$/, '');
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), `return (${expr});`)(...Object.values(scope));
}

describe('그룹 메인', () => {
  const sources = (groupLayout as Node).data_sources as Node[];

  // @scenario surface=user_layout
  // @effects group_main_statuses
  it('라우트가 게시판 단건 라우트보다 먼저 등록된다', () => {
    const list = JSON.stringify(routes);
    expect(list.indexOf('/boards/group/:slug')).toBeGreaterThan(-1);
    expect(list.indexOf('/boards/group/:slug')).toBeLessThan(list.indexOf('/board/:slug'));
  });

  // @scenario surface=user_layout
  // @effects recent_posts_by_group
  it('그룹 API 와 그룹 최근글 API 를 부른다', () => {
    const group = sources.find((s) => s.id === 'boardGroup')!;
    const latest = sources.find((s) => s.id === 'groupLatest')!;
    expect(group.endpoint).toBe('/api/modules/sirsoft-board/boards/groups/{{route.slug}}');
    expect(latest.params).toMatchObject({ board_group: '{{route.slug}}', group: true, limit: 5 });
  });

  // @scenario surface=user_layout
  // @effects group_main_statuses
  it('401 은 로그인으로, 403·404 는 오류 화면으로 보낸다', () => {
    const handling = sources.find((s) => s.id === 'boardGroup')!.errorHandling;
    expect(JSON.stringify(handling['401'])).toContain('redirectToLoginWithReturn');
    expect(handling['403'].handler).toBe('showErrorPage');
    expect(handling['404'].handler).toBe('showErrorPage');
  });

  // @scenario surface=user_layout
  // @effects group_main_statuses
  it('그 밖의 받기 실패는 게시판 목록과 같은 오류 안내·새로고침을 보이고, 화면에 들어올 때 표시를 비운다(부채 D3)', () => {
    const group = sources.find((s) => s.id === 'boardGroup')!;
    expect(group.onError).toEqual([expect.objectContaining({ handler: 'setState', params: { target: 'global', boardGroupLoadFailed: true } })]);
    expect((groupLayout as Node).init_actions).toEqual(
      expect.arrayContaining([expect.objectContaining({ handler: 'setState', params: { target: 'global', boardGroupLoadFailed: false } })]),
    );

    const failed = collect(groupLayout, (n) => n.props?.['data-testid'] === 'board-group-load-failed')[0];
    expect(failed).toBeTruthy();
    expect(evaluate(failed.if, { _global: { boardGroupLoadFailed: true }, boardGroup: undefined })).toBe(true);
    expect(evaluate(failed.if, { _global: { boardGroupLoadFailed: false }, boardGroup: undefined })).toBe(false);
    expect(evaluate(failed.if, { _global: { boardGroupLoadFailed: true }, boardGroup: { data: { id: 1 } } })).toBe(false);
    const text = JSON.stringify(failed);
    expect(text).toContain('$t:board.error_title');
    expect(text).toContain('"handler":"refresh"');
  });
});

describe('그룹 메인 화면 구성', () => {
  const byTestId = (root: unknown, id: string) => collect(root, (n) => n.props?.['data-testid'] === id)[0];
  const header = byTestId(groupLayout, 'board-group-header');
  const cards = byTestId(groupLayout, 'board-group-cards');
  const cardIteration = collect(cards, (n) => n.iteration?.item_var === 'groupBoard')[0];
  const empty = byTestId(groupLayout, 'board-group-empty');
  const latest = collect(boardCard, (n) => n.name === 'sirsoft-board.LatestPosts')[0];
  const group = { name: '공지 모음', description: '운영 공지를 모았습니다', boards: [{ slug: 'notice', name: '공지' }, { slug: 'event', name: '이벤트' }] };

  // @scenario surface=user_layout
  // @effects group_main_statuses
  it('머리에 그룹 이름과 설명을 보이고, 설명이 없으면 설명 줄을 그리지 않는다', () => {
    const title = byTestId(header, 'board-group-title');
    expect(evaluate(title.text, { boardGroup: { data: group } })).toBe('공지 모음');
    const desc = collect(header, (n) => n.name === 'P')[0];
    expect(evaluate(desc.if, { boardGroup: { data: group } })).toBe(true);
    expect(evaluate(desc.text, { boardGroup: { data: group } })).toBe('운영 공지를 모았습니다');
    expect(evaluate(desc.if, { boardGroup: { data: { ...group, description: null } } })).toBe(false);
  });

  // @scenario surface=user_layout
  // @effects recent_posts_by_group
  it('읽을 수 있는 게시판마다 카드 한 장 — 이름과 그 게시판 목록으로 가는 「더보기」', () => {
    expect(evaluate(cardIteration.iteration.source, { boardGroup: { data: group } })).toEqual(group.boards);
    expect(cardIteration.children).toEqual([{ partial: 'partials/board/group/_board_latest_card.json' }]);
    const name = collect(boardCard, (n) => n.name === 'H2')[0];
    expect(evaluate(name.text, { groupBoard: group.boards[1] })).toBe('이벤트');
    const more = collect(boardCard, (n) => n.name === 'A')[0];
    expect(more.props.href).toBe('/board/{{groupBoard.slug}}');
    expect(JSON.stringify(more.children)).toContain('$t:common.more');
    expect(more.actions?.[0]?.handler).toBe('navigate');
  });

  // @scenario surface=user_layout
  // @effects recent_posts_by_group
  it('카드는 묶음 응답에서 제 게시판 몫만 받고, 글이 없는 게시판은 빈 목록 + 빈 문구다', () => {
    const groupLatest = { data: [{ board: { slug: 'notice' }, posts: [{ id: 1 }, { id: 2 }] }] };
    expect(evaluate(latest.props.posts, { groupLatest, groupBoard: { slug: 'notice' } })).toEqual([{ id: 1 }, { id: 2 }]);
    expect(evaluate(latest.props.posts, { groupLatest, groupBoard: { slug: 'event' } })).toEqual([]);
    // 받는 중에는 빈 문구 대신 받는 중 표시
    expect(evaluate(latest.props.loading, { groupLatest: undefined })).toBe(true);
    // 묶음 상한을 넘어 최근 글을 받지 못한 게시판은 「글 없음」이라고 하지 않는다. 값이 없는 옛 응답은 종전 문구다
    const emptyText = (board: Node) => evaluate(latest.props.emptyText, { groupLatest, groupBoard: board, $t: (k: string) => k });
    expect(emptyText({ slug: 'x', recent_included: false })).toBe('board.group.recent_not_included');
    expect(emptyText({ slug: 'x', recent_included: true })).toBe('board.group.no_posts');
    expect(emptyText({ slug: 'x' })).toBe('board.group.no_posts');
    expect(evaluate(latest.props.loading, { groupLatest })).toBe(false);
  });

  // @scenario surface=user_layout
  // @effects group_main_statuses
  it('읽을 수 있는 게시판이 하나도 없으면 빈 상태를 보이고, 받기 전에는 보이지 않는다', () => {
    expect(evaluate(empty.if, { boardGroup: { data: { ...group, boards: [] } } })).toBe(true);
    expect(evaluate(empty.if, { boardGroup: { data: group } })).toBe(false);
    expect(evaluate(empty.if, { boardGroup: undefined })).toBe(false);
    expect(JSON.stringify(empty)).toContain('$t:board.group.empty');
  });
});

describe('게시판 모음 그룹 구획', () => {
  const sections = collect(boardsLayout, (n) => n.props?.['data-testid'] === 'boards-group-sections')[0];
  const iteration = collect(sections, (n) => n.iteration?.item_var === 'section')[0].iteration;
  const plain = collect(boardsLayout, (n) => typeof n.if === 'string' && n.if.includes('!(boardList?.meta?.groups ?? []).length'))[0];

  const boardList = (groups: Node[] | undefined, data: Node[]) => ({ boardList: { data, ...(groups ? { meta: { groups } } : {}) } });

  // @scenario surface=user_layout
  // @effects no_group_site_parity
  it('그룹이 없는 사이트는 지금까지의 격자만 그린다(수용 기준 1)', () => {
    const scope = boardList(undefined, [{ slug: 'free', group: null }]);
    expect(evaluate(plain.if, scope)).toBe(true);
    expect(evaluate(sections.if, scope)).toBe(false);
    // 빈 groups 배열도 그룹 없는 사이트와 같다
    const emptyGroups = boardList([], [{ slug: 'free', group: null }]);
    expect(evaluate(plain.if, emptyGroups)).toBe(true);
    expect(evaluate(sections.if, emptyGroups)).toBe(false);
  });

  // @scenario surface=user_layout
  // @effects board_index_groups_meta_visible_only
  it('그룹 순서대로 구획을 만들고 그룹 없는 게시판은 「기타」로, 빈 구획은 뺀다', () => {
    const scope = boardList(
      [{ slug: 'b' }, { slug: 'a' }, { slug: 'empty' }],
      [
        { slug: 'free', group: null },
        { slug: 'a1', group: { slug: 'a' } },
        { slug: 'b1', group: { slug: 'b' } },
        { slug: 'hidden', group: { slug: 'not-visible' } },
      ],
    );
    const result = evaluate(iteration.source, scope) as Node[];

    expect(result.map((s) => s.key)).toEqual(['b', 'a', '__etc']);
    expect(result[2].boards.map((b: Node) => b.slug)).toEqual(['free', 'hidden']);
    expect(evaluate(plain.if, scope)).toBe(false);
  });
});
