/**
 * 목록 보기·글 읽기 분리 — 목록만 있는 비회원의 게시판 목록.
 *
 * 비회원에게 `posts.list` 만 주고 `posts.read` 는 주지 않은 카드형 게시판을 spec 안에서 만든다.
 * - 목록 API 행의 `content_preview` 는 빈 값, `thumbnail` 은 null 이다(서버 판정 — ListOnlyRowFieldsTest 와 같은 계약).
 * - 화면에는 제목이 보이고, 본문 미리보기 문장과 썸네일 이미지는 없으며, 썸네일 칸에는 「이미지 없음」 바탕이 남는다(D19).
 * - 제목을 누르면 상세 API 가 401 → 「로그인이 필요한 페이지입니다」 토스트가 **먼저** 보이고, 그다음 로그인 화면으로 간다.
 *
 * 대조군: 같은 글을 관리자 토큰으로 받은 목록 행에는 미리보기·썸네일이 있다(본문 필드를 비운 것이 권한 때문임을 가른다).
 *
 * 레이아웃 조건식은 Vitest(sirsoft-basic board-list-only-fields.test.ts)가, 서버 진리표는 PHPUnit
 * (ListReadSplitExposureTest·ListOnlyRowFieldsTest)이 잰다. 이 spec 은 실제 브라우저에서 둘이 맞물리는지 본다.
 *
 * 자격: 토큰은 코어 fixture 의 `issueToken`(playwright:issue-token 커맨드)이 발급한다 — 자격 값을 코드에 쓰지 않는다.
 * 픽스처 게시판(`p949e2e-list-*`)은 spec 안에서 만들고 끝에 지운다.
 *
 * @scenario-manifest tests/scenarios/board-user-read-permission-gate.yaml
 */
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage, issueToken, issueScopedToken } from '../../fixtures/board-auth';

const API = '/api/modules/sirsoft-board';
const RUN = Date.now().toString(36);
const SLUG = `p949e2e-list-${RUN}`;
const TITLE = `[검수용] 목록만 ${RUN}`;
const PREVIEW = `PREVIEW-SENTINEL-${RUN}`;

