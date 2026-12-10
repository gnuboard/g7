<?php

namespace Modules\Sirsoft\Board\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 회원의 공개 게시글 통계 조회 요청 (GET /users/{user}/posts/stats).
 *
 * 입력 값은 없다. 인증 없이 열리고, 토큰이 있으면 보는 사람을 판정해 프로필을 비공개로 한 회원의 통계는
 * 본인에게만 보인다(코어 7.2.2).
 */
class UserPostsStatsRequest extends FormRequest
{
    /**
     * 요청 권한을 판정합니다 (공개 API 라 누구나 — 비공개 판정은 컨트롤러가 한다).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다 (입력 값 없음).
     *
     * @return array<string, mixed> 빈 규칙
     */
    public function rules(): array
    {
        return [];
    }
}
