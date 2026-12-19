<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;

/**
 * 상품 일괄 라벨 붙이기/떼기 요청
 */
class BulkUpdateProductLabelsRequest extends FormRequest
{
    /** 한 번에 고를 수 있는 라벨 수 */
    public const MAX_LABELS = 10;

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
     * 검증 규칙을 반환합니다 (떼기에서는 기간을 보지 않습니다).
     *
     * @return array<string, mixed> 검증 규칙
     */
    public function rules(): array
    {
        $rules = [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', Rule::exists(Product::class, 'id')],
            'action' => ['required', 'string', 'in:attach,detach'],
            'label_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_LABELS],
            'label_ids.*' => ['integer', 'distinct', Rule::exists(ProductLabel::class, 'id')],
            'start_date' => ['exclude_if:action,detach', 'nullable', 'date'],
            'end_date' => ['exclude_if:action,detach', 'nullable', 'date', 'after_or_equal:start_date'],
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.product.bulk_label_validation_rules', $rules, $this);
    }

    /**
     * 검증 속성 이름을 반환합니다.
     *
     * @return array<string, string> 속성 이름
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.bulk_label_attributes.'.$key);

        return [
            'ids' => $a('ids'),
            'ids.*' => $a('ids'),
            'action' => $a('action'),
            'label_ids' => $a('label_ids'),
            'label_ids.*' => $a('label_ids'),
            'start_date' => $a('start_date'),
            'end_date' => $a('end_date'),
        ];
    }

    /**
     * 검증 문구를 반환합니다.
     *
     * @return array<string, string> 검증 문구
     */
    public function messages(): array
    {
        return [
            'ids.required' => __('sirsoft-ecommerce::validation.bulk.ids_required'),
            'label_ids.required' => __('sirsoft-ecommerce::validation.product.bulk.label_ids_required'),
            'label_ids.max' => __('sirsoft-ecommerce::validation.product.bulk.label_ids_max'),
            'end_date.after_or_equal' => __('sirsoft-ecommerce::validation.product.bulk.label_period_order'),
        ];
    }
}
