// e2e:allow 선언 파일(editor-spec.json)을 읽는 정적 계약 시험이다 — 실행 코드가 없고 브라우저
// 동작도 없다. 그 선언이 캔버스에서 실제로 쓰이는 축은 palette-default-datasource.spec.ts 가 잰다.
/**
 * 팔레트 기본 데이터소스 선언 계약 테스트
 *
 * 편집기 「＋ 요소 추가」에서 블록을 떨궈 놓으면 그 팔레트 항목의 `defaultDataSources` 선언이
 * **그대로 복사돼 레이아웃의 데이터소스가 된다**(엔진 `paletteDefaultDataSources.ts` 의 삽입 경로가
 * 선언을 JSON 복제해 `data_sources` 에 넣고 id 만 비어 있는 번호로 바꾼다).
 *
 * 그래서 선언이 쓸 수 있는 어휘는 **레이아웃 데이터소스 스키마 하나뿐**이다. 팔레트만 아는 별 이름을
 * 적으면 런타임(`DataSourceManager`)이 읽지 않아 선언은 있는데 동작은 일어나지 않고, 선언 유무만
 * 보는 시험은 그 간극을 잡지 못한다. 실제로 404 억제를 평탄 배열(`suppress_error_codes`)로 적었다가
 * 방문자 화면 콘솔에 오류가 남은 전례가 있다.
 *
 * 모집단은 이 파일이 손으로 적지 않는다 — editor-spec 의 팔레트 엔트리 전량에서 파생한다.
 */
import { describe, it, expect } from 'vitest';
import * as fs from 'node:fs';
import * as path from 'node:path';

function findProjectRoot(startDir: string): string {
  let dir = startDir;
  while (dir !== path.dirname(dir)) {
    if (fs.existsSync(path.join(dir, 'artisan'))) return dir;
    dir = path.dirname(dir);
  }
  return path.resolve(startDir, '../../../../../../..');
}

const REPO_ROOT = findProjectRoot(__dirname);
const MODULE_ROOT = path.join(REPO_ROOT, 'modules/_bundled/sirsoft-board');
const SPEC_PATH = path.join(MODULE_ROOT, 'editor-spec.json');
const MANIFEST_PATH = path.join(MODULE_ROOT, 'module.json');

const spec = JSON.parse(fs.readFileSync(SPEC_PATH, 'utf-8'));
const entries = (spec.componentPalette?.entries ?? {}) as Record<string, any>;

/** 모듈 식별자 — 손으로 적지 않는다. 매니페스트가 부르는 이름이 게이트가 물어야 하는 이름이다. */
const MODULE_IDENTIFIER: string = JSON.parse(fs.readFileSync(MANIFEST_PATH, 'utf-8')).identifier;

/** 런타임이 읽지 않는데 읽는 것처럼 보이는 이름. 늘어나면 여기 더한다. */
const DEAD_KEYS = ['suppress_error_codes', 'suppressErrorCodes', 'error_handling'];

/**
 * `at` 위치의 식이 몇 번 부정됐는지 센다 — 직접 앞의 `!` 와, 그 위치를 감싸는 **아직 닫히지 않은**
 * 여는 괄호 앞의 `!` 를 함께 센다.
 *
 * 이름이 들어 있는지만 보면 `!(_global.activeModules?.includes('sirsoft-board') ?? true)` 처럼
 * 괄호로 감싸 뒤집은 식도 통과한다 — 그러면 모듈을 **켠** 사이트에서 블록이 사라지는 완전 반전이
 * 초록으로 지나간다. 템플릿 쪽 가드가 같은 판정을 쓰고 있어 식을 맞췄다.
 */
const negationCount = (expr: string, at: number): number => {
  let count = 0;

  const direct = expr.slice(0, at).match(/(!+)\s*$/);
  if (direct) count += direct[1].length;

  const open: number[] = [];
  for (let index = 0; index < at; index += 1) {
    if (expr[index] === '(') open.push(index);
    else if (expr[index] === ')') open.pop();
  }

  for (const index of open) {
    const before = expr.slice(0, index).match(/(!+)\s*$/);
    if (before) count += before[1].length;
  }

  return count;
};

