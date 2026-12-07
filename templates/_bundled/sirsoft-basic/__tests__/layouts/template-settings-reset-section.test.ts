/**
 * @file template-settings-reset-section.test.ts
 * @description 템플릿 설정 화면의 「기본값으로」는 지금 보고 있는 탭(섹션)만 되돌린다.
 *
 * 결함: 초기화 호출이 본문 없이 나가 「홈」 탭에서 눌러도 브랜딩·헤더·푸터까지 모든 섹션이 한 번에 초기화됐다
 *   (로고·메뉴·저작권 문구·소셜 주소가 함께 사라진다). 서버 초기화는 `section` 을 받으면 그 섹션만 되돌리는데
 *   화면이 그 값을 보내지 않았다.
 *
 * 고침: 초기화 호출 본문에 지금 섹션(`_computed.activeSection`)을 싣는다. 저장 호출이 지금 탭 섹션만 보내는 것과 같은 범위다.
 *
 * 시나리오: case=settings_layout
 *
 * 효과: settings_reset_to_defaults
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const ROOT = (() => {
    let current = path.dirname(fileURLToPath(import.meta.url));
    while (!fs.existsSync(path.join(current, 'template.json'))) current = path.dirname(current);

    return current;
})();

type Node = Record<string, any>;

const layout: Node = JSON.parse(fs.readFileSync(path.join(ROOT, 'settings/template_settings.json'), 'utf-8'));

/** 트리에서 핸들러 이름이 같은 액션을 모두 모은다. */
const actionsOf = (tree: unknown, handler: string, out: Node[] = []): Node[] => {
    if (Array.isArray(tree)) tree.forEach((child) => actionsOf(child, handler, out));
    else if (tree && typeof tree === 'object') {
        const node = tree as Node;
        if (node.handler === handler) out.push(node);
        Object.values(node).forEach((value) => actionsOf(value, handler, out));
    }

    return out;
};

/** `{{식}}` 을 주어진 문맥으로 평가한다. */
const evaluate = (binding: string, scope: Record<string, unknown>): unknown =>
    new Function(...Object.keys(scope), `return (${binding.replace(/^\{\{|\}\}$/g, '')});`)(...Object.values(scope));

describe('템플릿 설정 「기본값으로」 — 지금 탭만 되돌린다', () => {
    const apiCalls = actionsOf(layout, 'apiCall');
    const reset = apiCalls.find((call) => String(call.target).endsWith('/settings/reset'))!;
    const save = apiCalls.find((call) => String(call.target).endsWith('/settings') && call.params?.method === 'PUT')!;

    // @scenario case=settings_layout
    // @effects settings_reset_to_defaults
    it('초기화 호출은 하나이고 POST 다', () => {
        expect(apiCalls.filter((call) => String(call.target).endsWith('/settings/reset'))).toHaveLength(1);
        expect(reset.params.method).toBe('POST');
    });

    // @scenario case=settings_layout
    // @effects settings_reset_to_defaults
    it('초기화 호출 본문에 지금 섹션이 실린다 — 본문이 없으면 서버가 모든 섹션을 되돌린다', () => {
        expect(reset.params.body, '초기화 호출에 본문이 없다(전체 초기화)').toBeTruthy();
        expect(String(reset.params.body)).toContain('_computed.activeSection');
        expect(evaluate(reset.params.body, { _computed: { activeSection: 'home' } })).toEqual({ section: 'home' });
        expect(evaluate(reset.params.body, { _computed: { activeSection: 'documents' } })).toEqual({ section: 'documents' });
    });

    // @scenario case=settings_layout
    // @effects settings_reset_to_defaults
    it('초기화와 저장이 같은 섹션을 가리킨다 — 둘 다 계산값 activeSection', () => {
        expect(String(save.params.body)).toContain('_computed.activeSection');
        expect(layout.computed.activeSection).toContain('_local.activeTab');
        // 화면 부품에도 같은 섹션이 내려간다(확인 창이 그 탭 이름을 보인다)
        expect(JSON.stringify(layout)).toContain('"activeSection":"{{_computed.activeSection}}"');
    });
});
