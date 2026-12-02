<?php

namespace Modules\Sirsoft\Board\Http\Controllers\Public;

use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Http\Middleware\GzipEncodeResponse;
use Illuminate\Http\Response;
use Modules\Sirsoft\Board\Http\Requests\User\ShowBoardFeedRequest;
use Modules\Sirsoft\Board\Services\BoardFeedService;

/**
 * 게시판 RSS 피드 (게시판별 · 전체 통합)
 *
 * **비회원 관점으로 고정된 응답이다.** 로그인한 사람이 열어도 같은 본문이 나간다 — 피드는 인증
 * 없이 열리는 주소이고 리더·프록시·CDN 이 캐시해 공유한다. 열람자에 따라 본문이 달라지면 한
 * 사람의 비밀글이 다른 방문자에게 배달된다.
 *
 * 그래서 「설정은 켰지만 비회원이 읽을 수 없는 게시판」은 **404** 다 — 열어 주면 그 자체가 권한
 * 우회다. 설정이 꺼진 게시판도 404 로, 존재 여부까지 감춘다(사이트맵 꺼짐 처리와 같다).
 *
 * file-serving:allow — 응답 본문을 그 자리에서 조립해 내는 서빙 라우트다(SSO SAML 메타데이터 선례).
 * 응답 압축은 `GzipEncodeResponse::SKIP_ATTRIBUTE` 로 **명시 제외**한다: 코어의 압축 대상 유형
 * 목록은 `application/xml` 을 담고 `str_contains` 로 비교하므로 `application/rss+xml` 은 어차피
 * 매치되지 않는데, 그 「우연히 안 걸린 상태」를 선언으로 바꿔 둔다(목록이 늘어도 깨지지 않게).
 */
class BoardFeedController extends PublicBaseController
{
    /**
     * RSS 응답의 Content-Type — 표준 리더가 기대하는 유형이다.
     */
    private const CONTENT_TYPE = 'application/rss+xml; charset=utf-8';

    /**
     * @param  BoardFeedService  $feedService  피드 조립 서비스
     */
    public function __construct(
        private readonly BoardFeedService $feedService
    ) {}

    /**
     * 전체 통합 피드를 내려줍니다.
     *
     * RSS 를 켠 게시판 중 **비회원이 읽을 수 있는** 게시판만 합친다. 집합이 비면 404 다.
     *
     * @param  ShowBoardFeedRequest  $request  피드 요청 (조건부 요청 헤더 판정에 쓴다)
     * @return Response RSS 응답 또는 304
     */
    public function all(ShowBoardFeedRequest $request): Response
    {
        $feed = $this->feedService->buildCombinedFeed();

        if ($feed === null) {
            abort(404);
        }

        return $this->feedResponse($request, $feed);
    }

    /**
     * 게시판별 피드를 내려줍니다.
     *
     * @param  ShowBoardFeedRequest  $request  피드 요청
     * @param  string  $slug  게시판 슬러그
     * @return Response RSS 응답 또는 304
     */
    public function board(ShowBoardFeedRequest $request, string $slug): Response
    {
        $feed = $this->feedService->buildBoardFeed($slug);

        if ($feed === null) {
            // 없음·비활성·RSS 꺼짐·비회원 읽기 권한 없음 — 네 사유를 모두 404 로 합친다.
            // 사유를 가르면 「설정은 꺼졌지만 존재하는 게시판」이 응답으로 드러난다.
            abort(404);
        }

        return $this->feedResponse($request, $feed);
    }

