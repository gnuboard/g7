/**
 * 차단된 임베드 자리표시의 다크 색은 사이트의 다크 상태(중립 표식)만 따른다.
 *
 * 컴퓨터 설정(prefers-color-scheme)을 직접 보면, 컴퓨터는 다크인데 사이트는 라이트인 방문자에게 그 자리만 어둡게 보인다.
 *
 * @scenario-manifest tests/scenarios/blocked-embed-color-scheme.yaml
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const read = (path: string): string => readFileSync(resolve(__dirname, '../../..', path), 'utf8');

describe('차단된 임베드 자리표시의 다크 색', () => {
    /**
     * @scenario case=site_color_scheme
     * @effects blocked_embed_follows_site_color_scheme
     */
    it.each([
        ['소스', 'resources/css/main.css'],
        ['빌드 산출물', 'dist/css/plugin.css'],
    ])('%s: 컴퓨터의 다크 설정을 보지 않고 사이트의 중립 표식으로 칠한다', (_label, file) => {
        const css = read(file);

        expect(css).toContain('gdpr-blocked-embed');
        expect(css).toMatch(/gdpr-blocked-embed[^{}]*data-g7-color-scheme=["']?dark/);
        expect(css).not.toMatch(/prefers-color-scheme/);
    });
});
