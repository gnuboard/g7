<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\HookManager;
use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Sirsoft\Ecommerce\Models\ProductCommonInfo;
use Modules\Sirsoft\Ecommerce\Models\ProductNoticeTemplate;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_4_3;

/**
 * 1.4.3 업그레이드 — 고시 기본 품목군, 기본 공통정보, 안 쓰는 배송 키, 문의 게시판 연결
 */
class Upgrade143DataTest extends ModuleTestCase
{
    private const HOOK = 'sirsoft-ecommerce.inquiry.ensure_board';

    /**
     * 업그레이드를 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_4_3)->run(new UpgradeContext('1.4.2', '1.4.3', '1.4.3', 'extension-upgrade'));
    }

    /**
     * 설정 파일 경로
     *
     * @param  string  $category  설정 묶음
     * @return string 절대 경로
     */
    private function settingsPath(string $category): string
    {
        return ExtensionStoragePath::module('sirsoft-ecommerce', 'settings')."/{$category}.json";
    }

    /**
     * 설정 파일을 적습니다.
     *
     * @param  string  $category  설정 묶음
     * @param  array  $values  값
     * @return void 반환값 없음
     */
    private function putSettings(string $category, array $values): void
    {
        File::ensureDirectoryExists(dirname($this->settingsPath($category)));
        File::put($this->settingsPath($category), json_encode($values, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 설정 파일을 읽습니다.
     *
     * @param  string  $category  설정 묶음
     * @return array 값
     */
    private function readSettings(string $category): array
    {
        return json_decode((string) File::get($this->settingsPath($category)), true);
    }

    /**
     * 업그레이드 사본은 35개이고, 빈 표에 넣은 결과가 신규 설치와 같은 code 를 가진다. 두 번 돌려도 같다.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_seeds_35_into_empty_table, upgrade_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_seeds_all_groups_into_empty_table(): void
    {
        $frozen = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/upgrades/data/1.4.3/product_notice_templates.json'), true);
        ProductNoticeTemplate::query()->delete();

        $this->runUpgrade();
        $this->runUpgrade();

        $this->assertCount(35, $frozen);
        $this->assertSame(array_column($frozen, 'code'), ProductNoticeTemplate::ordered()->pluck('code')->all());
        $this->assertSame('제품소재', ProductNoticeTemplate::where('code', 'wear')->firstOrFail()->fields[0]['name']['ko']);
    }

    /**
     * 운영자 템플릿은 글자까지 그대로 남고, 이름이 같거나 예전 샘플인 품목군은 건너뛴다. 새 행은 그 뒤에 붙는다.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_keeps_operator_templates, upgrade_skips_same_name_and_legacy_samples
     *
     * @return void 반환값 없음
     */
    public function test_keeps_existing_templates_and_skips_overlaps(): void
    {
        ProductNoticeTemplate::query()->delete();
        foreach ([['수제 비누', 'soap'], ['향초', 'candle'], ['악기', null], ['의류(샘플)', 'clothing']] as $index => [$name, $category]) {
            ProductNoticeTemplate::create([
                'name' => ['ko' => $name], 'category' => $category, 'sort_order' => 10 + $index, 'is_active' => $index % 2 === 0,
                'fields' => [['name' => ['ko' => '항목'], 'content' => ['ko' => '운영자 글 '.$index]]],
            ]);
        }
        $before = DB::table('ecommerce_product_notice_templates')->orderBy('id')->get()->toArray();

        $this->runUpgrade();
        $this->runUpgrade();

        $this->assertEquals($before, DB::table('ecommerce_product_notice_templates')->whereNull('code')->orderBy('id')->get()->toArray());
        $codes = ProductNoticeTemplate::whereNotNull('code')->pluck('code');
        $this->assertCount(33, $codes);
        $this->assertFalse($codes->contains('instrument'), '이름이 같은 품목군은 건너뛴다');
        $this->assertFalse($codes->contains('wear'), '예전 샘플이 있는 품목군은 건너뛴다');
        $this->assertGreaterThan(13, ProductNoticeTemplate::whereNotNull('code')->min('sort_order'));
    }

    /**
     * 공통정보는 0건일 때만 1개를 넣는다.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_seeds_common_info_only_when_empty
     *
     * @return void 반환값 없음
     */
    public function test_common_info_only_when_empty(): void
    {
        ProductCommonInfo::query()->delete();
        $this->runUpgrade();
        $this->runUpgrade();
        $info = ProductCommonInfo::query()->sole();
        $this->assertTrue($info->is_default);

        $info->update(['name' => ['ko' => '운영자 안내'], 'is_default' => false]);
        $this->runUpgrade();
        $this->assertSame(['ko' => '운영자 안내'], ProductCommonInfo::query()->sole()->name);
    }

    /**
     * 저장된 배송 설정에서 안 쓰는 무료배송 키만 지우고, 파일이 없으면 만들지 않는다.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_removes_unused_free_shipping_keys_only
     *
     * @return void 반환값 없음
     */
    public function test_removes_unused_free_shipping_keys(): void
    {
        File::delete($this->settingsPath('shipping'));
        $this->runUpgrade();
        $this->assertFileDoesNotExist($this->settingsPath('shipping'));

        $rest = ['international_shipping_enabled' => true, 'default_country' => 'KR'];
        $this->putSettings('shipping', $rest + ['free_shipping_enabled' => true, 'free_shipping_threshold' => 50000]);
        $this->runUpgrade();
        $this->assertSame($rest, $this->readSettings('shipping'));

        // 지울 키가 없으면 파일을 다시 쓰지 않는다 (글자 모양까지 그대로)
        File::put($this->settingsPath('shipping'), $untouched = "{\n  \"default_country\":   \"KR\"\n}\n");
        $this->runUpgrade();
        $this->assertSame($untouched, File::get($this->settingsPath('shipping')));
    }

    /**
     * 설정 파일이 깨져 있으면(JSON 이 아님) 배송 키 정리와 문의 게시판 연결이 그 파일을 덮어쓰지 않고 건너뛴다 — 업그레이드도 멈추지 않는다.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_leaves_broken_settings_files_untouched
     *
     * @return void 반환값 없음
     */
    public function test_broken_settings_files_are_left_untouched(): void
    {
        $asked = 0;
        $filter = function () use (&$asked) {
            $asked++;

            return 'product-inquiry';
        };
        HookManager::addFilter(self::HOOK, $filter);

        try {
            $broken = ['shipping' => '{"free_shipping_enabled": true,', 'inquiry' => 'not json'];
            foreach ($broken as $name => $content) {
                File::ensureDirectoryExists(dirname($this->settingsPath($name)));
                File::put($this->settingsPath($name), $content);
            }

            $this->runUpgrade();

            foreach ($broken as $name => $content) {
                $this->assertSame($content, File::get($this->settingsPath($name)), "{$name}.json 을 덮어썼다");
            }
            $this->assertSame(0, $asked, '깨진 문의 설정에 게시판을 만들어 연결하려 했다');
        } finally {
            HookManager::removeFilter(self::HOOK, $filter);
        }
    }

    /**
     * 문의 게시판 연결의 세 갈래 — 이미 있음 / 게시판이 답하지 않음 / 답함.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_links_inquiry_board_only_when_empty
     *
     * @return void 반환값 없음
     */
    public function test_links_inquiry_board_only_when_empty(): void
    {
        $asked = 0;
        $answer = null;
        $filter = function ($carry) use (&$asked, &$answer) {
            $asked++;

            return $answer ?? $carry;
        };
        HookManager::addFilter(self::HOOK, $filter);

        try {
            $this->putSettings('inquiry', ['board_slug' => 'my-qna']);
            $this->runUpgrade();
            $this->assertSame(0, $asked);
            $this->assertSame('my-qna', $this->readSettings('inquiry')['board_slug']);

            $this->putSettings('inquiry', ['board_slug' => null, 'other' => 1]);
            $this->runUpgrade();
            $this->assertNull($this->readSettings('inquiry')['board_slug']);

            $answer = 'product-inquiry';
            $this->runUpgrade();
            $this->assertSame(['board_slug' => 'product-inquiry', 'other' => 1], $this->readSettings('inquiry'));
        } finally {
            HookManager::removeFilter(self::HOOK, $filter);
        }
    }

    /**
     * 예전 샘플 품목군 19종이 모두 있는 사이트에는 나머지 16개만, 이름이 다른 운영자 템플릿 3개만 있으면 35개가 더해진다.
     *
     * @scenario step=upgrade
     *
     * @effects upgrade_skips_all_19_legacy_samples, upgrade_adds_35_next_to_operator_templates
     *
     * @return void 반환값 없음
     */
    public function test_legacy_samples_and_operator_templates_counts(): void
    {
        $legacy = [
            'clothing', 'shoes', 'bags', 'fashion-accessories', 'bedding', 'furniture', 'video-appliances', 'home-electronics', 'seasonal-appliances', 'computers',
            'mobile-phones', 'cosmetics', 'jewelry', 'food-agricultural', 'processed-food', 'health-supplements', 'sports-equipment', 'books', 'other-goods',
        ];
        $added = function (array $categories): int {
            ProductNoticeTemplate::query()->delete();
            foreach ($categories as $index => $category) {
                ProductNoticeTemplate::create(['name' => ['ko' => '가게 양식 '.$index], 'category' => $category, 'fields' => [], 'is_active' => true, 'sort_order' => $index]);
            }
            $this->runUpgrade();
            $this->assertSame(count($categories), ProductNoticeTemplate::whereNull('code')->count());

            return ProductNoticeTemplate::whereNotNull('code')->count();
        };

        $this->assertSame(16, $added($legacy));
        $this->assertSame(35, $added(['soap', 'candle', null]));
    }
}
