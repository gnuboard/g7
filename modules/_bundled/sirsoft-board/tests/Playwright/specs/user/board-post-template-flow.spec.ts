/**
 * E2E: 글쓰기 양식 — 관리자가 양식 2개를 만들고 회원 고르기를 켜면, 회원 글쓰기 본문에 기본 양식이 깔리고,
 * 다른 양식을 고르면 「쓴 내용이 지워집니다」 확인 줄이 먼저 뜨고, 「바꾸기」를 누른 뒤에야 본문이 바뀐다.
 *
 * 흐름:
 *   ① 관리자 › 게시판 수정 › 「양식」 탭에서 양식 2개를 화면으로 추가한다(첫째가 기본). 「회원이 글을 쓸 때 양식을
 *      골라 부를 수 있음」을 켜고 저장한다 — `POST …/post-templates` 201 ×2, `PUT …/boards/{slug}` 2xx.
 *   ② 회원 글쓰기 진입 — 본문 편집기에 **기본 양식**이 깔려 있고 양식 드롭다운이 보인다.
 *   ③ 다른 양식을 고른다 — 본문은 그대로이고 확인 줄이 1개 뜬다. 「바꾸기」를 누르면 본문이 고른 양식으로 바뀐다.
 *   ④ 다시 첫 양식을 고르고 「취소」를 누르면 본문이 그대로 남고 드롭다운이 비워진다.
 *
 * 왜 이 흐름인가: 2026-12-03 브라우저 실측에서 이 자리가 네 군데 깨져 있었다 — 셀렉트에 `value` 를 묶지 않아 고르기가
 * 먹지 않았고, `<when if>` 식에서 `$event` 가 비어 두 갈래가 모두 서지 않았고, `<modal src>` 등록부의 창은 화면
 * `_local` 을 못 봐 본문을 바꿀 수 없었고, 편집기는 마운트 때 본문을 한 번만 받아 상태만 바꿔도 화면이 그대로였다.
 * 단위(PHPUnit `PostTemplateCrudTest`·`PostTemplateFormDataTest`)와 Vitest 가 서버 판정과 레이아웃 식을 잠그므로,
 * 이 spec 은 **그 네 자리를 한 번에 지나는 화면 흐름**만 잰다.
 *
 * 준비와 원복:
 *   - 회원: `playwright:seed-board-posts --tag=<꼬리표>` 의 기본 `user` 역할 회원·토큰 → afterAll `--teardown`.
 *   - 양식 게시판: 관리 화면과 같은 생성 API 로 `e2e-tpl-<꼬리표>` 를 만든다(발급 관리자 자신이 게시판 관리자).
 *     시드 게시판은 게시판 관리자 역할이 없어 수정 화면 저장이 422 에 걸리므로 쓰지 않는다. afterAll 이 관리 API 로
 *     지운다 — 양식도 함께 지워진다(`BoardService::deleteBoard` → `PostTemplateService::deleteByBoardId`).
 *
 * 축 요약(마커 아님 — 평문): case=e2e_admin_adds_templates_member_picks_and_replaces
 */
import { execSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, type APIRequestContext, type Browser, type BrowserContext, type Locator, type Page, type TestInfo } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, dismissCookieBanner, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const __dirname = dirname(fileURLToPath(import.meta.url));
const API = '/api/modules/sirsoft-board';

test.describe.configure({ mode: 'serial', timeout: 240_000 });

/** 시드 게시판 결과 */
type BoardSeed = { board_slug: string; member_token: string };

const seedTag = `tp${uniqueTag()}`;
const TPL_A = { name: '상품 문의', content: '- 상품명:\n- 주문번호:' };
const TPL_B = { name: '버그 신고', content: '재현 절차:' };

let api: APIRequestContext;
let adminToken = '';
let board: BoardSeed | null = null;
const tplBoardSlug = `e2e-tpl-${seedTag}`;
let tplBoardCreated = false;
/** 게시판 생성에 쓴 본문 — 수정 요청이 같은 모양을 요구하므로 그대로 다시 쓴다. */
let boardPayload: Record<string, unknown> = {};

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
 * 설정 파일의 프로젝트 옵션(baseURL·실제 브라우저 UA·한국어 로케일)을 그대로 쓰는 새 브라우저 문맥을 연다.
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
 * 본문 편집기의 글자를 읽는다 — 위지윅(contenteditable)이 있으면 그것, 없으면 본문 textarea.
 *
 * @param page 글쓰기 페이지
 * @returns 본문 글자
 */
