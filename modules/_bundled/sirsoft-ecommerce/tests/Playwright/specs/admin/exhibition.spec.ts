/**
 * 기획전 관리자 화면 — 등록 → 사용자 목록·상세 노출 한 흐름
 *
 * 관리자 기획전 등록 화면에서 제목·주소 이름을 넣고 본문 구역에 글을 적어 [저장] 하면 POST 201 뒤 수정 화면으로
 * 옮겨지고, 같은 기획전이 사용자 기획전 목록 API·상세 화면에 보이는지 잰다. 등록 화면은 「본문 1 + 상품 묶음 1」 로
 * 시작해야 한다(S30). 만든 기획전은 API 로 지운다.
 *
 * 저장 본문의 모양(탭·구역 열쇠·종류별 칸)과 한도·탭 합치기는 Vitest(adminExhibitionLayouts·adminExhibitionSections)와
 * PHPUnit(ExhibitionControllerTest·ExhibitionSectionsTest)이 잠근다 — 이 spec 은 실제 브라우저에서 한 흐름이 이어지는지만 본다.
 *
 * 소속 시나리오(마커 아님 — 평문): exhibition-admin
 * 효과 요약(마커 아님 — 평문): exhibition_create_starts_with_content_and_products, exhibition_created_visible_on_storefront
 */
import { test, expect, authenticatePage } from '../../fixtures/ecommerce-auth';

const CREATE_URL = '/admin/ecommerce/exhibition-create';
const ADMIN_API = '/api/modules/sirsoft-ecommerce/admin/exhibitions';
const PUBLIC_API = '/api/modules/sirsoft-ecommerce/exhibitions';

/** 폼 자동 바인딩 debounce(300ms) 유실 방지 — 칸마다 채우고 기다린다 */
async function fillDebounced(page: import('@playwright/test').Page, selector: string, value: string): Promise<void> {
  await page.locator(selector).first().fill(value);
  await page.waitForTimeout(500);
}

test.describe('기획전 관리자 — 등록에서 사용자 노출까지', () => {
  // @scenario case=e2e_create_to_public
  // @effects exhibition_created_visible_to_user
  test('등록 화면은 본문·상품 묶음 구역으로 시작하고, 저장한 기획전이 사용자 목록·상세에 보인다', async ({
    page,
    request,
    exhibitionManageToken,
  }) => {
    const slug = `e2e-956-${Date.now().toString(36)}`;
    const title = `E2E 기획전 ${slug}`;
    const headers = { Authorization: `Bearer ${exhibitionManageToken}`, Accept: 'application/json', 'Accept-Language': 'ko' };
    let createdId: number | null = null;

    try {
      await authenticatePage(page, exhibitionManageToken);
      await page.goto(CREATE_URL);
      await expect(page.locator('input[name="slug"]')).toBeVisible({ timeout: 30_000 });

      // 등록 화면은 「본문 1 + 상품 묶음 1」 구역으로 시작한다(S30) — 새 구역은 펼친 채 보인다
      const sectionCards = page.locator('[data-testid^="exhibition-section-new-"]');
      await expect(sectionCards).toHaveCount(2, { timeout: 10_000 });
      await expect(sectionCards.nth(0)).toContainText('본문');
      await expect(sectionCards.nth(1)).toContainText('상품 묶음');

      await fillDebounced(page, 'input[name="title[ko]"]', title);
      await fillDebounced(page, 'input[name="slug"]', slug);

      // 본문 구역에 글을 적는다 — 편집기 플러그인이 있으면 그 편집기가, 없으면 기본 편집기(textarea)가 선다
      const editor = sectionCards.nth(0).locator('.ck-editor__editable, textarea').first();
      await editor.click();
      await page.keyboard.type('E2E 기획전 본문');
      await page.waitForTimeout(600);

      const [saveRequest, saveResponse] = await Promise.all([
        page.waitForRequest((req) => req.url().endsWith(ADMIN_API) && req.method() === 'POST', { timeout: 30_000 }),
        page.waitForResponse((res) => res.url().endsWith(ADMIN_API) && res.request().method() === 'POST', { timeout: 30_000 }),
        page.locator('#footer_save_button').click(),
      ]);

      const body = saveRequest.postDataJSON() as { slug?: string; sections?: Array<{ key: string; type: string }>; tabs?: unknown[] };
      expect(body.slug).toBe(slug);
      expect(body.tabs).toEqual([]);
      expect((body.sections ?? []).map((s) => s.type)).toEqual(['content', 'products']);
      expect((body.sections ?? []).every((s) => /^new-/.test(s.key))).toBe(true);
      expect(saveResponse.status()).toBe(201);

      const created = (await saveResponse.json()) as { data?: { id?: number } };
      createdId = created.data?.id ?? null;
      expect(createdId, '등록 응답에서 기획전 id 를 얻지 못했습니다.').toBeTruthy();

      // 저장 뒤 수정 화면으로 옮겨진다(새 구역 열쇠가 id 로 바뀌므로)
      await expect(page).toHaveURL(new RegExp(`/admin/ecommerce/exhibitions/${createdId}/edit`), { timeout: 30_000 });

      // 사용자 목록 API — 진행 중(기간 비움 = 즉시·상시)·노출 켬이라 목록에 있다
      const list = await request.get(`${PUBLIC_API}?per_page=50`, { headers: { Accept: 'application/json' } });
      expect(list.status()).toBe(200);
      const listJson = (await list.json()) as { data?: { data?: Array<{ slug: string }> } };
      expect((listJson.data?.data ?? []).map((e) => e.slug)).toContain(slug);

      // 사용자 상세 화면 — 제목이 보인다(상품 0개 묶음은 사용자 화면에서 빠지고 본문만 남는다)
      await page.goto(`/shop/exhibition/${slug}`);
      await expect(page.getByText(title).first()).toBeVisible({ timeout: 30_000 });
    } finally {
      if (createdId) {
        await request.delete(`${ADMIN_API}/${createdId}`, { headers });
      }
    }
  });
});
