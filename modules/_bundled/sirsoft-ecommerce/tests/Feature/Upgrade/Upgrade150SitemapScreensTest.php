<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_5_0;

/**
 * 1.5.0 업그레이드 — 이미 만든 사이트맵에 기획전·타임세일·쿠폰존 주소 추가.
 *
 * 사이트맵 자동 생성은 저장된 주소 목록을 다시 쓸 뿐이라, 넣지 않으면 기존 사이트의 사이트맵에 새 화면이 실리지 않는다.
 *
 * 시나리오 매니페스트: `tests/scenarios/upgrade-1-5-0.yaml`
 */
class Upgrade150SitemapScreensTest extends ModuleTestCase
{
    private const TABLE = 'sitemap_urls';

    /**
     * 사이트맵 저장소를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        DB::table(self::TABLE)->delete();
    }

    /**
     * 1.5.0 업그레이드 스텝을 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_5_0)->run(new UpgradeContext('1.4.3', '1.5.0', '1.5.0', 'extension-upgrade'));
    }

    /**
     * 저장된 이커머스 주소 한 줄을 만듭니다.
     *
     * @param  string  $type  리소스 유형
     * @param  string  $loc  주소
     * @return void 반환값 없음
     */
    private function storeUrl(string $type, string $loc): void
    {
        DB::table(self::TABLE)->insert([
            'resource_type' => $type, 'loc' => $loc, 'loc_hash' => hash('sha256', $loc), 'contributor' => 'sirsoft-ecommerce',
            'is_visible' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * 새로 넣은 주소를 유형별로 조회합니다.
     *
     * @return array<string, string> 유형 => 주소
     */
    private function added(): array
    {
        return DB::table(self::TABLE)->whereIn('resource_type', ['coupon_zone', 'exhibitions', 'time_sales'])->orderBy('resource_type')->pluck('loc', 'resource_type')->all();
    }

    /**
     * 이미 만든 사이트맵에 두 화면을 한 번만 넣는다. 상점 주소는 저장된 이웃 주소를 따른다.
     *
     * @scenario step=sitemap_screens
     *
     * @effects sitemap_screens_added_once_to_existing_store
     *
     * @return void 반환값 없음
     */
    public function test_adds_new_screens_once_to_existing_store(): void
    {
        $this->storeUrl('shop_index', 'https://shop.test/store/products');

        $this->runUpgrade();
        $this->runUpgrade();

        $this->assertSame([
            'coupon_zone' => 'https://shop.test/store/coupons',
            'exhibitions' => 'https://shop.test/store/exhibitions',
            'time_sales' => 'https://shop.test/store/time-sales',
        ], $this->added());
        $this->assertSame(4, DB::table(self::TABLE)->count());
    }

    /**
     * 검색봇 제공을 끈 화면은 넣지 않는다.
     *
     * @scenario step=sitemap_screens
     *
     * @effects sitemap_screens_follow_seo_toggles
     *
     * @return void 반환값 없음
     */
    public function test_respects_disabled_seo_toggles(): void
    {
        app(EcommerceSettingsService::class)->setSetting('seo.seo_product_detail', false);
        $this->storeUrl('shop_index', 'https://shop.test/shop/products');
        $this->runUpgrade();
        $this->assertSame(['coupon_zone', 'exhibitions'], array_keys($this->added()));

        DB::table(self::TABLE)->delete();
        app(EcommerceSettingsService::class)->setSetting('seo.seo_product_detail', true);
        app(EcommerceSettingsService::class)->setSetting('seo.seo_shop_index', false);
        $this->storeUrl('exhibitions', 'https://shop.test/shop/exhibitions');
        $this->runUpgrade();
        $this->assertSame(['exhibitions' => 'https://shop.test/shop/exhibitions', 'time_sales' => 'https://shop.test/shop/time-sales'], $this->added());
    }

    /**
     * 사이트맵을 만든 적이 없으면 넣지 않는다 — 첫 생성이 전체를 만든다(일부만 있으면 전체 생성이 건너뛰어진다).
     *
     * @scenario step=sitemap_screens
     *
     * @effects sitemap_screens_skip_empty_store
     *
     * @return void 반환값 없음
     */
    public function test_skips_empty_store(): void
    {
        $this->runUpgrade();

        $this->assertSame(0, DB::table(self::TABLE)->count());
    }
}
