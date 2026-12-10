/**
 * @file users-show-private.test.tsx
 * @description 공개 프로필·작성 글 화면 — 비공개 회원은 이름과 안내 한 줄만, 공개면 공개 회원 항목 목록 (코어 7.2.2)
 *
 * 서버 계약: `GET /api/users/{uuid}/profile` 이 `is_private` 와 `fields: [{key,label,type,value_display}]` 를 준다. 비공개(보는 사람이
 * 본인 아님)면 avatar·bio·created_at 은 null, fields 는 []. 게시판 `/users/{uuid}/posts`·`/posts/stats` 는 비공개 남에게 403(profile_private).
 * 화면은
 * - 비공개: 기본 사람 아이콘 + 이름 + 「이 회원은 프로필을 공개하지 않았습니다」. 통계·최근 글·글 목록은 그리지 않는다.
 * - 세 게시판 데이터소스는 403 을 삼킨다(suppress) — 예정된 거절이라 알림을 띄우지 않는다.
 * - 프로필 데이터소스는 로그인했으면 토큰을 싣는다(auth_mode optional) — 본인이 자기 비공개 프로필을 볼 수 있어야 한다.
 * - 공개: 자기소개 아래에 공개 회원 항목을 「라벨 : 값」 목록으로. 이미지 항목(`files` 가 실린 항목)은 파일 이름 글자 대신 이미지로.
 *
 * @vitest-environment jsdom
 * 시나리오 원장: tests/scenarios/users-show-private.yaml (축 case 하나로 각 시험을 가리킨다)
 */

import fs from 'node:fs';
import path from 'node:path';
import React from 'react';
import { describe, it, expect, beforeEach } from 'vitest';
import { createLayoutTest } from '@/core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@/core/template-engine/ComponentRegistry';

import showLayout from '../../layouts/users/show.json';
import postsLayout from '../../layouts/users/posts.json';
import koUser from '../../lang/partial/ko/user.json';
import koUserinfo from '../../lang/partial/ko/userinfo.json';

const PASS_PROPS = ['id', 'className', 'role', 'href', 'title', 'src', 'alt', 'target', 'rel', 'loading'];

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
    return React.createElement(tag, dom, props.children ?? props.text);
  };
}

/** 아바타 대역 — 사진 주소와 비회원(기본 아이콘) 표시를 속성으로 드러낸다 */
function avatarStandIn(props: any): React.ReactElement {
  return <div data-testid="avatar" data-guest={String(props.isGuest === true)} data-src={props.author?.avatar ?? props.avatar ?? ''} />;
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
    H1: basic('h1', 'H1'),
    H2: basic('h2', 'H2'),
    H3: basic('h3', 'H3'),
    A: basic('a', 'A'),
    Img: basic('img', 'Img'),
    Icon: none('Icon'),
    Container: { component: ({ children }: any) => <div>{children}</div>, metadata: { name: 'Container', type: 'layout' } },
    Avatar: { component: avatarStandIn, metadata: { name: 'Avatar', type: 'composite' } },
    Pagination: none('Pagination'),
    Fragment: { component: ({ children }: { children?: React.ReactNode }) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } },
  };
  return registry;
}

/**
 * 화면 본문(content 슬롯)을 데이터소스 없이 그립니다 — 받은 응답은 initialData 로 넣는다.
 *
 * @param layout 레이아웃 JSON
 * @param data 데이터소스 응답
 * @returns 하네스
 */
async function renderContent(layout: any, data: Record<string, unknown>) {
  const t = createLayoutTest(
    { version: '1.0.0', layout_name: layout.layout_name, slots: layout.slots } as any,
    {
      componentRegistry: setupRegistry(),
      translations: { user: koUser, userinfo: koUserinfo },
      routeParams: { userId: 'u-b' },
      initialState: { _global: { activeModules: ['sirsoft-board'] } },
      initialData: { ...data, $locale: 'ko', $templateId: 'test-template' },
    },
  );
  await t.render();
  return t;
}

const PRIVATE_PROFILE = { uuid: 'u-b', name: '김비공', status: 'active', avatar: null, bio: null, created_at: null, is_private: true, fields: [] };
const PUBLIC_PROFILE = {
  uuid: 'u-c', name: '박공개', status: 'active', avatar: '/storage/c.png', bio: '안녕하세요', created_at: '2026-01-01', is_private: false,
  fields: [
    { key: 'i960_homepage', label: '홈페이지', type: 'url', value_display: 'https://example.com/aaaaaaaaaaaaaaaaaaaaaaaaaaaa' },
    { key: 'job', label: '직업', type: 'text', value_display: '개발자' },
  ],
};
const PRIVATE_NOTICE = koUser.profile.private_notice;

