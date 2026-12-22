<?php

namespace Modules\Sirsoft\Ecommerce\Services\MemberGrade;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\GradeChangeReason;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MemberGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;

/**
 * 회원등급 산정 엔진.
 *
 * 정기 산정·「지금 산정」·즉시 승급·미리보기가 모두 이 엔진 하나를 쓴다(S19 — 두 엔진이면 미리보기와 실제가 갈린다).
 *
 * - `periodic` — 정기 산정·지금 산정. 승급·강등 모두.
 * - `immediate` — 구매확정·리뷰 직후 그 회원 1명. 승급만(S33).
 */
class MemberGradeEvaluator
{
    /** 정기 산정 */
    public const MODE_PERIODIC = 'periodic';

    /** 즉시 승급 */
    public const MODE_IMMEDIATE = 'immediate';

    /** 실적 집계 묶음 크기 */
    public const CHUNK = 500;

    /**
     * @param  MemberGradeRepositoryInterface  $grades  등급 저장소
     * @param  UserGradeRepositoryInterface  $userGrades  회원 등급 저장소
     * @param  MemberGradePolicy  $policy  정책
     * @param  MemberGradeService  $gradeService  등급 조회(캐시)
     */
    public function __construct(
        private readonly MemberGradeRepositoryInterface $grades,
        private readonly UserGradeRepositoryInterface $userGrades,
        private readonly MemberGradePolicy $policy,
        private readonly MemberGradeService $gradeService,
    ) {}

    /**
     * 회원 묶음의 실적을 집계합니다.
     *
     * @param  array<int, int>  $userIds  회원 ID
     * @param  CarbonImmutable  $at  기준 시각 (사이트 시간대)
     * @return array<int, array<string, mixed>> 회원 ID => 실적
     */
    public function metricsFor(array $userIds, CarbonImmutable $at): array
    {
        [$from, $to] = $this->policy->period($at);
        $purchase = $this->userGrades->purchaseMetrics($userIds, $from, $to, $this->policy->amountBasis(), $this->policy->minOrderAmountForCount());
        $reviews = $this->userGrades->reviewCounts($userIds, $from, $to, false);
        $photoReviews = $this->userGrades->reviewCounts($userIds, $from, $to, true);
        $joined = $this->userGrades->joinedAt($userIds);
        $tz = TimezoneHelper::getSiteTimezone();
        $appTz = (string) config('app.timezone');

        $metrics = [];
        foreach ($userIds as $uid) {
            $p = $purchase[$uid] ?? ['purchase_amount' => 0.0, 'order_count' => 0, 'last_confirmed_at' => null];
            $joinedAt = isset($joined[$uid]) ? CarbonImmutable::parse($joined[$uid], $appTz)->setTimezone($tz) : null;
            $lastAt = $p['last_confirmed_at'] !== null ? CarbonImmutable::parse($p['last_confirmed_at'], $appTz)->setTimezone($tz) : null;

            $metrics[$uid] = [
                'purchase_amount' => round((float) $p['purchase_amount'], 2),
                'order_count' => (int) $p['order_count'],
                'review_count' => (int) ($reviews[$uid] ?? 0),
                'photo_review_count' => (int) ($photoReviews[$uid] ?? 0),
                'membership_days' => $joinedAt !== null ? (int) $joinedAt->startOfDay()->diffInDays($at->startOfDay()) : 0,
                'last_purchase_days' => $lastAt !== null ? (int) $lastAt->startOfDay()->diffInDays($at->startOfDay()) : null,
                // audit:allow datetime-display-user-timezone reason: 집계 기간은 사이트 시간대 날짜(policy->period) — 재변환 불필요
                'period_from' => $from?->toDateString(),
                // audit:allow datetime-display-user-timezone reason: 집계 기간은 사이트 시간대 날짜(policy->period) — 재변환 불필요
                'period_to' => $to->toDateString(),
            ];
        }

        return $metrics;
    }

