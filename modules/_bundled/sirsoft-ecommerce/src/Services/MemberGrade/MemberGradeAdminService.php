<?php

namespace Modules\Sirsoft\Ecommerce\Services\MemberGrade;

use App\Contracts\Extension\CacheInterface;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Services\Queue\QueueWorkerRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Enums\GradeChangeReason;
use Modules\Sirsoft\Ecommerce\Exceptions\MemberGradeException;
use Modules\Sirsoft\Ecommerce\Jobs\EvaluateMemberGradesJob;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionDiscountRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TimeSaleRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;

/**
 * 회원등급 관리 서비스.
 *
 * 등급 CRUD·순서·가입 등급 보장, 수동 지정(D11), 승인·반려(D10), 삭제 이동(D13·D16), 「지금 산정」(D17·S19), 정책 저장.
 */
class MemberGradeAdminService
{
    /** 「지금 산정」 잠금·진행 캐시 키 */
    private const RUN_LOCK = 'sirsoft-ecommerce:member-grade-evaluate-lock';

    private const RUN_STATE = 'member_grade.evaluate_run.';

    /** 실행 상태 키 뒤에 붙는 잠금 소유자 키 */
    private const RUN_OWNER_SUFFIX = '.lock_owner';

    /** 회원이 많은 사이트의 산정 예정 인원 — 매일 정기 산정 명령이 채운다. 하루 걸러도 카드가 비지 않게 이틀 둔다 */
    private const FORECAST_DAILY = 'member_grade.schedule_forecast.daily';

    private const FORECAST_DAILY_TTL = 172800;

    /** 진행 기록이 이만큼(분) 움직이지 않은 실행은 멈춘 것으로 본다 — 큐 작업의 재시도 초과 판정과 진행 조회가 같이 쓴다 */
    public const RUN_STALLED_MINUTES = 10;

    /**
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  CouponRepositoryInterface  $coupons  쿠폰 저장소
     * @param  MemberGradeEvaluator  $evaluator  산정 엔진
     * @param  MemberGradeService  $gradeService  등급 조회
     * @param  EcommerceSettingsService  $settings  설정
     * @param  MemberGradeBadgeIconService  $badgeIcons  배지 아이콘 첨부 수명
     * @param  ExhibitionDiscountRepositoryInterface  $exhibitionDiscounts  기획전 할인 저장소 (등급 삭제 때 등급 줄 정리)
     * @param  TimeSaleRepositoryInterface  $timeSales  타임세일 저장소 (등급 삭제 때 등급 줄 정리)
     */
    public function __construct(
        private readonly MemberGradeRepositoryInterface $grades,
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly CouponRepositoryInterface $coupons,
        private readonly MemberGradeEvaluator $evaluator,
        private readonly MemberGradeService $gradeService,
        private readonly EcommerceSettingsService $settings,
        private readonly MemberGradeBadgeIconService $badgeIcons,
        private readonly ExhibitionDiscountRepositoryInterface $exhibitionDiscounts,
        private readonly TimeSaleRepositoryInterface $timeSales,
    ) {}

    /**
     * 등급 목록 (회원 수·할인 규칙 포함).
     *
     * @return array<int, array<string, mixed>> 등급
     */
    public function list(): array
    {
        return $this->listWithCounts()->map(fn (MemberGrade $g) => array_merge($g->toArray(), [
            'localized_name' => $g->getLocalizedName(),
            'badge_icon' => $g->badgeIcon(),
        ]))->values()->all();
    }

    /**
     * 등급 목록 — 할인 규칙을 싣고 등급마다 회원 수(`member_count` 속성, 배정 없는 회원은 가입 등급에 센다)를 붙인다.
     *
     * @return Collection<int, MemberGrade> 등급 (순서순)
     */
    public function listWithCounts(): Collection
    {
        $grades = $this->grades->all()->load('discountRules');
        $signup = $grades->firstWhere('is_signup_default', true) ?? $grades->sortBy('rank')->first();
        $counts = $this->userGrades->countByGrade($signup?->id);
        // 등급 전용 상품 수 — 삭제 확인 창이 「전체 공개로 바뀔 상품 N개」를 보인다
        $productCounts = $this->grades->countProductsByMinGrade();
        // 이 등급만 대상으로 하는 발급 중 쿠폰 수 — 삭제 확인 창이 「발급이 멈출 쿠폰 N개」를 경고한다(N3)
        $couponCounts = $this->coupons->countSoleTargetIssuingByGrade();

        return $grades->each(fn (MemberGrade $g) => $g->setAttribute('member_count', (int) ($counts[(int) $g->id] ?? 0))
            ->setAttribute('restricted_product_count', (int) ($productCounts[(int) $g->id] ?? 0))
            ->setAttribute('sole_target_coupon_count', (int) ($couponCounts[(int) $g->id] ?? 0)))->values();
    }

