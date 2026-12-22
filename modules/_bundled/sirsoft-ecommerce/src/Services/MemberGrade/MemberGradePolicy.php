<?php

namespace Modules\Sirsoft\Ecommerce\Services\MemberGrade;

use App\Helpers\TimezoneHelper;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;

/**
 * 회원등급 정책 설정 읽기.
 *
 * 집계 기간(D3)·산정 주기(S34)·강등 규칙(D9·D10)을 설정에서 읽어 날짜로 바꾼다. 날짜 판정은 사이트 시간대 기준이다.
 */
class MemberGradePolicy
{
    /**
     * @param  EcommerceSettingsService  $settings  설정 서비스
     */
    public function __construct(private readonly EcommerceSettingsService $settings) {}

    /**
     * 설정 값을 읽습니다.
     *
     * @param  string  $key  `member_grade.` 아래 키
     * @param  mixed  $default  기본값
     * @return mixed 값
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->settings->getSetting('member_grade.'.$key, $default);
    }

    /**
     * 정책 전체.
     *
     * @return array<string, mixed> `member_grade` 설정
     */
    public function all(): array
    {
        return (array) $this->settings->getSetting('member_grade', []);
    }

    /**
     * 실적 금액 기준 (S16).
     *
     * @return string discounted|paid|list
     */
    public function amountBasis(): string
    {
        $basis = (string) $this->get('amount_basis', 'discounted');

        return in_array($basis, ['discounted', 'paid', 'list'], true) ? $basis : 'discounted';
    }

    /**
     * 주문 수로 셀 최소 주문 금액 (D5).
     *
     * @return float 금액
     */
    public function minOrderAmountForCount(): float
    {
        return max(0.0, (float) $this->get('min_order_amount_for_count', 0));
    }

    /**
     * 산정 시점 (D8).
     *
     * @return bool 승급 즉시면 true
     */
    public function promotesImmediately(): bool
    {
        return $this->get('timing', 'promote_immediately') === 'promote_immediately';
    }

    /**
     * 강등 방식 (D9).
     *
     * @return string direct|step
     */
    public function demotionMode(): string
    {
        return $this->get('demotion_mode', 'direct') === 'step' ? 'step' : 'direct';
    }

    /**
     * 승급 후 최소 유지 개월 (D9).
     *
     * @return int 개월
     */
    public function minHoldMonths(): int
    {
        return max(0, (int) $this->get('min_hold_months', 0));
    }

    /**
     * 강등 승인 필요 (D10).
     *
     * @return bool 필요 여부
     */
    public function demotionRequiresApproval(): bool
    {
        return (bool) $this->get('demotion_requires_approval', false);
    }

    /**
     * 강등 예고 일수 (D23, 0 = 안 보냄).
     *
     * @return int 일수
     */
    public function demotionNoticeDays(): int
    {
        return max(0, (int) $this->get('demotion_notice_days', 7));
    }

    /**
     * 사이트 시간대 오늘 0시.
     *
     * @return CarbonImmutable 오늘
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(TimezoneHelper::getSiteTimezone())->startOfDay();
    }

    /**
     * 정기 산정의 기준 시각 — 산정일 전날 23:59:59.
     *
     * 정기 산정과 그 결과를 미리 세는 곳(강등 예고·대시보드 예정 인원·고객 강등 예상)은 모두 이 시각을 쓴다.
     *
     * @param  CarbonImmutable  $evaluationDay  산정일 0시 (사이트 시간대)
     * @return CarbonImmutable 기준 시각
     */
    public function evaluationCutoff(CarbonImmutable $evaluationDay): CarbonImmutable
    {
        return $evaluationDay->startOfDay()->subSecond();
    }

