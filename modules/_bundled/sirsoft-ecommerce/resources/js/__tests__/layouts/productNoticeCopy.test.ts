/**
 * @file productNoticeCopy.test.ts
 * @description 상품정보제공고시 보기 — [복사] 는 서버가 만든 사본을 골라 보이고 주소도 사본을 가리킨다
 *
 * @scenario-manifest tests/scenarios/mp11-product-notice.yaml
 */
import { describe, expect, it } from 'vitest';
import panel from '../../../layouts/admin/partials/admin_ecommerce_product_notice_index/_panel_view.json';
import { actionsFor, byId, ev, run, type Json, type RunState } from '../utils/layoutActionRunner';

const button = byId(panel, 'notice_template_copy_button');
const ORIGINAL = { id: 1, name: { ko: '의류' } };
const COPY = { id: 88, name: { ko: '의류 (복사)' } };
const press = (reply: Json) => {
    const s: RunState = { local: {}, global: { selectedTemplateId: 1, selectedTemplate: ORIGINAL, panelMode: 'view' } };

    return { s, log: run(actionsFor(button, 'click'), s, {}, undefined, () => reply as any) };
};

describe('상품정보제공고시 [복사]', () => {
    /**
     * @scenario surface=notice_copy
     * @effects notice_copy_selects_the_copy
     */
    it('고른 항목의 복사 주소로 한 번 보내고, 받은 사본을 골라 보인다', () => {
        const { s, log } = press({ ok: true, response: { message: '복사되었습니다', data: COPY } });
        expect(log.requests.map((r: Json) => [r.method, r.target])).toEqual([['POST', '/api/modules/sirsoft-ecommerce/admin/product-notice-templates/1/copy']]);
        expect(s.global.selectedTemplateId).toBe(88);
        expect(s.global.selectedTemplate).toEqual(COPY);
        expect(s.global.panelMode).toBe('view');
    });

    /**
     * @scenario surface=notice_copy
     * @effects notice_copy_selects_the_copy
     */
    it('주소의 id 도 사본으로 바꾼다 — 새로고침하면 원본이 열리지 않게', () => {
        const text = JSON.stringify(button);
        expect(text).toContain('"handler":"replaceUrl"');
        expect(text).toMatch(/"query":\{"id":"\{\{response\.data\.id\}\}","mode":"view"\}/);
    });

    /**
     * @scenario surface=notice_copy
     * @effects notice_copy_failure_keeps_selection
     */
    it('실패하면 고른 항목이 그대로 남는다', () => {
        const { s } = press({ ok: false, error: { status: 403, message: '권한이 없습니다' } });
        expect(s.global.selectedTemplateId).toBe(1);
        expect(s.global.selectedTemplate).toEqual(ORIGINAL);
    });

    /**
     * @scenario surface=notice_copy
     * @effects notice_copy_failure_keeps_selection
     */
    it('만들 권한이 없으면 눌리지 않고, 답이 오기 전 거듭 누르기를 막는다', () => {
        const off = (can: boolean | undefined) => ev(button.props.disabled, { _global: { selectedTemplate: { abilities: { can_create: can } } } });
        expect([off(true), off(false), off(undefined)]).toEqual([false, true, true]);
        expect(JSON.stringify(button)).toContain('"lockRepeatClick":true');
    });
});
