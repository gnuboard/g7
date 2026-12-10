<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Contracts;

use App\Extension\HookManager;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\StockChangeLine;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\OptionStock;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Sirsoft\Ecommerce\Exceptions\OptionStockMismatchException;
use Modules\Sirsoft\Ecommerce\Models\OptionStockAdjustment;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OptionStockAdjustmentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\OptionStockAdjustmentRepository;
use Modules\Sirsoft\Ecommerce\Services\Bridge\EcommerceOptionStock;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 옵션 재고 공개 계약(`OptionStock`) 테스트 (공개 #174)
 *
 * 다른 확장이 옵션 재고를 읽고(get) 증감(adjust)할 때 — 멱등 키 재호출 1회 반영, 기대 SKU 불일치 거부, 음수 거부,
 * 상품 재고 동기화, `stock.after_change`(external_adjust) 줄을 확인한다. 멱등 표 마이그레이션 왕복도 확인한다.
 */
class OptionStockTest extends ModuleTestCase
{
    /**
     * 옵션 하나짜리 상품을 만듭니다.
     *
     * @param  int  $stock  옵션 재고
     * @param  string|null  $sku  옵션 SKU
     * @return ProductOption 옵션
     */
    private function makeOption(int $stock = 5, ?string $sku = 'EXT-1'): ProductOption
    {
        $product = Product::factory()->create(['stock_quantity' => $stock, 'has_options' => true]);

        return ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => $stock, 'is_active' => true, 'sku' => $sku]);
    }

    /**
     * get 은 옵션 id·상품 id·SKU·재고·판매 여부를 돌려주고, 없는 옵션은 null 이다.
     *
     * @scenario case=option_stock_get
     *
     * @effects option_stock_get_returns_snapshot
     *
     * @return void 반환값 없음
     */
    public function test_get_returns_snapshot_or_null(): void
    {
        $option = $this->makeOption(5, null);
        $snapshot = app(OptionStock::class)->get((int) $option->id);

        $this->assertSame((int) $option->id, $snapshot->optionId);
        $this->assertSame((int) $option->product_id, $snapshot->productId);
        $this->assertNull($snapshot->sku);
        $this->assertSame(5, $snapshot->stockQuantity);
        $this->assertTrue($snapshot->isActive);
        $this->assertNull(app(OptionStock::class)->get(999999));
    }

    /**
     * adjust 는 증감하고 상품 재고를 맞추며 external_adjust 줄(멱등 키 = eventKey, 사유는 문맥 externalReason)을 낸다.
     * 같은 키 재호출은 다시 반영하지 않고 첫 결과를 replayed 로 돌려준다.
     *
     * @scenario case=option_stock_adjust
     *
     * @effects option_stock_adjust_idempotent_and_emits_external_line
     *
     * @return void 반환값 없음
     */
    public function test_adjust_is_idempotent_and_emits_line(): void
    {
        $option = $this->makeOption(5, 'EXT-1');
        $changes = [];
        HookManager::addAction('sirsoft-ecommerce.stock.after_change', function (array $lines, array $context) use (&$changes) {
            $changes[] = [$lines, $context];
        });

        try {
            $first = app(OptionStock::class)->adjust((int) $option->id, -3, 'acme-pos:sale:1', '매장 판매', 'EXT-1');
            $again = app(OptionStock::class)->adjust((int) $option->id, -3, 'acme-pos:sale:1', '매장 판매', 'EXT-1');
            $plus = app(OptionStock::class)->adjust((int) $option->id, 4, 'acme-pos:return:1', '매장 반품');
        } finally {
            HookManager::clearAction('sirsoft-ecommerce.stock.after_change');
        }

        $this->assertFalse($first->replayed);
        $this->assertSame(2, $first->stockAfter);
        $this->assertTrue($again->replayed);
        $this->assertSame(2, $again->stockAfter, '재호출은 첫 결과');
        $this->assertSame(-3, $again->delta);
        $this->assertSame(6, $plus->stockAfter);
        $this->assertSame(6, (int) $option->fresh()->stock_quantity, '재호출은 반영되지 않는다');
        $this->assertSame(6, (int) Product::find($option->product_id)->stock_quantity, '상품 재고 동기화');

        $this->assertCount(2, $changes, '재호출은 훅도 없다');
        [$lines, $context] = $changes[0];
        $this->assertInstanceOf(StockChangeLine::class, $lines[0]);
        $this->assertSame(StockChangeReason::EXTERNAL_ADJUST, $lines[0]->reason);
        $this->assertSame('acme-pos:sale:1', $lines[0]->eventKey);
        $this->assertSame('EXT-1', $lines[0]->optionSku);
        $this->assertSame('매장 판매', $context['externalReason']);

        // 줄 값 — 계획 「사유마다 줄 수·부호·stockAfter·productId」(외부 조정도 16사유 중 하나)
        $this->assertCount(1, $lines, '조정 1회 = 줄 1개');
        $this->assertSame((int) $option->id, $lines[0]->productOptionId);
        $this->assertSame((int) $option->product_id, $lines[0]->productId, '외부 조정 줄의 상품 ID');
        $this->assertSame(-3, $lines[0]->delta, '차감은 음수 부호');
        $this->assertSame(2, $lines[0]->stockAfter, '조정 뒤 재고 = 5 - 3');
        [$plusLines] = $changes[1];
        $this->assertCount(1, $plusLines);
        $this->assertSame(4, $plusLines[0]->delta, '증가는 양수 부호');
        $this->assertSame(6, $plusLines[0]->stockAfter, '조정 뒤 재고 = 2 + 4');
        $this->assertSame((int) $option->product_id, $plusLines[0]->productId);
        $this->assertSame('acme-pos:return:1', $plusLines[0]->eventKey);
    }

    /**
     * 기대 SKU 가 다르면 OptionStockMismatchException, 결과가 음수면 InsufficientStockException — 둘 다 재고·멱등 기록을 남기지 않는다.
     *
     * @scenario case=option_stock_reject
     *
     * @effects option_stock_adjust_rejects_sku_mismatch_and_negative
     *
     * @return void 반환값 없음
     */
    public function test_adjust_rejects_sku_mismatch_and_negative(): void
    {
        $option = $this->makeOption(2, 'EXT-2');

        try {
            app(OptionStock::class)->adjust((int) $option->id, -1, 'acme:k1', 'x', 'OTHER');
            $this->fail('SKU 불일치가 통과했다');
        } catch (OptionStockMismatchException $e) {
            $this->assertSame('EXT-2', $e->actualSku);
        }

        $this->expectException(InsufficientStockException::class);
        try {
            app(OptionStock::class)->adjust((int) $option->id, -3, 'acme:k2', 'x');
        } finally {
            $this->assertSame(2, (int) $option->fresh()->stock_quantity);
            // 거부된 키는 기록되지 않아 고친 값으로 다시 부를 수 있다
            $retry = app(OptionStock::class)->adjust((int) $option->id, -2, 'acme:k2', 'x');
            $this->assertFalse($retry->replayed);
            $this->assertSame(0, $retry->stockAfter);
        }
    }

    /**
     * 같은 키 동시 호출에서 진 쪽 — 처음 조회 때는 이긴 쪽 기록이 아직 커밋 전이라 안 보이고(스냅샷), 기록을 남기려다
     * UNIQUE 에 걸린다. 그때 첫 결과를 replayed 로 돌려주고 재고는 건드리지 않는다(W6 ⑦).
     *
     * 스냅샷은 「일반 조회는 늘 못 본다」는 저장소로 흉내 낸다 — 이긴 쪽 기록은 실제 행으로 먼저 넣는다.
     *
     * @scenario case=option_stock_adjust
     *
     * @effects option_stock_adjust_idempotent_and_emits_external_line
     *
     * @return void 반환값 없음
     */
    public function test_concurrent_same_key_loser_gets_first_result(): void
    {
        $option = $this->makeOption(5, 'EXT-3');
        $real = app(OptionStockAdjustmentRepositoryInterface::class);
        $real->create(['idempotency_key' => 'acme:race', 'product_option_id' => (int) $option->id, 'delta' => -1, 'reason' => 'first', 'stock_after' => 4]);

        $this->app->instance(OptionStockAdjustmentRepositoryInterface::class, new class(new OptionStockAdjustment) extends OptionStockAdjustmentRepository
        {
            /**
             * 진 쪽 트랜잭션의 스냅샷 — 이긴 쪽 기록이 보이지 않는다.
             *
             * @param  string  $idempotencyKey  멱등 키
             * @return OptionStockAdjustment|null 늘 null
             */
            public function findByKey(string $idempotencyKey): ?OptionStockAdjustment
            {
                return null;
            }
        });

        $result = $this->app->make(EcommerceOptionStock::class)->adjust((int) $option->id, -1, 'acme:race', 'second');

        $this->assertTrue($result->replayed, '진 쪽은 첫 결과를 받는다');
        $this->assertSame(4, $result->stockAfter);
        $this->assertSame(5, (int) $option->fresh()->stock_quantity, '재고는 진 쪽이 건드리지 않는다');
        $this->assertSame(1, OptionStockAdjustment::query()->where('idempotency_key', 'acme:race')->count());
    }

    /**
     * 멱등 표 마이그레이션은 down → down → up → up 왕복이 오류 없이 끝나고 UNIQUE 키가 제자리에 돌아온다.
     *
     * @scenario case=option_stock_migration
     *
     * @effects option_stock_adjustments_migration_round_trip
     *
     * @return void 반환값 없음
     */
    public function test_migration_round_trip(): void
    {
        $migration = require base_path('modules/_bundled/sirsoft-ecommerce/database/migrations/2026_12_07_000001_create_ecommerce_option_stock_adjustments_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('ecommerce_option_stock_adjustments'));
        $migration->down();
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasTable('ecommerce_option_stock_adjustments'));
        $this->assertTrue(Schema::hasIndex('ecommerce_option_stock_adjustments', 'uq_ecosa_idempotency_key'));
        $this->assertTrue(Schema::hasColumns('ecommerce_option_stock_adjustments', ['idempotency_key', 'product_option_id', 'delta', 'reason', 'stock_after', 'created_at']));
    }
}
