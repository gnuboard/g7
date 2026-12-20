<?php

namespace Modules\Sirsoft\Board\Http\Resources;

use App\Http\Resources\BaseApiResource;
use App\Support\ScreenUrl;
use Illuminate\Http\Request;
use Modules\Sirsoft\Board\Models\BoardGroup;
use Modules\Sirsoft\Board\Services\BoardGroupService;

/**
 * 게시판 그룹 리소스 (관리자)
 *
 * 목록 행: 게시판 수·명단 수·그룹 관리자 수(집계가 있으면), 그룹 메인 주소, abilities(can_update·can_delete·
 * can_manage_access·can_manage_admins). 상세(`detail` 추가 속성)는 명단·관리자·소속 게시판을 더 싣는다.
 *
 * @property BoardGroup $resource
 */
class BoardGroupResource extends BaseApiResource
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
            'id' => $group->id,
            'slug' => $group->slug,
            'name' => $group->name,
            'localized_name' => $group->getLocalizedName(),
            'description' => $group->description,
            'display_order' => (int) $group->display_order,
            'is_active' => (bool) $group->is_active,
            'use_access_restriction' => (bool) $group->use_access_restriction,
            'boards_count' => (int) ($this->aggregate('boards_count') ?? 0),
            'access_entries_count' => (int) ($this->aggregate('access_entries_count') ?? 0),
            'admins_count' => (int) ($group->getAttribute('admins_count') ?? 0),
            'main_url' => '/boards/group/'.$group->slug,
            // 「주소 복사」가 그대로 붙여 넣을 절대 주소 — 「사용자 화면 URL」 설정·주소 필터를 따른다(알림 링크와 같은 규칙)
            'main_absolute_url' => ScreenUrl::toAbsoluteForLinks('/boards/group/'.$group->slug),
            ...$this->formatTimestamps(),
            'abilities' => app(BoardGroupService::class)->abilitiesFor($group),
        ];
    }
}
