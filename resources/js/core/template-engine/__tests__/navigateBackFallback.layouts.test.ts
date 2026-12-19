/**
 * 번들 레이아웃의 navigateBack 은 모두 fallbackPath 를 준다
 *
 * `history.back()` 만 부르는 「취소」「뒤로」는 북마크·메일 링크·새 탭으로 바로 연 화면에서 사이트 밖으로 나간다.
 * 번들 템플릿·모듈·플러그인의 모든 레이아웃(짝 JSON)을 훑어 navigateBack 액션마다 비지 않은 fallbackPath 경로가 있는지 잠근다.
 */

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';

const REPO_ROOT = path.resolve(__dirname, '../../../../..');
const ROOTS = ['templates/_bundled', 'modules/_bundled', 'plugins/_bundled'];

/** 디렉터리 아래 레이아웃 짝 JSON(.g7.html 의 짝)을 모은다 */
function layoutJsonFiles(dir: string, out: string[] = []): string[] {
  if (!fs.existsSync(dir)) return out;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (entry.name === 'node_modules' || entry.name === 'vendor' || entry.name.startsWith('.')) continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) layoutJsonFiles(full, out);
    else if (entry.name.endsWith('.json') && fs.existsSync(full.replace(/\.json$/, '.g7.html'))) out.push(full);
  }
  return out;
}

/** navigateBack 액션을 모은다 */
function collectBackActions(node: unknown, out: Array<Record<string, any>> = []): Array<Record<string, any>> {
  if (Array.isArray(node)) node.forEach((n) => collectBackActions(n, out));
  else if (node && typeof node === 'object') {
    if ((node as Record<string, any>).handler === 'navigateBack') out.push(node as Record<string, any>);
    Object.values(node as Record<string, any>).forEach((v) => collectBackActions(v, out));
  }
  return out;
}

const sites = ROOTS.flatMap((root) => layoutJsonFiles(path.join(REPO_ROOT, root))).flatMap((file) => {
  const json = JSON.parse(fs.readFileSync(file, 'utf8'));
  return collectBackActions(json).map((action) => ({ file: path.relative(REPO_ROOT, file).split(path.sep).join('/'), action }));
});

describe('번들 레이아웃 navigateBack fallback', () => {
  // @scenario entry=direct, fallback=given
  // @effects bundled_layouts_give_fallback
  it('navigateBack 을 쓰는 레이아웃이 있다(모집단)', () => {
    expect(sites.length).toBeGreaterThanOrEqual(7);
  });

  // @scenario entry=direct, fallback=given
  // @effects bundled_layouts_give_fallback
  it.each(sites.map((s, i) => [`${s.file}#${i}`, s]))('%s 의 navigateBack 에 fallbackPath 경로가 있다', (_name, site) => {
    const fallback = (site as { action: Record<string, any> }).action.params?.fallbackPath;
    expect(typeof fallback).toBe('string');
    expect(String(fallback).startsWith('/')).toBe(true);
  });
});
