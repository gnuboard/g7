<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\NoticeTemplate;

use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Seeders\ProductNoticeTemplateSeeder;
use Modules\Sirsoft\Ecommerce\Database\Seeders\Sample\ProductNoticeTemplateSeeder as SampleSeeder;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductNoticeTemplate;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품정보제공고시 기본 품목군 설치 시더와 시험용 시더
 */
class DefaultNoticeTemplateSeederTest extends ModuleTestCase
{
    /**
     * 기본 품목군 정의 파일을 읽습니다.
     *
     * @return array<int, array<string, mixed>> 품목군 목록
     */
    private function definitions(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/database/seeders/data/product_notice_templates.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * 표를 비우고 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        ProductNoticeTemplate::query()->delete();
    }

    /**
     * 35개가 데이터 파일과 같은 이름·항목으로 들어가고 두 번 돌려도 늘지 않는다.
     *
     * @scenario step=install
     *
     * @effects install_seeds_35_default_groups, install_seeder_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_seeds_35_groups_once(): void
    {
        $this->seed(ProductNoticeTemplateSeeder::class);
        $this->seed(ProductNoticeTemplateSeeder::class);

        $definitions = $this->definitions();
        $this->assertCount(35, $definitions);
        $this->assertCount(35, array_unique(array_column($definitions, 'code')));
        $this->assertSame(35, ProductNoticeTemplate::count());

        foreach ($definitions as $definition) {
            $row = ProductNoticeTemplate::where('code', $definition['code'])->firstOrFail();
            $this->assertSame($definition['name']['ko'], $row->name['ko']);
            $this->assertSame($definition['name']['en'], $row->name['en']);
            $this->assertSame(array_column(array_column($definition['fields'], 'name'), 'ko'), array_column(array_column($row->fields, 'name'), 'ko'));
            $this->assertSame('상세페이지 참조', $row->fields[0]['content']['ko']);
            $this->assertSame($definition['sort_order'], $row->sort_order);
            $this->assertTrue($row->is_active);
        }
    }

    /**
     * 켜진 언어팩의 번역이 이름·항목 이름·기본 내용에 함께 들어간다.
     *
     * @scenario step=install
     *
     * @effects install_merges_language_pack_translation
     *
     * @return void 반환값 없음
     */
    public function test_language_pack_translation_is_merged(): void
    {
        $filter = function (array $entries): array {
            $entries[0]['name']['ja'] = '衣類';
            $entries[0]['field_1']['ja'] = '製品素材';
            $entries[0]['content']['ja'] = '詳細ページ参照';

            return $entries;
        };
        HookManager::addFilter('seed.sirsoft-ecommerce.product_notice_templates.translations', $filter);

        try {
            $this->seed(ProductNoticeTemplateSeeder::class);
        } finally {
            HookManager::removeFilter('seed.sirsoft-ecommerce.product_notice_templates.translations', $filter);
        }

        $row = ProductNoticeTemplate::where('code', 'wear')->firstOrFail();
        $this->assertSame('衣類', $row->name['ja']);
        $this->assertSame('製品素材', $row->fields[0]['name']['ja']);
        $this->assertSame('詳細ページ参照', $row->fields[1]['content']['ja']);
    }

    /**
     * 운영자가 고친 기본 행과 운영자가 만든 행은 그대로 남고, 시험용 시더도 자기 행만 지운다.
     *
     * @scenario step=sample
     *
     * @effects operator_rows_untouched_by_install_seeder, sample_seeder_touches_only_test_rows
     *
     * @return void 반환값 없음
     */
    public function test_operator_and_default_rows_survive(): void
    {
        $this->seed(ProductNoticeTemplateSeeder::class);
        ProductNoticeTemplate::where('code', 'shoes')->firstOrFail()->update(['name' => ['ko' => '우리 가게 신발'], 'is_active' => false]);
        $own = ProductNoticeTemplate::create(['name' => ['ko' => '수제 비누'], 'category' => 'soap', 'fields' => [], 'is_active' => true, 'sort_order' => 99]);
        $keep = DB::table('ecommerce_product_notice_templates')->orderBy('id')->get()->toArray();

        $this->seed(ProductNoticeTemplateSeeder::class);
        $this->seed(SampleSeeder::class);
        $this->seed(SampleSeeder::class);

        $this->assertNull($own->fresh()->code);
        $this->assertSame(38, ProductNoticeTemplate::where('category', 'like', 'test-%')->count());
        $this->assertEquals($keep, DB::table('ecommerce_product_notice_templates')->where('category', 'not like', 'test-%')->orderBy('id')->get()->toArray());
    }

