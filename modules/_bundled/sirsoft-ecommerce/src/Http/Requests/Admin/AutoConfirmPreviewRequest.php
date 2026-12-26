<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 자동 구매확정 미리보기 요청 (`GET admin/settings/auto-confirm-preview?days=`)
 *
 * 설정 화면의 「지금 켜면 다음 실행에 약 N건」 줄이 화면에서 고른 일수로 건수를 센다. 일수가 없으면 저장된 값.
 */
class AutoConfirmPreviewRequest extends FormRequest
{
    /**
     * 사용자가 이 요청을 수행할 권한이 있는지 확인 (권한 체크는 라우트의 permission 미들웨어에서 수행)
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 요청에 적용할 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        return [
            'days' => [
                'nullable',
                'integer',
                'min:'.(int) config('sirsoft-ecommerce.limits.auto_confirm_days_min', 1),
                'max:'.(int) config('sirsoft-ecommerce.limits.auto_confirm_days_max', 90),
            ],
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 => 라벨
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.request_attributes.'.$key);

        return [
            'days' => $a('auto_confirm_days'),
        ];
    }
}
