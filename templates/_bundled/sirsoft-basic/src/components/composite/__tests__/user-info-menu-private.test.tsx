/**
 * @file user-info-menu-private.test.tsx
 * @description 이름 클릭 메뉴 — 작성자가 프로필을 비공개로 했으면 [프로필 보기]·[작성 글] 을 숨긴다 (코어 7.2.2)
 *
 * 게시판 글·댓글 작성자 블록과 커머스 공개 후기 user 블록에 `profile_public`(bool)이 실린다. false 면 두 화면과 그 API 가
 * 남에게 막히므로(403 profile_private) 메뉴에서 두 항목을 뺀다. 남은 항목이 없으면 이름은 누를 수 없는 글이 된다
 * (빈 메뉴를 여는 단추를 두지 않는다). 값이 없는 옛 응답은 지금처럼 두 항목을 보인다.
 *
 * 시나리오 원장: tests/scenarios/user-info-menu-private.yaml (축 case 하나로 각 시험을 가리킨다)
 */
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { UserInfo } from '../UserInfo';

const LABELS: Record<string, string> = {
  'userinfo.view_profile': '프로필 보기',
  'userinfo.view_posts': '작성글 보기',
};

beforeEach(() => {
  (window as any).G7Core = { t: vi.fn((key: string) => LABELS[key] ?? key) };
});

afterEach(() => {
  delete (window as any).G7Core;
});

/**
 * 이름 단추를 눌러 메뉴를 엽니다.
 *
 * @param name 작성자 이름
 */
function openMenu(name: string): void {
  fireEvent.click(screen.getByRole('button', { name }));
}

describe('UserInfo — 비공개 프로필 작성자의 메뉴', () => {
  // @scenario case=private_no_items_plain_name
  // @effects private_author_menu_hides_profile_links
  it('profile_public 이 false 면 두 항목이 없고 이름은 누를 수 없는 글이다', () => {
    render(<UserInfo author={{ uuid: 'u-b', name: '비공개회원', profile_public: false }} />);

    expect(screen.queryByRole('button', { name: '비공개회원' })).toBeNull();
    expect(screen.getByTestId('userinfo-name-private').textContent).toBe('비공개회원');
    expect(document.querySelector('[aria-haspopup="menu"]')).toBeNull();
    expect(screen.queryByTestId('menu-item-view_profile')).toBeNull();
    expect(screen.queryByTestId('menu-item-view_posts')).toBeNull();
  });

  // @scenario case=private_keeps_appended
  // @effects private_author_menu_hides_profile_links
  it('profile_public 이 false 라도 덧붙인 항목은 남고, 두 항목만 빠진다', () => {
    const onClick = vi.fn();
    render(
      <UserInfo
        author={{ uuid: 'u-b', name: '비공개회원', profile_public: false }}
        appendMenuItems={[{ key: 'send_message', label: '쪽지 보내기', onClick }]}
      />,
    );

    openMenu('비공개회원');

    expect(screen.getByTestId('author-dropdown-menu')).toBeTruthy();
    expect(screen.getByTestId('menu-item-send_message')).toBeTruthy();
    expect(screen.queryByTestId('menu-item-view_profile')).toBeNull();
    expect(screen.queryByTestId('menu-item-view_posts')).toBeNull();
  });

  // @scenario case=public_or_absent_shows_both
  // @effects private_author_menu_hides_profile_links
  it.each([
    ['true', { uuid: 'u-c', name: '공개회원', profile_public: true }],
    ['값 없음(옛 응답)', { uuid: 'u-c', name: '공개회원' }],
  ])('profile_public 이 %s 면 두 항목이 그대로 보인다', (_label, author) => {
    render(<UserInfo author={author} />);

    openMenu('공개회원');

    const profile = screen.getByTestId('menu-item-view_profile');
    const posts = screen.getByTestId('menu-item-view_posts');
    expect(profile.getAttribute('href')).toBe('/users/u-c');
    expect(posts.getAttribute('href')).toBe('/users/u-c/posts');
  });

  // @scenario case=explicit_menu_untouched
  // @effects private_author_menu_hides_profile_links
  it('명시적 메뉴(menuItems)는 비공개 판정과 무관하게 그대로 쓴다', () => {
    render(
      <UserInfo
        author={{ uuid: 'u-b', name: '비공개회원', profile_public: false }}
        menuItems={[{ key: 'custom', label: '맞춤 항목', path: '/custom' }]}
      />,
    );

    openMenu('비공개회원');

    expect(screen.getByTestId('menu-item-custom')).toBeTruthy();
  });
});