describe('공개 프로필 /users/:id — 비공개 회원', () => {
  beforeEach(() => {
    setupRegistry();
  });

  // @scenario case=show_private_notice_only
  // @effects private_profile_shows_name_and_notice_only
  it('비공개면 기본 아이콘 + 이름 + 안내만 보이고 통계·최근 글·가입일이 없다', async () => {
    const t = await renderContent(showLayout, { profile: { data: PRIVATE_PROFILE } });

    const avatars = Array.from(document.querySelectorAll('[data-testid="avatar"]'));
    expect(avatars).toHaveLength(1);
    expect(avatars[0].getAttribute('data-guest')).toBe('true');
    const notice = document.getElementById('user_profile_private_notice');
    expect(notice).not.toBeNull();
    expect(notice!.textContent).toContain('김비공');
    expect(notice!.textContent).toContain(PRIVATE_NOTICE);

    expect(document.getElementById('user_profile_post_stats')).toBeNull();
    expect(document.getElementById('user_profile_recent_posts')).toBeNull();
    expect(document.getElementById('user_profile_recent_posts_empty')).toBeNull();
    expect(document.getElementById('user_profile_fields')).toBeNull();
    expect(document.body.textContent).not.toContain(koUser.profile.joined_at);

    t.cleanup();
  });

  // @scenario case=show_public_fields_list
  // @effects public_profile_lists_public_fields
  it('공개면 사진·자기소개·통계와 함께 공개 회원 항목을 「라벨 : 값」 으로 보인다', async () => {
    const t = await renderContent(showLayout, {
      profile: { data: PUBLIC_PROFILE },
      postStats: { data: { posts_count: 3, comments_count: 1 } },
      recentPosts: { data: { data: [] } },
    });

    const avatars = Array.from(document.querySelectorAll('[data-testid="avatar"]'));
    expect(avatars).toHaveLength(1);
    expect(avatars[0].getAttribute('data-guest')).toBe('false');
    expect(avatars[0].getAttribute('data-src')).toBe('/storage/c.png');
    expect(document.getElementById('user_profile_private_notice')).toBeNull();
    expect(document.body.textContent).not.toContain(PRIVATE_NOTICE);
    expect(document.getElementById('user_profile_post_stats')).not.toBeNull();

    const list = document.getElementById('user_profile_fields');
    expect(list).not.toBeNull();
    const rows = Array.from(list!.children);
    expect(rows).toHaveLength(2);
    // 서버가 준 항목 순서 그대로
    expect(rows[0].textContent).toBe('홈페이지:https://example.com/aaaaaaaaaaaaaaaaaaaaaaaaaaaa');
    expect(rows[1].textContent).toBe('직업:개발자');
    // 긴 값이 줄을 넘치지 않게 값 칸은 줄어들 수 있고 아무 데서나 줄을 바꾼다
    expect((rows[0].lastElementChild as HTMLElement).className).toContain('wrap-anywhere');
    expect((rows[0].lastElementChild as HTMLElement).className).toContain('min-w-0');

    t.cleanup();
  });

  // @scenario case=show_public_image_field
  // @effects public_profile_image_field_rendered_as_image
  it('이미지 항목은 파일 이름 글자가 아니라 이미지로 그리고(대체 글 = 항목 이름, 크기 제한), 이미지로 그릴 수 없는 첨부는 여는 링크로 둔다', async () => {
    const t = await renderContent(showLayout, {
      profile: {
        data: {
          ...PUBLIC_PROFILE,
          fields: [
            {
              key: 'photo', label: '사진', type: 'image', value_display: 'me.png, raw.bin',
              files: [
                { name: 'me.png', url: '/api/attachment/aaa111', mime_type: 'image/png', size: 10, is_image: true },
                { name: 'raw.bin', url: '/api/attachment/bbb222', mime_type: 'application/octet-stream', size: 10, is_image: false },
              ],
            },
            // 파일 항목(첨부 정보 없음)과 글자 항목은 지금처럼 글자로
            { key: 'doc', label: '서류', type: 'file', value_display: 'cv.pdf' },
            { key: 'job', label: '직업', type: 'text', value_display: '개발자' },
          ],
        },
      },
    });

    const photoRow = document.getElementById('user_profile_field_photo');
    expect(photoRow).not.toBeNull();
    const images = Array.from(photoRow!.querySelectorAll('img'));
    expect(images).toHaveLength(1);
    expect(images[0].getAttribute('src')).toBe('/api/attachment/aaa111');
    expect(images[0].getAttribute('alt')).toBe('사진');
    // 원본 크기 그대로 카드를 밀어내지 않게 너비·높이를 묶는다
    expect(images[0].className).toContain('max-w-full');
    expect(images[0].className).toContain('max-h-48');
    // 이미지로 그린 파일의 이름 글자는 나오지 않는다
    expect(photoRow!.textContent).not.toContain('me.png');
    const links = Array.from(photoRow!.querySelectorAll('a'));
    expect(links).toHaveLength(1);
    expect(links[0].getAttribute('href')).toBe('/api/attachment/bbb222');
    expect(links[0].textContent).toBe('raw.bin');
    expect(links[0].getAttribute('rel')).toBe('noopener noreferrer');

    const docRow = document.getElementById('user_profile_field_doc');
    expect(docRow!.textContent).toBe('서류:cv.pdf');
    expect(docRow!.querySelector('img')).toBeNull();
    expect(docRow!.querySelector('a')).toBeNull();
    expect(document.getElementById('user_profile_field_job')!.textContent).toBe('직업:개발자');

    t.cleanup();
  });

  // @scenario case=show_no_fields_no_list
  // @effects public_profile_lists_public_fields
  it('공개 항목이 없거나 fields 키가 없는 옛 응답이면 목록 칸을 그리지 않는다', async () => {
    for (const profile of [{ ...PUBLIC_PROFILE, fields: [] }, { ...PUBLIC_PROFILE, fields: undefined, is_private: undefined }]) {
      const t = await renderContent(showLayout, { profile: { data: profile } });
      expect(document.getElementById('user_profile_fields')).toBeNull();
      expect(document.getElementById('user_profile_private_notice')).toBeNull();
      expect(document.body.textContent).toContain('안녕하세요');
      t.cleanup();
    }
  });
});

