// e2e:allow 주문 완료·신청 상세·비회원 주문 상세의 본문 데이터 받기 실패 갈래 — 실제 엔진 데이터소스 오류 경로(DataSourceManager → 오류 처리기 → ActionDispatcher)로 고정. 서버 오류 응답은 브라우저 시나리오 시드로 세울 수 없어 요청 가로채기 실측으로 확인한다
/**
 * @file shop-order-screens-fetch-failure.test.tsx
 * @description 주문 완료·신청 상세·비회원 주문 상세·비회원 신청 상세 — 본문 데이터 받기가 서버 오류로 실패하면 본문 오류 화면을 세운다
 *
 * 네 화면의 본문 데이터소스에는 401·404 갈래만 있어, 그 밖의 실패(5xx)에서는 오류 안내 없이 제목만 있는 빈 뼈대가 남았다
 * (비회원 주문 상세는 빈 값 위에 신청 버튼까지 보였다). 회원 주문 상세와 같은 수법으로 `default` 갈래를 둔다 —
 * 처음 받기 실패는 본문 오류 화면, 받아 둔 값을 다시 받다가 난 실패(`error.refetch`)는 화면을 그대로 두고 알리기만 한다.
 * 401·404 의 기존 처리(로그인·조회 폼 안내, 없는 신청서 오류 화면)는 그대로다.
 *
 * 레이아웃 테스트 유틸은 데이터소스 오류 처리를 흉내 내지 않으므로, 각 화면의 실제 데이터소스 정의를 실제
 * DataSourceManager 에 넣고 실제 ActionDispatcher(오류 처리기 연결 포함)로 실행한다.
 *
 * @vitest-environment jsdom
 */

import { describe, it, expect, beforeEach, vi, type Mock } from 'vitest';
import { DataSourceManager } from '@core/template-engine/DataSourceManager';
import { ActionDispatcher, type ActionHandler } from '@core/template-engine/ActionDispatcher';
import { ErrorHandlingResolver } from '@core/error/ErrorHandlingResolver';
import { Logger } from '@core/utils/Logger';

import orderComplete from '../../../layouts/shop/order_complete.json';
import claimShow from '../../../layouts/mypage/claims/show.json';
import guestOrderShow from '../../../layouts/shop/guest_order_show.json';
import guestClaimShow from '../../../layouts/shop/guest_claim_show.json';
import memberOrderShow from '../../../layouts/mypage/orders/show.json';

const apiGet = vi.fn();

vi.mock('@core/api/ApiClient', () => ({
  getApiClient: vi.fn(() => ({ get: apiGet, post: vi.fn(), getToken: vi.fn(() => 'token') })),
}));

vi.mock('@core/auth/AuthManager', () => ({
  AuthManager: {
    getInstance: vi.fn(() => ({ isAuthenticated: () => true, login: vi.fn(), logout: vi.fn() })),
  },
}));

type Node = Record<string, any>;

/**
 * 레이아웃에서 본문 데이터소스 정의를 찾는다.
 *
 * @param layout 레이아웃 JSON
 * @param id 데이터소스 id
 * @returns 데이터소스 정의
 */
function source(layout: unknown, id: string): Node {
  return ((layout as Node).data_sources as Node[]).find((s) => s.id === id) as Node;
}

const SCREENS: Array<{ screen: string; name: string; source: Node; route: Record<string, string>; kept: string[] }> = [
  { screen: 'order_complete', name: '주문 완료', source: source(orderComplete, 'orderData'), route: { id: '20260101-0000000001' }, kept: ['401', '404'] },
  { screen: 'claim_show', name: '신청 상세', source: source(claimShow, 'claim'), route: { claim_number: 'RT-20260101-0001' }, kept: ['404'] },
  { screen: 'guest_order_show', name: '비회원 주문 상세', source: source(guestOrderShow, 'order'), route: { order_number: '20260101-0000000001' }, kept: ['401', '404'] },
  { screen: 'guest_claim_show', name: '비회원 신청 상세', source: source(guestClaimShow, 'claim'), route: { claim_number: 'RT-20260101-0001' }, kept: ['401', '404'] },
];

let handlers: Record<string, Mock<ActionHandler>>;
let navigate: Mock;

/**
 * 응답 상태로 실패하는 요청을 흉내 낸다.
 *
 * @param status HTTP 상태
 */
