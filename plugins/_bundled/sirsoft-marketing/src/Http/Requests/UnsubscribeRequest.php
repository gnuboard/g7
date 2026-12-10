<?php

namespace Plugins\Sirsoft\Marketing\Http\Requests;

use App\Helpers\ResponseHelper;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Plugins\Sirsoft\Marketing\Services\UnsubscribeService;

/**
 * 수신거부 요청 검증.
 *
 * 값은 쿼리(메일 앱의 헤더 원클릭 POST)나 본문(확인 화면의 버튼)으로 온다 — 둘 다 같은 키 `u`, `c`, `sig` 다.
 * 원클릭 본문 `List-Unsubscribe=One-Click` 은 있어도 없어도 된다.
 *
 * 형식 오류도 서명 불일치와 같은 403 과 같은 문구로 돌려준다 — 응답 차이로 회원 존재나 검사 단계를 캐내지 못하게 한다.
 *
 * @since 1.1.6
 */
class UnsubscribeRequest extends FormRequest
{
    /**
     * 공개 경로라 누구나 요청할 수 있다 (서명이 권한이다).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, array<int, string>> 검증 규칙
     */
    public function rules(): array
    {
        return [
            'u' => ['required', 'string', 'uuid'],
            'c' => ['required', 'string', 'in:'.UnsubscribeService::CHANNEL],
            'sig' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
        ];
    }

    /**
     * 검증 항목 이름을 반환합니다 (오류 문구에 키가 그대로 나가지 않게).
     *
     * @return array<string, string> 항목 키 => 이름
     */
    public function attributes(): array
    {
        return [
            'u' => __('sirsoft-marketing::messages.unsubscribe_attributes.u'),
            'c' => __('sirsoft-marketing::messages.unsubscribe_attributes.c'),
            'sig' => __('sirsoft-marketing::messages.unsubscribe_attributes.sig'),
        ];
    }

    /**
     * 검증 실패를 「유효하지 않은 링크」 403 으로 돌려줍니다.
     *
     * @param  Validator  $validator  검증기
     * @return void
     *
     * @throws HttpResponseException 언제나 403 응답으로 중단한다
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            ResponseHelper::error('sirsoft-marketing::messages.unsubscribe_invalid', 403)
        );
    }
}
