<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Product;

use App\Enums\PermissionType;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 조회수 — 상세를 볼 때 세고(검색봇 제외, 같은 회원·IP 24시간 1회), 관리자 목록·조회순 정렬에 쓴다.
 * 고객 화면 응답은 「고객 화면에 조회수 보이기」를 켰을 때만 숫자를 싣는다.
 *
 * @scenario-manifest tests/scenarios/product-view-count.yaml
 */
class ProductViewCountTest extends ModuleTestCase
{
    private const API = '/api/modules/sirsoft-ecommerce';

    private const BOT_UA = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    /**
     * 회원 역할에 상품 조회 권한을 줍니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();
        $permission = Permission::firstOrCreate(
            ['identifier' => 'sirsoft-ecommerce.user-products.read'],
            ['name' => ['ko' => '상품 조회', 'en' => 'View Products'], 'type' => PermissionType::User],
        );
        foreach (['user', 'guest'] as $identifier) {
            Role::where('identifier', $identifier)->first()?->permissions()->syncWithoutDetaching([$permission->id]);
        }
        PermissionMiddleware::clearGuestRoleCache();
        // 봇 판별은 사이트 SEO 설정을 따른다 — 시험 환경의 저장 값과 무관하게 켠다
        config(['g7_settings.core.seo.bot_detection_enabled' => true, 'g7_settings.core.seo.bot_detection_library_enabled' => true]);
    }

    /**
     * 같은 회원은 24시간에 한 번, 다른 회원은 따로, 검색봇은 세지 않고 수정 시각도 그대로다.
     *
     * @scenario case=detail_counts
     *
     * @effects product_view_counted_once_per_visitor
     *
     * @return void 반환값 없음
     */
    public function test_detail_counts_once_per_visitor_and_skips_bots(): void
    {
        $product = Product::factory()->onSale()->create(['product_code' => 'VIEWCNT-001', 'updated_at' => now()->subDay()]);
        $updatedAt = $product->fresh()->updated_at->toIso8601String();
        $url = self::API.'/products/'.$product->product_code;
        $first = $this->createUser();

        $this->actingAs($first, 'sanctum')->getJson($url)->assertOk();
        $this->actingAs($first, 'sanctum')->getJson($url)->assertOk();
        $this->assertSame(1, (int) $product->fresh()->view_count, '새로고침을 되풀이해도 한 번만 센다');

        $this->actingAs($this->createUser(), 'sanctum')->getJson($url)->assertOk();
        $this->assertSame(2, (int) $product->fresh()->view_count, '다른 회원은 따로 센다');

        $this->actingAs($this->createUser(), 'sanctum')->withHeaders(['User-Agent' => self::BOT_UA])->getJson($url)->assertOk();
        $this->assertSame(2, (int) $product->fresh()->view_count, '검색봇은 세지 않는다');

        $this->assertSame($updatedAt, $product->fresh()->updated_at->toIso8601String(), '조회는 상품 수정이 아니다');
    }

    /**
     * 고객 응답은 스위치를 켰을 때만 조회수를 싣고, 관리자 목록은 늘 싣는다.
     *
     * @scenario case=visibility
     *
     * @effects customer_view_count_follows_switch
     *
     * @return void 반환값 없음
     */
    public function test_customer_response_follows_switch_and_admin_always_sees(): void
    {
        $product = Product::factory()->onSale()->create(['product_code' => 'VIEWCNT-002', 'view_count' => 41]);
        $member = $this->createUser();

        $this->actingAs($member, 'sanctum')->getJson(self::API.'/products/'.$product->product_code)
            ->assertOk()->assertJsonPath('data.view_count', null);
        $listed = collect($this->actingAs($member, 'sanctum')->getJson(self::API.'/products')->assertOk()->json('data.data'))->firstWhere('id', $product->id);
        $this->assertNotNull($listed);
        $this->assertNull($listed['view_count']);

        app(EcommerceSettingsService::class)->setSetting('product_display.show_view_count', true);
        $this->actingAs($this->createUser(), 'sanctum')->getJson(self::API.'/products/'.$product->product_code)
            ->assertOk()->assertJsonPath('data.view_count', 43);

        app(EcommerceSettingsService::class)->setSetting('product_display.show_view_count', false);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);
        $row = collect($this->actingAs($admin, 'sanctum')->getJson(self::API.'/admin/products')->assertOk()->json('data.data'))->firstWhere('id', $product->id);
        $this->assertSame(43, $row['view_count']);
    }

    /**
     * 조회순 — 관리자 목록(sort_by=view_count)과 고객 목록(sort=views) 모두 조회수 많은 순이다.
     *
     * @scenario case=sort
     *
     * @effects products_sorted_by_views
     *
     * @return void 반환값 없음
     */
    public function test_views_sort_orders_by_view_count(): void
    {
        $low = Product::factory()->onSale()->create(['view_count' => 3, 'created_at' => now()]);
        $high = Product::factory()->onSale()->create(['view_count' => 90, 'created_at' => now()->subDays(3)]);
        $mid = Product::factory()->onSale()->create(['view_count' => 20, 'created_at' => now()->subDays(1)]);
        $expected = [$high->id, $mid->id, $low->id];

        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);
        $adminIds = collect($this->actingAs($admin, 'sanctum')->getJson(self::API.'/admin/products?sort_by=view_count&sort_order=desc')->assertOk()->json('data.data'))
            ->pluck('id')->intersect($expected)->values()->all();
        $this->assertSame($expected, $adminIds);

        $publicIds = collect($this->actingAs($this->createUser(), 'sanctum')->getJson(self::API.'/products?sort=views')->assertOk()->json('data.data'))
            ->pluck('id')->intersect($expected)->values()->all();
        $this->assertSame($expected, $publicIds);
    }
}