    /**
     * 설치 시더가 다시 돌아도(언어팩을 켤 때마다 돈다) 예전 샘플 품목군과 겹친 행을 넣지 않고, 지운 품목군을 되살리지 않는다.
     *
     * @scenario step=install
     *
     * @effects install_seeder_skips_when_any_template_exists
     *
     * @return void 반환값 없음
     */
    public function test_rerun_neither_duplicates_legacy_rows_nor_revives_deleted_ones(): void
    {
        ProductNoticeTemplate::create(['name' => ['ko' => '의류'], 'category' => 'clothing', 'fields' => [], 'is_active' => true, 'sort_order' => 1]);
        $this->seed(ProductNoticeTemplateSeeder::class);
        $this->assertSame(1, ProductNoticeTemplate::count());

        ProductNoticeTemplate::query()->delete();
        $this->seed(ProductNoticeTemplateSeeder::class);
        ProductNoticeTemplate::where('code', 'wear')->firstOrFail()->delete();
        $this->seed(ProductNoticeTemplateSeeder::class);
        $this->assertSame(34, ProductNoticeTemplate::count());

        Product::factory()->create();
        ProductNoticeTemplate::query()->delete();
        $this->seed(ProductNoticeTemplateSeeder::class);
        $this->assertSame(0, ProductNoticeTemplate::count(), '전부 지운 상점에 되살아났다');
    }

    /**
     * 상품이 하나도 없어도 설치를 마친(설정 파일이 있는) 상점에서 품목군을 전부 지우면, 언어팩을 켤 때 다시 들어가지 않는다.
     *
     * @scenario step=install
     *
     * @effects install_seeder_keeps_cleared_groups_without_products
     *
     * @return void 반환값 없음
     */
    public function test_shop_without_products_keeps_cleared_groups(): void
    {
        $this->seed(ProductNoticeTemplateSeeder::class);
        $this->assertSame(35, ProductNoticeTemplate::count(), '새 설치(설정 파일 전)는 넣는다');

        app(EcommerceSettingsService::class)->setSetting('basic_info.shop_name', '시험 상점');
        ProductNoticeTemplate::query()->delete();
        $this->seed(ProductNoticeTemplateSeeder::class);

        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductNoticeTemplate::count(), '상품 없는 상점이 지운 품목군이 되살아났다');
    }

    /**
     * 쇼핑몰을 먼저 설치하고 언어팩을 나중에 켜도 번역이 들어간다. 운영자가 글자를 고친 품목군과 만든 품목군은 그대로다.
     *
     * @scenario step=install
     *
     * @effects install_seeder_fills_missing_locale_later
     *
     * @return void 반환값 없음
     */
    public function test_language_pack_enabled_later_fills_missing_locale(): void
    {
        $this->seed(ProductNoticeTemplateSeeder::class);
        $edited = ProductNoticeTemplate::where('code', 'shoes')->firstOrFail();
        $edited->update(['name' => ['ko' => '우리 가게 신발', 'en' => 'Shoes']]);
        $contentEdited = ProductNoticeTemplate::where('code', 'bag')->firstOrFail();
        $fields = $contentEdited->fields;
        $fields[0]['content'] = ['ko' => '소가죽', 'en' => 'Cowhide'];
        $contentEdited->update(['fields' => $fields]);
        ProductNoticeTemplate::where('code', 'wear')->firstOrFail()->update(['is_active' => false, 'sort_order' => 77]);

        $filter = fn (array $entries): array => array_map(function (array $entry): array {
            foreach ($entry as $key => $value) {
                if (is_array($value)) {
                    $entry[$key]['ja'] = 'JA '.$value['ko'];
                }
            }

            return $entry;
        }, $entries);
        HookManager::addFilter('seed.sirsoft-ecommerce.product_notice_templates.translations', $filter);

        try {
            $this->seed(ProductNoticeTemplateSeeder::class);
            $this->seed(ProductNoticeTemplateSeeder::class);
        } finally {
            HookManager::removeFilter('seed.sirsoft-ecommerce.product_notice_templates.translations', $filter);
        }

        $this->assertSame(35, ProductNoticeTemplate::count());
        $wear = ProductNoticeTemplate::where('code', 'wear')->firstOrFail();
        $this->assertSame('JA 의류', $wear->name['ja']);
        $this->assertSame('JA 제품소재', $wear->fields[0]['name']['ja']);
        $this->assertSame('JA 상세페이지 참조', $wear->fields[0]['content']['ja']);
        $this->assertSame([false, 77], [$wear->is_active, $wear->sort_order]);
        $this->assertSame(['ko' => '우리 가게 신발', 'en' => 'Shoes'], $edited->fresh()->name);
        $this->assertSame($fields, $contentEdited->fresh()->fields);
        $this->assertSame(33, ProductNoticeTemplate::all()->filter(fn ($row) => isset($row->name['ja']))->count());
    }
}
