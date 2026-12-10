// e2e:allow 부팅 적재 0·레이아웃 분기·실패 시 전환 완료는 적재 함수 호출을 세야 재현되는 경로라 단위로 잠근다 — 라이브 적재는 tests/Playwright/specs/admin/template-settings-lazy-load.spec.ts
/**
 * TemplateApp — 설정 화면 묶음은 부팅이 아니라 화면 진입 때 싣는다 (공개 #167)
 *
 * 종전에는 `loadExtensionAssets()` 가 설치된 전 템플릿의 설정 묶음을 부팅 때 전부 실어, 관리자 화면
 * 어디서나 다른 템플릿의 `settings.css` 가 함께 실렸다. 이제는 `routeChange` 의 레이아웃 이름이
 * `{식별자}.template_settings` 일 때 그 템플릿 것만 싣고, 적재를 렌더 전에 기다린다.
 *
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { TemplateApp } from '../TemplateApp';
import type { TemplateAppConfig } from '../TemplateApp';

const mockApiClient = {
    post: vi.fn().mockResolvedValue({}),
    get: vi.fn().mockResolvedValue({}),
    removeToken: vi.fn(),
    setToken: vi.fn(),
    getToken: vi.fn().mockReturnValue(null),
    setOnUnauthorized: vi.fn(),
};

vi.mock('../api/ApiClient', () => ({
    getApiClient: () => mockApiClient,
}));

const { routerBus } = vi.hoisted(() => ({
    routerBus: { handlers: new Map<string, Array<(...args: any[]) => any>>() },
}));

import { getModuleAssetLoader } from '../modules';

/** 실물 싱글톤에 스파이를 건다 — 모듈 모킹보다 적재 계약을 그대로 잰다 */
const assetLoader = getModuleAssetLoader();

const { sharedActionDispatcher } = vi.hoisted(() => ({
    sharedActionDispatcher: {
        setNavigate: vi.fn(),
        setGlobalState: vi.fn(),
        setDefaultContext: vi.fn(),
        setGlobalStateUpdater: vi.fn(),
        registerHandler: vi.fn(),
        createHandler: vi.fn(() => vi.fn()),
        isPreviewMode: vi.fn(() => false),
        setPreviewMode: vi.fn(),
        customHandlers: new Map<string, unknown>(),
    },
}));

/** 렌더 호출 순서 기록 — 적재가 렌더보다 먼저 끝났는지 본다 */
const { renderOrder } = vi.hoisted(() => ({ renderOrder: [] as string[] }));

vi.mock('../template-engine', () => ({
    initTemplateEngine: vi.fn().mockResolvedValue(undefined),
    renderTemplate: vi.fn().mockImplementation(async () => {
        renderOrder.push('render');
    }),
    destroyTemplate: vi.fn(),
    releaseTemplateRoot: vi.fn(),
    updateTemplateData: vi.fn(),
    getActionDispatcher: vi.fn().mockReturnValue(sharedActionDispatcher),
    // 렌더 뒤 데이터 소스 단계가 동적 import 로 가져온다 — 없으면 **정상 이동이 그 자리에서 throw 해
    // 오류 화면 경로로 끝난다**(공개 #167 라운드 7 실측).
    DataSourceManager: vi.fn(function (this: any) {
        this.setGlobalHeaders = vi.fn();
        this.filterByCondition = vi.fn((sources: unknown[]) => sources ?? []);
        this.fetchDataSourcesWithResults = vi.fn().mockResolvedValue({});
        this.subscribeWebSockets = vi.fn().mockReturnValue([]);
        this.unsubscribeWebSockets = vi.fn();
        this.resolveRequestPath = vi.fn((path: string) => path);
    }),
    getState: vi.fn().mockReturnValue({
        actionDispatcher: sharedActionDispatcher,
        reactRoot: null,
        currentLayoutJson: null,
    }),
}));

vi.mock('../routing/Router', () => ({
    Router: vi.fn(function (this: any) {
        this.loadRoutes = vi.fn().mockResolvedValue(undefined);
        this.setRoutes = vi.fn();
        this.on = vi.fn((event: string, handler: (...args: any[]) => any) => {
            const list = routerBus.handlers.get(event) ?? [];
            list.push(handler);
            routerBus.handlers.set(event, list);
        });
        this.match = vi.fn((path: string) => ({ route: { path, layout: 'home', meta: {} }, params: {} }));
        this.navigateToCurrentPath = vi.fn();
        this.getRoutes = vi.fn().mockReturnValue([]);
    }),
}));

