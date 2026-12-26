<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

/**
 * 회원 등급 수정 요청 — 생성과 같은 규칙, 순위 유일 검사에서 자기 자신을 뺀다.
 */
class UpdateMemberGradeRequest extends StoreMemberGradeRequest
{
    /**
     * 고칠 등급 ID.
     *
     * @return int|null 등급 ID
     */
    protected function gradeId(): ?int
    {
        $id = $this->route('id');

        return $id !== null ? (int) $id : null;
    }
}
