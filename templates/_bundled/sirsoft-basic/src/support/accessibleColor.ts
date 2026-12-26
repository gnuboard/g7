/**
 * 운영자 데이터 색(상품 라벨 색 등)에서 대비를 만족하는 화면 색을 파생하는 도우미 (sirsoft-basic 내부 공용 — 관리자 템플릿의 같은 이름 도우미와 같은 규칙)
 *
 * 운영자가 고른 색을 그대로 글자에 쓰면 밝은 색(초록·노랑·주황 500 등)은 흰·연한 바탕에서 2 안팎으로 읽히지 않는다.
 * 화면은 데이터 색을 「정체성」으로만 쓰고, 글자색은 바탕과의 WCAG 대비를 계산해 정한다.
 *
 * - 연한 칩(soft): 바탕은 데이터 색을 페이지 바탕 위에 옅게 깐 것, 글자는 같은 색을 검정(라이트)·흰색(다크) 쪽으로
 *   섞어 가며 바탕(마우스 올림 바탕 포함)과 4.5 이상이 되는 첫 단계.
 * - 꽉 찬 칩(solid): 바탕은 데이터 색, 글자는 검정·흰색 중 바탕·마우스 올림 바탕(10% 짙힘) 모두와 4.5 이상인 쪽.
 *   중간 밝기 색(보라·남색 500 등)처럼 둘 다 못 미치면 바탕을 같은 색으로 조금 짙혀 흰 글자를 쓴다.
 */

export interface Rgb {
  r: number;
  g: number;
  b: number;
}

/** WCAG 본문 글자 기준 대비 */
export const TEXT_CONTRAST = 4.5;

/** 페이지(카드) 바탕 — 라이트 흰색, 다크 gray-800(Tailwind v4) */
const PAGE_LIGHT: Rgb = { r: 255, g: 255, b: 255 };
const PAGE_DARK: Rgb = { r: 30, g: 41, b: 57 };
const BLACK: Rgb = { r: 0, g: 0, b: 0 };
const WHITE: Rgb = { r: 255, g: 255, b: 255 };

/**
 * `#rgb`·`#rrggbb` 색 코드를 RGB 로 바꿉니다.
 *
 * @param hex 색 코드
 * @returns RGB, 읽을 수 없으면 null
 */
export function parseHexColor(hex: string | null | undefined): Rgb | null {
  if (typeof hex !== 'string') return null;
  const m = hex.trim().match(/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i);
  if (!m) return null;
  const h = m[1].length === 3 ? m[1].split('').map((c) => c + c).join('') : m[1];
  return { r: parseInt(h.slice(0, 2), 16), g: parseInt(h.slice(2, 4), 16), b: parseInt(h.slice(4, 6), 16) };
}

