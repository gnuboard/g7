/**
 * 광고 메일 수신거부 확인 화면 — 메일 본문 링크를 열고 [수신거부] 로 철회하기 (마케팅 플러그인 1.1.6 · 기본 템플릿 1.4.2)
 *
 * 흐름:
 *  1) 서명된 확인 화면 주소(G7_E2E_UNSUBSCRIBE_URL)를 연다 — 확인 카드와 활성 [수신거부] 버튼이 보이고, 여는 것만으로는 수신거부 POST 가 0 건이다.
 *  2) [수신거부] 를 누르면 POST 1 건이 200 이고 화면이 done(「수신거부되었습니다.」 + [마이페이지로]) 이 된다.
 *  3) 새로고침 뒤 다시 누르면 already(「이미 수신거부된 상태입니다.」) 다.
 *  4) 서명 1글자를 바꾼 주소로 누르면 403 이고 화면이 invalid(「유효하지 않거나 만료된 링크입니다.」 + [홈으로]) 다.
 *  5) 모바일 390 에서 버튼이 카드 안쪽 폭을 다 쓰고(±1px) 가로로 넘치지 않는다.
 *
 * 서명은 서버 앱 키로 만들어 spec 안에서 만들 수 없다. 주소는 환경변수로 받는다 — 광고 쿠폰 메일 원문(storage/logs/laravel.log)의
 * 본문 수신거부 링크, 또는 `UnsubscribeService::urlsFor($user)['page']`. 주소의 회원은 **이메일 수신에 동의한 상태**여야 2) 가 done 이 된다
 * (이미 거부한 회원이면 2) 가 already 로 실패 메시지에 남는다). 주소가 없으면 사유를 남기고 건너뛴다.
 *
 * 개발 DB 에 쓰는 spec 이다(그 회원의 이메일 수신 동의 1건 철회 + 이력 1행). 되돌리기는 회원이 마이페이지에서 다시 동의한다.
 * 수신거부 API 는 IP 단위 1분 30회라 연달아 여러 번 돌리면 429 로 막힐 수 있다.
 *
 * 시나리오 원장: tests/scenarios/unsubscribe-e2e.yaml
 */
import { test, expect, type Page } from '@playwright/test';

/** 서명된 확인 화면 주소 (절대 주소 또는 `/unsubscribe?…` 경로) */
const UNSUBSCRIBE_URL = process.env.G7_E2E_UNSUBSCRIBE_URL ?? '';
/** 수신거부 API */
const UNSUBSCRIBE_API = /\/api\/plugins\/sirsoft-marketing\/unsubscribe(\?|$)/;
/** done 문구(ko, en) */
const DONE_TEXT = /수신거부되었습니다|You have been unsubscribed/;
/** already 문구(ko, en) */
const ALREADY_TEXT = /이미 수신거부된 상태입니다|You are already unsubscribed/;
/** invalid 문구(ko, en) */
const INVALID_TEXT = /유효하지 않거나 만료된 링크입니다|This link is invalid or has expired/;

/**
 * 엔진 부팅(SPA)을 기다립니다.
 *
 * @param page Playwright 페이지
 */
async function waitForSpa(page: Page): Promise<void> {
  await page.waitForFunction(() => typeof (window as any).G7Core?.dispatch === 'function', null, { timeout: 30_000 });
}

/**
 * 서명의 마지막 글자 하나를 바꾼 주소를 만듭니다.
 *
 * @param url 서명된 주소
 * @returns 변조한 주소
 */
function tamperSignature(url: string): string {
  const parsed = new URL(url, 'http://placeholder.invalid');
  const sig = parsed.searchParams.get('sig') ?? '';
  const last = sig.slice(-1);
  parsed.searchParams.set('sig', sig.slice(0, -1) + (last === '0' ? '1' : '0'));

  return /^https?:\/\//i.test(url) ? parsed.toString() : `${parsed.pathname}${parsed.search}`;
}

/**
 * 수신거부 API 로 나가는 POST 를 셉니다.
 *
 * @param page Playwright 페이지
 * @returns 지금까지의 POST 건수를 돌려주는 함수
 */
function countUnsubscribePosts(page: Page): () => number {
  let count = 0;
  page.on('request', (req) => {
    if (req.method() === 'POST' && UNSUBSCRIBE_API.test(req.url())) count++;
  });

  return () => count;
}

