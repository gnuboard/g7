<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\TimeSale;

use App\Enums\PermissionType;
use App\Helpers\TimezoneHelper;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleSubscription;
use Modules\Sirsoft\Ecommerce\Services\CheckoutDataService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Services\TimeSaleService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 타임세일 API·전환 처리.
 */
class TimeSaleTest extends ModuleTestCase
{
    private const ADMIN = '/api/modules/sirsoft-ecommerce/admin/time-sales';

    /**
     * 화면이 보내는 모양의 기간 값 — 사이트 시간대의 datetime-local(`Y-m-d\TH:i`).
     *
     * @param  CarbonInterface  $at  시각(UTC)
     * @return string 사이트 시간대 표기
     */
    protected function siteTime(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(TimezoneHelper::getSiteTimezone())->format('Y-m-d\TH:i');
    }

    /**
     * 세일 생성 페이로드.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return array<string, mixed> 페이로드
     */
    protected function payload(array $productIds, array $overrides = []): array
    {
        return array_merge([
            'name' => ['ko' => '주말 타임세일', 'en' => 'Weekend sale'],
            'starts_at' => $this->siteTime(now()->addHour()),
            'ends_at' => $this->siteTime(now()->addHours(5)),
            'is_visible' => true,
            'discount_type' => 'price',
            'exclusive' => true,
            'coupon_blocked' => false,
            'quota_mode' => 'none',
            'sold_out_action' => 'end_sale',
            'allow_guest' => true,
            'notify_enabled' => true,
            'products' => array_map(fn ($id) => ['product_id' => $id, 'sale_price' => 8000], $productIds),
        ], $overrides);
    }

