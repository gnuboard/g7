<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\LabelsProducts;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 상품 목록의 라벨 검색 조건 `label_ids[]`(예전 `label_id`)와 행마다 붙은 라벨(`label_assignments`)
 *
 * @scenario-manifest tests/scenarios/bulk-product-labels.yaml
 */
class AdminProductListLabelFilterTest extends ModuleTestCase
{
    use LabelsProducts;

    /** 관리자 상품 목록 주소 */
    private const LIST = '/api/modules/sirsoft-ecommerce/admin/products';

    private User $admin;

    /**
     * 상품 조회 권한을 가진 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);
    }

    /**
     * 기간이 끝났거나 아직이거나 라벨이 꺼져 있어도 붙어 있는 상품은 모두 나온다
     *
     * @scenario case=filter_any_assignment
     *
     * @effects admin_label_filter_ignores_period_and_state
     *
     * @return void 반환값 없음
     */
    public function test_filters_by_label_regardless_of_period_and_state(): void
    {
        $new = $this->makeLabel('new', 1);
        $off = $this->makeLabel('off', 2, false);
        $current = $this->attachLabel(Product::factory()->onSale()->create(), $new);
        $expired = $this->attachLabel(Product::factory()->onSale()->create(), $new, -7, -1);
        $scheduled = $this->attachLabel(Product::factory()->suspended()->create(), $new, 1, 7);
        $disabled = $this->attachLabel(Product::factory()->onSale()->create(), $off);
        Product::factory()->onSale()->create();

        $this->assertEqualsCanonicalizing([$current->id, $expired->id, $scheduled->id], $this->ids('?label_id='.$new->id));
        $this->assertSame([$disabled->id], $this->ids('?label_id='.$off->id));
        $this->assertCount(5, $this->ids(''));
        $this->assertCount(5, $this->ids('?label_id='));
    }

    /**
     * 없는 라벨 번호와 숫자가 아닌 값은 422
     *
     * @scenario case=filter_invalid
     *
     * @effects admin_label_filter_rejects_unknown
     *
     * @return void 반환값 없음
     */
    public function test_unknown_label_is_rejected(): void
    {
        foreach (['999999', 'abc'] as $value) {
            $this->actingAs($this->admin)->getJson(self::LIST.'?label_id='.$value)->assertUnprocessable()->assertJsonValidationErrors('label_id');
        }
    }

