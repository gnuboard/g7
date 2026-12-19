import { describe, it, expect } from 'vitest';
import settings from '../../layouts/admin_settings.json';
import updateTab from '../../layouts/partials/admin_settings/_tab_update.json';
import driversTab from '../../layouts/partials/admin_settings/_tab_drivers.json';
import scheduleStatusCard from '../../layouts/partials/admin_schedule_list/_status_card.json';
import moduleList from '../../layouts/admin_module_list.json';
import pluginList from '../../layouts/admin_plugin_list.json';
import templateList from '../../layouts/admin_template_list.json';
import languagePacksTab from '../../layouts/partials/admin_settings/_tab_language_packs.json';
import extensionUpdateStatus from '../../layouts/partials/_shared/_extension_update_status.json';
import extensionUpdateResultModal from '../../layouts/partials/_shared/_modal_extension_update_result.json';
import coreUpdateGuideModal from '../../layouts/partials/admin_settings/_modal_core_update_guide.json';
import koAdmin from '../../lang/partial/ko/admin.json';
import enAdmin from '../../lang/partial/en/admin.json';
// 번들 ja 팩도 같은 모집단이다 — ko·en 만 보면 ja 누락이 조용히 통과한다.
import jaAdmin from '../../../../../lang-packs/_bundled/g7-template-sirsoft-admin_basic-ja/frontend/partial/admin.json';

/**
 * 환경설정 「업데이트」 탭 (W6).
 *
 * 여기서 잠그는 것은 화면의 모양이 아니라 **그 화면이 성립하기 위한 배선**이다:
 *
 * 1. 탭이 목록·콘텐츠·권한 게이트 셋 모두에 배선돼 있는가 (한 곳만 빠져도 탭이 죽는다)
 * 2. 신규 권한이 없는 관리자에게 탭이 **보이지 않는가** (비활성이 아니라 미표시)
 * 3. 착수 액션이 웹에 없는 선택(force·prune·백업 생략)을 싣지 않는가 (D27)
 * 4. 화면이 쓰는 다국어 키가 ko·en 양쪽에 있는가
 *
 * 효과 요약(마커 아님 — 평문): 권한 없으면 탭 미표시, 착수는 안전한 선택만 싣는다. 시나리오 마커는 각 시험 바로 위에 단다.
 */

type Json = Record<string, unknown>;

/** 레이아웃 트리를 훑어 조건을 만족하는 노드를 모은다. */
function collect(node: unknown, predicate: (obj: Json) => boolean, out: Json[] = []): Json[] {
  if (Array.isArray(node)) {
    node.forEach((child) => collect(child, predicate, out));
    return out;
  }
  if (node && typeof node === 'object') {
    const obj = node as Json;
    if (predicate(obj)) out.push(obj);
    Object.values(obj).forEach((value) => collect(value, predicate, out));
  }
  return out;
}

/** 트리 전체를 문자열로 펼친다 (키 존재 검사용). */
const updateTabSource = JSON.stringify(updateTab);
const settingsSource = JSON.stringify(settings);

describe('환경설정 업데이트 탭 — 배선', () => {
  // @scenario actor=with_permission, run_state=idle
  // @effects update_tab_is_hidden_without_permission
  it('탭 목록·콘텐츠 partial 이 함께 배선된다', () => {
    const nav = collect(settings, (obj) => obj.id === 'tab_navigation')[0];
    const tabs = (nav?.props as Json | undefined)?.tabs as Json[] | undefined;

    // 탭 목록은 항목마다 href 를 가진 리터럴 배열이다(새 탭 열기). 업데이트 탭도 그 안에 있어야 한다.
    expect(Array.isArray(tabs), '탭 네비게이션의 탭 목록을 찾지 못했다').toBe(true);
    expect(tabs!.some((tab) => tab.id === 'update')).toBe(true);

    expect(settingsSource).toContain('partials/admin_settings/_tab_update.json');
  });

  // @scenario actor=without_permission, run_state=idle
  // @effects update_tab_is_hidden_without_permission
  it('탭 버튼이 신규 권한으로 걸러진다 (권한 없으면 보이지 않음)', () => {
    const nav = collect(settings, (obj) => obj.id === 'tab_navigation')[0];

    expect(nav, '탭 네비게이션을 찾지 못했다').toBeDefined();

    const tabs = (nav.props as Json).tabs as Json[];
    const updateItem = tabs.find((tab) => tab.id === 'update');

    // 항목의 if 가 거짓이면 TabNavigation 이 그 탭을 그리지 않는다(비활성이 아니라 미표시).
    expect(updateItem, '업데이트 탭 항목이 없다').toBeDefined();
    expect(typeof updateItem!.if, '항목에 if 가 없으면 권한 없는 관리자에게도 탭이 보인다').toBe('string');
    expect(updateItem!.if as string).toContain('can_core_update');
    // 권한 응답이 없을 때 보이는 쪽으로 기울면 안 된다.
    expect(updateItem!.if as string).toContain('?? false');

    // 다른 탭은 이 권한에 묶이지 않는다.
    for (const tab of tabs.filter((t) => t.id !== 'update')) {
      expect(String(tab.if ?? '')).not.toContain('can_core_update');
    }
  });

  // @scenario actor=without_permission, run_state=idle
  // @effects update_tab_is_hidden_without_permission
  it('탭 콘텐츠도 같은 권한을 조건으로 갖는다', () => {
    // 목록만 걸러도 주소로 직접 들어오면 콘텐츠가 렌더된다 — 두 곳 모두 걸어야 한다.
    expect((updateTab as Json).if as string).toContain('can_core_update');
    expect((updateTab as Json).if as string).toContain("=== 'update'");
  });

  // @scenario actor=with_permission, run_state=idle
  // @effects the_start_controls_appear_only_when_there_is_something_to_apply
  it('저장 버튼이 업데이트 탭에서 숨는다', () => {
    const footer = collect(settings, (obj) => obj.id === 'footer_buttons')[0];

    expect(footer).toBeDefined();
    expect(footer.if as string).toContain("!== 'update'");
  });
});

