// e2e:allow Vitest 컴포넌트 렌더 테스트(머리 메뉴 자동 항목). 실제 화면의 메뉴 조합은 총괄 Chrome MCP 매트릭스에서 측정한다.
/**
 * @file HeaderNewMenuItem.test.tsx
 * @description 머리 메뉴 자동 항목 「새글」(kind: 'new')이 게시판 모듈 상태에 따라 그려지는지 검증.
 *
 * 자동 항목은 운영자가 환경설정 › 템플릿 › 메뉴에서 고르는 값이고, 그 값이 가리키는 화면이 없으면
 * **그리지 않는** 것이 계약이다 — 게시판 모듈을 끈 사이트에서 메뉴만 남으면 404 로 가는 링크가 된다
 * (인기글 항목과 같은 규율).
 *
 * 저장해 둔 메뉴를 건드리지 않는 것도 함께 잰다 — 이미 운영 중인 사이트의 메뉴에 「새글」이 저절로
 * 끼어들면 운영자가 정한 순서가 바뀐다. 기본 메뉴(값이 없을 때)에는 들어 있지 않다.
 *
 * @vitest-environment jsdom
 */

import React from 'react';
import { render } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('../../src/components/composite/NotificationCenter', () => ({
  NotificationCenter: () => <div data-testid="notification-center-mock" />,
}));

import Header, { DEFAULT_HEADER_MENU } from '../../src/components/composite/Header';

beforeEach(() => {
  (window as any).G7Core = {
    t: (key: string) => key,
    useResponsive: () => ({ width: 1280, breakpoint: 'desktop' }),
    dispatch: vi.fn(),
    state: { getLocal: () => ({}), getGlobal: () => ({}), get: () => ({}) },
    getSlotContext: () => ({
      getSlotComponents: () => [],
      subscribeToSlot: () => () => {},
      isEnabled: true,
    }),
  };
  (window as any).__slotContextValue = (window as any).G7Core.getSlotContext();
});

afterEach(() => {
  vi.clearAllMocks();
  delete (window as any).G7Core;
  delete (window as any).__slotContextValue;
});

const menuWithNew = [{ id: 'new', kind: 'new' }];

describe('머리 메뉴 자동 항목 — 새글 모음', () => {
  // @scenario surface=header_footer_component
  // @effects header_footer_module_props
  it('게시판이 켜져 있으면 /boards/new 링크를 그린다', () => {
    const { container, getByTestId } = render(<Header menu={menuWithNew} boardEnabled />);

    expect(getByTestId('nav-new')).toBeTruthy();
    expect(container.querySelectorAll('a[href="/boards/new"]').length).toBe(1);
  });

  // @scenario surface=header_footer_component
  // @effects header_footer_module_props
  it('게시판이 꺼져 있으면 그리지 않는다 (404 로 가는 링크를 남기지 않는다)', () => {
    const { container, queryByTestId } = render(<Header menu={menuWithNew} boardEnabled={false} />);

    expect(queryByTestId('nav-new')).toBeNull();
    expect(container.querySelectorAll('a[href="/boards/new"]').length).toBe(0);
  });

  // @scenario surface=header_footer_component
  // @effects header_footer_module_props
  it('메뉴에 넣지 않은 사이트에는 나오지 않는다 (저장해 둔 메뉴를 건드리지 않는다)', () => {
    const { container } = render(<Header menu={[{ id: 'home', kind: 'home' }]} boardEnabled />);

    expect(container.querySelectorAll('a[href="/boards/new"]').length).toBe(0);
    expect(DEFAULT_HEADER_MENU.some((item) => item.kind === 'new')).toBe(false);
  });
});
