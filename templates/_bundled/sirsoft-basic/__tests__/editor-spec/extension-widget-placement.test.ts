/**
 * @file extension-widget-placement.test.ts
 * @description 게시판 모듈이 올린 팔레트 위젯이 이 템플릿에서 놓을 자리를 갖는지 검증
 *
 * 배경: 확장 팔레트 항목은 엔진이 「블록 하나」로 보아 템플릿이 일반 블록(`Div`)을 받는
 * 자리에 자동으로 더한다(`withExtensionComponentPlacement`). 그래서 모듈이 팔레트에
 * 올려 두어도 **이 템플릿의 `nesting.json` 이 `Div` 를 끌어 놓을 수 없게 되면** 위젯은
 * 팔레트에서 사라진다 — 모듈·엔진은 그대로이고 템플릿 한 곳만 바뀌어 생기는 회귀다.
 *
 * 엔진 쪽 기구는 코어 시험(`extensionPaletteComponents.test.tsx`)이 합성 스펙으로 잠근다.
 * 여기서는 **이 템플릿 × 번들 확장의 실물 선언** 짝을 잰다 — 게시판 모듈이 그 중 하나이고,
 * 자리 부여는 등재한 확장이 누구든 같은 경로를 타므로 모집단도 팔레트를 둔 번들 확장 전량이다.
 */

import { describe, it, expect } from 'vitest';
import * as fs from 'node:fs';
import * as path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  collectExtensionPaletteComponents,
  withExtensionComponentPlacement,
} from '@core/template-engine/layout-editor/spec/extensionPaletteComponents';
import templateNesting from '../../editor-spec/nesting.json';
import templateSampleData from '../../editor-spec/sampleData.json';

/** 이 짝의 한쪽 — 게시판 모듈. 자리가 사라지면 이 모듈 위젯이 먼저 팔레트에서 빠진다. */
const BOARD_IDENTIFIER = 'sirsoft-board';

function findProjectRoot(startDir: string): string {
  let dir = startDir;
  while (dir !== path.dirname(dir)) {
    if (fs.existsSync(path.join(dir, 'artisan'))) return dir;
    dir = path.dirname(dir);
  }
  return path.resolve(startDir, '../../../../..');
}

const REPO_ROOT = findProjectRoot(path.dirname(fileURLToPath(import.meta.url)));

/**
 * 모집단 — 번들 모듈·플러그인 중 editor-spec 에 팔레트를 둔 것 전량.
 *
 * 스펙 파일을 손으로 import 하지 않는다. 손 import 는 확장이 하나 늘 때 그 확장 위젯을 검사
 * 밖에 두어, 이 템플릿이 자리를 잃은 것을 모르고 지나간다. 엔진 로더도 활성 확장 전량을 한
 * 병합본으로 합치므로(`editorSpecLoader`) 모집단도 같은 폭이어야 한다.
 */
const bundledPaletteSpecs: Array<{ identifier: string; spec: unknown }> = [
  'modules/_bundled',
  'plugins/_bundled',
].flatMap((relative) => {
  const root = path.join(REPO_ROOT, relative);
  if (!fs.existsSync(root)) return [];

  return fs
    .readdirSync(root, { withFileTypes: true })
    .filter((entry) => entry.isDirectory())
    .map((entry) => ({
      identifier: entry.name,
      file: path.join(root, entry.name, 'editor-spec.json'),
    }))
    .filter((row) => fs.existsSync(row.file))
    .map((row) => ({
      identifier: row.identifier,
      spec: JSON.parse(fs.readFileSync(row.file, 'utf-8')) as unknown,
    }))
    .filter((row) => (row.spec as any)?.componentPalette)
    .sort((a, b) => a.identifier.localeCompare(b.identifier));
});

/** 팔레트에 올라온 확장 위젯 전량 — 등재한 확장이 누구든 이 템플릿은 자리를 줘야 한다. */
const extensionWidgets = [
  ...new Set(
    bundledPaletteSpecs.flatMap(({ spec }) =>
      [...collectExtensionPaletteComponents(spec as never).values()].flatMap((names) => [...names]),
    ),
  ),
].sort();

const boardSpec = bundledPaletteSpecs.find((row) => row.identifier === BOARD_IDENTIFIER)?.spec;
const boardWidgets = [
  ...(collectExtensionPaletteComponents(boardSpec as never).get(BOARD_IDENTIFIER) ?? []),
].sort();

