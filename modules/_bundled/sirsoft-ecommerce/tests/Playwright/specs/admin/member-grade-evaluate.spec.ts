/**
 * E2E: 회원등급 조건 만들기 → 지금 산정 미리보기 → 실행 → 회원 상세 등급 탭.
 *
 * @scenario member-grade-sale-admin-screens
 * 효과 요약(마커 아님 — 평문): 조건을 켠 등급을 만들면 목록에 보이고, [지금 산정] 창이 미리보기 요약을 보인 뒤 [실행] 으로
 *   끝 요약을 보이며, 회원 상세 「회원 등급」 탭이 그 회원의 등급과 집계 기간을 보인다.
 *
 * 공유 개발 DB 에서 도는 시험이다 — 실제 회원 등급이 바뀌지 않도록, 만드는 등급의 조건은 누구도 닿지 않는 구매 금액
 * (999,999,999)으로 둔다. 그래서 산정 결과는 「승급 0 · 강등 0」이고, 시드 골드 회원(초대 전용 등급)은 그대로다.
 * 만든 등급은 끝에 지운다(이름에 시드 표식이 있어 시드 정리도 거둔다).
 *
 * 매트릭스:
 *   T1 조건 켠 등급 만들기(API) → 목록에 이름이 보인다
 *   T2 [지금 산정] → 미리보기 요약(산정 n명 — 승급 0 · 강등 0) → 표의 등급마다 지금 = 산정 후·변화 0(같은 모집단) ·
 *      활성 아닌 회원이 있으면 산정 제외 안내 → [실행] → 끝 요약
 *   T3 회원 상세 「회원 등급」 탭 — 골드 배지, 「집계 기간」 줄에 치환되지 않은 자리표시(`{{`)가 없다
 */
import { test, expect, authenticatePage, issueToken, MEMBER_GRADE_SEED_MARK } from '../../fixtures/member-grade-sale-seed';

const EC = '/api/modules/sirsoft-ecommerce';

test.describe('회원등급 지금 산정', () => {
  /**
   * @scenario case=e2e_member_grade_evaluate_01
   *
   * @effects e2e_member_grade_evaluate_01
   */
  test('T1~T3 조건 등급을 만들고 미리보기·실행 뒤 회원 상세 등급 탭을 본다', async ({ page, memberGradeSeed }) => {
    const adminToken = issueToken(
      'sirsoft-ecommerce.member-grades.read',
      'sirsoft-ecommerce.member-grades.update',
      'sirsoft-ecommerce.member-grade-assignments.read',
      'core.users.read',
    );
    const headers = { Accept: 'application/json', Authorization: `Bearer ${adminToken}` };
    await authenticatePage(page, adminToken);

    // T1 조건 켠 등급
    const name = `${MEMBER_GRADE_SEED_MARK} 산정 시험 ${Date.now().toString(36)}`;
    const list = await (await page.request.get(`${EC}/admin/member-grades`, { headers })).json();
    const topRank = Math.max(0, ...((list?.data?.data ?? list?.data ?? []) as any[]).map((g) => Number(g.rank ?? 0)));
    const created = await page.request.post(`${EC}/admin/member-grades`, {
      headers,
      data: {
        name: { ko: name, en: name },
        rank: topRank + 1,
        badge_color: '#6b7280',
        transition_mode: 'auto',
        condition_logic: 'and',
        conditions: { purchase_amount: { enabled: true, min: 999_999_999 } },
        earn_bonus_type: 'none',
        shipping_benefit_type: 'none',
      },
    });
    const body = await created.json().catch(() => null);
    expect(created.status(), `등급 생성 실패: ${JSON.stringify(body)?.slice(0, 300)}`).toBe(201);
    const gradeId = body?.data?.id;

    try {
      await page.goto('/admin/ecommerce/member-grades');
      await expect(page.getByText(name).first()).toBeVisible({ timeout: 20_000 });

      // T2 미리보기 → 실행
      await page.getByRole('button', { name: '지금 산정' }).first().click();
      const dialog = page.getByRole('dialog');
      await expect(dialog.getByText(/승급 0 · 강등 0/)).toBeVisible({ timeout: 30_000 });
      // 요약과 표가 같은 모집단이다 — 승급·강등이 0 이면 등급마다 지금 = 산정 후, 변화 0(#1008 PO 검수: 지금 106 → 35, -71).
      // 요약 문구만 보면 활성 아닌 회원을 빼먹은 「산정 후」 열을 놓친다 — 표의 숫자를 요약과 맞대어 본다
      const rows = dialog.getByRole('table').locator('tbody tr');
      await expect(rows.first()).toBeVisible();
      for (const cells of await rows.evaluateAll((trs) => trs.map((tr) => Array.from(tr.querySelectorAll('td')).map((td) => (td.textContent ?? '').trim())))) {
        expect(cells, `지금·산정 후·변화: ${cells.join(' / ')}`).toHaveLength(3);
        expect(cells[1], `산정 후 = 지금 (${cells.join(' / ')})`).toBe(cells[0]);
        expect(cells[2]).toBe('0');
      }
      // 활성이 아닌 회원이 있으면 산정 제외 안내가 그 수를 보인다(요약의 「활성 회원 n명」 + 제외 n명 = 표 합계)
      const preview = await (await page.request.post(`${EC}/admin/member-grades/evaluate/preview`, { headers })).json();
      if (Number(preview?.data?.excluded ?? 0) > 0) {
        await expect(dialog.getByText(new RegExp(`활성이 아닌 회원 ${Number(preview.data.excluded).toLocaleString()}명`))).toBeVisible();
      }
      await dialog.getByRole('button', { name: '실행' }).click();
      await expect(dialog.getByText(/산정이 끝났습니다/)).toBeVisible({ timeout: 60_000 });
      await dialog.getByRole('button', { name: '닫기' }).last().click();

      // T3 회원 상세 등급 탭
      const member = await (await page.request.get(`${EC}/admin/member-grades/users/${memberGradeSeed.member.id}`, { headers })).json();
      expect(member?.data?.user_id).toBe(memberGradeSeed.member.id);
      const users = await (await page.request.get(`/api/admin/users?filters[0][field]=all&filters[0][operator]=like&filters[0][value]=e2e-1008-gold`, { headers })).json();
      const uuid = (users?.data?.data ?? []).find((u: any) => u.email === 'e2e-1008-gold@example.test')?.uuid;
      expect(uuid, '시드 회원 uuid').toBeTruthy();

      await page.goto(`/admin/users/${uuid}`);
      await page.getByRole('tab', { name: '회원 등급' }).click();
      await expect(page.getByText(`${MEMBER_GRADE_SEED_MARK} 골드`).first()).toBeVisible({ timeout: 20_000 });
      const period = page.getByText(/집계 기간/).first();
      await expect(period).toBeVisible();
      await expect(period).not.toContainText('{{');
    } finally {
      if (gradeId) {
        await page.request.delete(`${EC}/admin/member-grades/${gradeId}`, { headers });
      }
    }
  });
});
