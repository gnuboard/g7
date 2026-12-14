<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

/**
 * 기획전 분류 리소스 — 관리자 [분류 관리] 창과 사용자 목록 분류 탭
 */
class ExhibitionCategoryResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 분류
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'name_localized' => $this->getLocalizedName(),
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'exhibitions_count' => $this->exhibitions_count !== null ? (int) $this->exhibitions_count : null,
        ];
    }
}
