/**
 * AuthManager.logout() 이동 경로 테스트
 *
 * 로그아웃 응답이 `data.redirect_url` 을 실으면(외부 인증의 IdP 로그아웃 등) 같은 출처 경로일 때만 그 경로로 가고,
 * 없거나 외부 주소면 지금처럼 로그인 화면으로 간다. 토큰과 상태는 어느 경우든 지운다.
 *
 * @since engine-v1.93.0
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { AuthManager } from '../AuthManager';
import * as ApiClientModule from '../../api/ApiClient';

vi.mock('../../api/ApiClient', () => ({
  getApiClient: vi.fn(),
}));

describe('AuthManager.logout — 로그아웃 뒤 이동', () => {
  let authManager: AuthManager;
  let mockApiClient: any;
  let locationMock: { href: string; pathname: string; search: string };

  beforeEach(async () => {
    AuthManager.resetInstance();
    authManager = AuthManager.getInstance();

    mockApiClient = {
      getToken: vi.fn().mockReturnValue('valid-token'),
      setToken: vi.fn(),
      removeToken: vi.fn(),
      get: vi.fn().mockResolvedValue({ success: true, data: { uuid: 'u-1', name: 'User', email: 'user@example.test' } }),
      post: vi.fn(),
    };
    (ApiClientModule.getApiClient as any).mockReturnValue(mockApiClient);

    locationMock = { href: '', pathname: '/mypage', search: '' };
    Object.defineProperty(window, 'location', { value: locationMock, writable: true });

    await authManager.checkAuth('user');
  });

  afterEach(() => {
    vi.clearAllMocks();
  });

  /**
   * @scenario redirect=none
   * @effects logout_redirect_falls_back_to_login
   */
  it('이동 경로가 없으면 로그인 화면으로 간다', async () => {
    mockApiClient.post.mockResolvedValue({ success: true, data: { redirect_url: null } });

    await authManager.logout();

    expect(locationMock.href).toContain('/login');
    expect(mockApiClient.removeToken).toHaveBeenCalled();
    expect(authManager.isAuthenticated()).toBe(false);
  });

  /**
   * @scenario redirect=same_origin_path
   * @effects logout_redirect_follows_server_path
   */
  it('같은 출처 경로면 그 경로로 간다', async () => {
    mockApiClient.post.mockResolvedValue({ success: true, data: { redirect_url: '/plugins/sirsoft-sso/logout?t=abc' } });

    await authManager.logout();

    expect(locationMock.href).toBe('/plugins/sirsoft-sso/logout?t=abc');
    expect(mockApiClient.removeToken).toHaveBeenCalled();
  });

  /**
   * @scenario redirect=external|protocol_relative
   * @effects logout_external_redirect_ignored
   */
  it('외부 주소는 무시하고 로그인 화면으로 간다', async () => {
    for (const bad of ['https://idp.example/logout', '//idp.example/logout', 'javascript:alert(1)']) {
      await authManager.checkAuth('user');
      locationMock.href = '';
      mockApiClient.post.mockResolvedValue({ success: true, data: { redirect_url: bad } });

      await authManager.logout();

      expect(locationMock.href).toContain('/login');
    }
  });

  /**
   * @scenario response=api_failure
   * @effects logout_redirect_falls_back_to_login
   */
  it('로그아웃 API 가 실패해도 로그인 화면으로 간다', async () => {
    mockApiClient.post.mockRejectedValue(new Error('network'));

    await authManager.logout();

    expect(locationMock.href).toContain('/login');
    expect(mockApiClient.removeToken).toHaveBeenCalled();
  });

  /**
   * 회원 탈퇴처럼 서버가 이미 토큰을 폐기해 로그아웃 API 가 401 인 자리 — 호출한 쪽이 정한 같은 출처 경로로 간다.
   *
   * @scenario redirect=caller_path, response=api_failure
   * @effects logout_redirect_follows_caller_path
   */
  it('호출한 쪽 경로(redirectPath)가 있으면 로그인 화면 대신 그 경로로 간다 — API 가 실패해도', async () => {
    mockApiClient.post.mockRejectedValue(Object.assign(new Error('Unauthenticated'), { status: 401 }));

    await authManager.logout({ redirectPath: '/?withdrawn=1' });

    expect(locationMock.href).toBe('/?withdrawn=1');
    expect(mockApiClient.removeToken).toHaveBeenCalled();
    expect(authManager.isAuthenticated()).toBe(false);
  });

  /**
   * @scenario redirect=caller_path
   * @effects logout_server_redirect_wins_over_caller_path
   */
  it('서버가 경로를 주면 호출한 쪽 경로보다 서버 경로가 먼저다(IdP 로그아웃을 건너뛰지 않는다)', async () => {
    mockApiClient.post.mockResolvedValue({ success: true, data: { redirect_url: '/plugins/sirsoft-sso/logout?t=abc' } });

    await authManager.logout({ redirectPath: '/?withdrawn=1' });

    expect(locationMock.href).toBe('/plugins/sirsoft-sso/logout?t=abc');
  });

  /**
   * @scenario redirect=caller_external
   * @effects logout_external_redirect_ignored
   */
  it('호출한 쪽 경로가 외부 주소면 무시하고 로그인 화면으로 간다', async () => {
    for (const bad of ['https://evil.example/', '//evil.example/x', 'javascript:alert(1)', 'relative/path']) {
      await authManager.checkAuth('user');
      locationMock.href = '';
      mockApiClient.post.mockResolvedValue({ success: true, data: { redirect_url: null } });

      await authManager.logout({ redirectPath: bad });

      expect(locationMock.href).toContain('/login');
    }
  });

  /**
   * 서버가 이미 세션을 끝낸 자리(회원 탈퇴·모든 기기 로그아웃) — 지워진 토큰으로 로그아웃 API 를 다시 부르면 반드시 401 이라
   * 콘솔에 실패 요청만 남는다(N17). `serverLoggedOut` 이면 API 를 부르지 않고 토큰·상태만 지운 뒤 이동한다.
   *
   * @scenario redirect=caller_path, server_state=already_logged_out
   * @effects logout_skips_api_when_server_logged_out
   */
  it('serverLoggedOut 이면 로그아웃 API 를 부르지 않고 토큰·상태를 지운 뒤 호출 경로로 간다', async () => {
    await authManager.logout({ redirectPath: '/login?redirect=%2Fmypage%2Fprofile&reason=logged_out_all', serverLoggedOut: true });

    expect(mockApiClient.post).not.toHaveBeenCalled();
    expect(mockApiClient.removeToken).toHaveBeenCalled();
    expect(authManager.isAuthenticated()).toBe(false);
    expect(locationMock.href).toBe('/login?redirect=%2Fmypage%2Fprofile&reason=logged_out_all');
  });

  /**
   * @scenario redirect=none, server_state=already_logged_out
   * @effects logout_skips_api_when_server_logged_out
   */
  it('serverLoggedOut 이고 경로가 없으면 API 없이 로그인 화면으로 간다', async () => {
    await authManager.logout({ serverLoggedOut: true });

    expect(mockApiClient.post).not.toHaveBeenCalled();
    expect(locationMock.href).toContain('/login');
  });
});
