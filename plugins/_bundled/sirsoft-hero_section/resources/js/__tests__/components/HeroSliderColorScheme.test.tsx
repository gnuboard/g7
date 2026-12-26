/**
 * @file HeroSliderColorScheme.test.tsx
 * @description 배너를 받는 동안의 바탕 밝기(`<html data-header-overlay>`)가 템플릿이 선언한 다크 방식을 따르는지 — 코어의 중립
 * 표식(`G7Core.colorScheme`)을 먼저 읽고, 표식을 주지 않는 옛 코어에서만 `.dark` 클래스를 본다 (공개 #166). (매니페스트 site-color-scheme.yaml)
 *
 * @vitest-environment jsdom
 */
import React from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';
import { HeroSlider } from '../../components/composite/HeroSlider';

vi.mock('swiper/react', () => import('../swiperMock'));
vi.mock('swiper/modules', () => ({ Autoplay: { name: 'autoplay' }, EffectFade: { name: 'effect-fade' }, EffectCube: { name: 'effect-cube' }, EffectFlip: { name: 'effect-flip' }, EffectCoverflow: { name: 'effect-coverflow' }, EffectCreative: { name: 'effect-creative' } }));

describe('받는 동안의 바탕 밝기', () => {
  const core = (window as any).G7Core;

  afterEach(() => {
    cleanup();
    (window as any).G7Core = core;
    document.documentElement.classList.remove('dark');
    document.documentElement.removeAttribute('data-header-overlay');
    window.localStorage.clear();
  });

  /**
   * 주어진 표식과 클래스에서 스켈레톤이 단 바탕 밝기를 잰다.
   *
   * @param scheme 코어 중립 표식 값(주지 않는 옛 코어는 undefined)
   * @param darkClass `<html class="dark">` 여부
   * @returns `data-header-overlay` 값
   */
  const toneOf = (scheme: string | undefined, darkClass: boolean): string | null => {
    (window as any).G7Core = { ...core, colorScheme: scheme === undefined ? undefined : { get: () => scheme } };
    document.documentElement.classList.toggle('dark', darkClass);
    const view = render(<HeroSlider banners={[]} loading skeletonWidth="full" skeletonOverlay position="home_hero" />);
    const tone = document.documentElement.getAttribute('data-header-overlay');
    view.unmount();

    return tone;
  };

  /**
   * @scenario signal=core_dark
   * @effects skeleton_tone_follows_declared_scheme
   */
  it('표식이 다크면 .dark 클래스가 없어도 어두운 바탕(시스템 설정·다른 클래스를 쓰는 템플릿)', () => {
    expect(toneOf('dark', false)).toBe('dark');
  });

  /**
   * @scenario signal=core_light
   * @effects skeleton_tone_follows_declared_scheme
   */
  it('표식이 라이트면 .dark 클래스가 있어도 밝은 바탕(다크모드 없음을 선언한 템플릿)', () => {
    expect(toneOf('light', true)).toBe('light');
  });

  /**
   * @scenario signal=absent
   * @effects skeleton_tone_falls_back_to_dark_class
   */
  it('표식을 주지 않는 옛 코어에서는 종전처럼 .dark 클래스를 본다', () => {
    expect(toneOf(undefined, true)).toBe('dark');
    expect(toneOf(undefined, false)).toBe('light');
  });
});
