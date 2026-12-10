/**
 * PopularSearches 컴포넌트 테스트
 *
 * @description 사용자 화면 인기검색어 위젯이 받은 목록을 순위대로 그리고, 검색 결과로 가는 링크를
 *   만들고, 토글(횟수·링크)을 따르고, 0건 문구를 보이는지 잠근다. 데이터를 스스로 받지 않는 순수
 *   표시 컴포넌트다 — 레이아웃 데이터소스가 공개 API 응답을 넘긴다.
 *
 *   노출 금지어는 서버가 이미 걸러 보내므로 여기서 다시 거르지 않는다(판정이 두 벌이면 갈린다).
 *   「켰는데 0건」과 「꺼짐」을 가리는 것은 조각(`_popular_searches.g7.html`)의 몫이다.
 *
 * 효과 요약(마커 아님, 평문): popular_search_widget_renders_ranked_list,
 *   popular_search_widget_links_to_search_results, popular_search_widget_can_turn_off_links,
 *   popular_search_widget_can_hide_counts, popular_search_widget_shows_empty_text,
 *   popular_search_widget_never_shows_nan, popular_search_widget_skips_blank_keywords,
 *   popular_search_widget_passes_editor_attrs, popular_search_widget_registered_in_three_places,
 *   popular_search_widget_palette_carries_its_data_source
 */

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { render, screen } from '@testing-library/react';
import { describe, it, expect } from 'vitest';
import { PopularSearches, formatCount, searchHref } from '../PopularSearches';

const TERMS = [
  { keyword: '그누보드', count: 128 },
  { keyword: '레이아웃 편집기', count: 96 },
  { keyword: '게시판 스킨', count: 74 },
];

/**
 * 템플릿 루트의 JSON 파일을 읽는다 — 등재 정합을 파일에서 직접 확인한다.
 *
 * @param relative 템플릿 루트 기준 상대 경로
 * @returns 파싱된 객체
 */
function readTemplateJson(relative: string): any {
  return JSON.parse(readFileSync(join(__dirname, '..', '..', '..', '..', relative), 'utf-8'));
}

