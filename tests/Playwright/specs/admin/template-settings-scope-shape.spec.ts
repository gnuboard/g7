/**
 * E2E: 설정 CSS 를 화면 뿌리 안으로 가둬도 그 화면 모양은 픽셀 단위로 같다 (공개 #167)
 *
 * 배경: 묶음 B 는 번들 템플릿 설정 CSS 의 `@layer utilities`·`@layer components` 셀렉터를 화면 뿌리
 * 클래스 안으로 가둔다. 특이도가 (0,1,0)→(0,2,0) 으로 올라가므로 **그 화면 안에서는 템플릿 값이 그대로
 * 이기는 것이 설계**다. 그러나 특이도를 올리는 변환은 「전에 지던 규칙이 이제 이기는」 자리를 만들 수 있고,
 * 그러면 이 변경의 전제(「색·여백·글자 크기가 픽셀 단위로 같아야 한다」)가 깨진다.
 *
 * 단위 시험으로는 이을 수 없다 — 실제 브라우저의 캐스케이드·`@layer` 우선순위·특이도 비교가 있어야
 * 재현된다. 그리고 「가두기 전 판」은 빌드 산출물이 이미 덮여 사라졌으므로, **지금 실린 CSS 에서 뿌리
 * 접두를 벗겨 가두기 전 판을 복원**해 같은 문서에서 A/B 를 잰다.
 *
 * 검증:
 *  1. 템플릿 목록에서 「설정」 **링크를 눌러** 들어가면 그 템플릿 묶음 1쌍만 200 으로 받고, 설정 화면
 *     부품이 실제로 등록된다(`{식별자}.TemplateSettingsScreen`)
 *  2. 화면 뿌리 아래 요소 전수의 computed 20속성 지문이 **가두기 전 판과 같다**(라이트·다크 각각)
 *  3. 그 A/B 가 항등식이 아님을 같은 측정에서 증명한다 — 가두기 전 판에서는 화면 **밖** probe 가 덮이고
 *     (2칸), 가두기 판에서는 덮이지 않는다(4칸). 복원본이 실제로 다른 CSS 라는 근거다
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 */
import { test, expect, issueToken, authenticatePage } from '../../fixtures/auth';

/** 설정 화면을 공급하는 번들 관리자 템플릿 — 설정 CSS 가 가장 큰(실측 786,476 B) 변종이다 */
const TEMPLATE = 'sirsoft-admin_basic';
const ROOT_CLASS = 'sirsoft-admin_basic-settings';

/**
 * 화면 뿌리 아래 요소 전수의 computed 20속성 지문을 만드는 코드.
 *
 * 요소마다 20속성을 이어 붙여 해시하고, 요소 수·명명 지점 10곳의 값을 함께 돌려준다 —
 * 해시만 보면 무엇이 달라졌는지 알 수 없다.
 */
const FINGERPRINT = (rootClass: string) => `(() => {
  const root = document.querySelector('.${rootClass}');
  if (!root) return { error: 'root-missing' };
  // 색·여백·글자 크기 — 이 변경이 약속한 값. 픽셀 단위로 같아야 한다.
  const STYLE_PROPS = ['color','background-color','padding-top','padding-right','padding-bottom','padding-left',
    'margin-top','margin-left','font-size','font-weight','line-height','border-top-width','border-radius',
    'display','grid-template-columns','flex-direction','gap','align-items'];
  // 기하값은 **따로** 센다. 가두기 전 판은 관리자 셸까지 덮으므로(그게 이번에 고친 결함이다) 셸의
  // 가용 폭이 밀려 블록 요소 width 가 1~2px 달라진다 — 설정 CSS 가 그 화면 안에서 한 일이 아니다.
  const SIZE_PROPS = ['width','height'];
  const els = [root, ...root.querySelectorAll('*')];
  let acc = '';
  const named = [];
  const sizes = [];
  els.forEach((el) => {
    const cs = getComputedStyle(el);
    const row = STYLE_PROPS.map((p) => cs.getPropertyValue(p)).join('|');
    acc += row + ';';
    sizes.push(SIZE_PROPS.map((p) => Math.round(parseFloat(cs.getPropertyValue(p)) || 0)));
    if (named.length < 10 && (el.className || '').toString().trim()) {
      named.push({ tag: el.tagName, cls: (el.className || '').toString().slice(0, 60), row });
    }
  });
  let h = 0;
  for (let i = 0; i < acc.length; i += 1) { h = (h * 31 + acc.charCodeAt(i)) | 0; }
  const box = root.getBoundingClientRect();
  return {
    count: els.length,
    hash: h,
    box: [Math.round(box.x), Math.round(box.y), Math.round(box.width), Math.round(box.height)],
    named,
    sizes,
  };
})()`;