describe('환경설정 업데이트 탭 — 안전 기본값 (D27)', () => {
  // @scenario actor=with_permission, run_state=idle
  // @effects start_sends_only_safe_options
  it('착수 액션이 위험 선택을 싣지 않는다', () => {
    const start = collect(updateTab, (obj) => obj.handler === 'startCoreUpdate')[0];

    expect(start, '착수 핸들러 배선을 찾지 못했다').toBeDefined();

    const params = start.params as Json;

    ['force', 'prune', 'no_backup', 'no_maintenance', 'vendor_mode'].forEach((forbidden) => {
      expect(params, `착수 액션에 ${forbidden} 가 실렸다`).not.toHaveProperty(forbidden);
    });

    // 화면이 보내야 하는 넷 (D28 · D29 · D18)
    ['update_bundled_extensions', 'rebuild_search_index', 'layout_strategy', 'zip_file'].forEach((key) => {
      expect(params).toHaveProperty(key);
    });
  });

  // @scenario actor=with_permission, run_state=idle, layout_strategy=overwrite
  // @effects start_sends_only_safe_options
  it('레이아웃 전략 기본값이 CLI 와 같다 (덮어쓰기)', () => {
    const radio = collect(updateTab, (obj) => obj.id === 'core_update_layout_strategy')[0];

    expect(radio).toBeDefined();
    expect((radio.props as Json).value as string).toContain("?? 'overwrite'");

    const options = (radio.props as Json).options as Json[];
    expect(options.map((option) => option.value)).toEqual(['overwrite', 'keep']);
  });

  // @scenario actor=with_permission, run_state=idle, rebuild_search_index=off
  // @effects start_sends_only_safe_options
  it('검색 인덱스 재생성은 기본 꺼짐이고 그 창에서만 유효하다', () => {
    const checkbox = collect(
      updateTab,
      (obj) => typeof obj.checked === 'string' && (obj.checked as string).includes('coreUpdateRebuildIndex'),
    )[0];

    expect(checkbox, '재생성 체크박스를 찾지 못했다').toBeDefined();
    // `=== true` 이므로 상태가 없으면 꺼짐이다 — 저장되는 설정이 아니라 로컬 상태다.
    expect(checkbox.checked as string).toContain('=== true');
    expect(checkbox.checked as string).toContain('_local.');
  });

  // @scenario actor=with_permission, run_state=idle, bundled_extensions=on
  // @effects start_sends_only_safe_options
  it('번들 확장 함께 업데이트는 기본 켜짐이다 (D28)', () => {
    const checkbox = collect(
      updateTab,
      (obj) => typeof obj.checked === 'string' && (obj.checked as string).includes('coreUpdateBundled'),
    )[0];

    expect(checkbox).toBeDefined();
    expect(checkbox.checked as string).toContain('!== false');
  });
});

describe('환경설정 업데이트 탭 — 진행·실패 표시', () => {
  // @scenario actor=with_permission, run_state=running
  // @effects an_interrupted_run_continues_without_operator_action
  it('진행 중에는 중단 버튼이 없다', () => {
    // 파일 교체 중에 사람이 멈추면 반쪽 상태가 남는다 — 실패 판정과 되돌리기는 시스템이 한다 (W6).
    //
    // 실재한 적 없는 이름을 `not.toContain` 하면 모집단이 0 이라 무엇을 넣어도 통과한다.
    // 그래서 **이 화면이 쓰는 코어 업데이트 핸들러 전량**을 세고 허용 목록과 대조한다 —
    // 중단 성격의 핸들러가 새로 배선되면 그 자리에서 red 가 된다.
    // submitCoreUpdateSelection(7.2.1) 은 서버가 멈춰 물은 선택에 답하고 **이어서 진행**하는 핸들러다 — 중단 성격이 아니다.
    const allowed = ['startCoreUpdate', 'resumeCoreUpdate', 'autoResumeCoreUpdate', 'dismissCoreUpdate', 'refreshCoreUpdateStatus', 'submitCoreUpdateSelection'];
    const used = Array.from(new Set(
      collect(updateTab, (obj) => typeof obj.handler === 'string' && (obj.handler as string).endsWith('CoreUpdate') === false && /CoreUpdate/.test(obj.handler as string))
        .map((obj) => obj.handler as string)
        .concat(collect(updateTab, (obj) => typeof obj.handler === 'string' && /CoreUpdate/.test(obj.handler as string)).map((obj) => obj.handler as string)),
    ));

    expect(used.length, '코어 업데이트 핸들러 배선을 하나도 찾지 못했다 — 모집단이 비면 이 검사는 아무것도 재지 않는다').toBeGreaterThan(0);
    expect(used.filter((handler) => !allowed.includes(handler))).toEqual([]);
  });

  // @scenario actor=with_permission, run_state=finished, rollback_outcome=restored
  // @effects the_failure_screen_offers_a_way_forward
  it('되돌리기 결과가 실패와 분리된 초록 영역으로 표시된다', () => {
    const rolledBack = collect(updateTab, (obj) => obj.id === 'core_update_rolled_back_alert')[0];

    expect(rolledBack, '되돌리기 결과 영역이 없다').toBeDefined();
    expect((rolledBack.props as Json).type).toBe('success');
    expect(rolledBack.if as string).toContain('rollback?.restored');
  });

  // @scenario actor=with_permission, run_state=finished, rollback_outcome=restore_failed
  // @effects a_failed_rollback_opens_the_manual_recovery_guidance
  it('되돌리기까지 실패한 경우 수동 복구 안내가 열린다', () => {
    const failed = collect(updateTab, (obj) => obj.id === 'core_update_rollback_failed_alert')[0];

    expect(failed).toBeDefined();
    expect(failed.if as string).toContain('rollback_failed');
  });

  // @scenario actor=with_permission, run_state=running
  // @effects status_returns_the_shape_the_screen_needs
  it('진행 단계 목록이 서버가 준 단계를 그린다 (화면이 목록을 따로 갖지 않는다)', () => {
    const list = collect(updateTab, (obj) => obj.id === 'core_update_step_list')[0];

    expect(list).toBeDefined();

    const row = (list.children as Json[])[0];
    const iteration = row.iteration as Json;

    expect(iteration.source as string).toContain('coreUpdateSteps');
    expect(iteration.item_var).toBe('step');
  });
});

