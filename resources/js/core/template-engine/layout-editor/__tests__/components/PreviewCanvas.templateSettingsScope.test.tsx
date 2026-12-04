/**
 * PreviewCanvas — 설정 화면 미리보기의 적재와 적용 범위 (공개 #167)
 *
 * 편집기는 라우터 매칭을 거치지 않아 `routeChange` 가 한 번도 발행되지 않는다. 그래서 그 핸들러가
 * 부르던 ① 설정 묶음 적재 ② 설정 문구 적재 ③ 설정 CSS 적용 범위 토글을 **이 캔버스가 직접** 불러야
 * 한다. 빠지면 운영자에게 이렇게 보인다 — ①이 빠지면 미리보기 본문이 통째로 비고, ②가 빠지면 글자가
 * 부품에 박힌 대체 문구로 뜨고, ③이 빠지면 가두기가 적용되지 않은 제3자 템플릿의 설정 CSS 가 편집기에
 * 머무는 동안 켜진 채 남아 편집기 화면 배치를 덮는다(다른 템플릿을 더 고르면 누적).
 */

import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import React from 'react';
import { render, waitFor, cleanup } from '@testing-library/react';
import { LayoutEditorProvider, useLayoutEditor } from '../../LayoutEditorContext';
import { EditorModalProvider } from '../../EditorModalContext';
import { PreviewCanvas } from '../../components/PreviewCanvas';
import { TranslationProvider } from '../../../TranslationContext';
import { TranslationEngine } from '../../../TranslationEngine';
import { ComponentRegistry } from '../../../ComponentRegistry';
import { getModuleAssetLoader } from '../../../../modules';
import { resetTemplateSettingsLanguageCache } from '../../../../support/templateSettingsLang';
import { getApiClient } from '../../../../api/ApiClient';

/** 실물 싱글톤에 스파이를 건다 — 모듈 모킹보다 적재 계약을 그대로 잰다 */
const assetLoader = getModuleAssetLoader();

let dispatchRef: ((action: any) => void) | null = null;

/** 마운트 시 selectedRoute 를 설정하고 dispatch 를 밖으로 내보내는 테스트 헬퍼 */
function SelectRoute({ path, layoutName }: { path: string; layoutName: string }): null {
  const { dispatch } = useLayoutEditor();
  dispatchRef = dispatch;
  React.useEffect(() => {
    dispatch({ type: 'SELECT_ROUTE', route: { path, layoutName } });
  }, [dispatch, path, layoutName]);
  return null;
}