/**
 * 바인딩 식이 가리키는 데이터소스 id 를 뽑습니다.
 *
 * @param binding `{{raw:latest_posts?.data ?? []}}` 꼴 문자열
 * @return 데이터소스 id, 식이 아니면 null
 */
function sourceIdOf(binding: unknown): string | null {
  if (typeof binding !== 'string' || !binding.startsWith('{{')) return null;
  let id = '';
  for (const ch of binding.slice(2).trim().replace(/^raw:/, '')) { // 번역 면제 접두사는 이름이 아니다
    if (/[A-Za-z0-9_]/.test(ch)) id += ch;
    else break;
  }
  return id.length > 0 ? id : null;
}

/**
 * 바인딩 식이 소스 안에서 읽는 자리를 뽑습니다 — 배열을 응답 바로 아래(`data`)에 두는 소스도,
 * 한 겹 더 안(`data.products`)에 두는 소스도 있다.
 *
 * @param binding `{{label_products?.data?.products ?? []}}` 꼴 문자열
 * @return 소스 id 뒤의 칸 이름들
 */
function samplePathOf(binding: unknown): string[] {
  return String(binding).slice(2).trim().split(/\s/)[0].replace(/\?/g, '').split('.').slice(1);
}

/**
 * 모집단 — 이 템플릿의 표본 중 모듈 위젯이 바라보는 것 전량.
 *
 * 모듈 팔레트의 `defaultNode.props` 바인딩에서 기준 id 를 얻고(그 자체가 모듈 선언에서 파생),
 * 이 템플릿 표본에서 그 id 와 **삽입 증가본**(`latest_posts_2`·`_3` — 엔진이 같은 위젯을 두 번
 * 놓을 때 붙이는 번호)까지 모아 센다. 위젯이 늘거나 번호가 늘면 자동으로 모집단에 든다.
 */
const sampleTargets: Array<{
  component: string;
  propKey: string;
  sampleKey: string;
  samplePath: string[];
  itemFields: string[];
}> = [];

/**
 * 모집단 — 확장 위젯이 캔버스에서 그릴 때 읽는 **기준 데이터소스 id** 전량.
 *
 * 팔레트 삽입은 선언한 id 를 그대로 쓰고(이미 쓰이는 id 일 때만 `_2`·`_3` 를 붙인다) 표본은
 * 그 id 로 해소된다 — 그래서 기준 id 의 표본은 이 템플릿이 반드시 들고 있어야 한다. 이 모집단은
 * 위젯의 배열 prop 선언에서 파생하므로 데이터 prop 이 하나 늘면 그 소스도 자동으로 든다.
 */
const baseSourceIds: Array<{ component: string; propKey: string; baseId: string }> = [];

/**
 * 모집단 — 팔레트 엔트리가 **선언한** 기본 데이터소스 전량.
 *
 * 위 `baseSourceIds` 는 capability 의 `dataProps` 와 `defaultNode.props` 바인딩에서 짝을 뽑으므로
 * **검사 대상 자신**이 모집단을 정한다 — `dataProps` 한 블록을 지우거나 `shape` 를 바꾸면 그 행이
 * 모집단에서 빠지고 합계 단언은 남은 행으로 통과한다. 그래서 모집단을 선언
 * 쪽(`defaultDataSources[].id`)에서 한 번 더 파생해, 선언한 소스마다 그것을 바라보는 배열 prop 이
 * 실제로 있는지를 잠근다.
 */
const declaredSources: Array<{
  component: string;
  entryName: string;
  id: string;
  hasDataProps: boolean;
  boundByNode: boolean;
  arrayBoundPropKeys: string[];
}> = [];

/**
 * capability 에 배열 데이터 prop 을 선언하지 않은 팔레트 엔트리 — 선재 상태이고 아래 두 단언의
 * 사정권 밖이다. 목록이 바뀌면 전용 단언이 red 가 되므로 조용히 늘지 않는다.
 */
const ENTRIES_WITHOUT_ARRAY_DATA_PROP = [
  'sirsoft-hero_section.HeroSlider',
  'sirsoft-social_login.ProviderButtons',
];

