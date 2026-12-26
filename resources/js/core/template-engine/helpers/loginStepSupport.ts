/**
 * 로그인 화면이 다음 단계(2단계 인증·비밀번호 변경)를 처리하는지 판정한다.
 *
 * 이 단계들이 생기기 전 기본 템플릿을 복사한 로그인 화면은 단계 응답을 「로그인 성공」으로 다룬다 — 사용자도
 * 토큰도 없는데 성공 문구를 띄우고 홈으로 보낸다(공개 #166). 엔진은 화면 동작을 바꾸지 않고 안내만 더하므로,
 * 처리하는 화면에서 안내가 잘못 나오지 않게 판정이 보수적이어야 한다.
 *
 * @since engine-v1.101.0
 */

/** 로그인 응답의 단계 표지 → 안내 문구 키 */
export const LOGIN_STEP_NOTICES = {
  two_factor_required: 'core.compat.login_step_unsupported.two_factor',
  password_change_required: 'core.compat.login_step_unsupported.password_change',
} as const;

/** 로그인 응답의 단계 표지 이름 */
export type LoginStepFlag = keyof typeof LOGIN_STEP_NOTICES;

/** 판정에 쓰는 액션 정의 모양 */
interface LoginActionShape {
  onSuccess?: unknown;
  onError?: unknown;
  resultTo?: unknown;
}

/** 응답을 통째로 넘기는 표현식 — 화면이 다른 자리에서 단계를 가를 수 있다 */
const WHOLE_RESPONSE = /\{\{\s*(?:response|result)\s*\}\}/;

/**
 * 응답에 남은 로그인 단계를 돌려준다.
 *
 * @param response 로그인 액션의 응답(`toLoginResponse` 모양)
 * @returns 단계 표지, 로그인이 끝났으면 null
 */
export function pendingLoginStep(response: Record<string, any> | null | undefined): LoginStepFlag | null {
  if (response?.two_factor_required === true) {
    return 'two_factor_required';
  }

  return response?.password_change_required === true ? 'password_change_required' : null;
}

/**
 * 로그인 액션의 후속 동작이 그 단계를 처리하는지 본다.
 *
 * 후속 동작(`onSuccess`·`onError`)과 그 안의 조건 가지, 명명 액션(`actionRef`)이 가리키는 정의까지 따라가며 단계 표지
 * 이름이 나오는지 찾는다. 주소만 바꾸는 동작(`replaceUrl`)은 세지 않는다. 응답을 통째로 상태에 담거나(`resultTo`, `{{response}}`) 넘기면 처리하는 것으로 본다.
 *
 * @param action 로그인 액션 정의
 * @param step 찾을 단계 표지
 * @param namedActions 레이아웃의 명명 액션 정의
 * @returns 처리하면 true
 */
export function handlesLoginStep(action: LoginActionShape, step: LoginStepFlag, namedActions: Record<string, unknown>): boolean {
  if (action.resultTo) {
    return true;
  }

  const visited = new Set<string>();

  const mentions = (node: unknown): boolean => {
    if (typeof node === 'string') {
      return node.includes(step) || WHOLE_RESPONSE.test(node);
    }
    if (Array.isArray(node)) {
      return node.some(mentions);
    }
    if (node === null || typeof node !== 'object') {
      return false;
    }

    // 주소에서 인계 코드를 지우는 동작은 조건에 단계 이름이 있어도 그 단계를 그리지 않는다 — 코어 호환 처리가 옛 로그인 화면에 넣는다
    if ((node as { handler?: unknown }).handler === 'replaceUrl') {
      return false;
    }

    const ref = (node as { actionRef?: unknown }).actionRef;
    if (typeof ref === 'string' && !visited.has(ref)) {
      visited.add(ref);
      if (mentions(namedActions[ref])) {
        return true;
      }
    }

    return Object.entries(node).some(([key, value]) => key.includes(step) || mentions(value));
  };

  return mentions([action.onSuccess, action.onError]);
}