    /**
     * 관리자 타임세일 생성·수정·목록·삭제가 동작하고, 같은 상품의 기간 겹침과 세일가 누락은 422 로 막히며, 한정 수량 세일 목록이 남은/전체 수량을 싣는지 확인한다.
     *
     * @scenario case=admin_crud_and_overlap_is_rejected
     *
     * @effects admin_crud_and_overlap_is_rejected
     *
     * @return void 반환값 없음
     */
    public function test_admin_crud_and_overlap_is_rejected(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read', 'sirsoft-ecommerce.time-sales.create', 'sirsoft-ecommerce.time-sales.update', 'sirsoft-ecommerce.time-sales.delete']);
        $product = ProductFactory::new()->create(['selling_price' => 10000]);

        $id = $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$product->id]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'upcoming')
            ->assertJsonPath('data.products.0.sale_price', '8000.00')
            ->json('data.id');

        // 같은 상품을 겹치는 기간에 또 넣으면 422
        $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$product->id]))->assertStatus(422);
        // 세일가 방식인데 세일가가 없으면 422
        $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$product->id], ['products' => [['product_id' => $product->id]]]))
            ->assertStatus(422)->assertJsonValidationErrors(['products.0.sale_price']);

        $this->actingAs($admin)->putJson(self::ADMIN.'/'.$id, $this->payload([$product->id], ['name' => ['ko' => '바뀐 이름']]))
            ->assertOk()->assertJsonPath('data.name.ko', '바뀐 이름');
        $this->actingAs($admin)->getJson(self::ADMIN.'?status=upcoming')->assertOk()->assertJsonPath('data.data.0.id', $id)
            ->assertJsonPath('data.data.0.quota_total', null)
            ->assertJsonPath('data.data.0.remaining_seconds', null)
            ->assertJsonPath('data.data.0.abilities.can_update', true);

        // 진행 중 세일은 끝날 때까지 남은 초를 싣는다 — 목록 상태 칸 「남은 시간」(V1)
        $ongoingProduct = ProductFactory::new()->create(['selling_price' => 10000]);
        $ongoingId = $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$ongoingProduct->id], [
            'starts_at' => $this->siteTime(now()->subHour()), 'ends_at' => $this->siteTime(now()->addHours(2)),
        ]))->assertCreated()->json('data.id');
        $ongoing = collect($this->actingAs($admin)->getJson(self::ADMIN.'?status=ongoing')->assertOk()->json('data.data'))->firstWhere('id', $ongoingId);
        $this->assertNotNull($ongoing);
        $this->assertGreaterThan(7000, $ongoing['remaining_seconds']);
        $this->assertLessThanOrEqual(7200, $ongoing['remaining_seconds']);

        // 한정 수량 세일 — 목록이 「남은/전체」(상품줄 한정 수량 합 − 활성 원장)를 싣는다
        $other = ProductFactory::new()->create(['selling_price' => 10000]);
        $limitedId = $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$other->id], [
            'quota_mode' => 'limited', 'starts_at' => $this->siteTime(now()->addDays(3)), 'ends_at' => $this->siteTime(now()->addDays(4)),
            'products' => [['product_id' => $other->id, 'sale_price' => 8000, 'quota' => 5]],
        ]))->assertCreated()->json('data.id');
        DiscountUsage::create(['kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $limitedId, 'product_id' => $other->id, 'order_id' => 0, 'quantity' => 2, 'amount' => 0, 'status' => 'active']);
        $row = collect($this->actingAs($admin)->getJson(self::ADMIN)->assertOk()->json('data.data'))->firstWhere('id', $limitedId);
        $this->assertSame(5, $row['quota_total']);
        $this->assertSame(3, $row['quota_remaining']);
        $this->actingAs($admin)->deleteJson(self::ADMIN.'/'.$id)->assertOk();
        $this->assertSoftDeleted('ecommerce_time_sales', ['id' => $id]);
    }

    /**
     * 관리자 목록이 알림 신청 인원을 싣고, 행의 노출 스위치·일괄 노출 켜기/끄기·일괄 삭제가 동작하며, 수정·삭제 권한이 없으면 403 인지 확인한다 (V1).
     *
     * @scenario case=admin_list_visibility_switch_and_bulk_actions
     *
     * @effects admin_list_visibility_switch_and_bulk_actions
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_visibility_switch_and_bulk_actions(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read', 'sirsoft-ecommerce.time-sales.update', 'sirsoft-ecommerce.time-sales.delete']);
        $make = fn (string $name, int $day) => TimeSale::create([
            'name' => ['ko' => $name], 'starts_at' => now()->addDays($day), 'ends_at' => now()->addDays($day + 1),
            'is_visible' => true, 'notify_enabled' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        $a = $make('가 세일', 1);
        $b = $make('나 세일', 3);
        foreach (User::factory()->count(2)->create() as $user) {
            TimeSaleSubscription::create(['time_sale_id' => $a->id, 'user_id' => $user->id, 'created_at' => now()]);
        }

        $rows = collect($this->actingAs($admin)->getJson(self::ADMIN)->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame(2, $rows[$a->id]['subscriptions_count']);
        $this->assertSame(0, $rows[$b->id]['subscriptions_count']);

        // 행 스위치 — 한 건
        $this->actingAs($admin)->patchJson(self::ADMIN.'/'.$a->id.'/visibility', ['is_visible' => false])
            ->assertOk()->assertJsonPath('data.is_visible', false);
        $this->assertFalse((bool) $a->fresh()->is_visible);
        $this->actingAs($admin)->patchJson(self::ADMIN.'/'.$a->id.'/visibility', [])->assertStatus(422);

        // 일괄 노출 켜기
        $this->actingAs($admin)->patchJson(self::ADMIN.'/bulk-visibility', ['ids' => [$a->id, $b->id], 'is_visible' => true])
            ->assertOk()->assertJsonPath('data.count', 2);
        $this->assertTrue((bool) $a->fresh()->is_visible);
        // 일괄 노출 끄기
        $this->actingAs($admin)->patchJson(self::ADMIN.'/bulk-visibility', ['ids' => [$a->id, $b->id], 'is_visible' => false])->assertOk();
        $this->assertFalse((bool) $b->fresh()->is_visible);
        $this->actingAs($admin)->patchJson(self::ADMIN.'/bulk-visibility', ['ids' => [999999], 'is_visible' => true])
            ->assertStatus(422)->assertJsonValidationErrors(['ids.0']);

        // 권한 — 조회만 있으면 스위치·일괄 변경 모두 403
        $reader = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read']);
        $this->actingAs($reader)->patchJson(self::ADMIN.'/'.$a->id.'/visibility', ['is_visible' => true])->assertForbidden();
        $this->actingAs($reader)->patchJson(self::ADMIN.'/bulk-visibility', ['ids' => [$a->id], 'is_visible' => true])->assertForbidden();
        $this->actingAs($reader)->deleteJson(self::ADMIN.'/bulk', ['ids' => [$a->id]])->assertForbidden();

        // 일괄 삭제
        $this->actingAs($admin)->deleteJson(self::ADMIN.'/bulk', ['ids' => [$a->id, $b->id]])
            ->assertOk()->assertJsonPath('data.count', 2);
        $this->assertSoftDeleted('ecommerce_time_sales', ['id' => $a->id]);
        $this->assertSoftDeleted('ecommerce_time_sales', ['id' => $b->id]);
    }

    /**
     * 상품 고르기 창의 「다른 세일과 기간 겹침」 배지 근거 — 기간이 겹치는 다른 세일의 상품만(자기 자신·안 겹치는 세일 제외) 세일 이름과 함께 돌려주는지 확인한다 (V2).
     *
     * @scenario case=overlapping_products_for_picker_badge
     *
     * @effects overlapping_products_for_picker_badge
     *
     * @return void 반환값 없음
     */
    public function test_overlapping_products_for_picker_badge(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read']);
        [$p1, $p2, $p3] = ProductFactory::new()->count(3)->create(['selling_price' => 10000])->all();
        $mk = function (string $name, $from, $to, int $productId) {
            $sale = TimeSale::create([
                'name' => ['ko' => $name], 'starts_at' => $from, 'ends_at' => $to,
                'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
            ]);
            TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $productId, 'sale_price' => 8000]);

            return $sale;
        };
        $mine = $mk('내 세일', now()->addDays(2), now()->addDays(3), $p1->id);
        $mk('겹치는 세일', now()->addDays(2)->addHours(5), now()->addDays(4), $p2->id);
        $mk('안 겹치는 세일', now()->addDays(10), now()->addDays(11), $p3->id);

        $query = http_build_query([
            'starts_at' => $this->siteTime(now()->addDays(2)),
            'ends_at' => $this->siteTime(now()->addDays(3)),
            'except_id' => $mine->id,
        ]);
        $products = collect($this->actingAs($admin)->getJson(self::ADMIN.'/overlaps?'.$query)->assertOk()->json('data.products'))->keyBy('product_id');

        $this->assertSame(['겹치는 세일'], $products->pluck('time_sale_name')->values()->all());
        $this->assertTrue($products->has($p2->id));
        $this->assertFalse($products->has($p1->id), '자기 자신의 상품은 겹침이 아니다');
        $this->assertFalse($products->has($p3->id));

        $this->actingAs($admin)->getJson(self::ADMIN.'/overlaps')->assertStatus(422)->assertJsonValidationErrors(['starts_at', 'ends_at']);
    }

    /**
     * 생성 권한 없이 조회 권한만 있는 관리자가 타임세일을 만들면 403 을 받는지 확인한다.
     *
     * @scenario case=admin_without_permission_is_forbidden
     *
     * @effects admin_without_permission_is_forbidden
     *
     * @return void 반환값 없음
     */
    public function test_admin_without_permission_is_forbidden(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read']);
        $product = ProductFactory::new()->create();

        $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$product->id]))->assertForbidden();
    }

    /**
     * 시작 전환 처리가 세일을 한 번만 시작 처리하고 알림 신청자에게 한 번만 알린 뒤 처리·알림 시각을 남기는지 확인한다.
     *
     * @scenario case=transitions_notify_subscribers_once_and_mark_processed
     *
     * @effects transitions_notify_subscribers_once_and_mark_processed
     *
     * @return void 반환값 없음
     */
    public function test_transitions_notify_subscribers_once_and_mark_processed(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000]);
        $sale = TimeSale::create([
            'name' => ['ko' => '지금 세일'], 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'notify_enabled' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000]);
        $user = User::factory()->create();
        TimeSaleSubscription::create(['time_sale_id' => $sale->id, 'user_id' => $user->id, 'created_at' => now()]);

        $service = app(TimeSaleService::class);
        $first = $service->processTransitions();
        $second = $service->processTransitions();

        $this->assertSame(1, $first['started']);
        $this->assertSame(1, $first['notified']);
        $this->assertSame(0, $second['started']);
        $this->assertNotNull($sale->fresh()->started_processed_at);
        $this->assertNotNull(TimeSaleSubscription::first()->notified_at);
    }

    /**
     * 공개 예정 세일 목록·상세·상품 상세에 세일과 내 알림 신청 여부가 실리고, 알림 신청·취소가 동작하는지 확인한다.
     *
     * @scenario case=public_list_and_subscription
     *
     * @effects public_list_and_subscription
     *
     * @return void 반환값 없음
     */
    public function test_public_list_and_subscription(): void
    {
        $product = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $sale = TimeSale::create([
            'name' => ['ko' => '예정 세일'], 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2),
            'is_visible' => true, 'notify_enabled' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000]);
        foreach (['sirsoft-ecommerce.user-products.read', 'sirsoft-ecommerce.user-time-sale-subscriptions.manage'] as $identifier) {
            $permission = Permission::firstOrCreate(['identifier' => $identifier], ['name' => ['ko' => $identifier], 'type' => PermissionType::User]);
            foreach (['user', 'guest'] as $role) {
                Role::firstOrCreate(['identifier' => $role], ['name' => ['ko' => $role], 'is_active' => true])->permissions()->syncWithoutDetaching([$permission->id]);
            }
        }
        PermissionMiddleware::clearGuestRoleCache();
        $user = User::factory()->create();
        $user->roles()->syncWithoutDetaching([Role::where('identifier', 'user')->value('id')]);

        $this->getJson('/api/modules/sirsoft-ecommerce/time-sales?status=upcoming')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $sale->id)
            ->assertJsonPath('data.data.0.products.0.id', $product->id)
            ->assertJsonPath('data.data.0.subscribed', false);

        $this->actingAs($user)->postJson('/api/modules/sirsoft-ecommerce/user/time-sales/'.$sale->id.'/subscription')->assertOk();
        $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/time-sales/'.$sale->id)
            ->assertOk()->assertJsonPath('data.subscribed', true);
        // 상품 상세 — 곧 시작할 세일과 내 신청 여부
        $this->actingAs($user)->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id)
            ->assertOk()->assertJsonPath('data.upcoming_time_sale.id', $sale->id)->assertJsonPath('data.upcoming_time_sale.subscribed', true)
            ->assertJsonStructure(['data' => ['server_time']]);
        $this->actingAs($user)->deleteJson('/api/modules/sirsoft-ecommerce/user/time-sales/'.$sale->id.'/subscription')->assertOk();
        $this->assertSame(0, TimeSaleSubscription::count());
    }

    /**
     * 상품을 영구 삭제하면 세일 상품 연결을 DB CASCADE 에 맡기지 않고 먼저 지운다(세일 본체는 남는다).
     *
     * @scenario case=product_delete_removes_sale_links_explicitly
     *
     * @effects product_delete_removes_sale_links_explicitly
     *
     * @return void 반환값 없음
     */
    public function test_product_delete_removes_sale_links_explicitly(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000]);
        $sale = TimeSale::create([
            'name' => ['ko' => '삭제 세일'], 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2),
            'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000]);
        $table = (new TimeSaleProduct)->getTable();
        $deletes = [];
        DB::listen(function ($query) use (&$deletes, $table) {
            if (preg_match('/^delete from [`"]?[a-z0-9_]*'.preg_quote($table, '/').'[`"]?/i', $query->sql)) {
                $deletes[] = $query->sql;
            }
        });

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.products.delete']));
        $this->assertTrue(app(ProductService::class)->delete($product->fresh()));

        $this->assertNotEmpty($deletes, '세일 상품 연결을 명시적으로 지운다');
        $this->assertSame(0, TimeSaleProduct::query()->where('product_id', $product->id)->count());
        $this->assertNotNull(TimeSale::query()->find($sale->id), '세일 본체는 남는다');
    }

    /**
     * 화면이 사이트 시간대로 보낸 기간을 UTC 로 바꿔 저장하고, 수정 화면이 쓰는 표시 값(starts_at_display)이 보낸 값과 같은지 확인한다.
     * 바꾸지 않으면 저장할 때마다 사이트 시간대 차만큼 기간이 밀린다.
     *
     * @scenario case=admin_period_saved_in_site_timezone
     *
     * @effects admin_period_saved_in_site_timezone
     *
     * @return void 반환값 없음
     */
    public function test_admin_period_is_read_in_site_timezone(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.read', 'sirsoft-ecommerce.time-sales.create', 'sirsoft-ecommerce.time-sales.update']);
        $product = ProductFactory::new()->create(['selling_price' => 10000]);
        $tz = TimezoneHelper::getSiteTimezone();

        $res = $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([$product->id], ['starts_at' => '2030-01-10T10:00', 'ends_at' => '2030-01-11T10:00']))
            ->assertCreated()
            ->assertJsonPath('data.starts_at_display', '2030-01-10 10:00:00');
        $sale = TimeSale::query()->findOrFail($res->json('data.id'));
        $this->assertSame(Carbon::parse('2030-01-10 10:00', $tz)->utc()->toDateTimeString(), $sale->starts_at->copy()->utc()->toDateTimeString());

        // 표시 값을 그대로 되보내도(수정 화면 [저장]) 기간이 밀리지 않는다
        $this->actingAs($admin)->putJson(self::ADMIN.'/'.$sale->id, $this->payload([$product->id], ['starts_at' => '2030-01-10T10:00', 'ends_at' => '2030-01-11T10:00']))
            ->assertOk()
            ->assertJsonPath('data.starts_at_display', '2030-01-10 10:00:00');
    }

    /**
     * 「원래 가격으로 판매」 세일의 한정 수량이 소진되면 그 상품이 세일가 후보에서 빠져 원래 가격으로 계산되고,
     * 주문 생성 원장 재확인(quota 422)에 걸리지 않는지 확인한다(S14, C-01).
     *
     * @scenario case=regular_price_sold_out_falls_back_to_original_price
     *
     * @effects regular_price_sold_out_falls_back_to_original_price
     *
     * @return void 반환값 없음
     */
    public function test_regular_price_sold_out_falls_back_to_original_price(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $option = ProductOptionFactory::new()->forProduct($product)
            ->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        $sale = TimeSale::create([
            'name' => ['ko' => '원가 전환 세일'], 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'limited', 'sold_out_action' => 'regular_price',
            'allow_guest' => true, 'exclusive' => false,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000, 'quota' => 2]);
        DiscountUsage::create(['kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $product->id, 'order_id' => 0, 'quantity' => 2, 'amount' => 0, 'status' => 'active']);

        $result = app(OrderCalculationService::class)->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $product->id, productOptionId: $option->id, quantity: 1)],
        ));

        $this->assertSame(0, $result->items[0]->timesaleDiscountAmount, '소진 뒤에는 세일가가 붙지 않는다');
        $this->assertSame(10000, $result->summary->paymentAmount, '원래 가격으로 주문할 수 있다');
    }

    /**
     * 한정 수량 타임세일의 남은 수량(세일 수량 − 원장 활성 사용량)이 상품 상세 `time_sale_quota` 와 주문서 줄
     * `time_sale_remaining` 에 실리고(4-F S14·A-07), 다 팔리면 상세에 `sold_out` 이, 주문서 줄은 세일이 빠져 null 이 된다(V9).
     *
     * @scenario case=quota_remaining_on_detail_and_checkout
     *
     * @effects quota_remaining_on_detail_and_checkout
     *
     * @return void 반환값 없음
     */
    public function test_quota_remaining_on_detail_and_checkout(): void
    {
        $product = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $option = ProductOptionFactory::new()->forProduct($product)
            ->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
        $sale = TimeSale::create([
            'name' => ['ko' => '한정 세일'], 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'limited', 'sold_out_action' => 'end_sale',
            'allow_guest' => true, 'exclusive' => false,
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000, 'quota' => 5]);
        $usage = fn (int $qty) => DiscountUsage::create(['kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $product->id, 'order_id' => 0, 'quantity' => $qty, 'amount' => 0, 'status' => 'active']);
        $usage(2);
        $permission = Permission::firstOrCreate(['identifier' => 'sirsoft-ecommerce.user-products.read'], ['name' => ['ko' => 'read'], 'type' => PermissionType::User]);
        Role::firstOrCreate(['identifier' => 'guest'], ['name' => ['ko' => 'guest'], 'is_active' => true])->permissions()->syncWithoutDetaching([$permission->id]);
        PermissionMiddleware::clearGuestRoleCache();

        $service = app(CheckoutDataService::class);
        $checkoutLine = function () use ($service, $product, $option): array {
            $calc = app(OrderCalculationService::class)->calculate(new CalculationInput(
                items: [new CalculationItem(productId: $product->id, productOptionId: $option->id, quantity: 1)],
            ))->toArray();
            $items = [['product_id' => $product->id, 'product_option_id' => $option->id, 'quantity' => 1]];

            return (fn () => $this->withTimeSaleRemaining($items, $calc['items']))->call($service)[0];
        };

        $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id)->assertOk()
            ->assertJsonPath('data.time_sale_quota.remaining', 3)
            ->assertJsonPath('data.time_sale_quota.sold_out', false);
        $this->assertSame(3, $checkoutLine()['time_sale_remaining'], '주문서 「남은 수량 3」');

        $usage(3);
        $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$product->id)->assertOk()
            ->assertJsonPath('data.time_sale_quota.remaining', 0)
            ->assertJsonPath('data.time_sale_quota.sold_out', true);
        $this->assertNull($checkoutLine()['time_sale_remaining'], '다 팔리면 세일이 빠져 남은 수량을 싣지 않는다');
    }

    /**
     * 한정 수량이 다 팔린 상품의 공개 타임세일 목록 노출이 소진 동작으로 갈린다(PO 결정, 부채 I).
     *
     * 「목록에서 숨김」(`end_sale`)은 그 상품을 세일 목록·상세의 상품 카드에서 뺀다. 「정가로 판매」(`regular_price`)는
     * 목록에 두고 원래 가격으로 견적한다. 둘 다 세일가는 더 붙지 않는다. 안 팔린 상품은 두 동작 모두 그대로 보인다.
     *
     * @scenario case=sold_out_action_hides_or_keeps_product_in_public_list
     *
     * @effects sold_out_action_hides_or_keeps_product_in_public_list
     *
     * @return void 반환값 없음
     */
    public function test_sold_out_action_hides_or_keeps_product_in_public_list(): void
    {
        $permission = Permission::firstOrCreate(['identifier' => 'sirsoft-ecommerce.user-products.read'], ['name' => ['ko' => 'read'], 'type' => PermissionType::User]);
        Role::firstOrCreate(['identifier' => 'guest'], ['name' => ['ko' => 'guest'], 'is_active' => true])->permissions()->syncWithoutDetaching([$permission->id]);
        PermissionMiddleware::clearGuestRoleCache();

        $make = function (string $action) {
            $soldOut = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
            $left = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
            $sale = TimeSale::create([
                'name' => ['ko' => $action], 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
                'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'limited', 'sold_out_action' => $action,
                'allow_guest' => true, 'exclusive' => false,
            ]);
            foreach ([$soldOut, $left] as $product) {
                TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000, 'quota' => 2]);
            }
            DiscountUsage::create(['kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $soldOut->id, 'order_id' => 0, 'quantity' => 2, 'amount' => 0, 'status' => 'active']);

            return [$sale, $soldOut, $left];
        };
        [$hideSale, $hidden, $hideLeft] = $make('end_sale');
        [$keepSale, $kept, $keepLeft] = $make('regular_price');

        $list = collect($this->getJson('/api/modules/sirsoft-ecommerce/time-sales?status=ongoing')->assertOk()->json('data.data'))->keyBy('id');
        $ids = fn (int $saleId): array => array_column($list[$saleId]['products'], 'id');

        $this->assertSame([$hideLeft->id], $ids($hideSale->id), '「목록에서 숨김」은 다 팔린 상품을 목록에서 뺀다');
        $this->assertEqualsCanonicalizing([$kept->id, $keepLeft->id], $ids($keepSale->id), '「정가로 판매」는 다 팔린 상품을 목록에 둔다');
        $this->assertSame([$hideLeft->id], array_column(
            $this->getJson('/api/modules/sirsoft-ecommerce/time-sales/'.$hideSale->id)->assertOk()->json('data.products'), 'id'
        ), '상세의 상품 카드도 같다');
        $this->assertSame(0, app(OrderCalculationService::class)->calculate(new CalculationInput(
            items: [new CalculationItem(productId: $kept->id, productOptionId: ProductOptionFactory::new()->forProduct($kept)->create(['price_adjustment' => 0, 'stock_quantity' => 10, 'is_default' => true])->id, quantity: 1)],
        ))->items[0]->timesaleDiscountAmount, '「정가로 판매」는 세일가 없이 원래 가격');
    }

    /**
     * 최대 할인액에 0 을 넣으면 빈칸(무제한)으로 저장하고, 0 보다 큰 값은 그대로 두는지 확인한다.
     *
     * @scenario case=zero_max_discount_is_saved_as_unlimited
     *
     * @effects zero_max_discount_is_saved_as_unlimited
     *
     * @return void 반환값 없음
     */
    public function test_zero_max_discount_is_saved_as_unlimited(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.time-sales.create', 'sirsoft-ecommerce.time-sales.read']);
        $grade = MemberGrade::create(['name' => ['ko' => '골드', 'en' => 'Gold'], 'rank' => 9]);
        $products = [ProductFactory::new()->create(), ProductFactory::new()->create()];

        $id = $this->actingAs($admin)->postJson(self::ADMIN, $this->payload([], [
            'discount_type' => 'fixed',
            'grade_rates' => [['grade_id' => $grade->id, 'discount_type' => 'rate', 'rate' => 5, 'max_discount_amount' => 0]],
            'products' => [
                ['product_id' => $products[0]->id, 'discount_amount' => 1000, 'max_discount_amount' => '0'],
                ['product_id' => $products[1]->id, 'discount_amount' => 1000, 'max_discount_amount' => 2500],
            ],
        ]))->assertCreated()->json('data.id');

        $sale = TimeSale::with('products')->findOrFail($id);
        $caps = $sale->products->pluck('max_discount_amount', 'product_id');
        $this->assertNull($caps[$products[0]->id]);
        $this->assertSame(2500.0, (float) $caps[$products[1]->id]);
        $this->assertNull($sale->grade_rates[0]['max_discount_amount'] ?? null);
    }

    /**
     * 「목록에서 숨김」 세일의 상품이 모두 팔리면 진행 중 목록에서 세일 묶음째 빠지고, 남은 상품이 있으면 그대로 보인다.
     *
     * @scenario case=sold_out_hidden_sale_leaves_no_empty_group
     *
     * @effects sold_out_hidden_sale_leaves_no_empty_group
     *
     * @return void 반환값 없음
     */
    public function test_sold_out_hidden_sale_leaves_no_empty_group(): void
    {
        $products = [ProductFactory::new()->create(['selling_price' => 10000]), ProductFactory::new()->create(['selling_price' => 10000])];
        $sale = TimeSale::create([
            'name' => ['ko' => '한정 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'discount_type' => 'price',
            'is_visible' => true, 'notify_enabled' => false, 'quota_mode' => 'limited', 'sold_out_action' => 'end_sale', 'allow_guest' => true,
        ]);
        foreach ($products as $product) {
            TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000, 'quota' => 1]);
        }
        $sellOut = fn (int $productId) => DiscountUsage::create([
            'kind' => 'timesale_quota', 'rule_type' => 'timesale', 'rule_id' => $sale->id, 'product_id' => $productId,
            'order_id' => 0, 'quantity' => 1, 'amount' => 0, 'status' => 'active',
        ]);
        $listed = fn () => collect($this->getJson('/api/modules/sirsoft-ecommerce/time-sales?status=ongoing')->assertOk()->json('data.data'))->firstWhere('id', $sale->id);

        $sellOut($products[0]->id);
        $this->assertCount(1, $listed()['products'], '남은 상품이 있으면 세일은 그대로 보인다');

        $sellOut($products[1]->id);
        $this->assertNull($listed(), '보일 상품이 없는 세일이 빈 묶음으로 남는다');
    }
}