/** 모집단 — 팔레트 엔트리 전량에서 파생한 (엔트리 이름, 선언) 짝 */
const declarations: Array<{ entry: string; source: any }> = Object.entries(entries).flatMap(
  ([name, entry]) =>
    (Array.isArray(entry?.defaultDataSources) ? entry.defaultDataSources : []).map((source: any) => ({
      entry: name,
      source,
    })),
);

/**
 * 모집단 — 모듈 활성 게이트를 걸어야 하는 자리 전량.
 *
 * 손으로 적지 않는다. 팔레트 엔트리마다 **노드와 기본 데이터소스 양쪽**이 그 자리다 — 한쪽만
 * 걸면 모듈을 끈 사이트에서 다른 쪽이 살아난다. 엔트리가 하나 늘면 그 두 자리도 함께 든다.
 */
const gateSites: Array<{ label: string; holder: any }> = Object.entries(entries).flatMap(
  ([name, entry]) => [
    { label: `${name} → defaultNode`, holder: entry?.defaultNode },
    ...(Array.isArray(entry?.defaultDataSources) ? entry.defaultDataSources : []).map(
      (source: any, index: number) => ({
        label: `${name} → defaultDataSources[${index}] (${source?.id})`,
        holder: source,
      }),
    ),
  ],
);