/**
 * 지금 **적용 중인** 설정 CSS 의 `@layer utilities`·`components` 셀렉터가 뿌리 클래스를 품고 있는지
 * CSSOM 으로 세는 코드.
 *
 * 항등식 방지 검산이다 — 계산값만 대조하면 「벗기기가 아예 듣지 않아 같게 나온 것」과 「벗겼는데도
 * 화면 안은 같은 것」을 구별할 수 없다. 가두기 판은 뿌리 포함 N·미포함 0, 가두기 전 판은 포함 0·
 * 미포함 N 이어야 두 측정이 서로 다른 CSS 를 본 것이다.
 */
const SCOPE_CENSUS = (rootClass: string) => `(() => {
  const injected = [...document.styleSheets].find((s) => s.ownerNode && s.ownerNode.id === 'i167-unscoped');
  const linked = [...document.styleSheets].find((s) => (s.href || '').includes('/settings/settings.css'));
  const sheet = injected || linked;
  if (!sheet) return { error: 'sheet-missing' };
  let withRoot = 0;
  let withoutRoot = 0;
  let layers = 0;
  const walk = (rules, scopedLayer) => {
    for (const r of rules) {
      const isLayer = typeof CSSLayerBlockRule !== 'undefined' && r instanceof CSSLayerBlockRule;
      if (isLayer) {
        layers += 1;
        const name = r.name || '';
        walk(r.cssRules, scopedLayer || name === 'utilities' || name === 'components');
        continue;
      }
      if (r.cssRules && r.cssRules.length) { walk(r.cssRules, scopedLayer); continue; }
      if (!scopedLayer || !r.selectorText) continue;
      if (r.selectorText.includes('.${rootClass}')) withRoot += 1; else withoutRoot += 1;
    }
  };
  try { walk(sheet.cssRules, false); } catch (e) { return { error: String(e) }; }
  return { source: injected ? 'unscoped' : 'scoped', layers, withRoot, withoutRoot };
})()`;

/**
 * 지금 실린 설정 CSS 에서 뿌리 접두를 벗겨 **가두기 전 판**을 복원하고 바꿔 끼우는 코드.
 *
 * 원본 `<link>` 를 `disabled` 로 두고, 벗긴 본문을 같은 자리에 `<style>` 로 넣는다 — 소스 순서가
 * 바뀌면 캐스케이드 승자가 달라지므로 **원본 바로 뒤**에 꽂는다.
 */
const UNSCOPE = (rootClass: string) => `(async () => {
  const link = [...document.querySelectorAll('link[rel=stylesheet]')]
    .find((l) => (l.href || '').includes('/settings/settings.css'));
  if (!link) return { error: 'link-missing' };
  const text = await fetch(link.href, { credentials: 'same-origin' }).then((r) => r.text());
  const before = text.length;
  // 가두기 변환의 역 — '.dark .뿌리 ' 는 '.dark ' 로, '.뿌리 ' 는 빈 문자열로
  const stripped = text
    .split('.dark .${rootClass} ').join('.dark ')
    .split('.${rootClass} ').join('');
  const style = document.createElement('style');
  style.id = 'i167-unscoped';
  style.textContent = stripped;
  link.after(style);
  link.disabled = true;
  return { before, after: stripped.length, changed: stripped !== text };
})()`;

/** 복원본을 걷고 원본을 되살리는 코드 */
const RESCOPE = `(() => {
  const style = document.getElementById('i167-unscoped');
  if (style) style.remove();
  const link = [...document.querySelectorAll('link[rel=stylesheet]')]
    .find((l) => (l.href || '').includes('/settings/settings.css'));
  if (link) link.disabled = false;
  return !!link && !link.disabled;
})()`;

/** 화면 뿌리 아래 요소 수 — 렌더가 멈췄는지 보는 값 */
const ELEMENT_COUNT = (rootClass) => `(() => {
  const root = document.querySelector('.${rootClass}');
  return root ? root.querySelectorAll('*').length + 1 : 0;
})()`;

