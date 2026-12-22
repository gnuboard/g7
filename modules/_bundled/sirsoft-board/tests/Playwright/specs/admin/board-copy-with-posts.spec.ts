/**
 * 게시판 복사 — 「설정과 글 데이터」.
 *
 * 원본 게시판(글 2건 + 이미지 첨부 1개)을 spec 안에서 만들고, 관리자 게시판 만들기 화면을 복사 모드
 * (`copy_id`·`copy_mode=with_posts`)로 열어 저장한다. 그 뒤
 *   ① 관리자 게시판 목록 카드에 「복사 중 n/N」 배지(`board-copy-progress-{slug}`)가 보이고
 *   ② 작업이 끝나면 배지가 사라지며 복사본에 글·첨부가 옮겨져 있고
 *   ③ 복사본의 첨부를 지워도 원본 첨부는 그대로 내려받아진다(200) — 복사본이 원본 파일을 공유하지 않는다.
 *
 * 큐가 sync 면 저장 요청 안에서 복사가 끝나 배지를 관측할 틈이 없다. 그때는 요약 API 의 `queue_sync` 로 갈라
 * 「배지 대신 저장 직후 작업이 이미 끝났음」을 확인하고 그 사실을 annotation 으로 남긴다(배지 레이아웃 자체는
 * Vitest admin-board-copy-with-posts.test.ts 가 잰다). prune 명령 이후의 원본 파일 존재는 사이트 전체를 정리하는
 * 명령이라 E2E 에서 돌리지 않고 PHPUnit BoardCopyWithPostsTest 가 잰다.
 *
 * 자격: 토큰은 코어 fixture 의 `issueToken`(playwright:issue-token 커맨드)이 발급한다 — 자격 값을 코드에 쓰지 않는다.
 * 픽스처 게시판(`p949e2e-*`)은 spec 안에서 만들고 끝에 지운다.
 *
 * @scenario-manifest tests/scenarios/board-clone.yaml
 */
import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import type { Page } from '@playwright/test';
import { test, expect, authenticatePage, issueToken } from '../../fixtures/board-auth';

const API = '/api/modules/sirsoft-board';
const RUN = Date.now().toString(36);
// 모듈 package.json 이 type=module 이라 __dirname 이 없다 — 같은 폴더 다른 spec 과 같은 방식으로 만든다
const __dirname = dirname(fileURLToPath(import.meta.url));
const SOURCE_SLUG = `p949e2e-src-${RUN}`;
const COPY_SLUG = `p949e2e-cp-${RUN}`;
const LIST_URL = '/admin/boards';

/** 브라우저 컨텍스트에서 Bearer 토큰으로 API 를 호출한다. */
async function api(
    page: Page,
    bearer: string,
    method: string,
    path: string,
    body?: unknown,
): Promise<{ status: number; body: any }> {
    return page.evaluate(
        async ({ bearer, method, path, body }) => {
            const response = await fetch(path, {
                method,
                headers: { Authorization: `Bearer ${bearer}`, Accept: 'application/json', 'Content-Type': 'application/json' },
                body: body === undefined ? undefined : JSON.stringify(body),
            });
            let parsed: unknown = null;
            try {
                parsed = await response.json();
            } catch {
                /* 비 JSON 응답(파일 내려받기 등) 허용 */
            }
            return { status: response.status, body: parsed as any };
        },
        { bearer, method, path, body },
    );
}

/** 내려받기 응답의 상태와 크기만 본다. */
async function download(page: Page, bearer: string, path: string): Promise<{ status: number; size: number }> {
    return page.evaluate(
        async ({ bearer, path }) => {
            const response = await fetch(path, { headers: { Authorization: `Bearer ${bearer}` } });
            const buf = await response.arrayBuffer();
            return { status: response.status, size: buf.byteLength };
        },
        { bearer, path },
    );
}

