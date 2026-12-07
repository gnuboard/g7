/**
 * 페이지 화면 노출 — 관리자가 자리에 페이지를 올리면 홈에 보이고, 순서를 바꾸면 홈 순서가 따라 바뀌며, 끄면 홈에서 사라진다.
 *
 * 흐름(데스크톱과 휴대폰 두 프로젝트에서 같은 흐름을 돈다):
 *   1. 관리 API 로 발행된 시험 페이지 두 개를 만든다(주소 이름에 실행마다 다른 꼬리를 붙인다).
 *   2. 「페이지 › 화면 노출」의 「홈 본문 위」 탭에서 [페이지 올리기] 창으로 두 페이지를 차례로 올린다 — 요청 `POST …/admin/placements` 201.
 *   3. 홈(`/`)의 `home_content_top` 자리에 두 본문이 올린 순서대로 보인다.
 *   4. 둘째 행의 [위로] 단추로 순서를 바꾼다 — 요청 `PATCH …/admin/placements/reorder` 200. 홈 순서가 뒤집힌다.
 *      (끌기는 dnd-kit 이 합성 포인터 이벤트를 가려 받아 불안정하므로 같은 저장 경로를 타는 화살표 단추로 잰다.)
 *   5. 한 항목의 켜짐 스위치를 끈다 — 요청 `PUT …/admin/placements/{id}` 200. 홈에서 그 본문만 사라진다.
 *   6. 흐름 내내 콘솔 오류가 0건이다.
 *
 * 뒷정리: 만든 배치와 페이지는 성공과 실패 어느 쪽이든 관리 API 로 지운다. 이미 올라가 있던 다른 항목은 건드리지 않는다.
 * 그 자리에 빈 칸이 2개 미만이면(상한) 올릴 수 없으므로 건너뛴다.
 *
 * DOM 식별:
 *   - 관리 화면: `data-testid` (`page-placement-add`, `page-placement-add-keyword`, `page-placement-candidate-{페이지 id}`,
 *     `page-placement-add-submit`, `page-placement-row-{배치 id}`, `page-placement-up-{배치 id}`), 켜짐 스위치는 행 안의 `role="switch"`
 *   - 홈: 자리 호스트 `#home_content_top_slot`, 항목 `#pagePlacementsTop_item_{배치 id}`(클래스 `page-section`)
 */
import { test as base, expect, type APIRequestContext, type ConsoleMessage, type Page } from '@playwright/test';
import { issueToken, authenticatePage } from '../../../../../../tests/Playwright/fixtures/auth';

const API = '/api/modules/sirsoft-page';
const POSITION = 'home_content_top';
const ADMIN_URL = `/admin/pages/placements?position=${POSITION}`;

type Fixtures = {
  /** 페이지를 만들고, 자리에 올리고, 지울 수 있는 관리자 토큰 */
  placementToken: string;
};

const test = base.extend<Fixtures>({
  placementToken: async ({}, use) => {
    await use(issueToken('sirsoft-page.pages.read', 'sirsoft-page.pages.create', 'sirsoft-page.pages.update', 'sirsoft-page.pages.delete'));
  },
});

/** 관리 API 요청 머리 */
const headers = (token: string) => ({ Authorization: `Bearer ${token}`, Accept: 'application/json' });

/**
 * 발행된 시험 페이지를 만든다.
 *
 * @param request API 요청기
 * @param token 관리자 토큰
 * @param slug 주소 이름
 * @param marker 본문에 넣을 표식 글자(홈에서 이 글자로 찾는다)
 * @returns 만든 페이지 id
 */
async function createPage(request: APIRequestContext, token: string, slug: string, marker: string): Promise<number> {
  const response = await request.post(`${API}/admin/pages`, {
    headers: headers(token),
    data: { slug, title: { ko: `${marker} 제목`, en: `${marker} title` }, content: { ko: `<p>${marker}</p>`, en: `<p>${marker}</p>` }, content_mode: 'html', published: true },
  });
  expect(response.status(), `페이지 만들기 ${slug}`).toBe(201);

  return (await response.json()).data.id as number;
}

/**
 * 지금 그 자리에 올라가 있는 항목과 상한을 읽는다.
 *
 * @param request API 요청기
 * @param token 관리자 토큰
 * @returns 항목 목록과 상한
 */
