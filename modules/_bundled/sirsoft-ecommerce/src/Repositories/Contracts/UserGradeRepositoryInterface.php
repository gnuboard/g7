<?php

namespace Modules\Sirsoft\Ecommerce\Repositories\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGradeHistory;

/**
 * 회원 등급 배정·이력·실적 저장소.
 *
 * 행이 없으면 가입 등급이다(S43). 실적 집계는 구매확정 주문상품(S16)과 리뷰(S18)를 회원 묶음 단위로 한 번에 센다.
 */
interface UserGradeRepositoryInterface
{
    /**
     * 회원의 등급 행을 찾습니다 (등급·대기 등급 로드).
     *
     * @param  int  $userId  회원 ID
     * @return UserGrade|null 행 (없으면 가입 등급)
     */
    public function findByUser(int $userId): ?UserGrade;

    /**
     * 여러 회원의 등급 행을 회원 ID 키로 돌려줍니다.
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @return Collection<int, UserGrade> 회원 ID => 행
     */
    public function findManyByUsers(array $userIds): Collection;

    /**
     * 회원 등급 행을 만들거나 고칩니다.
     *
     * @param  int  $userId  회원 ID
     * @param  array<string, mixed>  $data  값
     * @return UserGrade 행
     */
    public function upsert(int $userId, array $data): UserGrade;

    /**
     * 이력을 남깁니다.
     *
     * @param  array<string, mixed>  $data  값
     * @return UserGradeHistory 이력
     */
    public function createHistory(array $data): UserGradeHistory;

    /**
     * 회원의 이력을 최신 순으로 페이지 단위로 돌려줍니다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $perPage  페이지 크기
     * @return LengthAwarePaginator 이력
     */
    public function paginateHistory(int $userId, int $perPage): LengthAwarePaginator;

    /**
     * 변경 대기 행을 페이지 단위로 돌려줍니다.
     *
     * @param  array{direction?: string|null, per_page?: int}  $filters  조건
     * @return LengthAwarePaginator 대기 행 (회원·등급 로드)
     */
    public function paginatePending(array $filters): LengthAwarePaginator;

    /**
     * 대기 중인 회원 행을 찾습니다.
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @return Collection<int, UserGrade> 대기 행
     */
    public function findPendingByUsers(array $userIds): Collection;

    /**
     * 대기 건수를 셉니다.
     *
     * @return int 대기 건수
     */
    public function countPending(): int;

    /**
     * 그 등급을 대상으로 하는 대기를 비웁니다.
     *
     * @param  int  $gradeId  등급 ID
     * @return int 비운 행 수
     */
    public function clearPendingTo(int $gradeId): int;

    /**
     * 그 등급 회원을 다른 등급으로 옮기고 옮긴 회원 ID 를 돌려줍니다.
     *
     * 옮긴 등급과 같거나, 승급·강등 방향이 새 등급과 맞지 않게 된 승인 대기는 함께 비운다.
     *
     * @param  int  $fromGradeId  옮길 등급
     * @param  int  $toGradeId  새 등급
     * @return array<int, int> 옮긴 회원 ID
     */
    public function moveGrade(int $fromGradeId, int $toGradeId): array;

    /**
     * 등급별 회원 수 (행 없는 회원은 가입 등급으로 센다 — 탈퇴 제외).
     *
     * @param  int|null  $signupGradeId  가입 등급 ID
     * @return array<int, int> 등급 ID => 회원 수
     */
    public function countByGrade(?int $signupGradeId): array;

    /**
     * 산정하지 않는 회원(탈퇴·활성 외 상태 — 비활성·차단·휴면 등)의 등급별 수 — 산정을 돌려도 지금 등급을 그대로 유지한다.
     *
     * @param  int|null  $signupGradeId  가입 등급 ID
     * @return array<int, int> 등급 ID => 회원 수
     */
    public function countNotEvaluatedByGrade(?int $signupGradeId): array;

    /**
     * 등급별 회원 표 (행 없는 회원은 가입 등급에 속한다).
     *
     * @param  int  $gradeId  등급 ID
     * @param  int|null  $signupGradeId  가입 등급 ID
     * @param  array{search?: string|null, per_page?: int}  $filters  조건
     * @return LengthAwarePaginator 회원 (id, name, email, created_at, locked, locked_until, assigned_at)
     */
    public function paginateMembers(int $gradeId, ?int $signupGradeId, array $filters): LengthAwarePaginator;

    /**
     * 산정 대상(활성) 회원 ID 를 묶음 단위로 넘깁니다.
     *
     * @param  int  $size  묶음 크기
     * @param  callable(array<int, int>): void  $callback  묶음 처리
     * @param  array<int, int>|null  $onlyUserIds  이 회원만 (null 이면 전체)
     * @return void 반환값 없음
     */
    public function chunkActiveUserIds(int $size, callable $callback, ?array $onlyUserIds = null): void;

