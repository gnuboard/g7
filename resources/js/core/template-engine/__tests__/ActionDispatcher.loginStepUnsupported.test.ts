/**
 * ActionDispatcher — 로그인 화면이 다음 단계(2단계 인증·비밀번호 변경)를 모를 때의 안내
 *
 * 선언이 생기기 전 기본 템플릿을 복사한 로그인 화면은 `two_factor_required`·`password_change_required` 응답을
 * 처리하지 않는다. 종전에는 토큰도 사용자도 없이 「로그인되었습니다」를 띄우고 홈으로 보내, 회원도 운영자도
 * 왜 로그인이 안 되는지 알 수 없었다(공개 #166). 엔진은 화면 동작을 바꾸지 않고 안내만 더한다.
 *
 * @scenario-manifest tests/scenarios/engine-login-step-unsupported.yaml
 * @since engine-v1.101.0
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ActionDispatcher, ActionDefinition } from '../ActionDispatcher';
import { Logger } from '../../utils/Logger';
import { handlesLoginStep } from '../helpers/loginStepSupport';

const mockLogin = vi.fn();
const mockHandoff = vi.fn();
const mockTwoFactor = vi.fn();

vi.mock('../../auth/AuthManager', () => ({
  AuthManager: {
    getInstance: vi.fn(() => ({
      login: mockLogin,
      loginWithHandoff: mockHandoff,
      completeTwoFactorSession: mockTwoFactor,
      logout: vi.fn().mockResolvedValue(undefined),
    })),
  },
}));

vi.mock('../../api/ApiClient', () => ({
  getApiClient: vi.fn(() => ({ getToken: vi.fn() })),
}));

const TWO_FACTOR = {
  status: 'two_factor_required',
  challenge: { challengeId: 'c-1', providerId: 'g7:core.mail', expiresAt: null },
};
const PASSWORD_CHANGE = {
  status: 'password_change_required',
  challenge: { challengeId: 'p-1', reason: 'admin_assigned', canPostpone: false, postponeDays: null, expiredAt: null, expiresAt: null },
};
const AUTHENTICATED = { status: 'authenticated', user: { id: 1, uuid: 'u-1' } };

/** 1.0.0 기본 템플릿 로그인 화면의 후속 동작 — 단계 응답을 모른다 */
const LEGACY_SUCCESS = [
  { handler: 'setState', params: { target: 'global', currentUser: '{{response.user}}' } },
  { handler: 'toast', params: { type: 'success', message: '로그인되었습니다.' } },
];

const UNSUPPORTED_TWO_FACTOR = '$t:core.compat.login_step_unsupported.two_factor';
const UNSUPPORTED_PASSWORD = '$t:core.compat.login_step_unsupported.password_change';

