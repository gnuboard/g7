/**
 * scope-settings-css.mjs — 설정 화면 묶음 CSS 를 화면 뿌리 클래스 안으로 가둔다 (공개 #167)
 *
 * 공개 규약(`docs/extension/template-settings.md` 「템플릿이 공급하는 것」)은 설정 CSS 를 화면 뿌리 클래스
 * 안으로 좁히라고 적고 있다. 손으로 쓴 의미 클래스는 `@variant`·중첩으로 이미 좁혀지지만, Tailwind 가 만드는
 * **유틸리티는 범위 제한 없이** `@layer utilities` 에 들어간다. 그 CSS 가 관리자 화면에 실리면 같은 레이어·같은
 * 특이도(0,1,0)인 관리자 템플릿의 반응형 변형 규칙을 「나중에 왔다」는 이유로 이긴다 — 공개 #167 의 기전이다.
 *
 * Tailwind v4 의 `@import` 옵션에는 범위 지정이 없고(설치본 4.x 의 옵션 토큰은 `prefix`·`important`·`source`·
 * `theme`·`reference`·`inline`·`static`·`default` 뿐), 접두(`prefix(ns)`) 방식은 설정 묶음이 **사용자 화면과
 * 공유하는 부품**을 쓰기 때문에 한 파일에 두 어휘가 섞여 구조적으로 막힌다. 그래서 **빌드 후처리**로 가둔다.
 *
 * 가두는 대상·비대상
 * - 대상: `@layer utilities{…}`·`@layer components{…}` 안의 스타일 규칙 셀렉터(중첩 `@media`·`@supports`·
 *   `@container` 안쪽까지).
 * - 비대상: `:root`/`:host`(색·간격 변수는 전역이어야 동작한다), `@property`·`@keyframes`(전역 등록 대상),
 *   `@layer properties`·`@layer theme`·`@layer base`, 레이어 밖 규칙(벤더 접두 CSS).
 *
 * 특이도는 (0,1,0)→(0,2,0) 으로 올라간다. **그 화면 안에서는 템플릿 값이 그대로 이기고**(설정 화면 겉모습 유지),
 * 밖에서는 아예 적용되지 않는다.
 *
 * 파싱은 중괄호 균형 스캔이다 — 정규식은 중첩 `@media`·주석 속 `}`·문자열 속 중괄호를 가르지 못한다.
 * 두 번 돌려도 결과가 같다(이미 뿌리를 포함한 셀렉터는 건드리지 않는다).
 */

/** 가두는 대상 레이어 이름 */
const SCOPED_LAYERS = new Set(['utilities', 'components']);

/** 안쪽으로 내려가는 조건부 묶음 규칙 */
const NESTING_AT_RULES = new Set(['media', 'supports', 'container', 'layer']);

/** 가두지 않는 셀렉터 머리 — 전역이어야 동작한다 */
const GLOBAL_SELECTOR_HEADS = [':root', ':host', 'html', '@'];

/**
 * 주석·문자열을 건너뛰며 한 글자 앞으로 갑니다.
 *
 * @param {string} css 원문
 * @param {number} i 현재 위치
 * @returns {number} 다음 위치 (주석·문자열이면 그 끝 다음)
 */
function skipTrivia(css, i) {
  if (css[i] === '/' && css[i + 1] === '*') {
    const end = css.indexOf('*/', i + 2);

    return end < 0 ? css.length : end + 2;
  }

  // 백슬래시 이스케이프는 한 덩어리다 — CSS 셀렉터의 `.after\:content-\[\'\'\]` 처럼 이스케이프된 따옴표를
  // 문자열 시작으로 읽으면 그 뒤의 `@layer utilities{` 블록을 통째로 놓친다(선례: 층 평탄화 사례 66).
  if (css[i] === '\\') {
    return i + 2;
  }

  if (css[i] === '"' || css[i] === "'") {
    const quote = css[i];
    let j = i + 1;

    while (j < css.length && css[j] !== quote) {
      j += css[j] === '\\' ? 2 : 1;
    }

    return j + 1;
  }

  return i + 1;
}

/**
 * 한 덩어리(블록 규칙 또는 선언문)의 끝 위치를 찾습니다.
 *
 * @param {string} css 원문
 * @param {number} start 시작 위치
 * @returns {{ end: number, braceAt: number }} 끝 위치와 여는 중괄호 위치(없으면 -1)
 */
function readChunk(css, start) {
  let i = start;
  let depth = 0;
  let braceAt = -1;

  while (i < css.length) {
    const c = css[i];

    if (c === '/' || c === '\\' || c === '"' || c === "'") {
      const next = skipTrivia(css, i);

      if (next !== i + 1) {
        i = next;
        continue;
      }
    }

    if (c === '{') {
      if (depth === 0) {
        braceAt = i;
      }
      depth += 1;
      i += 1;
      continue;
    }

    if (c === '}') {
      depth -= 1;
      i += 1;

      if (depth === 0) {
        return { end: i, braceAt };
      }

      continue;
    }

    if (c === ';' && depth === 0) {
      return { end: i + 1, braceAt: -1 };
    }

    i += 1;
  }

  return { end: css.length, braceAt };
}

