<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use App\Contracts\Extension\CacheInterface;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\Sirsoft\Ecommerce\Listeners\SeoSettingsCacheListener;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 이커머스 SEO 설정 리스너 테스트
 *
 * 이커머스 모듈 설정 변경 시 SEO 관련 캐시 선별 무효화를 검증합니다.
 */
class SeoSettingsCacheListenerTest extends ModuleTestCase
{
    private SeoSettingsCacheListener $listener;

    private SeoCacheManagerInterface $cacheMock;

    /**
     * SEO 캐시 관리자를 목으로 바꿔 컨테이너에 넣고 리스너를 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->cacheMock = Mockery::mock(SeoCacheManagerInterface::class);
        $this->app->instance(SeoCacheManagerInterface::class, $this->cacheMock);

        $this->listener = new SeoSettingsCacheListener;
    }

    /**
     * SeoSettingsCacheListener 가 호출하는 sitemap 무효화를 mock 합니다.
     *
     * 새 시스템: app(CacheInterface::class)->forget('seo.sitemap')
     *
     * @return void 반환값 없음
     */
    private function mockSitemapForget(): void
    {
        $cacheInterfaceMock = Mockery::mock(CacheInterface::class);
        $cacheInterfaceMock->shouldReceive('forget')->once()->with('seo.sitemap');
        $this->app->instance(CacheInterface::class, $cacheInterfaceMock);
    }

    /**
     * Mockery 기대치를 검증하고 닫은 뒤 부모 정리를 실행합니다.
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

    // ─── 훅 구독 등록 ──────────────────────────────────────

    /**
     * 훅 구독이 올바르게 등록되어 있는지 확인합니다.
     *
     * @scenario listener=settings, area=subscription
     *
     * @effects settings_listener_subscribes_module_settings_after_save
     *
     * @return void 반환값 없음
     */
    public function test_get_subscribed_hooks_returns_correct_mapping(): void
    {
        $hooks = SeoSettingsCacheListener::getSubscribedHooks();

        $this->assertArrayHasKey('core.module_settings.after_save', $hooks);
        $this->assertEquals('onModuleSettingsSave', $hooks['core.module_settings.after_save']['method']);
        $this->assertEquals(20, $hooks['core.module_settings.after_save']['priority']);
    }

    // ─── 이커머스 모듈 필터링 ──────────────────────────────

    /**
     * 이커머스 모듈이 아닌 경우 무시하는지 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects settings_listener_ignores_other_modules
     *
     * @return void 반환값 없음
     */
    public function test_ignores_non_ecommerce_module(): void
    {
        $this->cacheMock->shouldNotReceive('invalidateByLayout');

        $this->listener->onModuleSettingsSave('sirsoft-board', ['seo' => ['meta_product_title' => 'test']], []);

        $this->addToAssertionCount(1);
    }

    /**
     * 검색봇 제공 토글을 바꾸면 그 토글을 따르는 타임세일·쿠폰존 화면 캐시도 비운다.
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects seo_toggle_change_invalidates_time_sale_and_coupon_zone
     *
     * @return void 반환값 없음
     */
    public function test_seo_toggle_change_invalidates_time_sale_and_coupon_zone(): void
    {
        $cleared = [];
        $this->cacheMock->shouldReceive('invalidateByLayout')->andReturnUsing(function (string $layout) use (&$cleared): int {
            $cleared[] = $layout;

            return 1;
        });
        $this->mockSitemapForget();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', ['seo' => ['seo_product_detail' => false, 'seo_shop_index' => false]], []);

        $this->assertEqualsCanonicalizing(['shop/show', 'shop/time_sales', 'shop/index', 'shop/coupons'], $cleared);
    }

    // ─── 상품 메타 설정 변경 ──────────────────────────────

