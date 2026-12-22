// e2e:allow 레이아웃 계약 검증 — 브라우저 실측(목록만·읽기만 계정)은 실측 매트릭스 T1~T4 에서 함께 한다
/**
 * @file board-list-read-split.test.ts
 * @description 게시판 목록 보기·글 읽기 분리와 답변·HTML 권한의 사용자 화면 계약
 *
 * - 글 상세 403: 공통 오류 화면 대신 게시판 거부 조각에 서버 문구를 싣고, `list_only` 일 때만 [목록] 둘째 줄을 보인다
 * - 글 보기 아래 목록(siblingPosts)·[목록] 버튼은 목록 보기(can_list)가 있을 때만
 * - [답변] 버튼은 답변글 작성(can_write_reply)으로 판정
 * - 글쓰기: HTML 사용 권한이 없으면 글자 편집기, 강등된 글에는 경고 띠
 * - 상품 문의 탭: 목록 보기 없음(list_denied)·글 읽기 없음(content_hidden) 안내
 *
 * @scenario-manifest tests/scenarios/board-list-read-split.yaml
 */

import { describe, it, expect } from 'vitest';
import { asArray } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import index from '../../layouts/board/index.json';
import show from '../../layouts/board/show.json';
import accessDenied from '../../layouts/partials/board/_access_denied.json';
import navigation from '../../layouts/partials/board/show/_navigation.json';
import basicShow from '../../layouts/partials/board/types/basic/show.json';
import postForm from '../../layouts/partials/board/form/_post_form.json';
import qna from '../../layouts/partials/shop/detail/_tab_qna.json';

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

describe('글 상세 — 읽기 권한 없음(403)', () => {
  const post = (show as any).data_sources.find((d: any) => d.id === 'post');

  // @scenario surface=board_show, access=denied
  // @effects board_show_403_server_message
  it('403 은 거부 상태에 서버 문구와 list_only 를 담는다', () => {
    const h = post.errorHandling['403'];
    expect(h.handler).toBe('setState');
    expect(h.params.boardDenied).toContain('error?.message');
    expect(h.params.boardDenied).toContain('list_only === true');
  });

  // @scenario surface=board_show, access=denied
  // @effects board_show_403_server_message
  it('다른 게시판·다른 글로 넘어오면 앞 화면의 거부 상태를 받기 전에 비우고, 받으면 다시 비운다', () => {
    // 같은 레이아웃이면 엔진이 `_local` 을 남긴다 — 비우지 않으면 새 목록이 올 때까지 앞 게시판의 거부 문구가 보인다
    const clears = (a: any): boolean => a.handler === 'setState' && a.params.target === 'local' && a.params.boardDenied === null;
    for (const [layout, sourceId] of [[index, 'posts'], [show, 'post']] as const) {
      expect(asArray<any>((layout as any).init_actions).filter(clears), `${sourceId} 들어올 때`).toHaveLength(1);
      const source = (layout as any).data_sources.find((d: any) => d.id === sourceId);
      expect(asArray<any>(source.onSuccess).filter(clears), `${sourceId} 받았을 때`).toHaveLength(1);
    }
  });

  // @scenario surface=board_show, access=denied
  // @effects board_show_403_server_message
  it('거부 상태면 거부 조각을, 아니면 본문을 그린다', () => {
    expect(collect(show, (n) => n.if === '{{!!_local.boardDenied}}')).toHaveLength(1);
    expect(collect(show, (n) => n.if === '{{!_local.boardDenied}}')).toHaveLength(1);
    const text = JSON.stringify(accessDenied);
    expect(text).toContain('boardDenied?.message');
    expect(text).toContain('list_only === true');
  });

  // @scenario surface=board_show, access=denied
  // @effects board_show_403_server_message
  it('둘째 줄 「이 게시판은 목록만 볼 수 있습니다.」는 list_only 일 때만 그린다', () => {
    // 첫 줄(서버 문구) 바로 다음 형제가 둘째 줄이고, 그 노드 자체가 list_only 조건을 가진다 —
    // 같은 조건을 가진 [목록] 링크가 있어도 둘째 줄 노드의 조건·문구가 빠지면 이 시험이 잡는다
    const [second] = collect(accessDenied, (n) => n.text === '$t:board.access_denied.list_only');
    expect(second).toBeDefined();
    expect(second.if).toBe('{{_local.boardDenied?.list_only === true}}');
    const parent = collect(accessDenied, (n) => Array.isArray(n.children) && n.children.includes(second))[0];
    const idx = parent.children.indexOf(second);
    expect(parent.children[idx - 1].text).toContain('boardDenied?.message');
  });

  // @scenario surface=board_show, access=denied
  // @effects board_show_list_gate
  it('글 보기 아래 목록과 [목록] 버튼은 can_list 로 막는다', () => {
    expect(JSON.stringify(show)).toContain('response.data.data.abilities?.can_list !== false');
    expect(collect(navigation, (n) => String(n.if ?? '').includes('can_list !== false'))).toHaveLength(1);
  });
});

