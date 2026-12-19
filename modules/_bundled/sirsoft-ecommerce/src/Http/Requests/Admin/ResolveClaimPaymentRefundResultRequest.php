<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Services\OrderRefundRequestService;

/**
 * 추가결제 건의 PG 환급 결과 불명 처리 요청 (B2-2)
 *
 * 운영자가 PG 관리 화면에서 확인한 결과다 — `settled` 는 시도 금액을 PG 없이 환급으로 기록하고,
 * `not_refunded` 는 표식만 지워 다음 환급이 PG 를 부르게 한다.
 */
class ResolveClaimPaymentRefundResultRequest extends FormRequest
{
    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인 (권한 체크는 라우트의 permission 미들웨어에서 수행)
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 검증 규칙 배열
     */
    public function rules(): array
    {
        return [
            'resolution' => ['required', 'string', Rule::in(OrderRefundRequestService::PG_RESULT_RESOLUTIONS)],
        ];
    }

    /**
     * 검증 오류 메시지 커스터마이징
     *
     * @return array<string, string> 메시지 배열
     */
    public function messages(): array
    {
        return [
            'resolution.required' => __('sirsoft-ecommerce::validation.claims.pg_result_resolution.in'),
            'resolution.in' => __('sirsoft-ecommerce::validation.claims.pg_result_resolution.in'),
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 표시명
     *
     * @return array<string, string> 필드 키 → 표시명
     */
    public function attributes(): array
    {
        return [
            'resolution' => __('sirsoft-ecommerce::validation.request_attributes.pg_result_resolution'),
        ];
    }

    /**
     * 고른 처리를 반환합니다.
     *
     * @return string `settled` | `not_refunded`
     */
    public function resolution(): string
    {
        return (string) $this->validated('resolution');
    }
}
