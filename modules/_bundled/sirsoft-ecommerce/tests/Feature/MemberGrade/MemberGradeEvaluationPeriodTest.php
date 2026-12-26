<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeAdminService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradePolicy;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeUserService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 정기 산정일에 집계 기간이 정확히 어느 날부터 어느 날까지인지 — 집계 기간 설정 전 종류.
 *
 * 정기 산정·강등 예고·대시보드 예정 인원·고객 강등 예상이 같은 기간을 보는지도 잰다.
 */
class MemberGradeEvaluationPeriodTest extends ModuleTestCase
{
    /**
     * 활성 회원과 등급을 비운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        User::query()->update(['status' => 'inactive']);
        UserGrade::query()->delete();
        MemberGrade::query()->delete();
        app(MemberGradeService::class)->forget();
        $this->policy(['amount_basis' => 'paid', 'min_order_amount_for_count' => 0, 'schedule.cycle' => 'monthly', 'schedule.day' => 1,
            'demotion_mode' => 'direct', 'min_hold_months' => 0, 'demotion_requires_approval' => false, 'demotion_notice_days' => 7]);
    }

    /**
     * 정책 값을 쓴다.
     *
     * @param  array<string, mixed>  $values  `member_grade.` 아래 키 => 값
     * @return void 반환값 없음
     */
    private function policy(array $values): void
    {
        foreach ($values as $key => $value) {
            app(EcommerceSettingsService::class)->setSetting('member_grade.'.$key, $value);
        }
    }

    /**
     * 등급을 만든다.
     *
     * @param  string  $name  이름
     * @param  int  $rank  순위
     * @param  array<string, mixed>  $conditions  조건
     * @return MemberGrade 등급
     */
    private function grade(string $name, int $rank, array $conditions = []): MemberGrade
    {
        $grade = MemberGrade::query()->create([
            'name' => ['ko' => $name, 'en' => $name], 'rank' => $rank, 'badge_color' => '#101828', 'is_signup_default' => $rank === 1,
            'is_invite_only' => false, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'conditions' => $conditions,
            'earn_bonus_type' => 'none', 'earn_bonus_value' => 0, 'shipping_benefit_type' => 'none', 'shipping_benefit_overseas' => false,
        ]);
        app(MemberGradeService::class)->forget();

        return $grade;
    }

    /**
     * 등급이 있는 활성 회원을 만든다.
     *
     * @param  MemberGrade  $grade  등급
     * @param  string  $joined  가입 시각 (사이트 시간대)
     * @return User 회원
     */
    private function member(MemberGrade $grade, string $joined = '2020-01-01 00:00:00'): User
    {
        $user = $this->createUser();
        $user->forceFill(['status' => 'active', 'created_at' => $this->utc($joined)])->save();
        UserGrade::query()->create(['user_id' => $user->id, 'grade_id' => $grade->id, 'assigned_at' => now()]);

        return $user;
    }

    /**
     * 사이트 시간대 시각을 저장 시각으로 바꾼다.
     *
     * @param  string  $when  사이트 시간대 시각
     * @return string 저장 시각
     */
    private function utc(string $when): string
    {
        return CarbonImmutable::parse($when, TimezoneHelper::getSiteTimezone())->setTimezone((string) config('app.timezone'))->toDateTimeString();
    }

