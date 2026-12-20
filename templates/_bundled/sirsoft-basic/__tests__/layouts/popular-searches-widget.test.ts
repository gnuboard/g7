/**
 * 홈 인기검색어 조각 — 운영자가 끈 사이트에서는 그려지지도, 부르지도 않는다
 *
 * @description
 * 인기검색어는 공개 API 를 타고 방문자 화면에 나간다. 운영자가 「사용자 화면 인기검색어 표시」를 끄면 서버가 404 로
 * 답하므로, 조각이 그 설정을 보지 않으면 꺼진 사이트에 빈 상자가 서고(운영자는 고장으로 읽는다) 데이터소스가 매 진입마다
 * 404 를 받는다. 그래서 두 자리에 게이트가 있어야 한다 — 조각의 표시 조건과 데이터소스의 호출 조건.
 *
 * 이 시험은 그 두 게이트와 조각이 읽는 주소를 레이아웃 JSON 에서 직접 읽어 잠근다. 게이트를 지우거나 설정 키 이름을
 * 바꾸면 red 가 된다.
 */

import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

type Node = Record<string, any>;

const LAYOUT_ROOT = path.resolve(__dirname, '../../layouts');
const ENDPOINT = '/api/analytics/popular-searches';
const SOURCE_ID = 'popular_searches';

const load = (rel: string): Node => JSON.parse(fs.readFileSync(path.join(LAYOUT_ROOT, `${rel}.json`), 'utf8'));

/**
 * 한 화면이 쓰는 데이터소스를 상속까지 따라가 찾는다.
 *
 * 인기검색어 소스는 홈 전용이 아니다 — 머리글·모바일 서랍·통합검색 화면의 검색창이 펼침 목록의
 * 「인기검색어」 탭으로 함께 쓰므로 부모(`_user_base`)에 한 벌만 선언하고 홈은 상속으로 받는다
 * (코어가 부모+자식을 합치고 id 중복은 막는다). 그래서 홈 파일만 보면 선언이 없는 것처럼 보인다.
 *
 * @param rel 화면 이름
 * @param id  찾을 데이터소스 id
 * @returns 찾은 선언과 그것이 어느 파일에 있었는지
 */
const inheritedSource = (rel: string, id: string): { source?: Node; from?: string } => {
    let current = rel;
    for (let depth = 0; depth < 5 && current; depth += 1) {
        const layout = load(current);
        const sources: Node[] = Array.isArray(layout.data_sources) ? layout.data_sources : [];
        const hit = sources.find((item) => item.id === id);
        if (hit) return { source: hit, from: current };
        current = String(layout.extends ?? '');
    }

    return {};
};

/** 트리에서 객체를 모은다 — 조각·홈 어느 모양이든 같은 방식으로 훑는다. */
function walk(tree: unknown, out: Node[] = []): Node[] {
    if (Array.isArray(tree)) {
        tree.forEach((child) => walk(child, out));
        return out;
    }
    if (tree && typeof tree === 'object') {
        out.push(tree as Node);
        Object.values(tree as Node).forEach((value) => walk(value, out));
    }
    return out;
}

/**
 * 그 자리를 감싼 **부정의 횟수**를 센다 — 바로 앞의 `!` 와, 아직 닫히지 않은 괄호 앞의 `!` 를 함께.
 *
 * 바로 앞 한 글자만 보면 **괄호로 감싼 부정**이 통째로 탈락한다 —
 * `{{!(_global.settings?.analytics?.public_popular_search_enabled === true)}}` 는 `_global` 앞이
 * `(` 라 「부정 없음 + `=== true`」로 읽혀 `…@true` 로 뽑혔다. 운영자가 기능을 **켠** 사이트에서
 * 블록이 사라지는 완전 반전이 초록이 되던 자리다.
 *
 * `!!x` 처럼 둘이 겹친 자리는 2회로 세어 짝수가 되고, 극성은 그대로 남는다.
 */
const negationCount = (expr: string, at: number): number => {
    let count = 0;

    const direct = expr.slice(0, at).match(/(!+)\s*$/);
    if (direct) count += direct[1].length;

    // `at` 을 감싸는, 아직 닫히지 않은 여는 괄호를 모은다.
    const open: number[] = [];
    for (let index = 0; index < at; index += 1) {
        if (expr[index] === '(') open.push(index);
        else if (expr[index] === ')') open.pop();
    }

    for (const index of open) {
        const before = expr.slice(0, index).match(/(!+)\s*$/);
        if (before) count += before[1].length;
    }

    return count;
};

/**
 * 조건식이 보는 전역 경로를 **극성과 함께** 뽑는다 — `경로@true` / `경로@false`.
 *
 * 경로만 재면 `=== false` 로 뒤집어도 같은 경로가 나와 통과한다. 그러면 운영자가 기능을 **켠**
 * 사이트에서 블록이 사라지는 완전 반전이 초록이 된다(앞선 검증이 문자열 동등을
 * 버리면서 「엉뚱한 설정 키」는 막았지만 「같은 키의 반대 극성」을 함께 열었다).
 *
 * 극성은 그 경로를 감싼 비교와 **부정의 횟수**로 정한다 — 뒤에 `=== false`·`!== true` 가 붙으면
 * 거짓 기대, 그 밖(맨몸·`=== true`·`!== false`·`?? true`)은 참 기대이고, 그 결과를 감싼 부정이
 * 홀수면 뒤집는다(`negationCount`).
 *
 * 함수 호출의 **인자까지** 경로에 담는다. `includes('sirsoft-board')` 와
 * `includes('sirsoft-ecommerce')` 가 모두 `_global.activeModules.includes` 로 뽑히던 종전에는
 * 모듈 식별자가 탈락해, 게시판 API 를 부르는 소스의 가드를 쇼핑몰 가드로 바꿔도 초록이었다
 *.
 */
