/** @vitest-environment jsdom */
/**
 * @file unsubscribe-layout.test.tsx
 * @description 광고 메일 수신거부 확인 화면(/unsubscribe) — 4상태, 요청 중 잠금, 429 토스트
 *
 * 메일 본문 링크를 여는 것만으로는 철회하지 않는다(메일 보안 스캐너가 링크를 미리 열어도 상태가 바뀌지 않게).
 * [수신거부] 버튼을 눌러야 마케팅 플러그인 API 를 부르고, 응답으로 done / already / invalid 를 가른다.
 * 429 는 다시 시도할 수 있으므로 confirm 을 유지하고 토스트만 띄운다.
 *
 * 검증 방식: 실제 굽힌 `layouts/auth/unsubscribe.json` 을 그대로 렌더한다 — 조건식을 테스트에 복사하지 않는다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/unsubscribe-layout.yaml
 */

import React from 'react';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';
import {
  createLayoutTest,
  createMockComponentRegistryWithBasics,
  screen,
  waitFor,
  fireEvent,
} from '@core/template-engine/__tests__/utils/layoutTestUtils';

import layout from '../../layouts/auth/unsubscribe.json';

const routes = JSON.parse(readFileSync(resolve(__dirname, '../../routes.json'), 'utf8'));

const VALID_QUERY = {
  u: '11111111-2222-4333-8444-555555555555',
  c: 'email_subscription',
  sig: 'a'.repeat(64),
};

const TRANSLATIONS = {
  user: { base_layout_title: 'SITE-FALLBACK' },
  auth: {
    unsubscribe: {
      page_title: 'PAGE',
      title: 'TITLE',
      confirm_body: 'CONFIRM {{site}}',
      submit: 'SUBMIT',
      done_title: 'DONE',
      done_body: 'DONE-BODY',
      already_title: 'ALREADY',
      invalid_title: 'INVALID',
      to_mypage: 'MYPAGE',
      to_home: 'HOME',
      too_many_requests: 'TOO-MANY',
    },
  },
};

let active: ReturnType<typeof createLayoutTest> | undefined;
afterEach(() => {
  active?.cleanup();
  active = undefined;
});

/**
 * 수신거부 화면을 렌더합니다.
 *
 * @param query 주소 쿼리
 * @return 렌더 결과와 테스트 도구
 */
async function renderScreen(query: Record<string, string>) {
  const registry = createMockComponentRegistryWithBasics();
  registry.register('basic', 'Icon', ({ name }: any) => React.createElement('i', { 'data-icon': name }));

  active = createLayoutTest(layout as any, {
    componentRegistry: registry,
    translations: TRANSLATIONS,
    queryParams: query,
    initialState: { _global: { settings: { general: { site_name: 'ShopX' } } } },
  } as any);
  const rendered = await active.render();

  return { ...rendered, test: active };
}

/**
 * 수신거부 API 로 나간 요청 목록을 반환합니다 (모의 fetch 의 호출 기록).
 *
 * @return fetch 호출 인자 목록
 */
function unsubscribeCalls(): any[] {
  const spy = globalThis.fetch as any;

  return (spy?.mock?.calls ?? []).filter((c: any[]) => String(c[0]).includes('/api/plugins/sirsoft-marketing/unsubscribe'));
}

describe('수신거부 확인 화면 라우트', () => {
  /**
   * @scenario case=route
   * @effects unsubscribe_route_requires_marketing_plugin
   */
  it('/unsubscribe 는 비로그인으로 열리고 마케팅 플러그인이 켜져 있을 때만 실린다', () => {
    const route = (routes.routes as any[]).find((r) => r.path === '/unsubscribe');

    expect(route?.layout).toBe('auth/unsubscribe');
    expect(route?.auth_required).toBe(false);
    expect(route?.requires).toEqual({ plugins: ['sirsoft-marketing'] });
    expect(route?.meta?.title).toBe('$t:auth.unsubscribe.page_title');
    expect((layout as any).meta?.seo?.enabled).toBe(false);
    expect((layout as any).extends).toBe('_user_base');
  });
});

