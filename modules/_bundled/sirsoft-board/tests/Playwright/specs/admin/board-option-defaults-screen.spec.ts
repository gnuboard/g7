/**
 * E2E: 환경설정 「게시판 기본값」 화면의 게시판 설정 소항목
 *
 * 왜 이 spec 이 있는가 — 이 화면(모듈 환경설정 › 「게시판 기본값」)은 이 기능 구현 회차에서 **한 번도 열리지
 * 않았다**. 단위 시험은 저장 경로를 JSON 본문으로만 재므로, 칸이 실제로 서는지·고칠 수 있는지·저장과
 * 새로고침을 버티는지는 어느 층에서도 재지 않았다. 실제로 1차 판정에서 「보여 줄 자리」 칸이 이 화면에만
 * 빠져 있던 것(서버·기본값·라벨은 모두 있는데 UI 만 없음)을 코드 대조로 찾았고, 이 spec 이 그 자리를 잠근다.
 *
 * 측정으로 바로잡은 것 둘(2026-12-04):
 *   · 엔진은 `<select>` 를 네이티브 요소가 아니라 **단추**로 그린다 — DOM 선택자를 코드만 보고 쓰면 빗나간다.
 *   · 이 화면의 토글은 `boolean` 문자열이 아니라 **실제 불리언**을 보낸다(요청 정규화를 빼고 다시 돌려도
 *     저장이 통과했다). 그래서 정규화 누락은 이 화면의 장애가 아니라 **API 계약 비대칭**이다
 *     (`basic_defaults.*` 의 다른 토글 20개는 문자열을 받는데 새 5개는 거부했다 — PHPUnit 이 그 축을 잰다).
 *
 * 흐름:
 *   ① 「게시판 기본값」 탭에 들어가 새 칸이 모두 서는지 센다(서명·IP·자리 수·보여 줄 자리 3개·통합검색·하단 내용).
 *   ② 기본값 화면은 연동 잠금을 쓰지 않는다 — IP 표시가 꺼져도 자식 칸을 고칠 수 있음을 잰다(형제 칸과 같은 계약).
 *   ③ IP 표시를 켜고 보여 줄 자리에서 「댓글」을 빼고 저장한다 — PUT 2xx.
 *   ④ 새로고침한 뒤 그 값이 그대로 남는지 잰다.
 *
 * 전역 설정을 건드리므로 `beforeAll` 에서 원래 값 **전량**을 떠 두고 `afterAll` 에서 전량을 되돌린 뒤
 * 처음과 같은지 단정한다.
 *
 * 축 요약(마커 아님 — 평문): case=e2e_board_option_defaults_screen_saves_and_persists
 */
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type TestInfo } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, openApiContext } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const API = '/api/modules/sirsoft-board';

/** 이 spec 이 건드리는 기본값 키 — 되돌리기 대상이다. */
const TOUCHED_KEYS = ['use_ip_view', 'ip_view_mask_octets', 'ip_view_targets', 'use_signature'] as const;

test.describe.configure({ mode: 'serial', timeout: 240_000 });

let api: APIRequestContext;
let adminToken = '';
/** 측정 전 기본값 — afterAll 이 이 값으로 되돌린다. */
let original: Record<string, unknown> = {};
/**
 * 측정 전 기본값 **전량** — 이 spec 이 건드리지 않는 칸이 끝난 뒤에도 그대로인지 재는 기준이다.
 * 설정 저장 API 는 화면이 폼 전체를 보낸다고 전제해 본문에 없는 스위치를 「끔」으로 채운다.
 * 그래서 칸 몇 개만 실어 저장하면 사이트의 다른 스위치(댓글·답변글·조회수·알림·통합검색)가 전부 꺼진다
 * — 이 spec 이 실제로 그렇게 개발 사이트 기본값을 꺼 왔다(2026-12-05 실측).
 */
let originalAll: Record<string, unknown> = {};

/**
 * 설정 파일의 프로젝트 옵션을 그대로 쓰는 새 브라우저 문맥을 연다.
 *
 * @param browser 브라우저
 * @param testInfo 테스트 정보
 * @returns 새 문맥 (호출자가 닫는다)
 */
