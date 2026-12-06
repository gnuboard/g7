// e2e:allow 제품 동작 변경 0 (제품 결정 2026-12-04). 이 파일은 이미 있는 묶음 키 유일화 동작을
// 번들 확장 전수에서 파생한 모집단으로 다시 재는 가드만 더한다. 같은 라운드에서
// `ComponentPalette.tsx` 에 반례를 심어 red 를 확인한 뒤 md5 dd26d6180650d12a93abb30607f4f554 로
// byte-identical 복원했고 번들도 다시 굽지 않았다. 이 축의 브라우저 실측은
// `tests/Playwright/specs/layout-editor/palette-default-datasource.spec.ts` 와
// `latest-posts-palette.spec.ts` 가 이미 덮는다.
/**
 * ComponentPalette — 같은 `kind` 를 쓴 묶음이 둘 이상일 때도 각자 자기 목록을 보인다
 *
 * 회귀 배경: 묶음 탭의 키를 `group.kind ?? group.label` 로만 만들고 선택을 `find` 로 집으면,
 * 키가 겹친 뒤 묶음 탭을 눌러도 **앞 묶음 목록이 그려진다**. 확장 스펙은 템플릿 스펙 뒤에 concat
 * 으로 병합되고(`editorSpecLoader.mergePalette`) 번들 확장 넷이 모두 `kind:"content"` 를 쓰므로,
 * 확장을 둘 이상 켠 사이트에서는 그 확장의 컴포넌트가 자기 탭에서 사라지고 「전체」 탭에서만
 * 보였다(검증에서 발견 — 게시판 모듈의 최신글 위젯).
 *
 * 묶음은 확장마다 따로 선언되므로 「확장끼리 `kind` 를 겹치지 않게 쓴다」는 규약으로는 막을 수
 * 없다 — 키를 유일하게 만드는 쪽이 엔진의 몫이다.
 */

import React from 'react';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { ComponentPalette, type ComponentManifest } from '../../components/ComponentPalette';
import { TranslationProvider } from '../../../TranslationContext';
import { TranslationEngine } from '../../../TranslationEngine';
import type { NestingSpec } from '../../spec/specTypes';

function withTranslation(node: React.ReactElement): React.ReactElement {
  const engine = new TranslationEngine;
  return (<TranslationProvider
    translationEngine={engine}
    translationContext={{ templateId: 'test', locale: 'ko' }}
    >
    {node}
  </TranslationProvider>);
}

/** 두 확장이 각자 컴포넌트 하나를 올린 상태 — 이름은 등록 이름(`{식별자}.{이름}`) 꼴이다. */
const manifest: ComponentManifest = {
  templateId: 'test',
  components: {
    basic: [{ name: 'Div', type: 'basic', description: '컨테이너', props: {} }],
    composite: [
      { name: 'board.LatestPosts', type: 'composite', description: '최신글', props: {} },
      { name: 'hero.HeroSlider', type: 'composite', description: '히어로', props: {} },
    ],
    layout: [],
  },
};

const nesting: NestingSpec = {
  draggable: ['Div', 'board.LatestPosts', 'hero.HeroSlider'],
  containers: {},
};

/** 템플릿 묶음 하나 + 같은 `kind` 를 쓴 확장 묶음 둘. */
const palette = {
  groups: [
    { label: '$t:layout_editor.palette.group.design', kind: 'design', components: ['Div'] },
    { label: '$t:board.editor.palette.group', kind: 'content', components: ['board.LatestPosts'] },
    { label: '$t:hero.editor.palette.group', kind: 'content', components: ['hero.HeroSlider'] },
  ],
};

function renderPalette(): void {
  render(withTranslation(<ComponentPalette
    manifest={manifest}
    nesting={nesting}
    componentPalette={palette}
    targetParentPath={null}
    targetContainerName={null}
    insertionIndex={0}
    onInsert={vi.fn()}
    onClose={vi.fn()}
  />));
}

describe('ComponentPalette — 같은 kind 를 쓴 묶음', () => {
  // @scenario case=duplicate_group_kind
  // @effects palette_group_tabs_stay_unique_across_extensions
  it('묶음마다 탭이 서고 키가 겹치지 않는다', () => {
    renderPalette();

    expect(screen.getByTestId('g7le-palette-category-design')).toBeTruthy();
    expect(screen.getByTestId('g7le-palette-category-content')).toBeTruthy();
    // 둘째 `content` 묶음이 앞 묶음에 흡수되지 않고 자기 탭을 갖는다.
    expect(screen.getByTestId('g7le-palette-category-content#2')).toBeTruthy();
  });

  // @scenario case=duplicate_group_kind
  // @effects palette_group_tabs_stay_unique_across_extensions
  it('뒤 묶음 탭을 누르면 그 묶음의 컴포넌트가 나온다', () => {
    renderPalette();

    fireEvent.click(screen.getByTestId('g7le-palette-category-content'));
    expect(screen.getByTestId('g7le-palette-item-board.LatestPosts')).toBeTruthy();
    expect(screen.queryByTestId('g7le-palette-item-hero.HeroSlider')).toBeNull();

    fireEvent.click(screen.getByTestId('g7le-palette-category-content#2'));
    expect(screen.getByTestId('g7le-palette-item-hero.HeroSlider'),
    '뒤 묶음 탭이 앞 묶음 목록을 그리면 그 확장 컴포넌트는 자기 탭에서 사라진다',).toBeTruthy();
    expect(screen.queryByTestId('g7le-palette-item-board.LatestPosts')).toBeNull();
  });
});

