<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;

/**
 * 개인결제 결제 시작 요청 (공개 — 링크 토큰이 권한이다)
 */
class PayPersonalPaymentRequest extends FormRequest
{
    /**
     * 링크 토큰 확인은 서비스가 한다.
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'payment_method' => ['nullable', 'string', 'max:50'],
            'expected_amount' => ['required', 'numeric', 'min:0'],
            'mileage_amount' => ['nullable', 'integer', 'min:0'],
            'cash_receipt' => ['nullable', 'array'],
            'cash_receipt.type' => ['nullable', Rule::in(['income', 'expense'])],
            'cash_receipt.identifier_type' => ['nullable', Rule::in(['phone', 'business', 'card'])],
            'cash_receipt.identifier' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\-]*$/'],
            'depositor_name' => ['nullable', 'string', 'max:100'],
            'bank_account' => ['nullable', 'string', 'max:50'],
            ...$this->guestPrivacyRules(),
        ];
    }

    /**
     * 비회원 개인결제의 개인정보 수집·이용 동의 규칙을 반환합니다. (비회원 주문 `CreateOrderRequest` 와 같은 규칙)
     *
     * 받는 사람이 비회원이고 운영자가 동의 문구를 적어 둔 상점만 받는다. 화면이 보여 준 글(`guest_privacy_text`)이 지금
     * 문구와 다르면 거절한다 — 화면을 연 뒤 문구가 바뀌면 고객이 보지 않은 글에 동의한 것으로 남는다. 토큰이 무효면 규칙을
     * 걸지 않는다(컨트롤러가 404 로 답한다 — 존재 여부를 흘리지 않는다).
     *
     * @return array<string, array<int, mixed>> 검증 규칙 (동의를 받지 않으면 빈 배열)
     */
    private function guestPrivacyRules(): array
    {
        $checkout = app(PersonalPaymentCheckoutService::class);
        $payment = $checkout->findByToken((string) $this->route('token'));
        $text = $payment !== null ? $checkout->guestPrivacyConsentText($payment) : null;

        if ($text === null) {
            return [];
        }

        return [
            'guest_privacy_agreed' => ['bail', 'accepted', function (string $attribute, mixed $value, \Closure $fail) use ($text): void {
                $shown = $this->input('guest_privacy_text');
                if ($shown !== null && (! is_string($shown) || Str::trim($shown) !== $text)) {
                    $fail(__('sirsoft-ecommerce::validation.order.guest_privacy_text_changed'));
                }
            }],
        ];
    }

    /**
     * 검증 오류 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'guest_privacy_agreed.accepted' => __('sirsoft-ecommerce::validation.order.guest_privacy_agreed_required'),
        ];
    }

    /**
     * 사용자 정의 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'payment_method' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_method'),
            'expected_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.expected_amount'),
            'mileage_amount' => __('sirsoft-ecommerce::validation.personal_payment.attributes.mileage_amount'),
            'cash_receipt' => __('sirsoft-ecommerce::validation.personal_payment.attributes.cash_receipt'),
            'cash_receipt.type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.receipt_type'),
            'cash_receipt.identifier_type' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier_type'),
            'cash_receipt.identifier' => __('sirsoft-ecommerce::validation.personal_payment.attributes.identifier'),
            'depositor_name' => __('sirsoft-ecommerce::validation.personal_payment.attributes.depositor_name'),
            'bank_account' => __('sirsoft-ecommerce::validation.personal_payment.attributes.bank_account'),
        ];
    }
}
