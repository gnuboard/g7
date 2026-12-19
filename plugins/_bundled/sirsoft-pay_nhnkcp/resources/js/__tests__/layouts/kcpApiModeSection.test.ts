// e2e:allow 굽기 산출(JSON)의 표시 조건·저장 후속 동작만 잰다 — 화면 전환·저장 왕복은 2026-11-03 브라우저 실측 매트릭스가 덮는다
/**
 * @file kcpApiModeSection.test.ts
 * @description NHN KCP 환경설정 「KCP 연동 방식」 구역 — 방식별 표시와 저장 뒤 시스템 점검 갱신
 *
 * 기존 방식을 고르면 2.0.0 제거 안내가 나오고 인증 자료 입력은 숨는다. REST 를 고르면 테스트·라이브 인증 자료
 * 입력이 나온다. 저장된 인증서 요약은 시스템 점검 응답에서 읽으므로, 저장에 성공하면 설정뿐 아니라 시스템 점검도
 * 다시 받아야 한다 — 그러지 않으면 인증서를 넣고 저장해도 「인증서가 없습니다」 오류가 「다시 검사」 전까지 남았다.
 *
 * @scenario-manifest tests/scenarios/kcp-api-mode-section.yaml
 * @vitest-environment node
 */

import { describe, it, expect } from 'vitest';
import settingsLayout from '../../../layouts/admin/plugin_settings.json';

type Node = Record<string, any>;

/** id 로 컴포넌트를 찾는다. */
function findById(node: unknown, id: string): Node | null {
  if (!node || typeof node !== 'object') return null;
  if ((node as Node).id === id) return node as Node;
  for (const value of Object.values(node as Node)) {
    const hit = findById(value, id);
    if (hit) return hit;
  }
  return null;
}

/** 컴포넌트 표시 조건을 주어진 폼 값으로 평가한다. */
function isVisible(id: string, form: Node): boolean {
  const expression = String(findById(settingsLayout, id)?.if ?? '').replace(/^\{\{|\}\}$/g, '');
  return Boolean(new Function('_local', `return (${expression});`)({ form }));
}

/** 저장 단추의 PUT 호출 성공 처리 목록을 꺼낸다. */
function saveSuccessActions(): Node[] {
  const button = findById(settingsLayout, 'save_button');
  const sequence = (button?.actions ?? []).find((a: Node) => a.handler === 'sequence');
  const put = (sequence?.actions ?? []).find((a: Node) => a.handler === 'apiCall' && a.params?.method === 'PUT');
  return put?.onSuccess ?? [];
}

