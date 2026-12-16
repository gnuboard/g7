<?php

namespace Plugins\Sirsoft\Marketing\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Plugins\Sirsoft\Marketing\Support\UnsubscribePage;

/**
 * 수신 거부 단독 화면의 요청 검증 — 규칙은 API 와 같고, 실패하면 JSON 대신 「잘못된 링크」 화면을 보인다.
 *
 * @since 1.1.7
 */
class UnsubscribePageRequest extends UnsubscribeRequest
{
    /**
     * 검증 실패를 「잘못된 링크」 화면 403 으로 돌려줍니다.
     *
     * @param  Validator  $validator  검증기
     * @return void
     *
     * @throws HttpResponseException 언제나 403 화면으로 중단한다
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(UnsubscribePage::invalid());
    }
}
