<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\TimeSale;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleLimitExceededException;
use Modules\Sirsoft\Ecommerce\Models\DiscountUsage;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\DiscountUsageService;
use Modules\Sirsoft\Ecommerce\Services\OrderCalculationService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 타임세일 한정 수량 동시성 (계획 8절 TimeSaleTest 「한정 수량 동시성(두 트랜잭션)」, S14).
 *
 * 시험 격리 트랜잭션 안의 행은 다른 연결에서 보이지 않으므로, 이 시험만 별도 DB 연결 두 개(race_a·race_b)로 준비물을
 * 커밋해 두고 두 트랜잭션을 실제로 겹친다. 만든 행은 끝에서 같은 연결로 지운다(시험 DB 에 남기지 않는다).
 */
class TimeSaleQuotaConcurrencyTest extends ModuleTestCase
{
    /**
     * 한정 수량 1 인 세일에서 두 트랜잭션이 동시에 마지막 1개를 원장에 올리면 — 먼저 잠근 쪽이 커밋할 때까지 다른 쪽은 세일 상품 줄 잠금에서
     * 기다리고(잠금 대기 초과), 먼저 쪽이 커밋한 뒤 다시 시도하면 남은 수량 0 으로 거절된다. 활성 원장은 1행뿐이다.
     *
     * @scenario case=limited_quota_two_transactions
     *
     * @effects limited_quota_two_transactions
     *
     * @return void 반환값 없음
     */
    public function test_limited_quota_holds_across_two_concurrent_transactions(): void
    {
        $base = config('database.connections.'.config('database.default'));
        config(['database.connections.race_a' => $base, 'database.connections.race_b' => $base]);
        $a = DB::connection('race_a');
        $b = DB::connection('race_b');
        $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $default = DB::getDefaultConnection();
        $ledger = app(DiscountUsageService::class);
        $sale = null;
        $product = null;

        try {
            // 준비물 — race_a 연결로 커밋한다 (모델 이벤트 없이: 활동 기록·캐시 부수효과를 남기지 않는다)
            DB::setDefaultConnection('race_a');
            [$product, $option, $sale] = Model::withoutEvents(function () {
                $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000, 'tax_status' => 'taxable']);
                $option = ProductOptionFactory::new()->forProduct($product)->create(['price_adjustment' => 0, 'stock_quantity' => 100, 'is_default' => true]);
                $sale = TimeSale::create([
                    'name' => ['ko' => '동시성 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true,
                    'quota_mode' => 'limited', 'sold_out_action' => 'end_sale', 'per_user_limit' => null, 'allow_guest' => true, 'exclusive' => true,
                ]);
                TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000, 'quota' => 1]);

                return [$product, $option, $sale];
            });
            /** @var ProductOption $option */
            $result = app(OrderCalculationService::class)->calculate(new CalculationInput(
                items: [new CalculationItem(productId: $option->product_id, productOptionId: $option->id, quantity: 1)],
            ));
            $this->assertSame(2000, $result->summary->saleDiscount, '세일가가 붙은 계산');

            // 트랜잭션 1 — 마지막 1개를 원장에 올리고 아직 커밋하지 않는다
            $a->beginTransaction();
            $ledger->recordForOrder(990001, $result, [], null, 'first@example.com');

            // 트랜잭션 2 — 같은 세일 상품 줄 잠금에서 기다리다 대기 초과로 끝난다 (먼저 쪽의 미커밋 원장을 건너뛰지 않는다)
            DB::setDefaultConnection('race_b');
            $b->beginTransaction();
            try {
                $ledger->recordForOrder(990002, $result, [], null, 'second@example.com');
                $this->fail('먼저 잠근 트랜잭션이 끝나기 전에 두 번째 트랜잭션이 원장을 올렸다');
            } catch (QueryException $e) {
                $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0), '잠금 대기 초과여야 한다: '.$e->getMessage());
            }
            $b->rollBack();

            // 트랜잭션 1 커밋 → 트랜잭션 2 재시도는 남은 수량 0 으로 거절
            $a->commit();
            $b->beginTransaction();
            try {
                $ledger->recordForOrder(990002, $result, [], null, 'second@example.com');
                $this->fail('한정 수량을 넘겨 원장이 올라갔다');
            } catch (TimeSaleLimitExceededException $e) {
                $this->assertSame('quota', $e->getLimitType());
            }
            $b->rollBack();

            $this->assertSame(1, DiscountUsage::query()->where('rule_id', $sale->id)->where('status', DiscountUsage::STATUS_ACTIVE)->count(), '활성 원장은 1행');
        } finally {
            foreach ([$a, $b] as $connection) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }
            if ($sale !== null) {
                $a->table((new DiscountUsage)->getTable())->where('rule_id', $sale->id)->delete();
                $a->table((new TimeSaleProduct)->getTable())->where('time_sale_id', $sale->id)->delete();
                $a->table((new TimeSale)->getTable())->where('id', $sale->id)->delete();
            }
            if ($product !== null) {
                $a->table((new ProductOption)->getTable())->where('product_id', $product->id)->delete();
                $a->table((new Product)->getTable())->where('id', $product->id)->delete();
            }
            DB::setDefaultConnection($default);
            DB::purge('race_a');
            DB::purge('race_b');
        }
    }
}
