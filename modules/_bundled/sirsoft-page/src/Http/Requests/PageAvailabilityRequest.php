<?php

namespace Modules\Sirsoft\Page\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 주소 열람 가능 여부 조회 요청 — 쉼표로 이은 주소 목록(최대 20개)을 받는다.
 */
class PageAvailabilityRequest extends FormRequest
{
    /**
     * 한 번에 물을 수 있는 주소 수
     */
    public const MAX_PATHS = 20;

    /**
     * 누구나 조회할 수 있습니다.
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
            'paths' => ['required', 'string', 'max:4000', function (string $attribute, mixed $value, Closure $fail): void {
                if (count($this->paths()) > self::MAX_PATHS) {
                    $fail(__('sirsoft-page::validation.availability.paths_max', ['max' => self::MAX_PATHS]));
                }
            }],
        ];
    }

    /**
     * 검증 오류 메시지
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'paths.required' => __('sirsoft-page::validation.availability.paths_required'),
            'paths.string' => __('sirsoft-page::validation.availability.paths_required'),
            'paths.max' => __('sirsoft-page::validation.availability.paths_max', ['max' => self::MAX_PATHS]),
        ];
    }

    /**
     * 받은 주소 목록을 반환합니다(빈 값과 겹친 값은 걷어 낸다).
     *
     * @return array<int, string> 주소 목록
     */
    public function paths(): array
    {
        $raw = is_string($this->input('paths')) ? $this->input('paths') : '';

        return array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), fn (string $path) => $path !== '')));
    }

    /**
     * 검증 오류에 사용할 사용자 친화적 필드명
     *
     * @return array<string, string> 필드명 → 표시 이름
     */
    public function attributes(): array
    {
        return [
            'paths' => __('sirsoft-page::validation.attributes.placement.paths'),
        ];
    }
}