describe('수신거부 확인 화면 4상태', () => {
  /**
   * @scenario case=confirm
   * @effects unsubscribe_open_does_not_revoke
   */
  it('유효한 주소로 열면 confirm — 사이트 이름과 활성 버튼, 쓰기 요청 0', async () => {
    await renderScreen(VALID_QUERY);

    expect(screen.getByTestId('unsubscribe-state-confirm')).toBeTruthy();
    expect(screen.getByText('CONFIRM ShopX')).toBeTruthy();
    expect((screen.getByTestId('unsubscribe-submit') as HTMLButtonElement).disabled).toBe(false);
    expect(unsubscribeCalls()).toHaveLength(0);
  });

  /**
   * @scenario case=missing_query
   * @effects unsubscribe_invalid_without_request
   */
  it.each([
    [{}],
    [{ u: VALID_QUERY.u, c: VALID_QUERY.c }],
    [{ c: VALID_QUERY.c, sig: VALID_QUERY.sig }],
  ])('쿼리가 빠지면 요청 없이 invalid (%j)', async (query) => {
    await renderScreen(query as Record<string, string>);

    expect(screen.getByTestId('unsubscribe-state-invalid')).toBeTruthy();
    expect(screen.queryByTestId('unsubscribe-submit')).toBeNull();
    expect(screen.getByTestId('unsubscribe-home-link').getAttribute('href')).toBe('/');
    expect(unsubscribeCalls()).toHaveLength(0);
  });

  /**
   * @scenario case=done
   * @effects unsubscribe_submit_posts_query_values
   */
  it('[수신거부] → already:false 면 done, 본문에 쿼리 값 u, c, sig 를 싣는다', async () => {
    const { test } = await renderScreen(VALID_QUERY);
    test.mockApi('sirsoft_marketing', { response: { already: false } });

    fireEvent.click(screen.getByTestId('unsubscribe-submit'));

    await waitFor(() => expect(screen.getByTestId('unsubscribe-state-done')).toBeTruthy());
    expect(screen.getByTestId('unsubscribe-mypage-link').getAttribute('href')).toBe('/mypage/profile/edit');

    const calls = unsubscribeCalls();
    expect(calls).toHaveLength(1);
    expect(String(calls[0][1]?.method).toUpperCase()).toBe('POST');
    expect(JSON.parse(String(calls[0][1]?.body))).toMatchObject(VALID_QUERY);
  });

  /**
   * @scenario case=already
   * @effects unsubscribe_submit_posts_query_values
   */
  it('already:true 면 already 상태', async () => {
    const { test } = await renderScreen(VALID_QUERY);
    test.mockApi('sirsoft_marketing', { response: { already: true } });

    fireEvent.click(screen.getByTestId('unsubscribe-submit'));

    await waitFor(() => expect(screen.getByTestId('unsubscribe-state-already')).toBeTruthy());
    expect(screen.queryByTestId('unsubscribe-state-done')).toBeNull();
  });

  /**
   * @scenario case=invalid
   * @effects unsubscribe_invalid_on_forbidden
   */
  it.each([403, 422])('%i 응답이면 invalid', async (status) => {
    const { test } = await renderScreen(VALID_QUERY);
    test.mockApiError('sirsoft_marketing', status, 'invalid link');

    fireEvent.click(screen.getByTestId('unsubscribe-submit'));

    await waitFor(() => expect(screen.getByTestId('unsubscribe-state-invalid')).toBeTruthy());
    expect(test.getToasts()).toHaveLength(0);
  });

  /**
   * @scenario case=rate_limited
   * @effects unsubscribe_rate_limit_toast_keeps_confirm
   */
  it('429 면 confirm 을 유지하고 토스트만 띄운다 — 버튼은 다시 누를 수 있다', async () => {
    const { test } = await renderScreen(VALID_QUERY);
    test.mockApiError('sirsoft_marketing', 429, 'Too Many Attempts.');

    fireEvent.click(screen.getByTestId('unsubscribe-submit'));

    await waitFor(() => expect(test.getToasts().some((t) => t.type === 'warning' && t.message === '$t:auth.unsubscribe.too_many_requests')).toBe(true));
    expect(screen.getByTestId('unsubscribe-state-confirm')).toBeTruthy();
    expect((screen.getByTestId('unsubscribe-submit') as HTMLButtonElement).disabled).toBe(false);
  });

  /**
   * @scenario case=submitting
   * @effects unsubscribe_button_locked_while_submitting
   */
  it('요청 중에는 버튼이 잠긴다', async () => {
    const { test } = await renderScreen(VALID_QUERY);
    test.mockApi('sirsoft_marketing', { response: { already: false }, delay: 200 });

    fireEvent.click(screen.getByTestId('unsubscribe-submit'));

    await waitFor(() => expect((screen.getByTestId('unsubscribe-submit') as HTMLButtonElement).disabled).toBe(true));
    await waitFor(() => expect(screen.getByTestId('unsubscribe-state-done')).toBeTruthy());
    expect(unsubscribeCalls()).toHaveLength(1);
  });
});
