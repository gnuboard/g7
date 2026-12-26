<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Models\BoardGroup;

/**
 * 게시판 그룹 리소스 (사용자 — slug·이름·설명만)
 *
 * @property BoardGroup $resource
 */
class PublicBoardGroupResource extends BaseApiResource
{
    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 응답 배열
     */
    public function toArray(Request $request): array
    {
        /** @var BoardGroup $group */
        $group = $this->resource;

        return [
            'slug' => $group->slug,
            'name' => $group->getLocalizedName(),
            'description' => $group->getLocalizedDescription(),
            'display_order' => (int) $group->display_order,
        ];
    }
}