describe('환경설정 업데이트 탭 — W6 상태 분리·진단·이어받기', () => {
  /** ②(새 버전 있음) 전용 컨트롤 — ①(최신)에서는 보이면 안 된다. */
  const secondStateNodes = ['core_update_options', 'core_update_maintenance_warning', 'core_update_start_row'];

  // @scenario actor=with_permission, run_state=idle, source=github_download
  // @effects the_start_controls_appear_only_when_there_is_something_to_apply
  it.each(secondStateNodes)('%s 는 올릴 것이 있을 때만 보인다', (id) => {
    const node = collect(updateTab, (obj) => obj.id === id)[0];

    expect(node, `${id} 노드를 찾지 못했다`).toBeDefined();

    const gate = node.if as string;

    // 「진행 중이 아니다」만으로는 부족하다 — 최신 상태·확인 전에도 그 조건은 참이다.
    expect(gate).toContain('update_available === true');
    // 외부 접속이 막힌 서버는 확인 자체가 실패한다 — 수동 ZIP 을 고른 경우도 착수 대상이다 (㉯ D18).
    expect(gate).toContain('coreUpdateZipFile');
  });

  // @scenario actor=with_permission, run_state=finished
  // @effects the_current_version_does_not_wait_for_the_slow_server_info
  it('현재 버전 칸은 업데이트 상태 응답의 버전을 먼저 쓴다 (느린 서버 정보 응답을 기다리며 - 로 비지 않는다)', () => {
    const cell = collect(updateTab, (obj) => obj.id === 'core_update_current_version')[0];

    expect(cell, '현재 버전 칸을 찾지 못했다').toBeDefined();

    const text = JSON.stringify(cell);
    const statusAt = text.indexOf('coreUpdateStatus?.current_version');
    const systemInfoAt = text.indexOf('systemInfo?.data?.g7_version');

    // 완료 화면은 업데이트 상태 응답(빠르다)을 이미 받았는데 서버 정보 응답(트리 크기 계산으로 느리다)을
    // 기다리는 동안 「현재 버전 -」 아래에 「현재 버전은 7.x 입니다」가 함께 보였다.
    expect(statusAt, '업데이트 상태 응답의 버전을 읽지 않는다').toBeGreaterThanOrEqual(0);
    expect(systemInfoAt === -1 || statusAt < systemInfoAt, '서버 정보 응답이 먼저 읽히면 같은 공백이 남는다').toBe(true);

    const computed = (settings as Json).computed as Json;
    expect(Object.keys(computed)).toContain('coreUpdateStatus');
  });

  // @scenario actor=with_permission, run_state=finished
  // @effects the_completed_card_states_the_finished_version_not_the_current_one
  it('완료 카드는 지난 실행이 올린 판을 「현재 버전」이라 하지 않는다 (그 뒤 명령줄로 더 올리면 한 화면에 두 판이 보인다)', () => {
    // 완료 기록을 닫지 않은 채 명령줄로 더 올리면 현재 버전 칸은 실제 판(7.2.2), 완료 카드는 지난 실행의 `to_version`(7.2.1)
    // 이다. 카드는 그 실행이 마친 사실만 말하고 현재 판은 현재 버전 칸이 말한다.
    const card = collect(updateTab, (obj) => obj.id === 'core_update_completed')[0];

    expect(card, '완료 카드를 찾지 못했다').toBeDefined();
    expect(JSON.stringify(card)).toContain('completed_desc|version={{_computed.coreUpdateRun?.to_version');

    const completedDesc = (pack: unknown): unknown => (((pack as Json).settings as Json | undefined)?.core_update as Json | undefined)?.completed_desc;
    const messages: Record<string, unknown> = {
      ko: completedDesc(koAdmin),
      en: completedDesc(enAdmin),
      ja: completedDesc(jaAdmin),
    };
    const presentTense: Record<string, RegExp> = { ko: /현재 버전/, en: /current version/i, ja: /現在のバージョン/ };

    for (const [locale, message] of Object.entries(messages)) {
      expect(typeof message, `${locale} 완료 문구가 없다`).toBe('string');
      expect(message as string, `${locale} 완료 문구가 지난 실행의 판을 현재 버전이라 말한다`).not.toMatch(presentTense[locale]);
      expect(message as string, `${locale} 완료 문구에 판 자리표시자가 없다`).toContain('{{version}}');
    }
  });

  // @scenario actor=with_permission, run_state=idle, failing_step=preflight
  // @effects the_start_screen_receives_the_preflight_verdict
  it('사전 조건 미충족 진단이 착수 전에 화면에 있다', () => {
    const block = collect(updateTab, (obj) => obj.id === 'core_update_preflight_blocked')[0];

    expect(block, '진단 영역이 없으면 운영자는 눌러 봐야 막힌 것을 안다').toBeDefined();
    expect(block.if as string).toContain('coreUpdatePreflight?.ok === false');

    // 서버가 준 사유를 그대로 그린다 — 화면이 자기 문구를 만들면 판정 근거가 둘이 된다.
    const list = collect(block, (obj) => !!obj.iteration)[0];
    expect((list.iteration as Json).source as string).toContain('coreUpdatePreflight?.errors');

    // 상태 파생이 상위 레이아웃에 배선돼 있어야 표현식이 값을 갖는다.
    // 부분 문자열로 재면 키 이름이 바뀌어도 통과한다 — 키 자체를 본다.
    const computed = (settings as Json).computed as Json;
    expect(Object.keys(computed)).toContain('coreUpdatePreflight');
    expect(computed.coreUpdatePreflight as string).toContain('preflight');
  });

  // @scenario actor=with_permission, run_state=idle, source=manual_zip
  // @effects a_failed_update_check_leaves_its_reason_on_screen
  it('새 버전 확인이 실패하면 사유가 화면에 남는다', () => {
    const alert = collect(updateTab, (obj) => obj.id === 'core_update_check_error')[0];

    expect(alert, '토스트만으로는 사라진 뒤 단서가 없다').toBeDefined();
    expect(alert.if as string).toContain('coreUpdateCheckError');

    // 실패는 사유를 심고, 성공은 그것을 지운다 — 지우지 않으면 해결된 뒤에도 경고가 남는다.
    const setters = collect(updateTab, (obj) => obj.handler === 'setState')
      .map((obj) => JSON.stringify(obj.params ?? {}));

    expect(setters.some((p) => p.includes('"coreUpdateCheckError"') && !p.includes('null'))).toBe(true);
    expect(setters.some((p) => p.includes('"coreUpdateCheckError":null'))).toBe(true);
  });

  // @scenario actor=with_permission, run_state=rolled_back, rollback_outcome=restored
  // @effects the_failure_screen_offers_a_way_forward
  it('실패 화면에 조치 방법으로 가는 진입점이 있다', () => {
    const button = collect(updateTab, (obj) => obj.id === 'core_update_guide_button')[0];

    expect(button, '되돌리기가 성공해도 다음에 무엇을 할지로 가는 길이 있어야 한다 (W6 ④)').toBeDefined();
    expect(button.if as string).toContain('rolled_back');

    // 실패 뒤의 「조치 방법 보기」는 터미널 업데이트 안내 창이 아니라 이 화면의 복구 안내를 펼친다.
    const action = (button.actions as Json[])[0];
    expect(action.handler).toBe('setState');
    expect(JSON.stringify(action.params)).toContain('coreUpdateRecoveryOpen');
    expect(collect(updateTab, (obj) => obj.id === 'core_update_recovery_guide')).toHaveLength(1);
    // 터미널 업데이트 안내 창은 고급 접기의 명령어 안내가 그대로 연다.
    const cliGuide = collect(updateTab, (obj) => obj.id === 'core_update_cli_guide_button')[0];
    expect(JSON.stringify(cliGuide.actions)).toContain('core_update_guide_modal');
    expect(settingsSource).toContain('_modal_core_update_guide.json');
  });

  // @scenario actor=with_permission, run_state=running, concurrency=single
  // @effects an_interrupted_run_continues_without_operator_action
  it('진행 중인 실행을 화면이 스스로 이어간다', () => {
    const auto = collect(updateTab, (obj) => obj.id === 'core_update_auto_resume')[0];

    expect(auto, '자동 이어받기 배선이 없으면 창을 닫은 사이트가 점검 모드에 멈춘다').toBeDefined();

    const onMount = ((auto.lifecycle as Json)?.onMount ?? []) as Json[];
    expect(onMount.map((action) => action.handler)).toContain('autoResumeCoreUpdate');

    // 되돌리는 중도 이어가야 한다 — D10 의 「조작 없이」가 그 호출에 기댄다.
    expect(auto.if as string).toContain('rolling_back');
    // 이미 몰고 있는 중이면 겹쳐 부르지 않는다 (서버 점유 409).
    expect(auto.if as string).toContain('coreUpdateBusy');
  });

  // @scenario actor=with_permission, run_state=running
  // @effects server_notices_reach_the_screen
  it('서버가 싣는 고지가 화면에 도달한다', () => {
    const notices = collect(updateTab, (obj) => obj.id === 'core_update_notices')[0];

    expect(notices, '서버가 notices 를 싣는데 화면이 그리지 않으면 그 사실이 도달하지 않는다').toBeDefined();
    expect(notices.if as string).toContain('notices');

    const list = collect(notices, (obj) => !!obj.iteration)[0];
    expect((list.iteration as Json).source as string).toContain('notices');
  });

  // @scenario actor=with_permission, source=manual_zip, run_state=idle
  // @effects manual_zip_lives_behind_advanced
  it('고급 접기의 명령어 안내가 공용 안내 키를 쓴다', () => {
    const guide = collect(updateTab, (obj) => obj.id === 'core_update_cli_guide')[0];

    expect(guide).toBeDefined();

    const source = JSON.stringify(guide);

    // 리터럴을 새로 두면 같은 안내가 두 벌이 되고, 문구가 바뀔 때 한쪽만 낡는다.
    expect(source).not.toContain('php artisan core:update');
    expect(source).toContain('admin.settings.info.update_guide_cmd');
  });

  // @scenario actor=with_permission, source=manual_zip, run_state=idle
  // @effects manual_zip_lives_behind_advanced
  it('고급 접기가 이 템플릿의 아코디언 카드 자산을 쓴다 (꺾쇠·여백·단일 테두리)', () => {
    const card = collect(updateTab, (obj) => obj.id === 'card_core_update_advanced')[0];

    expect(card).toBeDefined();

    // `admin-card` 안에 Accordion 컴포넌트를 넣으면 테두리 상자가 겹치고, trigger 를 직접 넘기면
    // 컴포넌트가 꺾쇠를 그리지 않아 접힌다는 신호가 사라진다 (실측 2026-09-13).
    expect(collect(card, (obj) => obj.name === 'Accordion')).toHaveLength(0);
    expect(String((card.props as Json).className)).toContain('admin-card-accordion');

    const trigger = collect(card, (obj) => obj.id === 'core_update_advanced_trigger')[0];
    expect(String((trigger.props as Json).className)).toContain('card-header');

    const chevron = collect(
      trigger,
      (obj) => obj.name === 'Icon' && (obj.props as Json | undefined)?.name === 'chevron-down'
    )[0];
    expect(chevron, '접힌다는 신호(꺾쇠)가 없다').toBeDefined();
    expect(String((chevron.props as Json).className)).toContain('admin-card-accordion-icon');

    const content = collect(card, (obj) => obj.id === 'core_update_advanced_content')[0];
    expect(String((content.props as Json).className)).toContain('row-stack');

    // 트리거가 쓰는 상태 이름과 본문이 보는 상태 이름이 같아야 눌렀을 때 열린다.
    expect(JSON.stringify(trigger.actions)).toContain('coreUpdateAdvancedOpen');
    expect(String(content.if)).toContain('coreUpdateAdvancedOpen');
  });

  // @scenario actor=with_permission, source=manual_zip, run_state=idle
  // @effects manual_zip_lives_behind_advanced
  it('고급 접기 머리는 키보드로도 펼치는 버튼 요소다 (펼침 상태를 알린다)', () => {
    const trigger = collect(updateTab, (obj) => obj.id === 'core_update_advanced_trigger')[0];

    expect(trigger).toBeDefined();

    // `div role="button"` 에 click 만 걸면 Tab 으로 닿아도 Enter·Space 가 아무 일도 하지 않는다.
    // 버튼 요소는 브라우저가 Enter·Space 를 click 으로 바꿔 주므로 키 처리를 따로 두지 않는다.
    const props = trigger.props as Json;
    expect(trigger.name).toBe('Button');
    expect(props.type).toBe('button');
    expect(props.role, '버튼 요소에 role 을 덧씌우지 않는다').toBeUndefined();
    expect(String(props['aria-expanded'])).toContain('coreUpdateAdvancedOpen');
    expect(props['aria-controls']).toBe('core_update_advanced_content');
  });
});

