<?php

namespace Modules\Sirsoft\Ecommerce\Services\MemberGrade;

use App\Contracts\Repositories\AttachmentRepositoryInterface;
use App\Services\AttachmentService;
use App\Support\MenuIcon\MenuIconSpec;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 회원등급 배지 아이콘 첨부의 수명.
 *
 * 배지 아이콘 업로드는 코어 메뉴 아이콘 업로드(`MenuIconService::upload()`)를 재사용해 미바인딩 첨부(collection `menu_icons`)를 만든다.
 * 등급을 저장하면 그 첨부를 등급에 묶고, 아이콘을 바꾸거나 지우면 이전 첨부를, 등급을 지우면 묶인 첨부를 커밋 뒤에 지운다
 * (묶지 않으면 고아 정리 대상이 되고, 올린 사람이 아닌 관리자가 다시 저장할 때 검증에 걸린다).
 */
class MemberGradeBadgeIconService
{
    /**
     * MemberGradeBadgeIconService 생성자
     *
     * @param  AttachmentRepositoryInterface  $attachments  코어 첨부 저장소(조회·바인딩)
     * @param  AttachmentService  $attachmentService  코어 첨부 서비스(삭제)
     */
    public function __construct(
        private readonly AttachmentRepositoryInterface $attachments,
        private readonly AttachmentService $attachmentService,
    ) {}

    /**
     * 아이콘 값이 가리키는 업로드 첨부 ID.
     *
     * @param  mixed  $spec  badge_icon_spec 값
     * @return int|null 첨부 ID (첨부 이미지가 아니면 null)
     */
    public function attachmentId(mixed $spec): ?int
    {
        $parsed = is_array($spec) ? MenuIconSpec::fromArray($spec) : null;

        return $parsed?->source === MenuIconSpec::SOURCE_ATTACHMENT ? $parsed->attachmentId : null;
    }

    /**
     * 첨부가 이미 이 등급에 묶인 배지 아이콘인지 판정합니다 (수정 저장 때 아이콘을 그대로 다시 보내는 왕복).
     *
     * @param  int  $attachmentId  첨부 ID
     * @param  int|null  $gradeId  등급 ID (생성이면 null)
     * @return bool 이 등급의 아이콘 첨부면 true
     */
    public function isBoundToGrade(int $attachmentId, ?int $gradeId): bool
    {
        if ($gradeId === null) {
            return false;
        }
        $attachment = $this->attachments->findById($attachmentId);

        return $attachment !== null
            && $attachment->collection === MenuIconSpec::ATTACHMENT_COLLECTION
            && $attachment->attachmentable_type === MemberGrade::class
            && (int) $attachment->attachmentable_id === $gradeId;
    }

    /**
     * 저장된 등급에 지금 아이콘 첨부를 묶고, 바뀐 이전 첨부를 커밋 뒤에 지웁니다 — 저장 트랜잭션 안에서 부른다.
     *
     * @param  MemberGrade  $grade  저장된 등급
     * @param  mixed  $previousSpec  저장 전 badge_icon_spec (생성이면 null)
     * @return void 반환값 없음
     *
     * @throws ValidationException 첨부가 이미 다른 대상에 묶여 있을 때
     */
    public function syncBinding(MemberGrade $grade, mixed $previousSpec): void
    {
        $gradeId = (int) $grade->id;
        $currentId = $this->attachmentId($grade->badge_icon_spec);

        if ($currentId !== null && ! $this->attachments->bindIfUnbound($currentId, MemberGrade::class, $gradeId)
            && ! $this->isBoundToGrade($currentId, $gradeId)) {
            throw ValidationException::withMessages(['badge_icon_spec' => [__('validation.menu.icon_spec.attachment_invalid')]]);
        }

        $previousId = $this->attachmentId($previousSpec);
        if ($previousId === null || $previousId === $currentId || ! $this->isBoundToGrade($previousId, $gradeId)) {
            return;
        }

        DB::afterCommit(fn () => $this->attachmentService->delete($previousId));
    }

    /**
     * 등급에 묶인 아이콘 첨부를 모두 지웁니다 (등급 삭제 — 커밋 뒤).
     *
     * @param  int  $gradeId  등급 ID
     * @return void 반환값 없음
     */
    public function purgeForGrade(int $gradeId): void
    {
        $ids = $this->attachments->getByAttachmentable(MemberGrade::class, $gradeId, MenuIconSpec::ATTACHMENT_COLLECTION)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return;
        }

        DB::afterCommit(function () use ($ids) {
            foreach ($ids as $id) {
                $this->attachmentService->delete($id);
            }
        });
    }
}
