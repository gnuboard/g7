<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Http\Resources\BaseApiCollection;
use App\Http\Resources\Traits\HasAbilityCheck;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Fields\CategoryFields;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Support\CategoryManagerScope;

/**
 * 카테고리 컬렉션 리소스
 *
 * 카테고리 목록을 계층 구조 및 권한 정보와 함께 반환합니다.
 */
class CategoryCollection extends BaseApiCollection
{
    use HasAbilityCheck;

    /**
     * 컬렉션 레벨 능력(can_*) 매핑을 반환합니다.
     *
     * @return array<string, string> 능력 매핑
     */
    protected function abilityMap(): array
    {
        return [
            'can_create' => 'sirsoft-ecommerce.categories.create',
            'can_update' => 'sirsoft-ecommerce.categories.update',
            'can_delete' => 'sirsoft-ecommerce.categories.delete',
        ];
    }

    /**
     * 카테고리 컬렉션을 배열로 변환합니다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<int|string, mixed> 변환된 카테고리 컬렉션 배열
     */
    public function toArray(Request $request): array
    {
        // 분류 추가 항목 값은 트리 전체를 한 번에 읽는다 (분류마다 읽지 않게)
        $fields = app(CategoryFields::class);
        $fields->preload($this->collection);
        // 담당 회원도 트리 전체를 한 번에 읽는다
        $this->preloadManagers($this->collection);

        return [
            'data' => CategoryResource::collection($this->collection),
            'abilities' => $this->resolveAbilitiesFromMap($this->abilityMap(), $request->user()),
            // 분류 폼이 그릴 추가 항목 계약 — 상점 전체에 한 벌이라 목록에 한 번 싣는다
            'extra_field_form' => $fields->formPayload($request->user()),
            // 담당 회원을 바꿀 수 있는가 — 상품 수정 권한을 「전체」 범위로 가진 관리자만(아니면 폼이 칸을 잠근다)
            'can_assign_managers' => CategoryManagerScope::canAssign($request->user()),
        ];
    }

    /**
     * 트리의 모든 분류(하위 포함)에 담당 회원을 한 번에 싣습니다.
     *
     * @param  iterable<Category>  $categories  분류 목록
     * @return void 반환값 없음
     */
    private function preloadManagers(iterable $categories): void
    {
        $nodes = [];
        $walk = function (iterable $items) use (&$walk, &$nodes): void {
            foreach ($items as $category) {
                if (! $category instanceof Category || isset($nodes[spl_object_id($category)])) {
                    continue;
                }
                $nodes[spl_object_id($category)] = $category;
                if ($category->relationLoaded('children')) {
                    $walk($category->children);
                }
            }
        };
        $walk($categories);

        if ($nodes !== []) {
            (new EloquentCollection(array_values($nodes)))->loadMissing('managers');
        }
    }
}