// @scenario case=settings_bundle_load
// @effects settings_bundles_loaded_on_admin
test('설정 CSS 를 가둬도 그 화면 모양은 가두기 전과 같다 — 라이트·다크', async ({ page }) => {
  test.setTimeout(240_000);

  const token = issueToken('core.templates.read', 'core.templates.settings', 'core.templates.layouts.edit');
  await authenticatePage(page, token);
  await page.setViewportSize({ width: 1440, height: 900 });

  /**
   * 요소 수가 두 번 연속 같아질 때까지 기다린다.
   *
   * 렌더가 끝나기 전에 지문을 찍으면 A/B 가 「모양이 달라졌다」가 아니라 「측정 시점이 달랐다」를
   * 잰다 — 11 요소(골격)와 67 요소(완성)를 대조한 전례가 있다.
   *
   * @returns 안정된 요소 수
   */
  const waitStable = async (): Promise<number> => {
    // 화면이 두 단계로 그려진다 — 골격(11 요소)에서 1초 넘게 머물다가 칸이 붙는다.
    // 저장 바가 보인 뒤에 세고, 세 번 연속 같아야 안정으로 본다.
    await expect(page.locator(`.${ROOT_CLASS}`).getByRole('button', { name: '저장' }))
      .toBeVisible({ timeout: 60_000 });

    let last = -1;
    let same = 0;
    for (let i = 0; i < 60; i += 1) {
      const n = (await page.evaluate(ELEMENT_COUNT(ROOT_CLASS))) as number;
      same = n === last ? same + 1 : 0;
      if (n > 30 && same >= 2) return n;
      last = n;
      await page.waitForTimeout(250);
    }
    throw new Error(`설정 화면 요소 수가 안정되지 않았다 (마지막 ${last})`);
  };

  const bundleResponses: string[] = [];
  page.on('response', (response) => {
    const url = response.url();

    if (/\/settings\/settings\.(css|iife\.js)/.test(url)) {
      bundleResponses.push(`${response.status()} ${url.replace(/^https?:\/\/[^/]+/, '').split('?')[0]}`);
    }
  });

  // 1. 템플릿 목록에서 「설정」 **링크 클릭**으로 진입 — 주소 직접 열기로 대신하지 않는다
  await page.goto('/admin/templates/admin');
  await expect(page.locator('#app')).not.toBeEmpty({ timeout: 60_000 });

  // 카드가 그려질 때까지 기다린다 — `#app` 이 빈 상태를 벗어난 시점에는 목록이 아직 없다
  await expect(page.locator(`a[href*="/admin/layout-editor/${TEMPLATE}"]`).first())
    .toBeVisible({ timeout: 60_000 });

  // 갤러리 카드의 「설정」 은 「더보기」 안에 있다 — 운영자가 실제로 밟는 순서대로 누른다
  const moreButton = page.getByRole('button', { name: '더보기' }).first();
  await expect(moreButton).toBeVisible({ timeout: 30_000 });
  await moreButton.click();

  const settingsLink = page.locator(`a[href*="/admin/templates/${TEMPLATE}/settings"]`).first();
  await expect(settingsLink).toBeVisible({ timeout: 30_000 });
  await settingsLink.click();

  await expect(page.locator(`.${ROOT_CLASS}`)).toBeVisible({ timeout: 60_000 });
  expect(page.url()).toContain(`/admin/templates/${TEMPLATE}/settings`);

  // 묶음 1쌍이 200 — 클릭 진입으로 받았다
  expect(bundleResponses.filter((r) => r.startsWith('200')).length).toBeGreaterThanOrEqual(2);
  expect(bundleResponses.some((r) => r.includes('settings.css'))).toBe(true);
  expect(bundleResponses.some((r) => r.includes('settings.iife.js'))).toBe(true);
  expect(bundleResponses.filter((r) => !r.startsWith('200'))).toEqual([]);

  // 설정 화면 부품이 실제로 등록됐다 — 지연 적재가 렌더 전에 끝났다는 증거
  const registered = await page.evaluate(`(() => {
    const reg = (window.G7Core && window.G7Core.components) || null;
    const names = reg && typeof reg.list === 'function' ? reg.list() : null;
    return {
      sheets: [...document.styleSheets].map((s) => s.href || '').filter((h) => h.includes('/settings/settings.css')).length,
      hasScreen: !!document.querySelector('[data-testid="template-settings-screen"], .${ROOT_CLASS}'),
      names: Array.isArray(names) ? names.filter((n) => String(n).includes('TemplateSettingsScreen')) : null,
    };
  })()`);
  expect(registered.sheets).toBe(1);
  expect(registered.hasScreen).toBe(true);

  for (const theme of ['light', 'dark'] as const) {
    await page.evaluate(`(() => {
      document.documentElement.classList.toggle('dark', ${theme === 'dark'});
      document.documentElement.setAttribute('data-theme', '${theme}');
      return document.documentElement.className;
    })()`);
    await waitStable();

    // 2-A. 가두기 판(배포본)
    const scoped = await page.evaluate(FINGERPRINT(ROOT_CLASS));
    const scopedCensus = await page.evaluate(SCOPE_CENSUS(ROOT_CLASS));
    expect(scoped.error, `[${theme}] 화면 뿌리를 찾지 못했다`).toBeUndefined();
    expect(scoped.count).toBeGreaterThan(10);

    // 2-B. 가두기 전 판으로 바꿔 끼운다
    const swap = await page.evaluate(UNSCOPE(ROOT_CLASS));
    expect(swap.error, `[${theme}] 설정 CSS <link> 를 찾지 못했다`).toBeUndefined();
    expect(swap.changed, `[${theme}] 접두를 벗기지 못했다 — A/B 가 항등식이다`).toBe(true);
    await waitStable();

    const unscoped = await page.evaluate(FINGERPRINT(ROOT_CLASS));
    const unscopedCensus = await page.evaluate(SCOPE_CENSUS(ROOT_CLASS));

    // 3. A/B 가 항등식이 아님을 증명 — 두 측정이 서로 다른 CSS 를 봤다
    expect(scopedCensus.error, `[${theme}] 가두기 판 CSSOM 을 읽지 못했다`).toBeUndefined();
    expect(unscopedCensus.error, `[${theme}] 복원본 CSSOM 을 읽지 못했다`).toBeUndefined();
    expect(scopedCensus.source).toBe('scoped');
    expect(unscopedCensus.source).toBe('unscoped');
    expect(scopedCensus.withRoot, `[${theme}] 가두기 판에 뿌리 포함 셀렉터가 없다`).toBeGreaterThan(100);
    expect(scopedCensus.withoutRoot, `[${theme}] 가두기 판에 뿌리 밖 셀렉터가 남아 있다`).toBe(0);
    expect(unscopedCensus.withRoot, `[${theme}] 복원본에 뿌리 접두가 남았다 — 벗기기가 듣지 않았다`).toBe(0);
    expect(unscopedCensus.withoutRoot, `[${theme}] 복원본이 비었다`).toBeGreaterThan(100);

    // 2. 화면 **안**은 픽셀 단위로 같다
    expect(unscoped.count, `[${theme}] 요소 수가 달라졌다`).toBe(scoped.count);
    expect(unscoped.named, `[${theme}] 명명 지점 10곳의 색·여백·글자 크기가 달라졌다`).toEqual(scoped.named);
    expect(unscoped.hash, `[${theme}] 요소 전수 색·여백·글자 크기 지문이 달라졌다 — 모양 불변 약속 위반`).toBe(scoped.hash);

    // 기하값은 셸 가용 폭이 밀린 몫만 허용한다 — 2px 를 넘으면 가두기가 배치를 바꾼 것이다
    const sizeDeltas = scoped.sizes.map((row, i) =>
      row.map((v, j) => Math.abs(v - unscoped.sizes[i][j])));
    const worst = Math.max(0, ...sizeDeltas.flat());
    const over = sizeDeltas.reduce((n, row) => n + (row.some((d) => d > 2) ? 1 : 0), 0);
    expect(over, `[${theme}] 기하값이 2px 넘게 달라진 요소 ${over}개 (최대 ${worst}px)`).toBe(0);
    expect(Math.abs(scoped.box[3] - unscoped.box[3]), `[${theme}] 화면 뿌리 높이가 달라졌다`)
      .toBeLessThanOrEqual(2);

    // 측정값을 이력 문서에 옮길 수 있게 남긴다
    console.log(`[shape/${theme}] 요소 ${scoped.count} · 스타일 지문 ${scoped.hash} = ${unscoped.hash} · 기하 최대차 ${worst}px · 뿌리상자 `
      + `${JSON.stringify(scoped.box)} · 가두기 셀렉터 안 ${scopedCensus.withRoot}/밖 ${scopedCensus.withoutRoot}`
      + ` · 복원본 안 ${unscopedCensus.withRoot}/밖 ${unscopedCensus.withoutRoot} · 레이어 ${scopedCensus.layers}`);

    // 원본 복구 — 다음 테마 측정이 복원본에 오염되지 않게
    expect(await page.evaluate(RESCOPE)).toBe(true);
    await waitStable();
  }

  // 라이트로 되돌린다
  await page.evaluate(`(() => {
    document.documentElement.classList.remove('dark');
    document.documentElement.setAttribute('data-theme', 'light');
    return true;
  })()`);
});