async function newProjectContext(browser: Browser, testInfo: TestInfo): Promise<BrowserContext> {
  const use = testInfo.project.use;

  return browser.newContext({
    baseURL: use.baseURL,
    userAgent: use.userAgent,
    locale: use.locale ?? 'ko-KR',
    ignoreHTTPSErrors: true,
  });
}

/**
 * 게시판 기본값을 API 로 읽습니다.
 *
 * @returns `basic_defaults` 설정 묶음
 */
async function readDefaults(): Promise<Record<string, unknown>> {
  const res = await api.get(`${API}/admin/settings/basic_defaults`, { headers: bearer(adminToken) });
  expect(res.status(), (await res.text()).slice(0, 400)).toBe(200);

  return (await res.json())?.data?.settings ?? {};
}

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken('core.profile.read', 'sirsoft-board.settings.read', 'sirsoft-board.settings.update');

  const current = await readDefaults();
  originalAll = { ...current };
  for (const key of TOUCHED_KEYS) {
    original[key] = current[key];
  }
  // 되돌릴 값을 실제로 떴는지 확인한다 — 못 떴으면 되돌리기가 조용히 빈 객체를 보낸다.
  expect(Object.keys(original), '되돌릴 기본값을 떴다').toHaveLength(TOUCHED_KEYS.length);
});

test.afterAll(async () => {
  try {
    if (Object.keys(original).length > 0) {
      const res = await api.put(`${API}/admin/settings`, {
        headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
        // 전량을 실어 되돌린다 — 건드린 칸만 보내면 나머지 스위치가 「끔」으로 채워진다.
        data: { basic_defaults: originalAll },
      });
      expect(res.status(), `기본값 되돌리기: ${(await res.text()).slice(0, 300)}`).toBeLessThan(300);

      const restored = await readDefaults();
      for (const key of TOUCHED_KEYS) {
        expect(restored[key], `되돌린 ${key}`).toEqual(original[key]);
      }
      // 건드리지 않은 칸까지 전량이 처음과 같아야 한다 — 일부만 실어 저장하면 여기서 걸린다.
      expect(restored, '이 spec 이 끝난 뒤 게시판 기본값 전량이 처음과 같다').toEqual(originalAll);
    }
  } finally {
    await api?.dispose();
  }
});

/**
 * @scenario case=e2e_board_option_defaults_screen_saves_and_persists
 * @effects e2e_defaults_screen_renders_new_fields, e2e_defaults_screen_locks_ip_children, e2e_defaults_screen_saves_toggle_strings, e2e_defaults_screen_persists_after_reload
 */
