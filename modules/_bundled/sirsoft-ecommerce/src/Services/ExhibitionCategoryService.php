<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionCategoryRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;

/**
 * 기획전 분류 서비스
 *
 * 관리자 기획전 목록의 [분류 관리] 창이 추가·이름·순서·사용 여부·삭제를 한다. 분류를 지우면 그 분류의 기획전은
 * 분류 없음이 된다.
 */
class ExhibitionCategoryService
{
    /**
     * 저장소를 주입받습니다.
     *
     * @param  ExhibitionCategoryRepositoryInterface  $repository  기획전 분류 저장소
     * @param  ExhibitionRepositoryInterface  $exhibitions  기획전 저장소
     */
    public function __construct(
        protected ExhibitionCategoryRepositoryInterface $repository,
        protected ExhibitionRepositoryInterface $exhibitions,
    ) {}

    /**
     * 분류를 순서대로 조회합니다.
     *
     * @param  bool  $onlyActive  사용 중인 것만
     * @return Collection 분류
     */
    public function list(bool $onlyActive = false): Collection
    {
        return $this->repository->all($onlyActive);
    }

    /**
     * ID 로 조회합니다.
     *
     * @param  int  $id  분류 ID
     * @return ExhibitionCategory|null 분류
     */
    public function find(int $id): ?ExhibitionCategory
    {
        return $this->repository->findById($id);
    }

    /**
     * 분류를 만듭니다 (맨 끝).
     *
     * @param  array<string, mixed>  $data  검증된 값 (name·is_active)
     * @return ExhibitionCategory 분류
     */
    public function create(array $data): ExhibitionCategory
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition_category.before_create', $data);
        $data = HookManager::applyFilters('sirsoft-ecommerce.exhibition_category.filter_create_data', $data);

        $category = $this->repository->create(['name' => $data['name'], 'is_active' => (bool) ($data['is_active'] ?? true)]);

        HookManager::doAction('sirsoft-ecommerce.exhibition_category.after_create', $category);

        return $category;
    }

    /**
     * 분류를 고칩니다.
     *
     * @param  ExhibitionCategory  $category  분류
     * @param  array<string, mixed>  $data  검증된 값 (name·is_active)
     * @return ExhibitionCategory 고친 분류
     */
    public function update(ExhibitionCategory $category, array $data): ExhibitionCategory
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition_category.before_update', $category, $data);
        $snapshot = $category->toArray();
        $data = HookManager::applyFilters('sirsoft-ecommerce.exhibition_category.filter_update_data', $data, $category);

        $fields = [];
        foreach (['name', 'is_active'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $key === 'is_active' ? (bool) $data[$key] : $data[$key];
            }
        }
        $category = $this->repository->update($category, $fields);

        HookManager::doAction('sirsoft-ecommerce.exhibition_category.after_update', $category, $snapshot);

        return $category;
    }

    /**
     * 분류를 지웁니다 — 그 분류의 기획전은 분류 없음이 된다.
     *
     * @param  ExhibitionCategory  $category  분류
     * @return void 반환값 없음
     */
    public function delete(ExhibitionCategory $category): void
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition_category.before_delete', $category);
        $id = (int) $category->id;

        DB::transaction(function () use ($category, $id) {
            $this->exhibitions->clearCategory($id);
            $this->repository->delete($category);
        });

        HookManager::doAction('sirsoft-ecommerce.exhibition_category.after_delete', $id);
    }

    /**
     * 보낸 ID 순서로 탭 순서를 다시 매깁니다.
     *
     * @param  array<int, int>  $ids  분류 ID (배열 순서가 탭 순서)
     * @return Collection 순서를 바꾼 분류
     */
    public function reorder(array $ids): Collection
    {
        HookManager::doAction('sirsoft-ecommerce.exhibition_category.before_reorder', $ids);

        DB::transaction(fn () => $this->repository->reorder($ids));

        HookManager::doAction('sirsoft-ecommerce.exhibition_category.after_reorder', $ids);

        return $this->repository->all();
    }
}
