/**
 * 회귀: 편집기 자리 글이 번역 키(`$t:…`) 그대로 보이지 않는다
 *
 * 편집기를 두는 화면은 자리 글을 `$t:키` 로 넘기는데, 엔진이 액션 인자의 값을 번역하지 않게 된 뒤(engine-v1.103.0)
 * 글쓰기·상품·페이지 등 모든 편집기의 빈 본문에 키가 그대로 보였다.
 *
 * @scenario-manifest tests/scenarios/editor-placeholder-translation.yaml
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import fs from 'fs';
import path from 'path';
import { resolvePlaceholder } from '../handlers/resolvePlaceholder';

afterEach(() => {
    delete (window as any).G7Core;
});

describe('편집기 자리 글', () => {
    /**
     * @scenario placeholder=key
     * @effects placeholder_key_is_translated
     */
    it('번역 키 하나면 화면 문구로 바꾼다', () => {
        const t = vi.fn(() => '내용을 입력하세요');
        (window as any).G7Core = { t };

        expect(resolvePlaceholder('$t:board.form.content_placeholder')).toBe('내용을 입력하세요');
        expect(t).toHaveBeenCalledWith('board.form.content_placeholder');
    });

    /**
     * @scenario placeholder=text, placeholder=missing
     * @effects plain_placeholder_is_kept
     */
    it('보통 글자와 빈 값은 그대로 둔다', () => {
        const t = vi.fn();
        (window as any).G7Core = { t };

        expect(resolvePlaceholder('본문을 적으세요')).toBe('본문을 적으세요');
        expect(resolvePlaceholder('본문 $t:common.save')).toBe('본문 $t:common.save');
        expect(resolvePlaceholder(undefined)).toBe('');
        expect(t).not.toHaveBeenCalled();
    });

    /**
     * @scenario placeholder=key
     * @effects init_editor_uses_translated_placeholder
     */
    it('편집기 초기화가 이 함수를 거친 자리 글을 쓴다', () => {
        const source = fs.readFileSync(path.resolve(__dirname, '../handlers/initEditor.ts'), 'utf-8');

        expect(source).toContain('const placeholder = resolvePlaceholder(params.placeholder);');
    });
});