    /**
     * 라벨을 여럿 고르면 고른 라벨이 모두 붙은 상품만 남는다 — 예전 한 개짜리 `label_id` 도 같은 목록에 합쳐진다
     *
     * @scenario case=filter_any_assignment
     *
     * @effects admin_label_filter_requires_all_selected
     *
     * @return void 반환값 없음
     */
    public function test_several_labels_require_every_one(): void
    {
        $new = $this->makeLabel('new', 1);
        $sale = $this->makeLabel('sale', 2);
        $off = $this->makeLabel('off', 3, false);
        $both = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $new), $sale, -7, -1);
        $all = $this->attachLabel($this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $new), $sale), $off);
        $onlyNew = $this->attachLabel(Product::factory()->onSale()->create(), $new);
        $this->attachLabel(Product::factory()->onSale()->create(), $sale);

        $this->assertEqualsCanonicalizing([$both->id, $all->id], $this->ids("?label_ids[]={$new->id}&label_ids[]={$sale->id}"));
        $this->assertSame([$all->id], $this->ids("?label_ids[]={$new->id}&label_ids[]={$sale->id}&label_ids[]={$off->id}"));
        $this->assertEqualsCanonicalizing([$both->id, $all->id, $onlyNew->id], $this->ids("?label_ids[]={$new->id}"));
        // 같은 라벨을 두 번 보내도 한 번과 같다
        $this->assertEqualsCanonicalizing([$both->id, $all->id, $onlyNew->id], $this->ids("?label_ids[]={$new->id}&label_ids[]={$new->id}"));
        // 예전 주소와 섞여도 모두 붙은 상품만
        $this->assertEqualsCanonicalizing([$both->id, $all->id], $this->ids("?label_id={$new->id}&label_ids[]={$sale->id}"));
    }

    /**
     * 내보내기 대상도 목록과 같은 라벨 조건(모두 붙은 상품)을 탄다 — 화면 건수와 파일 행 수가 어긋나지 않는다
     *
     * @scenario case=filter_any_assignment
     *
     * @effects admin_label_filter_requires_all_selected
     *
     * @return void 반환값 없음
     */
    public function test_export_uses_the_same_label_condition(): void
    {
        $new = $this->makeLabel('new', 1);
        $sale = $this->makeLabel('sale', 2);
        $both = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $new), $sale);
        $this->attachLabel(Product::factory()->onSale()->create(), $new);

        $ids = app(ProductRepositoryInterface::class)
            ->newExportQuery(['label_ids' => [(string) $new->id, (string) $sale->id]], null, $this->admin)
            ->pluck('id')->all();

        $this->assertSame([$both->id], $ids);
        $this->assertSame([$both->id], $this->ids("?label_ids[]={$new->id}&label_ids[]={$sale->id}"));
    }

    /**
     * 여러 라벨 조건 — 배열이 아니거나 없는 라벨이거나 11개 이상이면 422
     *
     * @scenario case=filter_invalid
     *
     * @effects admin_label_filter_rejects_unknown
     *
     * @return void 반환값 없음
     */
    public function test_invalid_label_list_is_rejected(): void
    {
        $label = $this->makeLabel('new', 1);
        $this->actingAs($this->admin);
        $this->getJson(self::LIST.'?label_ids=abc')->assertUnprocessable()->assertJsonValidationErrors('label_ids');
        $this->getJson(self::LIST."?label_ids[]={$label->id}&label_ids[]=999999")->assertUnprocessable()->assertJsonValidationErrors('label_ids.1');
        $this->getJson(self::LIST.'?label_ids[]=abc')->assertUnprocessable()->assertJsonValidationErrors('label_ids.0');

        $eleven = implode('&', array_map(fn ($i) => 'label_ids[]='.$this->makeLabel('many-'.$i, 10 + $i)->id, range(1, 11)));
        $this->getJson(self::LIST.'?'.$eleven)->assertUnprocessable()->assertJsonValidationErrors('label_ids');
    }

    /**
     * 행마다 붙은 라벨 전부가 라벨 관리 순서대로 상태와 함께 실린다 — 검색 조건과 같은 기준
     *
     * @scenario case=list_row_labels
     *
     * @effects admin_list_row_shows_all_attached_labels
     *
     * @return void 반환값 없음
     */
    public function test_rows_carry_every_attached_label_with_state(): void
    {
        $second = $this->makeLabel('second', 2);
        $first = $this->makeLabel('first', 1);
        $off = $this->makeLabel('off', 3, false);
        $product = Product::factory()->onSale()->create();
        $this->attachLabel($product, $second, -7, -1);
        $this->attachLabel($product, $first, 1, 7);
        $this->attachLabel($product, $off);
        $bare = Product::factory()->onSale()->create();

        $rows = collect($this->actingAs($this->admin)->getJson(self::LIST)->assertOk()->json('data.data'))->keyBy('id');

        $assignments = $rows[$product->id]['label_assignments'];
        $this->assertSame(['first', 'second', 'off'], array_column($assignments, 'slug'));
        $this->assertSame(['scheduled', 'ended', 'active'], array_column($assignments, 'period_status'));
        $this->assertSame([true, true, false], array_column($assignments, 'is_active'));
        $this->assertSame($first->color, $assignments[0]['color']);
        $this->assertSame($first->getLocalizedName(), $assignments[0]['name']);
        $this->assertSame($first->id, $assignments[0]['label_id']);
        $this->assertSame([], $rows[$bare->id]['label_assignments']);
    }

    /**
     * 행 수가 늘어도 라벨을 읽는 질의 수는 늘지 않는다
     *
     * @scenario case=list_row_labels
     *
     * @effects admin_list_row_labels_eager_loaded
     *
     * @return void 반환값 없음
     */
    public function test_row_labels_do_not_add_queries_per_row(): void
    {
        $label = $this->makeLabel('new', 1);
        $this->attachLabel(Product::factory()->onSale()->create(), $label);
        // 첫 호출은 권한·통계 캐시를 채우는 질의가 섞인다 — 한 번 데운 뒤 같은 조건에서 견준다
        $this->countListQueries();
        $few = $this->countListQueries();

        foreach (range(1, 5) as $i) {
            $this->attachLabel(Product::factory()->onSale()->create(), $this->makeLabel('extra-'.$i, 10 + $i));
        }

        $this->assertSame($few, $this->countListQueries());
    }

    /**
     * 목록 한 번을 읽는 데 쓴 질의 수
     *
     * @return int 질의 수
     */
    private function countListQueries(): int
    {
        $this->actingAs($this->admin);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::LIST)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * 목록 응답의 상품 ID
     *
     * @param  string  $query  쿼리
     * @return array<int, int> 상품 ID
     */
    private function ids(string $query): array
    {
        return array_column($this->actingAs($this->admin)->getJson(self::LIST.$query)->assertOk()->json('data.data'), 'id');
    }
}
