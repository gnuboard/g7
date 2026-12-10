<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardRepositoryInterface;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 첨부파일 API 리소스
 *
 * 게시판 모듈의 Attachment 모델을 위한 리소스입니다.
 * preview_url을 포함하여 이미지 미리보기를 지원합니다.
 *
 * 파일 설명(description)과 다운로드 횟수(download_count)는 응답 모양을 갈래 없이 고정하고 값만 게시판 설정으로 가린다.
 * - 사용자 응답: 파일 설명 사용이 꺼진 게시판이면 description=null, 다운로드 횟수 표시가 꺼진 게시판이면 download_count=null
 * - 관리자 응답(Admin 컨트롤러 — {@see ChecksBoardPermission::isAdminRequest()}): description 은 저장값 그대로, download_count 는 늘 숫자
 */
class AttachmentResource extends BaseApiResource
{
    use ChecksBoardPermission;

    /**
     * 서명 preview URL 발급 대상 게시판 슬러그 (null 이면 무서명 공개 URL).
     *
     * 비밀글·삭제글처럼 무서명 preview 가 게이트에 차단되는 게시글의 첨부를,
     * 게이트를 통과한 응답(PostResource 상세 직렬화)에 한해 <img> 렌더 가능한
     * 한시 서명 URL 로 직렬화하기 위한 플래그다.
     */
    private ?string $signedPreviewSlug = null;

    /**
     * 요청 속성 키 — 요청 안에서 읽어 둔 게시판 표시 설정(board_id → [show_download_count, use_file_description]).
     *
     * 첨부마다 게시판을 다시 읽지 않게 한 요청 안에서만 쓴다(첨부 목록 N 건 → 게시판 조회 1 건). 정적 속성에 두면
     * 장기 실행 프로세스·시험에서 앞 요청의 설정이 남는다.
     */
    private const FLAGS_ATTRIBUTE = 'sirsoft-board.attachment_board_flags';

    /**
     * 첨부파일 목록을 리소스 배열로 변환합니다.
     *
     * @param  iterable<int, Attachment>|null  $attachments  첨부파일 목록
     * @param  string|null  $signedPreviewSlug  서명 preview URL 발급 대상 슬러그 (비밀글·삭제글 전용)
     * @return array<int, self>
     */
    public static function collectionFor($attachments, ?string $signedPreviewSlug = null): array
    {
        return Collection::make($attachments ?? [])
            ->map(function ($attachment) use ($signedPreviewSlug) {
                $resource = new self($attachment);
                $resource->signedPreviewSlug = $signedPreviewSlug;

                return $resource;
            })
            ->values()
            ->all();
    }

    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        [$showDownloadCount, $useDescription] = $this->boardDisplayFlags($request);
        $isAdmin = $this->isAdminRequest($request);

        return [
            'id' => $this->id,
            'hash' => $this->hash,
            'original_filename' => $this->original_filename,
            // 파일 설명 — 사용자 응답은 게시판 파일 설명 사용이 켜졌을 때만
            'description' => ($isAdmin || $useDescription) ? ($this->resource->description ?? null) : null,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'size_formatted' => $this->size_formatted,
            'collection' => $this->collection,
            'order' => $this->order,
            // 다운로드 횟수 — 사용자 응답은 게시판 다운로드 횟수 표시가 켜졌을 때만, 관리자 응답은 늘 숫자
            'download_count' => ($isAdmin || $showDownloadCount) ? (int) ($this->resource->download_count ?? 0) : null,
            'download_url' => $this->download_url,
            'preview_url' => $this->signedPreviewSlug !== null && $this->resource->is_image
                ? $this->resource->previewUrlForSlug($this->signedPreviewSlug, signed: true)
                : $this->preview_url,
            'is_image' => $this->is_image,
            // 코어 첨부와 같이 비어 있으면 `{}`, 없으면 null 이다
            'meta' => $this->meta === [] ? new \stdClass : $this->meta,
        ];
    }

    /**
     * 이 첨부가 속한 게시판의 표시 설정을 돌려줍니다 (임시 첨부·게시판 없음이면 둘 다 꺼짐).
     *
     * @param  Request  $request  HTTP 요청 (요청 안 메모 저장소)
     * @return array{0: bool, 1: bool} [다운로드 횟수 표시, 파일 설명 사용]
     */
    private function boardDisplayFlags(Request $request): array
    {
        $resource = $this->resource;
        if (! $resource instanceof Attachment) {
            return [false, false];
        }

        if ($resource->relationLoaded('board') && $resource->board instanceof Board) {
            return [(bool) $resource->board->show_download_count, (bool) $resource->board->use_file_description];
        }

        $boardId = (int) ($resource->board_id ?? 0);
        if ($boardId <= 0) {
            return [false, false];
        }

        $memo = $request->attributes->get(self::FLAGS_ATTRIBUTE, []);
        if (! array_key_exists($boardId, $memo)) {
            $board = app(BoardRepositoryInterface::class)->find($boardId);
            $memo[$boardId] = [(bool) ($board?->show_download_count), (bool) ($board?->use_file_description)];
            $request->attributes->set(self::FLAGS_ATTRIBUTE, $memo);
        }

        return $memo[$boardId];
    }
}
