<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon;

use App\Enums\PermissionType;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionSectionFactory;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueCondition;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueMethod;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Exceptions\CouponNotIssuableException;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCoupon;
use Modules\Sirsoft\Ecommerce\Services\UserCouponService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 일반 쿠폰의 `conditions`·`target_grade_ids` — 다운로드 가능 여부와 사용 가능 여부.
 *
 * `target_grade_ids` 가 null 이면 모든 회원·비회원, 배열이면 그 등급 회원만(계획 4-H 컬럼 정의). `conditions` 는 모든 쿠폰에
 * 쓰이고 기존 대상 범위와 AND 다.
 */
class CouponConditionsTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 주문쿠폰 1장을 쓴 40,000원 주문 계산.
     *
     * @param  int  $userId  회원
     * @param  int  $issueId  발급 ID
     * @param  int  $quantity  수량
     * @return OrderCalculationResult 결과
     */
    private function calcWithOrderCoupon(int $userId, int $issueId, int $quantity = 2): OrderCalculationResult
    {
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [, $option] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        $target = CouponIssue::find($issueId)->coupon->target_type;
        $coupons = $target === CouponTargetType::PRODUCT_AMOUNT ? ['item' => [$option->id => [$issueId]]] : ['order' => $issueId];

        return $this->scenarioCalc($this->scenarioInput([[$option, $quantity]], $userId, $coupons));
    }

    /**
     * 할인 합(주문쿠폰 + 상품쿠폰).
     *
     * @param  OrderCalculationResult  $r  결과
     * @return int 할인
     */
    private function couponDiscount(OrderCalculationResult $r): int
    {
        return (int) ($r->summary->orderCouponDiscount + $r->summary->productCouponDiscount);
    }

    /**
     * 쿠폰 종류 — 주문쿠폰·상품쿠폰.
     *
     * @return array<string, array{0: CouponTargetType}> 이름 → [대상]
     */
    public static function couponTargets(): array
    {
        return ['order_coupon' => [CouponTargetType::ORDER_AMOUNT], 'product_coupon' => [CouponTargetType::PRODUCT_AMOUNT]];
    }

    /**
     * 쿠폰 오류 코드 목록.
     *
     * @param  OrderCalculationResult  $r  결과
     * @return array<int, string> 코드
     */
    private function couponErrors(OrderCalculationResult $r): array
    {
        return array_values(array_map(fn ($e) => $e->code, array_filter($r->validationErrors, fn ($e) => $e->isCouponError())));
    }

    /**
     * 대상 등급(골드)만 받을 수 있는 다운로드 쿠폰은 골드 회원이 받고, 일반 등급 회원은 받지 못하는지 확인한다.
     *
     * @scenario case=coupon_target_grade_download
     *
     * @effects coupon_target_grade_download
     *
     * @return void 반환값 없음
     */
    public function test_target_grade_coupon_is_downloadable_only_by_that_grade(): void
    {
        $coupon = $this->scenarioCoupon(null, CouponTargetType::ORDER_AMOUNT, 'fixed', 3000, [
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_condition' => CouponIssueCondition::MANUAL,
            'target_grade_ids' => [$this->goldGrade->id],
        ])->coupon;
        $gold = $this->scenarioMember();
        $basic = $this->scenarioMember($this->basicGrade);
        $service = app(UserCouponService::class);

        $this->assertSame($coupon->id, $service->downloadCoupon($gold->id, $coupon->id)->coupon_id, '골드 회원은 받는다');

        $this->expectException(CouponNotIssuableException::class);
        $service->downloadCoupon($basic->id, $coupon->id);
    }

    /**
     * 대상 등급 쿠폰을 가진 회원이 다른 등급이면(발급 뒤 등급이 바뀐 경우 포함) 주문에 쓸 수 없고 할인이 0 이며, 대상 등급이면
     * 쓸 수 있는지 확인한다. 대상 등급이 비어 있으면(null) 누구나 쓴다.
     *
     * @scenario case=coupon_target_grade_usage
     *
     * @effects coupon_target_grade_usage
     *
     * @param  CouponTargetType  $target  쿠폰 대상 종류(주문·상품)
     * @return void 반환값 없음
     */
    #[DataProvider('couponTargets')]
    public function test_target_grade_coupon_is_usable_only_by_that_grade(CouponTargetType $target): void
    {
        // 정액 상품쿠폰은 1개당 3,000 (수량 2 → 6,000)
        $full = $target === CouponTargetType::PRODUCT_AMOUNT ? 6000 : 3000;
        $gold = $this->scenarioMember();
        $basic = $this->scenarioMember($this->basicGrade);
        $forGold = fn ($user) => $this->scenarioCoupon($user, $target, 'fixed', 3000, ['target_grade_ids' => [$this->goldGrade->id]]);

        $ok = $this->calcWithOrderCoupon($gold->id, $forGold($gold)->id);
        $this->assertSame([], $this->couponErrors($ok));
        $this->assertSame($full, $this->couponDiscount($ok));

        $blocked = $this->calcWithOrderCoupon($basic->id, $forGold($basic)->id);
        $this->assertContains('invalid_target', $this->couponErrors($blocked));
        $this->assertSame(0, $this->couponDiscount($blocked));

        $open = $this->calcWithOrderCoupon($basic->id, $this->scenarioCoupon($basic, $target, 'fixed', 3000, ['target_grade_ids' => null])->id);
        $this->assertSame($full, $this->couponDiscount($open), '대상 등급 null = 모든 회원');
    }

    /**
     * 일반 쿠폰의 공통 조건(최소 수량·결제수단·이미 할인 중 제외)이 맞을 때만 쓸 수 있는지 확인한다.
     *
     * @scenario case=coupon_conditions_usage
     *
     * @effects coupon_conditions_usage
     *
     * @param  CouponTargetType  $target  쿠폰 대상 종류(주문·상품)
     * @return void 반환값 없음
     */
    #[DataProvider('couponTargets')]
    public function test_general_coupon_conditions_gate_usage(CouponTargetType $target): void
    {
        // 정액 상품쿠폰은 1개당 3,000 (수량 2 → 6,000)
        $full = $target === CouponTargetType::PRODUCT_AMOUNT ? 6000 : 3000;
        $member = $this->scenarioMember();
        $withConditions = fn (array $conditions) => $this->scenarioCoupon($member, $target, 'fixed', 3000, ['conditions' => $conditions])->id;

        $this->assertSame($full, $this->couponDiscount($this->calcWithOrderCoupon($member->id, $withConditions(['min_quantity' => 2]), 2)), '수량 2 = 최소 수량 충족');
        $short = $this->calcWithOrderCoupon($member->id, $withConditions(['min_quantity' => 3]), 2);
        $this->assertSame(0, $this->couponDiscount($short), '수량 2 < 최소 3');
        $this->assertNotSame([], $this->couponErrors($short));

        $this->assertSame($full, $this->couponDiscount($this->calcWithOrderCoupon($member->id, $withConditions(['min_amount' => 40000]))), '40,000 = 최소 금액 충족');
        $this->assertSame(0, $this->couponDiscount($this->calcWithOrderCoupon($member->id, $withConditions(['min_amount' => 40001]))), '40,000 < 40,001');
    }

    /**
     * 쿠폰을 받지 못한 회원에게는 발급 행이 생기지 않는다(다운로드 거절이 부분 기록을 남기지 않는다).
     *
     * @scenario case=coupon_target_grade_download_no_partial_issue
     *
     * @effects coupon_target_grade_download_no_partial_issue
     *
     * @return void 반환값 없음
     */
    public function test_refused_download_leaves_no_issue_row(): void
    {
        $coupon = $this->scenarioCoupon(null, CouponTargetType::ORDER_AMOUNT, 'fixed', 3000, [
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_condition' => CouponIssueCondition::MANUAL,
            'target_grade_ids' => [$this->goldGrade->id],
        ])->coupon;
        $basic = $this->scenarioMember($this->basicGrade);

        try {
            app(UserCouponService::class)->downloadCoupon($basic->id, $coupon->id);
        } catch (CouponNotIssuableException) {
            // 기대한 거절
        }

        $this->assertSame(0, CouponIssue::query()->where('coupon_id', $coupon->id)->where('user_id', $basic->id)->count());
    }

    /**
     * 대상 등급이 정해진 다운로드 쿠폰은 그 등급 회원에게만 보인다 — 회원 받기 목록·쿠폰존·상품 상세·기획전 쿠폰 구역에서 다른 등급과 비회원에게 숨기고, [전부 받기]도 담지 않는다.
     *
     * @scenario case=coupon_target_grade_hidden_from_others
     *
     * @effects coupon_target_grade_hidden_from_others
     *
     * @return void 반환값 없음
     */
    public function test_target_grade_coupon_is_listed_only_for_that_grade(): void
    {
        $make = fn (?array $grades) => (int) $this->scenarioCoupon(null, CouponTargetType::PRODUCT_AMOUNT, 'fixed', 3000, [
            'issue_method' => CouponIssueMethod::DOWNLOAD, 'issue_condition' => CouponIssueCondition::MANUAL, 'target_grade_ids' => $grades,
        ])->coupon_id;
        $goldOnly = $make([$this->goldGrade->id]);
        $open = $make(null);
        $both = $make([$this->basicGrade->id, $this->goldGrade->id]);
        [$product] = $this->scenarioProduct(20000);
        $exhibition = ExhibitionFactory::new()->create();
        $section = ExhibitionSectionFactory::new()->coupons()->create(['exhibition_id' => $exhibition->id]);
        foreach ([$goldOnly, $open, $both] as $i => $id) {
            ExhibitionCoupon::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'coupon_id' => $id, 'sort_order' => $i]);
        }

        $service = app(UserCouponService::class);
        $ids = fn ($rows, string $key = 'id'): array => collect($rows)->pluck($key)->map(fn ($id) => (int) $id)->sort()->values()->all();
        $exhibitionIds = function (?User $viewer) use ($exhibition, $ids): array {
            $this->app['auth']->forgetGuards();
            if ($viewer !== null) {
                $this->actingAs($viewer, 'sanctum');
            }

            return $ids($this->getJson('/api/modules/sirsoft-ecommerce/exhibitions/'.$exhibition->slug)->assertOk()->json('data.sections.0.coupons'), 'coupon_id');
        };

        $viewers = [
            '골드' => [$this->scenarioMember(), [$goldOnly, $open, $both]],
            '일반' => [$this->scenarioMember($this->basicGrade), [$open, $both]],
            '비회원' => [null, [$open]],
        ];
        $this->grantPublicProductRead();
        foreach ($viewers as $name => [$viewer, $expected]) {
            $this->assertSame($expected, $ids($service->getPublicDownloadableCoupons(50, $viewer?->id)->items()), "{$name}: 쿠폰존");
            $this->assertSame($expected, $ids($service->getProductDownloadableCoupons($product->id, $viewer?->id), 'coupon_id'), "{$name}: 상품 상세");
            $this->assertSame($expected, $exhibitionIds($viewer), "{$name}: 기획전 쿠폰 구역");
            if ($viewer !== null) {
                $this->assertSame($expected, $ids($service->getDownloadableCoupons($viewer->id, 50)->items()), "{$name}: 회원 받기 목록");
                $service->bulkDownloadCoupons($viewer->id);
                $this->assertSame($expected, $ids(CouponIssue::query()->where('user_id', $viewer->id)->get(), 'coupon_id'), "{$name}: 전부 받기");
            }
        }
    }

    /**
     * 회원이 직접 받는(다운로드) 쿠폰도 대상 등급을 정해 저장되고, 비우면 모든 회원이며, 없는 등급은 422 다.
     *
     * @scenario case=coupon_target_grade_saved_for_download_coupon
     *
     * @effects coupon_target_grade_saved_for_download_coupon
     *
     * @return void 반환값 없음
     */
    public function test_download_coupon_saves_target_grades(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.promotion-coupon.read', 'sirsoft-ecommerce.promotion-coupon.create', 'sirsoft-ecommerce.promotion-coupon.update']);
        $base = '/api/modules/sirsoft-ecommerce/admin/promotion-coupons';
        $payload = fn (array $grades): array => [
            'name' => ['ko' => '골드 전용', 'en' => 'Gold only'], 'description' => ['ko' => '설명', 'en' => 'Desc'],
            'target_type' => CouponTargetType::PRODUCT_AMOUNT->value, 'discount_type' => 'fixed', 'discount_value' => 1000, 'min_order_amount' => 0,
            'issue_method' => CouponIssueMethod::DOWNLOAD->value, 'issue_condition' => CouponIssueCondition::MANUAL->value, 'issue_status' => 'issuing',
            'per_user_limit' => 1, 'valid_type' => 'period', 'valid_from' => now()->format('Y-m-d'), 'valid_to' => now()->addMonth()->format('Y-m-d'),
            'is_combinable' => true, 'target_scope' => 'all', 'target_grade_ids' => $grades,
        ];

        $this->actingAs($admin)->postJson($base, $payload([$this->goldGrade->id]))->assertSuccessful();
        $coupon = Coupon::query()->latest('id')->firstOrFail();
        $this->assertSame([$this->goldGrade->id], $coupon->target_grade_ids);

        $this->actingAs($admin)->putJson($base.'/'.$coupon->id, $payload([]))->assertSuccessful();
        $this->assertNull($coupon->fresh()->target_grade_ids, '비우면 모든 회원');

        $this->actingAs($admin)->postJson($base, $payload([999999]))->assertStatus(422)->assertJsonValidationErrors(['target_grade_ids.0']);
    }

    /**
     * 회원·비회원 역할에 공개 상품 조회 권한을 준다.
     *
     * @return void 반환값 없음
     */
    private function grantPublicProductRead(): void
    {
        $permission = Permission::firstOrCreate(['identifier' => 'sirsoft-ecommerce.user-products.read'], ['name' => ['ko' => '상품 조회'], 'type' => PermissionType::User]);
        foreach (['user', 'guest'] as $identifier) {
            $role = Role::firstOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier], 'is_active' => true]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
            if ($identifier === 'user') {
                User::query()->get()->each(fn (User $user) => $user->roles()->syncWithoutDetaching([$role->id]));
            }
        }
        PermissionMiddleware::clearGuestRoleCache();
    }
}
