<?php

namespace App\Http\Requests\Auth;

use App\Extension\HookManager;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 가입·정보 수정 화면의 실시간 중복 확인 요청 (`POST /api/auth/availability`, 7.2.2).
 *
 * @since 7.2.2
 */
class CheckAvailabilityRequest extends FormRequest
{
    /**
     * 누구나 부를 수 있습니다 (비로그인 가입 화면 포함 — 공개 가입이 닫혀 있으면 컨트롤러가 403).
     *
     * @return bool 항상 true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 검증 규칙을 반환합니다.
     *
     * @return array<string, array<int, mixed>> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'field' => ['required', 'string', Rule::in(AvailabilityService::FIELDS)],
            'value' => ['required', 'string', 'max:255'],
        ];

        return HookManager::applyFilters('core.auth.availability_validation_rules', $rules, $this);
    }

    /**
     * 검증 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'field.required' => __('auth.availability.field_invalid'),
            'field.in' => __('auth.availability.field_invalid'),
            'value.required' => __('auth.availability.value_required'),
            'value.max' => __('auth.availability.value_max', ['max' => 255]),
        ];
    }

    /**
     * 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'field' => __('auth.availability.attributes.field'),
            'value' => __('auth.availability.attributes.value'),
        ];
    }
}
