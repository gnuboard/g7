/**
 * 게시판 수정 화면의 「피드 주소」 — 읽기 전용과 [복사] 단추.
 *
 * 결함 A: 칸을 소문자 `readonly` 로 적었다. 구운 계약에는 `"readonly": true` 가 실렸지만 React 가
 *   모르는 DOM 속성이라 버려져 **브라우저에서 입력이 됐다**. 주소는 슬러그에서 만들어지는 값이라
 *   저장되지는 않지만, 고쳐 쓴 주소를 복사해 리더에 등록하면 404 를 받는다.
 * 결함 B: 복사 단추가 없어 긴 주소를 끝까지 끌어 선택해야 했다.
 *
 * 단위/정적:
 *   - `resources/js/__tests__/layouts/admin-board-rss-url-copy.test.ts` 가 구운 계약(readOnly 철자·
 *     단추 배선·성공/실패 분기)을 고정하고,
 *   - `resources/js/__tests__/handlers/copyToClipboard.test.ts` 가 핸들러 3경로를 고정한다.
 *   이 spec 은 브라우저 수준 — **철자가 실제 DOM 속성으로 내려가는지**와 **단추를 눌러 클립보드로
 *   값이 가는지**를 담당한다. 정확히 그 둘이 계약만 봐서는 드러나지 않았던 자리다.
 *
 * 클립보드 되읽기(`readText`)는 쓰지 않는다 — 권한 대화상자가 떠 실행이 멈춘다. 대신 `writeText` 를
 * 가로채 무엇이 실려 가는지 보고, 성공 안내가 뜨는지로 Promise 가 resolve 됐음을 함께 확인한다.
 *
 * 시드 의존: 샘플 시드의 Q&A 게시판(`qna`) — RSS 를 켜고 되돌린다.
 *
 * @scenario admin-board-rss-url-copy
 * 효과 요약(마커 아님 — 평문): rss_url_copy_puts_feed_address_on_clipboard_in_browser
 */
import { test, expect, authenticatePage } from '../../fixtures/board-auth';

const SLUG = 'qna';

// @scenario context=secure
// @effects rss_url_copy_puts_feed_address_on_clipboard_in_browser
test('#950 - 피드 주소 칸은 읽기 전용이고 [복사] 단추가 그 값을 클립보드에 넣는다', async ({ page, boardManageToken }) => {
    await authenticatePage(page, boardManageToken);

    await page.goto(`/admin/boards/${SLUG}/edit`);

    const input = page.locator('#rss_url_input');
    await expect(input, 'RSS 가 꺼져 있으면 칸이 없다 — 시드에서 qna 의 use_rss 가 켜져 있어야 한다')
        .toBeAttached({ timeout: 20_000 });

    // ── 결함 A: 철자가 실제 DOM 속성으로 내려갔는가
    await expect(input).toHaveJSProperty('readOnly', true);
    // `disabled` 가 아니라 `readOnly` 인 이유 — 끌어 선택해 복사하는 길을 남긴다.
    await expect(input).toBeEnabled();
    // 저장 요청에 실리지 않는다 — 주소는 슬러그에서 만들어지는 값이다.
    await expect(input).not.toHaveAttribute('name', /./);

    const address = await input.inputValue();
    expect(address, '피드 주소가 비어 있다').toMatch(/\/modules\/sirsoft-board\/rss\/qna\.xml$/);

    // 사용자 키 입력으로 값이 바뀌지 않는다.
    // 화면 가운데로 올린 뒤 누른다 — 기본 스크롤은 칸을 창 바닥에 붙이는데, 그 자리는 저장 단추가
    // 있는 고정 푸터가 덮는다(클릭이 푸터로 간다).
    await input.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await input.click();
    await page.keyboard.press('X');
    expect(await input.inputValue()).toBe(address);

    // ── 결함 B: 단추가 그 값을 클립보드로 보내는가
    await page.evaluate(() => {
        (window as unknown as { __copied: string[] }).__copied = [];
        navigator.clipboard.writeText = (text: string) => {
            (window as unknown as { __copied: string[] }).__copied.push(text);
            return Promise.resolve();
        };
    });

    const copyButton = page.locator('#rss_url_copy_button');
    await expect(copyButton).toBeVisible();
    await copyButton.click();

    await expect(page.getByText('피드 주소를 복사했습니다.')).toBeVisible({ timeout: 10_000 });
    expect(await page.evaluate(() => (window as unknown as { __copied: string[] }).__copied))
        .toEqual([address]);
});

// @scenario context=blocked
// @effects rss_url_copy_puts_feed_address_on_clipboard_in_browser
test('#950 - 복사하지 못하면 성공이 아니라 실패를 알린다', async ({ page, boardManageToken }) => {
    await authenticatePage(page, boardManageToken);

    await page.goto(`/admin/boards/${SLUG}/edit`);
    await expect(page.locator('#rss_url_input')).toBeAttached({ timeout: 20_000 });

    // 클립보드 API 거부 + 폴백 차단 — 사내망 http 에서 둘 다 막히는 상황.
    await page.evaluate(() => {
        navigator.clipboard.writeText = () => Promise.reject(new Error('denied'));
        document.execCommand = () => false;
    });

    await page.locator('#rss_url_copy_button').click();

    await expect(page.getByText('복사하지 못했습니다. 칸의 글을 끌어 선택해 복사하세요.'))
        .toBeVisible({ timeout: 10_000 });
    // 늘 성공 안내를 띄우면 운영자가 빈 클립보드를 붙여넣는다.
    await expect(page.getByText('피드 주소를 복사했습니다.')).toHaveCount(0);
    // 폴백이 만든 textarea 는 남기지 않는다.
    expect(await page.locator('textarea[readonly]').count()).toBe(0);
});