describe('PopularSearches', () => {
  // @scenario aspect=widget_render
  // @effects popular_search_widget_renders_ranked_list
  it('검색어를 순위·횟수와 함께 받은 순서대로 그린다', () => {
    const { container } = render(<PopularSearches terms={TERMS} />);

    expect(container.querySelectorAll('[data-testid="ps-item"]')).toHaveLength(3);
    expect(Array.from(container.querySelectorAll('[data-testid="ps-rank"]')).map((el) => el.textContent)).toEqual([
      '1',
      '2',
      '3',
    ]);
    expect(Array.from(container.querySelectorAll('[data-testid="ps-keyword"]')).map((el) => el.textContent)).toEqual([
      '그누보드',
      '레이아웃 편집기',
      '게시판 스킨',
    ]);
    expect(Array.from(container.querySelectorAll('[data-testid="ps-count"]')).map((el) => el.textContent)).toEqual([
      '128',
      '96',
      '74',
    ]);
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_renders_ranked_list
  it('순서가 뜻을 가지므로 ol 로 세운다', () => {
    const { container } = render(<PopularSearches terms={TERMS} />);

    expect(container.querySelector('[data-testid="ps-list"]')?.tagName).toBe('OL');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_renders_ranked_list
  it('기간 이름을 받으면 제목 옆에 보인다', () => {
    render(<PopularSearches terms={TERMS} period="오늘" />);

    expect(screen.getByTestId('ps-period').textContent).toBe('오늘');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_renders_ranked_list
  it('기간을 주지 않으면 그 칸을 그리지 않는다', () => {
    const { container } = render(<PopularSearches terms={TERMS} />);

    expect(container.querySelector('[data-testid="ps-period"]')).toBeNull();
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_links_to_search_results
  it('기본으로 검색 결과로 가는 링크를 만들고 검색어를 인코딩한다', () => {
    const { container } = render(<PopularSearches terms={[{ keyword: 'a&b #c', count: 3 }]} />);

    const link = container.querySelector('[data-testid="ps-link"]');
    expect(link?.getAttribute('href')).toBe('/search?q=a%26b%20%23c');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_can_turn_off_links
  it('linkToSearch 를 끄면 링크 없이 글자로만 보인다', () => {
    const { container } = render(<PopularSearches terms={TERMS} linkToSearch={false} />);

    expect(container.querySelector('[data-testid="ps-link"]')).toBeNull();
    expect(container.querySelectorAll('[data-testid="ps-keyword"]')).toHaveLength(3);
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_can_hide_counts
  it('showCount 를 끄면 횟수를 그리지 않는다', () => {
    const { container } = render(<PopularSearches terms={TERMS} showCount={false} />);

    expect(container.querySelector('[data-testid="ps-count"]')).toBeNull();
    expect(container.querySelectorAll('[data-testid="ps-keyword"]')).toHaveLength(3);
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_shows_empty_text
  it('0건이면 빈 문구를 보인다', () => {
    render(<PopularSearches terms={[]} emptyText="아직 검색 기록이 없습니다." />);

    expect(screen.getByTestId('ps-empty').textContent).toBe('아직 검색 기록이 없습니다.');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_shows_empty_text
  it('목록이 아예 오지 않아도 터지지 않고 빈 상태로 그린다', () => {
    const { container } = render(<PopularSearches />);

    expect(container.querySelector('[data-testid="ps-empty"]')).not.toBeNull();
    expect(container.querySelector('[data-testid="ps-list"]')).toBeNull();
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_never_shows_nan
  it('횟수가 숫자가 아니어도 NaN 을 띄우지 않는다', () => {
    const { container } = render(
      <PopularSearches terms={[{ keyword: '그누보드', count: 'abc' }, { keyword: '라라벨' }]} />,
    );

    expect(Array.from(container.querySelectorAll('[data-testid="ps-count"]')).map((el) => el.textContent)).toEqual([
      '0',
      '0',
    ]);
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_never_shows_nan
  it('횟수 포맷은 천 단위 구분을 쓰고 음수를 0 으로 본다', () => {
    expect(formatCount(214551)).toBe((214551).toLocaleString());
    expect(formatCount(-5)).toBe('0');
    expect(formatCount(undefined)).toBe('0');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_skips_blank_keywords
  it('검색어가 빈 항목은 건너뛴다', () => {
    const { container } = render(
      <PopularSearches terms={[{ keyword: '', count: 9 }, { keyword: '그누보드', count: 3 }, { count: 1 } as any]} />,
    );

    expect(container.querySelectorAll('[data-testid="ps-item"]')).toHaveLength(1);
    expect(container.querySelector('[data-testid="ps-keyword"]')?.textContent).toBe('그누보드');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_passes_editor_attrs
  it('편집기 주입 속성을 보이는 루트에 그대로 넘긴다', () => {
    const { container } = render(
      <PopularSearches terms={TERMS} editorAttrs={{ 'data-editor-node-id': 'node-7' } as any} />,
    );

    expect(container.querySelector('[data-testid="ps-root"]')?.getAttribute('data-editor-node-id')).toBe('node-7');
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_renders_ranked_list
  it('검색어 전문을 title 로 달아 잘린 글자를 확인할 수 있게 한다', () => {
    const long = '아주 긴 검색어 '.repeat(10);
    const { container } = render(<PopularSearches terms={[{ keyword: long, count: 1 }]} />);

    expect(container.querySelector('[data-testid="ps-link"]')?.getAttribute('title')).toBe(long);
  });

  // @scenario aspect=widget_render
  // @effects popular_search_widget_links_to_search_results
  it('검색 주소 생성은 내보낸 함수로 따로 확인할 수 있다', () => {
    expect(searchHref('그누보드')).toBe(`/search?q=${encodeURIComponent('그누보드')}`);
  });

  // @scenario aspect=widget_wiring
  // @effects popular_search_widget_registered_in_three_places
  it('컴포넌트 선언·지연 등록맵·편집기 capability 세 곳에 등재돼 있다', () => {
    const components = readTemplateJson('components.json');
    const entry = components.components.composite.find((c: any) => c.name === 'PopularSearches');
    expect(entry, 'components.json 에 선언이 없다').toBeTruthy();
    expect(entry.path).toBe('src/components/composite/PopularSearches.tsx');

    const lazyMap = readFileSync(join(__dirname, '..', 'index.ts'), 'utf-8');
    expect(lazyMap, '지연 등록맵에 없으면 편집기 캔버스 번들에서 빠진다').toContain(
      "PopularSearches: () => import('./PopularSearches')",
    );

    const caps = readTemplateJson('editor-spec/componentCapabilities.json');
    expect(caps.PopularSearches, 'capability 선언이 없다').toBeTruthy();
    expect(caps.PopularSearches.dataProps[0].propKey).toBe('terms');
  });

  // @scenario aspect=widget_wiring
  // @effects popular_search_widget_palette_carries_its_data_source
  it('팔레트 항목이 공개 인기검색어 API 를 읽는 기본 데이터소스를 함께 들고 있다', () => {
    const palette = readTemplateJson('editor-spec/componentPalette.json');
    const entry = palette.entries.PopularSearches;

    expect(entry, '팔레트 항목이 없다').toBeTruthy();
    expect(entry.defaultNode.name).toBe('PopularSearches');

    const source = entry.defaultDataSources?.[0];
    expect(source, '기본 데이터소스 선언이 없으면 떨궈도 빈 목록이다').toBeTruthy();
    expect(source.id).toBe('popular_searches');
    expect(source.endpoint).toBe('/api/analytics/popular-searches');
    // 기간은 선언한다. **개수는 선언하지 않는다** — 서버가 설정 「대시보드 TOP N」으로 정한다.
    //
    // 종전에는 이 단언이 반대였다(「개수 칸이 없다」로 개수를 요구했다). 그런데 같은 소스를
    // 만드는 형제 자리인 홈 레이아웃 선언은 개수를 보내지 않고, 그쪽을 재는 가드
    // (`__tests__/layouts/popular-searches-widget.test.ts`)는 「개수를 params 에 박으면 운영자가
    // 설정을 고쳐도 홈 개수가 바뀌지 않는다」를 계약으로 잠가 두었다. 서버의 개수 해석
    // (`PopularSearchRequest::limit()`)도 「운영자가 한 번 정한 몇 개를 위젯이 다시 묻지 않게
    // 한다」를 주석으로 적는다. 즉 저장소 안에 서로 반대인 두 계약이 있었고, 팔레트로 놓은
    // 블록만 설정을 따르지 않았다.
    //
    // 「편집기 블록도 설정을 따르게」로 끊은 제품 결정이다(2026-12-03). 블록마다 다른
    // 개수를 원하는 운영자는 속성 패널의 데이터소스 > 파라미터 칸에서 직접 더한다 — 그 칸은
    // 이미 있다.
    expect(source.params?.period, '기간 칸이 없다').toBeTruthy();
    expect(
        source.params,
        '팔레트가 개수를 박으면 운영자가 설정 「대시보드 TOP N」을 고쳐도 이 블록만 안 바뀐다 — '
            + '같은 소스를 만드는 홈 선언도 개수를 보내지 않는다',
    ).not.toHaveProperty('limit');
    // 꺼진 사이트는 404 로 답한다 — 삼키지 않으면 방문자 화면 콘솔에 오류가 남는다.
    // 선언은 그대로 복사돼 레이아웃 데이터소스가 되므로 런타임이 읽는 어휘(errorHandling)
    // 로 적어야 한다. 이름만 비슷한 평탄 배열은 아무도 읽지 않아 억제가 일어나지 않는다.
    expect(source.errorHandling?.['404']?.handler, '404 억제가 런타임 어휘로 선언되지 않았다').toBe('suppress');

    const data = palette.groups.find((g: any) => g.kind === 'data');
    expect(data.components, '팔레트 그룹 목록에 없으면 집어 올 수 없다').toContain('PopularSearches');

    const nesting = readTemplateJson('editor-spec/nesting.json');
    expect(nesting.draggable, 'draggable 에 없으면 캔버스로 끌 수 없다').toContain('PopularSearches');

    const sample = readTemplateJson('editor-spec/sampleData.json');
    expect(sample.byDataSourceId.popular_searches.data.length).toBeGreaterThan(0);

    const controls = readTemplateJson('editor-spec/controls.json');
    for (const key of ['psPeriod', 'psShowCount', 'psLinkToSearch', 'psEmptyText']) {
      expect(controls[key], `${key} 컨트롤 선언이 없다`).toBeTruthy();
    }
  });
});
