<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Upgrade;

use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Modules\Sirsoft\Ecommerce\Upgrades\Upgrade_1_4_3;

/**
 * 1.4.3 업그레이드 — 기존 상품 라벨의 주소 이름 채우기
 *
 * @scenario-manifest tests/scenarios/product-label-slug.yaml
 */
class Upgrade143LabelSlugTest extends ModuleTestCase
{
    /**
     * 빈 주소 이름만 `label-번호` 로 채우고, 이미 있는 값은 그대로 둔다. 다시 실행해도 같다(멱등).
     *
     * @scenario case=upgrade_backfill
     *
     * @effects upgrade_backfills_null_slugs
     *
     * @return void 반환값 없음
     */
    public function test_backfills_only_empty_slugs_and_is_idempotent(): void
    {
        $insert = fn (string $name, ?string $slug) => DB::table('ecommerce_product_labels')->insertGetId([
            'name' => json_encode(['ko' => $name]), 'slug' => $slug, 'color' => '#111111', 'is_active' => true, 'sort_order' => 0,
        ]);
        $empty = $insert('빈 라벨', null);
        $kept = $insert('정한 라벨', 'my-label');
        $clash = $insert('겹치는 라벨', null);
        $taker = $insert('먼저 쓴 라벨', 'label-'.$clash);

        $this->runUpgrade();
        $first = DB::table('ecommerce_product_labels')->orderBy('id')->pluck('slug', 'id')->all();
        $this->runUpgrade();

        $this->assertSame('label-'.$empty, $first[$empty]);
        $this->assertSame('my-label', $first[$kept]);
        $this->assertSame('label-'.$clash.'-2', $first[$clash]);
        $this->assertSame('label-'.$clash, $first[$taker]);
        $this->assertSame($first, DB::table('ecommerce_product_labels')->orderBy('id')->pluck('slug', 'id')->all());
    }

    /**
     * 업그레이드를 실행합니다.
     *
     * @return void 반환값 없음
     */
    private function runUpgrade(): void
    {
        (new Upgrade_1_4_3)->run(new UpgradeContext('1.4.2', '1.4.3', '1.4.3', 'extension-upgrade'));
    }
}
