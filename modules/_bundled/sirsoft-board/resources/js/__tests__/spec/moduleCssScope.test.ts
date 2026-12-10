/**
 * 모듈 CSS 자기 공급 범위 계약 테스트
 *
 * 확장은 자기 CSS 를 자기 공급한다(확장 CSS 자기 공급 규약). 그 규칙이 자기 이름 밖으로
 * 흘러나오면 — 요소 선택자(`div`·`a`), 전역(`*`·`body`·`:root`), 템플릿 유틸리티 이름 —
 * **모듈을 켜는 순간 기존 화면의 모양이 바뀐다**. 그 변화는 스크린샷을 나란히 놓고서야
 * 보이므로 선언 쪽에서 막는다(계획 9-2 F-T8 의 염려를 정적으로 잠근 것).
 *
 * 모집단은 이 파일이 손으로 적지 않는다 — 모듈 CSS 원본에서 선택자를 전수로 뽑는다.
 */
import { describe, it, expect } from 'vitest';
import * as fs from 'node:fs';
import * as path from 'node:path';

function findProjectRoot(startDir: string): string {
  let dir = startDir;
  while (dir !== path.dirname(dir)) {
    if (fs.existsSync(path.join(dir, 'artisan'))) return dir;
    dir = path.dirname(dir);
  }
  return path.resolve(startDir, '../../../../../../..');
}

const REPO_ROOT = findProjectRoot(__dirname);
const CSS_DIR = path.join(REPO_ROOT, 'modules/_bundled/sirsoft-board/resources/css');

/**
 * 디렉터리 아래 CSS 파일 전량을 모읍니다.
 *
 * @param dir 훑을 디렉터리
 * @returns CSS 파일 절대 경로 목록
 */
function cssFilesUnder(dir: string): string[] {
  if (!fs.existsSync(dir)) return [];

  return fs
    .readdirSync(dir, { withFileTypes: true })
    .flatMap((entry) => {
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) return cssFilesUnder(full);
      return entry.isFile() && full.endsWith('.css') ? [full] : [];
    })
    .sort();
}

/**
 * 모집단 — 모듈이 자기 손으로 쓴 CSS 원본 전량.
 *
 * 파일 경로를 손으로 적지 않는다. 손지정은 모듈이 CSS 파일을 하나 더
 * 더하는 순간 그 파일을 검사 밖에 두어, 거기 적은 전역 규칙이 초록으로 지나간다.
 *
 * 생성물(`*.generated.css`)만 뺀다 — 그 파일은 템플릿의 의미 클래스 정의를 스크립트가 복사한
 * 사본이라(`scripts/extension-css/convert-layout-classes.mjs`) 템플릿 이름과 Tailwind 전역 변수
 * 초기화를 그대로 들고 있고, 모듈이 고치는 쪽은 그 원본인 템플릿이다.
 */
const SOURCE_FILES = cssFilesUnder(CSS_DIR).filter((file) => !file.endsWith('.generated.css'));

/** 이 모듈이 쓸 수 있는 클래스 이름공간 — 자기 이름 안이다. */
const ALLOWED_PREFIXES = ['board', 'sirsoft-board'];

/**
 * 클래스 이름이 모듈 자기 이름공간 안인지 — 접두 뒤에 **경계**가 와야 한다.
 *
 * 경계 없이 접두만 보면 `boardroom-panel`·`boardgame` 처럼 남이 가진 이름이 그대로 통과한다.
 *
 * @param name 클래스 이름
 * @returns 모듈 이름공간 안이면 true
 */
function insideOwnNamespace(name: string): boolean {
  return ALLOWED_PREFIXES.some(
    (prefix) => name === prefix || name.startsWith(`${prefix}-`) || name.startsWith(`${prefix}:`),
  );
}

/**
 * 모듈 밖 소유이지만 쓰는 것이 규약인 클래스.
 *
 * `dark` 는 테마를 알리려고 사이트가 `html` 에 붙이는 조상 클래스다 — 모듈이 자기 규칙을
 * 다크에서 다르게 주려면 이 조상을 가리킬 수밖에 없고, 이 클래스에 **스타일을 주지는 않는다**.
 */
const ALLOWED_ANCESTORS = ['dark'];

/**
 * 쉼표로 자르되 괄호 안은 건드리지 않는다.
 *
 * 이 프로젝트의 다크 모드 규칙은 `:is(...)`·`:where(...)` 안에 쉼표를 담는다 — 그냥 쪼개면
 * 「`*` 로 시작하는 전역 선택자」 같은 조각이 생겨 없는 위반이 잡힌다.
 *
 * @param text 선택자 묶음
 * @returns 선택자 목록
 */
