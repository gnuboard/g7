/**
 * 관리자 회원 상세 동의 이력의 「경로」 칸 표시 계약
 *
 * @description
 * 이력 출처 값은 넷이다(register, admin, profile, unsubscribe_link). 예전 식은 register, admin 이 아니면 모두
 * 「마이페이지」로 보여, 메일 수신거부 링크로 철회한 행도 마이페이지에서 바꾼 것처럼 보였다.
 * 출처마다 제 문구를 보이고, 모르는 값은 원문 그대로 보이는지 굽힌 JSON 의 식을 실제로 평가해 잰다.
 *
 * @scenario-manifest plugins/_bundled/sirsoft-marketing/tests/scenarios/consent-history-source-label.yaml
 */

import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import detailLayout from '../../../extensions/user-marketing-detail.json';

/**
 * JSON 트리에서 조건을 만족하는 노드를 모두 모읍니다.
 *
 * @param node 탐색 대상
 * @param pred 판정 함수
 * @param out 결과 누적
 * @return 일치한 노드 목록
 */
function collect(node: unknown, pred: (o: Record<string, any>) => boolean, out: Record<string, any>[] = []): Record<string, any>[] {
    if (Array.isArray(node)) node.forEach((n) => collect(n, pred, out));
    else if (node && typeof node === 'object') {
        if (pred(node as Record<string, any>)) out.push(node as Record<string, any>);
        Object.values(node).forEach((v) => collect(v, pred, out));
    }
    return out;
}

/**
 * 「경로」 칸의 식을 평가할 수 있는 함수로 만듭니다 — `$t:` 문구 자리는 키 이름으로 바꿔 어느 문구를 골랐는지 본다.
 *
 * @return history 를 받아 표시값을 돌려주는 함수
 */
function sourceCell(): (history: Record<string, unknown> | undefined) => string {
    const nodes = collect(detailLayout, (o) => typeof o.text === 'string' && o.text.includes('history?.source'));
    expect(nodes).toHaveLength(1);
    const expr = (nodes[0].text as string).replace(/^\{\{/, '').replace(/\}\}$/, '');
    const plain = expr.replace(/'\$t:sirsoft-marketing\.([a-z_]+)'/g, "'t:$1'");

    // eslint-disable-next-line no-new-func
    return new Function('history', `return ${plain};`) as (history: Record<string, unknown> | undefined) => string;
}

describe('동의 이력 「경로」 칸 — 출처 4갈래', () => {
    /**
     * @scenario case=c01
     * @effects history_source_label_per_source
     */
    it.each([
        ['register', 't:source_register'],
        ['admin', 't:source_admin'],
        ['profile', 't:source_profile'],
        ['unsubscribe_link', 't:source_unsubscribe_link'],
    ])('출처 %s 는 제 문구(%s)로 보인다', (source, expected) => {
        expect(sourceCell()({ source })).toBe(expected);
    });

    /**
     * @scenario case=c02
     * @effects history_unknown_source_shown_raw
     */
    it('모르는 출처는 「마이페이지」가 아니라 원문 그대로, 값이 없으면 - 로 보인다', () => {
        const cell = sourceCell();

        expect(cell({ source: 'api_import' })).toBe('api_import');
        expect(cell({})).toBe('-');
        expect(cell(undefined)).toBe('-');
    });

    /**
     * @scenario case=c03
     * @effects history_source_label_per_source
     */
    it('새 출처 문구가 ko, en 에 있다', () => {
        const ko = JSON.parse(readFileSync(resolve(__dirname, '../../../lang/ko.json'), 'utf8'));
        const en = JSON.parse(readFileSync(resolve(__dirname, '../../../lang/en.json'), 'utf8'));

        expect(ko.source_unsubscribe_link).toBe('메일 수신거부 링크');
        expect(en.source_unsubscribe_link).toBe('Email unsubscribe link');
    });
});