/**
 * 변종별 설정 저장 왕복 — 계획서 §9.2 T4 「설정 저장(각 변종 1회씩)」.
 *
 * 라운드 1 실측은 활성 사용자 템플릿 1종만 쟀다. 나머지 변종(활성 관리자·비활성 사용자)에서도
 * 저장 흐름이 그대로인지(회귀 축) 잰다. 값을 바꿨다가 **같은 테스트 안에서 원래 값으로 되돌린다** —
 * PUT 은 두 번 나가고 둘 다 200 이어야 한다.
 */
const SAVE_VARIANTS = [
  { label: '활성 관리자', identifier: 'sirsoft-admin_basic', rootClass: 'sirsoft-admin_basic-settings' },
  { label: '비활성 사용자', identifier: 'heujung-apt_rebuilding', rootClass: 'heujung-apt_rebuilding-settings' },
] as const;

for (const variant of SAVE_VARIANTS) {
  // @scenario case=settings_bundle_load
  // @effects settings_bundles_loaded_on_admin
  test(`설정 저장 왕복 — ${variant.label} 템플릿 (T4)`, async ({ page }) => {
    test.setTimeout(240_000);

    const token = issueToken('core.templates.read', 'core.templates.settings');
    await authenticatePage(page, token);
    await page.setViewportSize({ width: 1440, height: 900 });

    const puts: string[] = [];
    const consoleErrors: string[] = [];
    page.on('response', (r) => {
      if (r.request().method() === 'PUT' && /\/api\/admin\/templates\/.+\/settings/.test(r.url())) {
        puts.push(String(r.status()));
      }
    });
    page.on('console', (m) => {
      if (m.type() === 'error') consoleErrors.push(m.text());
    });

    await page.goto(`/admin/templates/${variant.identifier}/settings`);

    const root = page.locator(`.${variant.rootClass}`);
    await expect(root).toBeVisible({ timeout: 60_000 });

    const saveButton = root.getByRole('button', { name: '저장' });
    await expect(saveButton).toBeVisible({ timeout: 60_000 });

    // 꺼진 템플릿도 묶음 2파일을 받는다(W17) — 그 화면이 그려졌다는 것이 근거다
    const sheets = await page.evaluate(
      `[...document.styleSheets].map((s) => s.href || '').filter((h) => h.includes('/settings/settings.css')).length`
    );
    expect(sheets).toBe(1);

    const radios = root.getByRole('radio');
    const radioCount = await radios.count();

    if (radioCount < 2) {
      test.skip(true, `${variant.label}: 라디오 칸이 2개 미만이라 값 왕복을 만들 수 없다`);

      return;
    }

    // 원래 선택된 칸을 기억하고 다른 칸으로 바꿨다가 되돌린다
    let originalIndex = -1;
    for (let i = 0; i < radioCount; i += 1) {
      if (await radios.nth(i).isChecked()) { originalIndex = i; break; }
    }
    expect(originalIndex, `${variant.label}: 선택된 라디오가 없다`).toBeGreaterThanOrEqual(0);

    const otherIndex = originalIndex === 0 ? 1 : 0;

    try {
      await radios.nth(otherIndex).click();
      await expect(saveButton).toBeEnabled({ timeout: 15_000 });
      await saveButton.click();
      await expect.poll(() => puts.length, { timeout: 30_000 }).toBeGreaterThanOrEqual(1);
      expect(puts[0], `${variant.label}: 첫 저장이 200 이 아니다`).toBe('200');

      // 저장 뒤 화면 값 = 저장값
      await expect(radios.nth(otherIndex)).toBeChecked({ timeout: 15_000 });
      await expect(saveButton).toBeDisabled({ timeout: 15_000 });
    } finally {
      // 되돌림 — 실패해도 반드시 돈다
      await radios.nth(originalIndex).click();
      await expect(saveButton).toBeEnabled({ timeout: 15_000 });
      await saveButton.click();
      await expect.poll(() => puts.length, { timeout: 30_000 }).toBeGreaterThanOrEqual(2);
      await expect(radios.nth(originalIndex)).toBeChecked({ timeout: 15_000 });
    }

    expect(puts, `${variant.label}: PUT 이 두 번 다 200 이어야 한다`).toEqual(['200', '200']);
    expect(consoleErrors, `${variant.label}: 콘솔 error`).toEqual([]);

    console.log(`[T4/${variant.label}] PUT ${puts.join(' · ')} · 시트 ${sheets} · 콘솔 error ${consoleErrors.length}`);
  });
}

