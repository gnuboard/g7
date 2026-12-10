/**
 * 보안 설정 탭 — 회원가입 카드·접근 차단 IP 칸·휴대폰 중복 금지 칸 계약 테스트 (7.2.2)
 *
 * @description
 * 배포 JSON 노드를 그대로 읽어 세 화면 조각이 서버 계약과 같은 키를 가리키는지 본다.
 *
 * - 회원가입 카드: 「가입 시 추가로 줄 역할」 선택 목록은 첫 옵션이 「없음」(빈 값)이고 나머지는 서버 `_meta.registration_role_options`
 *   그대로다(역할 목록 API 를 따로 부르지 않는다). 고른 역할을 쓸 수 없으면(`usable=false`) 경고가 뜬다. 금지 도메인 태그 입력과
 *   확인 제한 숫자 칸은 설정 키·`_meta.limits` 한계값 키가 서버(config/core.php)와 같아야 한다. 모든 칸은 읽기 전용이면 잠긴다.
 * - IP 접근 제한 카드: 접근 차단 IP 태그 입력은 마스터 토글을 따라 흐리게 잠기고, 차단 우선·형식 안내가 붙고, 오류는
 *   `security.blocked_ips*` 로 모아 보인다.
 * - 회원 항목 편집 창: 코어 항목 가운데 휴대폰만 중복 금지 칸이 열리고, 저장 본문에 `constraints.unique` 하나만 싣는다.
 *
 * 조합과 효과 표식은 그것을 재는 시험마다 단다.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

import tabSecurity from '../../layouts/partials/admin_settings/_tab_security.json';
import ipCard from '../../layouts/partials/admin_settings/_tab_security_ip_restriction.json';
import fieldModal from '../../layouts/partials/admin_settings/_modal_member_field_form.json';
import adminKo from '../../lang/partial/ko/admin.json';
import adminEn from '../../lang/partial/en/admin.json';

type Json = Record<string, any>;

/**
 * 저장소 루트를 위로 훑어 찾는다.
 *
 * @returns 저장소 루트 절대경로
 */
function repositoryRoot(): string {
    let current = path.dirname(fileURLToPath(import.meta.url));

    for (let depth = 0; depth < 10; depth++) {
        if (fs.existsSync(path.join(current, 'config/core.php'))) {
            return current;
        }
        current = path.dirname(current);
    }

    throw new Error('config/core.php 를 가진 저장소 루트를 찾지 못했습니다.');
}

const configSource = fs.readFileSync(path.join(repositoryRoot(), 'config/core.php'), 'utf-8');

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
 * id(data-ref)로 노드를 찾는다.
 *
 * @param root 레이아웃
 * @param id 찾을 id
 * @returns 노드
 */
function byId(root: any, id: string): Json {
    const node = find(root, (n) => n.id === id);
    expect(node, `노드 ${id} 를 찾지 못했습니다.`).not.toBeNull();

    return node!;
}

/**
 * 점 경로로 문구를 꺼낸다.
 *
 * @param lang 문구 묶음
 * @param key 점 경로
 * @returns 문구 또는 undefined
 */
function langAt(lang: Json, key: string): unknown {
    return key.split('.').reduce<any>((acc, part) => (acc == null ? undefined : acc[part]), lang);
}

/**
 * `{{ ... }}` 식을 평가한다 (테스트 전용 — 식 정본은 레이아웃).
 *
 * @param expression 바인딩 식
 * @param scope 이름 → 값
 * @returns 평가 결과
 */
function evaluate(expression: string, scope: Record<string, unknown>): any {
    const body = expression.replace(/^\{\{/, '').replace(/\}\}$/, '');
    // eslint-disable-next-line no-new-func
    return new Function(...Object.keys(scope), `return (${body});`)(...Object.values(scope));
}

describe('회원가입 카드 (가입 추가 역할·금지 도메인·확인 제한)', () => {
    const card = byId(tabSecurity, 'card_registration');

    /**
     * @scenario extra_role=none|usable|unusable
     *
     * @effects registration_card_lists_server_role_candidates
     */
    it('추가 역할 선택은 「없음」 + 서버 후보 그대로이고, 쓸 수 없으면 경고를 띄운다', () => {
        const select = find(card, (n) => n.name === 'Select' && n.props?.name === 'security.registration_extra_role');
        expect(select).not.toBeNull();
        expect(select!.props.disabled).toBe('{{_computed.isReadOnly}}');

        const options = evaluate(select!.props.options, {
            _local: { form: { _meta: { registration_role_options: [{ identifier: 'i935-member', name: 'i935 정회원' }] } } },
            $t: (key: string) => key,
        });
        expect(options).toEqual([
            { value: '', label: 'admin.settings.security.registration.extra_role_none' },
            { value: 'i935-member', label: 'i935 정회원' },
        ]);
        expect(evaluate(select!.props.options, { _local: {}, $t: (k: string) => k })).toHaveLength(1);

        const warning = byId(card, 'registration_extra_role_unusable');
        expect(evaluate(warning.if, { _local: { form: { _meta: { registration_extra_role_status: { usable: false } } } } })).toBe(true);
        expect(evaluate(warning.if, { _local: { form: { _meta: { registration_extra_role_status: { usable: true } } } } })).toBe(false);
        expect(evaluate(warning.if, { _local: {} })).toBe(false);
    });

    /**
     * @effects registration_card_binds_domains_and_check_limit
     */
    it('금지 도메인 태그 입력과 확인 제한 칸이 서버 키·한계값 키를 가리키고 읽기 전용이면 잠긴다', () => {
        const tags = find(card, (n) => n.name === 'TagInput' && n.props?.name === 'security.registration_blocked_email_domains');
        expect(tags).not.toBeNull();
        expect(tags!.props.disabled).toBe('{{_computed.isReadOnly}}');

        const error = find(byId(card, 'field_registration_blocked_email_domains'), (n) => n.props?.className === 'form-error');
        expect(error!.if).toContain("startsWith('security.registration_blocked_email_domains')");

        const limit = find(card, (n) => n.name === 'Input' && n.props?.name === 'security.register_check_rate_limit_per_minute');
        expect(limit).not.toBeNull();
        expect(limit!.props.disabled).toBe('{{_computed.isReadOnly}}');
        for (const bound of ['min', 'max']) {
            const key = /limits\?\.(\w+)/.exec(limit!.props[bound])?.[1];
            expect(key, bound).toBe(`security_register_check_rate_limit_per_minute_${bound}`);
            expect(configSource, `config/core.php 에 ${key} 가 없습니다.`).toContain(`'${key}'`);
        }
    });
});