    /**
     * 등급 조건을 만족하는지 (4-B-2).
     *
     * @param  MemberGrade  $grade  등급
     * @param  array<string, mixed>  $metrics  실적
     * @return bool 만족 여부 (켜진 조건이 없으면 false)
     */
    public function satisfies(MemberGrade $grade, array $metrics): bool
    {
        $conditions = (array) ($grade->conditions ?? []);
        $results = [];

        foreach ($conditions as $key => $condition) {
            if (! is_array($condition) || empty($condition['enabled'])) {
                continue;
            }
            $results[] = match ($key) {
                'purchase_amount' => $metrics['purchase_amount'] >= (float) ($condition['min'] ?? 0),
                'order_count' => $metrics['order_count'] >= (int) ($condition['min'] ?? 0),
                'membership_days' => $metrics['membership_days'] >= (int) ($condition['min'] ?? 0),
                'review_count' => (! empty($condition['photo_only']) ? $metrics['photo_review_count'] : $metrics['review_count']) >= (int) ($condition['min'] ?? 0),
                'last_purchase_within_days' => $metrics['last_purchase_days'] !== null && $metrics['last_purchase_days'] <= (int) ($condition['days'] ?? 0),
                default => true,
            };
        }

        if ($results === []) {
            return false;
        }

        return $grade->condition_logic === 'or' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }

    /**
     * 실적에 맞는 대상 등급 (초대 전용 제외, 순위 높은 순 첫 만족 등급, 없으면 가장 낮은 순위 — D16).
     *
     * @param  int  $userId  회원 ID
     * @param  array<string, mixed>  $metrics  실적
     * @param  Collection<int, MemberGrade>  $grades  등급 (순위 높은 순)
     * @return MemberGrade|null 대상 등급
     */
    public function targetGradeFor(int $userId, array $metrics, Collection $grades): ?MemberGrade
    {
        $eligible = $grades->filter(fn (MemberGrade $g) => ! $g->is_invite_only)->sortByDesc('rank')->values();
        $target = $eligible->first(fn (MemberGrade $g) => $this->satisfies($g, $metrics)) ?? $eligible->sortBy('rank')->first();

        $target = HookManager::applyFilters('sirsoft-ecommerce.member_grade.resolve_target', $target, $userId, $metrics);

        return $target instanceof MemberGrade ? $target : null;
    }

    /**
     * 바꿀지 정합니다 (4-B-4 ③).
     *
     * @param  MemberGrade  $current  지금 등급
     * @param  MemberGrade|null  $target  대상 등급
     * @param  UserGrade|null  $row  회원 등급 행 (없으면 가입 등급)
     * @param  Collection<int, MemberGrade>  $grades  등급 (순위 높은 순)
     * @param  string  $mode  산정 방식
     * @param  CarbonImmutable  $now  지금
     * @return array{action: string, to: MemberGrade|null, direction: string|null} none|change|pending
     */
    public function decide(MemberGrade $current, ?MemberGrade $target, ?UserGrade $row, Collection $grades, string $mode, CarbonImmutable $now): array
    {
        $none = ['action' => 'none', 'to' => null, 'direction' => null];

        if ($target === null || (int) $target->id === (int) $current->id) {
            return $none;
        }
        // 고정·초대 전용 회원은 산정에서 빠진다 (D11)
        if ($row?->isLockedNow() || $current->is_invite_only) {
            return $none;
        }

        if ((int) $target->rank > (int) $current->rank) {
            return [
                'action' => $target->transition_mode === 'approval' ? 'pending' : 'change',
                'to' => $target,
                'direction' => 'up',
            ];
        }

        // 강등 — 정기 산정에서만 (S33)
        if ($mode !== self::MODE_PERIODIC) {
            return $none;
        }
        $hold = $this->policy->minHoldMonths();
        if ($hold > 0 && $row?->last_promoted_at !== null && CarbonImmutable::parse($row->last_promoted_at)->addMonths($hold)->greaterThan($now)) {
            return $none;
        }
        if ($this->policy->demotionMode() === 'step') {
            $target = $grades->filter(fn (MemberGrade $g) => ! $g->is_invite_only && (int) $g->rank < (int) $current->rank)
                ->sortByDesc('rank')->first() ?? $target;
        }

        return [
            'action' => $this->policy->demotionRequiresApproval() ? 'pending' : 'change',
            'to' => $target,
            'direction' => 'down',
        ];
    }

