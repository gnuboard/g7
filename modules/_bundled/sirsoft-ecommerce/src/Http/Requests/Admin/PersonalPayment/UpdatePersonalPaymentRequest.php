<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * 개인결제 수정 요청 (생성과 같은 규칙 + 낙관적 잠금 `expected_updated_at`)
 */
class UpdatePersonalPaymentRequest extends FormRequest
{
    use PersonalPaymentRules;

    /**
     * 권한은 라우트 미들웨어(`personal-payments.update`)가 본다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙 (필터 `sirsoft-ecommerce.personal_payment.update_validation_rules`)
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return HookManager::applyFilters('sirsoft-ecommerce.personal_payment.update_validation_rules', $this->paymentRules() + [
            'expected_updated_at' => ['nullable', 'string', 'max:40'],
        ], $this);
    }

    /**
     * 추가 검증
     *
     * @param  Validator  $validator  검증기
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $this->validateExpiresAt($validator);
    }

    /**
     * 검증 오류 문구에 쓰는 필드 표시명을 반환합니다.
     *
     * @return array<string, string> 필드 키 → 표시명
     */
    public function attributes(): array
    {
        return $this->paymentAttributes() + [
            'expected_updated_at' => __('sirsoft-ecommerce::validation.personal_payment.attributes.expected_updated_at'),
        ];
    }
}