describe('sirsoft-board 팔레트 기본 데이터소스 선언', () => {
  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_uses_runtime_vocabulary
  it('선언이 하나 이상 있다 (모집단이 비면 아래 단언이 조용히 통과한다)', () => {
    expect(declarations.length).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_uses_runtime_vocabulary
  it.each(declarations.map((d) => [`${d.entry} → ${d.source?.id}`, d] as const))(
    '%s 선언에 런타임이 읽지 않는 이름이 없다',
    (_label, d) => {
      for (const key of DEAD_KEYS) {
        expect(
          Object.prototype.hasOwnProperty.call(d.source, key),
          `${key} 는 런타임이 읽지 않는다 — 레이아웃 데이터소스와 같은 어휘로 적어야 선언이 동작한다`,
        ).toBe(false);
      }
    },
  );

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_suppresses_gated_api_404
  it('최신글 선언이 꺼진 공개 API 의 404 를 런타임 어휘로 삼킨다', () => {
    const latest = declarations.find((d) => d.source?.id === 'latest_posts')?.source;
    expect(latest, 'latest_posts 선언이 없다').toBeTruthy();
    expect(
      latest.errorHandling?.['404']?.handler,
      '404 억제가 errorHandling 으로 선언되지 않으면 방문자 화면 콘솔에 오류가 남는다',
    ).toBe('suppress');
  });

  // 게이트와 fallback 은 같은 한 가지를 지킨다 — **모듈이 꺼진 사이트에서 이 선언이 무엇도
  // 하지 않는 것**이다. 게이트가 노드·소스 한쪽에만 걸리면 모듈을 끈 사이트에서 다른 쪽이
  // 살아나고, 실패용 기본값(`fallback`)을 두면 404 를 삼킨 그 빈 목록이 「응답이 도착했는가」
  // 판정을 통과해 꺼진 사이트에도 빈 문구만 든 상자가 선다 — 방문자에게 「글이 0건」과
  // 「모듈 꺼짐·고장」이 같은 화면이 된다(계획 14차 교정 §4 B-1).

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_suppresses_gated_api_404
  it('게이트를 걸 자리가 하나 이상 있다 (모집단이 비면 아래 단언이 조용히 통과한다)', () => {
    expect(gateSites.length).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_suppresses_gated_api_404
  it.each(gateSites.map((site) => [site.label, site] as const))(
    '%s 가 이 모듈의 활성 게이트를 건다',
    (_label, site) => {
      const gate = site.holder?.if;

      expect(
        typeof gate,
        `${site.label} 에 if 게이트가 없다 — 모듈을 끈 사이트에서도 이 선언이 살아난다`,
      ).toBe('string');

      expect(
        (gate as string).includes('_global.activeModules'),
        `${site.label} 의 게이트가 활성 모듈 목록(_global.activeModules)을 묻지 않는다`,
      ).toBe(true);

      expect(
        (gate as string).includes(`'${MODULE_IDENTIFIER}'`) ||
          (gate as string).includes(`"${MODULE_IDENTIFIER}"`),
        `${site.label} 의 게이트가 묻는 모듈 식별자가 매니페스트의 ${MODULE_IDENTIFIER} 가 ` +
          '아니다 — 남의 모듈을 물으면 이 모듈을 꺼도 선언이 살아나고, 켜도 숨는다',
      ).toBe(true);

      // 극성 — 이름이 들어 있는지만 보면 `!( … )` 로 감싼 반전식도 통과한다. 그러면 모듈을
      // **켠** 사이트에서 블록이 사라진다(이 자리가 반전에 눈이 멀어 있었다).
      expect(
        negationCount(gate as string, (gate as string).indexOf('_global.activeModules')) % 2,
        `${site.label} 의 게이트가 활성 모듈 판정을 부정하고 있다 — 모듈을 켠 사이트에서 ` +
          `이 선언이 숨는다: ${gate}`,
      ).toBe(0);
    },
  );

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_suppresses_gated_api_404
  it.each(declarations.map((d) => [`${d.entry} → ${d.source?.id}`, d] as const))(
    '%s 선언에 실패용 기본값(fallback)이 없다',
    (_label, d) => {
      expect(
        Object.prototype.hasOwnProperty.call(d.source, 'fallback'),
        'fallback 을 두면 404 를 삼킨 빈 목록이 응답으로 행세해, 모듈이 꺼진 사이트에도 빈 ' +
          '문구만 든 상자가 선다 — 「글이 0건」과 「모듈 꺼짐」이 방문자에게 같은 화면이 된다',
      ).toBe(false);
    },
  );
});

/**
 * 바인딩 식이 가리키는 데이터소스 id 를 뽑습니다.
 *
 * @param binding `{{raw:latest_posts?.data ?? []}}` 꼴 문자열
 * @return 데이터소스 id, 식이 아니면 null
 */
function sourceIdOf(binding: unknown): string | null {
  if (typeof binding !== 'string' || !binding.startsWith('{{')) return null;
  const inner = binding.slice(2).trim().replace(/^raw:/, ''); // 번역 면제 접두사는 이름이 아니다
  let id = '';
  for (const ch of inner) {
    if (/[A-Za-z0-9_]/.test(ch)) id += ch;
    else break;
  }
  return id.length > 0 ? id : null;
}

/**
 * 모집단 — 팔레트 엔트리의 `defaultNode` 가 쓰는 (컴포넌트, 데이터 prop, 가리키는 소스) 짝 전량.
 *
 * 손으로 적지 않는다. capability 의 `dataProps` 선언과 `defaultNode.props` 의 바인딩에서 파생해,
 * 데이터 prop 이 하나 늘면 그 prop 도 자동으로 모집단에 든다.
 */
const boundDataProps: Array<{ component: string; propKey: string; sourceId: string; itemFields: string[] }> =
  Object.values(entries).flatMap((entry: any) => {
    const component = entry?.defaultNode?.name;
    const capability = (spec.componentCapabilities ?? {})[component];
    const props = entry?.defaultNode?.props ?? {};

    return (Array.isArray(capability?.dataProps) ? capability.dataProps : [])
      .filter((dp: any) => dp?.shape === 'array')
      .map((dp: any) => ({
        component,
        propKey: dp.propKey,
        sourceId: sourceIdOf(props[dp.propKey]),
        itemFields: Array.isArray(dp.itemFields) ? dp.itemFields : [],
      }))
      .filter((row: any) => typeof row.sourceId === 'string');
  });

describe('sirsoft-board 팔레트 표본이 데이터 prop 전량을 덮는다', () => {
  // 표본은 **데이터소스 id 하나**로 해소된다(엔진 `sampleDataProvider` 우선순위 1). 한 소스를
  // 여러 데이터 prop 이 함께 바라보면(최신글의 `posts`·`groups`) 그 표본은 **양쪽 모양을 다 만족**
  // 해야 한다. 한쪽만 만족하면 다른 쪽을 켠 캔버스가 오류·경고 하나 없이 빈 자리가 된다 —
  // 「편집기 미리보기 = 실제 화면」 수용 기준이 그 축에서만 깨지고, 선언 유무만 보는 시험은
  // 그 간극을 잡지 못한다(앞선 검증에서 「게시판별 묶기」가 이 자리로 비어 있었다).

  // @scenario aspect=palette_default_data_source
  // @effects palette_sample_covers_every_data_prop
  it('모집단이 비어 있지 않다 (비면 아래 단언이 조용히 통과한다)', () => {
    expect(boundDataProps.length).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects palette_sample_covers_every_data_prop
  it.each(
    boundDataProps.map((row) => [`${row.component}.${row.propKey} ← ${row.sourceId}`, row] as const),
  )('%s 표본이 그 prop 의 항목 필드를 갖는다', (_label, row) => {
    const sample = spec.sampleData?.byDataSourceId?.[row.sourceId]?.data;

    expect(
      Array.isArray(sample) && sample.length > 0,
      `${row.sourceId} 표본이 비었다 — 편집기 캔버스만 빈 자리가 되고 오류가 남지 않는다`,
    ).toBe(true);

    for (const field of row.itemFields) {
      for (const [index, item] of (sample as unknown[]).entries()) {
        expect(
          item !== null && typeof item === 'object' && field in (item as Record<string, unknown>),
          `${row.sourceId} 표본 ${index}번 항목에 ${row.propKey} 의 항목 필드 \`${field}\` 가 없다`,
        ).toBe(true);
      }
    }
  });
});

/**
 * 모집단 — 묶음 모양(항목 필드에 `posts` 를 선언한) 데이터 prop 이 가리키는 기본 데이터소스 전량.
 *
 * 손으로 적지 않는다. capability 의 `dataProps[].itemFields` 에서 파생하므로 묶음 모양 prop 이
 * 하나 늘면 그 소스도 자동으로 모집단에 든다.
 */
const bundleShapedSources: string[] = [
  ...new Set(
    boundDataProps.filter((row) => row.itemFields.includes('posts')).map((row) => row.sourceId),
  ),
];

describe('묶음 모양 데이터 prop 의 선언이 조회 조건을 심는다', () => {
  // 위 describe 가 닫는 것은 **표본** 축이다. 런타임 응답의 모양은 표본이 아니라 **조회 조건**이
  // 정한다. 선언이 그 조건을 심지 않으면 운영자가 속성 패널에서 「게시판별 묶기」를 켜도 서버는
  // 평탄 배열을 주고, 묶음 prop 이 그 평탄 배열을 받아 빈 문구가 된다. 그런데 표본은 한 항목에
  // 평탄 필드와 `board`·`posts` 를 **겹쳐 담아** 두 모양을 다 만족하므로 편집기 캔버스에서는
  // 묶음이 정상으로 보인다 — 「편집기 미리보기 = 실제 화면」 수용 기준이 이 축에서만 깨지고
  // 표본 축 가드는 전부 초록이다. 조건 칸을 선언에 심어 두면 운영자가 데이터
  // 소스 설정에서 그 칸을 켜는 것으로 끝난다 — 파라미터 이름을 알아낼 필요가 없다.

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_seeds_bundle_query_condition
  it('모집단이 비어 있지 않다 (비면 아래 단언이 조용히 통과한다)', () => {
    expect(bundleShapedSources.length).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects palette_declaration_seeds_bundle_query_condition
  it.each(bundleShapedSources)('%s 선언의 params 에 묶음 조회 조건이 있다', (sourceId) => {
    const declared = declarations.find((d) => d.source?.id === sourceId)?.source;

    expect(declared, `${sourceId} 기본 데이터소스 선언이 없다`).toBeTruthy();

    expect(
      Object.prototype.hasOwnProperty.call(declared.params ?? {}, 'group'),
      `${sourceId} 선언의 params 에 묶음 조회 조건(group)이 없다 — 운영자가 「게시판별 묶기」를 ` +
        '켜도 서버 응답이 평탄 배열이라 사용자 화면이 「아직 글이 없습니다」가 된다(편집기 캔버스는 ' +
        '표본이 두 모양을 겸해 정상으로 보인다)',
    ).toBe(true);
  });
});

/**
 * 모집단 — 항목 필드에 썸네일을 선언한 데이터 prop 이 가리키는 기본 데이터소스 전량.
 *
 * 손으로 적지 않는다. capability 의 `dataProps[].itemFields` 에서 파생하므로 썸네일을 쓰는 prop 이
 * 하나 늘면 그 소스도 자동으로 모집단에 든다.
 */
const thumbnailShapedSources: string[] = [
  ...new Set(
    boundDataProps
      .filter((row) => row.itemFields.includes('thumbnail_url'))
      .map((row) => row.sourceId),
  ),
];

describe('표본이 썸네일 축을 덮는다', () => {
  // 위 describe 가 닫는 것은 「그 필드가 항목에 **있는가**」까지다. 전 행이 `null` 이어도 통과한다.
  // 그러면 운영자가 「형태 = 썸네일·카드」를 골라도 캔버스에는 회색 빈 사각형만 떠, 저장·배포
  // 전에 실제 이미지가 들어간 모양을 확인할 길이 없다 — 「편집기 미리보기 = 실제 화면」 수용
  // 기준이 썸네일 축에서만 깨진다. 반대로 비밀글 행은 `null` 이어야 한다(S4 —
  // 제목은 보이고 썸네일은 내보내지 않는다).

  // @scenario aspect=palette_default_data_source
  // @effects palette_sample_covers_the_thumbnail_axis
  it('모집단이 비어 있지 않다 (비면 아래 단언이 조용히 통과한다)', () => {
    expect(thumbnailShapedSources.length).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects palette_sample_covers_the_thumbnail_axis
  it.each(thumbnailShapedSources)('%s 표본에 썸네일이 실제로 든 행이 있다', (sourceId) => {
    const rows = spec.sampleData?.byDataSourceId?.[sourceId]?.data;

    expect(Array.isArray(rows) && rows.length > 0, `${sourceId} 표본이 비었다`).toBe(true);

    // 평탄 행과 묶음 안 행을 함께 센다 — 표본이 두 모양을 겸한다.
    const items: Array<Record<string, unknown>> = (rows as Array<Record<string, unknown>>).flatMap(
      (row) => [row, ...(Array.isArray(row.posts) ? (row.posts as Array<Record<string, unknown>>) : [])],
    );

    const open = items.filter((item) => item.is_secret !== true);
    const secret = items.filter((item) => item.is_secret === true);

    expect(open.length, `${sourceId} 표본에 비밀글 아닌 행이 없다 — 아래 단언이 조용히 통과한다`).toBeGreaterThan(0);

    expect(
      open.some((item) => typeof item.thumbnail_url === 'string' && item.thumbnail_url !== ''),
      `${sourceId} 표본의 썸네일이 전 행 비어 있다 — 운영자가 「형태 = 썸네일·카드」를 골라도 ` +
        '캔버스에 이미지가 한 장도 뜨지 않아 저장 전에 그 모양을 확인할 수 없다',
    ).toBe(true);

    for (const item of secret) {
      expect(
        item.thumbnail_url ?? null,
        `${sourceId} 표본의 비밀글 행에 썸네일이 있다 — 비밀글은 제목만 보이고 썸네일은 ` +
          '내보내지 않는다(캔버스가 런타임과 다른 모양을 가르친다)',
      ).toBeNull();
    }
  });
});
