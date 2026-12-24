<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\CouponDiscountType;
use Modules\Sirsoft\Ecommerce\Enums\CouponIssueRecordStatus;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderCancellationException;
use Modules\Sirsoft\Ecommerce\Listeners\CouponRestoreListener;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * CouponRestoreListener 단위 테스트
 *
 * 주문 취소 시 쿠폰 복원 리스너의 동작을 검증합니다.
 */
class CouponRestoreListenerTest extends ModuleTestCase
{
    protected CouponRestoreListener $listener;

    /**
     * 시험에 쓸 서비스를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->listener = app(CouponRestoreListener::class);
    }

    /**
     * 테스트용 쿠폰과 발급 레코드를 생성합니다.
     *
     * @param  array  $issueOverrides  발급 레코드 오버라이드
     * @return CouponIssue 발급 쿠폰
     */
    protected function createCouponIssue(array $issueOverrides = []): CouponIssue
    {
        $coupon = Coupon::create([
            'name' => ['ko' => '테스트 쿠폰', 'en' => 'Test Coupon'],
            'description' => ['ko' => '테스트용', 'en' => 'Test'],
            'target_type' => CouponTargetType::PRODUCT_AMOUNT,
            'discount_type' => CouponDiscountType::FIXED,
            'discount_value' => 5000,
            'min_order_amount' => 0,
            'target_scope' => CouponTargetScope::ALL,
            'is_combinable' => true,
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDays(30),
        ]);

        $user = User::factory()->create();

        return CouponIssue::create(array_merge([
            'coupon_id' => $coupon->id,
            'user_id' => $user->id,
            'coupon_code' => 'TEST'.uniqid(),
            'status' => CouponIssueRecordStatus::USED,
            'issued_at' => now(),
            'expired_at' => now()->addDays(30),
            'used_at' => now()->subHour(),
        ], $issueOverrides));
    }