    /**
     * 구매확정 주문을 만든다.
     *
     * @param  User  $user  회원
     * @param  string  $when  확정 시각 (사이트 시간대)
     * @param  int  $amount  결제 금액
     * @return void 반환값 없음
     */
    private function purchase(User $user, string $when, int $amount): void
    {
        $order = Order::factory()->create(['user_id' => $user->id, 'order_status' => OrderStatusEnum::CONFIRMED,
            'promotions_applied_snapshot' => [], 'shipping_policy_applied_snapshot' => []]);
        OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::CONFIRMED, 'subtotal_price' => $amount, 'subtotal_paid_amount' => $amount])
            ->forceFill(['confirmed_at' => $this->utc($when), 'subtotal_points_used_amount' => 0])->save();
    }

    /**
     * 집계 기간 설정과 산정일, 세어야 할 첫날·마지막 날.
     *
     * @return array<string, array{array<string, mixed>, string, string|null, string}> 정책, 산정일, 첫날(누적이면 null), 마지막 날
     */
    public static function periods(): array
    {
        $calendar = fn (string $unit): array => ['period.type' => 'calendar', 'period.calendar_unit' => $unit];
        $rolling = fn (int $value, string $unit): array => ['period.type' => 'rolling', 'period.rolling_value' => $value, 'period.rolling_unit' => $unit];

        return [
            '평생 누적' => [['period.type' => 'lifetime'], '2027-01-01', null, '2026-12-31'],
            '직전 달' => [$calendar('month'), '2027-01-01', '2026-12-01', '2026-12-31'],
            '직전 달 — 2월' => [$calendar('month'), '2028-03-01', '2028-02-01', '2028-02-29'],
            '직전 분기 — 1월' => [$calendar('quarter'), '2027-01-01', '2026-10-01', '2026-12-31'],
            '직전 분기 — 4월' => [$calendar('quarter'), '2027-04-01', '2027-01-01', '2027-03-31'],
            '직전 반기 — 1월' => [$calendar('half'), '2027-01-01', '2026-07-01', '2026-12-31'],
            '직전 반기 — 7월' => [$calendar('half'), '2027-07-01', '2027-01-01', '2027-06-30'],
            '직전 해' => [$calendar('year'), '2027-01-01', '2026-01-01', '2026-12-31'],
            '최근 1개월 — 31일 뒤' => [$rolling(1, 'month'), '2027-01-01', '2026-12-01', '2026-12-31'],
            '최근 1개월 — 2월 뒤' => [$rolling(1, 'month'), '2027-03-01', '2027-02-01', '2027-02-28'],
            '최근 6개월' => [$rolling(6, 'month'), '2027-01-01', '2026-07-01', '2026-12-31'],
            '최근 12개월' => [$rolling(12, 'month'), '2027-01-01', '2026-01-01', '2026-12-31'],
            '최근 12개월 — 윤년' => [$rolling(12, 'month'), '2028-03-01', '2027-03-01', '2028-02-29'],
            '최근 30일' => [$rolling(30, 'day'), '2027-01-01', '2026-12-02', '2026-12-31'],
        ];
    }

    /**
     * 산정일의 정기 산정 명령이 기간 첫날 0시부터 마지막 날 23:59:59 까지의 실적만 센다.
     *
     * @scenario case=grade_period_boundaries_on_evaluation_day
     *
     * @effects grade_period_boundaries_on_evaluation_day
     *
     * @param  array<string, mixed>  $policy  집계 기간
     * @param  string  $day  산정일
     * @param  string|null  $first  첫날
     * @param  string  $last  마지막 날
     * @return void 반환값 없음
     */
    #[DataProvider('periods')]
    public function test_periodic_evaluation_counts_exactly_the_period(array $policy, string $day, ?string $first, string $last): void
    {
        $this->policy($policy);
        $user = $this->member($this->grade('basic', 1));
        $from = CarbonImmutable::parse($first ?? '2024-01-01', TimezoneHelper::getSiteTimezone());
        $this->purchase($user, $from->subSecond()->toDateTimeString(), 1);
        $this->purchase($user, $from->toDateTimeString(), 10);
        $this->purchase($user, $last.' 23:59:59', 100);
        $this->purchase($user, $day.' 00:00:00', 1000);

        $this->artisan('sirsoft-ecommerce:evaluate-member-grades', ['--date' => $day])->assertSuccessful();

        $metrics = UserGrade::query()->where('user_id', $user->id)->firstOrFail()->metrics;
        $this->assertSame([$first, $last], [$metrics['period_from'], $metrics['period_to']]);
        $this->assertEquals($first === null ? 111 : 110, $metrics['purchase_amount']);
    }

    /**
     * 산정일이 아닌 때의 [지금 산정]은 그 시점까지 끝난 직전 달력 기간과, 지금부터 거꾸로 센 최근 기간을 본다.
     *
     * @scenario case=grade_period_for_manual_run
     *
     * @effects grade_period_for_manual_run
     *
     * @return void 반환값 없음
     */
    public function test_manual_run_periods(): void
    {
        $policy = app(MemberGradePolicy::class);
        $now = CarbonImmutable::parse('2027-03-31 12:00:00', TimezoneHelper::getSiteTimezone());
        $dates = function () use ($policy, $now): array {
            [$from, $to] = $policy->period($now);

            return [$from?->toDateString(), $to->toDateString()];
        };

        foreach (['month' => ['2027-02-01', '2027-02-28'], 'quarter' => ['2026-10-01', '2026-12-31'], 'half' => ['2026-07-01', '2026-12-31'], 'year' => ['2026-01-01', '2026-12-31']] as $unit => $expected) {
            $this->policy(['period.type' => 'calendar', 'period.calendar_unit' => $unit]);
            $this->assertSame($expected, $dates(), $unit);
        }
        $this->policy(['period.type' => 'rolling', 'period.rolling_value' => 1, 'period.rolling_unit' => 'month']);
        $this->assertSame(['2027-02-28', '2027-03-31'], $dates());
        $this->policy(['period.type' => 'lifetime']);
        $this->assertSame([null, '2027-03-31'], $dates());
    }

    /**
     * 「직전 해」에서 대시보드 예정 인원·강등 예고·고객 강등 예상이 모두 산정일의 실제 산정 결과와 같다.
     *
     * @scenario case=grade_forecasts_share_evaluation_period
     *
     * @effects grade_forecasts_share_evaluation_period
     *
     * @return void 반환값 없음
     */
    public function test_forecasts_match_the_evaluation_for_the_previous_year(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', TimezoneHelper::getSiteTimezone()));
        $this->policy(['period.type' => 'calendar', 'period.calendar_unit' => 'year']);
        $basic = $this->grade('basic', 1);
        $silver = $this->grade('silver', 2, ['purchase_amount' => ['enabled' => true, 'min' => 50000]]);
        $rising = $this->member($basic);
        $this->purchase($rising, '2026-05-01 12:00:00', 50000);
        $falling = $this->member($silver);
        $this->purchase($falling, '2025-05-01 12:00:00', 50000);

        $schedule = app(MemberGradeAdminService::class)->scheduleSummary();
        $this->assertSame(['2027-01-01', 1, 1], [$schedule['next_evaluation_date'], $schedule['forecast']['promoted'], $schedule['forecast']['demoted']]);
        $this->artisan('sirsoft-ecommerce:notify-grade-demotion', ['--dry-run' => true])
            ->expectsOutput(__('sirsoft-ecommerce::messages.console.notify_grade_demotion.summary', ['count' => 1]))->assertSuccessful();
        $user = app(MemberGradeUserService::class);
        $this->assertSame((int) $basic->id, $user->summary((int) $falling->id)['demotion_forecast']['grade']['id'] ?? null);
        $this->assertNull($user->summary((int) $rising->id)['demotion_forecast']);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 03:30:00', TimezoneHelper::getSiteTimezone()));
        $this->artisan('sirsoft-ecommerce:evaluate-member-grades')->assertSuccessful();
        $this->assertSame((int) $silver->id, (int) UserGrade::query()->where('user_id', $rising->id)->value('grade_id'));
        $this->assertSame((int) $basic->id, (int) UserGrade::query()->where('user_id', $falling->id)->value('grade_id'));
    }

    /**
     * 고객 강등 예상은 가입 일수도 정기 산정과 같은 날(산정일 전날)까지 센다.
     *
     * @scenario case=grade_forecasts_share_evaluation_period
     *
     * @effects grade_user_forecast_uses_evaluation_cutoff
     *
     * @return void 반환값 없음
     */
    public function test_user_forecast_counts_membership_days_like_the_evaluation(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', TimezoneHelper::getSiteTimezone()));
        $this->policy(['period.type' => 'lifetime']);
        $basic = $this->grade('basic', 1);
        $silver = $this->grade('silver', 2, ['membership_days' => ['enabled' => true, 'min' => 30]]);
        $user = $this->member($silver, '2026-12-02 09:00:00');

        $this->assertSame((int) $basic->id, app(MemberGradeUserService::class)->summary((int) $user->id)['demotion_forecast']['grade']['id'] ?? null);
        $this->artisan('sirsoft-ecommerce:evaluate-member-grades', ['--date' => '2027-01-01'])->assertSuccessful();
        $this->assertSame((int) $basic->id, (int) UserGrade::query()->where('user_id', $user->id)->value('grade_id'));
    }

    /**
     * 강등 예고는 같은 산정일에 회원마다 한 번만 보낸다 (행이 없던 회원 포함).
     *
     * @scenario case=grade_demotion_notice_once
     *
     * @effects grade_demotion_notice_is_sent_once_per_evaluation_date
     *
     * @return void 반환값 없음
     */
    public function test_demotion_notice_is_sent_once_per_evaluation_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', TimezoneHelper::getSiteTimezone()));
        $this->policy(['period.type' => 'calendar', 'period.calendar_unit' => 'year']);
        $basic = $this->grade('basic', 1);
        $silver = $this->grade('silver', 2, ['purchase_amount' => ['enabled' => true, 'min' => 50000]]);
        $falling = $this->member($silver);

        $sent = [];
        HookManager::addAction('sirsoft-ecommerce.member_grade.demotion_notice', function ($uid) use (&$sent) {
            $sent[] = (int) $uid;
        }, 1);

        $this->artisan('sirsoft-ecommerce:notify-grade-demotion', ['--force' => true, '--dry-run' => true])->assertSuccessful();
        $this->assertSame([], $sent);
        $this->artisan('sirsoft-ecommerce:notify-grade-demotion', ['--force' => true])->assertSuccessful();
        $this->artisan('sirsoft-ecommerce:notify-grade-demotion', ['--force' => true])->assertSuccessful();
        $this->assertSame([(int) $falling->id], $sent);
        $row = UserGrade::query()->find($falling->id);
        $this->assertSame([(int) $silver->id, '2027-01-01'], [(int) $row->grade_id, $row->demotion_notified_for->toDateString()]);

        // 다음 산정일의 예고는 다시 나간다
        $this->travelTo(CarbonImmutable::parse('2027-12-25 12:00:00', TimezoneHelper::getSiteTimezone()));
        $this->artisan('sirsoft-ecommerce:notify-grade-demotion', ['--force' => true])->assertSuccessful();
        $this->assertCount(2, $sent);
    }
}
