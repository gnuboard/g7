<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\PersonalPayment;

use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;

/**
 * 개인결제 일괄 처리 요청 (D10 — 링크 보내기·취소·삭제·기한 연장, 최대 100건)
 */
class PersonalPaymentBulkRequest extends FormRequest
{
    /**
     * 권한은 라우트 미들웨어가 본다.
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
            'payment_numbers' => ['required', 'array', 'min:1', 'max:'.PersonalPaymentService::BULK_LIMIT],
            'payment_numbers.*' => ['string', 'max:50'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string', Rule::in(['mail', 'sms', 'alimtalk'])],
            'expires_at' => ['nullable', 'string', 'max:25'],
            'preview' => ['nullable', 'boolean'],
        ];
    }

    /**
     * 동작별 추가 검증 (보내기 = 채널 1개 이상, 기한 연장 = 지금 이후·최대 90일)
     *
     * @param  Validator  $validator  검증기
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $action = (string) $this->route('action', '');

            if ($action === 'send' && empty($this->input('channels')) && ! $this->boolean('preview')) {
                $v->errors()->add('channels', __('sirsoft-ecommerce::validation.personal_payment.channels_required'));
            }

            if ($action === 'extend' && ! $this->boolean('preview')) {
                $value = (string) $this->input('expires_at', '');
                try {
                    $at = Carbon::parse($value, TimezoneHelper::getSiteTimezone() ?: 'UTC');
                } catch (\Throwable) {
                    $v->errors()->add('expires_at', __('sirsoft-ecommerce::validation.personal_payment.expires_at_invalid'));

                    return;
                }

                if ($value === '' || $at->isPast()) {
                    $v->errors()->add('expires_at', __('sirsoft-ecommerce::validation.personal_payment.expires_at_past'));
                } elseif ($at->gt(now()->addDays(PersonalPaymentService::MAX_EXTEND_DAYS)->endOfDay())) {
                    $v->errors()->add('expires_at', __('sirsoft-ecommerce::validation.personal_payment.expires_at_extend_limit', ['days' => PersonalPaymentService::MAX_EXTEND_DAYS]));
                }
            }
        });
    }

    /**
     * 사용자 정의 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'payment_numbers' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_numbers'),
            'payment_numbers.*' => __('sirsoft-ecommerce::validation.personal_payment.attributes.payment_numbers'),
            'channels' => __('sirsoft-ecommerce::validation.personal_payment.attributes.channels'),
            'channels.*' => __('sirsoft-ecommerce::validation.personal_payment.attributes.channels'),
            'expires_at' => __('sirsoft-ecommerce::validation.personal_payment.attributes.expires_at'),
            'preview' => __('sirsoft-ecommerce::validation.personal_payment.attributes.preview'),
        ];
    }
}
