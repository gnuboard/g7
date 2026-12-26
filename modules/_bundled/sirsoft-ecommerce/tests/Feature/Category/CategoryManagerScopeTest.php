<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Category;

use App\Enums\ScopeType;
use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\RefundMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\OrderRefund;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRefundRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\CategoryService;
use Modules\Sirsoft\Ecommerce\Services\ClaimScopeGuard;
use Modules\Sirsoft\Ecommerce\Services\UserDataPurgeService;
use Modules\Sirsoft\Ecommerce\Support\CategoryManagerScope;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 분류 담당 회원 — 상품·주문 권한을 「본인만」 범위로 받은 관리자가 담당 분류(와 하위)의 상품과 그 상품이 든 주문까지 보고,
 * 「전체」 범위 관리자만 담당 회원을 바꾼다.
 *
 * @scenario-manifest tests/scenarios/category-managers.yaml
 */
class CategoryManagerScopeTest extends ModuleTestCase
{
    private const API = '/api/modules/sirsoft-ecommerce/admin';

    /** 범위를 거는 권한과 그 소유 기준 */
    private const SCOPED = [
        'sirsoft-ecommerce.products.read' => ['product', 'created_by'],
        'sirsoft-ecommerce.products.update' => ['product', 'created_by'],
        'sirsoft-ecommerce.orders.read' => ['order', 'user_id'],
        'sirsoft-ecommerce.claims.read' => ['order', 'user_id'],
        'sirsoft-ecommerce.claims.create' => ['order', 'user_id'],
    ];

    /**
     * 범위 권한의 소유 기준을 실제 선언대로 맞춥니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::SCOPED as $identifier => [$routeKey, $ownerKey]) {
            Permission::query()->updateOrCreate(['identifier' => $identifier], [
                'name' => ['ko' => $identifier, 'en' => $identifier],
                'type' => 'admin',
                'resource_route_key' => $routeKey,
                'owner_key' => $ownerKey,
            ]);
        }
        $this->clearPermissionCache();
        CategoryManagerScope::flush();
    }

    /**
     * 기억을 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        CategoryManagerScope::flush();
        $this->clearPermissionCache();
        parent::tearDown();
    }

    /**
     * 코어 권한 정보 기억(owner_key 등)을 비웁니다.
     *
     * @return void 반환값 없음
     */
    private function clearPermissionCache(): void
    {
        $reflection = new \ReflectionClass(PermissionHelper::class);
        if ($reflection->hasProperty('permissionCache')) {
            $prop = $reflection->getProperty('permissionCache');
            $prop->setValue(null, []);
        }
    }

    /**
     * 권한을 「본인만」 범위로 가진 관리자.
     *
     * @param  array<int, string>  $selfScoped  「본인만」 범위 권한
     * @param  array<int, string>  $full  「전체」 범위 권한
     * @return User 관리자
     */
    private function scopedAdmin(array $selfScoped, array $full = []): User
    {
        $admin = $this->createAdminUser(array_merge($selfScoped, $full));
        $role = $admin->roles()->first();
        foreach ($selfScoped as $identifier) {
            $role->permissions()->updateExistingPivot(Permission::query()->where('identifier', $identifier)->value('id'), ['scope_type' => ScopeType::Self]);
        }
        $this->clearPermissionCache();

        return $admin->fresh();
    }

    /**
     * 분류를 만듭니다 (path 포함).
     *
     * @param  string  $slug  슬러그
     * @param  Category|null  $parent  부모
     * @return Category 분류
     */
    private function category(string $slug, ?Category $parent = null): Category
    {
        $category = Category::create([
            'name' => ['ko' => $slug, 'en' => $slug], 'slug' => $slug, 'parent_id' => $parent?->id,
            'path' => '', 'depth' => $parent ? $parent->depth + 1 : 0, 'is_active' => true, 'sort_order' => 0,
        ]);
        $category->update(['path' => $parent ? $parent->path.'/'.$category->id : (string) $category->id]);

        return $category->fresh();
    }

    /**
     * 분류에 든 남의 상품.
     *
     * @param  Category  $category  분류
     * @param  User  $owner  등록자
     * @return Product 상품
     */
    private function productIn(Category $category, User $owner): Product
    {
        $product = Product::factory()->create(['created_by' => $owner->id]);
        $product->categories()->attach($category->id, ['is_primary' => true]);

        return $product;
    }

    /**
     * 그 상품이 든 남의 주문.
     *
     * @param  Product  $product  상품
     * @param  User  $buyer  구매자
     * @return Order 주문
     */
    private function orderOf(Product $product, User $buyer): Order
    {
        $order = Order::factory()->create(['user_id' => $buyer->id]);
        OrderOption::factory()->create(['order_id' => $order->id, 'product_id' => $product->id]);

        return $order;
    }

