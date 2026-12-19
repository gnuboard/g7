/**
 * @file editor_sample_defaults.test.ts
 * @description 레이아웃 편집기 표본 — 홈 본문 맨 위·맨 아래 자리는 운영자가 「페이지 › 화면 노출」에서 항목을 올렸을 때만 그려진다.
 * 편집기 캔버스도 같게, 기본 표본은 항목 0건이고 홈 화면 상단 「상태」에서 「페이지 항목 있음」을 고를 때만 표본 항목이 보인다.
 * (매니페스트 editor-sample-defaults.yaml)
 *
 * @vitest-environment node
 */
import { describe, expect, it } from 'vitest';
import { matchStateItems, resolveDefaultStateId } from '@core/template-engine/layout-editor/utils/matchStateScope';
import spec from '../../../../editor-spec.json';

const SOURCES = ['pagePlacementsTop', 'pagePlacementsBottom'];
const byId = (spec as any).sampleData.byDataSourceId as Record<string, any>;
const items = matchStateItems((spec as any).states.groups, { kind: 'route', match: '/' });

describe('편집기 표본 — 홈 본문 자리', () => {
  // @scenario case=default_empty
  // @effects editor_hides_unplaced_pages
  it.each(SOURCES)('%s 의 기본 표본은 항목 0건이다', (source) => {
    expect(byId[source]?.data?.items).toEqual([]);
  });

  // @scenario case=state_with_items
  // @effects editor_shows_pages_on_state
  it('「페이지 항목 있음」을 고르면 두 자리에 표본 항목이 보이고, 그것이 기본 상태가 아니다', () => {
    const shown = items.find((i: any) => i.id === 'placements_with_items') as any;
    expect(shown).toBeDefined();
    expect(shown.default).not.toBe(true);
    expect(resolveDefaultStateId(items)).not.toBe('placements_with_items');
    for (const source of SOURCES) {
      expect(shown.sampleDataOverrides.byDataSourceId[source].data.items.length).toBeGreaterThan(0);
      expect(shown.sampleDataOverrides.byDataSourceId[source].data.position).toBe(byId[source].data.position);
    }
  });
});