const globalGates = (expr: unknown): string[] => {
    if (typeof expr !== 'string') return [];

    const found: string[] = [];
    const pattern = /(_global\.[A-Za-z0-9_?.]+)(\(\s*(?:'[^']*'|"[^"]*")\s*\))?\s*((?:===|!==)\s*(?:true|false))?/g;

    for (const match of expr.matchAll(pattern)) {
        const bare = match[1].replace(/\?/g, '').replace(/\.+$/, '');
        if (bare === '_global') continue;

        const argument = (match[2] ?? '').replace(/\s+/g, '');
        const target = `${bare}${argument}`;

        const compare = (match[3] ?? '').replace(/\s+/g, '');
        const comparedFalse = compare === '===false' || compare === '!==true';
        const negated = negationCount(expr, match.index ?? 0) % 2 === 1;
        const expectsFalse = negated ? !comparedFalse : comparedFalse;

        found.push(`${target}@${expectsFalse ? 'false' : 'true'}`);
    }

    return [...new Set(found)];
};

/**
 * 그 조건이 **환경**(기능이 이 사이트에 있는가)을 재는가 — 레이아웃의 표시 취향이 아닌가.
 *
 * 둘을 갈라야 하는 까닭: 홈의 최신글 소스는 `activeModules`(모듈이 켜졌는가)와
 * `templateSettings.home.show_feature_row`(홈의 그 구역을 보일까) 둘을 함께 건다. 앞의 것은
 * 어디에 놓인 블록이든 지켜야 하는 조건이고, 뒤의 것은 **홈 레이아웃의 구역 토글**이라 운영자가
 * 다른 화면에 떨궈 놓은 블록에는 뜻이 없다. 가리지 않고 요구하면 팔레트 블록에 홈 구역 토글을
 * 달라고 하는 셈이 된다(앞선 검증에서 실제로 그 red 가 났다).
 *
 * 환경 축은 둘이다 — 확장 활성(`activeModules`)과 사이트 설정(`settings.*`). 운영자가 관리자
 * 화면에서 끄면 기능 자체가 사라지는 자리들이다.
 */
const isEnvironmentGate = (gate: string): boolean =>
    gate.startsWith('_global.activeModules') || gate.startsWith('_global.settings.');

/** 극성까지 담은 표시 설정 게이트 — `globalGates()` 가 내는 표기이고 `@true` 가 「켜짐을 요구」다. */
const SETTING_GATE_ON = '_global.settings.analytics.public_popular_search_enabled@true';

/**
 * 표시 설정 게이트가 **켜짐을 요구하는 형태로** 걸려 있는지 본다.
 *
 * 식을 문자열로 포함만 보면(종전 `includes()` 판정) `!( … )` 로 감싸 뒤집어도 부분문자열이
 * 남아 통과한다 — 그러면 운영자가 기능을 **켠** 사이트에서 위젯이 사라지는 완전 반전이 초록으로
 * 지나간다. 같은 파일의 `negationCount()` 가 이미 그 판정을 들고 있는데 이 세
 * 자리에만 쓰이지 않고 있었다.
 */
const requiresSettingOn = (expr: unknown): boolean => globalGates(expr).includes(SETTING_GATE_ON);

/**
 * 소스에서 주석과 문자열 리터럴을 걷어낸다 — 그 안의 글자를 코드로 오인하지 않게.
 *
 * 아래 스타일 수용 판정이 파일 텍스트 정규식이라, 머리 주석에 `style={style}` 라고 적어 두기만
 * 해도 루트에 내려 주지 않는 컴포넌트가 통과했다. 렌더까지 재려면 컴포넌트마다
 * 임포트가 필요해 이 정적 시험의 범위를 넘으므로, 판정 대상을 **코드 부분으로 좁히는** 쪽으로
 * 막는다. 남는 한계는 조건부 전달(`style={cond ? style : undefined}`)을 구분하지 못하는 것이다.
 */
const codeOnly = (src: string): string =>
    src
        .replace(/\/\*[\s\S]*?\*\//g, ' ')
        .replace(/\/\/[^\n]*/g, ' ')
        .replace(/'(?:[^'\\\n]|\\.)*'/g, "''")
        .replace(/"(?:[^"\\\n]|\\.)*"/g, '""')
        .replace(/`(?:[^`\\]|\\.)*`/g, '``');

/** `__tests__/layouts` → 템플릿 루트 → `_bundled` → `templates` → 저장소 루트. */
const REPO = path.resolve(__dirname, '../../../../..');
const TEMPLATE_ROOT = path.resolve(__dirname, '../..');

/** 번들 확장이 올린 디렉터리를 종류별로 훑는다 — 손으로 적으면 확장이 하나 늘 때 조용히 빠진다. */
const bundledDirs = (...rels: string[]): string[] => {
    const found: string[] = [];

    for (const kind of ['modules', 'plugins', 'templates']) {
        const root = path.join(REPO, kind, '_bundled');
        if (!fs.existsSync(root)) continue;

        for (const id of fs.readdirSync(root)) {
            for (const rel of rels) {
                const full = path.join(root, id, rel);
                if (fs.existsSync(full)) found.push(full);
            }
        }
    }

    return found;
};

/** JSON 파일을 재귀로 모은다. */
const jsonFilesIn = (dir: string, found: string[] = []): string[] => {
    if (!fs.existsSync(dir)) return found;
    for (const item of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, item.name);
        if (item.isDirectory()) jsonFilesIn(full, found);
        else if (item.name.endsWith('.json')) found.push(full);
    }
    return found;
};

/**
 * 번들 템플릿이 가진 레이아웃 JSON 전량을 저장소에서 파생한다.
 *
 * 종전에는 `['home','partials/_popular_searches']` 두 줄을 손으로 적었다 — 같은 소스를 선언하는
 * 조각이 하나 늘면 그 선언은 조용히 검사 밖이고, 바로 위 주석이 「정본은 손으로 적은 목록이
 * 아니라 레이아웃이다」라고 사실과 반대로 적혀 있었다.
 */
const layoutFiles = (): string[] => {
    const found: string[] = [];

    const root = path.join(REPO, 'templates', '_bundled');
    if (fs.existsSync(root)) {
        for (const id of fs.readdirSync(root)) jsonFilesIn(path.join(root, id, 'layouts'), found);
    }

    return found;
};

/** **이 템플릿**의 레이아웃 JSON 전량 — 같은 템플릿 안에서 짝지어야 하는 축이 쓴다. */
const templateLayoutFiles = (): string[] => jsonFilesIn(path.join(TEMPLATE_ROOT, 'layouts'));

/** 레이아웃 JSON 을 트리로 읽는다 — 레이아웃이 아닌 JSON(스펙·설정)은 건너뛴다. */
const readLayout = (file: string): unknown | undefined => {
    try {
        return JSON.parse(fs.readFileSync(file, 'utf8'));
    } catch {
        return undefined;
    }
};

/**
 * 레이아웃이 선언한 데이터소스를 **엔드포인트**로 모은다.
 *
 * 짝맞춤을 데이터소스 id 로 하면 같은 API 를 부르는 두 선언이 서로 다른 이름을 쓸 때 탈락한다 —
 * 홈은 `recent_posts`, 모듈 팔레트는 `latest_posts` 라서 최신글이 교집합에 든 적이 없고, 그
 * 자리에 게이트 없음·실패용 기본값이 그대로 남아 있었다. 엔드포인트는
 * 두 선언이 같은 서버 계약을 부른다는 사실 자체여서 이름 선택에 흔들리지 않는다.
 */
const layoutSourcesByEndpoint = (): Map<string, Node[]> => {
    const found = new Map<string, Node[]>();

    for (const file of layoutFiles()) {
        const tree = readLayout(file);
        if (tree === undefined) continue;

        for (const node of walk(tree)) {
            const sources: unknown = node.data_sources;
            if (!Array.isArray(sources)) continue;
            for (const source of sources) {
                if (!source || typeof source !== 'object') continue;
                const endpoint = (source as Node).endpoint;
                if (typeof endpoint !== 'string' || endpoint === '') continue;
                const key = endpoint.split('?')[0];
                found.set(key, [...(found.get(key) ?? []), source as Node]);
            }
        }
    }

    return found;
};

/** 같은 엔드포인트를 부르는 레이아웃 선언에서 **환경 게이트**를 파생한다. */
const requiredGates = (source: Node, byEndpoint: Map<string, Node[]>): string[] => {
    const endpoint = typeof source.endpoint === 'string' ? source.endpoint.split('?')[0] : '';
    const peers = byEndpoint.get(endpoint) ?? [];

    return [...new Set(peers.flatMap((peer) => globalGates(peer.if)))].filter(isEnvironmentGate);
};

/**
 * 그 선언이 **서버에 실제로 보내는 조회 값**을 모은다 — 엔드포인트 쿼리와 `params` 를 합친다.
 *
 * 같은 API 를 부르는 두 선언이 같은 값을 **다른 자리**에 싣는다: 홈 `recent_posts` 는
 * `/api/modules/sirsoft-board/boards/posts/recent?limit=5` 로 쿼리에 싣고, 모듈 팔레트
 * `latest_posts` 는 `params.limit = 5` 로 싣는다. 자리만 보면 「레이아웃은 아무것도 안 보내는데
 * 팔레트가 5 를 박았다」로 읽혀 운영자 설정을 가리는 결함과 같은 모양이 되므로,
 * 둘을 합쳐 「서버가 받는 값」 하나로 잰다.
 *
 * `false` 와 빈 값은 **보내지 않음과 같다** — 서버가 그렇게 읽는다.
 * `RecentPostsRequest::grouped()` 는 `boolean('group')` 이라 `group` 이 없으면 false 이므로,
 * `group: false` 를 적은 팔레트 선언과 생략한 홈 선언은 서버에 같은 요청을 보낸다. 이것이 같은
 * 엔드포인트에서 값이 **정당하게 다르게 적히는** 유일한 자리다. `true`·숫자·문자열은 그대로
 * 남으므로 「레이아웃이 서버 설정에 맡긴 값을 팔레트가 박는」 결함은 그대로 잡힌다.
 */
const sentValues = (source: Node): Record<string, string> => {
    const out: Record<string, string> = {};

    const raw = typeof source.endpoint === 'string' ? source.endpoint : '';
    const query = raw.includes('?') ? raw.slice(raw.indexOf('?') + 1) : '';
    for (const [key, value] of new URLSearchParams(query)) out[key] = value;

    for (const [key, value] of Object.entries((source.params ?? {}) as Node)) out[key] = String(value);

    for (const key of Object.keys(out)) {
        if (out[key] === 'false' || out[key] === '') delete out[key];
    }

    return out;
};

/** 컴포넌트 구현이 놓이는 디렉터리 전량 — 모듈 기본 판본과 템플릿 오버라이드 양쪽을 본다. */
const componentRoots = (): string[] => [
    path.join(TEMPLATE_ROOT, 'src/components'),
    ...bundledDirs(path.join('resources', 'js', 'components'), path.join('src', 'components')),
];

/** 이름으로 컴포넌트 소스 파일을 찾는다. */
const componentFiles = (component: string): string[] => {
    const base = component.includes('.') ? component.split('.').pop()! : component;
    const found: string[] = [];

    const walkDir = (dir: string): void => {
        if (!fs.existsSync(dir)) return;
        for (const item of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, item.name);
            if (item.isDirectory()) {
                if (item.name !== '__tests__') walkDir(full);
            } else if (item.name === `${base}.tsx`) {
                found.push(full);
            }
        }
    };

    componentRoots().forEach(walkDir);

    return [...new Set(found)];
};

/**
 * 컴포넌트가 **0건일 때 아무것도 그리지 않는가** — 텍스트로 잰다.
 *
 * `sirsoft-social_login.ProviderButtons` 는 노드 조건 없이 이 보호만으로 빈 상자를 막는다
 * (`ProviderButtons.tsx` 의 `if (items.length === 0) { return null; }`). 단언이 파일 텍스트
 * 정규식인 한계는 이월한 항목이다 — AST 로 바꾸지 않는다.
 */
const EMPTY_GUARD = /\.length\s*===\s*0\s*\)\s*\{?\s*return\s+null/;

const drawsNothingWhenEmpty = (component: string): boolean => {
    const files = componentFiles(component);
    if (files.length === 0) return false;

    // 오버라이드 판본이 여럿이면 **전부** 보호해야 한다 — 하나라도 빠지면 그 템플릿에서 빈 상자가 선다.
    return files.every((file) => EMPTY_GUARD.test(fs.readFileSync(file, 'utf8')));
};

describe('홈 인기검색어 조각', () => {
    // @scenario aspect=widget_wiring
    // @effects popular_search_widget_partial_is_gated_by_the_setting
    it('조각이 표시 설정과 응답 도착을 함께 걸고 그린다', () => {
        const partial = load('partials/_popular_searches');
        const gated = walk(partial).filter(
            (node) => typeof node.if === 'string' && requiresSettingOn(node.if),
        );

        expect(gated.length, '설정 게이트가 없으면 꺼진 사이트에 빈 상자가 선다').toBeGreaterThan(0);
        // 켠 직후·느린 응답에서 빈 상자가 서지 않도록 응답 도착도 함께 본다.
        expect(gated.some((node) => node.if.includes(`${SOURCE_ID}?.data`))).toBe(true);
    });

    // @scenario aspect=widget_wiring
    // @effects popular_search_widget_partial_is_gated_by_the_setting
    it('조각이 그 데이터소스의 목록을 읽어 위젯에 넘긴다', () => {
        const partial = load('partials/_popular_searches');
        const widget = walk(partial).find((node) => node.name === 'PopularSearches');

        expect(widget, '조각에 인기검색어 위젯 노드가 없다').toBeTruthy();
        expect(String(widget?.props?.terms ?? '')).toContain(`${SOURCE_ID}?.data`);
    });

    // @scenario aspect=gate
    // @effects popular_search_widget_partial_is_gated_by_the_setting
    it('홈 데이터소스가 꺼진 사이트에서는 호출 자체를 하지 않고 404 를 삼킨다', () => {
        const { source, from } = inheritedSource('home', SOURCE_ID);

        // 홈이 제 파일에 선언하지 않고 부모에게서 받는다는 사실 자체를 잠근다 —
        // 선언이 두 벌이 되면 코어가 id 중복으로 막고, 아무 데도 없으면 탭도 상자도 빈다.
        expect(from, `홈이 상속까지 따라가도 ${SOURCE_ID} 데이터소스를 만나지 못한다`).toBeTruthy();

        expect(source, `${SOURCE_ID} 데이터소스를 찾지 못했다`).toBeTruthy();
        expect(source?.endpoint).toBe(ENDPOINT);
        expect(
            requiresSettingOn(source?.if),
            '호출 게이트가 표시 설정의 **켜짐**을 요구하지 않는다 — 없으면 꺼진 사이트가 매 진입마다 ' +
                `404 를 받고, 뒤집혀 있으면 켠 사이트가 부르지 않는다: ${String(source?.if ?? '')}`,
        ).toBe(true);
        // 꺼진 사이트의 404 는 설계된 응답이다 — 삼키지 않으면 콘솔·화면에 오류로 뜬다.
        expect(source?.errorHandling?.['404']?.handler).toBe('suppress');
    });

    // 이 소스 선언에는 왜 그렇게 두었는지를 적은 주석이 붙어 있다 — 「수집과 표시를 모두 켠
    // 사이트에서만 부른다」, 「404 가 와도 조용히 넘긴다」, 「개수는 서버가 설정으로 정한다」.
    // 그 주석을 재는 단언이 없으면 주석과 선언이 조용히 갈라진다. 특히 개수는 함정이다 —
    // 운영자 설정(「대시보드 TOP N」)을 쓰라고 적어 두었는데 누가 `limit` 을 params 에 박으면
    // 설정을 고쳐도 홈 개수가 바뀌지 않고, 주석만 보면 설정이 듣는 줄 안다.
    // @scenario aspect=gate
    // @effects popular_search_source_comment_matches_its_declaration
    it('소스 주석이 선언과 같은 말을 한다 — 개수는 서버가 정하므로 params 에 개수가 없다', () => {
        const { source, from } = inheritedSource('home', SOURCE_ID);

        // 홈이 제 파일에 선언하지 않고 부모에게서 받는다는 사실 자체를 잠근다 —
        // 선언이 두 벌이 되면 코어가 id 중복으로 막고, 아무 데도 없으면 탭도 상자도 빈다.
        expect(from, `홈이 상속까지 따라가도 ${SOURCE_ID} 데이터소스를 만나지 못한다`).toBeTruthy();

        expect(source, `${SOURCE_ID} 데이터소스를 찾지 못했다`).toBeTruthy();

        const comment = String(source?.comment ?? '');

        expect(comment, '선언에 왜 그렇게 두었는지를 적은 주석이 없다').not.toBe('');

        // 주석이 적은 계약마다 실제 선언이 그 말대로인지 짝지어 본다.
        expect(comment, '주석이 수집·표시 두 설정을 함께 말하지 않는다').toMatch(/수집/);
        expect(
            requiresSettingOn(source?.if),
            '주석은 설정으로 가른다고 적었는데 호출 게이트가 그 설정의 켜짐을 요구하지 않는다: ' +
                String(source?.if ?? ''),
        ).toBe(true);

        expect(comment, '주석이 404 를 넘긴다고 말하지 않는다').toMatch(/404/);
        expect(
            source?.errorHandling?.['404']?.handler,
            '주석은 404 를 조용히 넘긴다고 적었는데 그 처리가 없다',
        ).toBe('suppress');

        expect(comment, '주석이 개수를 서버가 정한다고 말하지 않는다').toMatch(/개수는 서버가/);
        expect(
            Object.keys(source?.params ?? {}),
            '주석은 개수를 서버 설정이 정한다고 적었는데 선언이 개수를 직접 보낸다 — ' +
                '운영자가 「대시보드 TOP N」을 고쳐도 홈 개수가 바뀌지 않는다',
        ).not.toContain('limit');
    });

    // 조각의 게이트는 「응답이 도착했는가」를 `popular_searches?.data` 의 참·거짓으로 잰다. 그래서
    // 이 소스에 실패용 기본값(`fallback.data = []`)을 두면 **404 를 삼킨 뒤 그 빈 목록이 도착으로
    // 읽혀** 게이트를 통과한다 — 운영자가 검색어 수집을 끈 사이트의 홈에 제목과 「아직 아무도
    // 찾지 않았습니다」만 든 빈 상자가 서고, 조각 주석이 막으려던 바로 그 상태가 된다. 오류도
    // 경고도 남지 않는다. 같은 자리의 카운터 두 소스는 기본값을 두지 않아
    // 이 증상이 없다 — 그 선례를 모집단으로 삼아 셋을 함께 잰다.
    // @scenario aspect=gate
    // @effects public_widget_sources_do_not_fake_arrival_with_a_fallback
    it('도착 여부로 게이트를 삼는 공개 소스는 실패용 기본값을 두지 않는다', () => {
        // 모집단은 손으로 적지 않는다 — 종전에는 `['partials/_popular_searches',
        // 'partials/_visitor_counter']` 두 줄을 적어 두고 바로 위 주석이 「정본은 레이아웃이다」라고
        // 사실과 반대로 말했다. 지금은 **이 템플릿의 레이아웃 전량**을 훑어,
        // 「환경(운영자가 끌 수 있는 설정·모듈)과 응답 도착을 **함께** 거는 조건식」을 찾는다.
        //
        // 두 조건을 함께 요구하는 것이 이 단언의 이유 그대로다 — 「꺼진 사이트에 빈 상자」가
        // 성립하려면 꺼질 수 있는 환경 게이트가 있어야 한다. 도착만 보는 조건식(마이페이지의
        // `!!user?.data?.reauth_provider`, 상점의 `!!category?.data?.description_localized` 등)은
        // 운영자가 끄는 자리가 아니고, 그중 일부는 실패용 기본값을 정당하게 둔다.
        // 선언된 데이터소스를 **먼저** 모은다 — 아래 도착 게이트 모집단을 이 집합으로 가린다.
        // 그래야 액션 콜백 변수(`response`)나 쿼리처럼 데이터소스가 아닌 이름이 섞이지 않는다.
        const declared = new Map<string, Node[]>();
        for (const file of templateLayoutFiles()) {
            const tree = readLayout(file);
            if (tree === undefined) continue;

            for (const node of walk(tree)) {
                if (!Array.isArray(node.data_sources)) continue;
                for (const source of node.data_sources) {
                    if (!source || typeof source !== 'object') continue;
                    const id = (source as Node).id;
                    if (typeof id !== 'string') continue;
                    declared.set(id, [...(declared.get(id) ?? []), source as Node]);
                }
            }
        }

        const arrivalGated = new Map<string, string[]>();

        for (const file of templateLayoutFiles()) {
            const tree = readLayout(file);
            if (tree === undefined) continue;

            for (const node of walk(tree)) {
                if (typeof node.if !== 'string') continue;

                // 종전에는 「환경 게이트도 함께 걸린 노드」로 좁혔다 — 그러면 그 노드의 환경
                // 게이트를 지우는 순간 소스가 모집단에서 빠져 아래 기본값 단언이 함께 빠져나간다
                //. 모집단은 **도착을 게이트로 삼는가**만으로 파생한다 — 그것이
                // 이 단언이 재려는 성질이고, 검사 대상(환경 게이트)과 독립이다.
                for (const match of node.if.matchAll(/!!\s*([A-Za-z0-9_]+)\?\.data/g)) {
                    if (!declared.has(match[1])) continue;

                    const rel = path.relative(TEMPLATE_ROOT, file).replace(/\\/g, '/');
                    arrivalGated.set(match[1], [...new Set([...(arrivalGated.get(match[1]) ?? []), rel])]);
                }
            }
        }

        expect(
            arrivalGated.size,
            '환경과 도착을 함께 거는 조건식을 하나도 못 찾았다 — 아래 단언이 조용히 통과한다',
        ).toBeGreaterThan(0);
        expect([...arrivalGated.keys()], `${SOURCE_ID} 가 모집단에 들어야 한다`).toContain(SOURCE_ID);

        // 선언은 위에서 이미 모았다 — 조각이 거는 게이트와 소스 선언이 다른 파일에 있다
        // (조각은 `partials/_popular_searches`, 선언은 `home`).
        for (const [id, files] of arrivalGated) {
            const sources = declared.get(id) ?? [];

            expect(
                sources.length,
                `${files.join(', ')} 가 ${id} 의 도착으로 게이트를 삼는데 그 소스 선언이 이 ` +
                    '템플릿 레이아웃에 없다',
            ).toBeGreaterThan(0);

            for (const source of sources) {
                // 재려는 성질은 「기본값이 있는가」가 아니라 **「기본값이 도착으로 읽히는가」**다.
                // 게이트가 `!!id?.data` 이므로 기본값의 `data` 가 참 같은 값일 때만 404 를 삼킨
                // 뒤 도착으로 읽힌다 — `{data: null}` 은 거짓이라 게이트가 그대로 선다
                // (`couponZone` 이 그 자리다). 종전 `toBeUndefined()` 는 모집단을 환경 게이트가
                // 걸린 노드로 좁혀야 통과하던 과한 단언이었고, 그 좁힘이 자기충족을 만들었다
                //.
                expect(
                    Boolean((source.fallback as Node | undefined)?.data),
                    `${files.join(', ')} 가 ${id} 의 도착으로 게이트를 삼는데 그 소스의 실패용 ` +
                        '기본값이 참 같은 `data` 를 깔아 둔다 — 404 를 삼킨 뒤 그 값이 「응답 ' +
                        '도착」으로 읽혀 꺼진 사이트에도 빈 상자가 선다: ' +
                        JSON.stringify(source.fallback),
                ).toBe(false);
            }
        }
    });

    // @scenario aspect=widget_wiring
    // @effects popular_search_widget_partial_is_gated_by_the_setting
    it('홈이 그 조각을 싣는다', () => {
        const home = load('home');
        const included = walk(home).some(
            (node) => typeof node.partial === 'string' && node.partial.includes('_popular_searches'),
        );

        expect(included, '조각이 홈에 포함되지 않으면 어디에도 그려지지 않는다').toBe(true);
    });
});

