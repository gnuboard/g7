/**
 * @file editor_sample_defaults.test.ts
 * @description 레이아웃 편집기 표본 — 사용자 화면의 히어로 자리는 운영자가 배너를 올렸을 때만 보인다. 편집기 캔버스도 같게, 기본
 * 표본은 배너 0건이고 그 화면의 상단 「상태」에서 「히어로 배너 있음」을 고를 때만 표본 배너가 보인다. 기본 표본에 배너를 두면 실제
 * 화면에 없는 배너가 편집기에만 보인다. (매니페스트 editor-sample-defaults.yaml)
 *
 * @vitest-environment node
 */
import { describe, expect, it } from 'vitest';
import { matchStateItems, resolveDefaultStateId } from '@core/template-engine/layout-editor/utils/matchStateScope';
import { deriveSampleRouteParams } from '@core/template-engine/layout-editor/utils/sampleRouteParams';
import spec from '../../../../editor-spec.json';

/** 자리 데이터 소스 → 그 조각이 끼워지는 화면의 라우트(템플릿 routes 의 상점 접두는 편집기 매칭 토큰 `/*?` 로 적는다) */
const POSITIONS: Array<[string, string]> = [
  ['heroSectionHome', '/'],
  ['heroSectionShop', '/shop/products'],
  ['heroSectionBoard', '/board/:slug'],
  ['heroSectionCategory', '/shop/category/:slug'],
  ['heroSectionProduct', '/shop/products/:product_code'],
];
const byId = (spec as any).sampleData.byDataSourceId as Record<string, any>;
const groups = (spec as any).states.groups;

describe('편집기 표본 — 히어로 자리', () => {
  // @scenario case=default_empty
  // @effects editor_hides_unplaced_hero
  it.each(POSITIONS)('%s 의 기본 표본은 배너 0건이다', (source) => {
    expect(byId[source]?.data?.banners).toEqual([]);
  });

  // @scenario case=state_with_banners
  // @effects editor_shows_hero_on_state
  it.each(POSITIONS)('%s — %s 화면의 상태에 「히어로 배너 있음」이 있고, 고르면 배너가 보인다. 기본 상태가 아니다', (source, route) => {
    const items = matchStateItems(groups, { kind: 'route', match: route });
    const item = items.find((i: any) => i.id === 'hero_banners_shown' && i.sampleDataOverrides?.byDataSourceId?.[source]);
    const none = items.find((i: any) => i.id === 'hero_banners_none') as any;
    // 「없음」은 첫 항목이고 같은 자리를 0건으로 다시 담는다(상태를 오가도 배너가 남지 않게)
    expect(items[0]?.id).toBe('hero_banners_none');
    expect(none.sampleDataOverrides.byDataSourceId[source].data.banners).toEqual([]);
    expect(item, `${route} 에 ${source} 표본을 채우는 상태가 없다`).toBeDefined();
    expect(item!.default).not.toBe(true);
    // 이 플러그인 묶음만 있는 화면(카테고리)에서도 처음 상태는 배너 없음이다 — 첫 항목이 기본이 되므로 「없음」을 앞에 둔다
    expect(resolveDefaultStateId(items)).not.toBe(item!.id);
    const banners = (item as any).sampleDataOverrides.byDataSourceId[source].data.banners;
    expect(banners.length).toBeGreaterThan(0);
    expect((item as any).sampleDataOverrides.byDataSourceId[source].data.position).toBe(byId[source].data.position);
  });

  // @scenario case=state_with_banners
  // @effects editor_shows_hero_on_state
  it.each([
    ['heroSectionBoard', '/board/:slug', 'slug'],
    ['heroSectionCategory', '/shop/category/:slug', 'slug'],
    ['heroSectionProduct', '/shop/products/:product_code', 'product_code'],
  ])('%s — 조각은 응답의 대상이 지금 주소 값과 같을 때만 배너를 넘기므로, 「있음」 표본의 대상은 편집기가 채우는 주소 값이다', (source, route, param) => {
    const shown = matchStateItems(groups, { kind: 'route', match: route }).find((i: any) => i.id === 'hero_banners_shown') as any;
    expect(shown.sampleDataOverrides.byDataSourceId[source].data.target).toBe(deriveSampleRouteParams(route)[param]);
  });

  // @scenario case=store_prefix
  // @effects editor_shows_hero_on_state
  it.each(['/products', '/store/products'])('상점 주소가 %s 여도 쇼핑몰 화면의 상태가 잡힌다', (route) => {
    expect(matchStateItems(groups, { kind: 'route', match: route }).some((i: any) => i.sampleDataOverrides?.byDataSourceId?.heroSectionShop)).toBe(true);
  });
});
