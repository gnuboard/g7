<?php

namespace Modules\Sirsoft\Ecommerce\Services\MemberGrade;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Support\EarnedPointsFormatter;

/**
 * 고객용 내 등급.
 *
 * 지금 등급·혜택, 전체 등급표, 다음 등급까지 남은 실적, 다음 산정일, 강등 예상(지금 실적으로 다음 산정일에 내려가면 그 등급).
 */
class MemberGradeUserService
{
    /**
     * @param  MemberGradeService  $gradeService  등급 조회
     * @param  MemberGradeEvaluator  $evaluator  산정 엔진
     * @param  MemberGradePolicy  $policy  정책
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  UserRepositoryInterface  $users  회원 저장소
     * @param  SaleDiscountSourceRepositoryInterface  $discountSources  등급 상시할인 규칙 저장소
     */
    public function __construct(
        private readonly MemberGradeService $gradeService,
        private readonly MemberGradeEvaluator $evaluator,
        private readonly MemberGradePolicy $policy,
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly UserRepositoryInterface $users,
        private readonly SaleDiscountSourceRepositoryInterface $discountSources,
    ) {}

    /**
     * 회원 식별자(숫자 id 또는 uuid)를 숫자 회원 id 로 바꿉니다.
     *
     * 관리자 회원 상세 화면의 주소는 uuid 라 등급 탭은 uuid 로 요청한다. 등급 행·이력은 숫자 id 로 묶인다.
     *
     * @param  string  $identifier  숫자 id 또는 uuid
     * @return int|null 회원 id(없는 회원이면 null)
     */
    public function resolveUserId(string $identifier): ?int
    {
        $user = ctype_digit($identifier)
            ? $this->users->findById((int) $identifier)
            : $this->users->findByUuid($identifier);

        return $user ? (int) $user->id : null;
    }

    /**
     * 내 등급 요약.
     *
     * @param  int  $userId  회원 ID
     * @return array<string, mixed> 요약
     */
    public function summary(int $userId): array
    {
        $grade = $this->gradeService->gradeOf($userId);
        $grades = $this->gradeService->all();
        $row = $this->userGrades->findByUser($userId);
        $now = CarbonImmutable::now(TimezoneHelper::getSiteTimezone());
        $metrics = $this->evaluator->metricsFor([$userId], $now)[$userId];
        $nextEvaluation = $this->policy->nextEvaluationDate();

        // 다음 등급 = 지금보다 한 단계 높은 비초대 등급
        $next = $grade === null ? null : $grades
            ->filter(fn (MemberGrade $g) => ! $g->is_invite_only && (int) $g->rank > (int) $grade->rank)
            ->sortBy('rank')->first();

        // 강등 예상 — 정기 산정과 같은 결정(decide)을 다음 산정일 기준으로 돌린다: 고정·초대 전용 제외, 최소 유지 기간 안이면 없음,
        // step 이면 한 단계 아래, 승인제면 운영자 승인 뒤 바뀐다는 표시(`requires_approval`)
        $forecast = null;
        if ($grade !== null) {
            $cutoff = $this->policy->evaluationCutoff($nextEvaluation);
            $target = $this->evaluator->targetGradeFor($userId, $this->evaluator->metricsFor([$userId], $cutoff)[$userId], $grades);
            $decision = $this->evaluator->decide($grade, $target, $row, $grades, MemberGradeEvaluator::MODE_PERIODIC, $cutoff);
            if ($decision['direction'] === 'down' && $decision['to'] instanceof MemberGrade) {
                $forecast = [
                    'grade' => $this->gradeCard($decision['to']),
                    // audit:allow datetime-display-user-timezone reason: 산정일은 사이트 시간대 달력 날짜(policy->nextEvaluationDate) — 재변환 불필요
                    'date' => $nextEvaluation->toDateString(),
                    'requires_approval' => $decision['action'] === 'pending',
                ];
            }
        }

        $rules = $this->discountSources->activeGradeRulesByGrade($grades->pluck('id')->map(fn ($id) => (int) $id)->all());
        $discountsOf = fn (MemberGrade $g): array => ['discounts' => $this->discountBenefits($rules->get((int) $g->id), $now)];

        return [
            'grade' => $grade !== null ? $this->gradeCard($grade) + $discountsOf($grade) : null,
            'grades' => $grades->filter(fn (MemberGrade $g) => ! $g->is_invite_only || (int) $g->id === (int) $grade?->id)
                ->map(fn (MemberGrade $g) => $this->gradeCard($g) + $discountsOf($g) + [
                    'conditions' => $g->conditions,
                    'condition_logic' => $g->condition_logic,
                    'purchase_amount_min_formatted' => ecommerce_format_price((float) (((array) $g->conditions)['purchase_amount']['min'] ?? 0)),
                ])
                ->values()->all(),
            'metrics' => $metrics + ['purchase_amount_formatted' => ecommerce_format_price((float) $metrics['purchase_amount'])],
            'progress' => $next === null ? null : $this->progress($next, $metrics),
            // audit:allow datetime-display-user-timezone reason: 산정일은 사이트 시간대 달력 날짜(policy->nextEvaluationDate) — 재변환 불필요
            'next_evaluation_date' => $nextEvaluation->toDateString(),
            'demotion_forecast' => $forecast,
            'locked' => (bool) ($row?->isLockedNow() ?? false),
            'pending' => $row?->pending_grade_id !== null,
        ];
    }