describe('ActionDispatcher - 로그인 단계 미지원 안내', () => {
  let dispatcher: ActionDispatcher;
  let globalState: Record<string, any>;

  beforeEach(() => {
    [mockLogin, mockHandoff, mockTwoFactor].forEach((mock) => mock.mockReset());
    globalState = {};
    (window as any).G7Core = { state: { get: () => globalState } };
    dispatcher = new ActionDispatcher({ navigate: vi.fn() });
    dispatcher.setGlobalStateUpdater((updates: Record<string, any>) => {
      globalState = { ...globalState, ...updates };
    });
    Logger.getInstance().setDebug(false);
  });

  afterEach(() => {
    delete (window as any).G7Core;
    vi.restoreAllMocks();
  });

  /**
   * 로그인 계열 액션을 실행하고 쌓인 토스트를 돌려준다.
   *
   * @param action 실행할 액션
   * @returns `종류:문구` 목록
   */
  async function toastsAfter(action: ActionDefinition): Promise<string[]> {
    const result = await dispatcher.dispatchAction(action, { state: {}, data: {} } as any);
    expect(result.success).toBe(true);

    return (globalState.toasts ?? []).map((toast: any) => `${toast.type}:${toast.message}`);
  }

  /**
   * 로그인 액션 정의를 만든다.
   *
   * @param overrides 덮어쓸 값
   * @returns 액션 정의
   */
  const login = (overrides: Partial<ActionDefinition> = {}): ActionDefinition => ({
    type: 'click',
    handler: 'login',
    target: 'user',
    params: { body: { email: 'a@example.test', password: 'secret' } },
    onSuccess: LEGACY_SUCCESS as any,
    ...overrides,
  });

  /**
   * @scenario case=two_factor_legacy_login
   * @effects unsupported_login_step_toast, login_follow_up_actions_unchanged
   */
  it('2단계 인증을 모르는 로그인 화면이면 안내를 먼저 띄우고, 후속 동작은 그대로 실행한다', async () => {
    mockLogin.mockResolvedValue(TWO_FACTOR);

    expect(await toastsAfter(login())).toEqual([`warning:${UNSUPPORTED_TWO_FACTOR}`, 'success:로그인되었습니다.']);
    expect(globalState).toHaveProperty('currentUser');
  });

  /**
   * @scenario case=password_change_legacy_login
   * @effects unsupported_login_step_toast
   */
  it('비밀번호 변경 단계를 모르는 로그인 화면이면 그 단계의 안내를 띄운다', async () => {
    mockLogin.mockResolvedValue(PASSWORD_CHANGE);

    expect(await toastsAfter(login())).toEqual([`warning:${UNSUPPORTED_PASSWORD}`, 'success:로그인되었습니다.']);
  });

  /**
   * @scenario case=two_factor_legacy_login_handoff
   * @effects unsupported_login_step_toast
   */
  it.each([
    [TWO_FACTOR, UNSUPPORTED_TWO_FACTOR],
    [PASSWORD_CHANGE, UNSUPPORTED_PASSWORD],
  ])('로그인 인계(loginHandoff)도 같은 안내를 띄운다', async (response, message) => {
    mockHandoff.mockResolvedValue(response);

    expect(await toastsAfter(login({ handler: 'loginHandoff', params: { body: { code: 'h-1' } } }))).toEqual([
      `warning:${message}`,
      'success:로그인되었습니다.',
    ]);
  });

  /**
   * 코어 호환 처리(`LegacyContractShim`)가 옛 로그인 화면에 넣는 모양 — 맨 앞 주소 정리의 조건에 단계 이름이 들어 있다.
   *
   * @scenario case=two_factor_legacy_login_handoff
   * @effects unsupported_login_step_toast
   */
  it.each([
    [TWO_FACTOR, UNSUPPORTED_TWO_FACTOR],
    [PASSWORD_CHANGE, UNSUPPORTED_PASSWORD],
  ])('코어가 채운 로그인 인계의 주소 정리 조건은 단계 처리로 보지 않는다', async (response, message) => {
    mockHandoff.mockResolvedValue(response);
    const stripUrl = {
      handler: 'replaceUrl',
      if: '{{response.two_factor_required || response.password_change_required}}',
      params: { path: '/login', query: { redirect: '{{query.redirect || undefined}}' } },
    };

    expect(await toastsAfter(login({
      handler: 'loginHandoff',
      params: { body: { code: 'h-1' } },
      onSuccess: [stripUrl, ...LEGACY_SUCCESS] as any,
    }))).toEqual([`warning:${message}`, 'success:로그인되었습니다.']);
  });

  /**
   * @scenario case=password_change_legacy_login_two_factor
   * @effects unsupported_login_step_toast
   */
  it('2단계 인증은 알지만 비밀번호 변경은 모르는 화면(7.0.x 후반)도 인증번호 확인 뒤 안내를 띄운다', async () => {
    mockTwoFactor.mockResolvedValue(PASSWORD_CHANGE);

    expect(await toastsAfter(login({ handler: 'loginTwoFactor', params: { body: { challenge_id: 'c-1', code: '123456' } } }))).toEqual([
      `warning:${UNSUPPORTED_PASSWORD}`,
      'success:로그인되었습니다.',
    ]);
  });

  /**
   * @scenario case=two_factor_handled_login
   * @effects handled_login_step_has_no_toast
   */
  it('단계를 처리하는 화면에서는 안내가 없다 — 인라인 조건·conditions 가지·명명 액션(번들 로그인 화면)', async () => {
    const branch = [
      { handler: 'setState', if: '{{response.two_factor_required}}', params: { target: 'global', twoFactor: { required: true } } },
      { handler: 'setState', if: '{{response.password_change_required}}', params: { target: 'global', passwordChange: { required: true } } },
    ];
    dispatcher.setNamedActions({
      applyLoginResult: { type: 'click', handler: 'sequence', actions: [{ actionRef: 'applyInner' }] as any },
      applyInner: { type: 'click', handler: 'sequence', actions: branch as any },
    });
    const screens: ActionDefinition['onSuccess'][] = [
      branch as any,
      {
        handler: 'conditions',
        conditions: [
          { if: '{{response.two_factor_required}}', then: branch[0] },
          { if: '{{response.password_change_required}}', then: branch[1] },
        ],
      } as any,
      { actionRef: 'applyLoginResult' } as any,
    ];

    for (const onSuccess of screens) {
      for (const response of [TWO_FACTOR, PASSWORD_CHANGE]) {
        mockLogin.mockResolvedValue(response);
        globalState = {};
        expect(await toastsAfter(login({ onSuccess }))).toEqual([]);
      }
    }
  });

  /**
   * @scenario case=two_factor_forwards_response_login
   * @effects handled_login_step_has_no_toast
   */
  it('응답을 통째로 상태에 담는 화면(다른 자리에서 가를 수 있음)에는 안내를 띄우지 않는다', async () => {
    mockLogin.mockResolvedValue(TWO_FACTOR);
    const stored = [{ handler: 'setState', params: { target: 'global', loginResult: '{{response}}' } }];

    expect(await toastsAfter(login({ onSuccess: stored as any }))).toEqual([]);
    expect(await toastsAfter(login({ onSuccess: undefined, resultTo: { target: '_global', key: 'loginResult' } as any }))).toEqual([]);
  });

  /**
   * @scenario case=authenticated_legacy_login
   * @effects handled_login_step_has_no_toast
   */
  it('로그인이 끝난 응답이면 옛 화면에서도 안내가 없고, 서로 부르는 명명 액션에서도 멈추지 않는다', async () => {
    mockLogin.mockResolvedValue(AUTHENTICATED);
    expect(await toastsAfter(login())).toEqual(['success:로그인되었습니다.']);

    globalState = {};
    mockLogin.mockResolvedValue(TWO_FACTOR);
    dispatcher.setNamedActions({
      loopA: { type: 'click', handler: 'setState', params: { target: 'global', a: 1 }, onError: { actionRef: 'loopB' } as any },
      loopB: { type: 'click', handler: 'setState', params: { target: 'global', b: 1 }, onError: { actionRef: 'loopA' } as any },
    });
    expect(await toastsAfter(login({ onSuccess: { actionRef: 'loopA' } as any }))).toEqual([`warning:${UNSUPPORTED_TWO_FACTOR}`]);
  });

  /**
   * @scenario case=two_factor_handled_login
   * @effects bundled_login_screens_have_no_toast
   */
  it.each([
    ['sirsoft-basic', ['auth/login', 'partials/auth/_login_form']],
    ['sirsoft-admin_basic', ['admin_login']],
  ])('번들 %s 로그인 레이아웃은 두 단계를 모두 처리하는 것으로 판정된다', (template, files) => {
    const layouts = files.map((file) => JSON.parse(readFileSync(resolve(process.cwd(), `templates/_bundled/${template}/layouts/${file}.json`), 'utf8')));
    const namedActions = Object.assign({}, ...layouts.map((layout) => layout.named_actions ?? {}));
    const actions: any[] = [];
    const collect = (node: any): void => {
      if (node === null || typeof node !== 'object') return;
      if (['login', 'loginHandoff'].includes(node.handler)) actions.push(node);
      Object.values(node).forEach(collect);
    };
    layouts.forEach(collect);

    expect(actions.length).toBeGreaterThan(0);
    for (const action of actions) {
      expect(handlesLoginStep(action, 'two_factor_required', namedActions)).toBe(true);
      expect(handlesLoginStep(action, 'password_change_required', namedActions)).toBe(true);
    }
  });
});
