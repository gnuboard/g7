<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use App\Models\User;
use Illuminate\Support\Facades\Config;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 옛 주문(1.4.x, 계산 판 표시 없음) 재계산 회귀 잠금 —
 *
 * 기대값은 **1.5.0 계산기 수정 전 코드(1.4.3)로 동결**했다(`tests/Fixtures/calc-v1-regression/expected.json`).
 * 옛 주문의 부분취소·교환·반품 재계산은 스냅샷 모드 + `calculation_version` 없음으로 계산기를 다시 돈다.
 * 새 과세 확정(7-b)·남은 금액 기준 안분·판매가 할인 단계가 이 경로에 끼어들면 기대값이 어긋난다.
 *
 * 30개 주문 픽스처 × 후속 행위 6종(전체·수량 일부·줄 전체·연속 2회·마지막 줄만·전부 1개) = 180 케이스.
 * 동결을 다시 만들 일은 없다 — 다시 만들면 회귀 잠금이 사라진다. 만든 방법만 남긴다:
 * `G7_FREEZE_V1_SNAPSHOT=1` 로 이 테스트를 1.4.3 코드에서 돌리면 파일을 쓴다.
 *
 * 예외 4값(손으로 고침, 다시 동결하지 않음): `mc_final_usd` 가 반올림 모드의 정확한 .5 경계인 4케이스
 * (TFZ|all|last_only 7.395 · TF|sc_pts|full 24.225 · TO|pc_oc_pts|two_step 1.275 · TO|sc_pts|two_step 5.525)는
 * 1.4.3 이 이진 잔차(7.3949999…)를 내림해 굳힌 값이었다. 부채 F1(환산 이진 잔차 수정, PO 결정)로 서버·화면 모두
 * 경계를 올림하므로 기대값을 7.40·24.23·1.28·5.53 으로 바로잡았다 — 과세·금액 칸은 그대로다.
 */
class CalcV1RegressionSnapshotTest extends ModuleTestCase
{
    private const FIXTURE = __DIR__.'/../../Fixtures/calc-v1-regression/expected.json';

    /** @var array<string, array>|null */
    private static ?array $frozen = null;

    /** @var array<string, array> */
    private static array $generated = [];

