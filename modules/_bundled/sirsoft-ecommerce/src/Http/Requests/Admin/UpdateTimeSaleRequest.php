<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

use App\Extension\HookManager;

/**
 * 타임세일 수정 요청 — 생성과 같은 규칙.
 */
class UpdateTimeSaleRequest extends StoreTimeSaleRequest
{
    /**
     * 검증 규칙
     *
     * @return array<string, mixed> 규칙
     */
    public function rules(): array
    {
        $rules = parent::rules();

        return HookManager::applyFilters('sirsoft-ecommerce.time_sale.update_validation_rules', $rules, $this);
    }
}
