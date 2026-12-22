/**
 * @file plugin-settings-radio-alignment.test.ts
 * @description 설정 화면 라디오를 이름의 첫 줄에 맞추는 계약.
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = path.resolve(__dirname, '../../../layouts/admin');

/** 레이아웃 JSON 을 읽습니다. */
function read(rel: string): any {
    return JSON.parse(fs.readFileSync(path.join(ROOT, rel), 'utf8'));
}

/** 모든 노드를 부모와 함께 폅니다. */
function walk(node: any, parent: any = null, out: Array<[any, any]> = []): Array<[any, any]> {
    if (!node || typeof node !== 'object') return out;
    if (Array.isArray(node)) {
        node.forEach((child) => walk(child, parent, out));
        return out;
    }
    const isNode = typeof node.name === 'string' && ('props' in node || 'children' in node || 'type' in node);
    if (isNode) out.push([node, parent]);
    Object.values(node).forEach((value) => walk(value, isNode ? node : parent, out));
    return out;
}

/** 노드의 클래스 문자열을 돌려줍니다. */
const cls = (node: any): string => String(node?.props?.className ?? '');

const SRC = 'plugin_settings.json';

describe('KG이니시스 본인인증 설정 — 라디오 세로 맞춤 계약', () => {
    // @scenario case=duplicate_field_radio
    // @effects radio_on_first_line
    it('위쪽 맞춤 줄의 라디오는 글자 높이만큼만 내린다', () => {
        const boxes = walk(read(SRC)).filter(([node]) => node.name === 'Input' && node.props?.type === 'radio');
        expect(boxes.length).toBeGreaterThan(0);
        const wrong = boxes.filter(([node, parent]) => !/verificationkginicis:items-start/.test(cls(parent)) || !/verificationkginicis:mt-0\.5/.test(cls(node))).map(([node]) => node.props?.name ?? node.props?.value);
        expect(wrong).toEqual([]);
    });
});
