<?php

namespace Modules\Sirsoft\Ecommerce\Services\MemberGrade;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueSource;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRewardRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\CouponAutoIssueService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;

/**
 * 등급 혜택 지급 — 정기 쿠폰·정기 적립금(C-3·C-4), 승급 축하 쿠폰·적립금.
 *
 * 쿠폰 중복은 발급 키(`grade:{grade_id}:{주기키}`, `grade_promotion:{grade_id}`)의 유니크가, 적립금 중복은
 * `ecommerce_user_grade_rewards` 의 키(`mileage:{grade_id}:{주기키}`, `promotion_mileage:{grade_id}`)가 막는다.
 */
class GradeBenefitService
{
    private const CHUNK = 500;

    /**
     * @param  CouponRepositoryInterface  $coupons  쿠폰 저장소
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  UserGradeRewardRepositoryInterface  $rewards  혜택 지급 기록
     * @param  CouponAutoIssueService  $autoIssue  쿠폰 자동 발급
     * @param  UserMileageService  $mileage  적립금
     * @param  EcommerceSettingsService  $settings  설정
     */
    public function __construct(
        private readonly CouponRepositoryInterface $coupons,
        private readonly MemberGradeRepositoryInterface $grades,
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly UserGradeRewardRepositoryInterface $rewards,
        private readonly CouponAutoIssueService $autoIssue,
        private readonly UserMileageService $mileage,
        private readonly EcommerceSettingsService $settings,
    ) {}

    /**
     * 주기 설정이 오늘에 해당하면 주기 키를 돌려줍니다.
     *
     * 쿠폰 `periodic_cycle` 은 `{type: monthly_day|weekday|quarter_first, day}`, 등급 정기 적립금 `periodic_mileage` 는
     * `{cycle: monthly|yearly, cycle_day}`(저장 검증 값 — 매월 N일, 매년 1월 N일)다.
     *
     * @param  array<string, mixed>|null  $cycle  주기 설정
     * @param  CarbonImmutable  $today  오늘 (사이트 시간대)
     * @return string|null 주기 키 (예 2026-12·2026-W51·2026-Q4·2026), 오늘이 아니면 null
     */
    public function cycleKey(?array $cycle, CarbonImmutable $today): ?string
    {
        $type = $cycle['type'] ?? $cycle['cycle'] ?? null;
        $day = (int) ($cycle['day'] ?? $cycle['cycle_day'] ?? 1);

        return match ($type) {
            // audit:allow datetime-display-user-timezone reason: 지급 주기 중복 방지 키(기계값) — $today 는 사이트 시간대
            'monthly_day', 'monthly' => $today->day === min(max($day, 1), $today->daysInMonth) ? $today->format('Y-m') : null,
            // audit:allow datetime-display-user-timezone reason: 지급 주기 중복 방지 키(기계값) — $today 는 사이트 시간대
            'yearly' => $today->month === 1 && $today->day === min(max($day, 1), 31) ? $today->format('Y') : null,
            'weekday' => $today->dayOfWeekIso === min(max($day, 1), 7) ? $today->format('o-\WW') : null,
            'quarter_first' => $today->day === 1 && in_array($today->month, [1, 4, 7, 10], true)
                // audit:allow datetime-display-user-timezone reason: 지급 주기 중복 방지 키(기계값) — $today 는 사이트 시간대
                ? $today->format('Y').'-Q'.$today->quarter : null,
            default => null,
        };
    }

    /**
     * 오늘이 주기일인 정기 쿠폰·적립금을 지급합니다.
     *
     * @param  CarbonImmutable  $today  오늘
     * @param  bool  $dryRun  지급 없이 대상만 센다
     * @return array{coupons: int, mileage: int} 지급(또는 대상) 건수
     */
    public function grantPeriodic(CarbonImmutable $today, bool $dryRun = false): array
    {
        $summary = ['coupons' => 0, 'mileage' => 0];
        $grades = $this->grades->all();

        foreach ($this->coupons->getAutoIssueCouponIds(CouponIssueCondition::GRADE_PERIODIC) as $couponId) {
            $coupon = $this->coupons->findById((int) $couponId);
            $key = $coupon !== null ? $this->cycleKey($coupon->periodic_cycle, $today) : null;
            if ($key === null) {
                continue;
            }
            foreach ($this->targetGrades($coupon, $grades) as $grade) {
                $this->eachMember($grade, function (array $userIds) use ($coupon, $grade, $key, $dryRun, &$summary) {
                    foreach ($userIds as $userId) {
                        if ($dryRun) {
                            $summary['coupons']++;

                            continue;
                        }
                        $issue = $this->autoIssue->issueOne((int) $coupon->id, $userId, CouponIssueSource::GRADE_PERIODIC,
                            'grade:'.$grade->id.':'.$key, null, ['grade_id' => $grade->id]);
                        $summary['coupons'] += $issue !== null ? 1 : 0;
                    }
                });
            }
        }

        if (! $this->mileageEnabled()) {
            return $summary;
        }
        foreach ($grades as $grade) {
            $config = is_array($grade->periodic_mileage) ? $grade->periodic_mileage : null;
            $amount = (int) ($config['amount'] ?? 0);
            $key = $amount > 0 ? $this->cycleKey($config, $today) : null;
            if ($key === null) {
                continue;
            }
            $rewardKey = 'mileage:'.$grade->id.':'.$key;
            $this->eachMember($grade, function (array $userIds) use ($grade, $amount, $config, $rewardKey, $dryRun, &$summary) {
                foreach ($userIds as $userId) {
                    if ($this->rewards->exists($userId, $rewardKey)) {
                        continue;
                    }
                    if ($dryRun) {
                        $summary['mileage']++;

                        continue;
                    }
                    $summary['mileage'] += $this->earn($userId, $grade, $amount, $config['expiry_days'] ?? null, 'periodic_mileage', $rewardKey) ? 1 : 0;
                }
            });
        }

        return $summary;
    }