    /**
     * 활성 회원 수.
     *
     * @return int 회원 수
     */
    public function countActiveUsers(): int;

    /**
     * 구매확정 실적을 회원별로 집계합니다 (S16).
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @param  CarbonImmutable|null  $from  기간 시작 (null 이면 처음부터)
     * @param  CarbonImmutable|null  $to  기간 끝 (null 이면 지금까지)
     * @param  string  $amountBasis  discounted|paid|list
     * @param  float  $minOrderAmount  주문 수로 셀 최소 주문 금액
     * @return array<int, array{purchase_amount: float, order_count: int, last_confirmed_at: string|null}> 회원 ID => 실적
     */
    public function purchaseMetrics(array $userIds, ?CarbonImmutable $from, ?CarbonImmutable $to, string $amountBasis, float $minOrderAmount): array;

    /**
     * 리뷰 수를 회원별로 셉니다 (S18 — 숨김 포함, 삭제 제외).
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @param  CarbonImmutable|null  $from  기간 시작
     * @param  CarbonImmutable|null  $to  기간 끝
     * @param  bool  $photoOnly  사진 리뷰만
     * @return array<int, int> 회원 ID => 리뷰 수
     */
    public function reviewCounts(array $userIds, ?CarbonImmutable $from, ?CarbonImmutable $to, bool $photoOnly): array;

    /**
     * 회원 가입 시각.
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @return array<int, string|null> 회원 ID => 가입 시각
     */
    public function joinedAt(array $userIds): array;

    /**
     * 고정 기한이 지난 행을 돌려줍니다.
     *
     * @param  CarbonImmutable  $today  오늘 (사이트 시간대 날짜)
     * @return Collection<int, UserGrade> 행
     */
    public function findExpiredLocks(CarbonImmutable $today): Collection;

    /**
     * 그 등급 회원 ID (행 기준 — 가입 등급이면 행 없는 회원 포함).
     *
     * @param  int  $gradeId  등급 ID
     * @param  bool  $includeRowless  행 없는 활성 회원도 포함 (가입 등급)
     * @param  int  $size  묶음 크기
     * @param  callable(array<int, int>): void  $callback  묶음 처리
     * @return void 반환값 없음
     */
    public function chunkUserIdsInGrade(int $gradeId, bool $includeRowless, int $size, callable $callback): void;

    /**
     * 회원의 등급 관련 행(배정·이력)을 지웁니다 (탈퇴 파기 D26). 보상 지급 기록은 UserGradeRewardRepositoryInterface::deleteByUser.
     *
     * @param  int  $userId  회원 ID
     * @return void 반환값 없음
     */
    public function purgeUser(int $userId): void;

    /**
     * 등급 행의 등급이 목록 안(또는 밖)인 회원 ID 부분 질의 (회원 목록 등급 필터 — 행 없는 회원은 호출자가 가입 등급으로 다룬다).
     *
     * @param  array<int, int>  $gradeIds  등급 ID
     * @param  bool  $in  true 면 목록 안, false 면 목록 밖
     * @return \Illuminate\Database\Query\Builder user_id 하나를 고르는 질의
     */
    public function userIdsWithGradeQuery(array $gradeIds, bool $in): \Illuminate\Database\Query\Builder;

    /**
     * 지금 등급이 고정된 회원 ID 부분 질의 (회원 목록 등급 필터 「고정만」, V4) — 고정 켜짐이고 끝나는 날이 없거나 오늘 이후.
     *
     * @param  \Carbon\CarbonImmutable  $today  오늘(사이트 날짜)
     * @return \Illuminate\Database\Query\Builder user_id 하나를 고르는 질의
     */
    public function lockedUserIdsQuery(\Carbon\CarbonImmutable $today): \Illuminate\Database\Query\Builder;

    /**
     * 주문 당시 등급별·월별 구매확정 금액과 판매가 할인액 — 아래 구현 독블록 참조.
     *
     * @param  CarbonImmutable  $from  집계 시작(포함)
     * @return array<int, array<string, mixed>> 행
     */
    public function monthlyGradeSales(CarbonImmutable $from): array;

    /**
     * 회원 등급 내보내기 원천 질의 — 회원 1명 = 1행, 등급 행이 없는 회원(가입 등급)도 포함, 탈퇴 회원 제외. 등급 행 값은 `ug_` 별칭.
     *
     * @param  array<string, mixed>  $filters  grade_id·search·locked
     * @param  array<int, int>|null  $ids  고른 회원 ID
     * @param  int|null  $signupGradeId  가입 등급 ID
     * @return EloquentBuilder 회원 질의
     */
    public function newExportQuery(array $filters, ?array $ids, ?int $signupGradeId): EloquentBuilder;
}
