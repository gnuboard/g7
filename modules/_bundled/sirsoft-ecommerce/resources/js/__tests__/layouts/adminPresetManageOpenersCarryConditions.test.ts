/**
 * 관리자 목록 — 검색 프리셋 관리 창을 여는 버튼은 지금 조건을 먼저 옮겨 담는다.
 *
 * 관리 창의 [새로 추가] 는 저장 창을 바로 연다. 저장 창은 별도 컨텍스트라 목록 필터의 `_local` 을
 * 보지 못하고 `_global.savingPresetConditions` 만 저장한다. 그래서 관리 창을 여는 버튼이 그 값을
 * 채우지 않으면 [새로 추가] 로 만든 프리셋은 조건이 빈 채 저장된다(개인결제 목록에서 먼저 잡혔고,
 * 주문·상품·클레임 목록에도 같은 결함이 있었다).
 *
 * 모집단은 손으로 적지 않는다 — `partials/<화면>/_modal_preset_manage.json` 이 있는 화면 전부와,
 * 그 화면 레이아웃·조각에서 관리 창을 여는 모든 액션을 저장소에서 찾아 잰다. 새 목록 화면이
 * 프리셋 관리 창을 들이면 자동으로 이 검사에 들어온다.
 */
import { describe, it, expect } from 'vitest';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const LAYOUT_DIR = resolve(__dirname, '../../../layouts/admin');
const PARTIALS = resolve(LAYOUT_DIR, 'partials');

type AnyNode = Record<string, any>;

function walk(node: unknown, visit: (n: AnyNode) => void): void {
    if (Array.isArray(node)) {
        node.forEach((c) => walk(c, visit));
        return;
    }
    if (node && typeof node === 'object') {
        visit(node as AnyNode);
        Object.values(node as AnyNode).forEach((v) => walk(v, visit));
    }
}

/** 액션 트리를 앞에서부터(실행 순서대로) 핸들러 객체 목록으로 편다. */
function flatActions(actions: unknown): AnyNode[] {
    const out: AnyNode[] = [];
    walk(actions, (n) => {
        if (typeof n.handler === 'string') out.push(n);
    });
    return out;
}

const readJson = (p: string) => JSON.parse(readFileSync(p, 'utf-8'));

/** 프리셋 관리 창을 가진 화면 — 관리 창 안에 저장 창을 여는 [새로 추가] 가 있는 것만. */
const screens = readdirSync(PARTIALS)
    .filter((dir) => existsSync(resolve(PARTIALS, dir, '_modal_preset_manage.json')))
    .map((dir) => {
        const manage = readJson(resolve(PARTIALS, dir, '_modal_preset_manage.json'));
        const opensSave = flatActions(manage).some((a) => a.handler === 'openModal' && /preset_save/.test(String(a.target)));
        const files = [resolve(LAYOUT_DIR, `${dir}.json`), ...readdirSync(resolve(PARTIALS, dir)).filter((f) => f.endsWith('.json')).map((f) => resolve(PARTIALS, dir, f))].filter(existsSync);
        return { dir, manageId: manage.id as string, opensSave, files };
    })
    .filter((s) => s.opensSave);

describe('프리셋 관리 창 여는 버튼 — 지금 조건 옮겨 담기', () => {
    // @scenario surface=personal_payment_list
    // @scenario surface=order_list
    // @scenario surface=product_list
    // @scenario surface=claim_list
    // @effects preset_manage_add_new_saves_current_conditions
    it('모집단이 살아 있다 — 개인결제·주문·상품·클레임 목록이 들어온다', () => {
        expect(screens.map((s) => s.dir).sort()).toEqual(
            expect.arrayContaining([
                'admin_ecommerce_claim_list',
                'admin_ecommerce_order_list',
                'admin_ecommerce_personal_payment',
                'admin_ecommerce_product_list',
            ]),
        );
    });

    // @scenario surface=personal_payment_list
    // @scenario surface=order_list
    // @scenario surface=product_list
    // @scenario surface=claim_list
    // @effects preset_manage_add_new_saves_current_conditions
    it.each(screens.map((s) => [s.dir, s] as const))('%s — 관리 창을 여는 모든 버튼이 열기 전에 _global.savingPresetConditions 를 지금 조건으로 채운다', (_dir, screen) => {
        const openers: { file: string; acts: AnyNode[] }[] = [];

        for (const file of screen.files) {
            walk(readJson(file), (n) => {
                // 컴포넌트 노드의 이벤트 블록만 — `sequence` 같은 액션 자신의 `actions` 는 그 블록의 안쪽이다
                if (!Array.isArray(n.actions) || typeof n.handler === 'string') return;
                for (const block of n.actions) {
                    const acts = flatActions(block);
                    if (acts.some((a) => a.handler === 'openModal' && a.target === screen.manageId)) {
                        openers.push({ file, acts });
                    }
                }
            });
        }

        expect(openers.length, `${screen.dir} 에서 ${screen.manageId} 를 여는 버튼을 찾지 못했다`).toBeGreaterThan(0);

        for (const { file, acts } of openers) {
            const setIdx = acts.findIndex(
                (a) => a.handler === 'setState' && a.params?.target === 'global' && a.params?.savingPresetConditions === '{{_local.filter}}',
            );
            const openIdx = acts.findIndex((a) => a.handler === 'openModal' && a.target === screen.manageId);
            expect(setIdx, `${file} — 조건을 옮겨 담지 않고 관리 창을 연다`).toBeGreaterThanOrEqual(0);
            expect(openIdx, `${file} — 조건을 담기 전에 관리 창을 연다`).toBeGreaterThan(setIdx);
        }
    });
});
