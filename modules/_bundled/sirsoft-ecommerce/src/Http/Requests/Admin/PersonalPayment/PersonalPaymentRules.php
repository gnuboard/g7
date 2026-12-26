<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentTaxTypeEnum;

/**
 * 개인결제 작성·수정 공용 검증 규칙
 *
 * 형식만 여기서 본다 — 「지금 고를 수 있는 결제수단인가」·「있는 회원·주문인가」처럼 설정·데이터에 기대는 판정은
 * 서비스가 422 로 돌려준다(작성 화면이 그 응답의 `field` 로 칸 오류를 그린다).
 */
trait PersonalPaymentRules
{
    /**
     * 작성·수정 공용 규칙을 반환합니다.
     *
     * @return array<string, mixed> 규칙
     */
    protected function paymentRules(): array
    {
        return [
            'recipient_type' => ['required', Rule::in(['member', 'guest'])],
            'user_uuid' => ['required_if:recipient_type,member', 'nullable', 'string', 'max:64'],
            'recipient_name' => ['required', 'string', 'max:100'],
            'recipient_phone' => ['required', 'string', 'regex:/^[0-9\-\s+()]{9,20}$/'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'recipient_locale' => ['nullable', 'string', Rule::in(config('app.supported_locales', ['ko', 'en']))],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['nullable', 'string', 'max:5000'],
            'amount' => ['required', 'integer', 'min:100', 'max:100000000'],
            'tax_type' => ['required', Rule::enum(PersonalPaymentTaxTypeEnum::class)],
            'expires_at' => ['required', 'string', 'max:25'],
            'allowed_payment_methods' => ['required', 'array', 'min:1'],
            'allowed_payment_methods.*' => ['string', 'max:50'],
            'order_number' => ['nullable', 'string', 'max:50'],
            'admin_memo' => ['nullable', 'string', 'max:2000'],
            'allow_mileage_use' => ['nullable', 'boolean'],
            'mileage_earn_amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /**
     * 날짜 형식과 「지금 이후」·「최대 90일」을 봅니다.
     *
     * @param  Validator  $validator  검증기
     * @return void
     */
    protected function validateExpiresAt(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $value = (string) $this->input('expires_at', '');

            if ($value === '' || $v->errors()->has('expires_at')) {
                return;
            }

            try {
                $at = Carbon::parse($value, TimezoneHelper::getSiteTimezone() ?: 'UTC');
            } catch (\Throwable) {
                $v->errors()->add('expires_at', __('sirsoft-ecommerce::validation.personal_payment.expires_at_invalid'));

                return;
            }

            if ($at->isPast()) {
                $v->errors()->add('expires_at', __('sirsoft-ecommerce::validation.personal_payment.expires_at_past'));
            } elseif ($at->gt(now()->addDays(366))) {
                $v->errors()->add('expires_at', __('sirsoft-ecommerce::validation.personal_payment.expires_at_too_far'));
            }

            $earn = $this->input('mileage_earn_amount');
            if ($earn !== null && is_numeric($earn) && is_numeric($this->input('amount')) && (int) $earn > (int) $this->input('amount')) {
                $v->errors()->add('mileage_earn_amount', __('sirsoft-ecommerce::validation.personal_payment.mileage_earn_exceeds_amount'));
            }
        });
    }

    /**
     * 조건부 필수 안내 — 기본 문구는 고른 값의 내부 이름(limited·member …)을 그대로 보인다.
     *
     * @return array<string, string> 문구
     */
    public function messages(): array
    {
        return [
            'user_uuid.required_if' => __('sirsoft-ecommerce::validation.personal_payment.member_required'),
        ];
    }

    /**
     * 사용자 정의 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return $this->paymentAttributes();
    }

    /**
     * 작성·수정 공용 필드의 검증 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 → 표시명
     */
    protected function paymentAttributes(): array
    {
        return [
            'recipient_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.recipient_type'),
            'user_uuid' => __('sirsoft-ecommerce::validation.personal_payment.attributes.user_uuid'),
            'recipient_name' => __('sirsoft-ecommerce::validation.personal_payment.attributes.recipient_name'),
            'recipient_phone' => __('sirsoft-ecommerce::validation.personal_payment.attributes.recipient_phone'),
            'recipient_email' => __('sirsoft-ecommerce::validation.personal_payment.attributes.recipient_email'),
            'title' => __('sirsoft-ecommerce::validation.personal_payment.attributes.title'),
            'content' => __('sirsoft-ecommerce::validation.personal_payment.attributes.content'),
            'amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.amount'),
            'tax_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.tax_type'),
            'expires_at' => __('sirsoft-ecommerce::validation.personal_payment.attributes.expires_at'),
            'allowed_payment_methods' => __('sirsoft-ecommerce::validation.personal_payment.attributes.allowed_payment_methods'),
            'allowed_payment_methods.*' => __('sirsoft-ecommerce::validation.personal_payment.attributes.allowed_payment_methods'),
            'order_number' => __('sirsoft-ecommerce::validation.personal_payment.attributes.order_number'),
            'admin_memo' => __('sirsoft-ecommerce::validation.personal_payment.attributes.admin_memo'),
            'mileage_earn_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.mileage_earn_amount'),
        ];
    }
}
