import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

/**
 * sirsoft-page 모듈 빌드 설정
 *
 * 액션 핸들러, 컴포넌트 `sirsoft-page.PageSection`, 이 모듈 화면의 CSS(dist/css/module.css)를 담은 IIFE 번들이다.
 * 코어가 활성 모듈 번들을 페이지에 실으면 엔트리가 즉시 실행되어 핸들러와 컴포넌트를 등록한다.
 *
 * React 는 external 이다 — 코어가 페이지에 실어 둔 인스턴스를 빌려 쓴다(번들이 자기 사본을 품으면 훅 호출이 다른
 * 인스턴스에 걸린다). JSX 는 esbuild 자동 런타임으로 바꾸고 `react/jsx-runtime` 도 코어 전역을 쓴다.
 *
 * 화면 스타일은 이 모듈 자기 CSS(resources/css/main.css)다. Tailwind 는 이 모듈의 작성 도구로만 쓰며 `page:` 접두
 * 유틸리티만 만든다(preflight 없음). 엔트리가 CSS 를 import 하면 아래 assetFileNames 가 module.json
 * `assets.css.output` 과 같은 dist/css/module.css 로 낸다.
 *
 * 빌드: php artisan module:build sirsoft-page --production
 */
export default defineConfig({
    define: {
        'process.env.NODE_ENV': JSON.stringify('production'),
    },

    plugins: [tailwindcss()],

    // JSX 는 자동 런타임(react/jsx-runtime)으로 바꾼다 — 아래 external 로 코어 전역(ReactJSXRuntime)에 이어진다
    esbuild: {
        jsx: 'automatic',
    },

    build: {
        lib: {
            entry: path.resolve(__dirname, 'resources/js/index.ts'),
            name: 'SirsoftPage',
            fileName: 'module',
            formats: ['iife'],
        },

        outDir: 'dist',
        // 기본값 true 는 서빙 중인 산출물 디렉토리를 통째로 비운다 — 산출물 정리는 빌드 커맨드가 한다
        emptyOutDir: false,
        // 배포용 빌드(--production)는 G7_BUILD_SOURCEMAP=0 을 주입해 소스맵을 생성하지 않는다.
        sourcemap: !['0', 'false'].includes(process.env.G7_BUILD_SOURCEMAP ?? ''),

        rollupOptions: {
            external: ['react', 'react-dom', 'react/jsx-runtime'],
            output: {
                globals: {
                    react: 'React',
                    'react-dom': 'ReactDOM',
                    'react/jsx-runtime': 'ReactJSXRuntime',
                },
                entryFileNames: 'js/module.iife.js',
                chunkFileNames: 'js/[name]-[hash].js',
                // index.ts 가 불러오는 CSS 는 module.json assets.css.output 과 같은 경로로 낸다
                assetFileNames: (info) => (info.name?.endsWith('.css') ? 'css/module.css' : 'assets/[name][extname]'),
            },
        },

        minify: 'esbuild',
        target: 'es2020',
        // CSS 는 lightningcss 로 줄인다 — 기본(esbuild) 압축은 oklch() 색을 근삿값 16진수로 바꿔 템플릿 CSS 와 같은 색이
        // 계산값에서 달라진다(Tailwind 산출과 같은 도구로 압축).
        cssMinify: 'lightningcss',
        // CSS 대상 브라우저는 Tailwind 4 기준(Safari 16.4·Chrome 111·Firefox 128) — 색·중첩을 낮추지 않는다.
        cssTarget: ['chrome111', 'edge111', 'firefox128', 'safari16.4'],
    },

    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },
});