    /**
     * 테스트마다 KRW·USD 통화 설정과 적립금(기본 1%) 설정을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setupCurrency();
    }

    /**
     * 동결 재생성 모드(G7_FREEZE_V1_SNAPSHOT=1)일 때만 모은 결과를 기대값 픽스처 파일로 쓴다.
     *
     * @return void 반환값 없음
     */
    public static function tearDownAfterClass(): void
    {
        if (getenv('G7_FREEZE_V1_SNAPSHOT') === '1' && self::$generated !== []) {
            if (! is_dir(dirname(self::FIXTURE))) {
                mkdir(dirname(self::FIXTURE), 0755, true);
            }
            ksort(self::$generated);
            file_put_contents(self::FIXTURE, json_encode(self::$generated, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
        }
        parent::tearDownAfterClass();
    }

    /**
     * 다중 통화(KRW 기본·USD 환산) 설정과 적립금 사용·기본 적립률을 넣는다.
     *
     * @return void 반환값 없음
     */
    private function setupCurrency(): void
    {
        $settings = [
            'default_language' => 'ko',
            'default_currency' => 'KRW',
            'currencies' => [
                ['code' => 'KRW', 'name' => ['ko' => 'KRW', 'en' => 'KRW'], 'exchange_rate' => null, 'rounding_unit' => '1', 'rounding_method' => 'floor', 'is_default' => true],
                ['code' => 'USD', 'name' => ['ko' => 'USD', 'en' => 'USD'], 'exchange_rate' => 0.75, 'rounding_unit' => '0.01', 'rounding_method' => 'round', 'is_default' => false],
            ],
        ];
        Config::set('g7_settings.modules.sirsoft-ecommerce.language_currency', $settings);
        $settings = app(EcommerceSettingsService::class);
        $settings->setSetting('mileage.enabled', true);
        $settings->setSetting('mileage.default_earn_rate', 1);
    }

    /**
     * 30개 주문 픽스처 정의 (결정적).
     *
     * @return array<string, array> 이름 => 정의
     */
    public static function orderFixtures(): array
    {
        $lines = [
            'T' => ['tax' => 'taxable', 'price' => 10000, 'adj' => 0, 'add' => 0],
            'F' => ['tax' => 'tax_free', 'price' => 20000, 'adj' => 0, 'add' => 0],
            'Z' => ['tax' => 'zero_rated', 'price' => 15000, 'adj' => 0, 'add' => 0],
            'O' => ['tax' => 'taxable', 'price' => 12000, 'adj' => 2000, 'add' => 1000],
            'B' => ['tax' => 'taxable', 'price' => 33333, 'adj' => 0, 'add' => 0],
        ];
        $compositions = [
            'TFZ' => [['T', 2], ['F', 1], ['Z', 1]],
            'TF' => [['T', 3], ['F', 2]],
            'TO' => [['T', 1], ['O', 2]],
            'FZB' => [['F', 1], ['Z', 2], ['B', 1]],
            'TFZOB' => [['T', 1], ['F', 1], ['Z', 1], ['O', 1], ['B', 2]],
        ];
        $promos = [
            'none' => [],
            'pc' => ['product_coupon' => ['type' => 'fixed', 'value' => 1500, 'line' => 0]],
            'oc' => ['order_coupon' => ['type' => 'rate', 'value' => 10, 'max' => 7000]],
            'pc_oc_pts' => ['product_coupon' => ['type' => 'rate', 'value' => 15, 'line' => 1], 'order_coupon' => ['type' => 'fixed', 'value' => 5000, 'max' => 0], 'points' => 2000],
            'sc_pts' => ['shipping_coupon' => ['type' => 'fixed', 'value' => 2000], 'points' => 3500],
            'all' => ['product_coupon' => ['type' => 'fixed', 'value' => 999, 'line' => 0], 'order_coupon' => ['type' => 'rate', 'value' => 7, 'max' => 0], 'shipping_coupon' => ['type' => 'rate', 'value' => 50], 'points' => 4321],
        ];

        $fixtures = [];
        foreach ($compositions as $cName => $comp) {
            foreach ($promos as $pName => $promo) {
                $fixtures["{$cName}|{$pName}"] = ['lines' => $lines, 'comp' => $comp, 'promo' => $promo];
            }
        }

        return $fixtures;
    }

    /**
     * 30개 주문 픽스처와 후속 행위 6종을 곱한 재계산 케이스를 만든다.
     *
     * @return array<string, array{0: string, 1: string}> 케이스 이름 => [픽스처 이름, 후속 행위 변종]
     */
    public static function cases(): array
    {
        $variants = ['full', 'minus_qty', 'drop_line', 'two_step', 'last_only', 'all_one'];
        $cases = [];
        foreach (array_keys(self::orderFixtures()) as $fixtureName) {
            foreach ($variants as $variant) {
                $cases["v1|{$fixtureName}|{$variant}"] = [$fixtureName, $variant];
            }
        }

        return $cases;
    }

    #[DataProvider('cases')]
    /**
     * 계산 판 표시 없는 옛 주문의 스냅샷 모드 재계산 결과가 1.4.3 코드로 동결한 기대값과 정확히 같은지 확인한다.
     *
     * @scenario case=v1_recalc_matches_frozen_143_values
     *
     * @effects v1_recalc_matches_frozen_143_values
     *
     * @param  string  $fixtureName  주문 픽스처 이름(구성|프로모션)
     * @param  string  $variant  후속 행위 변종(full·minus_qty·drop_line·two_step·last_only·all_one)
     * @return void 반환값 없음
     */
    public function test_v1_recalc_matches_frozen_143_values(string $fixtureName, string $variant): void
    {
        $fixture = self::orderFixtures()[$fixtureName];
        $input = $this->buildInput($fixture, $variant);
        $result = app(OrderCalculationService::class)->calculate($input);
        $actual = $this->normalize($result, $input);
        $key = "{$fixtureName}|{$variant}";

        if (getenv('G7_FREEZE_V1_SNAPSHOT') === '1') {
            self::$generated[$key] = $actual;
            $this->assertNotEmpty($actual['items']);

            return;
        }

        self::$frozen ??= json_decode((string) file_get_contents(self::FIXTURE), true);
        $this->assertArrayHasKey($key, self::$frozen, "동결 기대값 없음: {$key}");
        $this->assertSame(self::$frozen[$key], $actual, "v1 재계산이 1.4.3 동결값과 다르다: {$key}");
    }

    /**
     * 픽스처 + 후속 행위 변종으로 스냅샷 모드 입력을 만든다.
     *
     * @param  array<string, mixed>  $fixture  주문 픽스처 정의(lines·comp·promo)
     * @param  string  $variant  후속 행위 변종
     * @return CalculationInput 스냅샷 모드 계산 입력
     */
    private function buildInput(array $fixture, string $variant): CalculationInput
    {
        $comp = $fixture['comp'];
        $last = count($comp) - 1;
        $comp = match ($variant) {
            'full' => $comp,
            'minus_qty' => array_map(fn ($l, $i) => $i === 0 ? [$l[0], max(1, $l[1] - 1)] : $l, $comp, array_keys($comp)),
            'drop_line' => array_values(array_filter($comp, fn ($i) => $i !== 0, ARRAY_FILTER_USE_KEY)),
            'two_step' => array_values(array_filter(
                array_map(fn ($l, $i) => $i === 0 ? [$l[0], max(1, $l[1] - 1)] : $l, $comp, array_keys($comp)),
                fn ($i) => $i !== $last,
                ARRAY_FILTER_USE_KEY
            )),
            'last_only' => [$comp[$last]],
            'all_one' => array_map(fn ($l) => [$l[0], 1], $comp),
        };
        if ($comp === []) {
            $comp = [$fixture['comp'][0]];
        }

        $items = [];
        $shippingSnapshots = [];
        $optionIds = [];
        foreach ($comp as [$code, $qty]) {
            $def = $fixture['lines'][$code];
            $optionId = 9000 + ord($code);
            $productId = 8000 + ord($code);
            $optionIds[] = $optionId;
            $items[] = new CalculationItem(
                productId: $productId,
                productOptionId: $optionId,
                quantity: $qty,
                productSnapshot: ['id' => $productId, 'name' => "P{$code}", 'selling_price' => $def['price'], 'tax_status' => $def['tax'], 'tax_rate' => 10.0, 'shipping_policy_id' => 77],
                optionSnapshot: ['id' => $optionId, 'selling_price' => $def['price'], 'price_adjustment' => $def['adj'], 'option_name' => 'opt', 'mileage_value' => null, 'mileage_type' => null],
                additionalOptionsSnapshot: $def['add'] > 0 ? [['additional_option_id' => 1, 'value_id' => 1, 'price' => $def['add'], 'name' => 'add']] : [],
            );
            $shippingSnapshots[$optionId] = [
                'policy_id' => 77,
                'policy_name' => 'A',
                'policy_snapshot' => ['country_code' => 'KR', 'charge_policy' => 'conditional_free', 'base_fee' => 3000, 'free_threshold' => 50000, 'currency_code' => 'KRW', 'country_setting' => true],
            ];
        }

        $promo = $fixture['promo'];
        $user = User::factory()->create();
        $couponIssueIds = [];
        $itemCoupons = [];
        $couponSnapshots = [];
        if (isset($promo['product_coupon'])) {
            $pc = $promo['product_coupon'];
            $targetLine = $optionIds[min($pc['line'], count($optionIds) - 1)];
            $issue = $this->makeCoupon($user, CouponTargetType::PRODUCT_AMOUNT, $pc['type'], $pc['value'], 0);
            $itemCoupons[$targetLine] = [$issue->id];
            $couponSnapshots[$issue->id] = ['discount_type' => $pc['type'], 'discount_value' => $pc['value'], 'min_order_amount' => 0, 'target_type' => 'product_amount', 'target_scope' => 'all', 'discount_max_amount' => 0];
        }
        if (isset($promo['order_coupon'])) {
            $oc = $promo['order_coupon'];
            $issue = $this->makeCoupon($user, CouponTargetType::ORDER_AMOUNT, $oc['type'], $oc['value'], $oc['max']);
            $couponIssueIds[] = $issue->id;
            $couponSnapshots[$issue->id] = ['discount_type' => $oc['type'], 'discount_value' => $oc['value'], 'min_order_amount' => 0, 'target_type' => 'order_amount', 'target_scope' => 'all', 'discount_max_amount' => $oc['max']];
        }
        if (isset($promo['shipping_coupon'])) {
            $sc = $promo['shipping_coupon'];
            $issue = $this->makeCoupon($user, CouponTargetType::SHIPPING_FEE, $sc['type'], $sc['value'], 0);
            $couponIssueIds[] = $issue->id;
            $couponSnapshots[$issue->id] = ['discount_type' => $sc['type'], 'discount_value' => $sc['value'], 'min_order_amount' => 0, 'target_type' => 'shipping_fee', 'target_scope' => 'all', 'discount_max_amount' => 0];
        }

        return new CalculationInput(
            items: $items,
            couponIssueIds: $couponIssueIds,
            itemCoupons: $itemCoupons,
            usePoints: (int) ($promo['points'] ?? 0),
            shippingAddress: new ShippingAddress(countryCode: 'KR', zipcode: '06000'),
            metadata: ['snapshot_mode' => true, 'coupon_snapshots' => $couponSnapshots],
            shippingPolicySnapshots: $shippingSnapshots,
            userId: $user->id,
        );
    }

    /**
     * 동결 재현용 쿠폰과 사용 완료 상태의 발급 행을 만든다.
     *
     * @param  User  $user  발급받을 회원
     * @param  CouponTargetType  $target  쿠폰 적용 대상
     * @param  string  $type  할인 방식(fixed·rate)
     * @param  float  $value  할인 값
     * @param  int  $max  최대 할인 금액(0 이면 제한 없음)
     * @return CouponIssue 사용 완료 상태의 쿠폰 발급 행
     */
    private function makeCoupon(User $user, CouponTargetType $target, string $type, float $value, int $max): CouponIssue
    {
        $coupon = Coupon::create([
            'name' => ['ko' => 'v1', 'en' => 'v1'],
            'description' => ['ko' => '', 'en' => ''],
            'target_type' => $target,
            'discount_type' => CouponDiscountType::from($type),
            'discount_value' => $value,
            'discount_max_amount' => $max ?: null,
            'min_order_amount' => 0,
            'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => true,
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDays(30),
        ]);

        return CouponIssue::create([
            'coupon_id' => $coupon->id,
            'user_id' => $user->id,
            'coupon_code' => 'V1'.uniqid(),
            'status' => CouponIssueRecordStatus::USED,
            'issued_at' => now(),
            'expired_at' => now()->addDays(30),
        ]);
    }

    /**
     * 결과에서 비교할 금액 칸만 뽑는다(쿠폰 발급 ID 처럼 실행마다 바뀌는 값 제외).
     *
     * @param  OrderCalculationResult  $result  계산 결과
     * @param  CalculationInput  $input  계산 입력
     * @return array 줄별·합계 금액 칸과 검증 오류 수
     */
    private function normalize(OrderCalculationResult $result, CalculationInput $input): array
    {
        $items = [];
        foreach ($result->items as $item) {
            $items[(string) $item->productOptionId] = [
                'subtotal' => (int) $item->subtotal,
                'product_coupon' => (int) $item->productCouponDiscountAmount,
                'order_coupon_share' => (int) $item->orderCouponDiscountShare,
                'points_used_share' => (int) $item->pointsUsedShare,
                'points_earning' => (int) $item->pointsEarning,
                'taxable' => (int) $item->taxableAmount,
                'tax_free' => (int) $item->taxFreeAmount,
                'zero_rated' => (int) $item->zeroRatedAmount,
                'final' => (int) $item->finalAmount,
                'mc_final_usd' => sprintf('%.2f', (float) ($item->multiCurrency?->currencies['USD']['final_amount'] ?? 0)),
            ];
        }
        $s = $result->summary;

        return [
            'items' => $items,
            'summary' => [
                'subtotal' => (int) $s->subtotal,
                'product_coupon' => (int) $s->productCouponDiscount,
                'order_coupon' => (int) $s->orderCouponDiscount,
                'total_discount' => (int) $s->totalDiscount,
                'total_shipping' => (int) $s->totalShipping,
                'shipping_discount' => (int) $s->shippingDiscount,
                'taxable' => (int) $s->taxableAmount,
                'tax_free' => (int) $s->taxFreeAmount,
                'zero_rated' => (int) $s->zeroRatedAmount,
                'vat' => (int) $s->vatAmount,
                'points_used' => (int) $s->pointsUsed,
                'points_earning' => (int) $s->pointsEarning,
                'payment' => (int) $s->paymentAmount,
                'final' => (int) $s->finalAmount,
            ],
            'errors' => count($result->validationErrors),
        ];
    }
}
