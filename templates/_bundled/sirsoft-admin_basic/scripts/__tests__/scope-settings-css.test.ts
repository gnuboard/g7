// e2e:allow 빌드 후처리의 셀렉터 변환 규칙은 브라우저로 만들 수 없는 변종(중첩 미디어·주석 속 `}`·쉼표 다중)이라 단위로 잠근다 — 산출물의 라이브 효과는 tests/Playwright/specs/admin/template-settings-lazy-load.spec.ts 와 브라우저 실측이 덮는다
/**
 * scopeSettingsCss() — 설정 화면 묶음 CSS 가두기 (공개 #167)
 *
 * 공개 규약은 설정 CSS 를 화면 뿌리 클래스 안으로 좁히라고 적고 있는데 Tailwind 유틸리티만 그 규약을 어기고 있었다.
 * 이 후처리가 `@layer utilities`·`@layer components` 안의 셀렉터를 뿌리 안으로 가둔다.
 */

import { describe, it, expect } from 'vitest';
// @ts-expect-error — 빌드 스크립트는 JS 모듈이라 타입 선언이 없다
import { scopeSettingsCss } from '../scope-settings-css.mjs';

const ROOT = '.sirsoft-admin_basic-settings';

/**
 * 공백을 지워 비교합니다.
 *
 * @param css CSS 문자열
 * @returns 공백 없는 문자열
 */
function tight(css: string): string {
  return css.replace(/\s+/g, '');
}

