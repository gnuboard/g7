/**
 * E2E: 게시판별 글 추가 항목 — 관리자가 화면에서 항목을 만들고, 비회원이 그 항목이 있는 글과 댓글을 쓰고 고친다.
 *
 * 흐름:
 *   ① 관리자 › 게시판 수정 › 「추가 항목」 탭에서 항목(한 줄 글, 목록 표시)을 만든다 — 저장은 누르는 즉시(POST 201), 표에 행이 생긴다.
 *   ② 비회원이 필수 항목(행사일)을 비우고 등록하면 422 와 칸 아래 오류, 채우면 201. 글 보기 본문 위 표와 목록 열에 값이 보인다.
 *   ③ 글 보기에서 [수정]을 **눌러서** 들어가면(화면 전환) 비밀번호 확인 뒤 추가 항목과 이메일 칸이 저장값으로 채워져 있다.
 *   ④ 댓글 수정도 비밀번호 확인 뒤 이메일 칸이 저장값으로 채워지고, 바꾼 값이 요청에 실린다.
 *
 * 이 사양이 브라우저로 재는 이유: ③④ 는 화면을 이어서 열 때만 드러난다. 새로고침으로 열면 정상이고 식 단위 시험도 초록인데,
 * 화면 전환으로 들어오면 초기화가 나중에 적용돼 칸이 비고, 칸이 서는 순간의 액션은 가려진 채 먼저 돌아 값을 받지 못했다.
 * 유형별 검증·열람 게이트·검색·정렬은 PHPUnit(PostField*Test)이, 레이아웃 식은 Vitest 가 맡는다.
 *
 * 준비와 원복: 관리 API 로 `e2e-pf-<꼬리표>` 게시판(비회원 글·댓글 허용, 비회원 이메일 사용)을 만들고 afterAll 이 지운다.
 * 게시판 삭제가 글·댓글·항목 정의·항목 값을 함께 지운다.
 */
import { test, expect, type APIRequestContext, type Page } from '@playwright/test';
import { authenticatePage, issueToken } from '../../../../../../../tests/Playwright/fixtures/auth';
import { bearer, dismissCookieBanner, openApiContext, uniqueTag } from '../../../../../../../tests/Playwright/fixtures/member-fields';

const API = '/api/modules/sirsoft-board';
const tag = `pf${uniqueTag()}`;
const slug = `e2e-${tag}`;
const PASSWORD = 'e2e-guest-pw';

test.describe.configure({ mode: 'serial', timeout: 240_000 });

let api: APIRequestContext;
let adminToken = '';
let boardId = 0;

test.beforeAll(async ({ playwright }, testInfo) => {
  test.setTimeout(180_000);
  api = await openApiContext(playwright, testInfo);
  adminToken = issueToken('sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.update', 'sirsoft-board.boards.delete');
  const me = await (await api.get('/api/admin/auth/user', { headers: bearer(adminToken) })).json();
  const everyone = { roles: ['admin', 'user', 'guest'] };
  const created = await api.post(`${API}/admin/boards`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: {
      slug,
      name: { ko: `글 추가 항목 ${tag}`, en: `E2E post fields ${tag}` },
      type: 'basic',
      show_view_count: true,
      use_comment: true,
      use_report: false,
      board_manager_ids: [me?.data?.uuid],
      permissions: { posts_read: everyone, posts_write: everyone, comments_read: everyone, comments_write: everyone },
      guest_author_fields: { email: { post: { enabled: true, required: false }, comment: { enabled: true, required: false } } },
    },
  });
  expect(created.status(), (await created.text()).slice(0, 400)).toBeLessThan(300);
  boardId = Number((await created.json())?.data?.id);
  expect(boardId).toBeGreaterThan(0);

  const field = await api.post(`/api/admin/field-sets/sirsoft-board.post_fields.${boardId}/fields`, {
    headers: { ...bearer(adminToken), 'Content-Type': 'application/json' },
    data: { key: 'event_date', type: 'date', name: { ko: '행사일', en: 'Event date' }, enabled: true, required: true, admin_list_column: true, admin_searchable: true },
  });
  expect(field.status(), (await field.text()).slice(0, 400)).toBe(201);
});

