/**
 * 회원 항목 약관 링크의 페이지 가용 여부
 *
 * @description
 * 동의 항목의 약관 「보기」(항목 계약 `ui.link`)는 주소의 페이지가 없으면 그리지 않는다(푸터 링크와 같은 방식).
 * 항목을 그리는 세 화면(회원가입·내 정보 수정·필수 정보 입력)은 항목 데이터소스를 받은 뒤 링크 주소 가운데 사이트 안 페이지(`/page/…`)의
 * 가용 여부를 페이지 모듈 `placements/availability` 로 한 번 묻고, 결과를 `memberFieldCtx.linkAvailability` 로 조각에 넘긴다.
 * 페이지 모듈이 꺼져 있거나 물을 주소가 없으면 묻지 않는다.
 *
 * @scenario-manifest templates/_bundled/sirsoft-basic/tests/scenarios/member-fields-partial.yaml
 */

import { describe, it, expect } from 'vitest';

import register from '../../layouts/auth/register.json';
import profileEdit from '../../layouts/mypage/profile-edit.json';
import requiredInfo from '../../layouts/mypage/required-info.json';
import socialModals from '../../extensions/sirsoft-social_login/auth_register_social_modals.json';
import ssoModals from '../../extensions/sirsoft-sso/auth-login-sso-modals.json';

type Json = Record<string, any>;

/** 객체 트리를 훑어 조건에 맞는 노드를 모은다 */
function find(node: unknown, pred: (n: Json) => boolean, out: Json[] = []): Json[] {
  if (Array.isArray(node)) node.forEach((n) => find(n, pred, out));
  else if (node && typeof node === 'object') {
    if (pred(node as Json)) out.push(node as Json);
    Object.values(node as Json).forEach((v) => find(v, pred, out));
  }
  return out;
}

/** 표현식({{ }})을 주어진 변수로 계산한다 */
function evaluate(expression: string, scope: Record<string, unknown>): unknown {
  const body = expression.replace(/^\{\{/, '').replace(/\}\}$/, '');
  // eslint-disable-next-line no-new-func
  return new Function(...Object.keys(scope), 'return (' + body + ');')(...Object.values(scope));
}

const SCREENS: Array<[string, Json, string]> = [
  ['회원가입', register as Json, 'registerFields'],
  ['내 정보 수정', profileEdit as Json, 'profileFields'],
  ['필수 정보 입력', requiredInfo as Json, 'profileFields'],
];

describe.each(SCREENS)('%s — 약관 링크 가용 여부', (_name, layout, sourceId) => {
  const source = (layout.data_sources as Json[]).find((d) => d.id === sourceId)!;
  const calls = find(source, (n) => typeof n.target === 'string' && n.target.indexOf('/api/modules/sirsoft-page/placements/availability') !== -1);

  /**
   * @scenario part=agreement
   * @effects agreement_link_availability_fetched_after_fields
   */
  it('항목 데이터소스를 받은 뒤 링크 주소의 가용 여부를 한 번 묻는다(페이지 모듈이 켜져 있고 물을 주소가 있을 때만)', () => {
    expect(source).toBeTruthy();
    expect(calls).toHaveLength(1);
    const call = calls[0];
    const response = { data: { data: { fields: [
      { key: 'marketing_consent', ui: { link: { url: '/page/marketing-terms' } } },
      { key: 'third_party_consent', ui: { link: { url: '/page/third-party' } } },
      { key: 'external', ui: { link: { url: 'https://example.com/terms' } } },
      { key: 'plain', ui: {} },
    ] } } };
    const target = evaluate('{{' + call.target.replace(/^.*?\{\{/, '').replace(/\}\}.*$/, '') + '}}', { response, encodeURIComponent });
    expect(decodeURIComponent(String(target))).toBe('/page/marketing-terms,/page/third-party');
    expect(evaluate(call.if, { response, _global: { activeModules: ['sirsoft-page'] } })).toBe(true);
    expect(evaluate(call.if, { response, _global: { activeModules: [] } })).toBe(false);
    expect(evaluate(call.if, { response: { data: { data: { fields: [{ key: 'plain', ui: {} }] } } }, _global: { activeModules: ['sirsoft-page'] } })).toBe(false);
    const sets = find(call, (n) => n.type === 'set-state' || n.handler === 'setState' || 'memberFieldLinkAvailability' in n || n.params?.memberFieldLinkAvailability !== undefined);
    expect(JSON.stringify(sets)).toContain('memberFieldLinkAvailability');
  });

  /**
   * @scenario part=agreement
   * @effects agreement_link_availability_passed_to_partial
   */
  it('가용 여부를 memberFieldCtx.linkAvailability 로 조각에 넘긴다', () => {
    const computed = (layout.computed ?? {}) as Json;
    const expr = String(computed.memberFieldCtx ?? '');
    expect(expr).toContain('linkAvailability');
    const ctx = evaluate(expr, { _local: { memberFieldLinkAvailability: { '/page/marketing-terms': false } }, registerFields: undefined, profileFields: undefined, user: undefined, query: {}, _global: {} }) as Json;
    expect(ctx.linkAvailability).toEqual({ '/page/marketing-terms': false });
  });
});


describe.each([
  ['소셜 가입 창', socialModals as Json],
  ['SSO 동의 창', ssoModals as Json],
])('%s — 약관 링크 가용 여부', (_name, fragment) => {
  /**
   * @scenario part=agreement
   * @effects agreement_link_availability_fetched_after_fields
   */
  it('항목을 받을 때마다(처음·정의 변경 뒤 다시 받기) 가용 여부를 묻고 창 전역 상태에 둔다', () => {
    const fieldCalls = find(fragment, (n) => typeof n.target === 'string' && n.target.indexOf('/api/auth/register/fields') === 0);
    expect(fieldCalls.length).toBeGreaterThanOrEqual(2);
    for (const call of fieldCalls) {
      const nested = find(call.onSuccess, (n) => typeof n.target === 'string' && n.target.indexOf('/api/modules/sirsoft-page/placements/availability') !== -1);
      expect(nested).toHaveLength(1);
      expect(JSON.stringify(nested[0])).toContain('memberFieldLinkAvailability');
      expect(JSON.stringify(nested[0])).toContain('"global"');
    }
  });

  /**
   * @scenario part=agreement
   * @effects agreement_link_hidden_when_page_unavailable
   */
  it('옮겨 적은 약관 링크는 창 전역 가용 여부가 false 인 주소를 그리지 않는다', () => {
    const links = find(fragment, (n) => typeof n.id === 'string' && /mf_agreement_link_/.test(n.id));
    expect(links.length).toBe(2);
    const field = { ui: { link: { url: '/page/marketing-terms' } } };
    for (const link of links) {
      expect(evaluate(link.if, { field, _global: { activeModules: ['sirsoft-page'], memberFieldLinkAvailability: { '/page/marketing-terms': false } } })).toBe(false);
      expect(evaluate(link.if, { field, _global: { activeModules: ['sirsoft-page'] } })).toBe(true);
    }
  });
});