describe('작성 글 /users/:id/posts — 비공개 회원', () => {
  beforeEach(() => {
    setupRegistry();
  });

  // @scenario case=posts_private_notice
  // @effects private_profile_shows_name_and_notice_only
  it('비공개면 글 목록(403 이라 응답 없음) 대신 이름과 안내를 보이고, 불러오는 중 표시도 없다', async () => {
    const t = await renderContent(postsLayout, { userProfile: { data: PRIVATE_PROFILE } });

    const notice = document.getElementById('user_posts_private_notice');
    expect(notice).not.toBeNull();
    expect(notice!.textContent).toContain('김비공');
    expect(notice!.textContent).toContain(PRIVATE_NOTICE);
    expect(document.querySelector('.animate-spin')).toBeNull();
    expect(document.body.textContent).not.toContain(koUser.profile.no_posts);

    t.cleanup();
  });

  // @scenario case=posts_public_list
  // @effects private_profile_shows_name_and_notice_only
  it('공개면 안내 없이 글 목록을 그린다', async () => {
    const t = await renderContent(postsLayout, {
      userProfile: { data: PUBLIC_PROFILE },
      userPosts: { data: { data: [], total: 0, current_page: 1, last_page: 1 } },
    });

    expect(document.getElementById('user_posts_private_notice')).toBeNull();
    expect(document.body.textContent).toContain(koUser.profile.no_posts);

    t.cleanup();
  });
});

describe('데이터소스 선언 — 403 삼킴과 보는 사람 토큰', () => {
  const ds = (layout: any, id: string) => (layout.data_sources ?? []).find((s: any) => s.id === id);

  // @scenario case=board_sources_suppress_403
  // @effects private_profile_board_403_suppressed
  it.each([
    [showLayout, 'postStats'],
    [showLayout, 'recentPosts'],
    [postsLayout, 'userPosts'],
  ])('%#: 게시판 데이터소스 %s 는 403 을 suppress 로 삼킨다', (layout, id) => {
    expect(ds(layout, id)?.errorHandling?.['403']?.handler).toBe('suppress');
  });

  // @scenario case=profile_sources_optional_token
  // @effects private_profile_shows_name_and_notice_only
  it.each([
    [showLayout, 'profile'],
    [postsLayout, 'userProfile'],
  ])('%#: 프로필 데이터소스 %s 는 auth_mode optional — 본인은 토큰으로 알아보고 비회원도 비공개 여부를 받는다', (layout, id) => {
    expect(ds(layout, id)?.auth_mode).toBe('optional');
    expect(ds(layout, id)?.auth_required).toBeUndefined();
  });

  // @scenario case=g7html_declares_same
  // @effects private_profile_board_403_suppressed
  it('짝 .g7.html 소스도 같은 선언이다(굽기 산출만 고친 회귀 방지)', () => {
    for (const file of ['show', 'posts']) {
      const html = fs.readFileSync(path.resolve(__dirname, `../../layouts/users/${file}.g7.html`), 'utf-8');
      expect(html).toContain('<on-code code="403">');
      expect(html).toContain('is_private');
    }
  });
});
