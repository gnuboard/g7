/**
 * 엔진 기본 오류 화면(`g7-error*`) — 색이 사이트의 다크 표식을 따르고, 표식이 아직 없을 때만 시스템 설정을 본다 (공개 #166)
 *
 * 색은 코어 정적 CSS(`g7-core.css`)가 준다. 규칙을 파일에서 읽어 실제 오류 화면 요소에 맞춰 본다.
 *
 * @scenario-manifest tests/scenarios/extension-css-self-supply.yaml
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';
import { ErrorDisplay } from '../template-engine/ErrorDisplay';
import { COLOR_SCHEME_ATTRIBUTE } from '../theme/ColorSchemeSignal';

const sheet = document.createElement('style');
sheet.textContent = readFileSync(resolve(__dirname, '../../../../public/assets/core/css/g7-core.css'), 'utf8');

/**
 * 오류 화면을 그리고, 그 안 `g7-error*` 요소마다 마지막으로 이기는 배경·글자색을 모은다.
 *
 * @param scheme 사이트 표식 값 (없으면 null)
 * @param systemDark 시스템 다크 설정 여부
 * @returns 클래스 이름 → `배경|글자색`
 */
function colorsFor(scheme: 'dark' | 'light' | null, systemDark: boolean): Record<string, string> {
  document.head.appendChild(sheet);
  document.body.innerHTML = '<div id="app"></div>';
  if (scheme === null) {
    document.documentElement.removeAttribute(COLOR_SCHEME_ATTRIBUTE);
  } else {
    document.documentElement.setAttribute(COLOR_SCHEME_ATTRIBUTE, scheme);
  }
  ErrorDisplay.render('app', {
    title: '제목', message: '문구', detailMessage: '상세', icon: 'x', showStack: true, stackTrace: 'stack', showReloadButton: true, debug: true,
  });

  const rules = Array.from(sheet.sheet!.cssRules).flatMap((rule) =>
    'media' in rule ? (systemDark ? Array.from((rule as CSSMediaRule).cssRules) : []) : [rule]
  ) as CSSStyleRule[];

  const colors: Record<string, string> = {};
  for (const element of Array.from(document.querySelectorAll('[class^="g7-error"]'))) {
    const won = { background: '', color: '' };
    for (const rule of rules) {
      if (!rule.selectorText?.startsWith('.g7-error') || rule.selectorText.includes(':hover') || !element.matches(rule.selectorText)) continue;
      won.background = rule.style.getPropertyValue('background-color') || won.background;
      won.color = rule.style.getPropertyValue('color') || won.color;
    }
    colors[element.className] = `${won.background}|${won.color}`;
  }
  return colors;
}

describe('엔진 기본 오류 화면의 다크 판정', () => {
  afterEach(() => {
    sheet.remove();
    document.body.innerHTML = '';
    document.documentElement.removeAttribute(COLOR_SCHEME_ATTRIBUTE);
  });

  // @scenario case=overlay_scheme_c06
  // @effects engine_error_screen_follows_site_scheme
  it('사이트 표식이 있으면 시스템 설정과 무관하게 표식을 따른다', () => {
    const light = colorsFor('light', false);
    const dark = colorsFor('dark', false);

    for (const name of ['g7-error', 'g7-error__card', 'g7-error__title', 'g7-error__message', 'g7-error__detail', 'g7-error__stack', 'g7-error__stack-title', 'g7-error__stack-trace']) {
      expect(dark[name], name).toBeDefined();
      expect(dark[name], name).not.toBe(light[name]);
    }
    expect(colorsFor('light', true)).toEqual(light);
    expect(colorsFor('dark', true)).toEqual(dark);
  });

  // @scenario case=overlay_scheme_c07
  // @effects engine_error_screen_follows_site_scheme
  it('표식이 붙기 전(시작 단계 오류)에는 시스템 설정을 따른다', () => {
    const light = colorsFor('light', false);
    const dark = colorsFor('dark', false);

    expect(dark).not.toEqual(light);
    expect(colorsFor(null, false)).toEqual(light);
    expect(colorsFor(null, true)).toEqual(dark);
  });
});
