// e2e:allow 레이아웃 계약 검증 — 목록만 있는 비회원의 실제 목록 화면은 sirsoft-board Playwright board-list-read-split.spec.ts 가 잰다
/**
 * @file board-list-only-fields.test.ts
 * @description 목록 보기만 있는 사람의 게시판 목록 3종 — 미리보기·썸네일 자리
 *
 * 서버는 목록 보기만 있는 행의 `content_preview`·`thumbnail` 을 빈 값으로 보낸다(ListOnlyRowFieldsTest).
 * 화면은 그 빈 값을 이렇게 그린다.
 *
 * - 카드형: 미리보기가 빈 값이면 그 줄을 그리지 않는다. 썸네일 자리(고정 높이 칸)는 늘 그리고, 썸네일이 비면
 *   「이미지 없음」 바탕(`$t:userinfo.no_image`)을 그린다 — 격자 높이를 유지한다(D19).
 * - 갤러리형: 미리보기 줄이 없다. 썸네일 자리(4:3 칸)는 늘 그리고, 썸네일이 비면 이미지 없는 글의 바탕을 그린다(D19).
 * - 기본형: 미리보기·썸네일 자리를 아예 그리지 않는다 — 빈 값이 와도 자리가 생기지 않는다.
 *
 * 조건식은 레이아웃 JSON 에서 읽어 그대로 평가한다(식을 바꾸면 이 시험이 먼저 운다).
 *
 * @scenario-manifest tests/scenarios/board-list-read-split.yaml
 */

import { describe, it, expect } from 'vitest';
import basicIndex from '../../layouts/partials/board/types/basic/index.json';
import cardIndex from '../../layouts/partials/board/types/card/index.json';
import galleryIndex from '../../layouts/partials/board/types/gallery/index.json';

/** 조건을 만족하는 노드와 그 조상 목록을 모은다. */
const collectWithAncestors = (root: unknown, pred: (n: any) => boolean): Array<{ node: any; ancestors: any[] }> => {
  const out: Array<{ node: any; ancestors: any[] }> = [];
  const walk = (node: unknown, ancestors: any[]): void => {
    if (Array.isArray(node)) node.forEach((c) => walk(c, ancestors));
    else if (node && typeof node === 'object') {
      if (pred(node)) out.push({ node, ancestors });
      Object.values(node as Record<string, unknown>).forEach((v) => {
        if (v && typeof v === 'object') walk(v, [...ancestors, node]);
      });
    }
  };
  walk(root, []);
  return out;
};

/** `{{식}}` 를 post·posts 문맥에서 평가한다. */
const evalIf = (expr: string, post: Record<string, unknown>, posts: unknown = { data: { abilities: {} } }): unknown =>
  new Function('post', 'posts', `return (${expr.replace(/^\{\{|\}\}$/g, '')});`)(post, posts);

/** 목록만 있는 사람이 받는 행 — 서버가 본문 필드를 비운다 */
const listOnlyRow = { id: 11, title: '질문드립니다', content_preview: '', thumbnail: null, extra_fields: [], is_secret: false };
/** 글 읽기도 있는 사람이 받는 행 */
const readableRow = { id: 11, title: '질문드립니다', content_preview: '본문 첫 줄', thumbnail: '/storage/t.jpg', extra_fields: [], is_secret: false };

/** 썸네일 칸 — 이미지(Img src=post.thumbnail)를 품은 가장 가까운 조상 Div */
const thumbnailSlot = (layout: unknown) => {
  const imgs = collectWithAncestors(layout, (n) => n.name === 'Img' && String(n.props?.src ?? '').includes('post?.thumbnail'));
  expect(imgs).toHaveLength(1);
  const { node: img, ancestors } = imgs[0];
  const slot = ancestors[ancestors.length - 1];
  return { img, slot, ancestors };
};

