<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

/**
 * 공개 상품 라벨 리소스 — 라벨 상품 목록 화면의 머리 줄과 목록의 라벨 칩 줄이 쓴다
 */
class PublicProductLabelResource extends BaseApiResource
{
    /**
     * 주소 이름·현재 언어 이름·색만 싣습니다.
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 라벨 정보
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->resource->getLocalizedName(),
            'color' => $this->color,
        ];
    }
}
