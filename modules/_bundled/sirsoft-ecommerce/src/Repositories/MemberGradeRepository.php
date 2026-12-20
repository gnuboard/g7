<?php

namespace Modules\Sirsoft\Ecommerce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;

/**
 * 회원 등급 저장소 구현.
 */
class MemberGradeRepository implements MemberGradeRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function all(): Collection
    {
        return MemberGrade::query()->orderByDesc('rank')->get();
    }

    /**
     * {@inheritDoc}
     */
    public function find(int $id): ?MemberGrade
    {
        return MemberGrade::query()->find($id);
    }

    /**
     * {@inheritDoc}
     */
    public function signupDefault(): ?MemberGrade
    {
        return MemberGrade::query()->where('is_signup_default', true)->orderBy('rank')->first()
            ?? MemberGrade::query()->orderBy('rank')->first();
    }

    /**
     * {@inheritDoc}
     */
    public function count(): int
    {
        return MemberGrade::query()->count();
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $data): MemberGrade
    {
        return MemberGrade::query()->create($data);
    }

    /**
     * {@inheritDoc}
     */
    public function update(MemberGrade $grade, array $data): MemberGrade
    {
        $grade->update($data);

        return $grade->fresh();
    }

    /**
     * {@inheritDoc}
     */
    public function delete(MemberGrade $grade): void
    {
        // 등급 할인 규칙은 DB CASCADE 에 맡기지 않고 먼저 명시 삭제한다 (전용 Repository 없는 딸린 행)
        $grade->discountRules()->delete();
        $grade->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function clearSignupDefaultExcept(int $gradeId): void
    {
        MemberGrade::query()->where('id', '!=', $gradeId)->where('is_signup_default', true)->update(['is_signup_default' => false]);
    }

    /**
     * {@inheritDoc}
     */
    public function reorder(array $rankById): void
    {
        if ($rankById === []) {
            return;
        }

        DB::transaction(function () use ($rankById) {
            // 유일 순위 충돌을 피하려 먼저 큰 임시 값으로 옮긴 뒤 최종 값으로
            foreach ($rankById as $id => $rank) {
                MemberGrade::query()->whereKey($id)->update(['rank' => 10000 + (int) $rank]);
            }
            foreach ($rankById as $id => $rank) {
                MemberGrade::query()->whereKey($id)->update(['rank' => (int) $rank]);
            }
        });
    }

    /**
     * {@inheritDoc}
     */
    public function syncDiscountRules(MemberGrade $grade, array $rules): void
    {
        DB::transaction(function () use ($grade, $rules) {
            GradeDiscountRule::query()->where('grade_id', $grade->id)->delete();
            foreach (array_values($rules) as $i => $rule) {
                GradeDiscountRule::query()->create(array_merge($rule, [
                    'grade_id' => $grade->id,
                    'sort_order' => $rule['sort_order'] ?? $i,
                ]));
            }
        });
    }

    /**
     * {@inheritDoc}
     */
    public function replaceProductMinGrade(int $gradeId, ?int $replacementId): int
    {
        // 상품 표는 상품 저장소가 쓰지만, 등급 삭제의 참조 정리는 등급 기준 한 줄 갱신이라 여기서 묶는다
        return DB::table((new Product)->getTable())->where('min_grade_id', $gradeId)->update(['min_grade_id' => $replacementId]);
    }

    /**
     * {@inheritDoc}
     */
    public function countProductsByMinGrade(): array
    {
        return DB::table((new Product)->getTable())
            ->whereNotNull('min_grade_id')
            ->whereNull('deleted_at')
            ->groupBy('min_grade_id')
            ->selectRaw('min_grade_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'min_grade_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