    /**
     * 내 등급 이력.
     *
     * 화면은 서버가 사용자 시간대로 만든 `created_at_formatted`(Y-m-d H:i:s)·`created_date_formatted`(Y-m-d)를 그린다 —
     * 원본 `created_at` 은 UTC 라 그 문자열을 잘라 쓰면 한국 시각 0~9시(정기 산정 03:30 포함)의 이력이 전날로 보인다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $perPage  페이지 크기
     * @return LengthAwarePaginator 이력
     */
    public function history(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        $page = $this->userGrades->paginateHistory($userId, $perPage);
        $page->getCollection()->each(function ($row): void {
            $row->setAttribute('created_at_formatted', TimezoneHelper::toUserDateTimeString($row->created_at));
            $row->setAttribute('created_date_formatted', TimezoneHelper::toUserDateString($row->created_at));
        });

        return $page;
    }

    /**
     * 다음 등급까지 남은 실적 (금액은 기본 통화로 포맷한 값을 함께 준다).
     *
     * @param  MemberGrade  $next  다음 등급
     * @param  array<string, mixed>  $metrics  지금 실적
     * @return array<string, mixed> 진행 값
     */
    private function progress(MemberGrade $next, array $metrics): array
    {
        $conditions = (array) $next->conditions;
        $remainingAmount = $this->remaining($next, 'purchase_amount', (float) $metrics['purchase_amount']);
        $remainingCount = $this->remaining($next, 'order_count', (float) $metrics['order_count']);

        return [
            'next_grade' => $this->gradeCard($next),
            'remaining_amount' => $remainingAmount,
            'remaining_amount_formatted' => $remainingAmount !== null ? ecommerce_format_price($remainingAmount) : null,
            'target_amount_formatted' => $remainingAmount !== null ? ecommerce_format_price((float) ($conditions['purchase_amount']['min'] ?? 0)) : null,
            'remaining_count' => $remainingCount,
            // 목표는 조건 값 그대로 — 실적 + 남은 값으로 되짚으면 이미 넘은 회원에게 실적이 목표로 보인다
            'target_count' => $remainingCount !== null ? (int) ($conditions['order_count']['min'] ?? 0) : null,
            // 다음 등급이 승인제면 조건을 채워도 관리자 확인 뒤 바뀐다 — 「관리자 확인 뒤 바뀌어요」(V10)
            'requires_approval' => $next->transition_mode === 'approval',
        ];
    }

    /**
     * 화면용 등급 값.
     *
     * @param  MemberGrade  $grade  등급
     * @return array<string, mixed> 값
     */
    private function gradeCard(MemberGrade $grade): array
    {
        return [
            'id' => (int) $grade->id,
            'name' => $grade->getLocalizedName(),
            'rank' => (int) $grade->rank,
            'badge_color' => $grade->badge_color,
            'badge_icon_spec' => $grade->badgeIcon(),
            'benefit_text' => $grade->getLocalizedBenefitText(),
            'earn_bonus_type' => $grade->earn_bonus_type,
            'earn_bonus_value' => (float) $grade->earn_bonus_value,
            // 정액 추가 적립은 마일리지(포인트) — 통화 기호 대신 포인트 표기
            'earn_bonus_value_formatted' => EarnedPointsFormatter::format((float) $grade->earn_bonus_value),
            'shipping_benefit_type' => $grade->shipping_benefit_type,
            'shipping_benefit_threshold' => $grade->shipping_benefit_threshold !== null ? (float) $grade->shipping_benefit_threshold : null,
            'shipping_benefit_threshold_formatted' => $grade->shipping_benefit_threshold !== null ? ecommerce_format_price((float) $grade->shipping_benefit_threshold) : null,
        ];
    }

    /**
     * 등급 상시할인 규칙을 혜택 목록으로 만듭니다 — 기간이 끝난 규칙은 뺀다.
     *
     * @param  Collection|null  $rules  그 등급의 켜진 규칙 (정렬 순)
     * @param  CarbonImmutable  $now  지금 (사이트 시간대)
     * @return array<int, array{label: string, discount_type: string, value: float, value_formatted: string, conditional: bool}> 할인 혜택 (정률은 「5%」, 정액은 금액. conditional = 대상 상품·결제수단·수량 등 조건이 있음)
     */
    private function discountBenefits(?Collection $rules, CarbonImmutable $now): array
    {
        return ($rules ?? collect())
            ->filter(function (GradeDiscountRule $rule) use ($now): bool {
                $until = ((array) ($rule->conditions ?? []))['period']['to'] ?? null;

                return (float) $rule->discount_value > 0
                    && (empty($until) || $now->lte(CarbonImmutable::parse((string) $until, $now->getTimezone())));
            })
            ->map(fn (GradeDiscountRule $rule) => [
                'label' => $rule->getLocalizedName(),
                'discount_type' => $rule->discount_type === 'fixed' ? 'fixed' : 'rate',
                'value' => (float) $rule->discount_value,
                'value_formatted' => $rule->discount_type === 'fixed'
                    ? ecommerce_format_price((float) $rule->discount_value)
                    : (float) $rule->discount_value.'%',
                'conditional' => array_filter(Arr::dot(Arr::except((array) ($rule->conditions ?? []), 'period')), fn ($v) => ! empty($v)) !== [],
            ])
            ->values()->all();
    }

    /**
     * 다음 등급 조건까지 남은 값 (조건이 꺼져 있으면 null).
     *
     * @param  MemberGrade  $next  다음 등급
     * @param  string  $key  조건 키
     * @param  float  $current  지금 값
     * @return float|null 남은 값
     */
    private function remaining(MemberGrade $next, string $key, float $current): ?float
    {
        $condition = ((array) $next->conditions)[$key] ?? null;
        if (! is_array($condition) || empty($condition['enabled'])) {
            return null;
        }

        return max(0.0, (float) ($condition['min'] ?? 0) - $current);
    }
}