async function readPosition(request: APIRequestContext, token: string): Promise<{ items: Array<{ id: number; page_id: number }>; limit: number; registered: boolean }> {
  const positions = await (await request.get(`${API}/admin/placements/positions`, { headers: headers(token) })).json();
  const definition = (positions.data.positions as Array<{ key: string; limit: number; registered: boolean }>).find((p) => p.key === POSITION);
  const list = await (await request.get(`${API}/admin/placements`, { headers: headers(token), params: { position: POSITION } })).json();

  return { items: list.data.items ?? [], limit: definition?.limit ?? 0, registered: definition?.registered === true };
}

/**
 * 올리기 창으로 페이지 하나를 올리고 만들어진 배치 id 를 돌려준다.
 *
 * @param page 브라우저 화면
 * @param slug 올릴 페이지의 주소 이름(검색어)
 * @param pageId 올릴 페이지 id
 * @returns 배치 id
 */
async function placeThroughDialog(page: Page, slug: string, pageId: number): Promise<number> {
  await page.getByTestId('page-placement-add').click();
  const keyword = page.getByTestId('page-placement-add-keyword');
  await expect(keyword).toBeVisible();
  await keyword.fill(slug);
  await keyword.press('Enter');
  await page.getByTestId(`page-placement-candidate-${pageId}`).click();

  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().includes(`${API}/admin/placements`) && r.request().method() === 'POST'),
    page.getByTestId('page-placement-add-submit').click(),
  ]);
  expect(response.status(), `올리기 ${slug}`).toBe(201);
  const placementId = (await response.json()).data.id as number;
  await expect(page.getByTestId(`page-placement-row-${placementId}`)).toBeVisible();

  return placementId;
}

/**
 * 홈의 자리에 보이는 시험 본문 표식을 화면 순서대로 읽는다.
 *
 * @param page 브라우저 화면
 * @param markers 찾을 표식들
 * @returns 화면에 보이는 순서의 표식
 */
async function homeOrder(page: Page, markers: string[]): Promise<string[]> {
  return page.locator('#home_content_top_slot .page-section').evaluateAll(
    (sections, wanted) => sections.map((section) => (wanted as string[]).find((marker) => (section.textContent ?? '').includes(marker))).filter((marker): marker is string => !!marker),
    markers,
  );
}

