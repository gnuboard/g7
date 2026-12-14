/**
 * @file ecommerceSettingsProductDisplayFill.test.tsx
 * @description 환경설정 > 상품 진열 「관련상품 채우기」 선택
 *
 * 선택지는 「직접 고른 것 먼저 + 남은 칸 자동」(manual_then_auto, 기본)과 「직접 고른 것만」(manual_only) 둘이다. 고르면
 * `form.product_display.related_fill_mode` 가 바뀌고 변경 표시가 서며, 설정 저장은 폼의 product_display 구획을 그대로 보낸다.
 * 값이 없으면(기설치본 첫 진입) 기본값을 보인다. 실제 렌더러로 그려 선택지 두 개와 고른 값이 DOM 에 나오는지도 잰다.
 *
 * @vitest-environment jsdom
 */

import React from 'react';
import { describe, it, expect, beforeEach } from 'vitest';
import { createLayoutTest } from '@core/template-engine/__tests__/utils/layoutTestUtils';
import { ComponentRegistry } from '@core/template-engine/ComponentRegistry';
import tab from '../../../layouts/admin/partials/admin_ecommerce_settings/_tab_product_display.json';
import defaults from '../../../../config/settings/defaults.json';
import settingsKo from '../../../lang/partial/ko/admin/settings.json';
import settingsEn from '../../../lang/partial/en/admin/settings.json';
import { actionsFor, byId, ev, helpers, run, type Json } from '../utils/layoutActionRunner';

const select = byId(tab, 'product_display_fill_mode_select');

beforeEach(() => {
    const registry: any = ComponentRegistry.getInstance();
    registry.registry = {
        Div: { component: ({ children, ...p }: any) => <div {...p}>{children}</div>, metadata: { name: 'Div', type: 'basic' } },
        Fragment: { component: ({ children }: any) => <>{children}</>, metadata: { name: 'Fragment', type: 'layout' } },
        Select: {
            component: ({ options = [], value, onChange, ...p }: any) => (
                <select data-testid="fill-mode" aria-label={p['aria-label']} value={value} onChange={onChange ?? (() => {})}>
                    {options.map((o: any) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </select>
            ),
            metadata: { name: 'Select', type: 'basic' },
        },
    };
});

describe('관련상품 채우기 설정', () => {
    // @scenario case=fill_mode_setting_ui
    // @effects related_fill_mode_setting_rendered
    it('선택지는 manual_then_auto·manual_only 두 개이고 ko·en 문구가 있다', () => {
        expect(select.props.options.map((o: Json) => o.value)).toEqual(['manual_then_auto', 'manual_only']);
        expect(select.props['aria-label']).toBe('$t:sirsoft-ecommerce.admin.settings.product_display.fill_mode_label');
        for (const dict of [settingsKo, settingsEn] as Json[]) {
            for (const k of ['fill_mode_label', 'fill_mode_manual_then_auto', 'fill_mode_manual_only', 'fill_mode_hint']) {
                expect(dict.product_display[k], k).toBeTruthy();
            }
        }
    });

    // @scenario case=fill_mode_setting_ui
    // @effects related_fill_mode_setting_rendered
    it('기본값은 manual_then_auto 이고, 저장값이 없으면 그 값을 보인다', () => {
        const found = JSON.stringify(defaults).match(/"related_fill_mode":"([a-z_]+)"/);
        expect(found?.[1]).toBe('manual_then_auto');
        expect(ev(select.props.value, { _local: { form: { product_display: {} } } })).toBe('manual_then_auto');
        expect(ev(select.props.value, { _local: { form: { product_display: { related_fill_mode: 'manual_only' } } } })).toBe('manual_only');
    });

    // @scenario case=fill_mode_setting_ui
    // @effects related_fill_mode_setting_rendered
    it('고르면 form.product_display.related_fill_mode 만 바꾸고 다른 진열 값은 남긴 채 변경 표시를 세운다', () => {
        const s = { local: { form: { product_display: { related_order: 'sales', related_cache_hours: 24, related_fill_mode: 'manual_then_auto' } } }, global: {} };
        run(actionsFor(select, 'change'), s, { $event: { target: { value: 'manual_only' } } });
        expect(s.local.form.product_display).toEqual({ related_order: 'sales', related_cache_hours: 24, related_fill_mode: 'manual_only' });
        expect((s.local as Json).hasChanges).toBe(true);
    });

    // @scenario case=fill_mode_setting_ui
    // @effects related_fill_mode_setting_rendered
    it('읽기 전용이면 잠긴다', () => {
        expect(ev(select.props.disabled, { ...helpers(), _computed: { isReadOnly: true } })).toBe(true);
    });

    // @scenario case=fill_mode_setting_ui
    // @effects related_fill_mode_setting_rendered
    it('실제 렌더러로 그리면 선택지 두 개와 고른 값이 보인다', async () => {
        const utils = createLayoutTest({ version: '1.0.0', layout_name: 'test/fill-mode', components: [select] } as any, {
            initialState: { _local: { form: { product_display: { related_fill_mode: 'manual_only' } }, errors: {} } },
            initialData: { _computed: { isReadOnly: false } },
        });
        const { container } = await utils.render();
        const el = container.querySelector('[data-testid="fill-mode"]') as HTMLSelectElement;
        expect([...el.querySelectorAll('option')].map((o) => o.value)).toEqual(['manual_then_auto', 'manual_only']);
        expect(el.value).toBe('manual_only');
        utils.cleanup();
    });
});
