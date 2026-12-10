import { defineConfig } from 'vitest/config';
import path from 'path';
import fs from 'fs';

// 프로젝트 루트를 동적으로 탐색 (artisan 파일 기준)
function findProjectRoot(startDir: string): string {
    let dir = startDir;
    while (dir !== path.dirname(dir)) {
        if (fs.existsSync(path.join(dir, 'artisan'))) return dir;
        dir = path.dirname(dir);
    }
    return path.resolve(startDir, '../../'); // fallback
}

const projectRoot = findProjectRoot(__dirname);

export default defineConfig({
    // 컴포넌트 테스트의 JSX 는 자동 런타임으로 바꾼다(빌드 설정과 같다)
    esbuild: {
        jsx: 'automatic',
    },
    test: {
        globals: true,
        // 기본은 node 다 — 구운 레이아웃 JSON 을 읽는 계약 테스트가 대부분이다. 화면을 그리는 테스트는 파일 머리에
        // `@vitest-environment jsdom` 을 적는다.
        environment: 'node',
        include: ['resources/js/**/*.{test,spec}.{ts,tsx}'],
        exclude: ['node_modules/', 'dist/'],
    },
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
            '@core': path.resolve(projectRoot, 'resources/js/core'),
        },
    },
});