describe('NHN KCP 환경설정 — KCP 연동 방식 구역', () => {
  // @scenario mode=legacy
  // @effects legacy_shows_removal_notice_and_hides_credentials
  it('기존 방식이면 제거 안내(role=status)를 보이고 인증 자료 입력은 REST 일 때만 보인다', () => {
    const warning = findById(settingsLayout, 'legacy_deprecated_warning');
    expect(warning?.if).toContain("api_mode === 'legacy'");
    expect(warning?.props?.role).toBe('status');

    for (const id of ['rest_live_credentials']) {
      expect(findById(settingsLayout, id)?.if, id).toContain("api_mode === 'rest'");
    }
  });

  // @scenario mode=rest
  // @effects live_credentials_accept_pem_files
  it('라이브 인증서·개인키 칸에 파일 선택이 붙고, 저장하면 불러온 파일 이름을 지운다', () => {
    for (const field of ['live_cert_pem', 'live_private_key_pem']) {
      const picker = findById(settingsLayout, `${field}_file`);

      expect(picker?.props?.type).toBe('file');
      expect(picker?.props?.disabled).toBe('{{_computed.isPluginReadOnly}}');
      expect(picker?.props?.name, '자동 바인딩 칸이 아니다').toBeUndefined();
      expect(JSON.stringify(picker?.actions)).toContain('sirsoft-pay_nhnkcp.readPemFile');
      expect(JSON.stringify(picker?.actions)).toContain(field);
      expect(findById(settingsLayout, `${field}_file_name`)?.if).toContain(`pemFiles?.${field}`);

      // 브라우저 기본 표시는 다국어를 따르지 않고 템플릿 입력칸 모양이 입혀진다 — 숨기고 라벨 버튼으로 연다
      const button = findById(settingsLayout, `${field}_file_button`);

      expect(String(picker?.props?.className)).toContain('paynhnkcp:sr-only');
      expect(String(picker?.props?.className)).toContain('paynhnkcp:peer');
      expect(button?.name).toBe('Label');
      expect(button?.props?.htmlFor).toBe(`${field}_file`);
      expect(JSON.stringify(button)).toContain('$t:sirsoft-pay_nhnkcp.settings.pem_file_pick_button');
      expect(String(button?.props?.className)).toContain('paynhnkcp:peer-disabled:opacity-50');
      expect(String(button?.props?.className)).toContain('paynhnkcp:peer-focus-visible:ring-2');

      const zone = findById(settingsLayout, `${field}_drop`);
      const events = (zone?.actions ?? []).map((action: Node) => action.type ?? action.event);

      expect(events).toEqual(expect.arrayContaining(['dragover', 'drop']));
      expect(JSON.stringify(zone?.actions)).toContain('{{_computed.isPluginReadOnly}}');
      expect(findById(zone, `${field}_file`), '파일 선택이 놓는 자리 안에 있다').not.toBeNull();
      expect(JSON.stringify(zone), '글자 칸 위에 놓아도 브라우저가 파일을 열지 않게 글자 칸을 감싼다').toContain(`"name":"${field}"`);
    }
    expect(JSON.stringify(saveSuccessActions())).toContain('"pemFiles":null');
  });

  // @scenario mode=rest
  // @effects test_credentials_have_no_input_fields
  it('테스트 인증 자료 입력칸은 없고, 라이브 칸은 두 모드 모두에서 보인다', () => {
    const live = { api_mode: 'rest', is_test_mode: false };
    const test = { api_mode: 'rest', is_test_mode: true };
    const layoutJson = JSON.stringify(settingsLayout);

    expect(findById(settingsLayout, 'rest_test_credentials')).toBeNull();
    for (const field of ['test_cert_pem', 'test_private_key_pem', 'test_private_key_password']) {
      expect(layoutJson).not.toContain(field);
    }
    expect(isVisible('rest_live_credentials', live)).toBe(true);
    expect(isVisible('rest_live_credentials', test)).toBe(true);
  });

  // @scenario mode=rest
  // @effects rest_cert_summary_reads_health_summary
  it('저장된 인증서 요약은 REST 이고 시스템 점검이 발급 대상을 돌려줄 때만 보인다', () => {
    const summary = findById(settingsLayout, 'rest_cert_summary');
    expect(summary?.if).toContain("api_mode === 'rest'");
    expect(summary?.if).toContain('health.data?.summary?.rest_credentials?.subject');
  });

  // @scenario mode=rest
  // @effects rest_cert_summary_marks_public_test_certificate
  it('테스트 칸을 비워 KCP 공개 테스트 인증서를 쓰면 요약에 그 사실을 표시한다', () => {
    const badge = findById(settingsLayout, 'rest_cert_public_test_badge');
    expect(badge?.if).toContain("rest_credentials?.source === 'public_test'");
    expect(JSON.stringify(badge)).toContain('$t:sirsoft-pay_nhnkcp.settings.cert_summary_public_test');
    expect(findById(findById(settingsLayout, 'rest_cert_summary'), 'rest_cert_public_test_badge')).not.toBeNull();
  });

  // @scenario mode=save_success
  // @effects save_success_refetches_settings_and_health
  it('저장에 성공하면 설정과 시스템 점검을 함께 다시 받는다', () => {
    const refetched = saveSuccessActions()
      .filter((a) => a.handler === 'refetchDataSource')
      .map((a) => a.params?.dataSourceId);
    expect(refetched).toEqual(expect.arrayContaining(['settings', 'health']));
  });
});
