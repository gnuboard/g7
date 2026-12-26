<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;

/**
 * 관리자 기획전 일괄 삭제 요청
 *
 * 본문: `{ids: int[1..100]}` — 없는 기획전이 하나라도 섞이면 아무것도 지우지 않고 422 다.
 */
class BulkDeleteExhibitionsRequest extends FormRequest
{
    /** 한 번에 고를 수 있는 기획전 수 */
    public const MAX_IDS = 100;

    /**
     * 권한은 라우트의 permission 미들웨어가 확인합니다.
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
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_IDS],
            'ids.*' => ['required', 'integer', 'distinct', Rule::exists(Exhibition::class, 'id')],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.exhibition.bulk_delete_validation_rules', $rules, $this);
    }

    /**
     * 검증 오류 메시지를 반환합니다.
     *
     * @return array<string, string> 메시지
     */
    public function messages(): array
    {
        return [
            'ids.required' => __('sirsoft-ecommerce::validation.exhibition.bulk.ids_required'),
            'ids.min' => __('sirsoft-ecommerce::validation.exhibition.bulk.ids_required'),
            'ids.max' => __('sirsoft-ecommerce::validation.exhibition.bulk.ids_max', ['max' => self::MAX_IDS]),
            'ids.*.exists' => __('sirsoft-ecommerce::validation.exhibition.bulk.ids_exists'),
        ];
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        return [
            'ids' => __('sirsoft-ecommerce::validation.exhibition.attributes.ids'),
            'ids.*' => __('sirsoft-ecommerce::validation.exhibition.attributes.exhibition'),
        ];
    }
}
