<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services\SaleDiscount;

use Carbon\CarbonImmutable;
use Mockery;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 판매가 할인·쿠폰 공통 조건 평가 — 조건 항목마다 참/거짓 경계.
 */
class DiscountConditionEvaluatorTest extends ModuleTestCase
{
    private DiscountConditionEvaluator $evaluator;

    /**
     * 테스트마다 기획전·판매가 할인 원천 저장소를 대역으로 둔 조건 평가기를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->evaluator = new DiscountConditionEvaluator(
            Mockery::mock(ExhibitionRepositoryInterface::class),
            Mockery::mock(SaleDiscountSourceRepositoryInterface::class),
        );
    }

    /**
     * 테스트마다 Mockery 기대를 닫고 정리한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 상품 조건 경우.
     *
     * @return array<string, array{0: array, 1: array, 2: bool}> 조건, 상품 사실, 기대
     */
    public static function productCases(): array
    {
        $facts = ['product_id' => 10, 'category_ids' => [3, 4], 'brand_id' => 7, 'exhibition_ids' => [21], 'label_ids' => [5], 'is_discounted' => false];

        return [
            'no_target_means_all' => [['targets' => []], $facts, true],
            'product_target_hit' => [['targets' => ['product_ids' => [10]]], $facts, true],
            'product_target_miss' => [['targets' => ['product_ids' => [11]]], $facts, false],
            'targets_are_or' => [['targets' => ['product_ids' => [11], 'brand_ids' => [7]]], $facts, true],
            'category_incl_parent_chain' => [['targets' => ['category_ids' => [3]]], $facts, true],
            'exhibition_target' => [['targets' => ['exhibition_ids' => [21]]], $facts, true],
            'label_target_miss' => [['targets' => ['label_ids' => [6]]], $facts, false],
            'exclude_product_wins' => [['targets' => ['product_ids' => [10]], 'excludes' => ['product_ids' => [10]]], $facts, false],
            'exclude_category' => [['excludes' => ['category_ids' => [4]]], $facts, false],
            'exclude_brand' => [['excludes' => ['brand_ids' => [7]]], $facts, false],
            'already_discounted_excluded' => [['exclude_already_discounted' => true], ['is_discounted' => true] + $facts, false],
            'already_discounted_flag_off' => [['exclude_already_discounted' => false], ['is_discounted' => true] + $facts, true],
            'already_discounted_but_not_discounted' => [['exclude_already_discounted' => true], $facts, true],
            'category_target_miss' => [['targets' => ['category_ids' => [9]]], $facts, false],
            'category_child_matched_by_ancestor' => [['targets' => ['category_ids' => [4]]], ['category_ids' => [1, 4, 12]] + $facts, true],
            'exhibition_not_ongoing_miss' => [['targets' => ['exhibition_ids' => [21]]], ['exhibition_ids' => []] + $facts, false],
            'label_target_hit' => [['targets' => ['label_ids' => [5]]], $facts, true],
            'brand_target_without_brand' => [['targets' => ['brand_ids' => [7]]], ['brand_id' => null] + $facts, false],
            'exclude_other_product_keeps' => [['excludes' => ['product_ids' => [11]]], $facts, true],
        ];
    }

    /**
     * 상품 조건(대상 OR·제외 우선·이미 할인된 상품 제외)이 경우마다 기대한 참/거짓으로 평가되는지 확인한다.
     *
     * @scenario case=condition_product
     *
     * @effects condition_boundaries
     *
     * @param  array<string, mixed>  $conditions  할인 조건
     * @param  array<string, mixed>  $facts  상품 사실(상품·카테고리·브랜드·기획전·라벨·할인 여부)
     * @param  bool  $expected  기대 평가 결과
     * @return void 반환값 없음
     */
    #[DataProvider('productCases')]
    public function test_matches_product(array $conditions, array $facts, bool $expected): void
    {
        $this->assertSame($expected, $this->evaluator->matchesProduct($conditions, $facts));
    }

