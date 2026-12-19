/**
 * @file core-update.test.tsx
 * @description 코어 업데이트 관련 레이아웃 테스트
 *
 * 테스트 대상:
 * - errors/maintenance.json (Admin): 관리자 maintenance 페이지
 * - errors/maintenance.json (User): 사용자 maintenance 페이지
 * - partials/admin_settings/_modal_core_update_result.json: 업데이트 확인 결과 모달
 * - partials/admin_settings/_modal_core_changelog.json: 코어 변경사항 모달
 * - partials/admin_settings/_modal_core_update_guide.json: 업데이트 터미널 안내 모달
 *
 * 검증 항목:
 * - maintenance 레이아웃 JSON 구조 (extends, meta, slots)
 * - 업데이트 결과 모달 구조 (버전 정보, 업데이트 가능/불가 섹션, 액션)
 * - 변경사항 모달 구조 (3단 iteration: entry → category → items)
 * - 업데이트 안내 모달 구조 (경고, 터미널 명령어)
 * - 실제 렌더링 검증 (createLayoutTest 활용)
 */

import React from 'react';
import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { createLayoutTest, screen } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';
import * as fs from 'fs';
import * as path from 'path';

// ==============================
// 레이아웃 JSON 파일 로드 헬퍼
// ==============================

const ADMIN_PARTIALS_BASE = path.resolve(
  __dirname,
  '../../layouts/partials',
);

const ADMIN_LAYOUTS_BASE = path.resolve(
  __dirname,
  '../../layouts',
);

const USER_LAYOUTS_BASE = path.resolve(
  __dirname,
  '../../../sirsoft-basic/layouts',
);

function loadAdminLayout(relativePath: string): any {
  const fullPath = path.resolve(ADMIN_LAYOUTS_BASE, relativePath);
  return JSON.parse(fs.readFileSync(fullPath, 'utf-8'));
}

function loadUserLayout(relativePath: string): any {
  const fullPath = path.resolve(USER_LAYOUTS_BASE, relativePath);
  return JSON.parse(fs.readFileSync(fullPath, 'utf-8'));
}

function loadPartial(relativePath: string): any {
  const fullPath = path.resolve(ADMIN_PARTIALS_BASE, relativePath);
  return JSON.parse(fs.readFileSync(fullPath, 'utf-8'));
}

// ==============================
// 테스트용 컴포넌트 정의
// ==============================

const TestDiv: React.FC<{
  className?: string;
  children?: React.ReactNode;
  'data-testid'?: string;
}> = ({ className, children, 'data-testid': testId }) => (
  <div className={className} data-testid={testId}>{children}</div>
);

const TestButton: React.FC<{
  type?: string;
  className?: string;
  disabled?: boolean;
  children?: React.ReactNode;
  onClick?: () => void;
  'data-testid'?: string;
}> = ({ type, className, disabled, children, onClick, 'data-testid': testId }) => (
  <button
    type={type as any}
    className={className}
    disabled={disabled}
    onClick={onClick}
    data-testid={testId}
  >
    {children}
  </button>
);

const TestSpan: React.FC<{
  className?: string;
  children?: React.ReactNode;
  text?: string;
}> = ({ className, children, text }) => (
  <span className={className}>{children || text}</span>
);

const TestP: React.FC<{
  className?: string;
  children?: React.ReactNode;
  text?: string;
}> = ({ className, children, text }) => (
  <p className={className}>{children || text}</p>
);

const TestH1: React.FC<{
  className?: string;
  children?: React.ReactNode;
  text?: string;
}> = ({ className, children, text }) => (
  <h1 className={className}>{children || text}</h1>
);

const TestIcon: React.FC<{
  name?: string;
  size?: string;
  className?: string;
}> = ({ name, size, className }) => (
  <i className={`icon-${name} ${className || ''}`} data-testid={`icon-${name}`} data-icon={name} data-size={size} />
);

const TestUl: React.FC<{
  className?: string;
  children?: React.ReactNode;
}> = ({ className, children }) => (
  <ul className={className}>{children}</ul>
);

const TestLi: React.FC<{
  className?: string;
  children?: React.ReactNode;
  text?: string;
}> = ({ className, children, text }) => (
  <li className={className}>{children || text}</li>
);

