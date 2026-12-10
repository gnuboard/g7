/**
 * @file search-query-encoding.test.ts
 * @description 통합 검색 — 검색어가 요청 주소에 한 번만 인코딩돼 실린다
 *
 * 검색 데이터소스가 주소 문자열에 검색어를 그대로 이어 붙이면 `+` 는 서버에서 공백으로, `&` 뒤는 다른 인자로,
 * `#` 뒤는 주소 조각으로 읽혀 방문자가 친 말과 다른 말로 검색·기록된다(한글·공백은 브라우저가 대신 인코딩해 줘
 * 드러나지 않는다). 값은 데이터소스의 질의 파라미터 선언(params)으로 싣는다 — 엔진이 값마다 인코딩한다.
 *
 * 실제 데이터소스 관리자로 요청을 만들어 나가는 주소를 잰다(선언 모양만 보면 인코딩 여부를 알 수 없다).
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { DataSourceManager } from '@/core/template-engine/DataSourceManager';

import searchLayout from '../../layouts/search/index.json';

const source = (searchLayout as any).data_sources.find((ds: any) => ds.id === 'searchResults');

/**
 * 검색 화면 주소의 질의로 검색 데이터소스를 한 번 받고, 나간 요청 주소를 돌려줍니다.
 *
 * @param query 화면 주소의 질의
 * @returns 요청 주소 목록
 */
async function requestedUrls(query: Record<string, string>): Promise<string[]> {
  const urls: string[] = [];
  vi.stubGlobal('fetch', vi.fn(async (input: any) => {
    urls.push(String(typeof input === 'string' ? input : input?.url ?? input));
    return new Response(JSON.stringify({ success: true, data: {} }), { status: 200, headers: { 'Content-Type': 'application/json' } });
  }));

  const manager = new DataSourceManager();
  await manager.fetchDataSourcesWithResults([source], {}, new URLSearchParams(query));

  return urls;
}

describe('통합 검색 — 검색어 인코딩', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  // @scenario rule=request_encoding
  // @effects search_term_declared_as_query_param
  it('검색어를 주소 문자열에 이어 붙이지 않고 질의 파라미터 선언으로 싣는다', () => {
    expect(source.endpoint).toBe('/api/search');
    expect(source.params.q).toBe('{{query?.q}}');
  });

  // @scenario rule=request_encoding
  // @effects search_term_encoded_once_in_request
  it('`+`·`&`·`#`·공백·한글이 든 검색어가 한 번만 인코딩돼 나가고 서버가 읽는 값이 친 그대로다', async () => {
    const term = 'a+b&c#d 한글';
    const urls = await requestedUrls({ q: term });

    expect(urls).toHaveLength(1);
    const [path, queryString] = urls[0].split('?');
    expect(path.endsWith('/api/search')).toBe(true);
    // 주소 조각(#)으로 잘리지 않고, q 는 한 번만 실린다
    expect(urls[0]).not.toContain('#');
    expect(queryString.match(/(^|&)q=/g)).toHaveLength(1);
    // 예약 문자는 퍼센트 인코딩 한 번(이중 인코딩이면 %25 가 생긴다)
    expect(queryString).toMatch(/(^|&)q=a%2Bb%26c%23d(%20|\+)%ED%95%9C%EA%B8%80(&|$)/);
    expect(queryString).not.toContain('%25');
    // 서버가 풀어 읽는 값
    const sent = new URLSearchParams(queryString);
    expect(sent.get('q')).toBe(term);
    expect(sent.get('type')).toBe('all');
    expect(sent.get('sort')).toBe('relevance');
    expect(sent.get('page')).toBe('1');
    expect(sent.get('per_page')).toBe('10');
  });

  // @scenario rule=request_encoding
  // @effects search_term_encoded_once_in_request, search_conditions_sent_with_request
  it('`%` 가 든 검색어도 그대로 전달되고, 탭·필터·정렬·쪽·커서가 함께 실린다', async () => {
    const urls = await requestedUrls({ q: '100% C++', type: 'products', board_slug: 'free', sort: 'latest', page: '3', cursor: 'abc+/=', exclude_sold_out: '1' });

    const sent = new URLSearchParams(urls[0].split('?')[1]);
    expect(sent.get('q')).toBe('100% C++');
    expect(sent.get('type')).toBe('products');
    expect(sent.get('board_slug')).toBe('free');
    expect(sent.get('sort')).toBe('latest');
    expect(sent.get('page')).toBe('3');
    expect(sent.get('cursor')).toBe('abc+/=');
    expect(sent.get('exclude_sold_out')).toBe('1');
    expect(sent.get('per_page')).toBe('12');
  });
});
