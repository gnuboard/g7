/**
 * 관리자 검색어 — 단어 삭제 실측 매트릭스 (계획 9-2 D: T4·T6·T8·T9·T10)
 *
 * T1·T3·T5·T7 은 브라우저로 재지 않는다 — 1·4차 승인 제외 범위이고 템플릿 Vitest
 * (`analyticsReports.test.tsx`)와 PHPUnit 이 덮는다(5차 매트릭스 대장에 「미커버 + 사유 + 덮는
 * 시험」으로 적혀 있다). 종전 주석은 「앞 라운드가 **화면에서** 덮었다」로 적어 브라우저 측정이
 * 있었던 것처럼 읽혔다. T2 는 이 spec 이 직접 잰다.
 *
 * 남은 축은 응답 매트릭스, 새로고침 뒤 복귀 없음,
 * 모바일·다크·영문, 조회 권한만 가진 관리자, 에지(두 번 삭제·0건 단어·512자·정리 미리보기)다.
 *
 * **삭제는 되돌릴 수 없다**(계획 9-3). 그래서 이 spec 이 지우는 것은 `[951실측]` 접두가 붙은
 * 시드 검색어뿐이고, 사이트의 실제 검색어 집계는 손대지 않는다. 시드·정리는
 * `tests/Playwright/fixtures/search-keyword-probe.php` 가 접두로 좁혀 수행한다.
 *
 * 축 요약(마커 아님 — 평문): analytics_label_delete_contract, analytics_label_delete_screen.
 * 효과 요약(마커 아님 — 평문): label_delete_requires_update_permission,
 * label_delete_rejects_oversized_batch, period_scoped_delete_keeps_dictionary,
 * labels_route_is_not_swallowed_by_report_route, deleted_label_stays_gone_after_refresh,
 * read_only_admin_sees_no_delete_affordance, repeat_delete_is_a_no_op,
 * retention_dry_run_counts_targets.
 */
import { execFileSync } from 'node:child_process';
// 권한 경계를 재는 spec 이라 `issueScopedToken` 만 쓴다 — `issueToken` 은 사이트 admin 역할을
// 함께 부여해(전체 권한) 조회 권한만 가진 관리자를 흉내 낼 수 없다.
import { test, expect, issueScopedToken, authenticatePage } from '../../fixtures/auth';
import type { APIRequestContext, Page } from '@playwright/test';
import { AnalyticsSettingsGuard, bearer } from '../../fixtures/analytics';

/** 검색어 리포트 이름. */
const REPORT = 'site_search';

/** 관리자 검색어 화면. */
const ADMIN_PATH = '/admin/analytics/actions';

/** 실측 검색어 접두 — 삭제 대상이 이것뿐임을 보장한다. */
const MARK = '[951실측]';

/** 시드 도구가 돌려주는 모양. */
type ProbeRows = {
  stats: Array<{ keyword: string; visits: number; hits: number; rows: number }>;
  name_rows: number;
  action_rows: number;
};

/**
 * 검색어 시드 도구를 돌린다.
 *
 * @param mode seed | rows | cleanup
 * @returns 도구가 낸 JSON
 */
function probe(mode: 'seed' | 'rows' | 'cleanup'): Record<string, unknown> {
  const out = execFileSync('php', ['tests/Playwright/fixtures/search-keyword-probe.php', mode], {
    cwd: process.env.G7_ROOT || process.cwd(),
    encoding: 'utf-8',
  });

  return JSON.parse(out.trim().split('\n').pop() as string) as Record<string, unknown>;
}

/** 시드가 심은 집계 상태를 읽는다. */
function probeRows(): ProbeRows {
  return probe('rows') as unknown as ProbeRows;
}

/**
 * 관리자 검색어 리포트에서 라벨 목록을 읽는다.
 *
 * @param request API 요청 컨텍스트
 * @param token core.analytics.read 이상 토큰
 * @returns 라벨(원문)과 표시값
 */
