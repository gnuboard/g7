/**
 * @file admin-checkbox-alignment.test.ts
 * @description 관리자 화면의 체크박스를 이름의 첫 줄에 맞추는 계약.
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = path.resolve(__dirname, '../../layouts');

const LAYOUT_ROOT = path.resolve(__dirname, '../../layouts');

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

/** 넓은 화면에서 실제로 걸리는 클래스를 돌려줍니다(구간 값이 기본 클래스를 대신한다). */
const wide = (node: any): string => {
    const entry = Object.entries(node?.responsive ?? {}).find(([key]) => /^(desktop|768-|1024-)$/.test(key))?.[1] as any;
    return String(entry?.props?.className ?? cls(node));
};

describe('관리자 화면 — 체크박스 세로 맞춤 계약', () => {
    // @scenario case=filter_edit_checkbox
    // @effects filter_edit_checkbox_on_label_line
    it.each(['partials/admin_user_list/_partial_filter_section.json', 'partials/admin_schedule_list/_partial_filter_section.json', 'partials/admin_schedule_list/_tab_queue.json'])('%s: 위쪽 맞춤 조건 줄의 「검색 편집」 체크박스는 글자 높이만큼 내린다', (file) => {
        const boxes = walk(read(file)).filter(([node, parent]) =>
            node.name === 'Input' && /EditMode/.test(cls(node)) && /checkbox/.test(cls(node)) && /(^|\s)items-start/.test(wide(parent)));
        expect(boxes.length).toBeGreaterThan(0);
        expect(boxes.filter(([node]) => !/mt-0\.5/.test(cls(node))).map(([node]) => node.props?.['aria-label'])).toEqual([]);
    });

    // @scenario case=wrapping_label
    // @effects wrapping_label_checkbox_on_first_line
    it.each([
        ['partials/admin_settings/_tab_security_password_policy.json', 5],
        ['partials/admin_settings/_tab_security.json', 1],
    ])('%s: 접히는 이름의 체크박스 %i개는 첫 줄에 맞춘다', (file, count) => {
        const boxes = walk(read(file as string)).filter(([node, parent]) => node.name === 'Checkbox' && parent?.name === 'Label');
        expect(boxes.filter(([node, parent]) => /checkbox-aligned/.test(cls(node)) && /items-start/.test(cls(parent))).length).toBe(count);
        expect(boxes.filter(([, parent]) => /items-center/.test(cls(parent)))).toEqual([]);
    });

    // @scenario case=notice_icon
    // @effects notice_icon_on_first_line
    it('안내 상자의 아이콘은 여러 줄 글의 첫 줄에 맞춘다', () => {
        const files = fs.readdirSync(LAYOUT_ROOT, { recursive: true }).map(String).filter((f) => f.endsWith('.json'));
        const wrong = files.flatMap((file) => walk(JSON.parse(fs.readFileSync(path.join(LAYOUT_ROOT, file), 'utf8')))
            .filter(([node, parent]) => node.name === 'Icon' && /(^|[\s:])mt-(0\.5|1)(\s|$)/.test(cls(node)) && /alert-(info|warning|danger|success)/.test(cls(parent)))
            // 아이콘에 직접 준 self-start 는 상자의 items-start 와 같은 결과다(docs/rules/frontend-actions-binding.md 「안내 문구 앞 아이콘」)
            .filter(([node, parent]) => !/items-(start|center)|flex-start/.test(cls(parent)) && !/(^|[\s:])self-start(\s|$)/.test(cls(node)))
            .map(() => file));
        expect(wrong).toEqual([]);
    });

    // 여러 줄로 접히는 안내 세 곳은 아이콘이 상자 가운데로 내려가 있었다(7.2.3 실측 P6-14 — 1280 7px, 390 23~31px)
    // @scenario case=notice_icon
    // @effects notice_icon_on_first_line
    it.each([
        ['admin_settings.json', 'env_priority_banner'],
        ['partials/admin_settings/_tab_member_fields.json', 'member_fields_instant_notice'],
        ['partials/admin_settings/_tab_member_nickname.json', 'member_nickname_display_note'],
    ])('%s %s: 아이콘이 첫 줄에 선다', (file, ref) => {
        const box = walk(read(file)).find(([node]) => node.id === ref || node.props?.['data-ref'] === ref)?.[0];
        const icon = walk(box).find(([node]) => node.name === 'Icon')?.[0];
        expect(cls(icon)).toMatch(/(^|\s)self-start(\s|$)/);
        expect(cls(icon)).toMatch(/(^|\s)text-base(\s|$)/);
        expect(icon.props?.size).toBeUndefined();
    });
});