// 같은 데이터소스를 만드는 자리가 둘이다 — 운영자가 손대지 않는 레이아웃 선언과, 운영자가
// 편집기 팔레트에서 블록을 떨궈 놓을 때 함께 생기는 선언. 위 묶음은 레이아웃 쪽만 재므로,
// 팔레트 쪽이 고치기 전 모양으로 남아 있으면 **운영자가 위젯을 놓는 정상 첫 경로**에서 결함이
// 그대로 재현된다 — 표시 설정은 기본값이 꺼짐이라 블록을 놓자마자 방문자가 빈 상자를 본다.
// 문구 props 도 같다 — 팔레트가 비워 두면 컴포넌트 안 영문 기본값으로 떨어져 한국어 사이트에서
// 영문 제목이 뜬다.
describe('팔레트가 만드는 선언이 레이아웃 선언과 갈리지 않는다', () => {
    const PALETTE = path.resolve(__dirname, '../../editor-spec/componentPalette.json');

    /**
     * 레이아웃 쪽 선언을 id 로 모은다 — 모집단은 **번들 템플릿의 레이아웃 전량**에서 파생한다.
     *
     * 종전에는 `['home','partials/_popular_searches']` 두 줄을 손으로 적었다. 같은 소스를
     * 선언하는 조각이 하나 늘면 그 선언은 조용히 검사 밖이었다.
     */
    const layoutSources = (): Map<string, Node> => {
        const found = new Map<string, Node>();

        for (const file of layoutFiles()) {
            const tree = readLayout(file);
            if (tree === undefined) continue;

            for (const node of walk(tree)) {
                const sources: unknown = node.data_sources;
                if (!Array.isArray(sources)) continue;
                for (const source of sources) {
                    if (source && typeof source === 'object' && typeof (source as Node).id === 'string') {
                        found.set((source as Node).id, source as Node);
                    }
                }
            }
        }

        return found;
    };

    /** 팔레트 엔트리가 선언한 기본 데이터소스를 id 로 모은다. */
    const paletteSources = (): Map<string, { entry: string; source: Node; node: Node }> => {
        const palette = JSON.parse(fs.readFileSync(PALETTE, 'utf8')) as Node;
        const found = new Map<string, { entry: string; source: Node; node: Node }>();

        for (const [entry, value] of Object.entries((palette.entries ?? {}) as Record<string, Node>)) {
            const declared: unknown = value?.defaultDataSources;
            if (!Array.isArray(declared)) continue;
            for (const source of declared) {
                if (source && typeof source === 'object' && typeof (source as Node).id === 'string') {
                    found.set((source as Node).id, {
                        entry,
                        source: source as Node,
                        node: (value?.defaultNode ?? {}) as Node,
                    });
                }
            }
        }

        return found;
    };

    /** 두 자리가 함께 만드는 id — 이 교집합이 모집단이다. */
    const shared = (): string[] => {
        const layout = layoutSources();
        return [...paletteSources().keys()].filter((id) => layout.has(id));
    };

    // @scenario aspect=gate
    // @effects palette_default_sources_match_the_layout_declaration
    it('모집단이 비어 있지 않다 — 두 자리가 함께 만드는 데이터소스가 있다', () => {
        expect(
            shared().length,
            '팔레트와 레이아웃이 함께 만드는 데이터소스를 하나도 못 찾았다 — 아래 단언이 조용히 통과한다',
        ).toBeGreaterThan(0);
    });

    // @scenario aspect=gate
    // @effects palette_default_sources_match_the_layout_declaration
    it('설정 게이트와 실패용 기본값이 레이아웃 선언과 같다', () => {
        const layout = layoutSources();
        const palette = paletteSources();

        let checked = 0;

        for (const id of shared()) {
            const fromLayout = layout.get(id) as Node;
            const { entry, source } = palette.get(id)!;
            checked += 1;

            // 레이아웃이 설정으로 가르는 소스면 팔레트도 같은 조건으로 갈라야 한다.
            if (typeof fromLayout.if === 'string' && fromLayout.if !== '') {
                expect(
                    String(source.if ?? ''),
                    `팔레트 엔트리 ${entry} 의 ${id} 에 설정 게이트가 없다 — 표시 설정이 꺼진 ` +
                        '사이트에서 운영자가 블록을 놓자마자 방문자가 빈 상자를 본다',
                ).toBe(fromLayout.if);
            }

            // 레이아웃이 도착 여부로 게이트를 삼아 기본값을 뺀 소스면 팔레트도 빼야 한다.
            expect(
                source.fallback,
                `팔레트 엔트리 ${entry} 의 ${id} 에 실패용 기본값이 있으면 404 를 삼킨 뒤 그 빈 ` +
                    '목록이 「응답 도착」으로 읽혀, 꺼진 사이트에 문구조차 없는 빈 상자가 선다',
            ).toEqual(fromLayout.fallback);
        }

        expect(checked, '레이아웃과 팔레트가 함께 만드는 짝이 없다 — 위 반복이 빈 채로 끝났다').toBeGreaterThan(0);
    });

    // 데이터소스 게이트만으로는 **목록만 비고 상자는 그대로 선다** — 꺼진 사이트의 방문자가
    // 운영자가 켜지도 않은 기능의 빈 상자를 본다. 조각은 감싼 영역에 같은 조건을 걸어 아예
    // 그리지 않는다. 팔레트로 놓은 블록에는 감싼 영역이 없으므로 그 조건이 **노드에** 있어야
    // 같은 동작이 된다.
    // @scenario aspect=gate
    // @effects palette_default_node_carries_the_setting_gate
    it('레이아웃이 설정으로 가르는 컴포넌트는 팔레트 노드도 같은 조건을 든다', () => {
        const byEndpoint = layoutSourcesByEndpoint();
        const palette = paletteSources();
        const ids = shared();

        let checked = 0;

        for (const id of ids) {
            const { entry, source, node } = palette.get(id)!;

            // 정본은 **같은 API 를 부르는 레이아웃 선언**의 환경 게이트다. 종전에는 요구를 검사
            // 대상 자신(`globalPaths(source.if)`)에서 파생하고 그것이 비면 `continue` 했다 —
            // 팔레트 선언에서 `if` 를 지우면 요구가 함께 사라져 그 소스가 모집단에서 통째로
            // 빠지는 자기 충족이었다(앞선 검증이 결함 5 로 적출, 16차에도 남아 있었다).
            const wanted = requiredGates(source, byEndpoint);
            checked += 1;

            expect(
                wanted.length,
                `${entry} 의 ${id} 와 같은 API 를 부르는 레이아웃 선언이 환경 게이트를 하나도 들지 ` +
                    '않는다 — 요구를 파생할 정본이 사라졌다',
            ).toBeGreaterThan(0);

            const got = globalGates(node.if);

            for (const target of wanted) {
                expect(
                    got.includes(target),
                    `팔레트 엔트리 ${entry} 의 노드가 ${target} 를 보지 않는다 — 소스만 가르면 ` +
                        '목록만 비고 상자는 그대로 서서, 방문자가 운영자가 켜지도 않은 기능의 ' +
                        '빈 상자를 본다',
                ).toBe(true);
            }
        }

        expect(checked, '설정으로 갈리는 팔레트 소스를 못 찾았다 — 위 반복이 빈 채로 끝났다').toBeGreaterThan(0);
        expect(checked, '모집단 가운데 건너뛴 것이 있다 — 전량에 닿지 못했다').toBe(ids.length);
    });

    // 조건에 쓴 설정 키가 `sampleGlobal` 에 없으면 편집기에서 그 조건이 거짓이 되어, 운영자가
    // 블록을 떨궈 놓는 순간 캔버스에서 사라진다 — 오류도 경고도 남지 않는다. 형제 두 공개 위젯의
    // 설정 키가 거기 켠 값으로 선언돼 있는 것이 그 선례다.
    // @scenario aspect=gate
    // @effects palette_setting_gate_is_declared_in_the_sample_global
    it('조건에 쓴 설정 키가 표본 전역에 켠 값으로 있다', () => {
        const sampleGlobal = JSON.parse(
            fs.readFileSync(path.resolve(__dirname, '../../editor-spec/sampleGlobal.json'), 'utf8'),
        ) as Node;

        /** `_global.settings?.a?.b === true` 에서 `['a','b']` 를 뽑는다. */
        const settingPaths = (expr: string): string[][] =>
            [...expr.matchAll(/_global\.settings\??\.((?:[A-Za-z0-9_]+\??\.?)+)/g)].map((m) =>
                m[1].replace(/\?/g, '').split('.').filter(Boolean),
            );

        const paths: string[][] = [];
        for (const [, { source, node }] of paletteSources()) {
            for (const expr of [source.if, node.if]) {
                if (typeof expr === 'string') paths.push(...settingPaths(expr));
            }
        }

        expect(paths.length, '팔레트 조건에서 설정 경로를 하나도 못 뽑았다 — 아래 단언이 조용히 통과한다').toBeGreaterThan(0);

        for (const keys of paths) {
            let cursor: unknown = sampleGlobal.settings;
            for (const key of keys) {
                cursor = cursor && typeof cursor === 'object' ? (cursor as Node)[key] : undefined;
            }

            expect(
                cursor,
                `표본 전역에 설정 ${keys.join('.')} 가 켠 값으로 없다 — 편집기에서 조건이 거짓이 ` +
                    '되어 운영자가 블록을 떨궈 놓는 순간 캔버스에서 사라진다',
            ).toBe(true);
        }
    });

    // 편집기 속성 패널의 스타일 컨트롤 가운데 `styleProp` 으로 적용되는 것은 컴포넌트의
    // `style` prop 으로 내려온다. 컴포넌트가 그 prop 을 받지 않으면 운영자가 「폭」을 50%·75% 로
    // 바꿔도 아무 일이 일어나지 않고, 바뀌지 않는 이유도 화면에 나오지 않는다 — 선언은 있는데
    // 동작이 없는 죽은 컨트롤이다. 여백은 클래스로 적용돼 영향이 없다.
    //
    // 모집단은 **기본 데이터소스 선언을 가진 팔레트 항목**에서 파생한다(이 계획이 들여온
    // 기구다). 그런 항목이 하나 늘면 그 컴포넌트도 자동으로 모집단에 든다.
    // @scenario aspect=widget_render
    // @effects palette_components_accept_the_style_prop
    it('스타일 컨트롤을 선언한 컴포넌트가 그 값을 받는 prop 을 든다', () => {
        /**
         * 번들 확장이 올린 편집기 선언 전량. 종전에는 `sirsoft-board` 하나를 손으로 적어, 다른
         * 번들 확장이 기본 데이터소스와 스타일 컨트롤을 가진 팔레트 항목을 올려도 모집단에
         * 들지 않았다.
         *
         * 선언이 **분할 파일**로 쪼개진 확장이 있어 `editor-spec.json` 하나만 읽으면 그쪽
         * 엔트리를 통째로 놓친다 — 두 템플릿의 팔레트는 `editor-spec/componentPalette.json` 에
         * 있고 그 둘이 번들 엔트리의 대부분이다(선언 파일 6개 · 엔트리 136건 중
         * 132건이 분할 파일에 있다).
         */
        const extensionSpecJson = bundledDirs(
            'editor-spec.json',
            path.join('editor-spec', 'componentPalette.json'),
        ).map((file) => JSON.parse(fs.readFileSync(file, 'utf8')) as Node);

        /**
         * 컨트롤 정의도 **번들 전량**에서 모은다.
         *
         * 종전에는 sirsoft-basic 의 `controls.json` 한 벌만 읽었다 — 확장이 그 템플릿에 없는
         * 컨트롤 이름을 `styleControls` 에 쓰면 조회가 실패하고, 그 컴포넌트가 아래
         * `stylePropControls.length === 0` 으로 조용히 모집단에서 빠졌다.
         * 이제는 어디에도 정의가 없는 이름을 red 로 알린다.
         */
        const controlFiles = bundledDirs(path.join('editor-spec', 'controls.json'));
        const controlDefs: Node = Object.assign(
            {},
            ...controlFiles.map((file) => {
                const parsed = JSON.parse(fs.readFileSync(file, 'utf8')) as Node;
                return (parsed.controls ?? parsed) as Node;
            }),
        );

        expect(controlFiles.length, '컨트롤 정의 파일을 하나도 못 찾았다 — 아래 조회가 모두 실패한다').toBeGreaterThan(0);

        const specs: Node[] = [
            JSON.parse(fs.readFileSync(path.join(TEMPLATE_ROOT, 'editor-spec/componentPalette.json'), 'utf8')),
            ...extensionSpecJson,
        ];

        /** capability 선언도 분할 파일에 있을 수 있다 — 못 읽으면 그 컴포넌트가 조용히 빠진다. */
        const capabilities: Node = Object.assign(
            {},
            ...bundledDirs(path.join('editor-spec', 'componentCapabilities.json')).map(
                (file) => JSON.parse(fs.readFileSync(file, 'utf8')) as Node,
            ),
            ...extensionSpecJson.map((spec) => (spec.componentCapabilities ?? {}) as Node),
        );

        const components = new Set<string>();
        for (const spec of specs) {
            const entries = ((spec.componentPalette as Node)?.entries ?? spec.entries ?? {}) as Record<string, Node>;
            for (const entry of Object.values(entries)) {
                if (!Array.isArray(entry?.defaultDataSources)) continue;
                const name = String((entry.defaultNode as Node)?.name ?? '');
                if (name !== '') components.add(name);
            }
        }

        expect(components.size, '기본 데이터소스를 가진 팔레트 항목을 못 찾았다 — 아래 단언이 조용히 통과한다').toBeGreaterThan(0);

        let checked = 0;

        for (const component of components) {
            // capability 선언 자체가 사라지는 것도 잡는다. 종전에는 `styleControls` 가 없으면
            // `continue` 였다 — 죽은 컨트롤 선언을 지우면 그 컴포넌트가 모집단에서 빠져, 「폭을
            // 바꿰도 아무 일이 없다」는 상태가 그대로 남은 채 초록이 됐다.
            const styleControls: unknown = (capabilities[component] as Node)?.styleControls;

            expect(
                Array.isArray(styleControls),
                `${component} 에 editor-spec 의 스타일 컨트롤 선언(styleControls)이 없다 — 선언을 ` +
                    '지우면 운영자 속성 패널에서 그 컨트롤이 사라지고, 이 가드도 함께 빠진다',
            ).toBe(true);

            const keys = (styleControls as unknown[]) ?? [];

            // 이름에 맞는 정의가 어디에도 없으면 red. 종전에는 조회 실패가 곧 모집단 탈락이었다.
            for (const key of keys) {
                expect(
                    (controlDefs[String(key)] as Node)?.apply?.type,
                    `${component} 가 선언한 컨트롤 ${String(key)} 의 정의를 번들 어디에서도 못 ` +
                        '찾았다 — 이름이 틀리면 속성 패널에 그 컨트롤이 뜨지 않고 이 가드도 함께 빠진다',
                ).toBeTruthy();
            }

            const stylePropControls = keys.filter(
                (key) => (controlDefs[String(key)] as Node)?.apply?.type === 'styleProp',
            );

            expect(
                stylePropControls.length,
                `${component} 가 style prop 으로 적용되는 컨트롤을 하나도 선언하지 않는다 — 그 선언을 ` +
                    '지우면 아래 두 단언이 모집단에서 통째로 빠진다',
            ).toBeGreaterThan(0);

            const sources = componentFiles(component);

            expect(sources.length, `${component} 의 컴포넌트 소스를 못 찾았다`).toBeGreaterThan(0);

            for (const source of sources) {
                checked += 1;
                // 주석·문자열을 걷어낸 **코드 부분**만 본다 — 주석에 적어 둔 글자가 통과시키지
                // 못하게 한다.
                const code = codeOnly(fs.readFileSync(source, 'utf8'));

                expect(
                    /\bstyle\?:\s*React\.CSSProperties/.test(code),
                    `${path.basename(source)} 가 style prop 을 선언하지 않는다 — ` +
                        `${component} 는 ${stylePropControls.join(', ')} 를 선언했는데 운영자가 그 값을 ` +
                        '바꿔도 화면이 바뀌지 않는다',
                ).toBe(true);
                expect(
                    /style=\{style\}/.test(code),
                    `${path.basename(source)} 가 style 을 루트에 내려 주지 않는다 — prop 만 받고 ` +
                        '버리면 선언만 있고 동작이 없다',
                ).toBe(true);
            }
        }

        expect(checked, '스타일 컨트롤을 선언한 컴포넌트를 못 찾았다 — 위 반복이 빈 채로 끝났다').toBeGreaterThan(0);
    });

    // @scenario aspect=widget_render
    // @effects palette_default_node_binds_the_same_translated_props
    it('문구 props 를 레이아웃 노드와 같은 번역 키로 묶는다', () => {
        const palette = paletteSources();
        const ids = shared();

        /** 값 안의 `$t:` 키를 전부 모은다 — 중첩 객체(labels)까지 본다. */
        const translationKeys = (value: unknown, out: Set<string> = new Set()): Set<string> => {
            if (typeof value === 'string') {
                if (value.startsWith('$t:')) out.add(value);
                return out;
            }
            if (value && typeof value === 'object') {
                Object.values(value as Node).forEach((child) => translationKeys(child, out));
            }
            return out;
        };

        let checked = 0;
        let unnamed = 0;

        for (const id of ids) {
            const { entry, node } = palette.get(id)!;
            const name = String(node?.name ?? '');
            if (name === '') {
                unnamed += 1;
                continue;
            }

            // 정본은 레이아웃이 그 컴포넌트에 실제로 묶은 문구 키다 — 손으로 적지 않고
            // **번들 템플릿의 레이아웃 전량**에서 파생한다.
            const peers: Node[] = [];
            for (const file of layoutFiles()) {
                const tree = readLayout(file);
                if (tree === undefined) continue;
                for (const found of walk(tree)) {
                    if (found.name === name) peers.push(found);
                }
            }

            expect(
                peers.length,
                `레이아웃에서 ${name} 노드를 못 찾았다 — ${entry} 는 레이아웃과 같은 소스 id 를 ` +
                    '만드는데 그 컴포넌트를 쓰는 레이아웃이 없다',
            ).toBeGreaterThan(0);

            const fromLayout = new Set<string>();
            for (const found of peers) translationKeys(found.props, fromLayout);

            checked += 1;

            // 종전에는 이 수가 0 이면 `continue` 였다 — 레이아웃 노드에서 문구 키를 지우면
            // 팔레트 쪽 결함도 함께 검사 밖으로 빠져, 되돌려도 red 가 나지 않았다(16차
            // 검증). 지금은 「레이아웃이 그 컴포넌트를 쓰는데 묶은 문구 키가 없다」를 red 로 알린다.
            expect(
                fromLayout.size,
                `레이아웃이 ${name} 에 문구 키를 하나도 묶지 않았다 — 팔레트와 맞출 정본이 ` +
                    '사라졌고, 레이아웃 쪽도 컴포넌트 안 영문 기본값으로 떨어진다',
            ).toBeGreaterThan(0);

            const fromPalette = translationKeys(node.props);

            for (const key of fromLayout) {
                expect(
                    fromPalette.has(key),
                    `팔레트 엔트리 ${entry} 가 ${key} 를 묶지 않는다 — 비워 두면 컴포넌트 안 ` +
                        '영문 기본값으로 떨어져, 한국어 사이트에서 그 블록만 영문으로 뜬다',
                ).toBe(true);
            }
        }

        expect(checked, '문구 키를 묶은 레이아웃 노드를 하나도 못 찾았다 — 위 반복이 빈 채로 끝났다').toBeGreaterThan(0);
        expect(checked + unnamed, '모집단 가운데 어느 쪽으로도 세지 않은 것이 있다').toBe(ids.length);
    });
});