    /**
     * 회원들을 산정합니다.
     *
     * @param  array<int, int>|null  $userIds  대상 회원 (null 이면 활성 회원 전체)
     * @param  string  $mode  산정 방식
     * @param  bool  $dryRun  바꾸지 않고 세기만
     * @param  CarbonImmutable|null  $at  기준 시각 (사이트 시간대)
     * @param  (callable(int): void)|null  $progress  처리한 회원 수 보고
     * @return array{evaluated: int, promoted: int, demoted: int, pending: int, unchanged: int, distribution: array<int, int>} 결과
     */
    public function evaluate(?array $userIds, string $mode, bool $dryRun = false, ?CarbonImmutable $at = null, ?callable $progress = null): array
    {
        $at ??= CarbonImmutable::now(TimezoneHelper::getSiteTimezone());
        $grades = $this->grades->all();
        $signup = $this->grades->signupDefault();
        $summary = ['evaluated' => 0, 'promoted' => 0, 'demoted' => 0, 'pending' => 0, 'unchanged' => 0, 'distribution' => []];

        if ($grades->isEmpty() || $signup === null) {
            return $summary;
        }
        $byId = $grades->keyBy('id');

        $this->userGrades->chunkActiveUserIds(self::CHUNK, function (array $ids) use ($grades, $byId, $signup, $mode, $dryRun, $at, $progress, &$summary) {
            $metrics = $this->metricsFor($ids, $at);
            $rows = $this->userGrades->findManyByUsers($ids);

            foreach ($ids as $uid) {
                $row = $rows->get($uid);
                $current = $row !== null ? ($byId->get($row->grade_id) ?? $signup) : $signup;
                $target = $this->targetGradeFor($uid, $metrics[$uid], $grades);
                $decision = $this->decide($current, $target, $row, $grades, $mode, $at);
                $summary['evaluated']++;

                $resulting = $current;
                if ($decision['action'] === 'change') {
                    $summary[$decision['direction'] === 'up' ? 'promoted' : 'demoted']++;
                    $resulting = $decision['to'];
                } elseif ($decision['action'] === 'pending') {
                    // 같은 대상으로 이미 대기 중이면 다시 세지 않는다. 즉시 산정은 반려된 대기를 되살리지 않는다.
                    $alreadyPending = $row?->pending_grade_id !== null && (int) $row->pending_grade_id === (int) $decision['to']->id;
                    $rejectedRecently = $mode === self::MODE_IMMEDIATE && $row?->pending_rejected_at !== null;
                    if (! $alreadyPending && ! $rejectedRecently) {
                        $summary['pending']++;
                    } else {
                        $decision['action'] = 'none';
                    }
                } else {
                    $summary['unchanged']++;
                }
                $summary['distribution'][(int) $resulting->id] = ($summary['distribution'][(int) $resulting->id] ?? 0) + 1;

                if (! $dryRun) {
                    $this->persist($uid, $current, $decision, $metrics[$uid], $row, $at);
                }
            }

            if ($progress !== null) {
                $progress(count($ids));
            }
        }, $userIds);

        return $summary;
    }