    /**
     * 테스트용 주문을 생성합니다.
     *
     * @param  array  $couponIssueIds  적용된 쿠폰 발급 ID 목록
     * @return Order 주문
     */
    protected function createOrderWithCoupons(array $couponIssueIds): Order
    {
        $user = User::factory()->create();

        // promotions_applied_snapshot 구성 — 실데이터 키 형식 (coupon_issue_ids 평탄 +
        // product_promotions.coupons). 종전 테스트는 실제로 존재하지 않는
        // product_coupons/shipping_coupons/order_coupons 키를 써서 false-green 이었다.
        $productCoupons = [];
        foreach ($couponIssueIds as $issueId) {
            $productCoupons[] = [
                'coupon_id' => 1,
                'coupon_issue_id' => $issueId,
                'name' => '테스트 쿠폰',
                'target_type' => 'product_amount',
                'discount_type' => 'fixed',
                'discount_value' => 5000,
                'total_discount' => 5000,
            ];
        }

        return Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-TEST-'.uniqid(),
            'order_status' => OrderStatusEnum::CANCELLED,
            'currency' => 'KRW',
            'item_count' => 1,
            'ordered_at' => now(),
            'subtotal_amount' => 50000,
            'total_amount' => 45000,
            'total_paid_amount' => 45000,
            'promotions_applied_snapshot' => [
                'coupon_issue_ids' => array_values($couponIssueIds),
                'item_coupons' => [],
                'discount_code' => null,
                'product_promotions' => ['coupons' => $productCoupons],
                'order_promotions' => ['coupons' => []],
            ],
        ]);
    }

    /**
     * 취소 시 사용된 쿠폰이 available 상태로 복원됩니다.
     *
     * @scenario case=restore_basics
     *
     * @effects restores_used_coupon_to_available
     *
     * @return void 반환값 없음
     */
    public function test_restores_used_coupon_to_available(): void
    {
        $couponIssue = $this->createCouponIssue();
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        $this->assertEquals(CouponIssueRecordStatus::USED, $couponIssue->status);

        // When
        $this->listener->restoreCoupons($order);

        // Then
        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue->status);
        $this->assertNull($couponIssue->used_at);
    }

    /**
     * 만료된 쿠폰은 available 대신 expired 상태로 변경됩니다.
     *
     * @scenario case=restore_basics
     *
     * @effects expired_coupon_becomes_expired_not_available
     *
     * @return void 반환값 없음
     */
    public function test_expired_coupon_becomes_expired_not_available(): void
    {
        $couponIssue = $this->createCouponIssue([
            'expired_at' => now()->subDays(1), // 어제 만료
        ]);
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        // When
        $this->listener->restoreCoupons($order);

        // Then
        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::EXPIRED, $couponIssue->status);
        $this->assertNull($couponIssue->used_at);
    }

    /**
     * 이미 available 상태인 쿠폰은 변경되지 않습니다.
     *
     * @scenario case=restore_basics
     *
     * @effects already_available_coupon_is_not_modified
     *
     * @return void 반환값 없음
     */
    public function test_already_available_coupon_is_not_modified(): void
    {
        $couponIssue = $this->createCouponIssue([
            'status' => CouponIssueRecordStatus::AVAILABLE,
            'used_at' => null,
        ]);
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        // When
        $this->listener->restoreCoupons($order);

        // Then: 상태 변경 없음
        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue->status);
    }

    /**
     * 프로모션 스냅샷이 없는 주문은 에러 없이 건너뜁니다.
     *
     * @scenario case=restore_basics
     *
     * @effects order_without_promotions_snapshot_is_skipped
     *
     * @return void 반환값 없음
     */
    public function test_order_without_promotions_snapshot_is_skipped(): void
    {
        $user = User::factory()->create();
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'ORD-TEST-'.uniqid(),
            'order_status' => OrderStatusEnum::CANCELLED,
            'currency' => 'KRW',
            'item_count' => 1,
            'ordered_at' => now(),
            'subtotal_amount' => 50000,
            'total_amount' => 50000,
            'total_paid_amount' => 50000,
            'promotions_applied_snapshot' => null,
        ]);

        // When: 예외 없이 실행됨
        $this->listener->restoreCoupons($order);

        // Then: 아무 에러 없이 완료
        $this->assertTrue(true);
    }

    /**
     * 여러 쿠폰이 동시에 복원됩니다.
     *
     * @scenario case=restore_basics
     *
     * @effects restores_multiple_coupons
     *
     * @return void 반환값 없음
     */
    public function test_restores_multiple_coupons(): void
    {
        $couponIssue1 = $this->createCouponIssue();
        $couponIssue2 = $this->createCouponIssue();
        $order = $this->createOrderWithCoupons([$couponIssue1->id, $couponIssue2->id]);

        // When
        $this->listener->restoreCoupons($order);

        // Then
        $couponIssue1->refresh();
        $couponIssue2->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue1->status);
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue2->status);
    }

    /**
     * getSubscribedHooks가 올바른 훅과 메서드를 반환합니다.
     *
     * @scenario case=restore_basics
     *
     * @effects subscribes_to_after_cancel_hook
     *
     * @return void 반환값 없음
     */
    public function test_subscribes_to_after_cancel_hook(): void
    {
        $hooks = CouponRestoreListener::getSubscribedHooks();

        $this->assertArrayHasKey('sirsoft-ecommerce.order.after_cancel', $hooks);
        $this->assertEquals('restoreCoupons', $hooks['sirsoft-ecommerce.order.after_cancel']['method']);
        $this->assertEquals(10, $hooks['sirsoft-ecommerce.order.after_cancel']['priority']);

        // 부분취소 명시 복원 훅
        $this->assertArrayHasKey('sirsoft-ecommerce.coupon.restore', $hooks);
        $this->assertEquals('restoreCouponsByIds', $hooks['sirsoft-ecommerce.coupon.restore']['method']);
    }

    /**
     * 부분취소(coupon.restore 훅): 전달된 ID 만 used→available 복원한다.
     *
     * @scenario case=restore_basics
     *
     * @effects restore_coupons_by_ids_restores_only_passed_ids
     *
     * @return void 반환값 없음
     */
    public function test_restore_coupons_by_ids_restores_only_passed_ids(): void
    {
        $dropped = $this->createCouponIssue();           // 탈락 → 복원 대상
        $kept = $this->createCouponIssue();              // 유지 → 복원 안 됨 (USED 유지)
        $order = $this->createOrderWithCoupons([$dropped->id, $kept->id]);

        // When: 탈락 쿠폰 ID 만 전달
        $this->listener->restoreCouponsByIds($order, [$dropped->id]);

        // Then
        $dropped->refresh();
        $kept->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $dropped->status);
        $this->assertEquals(CouponIssueRecordStatus::USED, $kept->status, '유지 쿠폰은 USED 유지');
    }

    /**
     * after_cancel 경로가 신형식 스냅샷(coupon_issue_ids 평탄)에서 복원한다.
     *
     * 종전 listener 는 product_coupons/order_coupons 키만 봐 0/66 매칭 → 복원 미발동이었다.
     *
     * @scenario case=restore_basics
     *
     * @effects restores_from_real_snapshot_coupon_issue_ids
     *
     * @return void 반환값 없음
     */
    public function test_restores_from_real_snapshot_coupon_issue_ids(): void
    {
        $couponIssue = $this->createCouponIssue();
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        // coupon_issue_ids 평탄 키가 채워졌는지 확인 (실데이터 형식)
        $this->assertNotEmpty($order->promotions_applied_snapshot['coupon_issue_ids']);

        $this->listener->restoreCoupons($order);

        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue->status);
    }

    /**
     * 복원은 조건부 갱신으로 수행되어 이미 복원된 건을 다시 건드리지 않아야 합니다.
     *
     * 무락 조회 후 무조건 갱신하면 두 취소 요청이 같은 USED 를 읽어 각자 복원을 수행하고,
     * 그 사이에 재사용된 쿠폰을 되돌려 놓을 수 있다. 복원 자체는 멱등이 정상이므로
     * 예외는 던지지 않고 조용히 skip 한다 (KVE-2026-1886 동종).
     *
     * @scenario case=restore_basics
     *
     * @effects restore_is_idempotent_and_does_not_touch_already_restored
     *
     * @return void 반환값 없음
     */
    public function test_restore_is_idempotent_and_does_not_touch_already_restored(): void
    {
        $couponIssue = $this->createCouponIssue();
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        $this->listener->restoreCoupons($order);
        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue->status);

        $firstUpdatedAt = $couponIssue->updated_at;

        // 재발화 — 이미 AVAILABLE 이므로 아무 갱신도 일어나면 안 된다
        $this->listener->restoreCoupons($order);

        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::AVAILABLE, $couponIssue->status);
        $this->assertEquals(
            $firstUpdatedAt->toIso8601String(),
            $couponIssue->updated_at->toIso8601String(),
            '이미 복원된 쿠폰은 다시 갱신되지 않아야 합니다.'
        );
    }

    /**
     * 복원 도중 쿠폰이 다시 사용되면(USED 아님) 그 건은 건드리지 않아야 합니다.
     *
     * @scenario case=restore_basics
     *
     * @effects restore_skips_coupon_that_is_no_longer_used
     *
     * @return void 반환값 없음
     */
    public function test_restore_skips_coupon_that_is_no_longer_used(): void
    {
        $couponIssue = $this->createCouponIssue(['status' => CouponIssueRecordStatus::CANCELLED]);
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        $this->listener->restoreCoupons($order);

        $couponIssue->refresh();
        $this->assertEquals(
            CouponIssueRecordStatus::CANCELLED,
            $couponIssue->status,
            'USED 가 아닌 쿠폰은 복원 대상이 아닙니다.'
        );
    }

    /**
     * 스냅샷을 읽은 뒤 다른 요청이 상태를 바꿨다면 복원 쓰기가 거부되어야 합니다.
     *
     * 조회와 갱신 사이의 창을 재현한다 — 리스너가 USED 스냅샷을 손에 든 사이 DB 행은
     * 이미 EXPIRED 로 바뀐 상황. 무조건 갱신이면 만료된 쿠폰이 다시 사용 가능 상태로
     * 되살아난다 (KVE-2026-1886 동종의 lost update).
     *
     * @scenario case=restore_basics
     *
     * @effects stale_snapshot_does_not_overwrite_concurrently_changed_row
     *
     * @return void 반환값 없음
     */
    public function test_stale_snapshot_does_not_overwrite_concurrently_changed_row(): void
    {
        $couponIssue = $this->createCouponIssue();
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        // 리스너가 손에 쥔 스냅샷 (USED, 미만료)
        $staleSnapshot = $couponIssue->replicate(); // @phpstan-ignore-line
        $staleSnapshot->id = $couponIssue->id;
        $staleSnapshot->status = CouponIssueRecordStatus::USED;
        $staleSnapshot->expired_at = now()->addDays(30);

        // 그 사이 다른 요청이 행을 EXPIRED 로 바꿨다
        $real = app(CouponIssueRepositoryInterface::class);
        $real->update($couponIssue->id, [
            'status' => CouponIssueRecordStatus::EXPIRED,
            'used_at' => null,
        ]);

        // findById 만 낡은 스냅샷을 돌려주고, 쓰기는 실제 저장소로 위임한다
        $stale = $this->createMock(CouponIssueRepositoryInterface::class);
        $stale->method('findById')->willReturn($staleSnapshot);
        $stale->method('update')->willReturnCallback(
            fn (int $id, array $data) => $real->update($id, $data)
        );
        $stale->method('updateIfUsedByOrder')->willReturnCallback(
            fn (int $id, int $orderId, array $data) => $real->updateIfUsedByOrder($id, $orderId, $data)
        );
        $this->app->instance(CouponIssueRepositoryInterface::class, $stale);

        app(CouponRestoreListener::class)->restoreCoupons($order);

        $couponIssue->refresh();
        $this->assertEquals(
            CouponIssueRecordStatus::EXPIRED,
            $couponIssue->status,
            '낡은 스냅샷으로 이미 바뀐 행을 덮어써서는 안 됩니다.'
        );
    }

    /**
     * 만료된 쿠폰의 상태 변경도 조건부 갱신이어야 합니다.
     *
     * @scenario case=restore_basics
     *
     * @effects expired_restore_is_conditional
     *
     * @return void 반환값 없음
     */
    public function test_expired_restore_is_conditional(): void
    {
        $couponIssue = $this->createCouponIssue(['expired_at' => now()->subDay()]);
        $order = $this->createOrderWithCoupons([$couponIssue->id]);

        $this->listener->restoreCoupons($order);
        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::EXPIRED, $couponIssue->status);

        $firstUpdatedAt = $couponIssue->updated_at;

        $this->listener->restoreCoupons($order);

        $couponIssue->refresh();
        $this->assertEquals(CouponIssueRecordStatus::EXPIRED, $couponIssue->status);
        $this->assertEquals(
            $firstUpdatedAt->toIso8601String(),
            $couponIssue->updated_at->toIso8601String(),
            '이미 만료 처리된 쿠폰은 다시 갱신되지 않아야 합니다.'
        );
    }

    /**
     * 쿠폰 종류별 복원 결과.
     *
     * @return array<string, array{0: array<string, mixed>, 1: CouponIssueRecordStatus}> 이름 → [발급 속성, 복원 뒤 상태]
     */
    public static function restoreBranches(): array
    {
        return [
            '복원' => [[], CouponIssueRecordStatus::AVAILABLE],
            '만료' => [['expired_at' => '2020-01-01 00:00:00'], CouponIssueRecordStatus::EXPIRED],
            '자동 적용' => [['issue_source' => 'auto_apply'], CouponIssueRecordStatus::CANCELLED],
        ];
    }

    /**
     * 다른 주문이 다시 쓴 쿠폰은 먼저 취소한 주문을 또 처리해도 풀리지 않고, 이 주문의 쿠폰과 주문 번호가 없는
     * 옛 쿠폰은 종전대로 처리한다.
     *
     * @scenario case=coupon_reused_by_another_order_stays_used
     *
     * @effects coupon_reused_by_another_order_stays_used, coupon_held_by_this_order_is_restored
     *
     * @param  array<string, mixed>  $attributes  발급 속성
     * @param  CouponIssueRecordStatus  $restored  복원 뒤 상태
     * @return void 반환값 없음
     */
    #[DataProvider('restoreBranches')]
    public function test_only_coupons_held_by_the_order_are_restored(array $attributes, CouponIssueRecordStatus $restored): void
    {
        $issues = ['other' => $this->createCouponIssue($attributes), 'own' => $this->createCouponIssue($attributes), 'unknown' => $this->createCouponIssue($attributes)];
        $order = $this->createOrderWithCoupons(array_map(fn (CouponIssue $issue) => $issue->id, $issues));
        $otherOrder = $this->createOrderWithCoupons([$issues['other']->id]);
        $issues['other']->update(['order_id' => $otherOrder->id]);
        $issues['own']->update(['order_id' => $order->id]);

        $this->listener->restoreCoupons($order);

        $this->assertSame(CouponIssueRecordStatus::USED, $issues['other']->refresh()->status, '다른 주문이 쓰고 있는 쿠폰');
        $this->assertNotNull($issues['other']->used_at);
        $this->assertSame($restored, $issues['own']->refresh()->status, '이 주문의 쿠폰');
        $this->assertSame($order->id, (int) $issues['own']->order_id, '복원해도 마지막 사용 주문 번호는 남는다');
        $this->assertSame($restored, $issues['unknown']->refresh()->status, '주문 번호가 없는 옛 쿠폰');
    }

    /**
     * 조회와 갱신 사이에 다른 주문이 쿠폰을 다시 써도 그 사용을 덮지 않는다.
     *
     * @scenario case=coupon_reused_by_another_order_stays_used
     *
     * @effects coupon_reused_by_another_order_stays_used
     *
     * @return void 반환값 없음
     */
    public function test_coupon_reused_between_read_and_write_is_not_restored(): void
    {
        $couponIssue = $this->createCouponIssue();
        $order = $this->createOrderWithCoupons([$couponIssue->id]);
        $otherOrder = $this->createOrderWithCoupons([$couponIssue->id]);
        $couponIssue->update(['order_id' => $order->id]);
        $snapshot = $couponIssue->fresh();

        $real = app(CouponIssueRepositoryInterface::class);
        $stale = $this->createMock(CouponIssueRepositoryInterface::class);
        $stale->method('findById')->willReturnCallback(function () use ($couponIssue, $otherOrder, $snapshot) {
            $couponIssue->update(['order_id' => $otherOrder->id]);

            return $snapshot;
        });
        $stale->method('updateIfUsedByOrder')->willReturnCallback(
            fn (int $id, int $orderId, array $data) => $real->updateIfUsedByOrder($id, $orderId, $data)
        );
        $this->app->instance(CouponIssueRepositoryInterface::class, $stale);

        app(CouponRestoreListener::class)->restoreCoupons($order);

        $this->assertSame(CouponIssueRecordStatus::USED, $couponIssue->refresh()->status);
        $this->assertSame($otherOrder->id, (int) $couponIssue->order_id);
    }

    /**
     * 두 연결 — 먼저 주문을 취소하는 사이 다른 주문이 같은 쿠폰을 쓰고 있으면, 취소는 기다렸다가 그 사용을 풀지 않는다.
     *
     * 두 번째 연결이 봐야 하므로 준비물은 별도 연결로 커밋하고 끝에서 지운다.
     *
     * @scenario case=coupon_reused_by_another_order_stays_used
     *
     * @effects concurrent_restore_waits_and_keeps_the_new_use
     *
     * @return void 반환값 없음
     */
    public function test_concurrent_restore_waits_for_the_other_order_and_keeps_its_use(): void
    {
        $default = DB::getDefaultConnection();
        $base = config('database.connections.'.$default);
        config(['database.connections.race_a' => $base, 'database.connections.race_b' => $base]);
        [$a, $b] = [DB::connection('race_a'), DB::connection('race_b')];
        $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $made = null;

        try {
            DB::setDefaultConnection('race_a');
            $made = Model::withoutEvents(function () {
                $issue = $this->createCouponIssue();
                $first = $this->createOrderWithCoupons([$issue->id]);
                $second = $this->createOrderWithCoupons([$issue->id]);
                $issue->update(['order_id' => $first->id]);

                return [$issue, $first, $second];
            });
            [$issue, $first, $second] = $made;

            // 연결 1 — 두 번째 주문이 쿠폰을 쓰는 중(아직 커밋하지 않음)
            $a->beginTransaction();
            $a->table('ecommerce_promotion_coupon_issues')->where('id', $issue->id)->update(['order_id' => $second->id]);

            // 연결 2 — 첫 주문의 복원. 커밋 전 값으로는 자기 쿠폰으로 보이지만 갱신에서 기다린다
            DB::setDefaultConnection('race_b');
            try {
                app(CouponRestoreListener::class)->restoreCoupons(Order::query()->findOrFail($first->id));
                $this->fail('다른 주문이 쓰는 중인 쿠폰을 기다리지 않고 풀었다');
            } catch (OrderCancellationException) {
                $this->assertSame($first->id, (int) $b->table('ecommerce_promotion_coupon_issues')->where('id', $issue->id)->value('order_id'), '기다리는 동안 보이는 값은 커밋 전 값');
            }

            $a->commit();
            app(CouponRestoreListener::class)->restoreCoupons(Order::query()->findOrFail($first->id));
            $row = $b->table('ecommerce_promotion_coupon_issues')->find($issue->id);
            $this->assertSame([CouponIssueRecordStatus::USED->value, $second->id], [$row->status, (int) $row->order_id]);
        } finally {
            foreach ([$a, $b] as $connection) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }
            if ($made !== null) {
                [$issue, $first, $second] = $made;
                $a->table('ecommerce_promotion_coupon_issues')->where('id', $issue->id)->delete();
                $a->table('ecommerce_promotion_coupons')->where('id', $issue->coupon_id)->delete();
                $a->table('ecommerce_orders')->whereIn('id', [$first->id, $second->id])->delete();
                $a->table('users')->whereIn('id', [$issue->user_id, $first->user_id, $second->user_id])->delete();
            }
            DB::setDefaultConnection($default);
            DB::purge('race_a');
            DB::purge('race_b');
        }
    }
}
