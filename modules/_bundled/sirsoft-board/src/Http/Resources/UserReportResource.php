<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Enums\ReportStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Support\BoardReadGate;
use Modules\Sirsoft\Board\Support\SecretContentGate;
use Modules\Sirsoft\Board\Traits\FormatsBoardDate;

/**
 * 마이페이지 「내 신고」 행 리소스 (ReportLog 기준)
 *
 * 신고자 본인에게만 보이는 화면이므로 **다른 신고자·처리자·관리자 메모·신고자 IP/UA 는
 * 싣지 않는다**. 제목·내용은 신고 시점 스냅샷에서 읽어, 원본이 수정되거나
 * 삭제돼도 "내가 무엇을 신고했는지" 가 흔들리지 않게 한다. 다만 지금 볼 수 없는 비밀 댓글의 내용은 내지 않는다.
 */
class UserReportResource extends BaseApiResource
{
    use FormatsBoardDate;

    /**
     * 본문 발췌 길이.
     */
    private const EXCERPT_LENGTH = 120;

    /**
     * 신고 로그를 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 변환된 배열 데이터
     */
    public function toArray(Request $request): array
    {
        $report = $this->report;
        $board = $report?->board;
        $snapshot = is_array($this->snapshot) ? $this->snapshot : [];
        $isComment = $report?->target_type?->value === 'comment';
        $status = $report?->status;

        $canCancel = $report !== null
            && ! $report->trashed()
            && $status === ReportStatus::Pending;

        return [
            // 로그 ID — 취소 엔드포인트가 받는 값
            'id' => (int) $this->id,
            'report_id' => $report === null ? null : (int) $report->id,

            'board' => $board === null ? null : [
                'slug' => $board->slug,
                'name' => $board->getLocalizedName(),
            ],
            'board_slug' => $board?->slug,
            'board_name' => $board?->getLocalizedName(),

            'target_type' => $report?->target_type?->value,
            'target_type_label' => $report?->target_type?->label(),
            'target_id' => $report === null ? null : (int) $report->target_id,

            // 댓글 신고는 부모 글로 이동한다 (저장소가 미리 채워 둔 값).
            'post_id' => $isComment
                ? ($this->parent_post_id_preloaded === null ? null : (int) $this->parent_post_id_preloaded)
                : ($report === null ? null : (int) $report->target_id),
            'comment_id' => $isComment && $report !== null ? (int) $report->target_id : null,

            'title' => $snapshot['title'] ?? null,
            // 행은 목록 보기 게시판까지 실리지만(1.3.3) 본문 발췌는 글 읽기 권한이 있을 때만 싣는다(B-3 마이페이지 「미리보기=읽기」)
            'excerpt' => $this->isHiddenSecretPost($request) || $this->isHiddenSecretComment($request) || ! $this->canReadTargetBody($board, $isComment)
                ? null
                : $this->buildExcerpt($snapshot['content'] ?? null),

            'reason_type' => $this->reason_type?->value,
            'reason_type_label' => $this->reason_type?->label(),
            'reason_detail' => $this->reason_detail,

            'status' => $status?->value,
            'status_label' => $status?->label(),

            'reported_at' => $this->formatDateTimeStringForUser($this->created_at),

            'can_cancel' => $canCancel,
            'target_deleted' => $report === null || $report->trashed() || $this->isTargetGone($isComment),
        ];
    }

    /**
     * 신고한 글(댓글 신고는 부모 글이나 그 댓글)이 지워졌는지 판정합니다 — 내 반응·스크랩 목록의 삭제 표시와 같은 규칙.
     *
     * @param  bool  $isComment  댓글 신고 여부
     * @return bool 지워졌으면 true
     */
    private function isTargetGone(bool $isComment): bool
    {
        $gone = fn (string $relation): bool => $this->resource->relationLoaded($relation)
            && ($this->resource->getRelation($relation) === null || $this->resource->getRelation($relation)->deleted_at !== null);

        return $gone('reportedTargetPost') || ($isComment && $gone('reportedComment'));
    }

    /**
     * 신고한 대상의 본문 발췌를 지금 볼 수 있는지 판정합니다.
     *
     * 글 읽기 권한 + 그 범위(본인 글만 등, 대상 글 기준 — 댓글 신고는 부모 글)를 통과해야 하고, 댓글 신고는 댓글 조회 권한과
     * 그 범위도 통과해야 한다(1.3.3 B-3 「미리보기=읽기」, 새글 모음·내 반응의 댓글 본문과 같은 규칙). 대상 글을 찾지 못하면(영구 삭제)
     * 게시판 단위 판정만 한다.
     *
     * @param  Board|null  $board  신고 대상 게시판
     * @param  bool  $isComment  댓글 신고 여부
     * @return bool 볼 수 있으면 true
     */
    private function canReadTargetBody(?Board $board, bool $isComment): bool
    {
        if ($board === null) {
            return true;
        }

        $post = $this->resource->relationLoaded('reportedTargetPost') ? $this->resource->getRelation('reportedTargetPost') : null;
        $readable = $post !== null ? BoardReadGate::canOpen($board, $post) : BoardReadGate::canRead($board);

        if (! $readable) {
            return false;
        }

        if (! $isComment) {
            return true;
        }

        // 댓글 조회 범위(본인 댓글만 등)까지 본다. 댓글을 찾지 못하면(영구 삭제) 게시판 단위 판정만 한다
        $comment = $this->resource->relationLoaded('reportedComment') ? $this->resource->getRelation('reportedComment') : null;

        return $post !== null && $comment instanceof Comment
            ? BoardReadGate::canOpenComment($board, $post, $comment)
            : BoardReadGate::can($board, 'comments.read');
    }

    /**
     * 신고한 글(댓글 신고는 부모 글)이 지금 내용을 볼 수 없는 비밀글인지 판정합니다.
     *
     * 신고할 때는 공개였어도 글쓴이나 운영자가 비밀글로 바꾸면 그 글은 신고자에게도 닫힌다.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 볼 수 없는 비밀글이면 true
     */
    private function isHiddenSecretPost(Request $request): bool
    {
        $post = $this->resource->relationLoaded('reportedTargetPost') ? $this->resource->getRelation('reportedTargetPost') : null;

        return $post !== null
            && $post->is_secret
            && ! app(SecretContentGate::class)->canView($post, $request);
    }

    /**
     * 신고한 대상이 지금 내용을 볼 수 없는 비밀 댓글인지 판정합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return bool 볼 수 없는 비밀 댓글이면 true
     */
    private function isHiddenSecretComment(Request $request): bool
    {
        $comment = $this->resource->relationLoaded('reportedComment') ? $this->resource->getRelation('reportedComment') : null;

        return $comment !== null
            && $comment->is_secret
            && ! app(SecretContentGate::class)->canViewSecretComment($comment, $comment->post, $request);
    }

    /**
     * 스냅샷 본문의 발췌를 만듭니다.
     *
     * @param  string|null  $content  스냅샷 본문
     * @return string|null 발췌
     */
    private function buildExcerpt(?string $content): ?string
    {
        $text = trim(strip_tags((string) $content));

        return $text === '' ? null : mb_strimwidth($text, 0, self::EXCERPT_LENGTH, '…');
    }
}
