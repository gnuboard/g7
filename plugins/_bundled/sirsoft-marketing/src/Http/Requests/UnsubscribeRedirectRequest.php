<?php

namespace Plugins\Sirsoft\Marketing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 메일 헤더 수신거부 주소를 GET 으로 연 요청 (오래된 메일 앱) — 확인 화면으로 보낼 뿐 상태를 바꾸지 않는다.
 *
 * 쿼리(u, c, sig)는 검증하지 않고 그대로 확인 화면에 넘긴다. 값이 틀리면 확인 화면이 「유효하지 않은 링크」를 보인다.
 */
class UnsubscribeRedirectRequest extends FormRequest
{
    /**
     * 요청 권한을 판정합니다 (공개 경로라 누구나).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다 (검증하지 않음).
     *
     * @return array<string, mixed> 빈 규칙
     */
    public function rules(): array
    {
        return [];
    }
}
