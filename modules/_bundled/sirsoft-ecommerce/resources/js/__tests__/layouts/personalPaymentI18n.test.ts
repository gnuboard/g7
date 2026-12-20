/**
 * @file personalPaymentI18n.test.ts
 * @description 개인결제 목록·작성·상세 화면(조각 포함)의 화면 문구가 번역 키를 거치고, 쓰는 키가 ko·en·ja 에 모두 있는지 잰다.
 *
 * 골격 시절에는 상태·결제수단 이름이 한국어로 박혀 있어 언어를 바꾸면 필터와 행이 서로 다른 말로 보였다.
 * 화면을 완성하면서 예시 값(`admin.sample.*`)을 걷어냈으므로 그 참조가 되살아나지 않는지도 함께 잠근다.
 *
 * @vitest-environment node
 */

import { readFileSync, readdirSync, existsSync } from 'node:fs';
import { resolve, join } from 'node:path';
import { describe, it, expect } from 'vitest';

const ROOT = resolve(__dirname, '../../../..');
const LAYOUTS = join(ROOT, 'resources/layouts/admin');
const LANG = join(ROOT, 'resources/lang/partial');
const JA = resolve(ROOT, '../../../lang-packs/_bundled/g7-module-sirsoft-ecommerce-ja/frontend/partial');

/** 화면 이름별 레이아웃·조각 JSON 을 모은다. */
function filesOf(screen: string): string[] {
  const out = [join(LAYOUTS, `${screen}.json`)];
  const dir = join(LAYOUTS, 'partials', screen);
  if (existsSync(dir)) for (const f of readdirSync(dir)) if (f.endsWith('.json')) out.push(join(dir, f));
  return out;
}

const SCREENS: Record<string, string> = {
  personal_payment_list: 'admin_ecommerce_personal_payment',
  personal_payment_create: 'admin_ecommerce_personal_payment_create',
  personal_payment_detail: 'admin_ecommerce_personal_payment_detail',
};

/** 노드 트리에서 props.title·aria-label·placeholder 와 text 값을 모은다. */
function collect(node: unknown, out: string[] = []): string[] {
  if (!node || typeof node !== 'object') return out;
  const n = node as Record<string, unknown>;
  const props = n.props as Record<string, unknown> | undefined;
  for (const k of ['title', 'aria-label', 'placeholder']) if (typeof props?.[k] === 'string') out.push(props[k] as string);
  if (typeof n.text === 'string') out.push(n.text);
  for (const v of Object.values(n)) collect(v, out);
  return out;
}

/** 파일 본문에서 정적 `$t:sirsoft-ecommerce.admin.personal_payment*` 키를 뽑는다(`|` 변수·식 결합 부분 제외). */
function usedKeys(raw: string): string[] {
  const keys = new Set<string>();
  for (const m of raw.matchAll(/\$t:sirsoft-ecommerce\.admin\.(personal_payment(?:_create|_detail)?)\.([A-Za-z0-9_.]+[A-Za-z0-9_])/g)) keys.add(`${m[1]}.${m[2]}`);
  return [...keys];
}

const get = (obj: any, path: string) => path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), obj);
const langFile = (base: string, file: string) => JSON.parse(readFileSync(join(base, file), 'utf8'));

describe('개인결제 화면 — 문구 번역', () => {
  // @scenario surface=personal_payment_list
  // @scenario surface=personal_payment_create
  // @scenario surface=personal_payment_detail
  // @effects ui_copy_goes_through_translation_keys
  it.each(Object.entries(SCREENS))('%s — 글자·도움말에 한국어가 박혀 있지 않고 예시 값 키를 쓰지 않는다', (_surface, screen) => {
    for (const file of filesOf(screen)) {
      const raw = readFileSync(file, 'utf8');
      expect(raw.includes('admin.sample.'), file).toBe(false);
      const hangul = collect(JSON.parse(raw)).filter((t) => /[가-힣]/.test(t) && !t.includes('$t:') && !t.includes('{{'));
      expect(hangul, file).toEqual([]);
    }
  });

  // @scenario surface=personal_payment_list
  // @scenario surface=personal_payment_create
  // @scenario surface=personal_payment_detail
  // @effects every_used_key_exists_in_ko_and_en
  it.each(Object.entries(SCREENS))('%s — 쓰는 정적 번역 키가 ko·en·ja 에 모두 있다', (_surface, screen) => {
    const keys = new Set<string>();
    for (const file of filesOf(screen)) for (const k of usedKeys(readFileSync(file, 'utf8'))) keys.add(k);
    expect(keys.size).toBeGreaterThan(0);
    const missing: string[] = [];
    for (const key of keys) {
      const [file, ...rest] = key.split('.');
      const path = rest.join('.');
      for (const [loc, base] of [['ko', join(LANG, 'ko/admin')], ['en', join(LANG, 'en/admin')], ['ja', join(JA, 'admin')]] as const) {
        const v = get(langFile(base, `${file}.json`), path);
        // 접두 키(동적 결합의 앞부분)는 객체로 존재하면 통과
        if (v === undefined) missing.push(`${loc}:${key}`);
      }
    }
    expect(missing).toEqual([]);
  });

  // @scenario surface=personal_payment_list
  // @effects every_used_key_exists_in_ko_and_en
  it('세 화면이 함께 쓰는 공용 묶음(common)의 키 집합이 ko·en·ja 에서 같다', () => {
    const flat = (o: any, p = ''): string[] => Object.entries(o).flatMap(([k, v]) => (v && typeof v === 'object' ? flat(v, `${p}${k}.`) : [`${p}${k}`]));
    const ko = flat(langFile(join(LANG, 'ko/admin'), 'personal_payment.json').common).sort();
    expect(flat(langFile(join(LANG, 'en/admin'), 'personal_payment.json').common).sort()).toEqual(ko);
    expect(flat(langFile(join(JA, 'admin'), 'personal_payment.json').common).sort()).toEqual(ko);
    for (const s of ['pending', 'waiting_deposit', 'paid', 'partial_refunded', 'refunded', 'expired', 'cancelled']) expect(ko).toContain(`status.${s}`);
  });
});
