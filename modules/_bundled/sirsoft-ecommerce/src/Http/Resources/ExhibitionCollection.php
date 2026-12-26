<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiCollection;
use App\Http\Resources\Traits\HasAbilityCheck;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 관리자 기획전 목록 컬렉션
 */
class ExhibitionCollection extends BaseApiCollection
{
    use HasAbilityCheck;

    /**
     * 모으는 리소스.
     *
     * @var string
     */
    public $collects = ExhibitionResource::class;

    /**
     * 컬렉션 레벨 능력(can_*) 매핑을 반환합니다.
     *
     * @return array<string, string> 능력 매핑
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-ecommerce.exhibitions.create',
            'can_update' => 'sirsoft-ecommerce.exhibitions.update',
            'can_delete' => 'sirsoft-ecommerce.exhibitions.delete',
            'can_edit_discount' => 'sirsoft-ecommerce.exhibitions.discount',
        ];
    }

    /**
     * 컬렉션을 배열로 변환합니다.
     *
     * @param  Request  $request  요청
     * @return array<int|string, mixed> 목록
     */
    public function toArray(Request $request): array
    {
        $result = [
            'data' => $this->collection,
            'abilities' => $this->resolveAbilitiesFromMap($this->abilityMap(), $request->user()),
        ];

        if ($this->resource instanceof LengthAwarePaginator) {
            $result['pagination'] = [
                'current_page' => $this->resource->currentPage(),
                'last_page' => $this->resource->lastPage(),
                'per_page' => $this->resource->perPage(),
                'total' => $this->resource->total(),
                'from' => $this->resource->firstItem(),
                'to' => $this->resource->lastItem(),
                'has_more_pages' => $this->resource->hasMorePages(),
            ];
        }

        return $result;
    }
}