    /**
     * 현황 탭 — 등급별 회원 수(지금)와 최근 12개월 등급별 확정 매출·판매가 할인액(1시간 캐시).
     *
     * 회원 수는 캐시하지 않고 등급 목록과 같은 출처로 매번 센다 — 캐시에 넣으면 산정·직접 지정 뒤 한 시간 동안
     * 현황 탭과 등급 목록 탭의 회원 수가 달랐다(#1008 B4). 매출은 주문 시점 등급(`o.user_grade_id`)으로 집계해
     * 등급 이동에 바뀌지 않으므로 캐시에 두고, `generated_at` 은 그 매출 집계 시각이다.
     *
     * @return array{grades: array<int, array<string, mixed>>, months: array<int, string>, series: array<int, array<string, mixed>>, generated_at: string, generated_at_formatted: string|null} 현황
     */
    public function stats(): array
    {
        // 키를 바꿨다 — 예전 키의 캐시에는 회원 수(grades)가 함께 들어 있어 배포 뒤 한 시간 동안 섞일 수 있다
        $sales = app(CacheInterface::class)->remember('member_grade.stats.sales', function () {
            $from = CarbonImmutable::now()->startOfMonth()->subMonths(11);
            $months = [];
            for ($i = 0; $i < 12; $i++) {
                // audit:allow datetime-display-user-timezone reason: 집계 쿼리(monthlyGradeSales 의 UTC DATE_FORMAT) 달 키와 맞추는 기계값
                $months[] = $from->addMonths($i)->format('Y-m');
            }

            return [
                'months' => $months,
                'series' => $this->userGrades->monthlyGradeSales($from),
                'generated_at' => now()->toIso8601String(),
            ];
        }, 3600);

        $generatedAt = isset($sales['generated_at']) ? Carbon::parse($sales['generated_at']) : null;

        return [
            ...$sales,
            // 집계 시각은 보는 관리자의 시간대로 서버가 표기를 만든다 — 화면이 ISO(UTC)를 잘라 보이면 9시간 어긋난다 (#1008 B7)
            'generated_at_formatted' => $generatedAt ? substr((string) TimezoneHelper::toUserDateTimeString($generatedAt), 0, 16) : null,
            'grades' => array_map(fn (array $g) => [
                'id' => $g['id'], 'name' => $g['localized_name'], 'color' => $g['badge_color'] ?? null, 'icon_spec' => $g['badge_icon'] ?? null, 'member_count' => $g['member_count'],
            ], $this->list()),
        ];
    }

    /**
     * 등급 하나.
     *
     * @param  int  $id  등급 ID
     * @return MemberGrade 등급 (할인 규칙 로드)
     *
     * @throws MemberGradeException 없음
     */
    public function find(int $id): MemberGrade
    {
        $grade = $this->grades->find($id);
        if ($grade === null) {
            throw new MemberGradeException('member_grade_not_found', 404);
        }

        return $grade->load('discountRules');
    }

    /**
     * 등급을 만듭니다.
     *
     * @param  array<string, mixed>  $data  검증된 값 (discount_rules 포함 가능)
     * @return MemberGrade 등급
     *
     * @throws MemberGradeException 최대 개수 초과
     */
    public function create(array $data): MemberGrade
    {
        $max = (int) config('sirsoft-ecommerce.limits.member_grades_max', 10);
        if ($this->grades->count() >= $max) {
            throw new MemberGradeException('member_grade_limit_exceeded', 422, ['max' => $max]);
        }

        HookManager::doAction('sirsoft-ecommerce.member_grade.before_create', $data);
        $data = HookManager::applyFilters('sirsoft-ecommerce.member_grade.filter_create_data', $data);
        [$attributes, $rules] = $this->splitPayload($data);

        $grade = DB::transaction(function () use ($attributes, $rules) {
            $grade = $this->grades->create($attributes);
            if ($rules !== null) {
                $this->grades->syncDiscountRules($grade, $rules);
            }
            $this->badgeIcons->syncBinding($grade, null);
            if ($grade->is_signup_default) {
                $this->grades->clearSignupDefaultExcept((int) $grade->id);
            }

            return $grade;
        });

        $this->gradeService->forget();
        HookManager::doAction('sirsoft-ecommerce.member_grade.after_create', $grade);

        return $grade->fresh(['discountRules']);
    }