const TestFragment: React.FC<{
  children?: React.ReactNode;
}> = ({ children }) => <>{children}</>;

// ==============================
// 레지스트리 설정
// ==============================

function setupTestRegistry(): ComponentRegistry {
  const registry = ComponentRegistry.getInstance();

  (registry as any).registry = {
    Div: { component: TestDiv, metadata: { name: 'Div', type: 'basic' } },
    Button: { component: TestButton, metadata: { name: 'Button', type: 'basic' } },
    Span: { component: TestSpan, metadata: { name: 'Span', type: 'basic' } },
    P: { component: TestP, metadata: { name: 'P', type: 'basic' } },
    H1: { component: TestH1, metadata: { name: 'H1', type: 'basic' } },
    Icon: { component: TestIcon, metadata: { name: 'Icon', type: 'basic' } },
    Ul: { component: TestUl, metadata: { name: 'Ul', type: 'basic' } },
    Li: { component: TestLi, metadata: { name: 'Li', type: 'basic' } },
    Fragment: { component: TestFragment, metadata: { name: 'Fragment', type: 'layout' } },
  };

  return registry;
}

// ==============================
// 모달 children $parent._local → _local 변환 헬퍼
// (모달 children을 테스트에서 직접 렌더링 시 $parent._local 컨텍스트가 없으므로 변환 필요)
// ==============================

function replaceParentLocalRefs(obj: any): any {
  if (typeof obj === 'string') {
    return obj.replace(/\$parent\._local/g, '_local');
  }
  if (Array.isArray(obj)) {
    return obj.map(replaceParentLocalRefs);
  }
  if (obj && typeof obj === 'object') {
    const result: any = {};
    for (const [key, value] of Object.entries(obj)) {
      result[key] = replaceParentLocalRefs(value);
    }
    return result;
  }
  return obj;
}

// ==============================
// JSON 트리 탐색 헬퍼
// ==============================

function findInTree(nodes: any[], predicate: (node: any) => boolean): any | undefined {
  for (const node of nodes) {
    if (predicate(node)) return node;
    if (node.children) {
      const found = findInTree(node.children, predicate);
      if (found) return found;
    }
  }
  return undefined;
}

function findAllInTree(nodes: any[], predicate: (node: any) => boolean): any[] {
  const results: any[] = [];
  for (const node of nodes) {
    if (predicate(node)) results.push(node);
    if (node.children) {
      results.push(...findAllInTree(node.children, predicate));
    }
  }
  return results;
}

/**
 * 액션 체인에서 조건을 만족하는 액션을 찾는다 — `sequence` 의 중첩과 후속(onSuccess·onError)까지 들어간다.
 *
 * 진행 표시를 붙이면서 왕복 호출이 `sequence` 안으로 한 겹 들어갔다. `actions[0]` 을
 * 직접 집으면 그 감싸기 한 번에 테스트가 깨지고, 깨진 자리를 인덱스로 고치면 다음
 * 감싸기에 또 깨진다.
 *
 * @param node 액션 배열 또는 액션 객체
 * @param predicate 찾을 조건
 */
function findAction(node: any, predicate: (action: any) => boolean): any | undefined {
  if (Array.isArray(node)) {
    for (const child of node) {
      const found = findAction(child, predicate);
      if (found) return found;
    }
    return undefined;
  }
  if (!node || typeof node !== 'object') return undefined;
  if (predicate(node)) return node;
  return findAction(Object.values(node), predicate);
}

// ==============================
// 샘플 데이터
// ==============================

const sampleChangelog = [
  {
    version: '1.1.0',
    date: '2026-03-05',
    categories: [
      {
        name: 'Added',
        items: ['코어 업데이트 기능 추가', '유지보수 모드 지원'],
      },
      {
        name: 'Fixed',
        items: ['설정 저장 버그 수정'],
      },
    ],
  },
];

const multiVersionChangelog = [
  {
    version: '1.2.0',
    date: '2026-03-07',
    categories: [
      {
        name: 'Added',
        items: ['신규 기능 X 추가'],
      },
    ],
  },
  {
    version: '1.1.0',
    date: '2026-03-05',
    categories: [
      {
        name: 'Changed',
        items: ['기존 기능 Y 변경'],
      },
      {
        name: 'Fixed',
        items: ['버그 Z 수정', '버그 W 수정'],
      },
    ],
  },
];