describe('환경설정 업데이트 탭 — 진행 기록 소스의 권한 응답', () => {
  // @scenario actor=without_permission, run_state=idle
  // @effects update_tab_is_hidden_without_permission
  it('권한 응답이 오기 전에 불린 진행 기록 소스의 403 은 조용히 넘긴다 (형제 소스와 같은 처리)', () => {
    const sources = (settings as Json).data_sources as Json[];
    const status = sources.find((ds) => ds.id === 'core_update_status');

    expect(status, 'core_update_status 소스가 없다').toBeDefined();
    // 소스 조건은 `can_core_update !== false` 라 권한 응답이 비어 있는 동안에도 불린다 — 권한 없는 관리자가
    // 주소로 업데이트 탭에 들어오면 403 이 나고, 처리가 없으면 시스템 기본 처리가 오류 토스트를 띄운다.
    expect(String(status!.if)).toContain('can_core_update !== false');
    expect((status!.errorHandling as Json | undefined)?.['403']).toEqual({ handler: 'suppress' });

    // 비교 기준: 같은 화면의 언어팩 소스가 같은 이유로 같은 처리를 갖는다.
    const languagePacks = sources.find((ds) => ds.id === 'language_packs');
    expect((languagePacks!.errorHandling as Json)['403']).toEqual({ handler: 'suppress' });
  });
});