/**
 * 셀렉터 목록을 최상위 쉼표로 나눕니다 — 괄호·대괄호·문자열 안의 쉼표는 자르지 않는다.
 *
 * @param {string} selector 셀렉터 목록
 * @returns {string[]} 셀렉터 조각
 */
function splitSelectorList(selector) {
  const parts = [];
  let depth = 0;
  let last = 0;
  let i = 0;

  while (i < selector.length) {
    const c = selector[i];

    if (c === '\\' || c === '"' || c === "'") {
      i = skipTrivia(selector, i);
      continue;
    }

    if (c === '(' || c === '[') {
      depth += 1;
    } else if (c === ')' || c === ']') {
      depth -= 1;
    } else if (c === ',' && depth === 0) {
      parts.push(selector.slice(last, i));
      last = i + 1;
    }

    i += 1;
  }

  parts.push(selector.slice(last));

  return parts;
}

/**
 * 셀렉터가 뿌리 클래스를 **클래스 토큰 그대로** 포함하는지 봅니다.
 *
 * `.foo-settings` 를 찾을 때 `.foo-settings-extra` 를 포함으로 세지 않기 위해 뒤 글자를 확인한다.
 *
 * @param {string} selector 셀렉터 조각
 * @param {string} rootClass 뿌리 클래스 (`.` 포함)
 * @returns {boolean} 포함하면 true
 */
function containsRootClass(selector, rootClass) {
  let from = 0;

  for (;;) {
    const at = selector.indexOf(rootClass, from);

    if (at < 0) {
      return false;
    }

    const after = selector[at + rootClass.length];

    if (after === undefined || !/[A-Za-z0-9_-]/.test(after)) {
      return true;
    }

    from = at + rootClass.length;
  }
}

/**
 * 셀렉터 조각 하나를 뿌리 안으로 가둡니다 (W8 변환 규칙).
 *
 * @param {string} raw 셀렉터 조각
 * @param {string} rootClass 뿌리 클래스 (`.` 포함)
 * @returns {string} 가둔 셀렉터
 */
function scopeSelectorPart(raw, rootClass) {
  const selector = raw.trim();

  if (selector === '') {
    return raw;
  }

  // ① 이미 뿌리를 포함하면 그대로 — 손으로 좁혀 둔 의미 클래스, 그리고 두 번 돌려도 같게(멱등)
  if (containsRootClass(selector, rootClass)) {
    return selector;
  }

  // 전역이어야 동작하는 머리는 가두지 않는다
  if (GLOBAL_SELECTOR_HEADS.some((head) => selector.startsWith(head))) {
    return selector;
  }

  // ② `.dark` 는 `<html>` 에 붙는다 — 뿌리보다 앞에 와야 한다
  const darkPrefix = selector.match(/^\.dark(\s+|(?=[>+~]))/);

  if (darkPrefix) {
    return `.dark ${rootClass} ${selector.slice(darkPrefix[0].length).trim()}`;
  }

  // ③ 그 밖은 뿌리의 자손으로 둔다
  return `${rootClass} ${selector}`;
}

/**
 * 셀렉터 목록 전체를 가둡니다.
 *
 * @param {string} selectorList 셀렉터 목록
 * @param {string} rootClass 뿌리 클래스 (`.` 포함)
 * @returns {string} 가둔 셀렉터 목록
 */
function scopeSelectorList(selectorList, rootClass) {
  return splitSelectorList(selectorList)
    .map((part) => scopeSelectorPart(part, rootClass))
    .join(',');
}

/**
 * at-rule 이름을 꺼냅니다 (`@media(...)` → `media`).
 *
 * @param {string} head 규칙 머리
 * @returns {string|null} at-rule 이름 (at-rule 이 아니면 null)
 */
function atRuleName(head) {
  const trimmed = head.trimStart();

  if (!trimmed.startsWith('@')) {
    return null;
  }

  const match = trimmed.match(/^@([A-Za-z-]+)/);

  return match ? match[1].toLowerCase() : '';
}

/**
 * 블록 안의 규칙들을 돌며 스타일 규칙 셀렉터를 가둡니다.
 *
 * 스타일 규칙 **안쪽은 건드리지 않는다** — 중첩 셀렉터는 이미 바뀐 부모 기준으로 풀리므로 저절로 가둬진다.
 * 조건부 묶음 규칙(`@media`·`@supports`·`@container`·`@layer`)만 안으로 내려간다. `@keyframes`·`@property`·
 * `@font-face` 는 셀렉터가 아니라 선언 자리라 그대로 옮긴다.
 *
 * @param {string} body 블록 안쪽 원문
 * @param {string} rootClass 뿌리 클래스 (`.` 포함)
 * @returns {string} 변환된 블록 안쪽
 */
