<?php

namespace Modules\Sirsoft\Ecommerce\Rules;

use App\Rules\MenuIconSpecRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeBadgeIconService;

/**
 * 회원등급 배지 아이콘 검증 — 코어 메뉴 아이콘 규칙(MenuIconSpecRule)에, 이미 이 등급에 묶인 업로드 첨부를
 * 그대로 다시 보내는 왕복을 더해 받는다(코어 규칙은 메뉴에 묶인 첨부만 왕복으로 인정한다).
 */
class MemberGradeBadgeIcon implements ValidationRule
{
    /**
     * MemberGradeBadgeIcon 생성자
     *
     * @param  int|null  $gradeId  수정 대상 등급 ID (생성이면 null)
     */
    public function __construct(private readonly ?int $gradeId) {}

    /**
     * 검증을 실행합니다.
     *
     * @param  string  $attribute  필드명
     * @param  mixed  $value  검증 값
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $icons = app(MemberGradeBadgeIconService::class);
        $attachmentId = $icons->attachmentId($value);
        if ($attachmentId !== null && $icons->isBoundToGrade($attachmentId, $this->gradeId)) {
            return;
        }

        (new MenuIconSpecRule(null))->validate($attribute, $value, $fail);
    }
}
