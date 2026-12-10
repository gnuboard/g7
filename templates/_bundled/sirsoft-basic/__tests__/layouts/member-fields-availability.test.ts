/**
 * @file member-fields-availability.test.ts
 * @description 가입·정보 수정 화면의 실시간 중복 확인 배선 (코어 7.2.2)
 *
 * 배포 JSON 노드를 그대로 읽어 본다.
 *
 * - 공용 회원 항목 조각: 닉네임·휴대폰 칸만, 잠기지 않았고, 값이 있고(휴대폰은 형식도), 지난 확인과 다를 때만 확인 API 를
 *   선택 인증으로 부른다. 결과는 지금 값이 확인한 값과 같고 제출 오류가 없을 때만 보인다(고치면 사라지고 제출 오류가 우선).
 *   실패는 429 만 문구를 남긴다. 문구는 텍스트로만 그린다.
 * - 가입 폼 이메일 칸: 메일 형식이고 지난 확인과 다를 때만 묻는다.
 * - 소셜 가입 창 이메일 칸(기본 템플릿 사본·플러그인 원본): 결과는 제출 실패 문구가 뜨면 물러난다.
 *
 * 조합과 효과 표식은 그것을 재는 시험마다 단다.
 */

import fs from 'fs';
import path from 'path';
import { describe, expect, it } from 'vitest';
import { actionsOf } from '@core/template-engine/__tests__/utils/layoutShapeUtils';
import { DataBindingEngine } from '@core/template-engine/DataBindingEngine';

import memberFields from '../../layouts/partials/member/_member_fields.json';
import registerForm from '../../layouts/partials/auth/_register_form.json';
import socialModals from '../../extensions/sirsoft-social_login/auth_register_social_modals.json';

type Json = Record<string, any>;

/**
 * 조건에 맞는 첫 노드를 찾는다.
 *
 * @param node 탐색 시작 노드
 * @param match 판정 함수
 * @returns 찾은 노드 또는 null
 */
function find(node: any, match: (n: Json) => boolean): Json | null {
    if (!node || typeof node !== 'object') return null;
    if (!Array.isArray(node) && match(node)) return node;

    for (const child of Object.values(node)) {
        const found = find(child, match);
        if (found) return found;
    }

    return null;
}

/**
 * `{{ ... }}` 식을 평가한다 (테스트 전용 — 식 정본은 레이아웃).
 *
 * @param expression 바인딩 식
 * @param scope 이름 → 값
 * @returns 평가 결과
 */
function evaluate(expression: string, scope: Record<string, unknown>): any {
    // 엔진과 같은 안전 평가기로 잰다 — 정규식 리터럴처럼 엔진이 읽지 못하는 식은 여기서도 깨진다(실측 회귀 2026-11-28).
    const body = expression.replace(/^\{\{/, '').replace(/\}\}$/, '');
    const context = Object.fromEntries(Object.entries(scope).map(([k, v]) => [k === '$computed' ? '_computed' : k, v]));
    if ('_computed' in context) {
        (context as any).$computed = context._computed;
    }

    return new DataBindingEngine().evaluateExpression(body, context as any, { skipCache: true } as any);
}

const input = find(memberFields, (n) => n.name === 'MemberFieldInput');
const blur = actionsOf(input).find((a: Json) => a.event === 'onBlur' || a.type === 'onBlur') as Json;

