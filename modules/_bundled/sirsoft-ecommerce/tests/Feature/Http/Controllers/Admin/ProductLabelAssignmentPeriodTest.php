<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\User;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Models\ProductLabelAssignment;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품에 붙인 라벨의 기간이 저장되고, 예정·만료 연결이 상품 저장으로 사라지지 않는지
 *
 * @scenario-manifest tests/scenarios/product-label-fixes.yaml
 */
class ProductLabelAssignmentPeriodTest extends ModuleTestCase
{
    /** 관리자 상품 API 접두 */
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/products/';

    private User $admin;

    private Product $product;

    private ProductLabel $label;

    /**
     * 관리자·상품·라벨을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();

        $this->admin = $this->createAdminUser([
            'sirsoft-ecommerce.products.read',
            'sirsoft-ecommerce.products.update',
        ]);
        $this->product = Product::factory()->onSale()->create();
        $this->label = ProductLabel::create([
            'name' => ['ko' => '신상', 'en' => 'New'],
            'color' => '#FF5733',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    /**
     * 저장 요청의 기간이 표의 두 칸에 그대로 들어간다
     *
     * @scenario case=period_saved
     *
     * @effects label_period_persisted
     *
     * @return void 반환값 없음
     */
    public function test_period_in_request_is_persisted(): void
    {
        $this->actingAs($this->admin)->putJson(self::BASE.$this->product->product_code, [
            'product_code' => $this->product->product_code,
            'label_assignments' => [[
                'label_id' => $this->label->id,
                'start_date' => '2026-12-16',
                'end_date' => '2026-12-18',
            ]],
        ])->assertOk();

        $row = ProductLabelAssignment::where('product_id', $this->product->id)->sole();
        $this->assertSame('2026-12-16', $row->start_date?->toDateString());
        $this->assertSame('2026-12-18', $row->end_date?->toDateString());
    }

    /**
     * 관리자 상세 응답이 예정·만료 연결도 기간과 함께 싣는다
     *
     * @scenario case=admin_response_scheduled_and_expired
     *
     * @effects admin_detail_carries_all_assignments
     *
     * @return void 반환값 없음
     */
    public function test_admin_detail_carries_scheduled_and_expired_assignments(): void
    {
        [$expired, $scheduled] = $this->assignExpiredAndScheduled();

        $rows = collect($this->actingAs($this->admin)
            ->getJson(self::BASE.$this->product->product_code)
            ->assertOk()
            ->json('data.label_assignments'))->keyBy('label_id');

        $this->assertCount(2, $rows);
        $this->assertSame($expired->start_date->toDateString(), $rows[$expired->label_id]['start_date']);
        $this->assertSame($expired->end_date->toDateString(), $rows[$expired->label_id]['end_date']);
        $this->assertSame($scheduled->start_date->toDateString(), $rows[$scheduled->label_id]['start_date']);
        $this->assertSame($scheduled->end_date->toDateString(), $rows[$scheduled->label_id]['end_date']);
        $this->assertArrayNotHasKey('started_at', $rows[$expired->label_id]);
    }

    /**
     * 상세 응답을 그대로 되보내 저장해도 예정·만료 연결이 남는다
     *
     * @scenario case=round_trip
     *
     * @effects scheduled_and_expired_survive_save
     *
     * @return void 반환값 없음
     */
    public function test_saving_admin_response_back_keeps_scheduled_and_expired(): void
    {
        $this->assignExpiredAndScheduled();
        $before = $this->assignmentRows();

        $assignments = $this->actingAs($this->admin)
            ->getJson(self::BASE.$this->product->product_code)
            ->json('data.label_assignments');

        $this->actingAs($this->admin)->putJson(self::BASE.$this->product->product_code, [
            'product_code' => $this->product->product_code,
            'label_assignments' => $assignments,
        ])->assertOk();

        $this->assertCount(2, $before);
        $this->assertSame($before, $this->assignmentRows());
    }

    /**
     * 공개 상세의 뱃지는 여전히 오늘 유효한 것만이다
     *
     * @scenario case=public_detail_current_only
     *
     * @effects public_detail_labels_current_only
     *
     * @return void 반환값 없음
     */
    public function test_public_detail_labels_stay_current_only(): void
    {
        $this->assignExpiredAndScheduled();
        $current = $this->makeLabel('지금', 5);
        $this->product->labelAssignments()->create(['label_id' => $current->id]);

        $labels = $this->getJson('/api/modules/sirsoft-ecommerce/products/'.$this->product->product_code)
            ->assertOk()
            ->json('data.labels');

        $this->assertSame(['지금'], array_column($labels, 'name'));
    }

    /**
     * 만료 연결과 예정 연결을 하나씩 만든다
     *
     * @return array{0: ProductLabelAssignment, 1: ProductLabelAssignment} [만료, 예정]
     */
    private function assignExpiredAndScheduled(): array
    {
        $today = ProductLabelAssignment::siteToday();
        $later = $this->makeLabel('예정', 2);

        return [
            $this->product->labelAssignments()->create([
                'label_id' => $this->label->id,
                'start_date' => date('Y-m-d', strtotime($today.' -7 days')),
                'end_date' => date('Y-m-d', strtotime($today.' -1 day')),
            ])->fresh(),
            $this->product->labelAssignments()->create([
                'label_id' => $later->id,
                'start_date' => date('Y-m-d', strtotime($today.' +1 day')),
                'end_date' => date('Y-m-d', strtotime($today.' +7 days')),
            ])->fresh(),
        ];
    }

    /**
     * 라벨을 하나 만든다
     *
     * @param  string  $name  한국어 이름
     * @param  int  $sort  순서
     * @return ProductLabel 만든 라벨
     */
    private function makeLabel(string $name, int $sort): ProductLabel
    {
        return ProductLabel::create([
            'name' => ['ko' => $name, 'en' => $name],
            'color' => '#111111',
            'is_active' => true,
            'sort_order' => $sort,
        ]);
    }

    /**
     * 이 상품의 연결을 비교하기 쉬운 배열로 읽는다
     *
     * @return array<int, array{0: int, 1: ?string, 2: ?string}> 라벨·시작·종료
     */
    private function assignmentRows(): array
    {
        return ProductLabelAssignment::where('product_id', $this->product->id)
            ->orderBy('label_id')
            ->get()
            ->map(fn ($row) => [(int) $row->label_id, $row->start_date?->toDateString(), $row->end_date?->toDateString()])
            ->all();
    }
}