test.describe('광고 메일 수신거부 확인 화면', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(120_000);

  test.beforeEach(() => {
    test.skip(
      UNSUBSCRIBE_URL === '',
      'G7_E2E_UNSUBSCRIBE_URL 이 없다 — 서명은 서버 앱 키로 만들어 spec 안에서 만들 수 없다. 광고 쿠폰 메일 원문의 본문 수신거부 링크(이메일 수신에 동의한 회원)를 넣고 다시 실행한다.',
    );
  });

  // @scenario case=confirm_then_done
  // @effects unsubscribe_e2e_open_then_done
  test('주소를 열면 확인 카드만 보이고, [수신거부] 를 누르면 done 이다', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    const posts = countUnsubscribePosts(page);

    await page.goto(UNSUBSCRIBE_URL);
    await waitForSpa(page);

    await expect(page.getByTestId('unsubscribe-card')).toBeVisible();
    await expect(page.getByTestId('unsubscribe-state-confirm')).toBeVisible();
    const submit = page.getByTestId('unsubscribe-submit');
    await expect(submit).toBeEnabled();
    expect(posts(), '여는 것만으로는 철회 요청이 나가면 안 된다').toBe(0);

    const [response] = await Promise.all([
      page.waitForResponse((res) => res.request().method() === 'POST' && UNSUBSCRIBE_API.test(res.url())),
      submit.click(),
    ]);
    const body = await response.json();
    expect(response.status(), JSON.stringify(body)).toBe(200);
    expect(body?.data?.already, '주소의 회원이 이미 거부한 상태다 — 이메일 수신에 동의한 회원의 주소로 다시 실행한다').toBe(false);

    await expect(page.getByTestId('unsubscribe-state-done')).toBeVisible();
    await expect(page.getByTestId('unsubscribe-state-done')).toContainText(DONE_TEXT);
    await expect(page.getByTestId('unsubscribe-mypage-link')).toHaveAttribute('href', /\/mypage\/profile\/edit$/);
    expect(posts()).toBe(1);
  });

  // @scenario case=reload_already
  // @effects unsubscribe_e2e_repeat_already
  test('새로고침 뒤 다시 누르면 already 다', async ({ page }) => {
    await page.goto(UNSUBSCRIBE_URL);
    await waitForSpa(page);
    await page.reload();
    await waitForSpa(page);

    await expect(page.getByTestId('unsubscribe-state-confirm')).toBeVisible();
    const [response] = await Promise.all([
      page.waitForResponse((res) => res.request().method() === 'POST' && UNSUBSCRIBE_API.test(res.url())),
      page.getByTestId('unsubscribe-submit').click(),
    ]);
    expect(response.status()).toBe(200);
    expect((await response.json())?.data?.already).toBe(true);

    await expect(page.getByTestId('unsubscribe-state-already')).toBeVisible();
    await expect(page.getByTestId('unsubscribe-state-already')).toContainText(ALREADY_TEXT);
  });

  // @scenario case=tampered_invalid
  // @effects unsubscribe_e2e_tampered_invalid
  test('서명 1글자를 바꾼 주소는 403 이고 invalid 다', async ({ page }) => {
    await page.goto(tamperSignature(UNSUBSCRIBE_URL));
    await waitForSpa(page);

    await expect(page.getByTestId('unsubscribe-state-confirm')).toBeVisible();
    const [response] = await Promise.all([
      page.waitForResponse((res) => res.request().method() === 'POST' && UNSUBSCRIBE_API.test(res.url())),
      page.getByTestId('unsubscribe-submit').click(),
    ]);
    expect(response.status()).toBe(403);

    await expect(page.getByTestId('unsubscribe-state-invalid')).toBeVisible();
    await expect(page.getByTestId('unsubscribe-state-invalid')).toContainText(INVALID_TEXT);
    await expect(page.getByTestId('unsubscribe-home-link')).toHaveAttribute('href', /\/$/);
  });

  // @scenario case=mobile_full_width
  // @effects unsubscribe_e2e_mobile_full_width
  test('모바일 390 에서 버튼이 카드 안쪽 폭을 다 쓰고 가로로 넘치지 않는다', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(UNSUBSCRIBE_URL);
    await waitForSpa(page);
    await expect(page.getByTestId('unsubscribe-submit')).toBeVisible();

    const measured = await page.evaluate(() => {
      const button = document.querySelector('[data-testid="unsubscribe-submit"]') as HTMLElement;
      const box = button.parentElement as HTMLElement;
      const style = getComputedStyle(box);
      const inner = box.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);

      return {
        button: button.getBoundingClientRect().width,
        inner,
        scrollWidth: document.documentElement.scrollWidth,
        innerWidth: window.innerWidth,
      };
    });

    expect(Math.abs(measured.button - measured.inner), JSON.stringify(measured)).toBeLessThanOrEqual(1);
    expect(measured.scrollWidth, JSON.stringify(measured)).toBeLessThanOrEqual(measured.innerWidth);
  });
});
