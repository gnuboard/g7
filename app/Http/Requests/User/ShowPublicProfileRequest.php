<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 공개 프로필 조회 요청 (GET /api/users/{user}/profile).
 *
 * 입력 값은 없다. 인증 없이 열리고, 토큰이 있으면 보는 사람을 판정해 본인에게는 비공개 프로필도 전부 보인다(7.2.2).
 */
class ShowPublicProfileRequest extends FormRequest
{
    /**
     * 요청 권한을 판정합니다 (공개 API 라 누구나).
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
