<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Concerns;

use App\Helpers\TimezoneHelper;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionSectionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\AdjustmentResult;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Support\CurrencySettingsCache;

/**
 * 판매가 할인 층 계산·클레임 정합 시험의 공용 픽스처.
 *
 * 차원 값(판매가 할인 B·쿠폰/적립금 C·과세 D·통화 E·배송 F)을 실제 모델 행으로 만들고, 계산기를 돌리거나 실제 주문 생성
 * 경로(`OrderProcessingService::createFromTempOrder`)로 주문을 만든다. 금액을 손으로 박지 않는다 — 재계산 결과와
 * 원 주문 스냅샷이 어긋나면 환불·과세 단언이 실제 코드와 무관해진다.
 */
trait BuildsSaleDiscountScenarios
{
    protected MemberGrade $basicGrade;

    protected MemberGrade $goldGrade;

    /** 판매가 할인 차원(B) 15종 — 계획서 8-2 표 순서 */
    public const SALE_KINDS = [
        'none', 'timesale_price', 'timesale_rate', 'timesale_grade', 'exhibition_base', 'exhibition_grade',
        'exhibition_section', 'grade_rate', 'grade_fixed', 'stack', 'best_one', 'exclusive', 'grade_excluded',
        'order_cap', 'month_cap',
    ];