    /**
     * 등급을 고칩니다.
     *
     * @param  MemberGrade  $grade  등급
     * @param  array<string, mixed>  $data  검증된 값
     * @return MemberGrade 등급
     *
     * @throws MemberGradeException 가입 등급 해제 시도
     */
    public function update(MemberGrade $grade, array $data): MemberGrade
    {
        // 가입 등급은 정확히 하나 — 지금 가입 등급의 표시를 끄려면 다른 등급을 켠다
        if ($grade->is_signup_default && array_key_exists('is_signup_default', $data) && ! $data['is_signup_default']) {
            throw new MemberGradeException('member_grade_signup_default_required', 422);
        }

        $snapshot = $grade->toArray();
        HookManager::doAction('sirsoft-ecommerce.member_grade.before_update', $grade, $data);
        $data = HookManager::applyFilters('sirsoft-ecommerce.member_grade.filter_update_data', $data, $grade);
        [$attributes, $rules] = $this->splitPayload($data);

        $previousIcon = $grade->badge_icon_spec;
        $updated = DB::transaction(function () use ($grade, $attributes, $rules, $previousIcon) {
            $updated = $this->grades->update($grade, $attributes);
            if ($rules !== null) {
                $this->grades->syncDiscountRules($updated, $rules);
            }
            // 아이콘을 바꾸거나 지우면 이전 업로드 첨부를 커밋 뒤에 지운다 (V14)
            $this->badgeIcons->syncBinding($updated, $previousIcon);
            if ($updated->is_signup_default) {
                $this->grades->clearSignupDefaultExcept((int) $updated->id);
            }

            return $updated;
        });

        $this->gradeService->forget();
        HookManager::doAction('sirsoft-ecommerce.member_grade.after_update', $updated, $snapshot);

        return $updated->fresh(['discountRules']);
    }

    /**
     * 등급 순서를 바꿉니다 (위가 높은 등급).
     *
     * @param  array<int, int>  $orderedIds  높은 등급부터의 ID
     * @return void 반환값 없음
     */
    public function reorder(array $orderedIds): void
    {
        $count = count($orderedIds);
        $ranks = [];
        foreach (array_values($orderedIds) as $i => $id) {
            $ranks[(int) $id] = $count - $i;
        }
        $this->grades->reorder($ranks);
        $this->gradeService->forget();
        HookManager::doAction('sirsoft-ecommerce.member_grade.after_reorder', $ranks);
    }

    /**
     * 등급을 지웁니다 (D13·D16).
     *
     * @param  MemberGrade  $grade  등급
     * @param  int|null  $moveToGradeId  소속 회원을 옮길 등급
     * @param  int|null  $actorId  관리자
     * @return void 반환값 없음
     *
     * @throws MemberGradeException 가입 등급·이동 등급 누락
     */
    public function delete(MemberGrade $grade, ?int $moveToGradeId, ?int $actorId): void
    {
        if ($grade->is_signup_default) {
            throw new MemberGradeException('member_grade_signup_default_delete', 422);
        }

        $signup = $this->grades->signupDefault();
        $memberCount = (int) ($this->userGrades->countByGrade($signup?->id)[(int) $grade->id] ?? 0);
        // 소속 회원이 없으면 옮길 등급을 쓰지 않는다 — 그 등급 전용 상품은 제한을 풀어 전체 공개로 바꾼다
        $moveTo = $memberCount > 0 && $moveToGradeId !== null ? $this->grades->find($moveToGradeId) : null;
        if ($memberCount > 0 && ($moveTo === null || (int) $moveTo->id === (int) $grade->id)) {
            throw new MemberGradeException('member_grade_move_target_required', 422);
        }

        HookManager::doAction('sirsoft-ecommerce.member_grade.before_delete', $grade);

        DB::transaction(function () use ($grade, $moveTo, $actorId) {
            if ($moveTo !== null) {
                $moved = $this->userGrades->moveGrade((int) $grade->id, (int) $moveTo->id);
                foreach ($moved as $userId) {
                    $this->userGrades->createHistory([
                        'user_id' => $userId,
                        'from_grade_id' => $grade->id,
                        'to_grade_id' => $moveTo->id,
                        'from_grade_name' => $grade->name,
                        'to_grade_name' => $moveTo->name,
                        'reason_type' => GradeChangeReason::GRADE_DELETED->value,
                        'actor_id' => $actorId,
                    ]);
                }
            }
            $this->userGrades->clearPendingTo((int) $grade->id);
            $this->coupons->removeTargetGrade((int) $grade->id);
            // 등급을 참조하는 할인율 표의 그 등급 줄 — 등급 상시할인 규칙은 아래 등급 삭제(`MemberGradeRepository::delete`)가 명시적으로 지운다(DB CASCADE 비의존)
            $this->exhibitionDiscounts->removeGradeRates((int) $grade->id);
            $this->timeSales->removeGradeRates((int) $grade->id);
            // 그 등급 전용 상품 — 회원을 옮기면 옮길 등급 전용으로, 회원이 없으면 제한 해제(전체 공개)
            $this->grades->replaceProductMinGrade((int) $grade->id, $moveTo?->id);
            $this->grades->delete($grade);
            // 등급에 묶인 배지 아이콘 첨부 — 커밋 뒤에 지운다 (V14)
            $this->badgeIcons->purgeForGrade((int) $grade->id);
        });

        $this->gradeService->forget();
        HookManager::doAction('sirsoft-ecommerce.member_grade.after_delete', $grade, $moveTo);
    }

