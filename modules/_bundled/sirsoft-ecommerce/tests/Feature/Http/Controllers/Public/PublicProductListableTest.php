<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 사용자 상품 목록 전부에서 판매중지 상품이 빠지는지
 *
 * 인기·신상품·최근 본·관련 상품 응답을 잰다. 상세 주소 직접 진입은 열린 채로 둔다.
 *
 * @scenario-manifest tests/scenarios/listable-scope.yaml
 */
class PublicProductListableTest extends ModuleTestCase
{
    /** 공개 상품 API 접두 */
    private const BASE = '/api/modules/sirsoft-ecommerce/products';

    /**
     * 시험 전 상품 진열 설정 — 끝나면 되돌린다.
     *
     * @var array<string, mixed>
     */
    private array $previousDisplay = [];

    /**
     * 비회원 역할 캐시를 비우고 관련상품 순서를 정해 둔다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();

        $settings = app(EcommerceSettingsService::class);
        $this->previousDisplay = (array) ($settings->getSetting('product_display') ?? []);
        $settings->setSetting('product_display', ['related_order' => 'latest', 'related_cache_hours' => 0]);

        $this->beforeApplicationDestroyed(function (): void {
            app(EcommerceSettingsService::class)->setSetting('product_display', $this->previousDisplay);
        });
    }

    /**
     * 판매중·품절·판매중지 상품을 하나씩 만든다.
     *
     * @return array{0: Product, 1: Product, 2: Product} [판매중, 품절, 판매중지]
     */
    private function makeTrio(): array
    {
        return [
            Product::factory()->onSale()->create(),
            Product::factory()->soldOut()->create(),
            Product::factory()->suspended()->create(),
        ];
    }

    /**
     * 응답 목록의 상품 ID 를 뽑는다.
     *
     * @param  string  $url  요청 주소
     * @return array<int, int> 상품 ID
     */
    private function ids(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 인기 상품에서 판매중지가 빠진다
     *
     * @scenario surface=popular
     *
     * @effects listable_excludes_suspended
     *
     * @return void 반환값 없음
     */
    public function test_popular_excludes_suspended(): void
    {
        [$onSale, $soldOut, $suspended] = $this->makeTrio();

        $ids = $this->ids(self::BASE.'/popular?limit=50');

        $this->assertContains($onSale->id, $ids);
        $this->assertContains($soldOut->id, $ids);
        $this->assertNotContains($suspended->id, $ids);
    }

    /**
     * 신상품에서 판매중지가 빠진다
     *
     * @scenario surface=new
     *
     * @effects listable_excludes_suspended
     *
     * @return void 반환값 없음
     */
    public function test_new_excludes_suspended(): void
    {
        [$onSale, $soldOut, $suspended] = $this->makeTrio();

        $ids = $this->ids(self::BASE.'/new?limit=50');

        $this->assertContains($onSale->id, $ids);
        $this->assertContains($soldOut->id, $ids);
        $this->assertNotContains($suspended->id, $ids);
    }

    /**
     * 최근 본 상품에서 판매중지가 빠지고 요청 순서는 유지된다
     *
     * @scenario surface=recent
     *
     * @effects listable_excludes_suspended
     *
     * @return void 반환값 없음
     */
    public function test_recent_excludes_suspended(): void
    {
        [$onSale, $soldOut, $suspended] = $this->makeTrio();

        $ids = $this->ids(self::BASE.'/recent?ids='.implode(',', [$soldOut->id, $suspended->id, $onSale->id]));

        $this->assertSame([$soldOut->id, $onSale->id], $ids);
    }

    /**
     * 관련 상품에서 판매중지·숨김이 빠진다
     *
     * @scenario surface=related
     *
     * @effects listable_excludes_suspended
     *
     * @return void 반환값 없음
     */
    public function test_related_excludes_suspended(): void
    {
        $category = Category::create([
            'name' => ['ko' => 'listable', 'en' => 'listable'],
            'slug' => 'listable-related',
            'is_active' => true,
            'depth' => 0,
            'sort_order' => 1,
            'path' => '',
        ]);
        $category->update(['path' => (string) $category->id]);

        $base = Product::factory()->onSale()->create();
        $onSale = Product::factory()->onSale()->create();
        $suspended = Product::factory()->suspended()->create();
        $hidden = Product::factory()->hidden()->create();
        foreach ([$base, $onSale, $suspended, $hidden] as $product) {
            $product->categories()->attach($category->id, ['is_primary' => true]);
        }

        $ids = $this->ids(self::BASE."/{$base->id}/related?limit=8");

        $this->assertContains($onSale->id, $ids);
        $this->assertNotContains($suspended->id, $ids);
        $this->assertNotContains($hidden->id, $ids);
    }

    /**
     * 판매중지 상품의 상세 주소 직접 진입은 열린 채다 (D4 — 상세는 그대로)
     *
     * @scenario surface=detail
     *
     * @effects suspended_detail_stays_open
     *
     * @return void 반환값 없음
     */
    public function test_suspended_detail_still_opens(): void
    {
        $suspended = Product::factory()->suspended()->create();

        $this->getJson(self::BASE."/{$suspended->id}")->assertOk();
    }
}
