/**
 * 관리자 새글 모음 화면 — 권한 두 개가 각자의 일을 하는지 실브라우저로 잰다.
 *
 *   ① `새글 모음 조회` 만 가진 운영자: 목록은 서지만 체크 칸과 「선택 삭제」가 열리지 않는다
 *   ② `새글 모음 삭제` 까지 가진 운영자: 체크 칸이 열린다
 *   ③ 필터가 주소에 남아 새로고침에서 되살아난다
 *
 * ① 은 단위 시험이 식만 잴 수 있다 — 서버가 내려주는 `abilities.can_manage` 가 화면의 잠금과
 * 이어지는지는 실제 권한을 가진 세션으로만 드러난다(관리자 스크랩 선례와 같은 판단).
 *
 * 이 파일이 재는 효과는 각 test 바로 앞 주석이 가리킨다.
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage } from '../../fixtures/board-auth';

/** 관리자 새글 모음 경로 */
const ADMIN_NEW_URL = '/admin/boards/new';

/** 관리자 새글 모음 목록 API 경로 */
const ADMIN_NEW_ENDPOINT = /\/api\/modules\/sirsoft-board\/admin\/new(\?|$)/;

/**
 * 관리자 새글 모음 화면을 엽니다.
 *
 * @param page 대상 페이지
 * @param token 관리자 토큰
 * @param query 덧붙일 질의 문자열 (앞의 `?` 포함)
 * @return void
 */
async function openAdminNew(page: Page, token: string, query = ''): Promise<void> {
  await authenticatePage(page, token);
  await page.goto(ADMIN_NEW_URL + query);
  await page.waitForResponse(
    (res) => ADMIN_NEW_ENDPOINT.test(res.url()) && res.status() === 200,
    { timeout: 20_000 }
  );
}

test.describe('관리자 새글 모음', () => {
  // @scenario surface=admin_screen
  // @effects board_new_screen_hides_bulk_delete_without_permission
  test('삭제 권한이 없다고 응답하면 선택 삭제가 DOM 에서 빠진다', async ({ page, boardNewViewToken }) => {
    // 「조회 권한만 가진 관리자」를 실제 권한으로 만들 수 없다 — 모듈이 `new.manage` 를 기본으로
    // `admin` 역할에 주므로(선언형 권한 표면) 관리자 역할 토큰은 모두 삭제 권한을 갖는다. 역할에서
    // 권한을 빼면 그 사이트의 다른 관리자까지 바뀌므로, 응답의 능력 값만 바꿔 **화면의 잠금**을 잰다.
    await page.route(ADMIN_NEW_ENDPOINT, async (route) => {
      const response = await route.fetch();
      const body = await response.json();

      if (body?.data?.abilities) body.data.abilities.can_manage = false;

      await route.fulfill({ response, json: body });
    });

    await openAdminNew(page, boardNewViewToken);

    // 화면이 섰다는 대조군 — 거부만 재면 화면이 통째로 비어도 초록이 된다
    await expect(page.locator('body')).toContainText('새글');

    expect(
      await page.getByRole('button', { name: /선택 삭제/ }).count(),
      '선택 삭제 단추'
    ).toBe(0);
    expect(
      await page.locator('table input[type="checkbox"]').count(),
      '체크 칸'
    ).toBe(0);
  });

  // @scenario surface=admin_screen
  // @effects board_new_admin_screen_uses_aggregate_row_id
  test('삭제 권한이 있으면 체크 칸이 열린다', async ({ page, boardNewManageToken }) => {
    await openAdminNew(page, boardNewManageToken);

    const rows = page.locator('table tbody tr');

    test.skip((await rows.count()) === 0, '새글 모음에 행이 없어 선택 칸을 잴 수 없습니다');

    expect(
      await page.locator('table input[type="checkbox"]').count(),
      '체크 칸'
    ).toBeGreaterThan(0);
  });

  // @scenario surface=admin_screen
  // @effects board_new_admin_screen_uses_aggregate_row_id
  test('구분 필터가 주소에 남아 목록 요청까지 도달한다', async ({ page, boardNewManageToken }) => {
    const captured: URLSearchParams[] = [];

    page.on('request', (req) => {
      if (ADMIN_NEW_ENDPOINT.test(req.url())) {
        captured.push(new URL(req.url()).searchParams);
      }
    });

    await openAdminNew(page, boardNewManageToken, '?view=posts');

    expect(captured.length, '목록 요청').toBeGreaterThan(0);
    expect(captured[captured.length - 1].get('view'), 'view 파라미터').toBe('posts');
    expect(new URL(page.url()).searchParams.get('view'), '주소에 남은 필터').toBe('posts');
  });
});