// 위 묶음은 **이 템플릿의 팔레트 파일 하나**만 읽고, 레이아웃에 같은 id 의 소스가 있는 것만
// 모집단에 넣는다. 그래서 모듈이 올린 팔레트 선언은 파일 자체가 검사 밖이고, 설령 읽어도 id 가
// 레이아웃과 달라(홈은 `recent_posts`, 모듈 팔레트는 `latest_posts`) 교집합에서 탈락했다 —
// 그 자리에 앞선 검증이 인기검색어에서 지운 것과 같은 결함(게이트 없음 + 실패용 기본값)이 그대로
// 남아 있었다. 그래서 이 묶음은 **짝이 없는 엔트리도 자기 계약을 지키는가**를
// 번들 확장 전량에서 잰다.
describe('팔레트 선언 자체 계약 — 번들 확장이 올린 모든 엔트리', () => {
    /** 팔레트 선언 파일을 저장소에서 파생한다 — 손으로 적으면 확장이 하나 늘 때 조용히 빠진다. */
    const specFiles = (): string[] =>
        bundledDirs('editor-spec.json', path.join('editor-spec', 'componentPalette.json'));

    type Entry = { file: string; entry: string; node: Node; sources: Node[] };

    /** 기본 데이터소스를 선언한 엔트리 전량. 모집단은 이 파생 결과다. */
    const entries = (): Entry[] => {
        const found: Entry[] = [];

        for (const file of specFiles()) {
            let spec: Node;
            try {
                spec = JSON.parse(fs.readFileSync(file, 'utf8')) as Node;
            } catch (error) {
                throw new Error(`팔레트 선언을 읽을 수 없다: ${path.relative(REPO, file)} — ${String(error)}`);
            }

            const bag = (spec.componentPalette ?? spec) as Node;

            for (const [entry, value] of Object.entries((bag.entries ?? {}) as Record<string, Node>)) {
                const declared: unknown = value?.defaultDataSources;
                if (!Array.isArray(declared)) continue;

                found.push({
                    file: path.relative(REPO, file).replace(/\\/g, '/'),
                    entry,
                    node: (value?.defaultNode ?? {}) as Node,
                    sources: declared.filter((source) => source && typeof source === 'object') as Node[],
                });
            }
        }

        return found;
    };

    /** 소스 전량을 그 엔트리와 함께 펼친다 — 아래 세 단언이 같은 모집단을 나눠 쓴다. */
    const allSources = (): { file: string; entry: string; node: Node; source: Node }[] =>
        entries().flatMap(({ file, entry, node, sources }) =>
            sources.map((source) => ({ file, entry, node, source })),
        );

    // @scenario aspect=gate
    // @effects palette_entries_from_every_bundled_extension_are_checked
    it('모집단이 비어 있지 않고 한 확장에 갇히지 않았다', () => {
        const found = entries();

        expect(
            found.length,
            '기본 데이터소스를 선언한 팔레트 엔트리를 하나도 못 찾았다 — 아래 단언이 조용히 통과한다',
        ).toBeGreaterThan(0);

        expect(
            new Set(found.map((item) => item.file)).size,
            '팔레트 선언 파일이 한 벌만 집혔다 — 모듈·플러그인이 올린 선언이 모집단에서 빠졌다. ' +
                '그 자리에 같은 결함이 남아도 이 시험은 초록이 된다',
        ).toBeGreaterThan(1);
    });

    // @scenario aspect=gate
    // @effects palette_gated_source_requires_the_same_gate_on_its_node
    it('같은 API 를 부르는 레이아웃 선언이 환경으로 갈리면 소스와 노드 둘 다 같은 조건을 든다', () => {
        const byEndpoint = layoutSourcesByEndpoint();

        expect(
            byEndpoint.size,
            '레이아웃에서 데이터소스를 하나도 못 모았다 — 아래 단언이 조용히 통과한다',
        ).toBeGreaterThan(0);

        const sources = allSources();
        let checked = 0;
        let unpaired = 0;

        for (const { file, entry, node, source } of sources) {
            const required = requiredGates(source, byEndpoint);
            if (required.length === 0) {
                // 짝이 요구를 내지 않는 소스는 아래 「짝이 없는 소스」 묶음이 같은 식으로 가려
                // 받는다 — 두 분기를 합쳐 모집단 전량에 닿는지 아래에서 센다.
                unpaired += 1;
                continue;
            }
            checked += 1;

            const onSource = globalGates(source.if);
            const onNode = globalGates(node.if);

            for (const gate of required) {
                // 소스 쪽 — 지우면 red 가 된다(종전에는 지우면 모집단에서 빠져 초록이었다).
                expect(
                    onSource.includes(gate),
                    `${file} 의 ${entry} 소스가 ${gate} 를 보지 않는다 — 같은 API 를 부르는 ` +
                        '레이아웃 선언은 그 조건으로 갈린다. 빠지면 기능이 꺼진 사이트에서도 ' +
                        '매 진입마다 404 를 받고 블록이 선다',
                ).toBe(true);

                // 노드 쪽 — 소스만 가르면 목록만 비고 상자는 그대로 선다.
                expect(
                    onNode.includes(gate),
                    `${file} 의 ${entry} 노드가 ${gate} 를 보지 않는다 — 소스만 가르면 목록만 ` +
                        '비고 상자는 그대로 서서, 방문자는 「아직 없다」와 「기능이 꺼졌다」를 ' +
                        '가릴 수 없고 운영자도 화면에서 알 수 없다',
                ).toBe(true);
            }
        }

        expect(
            checked,
            '레이아웃이 환경으로 가르는 API 를 부르는 팔레트 소스를 못 찾았다 — 위 반복이 빈 채로 끝났다',
        ).toBeGreaterThan(0);
        expect(
            checked + unpaired,
            '팔레트 소스 가운데 어느 쪽으로도 세지 않은 것이 있다 — 요구를 내는 짝이 있는 쪽과 ' +
                '없는 쪽을 합쳐 모집단 전량에 닿아야 한다',
        ).toBe(sources.length);
    });

    // 보내는 파라미터 값이 레이아웃과 같아야 한다. 레이아웃이 서버 설정에 맡긴 값을 팔레트가
    // 박으면, 운영자가 그 설정을 고쳐도 팔레트로 놓은 블록만 바뀌지 않아 같은 위젯이 놓인
    // 자리에 따라 다르게 보이고 운영자는 왜 안 듣는지 화면에서 알 수 없다. 위 「params 에
    // 개수가 없다」 단언이 레이아웃 쪽에만 걸려 있어 팔레트에 같은 결함이 남아 있었다
    // (팔레트가 개수 5 를 박아 「대시보드 TOP N」이 듣지 않았다). 키만 재면
    // 같은 키에 **다른 값**을 박아도 통과한다 — 팔레트가 `period:'week'`, 레이아웃이 `'today'`
    // 면 같은 위젯이 놓인 자리에 따라 다른 기간을 보인다.
    //
    // 이 단언이 **이 묶음에** 있는 까닭: 종전에는 위 묶음(이 템플릿 팔레트 파일 한 벌 ∩ 레이아웃
    // id)에 있어 모집단이 세 건이었다. 최신글은 두 자리가 이름을 달리 쓰고(홈 `recent_posts` ↔
    // 모듈 팔레트 `latest_posts`) 선언 파일도 모듈 쪽이라, 파일로도 id 로도 두 번 탈락해 값
    // 비교에 든 적이 없었다 — 게이트·기본값 축만 앞선 검증에 엔드포인트 짝맞춤으로 바뀌고 이 축은
    // id 기준으로 남아 있었다. 모집단을 **번들 확장 전량 × 엔드포인트 짝맞춤**
    // 으로 옮기고, 비교하는 값은 `sentValues` 가 모으는 「서버가 받는 값」으로 둔다.
    // @scenario aspect=gate
    // @effects palette_default_sources_match_the_layout_declaration
    it('보내는 파라미터 값이 같은 API 를 부르는 레이아웃 선언과 같다', () => {
        const byEndpoint = layoutSourcesByEndpoint();
        const sources = allSources();

        expect(
            byEndpoint.size,
            '레이아웃에서 데이터소스를 하나도 못 모았다 — 아래 단언이 조용히 통과한다',
        ).toBeGreaterThan(0);
        expect(sources.length, '팔레트 소스를 하나도 못 찾았다 — 아래 단언이 조용히 통과한다').toBeGreaterThan(0);

        let checked = 0;
        let unpaired = 0;

        for (const { file, entry, source } of sources) {
            const endpoint = typeof source.endpoint === 'string' ? source.endpoint.split('?')[0] : '';
            const peers = byEndpoint.get(endpoint) ?? [];

            if (peers.length === 0) {
                // 레이아웃에 짝이 없으면 값을 맞출 정본이 없다. 그 엔트리는 아래 「짝이 없는
                // 소스」 단언이 따로 잰다 — 여기서는 전량 도달을 세는 데만 쓴다.
                unpaired += 1;
                continue;
            }

            // 화면 경로 값(`{{route.…}}`)으로 범위를 좁히는 짝은 정본이 아니다 — 그룹 메인(게시판 모듈 1.3.4)의
            // `groupLatest` 는 같은 최신글 API 에 `board_group={{route.slug}}` 를 실어 그 그룹 글만 받는다.
            // 팔레트 블록은 놓일 화면의 경로를 모르므로 그 값을 따라 박을 수 없고, 박지 않는 것이 맞다.
            // 경로에 묶이지 않은 짝(홈 `recent_posts`)과는 계속 값이 같아야 한다.
            const canonicalPeers = peers.filter(
                (peer) => !Object.values(sentValues(peer)).some((value) => /\{\{\s*route\./.test(value)),
            );
            expect(
                canonicalPeers.length,
                `${endpoint} 를 부르는 레이아웃 짝이 모두 화면 경로에 묶였다 — 팔레트 값을 맞출 정본이 없다`,
            ).toBeGreaterThan(0);

            checked += 1;

            for (const peer of canonicalPeers) {
                expect(
                    sentValues(source),
                    `${file} 의 ${entry} 가 ${endpoint} 에 레이아웃과 다른 값을 보낸다 — 레이아웃이 ` +
                        '서버 설정에 맡긴 값을 여기서 박으면 운영자가 그 설정을 고쳐도 이 블록만 안 ' +
                        '바뀌고, 같은 키에 다른 값을 박으면 놓인 자리에 따라 다르게 보인다',
                ).toEqual(sentValues(peer));
            }
        }

        expect(checked, '레이아웃과 같은 API 를 부르는 팔레트 소스가 없다 — 위 반복이 빈 채로 끝났다').toBeGreaterThan(0);
        expect(
            checked + unpaired,
            '팔레트 소스 가운데 어느 쪽으로도 세지 않은 것이 있다 — 모집단 전량에 닿지 못했다',
        ).toBe(sources.length);
    });

    // @scenario aspect=gate
    // @effects palette_gated_source_keeps_no_failure_fallback
    it('환경으로 갈리는 소스에는 실패용 기본값을 두지 않는다', () => {
        const byEndpoint = layoutSourcesByEndpoint();

        const sources = allSources();
        let checked = 0;
        let unpaired = 0;

        for (const { file, entry, source } of sources) {
            // 판정 근거를 자기 `if` 가 아니라 레이아웃 짝에서 가져온다 — 자기 `if` 로 재면
            // `if` 를 지운 선언이 이 단언도 함께 빠져나간다.
            if (requiredGates(source, byEndpoint).length === 0) {
                unpaired += 1;
                continue;
            }
            checked += 1;

            expect(
                source.fallback,
                `${file} 의 ${entry} 소스에 실패용 기본값이 있다 — 404 를 삼킨 뒤 그 빈 목록이 ` +
                    '「응답이 도착했는가」 판정을 통과해, 꺼진 사이트에도 상자가 그대로 선다',
            ).toBeUndefined();
        }

        expect(
            checked,
            '레이아웃이 환경으로 가르는 API 를 부르는 팔레트 소스를 못 찾았다 — 위 반복이 빈 채로 끝났다',
        ).toBeGreaterThan(0);
        expect(
            checked + unpaired,
            '팔레트 소스 가운데 어느 쪽으로도 세지 않은 것이 있다 — 요구를 내는 짝이 있는 쪽과 ' +
                '없는 쪽을 합쳐 모집단 전량에 닿아야 한다',
        ).toBe(sources.length);
    });

    // 위 두 단언은 **레이아웃에 짝이 있는** 소스만 잰다. 짝이 없으면 `requiredGates` 가 빈 배열을
    // 돌려주고 `continue` 로 건너뛰므로, 번들 레이아웃 전체에 0건인 엔드포인트를 부르는 엔트리는
    // 게이트도 실패용 기본값도 **무판정**이었다 — 히어로 슬라이더(`/api/plugins/
    // sirsoft-hero_section/hero`)와 소셜 로그인 버튼(`/api/plugins/sirsoft-social_login/
    // providers`) 둘이 그 상태였고, 둘 다 `fallback` 을 들고 있어 기본값 단언까지 함께 빠졌다
    //.
    //
    // 짝이 없으면 「레이아웃이 어떻게 가르는가」를 정본으로 쓸 수 없다. 그래서 요구를 성격에 맞게
    // 가른다 — 짝이 있으면 그 선언에서 요구를 파생하고(위 두 단언), 짝이 없으면 **빈·실패 응답에서
    // 블록 자체가 그려지지 않음**을 요구한다. 그 보호가 서는 자리는 셋이다.
    // @scenario aspect=gate
    // @effects palette_gated_source_requires_the_same_gate_on_its_node, palette_gated_source_keeps_no_failure_fallback
    it('레이아웃에 짝이 없는 소스는 빈 응답에서 블록 자체가 그려지지 않는다', () => {
        const byEndpoint = layoutSourcesByEndpoint();
        const sources = allSources();

        expect(sources.length, '팔레트 소스를 하나도 못 찾았다 — 아래 단언이 조용히 통과한다').toBeGreaterThan(0);

        let checked = 0;
        let paired = 0;

        for (const { file, entry, node, source } of sources) {
            // 가름 조건을 위 두 묶음과 **같은 식**으로 둔다. 종전에는 이 묶음이 「짝이 있는가」
            // (`byEndpoint` 히트)로 가르고 위 두 묶음은 「짝이 요구를 내는가」(`requiredGates`)로
            // 갈라, **짝은 있는데 그 짝에 환경 게이트가 없는** 소스가 세 묶음 모두에서 빠지는
            // 무판정 구간이 있었다 — 레이아웃 피어의 `if` 한 줄을 지우면 그 소스의 게이트·기본값이
            // 다시 아무도 재지 않는 상태로 돌아갔다. 두 분기를 여집합으로 맞춘다.
            if (requiredGates(source, byEndpoint).length > 0) {
                paired += 1;
                continue;
            }
            checked += 1;

            const endpoint = typeof source.endpoint === 'string' ? source.endpoint.split('?')[0] : '';
            const id = String(source.id ?? '');
            const nodeIf = typeof node.if === 'string' ? node.if : '';
            const component = String(node.name ?? '');
            const hasFallback = source.fallback !== undefined;
            const protections: string[] = [];

            // ① 노드 조건이 그 소스의 **내용이 1건 이상**임을 본다. 실패용 기본값이 있어도
            //    서는다 — `sirsoft-hero_section.HeroSlider` 가 이 자리다
            //    (`{{(heroSectionHome?.data?.banners ?? []).length > 0}}`, fallback `{data:null}`).
            if (id !== '' && new RegExp(`\\b${id}\\b[^|&]*\\.length\\s*(?:>\\s*0|>=\\s*1)`).test(nodeIf)) {
                protections.push('노드 조건이 내용 1건 이상을 본다');
            }

            // ② 노드 조건이 환경(운영자가 끌 수 있는 설정·모듈)을 본다.
            if (globalGates(nodeIf).filter(isEnvironmentGate).length > 0) {
                protections.push('노드 조건이 환경을 본다');
            }

            // ③ 실패용 기본값이 **없고** 노드 조건이 응답 도착을 본다. 기본값이 있으면 404 를
            //    삼킨 뒤 그 값이 도착으로 읽히므로 도착만 보는 조건은 보호가 되지 못한다.
            if (!hasFallback && id !== '' && new RegExp(`\\b${id}\\s*\\?\\.`).test(nodeIf)) {
                protections.push('기본값이 없고 노드 조건이 도착을 본다');
            }

            // ④ 컴포넌트가 0건이면 아무것도 그리지 않는다 —
            //    `sirsoft-social_login.ProviderButtons` 는 노드 조건 없이 이 보호만으로 선다.
            if (component !== '' && drawsNothingWhenEmpty(component)) {
                protections.push('컴포넌트가 0건에서 아무것도 그리지 않는다');
            }

            expect(
                protections.length,
                `${file} 의 ${entry} 가 부르는 ${endpoint} 는 번들 레이아웃 전체에 짝이 없는데, ` +
                    '빈·실패 응답에서 블록이 그려지지 않게 하는 보호가 하나도 없다 — 노드 조건이 ' +
                    `그 소스의 내용·도착이나 환경을 보거나, 컴포넌트 ${component || '(이름 없음)'} 가 ` +
                    '0건일 때 아무것도 그리지 않아야 한다. 어느 쪽도 없으면 운영자가 블록을 놓는 ' +
                    '순간 방문자가 내용 없는 상자를 본다',
            ).toBeGreaterThan(0);
        }

        expect(
            checked,
            '레이아웃에 짝이 없는 팔레트 소스를 못 찾았다 — 위 반복이 빈 채로 끝났다',
        ).toBeGreaterThan(0);
        expect(
            checked + paired,
            '팔레트 소스 가운데 어느 쪽으로도 세지 않은 것이 있다 — 짝이 있는 쪽과 없는 쪽을 ' +
                '합쳐 모집단 전량에 닿아야 한다',
        ).toBe(sources.length);
    });
});