describe('환경설정 업데이트 탭 — 다국어', () => {
  const usedKeys = Array.from(
    new Set(
      (updateTabSource.match(/admin\.settings\.core_update\.[a-z0-9_.]+/g) ?? []).map((key) =>
        key.replace(/[.|]+$/, ''),
      ),
    ),
  );

  /** 점 경로로 값을 찾는다. */
  function lookup(source: Json, path: string): unknown {
    return path
      .split('.')
      .reduce<unknown>((acc, part) => (acc && typeof acc === 'object' ? (acc as Json)[part] : undefined), source);
  }

  // @scenario actor=with_permission, run_state=idle
  // @effects every_step_has_a_translated_label
  it('화면이 쓰는 키를 하나 이상 수집한다', () => {
    expect(usedKeys.length).toBeGreaterThan(10);
  });

  // @scenario actor=with_permission, run_state=idle
  // @effects every_step_has_a_translated_label
  it.each(['ko', 'en', 'ja'])('%s 다국어에 화면이 쓰는 키가 모두 있다', (locale) => {
    const packs: Record<string, unknown> = { ko: koAdmin, en: enAdmin, ja: jaAdmin };
    const source = packs[locale] as Json;
    const missing = usedKeys.filter((key) => lookup(source, key.replace(/^admin\./, '')) === undefined);

    expect(missing, `${locale} 에 없는 키: ${missing.join(', ')}`).toEqual([]);
  });

  // @scenario actor=with_permission, run_state=idle
  // @effects every_step_has_a_translated_label
  it('탭 이름이 세 로케일 모두에 있다', () => {
    [koAdmin, enAdmin, jaAdmin].forEach((pack) => {
      expect(lookup(pack as unknown as Json, 'settings.tabs.update')).toBeTruthy();
    });
  });
});

describe('환경설정 업데이트 탭 — 진행 중 번들 선택 (7.2.1)', () => {
  const panel = collect(updateTab, (obj) => obj.id === 'core_update_selection')[0];

  // @scenario actor=with_permission, run_state=running
  // @effects selection_panel_shows_only_while_awaiting
  it('선택 패널은 서버가 선택을 기다릴 때만 보이고, [계속] 이 선택 제출 핸들러를 부른다', () => {
    expect(panel, '선택 패널이 없다').toBeDefined();
    expect(String(panel.if)).toContain("status === 'running'");
    expect(String(panel.if)).toContain('awaiting?.kind');

    const proceed = collect(panel, (obj) => obj.id === 'core_update_selection_continue')[0];
    expect(JSON.stringify(proceed.actions)).toContain('submitCoreUpdateSelection');
  });

  // @scenario actor=with_permission, run_state=running
  // @effects selection_panel_shows_only_while_awaiting
  it('항목 체크 기본값은 번들 업데이트면 올림, 미배치 번들이면 배치 안 함이고, 레이아웃 선택은 레이아웃이 있는 확장에만 있다', () => {
    const source = JSON.stringify(panel);

    expect(source).toContain("(_computed.coreUpdateRun?.awaiting?.kind === 'bundled_updates')");
    expect(source).toContain('choiceItem.has_layouts === true');
    expect(source).toContain("'core_update_strategy_' + choiceItem.key");
  });

  // @scenario actor=with_permission, run_state=running
  // @effects selection_panel_shows_only_while_awaiting
  it('선택을 기다리는 동안 [이어서 진행] 은 숨는다 (눌러도 같은 자리에 머문다)', () => {
    const resume = collect(updateTab, (obj) => obj.id === 'core_update_resume_button')[0];

    expect(String(resume.if)).toContain('!_computed.coreUpdateRun?.awaiting?.kind');
  });
});