test.afterAll(async () => {
  if (boardId > 0) {
    const res = await api.delete(`${API}/admin/boards/${slug}`, { headers: bearer(adminToken) });
    expect(res.status(), '시험 게시판 삭제').toBeLessThan(300);
  }
  await api?.dispose();
});

/** 화면을 한국어로 연다 (실행 환경의 브라우저 언어와 무관하게 라벨로 찾는다) */
async function useKorean(page: Page): Promise<void> {
  await page.addInitScript(() => localStorage.setItem('g7_locale', 'ko'));
}

/** 본문 편집기에 글자를 넣는다 — 위지윅이 있으면 그것, 없으면 본문 textarea */
async function typeContent(page: Page, text: string): Promise<void> {
  const editor = page.locator('[contenteditable="true"]').or(page.locator('textarea[name="content"]')).first();
  await editor.waitFor({ state: 'visible', timeout: 30_000 });
  if ((await editor.getAttribute('contenteditable')) === 'true') {
    await editor.click();
    await editor.pressSequentially(text);
  } else {
    await editor.fill(text);
  }
}

/** 비밀번호 확인 창에 비밀번호를 넣고 확인한다 */
async function confirmPassword(page: Page): Promise<void> {
  const dialog = page.getByRole('dialog');
  await dialog.locator('input[type="password"]').fill(PASSWORD);
  await dialog.getByRole('button', { name: '확인', exact: true }).click();
  await expect(dialog).toHaveCount(0, { timeout: 30_000 });
}

/**
 * @scenario case=e2e_admin_creates_field
 * @effects e2e_field_created_from_tab_saves_immediately
 */
test('관리자가 「추가 항목」 탭에서 만든 항목은 누르는 즉시 저장되고 표에 나온다', async ({ page }) => {
  await authenticatePage(page, adminToken);
  await useKorean(page);
  await page.goto(`/admin/boards/${slug}/edit`);
  await page.getByRole('tab', { name: '추가 항목' }).click({ timeout: 60_000 });
  await expect(page.getByTestId('post-field-table-open-event_date')).toBeVisible({ timeout: 30_000 });

  await page.getByTestId('post-field-add').click();
  await page.getByTestId('post-field-type-tile-text').click();
  await page.getByTestId('post-field-form-next').click();
  await page.getByTestId('post-field-form-key').fill('speaker');
  await page.getByRole('textbox', { name: /^이름/ }).fill('연사');
  await page.getByTestId('post-field-form-admin_list_column').click();
  const saved = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes(`sirsoft-board.post_fields.${boardId}/fields`));
  await page.getByTestId('post-field-form-save').click();
  expect((await saved).status()).toBe(201);
  await expect(page.getByTestId('post-field-table-open-speaker')).toBeVisible({ timeout: 30_000 });
});

/**
 * @scenario case=e2e_admin_type_options
 * @effects e2e_type_options_reach_request, e2e_list_failure_reload_recovers
 */
