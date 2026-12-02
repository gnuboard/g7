/**
 * @file avatar-icon-setting.test.tsx
 * @description 「이름 옆 프로필 이미지 표시」 설정 — 남의 아바타만 숨기고 내 계정 아바타는 그대로 (코어 7.2.2)
 *
 * 사용자 화면 `_global.settings.member.avatar_icon_enabled`(기본 true)가 false 면 게시판 목록·글 보기·댓글·답글·인기글·신고 창,
 * 상점 후기 카드·후기 사진 창의 **남의** 아바타를 숨긴다. 내 계정 아바타(헤더, 댓글 입력칸, 답글 입력칸, 글쓰기)와
 * 공개 프로필의 큰 이미지, 마이페이지 업로더는 그대로 둔다. 키가 없는 옛 코어에서는 보인다(`!== false`).
 *
 * 정적 대조(대상 전부의 조건식) + 엔진 평가(켬·끔·키 없음) 두 갈래로 잠근다.
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/avatar-icon-setting.yaml (축 case 하나로 각 시험을 가리킨다)
 */

import fs from 'node:fs';
import path from 'node:path';
import React from 'react';
import { describe, it, expect, beforeEach } from 'vitest';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';

const ROOT = path.resolve(__dirname, '../../layouts');
const COND = "{{_global.settings?.member?.avatar_icon_enabled !== false}}";

/** 남의 아바타가 있는 조각과 그 안의 Avatar 개수 */
const TARGETS: Array<[string, number]> = [
  ['partials/board/types/basic/index', 2],
  ['partials/board/types/card/index', 1],
  ['partials/board/types/gallery/index', 1],
  ['partials/board/types/basic/show', 1],
  ['partials/board/show/_comment_item', 1],
  ['partials/board/show/_reply_section', 1],
  ['partials/board/popular/_popular_item', 1],
  // 새글 모음은 PC 표와 모바일 카드 두 벌이 DOM 에 함께 있어 한 조각에 아바타가 둘이다
  ['partials/board/new/_list', 2],
  ['partials/board/show/modals/_modal_report', 1],
  ['partials/shop/detail/_review_card', 1],
  ['partials/shop/detail/_modal_review_image', 1],
];

/** 설정과 무관하게 그리는 내 계정 아바타·큰 이미지 */
const EXCLUDED = [
  'partials/board/show/_comment_input',
  'partials/board/form/_post_form',
  '_user_base',
  'users/show',
];

/**
 * 레이아웃 JSON 의 Avatar 노드를 모두 모읍니다.
 *
 * @param node 노드
 * @param out 모은 노드
 * @returns 모은 노드
 */
function collectAvatars(node: any, out: any[] = []): any[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collectAvatars(child, out));
  } else if (node && typeof node === 'object') {
    if (node.name === 'Avatar' && node.type === 'composite') out.push(node);
    Object.values(node).forEach((value) => collectAvatars(value, out));
  }
  return out;
}

/**
 * 레이아웃 JSON 을 읽습니다.
 *
 * @param rel layouts 아래 경로(확장자 없음)
 * @returns JSON
 */
function load(rel: string): any {
  return JSON.parse(fs.readFileSync(path.join(ROOT, `${rel}.json`), 'utf-8'));
}

