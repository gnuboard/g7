<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Database\Seeders;

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Seeders\Sample\ProductLabelSeeder;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 표본 라벨의 주소 이름 — 신규 설치 뒤 표본을 넣어도 모든 라벨이 상품 목록 주소를 가진다
 *
 * @scenario-manifest tests/scenarios/product-label-slug.yaml
 */
class ProductLabelSeederSlugTest extends ModuleTestCase
{
    /**
     * 표본 라벨은 전부 형식에 맞고 서로 다른 주소 이름을 가진다.
     *
     * @scenario case=sample_seed
     *
     * @effects sample_labels_have_slugs
     *
     * @return void 반환값 없음
     */
    public function test_sample_labels_have_unique_valid_slugs(): void
    {
        $this->artisan('db:seed', ['--class' => ProductLabelSeeder::class, '--force' => true])->assertExitCode(0);

        $slugs = DB::table('ecommerce_product_labels')->pluck('slug')->all();

        $this->assertCount(10, $slugs);
        $this->assertCount(10, array_unique($slugs));
        foreach ($slugs as $slug) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $slug);
        }
    }
}