    /**
     * 상품 메타 설정 변경 시 shop/show 레이아웃만 무효화되는지 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects product_meta_change_invalidates_shop_show
     *
     * @return void 반환값 없음
     */
    public function test_product_meta_change_invalidates_shop_show(): void
    {
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->once()
            ->with('shop/show');

        $this->mockSitemapForget();

        Log::shouldReceive('info')->once();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['meta_product_title' => '{{name}} - 쇼핑몰'],
        ], []);

        $this->addToAssertionCount(1);
    }

    // ─── 카테고리 메타 설정 변경 ──────────────────────────────

    /**
     * 카테고리 메타 설정 변경 시 shop/category + shop/index 무효화되는지 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects category_meta_change_invalidates_category_and_index
     *
     * @return void 반환값 없음
     */
    public function test_category_meta_change_invalidates_shop_category_and_index(): void
    {
        $invokedLayouts = [];
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->andReturnUsing(function (string $layout) use (&$invokedLayouts) {
                $invokedLayouts[] = $layout;

                return 1;
            });

        $this->mockSitemapForget();
        Log::shouldReceive('info')->once();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['meta_category_title' => '{{name}} 카테고리'],
        ], []);

        $this->assertContains('shop/category', $invokedLayouts);
        $this->assertContains('shop/index', $invokedLayouts);
    }

    // ─── 검색 메타 설정 변경 ──────────────────────────────

    /**
     * 검색 메타 설정 변경 시 search/index 무효화되는지 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects search_meta_change_invalidates_search_index
     *
     * @return void 반환값 없음
     */
    public function test_search_meta_change_invalidates_search_index(): void
    {
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->once()
            ->with('search/index');

        $this->mockSitemapForget();
        Log::shouldReceive('info')->once();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['meta_search_title' => '검색: {{query}}'],
        ], []);

        $this->addToAssertionCount(1);
    }

    // ─── SEO 토글 설정 변경 ──────────────────────────────

    /**
     * seo_product_detail 토글 변경 시 shop/show + sitemap 무효화 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects seo_product_detail_toggle_invalidates_shop_show_and_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_seo_product_detail_toggle_invalidates_shop_show_and_sitemap(): void
    {
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->once()
            ->with('shop/show');
        $this->cacheMock->shouldReceive('invalidateByLayout')->once()->with('shop/time_sales');

        $this->mockSitemapForget();
        Log::shouldReceive('info')->once();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['seo_product_detail' => false],
        ], []);

        $this->addToAssertionCount(1);
    }

    /**
     * seo_category 토글 변경 시 shop/category + shop/index + sitemap 무효화 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects seo_category_toggle_invalidates_shop_layouts_and_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_seo_category_toggle_invalidates_shop_layouts_and_sitemap(): void
    {
        $invokedLayouts = [];
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->andReturnUsing(function (string $layout) use (&$invokedLayouts) {
                $invokedLayouts[] = $layout;

                return 1;
            });

        $this->mockSitemapForget();
        Log::shouldReceive('info')->once();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['seo_category' => false],
        ], []);

        $this->assertContains('shop/category', $invokedLayouts);
        $this->assertContains('shop/index', $invokedLayouts);
    }

    /**
     * 기획전 메타·토글 변경 시 기획전 화면과 사이트맵을 비운다
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects seo_category_toggle_invalidates_shop_layouts_and_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_seo_exhibition_keys_invalidate_exhibition_layouts(): void
    {
        $invokedLayouts = [];
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->andReturnUsing(function (string $layout) use (&$invokedLayouts) {
                $invokedLayouts[] = $layout;

                return 1;
            });

        $this->mockSitemapForget();
        Log::shouldReceive('info')->once();

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['seo_exhibition' => false, 'meta_exhibition_title' => '{exhibition_title}'],
        ], []);

        $this->assertContains('shop/exhibition', $invokedLayouts);
        $this->assertContains('shop/exhibitions', $invokedLayouts);
    }

    /**
     * 라벨 상품 목록 메타·토글은 어느 키 하나만 바꿔도 라벨 목록 화면과 사이트맵을 비운다
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects seo_category_toggle_invalidates_shop_layouts_and_sitemap
     *
     * @return void 반환값 없음
     */
    public function test_seo_label_keys_invalidate_label_layout(): void
    {
        $invokedLayouts = [];
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->andReturnUsing(function (string $layout) use (&$invokedLayouts) {
                $invokedLayouts[] = $layout;

                return 1;
            });
        $settings = ['seo_label' => false, 'meta_label_title' => '{label_name}', 'meta_label_description' => 'x'];
        Log::shouldReceive('info')->times(count($settings));

        foreach ($settings as $key => $value) {
            $invokedLayouts = [];
            $this->mockSitemapForget();

            $this->listener->onModuleSettingsSave('sirsoft-ecommerce', ['seo' => [$key => $value]], []);

            $this->assertSame(['shop/label'], $invokedLayouts, $key);
        }
    }

    // ─── SEO 관련 없는 설정 변경 ──────────────────────────

    /**
     * SEO 관련 없는 설정만 변경 시 무효화 없음 확인
     *
     * @scenario listener=settings, area=invalidation
     *
     * @effects non_seo_settings_change_skips_invalidation
     *
     * @return void 반환값 없음
     */
    public function test_non_seo_settings_change_does_not_invalidate(): void
    {
        $this->cacheMock->shouldNotReceive('invalidateByLayout');

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'basic_info' => ['route_path' => 'shop'],
        ], []);

        $this->addToAssertionCount(1);
    }

    // ─── 예외 처리 ──────────────────────────────────────

    /**
     * 예외 발생 시 graceful하게 처리되는지 확인
     *
     * @scenario listener=settings, area=failure
     *
     * @effects settings_cache_failure_logged_without_throwing
     *
     * @return void 반환값 없음
     */
    public function test_handles_exceptions_gracefully(): void
    {
        $this->cacheMock->shouldReceive('invalidateByLayout')
            ->andThrow(new \RuntimeException('Cache error'));

        Log::shouldReceive('warning')
            ->once()
            ->with('[SEO] Ecommerce SEO settings cache invalidation failed', Mockery::type('array'));

        $this->listener->onModuleSettingsSave('sirsoft-ecommerce', [
            'seo' => ['meta_product_title' => 'test'],
        ], []);

        $this->addToAssertionCount(1);
    }

    // ─── handle (인터페이스 준수) ───────────────────────────

    /**
     * handle 메서드가 존재하는지 확인합니다 (HookListenerInterface 준수).
     *
     * @scenario listener=settings, area=subscription
     *
     * @effects settings_listener_handle_is_callable
     *
     * @return void 반환값 없음
     */
    public function test_handle_method_exists(): void
    {
        $this->assertTrue(method_exists($this->listener, 'handle'));
        $this->listener->handle();
    }
}