    /**
     * 기준 시각에 정기 산정을 돌리면 오르고 내릴 회원 수를 셉니다 (저장하지 않음).
     *
     * 산정과 같은 판정(`targetGradeFor`·`decide`)을 쓴다. `evaluate()` 의 요약은 승인을 거칠 변경을 방향 없이 `pending` 하나로
     * 모으므로 따로 센다 — 여기서는 승인을 거칠 변경도 오름·내림으로 센다. 같은 등급으로 이미 승인을 기다리는 회원은 뺀다.
     *
     * @param  CarbonImmutable  $at  기준 시각 (사이트 시간대)
     * @return array{promoted: int, demoted: int} 오를 회원 수·내릴 회원 수
     */
    public function forecast(CarbonImmutable $at): array
    {
        $grades = $this->grades->all();
        $signup = $this->grades->signupDefault();
        $counts = ['promoted' => 0, 'demoted' => 0];

        if ($grades->isEmpty() || $signup === null) {
            return $counts;
        }
        $byId = $grades->keyBy('id');

        $this->userGrades->chunkActiveUserIds(self::CHUNK, function (array $ids) use ($grades, $byId, $signup, $at, &$counts) {
            $metrics = $this->metricsFor($ids, $at);
            $rows = $this->userGrades->findManyByUsers($ids);

            foreach ($ids as $uid) {
                $row = $rows->get($uid);
                $current = $row !== null ? ($byId->get($row->grade_id) ?? $signup) : $signup;
                $decision = $this->decide($current, $this->targetGradeFor($uid, $metrics[$uid], $grades), $row, $grades, self::MODE_PERIODIC, $at);

                if ($decision['action'] === 'none' || ($row?->pending_grade_id !== null && (int) $row->pending_grade_id === (int) $decision['to']->id)) {
                    continue;
                }
                $counts[$decision['direction'] === 'up' ? 'promoted' : 'demoted']++;
            }
        });

        return $counts;
    }

    /**
     * 결정을 저장합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  MemberGrade  $current  지금 등급
     * @param  array{action: string, to: MemberGrade|null, direction: string|null}  $decision  결정
     * @param  array<string, mixed>  $metrics  실적
     * @param  UserGrade|null  $row  회원 등급 행
     * @param  CarbonImmutable  $at  기준 시각
     * @return void 반환값 없음
     */
    private function persist(int $userId, MemberGrade $current, array $decision, array $metrics, ?UserGrade $row, CarbonImmutable $at): void
    {
        $base = ['metrics' => $metrics, 'evaluated_at' => now()];

        if ($decision['action'] === 'none') {
            // 실적만 남긴다 — 행이 없는 회원(가입 등급, 변화 없음)은 행을 만들지 않는다(S43)
            if ($row !== null) {
                $this->userGrades->upsert($userId, $base);
            }

            return;
        }

        if ($decision['action'] === 'pending') {
            $this->userGrades->upsert($userId, $base + [
                'grade_id' => $row?->grade_id ?? $current->id,
                'assigned_at' => $row?->assigned_at ?? now(),
                'pending_grade_id' => $decision['to']->id,
                'pending_direction' => $decision['direction'],
                'pending_since' => now(),
                'pending_rejected_at' => null,
                'pending_metrics' => $metrics,
            ]);

            HookManager::doAction('sirsoft-ecommerce.member_grade.after_pending', $userId, $current, $decision['to'], $decision['direction']);

            return;
        }

        $reason = $decision['direction'] === 'up' ? GradeChangeReason::PROMOTED : GradeChangeReason::DEMOTED;
        $this->changeGrade($userId, $current, $decision['to'], $reason, null, null, $metrics, $base);
    }