const translations = {
  admin: {
    settings: {
      info: {
        update_result_title: '업데이트 확인 결과',
        current_version: '현재 버전',
        latest_version: '최신 버전',
        update_available_message: '새로운 업데이트가 있습니다.',
        no_update_message: '현재 최신 버전을 사용 중입니다.',
        view_changelog: '변경사항 보기',
        how_to_update: '업데이트 방법',
        changelog_title: '변경사항',
        no_changelog: '변경사항 정보가 없습니다.',
        update_guide_title: '업데이트 방법',
        update_guide_warning: '서버 터미널에서 실행하세요.',
        update_guide_desc: '아래 명령어를 실행하여 업데이트합니다.',
        update_guide_cmd_comment: '# 앱 루트(artisan 파일이 있는 폴더)에서 실행 (Linux/macOS)',
        update_guide_cmd: '$ sudo php artisan core:update',
        update_guide_note: '업데이트 전 백업을 권장합니다.',
        upgrade_guide_link_desc: '자세한 절차는 업그레이드 가이드를 확인하세요.',
        upgrade_guide_link_label: '업그레이드 가이드',
        manual_update_title: '수동 업데이트',
        manual_update_desc: '압축 해제한 코어 파일을 직접 지정할 수 있습니다.',
        manual_update_step1: '# 업데이트 패키지 압축 해제',
        manual_update_step2: '# 경로를 지정해 업데이트',
        manual_update_cmd: '$ sudo php artisan core:update --source=/path/to/extracted',
      },
    },
  },
  errors: {
    maintenance: {
      title: '시스템 점검 중',
      message: '현재 시스템 업데이트가 진행 중입니다.',
      description: '잠시 후 다시 접속해 주세요.',
    },
  },
  error: {
    maintenance: {
      title: '시스템 점검 중',
      description: '잠시 후 다시 접속해 주세요.',
      back_to_home: '홈으로 돌아가기',
    },
  },
};

// ============================================================
// 1. JSON 구조 검증 테스트
// ============================================================