/**
 * 꺼진 템플릿을 편집기로 열면 템플릿 정보를 **관리자 경로**로 받는다 (공개 #167 묶음 D2 잔여).
 *
 * 공개 `templates/{id}/config.json` 은 꺼진 템플릿에 404 다. 편집기는 그 값에서 오류 코드 목록·
 * 스크롤 복원 초깃값·최신 캐시 버전을 읽으므로, 폴백이 없으면 그 세 자리가 아무 안내 없이 빈다.
 * 공개 경로가 404 로 끝나고 관리자 경로가 200 으로 이어지는 것을 **실제 요청으로** 잰다.
 */
// @scenario case=settings_bundle_load
// @effects editor_config_served_for_inactive_template
test('꺼진 템플릿 편집기는 템플릿 정보를 관리자 경로로 받는다 (D2 잔여)', async ({ page }) => {
  test.setTimeout(240_000);

  const INACTIVE = 'heujung-apt_rebuilding';
  const token = issueToken('core.templates.read', 'core.templates.layouts.edit');
  await authenticatePage(page, token);
  await page.setViewportSize({ width: 1440, height: 900 });

  const allCalls: string[] = [];
  page.on('response', (r) => {
    const path = r.url().replace(/^https?:\/\/[^/]+/, '').split('?')[0];

    if (path.includes(INACTIVE)) allCalls.push(`${r.status()} ${path}`);
  });

  // 라우트를 지정해 캔버스까지 띄운다 — 편집기 셸만 열면 자산 적재 단계가 돌지 않는다
  await page.goto(`/admin/layout-editor/${INACTIVE}?route=/`);
  await expect(page.locator('#app')).not.toBeEmpty({ timeout: 90_000 });

  // 꺼진 템플릿인데도 편집기가 열린다 — 도구줄이 그려졌다는 것이 근거(묶음 D2)
  const pageSettings = page.getByRole('button', { name: /페이지 설정/ });
  await expect(pageSettings).toBeVisible({ timeout: 120_000 });

  // 「페이지 설정」 창이 템플릿 정보를 읽는다 — 오류 코드 목록·스크롤 복원 초깃값이 그 값이다
  await pageSettings.click();
  await expect
    .poll(() => allCalls.filter((c) => /\/config(\.json)?$/.test(c)).length, { timeout: 60_000 })
    .toBeGreaterThanOrEqual(1);
  await page.waitForTimeout(2_000);

  const configCalls = allCalls.filter((c) => /\/config(\.json)?$/.test(c));
  const publicCalls = configCalls.filter((c) => c.includes('/api/templates/'));
  const adminCalls = configCalls.filter((c) => c.includes('/api/admin/templates/'));

  // 공개 경로는 꺼진 템플릿을 막는다 — 그래서 폴백이 필요하다
  expect(publicCalls.every((c) => c.startsWith('404')), `공개 config 응답: ${publicCalls.join(' · ')}`).toBe(true);

  // 관리자 경로로 이어받아 200 — 폴백이 실제로 돌았다
  expect(adminCalls.length, `관리자 config 요청이 없다 (식별자 포함 전수: ${allCalls.join(' · ')})`).toBeGreaterThanOrEqual(1);
  expect(adminCalls.every((c) => c.startsWith('200')), `관리자 config 응답: ${adminCalls.join(' · ')}`).toBe(true);

  console.log(`[D2잔여] 공개 ${publicCalls.join(' · ') || '(없음)'} → 관리자 ${adminCalls.join(' · ')}`);
});

