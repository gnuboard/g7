<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Helpers\TimezoneHelper;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;
use Modules\Sirsoft\Ecommerce\Models\ProductReviewImage;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 회원등급 산정 엔진 `MemberGradeEvaluator`.
 *
 * 금액 정의 3종·동결 환율 주문·반품 제외·최소 주문금액·리뷰(포토만·숨김 포함·삭제 제외)·가입 일수·마지막 구매·
 * AND/OR·초대 전용 제외·기간 3종(누적·이동·직전 달력)·바닥 등급, 그리고 휴면 회원 제외(D26).
 *
 * 시나리오 매니페스트: `tests/scenarios/member-grade-evaluation.yaml`
 */
class MemberGradeEvaluatorTest extends ModuleTestCase
{
    private MemberGradeEvaluator $evaluator;

    private CarbonImmutable $at;

    /**
     * 등급 표를 비우고 기준 시각을 고정합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        MemberGrade::query()->delete();
        app(MemberGradeService::class)->forget();
        $this->evaluator = app(MemberGradeEvaluator::class);
        $this->at = CarbonImmutable::parse('2026-12-15 12:00:00', TimezoneHelper::getSiteTimezone());
    }

    /**
     * 정책 값을 씁니다.
     *
     * @param  array<string, mixed>  $values  `member_grade.` 아래 키 => 값
     * @return void 반환값 없음
     */
    private function policy(array $values): void
    {
        $settings = app(EcommerceSettingsService::class);
        foreach ($values as $key => $value) {
            $settings->setSetting('member_grade.'.$key, $value);
        }
    }

    /**
     * 등급을 만듭니다.
     *
     * @param  string  $name  이름
     * @param  int  $rank  순위
     * @param  array<string, mixed>  $conditions  조건
     * @param  array<string, mixed>  $extra  추가 값
     * @return MemberGrade 등급
     */
    private function grade(string $name, int $rank, array $conditions, array $extra = []): MemberGrade
    {
        $grade = MemberGrade::query()->create(array_merge([
            'name' => ['ko' => $name, 'en' => $name],
            'rank' => $rank,
            'badge_color' => '#101828',
            'is_signup_default' => false,
            'is_invite_only' => false,
            'transition_mode' => 'auto',
            'condition_logic' => 'and',
            'conditions' => $conditions,
            'earn_bonus_type' => 'none',
            'earn_bonus_value' => 0,
            'shipping_benefit_type' => 'none',
            'shipping_benefit_overseas' => false,
        ], $extra));
        app(MemberGradeService::class)->forget();

        return $grade;
    }

    /**
     * 회원을 만듭니다.
     *
     * @param  string  $status  회원 상태
     * @param  string|null  $joinedAt  가입 시각
     * @return User 회원
     */
    private function member(string $status = 'active', ?string $joinedAt = null): User
    {
        $user = $this->createUser();
        $user->forceFill(['status' => $status, 'created_at' => $joinedAt ?? '2026-01-01 00:00:00'])->save();

        return $user;
    }

    /**
     * 주문 1건(주문상품 1행)을 만듭니다.
     *
     * @param  User  $user  회원
     * @param  array<string, mixed>  $option  주문상품 값 (subtotal_price·subtotal_paid_amount·subtotal_points_used_amount·option_status·confirmed_at)
     * @param  array<string, mixed>  $order  주문 값
     * @return Order 주문
     */
    private function purchase(User $user, array $option, array $order = []): Order
    {
        $created = Order::factory()->create(array_merge([
            'user_id' => $user->id,
            'order_status' => OrderStatusEnum::CONFIRMED,
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ], $order));
        $row = OrderOption::factory()->forOrder($created)->create([
            'option_status' => $option['option_status'] ?? OrderStatusEnum::CONFIRMED,
            'subtotal_price' => $option['subtotal_price'] ?? 10000,
            'subtotal_paid_amount' => $option['subtotal_paid_amount'] ?? 10000,
        ]);
        $row->forceFill(array_merge([
            'confirmed_at' => '2026-12-01 10:00:00',
            'subtotal_points_used_amount' => 0,
        ], array_intersect_key($option, array_flip(['confirmed_at', 'subtotal_points_used_amount', 'mc_subtotal_price']))))->save();

        return $created;
    }