    /**
     * 시각 조건 경우 (사이트 시간대 기준 시각 문자열).
     *
     * @return array<string, array{0: array, 1: string, 2: bool}> 조건, 시각, 기대
     */
    public static function timeCases(): array
    {
        return [
            'before_period' => [['period' => ['from' => '2026-12-20 00:00:00']], '2026-12-19 23:59:59', false],
            'period_start_inclusive' => [['period' => ['from' => '2026-12-20 00:00:00']], '2026-12-20 00:00:00', true],
            'after_period' => [['period' => ['to' => '2026-12-20 00:00:00']], '2026-12-20 00:00:01', false],
            'period_end_inclusive' => [['period' => ['to' => '2026-12-20 00:00:00']], '2026-12-20 00:00:00', true],
            'monthly_day_31_hit_in_january' => [['recurrence' => ['type' => 'monthly_days', 'days' => [31]]], '2027-01-31 12:00:00', true],
            'monthly_day_31_absent_in_feb' => [['recurrence' => ['type' => 'monthly_days', 'days' => [31]]], '2027-02-28 12:00:00', false],
            'monthly_day_hit' => [['recurrence' => ['type' => 'monthly_days', 'days' => [1, 15]]], '2027-02-15 12:00:00', true],
            'weekday_hit_iso' => [['recurrence' => ['type' => 'weekdays', 'days' => [6]]], '2026-12-19 12:00:00', true],
            'weekday_miss' => [['recurrence' => ['type' => 'weekdays', 'days' => [1]]], '2026-12-19 12:00:00', false],
            'window_inside' => [['time_window' => ['from' => '09:00', 'to' => '18:00']], '2026-12-19 09:00:00', true],
            'window_end_exclusive' => [['time_window' => ['from' => '09:00', 'to' => '18:00']], '2026-12-19 18:00:00', false],
            'window_before_start' => [['time_window' => ['from' => '09:00', 'to' => '18:00']], '2026-12-19 08:59:00', false],
            'window_across_midnight_start_inclusive' => [['time_window' => ['from' => '22:00', 'to' => '02:00']], '2026-12-19 22:00:00', true],
            'window_across_midnight_end_exclusive' => [['time_window' => ['from' => '22:00', 'to' => '02:00']], '2026-12-19 02:00:00', false],
            'window_across_midnight_inside' => [['time_window' => ['from' => '22:00', 'to' => '02:00']], '2026-12-19 01:30:00', true],
            'window_across_midnight_outside' => [['time_window' => ['from' => '22:00', 'to' => '02:00']], '2026-12-19 12:00:00', false],
        ];
    }

    /**
     * 시각 조건(기간 경계·월 지정일·요일·자정을 넘는 시간대)이 사이트 시간대 기준으로 기대한 참/거짓으로 평가되는지 확인한다.
     *
     * @scenario case=condition_time
     *
     * @effects condition_boundaries
     *
     * @param  array<string, mixed>  $conditions  할인 조건
     * @param  string  $now  평가 시각(사이트 시간대 문자열)
     * @param  bool  $expected  기대 평가 결과
     * @return void 반환값 없음
     */
    #[DataProvider('timeCases')]
    public function test_matches_time(array $conditions, string $now, bool $expected): void
    {
        $this->assertSame($expected, $this->evaluator->matchesTime($conditions, CarbonImmutable::parse($now, 'Asia/Seoul')));
    }

    /**
     * 맥락 만들기.
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return DiscountContext 맥락
     */
    private static function context(array $overrides = []): DiscountContext
    {
        $v = $overrides + ['userId' => 1, 'now' => '2026-12-19 12:00:00', 'paymentMethod' => null, 'shippingCountry' => 'KR', 'device' => 'mobile', 'birthdayMonth' => null, 'mode' => DiscountContext::MODE_CART];

        return new DiscountContext(
            userId: $v['userId'],
            grade: null,
            now: CarbonImmutable::parse($v['now'], 'Asia/Seoul'),
            paymentMethod: $v['paymentMethod'],
            shippingCountry: $v['shippingCountry'],
            device: $v['device'],
            birthdayMonth: $v['birthdayMonth'],
            mode: $v['mode'],
        );
    }