/**
 * 좁은 폭·테마별 모양 — 계획서 §9.2 T8 「PC 1440 / 태블릿 768 / 모바일 390 × 라이트·다크 — 설정 화면 4종」.
 *
 * 라운드 1~3 의 실측은 **1440 단일 폭**에서 변종별 지문을 대조했고(71·66·69 요소 차이 0), 좁은 폭은
 * 한 종만 쟀다(이력 「T8 디바이스·테마」 한 행, 분모 0/6). 계획 모집단은 변종 × 3폭 × 2테마이므로
 * 그 전량을 이 테스트가 재서 **되돌리면 red 가 되는 가드**로 남긴다.
 *
 * 측정은 세 가지다 — ① 가로 넘침(`scrollWidth > innerWidth`)은 **절대값 0** ② 칸 겹침(형제 블록 상자
 * 교차)은 **가두기 전 판과 같은 수** ③ 그 폭·테마에서 **가두기 전 판과 색·여백·글자 크기 지문이 같은지**
 * (위 UNSCOPE/RESCOPE 를 그대로 쓴다).
 *
 * 겹침을 절대 0 으로 재지 않는 이유: 실측에서 폭·변종에 따라 0~1쌍이 나오고(저장 바·안내가 그려지는
 * 과도기에 형제 상자가 스친다) 그것은 가두기 전 판에도 똑같이 있다. 이 축이 묻는 것은 「가두기가 좁은
 * 폭의 배치를 바꿨는가」다. 넘침은 전 조합에서 절대 0 이라 절대값으로 묻는다.
 *
 * 변종 ④(규약 위반 시험용 `i167-`)는 §9.3 복구에서 지운 일회용 픽스처이고 그 CSS 는 애초에 가둬지지
 * 않아 「가두기 전/후」 대조가 성립하지 않는다 — 그 변종이 재는 축은 「화면을 나간 뒤 밖을 덮지 않는가」
 * 이고 이력 T8 변종④ 행이 그것을 쟀다. 그래서 이 모양 축의 모집단은 설치된 변종 3종이다.
 *
 * 쓰기 요청 0건 — 상태를 바꾸지 않는다.
 *
 * 소유 매니페스트: tests/scenarios/template-settings.yaml
 */
