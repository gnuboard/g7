/**
 * 다크 모드의 파란 단추 — 흰 글자와 `dark:bg-blue-500` 을 함께 쓰지 않는다
 *
 * 흰 글자 / blue-500 의 명암비는 3.76 으로 본문 크기 기준 4.5 에 못 미친다. blue-600 은 5.1 이상이다.
 */
import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = path.resolve(__dirname, '../../layouts');

/** 클래스 문자열에서 어긋난 조각을 찾는다 (식 안 작은따옴표 조각은 따로 본다) */
const offenders = (source: string): string[] =>
  [...source.matchAll(/'[^'"<>]*'|class="[^"{}]*"/g)].map((m) => m[0]).filter((c) => c.includes('text-white') && /dark:bg-blue-500(?![/\d])/.test(c));

describe('다크 파란 단추 대비', () => {
  // @effects contrast_check_detects_bad_class_pair
  it('검사식이 어긋난 조각을 잡는다', () => {
    expect(offenders('<a class="text-white bg-blue-600 dark:bg-blue-500">')).toHaveLength(1);
    expect(offenders(`<a class="p-1 {{x ? 'bg-blue-600 text-white dark:bg-blue-500' : ''}}">`)).toHaveLength(1);
    expect(offenders('<a class="text-white dark:bg-blue-500/20">')).toHaveLength(0);
  });

  // @scenario mode=dark
  // @effects white_text_never_on_dark_blue_500
  it('레이아웃에 흰 글자와 blue-500 조합이 없다', () => {
    const files = (fs.readdirSync(ROOT, { recursive: true }) as string[]).filter((f) => f.endsWith('.g7.html'));
    expect(files.length).toBeGreaterThan(50);
    expect(files.filter((f) => offenders(fs.readFileSync(path.join(ROOT, f), 'utf8')).length > 0)).toEqual([]);
  });
});