    /**
     * 등급 2개(일반=가입 기본·골드)·통화(KRW 기본, USD·JPY)·적립금 정책(적립 1%, 사용 제한 없음)을 준비한다.
     *
     * @param  float  $usdRate  1,000원당 USD 환율
     * @param  float  $jpyRate  1,000원당 JPY 환율
     * @param  string  $krwUnit  KRW 끝자리 단위(10 이면 10원 버림)
     * @return void 반환값 없음
     */
    protected function bootSaleScenario(float $usdRate = 0.75, float $jpyRate = 110.0, string $krwUnit = '1'): void
    {
        $this->basicGrade = MemberGrade::create(['name' => ['ko' => '일반', 'en' => 'Basic'], 'rank' => 1, 'is_signup_default' => true]);
        $this->goldGrade = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 2]);
        $this->setScenarioCurrencies($usdRate, $jpyRate, $krwUnit);

        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('mileage.enabled', true);
        $settings->setSetting('mileage.default_earn_rate', 1);
        $settings->setSetting('mileage.currency_rules', [[
            'currency_code' => 'KRW', 'point_value' => 1, 'min_use_amount' => 0, 'use_unit' => 1,
            'max_use_type' => 'percent', 'max_use_percent' => 100, 'max_use_value' => 0,
        ]]);
    }

    /**
     * 통화 설정을 바꾼다(환율 변경 차원 E 에도 쓴다).
     *
     * @param  float  $usdRate  1,000원당 USD 환율
     * @param  float  $jpyRate  1,000원당 JPY 환율
     * @param  string  $krwUnit  KRW 끝자리 단위
     * @return void 반환값 없음
     */
    protected function setScenarioCurrencies(float $usdRate, float $jpyRate = 110.0, string $krwUnit = '1'): void
    {
        $currencies = [
            ['code' => 'KRW', 'name' => ['ko' => 'KRW', 'en' => 'KRW'], 'exchange_rate' => null, 'rounding_unit' => $krwUnit, 'rounding_method' => 'floor', 'decimal_places' => 0, 'is_default' => true],
            ['code' => 'USD', 'name' => ['ko' => 'USD', 'en' => 'USD'], 'exchange_rate' => $usdRate, 'rounding_unit' => '0.01', 'rounding_method' => 'round', 'decimal_places' => 2, 'is_default' => false],
            ['code' => 'JPY', 'name' => ['ko' => 'JPY', 'en' => 'JPY'], 'exchange_rate' => $jpyRate, 'rounding_unit' => '1', 'rounding_method' => 'round', 'decimal_places' => 0, 'is_default' => false],
        ];
        $value = ['default_language' => 'ko', 'default_currency' => 'KRW', 'currencies' => $currencies];
        Config::set('g7_settings.modules.sirsoft-ecommerce.language_currency', $value);
        app(EcommerceSettingsService::class)->setSetting('language_currency.currencies', $currencies);
        CurrencySettingsCache::clear();
        foreach ([CurrencyConversionService::class, OrderCalculationService::class] as $abstract) {
            app()->forgetInstance($abstract);
        }
    }

    /**
     * 기준 통화를 달러(소수 2자리)로 바꾼다 — 원화는 보조 통화가 된다.
     *
     * @return void 반환값 없음
     */
    protected function useDollarBaseCurrency(): void
    {
        $currencies = [
            ['code' => 'USD', 'name' => ['ko' => 'USD', 'en' => 'USD'], 'exchange_rate' => null, 'rounding_unit' => '0.01', 'rounding_method' => 'floor', 'decimal_places' => 2, 'base_unit' => 1, 'is_default' => true],
            ['code' => 'KRW', 'name' => ['ko' => 'KRW', 'en' => 'KRW'], 'exchange_rate' => 1300, 'rounding_unit' => '1', 'rounding_method' => 'round', 'decimal_places' => 0, 'base_unit' => 1000, 'is_default' => false],
        ];
        Config::set('g7_settings.modules.sirsoft-ecommerce.language_currency', ['default_language' => 'ko', 'default_currency' => 'USD', 'currencies' => $currencies]);
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('language_currency.default_currency', 'USD');
        $settings->setSetting('language_currency.currencies', $currencies);
        CurrencySettingsCache::clear();
        foreach ([CurrencyConversionService::class, OrderCalculationService::class] as $abstract) {
            app()->forgetInstance($abstract);
        }
    }

    /**
     * 상품과 기본 옵션을 만든다.
     *
     * @param  int|float  $price  판매가
     * @param  string  $tax  과세 종류(taxable·tax_free·zero_rated)
     * @param  int  $adjustment  옵션 가격 조정
     * @param  ShippingPolicy|null  $policy  배송정책
     * @param  array<string, mixed>  $productOverrides  상품 덮어쓰기
     * @return array{0: Product, 1: ProductOption} [상품, 옵션]
     */
    protected function scenarioProduct(int|float $price, string $tax = 'taxable', int $adjustment = 0, ?ShippingPolicy $policy = null, array $productOverrides = []): array
    {
        $attrs = array_merge(['tax_status' => $tax, 'selling_price' => $price, 'list_price' => $price], $productOverrides);
        if ($policy !== null) {
            $attrs['shipping_policy_id'] = $policy->id;
        }
        $product = ProductFactory::new()->create($attrs);
        $option = ProductOptionFactory::new()->forProduct($product)->create([
            'price_adjustment' => $adjustment, 'stock_quantity' => 1000, 'is_default' => true,
            'mileage_value' => null, 'mileage_type' => null,
        ]);

        return [$product, $option];
    }

    /**
     * 같은 상품에 두 번째 옵션을 붙인다(교환 대상 옵션).
     *
     * @param  Product  $product  상품
     * @param  int  $adjustment  옵션 가격 조정
     * @return ProductOption 옵션
     */
    protected function scenarioExtraOption(Product $product, int $adjustment): ProductOption
    {
        return ProductOptionFactory::new()->forProduct($product)->create([
            'price_adjustment' => $adjustment, 'stock_quantity' => 1000, 'is_default' => false,
            'mileage_value' => null, 'mileage_type' => null,
        ]);
    }

    /**
     * 배송정책(국내 + 선택 해외 국가)을 만든다.
     *
     * @param  ChargePolicyEnum  $charge  부과 정책
     * @param  int  $baseFee  기본 배송비
     * @param  int|null  $threshold  조건부 무료 기준
     * @param  int  $remoteFee  도서산간 추가비(63000-63644)
     * @param  array<string, int>  $overseas  해외 국가 코드 → 기본 배송비
     * @return ShippingPolicy 배송정책
     */
    protected function scenarioShippingPolicy(ChargePolicyEnum $charge = ChargePolicyEnum::CONDITIONAL_FREE, int $baseFee = 3000, ?int $threshold = 50000, int $remoteFee = 0, array $overseas = []): ShippingPolicy
    {
        $policy = ShippingPolicy::create(['name' => ['ko' => '시험 배송', 'en' => 'Test shipping'], 'is_default' => false, 'is_active' => true]);
        $policy->countrySettings()->create([
            'country_code' => 'KR', 'shipping_method' => 'parcel', 'currency_code' => 'KRW', 'charge_policy' => $charge,
            'base_fee' => $baseFee, 'free_threshold' => $threshold, 'extra_fee_enabled' => $remoteFee > 0,
            'extra_fee_settings' => $remoteFee > 0 ? [['zipcode' => '63000-63644', 'fee' => $remoteFee, 'region' => '제주']] : null,
            'is_active' => true,
        ]);
        foreach ($overseas as $country => $fee) {
            $policy->countrySettings()->create([
                'country_code' => $country, 'shipping_method' => 'parcel', 'currency_code' => 'KRW', 'charge_policy' => ChargePolicyEnum::FIXED,
                'base_fee' => $fee, 'free_threshold' => null, 'extra_fee_enabled' => false, 'is_active' => true,
            ]);
        }

        return $policy->load('countrySettings');
    }

    /**
     * 등급 회원을 만든다(기본 골드).
     *
     * @param  MemberGrade|null  $grade  등급
     * @return User 회원
     */
    protected function scenarioMember(?MemberGrade $grade = null): User
    {
        $user = User::factory()->create();
        UserGrade::create(['user_id' => $user->id, 'grade_id' => ($grade ?? $this->goldGrade)->id, 'assigned_at' => now()]);
        app()->forgetInstance(MemberGradeService::class);

        return $user;
    }

    /**
     * 판매가 할인 차원(B) 하나를 실제 규칙 행으로 만든다.
     *
     * @param  string  $kind  SALE_KINDS 중 하나
     * @param  array<int, Product>  $products  대상 상품
     * @param  int|null  $userId  월 한도 원장을 미리 채울 회원
     * @return array<string, mixed> 만든 행 {timesale?, exhibition?, discount?, rule?, section?}
     */
    protected function applySaleKind(string $kind, array $products, ?int $userId = null): array
    {
        $made = [];
        $timeSale = function (array $attrs = [], array $row = []) use ($products, &$made) {
            $sale = TimeSale::create(array_merge([
                'name' => ['ko' => '타임세일', 'en' => 'Time sale'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2), 'is_visible' => true,
            ], $attrs));
            foreach ($products as $product) {
                TimeSaleProduct::create(array_merge(['time_sale_id' => $sale->id, 'product_id' => $product->id], $row ?: ['sale_price' => (int) round($product->selling_price * 0.8)]));
            }

            return $made['timesale'] = $sale;
        };
        $exhibition = function (array $rates, bool $section = false, array $attrs = []) use ($products, &$made) {
            $ex = ExhibitionFactory::new()->create();
            // 상품은 늘 상품 묶음 구역에 든다 — 구역 덮어쓰기가 없으면 기획전 기본 할인을 따른다
            $sec = ExhibitionSectionFactory::new()->create(['exhibition_id' => $ex->id]);
            $made['section'] = $sec;
            foreach ($products as $product) {
                ExhibitionProduct::create(['exhibition_id' => $ex->id, 'exhibition_section_id' => $sec->id, 'product_id' => $product->id, 'sort_order' => 0]);
            }
            ExhibitionDiscount::create(array_merge(['exhibition_id' => $ex->id, 'exhibition_section_id' => null, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 5]], 'period_mode' => 'follow'], $section ? [] : ['rates' => $rates], $attrs));
            if ($section) {
                $made['section_discount'] = ExhibitionDiscount::create(['exhibition_id' => $ex->id, 'exhibition_section_id' => $sec->id, 'is_active' => true, 'rates' => $rates, 'period_mode' => 'follow']);
            }
            $made['exhibition'] = $ex;

            return $ex;
        };
        $gradeRule = function (array $attrs = []) use (&$made) {
            return $made['rule'] = GradeDiscountRule::create(array_merge([
                'grade_id' => $this->goldGrade->id, 'name' => ['ko' => '골드 등급 할인', 'en' => 'Gold'], 'discount_type' => 'rate', 'discount_value' => 10,
            ], $attrs));
        };

        match ($kind) {
            'none' => null,
            'timesale_price' => $timeSale(),
            'timesale_rate' => $timeSale([], ['discount_rate' => 15]),
            'timesale_grade' => $timeSale(['grade_rates' => [['grade_id' => $this->goldGrade->id, 'rate' => 5]]]),
            'exhibition_base' => $exhibition([['grade_id' => null, 'rate' => 12]]),
            'exhibition_grade' => $exhibition([['grade_id' => null, 'rate' => 5], ['grade_id' => $this->goldGrade->id, 'rate' => 18]]),
            'exhibition_section' => $exhibition([['grade_id' => null, 'rate' => 20]], true),
            'grade_rate' => $gradeRule(),
            'grade_fixed' => $gradeRule(['discount_type' => 'fixed', 'discount_value' => 1500]),
            'stack' => [$timeSale([], ['discount_rate' => 10]), $gradeRule()],
            'best_one' => [$timeSale([], ['discount_rate' => 10]), $gradeRule(['discount_value' => 15]), app(EcommerceSettingsService::class)->setSetting('promotion.sale_discount_stack_policy', 'best_one')],
            'exclusive' => [$timeSale(['exclusive' => true], ['discount_rate' => 10]), $exhibition([['grade_id' => null, 'rate' => 25]]), $gradeRule()],
            'grade_excluded' => [$gradeRule(), array_map(fn (Product $p) => $p->forceFill(['exclude_grade_discount' => true])->save(), $products)],
            'order_cap' => $gradeRule(['discount_value' => 30, 'max_discount_amount' => 4000]),
            'month_cap' => (function () use ($gradeRule, $userId, $products) {
                $rule = $gradeRule(['discount_value' => 30, 'conditions' => ['max_discount_per_member_month' => 9000]]);
                if ($userId !== null) {
                    DiscountUsage::create([
                        'kind' => 'member_month_cap', 'rule_type' => 'grade', 'rule_id' => $rule->id, 'product_id' => $products[0]->id,
                        'user_id' => $userId, 'order_id' => 999999, 'quantity' => 1, 'amount' => 4000, 'period_key' => now(TimezoneHelper::getSiteTimezone())->format('Y-m'), 'status' => 'active',
                    ]);
                }

                return $rule;
            })(),
        };

        return $made;
    }

    /**
     * 쿠폰과 발급 행을 만든다.
     *
     * @param  User|null  $user  회원(자동 적용은 null)
     * @param  CouponTargetType  $target  대상
     * @param  string  $type  할인 방식(fixed·rate)
     * @param  float  $value  값
     * @param  array<string, mixed>  $overrides  쿠폰 덮어쓰기
     * @return CouponIssue|Coupon 발급 행(자동 적용 쿠폰이면 쿠폰)
     */
    protected function scenarioCoupon(?User $user, CouponTargetType $target, string $type, float $value, array $overrides = []): CouponIssue|Coupon
    {
        $auto = ($overrides['issue_method'] ?? null) === CouponIssueMethod::AUTO_APPLY;
        $coupon = Coupon::create(array_merge([
            'name' => ['ko' => '시험 쿠폰', 'en' => 'Test coupon'], 'description' => ['ko' => '', 'en' => ''],
            'target_type' => $target, 'discount_type' => CouponDiscountType::from($type), 'discount_value' => $value,
            'discount_max_amount' => null, 'min_order_amount' => 0, 'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => true, 'valid_from' => now()->subDay(), 'valid_to' => now()->addDays(30),
            'issue_status' => CouponIssueStatus::ISSUING, 'issue_from' => now()->subDay(), 'issue_to' => now()->addDays(30),
            'per_user_limit' => 0, 'total_quantity' => null,
        ], $overrides));
        if ($auto) {
            return $coupon;
        }

        return CouponIssue::create([
            'coupon_id' => $coupon->id, 'user_id' => $user?->id, 'coupon_code' => 'T'.uniqid(),
            'status' => CouponIssueRecordStatus::AVAILABLE, 'issued_at' => now(), 'expired_at' => now()->addDays(30),
        ]);
    }

    /**
     * 적립금 잔액을 준다.
     *
     * @param  int  $userId  회원
     * @param  int  $amount  금액
     * @return void 반환값 없음
     */
    protected function scenarioPoints(int $userId, int $amount): void
    {
        MileageTransaction::create([
            'user_id' => $userId, 'currency' => 'KRW', 'type' => MileageTransactionTypeEnum::ADMIN_EARN->value,
            'amount' => $amount, 'remaining_amount' => $amount, 'balance_after' => $amount, 'expires_at' => now()->addYear(),
        ]);
    }

    /**
     * 계산 입력을 만든다.
     *
     * @param  array<int, array{0: ProductOption, 1: int}>  $lines  [옵션, 수량]
     * @param  int|null  $userId  회원
     * @param  array{item?: array<int, array<int, int>>, order?: int|null, shipping?: int|null}  $coupons  쿠폰 발급 ID
     * @param  int  $points  사용 적립금
     * @param  string  $country  배송 국가
     * @param  string  $zipcode  우편번호
     * @param  string|null  $paymentMethod  결제수단
     * @param  array<int, int>  $optOuts  끈 자동 쿠폰
     * @return CalculationInput 입력
     */
    protected function scenarioInput(array $lines, ?int $userId = null, array $coupons = [], int $points = 0, string $country = 'KR', string $zipcode = '06236', ?string $paymentMethod = null, array $optOuts = []): CalculationInput
    {
        return new CalculationInput(
            items: array_map(fn ($l) => new CalculationItem(productId: $l[0]->product_id, productOptionId: $l[0]->id, quantity: $l[1]), $lines),
            couponIssueIds: array_values(array_filter([$coupons['order'] ?? null, $coupons['shipping'] ?? null])),
            itemCoupons: $coupons['item'] ?? [],
            usePoints: $points,
            shippingAddress: new ShippingAddress(countryCode: $country, zipcode: $zipcode),
            userId: $userId,
            paymentMethod: $paymentMethod,
            autoCouponOptOuts: $optOuts,
        );
    }

    /**
     * 계산기를 돌린다.
     *
     * @param  CalculationInput  $input  입력
     * @return OrderCalculationResult 결과
     */
    protected function scenarioCalc(CalculationInput $input): OrderCalculationResult
    {
        return app(OrderCalculationService::class)->calculate($input);
    }

    /**
     * 실제 주문 생성 경로로 주문을 만든다(임시 주문 → createFromTempOrder). `$pay` 면 결제 완료까지 진행한다.
     *
     * @param  CalculationInput  $input  입력(scenarioInput)
     * @param  string  $paymentMethod  결제수단(dbank·card·…)
     * @param  bool  $pay  결제 완료 처리 여부
     * @return Order 주문 (options·shippings·payment 로드)
     */
    protected function placeScenarioOrder(CalculationInput $input, string $paymentMethod = 'dbank', bool $pay = true): Order
    {
        $preview = $this->scenarioCalc(new CalculationInput(
            items: $input->items, couponIssueIds: $input->couponIssueIds, itemCoupons: $input->itemCoupons, usePoints: $input->usePoints,
            shippingAddress: $input->shippingAddress, userId: $input->userId, paymentMethod: $paymentMethod,
            autoCouponOptOuts: $input->autoCouponOptOuts, saleDiscountContext: ['mode' => 'order'],
        ));
        $address = $input->shippingAddress?->toArray();
        $temp = TempOrder::create([
            'user_id' => $input->userId,
            'cart_key' => $input->userId === null ? 'ck_'.uniqid() : null,
            'items' => array_map(fn (CalculationItem $i) => ['product_id' => $i->productId, 'product_option_id' => $i->productOptionId, 'quantity' => $i->quantity]
                + ($i->additionalOptionSelections ? ['additional_option_selections' => $i->additionalOptionSelections] : []), $input->items),
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => $input->itemCoupons,
                    'order_coupon_issue_id' => $this->couponIdOf($input->couponIssueIds, CouponTargetType::ORDER_AMOUNT),
                    'shipping_coupon_issue_id' => $this->couponIdOf($input->couponIssueIds, CouponTargetType::SHIPPING_FEE),
                ],
                'use_points' => $input->usePoints,
                'shipping_address' => $address,
                'payment_method' => $paymentMethod,
                'auto_coupon_opt_outs' => $input->autoCouponOptOuts,
            ],
            'calculation_result' => $preview->toArray(),
            'expires_at' => now()->addMinutes(30),
        ]);

        $processing = app(OrderProcessingService::class);
        $order = $processing->createFromTempOrder(
            $temp,
            ['name' => '주문자', 'phone' => '010-1111-2222', 'email' => 'buyer'.uniqid().'@example.com'],
            ['recipient_name' => '수령인', 'recipient_phone' => '010-1111-2222', 'zipcode' => (string) ($address['zipcode'] ?? '06236'),
                'address' => '서울', 'address_detail' => '1', 'country_code' => (string) ($address['country_code'] ?? 'KR')],
            $paymentMethod,
            (float) $preview->summary->finalAmount,
            null,
            $paymentMethod === 'dbank' ? '입금자' : null,
        );
        if ($pay && (float) $order->total_due_amount > 0) {
            $order = $order->fresh();
            // PG 콜백 실청구액 = 결제 통화 최소 단위 정수(validatePaymentAmount 2단계 기준)
            $charge = app(CurrencyConversionService::class)
                ->resolveSnapshotPaymentCharge((float) $order->total_due_amount, $order->currency_snapshot ?? []);
            $order = $processing->completePayment($order, ['transaction_id' => 'tx_'.uniqid()], (int) $charge['minor_unit_amount']);
        }

        return $order->fresh(['options', 'shippings', 'payment', 'payments']);
    }

    /**
     * 부분취소를 미리보기한 뒤 실행한다(PG 왕복 없이 — 결제 플러그인이 이미 환불을 끝낸 경로와 같은 장부·훅).
     *
     * @param  Order  $order  주문
     * @param  array<int, array{order_option_id: int, cancel_quantity: int}>  $items  취소 줄
     * @return AdjustmentResult 실행 전 미리보기(재계산 포함)
     */
    protected function cancelScenarioLines(Order $order, array $items): AdjustmentResult
    {
        $service = app(OrderCancellationService::class);
        $order = $order->fresh(['options', 'shippings', 'payment']);
        $preview = $service->previewRefund($order, $items);
        $service->cancelOrderOptions(order: $order, cancelItems: $items, cancelPg: false);

        return $preview;
    }

    /**
     * 남은(취소 아닌) 주문상품 행을 상품 옵션별로 합친 칸.
     *
     * @param  Order  $order  주문
     * @param  array<int, string>  $columns  칸
     * @return array<int, array<string, float>> 상품 옵션 ID → 칸 → 합
     */
    protected function liveOptionColumns(Order $order, array $columns): array
    {
        $out = [];
        foreach ($order->fresh('options')->options as $row) {
            if ($row->option_status === OrderStatusEnum::CANCELLED) {
                continue;
            }
            foreach ($columns as $col) {
                $out[(int) $row->product_option_id][$col] = round(($out[(int) $row->product_option_id][$col] ?? 0) + (float) $row->{$col}, 2);
            }
        }

        return $out;
    }

    /**
     * 발급 ID 목록에서 대상 종류가 맞는 첫 발급 ID 를 고른다.
     *
     * @param  array<int, int>  $issueIds  발급 ID
     * @param  CouponTargetType  $target  대상
     * @return int|null 발급 ID
     */
    private function couponIdOf(array $issueIds, CouponTargetType $target): ?int
    {
        foreach ($issueIds as $id) {
            $issue = CouponIssue::with('coupon')->find($id);
            if ($issue?->coupon?->target_type === $target) {
                return (int) $id;
            }
        }

        return null;
    }
}