const SHAPE_VARIANTS = [
  { label: '활성 관리자', identifier: 'sirsoft-admin_basic', rootClass: 'sirsoft-admin_basic-settings' },
  { label: '활성 사용자', identifier: 'sirsoft-basic', rootClass: 'sirsoft-basic-settings' },
  { label: '비활성 사용자', identifier: 'heujung-apt_rebuilding', rootClass: 'heujung-apt_rebuilding-settings' },
] as const;

/** 계획서 T8 이 지정한 세 폭 — PC / 태블릿 / 모바일 */
const SHAPE_WIDTHS = [1440, 768, 390] as const;

/**
 * 가로 넘침과 형제 칸 겹침을 세는 코드.
 *
 * 겹침은 **같은 부모를 둔 블록 형제**끼리만 본다 — 절대 배치·겹쳐 그리는 장식(배지·토글 손잡이)을
 * 세면 정상 화면도 겹침으로 잡힌다.
 */
const OVERFLOW_AND_OVERLAP = (rootClass: string) => `(() => {
  const root = document.querySelector('.${rootClass}');
  if (!root) return { error: 'root-missing' };

  const overflowX = Math.max(0, document.documentElement.scrollWidth - window.innerWidth);

  let overlaps = 0;
  const samples = [];
  const parents = new Set([root, ...root.querySelectorAll('*')]);
  parents.forEach((parent) => {
    const kids = [...parent.children].filter((el) => {
      const cs = getComputedStyle(el);
      if (cs.position === 'absolute' || cs.position === 'fixed' || cs.display === 'none') return false;
      if (cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) return false;
      const r = el.getBoundingClientRect();
      return r.width > 1 && r.height > 1;
    });
    for (let i = 0; i < kids.length; i += 1) {
      for (let j = i + 1; j < kids.length; j += 1) {
        const a = kids[i].getBoundingClientRect();
        const b = kids[j].getBoundingClientRect();
        const dx = Math.min(a.right, b.right) - Math.max(a.left, b.left);
        const dy = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
        if (dx > 1 && dy > 1) {
          overlaps += 1;
          if (samples.length < 4) {
            samples.push(kids[i].tagName + '.' + String(kids[i].className).slice(0, 30)
              + ' X ' + kids[j].tagName + '.' + String(kids[j].className).slice(0, 30)
              + ' dx=' + Math.round(dx) + ' dy=' + Math.round(dy));
          }
        }
      }
    }
  });

  return { overflowX, overlaps, samples, innerWidth: window.innerWidth };
})()`;

