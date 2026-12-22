<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services\SaleDiscount;

use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Contracts\SaleDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SaleDiscountRule;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SalePriceDiscountEngine;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 판매가 할인 엔진 — 율·정액·세일가·세일가+등급 추가율, 끝자리, 중복 정책 S6 전 조합,
 * 등급할인 제외 상품, 주문 1건 한도, 월 한도(원장), 쿠폰 사용 불가 표시, 추가옵션 제외.
 *
 * 규칙은 공급자 대역으로 직접 넣는다(공급자의 DB 조회는 SalePriceDiscountEngineMatrixTest·SaleDiscountLayerTest 가 덮는다).
 * 「등급할인 제외 상품」만 실제 등급 공급자로 본다 — 제외 판정이 공급자 몫이다.
 */
class SalePriceDiscountEngineTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 규칙 대역 공급자를 쓰는 엔진을 만든다.
     *
     * @param  array<int, array<int, SaleDiscountRule>>  $byProduct  상품 ID → 규칙
     * @return SalePriceDiscountEngine 엔진
     */
    private function engineWith(array $byProduct): SalePriceDiscountEngine
    {
        $provider = new class($byProduct) implements SaleDiscountRuleProvider
        {
            /**
             * 상품별 규칙 표를 받아 대역 공급자를 만든다.
             *
             * @param  array<int, array<int, SaleDiscountRule>>  $byProduct  상품 ID → 규칙
             */
            public function __construct(private array $byProduct) {}

            /**
             * {@inheritDoc}
             */
            public function kind(): string
            {
                return 'fake';
            }

            /**
             * {@inheritDoc}
             */
            public function candidatesFor(array $productIds, DiscountContext $context): array
            {
                return array_intersect_key($this->byProduct, array_flip($productIds));
            }
        };

        $engine = new class(app(DiscountConditionEvaluator::class), app(CurrencyConversionService::class), app(EcommerceSettingsService::class)) extends SalePriceDiscountEngine
        {
            /** @var array<int, SaleDiscountRuleProvider> */
            public array $fake = [];

            /**
             * {@inheritDoc}
             */
            public function providers(): array
            {
                return $this->fake;
            }
        };
        $engine->fake = [$provider];

        return $engine;
    }

    /**
     * 규칙 하나.
     *
     * @param  string  $kind  종류
     * @param  string  $basis  할인 기준(rate·fixed·sale_price)
     * @param  float  $value  값
     * @param  array<string, mixed>  $extra  덮어쓰기(생성자 이름 인자)
     * @return SaleDiscountRule 규칙
     */
    private function rule(string $kind, string $basis, float $value, array $extra = []): SaleDiscountRule
    {
        static $id = 100;

        return new SaleDiscountRule(...array_merge([
            'kind' => $kind, 'ruleId' => $extra['ruleId'] ?? ++$id, 'name' => ['ko' => $kind], 'basis' => $basis, 'value' => $value,
        ], $extra));
    }

    /**
     * 맥락.
     *
     * @param  int|null  $userId  회원
     * @return DiscountContext 맥락
     */
    private function ctx(?int $userId = null): DiscountContext
    {
        return new DiscountContext(userId: $userId, grade: null, now: CarbonImmutable::now(), mode: DiscountContext::MODE_ORDER);
    }

    /**
     * 줄 하나 (상품 1, 단가 10,000 × 3).
     *
     * @param  int  $unit  옵션 단가
     * @param  int  $qty  수량
     * @param  int  $selling  상품 판매가
     * @param  int  $productId  상품 ID
     * @return array<string, mixed> 줄
     */
    private function line(int $unit = 10000, int $qty = 3, ?int $selling = null, int $productId = 1): array
    {
        return ['product_id' => $productId, 'unit_price' => $unit, 'quantity' => $qty, 'selling_price' => $selling ?? $unit];
    }

    /**
     * 할인 방식별 금액 경우.
     *
     * @return array<string, array{0: string, 1: float, 2: float, 3: int}> 이름 → [basis, 값, 등급 추가율, 기대 할인액]
     */
    public static function basisCases(): array
    {
        return [
            'rate_10' => ['rate', 10, 0, 3000],
            'rate_33_floor' => ['rate', 33.3, 0, 9990],
            'fixed_per_unit' => ['fixed', 1200, 0, 3600],
            'fixed_capped_by_base' => ['fixed', 20000, 0, 30000],
            'sale_price' => ['sale_price', 8000, 0, 6000],
            'sale_price_above_selling_is_zero' => ['sale_price', 12000, 0, 0],
            'sale_price_plus_grade_extra' => ['sale_price', 8000, 5, 7200],
            'rate_plus_grade_extra' => ['rate', 10, 10, 5700],
        ];
    }

    #[DataProvider('basisCases')]
    /**
     * 율·정액·세일가·세일가+등급 추가율의 줄 할인액이 기준(옵션 단가 × 수량) 안에서 정확한지 확인한다.
     *
     * @scenario case=engine_basis_amounts
     *
     * @effects engine_basis_amounts
     *
     * @param  string  $basis  방식
     * @param  float  $value  값
     * @param  float  $extra  등급 추가율
     * @param  int  $expected  기대 할인액
     * @return void 반환값 없음
     */
    public function test_basis_amounts(string $basis, float $value, float $extra, int $expected): void
    {
        $result = $this->engineWith([1 => [$this->rule('timesale', $basis, $value, ['gradeExtraRate' => $extra])]])
            ->apply([7 => $this->line()], $this->ctx());

        $this->assertSame($expected, $result['lines'][7]['amount']);
        $this->assertSame($expected, $result['lines'][7]['timesale']);
    }

    /**
     * 끝자리 경우 — 쇼핑몰 KRW 단위와 규칙별 끝자리.
     *
     * @return array<string, array{0: string, 1: array|null, 2: int}> 이름 → [KRW 단위, 규칙 끝자리, 기대]
     */
    public static function roundingCases(): array
    {
        return [
            // 기준 9,999 × 37% = 3,699.63
            'krw_unit_1' => ['1', null, 3699],
            'krw_unit_10_floor' => ['10', null, 3690],
            'rule_rounding_100_floor' => ['1', ['KRW' => ['unit' => '100', 'method' => 'floor']], 3600],
            'rule_rounding_100_round' => ['1', ['KRW' => ['unit' => '100', 'method' => 'round']], 3700],
            'rule_rounding_1000_ceil' => ['1', ['KRW' => ['unit' => '1000', 'method' => 'ceil']], 4000],
            'rule_rounding_other_currency_ignored' => ['10', ['USD' => ['unit' => '1', 'method' => 'ceil']], 3690],
        ];
    }

    #[DataProvider('roundingCases')]
    /**
     * 율 할인액의 끝자리가 규칙의 기준통화 끝자리 → 없으면 쇼핑몰 기준통화 끝자리를 따르는지 확인한다.
     *
     * @scenario case=engine_rounding_by_currency
     *
     * @effects engine_rounding_by_currency
     *
     * @param  string  $krwUnit  KRW 단위
     * @param  array|null  $rounding  규칙 끝자리
     * @param  int  $expected  기대 할인액
     * @return void 반환값 없음
     */
    public function test_rounding_follows_rule_then_base_currency(string $krwUnit, ?array $rounding, int $expected): void
    {
        $this->setScenarioCurrencies(0.75, 110.0, $krwUnit);
        $result = $this->engineWith([1 => [$this->rule('grade', 'rate', 37, ['rounding' => $rounding])]])
            ->apply([7 => $this->line(9999, 1)], $this->ctx());

        $this->assertSame($expected, $result['lines'][7]['amount']);
    }

    /**
     * 중복 정책 S6 경우 — 타임세일 10%·기획전 20%·등급 15%.
     *
     * @return array<string, array{0: string, 1: array<string, bool>, 2: array<string, int>}> 이름 → [정책, 종류별 배타, 기대 종류별 금액]
     */
    public static function stackCases(): array
    {
        // 기준 30,000 · 순서 타임세일 → 기획전 → 등급
        return [
            'stack_none_exclusive' => ['stack', [], ['timesale' => 3000, 'exhibition' => 5400, 'grade' => 3240]],
            'stack_timesale_exclusive' => ['stack', ['timesale' => true], ['timesale' => 0, 'exhibition' => 6000, 'grade' => 3600]],
            'stack_exhibition_exclusive' => ['stack', ['exhibition' => true], ['timesale' => 0, 'exhibition' => 6000, 'grade' => 3600]],
            'stack_grade_exclusive' => ['stack', ['grade' => true], ['timesale' => 3000, 'exhibition' => 5400, 'grade' => 0]],
            'stack_all_exclusive' => ['stack', ['timesale' => true, 'exhibition' => true, 'grade' => true], ['timesale' => 0, 'exhibition' => 6000, 'grade' => 0]],
            'best_one_none_exclusive' => ['best_one', [], ['timesale' => 0, 'exhibition' => 6000, 'grade' => 0]],
            'best_one_timesale_exclusive' => ['best_one', ['timesale' => true], ['timesale' => 0, 'exhibition' => 6000, 'grade' => 0]],
            'best_one_grade_exclusive' => ['best_one', ['grade' => true], ['timesale' => 0, 'exhibition' => 6000, 'grade' => 0]],
        ];
    }

    #[DataProvider('stackCases')]
    /**
     * 누적/가장 유리한 하나 × 배타 유무 조합마다 고른 묶음과 종류별 금액이 S6 규칙대로인지 확인한다.
     *
     * @scenario case=engine_stack_policy_combinations
     *
     * @effects engine_stack_policy_combinations
     *
     * @param  string  $policy  중복 정책
     * @param  array<string, bool>  $exclusive  종류별 배타
     * @param  array<string, int>  $expected  기대 종류별 금액
     * @return void 반환값 없음
     */
    public function test_stack_policy_combinations(string $policy, array $exclusive, array $expected): void
    {
        app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', $policy);
        $rules = [
            $this->rule('timesale', 'rate', 10, ['exclusive' => $exclusive['timesale'] ?? false]),
            $this->rule('exhibition', 'rate', 20, ['exclusive' => $exclusive['exhibition'] ?? false]),
            $this->rule('grade', 'rate', 15, ['exclusive' => $exclusive['grade'] ?? false]),
        ];
        $result = $this->engineWith([1 => $rules])->apply([7 => $this->line()], $this->ctx());

        foreach ($expected as $kind => $amount) {
            $this->assertSame($amount, $result['lines'][7][$kind], "{$policy} {$kind}");
        }
        $this->assertSame($policy, $result['stack_policy']);
    }

    /**
     * 할인액이 같으면 타임세일 > 기획전 > 등급 순으로 고르는지 확인한다(가장 유리한 하나).
     *
     * @scenario case=engine_equal_amount_priority
     *
     * @effects engine_equal_amount_priority
     *
     * @return void 반환값 없음
     */
    public function test_equal_amount_prefers_timesale_then_exhibition(): void
    {
        app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one');
        $three = $this->engineWith([1 => [$this->rule('grade', 'rate', 10), $this->rule('exhibition', 'rate', 10), $this->rule('timesale', 'rate', 10)]])
            ->apply([7 => $this->line()], $this->ctx());
        $two = $this->engineWith([1 => [$this->rule('grade', 'rate', 10), $this->rule('exhibition', 'rate', 10)]])
            ->apply([7 => $this->line()], $this->ctx());

        $this->assertSame(3000, $three['lines'][7]['timesale']);
        $this->assertSame(0, $three['lines'][7]['exhibition'] + $three['lines'][7]['grade']);
        $this->assertSame(3000, $two['lines'][7]['exhibition']);
        $this->assertSame(0, $two['lines'][7]['grade']);
    }

    /**
     * 「등급 할인 제외」 상품에는 실제 등급 공급자가 후보를 내지 않아 할인이 0 이고, 다른 상품은 받는지 확인한다.
     *
     * @scenario case=engine_grade_excluded_product
     *
     * @effects engine_grade_excluded_product
     *
     * @return void 반환값 없음
     */
    public function test_grade_excluded_product_gets_no_grade_discount(): void
    {
        $this->bootSaleScenario();
        [$excluded, $optA] = $this->scenarioProduct(10000);
        [$normal, $optB] = $this->scenarioProduct(10000);
        $this->applySaleKind('grade_excluded', [$excluded]);
        $member = $this->scenarioMember();
        $context = new DiscountContext(userId: $member->id, grade: $this->goldGrade, now: CarbonImmutable::now(), mode: DiscountContext::MODE_ORDER);

        $result = app(SalePriceDiscountEngine::class)->apply([
            $optA->id => $this->line(10000, 1, 10000, $excluded->id),
            $optB->id => $this->line(10000, 1, 10000, $normal->id),
        ], $context);

        $this->assertSame(0, $result['lines'][$optA->id]['grade']);
        $this->assertSame(1000, $result['lines'][$optB->id]['grade']);
    }

    /**
     * 주문 1건 한도가 같은 규칙의 여러 줄 합을 한도로 자르고, 줄 몫은 할인액 비율로 나뉘는지 확인한다.
     *
     * @scenario case=engine_order_cap_apportioned
     *
     * @effects engine_order_cap_apportioned
     *
     * @return void 반환값 없음
     */
    public function test_order_cap_is_apportioned_across_lines(): void
    {
        $rule = $this->rule('grade', 'rate', 30, ['maxDiscountPerOrder' => 5000.0]);
        $result = $this->engineWith([1 => [$rule], 2 => [$rule]])->apply([
            7 => $this->line(10000, 3, null, 1),
            8 => $this->line(10000, 1, null, 2),
        ], $this->ctx());

        // 9,000 : 3,000 → 5,000 을 3:1
        $this->assertSame(3750, $result['lines'][7]['grade']);
        $this->assertSame(1250, $result['lines'][8]['grade']);
    }

    /**
     * 회원별 월 한도가 원장의 이번 달 사용액을 빼고 남은 금액으로 자르고, 남은 금액을 결과 규칙에 동결하는지 확인한다.
     *
     * @scenario case=engine_member_month_cap_reads_ledger
     *
     * @effects engine_member_month_cap_reads_ledger
     *
     * @return void 반환값 없음
     */
    public function test_member_month_cap_reads_ledger(): void
    {
        $rule = $this->rule('grade', 'rate', 30, ['ruleId' => 555, 'maxDiscountPerMemberMonth' => 8000.0, 'source' => ['kind' => 'grade', 'rule_id' => 555]]);
        $userId = $this->createUser()->id;
        DiscountUsage::create([
            'kind' => 'member_month_cap', 'rule_type' => 'grade', 'rule_id' => 555, 'product_id' => 1, 'user_id' => $userId,
            'order_id' => 1, 'quantity' => 1, 'amount' => 6500, 'period_key' => CarbonImmutable::now()->format('Y-m'), 'status' => 'active',
        ]);

        $result = $this->engineWith([1 => [$rule]])->apply([7 => $this->line()], $this->ctx($userId));
        $guest = $this->engineWith([1 => [$rule]])->apply([7 => $this->line()], $this->ctx());

        $this->assertSame(1500, $result['lines'][7]['grade']);
        $this->assertSame(1500, $result['rules']['grade:555']['member_month_cap']);
        $this->assertSame(9000, $guest['lines'][7]['grade'], '비회원은 월 한도 대상이 아니다');
    }

    /**
     * 「쿠폰 사용 불가」 규칙이 실제로 적용된 줄만 쿠폰 차단 표시가 붙고, 그 규칙이 묶음에서 빠지면 붙지 않는지 확인한다.
     *
     * @scenario case=engine_coupon_blocked_flag
     *
     * @effects engine_coupon_blocked_flag
     *
     * @return void 반환값 없음
     */
    public function test_coupon_blocked_flag_follows_applied_rule(): void
    {
        $applied = $this->engineWith([1 => [$this->rule('timesale', 'rate', 10, ['couponBlocked' => true])]])->apply([7 => $this->line()], $this->ctx());
        app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one');
        $lost = $this->engineWith([1 => [$this->rule('timesale', 'rate', 5, ['couponBlocked' => true]), $this->rule('grade', 'rate', 20)]])->apply([7 => $this->line()], $this->ctx());

        $this->assertTrue($applied['lines'][7]['coupon_blocked']);
        $this->assertFalse($lost['lines'][7]['coupon_blocked'], '적용되지 않은 쿠폰 불가 규칙은 표시를 남기지 않는다');
        $this->assertSame(6000, $lost['lines'][7]['grade']);
    }

    /**
     * 판매가 할인 기준이 옵션 단가 × 수량이고 추가옵션 금액은 기준에서 빠지는지(계산기 경로) 확인한다.
     *
     * @scenario case=engine_excludes_additional_options
     *
     * @effects engine_excludes_additional_options
     *
     * @return void 반환값 없음
     */
    public function test_base_excludes_additional_options(): void
    {
        $this->bootSaleScenario();
        [$product, $option] = $this->scenarioProduct(10000, 'taxable', 2000);
        $this->applySaleKind('grade_rate', [$product]);
        $member = $this->scenarioMember();

        $group = \Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOption::create(['product_id' => $product->id, 'name' => ['ko' => '포장', 'en' => 'Wrap'], 'is_required' => false, 'sort_order' => 0]);
        $value = \Modules\Sirsoft\Ecommerce\Models\ProductAdditionalOptionValue::create([
            'additional_option_id' => $group->id, 'name' => ['ko' => '선물 포장', 'en' => 'Gift wrap'], 'price_adjustment' => 5000,
            'is_default' => false, 'is_active' => true, 'allow_custom_text' => false, 'sort_order' => 0,
        ]);

        $result = $this->scenarioCalc(new \Modules\Sirsoft\Ecommerce\DTO\CalculationInput(
            items: [new \Modules\Sirsoft\Ecommerce\DTO\CalculationItem(
                productId: $product->id, productOptionId: $option->id, quantity: 2,
                additionalOptionSelections: [['additional_option_id' => $group->id, 'value_id' => $value->id]],
            )],
            userId: $member->id,
        ));

        $this->assertSame(34000, $result->items[0]->subtotal, '소계에는 추가옵션이 든다');
        // 옵션 단가 12,000 × 2 = 24,000 의 10% (추가옵션 5,000 × 2 는 빠진다)
        $this->assertSame(2400, $result->items[0]->gradeDiscountAmount);
    }

    /**
     * 최소 금액 조건은 그 규칙 대상 줄 합계(판매가 할인 전)로 판정되어, 줄 하나는 못 넘어도 합이 넘으면 둘 다 받는지 확인한다.
     *
     * @scenario case=engine_min_amount_uses_rule_line_total
     *
     * @effects engine_min_amount_uses_rule_line_total
     *
     * @return void 반환값 없음
     */
    public function test_min_amount_uses_rule_line_total(): void
    {
        $rule = $this->rule('grade', 'rate', 10, ['ruleId' => 777, 'conditions' => ['min_amount' => 35000]]);
        $engine = $this->engineWith([1 => [$rule], 2 => [$rule]]);

        $both = $engine->apply([7 => $this->line(10000, 3, null, 1), 8 => $this->line(10000, 1, null, 2)], $this->ctx());
        $one = $engine->apply([7 => $this->line(10000, 3, null, 1)], $this->ctx());

        $this->assertSame(3000 + 1000, $both['lines'][7]['grade'] + $both['lines'][8]['grade']);
        $this->assertSame(0, $one['lines'][7]['grade']);
    }

    /**
     * 「가장 큰 할인 하나만」에서 최대 할인액을 적용한 뒤의 금액으로 비교하는지 확인한다.
     *
     * @scenario case=engine_best_one_compares_after_caps
     *
     * @effects engine_best_one_compares_after_caps
     *
     * @return void 반환값 없음
     */
    public function test_best_one_compares_amounts_after_caps(): void
    {
        app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one');
        // 10,000원 × 2 — 타임세일 1개당 5,000원(상한 3,000원) 대 등급 20%(4,000원)
        $engine = $this->engineWith([1 => [
            $this->rule('timesale', 'fixed', 5000, ['maxDiscountPerOrder' => 3000.0]),
            $this->rule('grade', 'rate', 20),
        ]]);

        foreach ([DiscountContext::MODE_ORDER, DiscountContext::MODE_QUOTE] as $mode) {
            $line = $engine->apply([7 => $this->line(10000, 2)], new DiscountContext(userId: null, grade: null, now: CarbonImmutable::now(), mode: $mode))['lines'][7];

            $this->assertSame(4000, $line['amount'], $mode.': 상한 뒤 3,000원보다 등급 4,000원이 크다');
            $this->assertSame(0, $line['timesale'], $mode);
            $this->assertSame(4000, $line['grade'], $mode);
        }
    }

    /**
     * 여러 줄이 한도 하나를 나눠 쓰면 줄마다가 아니라 주문 전체 할인이 가장 크게 고르는지 확인한다.
     *
     * @scenario case=engine_best_one_maximizes_order_total_under_shared_cap
     *
     * @effects engine_best_one_maximizes_order_total_under_shared_cap
     *
     * @return void 반환값 없음
     */
    public function test_best_one_maximizes_order_total_when_lines_share_a_cap(): void
    {
        app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one');
        // 두 줄 모두 타임세일 5,000원(주문 1건 상한 3,000원) 또는 등급 2,000원.
        // 줄마다 따로 보면 둘 다 타임세일 3,000원이지만, 상한을 나눠 쓰면 합이 3,000원뿐이다.
        $sale = $this->rule('timesale', 'fixed', 5000, ['ruleId' => 501, 'maxDiscountPerOrder' => 3000.0]);
        $grade = $this->rule('grade', 'rate', 20, ['ruleId' => 502]);
        $result = $this->engineWith([1 => [$sale, $grade], 2 => [$sale, $grade]])
            ->apply([7 => $this->line(10000, 1, null, 1), 8 => $this->line(10000, 1, null, 2)], $this->ctx());

        $this->assertSame(5000, $result['lines'][7]['amount'] + $result['lines'][8]['amount'], '한 줄 타임세일 3,000 + 다른 줄 등급 2,000');
        $this->assertSame(3000, $result['lines'][7]['timesale'] + $result['lines'][8]['timesale']);
        $this->assertSame(2000, $result['lines'][7]['grade'] + $result['lines'][8]['grade']);
    }

    /**
     * 배타 규칙도 상한 뒤 금액이 큰 쪽이 남고, 같으면 앞 순위(타임세일)가 남는지 확인한다.
     *
     * @scenario case=engine_exclusive_choice_after_caps_keeps_priority_on_tie
     *
     * @effects engine_exclusive_choice_after_caps_keeps_priority_on_tie
     *
     * @return void 반환값 없음
     */
    public function test_exclusive_choice_uses_capped_amount_and_priority_on_tie(): void
    {
        $sale = fn (float $cap) => $this->rule('timesale', 'fixed', 5000, ['exclusive' => true, 'maxDiscountPerProduct' => $cap]);
        $exhibition = $this->rule('exhibition', 'rate', 20);

        $capped = $this->engineWith([1 => [$sale(3000.0), $exhibition]])->apply([7 => $this->line(10000, 2)], $this->ctx())['lines'][7];
        $tie = $this->engineWith([1 => [$sale(4000.0), $exhibition]])->apply([7 => $this->line(10000, 2)], $this->ctx())['lines'][7];

        $this->assertSame([0, 4000], [$capped['timesale'], $capped['exhibition']]);
        $this->assertSame([4000, 0], [$tie['timesale'], $tie['exhibition']], '상한 뒤 금액이 같으면 타임세일');
    }

    /**
     * 기준 통화가 달러면 소수 2자리까지, 원이면 정수로 할인하는지 확인한다.
     *
     * @scenario case=engine_uses_base_currency_decimals
     *
     * @effects engine_uses_base_currency_decimals
     *
     * @return void 반환값 없음
     */
    public function test_uses_base_currency_decimals(): void
    {
        $won = $this->engineWith([1 => [$this->rule('exhibition', 'fixed', 1500.5)]])->apply([7 => $this->line(10000, 3)], $this->ctx());
        $this->assertSame(4501, $won['lines'][7]['amount'], '원화는 소수 아래를 버린다');

        $this->bootSaleScenario();
        $this->useDollarBaseCurrency();
        $line = ['product_id' => 1, 'unit_price' => 19.99, 'quantity' => 3, 'selling_price' => 19.99];

        $fixed = $this->engineWith([1 => [$this->rule('exhibition', 'fixed', 1.55)]])->apply([7 => $line], $this->ctx());
        $rate = $this->engineWith([1 => [$this->rule('grade', 'rate', 10)]])->apply([7 => $line], $this->ctx());
        $salePrice = $this->engineWith([1 => [$this->rule('timesale', 'sale_price', 17.49)]])->apply([7 => $line], $this->ctx());
        $capped = $this->engineWith([1 => [$this->rule('grade', 'rate', 50, ['maxDiscountPerOrder' => 10.25])]])
            ->apply([7 => $line, 8 => $line], $this->ctx());

        $this->assertSame(4.65, $fixed['lines'][7]['amount'], '1.55 × 3');
        $this->assertSame(5.99, $rate['lines'][7]['amount'], '59.97 의 10% = 5.997 → 버림');
        $this->assertSame(7.5, $salePrice['lines'][7]['amount'], '(19.99 − 17.49) × 3');
        $this->assertSame(10.25, round($capped['lines'][7]['amount'] + $capped['lines'][8]['amount'], 2), '상한을 센트까지 나눠 합이 보존된다');
        $this->assertSame([5.13, 5.12], [$capped['lines'][7]['amount'], $capped['lines'][8]['amount']]);
    }
}