describe('환경설정 업데이트 탭 — 지금 처리 중·최근 기록 (7.2.1)', () => {
  // @scenario actor=with_permission, run_state=running
  // @effects the_screen_names_the_item_being_processed
  it('번들 단계 줄 바로 아래에 번들 진행 막대와 「지금 처리 중: 종류 이름 식별자 이전 → 새 판」을 붙인다', () => {
    const list = collect(updateTab, (obj) => obj.id === 'core_update_step_list')[0];
    expect(list, '단계 목록이 없다').toBeDefined();
    const listJson = JSON.stringify(list);

    // 단계 줄(반복 항목) 안에 붙는다 — 단계 목록 밖의 별도 블록이 아니다.
    expect(collect(updateTab, (obj) => obj.id === 'core_update_current')).toHaveLength(0);
    expect(collect(updateTab, (obj) => obj.id === 'core_update_item_progress')).toHaveLength(0);

    // 지금 단계이고 처리할 항목이 있을 때만, 선택을 기다리는 동안은 붙이지 않는다.
    expect(listJson).toContain("current_step === step.key && !!_computed.coreUpdateRun?.current_item && !_computed.coreUpdateRun?.awaiting?.kind");
    // 끝낸 항목 수(position - 1) / total 로 막대 폭을 잡는다.
    expect(listJson).toContain('current_item?.position ?? 1) - 1');
    expect(listJson).toContain('current_item?.total ?? 1');
    expect(listJson).toContain('admin.settings.core_update.current_item_position');
    expect(listJson).toContain('admin.settings.core_update.now_processing');
    expect(listJson).toContain('admin.settings.core_update.selection.types.');
    expect(listJson).toContain('current_item?.name');
    expect(listJson).toContain('current_item?.identifier');
    expect(listJson).toContain('current_item?.from_version');
    expect(listJson).toContain('current_item?.to_version');
  });

  // @scenario actor=with_permission, run_state=running
  // @effects the_screen_names_the_item_being_processed
  it('식별자만 고정폭 글꼴이고 이름·단계 이름은 본문 글꼴이다', () => {
    const list = collect(updateTab, (obj) => obj.id === 'core_update_step_list')[0];
    const monos = collect(list, (obj) => /font-mono/.test(String((obj.props as Json | undefined)?.className ?? '')));
    expect(monos).toHaveLength(1);
    expect(JSON.stringify(monos[0])).toContain('current_item?.identifier');
  });

  // @scenario actor=with_permission, run_state=running
  // @effects the_screen_names_the_item_being_processed
  it('일반 단계도 step_progress 가 지금 단계와 같으면 그 줄 아래에 막대(폭 done/total)와 단위별 수치를 붙이고, 번들 막대는 step_progress 를 먼저 따른다', () => {
    const list = collect(updateTab, (obj) => obj.id === 'core_update_step_list')[0];
    const listJson = JSON.stringify(list);

    // 반복 안에는 새 id 를 두지 않는다 — 단계 목록 하나만 id 를 가진다.
    expect(collect(list, (obj) => typeof obj.id === 'string')).toHaveLength(1);

    // 막대 블록: 지금 단계이고, 처리 중 항목이 있거나 같은 단계의 step_progress 에 전체 양이 있을 때.
    const bars = collect(list, (obj) => String(obj.if ?? '').includes('step_progress?.total != null') && String(obj.if ?? '').includes('!!_computed.coreUpdateRun?.current_item ||'));
    expect(bars, '막대 블록이 없다').toHaveLength(1);
    expect(String(bars[0].if)).toContain('current_step === step.key');
    expect(String(bars[0].if)).toContain('step_progress?.step === step.key');
    expect(String(bars[0].if)).toContain('!_computed.coreUpdateRun?.awaiting?.kind');

    // 폭은 step_progress(done / total) 우선, 없으면 current_item(position - 1) / total.
    const barJson = JSON.stringify(bars[0]);
    expect(barJson).toContain('step_progress?.done ?? 0');
    expect(barJson).toContain('step_progress?.total ?? 1');
    expect(barJson.indexOf('step_progress?.done')).toBeLessThan(barJson.indexOf('current_item?.position'));

    // 「지금 처리 중」 줄은 처리 중 항목이 있을 때만(번들) — 막대만 있는 일반 단계에는 붙지 않는다.
    const info = collect(bars[0], (obj) => JSON.stringify(obj.text ?? obj.children ?? '').includes('admin.settings.core_update.now_processing') && typeof obj.if === 'string');
    expect(info.length).toBeGreaterThan(0);
    expect(String(info[0].if)).toContain('!!_computed.coreUpdateRun?.current_item');

    // 줄 오른쪽 수치: 단위별 문구(파일·항목·작업).
    expect(listJson).toContain("admin.settings.core_update.step_progress.' + (['files', 'entries', 'items', 'tasks'].includes(");
    [koAdmin, enAdmin, jaAdmin].forEach((pack) => {
      const sp = (pack as unknown as Json).settings as Json;
      const block = ((sp.core_update as Json).step_progress ?? {}) as Json;
      ['files', 'entries', 'items', 'tasks', 'checked'].forEach((key) => expect(block[key], key).toBeTruthy());
    });
  });

  // @scenario actor=with_permission, run_state=running
  // @effects the_screen_names_the_item_being_processed
  it('step_progress 의 total 이 null 이면 막대 없이 「n개 확인」 글자만 보인다', () => {
    const list = collect(updateTab, (obj) => obj.id === 'core_update_step_list')[0];
    const counts = collect(list, (obj) => String(obj.if ?? '').includes('step_progress?.step === step.key') && !String(obj.if ?? '').includes('total != null'));
    expect(counts, '수치 글자가 없다').toHaveLength(1);
    // 번들 줄은 「번들 n / m」 을 쓰므로 처리 중 항목이 없을 때만.
    expect(String(counts[0].if)).toContain('!_computed.coreUpdateRun?.current_item');

    const text = JSON.stringify(counts[0]);
    expect(text).toContain('step_progress?.total == null');
    expect(text).toContain('admin.settings.core_update.step_progress.checked');

    // 막대 블록은 전체 양이 있을 때만 — total 이 null 이고 처리 중 항목이 없으면 막대가 그려지지 않는다.
    const bars = collect(list, (obj) => String(obj.if ?? '').includes('step_progress?.total != null'));
    expect(bars).toHaveLength(1);
    expect(String(bars[0].if)).toMatch(/step_progress\?\.step === step\.key && _computed\.coreUpdateRun\?\.step_progress\?\.total != null/);
  });

  // @scenario actor=with_permission, run_state=running
  // @effects recent_log_lines_stay_visible
  it('진행 중에는 기록을 접어 두어도 마지막 5줄을 보여 주고, 전체 기록은 맨 아래를 따라간다', () => {
    const tail = collect(updateTab, (obj) => obj.id === 'core_update_log_tail')[0];

    expect(tail, '최근 기록 줄이 없다').toBeDefined();
    expect(String(tail.if)).toContain('!(_local.coreUpdateLogOpen ?? false)');
    expect(String(tail.if)).toContain("status === 'running'");
    expect(JSON.stringify(tail)).toContain('.slice(-5)');

    const full = collect(updateTab, (obj) => obj.id === 'core_update_log')[0];
    expect(String(full.if)).toContain('coreUpdateLogOpen');
    // 세로 역방향 flex 는 스크롤 기준을 맨 아래에 둔다 — 새 줄이 와도 맨 아래를 따라간다.
    expect(String((full.props as Json).className)).toContain('flex-col-reverse');
    expect(String((full.props as Json).className)).toContain('overflow-auto');
  });
});