/** 8×8 JPEG 를 관리자 첨부로 올린다. */
async function uploadImage(page: Page, bearer: string, slug: string, postId: number): Promise<{ status: number; body: any }> {
    return page.evaluate(
        async ({ bearer, postId, apiBase, slug }) => {
            const canvas = document.createElement('canvas');
            canvas.width = 8;
            canvas.height = 8;
            const ctx = canvas.getContext('2d')!;
            ctx.fillStyle = '#f59e0b';
            ctx.fillRect(0, 0, 8, 8);
            const blob: Blob = await new Promise((resolve) => canvas.toBlob((b) => resolve(b!), 'image/jpeg', 0.9));
            const form = new FormData();
            form.append('file', new File([blob], 'p949-source.jpg', { type: 'image/jpeg' }));
            form.append('post_id', String(postId));
            const response = await fetch(`${apiBase}/admin/board/${slug}/attachments`, {
                method: 'POST',
                headers: { Authorization: `Bearer ${bearer}`, Accept: 'application/json' },
                body: form,
            });
            let parsed: unknown = null;
            try {
                parsed = await response.json();
            } catch {
                /* 비 JSON 응답 허용 */
            }
            return { status: response.status, body: parsed as any };
        },
        { bearer, postId, apiBase: API, slug },
    );
}

/** 관리자 글 목록의 행들 */
async function adminPosts(page: Page, bearer: string, slug: string): Promise<any[]> {
    const res = await api(page, bearer, 'GET', `${API}/admin/board/${slug}/posts?per_page=50`);
    return res.body?.data?.data ?? [];
}

/** 관리자 글 상세의 첨부 목록 */
async function adminAttachments(page: Page, bearer: string, slug: string, postId: number): Promise<any[]> {
    const res = await api(page, bearer, 'GET', `${API}/admin/board/${slug}/posts/${postId}`);
    return res.body?.data?.attachments ?? [];
}

test.describe.configure({ mode: 'serial', timeout: 180_000 });

