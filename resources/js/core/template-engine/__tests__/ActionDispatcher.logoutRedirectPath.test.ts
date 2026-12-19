/**
 * logout 동작의 `params.redirectPath` 전달 테스트 — 회원 탈퇴 뒤 홈으로 보내고 홈에서 완료 안내
 *
 * 레이아웃이 `<logout redirectPath="…"/>` 로 적은 경로를 `AuthManager.logout({ redirectPath })` 로 넘긴다.
 * 인자가 없으면 종전처럼 옵션 없이 부른다(로그인 화면으로 가는 기본 동작).
 * 경로 검증(같은 출처만)과 우선순위(서버 경로 > 호출 경로 > 로그인 화면)는 AuthManager 가 맡는다 — AuthManager.logout.test.ts.
 *
 * @since engine-v1.102.0
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { ActionDispatcher } from '../ActionDispatcher';
import { Logger } from '../../utils/Logger';

const logoutMock = vi.fn(async (_options?: { redirectPath?: string; serverLoggedOut?: boolean }) => {});

vi.mock('../../auth/AuthManager', () => ({
  AuthManager: {
    getInstance: vi.fn(() => ({
      login: vi.fn(),
      logout: logoutMock,
    })),
  },
}));

vi.mock('../../api/ApiClient', () => ({
  getApiClient: vi.fn(() => ({
    getToken: vi.fn(),
  })),
}));

describe('logout redirectPath (engine-v1.102.0)', () => {
  let dispatcher: ActionDispatcher;

  beforeEach(() => {
    dispatcher = new ActionDispatcher({ navigate: vi.fn() });
    Logger.getInstance().setDebug(false);
  });

  afterEach(() => {
    vi.clearAllMocks();
  });

  /**
   * @scenario redirect=caller_path
   * @effects logout_redirect_follows_caller_path
   */
  it('redirectPath 를 AuthManager.logout 에 넘긴다', async () => {
    await dispatcher.dispatchAction({ type: 'click', handler: 'logout', params: { redirectPath: '/?withdrawn=1' } } as any);

    expect(logoutMock).toHaveBeenCalledTimes(1);
    expect(logoutMock.mock.calls[0][0]).toEqual({ redirectPath: '/?withdrawn=1' });
  });

  /**
   * @scenario redirect=none
   * @effects logout_redirect_falls_back_to_login
   */
  it('redirectPath 가 없으면 경로 없이 부른다(종전 동작)', async () => {
    await dispatcher.dispatchAction({ type: 'click', handler: 'logout' } as any);

    expect(logoutMock).toHaveBeenCalledTimes(1);
    expect(logoutMock.mock.calls[0][0]?.redirectPath).toBeUndefined();
  });

  /**
   * @scenario redirect=caller_path, server_state=already_logged_out
   * @effects logout_skips_api_when_server_logged_out
   */
  it('serverLoggedOut 을 redirectPath 와 함께 넘긴다', async () => {
    await dispatcher.dispatchAction({ type: 'click', handler: 'logout', params: { redirectPath: '/login?reason=logged_out_all', serverLoggedOut: true } } as any);

    expect(logoutMock.mock.calls[0][0]).toEqual({ redirectPath: '/login?reason=logged_out_all', serverLoggedOut: true });
  });
});
