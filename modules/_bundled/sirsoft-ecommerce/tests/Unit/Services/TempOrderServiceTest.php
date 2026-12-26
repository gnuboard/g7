<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Mockery;
use Modules\Sirsoft\Ecommerce\Database\Factories\CartFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\TempOrderFactory;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\DTO\Summary;
use Modules\Sirsoft\Ecommerce\Exceptions\CartUnavailableException;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CartRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TempOrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\AdditionalOptionSelectionService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\PurchaseEligibilityService;
use Modules\Sirsoft\Ecommerce\Services\TempOrderService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 임시 주문 서비스 Unit 테스트
 */
class TempOrderServiceTest extends ModuleTestCase
{
    protected TempOrderService $service;

    protected $mockTempOrderRepository;

    protected $mockCartRepository;

    protected $mockCouponIssueRepository;

    protected $mockProductOptionRepository;

    protected $mockCalculationService;

    protected $mockPurchaseEligibilityService;

    /**
     * 임시 주문 서비스가 기대는 저장소, 계산, 구매 자격, 마일리지 의존을 모의 객체로 바꿔 서비스를 조립한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->mockTempOrderRepository = Mockery::mock(TempOrderRepositoryInterface::class);
        $this->mockCartRepository = Mockery::mock(CartRepositoryInterface::class);
        $this->mockCouponIssueRepository = Mockery::mock(CouponIssueRepositoryInterface::class);
        $this->mockProductOptionRepository = Mockery::mock(ProductOptionRepositoryInterface::class);
        $this->mockCalculationService = Mockery::mock(OrderCalculationService::class);
        $this->mockPurchaseEligibilityService = Mockery::mock(PurchaseEligibilityService::class);

        // 기본값: 모든 상품 구매 가능 (구매 대상 제한 검사 통과)
        $this->mockPurchaseEligibilityService->shouldReceive('resolveRoleIds')->andReturn([])->byDefault();
        $this->mockPurchaseEligibilityService->shouldReceive('isPurchasableBy')->andReturn(true)->byDefault();
        $this->mockPurchaseEligibilityService->shouldReceive('gradeAllows')->andReturn(true)->byDefault();

        // 기본값: 주문서에 전화 문의 상품이 없다 (마일리지를 보낸 그대로 쓴다)
        $this->mockProductOptionRepository->shouldReceive('findByIdsWithProduct')->andReturn(new Collection)->byDefault();

        // 기본값: 가진 쿠폰이 없다 (쿠폰 미리 선택을 건너뛴다)
        $this->mockCouponIssueRepository->shouldReceive('getAvailableCouponsForUser')->andReturn([])->byDefault();

        // 마일리지 검증은 advisory — 기본적으로 사용 가능으로 통과
        $mockUserMileageService = Mockery::mock(UserMileageService::class);
        $mockUserMileageService->shouldReceive('isMileageEnabled')->andReturn(true)->byDefault();
        $mockUserMileageService->shouldReceive('canUse')->andReturn(true)->byDefault();
        $mockUserMileageService->shouldReceive('getBalance')->andReturn(['available' => 0])->byDefault();
        // 사용 한도 정책 강제: 임시주문 계산 직후 정책 위반 여부를 검증한다.
        // 이 테스트군은 프로모션 보존만 다루므로 정책 통과(요청값 그대로)를 기본 동작으로 둔다.
        $mockUserMileageService->shouldReceive('validateUsage')
            ->andReturnUsing(fn (int $userId, int $usePoints) => $usePoints)
            ->byDefault();

        $this->service = new TempOrderService(
            $this->mockTempOrderRepository,
            $this->mockCartRepository,
            $this->mockCouponIssueRepository,
            $this->mockProductOptionRepository,
            $this->mockCalculationService,
            $this->mockPurchaseEligibilityService,
            $mockUserMileageService,
            app(AdditionalOptionSelectionService::class)
        );
    }

    /**
     * 모의 객체 기대를 검증하고 닫는다. 검증이 실패해도 부모 정리는 반드시 실행한다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    // ========================================
    // createTempOrder() 테스트
    // ========================================

    /**
     * 회원 장바구니로 임시 주문을 만들면 계산 결과를 저장하고 그 회원의 임시 주문을 돌려준다.
     *
     * @scenario case=create_member
     *
     * @effects temp_order_created_for_member
     *
     * @return void 반환값 없음
     */
    public function test_create_temp_order_creates_order_for_user(): void
    {
        // Given
        $user = User::factory()->create();
        $product = ProductFactory::new()->create();
        $option = ProductOptionFactory::new()->forProduct($product)->create();
        $cart = CartFactory::new()->forUser($user)->forOption($option)->create();

        $cartItems = new Collection([$cart]);

        $calculationResult = new OrderCalculationResult(
            items: [],
            summary: new Summary(
                subtotal: 30000,
                productCouponDiscount: 0,
                codeDiscount: 0,
                orderCouponDiscount: 0,
                totalDiscount: 0,
                baseShippingTotal: 3000,
                extraShippingTotal: 0,
                totalShipping: 3000,
                shippingDiscount: 0,
                taxableAmount: 30000,
                taxFreeAmount: 0,
                pointsEarning: 300,
                pointsUsed: 0,
                paymentAmount: 33000,
                finalAmount: 33000
            )
        );

        $this->mockCalculationService
            ->shouldReceive('calculate')
            ->once()
            ->andReturn($calculationResult);

        $tempOrder = new TempOrder([
            'id' => 1,
            'user_id' => $user->id,
            'items' => [],
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => [],
                    'order_coupon_issue_id' => null,
                    'shipping_coupon_issue_id' => null,
                ],
                'use_points' => 0,
                'shipping_address' => null,
            ],
            'calculation_result' => $calculationResult->toArray(),
            'expires_at' => Carbon::now()->addMinutes(30),
        ]);

        $this->mockTempOrderRepository
            ->shouldReceive('upsert')
            ->once()
            ->andReturn($tempOrder);

        // When
        $result = $this->service->createTempOrder($cartItems, $user->id, null);

        // Then
        $this->assertEquals($user->id, $result->user_id);
    }

    /**
     * 장바구니가 비어 있으면 임시 주문을 만들지 않고 예외를 던진다.
     *
     * @scenario case=create_empty_cart
     *
     * @effects temp_order_create_rejects_empty_cart
     *
     * @return void 반환값 없음
     */
    public function test_create_temp_order_throws_exception_for_empty_cart(): void
    {
        // Given
        $cartItems = new Collection;

        // Then
        $this->expectException(\Exception::class);

        // When
        $this->service->createTempOrder($cartItems, 1, null);
    }

    /**
     * 비회원 장바구니 키로 임시 주문을 만들면 회원 없이 그 키에 묶인 임시 주문을 돌려준다.
     *
     * @scenario case=create_guest
     *
     * @effects temp_order_created_for_guest_cart_key
     *
     * @return void 반환값 없음
     */
    public function test_create_temp_order_creates_order_for_guest(): void
    {
        // Given
        $cartKey = 'ck_test_guest_key';
        $product = ProductFactory::new()->create();
        $option = ProductOptionFactory::new()->forProduct($product)->create();
        $cart = CartFactory::new()->withCartKey($cartKey)->forOption($option)->create();

        $cartItems = new Collection([$cart]);

        $calculationResult = new OrderCalculationResult(
            items: [],
            summary: new Summary(
                subtotal: 15000,
                productCouponDiscount: 0,
                codeDiscount: 0,
                orderCouponDiscount: 0,
                totalDiscount: 0,
                baseShippingTotal: 3000,
                extraShippingTotal: 0,
                totalShipping: 3000,
                shippingDiscount: 0,
                taxableAmount: 15000,
                taxFreeAmount: 0,
                pointsEarning: 150,
                pointsUsed: 0,
                paymentAmount: 18000,
                finalAmount: 18000
            )
        );

        $this->mockCalculationService
            ->shouldReceive('calculate')
            ->once()
            ->andReturn($calculationResult);

        $tempOrder = new TempOrder([
            'id' => 2,
            'cart_key' => $cartKey,
            'user_id' => null,
            'items' => [],
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => [],
                    'order_coupon_issue_id' => null,
                    'shipping_coupon_issue_id' => null,
                ],
                'use_points' => 0,
                'shipping_address' => null,
            ],
            'calculation_result' => $calculationResult->toArray(),
            'expires_at' => Carbon::now()->addMinutes(30),
        ]);

        $this->mockTempOrderRepository
            ->shouldReceive('upsert')
            ->once()
            ->andReturn($tempOrder);

        // When
        $result = $this->service->createTempOrder($cartItems, null, $cartKey);

        // Then
        $this->assertEquals($cartKey, $result->cart_key);
        $this->assertNull($result->user_id);
    }

    // ========================================
    // getTempOrder() 테스트
    // ========================================

    /**
     * 유효한 임시 주문이 있으면 조회가 그 주문을 돌려준다.
     *
     * @scenario case=get_found
     *
     * @effects temp_order_lookup_returns_valid_order
     *
     * @return void 반환값 없음
     */
    public function test_get_temp_order_returns_valid_order(): void
    {
        // Given
        $user = User::factory()->create();
        $tempOrder = TempOrderFactory::new()->forUser($user)->create();

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($tempOrder);

        // When
        $result = $this->service->getTempOrder($user->id, null);

        // Then
        $this->assertNotNull($result);
        $this->assertEquals($tempOrder->id, $result->id);
    }

    /**
     * 유효한 임시 주문이 없으면 조회가 null 을 돌려준다.
     *
     * @scenario case=get_missing
     *
     * @effects temp_order_lookup_returns_null_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_get_temp_order_returns_null_for_non_existent(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with(99999, null)
            ->once()
            ->andReturn(null);

        // When
        $result = $this->service->getTempOrder(99999, null);

        // Then
        $this->assertNull($result);
    }

    // ========================================
    // updateTempOrder() 테스트
    // ========================================

    /**
     * 프로모션과 마일리지를 보내 갱신하면 한 번 다시 계산해 저장한 임시 주문을 돌려준다.
     *
     * @scenario case=update_recalculate
     *
     * @effects temp_order_update_recalculates_and_saves
     *
     * @return void 반환값 없음
     */
    public function test_update_temp_order_recalculates_with_new_promotions(): void
    {
        // Given
        $user = User::factory()->create();
        $existingTempOrder = TempOrderFactory::new()->forUser($user)->create([
            'items' => [
                ['cart_id' => 1, 'product_id' => 1, 'product_option_id' => 1, 'quantity' => 2],
            ],
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => [],
                    'order_coupon_issue_id' => null,
                    'shipping_coupon_issue_id' => null,
                ],
                'use_points' => 0,
                'shipping_address' => null,
            ],
        ]);

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($existingTempOrder);

        // 쿠폰 소유권 검증 mock
        $this->mockCouponIssueRepository
            ->shouldReceive('findByIdsForUser')
            ->andReturn(new Collection);

        $newCalculationResult = new OrderCalculationResult(
            items: [],
            summary: new Summary(
                subtotal: 30000,
                productCouponDiscount: 3000,
                codeDiscount: 0,
                orderCouponDiscount: 0,
                totalDiscount: 3000,
                baseShippingTotal: 0,
                extraShippingTotal: 0,
                totalShipping: 0,
                shippingDiscount: 0,
                taxableAmount: 27000,
                taxFreeAmount: 0,
                pointsEarning: 270,
                pointsUsed: 0,
                paymentAmount: 27000,
                finalAmount: 27000
            )
        );

        $this->mockCalculationService
            ->shouldReceive('calculate')
            ->once()
            ->andReturn($newCalculationResult);

        $updatedTempOrder = clone $existingTempOrder;
        $updatedTempOrder->calculation_input = [
            'promotions' => [
                'item_coupons' => [],
                'order_coupon_issue_id' => null,
                'shipping_coupon_issue_id' => null,
            ],
            'use_points' => 0,
            'shipping_address' => null,
        ];
        $updatedTempOrder->calculation_result = $newCalculationResult->toArray();

        $this->mockTempOrderRepository
            ->shouldReceive('update')
            ->once()
            ->andReturn($updatedTempOrder);

        // When
        $promotions = [
            'item_coupons' => [],
            'order_coupon_issue_id' => null,
            'shipping_coupon_issue_id' => null,
        ];
        $result = $this->service->updateTempOrder($user->id, null, $promotions, 0);

        // Then
        $this->assertNotNull($result);
        $this->assertEquals(0, $result->getUsedPoints());
    }

    /**
     * 갱신할 임시 주문이 없으면 예외를 던진다.
     *
     * @scenario case=update_missing
     *
     * @effects temp_order_update_throws_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_update_temp_order_throws_exception_when_not_found(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with(99999, null)
            ->once()
            ->andReturn(null);

        // Then
        $this->expectException(\Exception::class);

        // When
        $promotions = [
            'item_coupons' => [],
            'order_coupon_issue_id' => null,
            'shipping_coupon_issue_id' => null,
        ];
        $this->service->updateTempOrder(99999, null, $promotions, 0);
    }

    /**
     * 프로모션과 마일리지를 보내지 않고 배송지만 바꾸면 기존 쿠폰과 사용 마일리지가 재계산 입력과 저장 값에 그대로 남는다.
     *
     * @scenario case=update_promotions_omitted
     *
     * @effects temp_order_update_keeps_promotions_and_points_when_omitted
     *
     * @return void 반환값 없음
     */
    public function test_update_temp_order_preserves_existing_promotions_when_not_sent(): void
    {
        // Given: 기존 temp_order에 쿠폰이 적용된 상태
        $user = User::factory()->create();
        $existingTempOrder = TempOrderFactory::new()->forUser($user)->create([
            'items' => [
                ['cart_id' => 1, 'product_id' => 1, 'product_option_id' => 1, 'quantity' => 2],
            ],
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => ['1529' => ['9130']],
                    'order_coupon_issue_id' => 10375,
                    'shipping_coupon_issue_id' => null,
                ],
                'use_points' => 500,
                'shipping_address' => ['country_code' => 'KR', 'zipcode' => '13479'],
            ],
        ]);

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($existingTempOrder);

        $newCalculationResult = new OrderCalculationResult(
            items: [],
            summary: new Summary(
                subtotal: 30000,
                productCouponDiscount: 3000,
                codeDiscount: 0,
                orderCouponDiscount: 0,
                totalDiscount: 3000,
                baseShippingTotal: 0,
                extraShippingTotal: 0,
                totalShipping: 0,
                shippingDiscount: 0,
                taxableAmount: 27000,
                taxFreeAmount: 0,
                pointsEarning: 270,
                pointsUsed: 500,
                paymentAmount: 26500,
                finalAmount: 26500
            )
        );

        $this->mockCalculationService
            ->shouldReceive('calculate')
            ->once()
            ->withArgs(function ($input) {
                // 기존 쿠폰이 보존되어 재계산에 전달되는지 검증
                return ! empty($input->itemCoupons)
                    && $input->usePoints === 500;
            })
            ->andReturn($newCalculationResult);

        // 쿠폰 소유권 mock — item_coupons 의 9130 과 order_coupon 10375 를 사용자가 소유한 것으로
        // 처리. validateSingleCoupon 은 isNotEmpty() 만 체크하므로 동일 mock 사용 가능.
        $ownedCoupons = new Collection([
            (new CouponIssue)->forceFill(['id' => 9130]),
        ]);
        $this->mockCouponIssueRepository
            ->shouldReceive('findByIdsForUser')
            ->andReturn($ownedCoupons);

        $updatedTempOrder = clone $existingTempOrder;
        $updatedTempOrder->calculation_result = $newCalculationResult->toArray();

        $this->mockTempOrderRepository
            ->shouldReceive('update')
            ->once()
            ->withArgs(function ($tempOrder, $updateData) {
                // calculation_input.promotions에 기존 쿠폰이 보존되는지 검증
                $promotions = $updateData['calculation_input']['promotions'];

                return ! empty($promotions['item_coupons'])
                    && $promotions['order_coupon_issue_id'] === 10375
                    && $updateData['calculation_input']['use_points'] === 500;
            })
            ->andReturn($updatedTempOrder);

        // When: 빈 promotions 전달 (배송 주소만 변경하는 경우)
        $result = $this->service->updateTempOrder(
            userId: $user->id,
            cartKey: null,
            promotions: [],       // 프로모션 필드 미전송
            usePoints: null,      // 마일리지 미전송
            shippingAddress: new ShippingAddress(
                countryCode: 'KR',
                zipcode: '06234'
            )
        );

        // Then
        $this->assertNotNull($result);
    }

    /**
     * 빈 쿠폰과 마일리지 0 을 명시해 보내면 기존 쿠폰과 마일리지를 비운 값으로 재계산하고 저장한다.
     *
     * @scenario case=update_promotions_explicit
     *
     * @effects temp_order_update_replaces_promotions_when_sent
     *
     * @return void 반환값 없음
     */
    public function test_update_temp_order_overrides_promotions_when_explicitly_sent(): void
    {
        // Given: 기존 temp_order에 쿠폰이 적용된 상태
        $user = User::factory()->create();
        $existingTempOrder = TempOrderFactory::new()->forUser($user)->create([
            'items' => [
                ['cart_id' => 1, 'product_id' => 1, 'product_option_id' => 1, 'quantity' => 2],
            ],
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => ['1529' => ['9130']],
                    'order_coupon_issue_id' => 10375,
                    'shipping_coupon_issue_id' => null,
                ],
                'use_points' => 500,
                'shipping_address' => null,
            ],
        ]);

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($existingTempOrder);

        $newCalculationResult = new OrderCalculationResult(
            items: [],
            summary: new Summary(
                subtotal: 30000,
                productCouponDiscount: 0,
                codeDiscount: 0,
                orderCouponDiscount: 0,
                totalDiscount: 0,
                baseShippingTotal: 0,
                extraShippingTotal: 0,
                totalShipping: 0,
                shippingDiscount: 0,
                taxableAmount: 30000,
                taxFreeAmount: 0,
                pointsEarning: 300,
                pointsUsed: 0,
                paymentAmount: 30000,
                finalAmount: 30000
            )
        );

        $this->mockCalculationService
            ->shouldReceive('calculate')
            ->once()
            ->withArgs(function ($input) {
                // 쿠폰이 명시적으로 제거되었는지 검증
                return empty($input->itemCoupons)
                    && $input->usePoints === 0;
            })
            ->andReturn($newCalculationResult);

        $this->mockCouponIssueRepository
            ->shouldReceive('findByIdsForUser')
            ->andReturn(new Collection);

        $updatedTempOrder = clone $existingTempOrder;
        $updatedTempOrder->calculation_result = $newCalculationResult->toArray();

        $this->mockTempOrderRepository
            ->shouldReceive('update')
            ->once()
            ->withArgs(function ($tempOrder, $updateData) {
                // 명시적으로 빈 프로모션이 저장되는지 검증
                $promotions = $updateData['calculation_input']['promotions'];

                return empty($promotions['item_coupons'])
                    && $promotions['order_coupon_issue_id'] === null
                    && $updateData['calculation_input']['use_points'] === 0;
            })
            ->andReturn($updatedTempOrder);

        // When: 명시적으로 빈 쿠폰 전달 (사용자가 쿠폰을 제거한 경우)
        $promotions = [
            'item_coupons' => [],
            'order_coupon_issue_id' => null,
            'shipping_coupon_issue_id' => null,
        ];
        $result = $this->service->updateTempOrder(
            userId: $user->id,
            cartKey: null,
            promotions: $promotions,
            usePoints: 0           // 명시적 0
        );

        // Then
        $this->assertNotNull($result);
    }

    /**
     * 상품 쿠폰만 보내면 그 값만 바뀌고 주문 쿠폰, 배송 쿠폰, 사용 마일리지는 기존 값을 유지한다.
     *
     * @scenario case=update_promotions_partial
     *
     * @effects temp_order_update_merges_partial_promotions
     *
     * @return void 반환값 없음
     */
    public function test_update_temp_order_preserves_partial_promotions(): void
    {
        // Given: 기존 temp_order에 상품 쿠폰 + 주문 쿠폰 적용 상태
        $user = User::factory()->create();
        $existingTempOrder = TempOrderFactory::new()->forUser($user)->create([
            'items' => [
                ['cart_id' => 1, 'product_id' => 1, 'product_option_id' => 1, 'quantity' => 1],
            ],
            'calculation_input' => [
                'promotions' => [
                    'item_coupons' => ['1529' => ['9130']],
                    'order_coupon_issue_id' => 10375,
                    'shipping_coupon_issue_id' => 200,
                ],
                'use_points' => 1000,
                'shipping_address' => null,
            ],
        ]);

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($existingTempOrder);

        $newCalculationResult = new OrderCalculationResult(
            items: [],
            summary: new Summary(
                subtotal: 20000,
                productCouponDiscount: 0,
                codeDiscount: 0,
                orderCouponDiscount: 0,
                totalDiscount: 0,
                baseShippingTotal: 0,
                extraShippingTotal: 0,
                totalShipping: 0,
                shippingDiscount: 0,
                taxableAmount: 20000,
                taxFreeAmount: 0,
                pointsEarning: 200,
                pointsUsed: 1000,
                paymentAmount: 19000,
                finalAmount: 19000
            )
        );

        $this->mockCalculationService
            ->shouldReceive('calculate')
            ->once()
            ->withArgs(function ($input) {
                // item_coupons만 변경, order_coupon은 기존 유지, points도 기존 유지
                return empty($input->itemCoupons)
                    && $input->usePoints === 1000;
            })
            ->andReturn($newCalculationResult);

        // order(10375)/shipping(200) 단일 쿠폰 검증은 `findByIdsForUser`->`isNotEmpty` 로 판단.
        // item_coupons 는 빈 배열로 전달되므로 validateAndFilterItemCoupons 는 호출되지 않음.
        // → 단일 쿠폰 검증 시마다 non-empty collection 반환하여 소유 판정 통과.
        $this->mockCouponIssueRepository
            ->shouldReceive('findByIdsForUser')
            ->andReturn(new Collection([
                (new CouponIssue)->forceFill(['id' => 0]),
            ]));

        $updatedTempOrder = clone $existingTempOrder;
        $updatedTempOrder->calculation_result = $newCalculationResult->toArray();

        $this->mockTempOrderRepository
            ->shouldReceive('update')
            ->once()
            ->withArgs(function ($tempOrder, $updateData) {
                $promotions = $updateData['calculation_input']['promotions'];

                // item_coupons만 빈 배열로 변경, 나머지는 기존 값 유지
                return empty($promotions['item_coupons'])
                    && $promotions['order_coupon_issue_id'] === 10375
                    && $promotions['shipping_coupon_issue_id'] === 200
                    && $updateData['calculation_input']['use_points'] === 1000;
            })
            ->andReturn($updatedTempOrder);

        // When: item_coupons만 명시적으로 전달 (상품 쿠폰만 제거)
        $result = $this->service->updateTempOrder(
            userId: $user->id,
            cartKey: null,
            promotions: ['item_coupons' => []], // item_coupons만 전송, 나머지 미전송
            usePoints: null                      // 마일리지 미전송 → 기존 유지
        );

        // Then
        $this->assertNotNull($result);
    }

    // ========================================
    // deleteTempOrder() 테스트
    // ========================================

    /**
     * 회원 ID 또는 장바구니 키로 찾은 임시 주문을 삭제하고 true 를 돌려준다.
     *
     * @scenario case=delete_found
     *
     * @effects temp_order_deleted_by_owner_key
     *
     * @return void 반환값 없음
     */
    public function test_delete_temp_order_deletes_existing_order(): void
    {
        // Given
        $user = User::factory()->create();
        $tempOrder = TempOrderFactory::new()->forUser($user)->create();

        $this->mockTempOrderRepository
            ->shouldReceive('findByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($tempOrder);

        $this->mockTempOrderRepository
            ->shouldReceive('delete')
            ->with($tempOrder)
            ->once()
            ->andReturn(true);

        // When
        $result = $this->service->deleteTempOrder($user->id, null);

        // Then
        $this->assertTrue($result);
    }

    /**
     * 삭제할 임시 주문이 없으면 false 를 돌려준다.
     *
     * @scenario case=delete_missing
     *
     * @effects temp_order_delete_returns_false_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_delete_temp_order_returns_false_when_not_found(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('findByUserOrCartKey')
            ->with(99999, null)
            ->once()
            ->andReturn(null);

        // When
        $result = $this->service->deleteTempOrder(99999, null);

        // Then
        $this->assertFalse($result);
    }

    /**
     * 회원 ID 와 장바구니 키 없이 임시 주문 ID 만으로 삭제하고 true 를 돌려준다(비회원 결제 완료 시점).
     *
     * @scenario case=delete_by_id_found
     *
     * @effects temp_order_deleted_by_id
     *
     * @return void 반환값 없음
     */
    public function test_delete_temp_order_by_id_deletes_existing_order(): void
    {
        // 비회원 PG 결제 완료 시점: user_id/cart_key 없이 temp_order_id 로 삭제
        // Given
        $tempOrder = TempOrderFactory::new()->guest()->create();

        $this->mockTempOrderRepository
            ->shouldReceive('find')
            ->with($tempOrder->id)
            ->once()
            ->andReturn($tempOrder);

        $this->mockTempOrderRepository
            ->shouldReceive('delete')
            ->with($tempOrder)
            ->once()
            ->andReturn(true);

        // When
        $result = $this->service->deleteTempOrderById($tempOrder->id);

        // Then
        $this->assertTrue($result);
    }

    /**
     * 그 ID 의 임시 주문이 없으면 ID 삭제가 false 를 돌려준다.
     *
     * @scenario case=delete_by_id_missing
     *
     * @effects temp_order_delete_by_id_returns_false_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_delete_temp_order_by_id_returns_false_when_not_found(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('find')
            ->with(99999)
            ->once()
            ->andReturn(null);

        // When
        $result = $this->service->deleteTempOrderById(99999);

        // Then
        $this->assertFalse($result);
    }

    // ========================================
    // cleanupExpiredTempOrders() 테스트
    // ========================================

    /**
     * 만료된 임시 주문 정리는 저장소가 지운 건수를 그대로 돌려준다.
     *
     * @scenario case=cleanup_expired
     *
     * @effects temp_order_cleanup_returns_deleted_count
     *
     * @return void 반환값 없음
     */
    public function test_cleanup_expired_temp_orders_deletes_expired(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('deleteExpired')
            ->once()
            ->andReturn(5);

        // When
        $result = $this->service->cleanupExpiredTempOrders();

        // Then
        $this->assertEquals(5, $result);
    }

    // ========================================
    // hasTempOrder() 테스트
    // ========================================

    /**
     * 유효한 임시 주문이 있으면 존재 확인이 true 다.
     *
     * @scenario case=has_found
     *
     * @effects temp_order_existence_true_when_valid_order_exists
     *
     * @return void 반환값 없음
     */
    public function test_has_temp_order_returns_true_when_exists(): void
    {
        // Given
        $user = User::factory()->create();
        $tempOrder = TempOrderFactory::new()->forUser($user)->create();

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($tempOrder);

        // When
        $result = $this->service->hasTempOrder($user->id, null);

        // Then
        $this->assertTrue($result);
    }

    /**
     * 유효한 임시 주문이 없으면 존재 확인이 false 다.
     *
     * @scenario case=has_missing
     *
     * @effects temp_order_existence_false_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_has_temp_order_returns_false_when_not_exists(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with(99999, null)
            ->once()
            ->andReturn(null);

        // When
        $result = $this->service->hasTempOrder(99999, null);

        // Then
        $this->assertFalse($result);
    }

    // ========================================
    // extendExpiration() 테스트
    // ========================================

    /**
     * 유효한 임시 주문의 만료 시각을 연장하면 만료 시각이 지금보다 뒤인 주문을 돌려준다.
     *
     * @scenario case=extend_found
     *
     * @effects temp_order_expiration_extended
     *
     * @return void 반환값 없음
     */
    public function test_extend_expiration_extends_valid_order(): void
    {
        // Given
        $user = User::factory()->create();
        $tempOrder = TempOrderFactory::new()->forUser($user)->create();

        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with($user->id, null)
            ->once()
            ->andReturn($tempOrder);

        $extendedOrder = clone $tempOrder;
        $extendedOrder->expires_at = Carbon::now()->addMinutes(30);

        $this->mockTempOrderRepository
            ->shouldReceive('update')
            ->once()
            ->andReturn($extendedOrder);

        // When
        $result = $this->service->extendExpiration($user->id, null);

        // Then
        $this->assertNotNull($result);
        $this->assertTrue($result->expires_at->greaterThan(Carbon::now()));
    }

    /**
     * 연장할 임시 주문이 없으면 null 을 돌려준다.
     *
     * @scenario case=extend_missing
     *
     * @effects temp_order_extend_returns_null_when_missing
     *
     * @return void 반환값 없음
     */
    public function test_extend_expiration_returns_null_when_not_exists(): void
    {
        // Given
        $this->mockTempOrderRepository
            ->shouldReceive('findValidByUserOrCartKey')
            ->with(99999, null)
            ->once()
            ->andReturn(null);

        // When
        $result = $this->service->extendExpiration(99999, null);

        // Then
        $this->assertNull($result);
    }

    // ========================================
    // validateCartItemsAvailability() — 판매상태/구매수량 최종 방어선 (U13②/U4/A25)
    // ========================================

    /**
     * protected validateCartItemsAvailability 를 호출합니다.
     *
     * @param  Collection  $cartItems  장바구니 아이템
     * @return void 반환값 없음
     */
    private function invokeValidateAvailability(Collection $cartItems): void
    {
        $method = new \ReflectionMethod($this->service, 'validateCartItemsAvailability');
        $method->setAccessible(true);
        $method->invoke($this->service, $cartItems, []);
    }

    /**
     * 판매중이지만 전시중지(hidden)인 상품은 체크아웃 검증에서 판매상태 사유로 차단됩니다 (status).
     *
     * @effects checkout_validation_blocks_hidden_product
     *
     * @return void 반환값 없음
     */
    public function test_checkout_validation_blocks_hidden_product(): void
    {
        // Given: 판매중이지만 전시중지(hidden) 상품 — isPurchasable 통일로 차단되어야 함
        $user = User::factory()->create();
        $product = ProductFactory::new()->onSale()->hidden()->create();
        $option = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 100]);
        $cart = CartFactory::new()->forUser($user)->forOption($option)->create(['quantity' => 1]);
        $cart->load(['product', 'productOption']);

        // When / Then
        try {
            $this->invokeValidateAvailability(new Collection([$cart]));
            $this->fail('CartUnavailableException 이 발생해야 합니다.');
        } catch (CartUnavailableException $e) {
            $this->assertTrue($e->hasStatusIssue());
        }
    }

    /**
     * 상품당 총수량이 최소 구매수량 미만이면 체크아웃 검증에서 차단됩니다 (min_qty, 옵션 합산).
     *
     * @effects checkout_blocks_below_min_qty_aggregated
     *
     * @return void 반환값 없음
     */
    public function test_checkout_validation_blocks_below_min_qty_aggregated(): void
    {
        // Given: 최소 5개 상품, 두 옵션 라인 합계 3개(2+1)
        $user = User::factory()->create();
        $product = ProductFactory::new()->onSale()->create([
            'min_purchase_qty' => 5,
            'max_purchase_qty' => 0,
        ]);
        $option1 = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 100]);
        $option2 = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 100]);
        $cart1 = CartFactory::new()->forUser($user)->forOption($option1)->create(['quantity' => 2]);
        $cart2 = CartFactory::new()->forUser($user)->forOption($option2)->create(['quantity' => 1]);
        $cart1->load(['product', 'productOption']);
        $cart2->load(['product', 'productOption']);

        // When / Then: 합계 3 < 5 → min_qty 차단
        try {
            $this->invokeValidateAvailability(new Collection([$cart1, $cart2]));
            $this->fail('CartUnavailableException 이 발생해야 합니다.');
        } catch (CartUnavailableException $e) {
            $this->assertTrue($e->hasMinQtyIssue());
        }
    }

    /**
     * 상품당 총수량이 최대 구매수량을 초과하면 체크아웃 검증에서 차단됩니다 (max_qty, 옵션 합산).
     *
     * @effects checkout_blocks_above_max_qty_aggregated
     *
     * @return void 반환값 없음
     */
    public function test_checkout_validation_blocks_above_max_qty_aggregated(): void
    {
        // Given: 최대 5개 상품, 두 옵션 라인 합계 6개(3+3)
        $user = User::factory()->create();
        $product = ProductFactory::new()->onSale()->create([
            'min_purchase_qty' => 1,
            'max_purchase_qty' => 5,
        ]);
        $option1 = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 100]);
        $option2 = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 100]);
        $cart1 = CartFactory::new()->forUser($user)->forOption($option1)->create(['quantity' => 3]);
        $cart2 = CartFactory::new()->forUser($user)->forOption($option2)->create(['quantity' => 3]);
        $cart1->load(['product', 'productOption']);
        $cart2->load(['product', 'productOption']);

        // When / Then: 합계 6 > 5 → max_qty 차단
        try {
            $this->invokeValidateAvailability(new Collection([$cart1, $cart2]));
            $this->fail('CartUnavailableException 이 발생해야 합니다.');
        } catch (CartUnavailableException $e) {
            $this->assertTrue($e->hasMaxQtyIssue());
        }
    }

    /**
     * 합계가 최소와 최대 구매수량 범위 안이면 예외 없이 통과합니다.
     *
     * @effects checkout_passes_within_qty_bounds
     *
     * @return void 반환값 없음
     */
    public function test_checkout_validation_passes_within_qty_bounds(): void
    {
        // Given: min 2, max 4 상품, 합계 3 (범위 내)
        $user = User::factory()->create();
        $product = ProductFactory::new()->onSale()->create([
            'min_purchase_qty' => 2,
            'max_purchase_qty' => 4,
        ]);
        $option = ProductOptionFactory::new()->forProduct($product)->create(['stock_quantity' => 100]);
        $cart = CartFactory::new()->forUser($user)->forOption($option)->create(['quantity' => 3]);
        $cart->load(['product', 'productOption']);

        // When / Then: 예외 없이 통과
        $this->invokeValidateAvailability(new Collection([$cart]));
        $this->assertTrue(true);
    }
}