    /**
     * 승급 축하 쿠폰·적립금을 지급합니다 — 그 등급에 처음 오른 회원만.
     *
     * @param  int  $userId  회원 ID
     * @param  MemberGrade  $grade  오른 등급
     * @return array{coupons: int, mileage: int} 지급 건수
     */
    public function grantPromotion(int $userId, MemberGrade $grade): array
    {
        $summary = ['coupons' => 0, 'mileage' => 0];
        $couponRewardKey = 'promotion:'.$grade->id;

        if (! $this->rewards->exists($userId, $couponRewardKey)) {
            foreach ($this->coupons->getAutoIssueCouponIds(CouponIssueCondition::GRADE_PROMOTION) as $couponId) {
                $coupon = $this->coupons->findById((int) $couponId);
                if ($coupon === null || ! $this->targetsGrade($coupon, $grade)) {
                    continue;
                }
                $issue = $this->autoIssue->issueOne((int) $coupon->id, $userId, CouponIssueSource::GRADE_PROMOTION,
                    'grade_promotion:'.$grade->id, null, ['grade_id' => $grade->id]);
                $summary['coupons'] += $issue !== null ? 1 : 0;
            }
            $this->rewards->record([
                'user_id' => $userId, 'grade_id' => $grade->id, 'reward_type' => 'promotion_coupon',
                'reward_key' => $couponRewardKey, 'ref_id' => null,
            ]);
        }

        $amount = (int) ($grade->promotion_mileage ?? 0);
        $mileageKey = 'promotion_mileage:'.$grade->id;
        if ($amount > 0 && $this->mileageEnabled() && ! $this->rewards->exists($userId, $mileageKey)) {
            $summary['mileage'] += $this->earn($userId, $grade, $amount, null, 'promotion_mileage', $mileageKey) ? 1 : 0;
        }

        return $summary;
    }

    /**
     * 적립금을 지급하고 기록합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  MemberGrade  $grade  등급
     * @param  int  $amount  금액
     * @param  mixed  $expiryDays  유효기간 일수 (null 이면 기본)
     * @param  string  $type  기록 유형
     * @param  string  $rewardKey  중복 방지 키
     * @return bool 지급 여부
     */
    private function earn(int $userId, MemberGrade $grade, int $amount, mixed $expiryDays, string $type, string $rewardKey): bool
    {
        try {
            $tx = $this->mileage->systemEarn($userId, MileageTransactionTypeEnum::GRADE_EARN, $amount,
                __('sirsoft-ecommerce::messages.member_grade.benefit_memo.'.$type, ['grade' => $grade->getLocalizedName()]),
                $expiryDays !== null ? (int) $expiryDays : null, 'grade');
        } catch (\Throwable $e) {
            Log::warning('GradeBenefitService: 적립금 지급 실패', ['user_id' => $userId, 'grade_id' => $grade->id, 'error' => $e->getMessage()]);

            return false;
        }
        if ($tx === null) {
            return false;
        }
        $this->rewards->record([
            'user_id' => $userId, 'grade_id' => $grade->id, 'reward_type' => $type,
            'reward_key' => $rewardKey, 'ref_id' => $tx->id,
        ]);

        return true;
    }

    /**
     * 쿠폰 대상 등급 (비우면 모든 등급).
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  iterable<int, MemberGrade>  $grades  전체 등급
     * @return array<int, MemberGrade> 대상
     */
    private function targetGrades(Coupon $coupon, iterable $grades): array
    {
        $result = [];
        foreach ($grades as $grade) {
            if ($this->targetsGrade($coupon, $grade)) {
                $result[] = $grade;
            }
        }

        return $result;
    }

    /**
     * 쿠폰이 그 등급을 대상으로 하는가.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  MemberGrade  $grade  등급
     * @return bool 대상 여부
     */
    private function targetsGrade(Coupon $coupon, MemberGrade $grade): bool
    {
        $ids = $coupon->target_grade_ids;

        return ! is_array($ids) || $ids === [] || in_array((int) $grade->id, array_map('intval', $ids), true);
    }

    /**
     * 등급의 활성 회원을 묶음으로 돕니다 (가입 등급은 행 없는 회원 포함, S43).
     *
     * @param  MemberGrade  $grade  등급
     * @param  callable(array<int, int>): void  $callback  묶음 처리
     * @return void 반환값 없음
     */
    private function eachMember(MemberGrade $grade, callable $callback): void
    {
        $this->userGrades->chunkUserIdsInGrade((int) $grade->id, (bool) $grade->is_signup_default, self::CHUNK, $callback);
    }

    /**
     * 적립금 기능이 켜져 있는가.
     *
     * @return bool 켜짐
     */
    private function mileageEnabled(): bool
    {
        return (bool) $this->settings->getSetting('mileage.enabled', false);
    }
}