describe('남의 아바타 조건식 — 대상 전부 (정적 대조)', () => {
  // @scenario case=targets_have_condition
  // @effects avatar_icon_setting_hides_others_avatar_only
  it.each(TARGETS)('%s 의 남의 아바타 %i 개가 설정 조건을 단다(.json·.g7.html 모두)', (rel, count) => {
    const others = collectAvatars(load(rel)).filter((n) => !String(JSON.stringify(n.props ?? {})).includes('currentUser'));
    expect(others).toHaveLength(count);
    for (const node of others) {
      expect(node.if).toBe(COND);
    }
    const html = fs.readFileSync(path.join(ROOT, `${rel}.g7.html`), 'utf-8');
    expect(html.split(`data-if="${COND}"`).length - 1).toBe(count);
  });

  // @scenario case=reply_input_excluded
  // @effects avatar_icon_setting_hides_others_avatar_only
  it('같은 댓글 조각의 답글 입력칸(내 아바타)은 조건을 달지 않는다', () => {
    const mine = collectAvatars(load('partials/board/show/_comment_item')).filter((n) => JSON.stringify(n.props ?? {}).includes('currentUser'));
    expect(mine).toHaveLength(1);
    expect(mine[0].if).toBe('{{_global.currentUser?.uuid}}');
  });

  // @scenario case=own_avatars_excluded
  // @effects avatar_icon_setting_hides_others_avatar_only
  it.each(EXCLUDED)('%s 의 아바타는 설정과 무관하다', (rel) => {
    const avatars = collectAvatars(load(rel));
    expect(avatars.length).toBeGreaterThan(0);
    for (const node of avatars) {
      expect(String(node.if ?? '')).not.toContain('avatar_icon_enabled');
    }
  });

  // @scenario case=no_extra_targets
  // @effects avatar_icon_setting_hides_others_avatar_only
  it('번들 레이아웃 전체에서 설정 조건을 단 아바타는 위 대상뿐이다(새 대상이 생기면 이 표에 올린다)', () => {
    const files: string[] = [];
    const walk = (dir: string) => {
      for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) walk(full);
        else if (entry.name.endsWith('.g7.html')) files.push(full);
      }
    };
    walk(ROOT);
    const withCond = files
      .filter((f) => fs.readFileSync(f, 'utf-8').includes('avatar_icon_enabled'))
      .map((f) => path.relative(ROOT, f).replace(/\\/g, '/').replace(/\.g7\.html$/, ''))
      .sort();
    expect(withCond).toEqual(TARGETS.map(([rel]) => rel).sort());
  });

  // @scenario case=sample_global_keys
  // @effects avatar_icon_setting_hides_others_avatar_only
  it('편집기 샘플 전역이 두 키를 기본값으로 싣는다', () => {
    const sample = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../editor-spec/sampleGlobal.json'), 'utf-8'));
    expect(sample.settings.member).toEqual({ avatar_icon_enabled: true, avatar_max_size_kb: 2048 });
  });
});

describe('남의 아바타 조건식 — 엔진 평가 (후기 카드)', () => {
  /**
   * 레지스트리를 세웁니다.
   *
   * @returns 레지스트리
   */
  function setupRegistry(): ComponentRegistry {
    const registry = ComponentRegistry.getInstance();
    const tag = (t: string) => ({
      component: (p: any) => React.createElement(t, { id: p.id, className: p.className }, p.children ?? p.text),
      metadata: { name: t, type: 'basic' },
    });
    const any = new Proxy({} as Record<string, any>, {
      get: (_target, key: string) => {
        if (key === 'Avatar') return { component: () => <div data-testid="avatar" />, metadata: { name: 'Avatar', type: 'composite' } };
        if (key === 'Fragment') return { component: ({ children }: any) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } };
        return tag('div');
      },
      has: () => true,
    });
    (registry as any).registry = any;
    return registry;
  }

  beforeEach(() => {
    setupRegistry();
  });

  /**
   * 후기 카드를 그리고 아바타 개수를 셉니다.
   *
   * @param member 회원 설정(_global.settings.member)
   * @returns 아바타 개수
   */
  async function countAvatars(member: Record<string, unknown> | undefined): Promise<number> {
    const card = load('partials/shop/detail/_review_card');
    const { meta, comment, ...fragment } = card;
    const t = createLayoutTest(
      { version: '1.0.0', layout_name: 'review_card_test', components: [fragment] } as any,
      {
        componentRegistry: setupRegistry(),
        initialState: { _global: member === undefined ? {} : { settings: { member } } },
        initialData: { review: { id: 1, author_name: '리뷰어', user: { name: '리뷰어', avatar: '/a.png', profile_public: true }, images: [], content: '좋아요', rating: 5 } },
      },
    );
    await t.render();
    const count = document.querySelectorAll('[data-testid="avatar"]').length;
    t.cleanup();
    return count;
  }

  // @scenario case=engine_on_off_absent
  // @effects avatar_icon_setting_hides_others_avatar_only
  it('켬·키 없음은 보이고 끔은 숨긴다', async () => {
    expect(await countAvatars({ avatar_icon_enabled: true })).toBe(1);
    expect(await countAvatars(undefined)).toBe(1);
    expect(await countAvatars({})).toBe(1);
    expect(await countAvatars({ avatar_icon_enabled: false })).toBe(0);
  });
});