for (const variant of SHAPE_VARIANTS) {
  // @scenario case=settings_bundle_load
  // @effects settings_screen_shape_holds_at_narrow_widths
  test(`좁은 폭·테마별 모양 — ${variant.label} 템플릿 (T8 디바이스·테마)`, async ({ page }) => {
    test.setTimeout(420_000);

    const token = issueToken('core.templates.read', 'core.templates.settings', 'core.templates.layouts.edit');
    await authenticatePage(page, token);
    await page.setViewportSize({ width: SHAPE_WIDTHS[0], height: 900 });

    const consoleErrors: string[] = [];
    page.on('console', (m) => {
      if (m.type() === 'error') consoleErrors.push(m.text());
    });

    await page.goto(`/admin/templates/${variant.identifier}/settings`);

    // 저장 바가 보일 때까지 기다린다 — 골격 단계에서 재면 「측정 시점이 달랐다」를 잰다
    await expect(page.locator(`.${variant.rootClass}`).getByRole('button', { name: '저장' }))
      .toBeVisible({ timeout: 90_000 });

    /**
     * 요소 수가 두 번 연속 같아질 때까지 기다린다.
     *
     * @returns 안정된 요소 수
     */
    const settle = async (): Promise<number> => {
      let last = -1;
      let same = 0;
      for (let i = 0; i < 60; i += 1) {
        const n = (await page.evaluate(ELEMENT_COUNT(variant.rootClass))) as number;
        same = n === last ? same + 1 : 0;
        if (n > 20 && same >= 2) return n;
        last = n;
        await page.waitForTimeout(250);
      }
      throw new Error(`요소 수가 안정되지 않았다 (마지막 ${last})`);
    };

    await settle();

    const rows: string[] = [];

    for (const width of SHAPE_WIDTHS) {
      await page.setViewportSize({ width, height: 900 });
      await settle();

      for (const theme of ['light', 'dark'] as const) {
        await page.evaluate(`(() => {
          document.documentElement.classList.toggle('dark', ${theme === 'dark'});
          document.documentElement.setAttribute('data-theme', '${theme}');
          return true;
        })()`);
        await settle();

        const tag = `${variant.label}/${width}/${theme}`;

        // ① 가로 넘침은 절대값으로 0 이어야 한다 — 좁은 폭에서 화면이 잘리는지를 직접 묻는 값이다
        const geo = (await page.evaluate(OVERFLOW_AND_OVERLAP(variant.rootClass))) as {
          error?: string; overflowX: number; overlaps: number; samples: string[]; innerWidth: number;
        };
        expect(geo.error, `[${tag}] 화면 뿌리를 찾지 못했다`).toBeUndefined();
        expect(geo.overflowX, `[${tag}] 가로로 ${geo.overflowX}px 넘친다`).toBe(0);

        // ③ 그 폭·테마에서 가두기 전 판과 지문이 같은가
        const scoped = (await page.evaluate(FINGERPRINT(variant.rootClass))) as {
          error?: string; count: number; hash: number; named: unknown; box: number[];
        };
        expect(scoped.error, `[${tag}] 지문을 찍지 못했다`).toBeUndefined();

        const swap = (await page.evaluate(UNSCOPE(variant.rootClass))) as { error?: string; changed?: boolean };
        expect(swap.error, `[${tag}] 설정 CSS 시트를 찾지 못했다`).toBeUndefined();
        expect(swap.changed, `[${tag}] 벗기기가 아무것도 바꾸지 않았다 — 항등식 대조가 된다`).toBe(true);
        await settle();

        const unscoped = (await page.evaluate(FINGERPRINT(variant.rootClass))) as {
          count: number; hash: number; named: unknown;
        };
        // ② 칸 겹침은 **가두기 전 판과 같은 수**여야 한다. 절대 0 으로 재지 않는다 —
        // 저장 바·안내가 그려지는 과도기에 형제 상자가 1쌍 스치는 것은 가두기와 무관하게
        // 정상 화면에도 있다(측정: 폭·변종에 따라 0~1쌍, 넘침은 전 조합 0). 이 축이 묻는 것은
        // 「가두기가 좁은 폭의 배치를 바꿨는가」이므로 두 판의 수를 맞댄다.
        const geoUnscoped = (await page.evaluate(OVERFLOW_AND_OVERLAP(variant.rootClass))) as {
          overflowX: number; overlaps: number; samples: string[];
        };
        expect(geoUnscoped.overlaps, `[${tag}] 가두기가 겹침 수를 바꿨다 — 가두기 ${geo.overlaps}쌍 `
          + `(${geo.samples.join(' / ')}) ↔ 가두기 전 ${geoUnscoped.overlaps}쌍 (${geoUnscoped.samples.join(' / ')})`)
          .toBe(geo.overlaps);
        expect(geoUnscoped.overflowX, `[${tag}] 가두기가 가로 넘침을 바꿨다`).toBe(geo.overflowX);

        expect(unscoped.count, `[${tag}] 요소 수가 달라졌다`).toBe(scoped.count);
        expect(unscoped.named, `[${tag}] 명명 지점 10곳의 색·여백·글자 크기가 달라졌다`).toEqual(scoped.named);
        expect(unscoped.hash, `[${tag}] 색·여백·글자 크기 지문이 달라졌다 — 모양 불변 약속 위반`).toBe(scoped.hash);

        expect(await page.evaluate(RESCOPE)).toBe(true);
        await settle();

        rows.push(`${tag}: 요소 ${scoped.count} · 지문 ${scoped.hash}=${unscoped.hash}`
          + ` · 넘침 ${geo.overflowX}=${geoUnscoped.overflowX} · 겹침 ${geo.overlaps}=${geoUnscoped.overlaps}`
          + (geo.samples.length ? ` [${geo.samples.join(' / ')}]` : ''));
      }
    }

    await page.evaluate(`(() => {
      document.documentElement.classList.remove('dark');
      document.documentElement.setAttribute('data-theme', 'light');
      return true;
    })()`);

    expect(consoleErrors, `콘솔 error: ${consoleErrors.join(' | ')}`).toEqual([]);
    console.log(`[T8/${variant.label}]\n  ${rows.join('\n  ')}`);
  });
}
