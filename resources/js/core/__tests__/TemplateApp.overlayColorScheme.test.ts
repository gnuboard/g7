/**
 * @file TemplateApp.overlayColorScheme.test.ts
 * @description 화면 전환·스켈레톤·스피너 덮개의 다크 판정이 템플릿 선언(색상 테마 중립 표식)을 따른다 (공개 #166, engine-v1.101.0)
 *
 * 버그: 세 덮개가 `<html class="dark">` 만 직접 봤다. 시스템 설정(`media-query`)을 따르거나 다른 클래스(`.theme-dark`)로
 *   다크를 켜는 템플릿에서는 화면이 다크인데 덮개가 밝게 번쩍였다.
 * 수정: `getColorSchemeSignal().get()` 으로 판정한다. 실제 TemplateApp 메서드를 부른다(알고리즘 복제 없음).
 *
 * @scenario-manifest tests/scenarios/extension-css-self-supply.yaml
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { adoptedCssTexts, installAdoptedStub } from '../style/__tests__/adoptedStub';
import { getColorSchemeSignal } from '../theme/ColorSchemeSignal';

const { sharedActionDispatcher } = vi.hoisted(() => ({
  sharedActionDispatcher: {
    setNavigate: vi.fn(),
    setGlobalState: vi.fn(),
    setDefaultContext: vi.fn(),
    setGlobalStateUpdater: vi.fn(),
    registerHandler: vi.fn(),
    customHandlers: new Map(),
  },
}));

vi.mock('../template-engine', () => ({
  initTemplateEngine: vi.fn().mockResolvedValue(undefined),
  renderTemplate: vi.fn().mockResolvedValue(undefined),
  destroyTemplate: vi.fn(),
  releaseTemplateRoot: vi.fn(),
  getActionDispatcher: vi.fn().mockReturnValue(sharedActionDispatcher),
  getState: vi.fn(() => ({})),
  updateTemplateData: vi.fn(),
}));

vi.mock('../template-engine/ComponentRegistry', () => {
  const mockInstance: any = {
    loadComponents: vi.fn().mockResolvedValue(undefined),
    getComponent: vi.fn().mockReturnValue(null),
    hasComponent: vi.fn().mockReturnValue(true),
    getInstance: vi.fn(),
  };
  mockInstance.getInstance.mockReturnValue(mockInstance);
  return { ComponentRegistry: { getInstance: vi.fn(() => mockInstance) } };
});

import { TemplateApp } from '../TemplateApp';

/**
 * 시스템 다크 설정을 흉내 낸다.
 *
 * @param matches `prefers-color-scheme: dark` 일치 여부
 * @returns 없음
 */
function stubSystemDark(matches: boolean): void {
  vi.stubGlobal('matchMedia', vi.fn((query: string) => ({
    matches: query.includes('prefers-color-scheme: dark') ? matches : false,
    media: query,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
  })));
}

describe('TemplateApp 덮개 다크 판정 — 템플릿 선언을 따른다', () => {
  let app: any;
  let restore: () => void;
  const signal = getColorSchemeSignal();

  beforeEach(() => {
    restore = installAdoptedStub();
    document.documentElement.className = '';
    document.body.className = '';
    document.head.innerHTML = '';
    document.body.innerHTML = '<div id="app"><div id="main_content_area"><p>이전 화면</p></div></div>';
    (window as any).G7Core = { t: () => '' };
    app = new TemplateApp({ templateId: 'sirsoft-basic', locale: 'ko' } as any);
  });

  afterEach(() => {
    app.hideTransitionOverlay();
    signal.stop();
    restore();
    vi.unstubAllGlobals();
    document.documentElement.className = '';
    delete (window as any).G7Core;
  });

  /**
   * 세 덮개를 차례로 띄워 다크로 그려졌는지 모은다.
   *
   * @returns 덮개별 다크 여부
   */
  async function overlayDarkness(): Promise<Record<string, boolean>> {
    app.showTransitionOverlay({ enabled: true, style: 'opaque', target: 'main_content_area' });
    const transition = adoptedCssTexts().join('').includes('17,24,39');
    app.hideTransitionOverlay();

    const { ComponentRegistry } = await import('../template-engine/ComponentRegistry');
    (ComponentRegistry.getInstance() as any).getComponent.mockReturnValueOnce(() => null);
    app.showTransitionOverlay(
      { enabled: true, style: 'skeleton', target: 'main_content_area', skeleton: { component: 'PageSkeleton' } },
      { components: [] }
    );
    const skeleton = adoptedCssTexts().join('').includes('17,24,39');
    app.hideTransitionOverlay();

    app.showTransitionOverlay({ enabled: true, style: 'spinner', target: 'main_content_area' });
    const spinner = document.querySelector('.g7-spinner-overlay')!.classList.contains('g7-spinner-overlay--dark');
    app.hideTransitionOverlay();

    return { transition, skeleton, spinner };
  }

  /**
   * @scenario case=overlay_scheme_c01
   * @effects overlay_and_failure_notice_follow_declared_scheme
   */
  it('media-query 선언 + 시스템 다크 → .dark 클래스가 없어도 세 덮개가 다크', async () => {
    stubSystemDark(true);
    signal.start({ strategy: 'media-query' });

    expect(await overlayDarkness()).toEqual({ transition: true, skeleton: true, spinner: true });
  });

  /**
   * @scenario case=overlay_scheme_c02
   * @effects overlay_and_failure_notice_follow_declared_scheme
   */
  it('ancestor-class .theme-dark 선언 → 그 클래스일 때만 다크, .dark 는 무시', async () => {
    signal.start({ strategy: 'ancestor-class', selector: '.theme-dark' });

    document.documentElement.className = 'dark';
    expect(await overlayDarkness()).toEqual({ transition: false, skeleton: false, spinner: false });

    document.documentElement.className = 'theme-dark';
    expect(await overlayDarkness()).toEqual({ transition: true, skeleton: true, spinner: true });
  });

  /**
   * @scenario case=overlay_scheme_c03
   * @effects overlay_and_failure_notice_follow_declared_scheme
   */
  it('선언이 없는 템플릿은 종전처럼 .dark 클래스를 따르고, 명시한 none 은 늘 라이트', async () => {
    signal.start(undefined);
    document.documentElement.className = 'dark';
    expect(await overlayDarkness()).toEqual({ transition: true, skeleton: true, spinner: true });

    signal.start({ strategy: 'none' });
    expect(await overlayDarkness()).toEqual({ transition: false, skeleton: false, spinner: false });
  });
});