    /**
     * 그 주문의 환불 신청서.
     *
     * @param  Order  $order  주문
     * @return OrderRefund 환불 신청서
     */
    private function refundOf(Order $order): OrderRefund
    {
        return OrderRefund::create([
            'order_id' => $order->id,
            'refund_number' => 'RF-D11-'.uniqid(),
            'refund_status' => RefundStatusEnum::REQUESTED,
            'refund_method' => RefundMethodEnum::PG,
            'refund_amount' => 0,
            'refund_points_amount' => 0,
            'refund_shipping_amount' => 0,
        ]);
    }

    /**
     * 담당 분류와 그 하위 분류의 남의 상품·그 상품이 든 주문은 보이고, 담당 밖의 것은 목록에서 빠지고 열리지 않는다.
     * 담당이 없으면 종전과 같이 자기 것만 보인다.
     *
     * @scenario case=self_scope_manager
     *
     * @effects manager_sees_assigned_category_products, manager_sees_orders_with_assigned_products, manager_scope_off_without_assignment
     *
     * @return void 반환값 없음
     */
    public function test_self_scoped_manager_sees_assigned_category_products_and_orders(): void
    {
        $other = User::factory()->create();
        $parent = $this->category('d2-parent');
        $child = $this->category('d2-child', $parent);
        $outside = $this->category('d2-outside');
        $inChild = $this->productIn($child, $other);
        $outsideProduct = $this->productIn($outside, $other);
        $orderIn = $this->orderOf($inChild, $other);
        $orderOut = $this->orderOf($outsideProduct, $other);

        $manager = $this->scopedAdmin(array_keys(self::SCOPED));
        $own = $this->productIn($outside, $manager);

        // 담당 전 — 자기 상품만
        $ids = collect($this->actingAs($manager, 'sanctum')->getJson(self::API.'/products?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();
        $this->assertContains($own->id, $ids);
        $this->assertNotContains($inChild->id, $ids);

        $parent->managers()->attach($manager->id);
        CategoryManagerScope::flush();

        $ids = collect($this->actingAs($manager, 'sanctum')->getJson(self::API.'/products?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();
        $this->assertContains($own->id, $ids);
        $this->assertContains($inChild->id, $ids, '담당 분류의 하위 분류 상품도 보인다');
        $this->assertNotContains($outsideProduct->id, $ids);

        $this->actingAs($manager, 'sanctum')->getJson(self::API.'/products/'.$inChild->id)->assertOk();
        $this->assertContains($this->actingAs($manager, 'sanctum')->getJson(self::API.'/products/'.$outsideProduct->id)->status(), [403, 404]);

        $orderIds = collect($this->actingAs($manager, 'sanctum')->getJson(self::API.'/orders?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();
        $this->assertContains($orderIn->id, $orderIds);
        $this->assertNotContains($orderOut->id, $orderIds);
        $this->actingAs($manager, 'sanctum')->getJson(self::API.'/orders/'.$orderIn->order_number)->assertOk();
        $this->assertContains($this->actingAs($manager, 'sanctum')->getJson(self::API.'/orders/'.$orderOut->order_number)->status(), [403, 404]);
    }

    /**
     * 클레임 권한을 「본인만」으로 받은 담당 회원도 담당 상품이 든 주문의 신청서를 목록과 상세에서 본다.
     * 접수(등록)와 환불 실행은 넓어지지 않는다.
     *
     * @scenario case=self_scope_manager
     *
     * @effects manager_sees_claims_of_assigned_orders
     *
     * @return void 반환값 없음
     */
    public function test_self_scoped_manager_sees_claims_of_assigned_orders(): void
    {
        $other = User::factory()->create();
        $category = $this->category('d11-managed');
        $claimIn = $this->refundOf($this->orderOf($this->productIn($category, $other), $other));
        $claimOut = $this->refundOf($this->orderOf($this->productIn($this->category('d11-outside'), $other), $other));
        $manager = $this->scopedAdmin(array_keys(self::SCOPED));
        $category->managers()->attach($manager->id);
        CategoryManagerScope::flush();
        $this->actingAs($manager, 'sanctum');

        $repository = app(OrderRefundRepositoryInterface::class);
        $this->assertSame(1, $repository->countWithinAdminScope([$claimIn->id, $claimOut->id], 'sirsoft-ecommerce.claims.read'));
        app(ClaimScopeGuard::class)->assertAccessible($claimIn, 'sirsoft-ecommerce.claims.read');

        foreach ([[$claimOut, 'sirsoft-ecommerce.claims.read'], [$claimIn, 'sirsoft-ecommerce.claims.create']] as [$claim, $permission]) {
            try {
                app(ClaimScopeGuard::class)->assertAccessible($claim, $permission);
                $this->fail($permission.' 가 막히지 않았다');
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * 「전체」 범위는 담당과 무관하게 전부 본다.
     *
     * @scenario case=full_scope
     *
     * @effects full_scope_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_full_scope_is_unchanged(): void
    {
        $other = User::factory()->create();
        $product = $this->productIn($this->category('d2-any'), $other);
        $admin = $this->createAdminUser(array_keys(self::SCOPED));
        $ids = collect($this->actingAs($admin, 'sanctum')->getJson(self::API.'/products?per_page=100')->assertOk()->json('data.data'))->pluck('id')->all();
        $this->assertContains($product->id, $ids);
    }

    /**
     * 담당 회원은 상품 수정 권한을 「전체」 범위로 가진 관리자만 바꾼다 — 범위가 좁은 관리자는 자기를 담당자로 넣을 수 없다.
     * 바꾸면 분류 응답과 활동 로그에 남는다.
     *
     * @scenario case=assignment
     *
     * @effects narrow_scope_admin_cannot_assign_managers, full_scope_admin_assigns_managers
     *
     * @return void 반환값 없음
     */
    public function test_only_full_scope_admin_assigns_managers(): void
    {
        $category = $this->category('d2-assign');
        $target = User::factory()->create();
        $body = ['name' => ['ko' => 'd2-assign', 'en' => 'd2-assign'], 'slug' => 'd2-assign', 'manager_uuids' => [$target->uuid]];

        $narrow = $this->scopedAdmin(['sirsoft-ecommerce.products.update'], ['sirsoft-ecommerce.categories.read', 'sirsoft-ecommerce.categories.update']);
        $this->actingAs($narrow, 'sanctum')->putJson(self::API.'/categories/'.$category->id, $body + ['manager_uuids' => [$narrow->uuid]])
            ->assertStatus(422)->assertJsonValidationErrors(['manager_uuids']);
        $this->assertFalse((bool) $this->actingAs($narrow, 'sanctum')->getJson(self::API.'/categories')->assertOk()->json('data.can_assign_managers'));
        $this->assertSame(0, $category->managers()->count());

        $full = $this->createAdminUser(['sirsoft-ecommerce.products.update', 'sirsoft-ecommerce.categories.read', 'sirsoft-ecommerce.categories.update']);
        $this->actingAs($full, 'sanctum')->putJson(self::API.'/categories/'.$category->id, $body)->assertSuccessful();
        $this->assertSame([$target->id], $category->managers()->pluck('users.id')->all());

        // 범위가 좁은 관리자도 목록을 바꾸지 않은 저장(폼이 보기 응답을 통째로 되보냄)은 통과한다
        $this->actingAs($narrow, 'sanctum')->putJson(self::API.'/categories/'.$category->id, $body)->assertSuccessful();
        $this->assertSame([$target->id], $category->managers()->pluck('users.id')->all());

        $list = $this->actingAs($full, 'sanctum')->getJson(self::API.'/categories')->assertOk()->json('data');
        $this->assertTrue($list['can_assign_managers']);
        $row = collect($list['data'])->firstWhere('id', $category->id);
        $this->assertSame([$target->uuid], $row['manager_uuids']);
        $this->assertSame($target->email, $row['managers'][0]['email']);

        // 보내지 않으면 그대로, 빈 목록이면 비운다
        unset($body['manager_uuids']);
        $this->actingAs($full, 'sanctum')->putJson(self::API.'/categories/'.$category->id, $body)->assertSuccessful();
        $this->assertSame(1, $category->managers()->count());
        $this->actingAs($full, 'sanctum')->putJson(self::API.'/categories/'.$category->id, $body + ['manager_uuids' => []])->assertSuccessful();
        $this->assertSame(0, $category->managers()->count());
    }

    /**
     * 분류·회원을 지우면 담당 연결을 DB CASCADE 에 기대지 않고 먼저 지운다.
     *
     * @scenario case=cleanup
     *
     * @effects category_delete_detaches_managers, user_purge_removes_manager_links
     *
     * @return void 반환값 없음
     */
    public function test_category_and_user_deletion_remove_manager_links(): void
    {
        $gone = $this->category('d2-cleanup-gone');
        $kept = $this->category('d2-cleanup-kept');
        $manager = User::factory()->create();
        $other = User::factory()->create();
        $gone->managers()->sync([$manager->id, $other->id]);
        $kept->managers()->sync([$manager->id]);

        app(CategoryService::class)->deleteCategory($gone->id);
        $this->assertSame(0, DB::table('ecommerce_category_managers')->where('category_id', $gone->id)->count());
        $this->assertSame(1, DB::table('ecommerce_category_managers')->where('category_id', $kept->id)->count());

        $counts = app(UserDataPurgeService::class)->purgeForDeletedUser($manager->id);
        $this->assertSame(1, $counts['category_managers']);
        $this->assertSame(0, DB::table('ecommerce_category_managers')->where('user_id', $manager->id)->count());
        $this->assertSame(0, $kept->managers()->count());
    }
}