async function readContent(page: Page): Promise<string> {
  // 위지윅은 CKEditor 의 본문 영역(.ck-content)만 본다 — `[contenteditable]` 은 도구 모음·원본 보기까지 잡힌다.
  const rich = page.locator('.ck-content').first();
  if (await rich.count() > 0) {
    return ((await rich.innerText()) ?? '').trim();
  }
  const plain = page.locator('textarea[name="content"]').first();
  if (await plain.count() > 0) {
    return ((await plain.inputValue()) ?? '').trim();
  }

  return '';
}

/**
 * 저장된 양식 내용의 **눈에 보이는 첫 줄**을 돌려준다.
 *
 * 서식 편집기가 선 자리에서는 내용이 HTML 로 저장되므로(`<p>- 상품명:</p>…`) 저장값을 그대로 비교하면
 * 화면 글자와 어긋난다. 태그를 줄바꿈으로 바꿔 첫 줄만 꺼낸다.
 *
 * @param content 저장된 양식 내용
 * @returns 첫 줄 글자
 */
function firstVisibleLine(content: string): string {
  return content
    .replace(/<[^>]*>/g, '\n')
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)[0] ?? '';
}

/**
 * 양식 창의 **내용 편집기**에 글자를 넣는다 — 위지윅(.ck-content)이 서면 그것, 없으면 기본 편집기의 textarea.
 *
 * 양식 내용은 이 회차부터 평범한 입력칸이 아니라 편집기로 받는다(2026-12-05 결정).
 *
 * @param dialog 열려 있는 양식 창
 * @param text 넣을 글자
 */
async function fillTemplateContent(dialog: Locator, text: string): Promise<void> {
  // 편집기는 창이 뜬 **뒤에** 선다 — 둘 중 어느 쪽이든 설 때까지 먼저 기다리고 그 다음에 갈래를 가른다.
  // 기다리지 않고 세면 위지윅이 서기 전이라 늘 기본 편집기 갈래로 떨어진다.
  await expect(
    dialog.locator('.ck-content, textarea[name="post_template_content"]').first(),
    '양식 내용 편집기가 선다',
  ).toBeVisible({ timeout: 30_000 });

  const rich = dialog.locator('.ck-content').first();
  if (await rich.count() > 0) {
    await rich.click({ timeout: 30_000 });
    await rich.evaluate((el) => { (el as HTMLElement).innerHTML = ''; });
    await rich.pressSequentially(text, { timeout: 30_000 });

    return;
  }
  const plain = dialog.locator('textarea[name="post_template_content"]').first();
  await plain.fill(text);
  // 기본 편집기는 change 에서만 상태에 담는다 — 초점을 떼어 그 순간을 만든다
  await plain.blur();
}

/**
 * 「양식」 탭에서 양식 하나를 화면으로 추가한다.
 *
 * @param page 관리자 게시판 수정 페이지
 * @param slug 게시판 슬러그
 * @param tpl 넣을 이름·내용
 */
async function addTemplate(page: Page, slug: string, tpl: { name: string; content: string }, expectedTotal: number): Promise<void> {
  await page.locator('#post_template_add_btn').click({ timeout: 30_000 });
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible({ timeout: 20_000 });
  await dialog.locator('input[name="multilingual_input[ko]"]').fill(tpl.name);
  await fillTemplateContent(dialog, tpl.content);

  const created = page.waitForResponse(
    (res) => res.request().method() === 'POST' && new URL(res.url()).pathname === `${API}/admin/boards/${slug}/post-templates`,
    { timeout: 30_000 },
  );
  await page.locator('#post_template_save').click();
  const res = await created;
  expect(res.status(), (await res.text()).slice(0, 300)).toBe(201);
  await expect(dialog).toBeHidden({ timeout: 20_000 });
  // 다시 받기가 끝날 때까지 기다린다 — 추가 창의 「기본 양식으로」 초기값은 **지금 표에 실린 개수**를 보고
  // 정해지므로(첫 양식이면 기본), 표가 갱신되기 전에 다음 추가를 열면 둘째도 기본으로 들어간다.
  await expect(page.locator('#post_templates_count')).toContainText(String(expectedTotal), { timeout: 30_000 });
}

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken(
    'core.profile.read',
    'sirsoft-board.boards.read',
    'sirsoft-board.boards.create',
    'sirsoft-board.boards.update',
    'sirsoft-board.boards.delete',
  );

  const out = runBoardSeed([`--tag=${seedTag}`, '--posts=1', '--per-page=20', '--json']);
  board = JSON.parse(out.trim().split(/\r?\n/).pop() ?? '{}') as BoardSeed;
  expect(board.board_slug, '시드 게시판이 만들어진다').toBeTruthy();
  expect(board.member_token, '시드 회원 토큰이 나온다').toBeTruthy();

  const me = await api.get('/api/admin/auth/user', { headers: bearer(adminToken) });
  const adminUuid = (await me.json())?.data?.uuid;
  expect(adminUuid, '관리자 uuid').toBeTruthy();

  boardPayload = {
    slug: tplBoardSlug,
    name: { ko: `[e2e948] 양식 흐름 ${seedTag}`, en: `E2E templates ${seedTag}` },
    type: 'basic',
    show_view_count: true,
    use_report: false,
    // 양식 고르기는 ③에서 화면으로 켠다 — 꺼진 채로 시작해 「켜야 보인다」를 함께 잰다.
    allow_post_template_choice: false,
    board_manager_ids: [adminUuid],
  };
  const created = await api.post(`${API}/admin/boards`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: boardPayload,
  });
  expect(created.status(), (await created.text()).slice(0, 400)).toBeLessThan(300);
  tplBoardCreated = true;
});