describe('카드형 목록 — 목록만 있는 행', () => {
  // @scenario surface=board_list, access=denied
  // @effects board_list_only_hides_empty_preview
  it('미리보기 줄은 content_preview 가 빈 값이면 그리지 않는다(비밀글 조건은 그대로 함께 본다)', () => {
    const previews = collectWithAncestors(cardIndex, (n) => String(n.props?.content ?? '').includes('post?.content_preview'));
    expect(previews).toHaveLength(1);
    const cond = String(previews[0].node.if);
    expect(cond).toContain('post?.content_preview &&');
    // 비밀글 미열람 조건을 재사용한다(B-6 「비밀글 처리와 같은 조건」)
    expect(cond).toContain('post?.is_secret && !(post?.is_author');
    expect(evalIf(cond, listOnlyRow)).toBeFalsy();
    expect(evalIf(cond, { ...listOnlyRow, content_preview: null })).toBeFalsy();
    expect(evalIf(cond, readableRow)).toBeTruthy();
  });

  // @scenario surface=board_list, access=denied
  // @effects board_list_card_gallery_keep_thumbnail_slot
  it('썸네일 칸은 조건 없이 그리고, 비면 「이미지 없음」 바탕을 그린다', () => {
    const { img, slot, ancestors } = thumbnailSlot(cardIndex);
    // 칸과 그 조상에는 썸네일 유무 조건이 없다 — 자리가 늘 남는다
    for (const a of ancestors) expect(String(a.if ?? '')).not.toContain('thumbnail');
    expect(slot.props.className).toContain('h-48');
    expect(evalIf(img.if, listOnlyRow)).toBeFalsy();
    const placeholders = (slot.children as any[]).filter((c) => c.if === '{{!post?.thumbnail}}');
    expect(placeholders).toHaveLength(1);
    expect(evalIf(placeholders[0].if, listOnlyRow)).toBe(true);
    expect(evalIf(placeholders[0].if, readableRow)).toBe(false);
    expect(JSON.stringify(placeholders[0])).toContain('$t:userinfo.no_image');
    expect(placeholders[0].props.className).toContain('w-full h-full');
  });
});

describe('갤러리형 목록 — 목록만 있는 행', () => {
  // @scenario surface=board_list, access=denied
  // @effects board_list_only_hides_empty_preview
  it('미리보기 줄이 없다', () => {
    expect(JSON.stringify(galleryIndex)).not.toContain('content_preview');
  });

  // @scenario surface=board_list, access=denied
  // @effects board_list_card_gallery_keep_thumbnail_slot
  it('썸네일 칸(4:3)은 조건 없이 그리고, 비면 이미지 없는 글의 바탕을 그린다', () => {
    const { img, slot, ancestors } = thumbnailSlot(galleryIndex);
    for (const a of ancestors) expect(String(a.if ?? '')).not.toContain('thumbnail');
    // 칸의 높이는 반복 카드의 4:3 비율이 정한다
    expect(ancestors.some((a) => String(a.props?.className ?? '').includes('aspect-[4/3]'))).toBe(true);
    expect(slot.props.className).toContain('absolute inset-0');
    expect(evalIf(img.if, listOnlyRow)).toBeFalsy();
    const placeholders = (slot.children as any[]).filter((c) => c.if === '{{!post?.thumbnail}}');
    expect(placeholders).toHaveLength(1);
    expect(evalIf(placeholders[0].if, listOnlyRow)).toBe(true);
    expect(placeholders[0].props.className).toContain('w-full h-full');
    expect(JSON.stringify(placeholders[0])).toContain('"name":"image"');
  });
});

describe('기본형 목록 — 목록만 있는 행', () => {
  // @scenario surface=board_list, access=denied
  // @effects board_list_basic_no_thumbnail_slot
  it('미리보기·썸네일 자리를 그리지 않는다', () => {
    const text = JSON.stringify(basicIndex);
    expect(text).not.toContain('content_preview');
    expect(text).not.toContain('thumbnail');
    expect(collectWithAncestors(basicIndex, (n) => n.name === 'Img')).toHaveLength(0);
  });

  // @scenario surface=board_list, access=allowed
  // @effects board_list_only_hides_empty_preview
  it('제목·첨부 표시는 목록 행 값만으로 그린다(본문 필드에 기대지 않는다)', () => {
    const text = JSON.stringify(basicIndex);
    expect(text).toContain('post?.has_attachment');
    expect(text).toContain('post?.title');
  });
});