    /**
     * 집계 기간 (D3). 평생이면 [null, 기준 시각]. 시작과 끝을 모두 포함한다.
     *
     * 기준 시각은 집계에 드는 마지막 순간이다. 정기 산정은 전날 23:59:59 를 넘기므로, 기간은 그 다음 순간(산정일 0시)에서
     * 거꾸로 잡는다. 기준 시각에서 바로 빼면 방금 끝난 달력 기간을 놓치고, 말일에서 개월을 뺄 때 하루가 빠지거나 더해진다.
     *
     * @param  CarbonImmutable  $at  기준 시각 (사이트 시간대)
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable} [시작, 끝]
     */
    public function period(CarbonImmutable $at): array
    {
        $type = (string) $this->get('period.type', 'lifetime');
        $next = $at->addSecond();

        if ($type === 'rolling') {
            $value = max(1, (int) $this->get('period.rolling_value', 12));
            $from = $this->get('period.rolling_unit', 'month') === 'day' ? $next->subDays($value) : $next->subMonthsNoOverflow($value);

            return [$from, $at];
        }

        if ($type === 'calendar') {
            [$start, $end] = $this->previousCalendarPeriod($next->startOfDay());

            return [$start, $end];
        }

        return [null, $at];
    }

    /**
     * 직전 달력 기간 [시작 0시, 끝 23:59:59] (S34).
     *
     * @param  CarbonImmutable  $day  기준 날짜
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} 기간
     */
    public function previousCalendarPeriod(CarbonImmutable $day): array
    {
        $unit = (string) $this->get('period.calendar_unit', 'year');
        $currentStart = $this->calendarPeriodStart($day, $unit);
        $prevStart = match ($unit) {
            'month' => $currentStart->subMonth(),
            'quarter' => $currentStart->subMonths(3),
            'half' => $currentStart->subMonths(6),
            default => $currentStart->subYear(),
        };

        return [$prevStart, $currentStart->subSecond()];
    }

    /**
     * 날짜가 속한 달력 기간의 시작.
     *
     * @param  CarbonImmutable  $day  날짜
     * @param  string  $unit  year|half|quarter|month
     * @return CarbonImmutable 시작
     */
    private function calendarPeriodStart(CarbonImmutable $day, string $unit): CarbonImmutable
    {
        return match ($unit) {
            'month' => $day->startOfMonth(),
            'quarter' => $day->startOfQuarter(),
            'half' => $day->month <= 6 ? $day->startOfYear() : $day->startOfYear()->addMonths(6),
            default => $day->startOfYear(),
        };
    }

    /**
     * 그 날이 정기 산정일인지 (S34).
     *
     * @param  CarbonImmutable  $day  날짜 (사이트 시간대)
     * @return bool 산정일 여부
     */
    public function isEvaluationDay(CarbonImmutable $day): bool
    {
        // 직전 달력 기간이면 기간 끝 다음 날(= 새 기간 첫날)에 한 번
        if ($this->get('period.type', 'lifetime') === 'calendar') {
            $unit = (string) $this->get('period.calendar_unit', 'year');

            return $this->calendarPeriodStart($day, $unit)->isSameDay($day);
        }

        return match ((string) $this->get('schedule.cycle', 'monthly')) {
            'daily' => true,
            'weekly' => $day->dayOfWeekIso === max(1, min(7, (int) $this->get('schedule.weekday', 1))),
            'yearly' => $day->month === max(1, min(12, (int) $this->get('schedule.month', 1)))
                && $day->day === max(1, min(28, (int) $this->get('schedule.day', 1))),
            default => $day->day === max(1, min(28, (int) $this->get('schedule.day', 1))),
        };
    }

    /**
     * 다음 정기 산정일 (오늘 포함하지 않음).
     *
     * @param  CarbonImmutable|null  $from  기준 날짜 (기본 오늘)
     * @return CarbonImmutable 다음 산정일
     */
    public function nextEvaluationDate(?CarbonImmutable $from = null): CarbonImmutable
    {
        $day = ($from ?? $this->today())->addDay();
        for ($i = 0; $i < 400; $i++) {
            if ($this->isEvaluationDay($day)) {
                return $day;
            }
            $day = $day->addDay();
        }

        return $day;
    }
}