    /**
     * 조립된 피드를 캐시 헤더와 함께 응답으로 만듭니다 (조건부 요청이면 304).
     *
     * `ETag` 는 「가장 최근 항목의 id + 수정 시각 + 설정 지문」으로 만든다 — 파일로 굽지 않아
     * `stat` 이 없기 때문이다. 설정 지문이 들어가므로 항목 수·본문 포함을 바꾸면 ETag 가 바뀌어
     * 리더가 새 본문을 받는다.
     *
     * @param  ShowBoardFeedRequest  $request  피드 요청
     * @param  array{xml: string, etag: string, last_modified: ?\DateTimeInterface, cache_ttl: int}  $feed  조립 결과
     * @return Response RSS 응답 또는 304
     */
    private function feedResponse(ShowBoardFeedRequest $request, array $feed): Response
    {
        $etag = '"'.$feed['etag'].'"';
        $lastModified = $feed['last_modified'];
        $ttl = max(0, (int) $feed['cache_ttl']);

        // 압축 제외를 **선언**한다(요청 속성이라 클라이언트로 새지 않는다)
        $request->attributes->set(GzipEncodeResponse::SKIP_ATTRIBUTE, true);

        if ($this->feedIsNotModified($request, $etag, $lastModified)) {
            // 304 에도 같은 캐시 헤더를 실어야 리더가 다음 주기를 제대로 잡는다(본문은 0바이트)
            return $this->withCacheHeaders(response('', 304), $etag, $lastModified, $ttl);
        }

        $response = $this->inlineContentResponse($feed['xml'], self::CONTENT_TYPE);

        return $this->withCacheHeaders($response, $etag, $lastModified, $ttl);
    }

    /**
     * 조건부 요청이 「바뀌지 않았다」로 끝나는지 판정합니다.
     *
     * `If-None-Match` 를 먼저 본다 — ETag 가 설정 변경까지 반영하므로 시각보다 정확하다.
     *
     * 베이스의 `isNotModified(string $etag)` 를 쓰지 않는다 — 그것은 `If-None-Match` 만 보고
     * `If-Modified-Since` 를 모르는데, 피드 리더는 둘 중 아무것이나 보낸다(규격이 둘 다 허용한다).
     * 이름을 달리 둔 이유는 시그니처가 달라 재정의로는 교체할 수 없기 때문이다.
     *
     * @param  ShowBoardFeedRequest  $request  피드 요청
     * @param  string  $etag  현재 ETag (따옴표 포함)
     * @param  \DateTimeInterface|null  $lastModified  마지막 변경 시각
     * @return bool 304 로 끝내도 되면 true
     */
    private function feedIsNotModified(ShowBoardFeedRequest $request, string $etag, ?\DateTimeInterface $lastModified): bool
    {
        $ifNoneMatch = $request->headers->get('If-None-Match');

        if ($ifNoneMatch !== null && $ifNoneMatch !== '') {
            $candidates = array_map(
                fn (string $value) => trim(preg_replace('/^W\//', '', trim($value)) ?? ''),
                explode(',', $ifNoneMatch)
            );

            return in_array($etag, $candidates, true) || in_array('*', $candidates, true);
        }

        $ifModifiedSince = $request->headers->get('If-Modified-Since');

        if ($ifModifiedSince !== null && $ifModifiedSince !== '' && $lastModified !== null) {
            $since = strtotime($ifModifiedSince);

            // 초 단위 비교다 — HTTP 날짜는 초보다 작은 단위를 담지 못하므로 같은 초는 「안 바뀜」이다
            return $since !== false && $lastModified->getTimestamp() <= $since;
        }

        return false;
    }

    /**
     * 캐시 헤더를 붙입니다.
     *
     * @param  Response  $response  대상 응답
     * @param  string  $etag  ETag (따옴표 포함)
     * @param  \DateTimeInterface|null  $lastModified  마지막 변경 시각
     * @param  int  $ttl  캐시 수명(초)
     * @return Response 헤더가 붙은 응답
     */
    private function withCacheHeaders(Response $response, string $etag, ?\DateTimeInterface $lastModified, int $ttl): Response
    {
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', $ttl > 0 ? "public, max-age={$ttl}" : 'public, max-age=0, must-revalidate');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if ($lastModified !== null) {
            $response->setLastModified(\DateTimeImmutable::createFromInterface($lastModified));
        }

        return $response;
    }
}
