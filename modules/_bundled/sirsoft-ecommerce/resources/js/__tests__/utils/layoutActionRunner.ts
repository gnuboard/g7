/**
 * 레이아웃 액션 실행기(시험용) — 관리자 화면(기획전·상품 찾기 창·관련상품·분류 상품 순서) 시험이 함께 쓴다.
 *
 * 굽힌 레이아웃 JSON 의 액션을 엔진과 같은 식 평가기(`SafeExpressionEvaluator`)로 계산해 상태에 반영한다. 화면을
 * 그리지 않고 클릭·변경·사건 받기 하나가 상태를 어떻게 바꾸는지만 본다 — 레이아웃에 적힌 식 그대로를 실행하므로
 * 식이 틀리면(지원하지 않는 문법 포함) 시험이 실패한다. 상태 반영 규칙은 엔진 setState 와 같다: 점 경로는 그 자리만
 * 바꾸고, 객체는 깊게 합치며, 배열·빈 객체는 통째로 갈아 끼운다.
 *
 * 다루는 핸들러: setState·sequence·conditions·emitEvent·openModal·closeModal·apiCall(가짜 응답)·toast·
 * refetchDataSource·navigate·그 밖의 핸들러(기록만). 실제 엔진 대조는 각 시험의 `createLayoutTest` 렌더 시험이 맡는다.
 */
import { evaluateSafeExpression } from '@core/template-engine/SafeExpressionEvaluator';

export type Json = Record<string, any>;

/** 실행 기록 — 요청·사건·창·알림·이동 */
export interface RunLog {
    events: Array<{ event: string; data: any }>;
    modals: Array<{ op: 'open' | 'close'; target?: string }>;
    toasts: Array<{ type: string; message: any }>;
    requests: Array<{ target: string; method: string; body: any; query: any }>;
    refetches: string[];
    navigations: Array<{ path: any; query: any }>;
    handlers: Array<{ handler: string; params: any }>;
}

/** 실행 상태 */
export interface RunState {
    local: Json;
    global: Json;
}

/** 가짜 API 응답 — 요청 대상이 맞으면 성공 응답 또는 실패를 돌려준다 */
export type ApiMock = (req: { target: string; method: string; body: any }) => { ok: true; response: any } | { ok: false; error: any } | undefined;

/**
 * 트리에서 조건에 맞는 노드를 모두 모은다.
 *
 * @param node 탐색 대상
 * @param pred 조건
 * @param out 결과
 * @returns 찾은 노드 목록
 */
export function findAll(node: unknown, pred: (n: Json) => boolean, out: Json[] = []): Json[] {
    if (Array.isArray(node)) {
        node.forEach((c) => findAll(c, pred, out));

        return out;
    }
    if (!node || typeof node !== 'object') return out;
    if (pred(node as Json)) out.push(node as Json);
    Object.values(node as Json).forEach((v) => findAll(v, pred, out));

    return out;
}

/**
 * id 로 노드를 찾는다(첫 번째).
 *
 * @param root 탐색 대상
 * @param id 노드 id
 * @returns 노드(없으면 예외)
 */
export function byId(root: unknown, id: string): Json {
    const found = findAll(root, (n) => n.id === id)[0];
    if (!found) throw new Error(`노드 없음: ${id}`);

    return found;
}

/**
 * 시험용 기본 함수 — `$t` 는 키와 인자를 그대로 돌려 단언하기 쉽게, `$localized` 는 ko → en → 첫 값.
 *
 * @returns 식 평가 문맥에 얹을 함수들
 */
export function helpers(): Json {
    let seq = 0;

    return {
        $t: (key: string, params?: Json) => (params ? `${key}|${JSON.stringify(params)}` : key),
        $localized: (v: any) => (v && typeof v === 'object' ? (v.ko ?? v.en ?? Object.values(v)[0] ?? '') : (v ?? '')),
        $uuid: () => `uuid${String(++seq).padStart(8, '0')}`,
        $locale: 'ko',
        $locales: ['ko', 'en'],
    };
}

/** 번역 면제 접두사(`raw:`)를 뗀다 — 값은 같고 화면에서 번역하지 않는다는 표시일 뿐이다 */
const withoutRaw = (expression: string): string => expression.replace(/^\s*raw:/, '');

/**
 * 값 하나를 평가한다 — `{{식}}` 하나면 식의 값, 글자 사이에 섞였으면 글자로 잇는다, 객체·배열은 안쪽을 평가한다.
 *
 * @param value 액션 인자 값
 * @param ctx 평가 문맥
 * @returns 평가한 값
 */
export function ev(value: any, ctx: Json): any {
    if (typeof value === 'string') {
        const t = value.trim();
        if (t.startsWith('{{') && t.endsWith('}}') && t.indexOf('{{', 2) === -1) {
            return evaluateSafeExpression(withoutRaw(t.slice(2, -2)), ctx);
        }
        if (value.includes('{{')) {
            return value.replace(/\{\{([^{}]*)\}\}/g, (_, e) => String(evaluateSafeExpression(withoutRaw(e), ctx) ?? ''));
        }

        return value;
    }
    if (Array.isArray(value)) return value.map((v) => ev(v, ctx));
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, ev(v, ctx)]));
    }

    return value;
}

const isPlain = (v: unknown): v is Json => !!v && typeof v === 'object' && !Array.isArray(v);

