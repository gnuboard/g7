<?php

namespace Modules\Sirsoft\Page\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;
use Modules\Sirsoft\Page\Enums\PlacementEmptyLocale;
use Modules\Sirsoft\Page\Support\PageScreenUrl;

/**
 * 화면 노출 배치 API 리소스 (관리자용) — 관리 탭 목록 한 줄과 페이지 수정 화면의 자리 지정 한 줄.
 *
 * 본문은 싣지 않는다. 목록이 그리는 것은 페이지 제목과 주소, 표시 설정뿐이다.
 */
class PagePlacementResource extends BaseApiResource
{
    /**
     * 항목 설정과 빼기 단추를 여는 근거 — 저장 라우트와 같은 권한이다.
     *
     * @return array<string, string> 능력 키 → 권한 식별자
     */
    protected function abilityMap(): array
    {
        return [
            'can_update' => 'sirsoft-page.pages.update',
        ];
    }

    /**
     * 능력을 페이지 기준으로 판정합니다 — 수정 권한의 소유 범위는 배치가 아니라 그 배치가 올린 페이지에 걸린다.
     *
     * 기본 판정은 리소스 모델(배치)에 범위 검사를 걸어, 범위 제한이 없는 수정 권한자에게도 false 가 나온다.
     * 페이지가 이미 없는 배치는 수정 권한만 있으면 정리할 수 있다(서비스의 판정과 같다).
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<string, bool> 능력 불리언 맵
     */
    protected function resolveAbilities(Request $request): array
    {
        $user = $request->user();
        $page = $this->resource->relationLoaded('page') ? $this->resource->page : null;

        return [
            'can_update' => PermissionHelper::check('sirsoft-page.pages.update', $user)
                && ($page === null || PermissionHelper::checkScopeAccess($page, 'sirsoft-page.pages.update', $user)),
        ];
    }

    /**
     * 리소스를 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<string, mixed> 배치 응답 배열
     */
    public function toArray(Request $request): array
    {
        $page = $this->resource->relationLoaded('page') ? $this->resource->page : null;
        $emptyLocale = $this->empty_locale instanceof PlacementEmptyLocale
            ? $this->empty_locale->value
            : (string) ($this->empty_locale ?? PlacementEmptyLocale::Hide->value);

        return [
            'id' => $this->id,
            'position' => $this->position,
            'page_id' => $this->page_id,
            'page' => $page === null ? null : [
                'id' => $page->id,
                'slug' => $page->slug,
                'title' => $page->getLocalizedTitle(),
                'published' => (bool) $page->published,
                'url' => PageScreenUrl::show((string) $page->slug),
            ],
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'show_title' => (bool) $this->show_title,
            'show_more_link' => (bool) $this->show_more_link,
            'max_height' => $this->max_height,
            'empty_locale' => $emptyLocale,
            ...$this->resourceMeta($request),
        ];
    }
}