    /**
     * 실적 1명분.
     *
     * @param  User  $user  회원
     * @return array<string, mixed> 실적
     */
    private function metrics(User $user): array
    {
        return $this->evaluator->metricsFor([(int) $user->id], $this->at)[(int) $user->id];
    }

    /**
     * 금액 정의 3종을 준다 (정책 값, 기대 금액). 정가 12,000 · 결제 9,000 · 적립금 1,000.
     *
     * @return array<string, array{string, float}> 금액 정의, 기대 실적
     */
    public static function amountBases(): array
    {
        return [
            'discounted(결제+적립금)' => ['discounted', 10000.0],
            'paid(결제)' => ['paid', 9000.0],
            'list(정가)' => ['list', 12000.0],
        ];
    }

    /**
     * 금액 정의 3종이 각자의 금액으로 실적을 낸다 (S16).
     *
     * @scenario case=evaluator_amount_basis
     *
     * @effects evaluator_amount_basis
     *
     * @param  string  $basis  금액 정의
     * @param  float  $expected  기대 실적
     * @return void 반환값 없음
     */
    #[DataProvider('amountBases')]
    public function test_amount_basis(string $basis, float $expected): void
    {
        $this->policy(['amount_basis' => $basis]);
        $user = $this->member();
        $this->purchase($user, ['subtotal_price' => 12000, 'subtotal_paid_amount' => 9000, 'subtotal_points_used_amount' => 1000]);

        $this->assertEquals($expected, $this->metrics($user)['purchase_amount']);
    }

    /**
     * 외화 주문은 주문 당시 동결 환율로 바꾼 기준 통화 금액으로 센다(다통화 표시 금액이 아니다).
     *
     * @scenario case=evaluator_frozen_rate_order
     *
     * @effects evaluator_frozen_rate_order
     *
     * @return void 반환값 없음
     */
    public function test_frozen_rate_order_counts_base_currency_amount(): void
    {
        $this->policy(['amount_basis' => 'paid']);
        $user = $this->member();
        $this->purchase($user, ['subtotal_price' => 13500, 'subtotal_paid_amount' => 13500, 'mc_subtotal_price' => ['USD' => 10]], ['currency' => 'USD']);

        $this->assertEquals(13500.0, $this->metrics($user)['purchase_amount']);
    }

    /**
     * 반품·취소 행과 기간 밖 확정은 실적에서 빠지고, 주문 수는 최소 주문금액 이상인 주문만 센다(D5).
     *
     * @scenario case=evaluator_returns_and_min_order
     *
     * @effects evaluator_returns_and_min_order
     *
     * @return void 반환값 없음
     */
    public function test_returned_rows_excluded_and_min_order_amount_for_count(): void
    {
        $this->policy(['amount_basis' => 'paid', 'min_order_amount_for_count' => 10000]);
        $user = $this->member();
        $this->purchase($user, ['subtotal_paid_amount' => 20000]);
        $this->purchase($user, ['subtotal_paid_amount' => 5000]);
        $this->purchase($user, ['subtotal_paid_amount' => 50000, 'option_status' => OrderStatusEnum::RETURNED]);

        $metrics = $this->metrics($user);
        $this->assertEquals(25000.0, $metrics['purchase_amount'], '반품 행 제외');
        $this->assertSame(1, $metrics['order_count'], '최소 주문금액 1만 원 이상만');
    }