describe('공용 회원 항목 조각 — 닉네임·휴대폰 실시간 확인', () => {
    /**
     * @scenario case=member_field_blur
     *
     * @effects member_fields_blur_checks_nickname_and_mobile_only
     */
    it('닉네임·휴대폰이고 잠기지 않았고 값이 바뀌었을 때만 선택 인증으로 확인 API 를 부른다', () => {
        expect(blur, '회원 항목 입력에 onBlur 배선이 없습니다.').toBeTruthy();
        const sequence = blur.handler === 'sequence' ? blur : blur.actions?.[0] ?? blur;
        const condition: string = sequence.if ?? sequence.params?.if;
        expect(typeof condition).toBe('string');

        const run = (field: Json, value: string, availability: Json = {}) =>
            evaluate(condition, { field, $event: { target: { value } }, _local: { memberFieldAvailability: availability } });

        expect(run({ key: 'nickname' }, '홍길동')).toBe(true);
        expect(run({ key: 'mobile' }, '010-1234-5678')).toBe(true);
        expect(run({ key: 'name' }, '홍길동')).toBe(false);
        expect(run({ key: 'nickname', readonly: true }, '홍길동')).toBe(false);
        expect(run({ key: 'nickname' }, '   ')).toBe(false);
        expect(run({ key: 'mobile' }, '010-abc')).toBe(false);
        expect(run({ key: 'nickname' }, '홍길동', { nickname: { value: '홍길동' } }), '같은 값은 다시 묻지 않습니다.').toBe(false);

        const call = find(sequence, (n) => n.handler === 'apiCall');
        expect(call!.target).toBe('/api/auth/availability');
        expect(call!.auth_mode ?? call!.params?.auth_mode).toBe('optional');
        expect(call!.params.body).toEqual({ field: '{{field.key}}', value: '{{$event.target.value}}' });
    });

    /**
     * @scenario case=member_field_message
     *
     * @effects member_fields_availability_message_tracks_current_value
     */
    it('결과는 지금 값이 확인한 값과 같고 제출 오류가 없을 때만 보이고, 실패는 429 만 문구를 남긴다', () => {
        const message = find(memberFields, (n) => n.id === 'mf_availability_{{field.key}}');
        expect(message).not.toBeNull();
        expect(message!.props.role).toBe('status');
        expect(message!.props['aria-live']).toBe('polite');
        expect(message!.text).toBe("{{$computed.memberFieldCtx?.availability?.[field.key]?.message ?? ''}}");

        const shown = (values: Json, availability: Json, errors: Json = {}) =>
            evaluate(message!.if, { field: { key: 'nickname', name: 'nickname' }, $computed: { memberFieldCtx: { values, availability, errors } } });
        const result = { nickname: { value: '홍길동', available: false, message: '이미 사용 중인 닉네임입니다.' } };

        expect(shown({ nickname: '홍길동' }, result)).toBe(true);
        expect(shown({ nickname: '홍길' }, result), '고친 값에는 지난 결과가 보이면 안 됩니다.').toBe(false);
        expect(shown({ nickname: '홍길동' }, result, { nickname: ['제출 오류'] }), '제출 오류가 우선합니다.').toBe(false);
        expect(shown({ nickname: '홍길동' }, { nickname: { value: '홍길동', message: '' } })).toBe(false);

        const call = find(blur, (n) => n.handler === 'apiCall');
        const failState = call!.onError.params.memberFieldAvailability as string;
        const fail = (status: number) =>
            evaluate(failState, { field: { key: 'nickname' }, $event: { target: { value: 'x' } }, _local: { memberFieldAvailability: {} }, error: { status, message: '요청이 너무 잦습니다.' } });
        expect(fail(429).nickname.message).toBe('요청이 너무 잦습니다.');
        expect(fail(500).nickname.message).toBe('');
    });
});

describe('가입 폼 이메일 칸', () => {
    /**
     * @scenario case=register_email
     *
     * @effects register_email_blur_checks_availability
     */
    it('메일 형식이고 지난 확인과 다를 때만 확인 API 를 부르고, 지금 값일 때만 결과를 보인다', () => {
        const email = find(registerForm, (n) => n.name === 'Input' && n.props?.name === 'email');
        const onBlur = actionsOf(email).find((a: Json) => a.event === 'onBlur' || a.type === 'onBlur') as Json;
        const sequence = onBlur.handler === 'sequence' ? onBlur : onBlur.actions?.[0] ?? onBlur;
        const condition: string = sequence.if ?? sequence.params?.if;

        const run = (value: string, last: string | null = null) =>
            evaluate(condition, { $event: { target: { value } }, _local: { registerEmailAvailability: last === null ? undefined : { value: last } } });
        expect(run('a@example.com')).toBe(true);
        expect(run('not-mail')).toBe(false);
        expect(run('')).toBe(false);
        expect(run('a@example.com', 'a@example.com')).toBe(false);

        const call = find(sequence, (n) => n.handler === 'apiCall');
        expect(call!.target).toBe('/api/auth/availability');
        expect(call!.params.body).toEqual({ field: 'email', value: '{{$event.target.value}}' });

        const message = find(registerForm, (n) => n.id === 'register_email_availability');
        const shown = (current: string, errors?: Json) =>
            evaluate(message!.if, { _local: { registerForm: { email: current }, registerEmailAvailability: { value: 'a@x.mailinator.com', message: '가입에 쓸 수 없습니다.' }, errors } });
        expect(shown('a@x.mailinator.com')).toBe(true);
        expect(shown('b@example.com')).toBe(false);
        expect(shown('a@x.mailinator.com', { email: ['제출 오류'] })).toBe(false);
    });
});

describe('소셜 가입 창 이메일 칸', () => {
    /**
     * @scenario case=social_email_message
     *
     * @effects social_email_availability_message_yields_to_submit_error
     */
    it.each([
        ['기본 템플릿 사본', socialModals],
        ['플러그인 원본', JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../../../plugins/_bundled/sirsoft-social_login/resources/extensions/auth_register_social_modals.json'), 'utf8'))],
    ])('%s — 확인 결과는 지금 값이 확인한 값과 같고 제출 실패 문구가 없을 때만 보인다', (_label, layout) => {
        const message = find(layout, (n) => n.id === 'social_signup_email_availability');
        expect(message, '소셜 가입 창에 이메일 확인 결과 노드가 없습니다.').not.toBeNull();
        expect(message!.props.role).toBe('status');

        const shown = (current: string, signupError: string | null = null) =>
            evaluate(message!.if, {
                _global: {
                    socialLoginForm: { email: current },
                    socialLoginEmailAvailability: { value: 'a@example.com', available: true, message: '사용할 수 있는 이메일입니다.' },
                    socialLoginSignupError: signupError,
                },
            });

        expect(shown('a@example.com')).toBe(true);
        expect(shown('b@example.com'), '고친 값에는 지난 결과가 보이면 안 됩니다.').toBe(false);
        expect(shown('a@example.com', '이미 가입된 이메일입니다.'), '제출 실패 문구가 우선합니다.').toBe(false);
    });
});