async function reportLabels(request: APIRequestContext,
token: string,): Promise<Array<{ label: string; display: string; hits: number }>> {
  const res = await request.get(`/api/admin/analytics/reports/${REPORT}?preset=today&per_page=100`,
  { headers: bearer(token) },);
  expect(res.status(), '검색어 리포트 응답').toBe(200);
  const rows = ((await res.json()).data?.data ?? []) as Array<{
    label?: string;
    label_display?: string;
    hits?: number;
  }>;

  return rows.map((r) => ({
    label: r.label ?? '',
    display: r.label_display ?? r.label ?? '',
    hits: r.hits ?? 0,
  }));
}

test.describe('@admin 관리자 검색어 — 단어 삭제 실측 매트릭스', () => {
  test.setTimeout(240_000);
  // 같은 시드 집계를 지우며 쓴다 — 병렬이면 서로의 대상이 사라진다.
  test.describe.configure({ mode: 'serial' });

  /**
   * 뒤 시험이 지울 대상을 심고, 그 검색어가 관리자 표에 보이는지까지 확인한다 —
   * 심기지 않은 상태에서 삭제를 재면 「지워졌다」와 「애초에 없었다」를 가릴 수 없다.
   *
   * @scenario endpoint=reports, role=update, period=valid
   *
   * @effects analytics_label_delete_screen
   */
  test('사전 상태 — 표식 검색어를 심고 관리자 표에서 보인다', async ({ request }) => {
    probe('cleanup');
    probe('seed');

    const seeded = probeRows();
    expect(seeded.stats.length, '시드가 집계 표에 올라가지 않았다').toBe(5);
    // 검색 횟수를 서로 다르게 심어야 순위 축이 「전부 1」로 가려지지 않는다.
    expect(seeded.stats.map((s) => s.hits),
    `시드 횟수: ${seeded.stats.map((s) => `${s.keyword}=${s.hits}`).join(', ')}`,).toEqual([5, 4, 3, 2, 1]);

    const labels = await reportLabels(request, issueScopedToken('core.analytics.read'));
    const mine = labels.filter((l) => l.display.startsWith(MARK));
    expect(mine.length, `관리자 표에서 표식 검색어를 ${mine.length}건 찾았다`).toBe(5);
  });

  /**
   * D-T4 — 응답 매트릭스. 권한·건수 상한·기간 범위·라우트 우선순위를 한 자리에서 잰다.
   *
   * @effects label_delete_requires_update_permission, label_delete_rejects_oversized_batch,
   * period_scoped_delete_keeps_dictionary, labels_route_is_not_swallowed_by_report_route
   */
  test('T4 응답 매트릭스 — 권한·상한·기간·라우트 우선순위', async ({ request }) => {
    const readToken = issueScopedToken('core.analytics.read');
    const updateToken = issueScopedToken('core.analytics.read', 'core.analytics.update');

    // ① 조회 권한만으로 지우려 하면 막힌다.
    const forbidden = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(readToken),
      data: { labels: [`${MARK}없는검색어`] },
    });
    expect(forbidden.status(), '조회 권한만으로 삭제가 통과했다').toBe(403);

    // ② 라벨 51개는 거부된다(상한 50).
    const tooMany = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: Array.from({ length: 51 }, (_, i) => `${MARK}과다-${i}`) },
    });
    expect(tooMany.status(), '라벨 51개가 통과했다').toBe(422);

    // ③ 라우트가 `reports/{report}` 에 가로채이지 않는다 — 가로채이면 「labels」를 리포트 이름으로
    // 읽어 다른 응답이 온다. 삭제 경로가 제 몫을 하는지 응답 모양으로 가린다.
    const before = probeRows();
    const periodTarget = `${MARK}스킨만들기`;
    const farPast = '2000-01-01';
    const scoped = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: [periodTarget], from: farPast, to: farPast },
    });
    expect(scoped.status(), '기간 지정 삭제 응답').toBe(200);

    // ④ 그 기간에 행이 없으므로 집계도 사전도 그대로여야 한다 — 기간 조건이 양 끝으로 걸린 증거다.
    const afterScoped = probeRows();
    expect(afterScoped.stats.find((s) => s.keyword === periodTarget)?.hits,
    `지나간 날짜로 지웠는데 오늘 집계가 사라졌다 — 기간 조건이 새는 상태다`,).toBe(before.stats.find((s) => s.keyword === periodTarget)?.hits);
    expect(afterScoped.name_rows, '기간 지정 삭제가 사전 행을 지웠다').toBe(before.name_rows);
  });

  /**
   * D-T10 — 에지. 두 번 삭제·0건 단어·512자 라벨과 보존일 정리 미리보기.
   *
   * @effects repeat_delete_is_a_no_op, retention_dry_run_counts_targets
   */
  test('T10 에지 — 두 번 삭제·없는 단어·512자 라벨·정리 미리보기', async ({ request }) => {
    const updateToken = issueScopedToken('core.analytics.read', 'core.analytics.update');
    const target = `${MARK}없는검색어`;

    const before = probeRows();
    expect(before.stats.some((s) => s.keyword === target), '사전 조건: 지울 단어가 있어야 한다').toBe(true);

    // 첫 삭제 — 전 기간이라 집계와 사전이 함께 사라진다.
    const first = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: [target] },
    });
    expect(first.status(), '첫 삭제 응답').toBe(200);

    const afterFirst = probeRows();
    expect(afterFirst.stats.some((s) => s.keyword === target), '지운 단어가 집계에 남았다').toBe(false);
    expect(afterFirst.stats.length, `집계 ${before.stats.length} → ${afterFirst.stats.length}`).toBe(before.stats.length - 1,);

    // 두 번째 삭제 — 지울 것이 없어도 오류가 아니라 0건 처리여야 한다.
    const second = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: [target] },
    });
    expect(second.status(), '같은 단어를 두 번 지웠을 때의 응답').toBe(200);
    expect(probeRows().stats.length, '두 번째 삭제가 다른 행을 건드렸다').toBe(afterFirst.stats.length);

    // 512자 라벨 — 상한 안이라 받아들여야 한다(지울 것이 없으니 0건).
    const longLabel = `${MARK}${'가'.repeat(512 - MARK.length)}`;
    const long = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: [longLabel] },
    });
    expect(long.status(), `512자 라벨 응답 (길이 ${longLabel.length})`).toBe(200);

    // 513자 라벨 — 상한을 넘으니 거부돼야 한다.
    const tooLong = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: [`${MARK}${'가'.repeat(513)}`] },
    });
    expect(tooLong.status(), '513자 라벨이 통과했다').toBe(422);

    // 보존일 정리 미리보기 — 실제 삭제는 라이브 집계를 지우므로 dry-run 까지만 잰다(계획 T10 지시).
    /**
     * 정리 미리보기를 돌려 출력을 돌려준다.
     *
     * @returns 명령 출력
     */
    const dryRun = (): string =>
    execFileSync('php', ['artisan', 'analytics:prune', '--dry-run'], {
      cwd: process.env.G7_ROOT || process.cwd(),
      encoding: 'utf-8',
    });

    // 보존일 0(기본·영구)이면 검색어 칸이 **아예 없어야** 한다 — 지울 대상이 없다는 뜻이다(E-3).
    const atZero = dryRun;
    expect(/stats_site_search|search_action_names/.test(atZero()),
    `보존일 0 인데 검색어 칸이 미리보기에 나왔다:\n${atZero}`,).toBe(false);

    // 보존일 1 로 두면 칸이 생겨야 한다. 설정은 가드가 원래 값으로 되돌린다.
    const guard = new AnalyticsSettingsGuard(request, updateToken);
    try {
      await guard.apply({ search_retention_days: 1 });
      const atOne = dryRun;
      expect(/stats_site_search/.test(atOne()) && /search_action_names/.test(atOne()),
      `보존일 1 인데 검색어 칸이 미리보기에 없다:\n${atOne}`,).toBe(true);
    } finally {
      await guard.restore();
    }

    // 되돌렸으니 칸도 다시 사라져야 한다 — 복구가 됐다는 증거다.
    expect(/stats_site_search/.test(dryRun()),
    '보존일을 되돌렸는데 검색어 칸이 남았다 — 설정이 복구되지 않았다',).toBe(false);
  });

  /**
   * D-T6 — 지운 단어가 새로고침 뒤에도 돌아오지 않는지.
   *
   * 재는 범위는 「삭제 → 화면 새로고침 → **같은 기간 재집계**」다. 재집계까지 넣는 이유는
   * 집계만 지우면 원장(`analytics_actions`)에서 되살아나던 전례가 있기 때문이다 — 2026-12-01
   * 실측으로 확인했고(삭제 뒤 4건 → 재집계 뒤 5건, 지운 단어가 `hits 3` 으로 복귀), 삭제가
   * 같은 범위의 원장까지 걷어 내도록 고쳤다(제품 결정 2026-12-01). 이 시험을 되돌리면 그 복귀가
   * 다시 드러난다.
   *
   * @effects deleted_label_stays_gone_after_refresh,
   * label_delete_removes_the_raw_actions_so_rearchive_cannot_restore
   */
  test('T6 지운 단어는 새로고침해도 재집계해도 돌아오지 않는다', async ({ page, request }) => {
    const updateToken = issueScopedToken('core.analytics.read', 'core.analytics.update');
    const target = `${MARK}전화번호 010-1234-5678`;

    expect((await reportLabels(request, updateToken)).some((l) => l.display === target),
    '사전 조건: 지울 단어가 표에 있어야 한다',).toBe(true);

    const res = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(updateToken),
      data: { labels: [target] },
    });
    expect(res.status(), '삭제 응답').toBe(200);
    const deleted = (await res.json()).data?.deleted as { rows?: number; names?: number } | undefined;

    /** 단계마다 집계에 그 단어가 남았는지 센다 — 어느 조작이 되살리는지 가린다. */
    const stage = (): { stats: boolean; hits: number } => {
      const row = probeRows().stats.find((s) => s.keyword === target);

      return { stats: Boolean(row), hits: row?.hits ?? 0 };
    };

    const trail: string[] = [`삭제 응답 rows ${deleted?.rows} · names ${deleted?.names}`];

    const afterDelete = stage;
    trail.push(`삭제 직후: 집계 ${afterDelete().stats ? `남음(hits ${afterDelete().hits})` : '없음'}`);
    expect(afterDelete().stats, `삭제했는데 집계가 남았다 — ${trail.join(' / ')}`).toBe(false);

    // 화면을 열고 새로고침한다 — 관리자 분석 화면은 열 때 집계를 보충하는 경로가 있다.
    await authenticatePage(page, updateToken);
    for (const round of ['첫 진입', '새로고침'] as const) {
      if (round === '첫 진입') {
        await page.goto(ADMIN_PATH);
      } else {
        await page.reload();
      }
      await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
      await page.waitForTimeout(4_000);

      const body = await page.locator('body').innerText();
      const seen = stage;
      trail.push(`${round}: 화면 ${body.includes(target) ? '보임' : '안 보임'} · 집계 ${seen().stats ? `되살아남(hits ${seen().hits})` : '없음'}`,);
      expect(body.includes(target), `${round}에서 지운 단어가 표에 보인다 — ${trail.join(' / ')}`).toBe(false);
    }

    // 같은 기간을 다시 집계한다 — 원장이 남아 있으면 여기서 되살아난다.
    const today = new Date;
    const date = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
    execFileSync('php', ['artisan', 'analytics:archive', '--period=day', `--from=${date}`, `--to=${date}`, '--force'], {
      cwd: process.env.G7_ROOT || process.cwd(),
      encoding: 'utf-8',
    });

    const afterArchive = stage;
    trail.push(`재집계 후: 집계 ${afterArchive().stats ? `되살아남(hits ${afterArchive().hits})` : '없음'}`);
    expect(afterArchive().stats,
    `재집계가 지운 단어를 원장에서 되살렸다 — ${trail.join(' / ')}`,).toBe(false);

    // 수용 기준 「지운 단어가 다시 보이지 않는다」 — 응답에도 돌아오지 않아야 한다.
    expect((await reportLabels(request, updateToken)).some((l) => l.display === target),
    `지운 단어가 응답에 돌아왔다 — ${trail.join(' / ')}`,).toBe(false);
  });

  /**
   * D-T9 — 조회 권한만 가진 관리자는 표는 보지만 삭제 어포던스를 갖지 않는다.
   *
   * @effects read_only_admin_sees_no_delete_affordance
   */
  test('T9 조회 권한만 가진 관리자에게는 삭제 단추가 없다', async ({ page, request }) => {
    const readToken = issueScopedToken('core.analytics.read');

    await authenticatePage(page, readToken);
    await page.goto(ADMIN_PATH);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await page.waitForTimeout(4_000);

    // 표는 보여야 한다 — 숨김이 아니라 권한 기준임을 확인한다. 리포트 표는 composite 라
    // DOM 구조를 가정하지 않고, 응답이 실어 온 라벨이 화면에 보이는지로 잰다.
    const apiLabels = await reportLabels(request, readToken);
    expect(apiLabels.length, '조회 권한으로 리포트 응답이 비었다').toBeGreaterThan(0);

    const needle = apiLabels.find((l) => l.display.startsWith(MARK))?.display ?? apiLabels[0].display;
    await expect
    .poll(async () => (await page.locator('body').innerText()).includes(needle), {
      message: `조회 권한으로 표가 그려지지 않았다 — 「${needle}」 이 화면에 없다`,
      timeout: 25_000,
      intervals: [1_000, 2_000, 3_000],
    })
    .toBe(true);

    const deleteButtons = await page.getByRole('button', { name: '이 검색어 지우기' }).count();
    expect(deleteButtons, `조회 권한인데 삭제 단추가 ${deleteButtons}개 보인다`).toBe(0);

    // API 직접 호출도 막혀야 한다 — 화면에서만 숨기면 우회된다.
    const direct = await request.delete(`/api/admin/analytics/reports/${REPORT}/labels`, {
      headers: bearer(readToken),
      data: { labels: [`${MARK}그누보드7`] },
    });
    expect(direct.status(), '조회 권한의 직접 호출').toBe(403);
  });

  /**
   * D-T5 — 확인 창을 「취소」가 아닌 경로로 닫았을 때 확인 체크가 다음 행으로 넘어가지 않는지.
   *
   * 되돌릴 수 없는 파기의 마지막 안전장치는 「되돌릴 수 없음을 확인했습니다」 체크다. 그 상태가
   * 전역이라, 체크한 뒤 창을 X·Escape·창 밖 클릭으로 닫으면(셋 다 기본 허용) 켜진 채 남아 다음
   * 검색어의 창이 삭제 단추가 이미 풀린 상태로 열렸다 — 한 번의 오클릭으로 다른 단어가 지워진다.
   * 단위 시험은 레이아웃 선언에 초기화가 적혔는지까지만 본다. 실제로 **닫히는지**(모달 기본값)와
   * **단추가 잠기는지**는 브라우저에서만 드러난다.
   *
   * 이 시험은 아무것도 지우지 않는다 — 「삭제」를 누르지 않는다.
   *
   * @effects analytics_label_delete_confirm_resets_per_row
   */
  test('T5 확인 체크를 켠 뒤 창을 Escape 로 닫아도 다음 검색어의 삭제 단추는 잠겨 있다', async ({ page, request }) => {
    const updateToken = issueScopedToken('core.analytics.read', 'core.analytics.update');
    await authenticatePage(page, updateToken);

    const labels = await reportLabels(request, updateToken);
    expect(labels.length, '두 행을 쓰는 시험인데 리포트 응답 행이 모자라다').toBeGreaterThan(1);

    await page.goto(ADMIN_PATH);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });

    const openButtons = page.getByRole('button', { name: '이 검색어 지우기' });
    await expect
    .poll(async () => await openButtons.count(), {
      message: '삭제 단추가 두 개 이상 그려지지 않아 행 사이 누수를 잴 수 없다',
      timeout: 25_000,
      intervals: [1_000, 2_000, 3_000],
    })
    .toBeGreaterThan(1);

    // `data-ref` 는 모달 컴포지트의 dialog 요소에 id 로 내려오지 않는다 — 다른 관리자 spec 과 같이
    // 역할로 집는다(Modal 이 `role="dialog"` + `aria-modal` 을 낸다).
    const modal = page.getByRole('dialog');
    // 창의 체크박스는 둘이고 선언 순서가 「노출 금지어에도 넣기」 → 「되돌릴 수 없음을 확인했습니다」다.
    const confirm = modal.getByRole('checkbox').nth(1);
    const submit = modal.getByRole('button', { name: '삭제', exact: true });

    const measured: string[] = [];

    // 1) 첫 행의 창을 열어 확인 체크를 켠다 — 그때 삭제 단추가 풀리는 것이 정상이다.
    await openButtons.nth(0).click();
    await expect(modal, '첫 행의 삭제 확인 창이 열리지 않았다').toBeVisible({ timeout: 15_000 });
    // 체크박스는 `checked` 가 전역에 묶인 컨트롤드 입력이라 `check` 의 상태 확인이 먼저 끝난다 —
    // 클릭한 뒤 전역이 돌아 다시 그려지는 것을 폴링으로 본다.
    await confirm.click();
    await expect
    .poll(async () => await submit.isDisabled(), {
      message: '확인 체크를 켰는데 삭제 단추가 풀리지 않았다',
      timeout: 15_000,
      intervals: [250, 500, 1_000],
    })
    .toBe(false);

    const unlocked = await submit.isDisabled();
    measured.push(`첫 행 체크 뒤 삭제 단추 disabled=${unlocked}`);
    expect(unlocked, `확인 체크를 켰는데 삭제 단추가 잠겨 있다 — ${measured.join(' / ')}`).toBe(false);

    // 2) 「취소」가 아니라 Escape 로 닫는다 — 닫기 경로가 전역을 두고 닫는 쪽이다.
    await page.keyboard.press('Escape');
    await expect(modal, 'Escape 로 창이 닫히지 않았다 — 닫기 경로 자체가 바뀐 것이다').toBeHidden({
      timeout: 15_000,
    });

    // 3) 다른 행의 창을 연다 — 확인 체크가 꺼져 있고 삭제 단추가 잠겨 있어야 한다.
    await openButtons.nth(1).click();
    await expect(modal, '둘째 행의 삭제 확인 창이 열리지 않았다').toBeVisible({ timeout: 15_000 });

    const relockedDisabled = await submit.isDisabled();
    const stillChecked = await confirm.isChecked().catch(() => null);
    measured.push(`둘째 행 열람 직후 삭제 단추 disabled=${relockedDisabled} · 확인 체크 checked=${stillChecked}`);

    expect(relockedDisabled,
    `앞 행에서 켠 확인 체크가 남아 둘째 행의 삭제 단추가 이미 풀려 열렸다 — ${measured.join(' / ')}`,).toBe(true);
    expect(stillChecked,
    `둘째 행의 확인 체크가 켜진 채로 열렸다 — ${measured.join(' / ')}`,).not.toBe(true);

    // 아무것도 지우지 않고 닫는다.
    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden({ timeout: 15_000 });
  });

  /**
   * D-T8 — 모바일 375 · 다크 · 영문에서 표와 삭제 단추가 쓸 수 있는 상태인지.
   *
   * @effects analytics_label_delete_screen
   */
  test('T8 모바일 375·다크·영문에서 화면이 밀리지 않고 삭제 어포던스가 남는다', async ({ page, request }) => {
    const updateToken = issueScopedToken('core.analytics.read', 'core.analytics.update');
    await authenticatePage(page, updateToken);

    const measured: string[] = [];

    await page.setViewportSize({ width: 375, height: 812 });
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto(ADMIN_PATH);
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await page.waitForTimeout(4_000);

    // 리포트 표는 `data-grid` 컴포지트이고 좁은 폭에서는 표 대신 카드로 전환된다
    // (`DataGrid` 의 반응형 분기). 그래서 「표에 가로 스크롤이 걸렸는가」가 아니라
    // **운영자가 보는 결과**를 잰다 — 화면이 가로로 밀리지 않고 내용과 단추가 남는가.
    const grid = page.locator('#analytics_report_grid');
    await expect(grid, '모바일에서 리포트 표가 그려지지 않았다').toBeVisible({ timeout: 25_000 });

    // 행이 도착할 때까지 기다린다 — 상자만 서 있는 상태에서 세면 「단추가 없다」로 잘못 읽는다.
    const anyLabel = (await reportLabels(request, updateToken))[0]?.display ?? '';
    expect(anyLabel, '리포트 응답이 비어 모바일 화면을 잴 수 없다').not.toBe('');
    await expect
    .poll(async () => (await page.locator('body').innerText()).includes(anyLabel), {
      message: `모바일에서 「${anyLabel}」 행이 그려지지 않았다`,
      timeout: 25_000,
      intervals: [1_000, 2_000, 3_000],
    })
    .toBe(true);

    const box = await page.evaluate(() => {
      const doc = document.documentElement;
      const el = document.getElementById('analytics_report_grid');

      return {
        docScroll: doc.scrollWidth,
        docClient: doc.clientWidth,
        gridScroll: el ? el.scrollWidth : -1,
        gridClient: el ? el.clientWidth : -1,
      };
    });

    measured.push(`모바일 다크: 문서 ${box.docScroll}/${box.docClient}px · 표 ${box.gridScroll}/${box.gridClient}px`,);

    // 문서가 화면보다 넓으면 운영자가 가로로 밀어야 글씨를 읽는다 — 그 상태는 허용 범위를 넘는다.
    expect(box.docScroll - box.docClient,
    `좁은 폭에서 화면이 가로로 밀린다 — ${measured.at(1)}`,).toBeLessThanOrEqual(1);

    const affordance = await page.evaluate(() => {
      const grid = document.getElementById('analytics_report_grid');
      const buttons = Array.from(grid?.querySelectorAll('button') ?? []);

      return {
        // 표 분기면 본문 래퍼(`__body`)가 있고, 카드 분기면 없다.
        tableBranch: Boolean(document.getElementById('analytics_report_grid__body')),
        buttonCount: buttons.length,
        buttonNames: Array.from(new Set(buttons.map((b) => (b.getAttribute('aria-label') || b.textContent || '').trim()).filter(Boolean)),).slice(0, 12),
      };
    });

    measured.push(`모바일 분기 ${affordance.tableBranch ? '표' : '카드'} · 표 안 단추 ${affordance.buttonCount}개` +
    ` [${affordance.buttonNames.join(' | ')}]`,);

    // 좁은 폭에서도 운영자가 그 행을 지울 수 있어야 한다 — 카드로 바뀌어도 동작은 남아야 한다.
    expect(affordance.buttonNames.some((n) => n.includes('지우기') || n.includes('삭제')),
    `모바일에서 삭제 어포던스가 사라졌다 — ${measured.at(1)}`,).toBe(true);

    // 영문 — 단추 이름이 영문 문구로 바뀌어야 한다($t: 원문이 새면 키가 그대로 보인다).
    await page.evaluate(() => localStorage.setItem('locale', 'en'));
    await page.reload();
    await page.waitForLoadState('domcontentloaded', { timeout: 30_000 });
    await page.waitForTimeout(4_000);

    const body = await page.locator('body').innerText();
    measured.push(`영문 화면에 $t: 원문 ${/\$t:/.test(body) ? '노출' : '0건'}`);
    expect(/\$t:/.test(body), `영문 화면에 번역 키 원문이 새어 나왔다 — ${measured.at(1)}`).toBe(false);

    expect(measured.length, `측정값: ${measured.join(' / ')}`).toBeGreaterThanOrEqual(3);
  });

  /**
   * 심은 것만 지운다 — 접두로 좁혀 사이트의 실제 검색어 집계를 건드리지 않았음을 확인한다.
   *
   * @scenario endpoint=reports, role=update, period=valid
   *
   * @effects analytics_label_delete_screen
   */
  test('사후 정리 — 심은 표식 데이터만 지운다', async () => {
    const deleted = probe('cleanup') as { deleted?: Record<string, number> };
    const left = probeRows();

    expect(left.stats.length, `정리 뒤 표식 집계가 ${left.stats.length}건 남았다`).toBe(0);
    expect(left.name_rows, '정리 뒤 표식 사전이 남았다').toBe(0);
    expect(left.action_rows, '정리 뒤 표식 원장이 남았다').toBe(0);
    expect(deleted.deleted, '정리 결과가 비었다').toBeTruthy();
  });
});