describe('답변·HTML 권한', () => {
  // @scenario surface=board_show, access=denied
  // @effects board_reply_button_uses_write_reply
  it('[답변] 버튼은 can_write_reply 로 판정한다', () => {
    const text = JSON.stringify(basicShow);
    expect(text).toContain('can_write_reply');
  });

  // @scenario surface=board_form, access=denied
  // @effects board_form_text_editor_without_html_permission
  it('HTML 권한이 없으면 글자 편집기, 강등된 글에는 경고 띠', () => {
    expect(collect(postForm, (n) => n.name === 'html_editor' && String(n.if).includes('can_use_html !== false'))).toHaveLength(1);
    const text = collect(postForm, (n) => n.name === 'HtmlEditor' && String(n.if).includes('can_use_html === false'));
    expect(text).toHaveLength(1);
    expect(text[0].props.isHtml).toBe(false);
    expect(collect(postForm, (n) => n.id === 'post_form_html_downgraded' && String(n.if).includes('html_downgraded === true'))).toHaveLength(1);
    // 띠는 수정 화면 위 — 제목 입력보다 먼저 나온다(D6·5-4)
    const order = collect(postForm, (n) => n.id === 'post_form_html_downgraded' || n.props?.name === 'title');
    expect(order.map((n) => n.id ?? n.props?.name)[0]).toBe('post_form_html_downgraded');
    expect(order.some((n) => n.props?.name === 'title')).toBe(true);
  });
});

describe('상품 문의 탭 (D20)', () => {
  // @scenario surface=shop_qna, access=denied
  // @effects qna_list_denied_notice
  it('목록 보기가 없으면 안내를 보이고 남의 행을 숨긴다', () => {
    const notice = collect(qna, (n) => n.id === 'qna_list_denied');
    expect(notice).toHaveLength(1);
    expect(notice[0].if).toContain('list_denied === true');
    expect(JSON.stringify(notice[0])).toContain('$t:shop.qna.list_denied');
    expect(collect(qna, (n) => String(n.if ?? '').startsWith('{{item.is_owner || (qna.data.meta.board_settings?.list_denied !== true'))).toHaveLength(1);
  });

  // @scenario surface=shop_qna, access=denied
  // @effects qna_content_hidden_notice
  it('글 읽기가 없으면 남의 문의 내용 대신 안내를 보인다', () => {
    const hidden = collect(qna, (n) => String(n.id ?? '').startsWith('qna_content_hidden_'));
    expect(hidden).toHaveLength(1);
    expect(hidden[0].if).toContain('content_hidden === true');
    expect(JSON.stringify(hidden[0])).toContain('$t:shop.qna.content_hidden');
  });

  // @scenario surface=shop_qna, access=allowed
  // @effects qna_list_denied_notice, qna_content_hidden_notice
  it('목록 보기·글 읽기가 있으면(표식 거짓) 안내 없이 남의 행과 내용을 그대로 보인다', () => {
    // 레이아웃의 조건식을 그대로 평가한다 — 표식이 거짓인 응답(기본 권한)에서 안내·숨김이 하나도 켜지지 않아야 한다
    const run = (expr: string, scope: Record<string, unknown>): unknown => {
      const body = expr.replace(/^\{\{|\}\}$/g, '');
      return new Function(...Object.keys(scope), `return (${body});`)(...Object.values(scope));
    };
    const qnaData = { data: { meta: { board_settings: { list_denied: false, content_hidden: false }, abilities: { can_update: false } } } };
    const item = { id: 7, is_owner: false, title: '제목', content: '본문' };
    const scope = { qna: qnaData, item, _local: { qnaOpenId: 7 } };

    const notice = collect(qna, (n) => n.id === 'qna_list_denied')[0];
    expect(run(notice.if, scope)).toBe(false);
    const row = collect(qna, (n) => String(n.if ?? '').startsWith('{{item.is_owner || (qna.data'))[0];
    expect(run(row.if, scope)).toBe(true);
    const hidden = collect(qna, (n) => String(n.id ?? '').startsWith('qna_content_hidden_'))[0];
    expect(run(hidden.if, scope)).toBe(false);
  });

  // @scenario surface=shop_qna, access=denied
  // @effects qna_list_denied_notice, qna_content_hidden_notice
  it('서버가 행 단위로 비운 문의는 게시판 표식이 거짓이어도 숨기거나 안내한다 — 문의 관리 권한자도 같다', () => {
    const run = (expr: string, scope: Record<string, unknown>): unknown =>
      new Function(...Object.keys(scope), `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(...Object.values(scope));
    const rowIf = collect(qna, (n) => String(n.if ?? '').startsWith('{{item.is_owner || (qna.data'))[0].if;
    const hiddenIf = collect(qna, (n) => String(n.id ?? '').startsWith('qna_content_hidden_'))[0].if;
    const bodyIf = collect(qna, (n) => String(n.if ?? '').startsWith('{{_local.qnaOpenId === item.id && (!item.is_secret'))[0].if;
    const scope = (item: Record<string, unknown>, canUpdate: boolean) => ({
      qna: { data: { meta: { board_settings: { list_denied: false, content_hidden: false }, abilities: { can_update: canUpdate } } } },
      item: { id: 7, is_owner: false, is_secret: false, title: '제목', content: '본문', ...item },
      _local: { qnaOpenId: 7 },
    });
    for (const canUpdate of [false, true]) {
      expect(run(rowIf, scope({ title: null, content: null }, canUpdate)), '제목까지 비운 행').toBe(false);
      expect(run(hiddenIf, scope({ content: null }, canUpdate)), '본문을 비운 행의 안내').toBe(true);
      expect(run(bodyIf, scope({ content: null }, canUpdate)), '빈 본문은 그리지 않는다').toBe(false);
      expect(run(rowIf, scope({ title: null, is_owner: true }, canUpdate)), '본인 문의').toBe(true);
      expect(run(bodyIf, scope({}, canUpdate)), '볼 수 있는 문의').toBe(true);
    }
    // 열람 권한 없는 비밀글은 종전 비밀글 처리 그대로다
    expect(run(hiddenIf, scope({ content: null, is_secret: true }, false))).toBe(false);
  });
});
