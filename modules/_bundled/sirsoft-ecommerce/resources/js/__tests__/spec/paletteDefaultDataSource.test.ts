// e2e:allow 선언 파일(editor-spec.json)을 읽는 정적 계약 시험 — 실행 코드가 없고 브라우저 동작도 없다
/**
 * 팔레트 선언 계약 — 이커머스 모듈이 올린 부품
 *
 * 편집기에서 블록을 놓으면 `defaultNode` 와 `defaultDataSources` 선언이 그대로 복사돼 레이아웃이 된다.
 * 부품이 읽는 속성 이름, 런타임이 읽는 데이터소스 어휘, 모듈이 꺼졌을 때의 조건, 캔버스 표본을 잠근다.
 *
 * @scenario-manifest tests/scenarios/label-products-widget.yaml
 */
import { describe, expect, it } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

const ROOT = path.resolve(__dirname, '../../../..');
const json = (file: string): any => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf-8'));
const spec = json('editor-spec.json');
const NAME = 'sirsoft-ecommerce.LabelProducts';
const entries = Object.entries<any>(spec.componentPalette.entries);
const entry = spec.componentPalette.entries[NAME];
const GATE = "{{_global.activeModules?.includes('sirsoft-ecommerce') ?? true}}";

/** 바인딩 식 `{{id?.a?.b ?? x}}` 이 가리키는 값을 표본에서 꺼낸다 */
const fromSample = (binding: string): any => {
    const [id, ...keys] = binding.replace(/^\{\{/, '').split(' ')[0].split('?.');

    return keys.reduce((value: any, key) => value?.[key], spec.sampleData.byDataSourceId[id]);
};

describe('이커머스 팔레트 선언', () => {
    // @scenario case=palette
    // @effects widget_palette_declared
    it('팔레트 묶음·부품 등재·번들 등록 이름이 한 이름으로 이어진다', () => {
        expect(spec.componentPalette.groups.flatMap((g: any) => g.components)).toEqual(entries.map(([name]) => name));
        expect(entries.map(([name]) => name)).toContain(NAME);
        expect(entry).toMatchObject({ requiresDefaultNode: true, defaultNode: { type: 'composite', name: NAME } });
        expect(json('components.json').components.composite.map((c: any) => `sirsoft-ecommerce.${c.name}`)).toContain(NAME);
        expect(fs.readFileSync(path.join(ROOT, 'resources/js/index.ts'), 'utf-8')).toContain('`${MODULE_IDENTIFIER}.LabelProducts`, LabelProducts');
    });

    // @scenario case=palette
    // @effects widget_palette_declared
    it('기본 노드의 속성은 모두 부품이 받는 이름이다', () => {
        const declared = Object.keys(json('components.json').components.composite.find((c: any) => c.name === 'LabelProducts').props);
        const source = fs.readFileSync(path.join(ROOT, 'resources/js/components/composite/LabelProducts.tsx'), 'utf-8');
        declared.forEach((key) => expect(source, key).toMatch(new RegExp(`\\n  ${key}\\?:`)));
        expect(Object.keys(entry.defaultNode.props).filter((key) => !declared.includes(key))).toEqual([]);
        expect(spec.componentCapabilities[NAME].dataProps.map((d: any) => d.propKey)).toEqual(['label', 'products']);
    });

    // @scenario case=palette
    // @effects widget_palette_gated_by_module
    it('노드와 데이터소스가 모두 모듈이 켜졌을 때만 살고, 실패용 기본값이 없으며 404 를 삼킨다', () => {
        const source = entry.defaultDataSources[0];
        expect(entry.defaultNode.if).toBe(GATE);
        expect(source).toMatchObject({
            id: 'label_products',
            type: 'api',
            endpoint: '/api/modules/sirsoft-ecommerce/products/by-label',
            method: 'GET',
            auth_mode: 'optional',
            if: GATE,
            params: { label: '', limit: 8, sort: 'latest' },
            errorHandling: { '404': { handler: 'suppress' } },
        });
        expect(source).not.toHaveProperty('fallback');
        expect(entry.defaultNode.props.loading).toBe('{{label_products === undefined}}');
    });

    // @scenario case=palette
    // @effects widget_sample_matches_response
    it('캔버스 표본이 라벨과 상품의 선언된 칸을 모두 갖고 사진이 있다', () => {
        const [labelProp, productsProp] = spec.componentCapabilities[NAME].dataProps;
        const label = fromSample(entry.defaultNode.props.label);
        const products = fromSample(entry.defaultNode.props.products);
        expect(Object.keys(label)).toEqual(expect.arrayContaining(labelProp.itemFields));
        expect(products.length).toBeGreaterThanOrEqual(4);
        products.forEach((p: any) => {
            expect(Object.keys(p)).toEqual(expect.arrayContaining(productsProp.itemFields));
            expect(p.thumbnail_url).toBeTruthy();
        });
    });

    // @scenario case=palette
    // @effects widget_palette_declared
    it('쓰는 문구가 ko·en 에 모두 있다', () => {
        const keys = [...new Set([...JSON.stringify([spec.componentPalette, spec.componentCapabilities]).matchAll(/\$t:sirsoft-ecommerce\.([a-z_.]+)/g)].map((m) => m[1]))];
        expect(keys.length).toBeGreaterThanOrEqual(9);
        ['ko', 'en'].forEach((locale) => {
            const dict = json(`resources/lang/${locale}.json`);
            expect(keys.filter((key) => typeof key.split('.').reduce((v: any, k) => v?.[k], dict) !== 'string'), locale).toEqual([]);
        });
    });
});
