/**
 * ExhibitionNav 컴포넌트 테스트
 *
 * @description 기획전 상세의 따라오는 이동 줄 — 탭 유무에 따른 1단·2단, 묶음 단추를 누르면 그 구역이 헤더·이 줄 아래로 오게
 *   스크롤, 화면 위쪽을 지난 묶음에 현재 표시, 그리지 않는 조건(show=false, 탭 없이 묶음 1개 이하), 엔진 폭 390·1024 에서
 *   고르는 클래스(부품 안에 Tailwind 반응형 접두 없음), 사이트 헤더 높이를 요소에서 읽어 붙는 위치를 정한다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/shop-exhibition.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import { act, fireEvent, render } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ExhibitionNav } from '../ExhibitionNav';

/**
 * 요소의 화면 위치를 고정한다(jsdom 은 배치를 하지 않는다).
 *
 * @param element 요소
 * @param top 화면 위쪽 위치
 * @param height 높이
 */
function placeAt(element: Element, top: number, height = 40): void {
  (element as HTMLElement).getBoundingClientRect = () => ({ top, bottom: top + height, height, left: 0, right: 0, width: 0, x: 0, y: top, toJSON: () => ({}) }) as DOMRect;
}

describe('ExhibitionNav', () => {
  let originalG7Core: any;
  let viewportWidth = 1024;
  let header: HTMLElement;
  const sections: HTMLElement[] = [];
  let scrollTo: ReturnType<typeof vi.fn>;
  /** 다음 그리기(requestAnimationFrame)에 걸린 콜백 — 시험이 직접 돌린다 */
  let frames: FrameRequestCallback[] = [];

  /** 쌓인 그리기 콜백을 돌린다 */
  const flushFrames = () => {
    const pending = frames;
    frames = [];
    pending.forEach((cb) => cb(0));
  };

  /**
   * 묶음 구역 요소를 문서에 둔다.
   *
   * @param id 구역 id
   * @param top 화면 위쪽 위치
   */
  const addSection = (id: number, top: number) => {
    const el = document.createElement('div');
    el.id = `exhibition_section_${id}`;
    placeAt(el, top, 400);
    document.body.appendChild(el);
    sections.push(el);
  };

  beforeEach(() => {
    originalG7Core = (window as any).G7Core;
    viewportWidth = 1024;
    (window as any).G7Core = { ...originalG7Core, t: (k: string) => k, useResponsive: () => ({ width: viewportWidth }) };
    header = document.createElement('header');
    header.className = 'g7-site-header';
    header.style.position = 'sticky';
    placeAt(header, 0, 64);
    document.body.appendChild(header);
    scrollTo = vi.fn();
    (window as any).scrollTo = scrollTo;
    frames = [];
    vi.spyOn(window, 'requestAnimationFrame').mockImplementation((cb: FrameRequestCallback) => {
      frames.push(cb);
      return frames.length;
    });
  });

  afterEach(() => {
    (window as any).G7Core = originalG7Core;
    header.remove();
    sections.splice(0).forEach((el) => el.remove());
    vi.restoreAllMocks();
  });

  const tabs = [{ id: 5, name: '남성' }, { id: 6, name: '여성' }];
  const items = [{ section_id: 13, title: 'BEST' }, { section_id: 15, title: '코트' }];

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_rows
  it('탭이 있으면 1단 탭과 2단 묶음 단추를, 탭이 없으면 2단만 그린다', () => {
    const { getByTestId, queryByTestId, rerender } = render(<ExhibitionNav tabs={tabs} activeTabId={5} items={items} />);
    const tablist = getByTestId('exhibition-nav-tabs');
    expect(tablist.querySelectorAll('[role="tab"]')).toHaveLength(2);
    expect(tablist.querySelector('[data-tab-id="5"]')?.getAttribute('aria-selected')).toBe('true');
    expect(tablist.querySelector('[data-tab-id="6"]')?.getAttribute('aria-selected')).toBe('false');
    expect(getByTestId('exhibition-nav-items').querySelectorAll('[data-section-id]')).toHaveLength(2);

    rerender(<ExhibitionNav tabs={[]} items={items} />);
    expect(queryByTestId('exhibition-nav-tabs')).toBeNull();
    expect(getByTestId('exhibition-nav-items').textContent).toContain('코트');
  });

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_tab_change
  it('탭을 누르면 onTabChange 에 탭 id 를 넘긴다', () => {
    const onTabChange = vi.fn();
    const { getByTestId } = render(<ExhibitionNav tabs={tabs} activeTabId={5} items={items} onTabChange={onTabChange} />);
    fireEvent.click(getByTestId('exhibition-nav-tabs').querySelector('[data-tab-id="6"]')!);
    expect(onTabChange).toHaveBeenCalledWith(6);
  });

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_hidden
  it('show 가 거짓이거나, 탭이 없고 묶음이 1개 이하면 그리지 않는다', () => {
    expect(render(<ExhibitionNav tabs={tabs} items={items} show={false} />).container.firstChild).toBeNull();
    expect(render(<ExhibitionNav tabs={[]} items={[items[0]]} />).container.firstChild).toBeNull();
    expect(render(<ExhibitionNav tabs={[]} items={[]} />).container.firstChild).toBeNull();
    // 탭이 있으면 묶음이 없어도 탭 줄은 그린다
    expect(render(<ExhibitionNav tabs={tabs} items={[]} />).container.firstChild).not.toBeNull();
  });

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_scroll_to_section
  it('묶음 단추를 누르면 그 구역이 헤더(요소에서 읽은 높이)와 이 줄 아래에 오도록 부드럽게 옮기고 현재 표시를 단다', () => {
    addSection(13, 900);
    addSection(15, 1800);
    const { getByTestId } = render(<ExhibitionNav tabs={[]} items={items} />);
    const nav = getByTestId('exhibition-nav');
    placeAt(nav, 64, 48);
    // 붙는 위치는 헤더 높이
    expect(nav.style.top).toBe('64px');

    const button = getByTestId('exhibition-nav-items').querySelector('[data-section-id="15"]')!;
    fireEvent.click(button);
    expect(scrollTo).toHaveBeenCalledTimes(1);
    const arg = scrollTo.mock.calls[0][0];
    // 1800(구역 위치) + 0(스크롤) − 64(헤더) − 48(이 줄) − 8(여백)
    expect(arg.top).toBe(1800 - 64 - 48 - 8);
    expect(arg.behavior).toBe('smooth');
    expect(button.getAttribute('aria-current')).toBe('location');
  });

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_current_section
  it('스크롤하면 화면 위쪽(헤더·이 줄 아래)을 지난 마지막 묶음에 현재 표시를 옮긴다', () => {
    addSection(13, 900);
    addSection(15, 1800);
    const { getByTestId } = render(<ExhibitionNav tabs={[]} items={items} />);
    placeAt(getByTestId('exhibition-nav'), 64, 48);
    const row = getByTestId('exhibition-nav-items');
    expect(row.querySelector('[aria-current]')).toBeNull();

    placeAt(sections[0], 100);
    placeAt(sections[1], 800);
    act(() => {
      window.dispatchEvent(new Event('scroll'));
      flushFrames();
    });
    expect(row.querySelector('[data-section-id="13"]')?.getAttribute('aria-current')).toBe('location');

    placeAt(sections[0], -900);
    placeAt(sections[1], 110);
    act(() => {
      window.dispatchEvent(new Event('scroll'));
      flushFrames();
    });
    expect(row.querySelector('[data-section-id="15"]')?.getAttribute('aria-current')).toBe('location');
    expect(row.querySelector('[data-section-id="13"]')?.getAttribute('aria-current')).toBeNull();
  });

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_width_classes
  it('엔진 폭 390 과 1024 에서 다른 클래스를 고른다', () => {
    viewportWidth = 390;
    const narrow = render(<ExhibitionNav tabs={tabs} activeTabId={5} items={items} />);
    const narrowTab = narrow.getByTestId('exhibition-nav-tabs').querySelector('[data-tab-id="5"]')!;
    const narrowItem = narrow.getByTestId('exhibition-nav-items').querySelector('[data-section-id="13"]')!;
    expect(narrowTab.className).toContain('px-3 py-2.5 text-sm');
    expect(narrowItem.className).toContain('px-3 py-1.5 text-sm');
    narrow.unmount();

    viewportWidth = 1024;
    const wide = render(<ExhibitionNav tabs={tabs} activeTabId={5} items={items} />);
    const wideTab = wide.getByTestId('exhibition-nav-tabs').querySelector('[data-tab-id="5"]')!;
    const wideItem = wide.getByTestId('exhibition-nav-items').querySelector('[data-section-id="13"]')!;
    expect(wideTab.className).toContain('px-4 py-3 text-base');
    expect(wideItem.className).toContain('px-4 py-2 text-sm');
  });

  // @scenario case=exhibition_nav
  // @effects exhibition_nav_width_classes
  it('부품 소스에 Tailwind 반응형 접두(md: 등)가 없다 — 폭은 엔진 폭으로 고른다', () => {
    const source = fs.readFileSync(path.resolve(__dirname, '../ExhibitionNav.tsx'), 'utf8')
      .replace(/\/\*[\s\S]*?\*\//g, '')
      .replace(/^\s*\/\/.*$/gm, '');
    expect(source).not.toMatch(/['"`\s](sm|md|lg|xl|2xl):[a-z]/);
  });
});