describe('PreviewCanvas — 설정 화면 미리보기', () => {
  let originalG7Core: any;
  let requested: string[];
  let applyScope: ReturnType<typeof vi.spyOn>;
  let loadSettingsBundle: ReturnType<typeof vi.spyOn>;
  /** 문구는 `ApiClient`(axios)로 받는다 — 전역 fetch 모형에는 잡히지 않는다 */
  let apiGet: ReturnType<typeof vi.spyOn>;

  function installFetchMock(): void {
    (global as any).fetch = vi.fn(async (url: string) => {
      requested.push(String(url));

      if (String(url).includes('/editor-assets')) {
        return {
          ok: true,
          json: async () => ({
            data: { identifier: 'sirsoft-basic', js: [], css: [], manifest_present: true },
          }),
        };
      }
      if (String(url).includes('/components.json')) {
        return {
          ok: true,
          json: async () => ({
            version: '1.0.0',
            templateId: 'sirsoft-basic',
            components: { basic: [], composite: [], layout: [] },
          }),
        };
      }
      if (String(url).includes('/settings/lang/')) {
        return { ok: true, status: 200, json: async () => ({ success: true, data: {} }) };
      }
      if (String(url).includes('/lang/')) {
        return { ok: true, json: async () => ({}) };
      }
      if (String(url).includes('/api/layouts/') || String(url).includes('/editor/layout/')) {
        return {
          ok: true,
          json: async () => ({
            data: { components: [{ type: 'basic', name: 'Div', props: {} }] },
          }),
        };
      }
      return { ok: false, status: 404, json: async () => ({}) };
    });
  }

  beforeEach(() => {
    ComponentRegistry.resetInstance();
    resetTemplateSettingsLanguageCache();
    requested = [];
    originalG7Core = (window as any).G7Core;
    (window as any).G7Core = { t: (k: string) => k };
    (window as any).G7Config = { templateId: 'sirsoft-admin_basic', locale: 'ko', cache_version: 5 };
    (window as any).SirsoftBasic = {};

    applyScope = vi.spyOn(assetLoader, 'applyTemplateSettingsCssScope')
      .mockReturnValue({ enabled: 0, disabled: 0 });
    loadSettingsBundle = vi.spyOn(assetLoader, 'loadTemplateSettingsBundle')
      .mockResolvedValue(undefined);
    apiGet = vi.spyOn(getApiClient(), 'get').mockResolvedValue({ data: {} } as any);
    installFetchMock();
  });

  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
    (window as any).G7Core = originalG7Core;
    delete (window as any).G7Config;
    delete (window as any).SirsoftBasic;
    delete (window as any).__templateApp;
    ComponentRegistry.resetInstance();
    resetTemplateSettingsLanguageCache();
  });

  function renderCanvas(path: string, layoutName: string) {
    const engine = new TranslationEngine();
    return render(
      React.createElement(TranslationProvider, {
        translationEngine: engine,
        translationContext: { templateId: 'sirsoft-admin_basic', locale: 'ko' },
        children: React.createElement(LayoutEditorProvider, {
          templateIdentifier: 'sirsoft-basic',
          initialLocale: 'ko',
          children: React.createElement(
            EditorModalProvider,
            null,
            React.createElement(SelectRoute, { path, layoutName }),
            React.createElement(PreviewCanvas),
          ),
        }),
      }),
    );
  }

  // @scenario case=settings_bundle_load
  // @effects settings_css_scope_follows_editor_canvas
  it('설정 화면을 고르면 그 템플릿을 적용 범위 주인으로 선언한다', async () => {
    renderCanvas('/admin/templates/sirsoft-basic/settings', 'sirsoft-basic.template_settings');

    await waitFor(() => expect(applyScope).toHaveBeenCalledWith('sirsoft-basic'));
    await waitFor(() => expect(loadSettingsBundle).toHaveBeenCalledWith('sirsoft-basic'));
  });

  // @scenario case=settings_bundle_load
  // @effects settings_css_scope_follows_editor_canvas
  it('설정 화면이 아닌 레이아웃을 고르면 적용 범위를 끈다 — 편집기에 머무는 동안 남지 않게', async () => {
    renderCanvas('/admin/templates/sirsoft-basic/settings', 'sirsoft-basic.template_settings');
    await waitFor(() => expect(applyScope).toHaveBeenCalledWith('sirsoft-basic'));

    applyScope.mockClear();
    dispatchRef?.({ type: 'SELECT_ROUTE', route: { path: '/admin', layoutName: 'dashboard' } });

    await waitFor(() => expect(applyScope).toHaveBeenCalledWith(null));
  });

  // @scenario case=settings_bundle_load
  // @effects settings_strings_loaded_for_editor_canvas
  it('설정 화면 문구도 같은 시점에 관리자 경로로 받는다 — 미리보기 글자가 대체 문구로 뜨지 않게', async () => {
    renderCanvas('/admin/templates/sirsoft-basic/settings', 'sirsoft-basic.template_settings');

    await waitFor(() => expect(
      apiGet.mock.calls.some(
        (call: unknown[]) => String(call[0]).includes('/api/admin/templates/sirsoft-basic/settings/lang/ko'),
      ),
    ).toBe(true));
  });

  // @scenario case=settings_bundle_load
  // @effects settings_css_scope_follows_editor_canvas
  it('보통 레이아웃만 보는 동안에는 설정 묶음·문구를 받지 않는다', async () => {
    renderCanvas('/admin', 'dashboard');

    await waitFor(() => expect(applyScope).toHaveBeenCalledWith(null));
    expect(loadSettingsBundle).not.toHaveBeenCalled();
    expect(
      apiGet.mock.calls.some((call: unknown[]) => String(call[0]).includes('/settings/lang/')),
    ).toBe(false);
  });
});