for (const { spec } of bundledPaletteSpecs) {
  const entries = (spec as any).componentPalette?.entries ?? {};
  const capabilities = (spec as any).componentCapabilities ?? {};
  const sampleKeys = Object.keys((templateSampleData as any).byDataSourceId ?? {});

  for (const [entryName, entry] of Object.entries<any>(entries)) {
    const component = entry?.defaultNode?.name;
    const props = entry?.defaultNode?.props ?? {};
    const dataProps = Array.isArray(capabilities[component]?.dataProps)
      ? capabilities[component].dataProps
      : [];

    for (const declared of Array.isArray(entry?.defaultDataSources) ? entry.defaultDataSources : []) {
      const id = String((declared as any)?.id ?? '');
      if (id === '') continue;

      declaredSources.push({
        component: String(component ?? ''),
        entryName,
        id,
        hasDataProps: Array.isArray(capabilities[component]?.dataProps),
        // 노드가 그 소스를 실제로 바라보는가 — `props` 의 어느 바인딩식이든 그 id 를 가리키면 참.
        boundByNode: Object.values(props as Record<string, unknown>).some(
          (value) => typeof value === 'string' && new RegExp(`\\b${id}\\b`).test(value),
        ),
        // 그 소스를 **배열로** 바라보는 prop 전량(`?? []` 로 빈 배열을 깔는 바인딩).
        arrayBoundPropKeys: Object.entries(props as Record<string, unknown>)
          .filter(
            ([, value]) =>
              typeof value === 'string' &&
              new RegExp(`\\b${id}\\b`).test(value) &&
              /\?\?\s*\[\s*\]/.test(value),
          )
          .map(([key]) => key),
      });
    }

    for (const dp of dataProps) {
      if (dp?.shape !== 'array') continue;
      const base = sourceIdOf(props[dp.propKey]);
      if (!base) continue;

      baseSourceIds.push({ component, propKey: dp.propKey, baseId: base });

      for (const key of sampleKeys) {
        if (key !== base && !key.startsWith(`${base}_`)) continue;
        sampleTargets.push({
          component,
          propKey: dp.propKey,
          sampleKey: key,
          samplePath: samplePathOf(props[dp.propKey]),
          itemFields: Array.isArray(dp.itemFields) ? dp.itemFields : [],
        });
      }
    }
  }
}

describe('게시판 모듈 팔레트 위젯 × sirsoft-basic 놓을 자리', () => {
  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('모듈이 팔레트에 올린 위젯 모집단이 비어 있지 않다', () => {
    // 모집단이 비면 아래 단언들이 조용히 통과한다 — 먼저 그것을 막는다.
    expect(bundledPaletteSpecs.length, '팔레트를 둔 번들 확장을 하나도 찾지 못했다').toBeGreaterThan(0);
    expect(extensionWidgets.length).toBeGreaterThan(0);
    expect(boardWidgets.length).toBeGreaterThan(0);
    expect(extensionWidgets).toContain('sirsoft-board.LatestPosts');
    expect(extensionWidgets).toContain('sirsoft-ecommerce.LabelProducts');
  });

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('위젯 전량이 이 템플릿에서 끌어 놓을 수 있다', () => {
    const placed = withExtensionComponentPlacement(templateNesting as never, extensionWidgets);

    for (const widget of extensionWidgets) {
      expect(
        placed?.draggable ?? [],
        `${widget} 를 팔레트에서 끌어 놓을 수 없다 — 이 템플릿의 nesting.draggable 이 일반 블록(Div)을 더 받지 않는지 본다`,
      ).toContain(widget);
    }
  });

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('위젯 전량을 자식으로 받는 컨테이너가 이 템플릿에 있다', () => {
    const placed = withExtensionComponentPlacement(templateNesting as never, extensionWidgets);
    const containers = placed?.containers ?? {};

    for (const widget of extensionWidgets) {
      const accepting = Object.entries(containers)
        .filter(([, rule]) => (rule?.accepts ?? []).includes(widget))
        .map(([name]) => name)
        .sort();

      expect(
        accepting,
        `${widget} 를 받는 컨테이너가 이 템플릿에 없다 — 놓을 자리가 없어 캔버스에 떨어지지 않는다`,
      ).not.toEqual([]);
    }
  });

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('일반 블록을 받지 않는 컨테이너에는 위젯이 더해지지 않는다', () => {
    // 음성 축 — 자리 부여가 「Div 를 받는 자리」에만 일어나는지. 여기가 통과하지 않으면
    // 위 두 단언은 「전부 다 받는다」는 뜻이 되어 회귀를 못 잡는다.
    const placed = withExtensionComponentPlacement(templateNesting as never, extensionWidgets);
    const before = (templateNesting as never as Record<string, Record<string, { accepts?: string[] }>>)
      .containers ?? {};

    const withoutBlock = Object.entries(before)
      .filter(([, rule]) => !(rule?.accepts ?? []).includes('Div'))
      .map(([name]) => name);

    expect(withoutBlock.length, '이 템플릿의 모든 컨테이너가 Div 를 받는다 — 음성 축을 잴 수 없다').toBeGreaterThan(0);

    for (const name of withoutBlock) {
      for (const widget of extensionWidgets) {
        expect(
          placed?.containers?.[name]?.accepts ?? [],
          `${name} 은 일반 블록을 받지 않는데 ${widget} 가 더해졌다`,
        ).not.toContain(widget);
      }
    }
  });
});

