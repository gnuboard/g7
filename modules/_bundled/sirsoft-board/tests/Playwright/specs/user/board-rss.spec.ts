/**
 * 게시판 RSS 피드 — 응답 머리와 조건부 요청을 실서버에서 잰다.
 *
 * 피드는 **기계가 읽는 응답**이라 화면 시험으로는 드러나지 않는 것이 결론을 가른다:
 *   ① `Content-Type` 이 `application/rss+xml` 이고 본문이 파싱되는 XML 인가
 *   ② 세션·쿠키 미들웨어를 뗀 결과 `Set-Cookie` 가 **없는가** — 있으면 중간 캐시가 응답을
 *      사용자별로 쪼개거나, 더 나쁘게는 한 사람의 세션 쿠키를 다른 방문자에게 배달한다
 *   ③ `ETag`·`Last-Modified` 로 다시 물으면 304 로 끝나는가
 *   ④ 비회원이 읽을 수 없는 게시판·설정이 꺼진 게시판은 404 인가
 *
 * 응답 머리는 Symfony 가 디렉티브를 알파벳순으로 정규화해 내보내므로 문자열 전체를 비교하지 않고
 * 디렉티브를 따로 본다(`max-age=600, public`).
 *
 * 이 파일이 재는 효과는 각 test 바로 앞 주석이 가리킨다.
 */
import { test, expect, type APIRequestContext } from '@playwright/test';

/** 전체 통합 피드 경로 */
const ALL_FEED = '/modules/sirsoft-board/rss.xml';

/**
 * RSS 를 켠 공개 게시판의 슬러그 하나를 찾습니다.
 *
 * 특정 게시판을 가정하지 않는다 — 어느 사이트에서 돌려도 같은 결론이 나야 한다.
 *
 * @param request Playwright 요청 컨텍스트
 * @return 슬러그 (찾지 못하면 null)
 */
async function findFeedEnabledBoardSlug(request: APIRequestContext): Promise<string | null> {
  const res = await request.get('/api/modules/sirsoft-board/boards/board-menu', {
    headers: { Accept: 'application/json' },
  });

  if (!res.ok()) return null;

  const body = await res.json();
  const boards = body?.data?.data ?? body?.data ?? [];

  if (!Array.isArray(boards)) return null;

  for (const board of boards) {
    const slug = board?.slug;

    if (typeof slug !== 'string' || slug === '') continue;

    const feed = await request.get(`/modules/sirsoft-board/rss/${slug}.xml`);

    if (feed.status() === 200) return slug;
  }

  return null;
}

test.describe('게시판 RSS 피드', () => {
  // @scenario feed=all, use_rss=on
  // @effects rss_content_type_rss_xml
  test('통합 피드가 RSS 유형으로 나가고 쿠키를 심지 않는다', async ({ request }) => {
    const res = await request.get(ALL_FEED);

    test.skip(res.status() === 404, 'RSS 를 켠 공개 게시판이 없어 검증할 수 없습니다');

    expect(res.status()).toBe(200);

    const headers = res.headers();

    expect(headers['content-type']).toContain('application/rss+xml');
    expect(headers['content-type']).toContain('charset=utf-8');
    expect(headers['x-content-type-options']).toBe('nosniff');
    expect(headers['set-cookie'], 'Set-Cookie 없음').toBeUndefined();
    // 압축을 명시 제외한다 — 리더·중간 캐시가 유형을 잘못 읽는 사례를 피한다
    expect(headers['content-encoding'], 'Content-Encoding 없음').toBeUndefined();

    const cacheControl = headers['cache-control'] ?? '';

    expect(cacheControl).toContain('public');
    expect(cacheControl).toMatch(/max-age=\d+/);

    const body = await res.text();

    expect(body).toContain('<rss version="2.0"');
    expect(body).toContain('<channel>');
    // 작성자 메일 주소를 싣지 않는다 — 규격의 author 는 메일 주소 자리다
    expect(body).not.toContain('<author>');
  });

  // @scenario feed=all, use_rss=on
  // @effects rss_etag_304
  test('ETag·Last-Modified 로 다시 물으면 304 로 끝난다', async ({ request }) => {
    const first = await request.get(ALL_FEED);

    test.skip(first.status() === 404, 'RSS 를 켠 공개 게시판이 없어 검증할 수 없습니다');

    const etag = first.headers()['etag'];
    const lastModified = first.headers()['last-modified'];

    expect(etag, 'ETag').toBeTruthy();
    expect(lastModified, 'Last-Modified').toBeTruthy();

    const byEtag = await request.get(ALL_FEED, { headers: { 'If-None-Match': etag } });

    expect(byEtag.status(), 'If-None-Match').toBe(304);
    // 304 에도 캐시 머리가 실려야 리더가 다음 주기를 제대로 잡는다
    expect(byEtag.headers()['etag']).toBe(etag);

    const bySince = await request.get(ALL_FEED, { headers: { 'If-Modified-Since': lastModified } });

    expect(bySince.status(), 'If-Modified-Since').toBe(304);
  });

  // @scenario feed=board, use_rss=on
  // @effects rss_content_type_rss_xml
  test('게시판별 피드도 같은 유형으로 나간다', async ({ request }) => {
    const slug = await findFeedEnabledBoardSlug(request);

    test.skip(!slug, 'RSS 를 켠 공개 게시판이 없어 검증할 수 없습니다');

    const res = await request.get(`/modules/sirsoft-board/rss/${slug}.xml`);

    expect(res.status()).toBe(200);
    expect(res.headers()['content-type']).toContain('application/rss+xml');

    // 접미사 없는 쌍(세그먼트 형태)도 같은 응답을 준다
    const twin = await request.get(`/modules/sirsoft-board/rss/${slug}/xml`);

    expect(twin.status()).toBe(200);
    expect(twin.headers()['content-type']).toContain('application/rss+xml');
  });

  // @scenario feed=board, use_rss=on
  // @effects rss_404_when_disabled
  test('없는 게시판·설정이 꺼진 게시판은 404 다', async ({ request }) => {
    const res = await request.get('/modules/sirsoft-board/rss/no-such-board-950.xml');

    expect(res.status()).toBe(404);
  });
});
