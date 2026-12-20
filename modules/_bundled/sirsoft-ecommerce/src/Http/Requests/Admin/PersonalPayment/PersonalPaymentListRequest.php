<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;

/**
 * 개인결제 관리자 목록 요청
 */
class PersonalPaymentListRequest extends FormRequest
{
    /**
     * 권한은 라우트 미들웨어(`personal-payments.read`)가 본다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 쉼표로 이은 배열 값을 배열로 풉니다. (쿼리 문자열 호환)
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        foreach (['status', 'payment_method'] as $key) {
            $value = $this->input($key);
            if (is_string($value)) {
                $this->merge([$key => array_values(array_filter(explode(',', $value)))]);
            }
        }
    }

    /**
     * 검증 규칙 (필터 `sirsoft-ecommerce.personal_payment.list_validation_rules`)
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return HookManager::applyFilters('sirsoft-ecommerce.personal_payment.list_validation_rules', [
            'status' => ['nullable', 'array'],
            'status.*' => ['string', Rule::in(PersonalPaymentStatusEnum::values())],
            'payment_method' => ['nullable', 'array'],
            'payment_method.*' => ['string', 'max:50'],
            'date_type' => ['nullable', Rule::in(['created_at', 'expires_at', 'paid_at'])],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'search_field' => ['nullable', Rule::in(['all', 'payment_number', 'recipient_name', 'recipient_phone', 'member_email', 'title', 'order_number'])],
            'search_keyword' => ['nullable', 'string', 'max:100'],
            'user_uuid' => ['nullable', 'string', 'max:64'],
            'order_link' => ['nullable', Rule::in(['all', 'linked', 'unlinked'])],
            'recipient_type' => ['nullable', Rule::in(['all', 'member', 'guest'])],
            'sort' => ['nullable', Rule::in(['created_at_desc', 'created_at_asc', 'amount_desc', 'amount_asc', 'expires_at_asc'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ], $this);
    }

    /**
     * 검증 오류 문구에 쓰는 필드 표시명을 반환합니다.
     *
     * @return array<string, string> 필드 키 → 표시명
     */
    public function attributes(): array
    {
        return [
            'status' => __('sirsoft-ecommerce::validation.personal_payment.attributes.status'),
            'status.*' => __('sirsoft-ecommerce::validation.personal_payment.attributes.status'),
            'payment_method' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_method'),
            'payment_method.*' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_method'),
            'date_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.date_type'),
            'start_date' => __('sirsoft-ecommerce::validation.personal_payment.attributes.start_date'),
            'end_date' => __('sirsoft-ecommerce::validation.personal_payment.attributes.end_date'),
            'min_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.min_amount'),
            'max_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.max_amount'),
            'search_field' => __('sirsoft-ecommerce::validation.personal_payment.attributes.search_field'),
            'search_keyword' => __('sirsoft-ecommerce::validation.personal_payment.attributes.search_keyword'),
            'user_uuid' => __('sirsoft-ecommerce::validation.personal_payment.attributes.user_uuid'),
            'order_link' => __('sirsoft-ecommerce::validation.personal_payment.attributes.order_link'),
            'recipient_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.recipient_type'),
            'sort' => __('sirsoft-ecommerce::validation.personal_payment.attributes.sort'),
        ];
    }
}