test.afterAll(async () => {
  const errors: unknown[] = [];
  for (const step of [
    async () => {
      if (tplBoardCreated) {
        const res = await api.delete(`${API}/admin/boards/${tplBoardSlug}`, { headers: bearer(adminToken) });
        expect(res.status(), '임시 양식 게시판 삭제').toBeLessThan(300);
      }
    },
    async () => {
      if (board) runBoardSeed([`--tag=${seedTag}`, '--teardown']);
    },
  ]) {
    try {
      await step();
    } catch (error) {
      errors.push(error);
    }
  }
  await api?.dispose();
  if (errors.length > 0) {
    throw errors[0];
  }
});

/**
 * @scenario case=e2e_admin_adds_templates_member_picks_and_replaces
 * @effects e2e_admin_adds_two_templates, e2e_member_write_prefills_default_template, e2e_template_replace_asks_then_replaces, e2e_admin_write_always_shows_template_picker
 */
test('관리자가 양식 2개를 만들고 고르기를 켜면, 회원 글쓰기에 기본 양식이 깔리고 다른 양식은 확인을 거쳐 바뀐다', async ({ browser }, testInfo) => {
  // 관리자 화면 저장 2회 + 양식 추가 2회 + 회원 글쓰기 진입까지 한 테스트가 이어 간다 — 기본 30초로는 모자란다.
  test.setTimeout(240_000);
  const slug = tplBoardSlug;

  // ① 관리자 — 「양식」 탭에서 양식 둘 추가 + 고르기 켜고 저장
  const adminContext = await newProjectContext(browser, testInfo);
  const adminPage = await adminContext.newPage();
  try {
    await authenticatePage(adminPage, adminToken);
    await adminPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await adminPage.goto(`/admin/boards/${slug}/edit`);
    await adminPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    // 탭은 게시판 폼 데이터가 온 뒤에 선다 — 개발 서버가 느릴 때 30초로는 모자라다(실측).
    const templateTab = adminPage.getByRole('tab', { name: '양식', exact: true });
    await templateTab.waitFor({ state: 'visible', timeout: 90_000 });
    await templateTab.click({ timeout: 30_000 });

    // 아직 하나도 없으면 「아직 양식이 없습니다」가 보이고 표는 0행이다(받은 뒤에만 뜬다).
    await expect(adminPage.locator('#post_templates_empty')).toBeVisible({ timeout: 30_000 });

    await addTemplate(adminPage, slug, TPL_A, 1);
    await addTemplate(adminPage, slug, TPL_B, 2);

    // 표가 2행이 되고 기본 표시는 하나뿐이다(첫 양식이 기본으로 들어간다).
    await expect(adminPage.locator('#post_template_row_1')).toBeVisible({ timeout: 30_000 });

    const choiceSwitch = adminPage.locator('#field_allow_post_template_choice [role="switch"]').first();
    await expect(choiceSwitch).toBeVisible({ timeout: 20_000 });
    if ((await choiceSwitch.getAttribute('aria-checked')) !== 'true') {
      await choiceSwitch.click();
    }

    const saved = adminPage.waitForResponse(
      (res) => res.request().method() === 'PUT' && new URL(res.url()).pathname === `${API}/admin/boards/${slug}`,
      { timeout: 30_000 },
    );
    await adminPage.getByRole('button', { name: '저장', exact: true }).click();
    const savedRes = await saved;
    expect(savedRes.status(), (await savedRes.text()).slice(0, 400)).toBeLessThan(300);
  } finally {
    await adminContext.close();
  }

  const boardAfter = await (await api.get(`${API}/admin/boards/${slug}`, { headers: bearer(adminToken) })).json();
  expect(boardAfter?.data?.allow_post_template_choice, '저장 뒤 고르기가 켜져 있다').toBe(true);

  const list = await (await api.get(`${API}/admin/boards/${slug}/post-templates`, { headers: bearer(adminToken) })).json();
  type TplRow = { is_default: boolean; localized_name: string; content: string };
  const items: TplRow[] = list?.data?.items ?? [];
  expect(items.length, '양식 2건').toBe(2);
  expect(items.filter((t) => t.is_default).length, '기본 양식은 하나').toBe(1);
  // 어느 쪽이 기본인지는 서버가 정한다 — 화면 기대값을 그 응답에서 가져와, 순서 가정을 spec 에 박지 않는다.
  const defaultTpl = items.find((t) => t.is_default)!;
  const otherTpl = items.find((t) => !t.is_default)!;
  expect(defaultTpl.localized_name, '첫 양식이 기본으로 들어간다').toBe(TPL_A.name);

  // ②③④ 회원 — 글쓰기에서 기본 양식·확인 줄·바꾸기·취소
  const memberContext = await newProjectContext(browser, testInfo);
  const memberPage = await memberContext.newPage();
  try {
    await authenticatePage(memberPage, board!.member_token);
    await memberPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await memberPage.goto(`/board/${slug}/write`);
    await memberPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await dismissCookieBanner(memberPage);

    // ② 기본 양식이 본문에 깔린다 — 편집기는 마운트 때 본문을 한 번만 받으므로 이 단언이 그 게이트를 잠근다.
    const picker = memberPage.locator('#post_template_select');
    await expect(picker, '고르기를 켠 게시판에는 양식 드롭다운이 보인다').toBeVisible({ timeout: 30_000 });
    await expect
      .poll(async () => readContent(memberPage), { timeout: 30_000 })
      .toContain(firstVisibleLine(defaultTpl.content));

    // ③ 다른 양식을 고른다 — 본문은 그대로, 확인 줄 1개
    await picker.locator('button').first().click();
    await memberPage.getByRole('option', { name: otherTpl.localized_name }).click({ timeout: 20_000 });
    const confirmRow = memberPage.locator('#post_template_replace_confirm_row');
    await expect(confirmRow, '쓴 글자가 있으면 먼저 묻는다').toBeVisible({ timeout: 20_000 });
    expect(await readContent(memberPage), '묻는 동안 본문은 그대로다').toContain(firstVisibleLine(defaultTpl.content));

    await memberPage.locator('#post_template_replace_confirm').click();
    await expect(confirmRow).toBeHidden({ timeout: 20_000 });
    await expect
      .poll(async () => readContent(memberPage), { timeout: 30_000 })
      .toContain(firstVisibleLine(otherTpl.content));

    // ④ 다시 첫 양식을 고르고 취소 — 본문이 그대로 남고 드롭다운이 비워진다
    await picker.locator('button').first().click();
    await memberPage.getByRole('option', { name: defaultTpl.localized_name }).click({ timeout: 20_000 });
    await expect(confirmRow).toBeVisible({ timeout: 20_000 });
    await memberPage.locator('#post_template_replace_cancel').click();
    await expect(confirmRow).toBeHidden({ timeout: 20_000 });
    expect(await readContent(memberPage), '취소하면 본문이 그대로다').toContain(firstVisibleLine(otherTpl.content));
    await expect(picker.locator('button').first(), '취소하면 고르기도 비워진다').not.toContainText(defaultTpl.localized_name, { timeout: 20_000 });
  } finally {
    await memberContext.close();
  }

  // ⑤ 관리자 글쓰기 — 회원 고르기를 꺼도 관리자에게는 드롭다운이 보이고 기본 양식이 깔린다(P15).
  const off = await api.put(`${API}/admin/boards/${slug}`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: { ...boardPayload, allow_post_template_choice: false },
  });
  expect(off.status(), (await off.text()).slice(0, 300)).toBeLessThan(300);

  const writerContext = await newProjectContext(browser, testInfo);
  const writerPage = await writerContext.newPage();
  try {
    await authenticatePage(writerPage, adminToken);
    await writerPage.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
    await writerPage.goto(`/admin/board/${slug}/create`);
    await writerPage.waitForLoadState('domcontentloaded', { timeout: 30_000 });

    await expect(
      writerPage.locator('#admin_post_template_picker'),
      '회원 고르기를 꺼도 관리자 글쓰기에는 양식 드롭다운이 있다',
    ).toBeVisible({ timeout: 90_000 });
    await expect
      .poll(async () => readContent(writerPage), { timeout: 30_000 })
      .toContain(firstVisibleLine(defaultTpl.content));
  } finally {
    await writerContext.close();
  }
});
