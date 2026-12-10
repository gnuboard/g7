/**
 * @file page-section-prop-controls.test.ts
 * @description 페이지 모듈 팔레트 블록(`sirsoft-page.PageSection`)이 이 템플릿 편집기에서 속성 칸을 갖는지 검증
 *
 * 배경: 팔레트에서 꺼낸 블록은 `slug` 가 빈 채로 놓인다(모듈 `editor-spec.json` 기본 노드). 운영자는
 * 속성 창에서 보여 줄 페이지 주소 이름을 적어야 하는데, 속성 창의 [속성] 탭 칸은
 * `componentCapabilities[이름].propControls` 가 가리키는 **템플릿 `controls` 키**에서만 생긴다.
 * 그 목록이 비면 속성 창에는 코어 `id` 칸만 뜨고, 블록은 「보여 줄 페이지를 고르세요」 자리 표시로
 * 영영 남는다 — 오류도 경고도 없다(실측: 속성 창 slug 입력칸 0개).
 *
 * `controls` 는 템플릿 소유라 모듈이 선언하지 않는다(최신글 `lp*`·인기검색어 `ps*` 선례). 그래서
 * 모듈 capability 와 이 템플릿 capability 가 같은 키를 가리키고, 이 템플릿 `controls` 가 그 키를
 * `propValue` 로 선언해야 칸이 생긴다.
 */

import { describe, it, expect } from 'vitest';
import * as fs from 'node:fs';
import * as path from 'node:path';
import { fileURLToPath } from 'node:url';
import templateControls from '../../editor-spec/controls.json';
import templateCapabilities from '../../editor-spec/componentCapabilities.json';
import koEditor from '../../lang/partial/ko/editor.json';
import enEditor from '../../lang/partial/en/editor.json';

const COMPONENT = 'sirsoft-page.PageSection';

/**
 * `artisan` 이 있는 저장소 루트를 찾습니다.
 *
 * @param startDir 찾기 시작할 디렉터리
 * @return 저장소 루트 경로
 */
function findProjectRoot(startDir: string): string {
  let dir = startDir;
  while (dir !== path.dirname(dir)) {
    if (fs.existsSync(path.join(dir, 'artisan'))) return dir;
    dir = path.dirname(dir);
  }
  return path.resolve(startDir, '../../../../..');
}

const REPO_ROOT = findProjectRoot(path.dirname(fileURLToPath(import.meta.url)));
const moduleSpec = JSON.parse(
  fs.readFileSync(path.join(REPO_ROOT, 'modules/_bundled/sirsoft-page/editor-spec.json'), 'utf-8'),
) as any;

/** 운영자가 속성 창에서 고쳐야 하는 prop — 기본 노드가 싣는 값 전량(모듈 기본 노드에서 파생). */
const defaultProps: Record<string, unknown> =
  moduleSpec.componentPalette?.entries?.[COMPONENT]?.defaultNode?.props ?? {};
const editableKeys = Object.keys(defaultProps).sort();

/**
 * `$t:editor.control.x.label` 꼴 키를 언어 파일에서 찾습니다.
 *
 * @param bundle 템플릿 `lang/partial/{locale}/editor.json`
 * @param key `$t:editor.` 로 시작하는 키
 * @return 찾은 문구, 없으면 undefined
 */
function resolveLabel(bundle: unknown, key: string): unknown {
  const parts = key.replace(/^\$t:editor\./, '').split('.');
  return parts.reduce<unknown>(
    (node, part) => (node && typeof node === 'object' ? (node as Record<string, unknown>)[part] : undefined),
    bundle,
  );
}

/**
 * capability 가 가리키는 컨트롤이 고치는 propKey 전량을 모읍니다.
 *
 * @param capability componentCapabilities 한 항목
 * @return propKey 목록(정렬)
 */
function propKeysOf(capability: any): string[] {
  const keys: string[] = Array.isArray(capability?.propControls) ? capability.propControls : [];
  return keys
    .map((key) => (templateControls as Record<string, any>)[key]?.apply)
    .filter((apply) => apply?.type === 'propValue')
    .map((apply) => String(apply.propKey))
    .sort();
}

describe('페이지 블록 × sirsoft-basic 속성 창', () => {
  // @scenario case=palette_prop_controls
  // @effects page_section_props_editable_in_editor
  it('모집단 — 모듈 기본 노드가 싣는 prop 이 비어 있지 않고 slug 를 포함한다', () => {
    expect(editableKeys.length, '모듈 기본 노드 props 를 찾지 못했다 — 아래 단언이 조용히 통과한다').toBeGreaterThan(0);
    expect(editableKeys).toContain('slug');
  });

  // @scenario case=palette_prop_controls
  // @effects page_section_props_editable_in_editor
  it('이 템플릿 capability 가 기본 노드 prop 전량을 propValue 컨트롤로 가리킨다', () => {
    const capability = (templateCapabilities as Record<string, unknown>)[COMPONENT];

    expect(
      propKeysOf(capability),
      `${COMPONENT} 의 속성 창에 칸이 없는 prop 이 있다 — 팔레트로 놓은 블록에 운영자가 그 값을 넣을 길이 없다`,
    ).toEqual(editableKeys);
  });

  // @scenario case=palette_prop_controls
  // @effects page_section_props_editable_in_editor
  it('모듈 capability 도 같은 컨트롤 키를 가리킨다(템플릿이 빠진 사이트의 병합 기준)', () => {
    const moduleKeys = [...(moduleSpec.componentCapabilities?.[COMPONENT]?.propControls ?? [])].sort();
    const templateKeys = [
      ...(((templateCapabilities as Record<string, any>)[COMPONENT]?.propControls ?? []) as string[]),
    ].sort();

    expect(moduleKeys.length).toBeGreaterThan(0);
    expect(moduleKeys).toEqual(templateKeys);
  });

  // @scenario case=palette_prop_controls
  // @effects page_section_props_editable_in_editor
  it('컨트롤 이름표가 ko·en 양쪽에 있다', () => {
    const keys: string[] = (templateCapabilities as Record<string, any>)[COMPONENT]?.propControls ?? [];
    expect(keys.length).toBeGreaterThan(0);

    for (const key of keys) {
      const label = String((templateControls as Record<string, any>)[key]?.label ?? '');
      expect(label, `${key} 이름표 키가 없다`).toMatch(/^\$t:editor\.control\./);
      expect(typeof resolveLabel(koEditor, label), `${key} ko 이름표 ${label} 가 없다`).toBe('string');
      expect(typeof resolveLabel(enEditor, label), `${key} en 이름표 ${label} 가 없다`).toBe('string');
    }
  });
});