describe('scopeSettingsCss', () => {
  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('@layer utilities 안의 셀렉터를 뿌리의 자손으로 가둔다', () => {
    const out = scopeSettingsCss('@layer utilities{.grid-cols-2{grid-template-columns:repeat(2,1fr)}}', ROOT);

    expect(tight(out)).toBe(tight('@layer utilities{.sirsoft-admin_basic-settings .grid-cols-2{grid-template-columns:repeat(2,1fr)}}'));
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('@layer components 안도 같이 가둔다', () => {
    const out = scopeSettingsCss('@layer components{.card{padding:1rem}}', ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .card{');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('.dark 는 뿌리보다 앞에 온다 — html 에 붙는 표식이다', () => {
    const out = scopeSettingsCss('@layer utilities{.dark .dark\\:bg-gray-800{background:#1f2937}}', ROOT);

    expect(out).toContain('.dark .sirsoft-admin_basic-settings .dark\\:bg-gray-800{');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('이미 뿌리를 포함한 셀렉터는 그대로 둔다 — 손으로 좁혀 둔 의미 클래스', () => {
    const css = '@layer components{.sirsoft-admin_basic-settings .text-tertiary{color:red}.dark :is(.sirsoft-admin_basic-settings .text-tertiary){color:blue}}';

    expect(scopeSettingsCss(css, ROOT)).toBe(css);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('비슷한 이름(`-settings-extra`)은 뿌리 포함으로 세지 않는다', () => {
    const out = scopeSettingsCss('@layer utilities{.sirsoft-admin_basic-settings-extra{color:red}}', ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .sirsoft-admin_basic-settings-extra{');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('쉼표 다중 셀렉터는 조각마다 가둔다', () => {
    const out = scopeSettingsCss('@layer utilities{.a,.b,.dark .c{color:red}}', ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .a,.sirsoft-admin_basic-settings .b,.dark .sirsoft-admin_basic-settings .c{');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('괄호·대괄호 안의 쉼표로는 자르지 않는다', () => {
    const out = scopeSettingsCss('@layer utilities{.x:is(.a,.b)[data-y="p,q"]{color:red}}', ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .x:is(.a,.b)[data-y="p,q"]{');
    // 조각이 하나뿐이어야 한다 — 쉼표로 잘렸으면 뿌리가 두 번 붙는다
    expect(out.split(`${ROOT} `)).toHaveLength(2);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('중첩 @media·@supports·@container 안쪽까지 내려가 가둔다', () => {
    const css = '@layer utilities{@media(min-width:64rem){@supports (display:grid){@container (min-width:10px){.lg\\:grid-cols-4{grid-template-columns:repeat(4,1fr)}}}}}';
    const out = scopeSettingsCss(css, ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .lg\\:grid-cols-4{');
    expect(out).toContain('@media(min-width:64rem){');
    expect(out).toContain('@supports (display:grid){');
    expect(out).toContain('@container (min-width:10px){');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('스타일 규칙 안쪽(중첩 셀렉터)은 건드리지 않는다 — 부모가 이미 가둬져 저절로 좁혀진다', () => {
    const out = scopeSettingsCss('@layer utilities{.a{color:red;& .b{color:blue}}}', ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .a{');
    expect(out).toContain('& .b{color:blue}');
    expect(out).not.toContain('.sirsoft-admin_basic-settings & .b');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it(':root·:host 는 가두지 않는다 — 색·간격 변수는 전역이어야 동작한다', () => {
    const css = '@layer utilities{:root,:host{--spacing:0.25rem}html{line-height:1.5}}';

    expect(scopeSettingsCss(css, ROOT)).toBe(css);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('@keyframes·@property 는 레이어 안에 있어도 그대로 — 셀렉터가 아니라 선언 자리다', () => {
    const css = '@layer utilities{@keyframes spin{to{transform:rotate(360deg)}}@property --tw-blur{syntax:"*";inherits:false}}';

    expect(scopeSettingsCss(css, ROOT)).toBe(css);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('다른 레이어(properties·theme·base)와 레이어 밖 규칙은 그대로', () => {
    const css = '@layer properties{.x{color:red}}@layer theme{:root{--a:1}}@layer base{*{margin:0}}.yarl__slide{position:absolute}@layer a,b;';

    expect(scopeSettingsCss(css, ROOT)).toBe(css);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('주석 속 중괄호·@layer 를 규칙으로 오인하지 않는다', () => {
    const css = '/* @layer utilities{.fake{} } */@layer utilities{.real{color:red}}';
    const out = scopeSettingsCss(css, ROOT);

    expect(out).toContain('/* @layer utilities{.fake{} } */');
    expect(out).toContain('.sirsoft-admin_basic-settings .real{');
    expect(out).not.toContain('.sirsoft-admin_basic-settings .fake');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('레이어 머리에 붙은 주석(`/*! tailwindcss … */@layer properties{`)을 가려 읽는다', () => {
    const css = '/*! tailwindcss v4 | MIT */@layer utilities{.a{color:red}}';
    const out = scopeSettingsCss(css, ROOT);

    expect(out).toContain('/*! tailwindcss v4 | MIT */@layer utilities{');
    expect(out).toContain('.sirsoft-admin_basic-settings .a{');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('문자열 속 중괄호를 블록 끝으로 보지 않는다', () => {
    const out = scopeSettingsCss('@layer utilities{.a{content:"}"}.b{color:red}}', ROOT);

    expect(out).toContain('.sirsoft-admin_basic-settings .a{content:"}"}');
    expect(out).toContain('.sirsoft-admin_basic-settings .b{color:red}');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('셀렉터의 이스케이프된 따옴표를 문자열 시작으로 읽지 않는다', () => {
    // 선례: 층 평탄화가 `.after\:content-\[\'\'\]` 의 `\'` 를 문자열 시작으로 읽어 그 뒤 `@layer utilities{`
    // 블록을 통째로 놓쳤다(트러블슈팅 사례 66). 같은 스캔을 쓰는 이 변환도 같은 함정을 가진다.
    const css = "@layer utilities{.after\\:content-\\[\\'\\']:after{content:\"\"}.grid-cols-2{grid-template-columns:repeat(2,1fr)}}";
    const out = scopeSettingsCss(css, ROOT);

    expect(out).toContain(`${ROOT} .after\\:content-\\[\\'\\']:after{`);
    expect(out).toContain(`${ROOT} .grid-cols-2{`);
    // 두 규칙 모두 가둬졌다 — 하나라도 놓치면 뿌리가 한 번만 붙는다
    expect(out.split(`${ROOT} `)).toHaveLength(3);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('두 번 돌려도 결과가 같다 (멱등)', () => {
    const css = '@layer utilities{.a{color:red}.dark .b{color:blue}@media(min-width:64rem){.c{color:#fff}}}';
    const once = scopeSettingsCss(css, ROOT);

    expect(scopeSettingsCss(once, ROOT)).toBe(once);
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('뿌리 클래스에 `.` 이 없어도 받는다', () => {
    const out = scopeSettingsCss('@layer utilities{.a{color:red}}', 'sirsoft-admin_basic-settings');

    expect(out).toContain('.sirsoft-admin_basic-settings .a{');
  });

  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  it('빈 입력은 그대로 돌려준다', () => {
    expect(scopeSettingsCss('', ROOT)).toBe('');
  });
});
