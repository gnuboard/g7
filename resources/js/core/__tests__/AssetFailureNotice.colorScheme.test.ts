/**
 * 구동 자산 로드 실패 안내 배너 — 다크 판정이 템플릿 선언(색상 테마 중립 표식)을 따른다 (공개 #166, engine-v1.101.0)
 *
 * @scenario-manifest tests/scenarios/extension-css-self-supply.yaml
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearAllAssetFailures, notifyAssetFailure } from '../assets/AssetFailureNotice';
import { ColorSchemeSignal, getColorSchemeSignal } from '../theme/ColorSchemeSignal';

/**
 * 배너 상자의 배경색을 돌려준다.
 *
 * @returns 인라인 배경색 문자열
 */
const boxStyle = (): string => document.querySelector<HTMLElement>('#g7-asset-failure-notice > *')?.style.cssText ?? '';

describe('AssetFailureNotice 다크 판정', () => {
  const signal = getColorSchemeSignal();
  let lightStyle = '';

  beforeEach(() => {
    clearAllAssetFailures();
    document.body.innerHTML = '';
    document.documentElement.className = '';
    signal.start({ strategy: 'none' });
    notifyAssetFailure({ id: 'probe', label: '편집기' });
    lightStyle = boxStyle();
    clearAllAssetFailures();
  });

  afterEach(() => {
    clearAllAssetFailures();
    signal.stop();
    vi.unstubAllGlobals();
    document.documentElement.className = '';
  });

  /**
   * 안내를 띄워 라이트와 다른 색인지 본다.
   *
   * @returns 다크 색이면 true
   */
  function isDarkNotice(): boolean {
    notifyAssetFailure({ id: 'probe', label: '편집기' });
    const style = boxStyle();
    clearAllAssetFailures();
    expect(style).not.toBe('');
    return style !== lightStyle;
  }

  // @scenario case=overlay_scheme_c04
  // @effects overlay_and_failure_notice_follow_declared_scheme
  it('media-query + 시스템 다크, ancestor-class .theme-dark 를 따르고 none 은 라이트', () => {
    vi.stubGlobal('matchMedia', vi.fn((query: string) => ({
      matches: query.includes('dark'), media: query, addEventListener: vi.fn(), removeEventListener: vi.fn(),
    })));
    signal.start({ strategy: 'media-query' });
    expect(isDarkNotice()).toBe(true);

    signal.start({ strategy: 'ancestor-class', selector: '.theme-dark' });
    document.documentElement.className = 'dark';
    expect(isDarkNotice()).toBe(false);
    document.documentElement.className = 'theme-dark';
    expect(isDarkNotice()).toBe(true);

    signal.start({ strategy: 'none' });
    expect(isDarkNotice()).toBe(false);
  });

  // @scenario case=overlay_scheme_c05
  // @effects overlay_and_failure_notice_follow_declared_scheme
  it('관찰을 시작하기 전(부팅 중 자산 실패)에도 서버가 내려준 선언으로 판정한다', () => {
    const fresh = new ColorSchemeSignal();
    (window as any).G7Config = { colorScheme: { strategy: 'ancestor-class', selector: '.theme-dark' } };
    document.documentElement.className = 'theme-dark';
    expect(fresh.get()).toBe('dark');

    (window as any).G7Config = { colorScheme: { strategy: 'none' } };
    expect(fresh.get()).toBe('light');
    delete (window as any).G7Config;
  });
});