    /**
     * 등급별 회원 표 — 행마다 등급 정책 기준 실적(금액 `purchase_amount`·횟수 `order_count`)을 붙인다 (5-1 「금액·횟수」 열).
     * 실적은 산정과 같은 엔진(기간·금액 기준)으로 이 쪽 회원만 센다.
     *
     * @param  MemberGrade  $grade  등급
     * @param  array<string, mixed>  $filters  조건
     * @return LengthAwarePaginator 회원
     */
    public function members(MemberGrade $grade, array $filters): LengthAwarePaginator
    {
        $page = $this->userGrades->paginateMembers((int) $grade->id, $this->grades->signupDefault()?->id, $filters);
        $ids = $page->getCollection()->map(fn ($row) => (int) $row->id)->values()->all();
        if ($ids === []) {
            return $page;
        }
        $metrics = $this->evaluator->metricsFor($ids, CarbonImmutable::now(TimezoneHelper::getSiteTimezone()));
        $page->getCollection()->transform(function ($row) use ($metrics) {
            $m = $metrics[(int) $row->id] ?? null;
            $row->purchase_amount = $m !== null ? (float) $m['purchase_amount'] : 0.0;
            $row->purchase_amount_formatted = ecommerce_format_price($row->purchase_amount);
            $row->order_count = $m !== null ? (int) $m['order_count'] : 0;
            // 조회 행의 시각은 UTC 원본 문자열이다 — 화면은 보는 관리자 시간대의 날짜를 쓴다
            $row->assigned_at_formatted = $row->assigned_at ? TimezoneHelper::toUserDateString(Carbon::parse($row->assigned_at, config('app.timezone'))) : null;
            $row->created_at_formatted = $row->created_at ? TimezoneHelper::toUserDateString(Carbon::parse($row->created_at, config('app.timezone'))) : null;

            return $row;
        });

        return $page;
    }

    /**
     * 수동 지정 (D11).
     *
     * @param  array<int, int>  $userIds  회원 ID (≤ 500)
     * @param  MemberGrade  $grade  등급
     * @param  bool  $lock  고정
     * @param  string|null  $lockedUntil  고정 기한 (Y-m-d)
     * @param  string  $reason  사유
     * @param  int|null  $actorId  관리자
     * @return int 바꾼 회원 수
     */
    public function assign(array $userIds, MemberGrade $grade, bool $lock, ?string $lockedUntil, string $reason, ?int $actorId): int
    {
        // 초대 전용 등급은 산정이 끌어내리지 않게 항상 고정
        $lock = $lock || $grade->is_invite_only;
        HookManager::doAction('sirsoft-ecommerce.user_grade.before_assign', $userIds, $grade, $lock);

        $changed = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            $from = $this->gradeService->gradeOf($userId);
            // 지금 등급과 같으면(고정만 걸기·풀기) 등급 변경이 아니다 — 고정 정보만 바꾸고 변경 이력·변경 훅(승급·강등 알림)은
            // 남기지 않는다
            if ($from !== null && (int) $from->id === (int) $grade->id) {
                $this->evaluator->updateLockOnly($userId, $grade, $lock, $lock ? $lockedUntil : null);
                $changed++;

                continue;
            }
            $this->evaluator->changeGrade($userId, $from, $grade, GradeChangeReason::MANUAL, $reason, $actorId, null, [
                'locked' => $lock,
                'locked_until' => $lock ? $lockedUntil : null,
                'pending_rejected_at' => null,
            ]);
            $changed++;
        }

        HookManager::doAction('sirsoft-ecommerce.user_grade.after_assign', $userIds, $grade, $lock);

