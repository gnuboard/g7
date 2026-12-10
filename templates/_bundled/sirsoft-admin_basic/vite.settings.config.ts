import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';
// @ts-expect-error — 빌드 스크립트는 JS 모듈이라 타입 선언이 없다
import { scopeSettingsCssPlugin } from './scripts/scope-settings-css.mjs';

/**
 * 템플릿 설정 화면 묶음 빌드
 *
 * 코어가 관리자 화면을 열 때 설치된 템플릿의 `dist/settings/settings.iife.js`·`settings.css` 를 플러그인 묶음처럼 싣는다
 * (이 템플릿이 꺼져 있거나 다른 관리자 템플릿이 켜져 있어도). 규약 경로라 이름을 바꾸지 않는다. Vite 라이브러리 모드는
 * IIFE 진입을 하나만 받으므로 본 묶음(vite.config.ts)과 따로 빌드한다 — `npm run build` 가 둘을 잇는다.
 */
export default defineConfig({
  define: {
    'process.env.NODE_ENV': JSON.stringify('production'),
  },

  // 가두기 후처리는 **맨 뒤**다 — 산출 CSS 의 `@layer utilities`·`components` 셀렉터를 화면 뿌리 안으로 좁힌다
  // (공개 #167). `main.css` 빌드(vite.config.ts)는 건드리지 않는다 — 이 템플릿이 켜진 관리자 템플릿일 때
  // 쓰는 전역 의미 클래스는 그대로여야 한다.
  plugins: [react(), scopeSettingsCssPlugin({ root: '.sirsoft-admin_basic-settings' })],

  build: {
    lib: {
      entry: path.resolve(__dirname, 'src/settings/index.ts'),
      name: 'SirsoftAdminBasicSettings',
      fileName: 'settings',
      formats: ['iife'],
    },

    outDir: 'dist',
    emptyOutDir: false,

    sourcemap: !['0', 'false'].includes(process.env.G7_BUILD_SOURCEMAP ?? ''),

    rollupOptions: {
      external: ['react', 'react-dom', 'react/jsx-runtime'],

      output: {
        globals: {
          react: 'React',
          'react-dom': 'ReactDOM',
          'react/jsx-runtime': 'ReactJSXRuntime',
        },

        assetFileNames: (assetInfo) => {
          if (assetInfo.name?.endsWith('.css')) {
            return 'settings/settings.css';
          }

          return 'settings/assets/[name][extname]';
        },

        entryFileNames: 'settings/settings.iife.js',
      },
    },

    minify: 'esbuild',
    target: 'es2020',
    chunkSizeWarningLimit: 1500,
  },

  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'src'),
      '@components': path.resolve(__dirname, 'src/components'),
    },
  },
});