    /**
     * 리뷰 수: 숨김 리뷰는 포함, 삭제 리뷰는 제외, 포토만이면 사진 있는 리뷰만.
     *
     * @scenario case=evaluator_reviews
     *
     * @effects evaluator_reviews
     *
     * @return void 반환값 없음
     */
    public function test_review_counts_photo_hidden_deleted(): void
    {
        $user = $this->member();
        $at = '2026-12-01 10:00:00';
        $photo = ProductReview::factory()->create(['user_id' => $user->id, 'status' => ReviewStatus::VISIBLE->value, 'created_at' => $at]);
        ProductReviewImage::factory()->create(['review_id' => $photo->id]);
        ProductReview::factory()->create(['user_id' => $user->id, 'status' => ReviewStatus::HIDDEN->value, 'created_at' => $at]);
        $deleted = ProductReview::factory()->create(['user_id' => $user->id, 'status' => ReviewStatus::VISIBLE->value, 'created_at' => $at]);
        $deleted->delete();

        $metrics = $this->metrics($user);
        $this->assertSame(2, $metrics['review_count'], '숨김 포함·삭제 제외');
        $this->assertSame(1, $metrics['photo_review_count'], '포토만');

        $photoGrade = $this->grade('photo', 2, ['review_count' => ['enabled' => true, 'min' => 2, 'photo_only' => true]]);
        $anyGrade = $this->grade('any', 3, ['review_count' => ['enabled' => true, 'min' => 2]]);
        $this->assertFalse($this->evaluator->satisfies($photoGrade, $metrics), '포토 리뷰 1개 < 2');
        $this->assertTrue($this->evaluator->satisfies($anyGrade, $metrics), '전체 리뷰 2개');
    }

    /**
     * 가입 일수·마지막 구매 조건과 AND/OR 결합.
     *
     * @scenario case=evaluator_membership_last_purchase_logic
     *
     * @effects evaluator_membership_last_purchase_logic
     *
     * @return void 반환값 없음
     */
    public function test_membership_days_last_purchase_and_logic(): void
    {
        $user = $this->member('active', '2026-11-15 12:00:00');
        $this->purchase($user, ['confirmed_at' => '2026-12-05 10:00:00']);

        $metrics = $this->metrics($user);
        $this->assertSame(30, $metrics['membership_days'], '가입 일수');
        $this->assertSame(10, $metrics['last_purchase_days'], '마지막 구매 뒤 일수');

        $conditions = [
            'membership_days' => ['enabled' => true, 'min' => 31],
            'last_purchase_within_days' => ['enabled' => true, 'days' => 10],
        ];
        $and = $this->grade('and', 2, $conditions, ['condition_logic' => 'and']);
        $or = $this->grade('or', 3, $conditions, ['condition_logic' => 'or']);
        $this->assertFalse($this->evaluator->satisfies($and, $metrics), 'AND: 가입 31일 미달');
        $this->assertTrue($this->evaluator->satisfies($or, $metrics), 'OR: 마지막 구매 10일 이내');
    }

    /**
     * 대상 등급은 초대 전용을 빼고 순위 높은 만족 등급, 없으면 가장 낮은 순위(바닥 등급, D16).
     *
     * @scenario case=evaluator_invite_only_and_floor
     *
     * @effects evaluator_invite_only_and_floor
     *
     * @return void 반환값 없음
     */
    public function test_invite_only_excluded_and_floor_grade(): void
    {
        $this->policy(['amount_basis' => 'paid']);
        $floor = $this->grade('floor', 1, ['purchase_amount' => ['enabled' => true, 'min' => 999999999]]);
        $signup = $this->grade('signup', 2, ['purchase_amount' => ['enabled' => true, 'min' => 999999998]], ['is_signup_default' => true]);
        $silver = $this->grade('silver', 3, ['purchase_amount' => ['enabled' => true, 'min' => 10000]]);
        $vip = $this->grade('vip', 9, ['purchase_amount' => ['enabled' => true, 'min' => 1]], ['is_invite_only' => true]);
        $grades = MemberGrade::query()->orderByDesc('rank')->get();

        $buyer = $this->member();
        $this->purchase($buyer, ['subtotal_paid_amount' => 20000]);
        $this->assertSame($silver->id, $this->evaluator->targetGradeFor((int) $buyer->id, $this->metrics($buyer), $grades)?->id, '초대 전용 제외');

        $nobody = $this->member();
        $this->assertSame($floor->id, $this->evaluator->targetGradeFor((int) $nobody->id, $this->metrics($nobody), $grades)?->id, '가입 등급이 아니라 가장 낮은 순위');
        $this->assertNotSame($signup->id, $floor->id);
        $this->assertNotNull($vip->id);
    }