function scopeBlockBody(body, rootClass) {
  let out = '';
  let i = 0;

  while (i < body.length) {
    // 공백·주석은 그대로 옮긴다
    if (/\s/.test(body[i])) {
      out += body[i];
      i += 1;
      continue;
    }

    if (body[i] === '/' && body[i + 1] === '*') {
      const next = skipTrivia(body, i);
      out += body.slice(i, next);
      i = next;
      continue;
    }

    const { end, braceAt } = readChunk(body, i);
    const chunk = body.slice(i, end);

    if (braceAt < 0) {
      // 선언문(`@layer a, b;` 등) — 그대로
      out += chunk;
      i = end;
      continue;
    }

    const head = body.slice(i, braceAt);
    const inner = body.slice(braceAt + 1, end - 1);
    const name = atRuleName(head);

    if (name === null) {
      // 스타일 규칙 — 셀렉터만 바꾸고 안쪽은 그대로
      out += `${scopeSelectorList(head, rootClass)}{${inner}}`;
    } else if (NESTING_AT_RULES.has(name)) {
      out += `${head}{${scopeBlockBody(inner, rootClass)}}`;
    } else {
      out += chunk;
    }

    i = end;
  }

  return out;
}

/**
 * `@layer <이름>` 머리에서 레이어 이름을 꺼냅니다.
 *
 * @param {string} head 규칙 머리 (`@layer utilities`)
 * @returns {string} 레이어 이름 (소문자, 없으면 빈 문자열)
 */
function layerNameOf(head) {
  const match = head.trimStart().match(/^@layer\s+([^{]*)$/i);

  return match ? match[1].trim().toLowerCase() : '';
}

/**
 * 설정 화면 묶음 CSS 를 뿌리 클래스 안으로 가둡니다.
 *
 * @param {string} css 산출된 CSS
 * @param {string} rootClass 화면 뿌리 클래스 (`.` 없이 또는 있이)
 * @returns {string} 변환된 CSS
 */
export function scopeSettingsCss(css, rootClass) {
  if (typeof css !== 'string' || css === '') {
    return css;
  }

  const normalizedRoot = rootClass.startsWith('.') ? rootClass : `.${rootClass}`;
  let out = '';
  let i = 0;

  while (i < css.length) {
    if (/\s/.test(css[i])) {
      out += css[i];
      i += 1;
      continue;
    }

    if (css[i] === '/' && css[i + 1] === '*') {
      const next = skipTrivia(css, i);
      out += css.slice(i, next);
      i = next;
      continue;
    }

    const { end, braceAt } = readChunk(css, i);
    const chunk = css.slice(i, end);

    if (braceAt < 0) {
      out += chunk;
      i = end;
      continue;
    }

    const head = css.slice(i, braceAt);
    const inner = css.slice(braceAt + 1, end - 1);

    // 레이어 머리에 주석이 붙어 오는 경우가 있다(`/*! tailwindcss … */@layer properties{`)
    const headTail = head.slice(head.lastIndexOf('*/') + 1);
    const layer = layerNameOf(headTail);

    if (layer !== '' && SCOPED_LAYERS.has(layer)) {
      out += `${head}{${scopeBlockBody(inner, normalizedRoot)}}`;
    } else {
      // 레이어 밖 규칙·다른 레이어(`properties`·`theme`·`base`)·`@property`·`@keyframes` 는 그대로
      out += chunk;
    }

    i = end;
  }

  return out;
}

/**
 * 설정 묶음 CSS 산출물을 가두는 Vite 플러그인.
 *
 * `generateBundle` 단계에서 설정 묶음 CSS 자산(묶음 안 이름 settings/settings.css)의 내용을 바꾼다 — 소스를 고치지 않으므로
 * 사용자 화면과 공유하는 부품의 클래스 문자열은 그대로다.
 *
 * @param {{ root: string, fileName?: string }} options 뿌리 클래스와 대상 파일명
 * @returns {import('vite').Plugin} Vite 플러그인
 */
export function scopeSettingsCssPlugin({ root, fileName = 'settings/settings.css' }) {
  if (!root) {
    throw new Error('scopeSettingsCssPlugin: 뿌리 클래스(root)를 지정해야 합니다.');
  }

  return {
    name: 'g7-scope-settings-css',
    enforce: 'post',

    generateBundle(_options, bundle) {
      const asset = bundle[fileName];

      if (!asset || asset.type !== 'asset') {
        this.warn(`설정 CSS 산출물을 찾지 못해 가두기를 건너뜁니다: ${fileName}`);

        return;
      }

      const before = typeof asset.source === 'string' ? asset.source : asset.source.toString();
      const after = scopeSettingsCss(before, root);

      asset.source = after;

      this.info?.(`설정 CSS 를 ${root} 안으로 가뒀습니다 (${before.length} → ${after.length} B)`);
    },
  };
}

export default scopeSettingsCssPlugin;