/** 상대 휘도(WCAG 2.x) */
export function relativeLuminance({ r, g, b }: Rgb): number {
  const lin = (v: number) => {
    const c = v / 255;
    return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
}

/** 두 색의 대비 */
export function contrastRatio(a: Rgb, b: Rgb): number {
  const la = relativeLuminance(a);
  const lb = relativeLuminance(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

/** top 을 alpha 만큼 under 위에 깐 결과 색 */
export function blend(top: Rgb, alpha: number, under: Rgb): Rgb {
  return {
    r: Math.round(top.r * alpha + under.r * (1 - alpha)),
    g: Math.round(top.g * alpha + under.g * (1 - alpha)),
    b: Math.round(top.b * alpha + under.b * (1 - alpha)),
  };
}

/** RGB → `#rrggbb` */
export function toHex({ r, g, b }: Rgb): string {
  return `#${[r, g, b].map((v) => Math.max(0, Math.min(255, v)).toString(16).padStart(2, '0')).join('')}`;
}

/**
 * base 를 toward(검정·흰색) 쪽으로 조금씩 섞어 모든 바탕과 min 이상 대비가 나는 첫 색을 고릅니다.
 *
 * @param base 시작 색(데이터 색)
 * @param backgrounds 판정할 바탕들
 * @param toward 섞어 갈 끝 색
 * @param min 최소 대비
 * @returns 조건을 만족하는 색(끝까지 못 찾으면 끝 색)
 */
export function ensureContrast(base: Rgb, backgrounds: Rgb[], toward: Rgb, min = TEXT_CONTRAST): Rgb {
  for (let t = 0; t <= 1.0001; t += 0.05) {
    const c = blend(toward, t, base);
    if (backgrounds.every((bg) => contrastRatio(c, bg) >= min)) return c;
  }
  return toward;
}

/**
 * 연한 칩 색 — 데이터 색을 옅게 깐 바탕과 대비를 만족하는 같은 계열 글자색.
 *
 * @param hex 데이터 색
 * @param dark 다크 모드 여부
 * @returns 바탕·마우스 올림 바탕·테두리·글자색(CSS 값), 색을 읽을 수 없으면 null
 */
export function softChipColors(hex: string | null | undefined, dark: boolean): { background: string; hoverBackground: string; border: string; color: string } | null {
  const rgb = parseHexColor(hex);
  if (!rgb) return null;
  const page = dark ? PAGE_DARK : PAGE_LIGHT;
  const a = dark ? 0.15 : 0.06;
  const ha = dark ? 0.25 : 0.12;
  const bg = blend(rgb, a, page);
  const hbg = blend(rgb, ha, page);
  const color = ensureContrast(rgb, [bg, hbg], dark ? WHITE : BLACK);
  return {
    background: `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${a})`,
    hoverBackground: `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${ha})`,
    border: `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${dark ? 0.3 : 0.2})`,
    color: toHex(color),
  };
}

/**
 * 꽉 찬 칩 색 — 데이터 색 바탕(과 마우스 올림 때 조금 짙힌 바탕) 위에서 4.5 이상인 검정·흰색 글자(필요하면 바탕을 조금 짙힘).
 *
 * @param hex 데이터 색
 * @returns 바탕·마우스 올림 바탕·글자색(CSS 값), 색을 읽을 수 없으면 null
 */
export function solidChipColors(hex: string | null | undefined): { background: string; hoverBackground: string; color: string } | null {
  const rgb = parseHexColor(hex);
  if (!rgb) return null;
  const minOf = (fg: Rgb, bg: Rgb) => Math.min(contrastRatio(fg, bg), contrastRatio(fg, blend(BLACK, 0.1, bg)));
  // 바탕 그대로 검정·흰색 중 대비가 큰 쪽이 4.5 를 넘으면 그것을 쓴다(밝은 색 → 검정, 짙은 색 → 흰색)
  if (minOf(BLACK, rgb) >= TEXT_CONTRAST && minOf(BLACK, rgb) >= minOf(WHITE, rgb)) {
    return { background: toHex(rgb), hoverBackground: toHex(blend(BLACK, 0.1, rgb)), color: toHex(BLACK) };
  }
  // 중간 밝기(보라·남색 500 등)는 어느 쪽도 4.5 에 못 미칠 수 있다 — 바탕을 같은 색으로 조금씩 짙혀 흰 글자가 4.5 이상이 되게 한다
  let bg = rgb;
  for (let t = 0; t <= 1.0001 && minOf(WHITE, bg) < TEXT_CONTRAST; t += 0.05) bg = blend(BLACK, t, rgb);
  return { background: toHex(bg), hoverBackground: toHex(blend(BLACK, 0.1, bg)), color: toHex(WHITE) };
}

/**
 * 원형 배지 색 — 바탕은 데이터 색 그대로, 글자는 검정·흰색 중 대비가 큰 쪽.
 *
 * 마우스 올림이 없는 자리라 바탕을 짙힐 필요가 없다 — 어떤 색이든 둘 중 하나는 4.5 를 넘는다(최솟값 √21 ≈ 4.58).
 *
 * @param hex 데이터 색
 * @returns 바탕·글자색(CSS 값), 색을 읽을 수 없으면 null
 */
export function discColors(hex: string | null | undefined): { background: string; color: string } | null {
  const rgb = parseHexColor(hex);
  if (!rgb) return null;
  return { background: toHex(rgb), color: toHex(contrastRatio(BLACK, rgb) >= contrastRatio(WHITE, rgb) ? BLACK : WHITE) };
}
