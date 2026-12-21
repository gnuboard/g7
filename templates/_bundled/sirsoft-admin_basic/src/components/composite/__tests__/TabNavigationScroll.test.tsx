// e2e:allow 스크롤 추적 탭 판정(맨 위 첫 탭·기준선 판정·스크롤바 끌기 고정 해제) — 라이브 검증은 Chrome MCP T1~T7 매트릭스(대시보드 맨 위·구역 머리 5곳·맨 아래·스크롤바·탭 클릭 4회, 이력 문서), 단위 회귀는 TabNavigationScroll.test.tsx 「스크롤 영역 맨 위」·「기준선」·「스크롤바 끌기」·「고정 막대 실제 높이」.
import { describe, it, expect, vi, beforeEach, afterEach, type Mock } from 'vitest';
import { render, screen, fireEvent, waitFor, act } from '@testing-library/react';
import { TabNavigationScroll, Tab } from '../TabNavigationScroll';
import * as scrollHandler from '../../../handlers/scrollToSectionHandler';
import type { ResponsiveContextValue } from '@core/template-engine/ResponsiveContext';

/**
 * window.G7Core.useResponsive mock — 기본값은 데스크톱 (1024px).
 * 모바일 케이스는 setMobile() 호출.
 */
const mockUseResponsive = vi.fn((): ResponsiveContextValue => ({
  width: 1024,
  isMobile: false,
  isTablet: false,
  isDesktop: true,
  matchedPreset: 'desktop' as const,
}));

const setMobile = () => {
  mockUseResponsive.mockReturnValue({
    width: 375,
    isMobile: true,
    isTablet: false,
    isDesktop: false,
    matchedPreset: 'mobile' as const,
  });
};