describe('코어 업데이트 레이아웃 JSON 구조', () => {
  describe('Admin Maintenance 레이아웃', () => {
    let layout: any;

    beforeEach(() => {
      layout = loadAdminLayout('errors/maintenance.json');
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('_admin_base를 상속한다', () => {
      expect(layout.extends).toBe('_admin_base');
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('meta에 에러 레이아웃 플래그와 503 코드를 갖는다', () => {
      expect(layout.meta.is_error_layout).toBe(true);
      expect(layout.meta.error_code).toBe(503);
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('i18n 제목을 $t:errors.maintenance.title로 설정한다', () => {
      expect(layout.meta.title).toBe('$t:errors.maintenance.title');
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('content 슬롯에 maintenance 컨테이너가 있다', () => {
      expect(layout.slots.content).toHaveLength(1);
      expect(layout.slots.content[0].id).toBe('maintenance_container');
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('spinning gear 아이콘이 포함되어 있다', () => {
      const icon = findInTree(layout.slots.content, (n: any) => n.name === 'Icon');
      expect(icon).toBeDefined();
      expect(icon.props.name).toBe('gear');
      expect(icon.props.className).toContain('animate-spin');
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('제목, 메시지, 설명 텍스트가 i18n 키를 사용한다', () => {
      const h1 = findInTree(layout.slots.content, (n: any) => n.name === 'H1');
      expect(h1.text).toBe('$t:errors.maintenance.title');

      const pNodes = findAllInTree(layout.slots.content, (n: any) => n.name === 'P');
      expect(pNodes.length).toBeGreaterThanOrEqual(2);
      expect(pNodes[0].text).toBe('$t:errors.maintenance.message');
      expect(pNodes[1].text).toBe('$t:errors.maintenance.description');
    });
  });

  describe('User Maintenance 레이아웃', () => {
    let layout: any;

    beforeEach(() => {
      layout = loadUserLayout('errors/maintenance.json');
    });

    // @scenario surface=user_maintenance
    // @effects maintenance_page_structure
    it('_user_base를 상속한다', () => {
      expect(layout.extends).toBe('_user_base');
    });

    // @scenario surface=user_maintenance
    // @effects maintenance_page_structure
    it('meta에 에러 레이아웃 플래그를 갖는다', () => {
      expect(layout.meta.is_error_layout).toBe(true);
    });

    // @scenario surface=user_maintenance
    // @effects maintenance_page_structure
    it('error. 네임스페이스의 i18n 키를 사용한다', () => {
      expect(layout.meta.title).toBe('$t:error.maintenance.title');
    });

    // @scenario surface=user_maintenance
    // @effects maintenance_page_structure
    it('홈으로 돌아가기 링크가 포함되어 있다', () => {
      // 링크 — 주소는 A 의 href, 보통 클릭은 path 없는 navigate 가 그 href 로 SPA 이동
      const link = findInTree(layout.slots.content, (n: any) => n.name === 'A');
      expect(link).toBeDefined();
      expect(link.props.href).toBe('/');
      expect(link.actions).toBeDefined();
      const navigateAction = link.actions.find((a: any) => a.handler === 'navigate');
      expect(navigateAction).toBeDefined();
      expect(navigateAction.params?.path).toBeUndefined();
    });

    // @scenario surface=user_maintenance
    // @effects maintenance_page_structure
    it('spinning gear 아이콘이 포함되어 있다', () => {
      const icon = findInTree(layout.slots.content, (n: any) => n.name === 'Icon' && n.props?.name === 'gear');
      expect(icon).toBeDefined();
      expect(icon.props.className).toContain('animate-spin');
    });
  });

  describe('코어 업데이트 결과 모달', () => {
    let modal: any;

    beforeEach(() => {
      modal = loadPartial('admin_settings/_modal_core_update_result.json');
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('모달 ID가 core_update_result_modal이다', () => {
      expect(modal.id).toBe('core_update_result_modal');
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('모달 사이즈가 md이다', () => {
      expect(modal.props.size).toBe('md');
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('현재 버전과 최신 버전 표시 영역이 있다', () => {
      const spans = findAllInTree(modal.children, (n: any) => n.name === 'Span');
      const currentVersionText = spans.find((s: any) => s.text === '$t:admin.settings.info.current_version');
      const latestVersionText = spans.find((s: any) => s.text === '$t:admin.settings.info.latest_version');
      expect(currentVersionText).toBeDefined();
      expect(latestVersionText).toBeDefined();
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('업데이트 가능 섹션이 if 조건으로 제어된다', () => {
      const updateSection = findInTree(modal.children, (n: any) => n.id === 'update_available_section');
      expect(updateSection).toBeDefined();
      expect(updateSection.if).toBe('{{$parent._local.coreUpdateInfo?.update_available}}');
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('업데이트 없음 섹션이 if 조건으로 제어된다', () => {
      const noUpdateSection = findInTree(modal.children, (n: any) => n.id === 'no_update_section');
      expect(noUpdateSection).toBeDefined();
      expect(noUpdateSection.if).toBe('{{!$parent._local.coreUpdateInfo?.update_available}}');
    });

    // 회귀 가드(7.2.1 출시 전 웹 코어 업데이트 실측): 확인 창이 「터미널에서 업데이트」만 안내해 웹 업데이트 탭으로
    // 갈 길이 없었다 — 업데이트 권한이 있으면 창을 닫고 「업데이트」 탭으로 옮기는 버튼을 둔다.
    // @scenario surface=result_modal
    // @effects result_modal_links_to_update_tab
    it('업데이트 권한이 있으면 「업데이트 탭으로」 링크가 창을 닫고 업데이트 탭으로 옮긴다', () => {
      // 같은 화면의 탭 이동이라 실제 주소를 가진 링크다(새 탭·주소 복사). 누르면 동작이 이동을 맡는다.
      const links = findAllInTree(modal.props?.footer ?? [], (n: any) => n.name === 'A');
      const goBtn = links.find((b: any) => (b.text ?? '') === '$t:admin.settings.info.go_to_update_tab');
      expect(goBtn).toBeDefined();
      expect(goBtn.props?.href).toBe('/admin/settings?tab=update');
      expect(goBtn.if).toBe('{{$parent._local.coreUpdateInfo?.update_available && (_global.settingsAbilities?.can_core_update ?? false)}}');

      const close = findAction(goBtn.actions, (a: any) => a.handler === 'closeModal');
      const tab = findAction(goBtn.actions, (a: any) => a.handler === 'setState' && a.params?.activeSettingsTab === 'update');
      const nav = findAction(goBtn.actions, (a: any) => a.handler === 'navigate');
      expect(close?.target).toBe('core_update_result_modal');
      expect(tab).toBeDefined();
      expect(nav?.params?.path).toBe('/admin/settings');
      expect(nav?.params?.query?.tab).toBe('update');
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('변경사항 보기 버튼에 changelog API 호출 액션이 있다 (closeModal 없이 직접 apiCall)', () => {
      const buttons = findAllInTree([...modal.children, ...(modal.props?.footer ?? [])], (n: any) => n.name === 'Button') /* 단추는 고정 하단(props.footer)에 있다 */;
      // 라벨은 버튼의 `text` 이거나, 스피너와 나란히 선 Span 의 `text` 다 — 진행 표시를
      // 넣으면서 children 으로 내려갔다. 라벨의 자리로 버튼을 찾으면 표시를 넣을 때마다
      // 이 테스트가 깨지므로, 라벨이 어디에 있든 같은 버튼을 집는다.
      const labelOf = (button: any): string | undefined =>
        button.text ?? (button.children ?? []).find((c: any) => c?.text)?.text;
      const viewChangelogBtn = buttons.find(
        (b: any) => labelOf(b) === '$t:admin.settings.info.view_changelog'
      );
      expect(viewChangelogBtn).toBeDefined();

      // closeModal 없이 직접 apiCall (child 모달을 result 모달 위에 겹쳐서 열기).
      // 호출 자체는 진행 플래그를 세우는 sequence 안에 들어 있다.
      const apiCallAction = findAction(
        viewChangelogBtn.actions,
        (a: any) => a.handler === 'apiCall'
      );
      expect(apiCallAction).toBeDefined();
      expect(apiCallAction.target).toBe('/api/admin/core-update/changelog');
      expect(apiCallAction.params.method).toBe('GET');

      // onSuccess에서 openModal로 changelog 모달 열기
      const openModalInSuccess = apiCallAction.onSuccess.find((a: any) => a.handler === 'openModal');
      expect(openModalInSuccess).toBeDefined();
      expect(openModalInSuccess.target).toBe('core_changelog_modal');

      // 왕복이 도는 동안 버튼이 잠기고, 잠그는 식이 곧 스피너가 보는 식이다.
      // 이 모달의 [변경사항 보기]는 정보 탭·업데이트 탭의 같은 버튼과 한 짝이다.
      expect(viewChangelogBtn.props?.disabled).toBe('{{_local.loadingChangelog}}');
      const spinner = (viewChangelogBtn.children ?? []).find(
        (c: any) => c?.name === 'Icon' && c?.props?.name === 'spinner'
      );
      expect(spinner, '진행 중임을 알리는 스피너가 없습니다.').toBeDefined();
      expect(spinner.if).toBe('{{_local.loadingChangelog}}');
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('업데이트 방법 버튼에 openModal 액션이 있다 (closeModal 없이 직접 openModal)', () => {
      const buttons = findAllInTree([...modal.children, ...(modal.props?.footer ?? [])], (n: any) => n.name === 'Button') /* 단추는 고정 하단(props.footer)에 있다 */;
      const howToUpdateBtn = buttons.find((b: any) => b.text === '$t:admin.settings.info.how_to_update');
      expect(howToUpdateBtn).toBeDefined();

      // closeModal 없이 직접 openModal (child 모달을 result 모달 위에 겹쳐서 열기)
      const openModalAction = howToUpdateBtn.actions[0];
      expect(openModalAction.handler).toBe('openModal');
      expect(openModalAction.target).toBe('core_update_guide_modal');
    });
  });

  describe('업데이트 확인 버튼 (정보 탭)', () => {
    let tabInfo: any;

    beforeEach(() => {
      tabInfo = loadPartial('admin_settings/_tab_info.json');
    });

    // @scenario surface=check_button
    // @effects update_result_reflects_availability
    it('업데이트 확인 성공 시 openModal이 target 형식을 사용한다', () => {
      // 업데이트 확인 버튼 찾기: sequence → apiCall → onSuccess → openModal
      const allButtons = findAllInTree(
        Array.isArray(tabInfo) ? tabInfo : [tabInfo],
        (n: any) => n.name === 'Button',
      );

      // apiCall target이 /api/admin/core-update/check인 sequence를 가진 버튼 찾기
      const checkUpdateBtn = allButtons.find((btn: any) => {
        const action = btn.actions?.[0];
        if (action?.handler !== 'sequence') return false;
        return action.actions?.some(
          (a: any) => a.handler === 'apiCall' && a.target === '/api/admin/core-update/check',
        );
      });
      expect(checkUpdateBtn).toBeDefined();

      const sequenceAction = checkUpdateBtn.actions[0];
      const apiCallAction = sequenceAction.actions.find((a: any) => a.handler === 'apiCall');

      // onSuccess의 openModal이 target 형식을 사용하는지 검증
      const openModalInSuccess = apiCallAction.onSuccess.find(
        (a: any) => a.handler === 'openModal',
      );
      expect(openModalInSuccess).toBeDefined();
      expect(openModalInSuccess.target).toBe('core_update_result_modal');
      // params.id 형식이 아닌 target 형식이어야 함 (params.id는 모달 ID가 undefined로 전달됨)
      expect(openModalInSuccess.params?.id).toBeUndefined();
    });
  });

  describe('코어 변경사항 모달', () => {
    let modal: any;

    beforeEach(() => {
      modal = loadPartial('admin_settings/_modal_core_changelog.json');
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('모달 ID가 core_changelog_modal이다', () => {
      expect(modal.id).toBe('core_changelog_modal');
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('모달 사이즈가 lg이다', () => {
      expect(modal.props.size).toBe('lg');
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('빈 상태 메시지가 if 조건으로 제어된다', () => {
      const emptyDiv = findInTree(modal.children, (n: any) =>
        n.if === '{{!$parent._local.coreChangelog || $parent._local.coreChangelog.length === 0}}'
      );
      expect(emptyDiv).toBeDefined();
      expect(emptyDiv.text).toBe('$t:admin.settings.info.no_changelog');
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('3단 iteration 구조를 갖는다 (entry → category → items)', () => {
      // 1단: coreChangelog entries ($parent._local 경로 사용 - 모달 컨텍스트)
      const entryIteration = findInTree(modal.children, (n: any) =>
        n.iteration?.source === '$parent._local.coreChangelog'
      );
      expect(entryIteration).toBeDefined();
      expect(entryIteration.iteration.item_var).toBe('entry');

      // 2단: categories
      const categoryIteration = findInTree(entryIteration.children, (n: any) =>
        n.iteration?.source === 'entry.categories'
      );
      expect(categoryIteration).toBeDefined();
      expect(categoryIteration.iteration.item_var).toBe('category');

      // 3단: items
      const itemIteration = findInTree(categoryIteration.children, (n: any) =>
        n.iteration?.source === 'category.items'
      );
      expect(itemIteration).toBeDefined();
      expect(itemIteration.iteration.item_var).toBe('changeItem');
      expect(String(itemIteration.text)).toContain('changeItem'); // 7.2.1: 표기 기호(** ·백틱)를 빼고 보인다 — changelog-item-plain-text.test.ts
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('버전과 날짜 표시 영역이 있다', () => {
      const entryIteration = findInTree(modal.children, (n: any) =>
        n.iteration?.source === '$parent._local.coreChangelog'
      );
      const versionSpan = findInTree(entryIteration.children, (n: any) =>
        n.text === 'v{{entry.version}}'
      );
      expect(versionSpan).toBeDefined();

      const dateSpan = findInTree(entryIteration.children, (n: any) =>
        n.text === '{{entry.date}}'
      );
      expect(dateSpan).toBeDefined();
      expect(dateSpan.if).toBe('{{entry.date}}');
    });
  });

  describe('코어 업데이트 안내 모달', () => {
    let modal: any;

    beforeEach(() => {
      modal = loadPartial('admin_settings/_modal_core_update_guide.json');
    });

    // @scenario surface=guide_modal
    // @effects guide_shows_command
    it('모달 ID가 core_update_guide_modal이다', () => {
      expect(modal.id).toBe('core_update_guide_modal');
    });

    // @scenario surface=guide_modal
    // @effects guide_shows_command
    it('모달 사이즈가 md이다', () => {
      expect(modal.props.size).toBe('md');
    });

    // @scenario surface=guide_modal
    // @effects guide_shows_command
    it('경고 아이콘(triangle-exclamation)이 포함되어 있다', () => {
      const icon = findInTree(modal.children, (n: any) =>
        n.name === 'Icon' && n.props?.name === 'triangle-exclamation'
      );
      expect(icon).toBeDefined();
    });

    // @scenario surface=guide_modal
    // @effects guide_shows_command
    it('터미널 명령어 표시 영역이 있다 — 서버가 이 서버의 PHP 경로로 만든 명령을 먼저 쓰고, 옛 응답은 언어 키로 보인다 (7.2.3)', () => {
      const commandText = findInTree(modal.children, (n: any) => n.id === 'core_update_guide_cmd');
      expect(commandText).toBeDefined();
      expect(commandText.props.className).toContain('font-mono');
      expect(commandText.text).toContain('_computed.coreUpdateCommands?.update');
      expect(commandText.text).toContain("$t('admin.settings.info.update_guide_cmd')");
      expect(commandText.text).not.toMatch(/sudo/);
    });

    // @scenario surface=guide_modal
    // @effects guide_shows_command
    it('경고 시맨틱 자산(alert-warning)이 있다', () => {
      const warningDiv = findInTree(modal.children, (n: any) =>
        n.props?.className?.includes('alert-warning')
      );
      expect(warningDiv).toBeDefined();
    });
  });
});

// ============================================================
// 2. 렌더링 검증 테스트
// ============================================================

describe('코어 업데이트 레이아웃 렌더링', () => {
  let registry: ComponentRegistry;

  beforeEach(() => {
    registry = setupTestRegistry();
  });

  afterEach(() => {
    (registry as any).registry = {};
  });

  describe('Admin Maintenance 페이지 렌더링', () => {
    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('제목, 메시지, 설명이 렌더링된다', async () => {
      const layout = loadAdminLayout('errors/maintenance.json');
      const contentLayout = {
        version: '1.0.0',
        layout_name: 'maintenance_test',
        slots: {
          content: layout.slots.content,
        },
      };

      const testUtils = createLayoutTest(contentLayout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('시스템 점검 중')).toBeInTheDocument();
      expect(screen.getByText('현재 시스템 업데이트가 진행 중입니다.')).toBeInTheDocument();
      expect(screen.getByText('잠시 후 다시 접속해 주세요.')).toBeInTheDocument();

      testUtils.cleanup();
    });

    // @scenario surface=admin_maintenance
    // @effects maintenance_page_structure
    it('spinning gear 아이콘이 렌더링된다', async () => {
      const layout = loadAdminLayout('errors/maintenance.json');
      const contentLayout = {
        version: '1.0.0',
        layout_name: 'maintenance_icon_test',
        slots: {
          content: layout.slots.content,
        },
      };

      const testUtils = createLayoutTest(contentLayout, {
        translations,
      });

      await testUtils.render();

      const icon = screen.getByTestId('icon-gear');
      expect(icon).toBeInTheDocument();

      testUtils.cleanup();
    });
  });

  describe('업데이트 확인 결과 모달 렌더링', () => {
    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('업데이트가 있을 때 업데이트 가능 섹션이 표시된다', async () => {
      const modal = loadPartial('admin_settings/_modal_core_update_result.json');
      const layout = {
        version: '1.0.0',
        layout_name: 'update_result_test',
        initLocal: {
          coreUpdateInfo: {
            update_available: true,
            current_version: '1.0.0',
            latest_version: '1.1.0',
          },
        },
        slots: {
          content: replaceParentLocalRefs(modal.children),
        },
      };

      const testUtils = createLayoutTest(layout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('1.0.0')).toBeInTheDocument();
      expect(screen.getByText('1.1.0')).toBeInTheDocument();
      expect(screen.getByText('새로운 업데이트가 있습니다.')).toBeInTheDocument();

      testUtils.cleanup();
    });

    // @scenario surface=result_modal
    // @effects update_result_reflects_availability
    it('업데이트가 없을 때 최신 버전 메시지가 표시된다', async () => {
      const modal = loadPartial('admin_settings/_modal_core_update_result.json');
      const layout = {
        version: '1.0.0',
        layout_name: 'no_update_test',
        initLocal: {
          coreUpdateInfo: {
            update_available: false,
            current_version: '1.1.0',
            latest_version: '1.1.0',
          },
        },
        slots: {
          content: replaceParentLocalRefs(modal.children),
        },
      };

      const testUtils = createLayoutTest(layout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('현재 최신 버전을 사용 중입니다.')).toBeInTheDocument();

      testUtils.cleanup();
    });
  });

  describe('변경사항 모달 렌더링', () => {
    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('changelog 데이터가 없을 때 빈 상태 메시지가 표시된다', async () => {
      const modal = loadPartial('admin_settings/_modal_core_changelog.json');
      const layout = {
        version: '1.0.0',
        layout_name: 'changelog_empty_test',
        initLocal: {
          coreChangelog: [],
        },
        slots: {
          content: replaceParentLocalRefs(modal.children),
        },
      };

      const testUtils = createLayoutTest(layout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('변경사항 정보가 없습니다.')).toBeInTheDocument();

      testUtils.cleanup();
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('changelog 데이터로 버전별 변경사항이 렌더링된다', async () => {
      const modal = loadPartial('admin_settings/_modal_core_changelog.json');
      const layout = {
        version: '1.0.0',
        layout_name: 'changelog_render_test',
        initLocal: {
          coreChangelog: sampleChangelog,
        },
        slots: {
          content: replaceParentLocalRefs(modal.children),
        },
      };

      const testUtils = createLayoutTest(layout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('v1.1.0')).toBeInTheDocument();
      expect(screen.getByText('2026-03-05')).toBeInTheDocument();
      expect(screen.getByText('Added')).toBeInTheDocument();
      expect(screen.getByText('코어 업데이트 기능 추가')).toBeInTheDocument();
      expect(screen.getByText('유지보수 모드 지원')).toBeInTheDocument();
      expect(screen.getByText('Fixed')).toBeInTheDocument();
      expect(screen.getByText('설정 저장 버그 수정')).toBeInTheDocument();

      testUtils.cleanup();
    });

    // @scenario surface=changelog_modal
    // @effects changelog_renders_versions
    it('여러 버전의 changelog가 모두 렌더링된다', async () => {
      const modal = loadPartial('admin_settings/_modal_core_changelog.json');
      const layout = {
        version: '1.0.0',
        layout_name: 'changelog_multi_test',
        initLocal: {
          coreChangelog: multiVersionChangelog,
        },
        slots: {
          content: replaceParentLocalRefs(modal.children),
        },
      };

      const testUtils = createLayoutTest(layout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('v1.2.0')).toBeInTheDocument();
      expect(screen.getByText('v1.1.0')).toBeInTheDocument();
      expect(screen.getByText('신규 기능 X 추가')).toBeInTheDocument();
      expect(screen.getByText('기존 기능 Y 변경')).toBeInTheDocument();
      expect(screen.getByText('버그 Z 수정')).toBeInTheDocument();
      expect(screen.getByText('버그 W 수정')).toBeInTheDocument();

      testUtils.cleanup();
    });
  });

  describe('업데이트 안내 모달 렌더링', () => {
    // @scenario surface=guide_modal
    // @effects guide_shows_command
    it('경고 메시지와 터미널 명령어가 렌더링된다', async () => {
      const modal = loadPartial('admin_settings/_modal_core_update_guide.json');
      const layout = {
        version: '1.0.0',
        layout_name: 'update_guide_test',
        slots: {
          content: modal.children,
        },
      };

      const testUtils = createLayoutTest(layout, {
        translations,
      });

      await testUtils.render();

      expect(screen.getByText('서버 터미널에서 실행하세요.')).toBeInTheDocument();
      expect(screen.getByText('$ sudo php artisan core:update')).toBeInTheDocument();
      expect(screen.getByTestId('icon-triangle-exclamation')).toBeInTheDocument();

      testUtils.cleanup();
    });
  });
});
