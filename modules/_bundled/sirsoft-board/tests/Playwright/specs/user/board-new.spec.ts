/**
 * 새글 모음 사용자 화면 — 실브라우저로 세 갈래를 잰다.
 *
 *   ① 비회원이 열어도 목록이 서고, 고른 조건이 **주소에 남아** 새로고침·공유에서 되살아난다
 *   ② 구분 필터가 요청 파라미터까지 도달한다 — 화면만 바뀌고 요청이 그대로면 목록이 거짓말을 한다
 *   ③ 삭제 권한이 없는 열람자에게는 체크 칸과 「선택 삭제」가 **DOM 에 없다**
 *
 * ③ 은 단위 시험이 식만 잴 수 있고, 서버가 내려주는 `abilities.can_manage` 와 만나야 결론이 난다 —
 * 권한 응답과 화면의 잠금이 이어지는지는 실브라우저에서만 보인다(관리자 스크랩 선례와 같은 판단).
 *
 * 이 파일이 재는 효과는 각 test 바로 앞 주석이 가리킨다.
 */
import { test, expect, type Page } from '@playwright/test';

/** 새글 모음 화면 경로 */
const NEW_URL = '/boards/new';

/** 새글 모음 목록 API 경로 */
const NEW_ENDPOINT = /\/api\/modules\/sirsoft-board\/boards\/new(\?|$)/;

/**
 * 화면에 진입하고 목록 응답이 올 때까지 기다립니다.
 *
 * @param page Playwright 페이지
 * @param path 진입할 경로
 * @return 그 사이 발생한 목록 요청의 질의 파라미터 (요청 순서)
 */
async function openNewList(page: Page, path: string): Promise<URLSearchParams[]> {
  const captured: URLSearchParams[] = [];

  page.on('request', (req) => {
    if (NEW_ENDPOINT.test(req.url())) {
      captured.push(new URL(req.url()).searchParams);
    }
  });

  await page.goto(path);
  await page.waitForResponse(
    (res) => NEW_ENDPOINT.test(res.url()) && res.status() === 200,
    { timeout: 15_000 }
  );

  return captured;
}

test.describe('새글 모음 사용자 화면', () => {
  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  test('비회원이 열어도 목록이 서고 쪽 번호가 주소에 남는다', async ({ page }) => {
    const requests = await openNewList(page, NEW_URL);

    expect(requests.length, '목록 요청').toBeGreaterThan(0);

    // 비회원 요청이므로 로그인으로 튕기지 않아야 한다
    expect(new URL(page.url()).pathname).toBe(NEW_URL);

    const params = requests[requests.length - 1];

    expect(params.get('view'), '구분 기본값').toBe('all');
    expect(params.get('page'), '쪽 번호').toBe('1');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  test('주소의 구분 필터가 목록 요청까지 도달한다', async ({ page }) => {
    const requests = await openNewList(page, `${NEW_URL}?view=comments`);

    const params = requests[requests.length - 1];

    expect(params.get('view'), 'view 파라미터').toBe('comments');
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_hides_bulk_delete_without_permission
  test('삭제 권한이 없으면 체크 칸과 선택 삭제가 DOM 에 없다', async ({ page }) => {
    await openNewList(page, NEW_URL);

    // 화면만 가리면 표식이 남아 「있는 기능」으로 읽힌다 — 개수가 0 이어야 한다.
    expect(await page.locator('input[type="checkbox"]').count(), '체크 칸').toBe(0);
    expect(await page.getByRole('button', { name: /선택 삭제/ }).count(), '선택 삭제 단추').toBe(0);
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_filters_come_from_query
  test('콘솔 오류 없이 그려진다', async ({ page }) => {
    const errors: string[] = [];

    page.on('console', (message) => {
      if (message.type() === 'error') errors.push(message.text());
    });

    await openNewList(page, NEW_URL);
    await page.waitForTimeout(500);

    expect(errors, '콘솔 오류').toEqual([]);
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_links_are_not_browser_default_blue
  test('목록 안의 링크가 브라우저 기본 파란색으로 떨어지지 않는다', async ({ page }) => {
    await openNewList(page, NEW_URL);
    await page.locator('tbody tr').first().waitFor({ timeout: 15_000 });

    // `<a>` 에 색 클래스가 없으면 물려받은 색이 아니라 UA 기본값(파랑)이 적용된다.
    // 굽힌 JSON 만 봐서는 실제 계산색을 알 수 없어 여기서 잰다.
    const colors = await page.locator('tbody a').evaluateAll((nodes) =>
      nodes.map((node) => getComputedStyle(node).color)
    );

    expect(colors.length, '목록에 링크가 있어야 한다').toBeGreaterThan(0);
    for (const color of colors) {
      expect(color, '목록 링크가 UA 기본 파란색이면 안 된다').not.toMatch(
        /rgb\(0,\s*0,\s*(238|255)\)/
      );
    }
  });

  // @scenario surface=user_screen
  // @effects board_new_screen_author_uses_shared_user_block
  // @effects board_new_screen_author_menu_keeps_member_filter
  test('작성자 이름을 누르면 메뉴가 열리고 [이 회원의 새글만]이 그 회원으로 거른다', async ({ page }) => {
    await openNewList(page, NEW_URL);

    const trigger = page.locator('tbody tr button[aria-haspopup="menu"]').first();
    await trigger.waitFor({ timeout: 15_000 });

    // 아바타는 이름 묶음 안에 함께 있다 — 게시판 목록과 같은 모양이다
    expect(
      await page.locator('tbody tr').first().locator('[class*="rounded-full"]').count(),
      '첫 행의 아바타'
    ).toBeGreaterThan(0);

    const name = (await trigger.innerText()).trim();
    await trigger.click();

    const menuItem = page.getByTestId('menu-item-new_by_user');
    await expect(menuItem, '이름 메뉴에 [이 회원의 새글만]이 있어야 한다').toBeVisible();

    const filtered = page.waitForResponse(
      (res) => NEW_ENDPOINT.test(res.url()) && res.url().includes('user=') && res.status() === 200,
      { timeout: 15_000 }
    );

    await menuItem.click();
    await page.waitForURL(/\/boards\/new\?.*user=/, { timeout: 15_000 });
    await filtered;

    // 응답이 와도 표가 다시 그려질 때까지 한 틱이 더 걸린다 — 값이 바뀔 때까지 다시 읽는다.
    // 한 번만 읽으면 거르기 전 행을 집어 「거르기가 됐다」를 거짓으로 통과시킬 수도 있다.
    await expect
      .poll(
        async () =>
          page
            .locator('tbody tr button[aria-haspopup="menu"]')
            .evaluateAll((nodes) => [...new Set(nodes.map((node) => node.textContent?.trim() ?? ''))]),
        { message: '거른 목록의 작성자', timeout: 15_000 }
      )
      .toEqual([name]);
  });
});