test('유형별 제한 칸에서 고른 값이 저장 요청에 그대로 실리고, 목록 조회 실패는 다시 불러오기로 되살린다', async ({ page }) => {
  await authenticatePage(page, adminToken);
  await useKorean(page);
  const listUrl = new RegExp(`sirsoft-board\\.post_fields\\.${boardId}/fields$`);
  let failing = true;
  await page.route(listUrl, (route) =>
    failing && route.request().method() === 'GET' ? route.fulfill({ status: 500, contentType: 'application/json', body: '{"success":false,"message":"e2e"}' }) : route.fallback(),
  );
  await page.goto(`/admin/boards/${slug}/edit`);
  await page.getByRole('tab', { name: '추가 항목' }).click({ timeout: 60_000 });
  await expect(page.getByTestId('post-fields-load-failed')).toBeVisible({ timeout: 60_000 });
  failing = false;
  await page.getByTestId('post-fields-reload').click();
  await expect(page.getByTestId('post-field-table-open-event_date')).toBeVisible({ timeout: 30_000 });
  await expect(page.getByTestId('post-fields-load-failed')).toHaveCount(0);

  const dialog = page.getByRole('dialog');
  /** 관리자 고르기(단추와 목록)에서 이름으로 하나 고른다 */
  const pick = async (label: string, option: string) => {
    await dialog.locator('div').filter({ has: page.getByText(label, { exact: true }) }).last().getByRole('button').first().click();
    await page.getByRole('option', { name: option, exact: true }).click();
  };
  /** 유형을 골라 창을 열고, 칸을 채운 뒤 저장 요청의 본문을 돌려준다 */
  const create = async (type: string, key: string, fill: () => Promise<void>) => {
    await page.getByTestId('post-field-add').click();
    await page.getByTestId(`post-field-type-tile-${type}`).click();
    await page.getByTestId('post-field-form-next').click();
    await page.getByTestId('post-field-form-key').fill(key);
    await dialog.getByRole('textbox', { name: /^이름/ }).first().fill(key);
    await fill();
    const [response] = await Promise.all([
      page.waitForResponse((r) => r.request().method() === 'POST' && listUrl.test(r.url()), { timeout: 60_000 }),
      page.getByTestId('post-field-form-save').click(),
    ]);
    expect(response.status(), `${type}: ${(await response.text()).slice(0, 300)}`).toBe(201);
    await expect(page.getByTestId(`post-field-table-open-${key}`)).toBeVisible({ timeout: 30_000 });
    return response.request().postDataJSON();
  };

  expect((await create('date', 'day', async () => {
    await pick('가장 이른 날', '오늘');
    await pick('가장 늦은 날', '날짜 지정');
    await page.getByTestId('post-field-form-date-max').fill('2030-12-31');
  })).constraints).toEqual({ min: 'today', max: '2030-12-31' });

  expect((await create('number', 'price', async () => {
    await page.getByTestId('post-field-form-constraints-min').fill('0.5');
    await page.getByTestId('post-field-form-constraints-decimals').fill('2');
    await dialog.getByRole('textbox', { name: /^단위/ }).fill('원');
  })).constraints).toEqual({ min: 0.5, decimals: 2, unit: { ko: '원' } });

  expect((await create('text', 'code', async () => {
    await page.getByTestId('post-field-form-constraints-min_length').fill('2');
    await page.getByTestId('post-field-form-constraints-max_length').fill('8');
    await page.getByTestId('post-field-form-constraints-regex').fill('/^[A-Z]+$/');
    await dialog.getByRole('textbox', { name: /^형식 오류 문구/ }).fill('대문자만');
  })).constraints).toEqual({ min_length: 2, max_length: 8, regex: '/^[A-Z]+$/', regex_message: { ko: '대문자만' } });

  expect((await create('textarea', 'memo', async () => {
    await page.getByTestId('post-field-form-constraints-max_length').fill('300');
    await page.getByTestId('post-field-form-constraints-rows').fill('6');
  })).constraints).toEqual({ max_length: 300, rows: 6 });

  expect((await create('boolean', 'agree', async () => {
    await pick('입력 모양', '체크박스');
    await dialog.getByRole('textbox', { name: /^옆 문구/ }).fill('동의합니다');
    await page.getByTestId('post-field-form-constraints-default').click();
  })).constraints).toEqual({ widget: 'checkbox', inline_label: { ko: '동의합니다' }, default: true });

  const choice = await create('choice', 'kind', async () => {
    await pick('표시 방식', '라디오 단추');
    await page.getByTestId('post-field-form-constraints-allow_other').click();
    await page.getByTestId('post-field-form-options-paste-open').click();
    await page.getByTestId('post-field-form-options-paste-text').fill('버릴 줄');
    await page.getByTestId('post-field-form-options-paste-cancel').click();
    await page.getByTestId('post-field-form-options-add').click();
    await page.getByTestId('post-field-form-option-value-0').fill('seoul');
    await dialog.getByTestId('post-field-form-option-0').getByRole('textbox').last().fill('서울');
  });
  expect(choice.constraints).toEqual({ display: 'radio', allow_other: true });
  expect(choice.options).toEqual([{ value: 'seoul', label: { ko: '서울' } }]);

  expect((await create('multi_choice', 'tags', async () => {
    await page.getByTestId('post-field-form-constraints-min_select').fill('1');
    await page.getByTestId('post-field-form-constraints-max_select').fill('2');
    await page.getByTestId('post-field-form-options-paste-open').click();
    await page.getByTestId('post-field-form-options-paste-text').fill('A\nB\nC');
    await page.getByTestId('post-field-form-options-paste-apply').click();
  })).constraints).toEqual({ min_select: 1, max_select: 2 });
});

