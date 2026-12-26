<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;

/**
 * 기획전 분류 Repository 인터페이스
 */
interface ExhibitionCategoryRepositoryInterface
{
    /**
     * 분류를 순서대로 조회합니다.
     *
     * @param  bool  $onlyActive  사용 중인 것만
     * @return Collection<int, ExhibitionCategory> 분류
     */
    public function all(bool $onlyActive = false): Collection;

    /**
     * ID 로 조회합니다.
     *
     * @param  int  $id  분류 ID
     * @return ExhibitionCategory|null 분류
     */
    public function findById(int $id): ?ExhibitionCategory;

    /**
     * 분류를 만듭니다 (맨 끝 순서).
     *
     * @param  array<string, mixed>  $data  칸 값
     * @return ExhibitionCategory 분류
     */
    public function create(array $data): ExhibitionCategory;

    /**
     * 분류를 고칩니다.
     *
     * @param  ExhibitionCategory  $category  분류
     * @param  array<string, mixed>  $data  칸 값
     * @return ExhibitionCategory 고친 분류
     */
    public function update(ExhibitionCategory $category, array $data): ExhibitionCategory;

    /**
     * 분류를 지웁니다.
     *
     * @param  ExhibitionCategory  $category  분류
     * @return bool 지웠으면 true
     */
    public function delete(ExhibitionCategory $category): bool;

    /**
     * 보낸 ID 순서로 순서를 다시 매깁니다.
     *
     * @param  array<int, int>  $ids  분류 ID (배열 순서가 탭 순서)
     * @return void 반환값 없음
     */
    public function reorder(array $ids): void;
}