    /**
     * 맥락 조건 경우.
     *
     * @return array<string, array{0: array, 1: array, 2: bool}> 조건, 맥락 덮어쓰기, 기대
     */
    public static function contextCases(): array
    {
        return [
            'birthday_month_hit' => [['birthday_month' => true], ['birthdayMonth' => 12], true],
            'birthday_month_unknown' => [['birthday_month' => true], ['birthdayMonth' => null], false],
            'birthday_month_guest' => [['birthday_month' => true], ['userId' => null, 'birthdayMonth' => 12], false],
            'birthday_month_other_month' => [['birthday_month' => true], ['birthdayMonth' => 11], false],
            'birthday_month_condition_off' => [['birthday_month' => false], ['birthdayMonth' => null], true],
            'payment_not_chosen_yet' => [['payment_methods' => ['dbank']], [], false],
            'payment_plugin_id_hit' => [['payment_methods' => ['tosspayments_card']], ['paymentMethod' => 'tosspayments_card'], true],
            'payment_not_chosen_in_quote_mode' => [['payment_methods' => ['dbank']], ['mode' => DiscountContext::MODE_QUOTE], false],
            'payment_given_in_quote_mode' => [['payment_methods' => ['dbank']], ['paymentMethod' => 'dbank', 'mode' => DiscountContext::MODE_QUOTE], true],
            'payment_plugin_id_miss' => [['payment_methods' => ['tosspayments_card']], ['paymentMethod' => 'kginicis_card'], false],
            'country_case_insensitive' => [['shipping_countries' => ['kr']], [], true],
            'country_miss' => [['shipping_countries' => ['US']], [], false],
            'country_unknown' => [['shipping_countries' => ['KR']], ['shippingCountry' => null], false],
            'country_in_quote_mode' => [['shipping_countries' => ['KR']], ['mode' => DiscountContext::MODE_QUOTE], true],
            'device_hit' => [['devices' => ['mobile']], [], true],
            'device_miss' => [['devices' => ['desktop']], [], false],
            'device_unknown' => [['devices' => ['mobile']], ['device' => null], false],
            'min_amount_left_to_engine_in_quote' => [['min_amount' => 1000], ['mode' => DiscountContext::MODE_QUOTE], true],
            'min_amount_ok_in_cart' => [['min_amount' => 1000], [], true],
            'min_quantity_left_to_engine_in_quote' => [['min_quantity' => 2], ['mode' => DiscountContext::MODE_QUOTE], true],
        ];
    }

    /**
     * 맥락 조건(생일 달·결제수단·배송 국가·기기·견적 모드의 최소 금액)이 경우마다 기대한 참/거짓으로 평가되는지 확인한다.
     *
     * @scenario case=condition_context
     *
     * @effects condition_boundaries
     *
     * @param  array<string, mixed>  $conditions  할인 조건
     * @param  array<string, mixed>  $overrides  맥락 기본값을 덮어쓸 값
     * @param  bool  $expected  기대 평가 결과
     * @return void 반환값 없음
     */
    #[DataProvider('contextCases')]
    public function test_matches_context(array $conditions, array $overrides, bool $expected): void
    {
        $this->assertSame($expected, $this->evaluator->matchesContext($conditions, self::context($overrides)));
    }

    /**
     * 라벨 기간·기획전 진행 경우 — 오늘(사이트 표준시) 기준 일수, 기획전 상태, 기대.
     *
     * @return array<string, array{0: array{0: int|null, 1: int|null}|null, 1: string|null, 2: bool}> 라벨 기간(시작·끝 일수, null=연결 없음), 기획전 상태(null=연결 없음), 기대
     */
    public static function factCases(): array
    {
        return [
            'label_open_period' => [[null, null], null, true],
            'label_ends_today_inclusive' => [[-3, 0], null, true],
            'label_starts_today_inclusive' => [[0, 3], null, true],
            'label_expired_yesterday' => [[-5, -1], null, false],
            'label_starts_tomorrow' => [[1, 5], null, false],
            'exhibition_ongoing' => [null, 'ongoing', true],
            'exhibition_ended' => [null, 'ended', false],
            'exhibition_not_started' => [null, 'upcoming', false],
            'exhibition_hidden' => [null, 'hidden', false],
        ];
    }