/*
 * 아래는 같은 축을 **저장소에서 파생한 모집단**으로 다시 잰다.
 *
 * 위 두 케이스는 겹침을 둘로 손 열거해 `content#2` 까지만 밟는다 — 번들 확장이 지금 넷이고
 * 다섯째가 들어오면 `#4`·`#5` 자리를 재는 케이스가 없는 채로 통과한다. 그래서 묶음 `kind` 를
 * 실제 `editor-spec.json` 전수에서 뽑아, 가장 많이 겹친 `kind` 의 확장 수만큼 탭이 서고 탭마다
 * 자기 것만 그리는지 확인한다. 모집단이 비면 먼저 red 가 된다.
 */

const ROOT = process.cwd();
const EXT_BASES = ['modules/_bundled', 'plugins/_bundled'];

type ExtGroup = { extId: string; kind: string };

/** 번들 확장이 선언한 팔레트 묶음을 전수로 모은다(선언 없는 확장은 건너뛴다). */
function collectExtensionPaletteGroups(): ExtGroup[] {
  const found: ExtGroup[] = [];

  for (const base of EXT_BASES) {
    const baseAbs = resolve(ROOT, base);
    if (!existsSync(baseAbs)) continue;

    for (const extId of readdirSync(baseAbs)) {
      const specPath = resolve(baseAbs, extId, 'editor-spec.json');
      if (!existsSync(specPath)) continue;

      let spec: any;
      try {
        spec = JSON.parse(readFileSync(specPath, 'utf8'));
      } catch {
        continue;
      }

      const groups = spec?.componentPalette?.groups;
      if (!Array.isArray(groups)) continue;

      for (const group of groups) {
        const kind = group?.kind;
        if (typeof kind === 'string' && kind !== '') found.push({ extId, kind });
      }
    }
  }

  return found;
}

const extensionGroups = collectExtensionPaletteGroups();

const groupsByKind = new Map<string, ExtGroup[]>();
for (const group of extensionGroups) {
  const bucket = groupsByKind.get(group.kind) ?? [];
  bucket.push(group);
  groupsByKind.set(group.kind, bucket);
}

const mostCollided: ExtGroup[] = [...groupsByKind.values()].sort((a, b) => b.length - a.length)[0] ?? [];

describe('ComponentPalette — 겹침 모집단을 번들 확장에서 파생', () => {
  // @scenario case=duplicate_group_kind
  // @effects palette_group_tabs_stay_unique_across_extensions
  it('팔레트 묶음을 선언한 번들 확장이 하나 이상 있다', () => {
    expect(extensionGroups.length,
    '모집단이 비면 아래 케이스가 아무것도 재지 않고 통과한다',).toBeGreaterThan(0);
  });

  // @scenario case=duplicate_group_kind
  // @effects palette_group_tabs_stay_unique_across_extensions
  it('가장 많이 겹친 kind 의 확장 수만큼 탭이 서고 탭마다 자기 것만 그린다', () => {
    const colliding = mostCollided;
    expect(colliding.length).toBeGreaterThan(0);

    const names = colliding.map((g) => `${g.extId}.Widget`);
    const derivedManifest: ComponentManifest = {
      templateId: 'test',
      components: {
        basic: [{ name: 'Div', type: 'basic', description: '컨테이너', props: {} }],
        composite: names.map((name) => ({
          name,
          type: 'composite' as const,
          description: name,
          props: {},
        })),
        layout: [],
      },
    };
    const derivedNesting: NestingSpec = { draggable: ['Div', ...names], containers: {} };
    const derivedPalette = {
      groups: [
        { label: '$t:layout_editor.palette.group.design', kind: 'design', components: ['Div'] },
        ...colliding.map((g, i) => ({
          label: `$t:${g.extId}.editor.palette.group`,
          kind: g.kind,
          components: [names[i]],
        })),
      ],
    };

    render(withTranslation(<ComponentPalette
      manifest={derivedManifest}
      nesting={derivedNesting}
      componentPalette={derivedPalette}
      targetParentPath={null}
      targetContainerName={null}
      insertionIndex={0}
      onInsert={vi.fn()}
      onClose={vi.fn()}
    />));

    const kind = colliding[0].kind;

    // 겹친 수만큼 탭이 선다 — 첫째는 `kind`, 그 뒤는 `kind#2`·`kind#3`… 이다.
    colliding.forEach((_, i) => {
      const testId = i === 0 ? `g7le-palette-category-${kind}` : `g7le-palette-category-${kind}#${i + 1}`;
      expect(screen.getByTestId(testId),
      `겹친 묶음 ${colliding.length}개 중 ${i + 1}번째 탭이 서지 않았다 — 그 확장 컴포넌트는 자기 탭에서 사라진다`,).toBeTruthy();
    });

    // 탭마다 자기 컴포넌트만 그린다.
    colliding.forEach((_, i) => {
      const testId = i === 0 ? `g7le-palette-category-${kind}` : `g7le-palette-category-${kind}#${i + 1}`;
      fireEvent.click(screen.getByTestId(testId));

      expect(screen.getByTestId(`g7le-palette-item-${names[i]}`)).toBeTruthy();
      names.forEach((other, j) => {
        if (j === i) return;
        expect(screen.queryByTestId(`g7le-palette-item-${other}`),
        `${i + 1}번째 탭이 ${j + 1}번째 묶음 목록을 함께 그린다`,).toBeNull();
      });
    });
  });
});