test.describe('페이지 화면 노출 — 올리기, 순서, 끄기가 홈에 반영된다', () => {
  // 시험이 만든 페이지 — 뒷정리를 afterEach 에 둔다. 본문의 finally 는 시간 한도로 끊기면 돌지 않아 시험 페이지가 남았다(2026-12-06 실측: e2e-place-* 4개 잔존)
  const createdPageIds: number[] = [];

  test.afterEach(async ({ request, placementToken }) => {
    const after = await readPosition(request, placementToken).catch(() => ({ items: [] as Array<{ id: number; page_id: number }>, limit: 0, registered: false }));
    for (const item of after.items.filter((entry) => createdPageIds.includes(entry.page_id))) {
      await request.delete(`${API}/admin/placements/${item.id}`, { headers: headers(placementToken) }).catch(() => undefined);
    }
    for (const id of createdPageIds.splice(0)) {
      await request.delete(`${API}/admin/pages/${id}`, { headers: headers(placementToken) }).catch(() => undefined);
    }
  });

  // @scenario case=e2e_place_reorder_and_turn_off_reflect_on_home
  // @effects placed_page_appears_on_home, home_order_follows_admin_order, turned_off_item_disappears_from_home, placement_flow_has_no_console_errors
  test('자리에 올린 페이지가 홈에 보이고, 순서를 바꾸면 홈 순서가 바뀌며, 끄면 홈에서 사라진다', async ({ page, request, placementToken }, testInfo) => {
    // 관리 화면 첫 로드가 개발 서버에서 10초 남짓 걸린다(관리자 번들, 모듈 번들, 자리 목록) — 화면 두 번과 홈 세 번을 오가므로 기본 30초로는 모자란다
    test.setTimeout(240_000);
    const suffix = `${Date.now().toString(36)}${testInfo.project.name.replace(/[^a-z0-9]/gi, '').toLowerCase().slice(0, 6)}`;
    const first = { slug: `e2e-place-a-${suffix}`, marker: `노출시험가-${suffix}` };
    const second = { slug: `e2e-place-b-${suffix}`, marker: `노출시험나-${suffix}` };
    const markers = [first.marker, second.marker];
    const pageIds = createdPageIds;
    const placementIds: number[] = [];

    // 콘솔 오류 수집 — 흐름이 끝난 뒤 0건인지 본다
    const consoleErrors: string[] = [];
    page.on('console', (message: ConsoleMessage) => {
      if (message.type() === 'error') consoleErrors.push(message.text());
    });
    page.on('pageerror', (error) => consoleErrors.push(String(error)));

    const before = await readPosition(request, placementToken);
    test.skip(!before.registered, `자리 ${POSITION} 가 등록돼 있지 않다 — 페이지 모듈이 켜져 있어야 한다`);
    test.skip(before.limit - before.items.length < 2, `자리 ${POSITION} 에 빈 칸이 2개 미만이다(${before.items.length}/${before.limit}) — 시험 항목을 올릴 수 없다`);

    try {
      pageIds.push(await createPage(request, placementToken, first.slug, first.marker));
      pageIds.push(await createPage(request, placementToken, second.slug, second.marker));

      // 관리 화면에서 두 페이지를 차례로 올린다
      await authenticatePage(page, placementToken);
      await page.goto(ADMIN_URL);
      // 자리 전환은 넓은 화면에서 탭, 좁은 화면(768px 미만)에서는 관리자 탭 부품이 선택 상자로 바꿔 그린다 — 두 폭 모두에 있는 올리기 단추로 화면이 열렸는지 본다
      await expect(page.getByTestId('page-placement-add')).toBeEnabled({ timeout: 30_000 });
      placementIds.push(await placeThroughDialog(page, first.slug, pageIds[0]));
      placementIds.push(await placeThroughDialog(page, second.slug, pageIds[1]));

      // 홈 — 올린 순서대로 보인다(공개 응답은 배치가 바뀌면 바로 비워진다)
      await page.goto('/');
      await expect(page.locator(`#pagePlacementsTop_item_${placementIds[0]}`)).toContainText(first.marker, { timeout: 30_000 });
      await expect(page.locator(`#pagePlacementsTop_item_${placementIds[1]}`)).toContainText(second.marker);
      expect(await homeOrder(page, markers)).toEqual([first.marker, second.marker]);
      // 본문이 화면 밖으로 넘치지 않는다(휴대폰 폭 포함)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1)).toBe(true);

      // 순서 바꾸기 — 둘째를 한 칸 위로
      await page.goto(ADMIN_URL);
      const up = page.getByTestId(`page-placement-up-${placementIds[1]}`);
      await expect(up).toBeVisible({ timeout: 30_000 });
      const [reorder] = await Promise.all([
        page.waitForResponse((r) => r.url().includes(`${API}/admin/placements/reorder`) && r.request().method() === 'PATCH'),
        up.click(),
      ]);
      expect(reorder.status()).toBe(200);
      const savedOrder = ((await reorder.json()).data.items as Array<{ id: number }>).map((item) => item.id).filter((id) => placementIds.includes(id));
      expect(savedOrder).toEqual([placementIds[1], placementIds[0]]);

      await page.goto('/');
      await expect(page.locator(`#pagePlacementsTop_item_${placementIds[1]}`)).toContainText(second.marker, { timeout: 30_000 });
      expect(await homeOrder(page, markers)).toEqual([second.marker, first.marker]);

      // 끄기 — 첫째 항목의 스위치를 끈다
      await page.goto(ADMIN_URL);
      const row = page.getByTestId(`page-placement-row-${placementIds[0]}`);
      await expect(row).toBeVisible({ timeout: 30_000 });
      const [toggle] = await Promise.all([
        page.waitForResponse((r) => r.url().endsWith(`${API}/admin/placements/${placementIds[0]}`) && r.request().method() === 'PUT'),
        row.getByRole('switch').click(),
      ]);
      expect(toggle.status()).toBe(200);
      await expect(row.getByRole('switch')).toHaveAttribute('aria-checked', 'false');

      await page.goto('/');
      await expect(page.locator(`#pagePlacementsTop_item_${placementIds[1]}`)).toContainText(second.marker, { timeout: 30_000 });
      await expect(page.locator(`#pagePlacementsTop_item_${placementIds[0]}`)).toHaveCount(0);
      expect(await homeOrder(page, markers)).toEqual([second.marker]);

      expect(consoleErrors, `콘솔 오류: ${consoleErrors.join(' | ')}`).toEqual([]);
    } finally {
      // 뒷정리는 afterEach 가 한다(시간 한도로 끊겨도 돈다)
    }
  });
});