vi.mock('../template-engine/LayoutLoader', () => ({
    LayoutLoaderError: class extends Error {},
    LayoutLoader: vi.fn(function (this: any) {
        this.loadLayout = vi.fn().mockResolvedValue({ components: [] });
        this.setCacheVersion = vi.fn();
        this.clearCache = vi.fn();
        this.setLocale = vi.fn();
    }),
}));

vi.mock('../template-engine/ComponentRegistry', () => {
    const mockInstance = {
        loadComponents: vi.fn().mockResolvedValue(undefined),
        getComponent: vi.fn().mockReturnValue(() => null),
        hasComponent: vi.fn().mockReturnValue(true),
        // 렌더 뒤 「등록되지 않은 부품」 집계가 부른다(`TemplateApp.reportMissingExtensionComponents`).
        // 없으면 **정상 이동이 렌더 뒤에 throw 해 오류 화면 경로로 끝난다** — 그러면 이 파일의 적용 범위
        // 단정이 「정상 이동」이 아니라 오류 경로를 재게 된다(공개 #167 라운드 7 에서 실측).
        getMissingExtensionComponents: vi.fn().mockReturnValue([]),
        getInstance: vi.fn(),
    };
    mockInstance.getInstance.mockReturnValue(mockInstance);

    return { ComponentRegistry: { getInstance: vi.fn(() => mockInstance) } };
});

/** 정상 JSON 응답 */
function ok(data: Record<string, unknown> = {}): Response {
    return { ok: true, status: 200, json: async () => ({ success: true, data }) } as unknown as Response;
}

const config: TemplateAppConfig = {
    templateId: 'sirsoft-admin_basic',
    templateType: 'admin',
    locale: 'ko',
    debug: false,
};

/**
 * routeChange 핸들러를 전부 실행합니다.
 *
 * @param layout 라우트 레이아웃 이름
 * @return Promise<void>
 */
async function navigate(layout: string): Promise<void> {
    const handlers = routerBus.handlers.get('routeChange') ?? [];
    await Promise.all(handlers.map((handler) => handler({
        path: '/admin/x', layout, meta: {}, params: {}, query: {},
    })));
}

/**
 * 라우터가 `routeChange` 대신 내는 전환 길의 핸들러를 전부 실행합니다.
 *
 * `Router.executeNavigation()` 은 맞는 라우트가 없으면 `routeNotFound` 만 내고 `routeChange` 는 내지
 * 않습니다(배타적). 그래서 이 길로 온 이동은 `handleRouteChange()` 의 적용 범위 전환을 거치지 않습니다.
 *
 * @param event 라우터 이벤트 이름
 * @param payload 핸들러 인자
 * @return Promise<void>
 */
async function emitRouterEvent(event: string, payload: unknown): Promise<void> {
    const handlers = routerBus.handlers.get(event) ?? [];
    await Promise.all(handlers.map((handler) => handler(payload)));
}