        return $changed;
    }

    /**
     * 변경 대기 목록 (등급마다 화면용 아이콘 `badge_icon` 을 붙인다).
     *
     * @param  array<string, mixed>  $filters  조건
     * @return LengthAwarePaginator 대기
     */
    public function pending(array $filters): LengthAwarePaginator
    {
        $page = $this->userGrades->paginatePending($filters);
        // 대기 탭은 모델을 그대로 직렬화한다 — 엠블럼이 그릴 아이콘 값을 등급에 붙인다
        $page->getCollection()->each(function ($row): void {
            $row->grade?->setAttribute('badge_icon', $row->grade->badgeIcon());
            $row->pendingGrade?->setAttribute('badge_icon', $row->pendingGrade->badgeIcon());
            $row->setAttribute('pending_since_formatted', TimezoneHelper::toUserDateString($row->pending_since));
        });

        return $page;
    }

    /**
     * 대기 승인 — 운영자가 본 대기 값을 그대로 적용한다 (D10).
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @param  string|null  $reason  사유
     * @param  int|null  $actorId  관리자
     * @return int 승인 수
     */
    public function approve(array $userIds, ?string $reason, ?int $actorId): int
    {
        $count = 0;
        foreach ($this->userGrades->findPendingByUsers($userIds) as $row) {
            if ($row->pendingGrade === null) {
                continue;
            }
            $this->evaluator->changeGrade((int) $row->user_id, $row->grade, $row->pendingGrade, GradeChangeReason::APPROVED, $reason, $actorId, $row->pending_metrics);
            // 이미 그 등급인 대기는 비우기만 한다(바뀐 회원으로 세지 않는다)
            $count += (int) $row->grade_id === (int) $row->pending_grade_id ? 0 : 1;
        }

        return $count;
    }

    /**
     * 대기 반려 (D10).
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @param  string|null  $reason  사유
     * @param  int|null  $actorId  관리자
     * @return int 반려 수
     */
    public function reject(array $userIds, ?string $reason, ?int $actorId): int
    {
        $count = 0;
        foreach ($this->userGrades->findPendingByUsers($userIds) as $row) {
            DB::transaction(function () use ($row, $reason, $actorId) {
                $this->userGrades->createHistory([
                    'user_id' => $row->user_id,
                    'from_grade_id' => $row->grade_id,
                    'to_grade_id' => $row->pending_grade_id,
                    'from_grade_name' => $row->grade?->name,
                    'to_grade_name' => $row->pendingGrade?->name,
                    'reason_type' => GradeChangeReason::APPROVAL_REJECTED->value,
                    'reason' => $reason,
                    'actor_id' => $actorId,
                    'metrics' => $row->pending_metrics,
                ]);
                $this->userGrades->upsert((int) $row->user_id, [
                    'pending_grade_id' => null,
                    'pending_direction' => null,
                    'pending_since' => null,
                    'pending_metrics' => null,
                    'pending_rejected_at' => now(),
                ]);
            });
            $count++;
        }

        $this->gradeService->forgetForecast();

        return $count;
    }

    /**
     * 「지금 산정」 미리보기 — 같은 엔진의 dry-run (S19).
     *
     * @return array<string, mixed> 등급별 예상 인원·승급/강등/대기 수
     */
    public function previewEvaluation(): array
    {
        $summary = $this->evaluator->evaluate(null, MemberGradeEvaluator::MODE_PERIODIC, true);
        // 표의 「지금」은 등급 목록 회원 수(탈퇴 제외 전체)다. 산정은 활성 회원만 하므로, 나머지는 지금 등급 유지로 따로 실어
        // 「산정 후」= distribution + excluded_distribution 이 실행 뒤 목록 회원 수와 같은 모집단이 되게 한다
        $excluded = $this->userGrades->countNotEvaluatedByGrade($this->grades->signupDefault()?->id);

        return $summary + ['excluded' => array_sum($excluded), 'excluded_distribution' => $excluded, 'active_users' => $this->userGrades->countActiveUsers(), 'async' => $this->userGrades->countActiveUsers() > $this->syncLimit(), 'basis' => $this->evaluationBasis()];
    }

    /**
     * 대시보드 「등급 산정 예정·변경 대기」 카드 값.
     *
     * @return array{next_evaluation_date: string, days_left: int, forecast: array{promoted: int, demoted: int, calculated_at_formatted: string|null}|null, pending_count: int} 다음 산정일·남은 날·산정 예정 인원(아직 세지 않았으면 null)·승인 대기 회원 수
     */
    public function scheduleSummary(): array
    {
        $policy = app(MemberGradePolicy::class);
        $today = $policy->today();
        $next = $policy->nextEvaluationDate($today);
        $forecast = $this->scheduleForecast($next);

        return [
            // audit:allow datetime-display-user-timezone reason: 다음 산정일은 사이트 시간대 달력 날짜(policy->nextEvaluationDate) — 시각 없는 날짜라 보는 사람 시간대로 옮기지 않는다
            'next_evaluation_date' => $next->toDateString(),
            'days_left' => (int) $today->diffInDays($next),
            'forecast' => $forecast === null ? null : [
                'promoted' => $forecast['promoted'],
                'demoted' => $forecast['demoted'],
                'calculated_at_formatted' => substr((string) TimezoneHelper::toUserDateTimeString(Carbon::parse($forecast['calculated_at'])), 0, 16) ?: null,
            ],
            'pending_count' => $this->userGrades->countPending(),
        ];
    }

    /**
     * 산정 예정 인원을 읽습니다.
     *
     * 활성 회원 전체의 실적을 집계해야 하므로, 화면 요청 안에서는 「지금 산정」을 바로 돌릴 수 있는 회원 수(`syncLimit`)까지만 센다.
     * 그보다 많으면 매일 정기 산정 명령이 세어 둔 값을 읽는다.
     *
     * @param  CarbonImmutable  $next  다음 산정일
     * @return array{promoted: int, demoted: int, calculated_at: string}|null 예정 인원
     */
    private function scheduleForecast(CarbonImmutable $next): ?array
    {
        $cache = app(CacheInterface::class);
        if ($this->userGrades->countActiveUsers() > $this->syncLimit()) {
            $daily = $cache->get(self::FORECAST_DAILY);

            return is_array($daily) ? $daily : null;
        }

        return $cache->remember(MemberGradeService::FORECAST_CACHE_KEY, fn () => $this->computeForecast($next), 3600);
    }

    /**
     * 회원이 많은 사이트의 산정 예정 인원을 미리 세어 둡니다 (매일 정기 산정 명령이 부른다).
     *
     * @return bool 세었으면 true (화면에서 바로 셀 수 있는 회원 수면 false)
     */
    public function refreshDailyForecast(): bool
    {
        if ($this->userGrades->countActiveUsers() <= $this->syncLimit()) {
            return false;
        }
        app(CacheInterface::class)->put(self::FORECAST_DAILY, $this->computeForecast(app(MemberGradePolicy::class)->nextEvaluationDate()), self::FORECAST_DAILY_TTL);

        return true;
    }

    /**
     * 다음 산정일의 정기 산정과 같은 기준 시각(그 날 0시 직전)으로 예정 인원을 셉니다.
     *
     * @param  CarbonImmutable  $next  다음 산정일
     * @return array{promoted: int, demoted: int, calculated_at: string} 예정 인원
     */
    private function computeForecast(CarbonImmutable $next): array
    {
        return $this->evaluator->forecast(app(MemberGradePolicy::class)->evaluationCutoff($next)) + ['calculated_at' => now()->toIso8601String()];
    }

    /**
     * 산정 기준 — 미리보기 창 「기준: 최근 12개월 · 할인 후 상품금액」 줄 (5-2). 집계 기간 종류·값과 그 기간(사이트 날짜), 금액 정의.
     *
     * @return array{period_type: string, rolling_value: int, rolling_unit: string, calendar_unit: string, from: string|null, to: string, amount_basis: string} 기준
     */
    private function evaluationBasis(): array
    {
        $policy = app(MemberGradePolicy::class);
        [$from, $to] = $policy->period(CarbonImmutable::now(TimezoneHelper::getSiteTimezone()));
        $type = (string) $policy->get('period.type', 'lifetime');

        return [
            'period_type' => in_array($type, ['lifetime', 'rolling', 'calendar'], true) ? $type : 'lifetime',
            'rolling_value' => max(1, (int) $policy->get('period.rolling_value', 12)),
            'rolling_unit' => $policy->get('period.rolling_unit', 'month') === 'day' ? 'day' : 'month',
            'calendar_unit' => (string) $policy->get('period.calendar_unit', 'year'),
            // audit:allow datetime-display-user-timezone reason: 집계 기간은 사이트 시간대 날짜(policy->period) — 재변환 불필요
            'from' => $from?->toDateString(),
            // audit:allow datetime-display-user-timezone reason: 집계 기간은 사이트 시간대 날짜(policy->period) — 재변환 불필요
            'to' => $to->toDateString(),
            'amount_basis' => $policy->amountBasis(),
        ];
    }

    /**
     * 「지금 산정」 실행 — 5,000명 이하면 요청 안에서, 넘으면 큐 작업. 동시에 하나만.
     *
     * @return array<string, mixed> 결과 또는 {run_id, status: queued}
     *
     * @throws MemberGradeException 이미 실행 중
     */
    public function runEvaluation(): array
    {
        $lock = $this->runLock();
        if (! $lock->get()) {
            throw new MemberGradeException('member_grade_evaluation_running', 409);
        }

        $runId = (string) Str::uuid();
        $total = $this->userGrades->countActiveUsers();
        $this->putRunState($runId, ['status' => 'running', 'total' => $total, 'processed' => 0]);

        // 이 실행의 잠금 소유자 — 진행 조회가 멈춤 실패를 알릴 때 잠금을 회수한다(화면 응답에는 싣지 않는다)
        app(CacheInterface::class)->put(self::RUN_STATE.$runId.self::RUN_OWNER_SUFFIX, $lock->owner(), 86400);

        if ($total > $this->syncLimit()) {
            // 대기 상태는 넘기기 전에 쓴다 — sync 큐는 dispatch 안에서 산정이 끝나므로 뒤에 쓰면 완료 상태를 덮어 화면이 끝나지 않는다
            $this->putRunState($runId, ['status' => 'queued', 'total' => $total, 'processed' => 0]);
            EvaluateMemberGradesJob::dispatch($runId, $lock->owner());

            return ['run_id' => $runId, 'status' => 'queued', 'total' => $total, 'worker_missing' => $this->queueWorkerMissing()];
        }

        try {
            $summary = $this->executeRun($runId);
        } finally {
            $lock->release();
            app(CacheInterface::class)->forget(self::RUN_STATE.$runId.self::RUN_OWNER_SUFFIX);
        }

        return ['run_id' => $runId, 'status' => 'completed'] + $summary;
    }

    /**
     * 산정 작업 본문 (동기·큐 공통).
     *
     * @param  string  $runId  실행 ID
     * @return array<string, mixed> 결과
     */
    public function executeRun(string $runId): array
    {
        $state = $this->runState($runId) ?? ['total' => $this->userGrades->countActiveUsers(), 'processed' => 0];
        $processed = 0;
        $summary = $this->evaluator->evaluate(null, MemberGradeEvaluator::MODE_PERIODIC, false, null, function (int $n) use ($runId, $state, &$processed) {
            $processed += $n;
            $this->putRunState($runId, ['status' => 'running', 'total' => $state['total'], 'processed' => $processed]);
        });
        $this->putRunState($runId, ['status' => 'completed', 'total' => $state['total'], 'processed' => $processed, 'summary' => $summary]);

        // 승인 대기만 새로 생긴 산정은 등급 변경 경로를 지나지 않는다 — 여기서 비운다
        $this->gradeService->forgetForecast();

        return $summary;
    }

    /**
     * 큐 산정이 실패로 끝났음을 남깁니다 — 화면의 진행 조회가 이 상태를 보고 멈춘다.
     *
     * @param  string  $runId  실행 ID
     * @return void 반환값 없음
     */
    public function markRunFailed(string $runId): void
    {
        $state = $this->runState($runId) ?? [];
        if (($state['status'] ?? null) === 'completed') {
            return;
        }
        $this->putRunState($runId, ['status' => 'failed', 'total' => (int) ($state['total'] ?? 0), 'processed' => (int) ($state['processed'] ?? 0)]);
    }

    /**
     * 등급 산정 동시 실행 잠금을 만듭니다 — 「지금 산정」과 정기 산정 커맨드가 함께 쓴다(같이 돌면 이력·알림이 두 번 남는다).
     *
     * @return Lock 잠금 (아직 잡지 않음)
     */
    public function runLock(): Lock
    {
        return Cache::lock(self::RUN_LOCK, 3600);
    }

    /**
     * 큐 작업이 끝나면 잠금을 풉니다.
     *
     * @param  string  $owner  잠금 소유자
     * @return void 반환값 없음
     */
    public function releaseRunLock(string $owner): void
    {
        Cache::restoreLock(self::RUN_LOCK, $owner)->release();
    }

    /**
     * 실행 상태.
     *
     * @param  string  $runId  실행 ID
     * @return array<string, mixed>|null 상태
     */
    public function runState(string $runId): ?array
    {
        $state = app(CacheInterface::class)->get(self::RUN_STATE.$runId);

        return is_array($state) ? $state : null;
    }

    /**
     * 화면이 읽는 실행 상태 — 진행 중 기록이 오래 멈췄으면 실패로 알린다.
     *
     * 워커가 죽은 뒤 재시도 초과가 멈춤 판정 시간 안에 오면 큐 작업은 첫 실행이 아직 도는 것으로 보고 상태를 닫지 않는다.
     * 그 뒤로는 아무도 상태를 쓰지 않으니, 진행 조회가 같은 기준(기록이 {@see self::RUN_STALLED_MINUTES}분 멈춤)으로 실패를 알린다.
     *
     * @param  string  $runId  실행 ID
     * @return array<string, mixed>|null 상태
     */
    public function observedRunState(string $runId): ?array
    {
        $state = $this->runState($runId);
        if ($state !== null && ($state['status'] ?? null) === 'queued') {
            // 아직 아무 워커도 집지 않은 대기 — 이 작업을 받을 워커가 없으면 화면이 안내한다(지금 값이라 워커가 뜨면 사라진다)
            return $state + ['worker_missing' => $this->queueWorkerMissing()];
        }
        if ($state === null || ($state['status'] ?? null) !== 'running' || ! isset($state['updated_at'])) {
            return $state;
        }
        if (CarbonImmutable::parse($state['updated_at'])->gt(CarbonImmutable::now()->subMinutes(self::RUN_STALLED_MINUTES))) {
            return $state;
        }

        // 멈춤 실패 — 실패를 기록으로 남기고 이 실행의 잠금을 회수한다. 큐 작업의 실패 처리(EvaluateMemberGradesJob::failed)와 같은
        // 기준(기록이 멈춤 판정 시간만큼 멈춤)이라, 운영자가 실패 문구대로 바로 다시 실행하면 409 「이미 진행 중」이 아니라 새 실행이 시작된다.
        $this->markRunFailed($runId);
        $this->releaseRunOwnerLock($runId);

        return $this->runState($runId) ?? (['status' => 'failed'] + $state);
    }

    /**
     * 이 실행이 잡은 동시 실행 잠금을 풉니다 — 다른 실행이 새로 잡은 잠금은 소유자가 달라 풀리지 않는다.
     *
     * @param  string  $runId  실행 ID
     * @return void 반환값 없음
     */
    private function releaseRunOwnerLock(string $runId): void
    {
        $cache = app(CacheInterface::class);
        $owner = $cache->get(self::RUN_STATE.$runId.self::RUN_OWNER_SUFFIX);
        if (is_string($owner) && $owner !== '') {
            $this->releaseRunLock($owner);
        }
        $cache->forget(self::RUN_STATE.$runId.self::RUN_OWNER_SUFFIX);
    }

    /**
     * 「지금 산정」 큐 작업을 받을 워커가 없는지 — 작업이 가는 연결·큐의 워커 생존 신호가 없거나 낡았으면 true.
     *
     * 큐 드라이버가 sync 면 요청 안에서 돌아 워커가 필요 없고(false), null 이면 작업이 버려지므로 늘 true 다.
     * 생존 신호 기준은 코어 큐 워커 상태표(`queue.worker_registry.heartbeat_stale_seconds`)와 같다.
     *
     * @return bool 워커 없음
     */
    public function queueWorkerMissing(): bool
    {
        $registry = app(QueueWorkerRegistry::class);
        $placement = $registry->longPlacement();
        $connection = $placement['connection'] ?? $registry->defaultConnection();
        $driver = $registry->driverOf($connection);
        if ($driver === 'sync') {
            return false;
        }
        if ($driver === null || $driver === 'null') {
            return true;
        }
        $queue = $placement['queue'] ?? (string) (config('queue.connections.'.$connection.'.queue') ?: 'default');
        $beat = $registry->lastHeartbeat($connection, $queue);
        $stale = (int) config('queue.worker_registry.heartbeat_stale_seconds', 300);

        return $beat === null || CarbonImmutable::now()->getTimestamp() - $beat > $stale;
    }

    /**
     * 실행 상태를 남깁니다 (하루).
     *
     * @param  string  $runId  실행 ID
     * @param  array<string, mixed>  $state  상태
     * @return void 반환값 없음
     */
    private function putRunState(string $runId, array $state): void
    {
        app(CacheInterface::class)->put(self::RUN_STATE.$runId, $state + ['updated_at' => CarbonImmutable::now()->toIso8601String()], 86400);
    }

    /**
     * 정책을 저장합니다 (`member_grade.*`).
     *
     * @param  array<string, mixed>  $policy  검증된 값
     * @return array<string, mixed> 저장된 정책
     */
    public function savePolicy(array $policy): array
    {
        $current = (array) $this->settings->getSetting('member_grade', []);
        $merged = array_replace_recursive($current, $policy);

        HookManager::doAction('core.module_settings.before_save', 'sirsoft-ecommerce', ['member_grade' => $merged]);
        $this->settings->setSetting('member_grade', $merged);
        HookManager::doAction('core.module_settings.after_save', 'sirsoft-ecommerce', ['member_grade' => $merged], true);
        $this->gradeService->forgetForecast();

        return $merged;
    }

    /**
     * 요청 값을 등급 속성과 할인 규칙으로 나눕니다. 초대 전용이면 조건을 비운다.
     *
     * @param  array<string, mixed>  $data  값
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>|null} [속성, 규칙|null]
     */
    private function splitPayload(array $data): array
    {
        $rules = array_key_exists('discount_rules', $data) ? (array) $data['discount_rules'] : null;
        unset($data['discount_rules']);
        if (! empty($data['is_invite_only'])) {
            $data['conditions'] = [];
        }

        return [$data, $rules];
    }

    /**
     * 「지금 산정」 동기 처리 상한 (S19).
     *
     * @return int 회원 수
     */
    private function syncLimit(): int
    {
        return (int) config('sirsoft-ecommerce.limits.member_grade_evaluate_sync_max', 5000);
    }
}
