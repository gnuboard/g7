<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiCollection;
use App\Http\Resources\Traits\HasAbilityCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;

/**
 * 상품 라벨 컬렉션 리소스
 *
 * 라벨 목록을 abilities와 함께 반환합니다.
 */
class ProductLabelCollection extends BaseApiCollection
{
    use HasAbilityCheck;

    /**
     * The resource that this resource collects.
     *
     * @var string
     */
    public $collects = ProductLabelResource::class;

    /**
     * 컬렉션 레벨 능력(can_*) 매핑을 반환합니다.
     *
     * @return array<string, string> 능력 매핑
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-ecommerce.product-labels.create',
            'can_update' => 'sirsoft-ecommerce.product-labels.update',
            'can_delete' => 'sirsoft-ecommerce.product-labels.delete',
        ];
    }

    /**
     * 컬렉션을 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<int|string, mixed> 변환된 컬렉션 배열
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection,
            // 라벨 상품 목록 주소의 앞부분 — 등록 창이 주소 이름을 붙여 미리 보여 준다
            'site_url_base' => Str::beforeLast(EcommerceScreenUrl::label('slug', absolute: true), 'slug'),
            'abilities' => $this->resolveAbilitiesFromMap($this->abilityMap(), $request->user()),
        ];
    }
}
