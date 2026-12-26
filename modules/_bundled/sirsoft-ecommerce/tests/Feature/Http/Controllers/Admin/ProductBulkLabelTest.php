<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Enums\ScopeType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\LabelsProducts;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 여러 상품에 라벨 붙이기·떼기 `PATCH admin/products/bulk-labels`
 *
 * @scenario-manifest tests/scenarios/bulk-product-labels.yaml
 */
class ProductBulkLabelTest extends ModuleTestCase
{
    use LabelsProducts;

    /** 일괄 라벨 주소 */
    private const URL = '/api/modules/sirsoft-ecommerce/admin/products/bulk-labels';

    private User $admin;

    private ProductLabel $new;

    private ProductLabel $sale;

    /**
     * 상품 수정 권한 관리자와 라벨 2개를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createAdminUser(['sirsoft-ecommerce.products.read', 'sirsoft-ecommerce.products.update']);
        $this->new = $this->makeLabel('new', 1);
        $this->sale = $this->makeLabel('sale', 2);
    }

    /**
     * 붙이기: 없던 쌍은 만들고 있던 쌍은 기간만 바꾸며 고르지 않은 라벨은 그대로다
     *
     * @scenario case=attach
     *
     * @effects bulk_attach_creates_and_overwrites, bulk_label_leaves_others
     *
     * @return void 반환값 없음
     */
    public function test_attach_creates_missing_and_overwrites_period(): void
    {
        $fresh = Product::factory()->onSale()->create();
        $had = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new, -7, -1), $this->sale, -3, 3);

        $this->send(['ids' => [$fresh->id, $had->id], 'label_ids' => [$this->new->id], 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'])
            ->assertOk()
            ->assertJsonPath('data', ['attached' => 1, 'updated' => 1, 'detached' => 0, 'requested_count' => 2]);

        $this->assertSame([[$this->new->id, '2026-12-01', '2026-12-31']], $this->rows($fresh));
        $this->assertSame([
            [$this->new->id, '2026-12-01', '2026-12-31'],
            [$this->sale->id, $this->siteDay(-3), $this->siteDay(3)],
        ], $this->rows($had));
    }

    /**
     * 붙이기: 기간을 비우면 상시, 같은 쌍이 두 줄이면 한 줄만 남는다
     *
     * @scenario case=attach_duplicate_rows
     *
     * @effects bulk_attach_collapses_duplicates
     *
     * @return void 반환값 없음
     */
    public function test_attach_collapses_duplicate_rows_and_clears_period(): void
    {
        $product = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new, -7, -1), $this->new, 1, 7);

        $this->send(['ids' => [$product->id, $product->id], 'label_ids' => [$this->new->id, $this->sale->id]])
            ->assertOk()
            ->assertJsonPath('data', ['attached' => 1, 'updated' => 1, 'detached' => 0, 'requested_count' => 1]);

        $this->assertSame([[$this->new->id, null, null], [$this->sale->id, null, null]], $this->rows($product));
    }

    /**
     * 떼기: 고른 라벨만 사라지고 기간 값은 보지 않는다
     *
     * @scenario case=detach
     *
     * @effects bulk_detach_selected_only, bulk_label_leaves_others
     *
     * @return void 반환값 없음
     */
    public function test_detach_removes_only_selected_labels(): void
    {
        $both = $this->attachLabel($this->attachLabel(Product::factory()->onSale()->create(), $this->new, -7, -1), $this->sale);
        $none = Product::factory()->onSale()->create();

        $this->send(['ids' => [$both->id, $none->id], 'action' => 'detach', 'label_ids' => [$this->new->id], 'start_date' => '2026-12-31', 'end_date' => '2026-12-01'])
            ->assertOk()
            ->assertJsonPath('data', ['attached' => 0, 'updated' => 0, 'detached' => 1, 'requested_count' => 2]);

        $this->assertSame([[$this->sale->id, null, null]], $this->rows($both));
    }

    /**
     * 받지 않는 값은 422 이고 아무것도 바뀌지 않는다
     *
     * @param  array<string, mixed>  $override  요청에서 바꿀 값
     * @param  string  $field  문구가 붙는 칸
     *
     * @scenario case=invalid
     *
     * @effects bulk_label_rejects_invalid
     *
     * @return void 반환값 없음
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_payload_is_rejected(array $override, string $field): void
    {
        $product = Product::factory()->onSale()->create();

        $response = $this->send([...['ids' => [$product->id], 'label_ids' => [$this->new->id]], ...$override])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        // 창에 그대로 보이는 문구다 — 언어 키가 풀리지 않은 채 나가면 안 된다
        $this->assertStringNotContainsString('::', $response->json('errors')[$field][0]);
        $this->assertSame([], $this->rows($product));
    }

    /**
     * 받지 않는 요청 값
     *
     * @return array<string, array{0: array<string, mixed>, 1: string}> 바꿀 값과 칸
     */
    public static function invalidPayloads(): array
    {
        return [
            '라벨 11개' => [['label_ids' => range(1, 11)], 'label_ids'],
            '라벨 없음' => [['label_ids' => []], 'label_ids'],
            '없는 라벨' => [['label_ids' => [999999]], 'label_ids.0'],
            '없는 상품' => [['ids' => [999999]], 'ids.0'],
            '상품 없음' => [['ids' => []], 'ids'],
            '종료가 시작보다 앞' => [['start_date' => '2026-12-31', 'end_date' => '2026-12-01'], 'end_date'],
            '다른 동작' => [['action' => 'sync'], 'action'],
        ];
    }

    /**
     * 수정 권한이 없으면 403
     *
     * @scenario case=denied
     *
     * @effects bulk_label_guarded
     *
     * @return void 반환값 없음
     */
    public function test_requires_update_permission(): void
    {
        $product = Product::factory()->onSale()->create();
        $this->admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);

        $this->send(['ids' => [$product->id], 'label_ids' => [$this->new->id]])->assertForbidden();
        $this->assertSame([], $this->rows($product));
    }

    /**
     * 「내 것만」 범위인 관리자는 남의 상품이 하나라도 섞이면 전부 거부된다
     *
     * @scenario case=denied
     *
     * @effects bulk_label_guarded
     *
     * @return void 반환값 없음
     */
    public function test_out_of_scope_product_rejects_whole_request(): void
    {
        $permission = Permission::where('identifier', 'sirsoft-ecommerce.products.update')->firstOrFail();
        $permission->update(['resource_route_key' => 'product', 'owner_key' => 'created_by']);
        $this->admin->roles()->get()->each(fn ($role) => $role->permissions()->updateExistingPivot($permission->id, ['scope_type' => ScopeType::Self->value]));
        $mine = Product::factory()->onSale()->create(['created_by' => $this->admin->id]);
        $others = Product::factory()->onSale()->create(['created_by' => User::factory()->create()->id]);

        $this->send(['ids' => [$mine->id, $others->id], 'label_ids' => [$this->new->id]])->assertForbidden();
        $this->assertSame([], $this->rows($mine));

        $this->send(['ids' => [$mine->id], 'label_ids' => [$this->new->id]])->assertOk();
        $this->assertCount(1, $this->rows($mine));
    }

    /**
     * 상품마다 붙이기·떼기 활동 기록이 남는다
     *
     * @scenario case=activity_log
     *
     * @effects bulk_label_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_activity_log_is_written_per_product(): void
    {
        $ids = Product::factory()->onSale()->count(2)->create()->pluck('id')->all();
        $count = fn (string $action) => DB::table('activity_logs')->where('action', $action)->whereIn('loggable_id', $ids)->count();

        $this->send(['ids' => $ids, 'label_ids' => [$this->new->id]])->assertOk();
        $this->send(['ids' => $ids, 'action' => 'detach', 'label_ids' => [$this->new->id]])->assertOk();

        $this->assertSame(2, $count('product.bulk_label_attach'));
        $this->assertSame(2, $count('product.bulk_label_detach'));
    }

    /**
     * 일괄 라벨 요청을 보낸다 (동작 기본값은 붙이기)
     *
     * @param  array<string, mixed>  $data  요청 본문
     * @return TestResponse 응답
     */
    private function send(array $data): TestResponse
    {
        return $this->actingAs($this->admin)->patchJson(self::URL, $data + ['action' => 'attach']);
    }

    /**
     * 상품의 라벨 연결 행 (라벨 번호 순)
     *
     * @param  Product  $product  상품
     * @return array<int, array{0: int, 1: string|null, 2: string|null}> [라벨, 시작일, 종료일]
     */
    private function rows(Product $product): array
    {
        return ProductLabelAssignment::where('product_id', $product->id)->orderBy('label_id')->orderBy('id')->get()
            ->map(fn (ProductLabelAssignment $row) => [$row->label_id, $row->start_date?->format('Y-m-d'), $row->end_date?->format('Y-m-d')])
            ->all();
    }
}
