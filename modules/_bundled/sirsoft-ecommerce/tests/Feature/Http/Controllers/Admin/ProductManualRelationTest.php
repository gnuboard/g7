<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductRelation;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 상품 수정 — 관련상품 직접 지정 저장
 *
 * 줄을 보낸 순서로 갈아 끼우고, 「서로 연결」 줄은 상대 상품에도 붙였다가 풀면 그 상대 줄만 지운다.
 *
 * @scenario-manifest tests/scenarios/product-manual-relations.yaml
 */
class ProductManualRelationTest extends ModuleTestCase
{
    /** 관리자 상품 API 접두 */
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/products';

    /**
     * 상품 수정 권한을 가진 관리자로 요청한다.
     *
     * @param  Product  $product  수정할 상품
     * @param  array<int, array<string, mixed>>  $rows  관련상품 줄
     * @return TestResponse 응답
     */
    private function save(Product $product, array $rows): TestResponse
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.update', 'sirsoft-ecommerce.products.read']);

        return $this->actingAs($admin)->putJson(self::BASE.'/'.$product->id, ['product_code' => $product->product_code, 'related_products' => $rows]);
    }

    /**
     * 상품의 관련상품 줄을 [관련상품 ID => 서로 연결] 로 순서대로 읽는다.
     *
     * @param  Product  $product  기준 상품
     * @return array<int, bool> 줄
     */
    private function rows(Product $product): array
    {
        return ProductRelation::query()->where('product_id', $product->id)->orderBy('sort_order')->get()
            ->mapWithKeys(fn ($row) => [$row->related_product_id => (bool) $row->is_mutual])->all();
    }

    /**
     * 보낸 순서대로 저장되고 응답에 같은 순서로 실린다
     *
     * @scenario case=save_order
     *
     * @effects manual_relations_saved_in_order
     *
     * @return void 반환값 없음
     */
    public function test_saves_in_sent_order(): void
    {
        [$base, $a, $b, $c] = Product::factory()->count(4)->create()->all();

        $response = $this->save($base, [
            ['product_id' => $c->id, 'is_mutual' => false],
            ['product_id' => $a->id, 'is_mutual' => false],
            ['product_id' => $b->id, 'is_mutual' => false],
        ])->assertOk();

        $this->assertSame([$c->id, $a->id, $b->id], array_keys($this->rows($base)));
        $this->assertSame([$c->id, $a->id, $b->id], array_column($response->json('data.related_products'), 'product_id'));
    }

    /**
     * 21개·자기 자신·같은 상품 두 번은 422
     *
     * @scenario case=validation
     *
     * @effects manual_relations_validated
     *
     * @return void 반환값 없음
     */
    public function test_rejects_over_limit_self_and_duplicates(): void
    {
        $base = Product::factory()->create();
        $others = Product::factory()->count(21)->create();

        $this->save($base, $others->map(fn ($p) => ['product_id' => $p->id])->all())
            ->assertStatus(422)->assertJsonValidationErrors('related_products');
        $this->save($base, [['product_id' => $base->id]])
            ->assertStatus(422)->assertJsonValidationErrors('related_products.0.product_id');
        $this->save($base, [['product_id' => $others[0]->id], ['product_id' => $others[0]->id]])
            ->assertStatus(422);
        $this->assertSame([], $this->rows($base));
    }

    /**
     * 「서로 연결」 체크는 상대 상품 끝에 붙고, 풀면 상대 줄만 지운다
     *
     * @scenario case=mutual
     *
     * @effects manual_relations_mutual_sync
     *
     * @return void 반환값 없음
     */
    public function test_mutual_creates_and_removes_counterpart(): void
    {
        [$base, $a, $b, $x] = Product::factory()->count(4)->create()->all();
        // 상대 a 에는 이미 직접 고른 x 가 있다 — 이 상품은 그 뒤에 붙어야 한다
        ProductRelation::query()->create(['product_id' => $a->id, 'related_product_id' => $x->id, 'sort_order' => 0, 'is_mutual' => false]);

        $this->save($base, [['product_id' => $a->id, 'is_mutual' => true], ['product_id' => $b->id, 'is_mutual' => false]])->assertOk();

        $this->assertSame([$x->id => false, $base->id => true], $this->rows($a));
        $this->assertSame([], $this->rows($b));

        // 체크를 풀면 a 쪽에 붙었던 줄만 지운다(직접 고른 x 는 남는다)
        $this->save($base, [['product_id' => $a->id, 'is_mutual' => false]])->assertOk();
        $this->assertSame([$x->id => false], $this->rows($a));

        // 다시 체크하고 줄째로 빼도 상대 줄이 지워진다
        $this->save($base, [['product_id' => $a->id, 'is_mutual' => true]])->assertOk();
        $this->save($base, [])->assertOk();
        $this->assertSame([$x->id => false], $this->rows($a));
        $this->assertSame([], $this->rows($base));
    }

    /**
     * 상대가 이미 20개면 상대 줄을 만들지 않고 안내 문구를 싣는다
     *
     * @scenario case=mutual_limit
     *
     * @effects manual_relations_mutual_sync
     *
     * @return void 반환값 없음
     */
    public function test_mutual_skips_full_counterpart(): void
    {
        $base = Product::factory()->create();
        $full = Product::factory()->create();
        foreach (Product::factory()->count(20)->create() as $i => $p) {
            ProductRelation::query()->create(['product_id' => $full->id, 'related_product_id' => $p->id, 'sort_order' => $i, 'is_mutual' => false]);
        }

        $response = $this->save($base, [['product_id' => $full->id, 'is_mutual' => true]])->assertOk();

        $this->assertCount(20, $this->rows($full));
        $this->assertArrayNotHasKey($base->id, $this->rows($full));
        $this->assertStringContainsString('1', (string) $response->json('message'));
    }

    /**
     * 키를 보내지 않은 수정은 지정을 건드리지 않는다
     *
     * @scenario case=key_absent
     *
     * @effects manual_relations_saved_in_order
     *
     * @return void 반환값 없음
     */
    public function test_absent_key_keeps_relations(): void
    {
        [$base, $a] = Product::factory()->count(2)->create()->all();
        $this->save($base, [['product_id' => $a->id]])->assertOk();

        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.update']);
        $this->actingAs($admin)->putJson(self::BASE.'/'.$base->id, ['product_code' => $base->product_code, 'name' => ['ko' => '이름만 바꿈']])->assertOk();

        $this->assertSame([$a->id => false], $this->rows($base));
    }

    /**
     * 상품을 지우면 양쪽 줄이 모두 정리되고, 삭제 가능 확인에 지정 수가 실린다
     *
     * @scenario case=delete
     *
     * @effects manual_relations_cleaned_on_delete
     *
     * @return void 반환값 없음
     */
    public function test_delete_cleans_both_directions(): void
    {
        [$base, $a, $b] = Product::factory()->count(3)->create()->all();
        $this->save($base, [['product_id' => $a->id, 'is_mutual' => true]])->assertOk();
        ProductRelation::query()->create(['product_id' => $b->id, 'related_product_id' => $base->id, 'sort_order' => 0, 'is_mutual' => false]);

        $this->assertSame(1, app(ProductService::class)->checkCanDelete($base)['relatedData']['manualRelations']);

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.products.delete']));
        app(ProductService::class)->delete($base);

        $this->assertSame(0, ProductRelation::query()->where('product_id', $base->id)->orWhere('related_product_id', $base->id)->count());
    }

    /**
     * 관리자 상세 응답에 지정 목록과 상태가 실린다
     *
     * @scenario case=admin_show
     *
     * @effects manual_relations_saved_in_order
     *
     * @return void 반환값 없음
     */
    public function test_admin_show_includes_related_products(): void
    {
        $base = Product::factory()->create();
        $suspended = Product::factory()->suspended()->create();
        $this->save($base, [['product_id' => $suspended->id, 'is_mutual' => true]])->assertOk();

        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);
        $row = $this->actingAs($admin)->getJson(self::BASE.'/'.$base->id)->assertOk()->json('data.related_products.0');

        $this->assertSame($suspended->id, $row['product_id']);
        $this->assertSame('suspended', $row['sales_status']);
        $this->assertFalse($row['is_listable']);
        $this->assertTrue($row['is_mutual']);
    }
}