    /**
     * 라벨·기획전 대상 조건이 「지금」 붙은 라벨(기간 안)과 「진행 중」 기획전에만 맞도록 상품 사실이 모이는지 확인한다(계획 8-1 라벨 기간·기획전 진행).
     *
     * @scenario case=condition_label_period_exhibition_ongoing
     *
     * @effects condition_boundaries
     *
     * @param  array{0: int|null, 1: int|null}|null  $labelPeriod  라벨 연결 시작·끝(오늘 기준 일수, null=끝 없음) — null 이면 라벨 시험 아님
     * @param  string|null  $exhibitionState  기획전 상태(ongoing·ended·upcoming·hidden) — null 이면 기획전 시험 아님
     * @param  bool  $expected  기대 평가 결과
     * @return void 반환값 없음
     */
    #[DataProvider('factCases')]
    public function test_load_facts_label_period_and_ongoing_exhibition(?array $labelPeriod, ?string $exhibitionState, bool $expected): void
    {
        $evaluator = app(DiscountConditionEvaluator::class);
        $product = Product::factory()->create();

        if ($labelPeriod !== null) {
            $label = ProductLabel::create(['name' => ['ko' => '라벨', 'en' => 'Label'], 'slug' => 'cond-label', 'color' => '#123456', 'is_active' => true, 'sort_order' => 1]);
            $today = CarbonImmutable::parse(ProductLabelAssignment::siteToday());
            $product->labelAssignments()->create([
                'label_id' => $label->id,
                'start_date' => $labelPeriod[0] === null ? null : $today->addDays($labelPeriod[0])->toDateString(),
                'end_date' => $labelPeriod[1] === null ? null : $today->addDays($labelPeriod[1])->toDateString(),
            ]);
            $conditions = ['targets' => ['label_ids' => [$label->id]]];
        } else {
            $attrs = match ($exhibitionState) {
                'ended' => ['starts_at' => now()->subDays(10), 'ends_at' => now()->subMinute()],
                'upcoming' => ['starts_at' => now()->addMinute(), 'ends_at' => now()->addDays(10)],
                'hidden' => ['is_visible' => false],
                default => [],
            };
            $exhibition = Exhibition::factory()->create($attrs);
            $section = ExhibitionSection::factory()->create(['exhibition_id' => $exhibition->id]);
            ExhibitionProduct::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'product_id' => $product->id, 'sort_order' => 0]);
            $conditions = ['targets' => ['exhibition_ids' => [$exhibition->id]]];
        }

        $facts = $evaluator->loadFacts([$product->id]);

        $this->assertArrayHasKey($product->id, $facts);
        $this->assertSame($expected, $evaluator->matchesProduct($conditions, $facts[$product->id]));
    }

    /**
     * 금액·수량 조건이 최소값 경계에서 맞게 평가되고, 결제수단 조건이 있을 때만 결제수단 의존으로 판정되는지 확인한다.
     *
     * @scenario case=condition_amount
     *
     * @effects condition_boundaries
     *
     * @return void 반환값 없음
     */
    public function test_matches_amount_boundaries_and_payment_dependency(): void
    {
        $this->assertTrue($this->evaluator->matchesAmount(['min_amount' => 10000], 10000, 1), '최소 금액 같으면 충족');
        $this->assertFalse($this->evaluator->matchesAmount(['min_amount' => 10000], 9999, 5));
        $this->assertFalse($this->evaluator->matchesAmount(['min_quantity' => 3], 50000, 2));
        $this->assertTrue($this->evaluator->matchesAmount(null, 0, 0));
        $this->assertTrue($this->evaluator->dependsOnPaymentMethod(['payment_methods' => ['dbank']]));
        $this->assertFalse($this->evaluator->dependsOnPaymentMethod(['payment_methods' => []]));
    }
}