describe('TabNavigationScroll', () => {
  const mockTabs: Tab[] = [
    { id: 'basic', label: '기본정보' },
    { id: 'list', label: '목록설정' },
    { id: 'permissions', label: '권한설정' },
  ];

  let originalG7Core: any;
  // 진짜 getElementById — 섹션 id 만 가짜로 돌려주고, 실제 요소(aria-labelledby 이름 span 등)는 그대로 찾는다
  const realGetElementById = document.getElementById.bind(document);

  // IntersectionObserver Mock
  let observerCallback: IntersectionObserverCallback;
  let mockObserverInstance: {
    observe: Mock<(target: Element) => void>;
    unobserve: Mock<(target: Element) => void>;
    disconnect: Mock<() => void>;
  };

  beforeEach(() => {
    // G7Core.useResponsive mock — 기본 데스크톱
    originalG7Core = (window as any).G7Core;
    (window as any).G7Core = {
      ...originalG7Core,
      useResponsive: mockUseResponsive,
    };
    mockUseResponsive.mockReturnValue({
      width: 1024,
      isMobile: false,
      isTablet: false,
      isDesktop: true,
      matchedPreset: 'desktop' as const,
    });

    // scrollToSectionHandler mock
    vi.spyOn(scrollHandler, 'scrollToSectionHandler').mockImplementation(async () => {});

    // IntersectionObserver mock (클래스 기반)
    mockObserverInstance = {
      observe: vi.fn<(target: Element) => void>(),
      unobserve: vi.fn<(target: Element) => void>(),
      disconnect: vi.fn<() => void>(),
    };

    class MockIntersectionObserver implements IntersectionObserver {
      readonly root: Element | Document | null = null;
      readonly rootMargin: string = '';
      readonly thresholds: readonly number[] = [];

      constructor(callback: IntersectionObserverCallback) {
        observerCallback = callback;
      }

      observe = mockObserverInstance.observe;
      unobserve = mockObserverInstance.unobserve;
      disconnect = mockObserverInstance.disconnect;
      takeRecords(): IntersectionObserverEntry[] {
        return [];
      }
    }

    global.IntersectionObserver = MockIntersectionObserver;

    // getElementById mock (Scroll Spy용)
    // 실제 요소가 있으면 그것을 돌려준다 — 가짜 객체를 돌려주면 선택 상자의 이름(aria-labelledby) 계산이 깨진다
    global.document.getElementById = vi.fn((id: string) => {
      return realGetElementById(id) ?? ({ id } as HTMLElement);
    });

  });

  afterEach(() => {
    (window as any).G7Core = originalG7Core;
    global.document.getElementById = realGetElementById;
    vi.clearAllMocks();
  });

  /**
   * 헬퍼 함수: 데스크톱 뷰의 탭 버튼을 찾습니다.
   *
   * 단일 분기 렌더(useResponsive 기반)이므로 데스크톱 모드에서는 tablist 안의 탭만 존재합니다.
   * 탭은 WAI-ARIA 규약에 따라 role="tab" 으로 노출되므로 button 이 아니라 tab 으로 찾습니다.
   */
  const getTabButton = (text: string): HTMLButtonElement | null => {
    const tabs = screen.getAllByRole('tab');
    return tabs.find((tab) => tab.textContent === text) as HTMLButtonElement | null;
  };

  describe('기본 렌더링', () => {
    /**
     * @scenario case=c01
     * @effects tab_navigation_scrolls, tab_nav_renders_tabs_and_initial_active
     */
    it('모든 탭을 렌더링해야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} />);

      // 데스크톱 + 모바일(select option)에서 각각 표시되므로 getAllByText 사용
      expect(screen.getAllByText('기본정보').length).toBeGreaterThan(0);
      expect(screen.getAllByText('목록설정').length).toBeGreaterThan(0);
      expect(screen.getAllByText('권한설정').length).toBeGreaterThan(0);
    });

    /**
     * @scenario case=c02
     * @effects tab_navigation_scrolls, tab_nav_renders_tabs_and_initial_active
     */
    it('div 요소로 렌더링되어야 함', () => {
      const { container } = render(<TabNavigationScroll tabs={mockTabs} />);

      const div = container.querySelector('div');
      expect(div).toBeInTheDocument();
    });

    /**
     * @scenario case=c03
     * @effects tab_navigation_scrolls, tab_nav_renders_tabs_and_initial_active
     */
    it('첫 번째 탭이 기본 활성화되어야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} />);

      const basicButton = getTabButton('기본정보');
      expect(basicButton).toHaveClass('tab-btn-default-active');
    });

    /**
     * @scenario case=c04
     * @effects tab_navigation_scrolls, tab_nav_renders_tabs_and_initial_active
     */
    it('activeTabId가 설정된 탭이 활성화되어야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} activeTabId="list" />);

      const listButton = getTabButton('목록설정');
      expect(listButton).toHaveClass('tab-btn-default-active');
    });
  });

  describe('탭 클릭 이벤트', () => {
    /**
     * @scenario case=c05
     * @effects tab_navigation_scrolls, tab_nav_click_scrolls_and_activates
     */
    it('탭 클릭 시 scrollToSectionHandler가 호출되어야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} />);

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        {
          params: {
            targetId: 'tab_content_list',
            offset: 120,
            delay: 100,
          },
        },
        {}
      );
    });

    /**
     * @scenario case=c06
     * @effects tab_navigation_scrolls, tab_nav_click_scrolls_and_activates
     */
    it('탭 클릭 시 활성 탭이 변경되어야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} />);

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(listButton).toHaveClass('tab-btn-default-active');
    });

    /**
     * @scenario case=c07
     * @effects tab_navigation_scrolls, tab_nav_click_scrolls_and_activates
     */
    it('비활성화된 탭은 클릭할 수 없어야 함', () => {
      const tabsWithDisabled: Tab[] = [
        ...mockTabs,
        { id: 'disabled', label: '비활성화', disabled: true },
      ];

      render(<TabNavigationScroll tabs={tabsWithDisabled} />);

      const disabledButton = getTabButton('비활성화');
      expect(disabledButton).toBeDisabled();
    });
  });

  describe('개별 탭 onClick 콜백 (우선순위 1)', () => {
    /**
     * @scenario case=c08
     * @effects tab_navigation_scrolls, tab_nav_callback_priority
     */
    it('개별 탭 onClick이 있으면 실행하고 기본 동작 실행 안 함', () => {
      const individualOnClick = vi.fn();
      const tabsWithOnClick: Tab[] = [
        { id: 'basic', label: '기본정보', onClick: individualOnClick },
        { id: 'list', label: '목록설정' },
      ];

      render(<TabNavigationScroll tabs={tabsWithOnClick} />);

      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);

      expect(individualOnClick).toHaveBeenCalledWith('basic');
      expect(scrollHandler.scrollToSectionHandler).not.toHaveBeenCalled();
    });
  });

  describe('공통 onTabChange 콜백 (우선순위 2)', () => {
    /**
     * @scenario case=c09
     * @effects tab_navigation_scrolls, tab_nav_callback_priority
     */
    it('onTabChange가 있으면 실행하고 기본 동작 실행 안 함', () => {
      const onTabChange = vi.fn();

      render(<TabNavigationScroll tabs={mockTabs} onTabChange={onTabChange} />);

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(onTabChange).toHaveBeenCalledWith('list');
      expect(scrollHandler.scrollToSectionHandler).not.toHaveBeenCalled();
    });

    /**
     * @scenario case=c10
     * @effects tab_navigation_scrolls, tab_nav_callback_priority
     */
    it('개별 onClick이 없고 onTabChange만 있으면 onTabChange 실행', () => {
      const onTabChange = vi.fn();
      const tabsWithMixed: Tab[] = [
        { id: 'basic', label: '기본정보', onClick: vi.fn() },
        { id: 'list', label: '목록설정' },
      ];

      render(
        <TabNavigationScroll tabs={tabsWithMixed} onTabChange={onTabChange} />
      );

      // 개별 onClick이 있는 탭
      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);
      expect(onTabChange).not.toHaveBeenCalled();

      // 개별 onClick이 없는 탭
      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);
      expect(onTabChange).toHaveBeenCalledWith('list');
    });
  });

  describe('개별 탭 스크롤 설정', () => {
    /**
     * @scenario case=c11
     * @effects tab_navigation_scrolls, tab_nav_scroll_settings_per_tab
     */
    it('탭별로 다른 scrollOffset을 사용해야 함', () => {
      const tabsWithOffset: Tab[] = [
        { id: 'basic', label: '기본정보', scrollOffset: 200 },
        { id: 'list', label: '목록설정' },
      ];

      render(<TabNavigationScroll tabs={tabsWithOffset} scrollOffset={120} />);

      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        {
          params: {
            targetId: 'tab_content_basic',
            offset: 200,
            delay: 100,
          },
        },
        {}
      );
    });

    /**
     * @scenario case=c12
     * @effects tab_navigation_scrolls, tab_nav_scroll_settings_per_tab
     */
    it('탭별로 다른 scrollDelay를 사용해야 함', () => {
      const tabsWithDelay: Tab[] = [
        { id: 'basic', label: '기본정보', scrollDelay: 500 },
        { id: 'list', label: '목록설정' },
      ];

      render(<TabNavigationScroll tabs={tabsWithDelay} scrollDelay={100} />);

      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        {
          params: {
            targetId: 'tab_content_basic',
            offset: 120,
            delay: 500,
          },
        },
        {}
      );
    });
  });

  describe('Scroll Spy 기능', () => {
    /**
     * @scenario case=c13
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('enableScrollSpy가 false면 IntersectionObserver를 생성하지 않음', () => {
      render(<TabNavigationScroll tabs={mockTabs} enableScrollSpy={false} />);

      // enableScrollSpy가 false이면 observe가 호출되지 않아야 함
      expect(mockObserverInstance.observe).not.toHaveBeenCalled();
    });

    /**
     * @scenario case=c14
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('enableScrollSpy가 true면 IntersectionObserver를 생성함', () => {
      render(<TabNavigationScroll tabs={mockTabs} enableScrollSpy={true} />);

      // enableScrollSpy가 true이면 observe가 호출되어야 함
      expect(mockObserverInstance.observe).toHaveBeenCalled();
    });

    /**
     * @scenario case=c15
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('섹션이 화면에 보이면 해당 탭이 활성화되어야 함', async () => {
      render(
        <TabNavigationScroll
          tabs={mockTabs}
          enableScrollSpy={true}
          activeTabId="basic"
        />
      );

      // IntersectionObserver 콜백 시뮬레이션
      const mockEntry: Partial<IntersectionObserverEntry> = {
        isIntersecting: true,
        target: { id: 'tab_content_list' } as HTMLElement,
        intersectionRatio: 0.5,
      };

      await waitFor(() => {
        observerCallback([mockEntry as IntersectionObserverEntry], {} as any);
      });

      await waitFor(() => {
        const listButton = getTabButton('목록설정');
        expect(listButton).toHaveClass('tab-btn-default-active');
      });
    });

    /**
     * 스크롤 영역 맨 위에 닿으면 첫 탭에 불이 들어온다 — 첫 구역이 짧으면(대시보드 개요 = 바로가기 한 줄)
     * 「가장 많이 보이는 구역」은 둘째 구역이라 맨 위에서도 둘째 탭이 켜져 있었다.
     *
     * @scenario case=c15
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('스크롤 영역 맨 위에 닿으면 첫 탭이 활성화되어야 함', async () => {
      const container = document.createElement('div');
      container.id = 'spy_container_top';
      let top = 300;
      Object.defineProperty(container, 'scrollTop', { get: () => top, configurable: true });
      Object.defineProperty(container, 'scrollHeight', { value: 3000, configurable: true });
      Object.defineProperty(container, 'clientHeight', { value: 800, configurable: true });
      document.body.appendChild(container);

      render(<TabNavigationScroll tabs={mockTabs} enableScrollSpy={true} activeTabId="basic" scrollContainerId="spy_container_top" />);

      // 아래로 내려 둘째 구역이 가장 많이 보인다
      await waitFor(() => {
        observerCallback([{ isIntersecting: true, target: { id: 'tab_content_list' }, intersectionRatio: 0.9 } as unknown as IntersectionObserverEntry], {} as any);
      });
      await waitFor(() => expect(getTabButton('목록설정')).toHaveClass('tab-btn-default-active'));

      // 맨 위로 — 교차 비율은 그대로(둘째 구역이 여전히 더 많이 보임)여도 첫 탭
      top = 0;
      container.dispatchEvent(new Event('scroll'));
      await waitFor(() => expect(getTabButton('기본정보')).toHaveClass('tab-btn-default-active'));

      container.remove();
    });

    /**
     * 짧은 구역이 탭 줄 바로 아래(기준선)에 와 있으면, 그 아래 긴 구역이 더 많이 보여도 짧은 구역의 탭이 켜진다 —
     * 「가장 많이 보이는 구역」 판정은 대시보드 방문자 통계(짧음) 위치에서 커뮤니티(김)를 켰다.
     *
     * @scenario case=c15
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('기준선을 지난 마지막 구역의 탭이 켜져야 함(짧은 구역도)', async () => {
      const container = document.createElement('div');
      container.id = 'spy_container_line';
      Object.defineProperty(container, 'scrollTop', { value: 800, configurable: true });
      Object.defineProperty(container, 'scrollHeight', { value: 3000, configurable: true });
      Object.defineProperty(container, 'clientHeight', { value: 800, configurable: true });
      container.getBoundingClientRect = () => ({ top: 0, bottom: 800, height: 800 }) as DOMRect;
      document.body.appendChild(container);
      // 섹션 위치: 기본정보는 이미 위로 지나감, 목록설정(짧음)은 기준선 바로 아래 걸침, 권한설정(김)은 그 아래
      const rects: Record<string, Partial<DOMRect>> = {
        tab_content_basic: { top: -600, bottom: -100, height: 500 },
        tab_content_list: { top: 60, bottom: 260, height: 200 },
        tab_content_permissions: { top: 260, bottom: 1500, height: 1240 },
      };
      (global.document.getElementById as Mock).mockImplementation((id: string) => {
        if (rects[id]) {
          return { id, getBoundingClientRect: () => rects[id] } as unknown as HTMLElement;
        }
        return realGetElementById(id) ?? ({ id } as HTMLElement);
      });

      render(<TabNavigationScroll tabs={mockTabs} enableScrollSpy={true} activeTabId="basic" scrollContainerId="spy_container_line" scrollSpyOffset={56} />);

      // 관찰자는 권한설정이 가장 많이 보인다고 알린다
      await waitFor(() => {
        observerCallback([
          { isIntersecting: true, target: { id: 'tab_content_list' }, intersectionRatio: 0.9 },
          { isIntersecting: true, target: { id: 'tab_content_permissions' }, intersectionRatio: 1 },
        ] as unknown as IntersectionObserverEntry[], {} as any);
      });
      await waitFor(() => expect(getTabButton('목록설정')).toHaveClass('tab-btn-default-active'));

      container.remove();
    });

    /**
     * 탭을 눌러 이동한 뒤 스크롤바를 끌어도(휠·터치·키가 아니어도) 누른 탭 고정이 풀린다.
     *
     * @scenario case=c15
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('스크롤 영역을 누르면(스크롤바 끌기) 누른 탭 고정이 풀려야 함', async () => {
      const container = document.createElement('div');
      container.id = 'spy_container_drag';
      Object.defineProperty(container, 'scrollTop', { value: 500, configurable: true });
      Object.defineProperty(container, 'scrollHeight', { value: 3000, configurable: true });
      Object.defineProperty(container, 'clientHeight', { value: 800, configurable: true });
      document.body.appendChild(container);

      render(<TabNavigationScroll tabs={mockTabs} enableScrollSpy={true} activeTabId="basic" scrollContainerId="spy_container_drag" />);

      fireEvent.click(getTabButton('권한설정')!);
      await waitFor(() => expect(getTabButton('권한설정')).toHaveClass('tab-btn-default-active'));

      container.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
      await waitFor(() => {
        observerCallback([{ isIntersecting: true, target: { id: 'tab_content_list' }, intersectionRatio: 0.9 } as unknown as IntersectionObserverEntry], {} as any);
      });
      await waitFor(() => expect(getTabButton('목록설정')).toHaveClass('tab-btn-default-active'));

      container.remove();
    });

    /**
     * @scenario case=c16
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('숫자형 ID도 올바르게 처리해야 함', async () => {
      const numericTabs: Tab[] = [
        { id: 1, label: '탭1' },
        { id: 2, label: '탭2' },
      ];

      render(
        <TabNavigationScroll
          tabs={numericTabs}
          enableScrollSpy={true}
          activeTabId={1}
        />
      );

      const mockEntry: Partial<IntersectionObserverEntry> = {
        isIntersecting: true,
        target: { id: 'tab_content_2' } as HTMLElement,
        intersectionRatio: 0.5,
      };

      await waitFor(() => {
        observerCallback([mockEntry as IntersectionObserverEntry], {} as any);
      });

      await waitFor(() => {
        const tab2Button = getTabButton('탭2');
        expect(tab2Button).toHaveClass('tab-btn-default-active');
      });
    });

    /**
     * @scenario case=c17
     * @effects tab_navigation_scrolls, tab_nav_scroll_spy_activates_visible_section
     */
    it('존재하지 않는 탭 ID는 무시해야 함', async () => {
      render(
        <TabNavigationScroll
          tabs={mockTabs}
          enableScrollSpy={true}
          activeTabId="basic"
        />
      );

      const mockEntry: Partial<IntersectionObserverEntry> = {
        isIntersecting: true,
        target: { id: 'tab_content_nonexistent' } as HTMLElement,
        intersectionRatio: 0.5,
      };

      await waitFor(() => {
        observerCallback([mockEntry as IntersectionObserverEntry], {} as any);
      });

      // 활성 탭이 변경되지 않아야 함
      const basicButton = getTabButton('기본정보');
      expect(basicButton).toHaveClass('tab-btn-default-active');
    });
  });

  describe('스타일 커스터마이징', () => {
    /**
     * @scenario case=c18
     * @effects tab_navigation_scrolls, tab_nav_style_customizable
     */
    it('className prop을 적용해야 함', () => {
      const { container } = render(
        <TabNavigationScroll tabs={mockTabs} className="custom-class" />
      );

      const div = container.querySelector('div');
      expect(div).toHaveClass('custom-class');
    });

    /**
     * @scenario case=c19
     * @effects tab_navigation_scrolls, tab_nav_style_customizable
     */
    it('style prop을 적용해야 함', () => {
      const { container } = render(
        <TabNavigationScroll tabs={mockTabs} style={{ marginTop: '20px' }} />
      );

      const div = container.querySelector('div');
      expect(div).toHaveStyle({ marginTop: '20px' });
    });

    /**
     * @scenario case=c20
     * @effects tab_navigation_scrolls, tab_nav_style_customizable
     */
    it('activeClassName을 커스터마이징할 수 있어야 함', () => {
      render(
        <TabNavigationScroll
          tabs={mockTabs}
          activeTabId="basic"
          activeClassName="custom-active"
        />
      );

      const basicButton = getTabButton('기본정보');
      expect(basicButton).toHaveClass('custom-active');
    });

    /**
     * @scenario case=c21
     * @effects tab_navigation_scrolls, tab_nav_style_customizable
     */
    it('inactiveClassName을 커스터마이징할 수 있어야 함', () => {
      render(
        <TabNavigationScroll
          tabs={mockTabs}
          activeTabId="basic"
          inactiveClassName="custom-inactive"
        />
      );

      const listButton = getTabButton('목록설정');
      expect(listButton).toHaveClass('custom-inactive');
    });
  });

  describe('scrollContainerId 커스터마이징', () => {
    /**
     * @scenario case=c22
     * @effects tab_navigation_scrolls, tab_nav_scroll_container_custom
     */
    it('scrollContainerId가 지정되면 scrollToSectionHandler에 전달되어야 함', () => {
      render(
        <TabNavigationScroll
          tabs={mockTabs}
          scrollContainerId="my-container"
        />
      );

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        {
          params: {
            targetId: 'tab_content_list',
            offset: 120,
            delay: 100,
            scrollContainerId: 'my-container',
          },
        },
        {}
      );
    });

    /**
     * @scenario case=c23
     * @effects tab_navigation_scrolls, tab_nav_scroll_container_custom
     */
    it('scrollContainerId가 없으면 params에 undefined로 전달되어야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} />);

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        {
          params: {
            targetId: 'tab_content_list',
            offset: 120,
            delay: 100,
            scrollContainerId: undefined,
          },
        },
        {}
      );
    });

    /**
     * @scenario case=c24
     * @effects tab_navigation_scrolls, tab_nav_scroll_container_custom
     */
    it('scrollContainerId가 지정되면 IntersectionObserver root를 해당 element로 설정해야 함', () => {
      const mockContainer = document.createElement('div');
      mockContainer.id = 'scroll-container';
      document.body.appendChild(mockContainer);

      // scrollContainerId에 해당하는 element를 반환하도록 설정
      global.document.getElementById = vi.fn((id: string) => {
        if (id === 'scroll-container') return mockContainer;
        return realGetElementById(id) ?? ({ id } as HTMLElement);
      });

      let capturedRoot: Element | Document | null | undefined;
      class MockIntersectionObserverWithRoot implements IntersectionObserver {
        readonly root: Element | Document | null = null;
        readonly rootMargin: string = '';
        readonly thresholds: readonly number[] = [];

        constructor(callback: IntersectionObserverCallback, options?: IntersectionObserverInit) {
          observerCallback = callback;
          capturedRoot = options?.root;
        }

        observe = mockObserverInstance.observe;
        unobserve = mockObserverInstance.unobserve;
        disconnect = mockObserverInstance.disconnect;
        takeRecords(): IntersectionObserverEntry[] {
          return [];
        }
      }

      global.IntersectionObserver = MockIntersectionObserverWithRoot;

      render(
        <TabNavigationScroll
          tabs={mockTabs}
          enableScrollSpy={true}
          scrollContainerId="scroll-container"
        />
      );

      expect(capturedRoot).toBe(mockContainer);

      document.body.removeChild(mockContainer);
    });
  });

  describe('sectionIdPrefix 커스터마이징', () => {
    /**
     * @scenario case=c25
     * @effects tab_navigation_scrolls, tab_nav_scroll_settings_per_tab
     */
    it('sectionIdPrefix를 변경할 수 있어야 함', () => {
      render(
        <TabNavigationScroll
          tabs={mockTabs}
          sectionIdPrefix="custom_section_"
        />
      );

      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        {
          params: {
            targetId: 'custom_section_basic',
            offset: 120,
            delay: 100,
          },
        },
        {}
      );
    });
  });

  describe('enableScrollSpy + onTabChange 조합', () => {
    /**
     * @scenario case=c26
     * @effects tab_navigation_scrolls, tab_nav_callback_priority
     */
    it('enableScrollSpy=true이면 onTabChange 실행 후에도 스크롤이 실행되어야 함', () => {
      const onTabChange = vi.fn();

      render(
        <TabNavigationScroll
          tabs={mockTabs}
          enableScrollSpy={true}
          onTabChange={onTabChange}
        />
      );

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(onTabChange).toHaveBeenCalledWith('list');
      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalled();
    });

    /**
     * @scenario case=c27
     * @effects tab_navigation_scrolls, tab_nav_callback_priority
     */
    it('enableScrollSpy=false이면 onTabChange 실행 후 스크롤 실행 안 함 (기존 동작)', () => {
      const onTabChange = vi.fn();

      render(
        <TabNavigationScroll
          tabs={mockTabs}
          enableScrollSpy={false}
          onTabChange={onTabChange}
        />
      );

      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);

      expect(onTabChange).toHaveBeenCalledWith('list');
      expect(scrollHandler.scrollToSectionHandler).not.toHaveBeenCalled();
    });

    /**
     * @scenario case=c28
     * @effects tab_navigation_scrolls, tab_nav_callback_priority
     */
    it('enableScrollSpy=true + 개별 onClick이면 onClick 실행 후에도 스크롤이 실행되어야 함', () => {
      const individualOnClick = vi.fn();
      const tabsWithClick: Tab[] = [
        { id: 'basic', label: '기본정보', onClick: individualOnClick },
        { id: 'list', label: '목록설정' },
      ];

      render(
        <TabNavigationScroll
          tabs={tabsWithClick}
          enableScrollSpy={true}
        />
      );

      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);

      expect(individualOnClick).toHaveBeenCalledWith('basic');
      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalled();
    });
  });

  describe('모바일 (useResponsive isMobile=true)', () => {
    beforeEach(() => {
      setMobile();
    });

    /**
     * @scenario case=c40
     * @effects tab_navigation_scrolls, tab_nav_mobile_keeps_layout_padding
     */
    it('모바일 모양도 레이아웃이 준 className 의 여백을 따른다', () => {
      // 게시판 설정 하위 탭 막대(`#sub_tab_navigation`)는 좌우 24px(px-6)를 준다. 종전 모바일 모양은
      // 자기 클래스(px-4 py-3)로 감싸 16px 로 줄었다.
      const { container } = render(
        <TabNavigationScroll id="sub_tab_navigation" tabs={mockTabs} className="bg-white flex gap-1 px-6" />
      );
      const wrapper = container.querySelector('#sub_tab_navigation') as HTMLElement;

      expect(wrapper).not.toBeNull();
      expect(wrapper.className.split(/\s+/), '레이아웃 className 의 좌우 여백이 빠졌습니다').toContain('px-6');
      expect(wrapper.className.split(/\s+/)).not.toContain('px-4');
      // 위아래 여백은 선택 상자 둘레로 부품이 더한다
      expect(wrapper.className.split(/\s+/)).toContain('py-3');
    });

    /**
     * @scenario case=c41
     * @effects tab_navigation_scrolls, tab_nav_mobile_select_fallback
     */
    it('모바일 판정은 렌더 폭(편집기 미리보기 폭 포함)으로 한다 — 767 은 모바일, 768 은 데스크톱', () => {
      mockUseResponsive.mockReturnValue({ width: 767, isMobile: true, isTablet: false, isDesktop: false, matchedPreset: 'mobile' as const });
      const { container, rerender } = render(<TabNavigationScroll tabs={mockTabs} />);
      expect(container.querySelector('[role="tablist"]')).toBeNull();

      mockUseResponsive.mockReturnValue({ width: 768, isMobile: false, isTablet: true, isDesktop: false, matchedPreset: 'tablet' as const });
      rerender(<TabNavigationScroll tabs={[...mockTabs]} />);
      expect(container.querySelector('[role="tablist"]')).not.toBeNull();
    });

    /**
     * @scenario case=c29
     * @effects tab_navigation_scrolls, tab_nav_mobile_select_fallback
     */
    it('데스크톱 Nav 버튼 대신 Select 드롭다운만 렌더링해야 함', () => {
      const { container } = render(<TabNavigationScroll tabs={mockTabs} />);

      // 데스크톱 분기의 탭 버튼들이 없어야 함 — Select trigger 1개만 존재
      const buttons = container.querySelectorAll('button');
      expect(buttons.length).toBe(1);
    });

    /**
     * @scenario case=c30
     * @effects tab_navigation_scrolls, tab_nav_mobile_select_fallback
     */
    it('현재 활성 탭의 label을 Select trigger에 표시해야 함', () => {
      render(<TabNavigationScroll tabs={mockTabs} activeTabId="list" />);

      expect(screen.getByText('목록설정')).toBeInTheDocument();
    });

    /**
     * @scenario case=c31
     * @effects tab_navigation_scrolls, tab_nav_mobile_select_fallback
     */
    it('Select trigger 클릭 → 옵션 선택 시 scrollToSectionHandler가 호출되어야 함', () => {
      const { container } = render(<TabNavigationScroll tabs={mockTabs} />);

      // Select trigger 열기
      const trigger = container.querySelector('button');
      fireEvent.click(trigger!);

      // 옵션 클릭 (custom Select dropdown 내부)
      const options = screen.getAllByText('목록설정');
      const optionButton = options
        .map((el) => el.closest('button'))
        .find((btn) => btn !== trigger);

      if (optionButton) {
        fireEvent.click(optionButton);
        expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalled();
      }
    });
  });

  describe('복합 시나리오', () => {
    /**
     * @scenario case=c32
     * @effects tab_navigation_scrolls, tab_nav_scroll_settings_per_tab
     */
    it('개별 설정, 공통 설정, 기본값을 모두 함께 사용할 수 있어야 함', () => {
      const onTabChange = vi.fn();
      const individualOnClick = vi.fn();

      const complexTabs: Tab[] = [
        {
          id: 'basic',
          label: '기본정보',
          onClick: individualOnClick,
          scrollOffset: 200,
        },
        { id: 'list', label: '목록설정', scrollDelay: 300 },
        { id: 'permissions', label: '권한설정', disabled: true },
      ];

      render(
        <TabNavigationScroll
          tabs={complexTabs}
          scrollOffset={120}
          scrollDelay={100}
          onTabChange={onTabChange}
        />
      );

      // 개별 onClick이 있는 탭
      const basicButton = getTabButton('기본정보');
      fireEvent.click(basicButton!);
      expect(individualOnClick).toHaveBeenCalledWith('basic');
      expect(onTabChange).not.toHaveBeenCalled();

      // 공통 onTabChange 사용하는 탭
      const listButton = getTabButton('목록설정');
      fireEvent.click(listButton!);
      expect(onTabChange).toHaveBeenCalledWith('list');

      // 비활성화된 탭
      const permissionsButton = getTabButton('권한설정');
      expect(permissionsButton).toBeDisabled();
    });
  });

  /**
   * 접근성 — WAI-ARIA Tabs 규약.
   *
   * 탭이 평범한 버튼으로만 렌더되면 보조기기가 "탭 목록 중 몇 번째, 선택됨" 을 알릴 수 없고,
   * 목록 안 이동도 Tab 키로 전 탭을 훑어야 한다.
   */
  describe('접근성 (WAI-ARIA Tabs)', () => {
    /**
     * @scenario case=c33
     * @effects tab_navigation_scrolls, tab_nav_wai_aria_tabs_keyboard
     */
    it('목록은 tablist, 각 항목은 tab 으로 노출된다', () => {
      render(<TabNavigationScroll tabs={mockTabs} activeTabId="list" />);

      expect(screen.getByRole('tablist')).toBeInTheDocument();
      expect(screen.getAllByRole('tab')).toHaveLength(3);
    });

    /**
     * @scenario case=c34
     * @effects tab_navigation_scrolls, tab_nav_wai_aria_tabs_keyboard
     */
    it('활성 탭만 aria-selected=true 이고 Tab 키 초점을 받는다', () => {
      render(<TabNavigationScroll tabs={mockTabs} activeTabId="list" />);

      const tabs = screen.getAllByRole('tab');
      expect(tabs[0]).toHaveAttribute('aria-selected', 'false');
      expect(tabs[1]).toHaveAttribute('aria-selected', 'true');
      expect(tabs[0]).toHaveAttribute('tabindex', '-1');
      expect(tabs[1]).toHaveAttribute('tabindex', '0');
    });

    /**
     * @scenario case=c35
     * @effects tab_navigation_scrolls, tab_nav_wai_aria_tabs_keyboard
     */
    it('좌우 화살표로 이동하며 비활성 탭은 건너뛴다', () => {
      const onTabChange = vi.fn();
      const withDisabled: Tab[] = [
        { id: 'basic', label: '기본정보' },
        { id: 'list', label: '목록설정', disabled: true },
        { id: 'permissions', label: '권한설정' },
      ];
      render(
        <TabNavigationScroll tabs={withDisabled} activeTabId="basic" onTabChange={onTabChange} />
      );

      fireEvent.keyDown(screen.getAllByRole('tab')[0], { key: 'ArrowRight' });
      expect(onTabChange).toHaveBeenLastCalledWith('permissions');
    });

    /**
     * @scenario case=c36
     * @effects tab_navigation_scrolls, tab_nav_wai_aria_tabs_keyboard
     */
    it('Home/End 로 첫/마지막 탭으로 이동한다', () => {
      const onTabChange = vi.fn();
      render(
        <TabNavigationScroll tabs={mockTabs} activeTabId="list" onTabChange={onTabChange} />
      );

      const tabs = screen.getAllByRole('tab');
      fireEvent.keyDown(tabs[1], { key: 'End' });
      expect(onTabChange).toHaveBeenLastCalledWith('permissions');

      fireEvent.keyDown(tabs[1], { key: 'Home' });
      expect(onTabChange).toHaveBeenLastCalledWith('basic');
    });

    /**
     * @scenario case=c37
     * @effects tab_navigation_scrolls, tab_nav_wai_aria_tabs_keyboard
     */
    it('모바일 전환 시에는 tablist/tab 을 두지 않는다', () => {
      setMobile();
      render(<TabNavigationScroll tabs={mockTabs} activeTabId="basic" />);

      // 모바일은 탭 목록이 아니라 단일 선택 UI 이므로 tablist 규약을 적용하지 않는다.
      expect(screen.queryByRole('tablist')).not.toBeInTheDocument();
      expect(screen.queryAllByRole('tab')).toHaveLength(0);
    });
  });

  describe('항목별 표시 조건(if)', () => {
    // 확장이 탭 목록에 끼워 넣는 항목은 본문 카드와 같은 조건(`if`)을 단다 — 조건이 거짓이면 갈 곳이 없으므로
    // 탭도 그리지 않는다(관리자 회원 수정 화면의 「배송국가」·신규 등록 화면의 「활동정보」 빈 탭 회귀).
    const conditionalTabs = [
      { id: 'always', label: '항상 보임' },
      { id: 'hidden', label: '조건 거짓', if: false },
      { id: 'shown', label: '조건 참', if: true },
      // `{{route?.id}}` 같은 식은 거짓일 때 false 가 아니라 undefined 로 평가된다 — 키가 있으면 숨는다
      { id: 'u', label: '조건 미정', if: undefined },
      { id: 's', label: '조건 문자열', if: 'a2ead72d' },
    ] as Tab[];

    /**
     * @scenario case=c38
     * @effects tab_navigation_scrolls
     */
    it('데스크톱: if 가 false 인 탭은 그리지 않고 나머지는 그린다', () => {
      render(<TabNavigationScroll tabs={conditionalTabs} />);

      expect(screen.queryAllByText('조건 거짓')).toHaveLength(0);
      expect(screen.queryAllByText('조건 미정')).toHaveLength(0);
      expect(screen.getAllByText('조건 문자열').length).toBeGreaterThan(0);
      expect(screen.getAllByText('항상 보임').length).toBeGreaterThan(0);
      expect(screen.getAllByText('조건 참').length).toBeGreaterThan(0);
    });

    /**
     * @scenario case=c39
     * @effects tab_navigation_scrolls
     */
    it('모바일 선택 목록에도 if 가 false 인 탭은 없다', () => {
      setMobile();
      const { container } = render(<TabNavigationScroll tabs={conditionalTabs} />);

      const trigger = container.querySelector('button');
      expect(trigger).not.toBeNull();
      fireEvent.click(trigger as HTMLButtonElement);

      expect(screen.queryAllByText('조건 거짓')).toHaveLength(0);
      expect(screen.getAllByText('조건 참').length).toBeGreaterThan(0);
    });
  });

  describe('항목 조건(if)', () => {
    // 확장이 inject_props 로 덧붙이는 탭(회원 상세 「반응」·「스크랩」 등)은 항목에 if 를 싣는다.
    // 엔진은 그 표현식을 값(boolean 등)으로 풀어 넘기므로, 거짓인 항목은 탭 목록에서 빠져야 한다.
    const conditionalTabs = [
      { id: 'basic', label: '기본정보' },
      { id: 'ext_board_scraps', label: '스크랩', if: true },
      { id: 'ext_board_reactions', label: '반응', if: false },
      { id: 'activity_info', label: '활동정보', if: undefined },
      { id: 'ext_mileage', label: '마일리지', if: 'yes' },
    ] as unknown as Tab[];

    // @scenario viewport=desktop
    // @effects tab_nav_hides_items_with_falsy_if
    it('if 가 거짓인 항목은 탭 버튼을 그리지 않는다', () => {
      render(<TabNavigationScroll tabs={conditionalTabs} />);

      const labels = screen.getAllByRole('tab').map((tab) => tab.textContent);
      expect(labels).toEqual(['기본정보', '스크랩', '마일리지']);
    });

    // @scenario viewport=mobile
    // @effects tab_nav_hides_items_with_falsy_if
    it('모바일 선택 목록에서도 if 가 거짓인 항목을 뺀다', () => {
      setMobile();
      render(<TabNavigationScroll tabs={conditionalTabs} activeTabId="basic" />);

      fireEvent.click(screen.getByRole('button', { name: /기본정보/ }));
      expect(screen.queryByText('반응')).not.toBeInTheDocument();
      expect(screen.queryByText('활동정보')).not.toBeInTheDocument();
      expect(screen.getAllByText('마일리지').length).toBeGreaterThan(0);
    });

    // @scenario viewport=desktop
    // @effects tab_nav_hides_items_with_falsy_if
    it('화살표 이동은 숨긴 항목을 건너뛴다', () => {
      const onTabChange = vi.fn();
      render(
        <TabNavigationScroll tabs={conditionalTabs} activeTabId="ext_board_scraps" onTabChange={onTabChange} />
      );

      fireEvent.keyDown(screen.getAllByRole('tab')[1], { key: 'ArrowRight' });
      expect(onTabChange).toHaveBeenLastCalledWith('ext_mileage');
    });
  });

  describe('누른 탭 고정 (Scroll Spy)', () => {
    // 회원 상세에서 아래쪽 탭을 누르면 스크롤이 끝나기 전에 Scroll Spy 가 다시 켜져, 스크롤 도중·바닥 도달 때
    // 보이는 다른 섹션(마지막 탭 등)이 활성으로 바뀌었다(7.1.0 실측). 누른 탭은 사용자가 직접
    // 스크롤(휠·터치·키보드)할 때까지 활성으로 남는다.
    const spyTabs: Tab[] = [
      { id: 'basic', label: '기본정보' },
      { id: 'reactions', label: '반응' },
      { id: 'shopping', label: '쇼핑 데이터' },
    ];

    /** 관찰 콜백에 섹션 교차를 흘린다 */
    const intersect = (id: string, ratio: number) => {
      const entry: IntersectionObserverEntry = {
        isIntersecting: true,
        target: { id: `tab_content_${id}` } as HTMLElement,
        intersectionRatio: ratio,
        boundingClientRect: {} as DOMRectReadOnly,
        intersectionRect: {} as DOMRectReadOnly,
        rootBounds: null,
        time: 0,
      };
      observerCallback([entry], {} as any);
    };

    // @scenario viewport=desktop
    // @effects tab_nav_clicked_tab_stays_active_until_user_scroll
    it('누른 뒤 스크롤 지연이 지나도 다른 섹션이 더 보여도 누른 탭이 활성으로 남는다', async () => {
      render(<TabNavigationScroll tabs={spyTabs} enableScrollSpy={true} activeTabId="basic" />);
      fireEvent.click(getTabButton('반응')!);
      // 종전 구현이 Scroll Spy 를 다시 켜던 시점(지연 100ms + 500ms)을 넘긴다
      await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 700));
      });
      await act(async () => {
        intersect('shopping', 0.9);
      });
      expect(getTabButton('반응')).toHaveAttribute('aria-selected', 'true');
      expect(getTabButton('쇼핑 데이터')).toHaveAttribute('aria-selected', 'false');
    });

    // @scenario viewport=desktop
    // @effects tab_nav_clicked_tab_stays_active_until_user_scroll
    it('사용자가 휠로 스크롤하면 다시 보이는 섹션을 따라간다', async () => {
      render(<TabNavigationScroll tabs={spyTabs} enableScrollSpy={true} activeTabId="basic" />);
      fireEvent.click(getTabButton('반응')!);
      fireEvent.wheel(window, { deltaY: 120 });
      intersect('shopping', 0.9);
      await waitFor(() => {
        expect(getTabButton('쇼핑 데이터')).toHaveAttribute('aria-selected', 'true');
      });
    });

    // @scenario viewport=mobile
    // @effects tab_nav_clicked_tab_stays_active_until_user_scroll
    it('모바일 선택 목록으로 고른 탭도 고정된다', async () => {
      setMobile();
      render(<TabNavigationScroll tabs={spyTabs} enableScrollSpy={true} activeTabId="basic" />);
      fireEvent.click(screen.getByRole('button', { name: /기본정보/ }));
      fireEvent.click(screen.getByText('반응'));
      await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 700));
      });
      await act(async () => {
        intersect('shopping', 0.9);
      });
      expect(screen.getByRole('button', { name: /반응/ })).toBeInTheDocument();
      expect(screen.queryByRole('button', { name: /쇼핑 데이터/ })).not.toBeInTheDocument();
    });
  });

  describe('탭의 빨간 점 (errorDot)', () => {
    const dotTabs: Tab[] = [
      { id: 'basic', label: '기본정보', errorDot: true },
      { id: 'list', label: '목록설정', errorDot: false },
      { id: 'permissions', label: '권한설정' },
    ];

    // @scenario viewport=desktop
    // @effects tab_nav_error_dot_marks_tab
    it('errorDot 이 참인 탭 이름 옆에만 점을 그리고, 점의 읽기 이름은 errorDotLabel 이다', () => {
      render(<TabNavigationScroll tabs={dotTabs} errorDotLabel="오류가 있는 칸이 있습니다" />);

      const tabs = screen.getAllByRole('tab');
      expect(tabs.map((tab) => tab.querySelector('[data-tab-error-dot]') !== null)).toEqual([true, false, false]);
      const dot = tabs[0].querySelector('[data-tab-error-dot]') as HTMLElement;
      expect(dot.getAttribute('role')).toBe('img');
      expect(dot.getAttribute('aria-label')).toBe('오류가 있는 칸이 있습니다');
      expect(dot.className).toContain('bg-red-500');
      expect(dot.className).toContain('dark:bg-red-400');
      // 탭 이름은 그대로다
      expect(tabs[0].textContent).toBe('기본정보');
    });

    // @scenario viewport=desktop
    // @effects tab_nav_error_dot_marks_tab
    it('레이아웃 식이 글자 「true」로 풀려 와도 점을 그리고, 그 밖의 값은 그리지 않는다', () => {
      const tabs: Tab[] = [
        { id: 'a', label: '가', errorDot: 'true' },
        { id: 'b', label: '나', errorDot: 'false' },
        { id: 'c', label: '다', errorDot: '' },
      ];
      render(<TabNavigationScroll tabs={tabs} />);

      expect(screen.getAllByRole('tab').map((tab) => tab.querySelector('[data-tab-error-dot]') !== null)).toEqual([true, false, false]);
    });

    // @scenario viewport=mobile
    // @effects tab_nav_error_dot_marks_tab
    it('모바일 선택 목록에서는 탭 이름 뒤에 표식을 붙인다', () => {
      setMobile();
      render(<TabNavigationScroll tabs={dotTabs} activeTabId="list" />);

      fireEvent.click(screen.getByRole('button', { name: /목록설정/ }));
      expect(screen.getByText('기본정보 ●')).toBeInTheDocument();
      expect(screen.queryByText('목록설정 ●')).not.toBeInTheDocument();
    });
  });

  /**
   * 고정 탭 막대의 실제 높이 — 탭이 줄을 넘겨 막대가 높아지면(회원 상세 1440 두 줄 85px·1024 세 줄 131px)
   * 레이아웃의 고정 오프셋으로는 구역 머리가 막대 밑에 가리거나 멀리 선다. 막대가 스스로 고정이면 부품이 높이를 재서
   * 「막대 아래끝 + 17px」보다 작게 서지 않게 하고, 레이아웃 값은 하한으로 남긴다(이중 가산 없음).
   */
  describe('고정 막대 실제 높이', () => {
    const stickBar = (bar: HTMLElement, height: number) => {
      bar.getBoundingClientRect = () => ({ top: 0, bottom: height, height, left: 0, right: 0, width: 0, x: 0, y: 0, toJSON: () => ({}) }) as DOMRect;
    };

    /**
     * @scenario case=c42
     * @effects tab_navigation_scrolls, tab_nav_sticky_bar_measured_offset
     */
    it('스스로 고정된 막대가 두 줄(85px)이면 이동 오프셋은 막대 아래끝 + 17 = 102', () => {
      render(<TabNavigationScroll tabs={mockTabs} scrollOffset={56} style={{ position: 'sticky', top: 0 }} />);
      stickBar(screen.getByRole('tablist'), 85);

      fireEvent.click(getTabButton('목록설정')!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        { params: expect.objectContaining({ targetId: 'tab_content_list', offset: 102 }) },
        {}
      );
    });

    /**
     * @scenario case=c43
     * @effects tab_navigation_scrolls, tab_nav_sticky_bar_measured_offset
     */
    it('한 줄(39px) 고정 막대는 레이아웃 값 56 그대로 — 측정값(56)과 더해지지 않는다', () => {
      render(<TabNavigationScroll tabs={mockTabs} scrollOffset={56} style={{ position: 'sticky', top: 0 }} />);
      stickBar(screen.getByRole('tablist'), 39);

      fireEvent.click(getTabButton('목록설정')!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        { params: expect.objectContaining({ offset: 56 }) },
        {}
      );
    });

    /**
     * 부모 sticky_header 안 하위 탭(환경설정·게시판 설정·GDPR)은 막대 자신이 고정이 아니다 — 레이아웃 값만 쓴다.
     *
     * @scenario case=c44
     * @effects tab_navigation_scrolls, tab_nav_sticky_bar_measured_offset
     */
    it('막대 자신이 고정이 아니면 높이와 무관하게 레이아웃 값(180)을 쓴다', () => {
      render(<TabNavigationScroll tabs={mockTabs} scrollOffset={180} />);
      stickBar(screen.getByRole('tablist'), 131);

      fireEvent.click(getTabButton('목록설정')!);

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        { params: expect.objectContaining({ offset: 180 }) },
        {}
      );
    });

    /**
     * @scenario case=c45
     * @effects tab_navigation_scrolls, tab_nav_sticky_bar_measured_offset
     */
    it('좁은 화면 「섹션 이동」 상자(65px)도 재서, 레이아웃 값 56 보다 큰 82 로 선다', () => {
      setMobile();
      const { container } = render(<TabNavigationScroll tabs={mockTabs} scrollOffset={56} style={{ position: 'sticky', top: 0 }} />);
      stickBar(container.firstElementChild as HTMLElement, 65);

      fireEvent.click(screen.getByRole('button', { name: /기본정보/ }));
      fireEvent.click(screen.getByText('목록설정'));

      expect(scrollHandler.scrollToSectionHandler).toHaveBeenCalledWith(
        { params: expect.objectContaining({ targetId: 'tab_content_list', offset: 82 }) },
        {}
      );
    });

    /**
     * 스크롤 추적 기준선도 막대 아래끝부터 잰다 — 세 줄(131px) 막대면 기준선 = 131 + 160 = 291.
     * 레이아웃 값 56 으로만 재면 기준선 216 이라 막대 밑 250 에 머리가 온 구역을 놓친다.
     *
     * @scenario case=c46
     * @effects tab_nav_scroll_spy_activates_visible_section, tab_nav_sticky_bar_measured_offset
     */
    it('스크롤 추적 기준선이 고정 막대의 실제 아래끝을 따른다', async () => {
      const container = document.createElement('div');
      container.id = 'spy_container_bar';
      Object.defineProperty(container, 'scrollTop', { value: 800, configurable: true });
      Object.defineProperty(container, 'scrollHeight', { value: 3000, configurable: true });
      Object.defineProperty(container, 'clientHeight', { value: 800, configurable: true });
      container.getBoundingClientRect = () => ({ top: 0, bottom: 800, height: 800 }) as DOMRect;
      document.body.appendChild(container);
      const rects: Record<string, Partial<DOMRect>> = {
        tab_content_basic: { top: -600, bottom: 250, height: 850 },
        tab_content_list: { top: 250, bottom: 900, height: 650 },
        tab_content_permissions: { top: 900, bottom: 1800, height: 900 },
      };
      (global.document.getElementById as Mock).mockImplementation((id: string) => {
        if (rects[id]) {
          return { id, getBoundingClientRect: () => rects[id] } as unknown as HTMLElement;
        }
        return realGetElementById(id) ?? ({ id } as HTMLElement);
      });

      render(<TabNavigationScroll tabs={mockTabs} enableScrollSpy={true} activeTabId="basic" scrollContainerId="spy_container_bar" scrollSpyOffset={56} style={{ position: 'sticky', top: 0 }} />);
      stickBar(screen.getByRole('tablist'), 131);

      container.dispatchEvent(new Event('scroll'));
      await waitFor(() => expect(getTabButton('목록설정')).toHaveClass('tab-btn-default-active'));

      container.remove();
    });
  });
});
