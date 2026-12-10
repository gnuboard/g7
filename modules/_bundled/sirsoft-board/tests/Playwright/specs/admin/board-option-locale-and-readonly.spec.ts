/**
 * E2E: 게시판 설정 소항목의 로케일 전환과 설정 읽기 전용 역할
 *
 * 왜 이 spec 이 있는가 — 계획서 §14 의 실측 표가 재라고 적은 두 축이 구현·1·2차 검증 회차에서 모두
 * 「미측정(시간 제약)」으로 남아 있었다. 대체 근거로 적어 둔 것(`check-language-pack-sync`·Vitest
 * 능력 게이트)은 **사전의 키 존재**와 **일괄 적용 체크박스의 disabled** 만 재고, 「그 화면을 영어·일본어로
 * 열었을 때 문구 자리에 번역 키가 그대로 보이지 않는가」와 「설정을 읽기만 할 수 있는 운영자에게 새 칸과
 * 양식 단추가 모두 잠기는가」는 어느 층에서도 재지 않았다. 이 spec 이 그 두 자리를 잠근다.
 *
 * 이 기능의 다른 spec 은 전부 `g7_locale` 을 `ko` 로 고정하므로(의도적 — 문구를 한국어로 단정한다),
 * 로케일 축은 여기서만 잰다.
 *
 * 흐름:
 *   ① `g7_locale` 을 `en` 으로 두고 게시판 수정 화면을 열어, 새 칸 11자리의 라벨·힌트에 번역 키가
 *      노출되지 않는지 센다(`$t:` 접두 0 · 점 경로 꼴 0 · 빈 라벨 0).
 *   ② 같은 것을 `ja` 로 다시 잰다.
 *   ③ 게시판 설정을 **읽기만** 할 수 있는 운영자(`sirsoft-board.boards.read` 만 가진 토큰)로 같은 화면을
 *      열어, 읽기 전용 안내가 뜨고 새 칸·양식 단추가 모두 잠기고 저장 단추가 비활성인지 잰다.
 *   ④ 그 운영자가 양식 등록 API 를 직접 부르면 403 인지 잰다(화면과 API 가 같게 막힌다).
 *
 * 축 요약(마커 아님 — 평문): case=e2e_board_option_locale_and_readonly
 */
import { execSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type Page, type TestInfo } from '@playwright/test';
import { authenticatePage, issueScopedToken, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const __dirname = dirname(fileURLToPath(import.meta.url));
const API = '/api/modules/sirsoft-board';

/** 시드 게시판 결과 */
type BoardSeed = { board_slug: string };

const seedTag = `lr${uniqueTag()}`;
let api: APIRequestContext;
let adminToken = '';
/** 게시판 설정을 읽기만 할 수 있는 운영자 토큰 (admin 역할 미부여) */
let readOnlyToken = '';
let board: BoardSeed | null = null;

/**
 * 게시판 시드 커맨드를 코어 루트에서 실행한다(3중 가드 옵트인).
 *
 * @param args 커맨드 인자
 * @returns 표준 출력
 */
function runBoardSeed(args: string[]): string {
  return execSync(`php artisan playwright:seed-board-posts ${args.join(' ')}`, {
    cwd: process.env.G7_ROOT || resolve(__dirname, '../../../../../../../'),
    encoding: 'utf-8',
    env: { ...process.env, G7_PLAYWRIGHT_BYPASS: '1' },
  });
}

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

/** 측정 전 운영자 계정의 언어 — afterAll 이 이 값으로 되돌린다. */
let originalLanguage: string | null = null;
/** 언어를 바꿀 때 함께 보내야 하는 프로필 값 (저장이 필수로 받는다) */
let adminProfile: { name?: string; nickname?: string; email?: string } = {};

/**
 * 운영자 계정의 언어 설정을 바꿉니다.
 *
 * @param language 로케일 코드
 * @returns 반환값 없음
 */
async function setAdminLanguage(language: string): Promise<void> {
  const res = await api.put('/api/me', {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: {
      name: adminProfile.name,
      nickname: adminProfile.nickname,
      email: adminProfile.email,
      language,
    },
  });
  expect(res.status(), `언어를 ${language} 로 바꾸기: ${(await res.text()).slice(0, 300)}`).toBeLessThan(300);
}

/**
 * 새 칸이 사는 자리 — 이 묶음들의 글자에 번역 키가 섞이면 로케일 전환이 깨진 것이다.
 *
 * 「기본」 탭 6자리 · 「글」 탭 3자리 · 「목록」 탭 1자리 · 「양식」 탭 1자리 = 11.
 * 게시판 수정 화면은 탭을 눌러 스크롤하는 한 화면이라 모든 카드가 DOM 에 함께 있다.
 */
const NEW_FIELD_IDS = [
  'field_content_tail',
  'field_use_signature',
  'field_use_ip_view',
  'field_ip_view_mask_octets',
  'field_ip_view_targets',
  'field_use_search',
  'reply_order_field',
  'comment_lock_modify_count_field',
  'comment_lock_delete_count_field',
  'field_use_list_view',
  'field_allow_post_template_choice',
] as const;

/** 번역 키가 글자로 새는 꼴 — `$t:` 접두와 `a.b.c` 점 경로(세 마디 이상) */
const KEY_LEAK = /\$t:|(?:^|\s)[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*){2,}(?:\s|$)/i;

/**
 * 한글 음절 — en·ja 화면에 남으면 그 로케일 번역이 없어 ko 로 폴백한 것이다.
 *
 * 키 노출만 재면 이 축이 **헛돈다**: 사전에서 en 키를 지우고 같은 spec 을 돌려도 통과했다(엔진이
 * 조용히 ko 로 폴백한다 — 2026-12-04 측정). 그래서 「번역이 실제로 그 로케일 글자인가」까지 잰다.
 */
const HANGUL = /[가-힣]/;

/**
 * 어느 로케일에서도 한국어로 남는 것이 맞는 글자 — 다국어 입력칸의 **언어 탭 이름**이다.
 *
 * 「게시판 하단 내용」 칸은 `<multilingual-input layout="tabs">` 라 한국어·English 탭을 함께 그리고,
 * 그 탭 이름은 각 언어의 자기 이름이라 en·ja 화면에서도 「한국어」가 보이는 것이 정상이다.
 * 폴백 판정에서만 뺀다(키 노출 판정에서는 빼지 않는다).
 */
const LOCALE_TAB_NAMES = /한국어/g;

/**
 * 한 로케일로 게시판 수정 화면을 열어 새 칸의 글자를 모은다.
 *
 * @param page 페이지
 * @param slug 게시판 슬러그
 * @param locale 로케일 코드
 * @returns 칸 id → 보이는 글자
 */
async function collectFieldTexts(page: Page, slug: string, locale: string): Promise<Record<string, string>> {
  // `g7_locale` 만 심어서는 바뀌지 않는다 — 인증이 끝나면 `AuthManager` 가 **회원의 언어 설정**으로
  // 그 값을 덮어쓴다(`AuthManager.ts:1046-1057`). 그래서 운영자 계정의 언어를 바꿔 두고 연다.
  // (2026-12-04 측정: localStorage 만 바꾸고 열면 화면이 한국어로 그대로 섰다.)
  await setAdminLanguage(locale);
  await page.addInitScript((value) => localStorage.setItem('g7_locale', value), locale);
  await page.goto(`/admin/boards/${slug}/edit`);
  await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });

  // 첫 칸이 서면 폼이 그려진 것이다 — 나머지는 같은 화면에 함께 있다.
  await expect(page.locator('#field_use_signature'), `${locale}: 서명 토글 묶음`).toBeVisible({ timeout: 90_000 });

  const texts: Record<string, string> = {};

  for (const id of NEW_FIELD_IDS) {
    const block = page.locator(`#${id}`).first();
    await expect(block, `${locale}: ${id} 가 화면에 있다`).toBeAttached({ timeout: 30_000 });
    texts[id] = ((await block.innerText()) ?? '').trim();
  }

  return texts;
}

test.describe.configure({ mode: 'serial', timeout: 240_000 });

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken('core.profile.read', 'sirsoft-board.boards.read', 'sirsoft-board.boards.update');
  // 읽기 전용 운영자 — admin 역할을 주면 전체 권한이라 읽기 전용 분기가 서지 않는다(issueScopedToken 주석 참고)
  readOnlyToken = issueScopedToken('core.profile.read', 'sirsoft-board.boards.read');

  const out = runBoardSeed([`--tag=${seedTag}`, '--posts=1', '--per-page=20', '--json']);
  board = JSON.parse(out.trim().split('\n').filter(Boolean).at(-1) as string);
  expect(board?.board_slug, '시드 게시판 슬러그').toBeTruthy();

  // 운영자 계정의 언어를 되돌릴 수 있게 지금 값을 뜬다 — 저장은 이름·닉네임·이메일을 함께 요구한다.
  const me = await (await api.get('/api/me', { headers: bearer(adminToken) })).json();
  const profile = me?.data ?? {};
  adminProfile = {
    name: profile.name,
    nickname: profile.nickname ?? profile.name,
    email: profile.email,
  };
  originalLanguage = profile.language ?? null;
  expect(adminProfile.email, '운영자 프로필을 떴다').toBeTruthy();
});

test.afterAll(async () => {
  try {
    // 측정이 사이트에 언어 설정을 남기지 않는다 — 되돌리고 되돌림을 단언한다.
    if (adminProfile.email) {
      await setAdminLanguage(originalLanguage ?? 'ko');
      const back = await (await api.get('/api/me', { headers: bearer(adminToken) })).json();
      expect(back?.data?.language ?? null, '운영자 언어를 되돌렸다').toBe(originalLanguage ?? 'ko');
    }
    if (board) runBoardSeed([`--tag=${seedTag}`, '--teardown']);
  } finally {
    await api?.dispose();
  }
});

