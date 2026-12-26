<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Http\Requests;

use App\Support\ScreenUrl;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Plugins\Sirsoft\PayNhnkcp\Support\ShopRedirectUrl;

// audit:allow formrequest-attribute-label-coverage reason: KCP 결제창이 보내는 고정 스키마 콜백이라 검증 실패 문구를 화면에 내지 않는다 — failedValidation() 이 오류 키만 기록하고 결제 실패 화면(error=invalid_params)으로 보내므로 필드 라벨이 쓰이지 않는다

/**
 * KCP 결제 승인 콜백 요청 검증
 *
 * POST /plugins/sirsoft-pay_nhnkcp/payment/callback
 *
 * KCP가 브라우저를 통해 POST 방식으로 전달하는 파라미터입니다.
 */
class AuthCallbackRequest extends FormRequest
{
    private const PLUGIN_IDENTIFIER = 'sirsoft-pay_nhnkcp';

    /**
     * 콜백 요청 인가 — 외부 PG 호출이라 항상 true
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * KCP 콜백 페이로드 검증 규칙
     *
     * @return array<string, mixed> Laravel 검증 규칙
     */
    public function rules(): array
    {
        return [
            'res_cd' => ['present', 'nullable', 'string'],
            'res_msg' => ['nullable', 'string'],
            'enc_data' => ['nullable', 'string'],
            'enc_info' => ['nullable', 'string'],
            // 결제창이 돌려주는 요청 코드 — REST 승인 필수값(임의 수정 불가), 기존 방식은 쓰지 않는다
            'tran_cd' => ['nullable', 'string', 'regex:/^[0-9]{8}$/'],
            'tno' => ['nullable', 'string'],
            'ordr_idxx' => ['required', 'string'],
            // 결제창이 인증한 상점 코드 — 에스크로 결제창이면 에스크로 site_cd. 승인 site_cd 는 설정 값과 같을 때만 따른다
            'site_cd' => ['nullable', 'string', 'max:10'],
            'good_mny' => ['nullable', 'numeric', 'min:1'],
            'use_pay_method' => ['nullable', 'string'],
            'param_opt_1' => ['nullable', 'string', 'max:50'],
            // 모바일 가상계좌 세션 nonce (승인키 발급 시점에 실어 보낸 값을 KCP 가 되돌려준다)
            'param_opt_2' => ['nullable', 'string', 'max:50'],
            'nhnkcp_easy_pay_method' => ['nullable', 'string', 'max:50'],
            // 모바일 SmartPhone Pay 가상계좌 콜백 (enc_data 없이 평문 전달)
            // KCP가 보내는 변종 키 모두 허용 — handleVbankIssued 에서 우선순위로 처리
            'bankname' => ['nullable', 'string'],
            'bank_name' => ['nullable', 'string'],
            'account' => ['nullable', 'string'],
            'depositor' => ['nullable', 'string'],
            'account_holder' => ['nullable', 'string'],
            'va_date' => ['nullable', 'string'],
            'vnbank_expire_date' => ['nullable', 'string'],
        ];
    }

    /**
     * 검증 실패를 기록하고 사이트 주소 기준 결제 실패 화면으로 보냅니다.
     *
     * 입력값은 결제 정보를 담을 수 있어 키 이름만 기록한다.
     *
     * @param  Validator  $validator  실패한 검증기
     * @return void 반환값 없음
     *
     * @throws HttpResponseException 결제 실패 화면으로의 302 (`error=invalid_params`)
     */
    protected function failedValidation(Validator $validator): void
    {
        Log::warning('KCP: authCallback validation failed', [
            'errors' => $validator->errors()->toArray(),
            'input' => array_keys($this->all()),
        ]);

        $settings = plugin_settings(self::PLUGIN_IDENTIFIER);
        // 보안: 요청 Host 가 아니라 사이트 주소 기준 절대 URL
        $baseUrl = ScreenUrl::toAbsolute(ShopRedirectUrl::resolve($settings['redirect_fail_url'] ?? ShopRedirectUrl::DEFAULT_FAIL_URL));
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        throw new HttpResponseException(
            redirect($baseUrl.$separator.http_build_query(['error' => 'invalid_params']))
        );
    }
}
