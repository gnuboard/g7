<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * 개인결제 생성 요청
 */
class StorePersonalPaymentRequest extends FormRequest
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
     * 검증 규칙 (필터 `sirsoft-ecommerce.personal_payment.store_validation_rules`)
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return HookManager::applyFilters('sirsoft-ecommerce.personal_payment.store_validation_rules', $this->paymentRules(), $this);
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
}
