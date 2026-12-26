<?php

namespace Modules\Sirsoft\Ecommerce\Contracts;

use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 회원 등급 공개 읽기 창구.
 *
 * 다른 확장이 회원 등급을 읽을 때 쓴다. 등급 표는 이커머스 소유이며 쓰기는 공개하지 않는다.
 * 산정 결과 개입은 필터 `sirsoft-ecommerce.member_grade.resolve`, 변경 통지는 액션 `member_grade.after_change`.
 */
interface MemberGradeDirectory
{
    /**
     * 회원의 지금 등급 (행이 없으면 가입 등급, 비회원 null).
     *
     * @param  int|null  $userId  회원 ID
     * @return MemberGrade|null 등급
     */
    public function gradeOf(?int $userId): ?MemberGrade;

    /**
     * 모든 등급 (순위 높은 순).
     *
     * @return Collection<int, MemberGrade> 등급
     */
    public function all(): Collection;
}
