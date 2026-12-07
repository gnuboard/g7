<?php

namespace Modules\Sirsoft\Page\Http\Resources;

use App\Http\Resources\BaseApiCollection;
use Illuminate\Http\Request;

/**
 * 관리 화면 자리 목록 컬렉션 — 자리 정의(서비스가 조립한 배열)와 화면 단위 권한(abilities)을 함께 낸다.
 *
 * 자리 탭의 올리기, 스위치, 순서 바꾸기는 모두 수정 권한 하나로 열고 닫는다. 그 판정을 컨트롤러가 아니라 이 컬렉션의
 * `abilityMap()` 이 맡는다(컬렉션 레벨 abilities 규정).
 */
class PagePlacementPositionCollection extends BaseApiCollection
{
    /**
     * 컬렉션 레벨 능력(can_*) 매핑을 반환합니다.
     *
     * @return array<string, string> 능력 키 => 권한 식별자
     */
    protected function abilityMap(): array
    {
        return [
            'can_update' => 'sirsoft-page.pages.update',
        ];
    }

    /**
     * 자리 목록 응답을 반환합니다.
     *
     * @param  Request  $request  HTTP 요청
     * @return array<string, mixed> 자리 목록(positions)과 화면 단위 권한(abilities)
     */
    public function toArray(Request $request): array
    {
        return [
            'positions' => $this->collection->values()->all(),
            'abilities' => $this->resolveCollectionAbilities($request),
        ];
    }
}
