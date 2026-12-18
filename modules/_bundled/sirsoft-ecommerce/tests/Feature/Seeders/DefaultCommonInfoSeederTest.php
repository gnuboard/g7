<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Seeders;

use App\Extension\HookManager;
use Modules\Sirsoft\Ecommerce\Database\Seeders\DatabaseSeeder;
use Modules\Sirsoft\Ecommerce\Database\Seeders\ProductCommonInfoSeeder;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductCommonInfo;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use ReflectionClass;

/**
 * 기본 공통정보 설치 시더와, 설치 시더 목록 두 곳(module.php·DatabaseSeeder)의 일치
 */
class DefaultCommonInfoSeederTest extends ModuleTestCase
{
    /**
     * 공통정보가 없을 때만 기본값으로 지정한 1개를 넣는다.
     *
     * @scenario step=common_info
     *
     * @effects default_common_info_seeded_only_when_empty
     *
     * @return void 반환값 없음
     */
    public function test_seeds_one_default_only_when_table_is_empty(): void
    {
        ProductCommonInfo::query()->delete();
        $this->seed(ProductCommonInfoSeeder::class);
        $this->seed(ProductCommonInfoSeeder::class);

        $info = ProductCommonInfo::query()->sole();
        $this->assertSame('배송·교환·반품 안내', $info->name['ko']);
        $this->assertTrue($info->is_default);
        $this->assertTrue($info->is_active);

        $info->update(['is_default' => false, 'name' => ['ko' => '우리 가게 안내']]);
        $this->seed(ProductCommonInfoSeeder::class);
        $this->assertSame(['ko' => '우리 가게 안내'], ProductCommonInfo::query()->sole()->name);

        Product::factory()->create();
        ProductCommonInfo::query()->delete();
        $this->seed(ProductCommonInfoSeeder::class);
        $this->assertSame(0, ProductCommonInfo::count(), '지운 공통정보가 되살아났다');
    }

    /**
     * 상품이 하나도 없어도 설치를 마친(설정 파일이 있는) 상점에서 공통정보를 지우면 다시 들어가지 않는다.
     *
     * @scenario step=install
     *
     * @effects install_seeder_keeps_cleared_groups_without_products
     *
     * @return void 반환값 없음
     */
    public function test_shop_without_products_keeps_cleared_common_info(): void
    {
        app(EcommerceSettingsService::class)->setSetting('basic_info.shop_name', '시험 상점');
        ProductCommonInfo::query()->delete();
        $this->seed(ProductCommonInfoSeeder::class);

        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductCommonInfo::count(), '상품 없는 상점이 지운 공통정보가 되살아났다');
    }

    /**
     * `module:seed` 의 설치 블록과 설치 때 도는 `getSeeders()` 가 같은 목록·순서다.
     *
     * @scenario step=install
     *
     * @effects install_seeder_lists_match
     *
     * @return void 반환값 없음
     */
    public function test_install_block_matches_get_seeders(): void
    {
        $source = (string) file_get_contents((new ReflectionClass(DatabaseSeeder::class))->getFileName());
        $this->assertSame(1, preg_match('/설치 필수 시더.*?\$this->call\(\[(.*?)\]\);/s', $source, $block));
        preg_match_all('/(\w+)::class/', $block[1], $names);

        $this->assertSame(array_map('class_basename', (new Module)->getSeeders()), $names[1]);
    }

    /**
     * 언어팩을 나중에 켜면 손대지 않은 기본 공통정보에만 번역이 더해진다.
     *
     * @scenario step=common_info
     *
     * @effects default_common_info_fills_missing_locale_later
     *
     * @return void 반환값 없음
     */
    public function test_language_pack_enabled_later_fills_missing_locale(): void
    {
        ProductCommonInfo::query()->delete();
        $this->seed(ProductCommonInfoSeeder::class);
        $filter = function (array $entries): array {
            $entries[0]['name']['ja'] = '配送・交換・返品案内';
            $entries[0]['content']['ja'] = '未入力です。';

            return $entries;
        };
        HookManager::addFilter('seed.sirsoft-ecommerce.product_common_infos.translations', $filter);

        try {
            $this->seed(ProductCommonInfoSeeder::class);
            $info = ProductCommonInfo::query()->sole();
            $this->assertSame('配送・交換・返品案内', $info->name['ja']);
            $this->assertSame('未入力です。', $info->content['ja']);

            $own = ['ko' => '우리 가게 안내', 'en' => 'Our guide'];
            $info->update(['name' => $own]);
            $this->seed(ProductCommonInfoSeeder::class);
            $this->assertSame($own, ProductCommonInfo::query()->sole()->name);
        } finally {
            HookManager::removeFilter('seed.sirsoft-ecommerce.product_common_infos.translations', $filter);
        }
    }
}