describe('게시판 모듈 위젯 × sirsoft-basic 캔버스 표본', () => {
  // 표본은 **데이터소스 id 하나**로 해소되는데(엔진 `sampleDataProvider` 우선순위 1) 최신글
  // 위젯은 `posts`·`groups` 두 데이터 prop 이 그 한 소스를 함께 바라본다. 표본이 한쪽 모양만
  // 만족하면 다른 쪽을 켠 캔버스가 오류·경고 하나 없이 빈 자리가 된다 — 「편집기 미리보기 =
  // 실제 화면」 수용 기준이 그 축에서만 깨진다(앞선 검증에서 「게시판별 묶기」가 그랬다).
  // 모듈 표본은 모듈 시험이 잠그고, 여기서는 **이 템플릿이 들고 있는 표본**을 잰다 —
  // 레이아웃이 실제로 읽는 쪽이 이것이다.

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('모듈 위젯이 바라보는 표본 모집단이 비어 있지 않다', () => {
    expect(baseSourceIds.length, '모집단이 비면 아래 단언이 조용히 통과한다').toBeGreaterThan(0);
    expect(sampleTargets.length, '모집단이 비면 아래 단언이 조용히 통과한다').toBeGreaterThan(0);
    expect(declaredSources.length, '선언 쪽 모집단이 비면 아래 단언이 조용히 통과한다').toBeGreaterThan(0);
  });

  // 위 모집단은 capability 의 `dataProps` 에서 짝을 뽑는다 — 검사 대상 자신이 모집단을 정하므로
  // 그 선언을 지우면 행이 빠지고 합계 단언은 남은 행으로 통과한다. 그래서 선언 쪽
  // (`defaultDataSources[].id`)에서 파생한 모집단으로 **그 소스를 바라보는 배열 prop 이 있는지**를
  // 따로 잠근다 — 이 단언이 있으면 `dataProps` 블록 삭제·`shape` 변경이 red 가 된다.

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('선언한 기본 데이터소스는 그 노드가 실제로 바라본다', () => {
    const dead = declaredSources.filter((row) => !row.boundByNode);

    expect(
      dead.map((row) => `${row.entryName}:${row.id}`),
      '선언만 있고 노드가 바라보지 않는 기본 데이터소스가 있다 — 삽입하면 요청은 가고 그 값을 ' +
        '읽는 자리가 없어 블록이 영구히 빈다',
    ).toEqual([]);
  });

  // capability 에 배열 데이터 prop 이 **하나도 없는** 엔트리는 위 `baseSourceIds` 모집단 밖이다.
  // 그 자체가 자기충족이라(선언을 지우면 모집단에서 빠진다) 예외를 **정확히 일치**로 못박는다 —
  // 새로 빠지는 엔트리가 생기면 red 가 된다.
  //
  // 지금 둘은 선재 상태다 — 두 플러그인은 `defaultNode.props` 로 소스를 직접 바인딩하고
  // capability 에는 `dataProps` 를 선언하지 않았다. 그래서 속성 패널의 「데이터 연결」 진입 행이
  // 그 둘에는 뜨지 않는다(`DataSourceJumpLink` 가 `dataProps` 가 비면 아무것도 그리지 않는다).
  // 그 자리를 채우는 것은 제품 변경이라 이 검증의 최소 범위를 넘어 이월한다.

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it('배열 데이터 prop 을 선언하지 않은 팔레트 엔트리는 알려진 둘뿐이다', () => {
    const withoutArrayDataProp = [
      ...new Set(
        declaredSources
          .filter((row) => !baseSourceIds.some((base) => base.component === row.component))
          .map((row) => row.entryName),
      ),
    ].sort();

    expect(
      withoutArrayDataProp,
      '배열 데이터 prop 이 없어 표본 판정 밖에 있는 팔레트 엔트리 목록이 바뀌었다 — 늘었으면 ' +
        '그 엔트리의 표본이 무판정으로 남고, 줄었으면 이 목록을 함께 줄인다',
    ).toEqual([...ENTRIES_WITHOUT_ARRAY_DATA_PROP].sort());
  });

  // 위 「표본이 있다」·「항목 필드를 갖는다」 두 단언의 모집단은 capability 의 배열 데이터 prop 에서
  // 나온다 — 그 블록 **하나**를 지우거나 `shape` 를 바꾸면 그 행만 빠지고 남은 행으로 통과한다
  //. 그래서 노드가 **배열로 바라보는 prop 전량**이 배열 데이터 prop 으로
  // 선언돼 있는지를 선언 쪽 모집단으로 맞춰 본다. 이 단언이 있으면 블록 삭제가 red 가 된다.

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it.each(
    declaredSources
      .filter((row) => !ENTRIES_WITHOUT_ARRAY_DATA_PROP.includes(row.entryName))
      .map((row) => [`${row.id} ← ${row.entryName}`, row] as const),
  )('%s 를 배열로 바라보는 prop 전량이 배열 데이터 prop 으로 선언돼 있다', (_label, row) => {
    const declaredArrayProps = baseSourceIds
      .filter((base) => base.baseId === row.id)
      .map((base) => base.propKey)
      .sort();

    expect(
      declaredArrayProps,
      `${row.entryName} 의 노드는 ${row.id} 를 ${row.arrayBoundPropKeys.join('·')} 로 배열 바인딩` +
        `하는데 capability 의 배열 데이터 prop 은 ${declaredArrayProps.join('·') || '(없음)'} 다 — ` +
        '빠진 prop 의 표본이 무판정으로 남아, 그 모양을 켠 캔버스가 오류 없이 빈 자리가 된다',
    ).toEqual([...row.arrayBoundPropKeys].sort());
  });

  // 아래 「항목 필드」 단언은 **표본에 있는 키**만 돌아, 표본 키를 지우면 행 수가 줄고 남은
  // 행만 재서 통과한다. 그래서 기준 id 의 표본이 **있는지**를 먼저 잠근다. 이 템플릿 표본은
  // 병합에서 마지막이라 같은 id 를 가진 모듈 표본을 덮는다(`editorSpecLoader` 「템플릿이
  // 마지막이라 최우선」). 기준 id 만 비워 두면 첫 위젯은 모듈 표본으로, 삽입 증가본
  // (`latest_posts_2`·`_3` — 이 템플릿만 들고 있다)을 쓰는 둘째 위젯은 템플릿 표본으로 그려져
  // 같은 위젯이 캔버스에서 두 모양을 가르친다.

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it.each(
    baseSourceIds.map((row) => [`${row.baseId} ← ${row.component}.${row.propKey}`, row] as const),
  )('%s 기준 데이터소스의 표본이 이 템플릿에 있다', (_label, row) => {
    const keys = Object.keys((templateSampleData as any).byDataSourceId ?? {});

    expect(
      keys,
      `${row.baseId} 표본이 이 템플릿에 없다 — 위젯을 처음 놓으면 선언한 id 그대로 들어가는데 ` +
        '이 템플릿이 그 표본을 들고 있지 않아, 삽입 증가본만 템플릿 표본으로 그려져 같은 ' +
        '위젯이 캔버스에서 두 모양이 된다',
    ).toContain(row.baseId);
  });

  // @scenario case=bundled_board_user_template
  // @effects bundled_board_widget_placed_in_user_template
  it.each(
    sampleTargets.map(
      (row) => [`${row.sampleKey} ← ${row.component}.${row.propKey}`, row] as const,
    ),
  )('%s 표본이 그 prop 의 항목 필드를 갖는다', (_label, row) => {
    const sample = row.samplePath.reduce(
      (value: any, key) => value?.[key],
      (templateSampleData as any).byDataSourceId?.[row.sampleKey],
    );

    expect(
      Array.isArray(sample) && sample.length > 0,
      `${row.sampleKey} 표본이 비었다 — 편집기 캔버스만 빈 자리가 되고 오류가 남지 않는다`,
    ).toBe(true);

    for (const field of row.itemFields) {
      for (const [index, item] of (sample as unknown[]).entries()) {
        expect(
          item !== null && typeof item === 'object' && field in (item as Record<string, unknown>),
          `${row.sampleKey} 표본 ${index}번 항목에 ${row.propKey} 의 항목 필드 \`${field}\` 가 없다`,
        ).toBe(true);
      }
    }
  });
});