describe('IP 접근 제한 카드 — 접근 차단 IP', () => {
    /**
     * @scenario blocked_list=empty|contains_client
     *
     * @effects ip_card_blocked_list_follows_toggle_with_precedence_hint
     */
    it('차단 태그 입력은 토글을 따라 잠기고, 차단 우선·형식 안내와 칸 오류를 보인다', () => {
        const field = byId(ipCard, 'field_blocked_ips');
        expect(field.props.className).toContain('_computed.ipRestrictionEnabled');

        const tags = find(field, (n) => n.name === 'TagInput' && n.props?.name === 'security.blocked_ips');
        expect(tags!.props.disabled).toContain('_computed.isReadOnly');
        expect(tags!.props.disabled).toContain('!_computed.ipRestrictionEnabled');
        expect(tags!.props.defaultVariant).toBe('red');

        expect(byId(field, 'ip_restriction_blocked_precedence').text).toBe('$t:admin.settings.security.ip_restriction.blocked_ips_precedence');
        const error = find(field, (n) => n.props?.className === 'form-error');
        expect(error!.if).toContain("startsWith('security.blocked_ips')");
    });
});

describe('회원 항목 편집 창 — 휴대폰 중복 금지', () => {
    const checkbox = find(fieldModal, (n) => n.props?.['data-testid'] === 'member-field-form-constraints-unique');

    /**
     * @scenario mobile_unique=off|on
     *
     * @effects member_field_modal_opens_unique_for_core_mobile_only
     */
    it('코어 항목 가운데 휴대폰만 중복 금지 칸이 열리고, 저장 본문에 unique 하나만 싣는다', () => {
        expect(checkbox).not.toBeNull();

        const modal = (form: Json) => ({ _global: { member_field_form_modal: { form } } });
        const disabled = (form: Json) => evaluate(checkbox!.props.disabled, modal(form));

        expect(disabled({ source_type: 'core', key: 'mobile', is_custom: false, supports: { unique: true } })).toBe(false);
        expect(disabled({ source_type: 'core', key: 'phone', is_custom: false, supports: { unique: false } })).toBe(true);
        expect(disabled({ source_type: 'core', key: 'nickname', is_custom: false, supports: { unique: false } })).toBe(true);
        expect(disabled({ source_type: 'custom', key: 'memo', is_custom: true, supports: { unique: true } })).toBe(false);

        const save = find(fieldModal, (n) => typeof n.params?.body === 'string' && n.params.body.includes('mobileUnique'));
        expect(save, '저장 본문에 휴대폰 중복 금지가 실리지 않습니다.').not.toBeNull();

        const body = evaluate(save!.params.body, {
            _global: { member_field_form_modal: { isNew: false, form: { source_type: 'core', key: 'mobile', is_custom: false, supports: { unique: true }, constraints: { unique: true, min_length: 3 } } } },
            memberFieldDefs: undefined,
        });
        expect(body.constraints).toEqual({ unique: true });

        const hint = byId(fieldModal, 'member_field_form_mobile_unique_hint');
        expect(evaluate(hint.if, modal({ source_type: 'core', key: 'mobile' }))).toBe(true);
        expect(evaluate(hint.if, modal({ source_type: 'core', key: 'phone' }))).toBe(false);
    });
});

describe('문구', () => {
    /**
     * @effects registration_security_strings_exist_in_ko_en
     */
    it('세 조각이 쓰는 새 문구 키가 ko·en 모두에 있다', () => {
        const keys = [
            'settings.security.registration.extra_role',
            'settings.security.registration.extra_role_none',
            'settings.security.registration.extra_role_hint',
            'settings.security.registration.extra_role_unusable',
            'settings.security.registration.blocked_email_domains',
            'settings.security.registration.blocked_email_domains_placeholder',
            'settings.security.registration.blocked_email_domains_hint',
            'settings.security.registration.check_rate_limit',
            'settings.security.registration.check_rate_limit_hint',
            'settings.security.ip_restriction.blocked_ips',
            'settings.security.ip_restriction.blocked_ips_precedence',
            'settings.security.ip_restriction.entry_format_hint',
            'settings.member.fields.form.opt.mobile_unique_hint',
        ];

        for (const key of keys) {
            expect(typeof langAt(adminKo as Json, key), `ko ${key}`).toBe('string');
            expect(typeof langAt(adminEn as Json, key), `en ${key}`).toBe('string');
        }
    });
});
