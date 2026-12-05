<?php

namespace Modules\Sirsoft\Board\Support;

use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Services\BoardService;

/**
 * 게시글 썸네일 URL 의 노출 판정과 조립을 모아 둔 공유 지점
 *
 * 같은 규칙을 쓰는 곳이 둘이다 — 글 상세·목록 직렬화
 * ({@see PostResource})와 횡단 최근글 목록
 * ({@see BoardService::getCachedRecentPosts()}). 규칙을 두 곳에
 * 복제하면 비밀글 썸네일의 첨부 해시 유출이 한쪽에서 재발한다.
 *
 * 규칙 세 가지:
 * 1. 보호 글(비밀글·블라인드 글)은 열람 권한자가 아니면 **본문 이미지 폴백까지** 포함해 null 이다.
 *    에디터 이미지는 공개 해시 서빙이라 서빙측 차단이 없어 이 판정이 유일한 차단선이다.
 * 2. 보호 글을 열람 권한자에게 보일 때는 한시 서명 URL 로 낸다 — 브라우저 `<img src>` 는
 *    Authorization 헤더를 실을 수 없다.
 * 3. 첨부 이미지가 본문 첫 이미지 캐시(`content_thumbnail_url`)보다 앞선다(공개 이슈 #22).
 *
 * 서명 URL 은 30분 한시라 24시간 공용 캐시에 담을 수 없다. 최근글 캐시에는 첨부 해시와 보호 여부만
 * 담고 URL 은 응답 시점에 이 지점이 만든다.
 */
final class PostThumbnailUrl
{
    /**
     * 썸네일 URL 을 판정해 돌려줍니다.
     *
     * @param  string|null  $slug  게시판 슬러그 (없으면 첨부 URL 을 만들 수 없다)
     * @param  bool  $protected  보호 글 여부 (비밀글 또는 블라인드 글)
     * @param  bool  $viewerMayView  호출측이 비밀·블라인드 게이트로 판정한 열람 가능 여부
     * @param  string|null  $attachmentHash  대표 이미지 첨부의 해시
     * @param  string|null  $contentThumbnailUrl  본문 첫 내부 이미지 캐시 URL
     * @return string|null 썸네일 URL (노출 불가 또는 이미지 없음이면 null)
     */
    public static function resolve(
        ?string $slug,
        bool $protected,
        bool $viewerMayView,
        ?string $attachmentHash,
        ?string $contentThumbnailUrl
    ): ?string {
        if ($protected && ! $viewerMayView) {
            return null;
        }

        $url = ($slug !== null && $slug !== '' && $attachmentHash !== null && $attachmentHash !== '')
            ? Attachment::previewUrlFor($slug, $attachmentHash, signed: $protected)
            : null;

        return $url ?? ($contentThumbnailUrl !== null && $contentThumbnailUrl !== '' ? $contentThumbnailUrl : null);
    }
}
