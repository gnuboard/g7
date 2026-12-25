/**
 * @file board-checkbox-spacing.test.ts
 * @description 게시판 관리 화면의 체크박스 줄 간격·들여쓰기·세로 맞춤 계약. 설정 줄이 다른 줄 안에 들어가면 줄 사이 여백과 구분선을 받지 못한다.
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = path.resolve(__dirname, '../../../layouts/admin/partials');

const LAYOUT_ROOT = path.resolve(__dirname, '../../../layouts');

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
/** 노드의 식별자(id·data-ref)를 돌려줍니다. */
const ref = (node: any): string => String(node?.id ?? node?.props?.['data-ref'] ?? '');

const DIRS = ['admin_board_settings', 'admin_board_form'];
const FILES = DIRS.flatMap((dir) => fs.readdirSync(path.join(ROOT, dir)).filter((f) => f.endsWith('.json')).map((f) => `${dir}/${f}`));

describe('게시판 관리 화면 — 체크박스 배치 계약', () => {
    // @scenario case=settings_row_nesting
    // @effects settings_rows_are_direct_siblings
    it.each(FILES.filter((f) => f.startsWith('admin_board_settings/_tab_board_settings_')))('%s: 설정 줄(field_*)이 다른 설정 줄 안에 들어가지 않는다', (file) => {
        const nested: string[] = [];
        const visit = (node: any, owner: string): void => {
            if (!node || typeof node !== 'object') return;
            if (Array.isArray(node)) return node.forEach((child) => visit(child, owner));
            const id = typeof node.name === 'string' && ref(node).startsWith('field_') ? ref(node) : '';
            if (id && owner) nested.push(`${owner} > ${id}`);
            Object.values(node).forEach((value) => visit(value, id || owner));
        };
        visit(read(file), '');
        expect(nested).toEqual([]);
    });

    // @scenario case=centered_row_checkbox
    // @effects centered_row_has_no_offset_checkbox
    it.each(FILES)('%s: 가운데 맞춤 줄에는 아래로 내린 체크박스를 쓰지 않는다', (file) => {
        const wrong = walk(read(file))
            .filter(([node, parent]) => /board-checkbox-aligned/.test(cls(node)) && /board-flex-center|board:items-center/.test(cls(parent)))
            .map(([node]) => node.props?.['data-testid'] ?? node.props?.checked);
        expect(wrong).toEqual([]);
    });

    // @scenario case=ip_target_group
    // @effects sub_options_indented_under_label
    it('「IP 를 보여 줄 자리」 선택지는 위 항목 이름 아래로 들여쓴다', () => {
        const nodes = walk(read('admin_board_settings/_tab_board_settings_basic.json'));
        const field = nodes.find(([node]) => ref(node) === 'field_ip_view_targets')?.[0];
        const group = walk(field).find(([node]) => /board:flex-wrap/.test(cls(node)))?.[0];
        expect(cls(group)).toContain('board-row-content-indent');
        expect(cls(group)).toContain('board:gap-y-2');
    });

    // @scenario case=field_input_under_label
    // @effects inputs_indented_under_label
    it.each([
        ['admin_board_settings/_tab_board_settings_basic.json', 'MultilingualInput', 'basic_defaults.content_tail'],
        ['admin_board_settings/_tab_board_settings_post.json', 'TagInput', 'basic_defaults.blocked_keywords'],
        ['admin_board_settings/_tab_board_settings_attachment.json', 'TagInput', 'basic_defaults.allowed_extensions'],
    ])('%s: %s(%s) 입력칸을 항목 이름 아래로 들여쓴다', (file, name, field) => {
        const hit = walk(read(file)).find(([node]) => node.name === name && node.props?.name === field);
        expect(hit, field).toBeTruthy();
        expect(cls(hit![1])).toContain('board-row-content-indent');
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

    // `size` 를 준 아이콘은 줄 높이가 무너져 첫 줄에서 어긋난다(7.2.3 실측 P6-14 — 위로 7px, 가운데 맞춤이면 아래로 7~22px)
    // @scenario case=notice_icon
    // @effects notice_icon_on_first_line
    it.each([
        ['admin_board_settings/_tab_board_settings_basic.json', 'page_info'],
        ['admin_board_settings/_tab_board_settings_bulk_apply.json', 'bulk_apply.checked_fields_notice'],
        ['admin_board_settings/_tab_spam_security.json', 'spam_security_identifier_info'],
        ['admin_board_settings/_tab_board_settings_permissions.json', 'permissions_table.bulk_apply_notice'],
    ])('%s: 「%s」 안내의 아이콘이 첫 줄에 선다', (file, key) => {
        const parent = walk(read(file)).find(([node]) => String(node.text ?? '').endsWith(key))?.[1];
        const icon = parent.children.find((child: any) => child.name === 'Icon');
        expect(icon.props?.size).toBeUndefined();
        expect(cls(icon)).toMatch(/(^|\s)board:self-start(\s|$)/);
        expect(cls(icon)).toMatch(/(^|\s)board:text-xs board:mt-0\.5(\s|$)/);
    });
});
