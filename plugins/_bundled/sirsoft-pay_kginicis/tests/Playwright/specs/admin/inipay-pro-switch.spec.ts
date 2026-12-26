/**
 * E2E: 관리자 「INIpay PRO 결제창 사용」 설정 — 저장 유지와 client-config 연동
 *
 * @scenario-manifest tests/scenarios/admin-inipay-pro-switch.yaml
 *
 * 배경: 1.4.0 에서 PRO 결제창 전환을 해시키 유무가 아니라 운영자 설정으로 바꿨다. 설정 행은
 * `.g7.html` 레이아웃의 Toggle 이 폼 자동바인딩으로 `use_inipay_pro` 에 묶이는데, 이름이 어긋나거나
 * 스키마에서 빠지면 단위 시험은 녹색이어도 저장값이 사라지거나 결제 화면에 반영되지 않는다.
 * 그래서 "누르고 저장하면 새로고침 뒤에도 남고, 결제 화면이 받는 pro_enabled 가 따라 바뀌는가"
 * 를 브라우저로 고정한다. 결제창 자체(KG 이니시스가 그리는 화면)는 자동화 대상이 아니다.
 *
 * 상점 설정을 바꾸는 시험이므로 마지막 시험이 처음 값으로 되돌린다. 관리자 화면 저장은 비어 있던
 * 칸을 null 로 저장하는 공통 동작이 있어, 공유 서버에서 돌릴 때는 설정 파일을 미리 백업한다.
 */
import { test, expect, type Page } from '@playwright/test';
import { issueToken, authenticatePage } from '../../../../../../../tests/Playwright/fixtures/auth';

const SETTINGS_PATH = '/admin/plugins/sirsoft-pay_kginicis/settings';
const CLIENT_CONFIG_PATH = '/api/modules/sirsoft-ecommerce/payments/client-config/kginicis';

/** 설정 화면 진입 후 저장값이 폼에 시드되어 토글 상태가 멈출 때까지 기다린 뒤 그 값을 돌려준다. */
async function openSettings(page: Page): Promise<boolean> {
    await page.goto(SETTINGS_PATH);
    expect(page.url()).not.toMatch(/\/admin\/login/);
    const toggle = page.locator('input[type=checkbox][name="use_inipay_pro"]');
    await expect(toggle).toBeAttached({ timeout: 20_000 });
    await expect(page.getByText('INIpay PRO 결제창 사용', { exact: true })).toBeVisible();
    // 토글은 저장값 시드 전에 먼저 붙는다 — 두 번 읽어 같은 값이 될 때까지 기다린다.
    await expect
        .poll(
            async () => {
                const first = await toggle.isChecked();
                await page.waitForTimeout(400);

                return first === (await toggle.isChecked());
            },
            { message: '토글 상태가 계속 흔들린다', timeout: 15_000 },
        )
        .toBe(true);

    return toggle.isChecked();
}

/** 토글을 원하는 값으로 맞추고 저장한다. */
async function saveSwitch(page: Page, want: boolean): Promise<void> {
    const toggle = page.locator('input[type=checkbox][name="use_inipay_pro"]');
    if ((await toggle.isChecked()) !== want) {
        // Toggle 컴포넌트는 input 을 시각적으로 감추고 형제 트랙을 노출하므로 force 클릭이 필요하다.
        await toggle.click({ force: true });
    }
    await expect(toggle).toBeChecked({ checked: want });
    const saved = page.waitForResponse(
        (r) => r.request().method() === 'PUT' && r.url().includes('/admin/plugins/sirsoft-pay_kginicis/settings'),
    );
    await page.locator('button:visible', { hasText: '저장' }).last().click();
    expect((await saved).status()).toBe(200);
}

/** 결제 화면이 받는 client-config 의 pro_enabled. */
async function proEnabled(page: Page): Promise<boolean> {
    return page.evaluate(async (path) => {
        const r = await fetch(path, { headers: { Accept: 'application/json' } });
        const j = await r.json();

        return Boolean((j.data ?? j).pro_enabled);
    }, CLIENT_CONFIG_PATH);
}

test.describe('관리자 INIpay PRO 결제창 사용 설정', () => {
    test.describe.configure({ mode: 'serial' });

    let original: boolean | null = null;

    test.beforeEach(async ({ page }) => {
        await authenticatePage(page, issueToken('core.plugins.update'));
    });

    /**
     * @scenario state=on
     * @effects operator_switch_persists_after_reload, client_config_follows_the_operator_switch
     */
    test('켜고 저장하면 새로고침 뒤에도 켜져 있고 결제 화면에 PRO 사용으로 내려간다', async ({ page }) => {
        original = await openSettings(page);
        await saveSwitch(page, true);

        expect(await openSettings(page)).toBe(true);
        // 테스트 모드는 기본 해시키로 해시키 조건을 채운다 — 운영 모드에서 키가 없으면 false 가 맞다.
        await expect.poll(() => proEnabled(page)).toBe(true);
    });

    /**
     * @scenario state=off
     * @effects operator_switch_persists_after_reload, client_config_follows_the_operator_switch
     */
    test('끄고 저장하면 새로고침 뒤에도 꺼져 있고 결제 화면에 기존 결제창 사용으로 내려간다', async ({ page }) => {
        if (original === null) original = await openSettings(page);
        else await openSettings(page);
        await saveSwitch(page, false);

        expect(await openSettings(page)).toBe(false);
        await expect.poll(() => proEnabled(page)).toBe(false);

        // 상점 설정을 처음 값으로 되돌린다 — 이 시험이 묶음의 마지막이다(serial).
        if (original === true) {
            await saveSwitch(page, true);
            expect(await openSettings(page)).toBe(true);
        }
    });
});