/**
 * @scenario case=e2e_guest_writes_and_edits
 * @effects e2e_required_field_error_under_input, e2e_values_shown_in_detail_and_list, e2e_edit_entered_by_click_is_prefilled, e2e_comment_edit_is_prefilled_after_password
 */
test('비회원이 항목을 채워 글을 쓰고, 눌러서 들어간 수정 화면과 댓글 수정 칸이 저장값으로 채워진다', async ({ page }) => {
  await useKorean(page);
  await page.goto(`/board/${slug}/write`);
  await page.locator('#board_post_fields').waitFor({ state: 'visible', timeout: 60_000 });
  await dismissCookieBanner(page);

  // ② 필수 누락 → 칸 아래 오류, 채우면 저장
  await page.locator('input[name="author_name"]').fill('손님');
  await page.locator('input[name="password"]').fill(PASSWORD);
  await page.locator('input[name="guest_fields.email"]').fill('first@example.com');
  await page.locator('input[name="title"]').fill(`항목 있는 글 ${tag}`);
  await typeContent(page, '본문은 열 글자를 넘깁니다.');
  await page.locator('input[name="post_fields.speaker"]').fill('김연사');
  const submit = () => Promise.all([
    page.waitForResponse((r) => r.request().method() === 'POST' && new URL(r.url()).pathname === `${API}/boards/${slug}/posts`, { timeout: 60_000 }),
    page.getByRole('button', { name: '등록', exact: true }).click(),
  ]);
  expect((await submit())[0].status()).toBe(422);
  await expect(page.locator('#board_post_field_error_event_date')).toContainText('행사일');
  await page.locator('input[name="post_fields.event_date"]').fill('2026-12-25');
  const [created] = await submit();
  expect(created.status(), (await created.text()).slice(0, 300)).toBe(201);
  const postId = Number((await created.json())?.data?.id);

  const table = page.locator('#post_extra_fields');
  await expect(table).toContainText('2026-12-25', { timeout: 60_000 });
  await expect(table).toContainText('김연사');

  // ③ 눌러서 들어간 수정 화면
  await page.getByRole('button', { name: '수정', exact: true }).or(page.getByRole('link', { name: '수정', exact: true })).first().click();
  await page.waitForURL(`**/board/${slug}/${postId}/edit`);
  await confirmPassword(page);
  await expect(page.locator('input[name="post_fields.event_date"]')).toHaveValue('2026-12-25', { timeout: 30_000 });
  await expect(page.locator('input[name="post_fields.speaker"]')).toHaveValue('김연사');
  await expect(page.locator('input[name="guest_fields.email"]')).toHaveValue('first@example.com');

  // 목록 — 「목록 표시」 항목이 열로 보인다
  await page.goto(`/board/${slug}`);
  await expect(page.locator(`#board_list_field_${postId}_event_date`)).toHaveText('2026-12-25', { timeout: 60_000 });

  // ④ 댓글 수정
  const comment = await api.post(`${API}/boards/${slug}/posts/${postId}/comments`, {
    headers: { 'Content-Type': 'application/json' },
    data: { content: '비회원 댓글입니다.', author_name: '손님', password: PASSWORD, guest_fields: { email: 'comment@example.com' } },
  });
  expect(comment.status(), (await comment.text()).slice(0, 300)).toBe(201);
  await page.goto(`/board/${slug}/${postId}`);
  const section = page.locator('#board_comment_section');
  await section.getByRole('button', { name: '더보기' }).first().click({ timeout: 60_000 });
  await section.getByRole('button', { name: '수정', exact: true }).first().click();
  await confirmPassword(page);
  const email = page.locator('#board_comment_edit_guest_fields input');
  await expect(email).toHaveValue('comment@example.com', { timeout: 30_000 });
  await email.fill('changed@example.com');
  const [updated] = await Promise.all([
    page.waitForResponse((r) => r.request().method() === 'PUT' && r.url().includes('/comments/'), { timeout: 60_000 }),
    section.getByRole('button', { name: '저장', exact: true }).click(),
  ]);
  expect(updated.status()).toBe(200);
  expect(updated.request().postDataJSON().guest_fields).toEqual({ email: 'changed@example.com' });
});
