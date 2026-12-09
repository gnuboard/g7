/**
 * @file admin-bootstrap-cache-banner.test.tsx
 * @description 모듈·플러그인 목록의 「캐시 미생성」 경고 배너 렌더 테스트
 *
 * 메모리가 모자라거나 굽기가 실패해 라우트·설정 캐시가 없으면 서버가 `bootstrap_cache.unavailable` 로 알린다.
 * 배너는 항목마다 캐시 이름·사유·한 번 실행할 명령을 보인다. 사유 문구는 반복 안에서 식으로 고른다 —
 * `insufficient_memory` 면 한도를 넣은 `$t('…reason_insufficient_memory', {limit})`, 그 밖은 `reason_other`.
 * 식 안 번역을 글자 이어붙이기(`'$t:…|limit=' + …`)로 만들면 규정 위반이고 로케일마다 어순이 깨지므로
 * `$t(key, {…})` 로 바꿨다 — 그 식이 반복 문맥에서 실제 문구로 해소되는지 실제 굽기 산출 레이아웃으로 잠근다.
 *
 * @scenario-manifest tests/scenarios/shared-hosting-memory-guard-parity.yaml
 */

import React from 'react';
import { describe, it, expect, afterEach } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createLayoutTest, screen } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';

type Json = Record<string, any>;

const LAYOUTS = ['admin_module_list', 'admin_plugin_list'] as const;

const extKo = JSON.parse(readFileSync(resolve(__dirname, '../../lang/partial/ko/extensions.json'), 'utf-8'));
const extEn = JSON.parse(readFileSync(resolve(__dirname, '../../lang/partial/en/extensions.json'), 'utf-8'));

/**
 * id 로 노드를 찾는다.
 *
 * @param node 탐색할 트리
 * @param id 노드 id
 * @returns 찾은 노드 (없으면 null)
 */
function findNodeById(node: unknown, id: string): Json | null {
  if (Array.isArray(node)) {
    for (const child of node) {
      const hit = findNodeById(child, id);
      if (hit) return hit;
    }
    return null;
  }
  if (node && typeof node === 'object') {
    const obj = node as Json;
    if (obj.id === id) return obj;
    for (const value of Object.values(obj)) {
      const hit = findNodeById(value, id);
      if (hit) return hit;
    }
  }
  return null;
}

/**
 * 태그를 그대로 그리는 시험 컴포넌트.
 *
 * @param tag HTML 태그
 * @returns 컴포넌트
 */
const Pass = (tag: string): React.FC<any> => ({ children, className, text, role }) =>
  React.createElement(tag, { className, role }, children ?? text);

/** 배너가 쓰는 기본 컴포넌트만 등록한다. */
function setupRegistry(): ComponentRegistry {
  const registry = ComponentRegistry.getInstance();
  (registry as any).registry = {
    Div: { component: Pass('div'), metadata: { name: 'Div', type: 'basic' } },
    P: { component: Pass('p'), metadata: { name: 'P', type: 'basic' } },
    Span: { component: Pass('span'), metadata: { name: 'Span', type: 'basic' } },
    Code: { component: Pass('code'), metadata: { name: 'Code', type: 'basic' } },
    Button: { component: Pass('button'), metadata: { name: 'Button', type: 'basic' } },
    Icon: { component: () => null, metadata: { name: 'Icon', type: 'basic' } },
    // 엔진이 최상위를 Fragment 로 감싼다 — 없으면 아무것도 그려지지 않는다
    Fragment: { component: ({ children }: { children?: React.ReactNode }) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } },
  };
  return registry;
}

/**
 * 실제 레이아웃의 배너 노드와 그 데이터 소스만으로 시험 화면을 렌더한다.
 *
 * @param layoutName 레이아웃 이름
 * @param unavailable 서버가 보낸 미생성 캐시 목록
 * @param locale 로케일
 * @returns 테스트 도구
 */
async function renderBanner(layoutName: string, unavailable: Json[], locale: 'ko' | 'en' = 'ko') {
  const layout = JSON.parse(readFileSync(resolve(__dirname, `../../layouts/${layoutName}.json`), 'utf-8'));
  const banner = findNodeById(layout, 'bootstrap_cache_banner_wrapper');
  expect(banner, `${layoutName} 에 캐시 미생성 배너가 있어야 한다`).toBeTruthy();
  const source = (layout.data_sources as Json[]).find((ds) => ds.id === 'auto_deactivated_banner');
  expect(source, `${layoutName} 에 배너 데이터 소스가 있어야 한다`).toBeTruthy();

  const t = createLayoutTest(
    { version: '1.0.0', layout_name: `${layoutName}_bootstrap_cache_banner_test`, data_sources: [source], components: [banner] },
    { componentRegistry: setupRegistry(), translations: { extensions: locale === 'ko' ? extKo : extEn }, locale },
  );
  t.mockApi('auto_deactivated_banner', {
    response: { data: { items: { modules: [], plugins: [], templates: [] }, current_core_version: '7.2.2', bootstrap_cache: { unavailable } } },
  });
  await t.render();
  await t.waitForDataSource('auto_deactivated_banner');
  return t;
}