function splitTopLevel(text: string): string[] {
  const out: string[] = [];
  let depth = 0;
  let buffer = '';

  for (const ch of text) {
    if (ch === '(' || ch === '[') depth++;
    else if (ch === ')' || ch === ']') depth = Math.max(0, depth - 1);

    if (ch === ',' && depth === 0) {
      out.push(buffer);
      buffer = '';
      continue;
    }

    buffer += ch;
  }
  out.push(buffer);

  return out;
}

/** at-rule 과 주석을 걷어 낸 뒤 선택자만 남긴다. */
function selectors(source: string): string[] {
  const withoutComments = source.replace(/\/\*[\s\S]*?\*\//g, '');
  const blocks = [...withoutComments.matchAll(/(^|[}])\s*([^{}@]+?)\s*\{/gm)].map((m) => m[2]);

  return blocks
    .flatMap((block) => splitTopLevel(block))
    .map((s) => s.trim())
    .filter((s) => s !== '' && !s.startsWith('@') && !/^(from|to|\d+%)$/.test(s));
}

/** 선택자 → 그 선택자가 적힌 파일(모듈 CSS 디렉터리 기준 상대 경로) */
const fileOfSelector = new Map<string, string>();
const all: string[] = [];

for (const file of SOURCE_FILES) {
  const relative = path.relative(CSS_DIR, file).split(path.sep).join('/');
  for (const selector of selectors(fs.readFileSync(file, 'utf-8'))) {
    all.push(selector);
    if (!fileOfSelector.has(selector)) fileOfSelector.set(selector, relative);
  }
}

/** 위반을 가리킬 때 어느 파일인지 함께 보인다 — 파일이 둘 이상이면 이름만으로는 못 찾는다. */
const labelled = (list: string[]): string =>
  list.map((selector) => `${fileOfSelector.get(selector) ?? '?'}: ${selector}`).join(' | ');

describe('sirsoft-board 모듈 CSS 범위', () => {
  // @scenario aspect=palette_default_data_source
  // @effects module_css_stays_inside_its_own_prefix
  it('CSS 원본 파일이 하나 이상 있다 (모집단이 비면 아래 단언이 조용히 통과한다)', () => {
    expect(SOURCE_FILES.length, `모듈 CSS 원본을 찾지 못했다: ${CSS_DIR}`).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects module_css_stays_inside_its_own_prefix
  it('선택자가 하나 이상 있다 (모집단이 비면 아래 단언이 조용히 통과한다)', () => {
    expect(all.length).toBeGreaterThan(0);
  });

  // @scenario aspect=palette_default_data_source
  // @effects module_css_stays_inside_its_own_prefix
  it('전역·요소 선택자를 쓰지 않는다', () => {
    // `*`·`body`·`html`·`:root` 나 맨 앞이 요소 이름인 선택자는 기존 화면 전체에 닿는다.
    const global = all.filter((s) => /(^|\s)(\*|body|html|:root)(\s|$|[.:[#])/.test(s));
    expect(global, `전역 선택자: ${labelled(global)}`).toEqual([]);

    const bareElement = all.filter((s) => /^[a-z][a-z0-9]*(\s|$|:|\[)/.test(s) && !/^(from|to)$/.test(s));
    expect(bareElement, `요소 선택자: ${labelled(bareElement)}`).toEqual([]);
  });

  // @scenario aspect=palette_default_data_source
  // @effects module_css_stays_inside_its_own_prefix
  it('모든 클래스 이름이 모듈 자기 접두 안에 있다', () => {
    // 주석·URL·파일 경로의 점(`.css`·`.mjs`)을 집지 않도록 **선택자 문자열에서만** 뽑는다.
    const fileOfClass = new Map<string, string>();
    for (const selector of all) {
      for (const match of selector.matchAll(/\.([a-zA-Z_][a-zA-Z0-9_-]*)/g)) {
        if (!fileOfClass.has(match[1])) {
          fileOfClass.set(match[1], fileOfSelector.get(selector) ?? '?');
        }
      }
    }

    const classes = [...fileOfClass.keys()];
    expect(classes.length, '클래스 이름을 하나도 찾지 못했다').toBeGreaterThan(0);

    const outside = classes.filter(
      (name) => !insideOwnNamespace(name) && !ALLOWED_ANCESTORS.includes(name),
    );
    expect(
      outside,
      `모듈 이름공간(${ALLOWED_PREFIXES.join('·')}) 밖 클래스: ${outside
        .map((name) => `${fileOfClass.get(name)}: ${name}`)
        .join(' | ')} — 템플릿·다른 확장과 이름이 겹치면 기존 화면 모양이 바뀐다`,
    ).toEqual([]);
  });
});
