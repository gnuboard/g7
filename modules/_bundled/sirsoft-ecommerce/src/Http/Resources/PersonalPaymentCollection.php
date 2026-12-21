<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiCollection;
use App\Http\Resources\Traits\HasAbilityCheck;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 개인결제 관리자 목록 (상태 칩 숫자·목록 권한 포함)
 */
class PersonalPaymentCollection extends BaseApiCollection
{
    use HasAbilityCheck;

    public $collects = PersonalPaymentListResource::class;

    /**
     * @param  mixed  $resource  페이지
     * @param  array<string, int>  $statusCounts  상태 칩 숫자
     */
    public function __construct($resource, private array $statusCounts = [])
    {
        parent::__construct($resource);
    }

    /**
     * 목록 권한 매핑
     *
     * @return array<string, string> 권한 매핑
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-ecommerce.personal-payments.update',
            'can_update' => 'sirsoft-ecommerce.personal-payments.update',
            'can_delete' => 'sirsoft-ecommerce.personal-payments.delete',
            'can_refund' => 'sirsoft-ecommerce.personal-payments.refund',
            // [내보내기] 버튼 — 목록 API 가 이미 개인결제 조회 권한을 요구하므로 내보내기 요청 권한 하나로 정한다(주문 목록과 같다)
            // audit:allow abilitymap-permission-matches-route-ssot reason: 이 플래그가 여는 동작은 내보내기 요청 API(POST admin/exports)이고 그 라우트 권한(SSoT)이 exports.create 다
            'can_export' => 'sirsoft-ecommerce.exports.create',
        ];
    }

    /**
     * 응답 배열
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 응답
     */
    public function toArray(Request $request): array
    {
        $abilities = $this->resolveAbilitiesFromMap($this->abilityMap(), $request->user());

        $result = [
            'data' => $this->collection,
            'abilities' => $abilities,
            'meta' => ['status_counts' => $this->statusCounts],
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