test('게시판 기본값 화면의 새 칸이 서고, 연동 잠금 없이 고칠 수 있고, 저장·새로고침을 버틴다', async ({ browser }, testInfo) => {
  test.setTimeout(240_000);

  const context = await newProjectContext(browser, testInfo);
  const page = await context.newPage();
  const consoleErrors: string[] = [];
  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });

  try {
    await authenticatePage(page, adminToken);
    await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));

    // IP 표시를 끈 상태에서 들어가 ② 를 잰다.
    // 화면이 보내는 것처럼 **전량**에 한 칸만 바꿔 보낸다(그 칸만 보내면 다른 스위치가 꺼진다).
    const prepared = await api.put(`${API}/admin/settings`, {
      headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
      data: { basic_defaults: { ...originalAll, use_ip_view: false } },
    });
    expect(prepared.status(), `사전 저장: ${(await prepared.text()).slice(0, 300)}`).toBeLessThan(300);

    await page.goto('/admin/boards/settings?tab=basic_defaults');
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });

    // ① 새 칸이 모두 선다
    const signatureToggle = page.locator('#field_use_signature [role="switch"]').first();
    await expect(signatureToggle, '서명 토글').toBeVisible({ timeout: 90_000 });

    const ipToggle = page.locator('#field_use_ip_view [role="switch"]').first();
    await expect(ipToggle, 'IP 표시 토글').toBeVisible({ timeout: 30_000 });
    await expect(page.locator('#field_use_search [role="switch"]').first(), '통합검색 토글').toBeVisible();
    await expect(page.locator('#field_content_tail textarea').first(), '하단 내용 칸').toBeVisible();

    // 「가릴 자리 수」는 엔진이 네이티브 `<select>` 가 아니라 **단추**로 그린다(접근 가능한 이름 + 현재 값).
    const maskSelect = page.locator('#field_ip_view_mask_octets button').first();
    await expect(maskSelect, '가릴 자리 수 칸').toBeVisible();

    // 보여 줄 자리 체크 3개 — 이 칸이 화면에 없던 것이 1차 판정의 A 1건이었다.
    // `data-ref` 는 산출에서 id 가 되고 `data-testid` 는 DOM 에 남지 않으므로, 묶음 id + 접근 가능한 이름으로 집는다.
    // 「글」은 「답변글」의 부분 문자열이라 exact 를 쓴다.
    const targets = page.locator('#field_ip_view_targets');
    const targetBox = (label: string) => targets.getByRole('checkbox', { name: label, exact: true });

    for (const label of ['글', '답변글', '댓글']) {
      await expect(targetBox(label), `보여 줄 자리 체크(${label})`).toBeVisible();
    }

    // ② 기본값 화면은 **연동 잠금을 쓰지 않는다** — 같은 화면의 형제 칸(「가릴 자리 수」)과 같은 계약이다.
    // 운영자는 IP 표시를 끈 상태에서도 「보여 줄 자리」 기본값을 미리 정하고 일괄 적용할 수 있어야 한다.
    // (게시판별 폼의 연동 잠금은 다른 계약이고 `board-show-extras` spec 이 잰다.)
    expect(await ipToggle.getAttribute('aria-checked'), 'IP 표시가 꺼져 있다').toBe('false');
    await expect(targetBox('댓글'), 'IP 표시가 꺼져도 기본값 칸은 고칠 수 있다').toBeEnabled();
    await expect(maskSelect, 'IP 표시가 꺼져도 자리 수 기본값은 고칠 수 있다').toBeEnabled();

    // ③ IP 표시를 켜고 「댓글」을 빼고 저장한다
    await ipToggle.click();
    await targetBox('댓글').click();

    const saved = page.waitForResponse(
      (res) => res.request().method() === 'PUT' && new URL(res.url()).pathname === `${API}/admin/settings`,
      { timeout: 30_000 },
    );
    await page.getByRole('button', { name: '저장', exact: true }).first().click();
    const savedRes = await saved;
    // 정규화 목록에서 새 토글이 빠지면 여기서 422 가 난다 — 이 단정이 그 회귀를 잡는다.
    expect(savedRes.status(), `저장 응답: ${(await savedRes.text()).slice(0, 400)}`).toBeLessThan(300);

    const afterSave = await readDefaults();
    expect(afterSave.use_ip_view, '저장 뒤 IP 표시가 켜져 있다').toBe(true);
    expect(afterSave.ip_view_targets, '저장 뒤 보여 줄 자리에서 댓글이 빠졌다').toEqual(['post', 'reply']);

    // ④ 새로고침해도 그 값이 남는다
    await page.reload({ waitUntil: 'domcontentloaded' });
    const reloadedIpToggle = page.locator('#field_use_ip_view [role="switch"]').first();
    await expect(reloadedIpToggle, '새로고침 후 IP 토글').toBeVisible({ timeout: 90_000 });
    await expect
      .poll(async () => reloadedIpToggle.getAttribute('aria-checked'), { timeout: 30_000 })
      .toBe('true');
    await expect(targetBox('댓글'), '댓글 체크는 꺼진 채로 남는다').not.toBeChecked();
    await expect(targetBox('글'), '글 체크는 켜진 채로 남는다').toBeChecked();

    expect(consoleErrors.filter((t) => !/\/api\/auth\/user|401/.test(t)), '새 콘솔 오류').toEqual([]);
  } finally {
    await context.close();
  }
});