    /**
     * 등급을 바꾸고 이력·훅을 남깁니다 (산정·승인·수동 지정 공통). 등급 삭제 이동은 회원을 한꺼번에 옮기므로 이 메서드를 거치지 않는다(`UserGradeRepository::moveGrade`).
     *
     * @param  int  $userId  회원 ID
     * @param  MemberGrade|null  $from  이전 등급
     * @param  MemberGrade  $to  새 등급
     * @param  GradeChangeReason  $reason  사유 유형
     * @param  string|null  $reasonText  사유 문장
     * @param  int|null  $actorId  행위자
     * @param  array<string, mixed>|null  $metrics  실적
     * @param  array<string, mixed>  $extra  행에 더 쓸 값 (고정 등)
     * @return void 반환값 없음
     */
    public function changeGrade(int $userId, ?MemberGrade $from, MemberGrade $to, GradeChangeReason $reason, ?string $reasonText, ?int $actorId, ?array $metrics, array $extra = []): void
    {
        if ($from !== null && (int) $from->id === (int) $to->id) {
            // 같은 등급이면 변경이 아니다 — 남은 승인 대기만 비우고 이력·훅(강등 알림)은 내지 않는다
            $this->userGrades->upsert($userId, array_merge([
                'grade_id' => $to->id,
                'pending_grade_id' => null,
                'pending_direction' => null,
                'pending_since' => null,
                'pending_metrics' => null,
            ], $extra));
            $this->gradeService->forget($userId);

            return;
        }

        $promoted = $from === null || (int) $to->rank > (int) $from->rank;
        $hookContext = [
            'direction' => $promoted ? 'up' : 'down',
            'actor_id' => $actorId,
            'reason' => $reasonText,
        ];

        // 바뀌기 전 훅 — 확장이 변경 직전 상태(이전 등급 행)를 읽을 수 있다
        HookManager::doAction('sirsoft-ecommerce.member_grade.before_change', $userId, $from, $to, $reason->value, $hookContext);

        DB::transaction(function () use ($userId, $from, $to, $reason, $reasonText, $actorId, $metrics, $extra, $promoted) {
            $this->userGrades->upsert($userId, array_merge([
                'grade_id' => $to->id,
                'assigned_at' => now(),
                'pending_grade_id' => null,
                'pending_direction' => null,
                'pending_since' => null,
                'pending_metrics' => null,
            ], $promoted ? ['last_promoted_at' => now()] : [], $extra));

            $this->userGrades->createHistory([
                'user_id' => $userId,
                'from_grade_id' => $from?->id,
                'to_grade_id' => $to->id,
                'from_grade_name' => $from?->name,
                'to_grade_name' => $to->name,
                'reason_type' => $reason->value,
                'reason' => $reasonText,
                'actor_id' => $actorId,
                'metrics' => $metrics,
            ]);
        });

        $this->gradeService->forget($userId);

        try {
            HookManager::doAction('sirsoft-ecommerce.member_grade.after_change', $userId, $from, $to, $reason->value, $hookContext);
        } catch (\Throwable $e) {
            // 알림·보상 실패가 등급 변경을 되돌리지 않는다
            Log::warning('MemberGradeEvaluator: after_change 구독자 실패', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 등급은 그대로 두고 고정 정보만 바꿉니다 (같은 등급 재지정).
     *
     * 등급 변경이 아니므로 변경 이력·`member_grade.before_change`/`after_change` 를 내지 않는다 — 내면 같은 등급인데도
     * 「강등」 알림이 나간다. 대기 중이던 변경은 운영자가 이 등급으로 정했으므로 비운다(수동 지정과 같다).
     *
     * @param  int  $userId  회원 ID
     * @param  MemberGrade  $grade  지금 등급
     * @param  bool  $lock  고정
     * @param  string|null  $lockedUntil  고정 끝나는 날 (Y-m-d)
     * @return void 반환값 없음
     */
    public function updateLockOnly(int $userId, MemberGrade $grade, bool $lock, ?string $lockedUntil): void
    {
        $this->userGrades->upsert($userId, [
            'grade_id' => $grade->id,
            'locked' => $lock,
            'locked_until' => $lockedUntil,
            'pending_grade_id' => null,
            'pending_direction' => null,
            'pending_since' => null,
            'pending_metrics' => null,
            'pending_rejected_at' => null,
        ]);
        $this->gradeService->forget($userId);
    }
}
