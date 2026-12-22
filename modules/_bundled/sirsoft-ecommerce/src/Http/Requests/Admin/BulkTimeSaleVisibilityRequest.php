<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;

/**
 * 타임세일 일괄 노출 변경 요청 — 목록 아래 일괄 변경 select 의 「노출 켜기·끄기」.
 */
class BulkTimeSaleVisibilityRequest extends FormRequest
{
    /** 한 번에 바꿀 수 있는 최대 건수 (목록 쪽당 최대와 같다) */
    public const MAX_IDS = 100;

    /**
     * 권한 판정은 라우트 미들웨어(time-sales.update)가 한다.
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
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_IDS],
            'ids.*' => ['required', 'integer', 'distinct', Rule::exists(TimeSale::class, 'id')->whereNull('deleted_at')],
            'is_visible' => ['required', 'boolean'],
        ];
    }

    /**
     * 검증 오류 문구에 쓰는 필드 라벨을 반환합니다.
     *
     * @return array<string, string> 필드 키 => 라벨
     */
    public function attributes(): array
    {
        $a = fn (string $key) => __('sirsoft-ecommerce::validation.attributes.time_sale.'.$key);

        return [
            'ids' => $a('ids'),
            'ids.*' => $a('ids'),
            'is_visible' => $a('is_visible'),
        ];
    }
}
