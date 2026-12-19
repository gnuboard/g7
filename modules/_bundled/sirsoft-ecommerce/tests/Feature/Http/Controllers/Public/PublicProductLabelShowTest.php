<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\LabelsProducts;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 공개 라벨 정보 — 라벨 목록 화면의 머리 줄과 목록의 라벨 칩 줄
 *
 * @scenario-manifest tests/scenarios/public-label-products.yaml
 */
class PublicProductLabelShowTest extends ModuleTestCase
{
    use LabelsProducts;

    /** 공개 라벨 주소 */
    private const BASE = '/api/modules/sirsoft-ecommerce/product-labels';

    /**
     * 비회원 역할 캐시를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 사용 중인 라벨은 주소 이름·현재 언어 이름·색만 나온다
     *
     * @scenario case=label_show
     *
     * @effects label_info_public_fields
     *
     * @return void 반환값 없음
     */
    public function test_active_label_is_returned_in_locale(): void
    {
        $this->makeLabel('new');

        $show = fn (string $locale) => $this->withHeaders(['Accept-Language' => $locale])->getJson(self::BASE.'/new')->assertOk()->json('data');

        $this->assertSame(['slug' => 'new', 'name' => 'new 라벨', 'color' => '#123456'], $show('ko'));
        $this->assertSame('new label', $show('en')['name']);
    }

    /**
     * 꺼졌거나 없는 라벨은 404
     *
     * @scenario case=label_show_missing
     *
     * @effects disabled_label_not_found
     *
     * @return void 반환값 없음
     */
    public function test_disabled_and_unknown_label_is_not_found(): void
    {
        $this->makeLabel('off', 1, false);

        $this->getJson(self::BASE.'/off')->assertNotFound();
        $this->getJson(self::BASE.'/no-such')->assertNotFound();
    }

    /**
     * 칩 줄 라벨: 켜져 있고 유효한 연결이 보이는 상품에 있는 것만, 라벨 순서대로
     *
     * @scenario case=label_index
     *
     * @effects label_list_in_use_only
     *
     * @return void 반환값 없음
     */
    public function test_index_lists_only_labels_in_use_in_label_order(): void
    {
        $onSale = Product::factory()->onSale()->create();
        $this->attachLabel($onSale, $this->makeLabel('second', 2));
        $this->attachLabel($onSale, $this->makeLabel('first', 1), -1, 1);
        $this->attachLabel(Product::factory()->soldOut()->create(), $this->makeLabel('sold-out', 3));
        $this->attachLabel($onSale, $this->makeLabel('off', 0, false));
        $this->attachLabel($onSale, $this->makeLabel('expired', 0), -7, -1);
        $this->attachLabel($onSale, $this->makeLabel('scheduled', 0), 1, 7);
        $this->attachLabel(Product::factory()->suspended()->create(), $this->makeLabel('suspended', 0));
        $this->attachLabel(Product::factory()->hidden()->create(), $this->makeLabel('hidden', 0));
        $this->makeLabel('unused', 0);

        $this->assertSame(['first', 'second', 'sold-out'], array_column($this->getJson(self::BASE)->assertOk()->json('data'), 'slug'));
    }
}