describe('TemplateApp 설정 화면 묶음 적재 시점', () => {
    let loadBundle: ReturnType<typeof vi.spyOn>;
    let loadSettingsBundle: ReturnType<typeof vi.spyOn>;
    let applyScope: ReturnType<typeof vi.spyOn>;
    let reapplyScope: ReturnType<typeof vi.spyOn>;

    beforeEach(() => {
        document.body.innerHTML = '<div id="app"></div>';
        vi.clearAllMocks();
        routerBus.handlers.clear();
        renderOrder.length = 0;

        loadBundle = vi.spyOn(assetLoader, 'loadBundle').mockResolvedValue(undefined);
        loadSettingsBundle = vi.spyOn(assetLoader, 'loadTemplateSettingsBundle').mockResolvedValue(undefined);
        applyScope = vi.spyOn(assetLoader, 'applyTemplateSettingsCssScope').mockReturnValue({ enabled: 0, disabled: 0 });
        reapplyScope = vi.spyOn(assetLoader, 'reapplyTemplateSettingsCssScope').mockReturnValue({ enabled: 0, disabled: 0 });
        vi.spyOn(assetLoader, 'loadExtensionCssOverrides').mockResolvedValue(undefined);
        vi.spyOn(assetLoader, 'loadCustomAssets').mockResolvedValue(undefined);

        vi.stubGlobal('fetch', vi.fn().mockImplementation(() => Promise.resolve(ok({ routes: [] }))));
        (window as any).G7Config = { bundleUrls: { moduleJs: '/api/modules/bundle.js' }, cache_version: 7 };
    });

    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        delete (window as any).G7Config;
        delete (window as any).G7Core;
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('부팅은 설정 묶음을 싣지 않는다 — 종전 전수 선적재 경로가 사라졌다', async () => {
        const app = new TemplateApp(config);
        await app.init();
        expect(loadBundle).toHaveBeenCalled();
        expect(loadSettingsBundle).not.toHaveBeenCalled();
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('설정 화면 레이아웃으로 이동하면 그 템플릿 묶음만 싣는다', async () => {
        const app = new TemplateApp(config);
        await app.init();

        await navigate('sirsoft-basic.template_settings');

        expect(loadSettingsBundle).toHaveBeenCalledTimes(1);
        expect(loadSettingsBundle).toHaveBeenCalledWith('sirsoft-basic');
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('설정 화면이 아닌 레이아웃은 싣지 않는다', async () => {
        const app = new TemplateApp(config);
        await app.init();

        await navigate('admin/dashboard');
        await navigate('home');

        expect(loadSettingsBundle).not.toHaveBeenCalled();
    });


    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('이동마다 「지금 화면의 주인」을 CSS 적용 범위로 알린다 — 나간 뒤 남은 CSS 가 덮지 않게', async () => {
        const app = new TemplateApp(config);
        await app.init();

        applyScope.mockClear();
        reapplyScope.mockClear();

        await navigate('sirsoft-basic.template_settings');
        // 이동 시작 때 한 번 **그 화면의 주인으로 지정**하고, 적재가 끝난 뒤 한 번 **주인이 그대로일 때만**
        // 다시 켠다 — 두 번째가 무조건 적용이면 그 사이 오류 화면으로 빠진 경우를 되돌려 버린다.
        expect(applyScope.mock.calls.map((call: unknown[]) => call[0])).toEqual(['sirsoft-basic']);
        expect(reapplyScope.mock.calls.map((call: unknown[]) => call[0])).toEqual(['sirsoft-basic']);

        applyScope.mockClear();
        await navigate('admin/dashboard');
        expect(applyScope).toHaveBeenCalledWith(null);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('설정 화면에서 없는 주소로 이동해도 그 템플릿 설정 CSS 를 끈다 — 경로 없음 화면은 routeChange 를 거치지 않는다', async () => {
        const app = new TemplateApp(config);
        await app.init();

        await navigate('sirsoft-basic.template_settings');
        applyScope.mockClear();

        await emitRouterEvent('routeNotFound', '/admin/없는-주소');

        expect(applyScope).toHaveBeenCalledWith(null);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('레이아웃 이름이 없어 오류 화면으로 떨어지는 이동도 적용 범위를 먼저 끈다', async () => {
        const app = new TemplateApp(config);
        await app.init();

        await navigate('sirsoft-basic.template_settings');
        applyScope.mockClear();

        // `route.layout` 부재는 handleRouteChange 안에서 throw 되어 오류 화면으로 간다 —
        // 토글이 그 throw 뒤에 있으면 앞 화면 설정 CSS 가 켜진 채 남는다.
        await navigate('');

        expect(applyScope).toHaveBeenCalledWith(null);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('설정 화면 진입이 레이아웃 받기에서 실패해 오류 화면이 떠도 그 CSS 를 끈다', async () => {
        const app = new TemplateApp(config);
        await app.init();

        // 진입 토글은 켜고(주인 = 그 템플릿) 그 뒤 레이아웃 받기가 실패해 `catch` 가 오류 화면을 그린다.
        // 끄지 않으면 가두기 없는 제3자 템플릿의 설정 CSS 가 그 오류 화면 배치를 덮는다.
        (app as any).layoutLoader.loadLayout = vi.fn().mockRejectedValue(new Error('layout 500'));
        applyScope.mockClear();

        await navigate('sirsoft-basic.template_settings');

        expect(applyScope).toHaveBeenCalledWith('sirsoft-basic');
        expect(applyScope).toHaveBeenLastCalledWith(null);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('그 오류 화면 뒤에 끝난 적재는 적용 범위를 다시 켜지 않는다', async () => {
        let release: () => void = () => undefined;
        loadSettingsBundle.mockImplementationOnce(() => new Promise<void>((resolve) => {
            release = resolve;
        }));

        const app = new TemplateApp(config);
        await app.init();
        (app as any).layoutLoader.loadLayout = vi.fn().mockRejectedValue(new Error('layout 500'));

        // `showRouteError()` 는 화면 전환 세대를 올리지 않는다 — 세대 비교만으로는 이 길을 걸러내지
        // 못하고, 적용 범위를 끄지 않으면 늦게 끝난 적재가 오류 화면 위에 다시 켠다.
        const failing = navigate('sirsoft-basic.template_settings');
        await new Promise((resolve) => setTimeout(resolve, 0));
        reapplyScope.mockClear();
        release();
        await failing;
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(reapplyScope).toHaveBeenCalledWith('sirsoft-basic');
        // 로더는 「마지막으로 지정된 주인」이 그대로일 때만 되돌린다 — 오류 화면이 null 로 바꿨으므로 거부된다
        expect(applyScope).toHaveBeenLastCalledWith(null);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_css_disabled_on_error_screens
    it('설정 화면에서 인증 확인 불가 화면으로 떨어져도 그 템플릿 설정 CSS 를 끈다', async () => {
        const app = new TemplateApp(config);
        await app.init();

        await navigate('sirsoft-basic.template_settings');
        applyScope.mockClear();

        await emitRouterEvent('authUnavailable', { path: '/admin/users' });

        expect(applyScope).toHaveBeenCalledWith(null);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('밀린 이동의 적재가 늦게 끝나도 새 화면의 적용 범위를 되돌리지 않는다', async () => {
        let release: () => void = () => undefined;
        loadSettingsBundle.mockImplementationOnce(() => new Promise<void>((resolve) => {
            release = resolve;
        }));

        const app = new TemplateApp(config);
        await app.init();
        applyScope.mockClear();

        // 설정 화면으로 가는 처리를 띄워 둔 채(적재 보류) 다른 화면으로 이동한다
        const stale = navigate('sirsoft-basic.template_settings');
        await new Promise((resolve) => setTimeout(resolve, 0));
        await navigate('admin/dashboard');

        // 밀린 처리의 적재가 이제 끝난다 — 그 `.then()` 이 적용 범위를 되돌리면 안 된다
        applyScope.mockClear();
        release();
        await stale;
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(applyScope).not.toHaveBeenCalled();
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('적재가 끝날 때까지 화면 전환이 끝나지 않는다 — 부품 등록 전에 그려지지 않는다', async () => {
        let release: () => void = () => undefined;
        let settled = false;
        loadSettingsBundle.mockImplementation(() => new Promise<void>((resolve) => {
            release = resolve;
        }));

        const app = new TemplateApp(config);
        await app.init();

        const moving = navigate('sirsoft-basic.template_settings').then(() => {
            settled = true;
        });

        // 적재를 풀어 주기 전에는 이동 처리가 끝나지 않는다 — 여러 틱을 흘려 보내도 그대로다
        for (let i = 0; i < 5; i += 1) {
            await new Promise((resolve) => setTimeout(resolve, 0));
        }
        expect(settled).toBe(false);

        release();
        await moving;

        expect(settled).toBe(true);
    });

    // @scenario case=settings_bundle_load
    // @effects settings_bundles_loaded_on_admin
    it('적재 함수가 실패해도 화면 전환이 끝난다 — 설정 화면 하나가 관리자 화면 전체를 멈추지 않는다', async () => {
        loadSettingsBundle.mockRejectedValue(new Error('network'));

        const app = new TemplateApp(config);
        await app.init();

        // reject 를 호출부에서 삼킨다 — 삼키지 않으면 이 화면 처리 전체가 오류 화면으로 떨어진다
        await expect(navigate('sirsoft-basic.template_settings')).resolves.toBeUndefined();
        expect(loadSettingsBundle).toHaveBeenCalledWith('sirsoft-basic');
    });
});