function failWith(status: number): void {
  apiGet.mockRejectedValue(Object.assign(new Error(`Request failed with status code ${status}`), {
    response: { status, data: { success: false, message: '오류' } },
  }));
}

beforeEach(() => {
  ErrorHandlingResolver.resetInstance();
  Logger.getInstance().setDebug(false);
  apiGet.mockReset();

  // 실제 디스패처 — 생성자가 ErrorHandlingResolver 의 실행기를 이 디스패처로 연결한다
  // 이동(navigate)은 엔진이 직접 처리하므로 생성자에 준 이동 함수로 관찰한다
  navigate = vi.fn();
  const dispatcher = new ActionDispatcher({ navigate });
  handlers = {};
  for (const name of ['showErrorPage', 'clearGuestOrderToken']) {
    handlers[name] = vi.fn<ActionHandler>();
    dispatcher.registerHandler(name, handlers[name]);
  }
});

/**
 * 데이터소스를 실제로 실행하고 비동기 오류 처리가 끝날 때까지 흘려보낸다.
 *
 * @param definition 데이터소스 정의
 * @param routeParams 라우트 파라미터
 * @returns 데이터소스 실행 결과
 */
async function run(definition: Node, routeParams: Record<string, string>) {
  const results = await new DataSourceManager().fetchDataSourcesWithResults([definition as any], routeParams, new URLSearchParams());
  for (let i = 0; i < 5; i++) {
    await new Promise((resolve) => setTimeout(resolve, 0));
  }

  return results;
}

describe.each(SCREENS)('$name — 본문 데이터 받기 실패', ({ source: definition, route, kept }) => {
  // @scenario screen=order_complete, failure=first_fetch_server_error
  // @scenario screen=claim_show, failure=first_fetch_server_error
  // @scenario screen=guest_order_show, failure=first_fetch_server_error
  // @scenario screen=guest_claim_show, failure=first_fetch_server_error
  // @effects first_fetch_server_error_shows_body_error_page
  it.each([500, 503])('처음 받기의 %i 는 본문 오류 화면을 1번 세운다', async (status) => {
    failWith(status);

    const results = await run(definition, route);

    expect(results[0]).toMatchObject({ state: 'error', errorCode: status });
    expect(handlers.showErrorPage).toHaveBeenCalledTimes(1);
    expect(handlers.showErrorPage.mock.calls[0][0].params).toEqual({ errorCode: status, target: 'content' });
    expect(navigate).not.toHaveBeenCalled();
  });

  // @scenario screen=order_complete, failure=refetch
  // @scenario screen=claim_show, failure=refetch
  // @scenario screen=guest_order_show, failure=refetch
  // @scenario screen=guest_claim_show, failure=refetch
  // @effects refetch_failure_keeps_screen_and_notifies
  it('다시 받기 실패 갈래는 회원 주문 상세와 같은 정의다 — 화면을 두고 알리기만 한다', () => {
    const fallback = definition.errorHandling?.default;

    expect(fallback.conditions).toEqual(source(memberOrderShow, 'order').errorHandling.default.conditions);
    expect(fallback.conditions[0].if).toBe('{{error.refetch}}');
    expect(fallback.conditions[0].then.handler).toBe('toast');
  });

  // @scenario screen=order_complete, failure=known_status
  // @scenario screen=claim_show, failure=known_status
  // @scenario screen=guest_order_show, failure=known_status
  // @scenario screen=guest_claim_show, failure=known_status
  // @effects known_status_handling_unchanged
  it('401·404 의 기존 처리는 default 로 넘어가지 않는다', async () => {
    expect(Object.keys(definition.errorHandling).filter((key) => key !== 'comment').sort()).toEqual([...kept, 'default'].sort());

    failWith(404);
    await run(definition, route);

    // 404 는 화면마다 자기 갈래(안내 후 이동 / 없는 신청서 오류 화면)로 간다 — default 의 다시 받기 안내·상태 코드 오류 화면은 서지 않는다
    const shown = handlers.showErrorPage.mock.calls.map((call) => call[0].params?.errorCode);
    expect(shown.filter((code) => code !== undefined && code !== 404)).toEqual([]);
    expect(handlers.showErrorPage.mock.calls.length + navigate.mock.calls.length).toBe(1);
  });
});