describe('환경설정 업데이트 탭 — 결과·실패·되돌림·시작 전 (7.2.1)', () => {
  const byId = (id: string): Json | undefined => collect(updateTab, (obj) => obj.id === id)[0];
  const computed = (settings as Json).computed as Json;

  // @scenario actor=with_permission, run_state=finished, failing_step=bundled
  // @effects the_completed_screen_lists_failed_bundles_with_retry_commands
  it('번들 실패가 있으면 초록 성공 대신 노랑 안내와 실패 항목 표(종류·식별자·사유·다시 시도 명령)를 보인다', () => {
    const success = byId('core_update_completed');
    const partial = byId('core_update_completed_partial');
    expect(String(success?.if)).toContain('(_computed.coreUpdateBundledResult?.failed ?? 0) === 0');
    expect(String(partial?.if)).toContain('(_computed.coreUpdateBundledResult?.failed ?? 0) > 0');
    expect((partial?.props as Json).type).toBe('warning');
    expect(JSON.stringify(partial)).toContain('result.completed_with_failures|count=');

    const table = byId('core_update_bundled_failures');
    expect(table, '실패 항목 표가 없다').toBeDefined();
    const tableJson = JSON.stringify(table);
    ['failedItem.type', 'failedItem.identifier', 'failedItem.reason', 'failedItem.retry_command'].forEach((field) => expect(tableJson).toContain(field));
    // 반복 안에는 id 를 두지 않는다 — 표 영역 자신과 표 아래 PHP 꼬리표 줄(반복 밖, D32)만 id 를 가진다.
    expect(collect(table, (obj) => typeof obj.id === 'string').map((obj) => obj.id).sort()).toEqual(['core_update_bundled_failed_php_note', 'core_update_bundled_failures']);
    // 다시 시도 명령은 고정폭이고 한 번에 골라 복사하기 쉽다.
    const retry = collect(table, (obj) => String(obj.text ?? '').includes('retry_command'))[0];
    expect(retry, '다시 시도 명령 칸이 없다').toBeDefined();
    expect(String((retry.props as Json).className)).toContain('font-mono');
    expect(String((retry.props as Json).className)).toContain('select-all');

    expect(String(computed.coreUpdateBundledResult)).toContain('bundled_result ?? null');
  });

  // @scenario actor=with_permission, run_state=finished
  // @effects the_completed_screen_lists_failed_bundles_with_retry_commands
  it('완료 요약이 이전 판 → 새 판·소요 시간·번들 수·검색 인덱스 결과·실행 기록 파일을 그리고, 옛 서버 응답(필드 없음)이면 그 칸을 숨긴다', () => {
    const summary = byId('core_update_result_summary');
    const json = JSON.stringify(summary);
    expect(json).toContain('from_version');
    expect(json).toContain('to_version');
    expect(json).toContain('coreUpdateDurationSeconds != null');
    expect(json).toContain('result.bundled_counts|success=');
    expect(json).toContain('search_index?.status');
    expect(json).toContain('!!_computed.coreUpdateRun?.log_file');
    // 반응형은 Tailwind 변형이 아니라 엔진 responsive 로 한다.
    expect(json).not.toMatch(/\bsm:/);
    expect(String(computed.coreUpdateDurationSeconds)).toContain('Date.parse');
    expect(String(computed.coreUpdateDurationSeconds)).toContain(': null');
  });

  // @scenario actor=with_permission, run_state=finished, rollback_outcome=restore_failed
  // @effects the_failure_screen_warns_when_maintenance_is_left_on
  it('점검 모드가 남았으면 경고하고, 복구 안내(백업 위치·리포트·수동 복구 순서)는 그때 처음부터 펼친다', () => {
    const warn = byId('core_update_maintenance_left_on');
    expect(String(warn?.if)).toContain('maintenance_left_on === true');
    expect((warn?.props as Json).type).toBe('warning');

    const guide = byId('core_update_recovery_guide');
    const guideJson = JSON.stringify(guide);
    expect(String(guide?.if)).toContain("status === 'rollback_failed' || _computed.coreUpdateRun?.maintenance_left_on === true");
    expect(guideJson).toContain('backup_path');
    expect(guideJson).toContain('report_path');
    // 터미널 수동 복구와 같은 순서: 파일 되돌리기 → composer 재설치 → 점검 해제
    const order = ['recovery.step_restore', 'recovery.step_composer', 'recovery.step_maintenance'].map((key) => guideJson.indexOf(key));
    expect(order.every((index) => index >= 0)).toBe(true);
    expect([...order].sort((a, b) => a - b)).toEqual(order);
    expect(guideJson).toContain('composer install --no-dev --optimize-autoloader');
    expect(guideJson).toContain('php artisan up');
  });

  // @scenario actor=with_permission, run_state=rolling_back
  // @effects the_rollback_shows_progress_like_a_run
  it('되돌리는 중에도 진행 머리말·막대·단계 목록·최근 기록과 「되돌리는 중」 줄을 보인다', () => {
    ['core_update_progress_header', 'core_update_progress_track', 'core_update_step_list', 'core_update_log_tail'].forEach((id) => {
      expect(String(byId(id)?.if), id).toContain("status === 'rolling_back'");
    });
    expect(JSON.stringify(byId('core_update_progress_header'))).toContain('rolling_back_title');
    expect(String(byId('core_update_rolling_back')?.if)).toContain("status === 'rolling_back'");
  });

  // @scenario actor=with_permission, run_state=running, concurrency=duplicate_request
  // @effects the_screen_names_another_admin_running_the_update
  it('다른 관리자가 시작한 실행이면 그 이름을 보인다 (started_by 가 없는 옛 서버면 그리지 않는다)', () => {
    const line = byId('core_update_started_by');
    expect(String(line?.if)).toContain('coreUpdateStartedByOther === true');
    expect(JSON.stringify(line)).toContain('live.started_by_other|name=');

    const rule = String(computed.coreUpdateStartedByOther);
    expect(rule).toContain('!!(_global.coreUpdateStatus ?? core_update_status?.data)?.run?.started_by');
    expect(rule).toContain('current_user?.data?.uuid');
    expect(rule).toContain('current_user?.data?.name');
  });

  // @scenario actor=with_permission, run_state=running, concurrency=single
  // @effects a_cut_off_response_is_shown_while_waiting
  it('끊김 대기·자동 이어 가기 멈춤을 핸들러가 세운 전역 플래그로 그린다', () => {
    expect(String(byId('core_update_reconnecting')?.if)).toContain('_global.coreUpdateReconnecting === true');
    const stopped = byId('core_update_auto_stopped');
    expect(String(stopped?.if)).toContain('_global.coreUpdateAutoStopped === true');
    expect(String(stopped?.if)).toContain('_global.coreUpdateBusy !== true');
  });

  // @scenario actor=with_permission, run_state=idle
  // @effects the_start_screen_shows_custom_preflight_conflicts
  it('시작 전 custom_preflight 충돌 표를 이 탭에서도 그리고, 변경사항 보기가 지금 판 → 새 판 범위를 넘긴다', () => {
    const block = byId('core_update_custom_preflight');
    expect(String(block?.if)).toContain('!!_local.coreUpdateInfo?.custom_preflight');
    const json = JSON.stringify(block);
    expect(json).toContain('custom_preflight?.conflicts');
    expect(json).toContain('custom_preflight?.reserved_files');
    expect(json).toContain('admin.settings.info.custom_conflict_package');

    const changelog = JSON.stringify(byId('core_update_changelog_button'));
    expect(changelog).toContain('from_version');
    expect(changelog).toContain('to_version');
    expect(changelog).toContain('coreUpdateInfo?.latest_version');
  });
});

