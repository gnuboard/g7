/**
 * sirsoft-page 모듈 프론트엔드 엔트리
 *
 * 모듈이 활성화되면 코어가 이 번들을 페이지에 실어 즉시 실행하고, 여기서 handlerMap 의 핸들러를
 * `sirsoft-page.{이름}` 으로 ActionDispatcher 에 등록한다. 컴포넌트 `sirsoft-page.PageSection`(페이지 본문을
 * 다른 화면의 한 칸으로 그리는 틀)도 코어 컴포넌트 레지스트리에 등록한다.
 *
 * 로케일 전환처럼 코어가 다시 초기화되면 ActionDispatcher 가 새 인스턴스로 바뀌어 등록이 사라진다.
 * 코어는 그때 `window.__SirsoftPage.initModule()` 을 불러 재등록을 요청하므로, 이 진입점은
 * 핸들러 재등록만 한다.
 */

import { handlerMap } from './handlers';
import { PageSection } from './components/composite/PageSection';

export { PageSection, type PageSectionProps } from './components/composite/PageSection';

// 관리자 화면의 접두 클래스와 사용자 화면의 페이지 섹션(page-section*) 스타일 — 빌드가 dist/css/module.css 로 뽑아낸다
import '../css/main.css';

const MODULE_IDENTIFIER = 'sirsoft-page';

// Logger (G7Core 초기화 전에도 동작하도록 폴백 포함)
const logger = (window as any).G7Core?.createLogger?.(`Module:${MODULE_IDENTIFIER}`) ?? {
    log: (...args: unknown[]) => console.log(`[Module:${MODULE_IDENTIFIER}]`, ...args),
    warn: (...args: unknown[]) => console.warn(`[Module:${MODULE_IDENTIFIER}]`, ...args),
    error: (...args: unknown[]) => console.error(`[Module:${MODULE_IDENTIFIER}]`, ...args),
};

/**
 * 컴포넌트를 코어 레지스트리에 등록한다.
 *
 * 레지스트리는 코어가 다시 초기화돼도 그대로라 번들이 실릴 때 한 번만 등록한다(핸들러와 달리 재등록 대상이 아니다).
 *
 * @returns 등록했으면 true, 레지스트리가 아직 없으면 false
 */
export function registerComponents(): boolean {
    const registry = (window as any).G7Core?.getComponentRegistry?.();

    if (!registry || typeof registry.registerExtensionComponent !== 'function') {
        return false;
    }

    registry.registerExtensionComponent(`${MODULE_IDENTIFIER}.PageSection`, PageSection, {
        name: `${MODULE_IDENTIFIER}.PageSection`,
        type: 'composite',
    });

    return true;
}

registerComponents();

/**
 * handlerMap 의 핸들러를 ActionDispatcher 에 등록한다.
 *
 * @returns 등록했으면 true, ActionDispatcher 가 아직 없으면 false
 */
function registerHandlers(): boolean {
    const dispatcher = (window as any).G7Core?.getActionDispatcher?.();

    if (!dispatcher || typeof dispatcher.registerHandler !== 'function') {
        return false;
    }

    Object.entries(handlerMap).forEach(([name, handler]) => {
        dispatcher.registerHandler(`${MODULE_IDENTIFIER}.${name}`, handler, {
            category: 'module',
            source: MODULE_IDENTIFIER,
        });
    });

    logger.log(
        `${Object.keys(handlerMap).length} handler(s) registered:`,
        Object.keys(handlerMap).map((name) => `${MODULE_IDENTIFIER}.${name}`)
    );

    return true;
}

/**
 * 최초 로드 때는 ActionDispatcher 가 준비될 때까지 잠시 재시도한다(최대 5초).
 */
function registerHandlersWithRetry(): void {
    if (registerHandlers()) {
        return;
    }

    let retries = 0;
    const maxRetries = 50;
    const timer = setInterval(() => {
        retries++;

        if (registerHandlers()) {
            clearInterval(timer);
            return;
        }

        if (retries >= maxRetries) {
            clearInterval(timer);
            logger.error('ActionDispatcher not available after maximum retries — handlers not registered');
        }
    }, 100);
}

/**
 * 모듈 초기화 — 핸들러 (재)등록만 수행한다.
 *
 * 1. 최초 번들 로드 시 자동 실행
 * 2. 로케일 전환 등으로 ActionDispatcher 가 교체된 뒤 코어가 재호출
 */
export function initModule(): void {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => registerHandlersWithRetry());
        return;
    }

    registerHandlersWithRetry();
}

initModule();

// 코어 재초기화 시 재등록 진입점 (이름 고정: window.__SirsoftPage.initModule)
(window as any).__SirsoftPage = {
    identifier: MODULE_IDENTIFIER,
    handlers: Object.keys(handlerMap),
    components: ['PageSection'],
    initModule,
};