    /**
     * 기간 3종(누적·이동·직전 달력)을 준다 (정책, 기대 금액). 확정 시각: 2025-06-01 1만 · 2026-06-01 2만 · 2026-11-20 4만 · 2026-12-10 8만, 기준 2026-12-15.
     *
     * @return array<string, array{array<string, mixed>, float}> 정책, 기대 실적
     */
    public static function periods(): array
    {
        return [
            'lifetime(누적)' => [['period.type' => 'lifetime'], 150000.0],
            'rolling 1개월(이동)' => [['period.type' => 'rolling', 'period.rolling_value' => 1, 'period.rolling_unit' => 'month'], 120000.0],
            'calendar month(직전 달력)' => [['period.type' => 'calendar', 'period.calendar_unit' => 'month'], 40000.0],
        ];
    }

    /**
     * 기간 3종이 각자의 기간 안 확정만 센다(D3·S34).
     *
     * @scenario case=evaluator_periods
     *
     * @effects evaluator_periods
     *
     * @param  array<string, mixed>  $policy  기간 정책
     * @param  float  $expected  기대 실적
     * @return void 반환값 없음
     */
    #[DataProvider('periods')]
    public function test_period_types(array $policy, float $expected): void
    {
        $this->policy(array_merge(['amount_basis' => 'paid'], $policy));
        $user = $this->member();
        $tz = TimezoneHelper::getSiteTimezone();
        $appTz = (string) config('app.timezone');
        foreach (['2025-06-01 12:00:00' => 10000, '2026-06-01 12:00:00' => 20000, '2026-11-20 12:00:00' => 40000, '2026-12-10 12:00:00' => 80000] as $when => $amount) {
            $this->purchase($user, [
                'subtotal_paid_amount' => $amount,
                'confirmed_at' => CarbonImmutable::parse($when, $tz)->setTimezone($appTz)->toDateTimeString(),
            ]);
        }

        $this->assertEquals($expected, $this->metrics($user)['purchase_amount']);
    }

    /**
     * 정기 산정은 휴면·탈퇴 회원을 평가하지 않고 등급 행도 만들지 않는다(D26).
     *
     * @scenario case=evaluator_skips_dormant
     *
     * @effects evaluator_skips_dormant
     *
     * @return void 반환값 없음
     */
    public function test_dormant_and_withdrawn_members_are_not_evaluated(): void
    {
        $this->policy(['amount_basis' => 'paid', 'period.type' => 'lifetime']);
        $this->grade('basic', 1, [], ['is_signup_default' => true]);
        $silver = $this->grade('silver', 2, ['purchase_amount' => ['enabled' => true, 'min' => 10000]]);
        $active = $this->member('active');
        $dormant = $this->member('dormant');
        $withdrawn = $this->member('withdrawn');
        foreach ([$active, $dormant, $withdrawn] as $user) {
            $this->purchase($user, ['subtotal_paid_amount' => 20000]);
        }

        $this->evaluator->evaluate([(int) $active->id, (int) $dormant->id, (int) $withdrawn->id], MemberGradeEvaluator::MODE_PERIODIC, false, $this->at);

        $this->assertSame($silver->id, UserGrade::query()->where('user_id', $active->id)->value('grade_id'), '활성 회원 승급');
        $this->assertFalse(UserGrade::query()->where('user_id', $dormant->id)->exists(), '휴면 제외');
        $this->assertFalse(UserGrade::query()->where('user_id', $withdrawn->id)->exists(), '탈퇴 제외');
    }
}
