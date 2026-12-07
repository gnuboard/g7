/**
 * @file home-page-placements.test.ts
 * @description 사이트 홈 본문에 다른 확장이 콘텐츠를 올릴 자리 둘(`home_content_top`·`home_content_bottom`).
 *
 * 홈 본문(`content` 슬롯)에는 확장이 끼어들 자리가 없었다 — 열린 자리는 본문 상자 밖 전폭 자리(`page_top` 의 `home_hero`)뿐이라
 * 본문 카드와 같은 폭으로 콘텐츠를 올릴 수 없었다. 본문 상자 맨 앞과 맨 아래 사이트 위젯(방문자 카운터) 앞에 빈 확장점을 둔다.
 * 템플릿은 자리만 열고 내용은 붙는 확장(페이지 모듈의 화면 노출 등)이 채운다. 붙는 확장이 없으면 아무것도 그리지 않는다.
 * 자리 이름은 다른 템플릿도 따르는 공개 계약이라 바꾸지 않는다.
 *
 * @scenario-manifest tests/scenarios/page-documents.yaml
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

type Node = Record<string, any>;

const LAYOUTS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../layouts');
const home: Node = JSON.parse(fs.readFileSync(path.join(LAYOUTS, 'home.json'), 'utf8'));

/** 이름이 같은 확장점 노드 전부. */
const slotsNamed = (root: unknown, name: string, out: Node[] = []): Node[] => {
    if (Array.isArray(root)) root.forEach((child) => slotsNamed(child, name, out));
    else if (root && typeof root === 'object') {
        const obj = root as Node;
        if (obj.type === 'extension_point' && obj.name === name) out.push(obj);
        Object.values(obj).forEach((child) => slotsNamed(child, name, out));
    }

    return out;
};

describe('홈 본문 확장 자리', () => {
    /** 홈 본문 상자(여백을 가진 컨테이너) — content 슬롯의 유일한 뿌리 */
    const box = (): Node => {
        expect(home.slots.content).toHaveLength(1);

        return home.slots.content[0];
    };
    const indexOf = (predicate: (n: Node) => boolean): number => box().children.findIndex(predicate);
    const isSlot = (name: string) => (n: Node) => n.type === 'extension_point' && n.name === name;

    // @scenario case=home_content_slots
    // @effects home_content_slots_open
    it.each(['home_content_top', 'home_content_bottom'])('%s 는 홈 전체에 하나이고 본문 상자의 직계 자식이다', (name) => {
        expect(slotsNamed(home, name)).toHaveLength(1);
        expect(indexOf(isSlot(name))).toBeGreaterThanOrEqual(0);
        // 본문 상자 밖 전폭 자리(page_top)에는 두지 않는다 — 그 자리는 히어로 배너 몫이다
        expect(slotsNamed(home.slots.page_top, name)).toHaveLength(0);
    });

    // @scenario case=home_content_slots
    // @effects home_content_slots_open
    it('home_content_top 은 본문 상자의 맨 앞이다 — 환영 카드 줄보다 먼저', () => {
        expect(indexOf(isSlot('home_content_top'))).toBe(0);
        expect(indexOf((n) => n.id === 'home_top_row')).toBe(1);
    });

    // @scenario case=home_content_slots
    // @effects home_content_slots_open
    it('home_content_bottom 은 방문자 카운터 바로 앞이다 — 홈의 섹션들(상품 섹션까지)보다 뒤', () => {
        const bottom = indexOf(isSlot('home_content_bottom'));
        const counter = indexOf((n) => n.partial === 'partials/_visitor_counter.json');

        expect(counter).toBe(box().children.length - 1);
        expect(bottom).toBe(counter - 1);
        expect(bottom).toBeGreaterThan(indexOf((n) => n.id === 'home_shop_sections'));
    });

    // @scenario case=home_content_slots
    // @effects home_content_slots_open
    it('두 자리는 기본 내용이 비어 있고 조건·본문 상자 클래스를 달지 않는다 — 붙는 확장이 없으면 화면이 그대로다', () => {
        for (const name of ['home_content_top', 'home_content_bottom']) {
            const slot = slotsNamed(home, name)[0];

            expect(slot.default).toEqual([]);
            expect(slot.if).toBeUndefined();
            // 본문 상자 안이라 히어로 자리처럼 본문 폭 클래스를 넘기지 않는다
            expect(Object.keys(slot.props ?? {}).filter((key) => key.startsWith('contentClass'))).toEqual([]);
        }
    });

    // @scenario case=home_content_slots
    // @effects home_content_slots_open
    it('기존 자리와 섹션은 그대로다 — 히어로 자리 하나, 본문 섹션 넷의 순서', () => {
        expect(slotsNamed(home, 'home_hero')).toHaveLength(1);
        const order = ['home_top_row', 'home_feature_row', 'home_board_summaries', 'home_shop_sections'].map((id) => indexOf((n) => n.id === id));

        expect(order).toEqual([...order].sort((a, b) => a - b));
        expect(order.every((index) => index > 0)).toBe(true);
    });
});