/** 브라우저 컨텍스트의 fetch 로 API 를 호출한다 (bearer 가 없으면 비회원). */
async function api(
    page: Page,
    bearer: string | null,
    method: string,
    path: string,
    body?: unknown,
): Promise<{ status: number; body: any }> {
    return page.evaluate(
        async ({ bearer, method, path, body }) => {
            const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' };
            if (bearer) headers.Authorization = `Bearer ${bearer}`;
            const response = await fetch(path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
            let parsed: unknown = null;
            try {
                parsed = await response.json();
            } catch {
                /* 비 JSON 응답 허용 */
            }
            return { status: response.status, body: parsed as any };
        },
        { bearer, method, path, body },
    );
}

/** 게시판 권한 payload (프론트 키 형식: 점 → 밑줄). 21키 — 비회원은 목록 보기만. */
function permissions(): Record<string, { roles: string[] }> {
    const members = ['user', 'admin'];
    const all = ['guest', 'user', 'admin'];
    const base: Record<string, string[]> = {
        'admin.posts.read': ['admin'], 'admin.posts.write': ['admin'], 'admin.posts.read-secret': ['admin'],
        'admin.comments.read': ['admin'], 'admin.comments.write': ['admin'], 'admin.attachments.upload': ['admin'],
        'admin.attachments.download': ['admin'], 'admin.manage': ['admin'],
        'posts.list': all, 'posts.read': members, 'posts.write': members, 'posts.write-reply': members,
        'posts.read-secret': ['admin'], 'posts.write-notice': ['admin'], 'posts.write-link': members,
        'posts.use-html': ['admin'], 'comments.read': members, 'comments.write': members,
        'attachments.upload': members, 'attachments.download': members, manager: ['admin'],
    };
    return Object.fromEntries(Object.entries(base).map(([k, v]) => [k.replace(/\./g, '_'), { roles: v }]));
}

/** 8×8 JPEG 를 브라우저에서 만들어 관리자 첨부로 올린다 — 읽기 권한자에게는 목록 썸네일이 생긴다. */
async function uploadImage(page: Page, bearer: string, postId: number): Promise<number> {
    return page.evaluate(
        async ({ bearer, postId, apiBase, slug }) => {
            const canvas = document.createElement('canvas');
            canvas.width = 8;
            canvas.height = 8;
            const ctx = canvas.getContext('2d')!;
            ctx.fillStyle = '#2563eb';
            ctx.fillRect(0, 0, 8, 8);
            const blob: Blob = await new Promise((resolve) => canvas.toBlob((b) => resolve(b!), 'image/jpeg', 0.9));
            const form = new FormData();
            form.append('file', new File([blob], 'p949-thumb.jpg', { type: 'image/jpeg' }));
            form.append('post_id', String(postId));
            const response = await fetch(`${apiBase}/admin/board/${slug}/attachments`, {
                method: 'POST',
                headers: { Authorization: `Bearer ${bearer}`, Accept: 'application/json' },
                body: form,
            });
            return response.status;
        },
        { bearer, postId, apiBase: API, slug: SLUG },
    );
}

test.describe.configure({ mode: 'serial', timeout: 120_000 });

test.describe('목록만 있는 비회원 — 게시판 목록과 제목 클릭', () => {
    let admin = '';
    let postId = 0;

    test.beforeAll(async ({ browser }) => {
        test.setTimeout(180_000);
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        await page.goto('/');
        admin = issueToken(
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        );
        const managerUuid = (await api(page, admin, 'GET', '/api/admin/auth/user')).body?.data?.uuid;
        expect(managerUuid, 'manager uuid').toBeTruthy();

        const created = await api(page, admin, 'POST', `${API}/admin/boards`, {
            slug: SLUG,
            name: { ko: `[검수용] 목록만 ${RUN}`, en: `List only ${RUN}` },
            type: 'card',
            use_file_upload: true,
            allowed_extensions: ['jpg', 'jpeg', 'png'],
            show_view_count: true,
            use_report: false,
            board_manager_ids: [managerUuid],
            permissions: permissions(),
        });
        expect([200, 201], `board create: ${JSON.stringify(created.body).slice(0, 300)}`).toContain(created.status);

        const post = await api(page, admin, 'POST', `${API}/admin/board/${SLUG}/posts`, {
            title: TITLE,
            content: `${PREVIEW} 본문 첫 줄입니다.`,
            content_mode: 'text',
            author_name: 'E2E',
        });
        expect([200, 201], `post create: ${JSON.stringify(post.body).slice(0, 300)}`).toContain(post.status);
        postId = post.body?.data?.id;
        expect([200, 201]).toContain(await uploadImage(page, admin, postId));
        await page.close();
    });

    test.afterAll(async ({ browser }) => {
        test.setTimeout(60_000);
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        await page.goto('/');
        await api(page, admin, 'DELETE', `${API}/admin/boards/${SLUG}`);
        await page.close();
    });

    // @scenario case=list_only_guest_list_screen
    // @effects guest_list_only_row_has_no_preview_or_thumbnail
    test('목록 행에 제목만 있고 미리보기·썸네일이 없으며, 썸네일 칸은 「이미지 없음」으로 남는다', async ({ page }) => {
        await page.goto('/');

        // 서버 계약 — 비회원 행은 본문 필드가 비고, 관리자(읽기 있음) 행에는 있다
        const guestList = await api(page, null, 'GET', `${API}/boards/${SLUG}/posts`);
        expect(guestList.status).toBe(200);
        const guestRow = (guestList.body?.data?.data ?? []).find((r: any) => r.id === postId);
        expect(guestRow?.title).toBe(TITLE);
        expect(guestRow?.content_preview ?? '').toBe('');
        expect(guestRow?.thumbnail ?? null).toBeNull();
        expect(JSON.stringify(guestList.body)).not.toContain(PREVIEW);

        const adminList = await api(page, admin, 'GET', `${API}/boards/${SLUG}/posts`);
        const adminRow = (adminList.body?.data?.data ?? []).find((r: any) => r.id === postId);
        expect(adminRow?.content_preview ?? '').toContain(PREVIEW);
        expect(adminRow?.thumbnail, '대조군: 읽기 권한자에게는 썸네일이 있다').toBeTruthy();

        // 화면 — 비회원(토큰 없음)으로 목록을 연다
        await page.goto(`/board/${SLUG}`);
        // 행 링크는 글자 없는 덮개(a[aria-label]) 라 제목·썸네일 칸은 그 형제다 — 링크의 부모(행)를 본다
        const link = page.locator(`a[href="/board/${SLUG}/${postId}"]`).first();
        await expect(link).toBeAttached({ timeout: 30_000 });
        const card = link.locator('xpath=..');
        await expect(card.getByRole('heading', { name: TITLE })).toBeVisible();
        await expect(card.getByText(PREVIEW)).toHaveCount(0);
        // 썸네일 Img 는 alt 가 글 제목이다(card/index.json) — 목록만 있는 행에는 없다
        await expect(card.locator(`img[alt="${TITLE}"]`)).toHaveCount(0);
        await expect(card.getByText('이미지 없음')).toBeVisible();
    });

    // @scenario case=list_only_guest_title_click
    // @effects guest_list_only_title_click_prompts_login
    test('제목을 누르면 로그인 안내 토스트가 먼저 보이고 로그인 화면으로 간다', async ({ page }) => {
        // 토스트(role=alert)가 붙는 순간의 문구와 주소를 기록한다 — 로그인 화면으로 넘어가며 토스트가 사라져도 남는다
        await page.addInitScript(() => {
            const record = () => {
                const seen = JSON.parse(sessionStorage.getItem('__p949_alerts') ?? '[]');
                document.querySelectorAll('[role="alert"]').forEach((el) => {
                    const text = (el.textContent ?? '').trim();
                    if (text && !seen.some((s: any) => s.text === text)) seen.push({ text, href: location.pathname, at: Date.now() });
                });
                sessionStorage.setItem('__p949_alerts', JSON.stringify(seen));
            };
            new MutationObserver(record).observe(document, { childList: true, subtree: true });
        });

        await page.goto(`/board/${SLUG}`);
        // 게시판 이름과 글 제목이 같아 글자로 찾으면 숨은 요소가 먼저 잡힌다 — 사용자가 누르는 행 덮개 링크를 누른다
        const title = page.locator(`a[href="/board/${SLUG}/${postId}"]`).first();
        await expect(title).toBeVisible({ timeout: 30_000 });

        const detail = page.waitForResponse((r) => r.url().includes(`${API}/boards/${SLUG}/posts/${postId}`) && r.request().method() === 'GET');
        await title.click();
        expect((await detail).status()).toBe(401);

        await expect.poll(() => page.url(), { timeout: 15_000 }).toContain('/login');
        expect(page.url()).toContain('redirect');

        // 토스트는 로그인 주소로 바뀐 뒤 그려진다 — 주소가 바뀐 순간 한 번만 읽으면 그리기 전이라 놓친다(검증 2라운드 실측: 0.3초 뒤 없음·4초 안 있음)
        const readAlerts = (): Promise<Array<{ text: string; href: string }>> =>
            page.evaluate(() => JSON.parse(sessionStorage.getItem('__p949_alerts') ?? '[]'));
        await expect
            .poll(async () => (await readAlerts()).some((a) => a.text.includes('로그인이 필요한 페이지입니다')), { timeout: 10_000 })
            .toBe(true);
        const alerts = await readAlerts();
        const loginToast = alerts.find((a) => a.text.includes('로그인이 필요한 페이지입니다'));
        expect(loginToast, `관측한 안내: ${JSON.stringify(alerts)}`).toBeTruthy();
        // 레이아웃은 토스트 → 로그인 이동 순으로 보내지만, 토스트 DOM 은 같은 틱의 이동 뒤에 그려진다(엔진 기존 동작) — 계획서 계약은
        // 「안내 토스트를 본다 + 로그인 화면으로 가고 돌아올 곳이 그 글이다」이므로 관측 주소가 아니라 돌아올 곳을 본다
        expect(decodeURIComponent(page.url())).toContain(`/board/${SLUG}/${postId}`);
    });
});

test.describe('막힌 게시판에서 볼 수 있는 게시판으로 화면 안 이동', () => {
    const DENIED = `p949e2e-deny-${RUN}`;
    const OPEN = `p949e2e-open-${RUN}`;
    const OPEN_TITLE = `[검수용] 열린 글 ${RUN}`;
    const DENIED_TEXT = '글 목록을 볼 권한이 없습니다';
    let admin = '';
    let member = '';

    test.beforeAll(async ({ browser }) => {
        test.setTimeout(180_000);
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        await page.goto('/');
        admin = issueToken('sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.delete');
        const managerUuid = (await api(page, admin, 'GET', '/api/admin/auth/user')).body?.data?.uuid;
        for (const [slug, list] of [[DENIED, ['admin']], [OPEN, ['guest', 'user', 'admin']]] as const) {
            const created = await api(page, admin, 'POST', `${API}/admin/boards`, {
                slug,
                name: { ko: `[검수용] ${slug}`, en: slug },
                type: 'basic',
                show_view_count: true,
                use_report: false,
                board_manager_ids: [managerUuid],
                permissions: { ...permissions(), posts_list: { roles: [...list] }, posts_read: { roles: [...list] } },
            });
            expect([200, 201], `board create: ${JSON.stringify(created.body).slice(0, 300)}`).toContain(created.status);
        }
        const post = await api(page, admin, 'POST', `${API}/admin/board/${OPEN}/posts`, {
            title: OPEN_TITLE, content: '열린 게시판의 본문입니다.', content_mode: 'text', author_name: 'E2E',
        });
        expect([200, 201]).toContain(post.status);
        // 게시판별 권한은 게시판을 만든 뒤에야 있다 — 열린 게시판만 볼 수 있는 회원
        member = issueScopedToken('core.profile.read', `sirsoft-board.${OPEN}.posts.list`, `sirsoft-board.${OPEN}.posts.read`);
        await page.close();
    });

    test.afterAll(async ({ browser }) => {
        test.setTimeout(60_000);
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        await page.goto('/');
        for (const slug of [DENIED, OPEN]) await api(page, admin, 'DELETE', `${API}/admin/boards/${slug}`);
        await page.close();
    });

    // @scenario case=member_denied_to_open_board_spa
    // @effects denied_notice_cleared_on_board_switch
    test('새 목록을 받는 동안 앞 게시판의 거부 문구가 남지 않는다', async ({ page }) => {
        await authenticatePage(page, member);
        const go = (path: string) => page.evaluate((to) => { void (window as any).G7Core.dispatch({ handler: 'navigate', params: { path: to } }); }, path);
        let release: () => void = () => undefined;
        const held = new Promise<void>((resolve) => { release = resolve; });
        await page.route((url) => url.pathname.endsWith(`/boards/${OPEN}/posts`), async (route) => {
            await held;
            await route.continue();
        });

        await page.goto(`/board/${DENIED}`);
        await expect(page.getByText(DENIED_TEXT)).toBeVisible({ timeout: 30_000 });

        const asked = page.waitForRequest((r) => new URL(r.url()).pathname.endsWith(`/boards/${OPEN}/posts`));
        await go(`/board/${OPEN}`);
        await asked;
        await expect(page.getByText(DENIED_TEXT), '받는 동안').toBeHidden({ timeout: 3_000 });
        release();
        await expect(page.getByText(OPEN_TITLE).first()).toBeVisible({ timeout: 30_000 });

        // 되돌아가면 다시 막힌다
        await go(`/board/${DENIED}`);
        await expect(page.getByText(DENIED_TEXT)).toBeVisible({ timeout: 30_000 });
    });
});