/**
 * 엔진 setState 와 같은 규칙으로 합친다(객체는 깊게, 배열·빈 객체·null 은 갈아 끼움).
 *
 * @param base 기존 값
 * @param patch 바꿀 값
 * @returns 합친 값
 */
function merge(base: any, patch: any): any {
    if (!isPlain(patch) || Object.keys(patch).length === 0 || !isPlain(base)) return patch;
    const out: Json = { ...base };
    for (const [k, v] of Object.entries(patch)) out[k] = merge(base[k], v);

    return out;
}

/**
 * 점 경로 키를 반영한다.
 *
 * @param target 상태 객체
 * @param key 키(점 경로 가능)
 * @param value 값
 * @returns 새 상태 객체
 */
function applyKey(target: Json, key: string, value: any): Json {
    const parts = key.split('.');
    if (parts.length === 1) return { ...target, [key]: merge(target[key], value) };
    const [head, ...rest] = parts;

    return { ...target, [head]: applyKey(isPlain(target[head]) ? target[head] : {}, rest.join('.'), value) };
}

/**
 * 액션 목록을 차례로 실행한다. 단계마다 최신 상태로 문맥을 다시 짓는다(엔진의 연속 실행과 같다).
 *
 * @param actions 액션 하나 또는 목록
 * @param state 실행 상태(바뀐다)
 * @param extra 문맥에 더할 값(행 변수·`$event`·`_eventData`·`_computed`·`route` 등)
 * @param log 실행 기록(바뀐다)
 * @param api 가짜 API
 */
export function run(actions: any, state: RunState, extra: Json = {}, log: RunLog = newLog(), api?: ApiMock): RunLog {
    const list = Array.isArray(actions) ? actions : actions ? [actions] : [];
    for (const a of list) {
        const ctx = () => ({ ...helpers(), route: {}, query: {}, _computed: {}, ...extra, _local: state.local, _global: state.global });
        if (a.if !== undefined && !ev(a.if, ctx())) continue;
        switch (a.handler) {
            case 'sequence':
                run(a.actions, state, extra, log, api);
                break;
            case 'conditions': {
                const hit = (a.conditions ?? []).find((c: Json) => c.if === undefined || ev(c.if, ctx()));
                if (hit) run(hit.then, state, extra, log, api);
                break;
            }
            case 'setState': {
                const { target, ...params } = a.params ?? {};
                const values = ev(params, ctx());
                const scope = target === 'global' ? 'global' : 'local';
                for (const [k, v] of Object.entries(values)) state[scope] = applyKey(state[scope], k, v);
                break;
            }
            case 'emitEvent':
                log.events.push({ event: a.params?.event, data: ev(a.params?.data, ctx()) });
                break;
            case 'openModal':
                log.modals.push({ op: 'open', target: a.target });
                break;
            case 'closeModal':
                log.modals.push({ op: 'close' });
                break;
            case 'toast':
                log.toasts.push({ type: a.params?.type, message: ev(a.params?.message, ctx()) });
                break;
            case 'refetchDataSource':
                log.refetches.push(a.params?.dataSourceId);
                break;
            case 'navigate':
                log.navigations.push({ path: ev(a.params?.path, ctx()), query: ev(a.params?.query, ctx()) });
                break;
            case 'apiCall': {
                const req = { target: ev(a.target, ctx()), method: ev(a.params?.method ?? 'GET', ctx()), body: ev(a.params?.body, ctx()), query: ev(a.params?.query, ctx()) };
                log.requests.push(req);
                const res = api?.(req);
                if (res?.ok === true) run(a.onSuccess, state, { ...extra, response: res.response, result: res.response }, log, api);
                if (res && res.ok === false) run(a.onError, state, { ...extra, error: res.error }, log, api);
                break;
            }
            default:
                log.handlers.push({ handler: a.handler, params: ev(a.params ?? {}, ctx()) });
        }
    }

    return log;
}

/**
 * 빈 실행 기록.
 *
 * @returns 실행 기록
 */
export function newLog(): RunLog {
    return { events: [], modals: [], toasts: [], requests: [], refetches: [], navigations: [], handlers: [] };
}

/**
 * 노드의 이벤트 액션을 고른다.
 *
 * @param node 노드
 * @param type 트리거(click·change) 또는 컴포넌트 이벤트 이름(onSortEnd·onChange …)
 * @returns 액션 목록
 */
export function actionsFor(node: Json, type: string): Json[] {
    return (node.actions ?? []).filter((a: Json) => a.event === type || (a.type === type && !a.event));
}

/**
 * 노드가 받는 사건(`<on listen>`)의 액션을 고른다.
 *
 * @param node 노드
 * @param event 사건 이름
 * @returns 액션 목록
 */
export function listenersFor(node: Json, event: string): Json[] {
    return (node.onComponentEvent ?? []).filter((a: Json) => a.event === event);
}

/**
 * 기획전·회원등급 폼의 저장 액션을 고른다. [저장] 단추는 저장 사건을 보내고 요청은 폼의 수신처가 한 군데서 한다.
 *
 * @param layout 폼 레이아웃
 * @returns 저장 사건 수신처의 액션 목록 (수신처가 하나가 아니면 던진다)
 */
export function discountFormSave(layout: unknown): Json[] {
    const found = findAll(layout, (n) => n.event === 'sirsoft-ecommerce:discount-form-save' && Array.isArray(n.actions));
    if (found.length !== 1) throw new Error(`저장 사건 수신처 ${found.length}개`);

    return found;
}