describe('환경설정 업데이트 탭 — 바뀐 것 없는 실패·무결성 다시 시작·서버 PHP 명령 (7.2.3)', () => {
  const byId = (id: string): Json | undefined => collect(updateTab, (obj) => obj.id === id)[0];
  const computed = (settings as Json).computed as Json;

  // @scenario actor=with_permission, run_state=finished, rollback_outcome=restored
  // @effects the_failed_screen_shows_recovery_only_when_files_were_applied
  it('파일을 바꾸기 전 실패(files_were_applied=false)면 수동 복구 안내·버튼 대신 「바뀐 것 없음」 한 줄만 보인다', () => {
    const hint = byId('core_update_unchanged_hint');
    expect(hint, '바뀐 것 없음 안내가 없다').toBeDefined();
    expect(String(hint?.if)).toContain('files_were_applied === false');

    const guide = byId('core_update_recovery_guide');
    const button = byId('core_update_guide_button');
    for (const node of [guide, button]) {
      expect(String(node?.if)).toContain("status === 'rollback_failed'");
      expect(String(node?.if)).toContain('files_were_applied !== false');
    }
    // 「백업에서 복원했다」 줄은 파일을 실제로 적용했다가 되돌린 때만
    expect(JSON.stringify(guide)).toContain('rollback?.files_were_applied === true');
  });

  // @scenario actor=with_permission, run_state=finished, failing_step=download
  // @effects the_failed_screen_offers_restart_unsigned_or_blocked_settings_link
  it('내려받기 단계 무결성 거절이면 can_continue 일 때 「미서명으로 계속해 다시 시작」(정리 → 같은 선택 + allow_unsigned), 차단이면 보안 설정 링크', () => {
    const box = byId('core_update_integrity_retry');
    expect(String(box?.if)).toContain('!!_computed.coreUpdateRun?.error?.integrity');

    const restart = byId('core_update_restart_unsigned');
    expect(String(restart?.if)).toContain('integrity?.can_continue === true');
    const json = JSON.stringify(restart);
    expect(json.indexOf('dismissCoreUpdate')).toBeGreaterThan(-1);
    expect(json.indexOf('dismissCoreUpdate')).toBeLessThan(json.indexOf('startCoreUpdate'));
    expect(json).toContain('allow_unsigned');
    expect(json).toContain('options?.zip_file');

    const link = byId('core_update_blocked_settings_link');
    expect(String(link?.if)).toContain('integrity?.blocked_by_policy === true');
    expect(JSON.stringify(link)).toContain('tab=security');
  });

  // @scenario actor=with_permission
  // @effects guidance_commands_use_server_php_path
  it('안내 명령은 상태 응답 commands(서버의 실제 PHP 경로)를 쓰고, 옛 서버 응답이면 php artisan 으로 대신한다', () => {
    expect(String(computed.coreUpdateCommands)).toContain('?.commands ?? null');
    const up = JSON.stringify(byId('core_update_recovery_up_cmd'));
    expect(up).toContain('_computed.coreUpdateCommands?.up');
    expect(up).toContain("'php artisan up'");
    expect(JSON.stringify(byId('core_update_cli_guide_cmd'))).toContain('_computed.coreUpdateCommands?.update');
  });

  // @scenario actor=with_permission
  // @effects guidance_commands_use_server_php_path
  it('드라이버 탭 reverb 명령·스케줄 cron 줄도 명령이 php 그대로일 때 서버가 싣는 꼬리표를 명령 아래에 보인다', () => {
    const text = (node: unknown): string => JSON.stringify(node);
    const drivers = text(driversTab);
    expect(drivers).toContain('drivers_reverb_php_note');
    expect(drivers).toContain('systemInfo?.data?.artisan_commands?.php_note');
    const schedule = text(scheduleStatusCard);
    expect(schedule).toContain('schedule_cron_php_note');
    expect(schedule).toContain('schedule_status?.data?.commands?.php_note');
  });

  // @scenario actor=with_permission
  // @effects guidance_commands_use_server_php_path
  it('복사해 칠 명령 블록마다 명령이 php 그대로일 때 서버가 싣는 꼬리표를 명령 아래에 보인다 (D32 — 10자리 + 3회차 안내 창 수동 업데이트)', () => {
    const text = (node: unknown): string => JSON.stringify(node);
    const sites: Array<[string, unknown, string, string]> = [
      ['모듈 목록 미배치 안내', moduleList, 'unplaced_bundled_notice_php_note', 'unplaced_bundled_notice?.data?.php_note'],
      ['플러그인 목록 미배치 안내', pluginList, 'unplaced_bundled_notice_php_note', 'unplaced_bundled_notice?.data?.php_note'],
      ['템플릿 목록 미배치 안내', templateList, 'unplaced_bundled_notice_php_note', 'unplaced_bundled_notice?.data?.php_note'],
      ['언어팩 탭 미배치 안내', languagePacksTab, 'unplaced_bundled_notice_php_note', 'unplaced_bundled_notice?.data?.php_note'],
      ['모듈 목록 캐시 배너', moduleList, 'bootstrap_cache_banner_php_note', 'bootstrap_cache?.php_note'],
      ['플러그인 목록 캐시 배너', pluginList, 'bootstrap_cache_banner_php_note', 'bootstrap_cache?.php_note'],
      ['확장 업데이트 실패 재시도', extensionUpdateStatus, 'ext_update_failure_php_note', '_global.extUpdateFailure?.php_note'],
      // 반복 안이라 id 를 두지 않는다 — 바인딩으로 찾는다
      ['결과 창 다시 켜기', extensionUpdateResultModal, 'recoveredItem.php_note ??', 'recoveredItem?.php_note'],
      ['업데이트 탭 호환 점검', updateTab, 'core_update_check_compat_php_note', '_computed.coreUpdateCommands?.php_note'],
      ['업데이트 탭 번들 실패 재시도', updateTab, 'core_update_bundled_failed_php_note', '_computed.coreUpdateCommands?.php_note'],
      ['큐 supervisor 명령', driversTab, 'queue_supervisor_php_note', 'queueStatus?.data?.php_note'],
      // 계획 대조 3회차 — 안내 창의 둘째 명령 블록(수동 업데이트)도 같은 기준이다
      ['안내 창 수동 업데이트 명령', coreUpdateGuideModal, 'core_update_guide_manual_php_note', '_computed.coreUpdateCommands?.php_note'],
    ];
    for (const [label, layout, ref, binding] of sites) {
      const json = text(layout);
      expect(json, label).toContain(ref);
      expect(json, label).toContain(binding);
    }
  });

  // @scenario actor=with_permission
  // @effects guidance_commands_use_server_php_path
  it('안내 창 명령 위 주석은 권한 상승(sudo·관리자 권한)을 권하지 않는다 — 소유자 안내 한 줄이 맡는다 (D31)', () => {
    for (const [locale, src] of [['ko', koAdmin], ['en', enAdmin], ['ja', jaAdmin]] as Array<[string, Json]>) {
      const comment = String((((src as Json).settings as Json | undefined)?.info as Json | undefined)?.update_guide_cmd_comment ?? '');
      expect(comment, locale).not.toBe('');
      expect(comment, locale).not.toMatch(/관리자 권한|administrator|管理者権限|sudo/i);
      expect(comment, locale).toContain('artisan');
    }
  });

  // @scenario actor=with_permission
  // @effects new_update_tab_texts_exist_in_three_locales
  it('새 문구 키가 세 로케일 모두에 있다', () => {
    const keys = [
      'package_integrity.core_signature_unverifiable',
      'package_integrity.core_signature_compat',
      'package_integrity.signature_backend_line',
      'package_integrity.backend_native',
      'package_integrity.backend_compat',
      'package_integrity.backend_none',
      'package_integrity.restart_unsigned',
      'package_integrity.blocked_settings_link',
      'settings.core_update.recovery.unchanged_hint',
    ];
    const get = (src: Json, path: string): unknown => path.split('.').reduce<unknown>((acc, k) => (acc as Json | undefined)?.[k], src);
    for (const locale of [koAdmin, enAdmin, jaAdmin] as Json[]) {
      for (const key of keys) {
        expect(typeof get(locale, key), key).toBe('string');
      }
    }
  });
});