test.describe('관리자 — 설정과 글 데이터 복사', () => {
    let admin = '';
    let sourceId = 0;
    let sourcePostId = 0;
    let sourceHash = '';

    test.beforeAll(async ({ browser }) => {
        test.setTimeout(180_000);
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        await page.goto('/');
        // 게시판별 권한(sirsoft-board.{slug}.admin.*)은 게시판을 만들 때 생기고 함께 부여되는 admin 역할에 붙는다
        admin = issueToken(
            'core.profile.read',
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        );
        const managerUuid = (await api(page, admin, 'GET', '/api/admin/auth/user')).body?.data?.uuid;
        expect(managerUuid, 'manager uuid').toBeTruthy();

        const created = await api(page, admin, 'POST', `${API}/admin/boards`, {
            slug: SOURCE_SLUG,
            name: { ko: `[검수용] 복사 원본 ${RUN}`, en: `Copy source ${RUN}` },
            type: 'basic',
            use_reply: true,
            use_comment: true,
            use_file_upload: true,
            allowed_extensions: ['jpg', 'jpeg', 'png'],
            show_view_count: true,
            use_report: false,
            board_manager_ids: [managerUuid],
        });
        expect([200, 201], `source create: ${JSON.stringify(created.body).slice(0, 300)}`).toContain(created.status);
        sourceId = created.body?.data?.id;
        expect(sourceId).toBeTruthy();

        for (const title of ['[검수용] 복사 글 1', '[검수용] 복사 글 2']) {
            const post = await api(page, admin, 'POST', `${API}/admin/board/${SOURCE_SLUG}/posts`, {
                title,
                content: `${title} 본문입니다.`,
                content_mode: 'text',
                author_name: 'E2E',
            });
            expect([200, 201], `post create: ${JSON.stringify(post.body).slice(0, 300)}`).toContain(post.status);
            sourcePostId ||= post.body?.data?.id;
        }
        const uploaded = await uploadImage(page, admin, SOURCE_SLUG, sourcePostId);
        expect([200, 201], `upload: ${JSON.stringify(uploaded.body).slice(0, 300)}`).toContain(uploaded.status);
        sourceHash = (await adminAttachments(page, admin, SOURCE_SLUG, sourcePostId))[0]?.hash ?? '';
        expect(sourceHash, '원본 첨부 hash').toBeTruthy();
        await page.close();
    });

    test.afterAll(async ({ browser }) => {
        test.setTimeout(60_000);
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        await page.goto('/');
        await api(page, admin, 'DELETE', `${API}/admin/boards/${COPY_SLUG}`);
        await api(page, admin, 'DELETE', `${API}/admin/boards/${SOURCE_SLUG}`);
        await page.close();
        // 복사 작업 행은 게시판을 지워도 남는다(이력용) — 이번 실행이 만든 행만 지워 9-3 「작업 행 0」을 지킨다.
        // 지우는 대상은 이번 실행의 원본 슬러그(RUN 고유값)로 좁힌다
        execFileSync(
            'php',
            ['artisan', 'tinker', `--execute=DB::table('board_copy_jobs')->where('source_board_slug', '${SOURCE_SLUG}')->delete();`],
            { cwd: process.env.G7_ROOT || resolve(__dirname, '../../../../../../../'), stdio: 'ignore' },
        );
    });

    // @scenario mode=with_posts, ability=allowed, outcome=completed
    // @effects with_posts_copy_shows_progress_then_completes, deleting_copy_attachment_keeps_source_download
    test('복사 → 진행 배지 → 완료 → 복사본 첨부 삭제 → 원본 첨부 내려받기 200', async ({ page }) => {
        await authenticatePage(page, admin);
        await page.goto('/');

        // 요약 — 양과 큐 방식(sync 면 배지를 관측할 틈이 없다)
        const summary = await api(page, admin, 'GET', `${API}/admin/boards/${sourceId}/copy-summary`);
        expect(summary.status).toBe(200);
        expect(summary.body?.data?.posts).toBe(2);
        expect(summary.body?.data?.attachments).toBe(1);
        const queueSync = summary.body?.data?.queue_sync === true;

        // 만들기 화면을 복사 모드로 열어 저장한다(확인 창 [복사]가 이동하는 주소와 같다)
        await page.goto(`/admin/boards/create?copy_id=${sourceId}&copy_mode=with_posts`);
        const slugBox = page.getByRole('textbox', { name: '슬러그' });
        await expect(slugBox).toBeVisible({ timeout: 30_000 });
        await expect(page.locator('#board_form_copy_mode_with_posts')).toBeChecked();
        await slugBox.fill(COPY_SLUG);
        const saved = page.waitForResponse(
            (r) => r.url().endsWith(`${API}/admin/boards`) && r.request().method() === 'POST',
        );
        await page.getByRole('button', { name: '저장', exact: true }).click();
        const savedResponse = await saved;
        // 본문은 한 번만 읽는다 — 저장 뒤 화면이 수정 화면으로 넘어가면 브라우저가 응답 본문을 버려 두 번째 읽기가
        // 「No resource with given identifier」로 깨진다(검증 2라운드 재실행에서 관측). 읽지 못하면 슬러그로 찾는다
        const savedBody = await savedResponse.json().catch(() => null);
        expect(savedResponse.status(), JSON.stringify(savedBody).slice(0, 300)).toBe(201);
        let copyId = savedBody?.data?.id;
        if (!copyId) {
            const found = await api(page, admin, 'GET', `${API}/admin/boards/form-data?board_slug=${COPY_SLUG}`);
            copyId = found.body?.data?.id;
        }
        expect(copyId).toBeTruthy();

        // ① 진행 배지 — 게시판이 한 쪽(10개)을 넘으면 새 복사본이 2쪽으로 밀리므로 슬러그로 검색해 연다
        const copyListUrl = `${LIST_URL}?search=${COPY_SLUG}`;
        await page.goto(copyListUrl);
        const badge = page.getByTestId(`board-copy-progress-${COPY_SLUG}`);
        let naturalBadge = false;
        if (queueSync) {
            test.info().annotations.push({
                type: 'queue-sync',
                description: '큐가 sync 라 저장 요청 안에서 복사가 끝났다 — 진행 배지 대신 「저장 직후 진행 중 작업 없음」을 확인했다',
            });
            const jobs = await api(page, admin, 'GET', `${API}/admin/board-copy-jobs`);
            expect((jobs.body?.data?.jobs ?? []).filter((j: any) => j.target_board_id === copyId && j.is_active)).toHaveLength(0);
        } else {
            // 워커가 돌고 있으면 작은 원본은 목록이 그려지기 전에 끝날 수 있다 — 배지가 보이거나, 작업이 이미 끝났으면 그 사실을 남긴다
            let seen: 'badge' | 'finished' | null = null;
            for (let i = 0; i < 40 && seen === null; i++) {
                if (await badge.isVisible()) {
                    seen = 'badge';
                    break;
                }
                const jobs = await api(page, admin, 'GET', `${API}/admin/board-copy-jobs`);
                const active = (jobs.body?.data?.jobs ?? []).some((j: any) => j.target_board_id === copyId && j.is_active);
                if (!active) seen = 'finished';
                else await page.waitForTimeout(500);
            }
            expect(seen, '복사 중 n/N 배지(또는 그리기 전에 끝난 작업)').not.toBeNull();
            if (seen === 'badge') {
                naturalBadge = true;
                await expect(badge.getByRole('progressbar')).toBeVisible();
            } else {
                test.info().annotations.push({ type: 'copy-finished-before-render', description: '목록이 그려지기 전에 워커가 복사를 끝냈다 — 배지 대신 「진행 중 작업 없음」을 확인했다' });
            }
        }

        // ② 완료 — 진행 중 작업이 사라지고(실패 띠도 없음) 배지가 내려간다
        await expect
            .poll(
                async () => {
                    const jobs = await api(page, admin, 'GET', `${API}/admin/board-copy-jobs`);
                    return (jobs.body?.data?.jobs ?? []).filter((j: any) => j.target_board_id === copyId).length;
                },
                { timeout: 120_000, intervals: [2_000, 5_000] },
            )
            .toBe(0);
        await expect(badge).toHaveCount(0, { timeout: 15_000 });
        await expect(page.getByTestId(/^board-copy-failed-/)).toHaveCount(0);

        // ①' 배지를 실제로 보지 못했으면(sync 큐이거나 목록보다 워커가 빨랐으면) 진행 중 응답을 목록에 주어 배지를 반드시 단언한다.
        // 「진행 배지」는 이 spec 이 글자로 약속한 단계라, 배지를 지워도 annotation 만 남고 초록이 되지 않게 한다
        if (!naturalBadge) {
            const inProgress = {
                success: true,
                message: '',
                data: {
                    jobs: [{
                        id: 0, status: 'running', is_active: true, source_board_id: sourceId, source_board_name: '',
                        target_board_id: copyId, target_board_slug: COPY_SLUG, target_board_name: '',
                        total_roots: 2, processed_roots: 1, percent: 50, counts: [], error_code: null,
                        started_at: null, finished_at: null,
                    }],
                },
            };
            const jobsUrl = (url: URL) => url.pathname.endsWith('/admin/board-copy-jobs');
            await page.route(jobsUrl, (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(inProgress) }));
            await page.goto(copyListUrl);
            await expect(badge).toBeVisible({ timeout: 30_000 });
            await expect(badge).toContainText('1/2');
            await expect(badge.getByRole('progressbar')).toBeVisible();
            await page.unroute(jobsUrl);
            test.info().annotations.push({ type: 'badge-from-in-progress-response', description: '실제 복사가 배지보다 먼저 끝나 진행 중 응답을 주어 배지를 단언했다' });
        }

        // ②' 진행 조회가 한 번 실패해도 5초 갱신이 이어져, 복사가 끝나면 새로고침 없이 배지가 내려간다
        let polls = 0;
        const pollUrl = (url: URL) => url.pathname.endsWith('/admin/board-copy-jobs');
        await page.route(pollUrl, (route) => {
            polls++;
            if (polls === 2) return route.fulfill({ status: 500, contentType: 'application/json', body: '{"success":false,"message":""}' });
            const running = polls === 1;
            const job = {
                id: 0, status: 'running', is_active: true, source_board_id: sourceId, source_board_name: '',
                target_board_id: copyId, target_board_slug: COPY_SLUG, target_board_name: '',
                total_roots: 2, processed_roots: 1, percent: 50, counts: [], error_code: null, started_at: null, finished_at: null,
            };
            return route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ success: true, message: '', data: { jobs: running ? [job] : [], has_active: running } }),
            });
        });
        await page.goto(copyListUrl);
        await expect(badge).toBeVisible({ timeout: 30_000 });
        await expect(badge, '실패한 조회 다음 회차가 돌아 배지가 내려간다').toHaveCount(0, { timeout: 20_000 });
        expect(polls).toBeGreaterThanOrEqual(3);
        await page.unroute(pollUrl);

        // ②'' 복사 둘이 겹쳤을 때 먼저 끝난 쪽 — 다른 복사가 남아 있어도 배지가 내려가고 게시판 목록을 다시 읽는다(활성 상태·글 수 반영)
        let overlapPolls = 0;
        let boardReads = 0;
        let readsAtFinish = -1;
        page.on('request', (r) => {
            if (r.method() === 'GET' && new URL(r.url()).pathname.endsWith(`${API}/admin/boards`)) boardReads++;
        });
        await page.route(pollUrl, (route) => {
            overlapPolls++;
            const job = (id: number, targetId: number, slug: string) => ({
                id, status: 'running', is_active: true, source_board_id: sourceId, source_board_name: '',
                target_board_id: targetId, target_board_slug: slug, target_board_name: '',
                total_roots: 2, processed_roots: 1, percent: 50, counts: [], error_code: null, started_at: null, finished_at: null,
            });
            const jobs = [job(-2, -2, 'other'), ...(overlapPolls === 1 ? [job(-1, copyId, COPY_SLUG)] : [])];
            if (overlapPolls === 2) readsAtFinish = boardReads;
            return route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ success: true, message: '', data: { jobs, has_active: true } }),
            });
        });
        await page.goto(copyListUrl);
        await expect(badge).toBeVisible({ timeout: 30_000 });
        await expect(badge).toHaveCount(0, { timeout: 20_000 });
        await expect.poll(() => readsAtFinish >= 0 && boardReads > readsAtFinish, { timeout: 5_000 }).toBe(true);
        await page.unroute(pollUrl);

        const copiedPosts = await adminPosts(page, admin, COPY_SLUG);
        expect(copiedPosts.map((p: any) => p.title).sort()).toEqual(['[검수용] 복사 글 1', '[검수용] 복사 글 2']);
        const copiedRoot = copiedPosts.find((p: any) => p.title === '[검수용] 복사 글 1');
        const copiedAttachments = await adminAttachments(page, admin, COPY_SLUG, copiedRoot.id);
        expect(copiedAttachments).toHaveLength(1);
        expect(copiedAttachments[0].hash, '복사본 첨부는 새 파일이다').not.toBe(sourceHash);

        // ③ 복사본 첨부를 지워도 원본 첨부는 내려받아진다
        const removed = await api(page, admin, 'DELETE', `${API}/admin/board/${COPY_SLUG}/attachments/${copiedAttachments[0].id}`);
        expect(removed.status).toBe(200);
        expect(await adminAttachments(page, admin, COPY_SLUG, copiedRoot.id)).toHaveLength(0);

        const original = await download(page, admin, `${API}/admin/board/${SOURCE_SLUG}/attachments/download/${sourceHash}`);
        expect(original.status).toBe(200);
        expect(original.size).toBeGreaterThan(0);
    });

    // @scenario mode=with_posts, ability=allowed, outcome=completed
    // @effects open_edit_form_unlocks_when_copy_finishes
    test('복사 중에 열린 수정 화면은 복사가 끝나면 새로고침 없이 잠금이 풀린다', async ({ page }) => {
        await authenticatePage(page, admin);
        // 실제 복사는 화면이 그려지기 전에 끝날 수 있어, 폼 응답의 진행 표식만 처음 두 번 「복사 중」으로 얹는다
        let reads = 0;
        await page.route(
            (url) => url.pathname.endsWith('/admin/boards/form-data'),
            async (route) => {
                const response = await route.fetch();
                const json = await response.json();
                reads++;
                json.data.copy_in_progress = reads <= 2;
                await route.fulfill({ response, json });
            },
        );
        await page.goto(`/admin/boards/${SOURCE_SLUG}/edit`);
        const band = page.getByText('복사가 끝날 때까지', { exact: false }).first();
        const save = page.getByRole('button', { name: '저장', exact: true });
        await expect(band).toBeVisible({ timeout: 30_000 });
        await expect(save).toBeDisabled();
        await expect(band, '끝난 뒤 저절로 풀린다').toBeHidden({ timeout: 25_000 });
        // [저장]은 고친 것이 있을 때만 켜진다 — 입력칸이 열렸는지 직접 고쳐서 본다
        const field = page.locator('#board_form_wrapper input[type="text"]:enabled').first();
        await field.fill(`[검수용] 잠금 풀림 ${RUN}`);
        await expect(save).toBeEnabled();
        // 풀린 뒤에는 폼을 더 받지 않는다 — 계속 받으면 고치던 값이 덮인다
        const settled = reads;
        await page.waitForTimeout(6_500);
        expect(reads).toBe(settled);
        await expect(field).toHaveValue(`[검수용] 잠금 풀림 ${RUN}`);
    });
});
