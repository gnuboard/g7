<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;

/**
 * 회원 등급 저장소.
 */
interface MemberGradeRepositoryInterface
{
    /**
     * 모든 등급을 등급 순위 높은 순으로 반환합니다.
     *
     * @return Collection<int, MemberGrade> 등급
     */
    public function all(): Collection;

    /**
     * ID 로 등급을 찾습니다.
     *
     * @param  int  $id  등급 ID
     * @return MemberGrade|null 등급
     */
    public function find(int $id): ?MemberGrade;

    /**
     * 가입 등급을 반환합니다 (없으면 가장 낮은 등급).
     *
     * @return MemberGrade|null 가입 등급
     */
    public function signupDefault(): ?MemberGrade;

    /**
     * 등급 수를 셉니다.
     *
     * @return int 등급 수
     */
    public function count(): int;

    /**
     * 등급을 만듭니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return MemberGrade 만든 등급
     */
    public function create(array $data): MemberGrade;

    /**
     * 등급을 고칩니다.
     *
     * @param  MemberGrade  $grade  등급
     * @param  array<string, mixed>  $data  값
     * @return MemberGrade 고친 등급
     */
    public function update(MemberGrade $grade, array $data): MemberGrade;

    /**
     * 등급을 지웁니다.
     *
     * @param  MemberGrade  $grade  등급
     * @return void 반환값 없음
     */
    public function delete(MemberGrade $grade): void;

    /**
     * 주어진 등급 말고는 가입 등급 표시를 끕니다.
     *
     * @param  int  $gradeId  가입 등급으로 남길 ID
     * @return void 반환값 없음
     */
    public function clearSignupDefaultExcept(int $gradeId): void;

    /**
     * 순위들을 한 번에 바꿉니다 (유일 제약을 피해 두 단계로).
     *
     * @param  array<int, int>  $rankById  등급 ID => 새 순위
     * @return void 반환값 없음
     */
    public function reorder(array $rankById): void;

    /**
     * 등급 상시할인 규칙을 통째로 바꿉니다 (S3).
     *
     * @param  MemberGrade  $grade  등급
     * @param  array<int, array<string, mixed>>  $rules  규칙 값 목록
     * @return void 반환값 없음
     */
    public function syncDiscountRules(MemberGrade $grade, array $rules): void;

    /**
     * 상품 최소 등급 제한에서 그 등급을 뺍니다 (등급 삭제 — 제한 해제).
     *
     * @param  int  $gradeId  등급 ID
     * @param  int|null  $replacementId  대신 쓸 등급 (null 이면 제한 해제)
     * @return int 고친 상품 수
     */
    public function replaceProductMinGrade(int $gradeId, ?int $replacementId): int;

    /**
     * 등급별 전용 상품 수 — 최소 등급 제한이 그 등급인 상품 (등급 삭제 확인 창의 대상 상품 수).
     *
     * @return array<int, int> 등급 ID => 상품 수
     */
    public function countProductsByMinGrade(): array;
}