describe.each(LAYOUTS)('%s — 캐시 미생성 경고 배너', (layoutName) => {
  let t: Awaited<ReturnType<typeof renderBanner>> | null = null;

  afterEach(() => {
    t?.cleanup();
    t = null;
  });

  // @scenario case=banner_reason_translated_with_limit
  // @effects bootstrap_cache_unavailable_is_reported
  it('메모리 부족 사유는 한도를 넣은 번역 문구로, 그 밖의 사유는 일반 문구로 보인다', async () => {
    t = await renderBanner(layoutName, [
      { cache: 'routes', at: '2026-12-07T06:11:41+00:00', reason: 'insufficient_memory', limit: '128M', command: 'php artisan route:cache' },
      { cache: 'config', at: '2026-12-07T06:11:42+00:00', reason: 'bake_failed', limit: '128M', command: 'php artisan config:cache' },
    ]);

    const expectedMemory = (extKo.bootstrap_cache_banner.reason_insufficient_memory as string).replace('{{limit}}', '128M');
    expect(screen.getByText(expectedMemory)).toBeTruthy();
    expect(screen.getByText(extKo.bootstrap_cache_banner.reason_other)).toBeTruthy();
    expect(screen.getByText(extKo.bootstrap_cache_banner.title)).toBeTruthy();
    expect(screen.getByText('php artisan route:cache')).toBeTruthy();
    expect(screen.getByText('php artisan config:cache')).toBeTruthy();

    // 키 원문·이어붙이기 잔재가 화면에 남지 않는다
    const text = document.body.textContent ?? '';
    expect(text).not.toContain('bootstrap_cache_banner.');
    expect(text).not.toContain('|limit=');
  });

  // @scenario case=banner_reason_translated_with_limit
  // @effects bootstrap_cache_unavailable_is_reported
  it('영어에서도 한도가 문구 안 제자리에 들어간다', async () => {
    t = await renderBanner(layoutName, [
      { cache: 'routes', at: '2026-12-07T06:11:41+00:00', reason: 'insufficient_memory', limit: '64M', command: 'php artisan route:cache' },
    ], 'en');

    expect(screen.getByText((extEn.bootstrap_cache_banner.reason_insufficient_memory as string).replace('{{limit}}', '64M'))).toBeTruthy();
  });

  // @scenario case=banner_copy_button_below_on_narrow_screens
  // @effects bootstrap_cache_unavailable_is_reported
  it('좁은 화면(portable)에서는 명령 칸이 한 줄을 다 써 「복사」가 아래로 내려간다 (와이어프레임 §5-2)', () => {
    const layout = JSON.parse(readFileSync(resolve(__dirname, `../../layouts/${layoutName}.json`), 'utf-8'));
    const banner = findNodeById(layout, 'bootstrap_cache_banner_wrapper');
    const codes: Json[] = [];
    const walk = (n: unknown): void => {
      if (Array.isArray(n)) return n.forEach(walk);
      if (n && typeof n === 'object') {
        const o = n as Json;
        if (o.name === 'Code') codes.push(o);
        Object.values(o).forEach(walk);
      }
    };
    walk(banner);

    expect(codes, '배너에 명령 칸이 한 개(반복 원형) 있어야 한다').toHaveLength(1);
    // 넓은 화면: 명령 칸이 남는 폭을 채우고 「복사」가 옆에 선다
    expect(codes[0].props.className).toContain('flex-1');
    // 좁은 화면: 같은 축만 바꿔 한 줄 전체를 쓰게 한다 — flex-wrap 으로 「복사」가 다음 줄로 내려간다
    const merge: string = codes[0].responsive?.portable?.classMerge ?? '';
    expect(merge.split(/\s+/)).toEqual(expect.arrayContaining(['flex-none', 'w-full']));
  });

  // @scenario case=banner_copy_button_copies_the_shown_command
  // @effects bootstrap_cache_unavailable_is_reported
  it('「복사」는 화면에 보이는 그 명령을 클립보드로 보낸다 (와이어프레임 §5-1)', () => {
    const layout = JSON.parse(readFileSync(resolve(__dirname, `../../layouts/${layoutName}.json`), 'utf-8'));
    const banner = findNodeById(layout, 'bootstrap_cache_banner_wrapper');
    const codes: Json[] = [];
    const buttons: Json[] = [];
    const walk = (n: unknown): void => {
      if (Array.isArray(n)) return n.forEach(walk);
      if (n && typeof n === 'object') {
        const o = n as Json;
        if (o.name === 'Code') codes.push(o);
        if (o.name === 'Button') buttons.push(o);
        Object.values(o).forEach(walk);
      }
    };
    walk(banner);

    expect(codes).toHaveLength(1);
    expect(buttons, '배너에 「복사」 단추가 한 개(반복 원형) 있어야 한다').toHaveLength(1);
    const click = (buttons[0].actions as Json[] | undefined)?.find((a) => a.type === 'click');
    expect(click, '「복사」 단추에 클릭 동작이 있어야 한다').toBeTruthy();
    expect(click!.handler).toBe('copyMarkupToClipboard');
    // 복사 내용이 명령 칸이 보여 주는 식과 같아야 한다 — 다르면 보이는 것과 다른 것이 복사된다
    expect(codes[0].text).toBe('{{cache_entry.command}}');
    expect(click!.params.content).toBe(codes[0].text);
    expect(click!.params.successMessage).toBe('$t:extensions.bootstrap_cache_banner.copied');
    expect(click!.params.failureMessage).toBe('$t:extensions.bootstrap_cache_banner.copy_failed');
  });

  // @scenario case=status_empty_block_when_baked
  // @effects bootstrap_cache_unavailable_is_reported
  it('미생성 캐시가 없으면 배너를 그리지 않는다', async () => {
    t = await renderBanner(layoutName, []);

    expect(screen.queryByText(extKo.bootstrap_cache_banner.title)).toBeNull();
    expect(screen.queryByRole('alert')).toBeNull();
  });
});