/**
 * @scenario case=e2e_board_option_locale_and_readonly
 * @effects e2e_board_option_locale_en_no_key_leak, e2e_board_option_locale_ja_no_key_leak
 */
test('영어·일본어로 열어도 새 칸 문구 자리에 번역 키가 보이지 않는다', async ({ browser }, testInfo) => {
  test.setTimeout(240_000);

  const slug = board!.board_slug;

  for (const locale of ['en', 'ja']) {
    const context = await newProjectContext(browser, testInfo);
    const page = await context.newPage();

    try {
      await authenticatePage(page, adminToken);
      const texts = await collectFieldTexts(page, slug, locale);

      // 모집단이 비면 red 가 되게 — 11자리를 실제로 모았는지부터 센다
      expect(Object.keys(texts), `${locale}: 새 칸 모집단`).toHaveLength(NEW_FIELD_IDS.length);

      for (const [id, text] of Object.entries(texts)) {
        expect(text, `${locale}: ${id} 에 글자가 있다`).not.toBe('');
        expect(text, `${locale}: ${id} 에 번역 키가 새지 않는다 — ${text.slice(0, 120)}`).not.toMatch(KEY_LEAK);
        const withoutTabNames = text.replace(LOCALE_TAB_NAMES, '');
        expect(
          withoutTabNames,
          `${locale}: ${id} 가 ko 로 폴백하지 않았다 — ${withoutTabNames.slice(0, 120)}`,
        ).not.toMatch(HANGUL);
      }
    } finally {
      await context.close();
    }
  }
});

/**
 * @scenario case=e2e_board_option_locale_and_readonly
 * @effects e2e_board_option_readonly_locks_fields, e2e_board_option_readonly_rejects_template_post
 */
test('설정을 읽기만 할 수 있는 운영자에게는 새 칸과 양식 단추가 잠긴다', async ({ browser }, testInfo) => {
  test.setTimeout(240_000);

  const slug = board!.board_slug;
  const context = await newProjectContext(browser, testInfo);
  const page = await context.newPage();

  try {
    await authenticatePage(page, readOnlyToken);
    await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await page.goto(`/admin/boards/${slug}/edit`);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });

    // 읽기 전용 안내가 먼저 뜬다 — 이 자리가 없으면 아래 잠금 단정이 「우연히 통과」할 수 있다
    await expect(page.locator('#read_only_banner'), '읽기 전용 안내').toBeVisible({ timeout: 90_000 });

    // 새 칸 — 토글은 `role="switch"`, 숫자는 input, 셀렉트는 단추로 그려진다
    await expect(page.locator('#field_use_signature [role="switch"]').first(), '서명 토글 잠김').toBeDisabled();
    await expect(page.locator('#field_use_ip_view [role="switch"]').first(), 'IP 표시 토글 잠김').toBeDisabled();
    await expect(page.locator('#field_use_search [role="switch"]').first(), '통합검색 토글 잠김').toBeDisabled();
    await expect(page.locator('#field_use_list_view [role="switch"]').first(), '아래 목록 토글 잠김').toBeDisabled();
    await expect(page.locator('#comment_lock_modify_count_input'), '수정 잠금 입력 잠김').toBeDisabled();
    await expect(page.locator('#comment_lock_delete_count_input'), '삭제 잠금 입력 잠김').toBeDisabled();
    await expect(page.locator('#reply_order_select button').first(), '답변 순서 칸 잠김').toBeDisabled();
    await expect(page.locator('#field_content_tail textarea').first(), '하단 내용 칸 잠김').toBeDisabled();

    // 양식 탭 — 추가 단추와 고르기 토글
    await expect(page.locator('#post_template_add_btn'), '양식 추가 단추 잠김').toBeDisabled();
    await expect(
      page.locator('#field_allow_post_template_choice [role="switch"]').first(),
      '양식 고르기 토글 잠김',
    ).toBeDisabled();

    // 저장 단추도 비활성이다
    await expect(page.locator('#footer_save_button'), '저장 단추 잠김').toBeDisabled();

    // ④ 화면만 잠그고 API 가 열려 있으면 소용이 없다 — 같은 운영자로 등록을 직접 보낸다
    const res = await api.post(`${API}/admin/boards/${slug}/post-templates`, {
      headers: { ...bearer(readOnlyToken), 'Content-Type': 'application/json' },
      data: { name: { ko: '읽기 전용 시도' }, content: '본문', content_mode: 'text' },
    });
    expect(res.status(), `양식 등록 응답: ${(await res.text()).slice(0, 300)}`).toBe(403);
  } finally {
    await context.close();
  }
});
