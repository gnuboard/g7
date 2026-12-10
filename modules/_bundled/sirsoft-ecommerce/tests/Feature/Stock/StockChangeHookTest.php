<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Stock;

use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\StockChangeLine;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeDirection;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderCancel;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Services\OrderCancellationService;
use Modules\Sirsoft\Ecommerce\Services\OrderOptionService;
use Modules\Sirsoft\Ecommerce\Services\OrderProcessingService;
use Modules\Sirsoft\Ecommerce\Services\ProductOptionService;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Services\RefundExecutionService;
use Modules\Sirsoft\Ecommerce\Services\Stock\StockChangeContext;
use Modules\Sirsoft\Ecommerce\Services\StockService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 재고 변동 훅(`sirsoft-ecommerce.stock.after_change`) 경로별 발화 테스트 (공개 #174)
 *
 * 재고를 바꾸는 모든 경로가 줄 단위 DTO(`StockChangeLine`)를 한 작업당 한 번 내는지, 줄의 부호·변경 후 재고·SKU·
 * 상품 id·멱등 키 형식이 맞는지, 훅이 호출부 트랜잭션 안에서 나는지, 복원 경로에서 `stock.before/after_restore` 가
 * 주문당 한 번 나는지를 고정한다. 재고 쓰기 함수 호출처 전수와 테스트한 경로가 같은지도 대조한다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/stock-change-hook.yaml
 */
class StockChangeHookTest extends ModuleTestCase
{
    /**
     * 잡은 after_change 호출 — [lines, context, transactionLevel]
     *
     * @var array<int, array{0: array<int, StockChangeLine>, 1: array<string, mixed>, 2: int}>
     */
    private array $changes = [];

    /**
     * 잡은 생애 훅 호출 — 훅 이름 => [인자...]
     *
     * @var array<string, array<int, array<int, mixed>>>
     */
    private array $lifecycle = [];

    /**
     * 시험 시작 때의 트랜잭션 깊이 — 시험 격리 트랜잭션이 있어 0 이 아닐 수 있다
     */
    private int $baseLevel = 0;

    /**
     * 생애 훅 이름 목록
     */
    private const LIFECYCLE_HOOKS = [
        'sirsoft-ecommerce.stock.before_restore',
        'sirsoft-ecommerce.stock.after_restore',
        'sirsoft-ecommerce.stock.before_deduct',
        'sirsoft-ecommerce.stock.after_deduct',
    ];

    /**
     * 훅 캡처를 등록합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->baseLevel = DB::transactionLevel();

        HookManager::addAction('sirsoft-ecommerce.stock.after_change', function (array $lines, array $context) {
            $this->changes[] = [$lines, $context, DB::transactionLevel()];
        });

        foreach (self::LIFECYCLE_HOOKS as $hook) {
            HookManager::addAction($hook, function (...$args) use ($hook) {
                $this->lifecycle[$hook][] = $args;
            });
        }
    }

    /**
     * 훅 캡처를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        HookManager::clearAction('sirsoft-ecommerce.stock.after_change');
        foreach (self::LIFECYCLE_HOOKS as $hook) {
            HookManager::clearAction($hook);
        }

        parent::tearDown();
    }

    /**
     * 옵션 하나짜리 상품과 그 옵션을 산 주문 줄을 만듭니다.
     *
     * @param  int  $stock  옵션 재고
     * @param  int  $quantity  주문 수량
     * @param  bool  $deducted  이미 차감했는지
     * @param  string|null  $sku  옵션 SKU
     * @return array{0: Order, 1: OrderOption, 2: ProductOption} 주문·주문 줄·상품 옵션
     */
    private function makeOrderLine(int $stock = 10, int $quantity = 2, bool $deducted = false, ?string $sku = 'SKU-A'): array
    {
        $product = Product::factory()->create(['stock_quantity' => $stock, 'has_options' => true]);
        $option = ProductOption::factory()->create([
            'product_id' => $product->id,
            'stock_quantity' => $stock,
            'is_active' => true,
            'sku' => $sku,
        ]);
        $order = Order::factory()->create();
        $orderOption = OrderOption::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_option_id' => $option->id,
            'quantity' => $quantity,
            'is_stock_deducted' => $deducted,
            'option_status' => OrderStatusEnum::PAYMENT_COMPLETE,
        ]);

        return [$order->load('options'), $orderOption, $option];
    }

    /**
     * 기존 주문에 다른 상품의 옵션을 산 줄을 하나 더 붙입니다 — 여러 줄 묶음(작업당 after_change 1회)을 가리는 데이터.
     *
     * @param  Order  $order  주문
     * @param  int  $stock  옵션 재고
     * @param  int  $quantity  주문 수량
     * @param  bool  $deducted  이미 차감했는지
     * @return array{0: Order, 1: OrderOption, 2: ProductOption} 줄을 다시 읽은 주문·새 주문 줄·새 상품 옵션
     */
    private function addOrderLine(Order $order, int $stock, int $quantity, bool $deducted): array
    {
        $product = Product::factory()->create(['stock_quantity' => $stock, 'has_options' => true]);
        $option = ProductOption::factory()->create([
            'product_id' => $product->id,
            'stock_quantity' => $stock,
            'is_active' => true,
            'sku' => 'SKU-B',
        ]);
        $orderOption = OrderOption::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_option_id' => $option->id,
            'quantity' => $quantity,
            'is_stock_deducted' => $deducted,
            'option_status' => OrderStatusEnum::PAYMENT_COMPLETE,
        ]);

        return [$order->fresh('options'), $orderOption, $option];
    }

    /**
     * 마지막 작업의 after_change 가 한 번이고 그 안에 기대한 옵션들의 줄이 모두 실렸는지 확인합니다.
     *
     * @param  array<int, int>  $optionIds  기대 옵션 id 목록
     * @param  StockChangeReason  $reason  기대 사유
     * @return array<int, StockChangeLine> 줄 목록
     */
    private function assertOneChangeWithLines(array $optionIds, StockChangeReason $reason): array
    {
        $this->assertCount(1, $this->changes, $reason->value.': 여러 줄도 작업당 after_change 1회');
        $lines = $this->changes[0][0];
        $this->assertCount(count($optionIds), $lines, $reason->value.': 한 번의 after_change 에 줄이 모두 실린다');
        $this->assertEqualsCanonicalizing($optionIds, array_map(fn (StockChangeLine $l) => $l->productOptionId, $lines));
        foreach ($lines as $line) {
            $this->assertSame($reason, $line->reason);
        }

        return $lines;
    }

    /**
     * 마지막 after_change 의 유일한 줄을 돌려주고 기본 필드를 확인합니다.
     *
     * @param  StockChangeReason  $reason  기대 사유
     * @param  int  $delta  기대 변동량
     * @param  int  $stockAfter  기대 변경 후 재고
     * @param  ProductOption  $option  대상 옵션
     * @return StockChangeLine 줄
     */
    private function assertSingleLine(StockChangeReason $reason, int $delta, int $stockAfter, ProductOption $option): StockChangeLine
    {
        $this->assertCount(1, $this->changes, 'after_change 는 작업당 한 번');
        [$lines, $context, $level] = $this->changes[0];
        $this->assertCount(1, $lines);
        $line = $lines[0];

        $this->assertInstanceOf(StockChangeLine::class, $line);
        $this->assertSame($reason, $line->reason);
        $this->assertSame($reason->value, $context['reason']);
        $this->assertSame($delta, $line->delta);
        $this->assertSame($stockAfter, $line->stockAfter);
        $this->assertSame($stockAfter, (int) $option->fresh()->stock_quantity, '줄의 변경 후 재고 = DB 재고');
        $this->assertSame((int) $option->id, $line->productOptionId);
        $this->assertSame((int) $option->product_id, $line->productId);
        $this->assertSame($option->sku, $line->optionSku);
        $this->assertGreaterThan($this->baseLevel, $level, '훅은 호출부 트랜잭션 안에서 난다(시험 격리 깊이보다 깊다)');

        return $line;
    }

    /**
     * 주문 차감(order)·결제(payment)·수동 결제(manual_paid)·재활성(reactivate) — 차감 줄과 before/after_deduct.
     *
     * @scenario path=order_deduct
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_deduct_lifecycle_hooks_carry_lines
     *
     * @return void 반환값 없음
     */
    public function test_order_deduct_paths_emit_deduct_lines(): void
    {
        $cases = [
            [StockChangeReason::ORDER, fn (StockService $s, Order $o) => $s->deductStock($o)],
            [StockChangeReason::PAYMENT, fn (StockService $s, Order $o) => $s->deductStock($o, StockChangeContext::of(StockChangeReason::PAYMENT))],
            [StockChangeReason::MANUAL_PAID, fn (StockService $s, Order $o) => $s->deductStockForOptions($o, $o->options, StockChangeContext::of(StockChangeReason::MANUAL_PAID))],
            [StockChangeReason::REACTIVATE, fn (StockService $s, Order $o) => $s->redeductForReactivation($o)],
        ];

        foreach ($cases as [$reason, $run]) {
            $this->changes = [];
            $this->lifecycle = [];
            [$order, , $option] = $this->makeOrderLine(stock: 10, quantity: 2);

            DB::transaction(fn () => $run(app(StockService::class), $order));

            $line = $this->assertSingleLine($reason, -2, 8, $option);
            $this->assertSame(StockChangeDirection::DEDUCT, $line->direction);
            $this->assertSame($order->order_number, $line->orderNumber);
            $this->assertMatchesRegularExpression('/^'.$reason->value.':[0-9a-f-]{36}$/', $line->eventKey);
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_deduct'] ?? []);
            $after = $this->lifecycle['sirsoft-ecommerce.stock.after_deduct'][0] ?? null;
            $this->assertNotNull($after);
            $this->assertSame([$line], $after[1], 'after_deduct 두 번째 인자 = 줄 목록');
            $this->assertSame($reason->value, $after[2]);
        }
    }

    /**
     * 취소·부분취소·환불 복원 — 주문당 before/after_restore 한 쌍과 신청서 기반 멱등 키.
     *
     * @scenario path=cancel_restore
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_restore_lifecycle_hooks_fire_once_per_order
     *
     * @return void 반환값 없음
     */
    public function test_cancel_and_refund_restore_emit_restore_lines_once_per_order(): void
    {
        foreach ([[StockChangeReason::CANCEL, 'cancel'], [StockChangeReason::PARTIAL_CANCEL, 'cancel'], [StockChangeReason::REFUND, 'refund']] as [$reason, $claimType]) {
            $this->changes = [];
            $this->lifecycle = [];
            [$order, $orderOption, $option] = $this->makeOrderLine(stock: 8, quantity: 2, deducted: true);

            DB::transaction(fn () => app(RefundExecutionService::class)->restoreStock(
                $order,
                [['order_option_id' => $orderOption->id, 'cancel_quantity' => 2]],
                new StockChangeContext($reason, $claimType, 77),
            ));

            $line = $this->assertSingleLine($reason, 2, 10, $option);
            $this->assertSame(StockChangeDirection::RESTORE, $line->direction);
            $this->assertSame($claimType.':77:'.$orderOption->id, $line->eventKey);
            $this->assertSame(77, $line->claimId);
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_restore'] ?? []);
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'] ?? []);
            $this->assertSame([$line], $this->lifecycle['sirsoft-ecommerce.stock.after_restore'][0][1]);
            $this->assertSame($reason->value, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'][0][2]);
            $this->assertSame($order->id, $this->lifecycle['sirsoft-ecommerce.stock.before_restore'][0][0]->id);
        }
    }

    /**
     * 취소 서비스 경로 — 전체 취소는 cancel, 일부 수량 취소는 partial_cancel 사유를 취소 서비스가 골라 넘기고,
     * 그 경로에서 복원 생애 훅이 주문당 한 쌍 난다(계획 「호출부에서 cancelType 으로 사유를 정한다」).
     *
     * @scenario path=cancel_service_restore
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_restore_lifecycle_hooks_fire_once_per_order
     *
     * @return void 반환값 없음
     */
    public function test_cancellation_service_picks_cancel_or_partial_cancel_reason(): void
    {
        foreach ([[StockChangeReason::CANCEL, 3], [StockChangeReason::PARTIAL_CANCEL, 1]] as [$reason, $cancelQuantity]) {
            $this->changes = [];
            $this->lifecycle = [];
            // 주문 id 와 취소 신청서 id 가 같은 값으로 나란히 가지 않게 주문을 하나 더 만든다(멱등 키 가운데 값을 가리려고)
            Order::factory()->create();
            [$order, $orderOption, $option] = $this->makeOrderLine(stock: 7, quantity: 3, deducted: true);
            $order->forceFill(['order_status' => OrderStatusEnum::PENDING_PAYMENT, 'total_paid_amount' => 0])->save();
            $orderOption->forceFill(['option_status' => OrderStatusEnum::PENDING_PAYMENT])->save();
            $order = $order->fresh(['options', 'payment', 'shippings']);

            $service = app(OrderCancellationService::class);
            $reason === StockChangeReason::CANCEL
                ? $service->cancelOrder($order, '단순 변심')
                : $service->cancelOrderOptions($order, [['order_option_id' => $orderOption->id, 'cancel_quantity' => $cancelQuantity]], '단순 변심');

            $line = $this->assertSingleLine($reason, $cancelQuantity, 7 + $cancelQuantity, $option);
            $this->assertSame(StockChangeDirection::RESTORE, $line->direction);
            $this->assertSame('cancel', $line->claimType);
            $cancelId = (int) OrderCancel::query()->where('order_id', $order->id)->latest('id')->value('id');
            $this->assertGreaterThan(0, $cancelId, '취소 신청서가 만들어졌다');
            $this->assertSame('cancel:'.$cancelId.':'.$orderOption->id, $line->eventKey, '멱등 키 가운데 값은 취소 신청서 id');
            $this->assertSame($cancelId, $line->claimId, '줄의 claimId 는 취소 신청서 id');
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_restore'] ?? [], '복원 전 훅 주문당 1회');
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'] ?? [], '복원 후 훅 주문당 1회');
            $this->assertSame($reason->value, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'][0][2], '생애 훅 사유 = 취소 서비스가 고른 사유');
        }
    }

    /**
     * 줄 단위 상태 변경 — 전량 취소는 cancel, 분할 취소는 partial_cancel, 신청서 없는 취소의 멱등 키는 `option:{id}:{uuid}`.
     *
     * @scenario path=line_status
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_line_status_cancel_paths(): void
    {
        [, $orderOption, $option] = $this->makeOrderLine(stock: 8, quantity: 2, deducted: true);
        app(OrderOptionService::class)->changeStatusWithQuantity($orderOption, OrderStatusEnum::CANCELLED, 2);
        $line = $this->assertSingleLine(StockChangeReason::CANCEL, 2, 10, $option);
        $this->assertMatchesRegularExpression('/^option:'.$orderOption->id.':[0-9a-f-]{36}$/', $line->eventKey);

        $this->changes = [];
        [, $orderOption, $option] = $this->makeOrderLine(stock: 7, quantity: 3, deducted: true);
        app(OrderOptionService::class)->changeStatusWithQuantity($orderOption, OrderStatusEnum::CANCELLED, 1);
        $this->assertSingleLine(StockChangeReason::PARTIAL_CANCEL, 1, 8, $option);
    }

    /**
     * 클레임 경로 — 반품·교환 회수·수동 복구(restore)와 교환 재발송(deduct)의 멱등 키 형식.
     *
     * @scenario path=claim
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_change_event_key_follows_path_rule
     *
     * @return void 반환값 없음
     */
    public function test_claim_paths_use_claim_event_keys(): void
    {
        $restoreCases = [
            [StockChangeReason::RETURN, 'return'],
            [StockChangeReason::EXCHANGE_COLLECT, 'exchange'],
            [StockChangeReason::CLAIM_MANUAL_RESTORE, 'return'],
        ];

        foreach ($restoreCases as [$reason, $type]) {
            $this->changes = [];
            [, $orderOption, $option] = $this->makeOrderLine(stock: 5, quantity: 1, deducted: true);

            DB::transaction(fn () => app(StockService::class)->restoreOptionStockForClaim(
                $orderOption, 1, StockChangeContext::claimItem($reason, $type, 9, 31)
            ));

            $line = $this->assertSingleLine($reason, 1, 6, $option);
            $this->assertSame('claim:'.$type.':31:restore', $line->eventKey);
            $this->assertSame($type, $line->claimType);
        }

        $this->changes = [];
        [, $orderOption, $option] = $this->makeOrderLine(stock: 5, quantity: 1, deducted: true);
        DB::transaction(fn () => app(StockService::class)->deductOptionStock(
            (int) $option->id, 1, new StockChangeContext(StockChangeReason::EXCHANGE_RESHIP, 'exchange', 9, 'exchange_reship:44'), $orderOption
        ));
        $line = $this->assertSingleLine(StockChangeReason::EXCHANGE_RESHIP, -1, 4, $option);
        $this->assertSame('exchange_reship:44', $line->eventKey);
        $this->assertSame((int) $orderOption->id, $line->orderOptionId);
    }

    /**
     * SKU 가 없는 옵션 — 주문 경로(차감)·클레임 경로(복원) 줄의 optionSku 는 빈 문자열이 아니라 null 이다.
     *
     * @scenario path=order_deduct
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_order_and_claim_lines_carry_null_sku_when_option_has_none(): void
    {
        [$order, , $option] = $this->makeOrderLine(stock: 10, quantity: 2, sku: null);
        DB::transaction(fn () => app(StockService::class)->deductStock($order));
        $this->assertNull($this->assertSingleLine(StockChangeReason::ORDER, -2, 8, $option)->optionSku);

        $this->changes = [];
        [, $orderOption, $option] = $this->makeOrderLine(stock: 5, quantity: 1, deducted: true, sku: null);
        DB::transaction(fn () => app(StockService::class)->restoreOptionStockForClaim(
            $orderOption, 1, StockChangeContext::claimItem(StockChangeReason::RETURN, 'return', 9, 32)
        ));
        $this->assertNull($this->assertSingleLine(StockChangeReason::RETURN, 1, 6, $option)->optionSku);
    }

    /**
     * 관리자 편집 — 옵션 재고 수정(admin_edit)·새 옵션(admin_create)·지운 옵션(admin_delete)이 한 번의 after_change 로 난다.
     * 변동량은 저장 전 값 대비이고 SKU 가 없으면 null 이다.
     *
     * @scenario path=admin_edit
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_admin_product_edit_emits_edit_create_delete_lines(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 15, 'has_options' => true]);
        $keep = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 10, 'is_active' => true, 'sku' => null]);
        $drop = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 5, 'is_active' => true, 'sku' => 'SKU-DROP']);

        $method = new \ReflectionMethod(ProductService::class, 'syncOptions');
        DB::transaction(fn () => $method->invoke(app(ProductService::class), $product, [
            array_merge($keep->only(['id', 'option_code', 'option_values', 'option_name', 'price_adjustment', 'is_active', 'sort_order']), ['stock_quantity' => 13]),
            ['option_values' => [['key' => ['ko' => '색상'], 'value' => ['ko' => '초록']]], 'option_name' => ['ko' => '초록'], 'option_code' => 'NEW-1', 'stock_quantity' => 4, 'price_adjustment' => 0, 'is_active' => true, 'sku' => 'SKU-NEW'],
        ]));

        $this->assertCount(1, $this->changes);
        // 줄 수 — 바뀐 옵션 하나당 한 줄(사유별 1줄, 총 3줄). keyBy 는 중복 줄을 가리므로 먼저 센다
        $this->assertCount(3, $this->changes[0][0], '수정·추가·삭제 옵션 3개 = 줄 3개');
        $this->assertSame(
            ['admin_create' => 1, 'admin_delete' => 1, 'admin_edit' => 1],
            collect($this->changes[0][0])->countBy(fn (StockChangeLine $l) => $l->reason->value)->sortKeys()->all(),
            '사유마다 한 줄',
        );
        $byReason = collect($this->changes[0][0])->keyBy(fn (StockChangeLine $l) => $l->reason->value);
        $this->assertSame(3, $byReason['admin_edit']->delta);
        $this->assertSame(13, $byReason['admin_edit']->stockAfter);
        $this->assertNull($byReason['admin_edit']->optionSku);
        $this->assertSame((int) $keep->id, $byReason['admin_edit']->productOptionId);
        $this->assertSame(4, $byReason['admin_create']->delta);
        $this->assertSame(4, $byReason['admin_create']->stockAfter);
        $this->assertSame('SKU-NEW', $byReason['admin_create']->optionSku);
        $this->assertSame(-5, $byReason['admin_delete']->delta);
        $this->assertSame(0, $byReason['admin_delete']->stockAfter);
        $this->assertSame('SKU-DROP', $byReason['admin_delete']->optionSku, '지운 옵션의 SKU 는 삭제 전에 읽은 값');
        $this->assertSame((int) $drop->id, $byReason['admin_delete']->productOptionId);
        foreach (['admin_edit', 'admin_create', 'admin_delete'] as $reason) {
            $this->assertSame((int) $product->id, $byReason[$reason]->productId, "{$reason} 줄의 상품 ID");
            $this->assertMatchesRegularExpression('/^'.$reason.':[0-9a-f-]{36}$/', $byReason[$reason]->eventKey, "{$reason} 멱등 키 = {사유}:{uuid}");
        }
        $this->assertSame(17, (int) $product->fresh()->stock_quantity, '상품 재고 동기화 뒤에 난다');
    }

    /**
     * 관리자 일괄 재고(admin_bulk) — 0 에서 멈춘 감소는 실제 변동량, 변동 0 인 옵션은 줄이 없다.
     *
     * @scenario path=admin_bulk
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_change_zero_delta_emits_nothing
     *
     * @return void 반환값 없음
     */
    public function test_admin_bulk_stock_uses_actual_delta(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 3, 'has_options' => true]);
        $low = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 3, 'is_active' => true]);
        $empty = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 0, 'is_active' => true]);

        app(ProductOptionService::class)->bulkUpdateStockByMixedIds([], [$product->id.'-'.$low->id, $product->id.'-'.$empty->id], 'decrease', 5);

        $this->assertCount(1, $this->changes);
        $lines = $this->changes[0][0];
        $this->assertCount(1, $lines, '0 → 0 인 옵션은 줄이 없다');
        $this->assertSame(-3, $lines[0]->delta);
        $this->assertSame(0, $lines[0]->stockAfter);
        $this->assertSame(StockChangeReason::ADMIN_BULK, $lines[0]->reason);
        $this->assertSame((int) $low->id, $lines[0]->productOptionId);
        $this->assertSame((int) $product->id, $lines[0]->productId);
        $this->assertSame($low->sku, $lines[0]->optionSku);
        $this->assertMatchesRegularExpression('/^admin_bulk:[0-9a-f-]{36}$/', $lines[0]->eventKey);
        $this->assertGreaterThan($this->baseLevel, $this->changes[0][2], '컨트롤러 직행 경로도 트랜잭션 안에서 난다(시험 격리 깊이보다 깊다)');
    }

    /**
     * 변동 0 이면 훅이 없고, 이미 차감한 줄의 재차감은 줄을 만들지 않는다. 롤백되면 재고도 되돌아간다.
     *
     * @scenario path=no_change
     *
     * @effects stock_change_zero_delta_emits_nothing
     *
     * @return void 반환값 없음
     */
    public function test_no_change_emits_nothing_and_rollback_restores(): void
    {
        [$order, , $option] = $this->makeOrderLine(stock: 10, quantity: 2, deducted: true);
        app(StockService::class)->deductStock($order);
        $this->assertSame([], $this->changes, '이미 차감한 줄은 다시 빼지 않으므로 줄이 없다');

        [$order, , $option] = $this->makeOrderLine(stock: 10, quantity: 2);
        try {
            DB::transaction(function () use ($order) {
                app(StockService::class)->deductStock($order);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertCount(1, $this->changes, 'sync 구독자는 트랜잭션 안에서 받는다');
        $this->assertSame(10, (int) $option->fresh()->stock_quantity, '롤백되면 재고가 그대로');
    }

    /**
     * 큐 구독자는 커밋 뒤에만 잡을 받는다 — 롤백되면 잡 0, 커밋되면 잡 1(대조).
     *
     * @scenario path=no_change
     *
     * @effects stock_change_zero_delta_emits_nothing
     *
     * @return void 반환값 없음
     */
    public function test_rollback_dispatches_no_queued_listener_job(): void
    {
        // Queue::fake() 는 잡의 afterCommit 를 무시하고 바로 담고, 데이터베이스 큐는 잡 행도 같은 트랜잭션에 묶여
        // 롤백된다 — 둘 다 커밋 규칙을 가리지 못한다. 동기 큐는 afterCommit 잡을 커밋 뒤에 실행하므로 실행 횟수로 잰다.
        config(['queue.default' => 'sync']);
        StockChangeQueueProbe::$calls = 0;
        $probeJobs = fn () => StockChangeQueueProbe::$calls;
        HookListenerRegistrar::registerDynamicAction('sirsoft-ecommerce.stock.after_change', StockChangeQueueProbe::class, 'handleChange', source: 'sirsoft-ecommerce');

        [$order] = $this->makeOrderLine(stock: 10, quantity: 2);
        try {
            DB::transaction(function () use ($order) {
                app(StockService::class)->deductStock($order);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, $probeJobs(), '롤백되면 큐 잡 0');

        [$order] = $this->makeOrderLine(stock: 10, quantity: 2);
        DB::transaction(fn () => app(StockService::class)->deductStock($order));
        $this->assertSame(1, $probeJobs(), '커밋되면 큐 잡 1(대조)');
    }

    /**
     * 관리자 주문 상세에서 여러 줄의 상태를 한 번에 바꿔도 생애 훅·after_change 는 요청당 1회다.
     *
     * @scenario path=line_status
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_bulk_line_status_cancel_emits_once_per_request(): void
    {
        [$order, $first, $optionA] = $this->makeOrderLine(stock: 8, quantity: 2, deducted: true);
        $productB = Product::factory()->create(['stock_quantity' => 5, 'has_options' => true]);
        $optionB = ProductOption::factory()->create(['product_id' => $productB->id, 'stock_quantity' => 5, 'is_active' => true, 'sku' => 'SKU-B']);
        $second = OrderOption::factory()->create([
            'order_id' => $order->id,
            'product_id' => $productB->id,
            'product_option_id' => $optionB->id,
            'quantity' => 1,
            'is_stock_deducted' => true,
            'option_status' => OrderStatusEnum::PAYMENT_COMPLETE,
        ]);

        app(OrderOptionService::class)->bulkChangeStatusWithQuantity(
            [['option_id' => $first->id, 'quantity' => 2], ['option_id' => $second->id, 'quantity' => 1]],
            OrderStatusEnum::CANCELLED,
            (int) $order->id,
        );

        $this->assertCount(1, $this->changes, '여러 줄도 요청당 after_change 1회');
        $lines = $this->changes[0][0];
        $this->assertCount(2, $lines);
        $this->assertEqualsCanonicalizing([(int) $optionA->id, (int) $optionB->id], array_map(fn ($l) => $l->productOptionId, $lines));
        $this->assertSame([10, 6], [(int) $optionA->fresh()->stock_quantity, (int) $optionB->fresh()->stock_quantity]);
        $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_restore'] ?? [], 'before_restore 요청당 1회');
        $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'] ?? [], 'after_restore 요청당 1회');
        $this->assertCount(2, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'][0][1], 'after_restore 둘째 인자는 두 줄');
    }

    /**
     * 상품 2개를 산 주문의 차감(order·payment·manual_paid·reactivate) — after_change·before/after_deduct 가 주문당 1회이고
     * 그 안에 두 줄이 실린다. 옵션 1개 데이터로는 「묶음 1회 N줄」과 「N회 1줄씩」을 가리지 못한다(7라운드 B17).
     *
     * @scenario path=order_deduct
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_deduct_lifecycle_hooks_carry_lines
     *
     * @return void 반환값 없음
     */
    public function test_multi_line_order_deduct_emits_once_per_order(): void
    {
        $cases = [
            [StockChangeReason::ORDER, fn (StockService $s, Order $o) => $s->deductStock($o)],
            [StockChangeReason::PAYMENT, fn (StockService $s, Order $o) => $s->deductStock($o, StockChangeContext::of(StockChangeReason::PAYMENT))],
            [StockChangeReason::MANUAL_PAID, fn (StockService $s, Order $o) => $s->deductStockForOptions($o, $o->options, StockChangeContext::of(StockChangeReason::MANUAL_PAID))],
            [StockChangeReason::REACTIVATE, fn (StockService $s, Order $o) => $s->redeductForReactivation($o)],
        ];

        foreach ($cases as [$reason, $run]) {
            $this->changes = [];
            $this->lifecycle = [];
            [$order, , $optionA] = $this->makeOrderLine(stock: 10, quantity: 2);
            [$order, , $optionB] = $this->addOrderLine($order, stock: 6, quantity: 1, deducted: false);

            DB::transaction(fn () => $run(app(StockService::class), $order));

            $lines = $this->assertOneChangeWithLines([(int) $optionA->id, (int) $optionB->id], $reason);
            $this->assertSame([8, 5], [(int) $optionA->fresh()->stock_quantity, (int) $optionB->fresh()->stock_quantity]);
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_deduct'] ?? [], $reason->value.': before_deduct 주문당 1회');
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.after_deduct'] ?? [], $reason->value.': after_deduct 주문당 1회');
            $this->assertCount(2, $this->lifecycle['sirsoft-ecommerce.stock.after_deduct'][0][1], $reason->value.': after_deduct 둘째 인자는 두 줄');
            $this->assertEqualsCanonicalizing($lines, $this->lifecycle['sirsoft-ecommerce.stock.after_deduct'][0][1]);
        }
    }

    /**
     * 상품 2개를 산 주문의 취소·부분취소·환불 복원과 취소 서비스 전체 취소 — after_change·before/after_restore 가 주문당
     * 1회이고 그 안에 두 줄이 실린다(계획 「주문당 1회」, 7라운드 B18).
     *
     * @scenario path=cancel_restore
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_restore_lifecycle_hooks_fire_once_per_order
     *
     * @return void 반환값 없음
     */
    public function test_multi_line_cancel_and_refund_restore_emit_once_per_order(): void
    {
        foreach ([[StockChangeReason::CANCEL, 'cancel'], [StockChangeReason::PARTIAL_CANCEL, 'cancel'], [StockChangeReason::REFUND, 'refund']] as [$reason, $claimType]) {
            $this->changes = [];
            $this->lifecycle = [];
            [$order, $first, $optionA] = $this->makeOrderLine(stock: 8, quantity: 2, deducted: true);
            [$order, $second, $optionB] = $this->addOrderLine($order, stock: 5, quantity: 1, deducted: true);

            DB::transaction(fn () => app(RefundExecutionService::class)->restoreStock(
                $order,
                [['order_option_id' => $first->id, 'cancel_quantity' => 2], ['order_option_id' => $second->id, 'cancel_quantity' => 1]],
                new StockChangeContext($reason, $claimType, 78),
            ));

            $this->assertOneChangeWithLines([(int) $optionA->id, (int) $optionB->id], $reason);
            $this->assertSame([10, 6], [(int) $optionA->fresh()->stock_quantity, (int) $optionB->fresh()->stock_quantity]);
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_restore'] ?? [], $reason->value.': before_restore 주문당 1회');
            $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'] ?? [], $reason->value.': after_restore 주문당 1회');
            $this->assertCount(2, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'][0][1], $reason->value.': after_restore 둘째 인자는 두 줄');
        }

        // 취소 서비스(계획 지목 경로) — 전체 취소가 두 줄을 한 번에 복원한다
        $this->changes = [];
        $this->lifecycle = [];
        [$order, $first, $optionA] = $this->makeOrderLine(stock: 7, quantity: 3, deducted: true);
        [$order, $second, $optionB] = $this->addOrderLine($order, stock: 4, quantity: 2, deducted: true);
        $order->forceFill(['order_status' => OrderStatusEnum::PENDING_PAYMENT, 'total_paid_amount' => 0])->save();
        foreach ([$first, $second] as $line) {
            $line->forceFill(['option_status' => OrderStatusEnum::PENDING_PAYMENT])->save();
        }

        app(OrderCancellationService::class)->cancelOrder($order->fresh(['options', 'payment', 'shippings']), '단순 변심');

        $this->assertOneChangeWithLines([(int) $optionA->id, (int) $optionB->id], StockChangeReason::CANCEL);
        $this->assertSame([10, 6], [(int) $optionA->fresh()->stock_quantity, (int) $optionB->fresh()->stock_quantity]);
        $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_restore'] ?? [], '취소 서비스: before_restore 주문당 1회');
        $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.after_restore'] ?? [], '취소 서비스: after_restore 주문당 1회');
    }

    /**
     * 관리자 옵션 일괄 재고 — 옵션 두 개가 함께 바뀌면 after_change 1회에 두 줄(7라운드 B19, 옵션 일괄 경로).
     *
     * @scenario path=admin_bulk
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_multi_option_admin_bulk_emits_once_per_request(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 9, 'has_options' => true]);
        $first = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 4, 'is_active' => true]);
        $second = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 5, 'is_active' => true]);

        app(ProductOptionService::class)->bulkUpdateStockByMixedIds([], [$product->id.'-'.$first->id, $product->id.'-'.$second->id], 'increase', 2);

        $lines = $this->assertOneChangeWithLines([(int) $first->id, (int) $second->id], StockChangeReason::ADMIN_BULK);
        $this->assertSame([2, 2], array_map(fn (StockChangeLine $l) => $l->delta, $lines));
        $this->assertSame([6, 7], [(int) $first->fresh()->stock_quantity, (int) $second->fresh()->stock_quantity]);
    }

    /**
     * 옵션 통합 일괄 수정 — 일괄 변경 재고는 admin_bulk 줄, 개별 인라인 재고 수정은 admin_edit 줄로 요청당 한 번 난다.
     *
     * 단독 일괄 재고와 다른 진입(`ProductOptionService::bulkUpdate`)이라 그 경로를 직접 부른다. 컨트롤러가 바로 부르는
     * 경로여서 훅이 트랜잭션 안에서 나는지도 본다.
     *
     * @scenario path=admin_bulk
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_integrated_option_bulk_update_emits_bulk_and_edit_lines(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 9, 'has_options' => true]);
        $first = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 4, 'is_active' => true]);
        $second = ProductOption::factory()->create(['product_id' => $product->id, 'stock_quantity' => 5, 'is_active' => true]);
        $ids = [$product->id.'-'.$first->id, $product->id.'-'.$second->id];

        app(ProductOptionService::class)->bulkUpdate([
            'ids' => $ids,
            'bulk_changes' => ['stock_quantity' => ['method' => 'add', 'value' => 2]],
        ]);

        $lines = $this->assertOneChangeWithLines([(int) $first->id, (int) $second->id], StockChangeReason::ADMIN_BULK);
        $this->assertSame([2, 2], array_map(fn (StockChangeLine $l) => $l->delta, $lines));
        $this->assertGreaterThan($this->baseLevel, $this->changes[0][2], '통합 일괄도 트랜잭션 안에서 난다');
        $this->assertSame(13, (int) $product->fresh()->stock_quantity, '상품 재고 = 활성 옵션 합');

        $this->changes = [];
        app(ProductOptionService::class)->bulkUpdate([
            'ids' => $ids,
            'items' => [['option_id' => (int) $first->id, 'stock_quantity' => 9]],
        ]);

        $lines = $this->assertOneChangeWithLines([(int) $first->id], StockChangeReason::ADMIN_EDIT);
        $this->assertSame(3, $lines[0]->delta);
        $this->assertSame(9, $lines[0]->stockAfter);
        $this->assertSame(16, (int) $product->fresh()->stock_quantity, '상품 재고 = 활성 옵션 합');
    }

    /**
     * 주문 처리 서비스가 고르는 사유 — 결제 완료 시점에 차감하는 결제수단은 결제 완료 처리에서 payment 줄을 낸다.
     *
     * 재고 서비스를 직접 부르지 않고 결제 완료 처리(`OrderProcessingService::completePayment`)를 거친다 — 사유는 그 서비스가 고른다.
     *
     * @scenario path=order_deduct
     *
     * @effects stock_change_line_emitted_once_per_operation, stock_deduct_lifecycle_hooks_carry_lines
     *
     * @return void 반환값 없음
     */
    public function test_payment_completion_service_picks_payment_reason(): void
    {
        [$order, $orderOption, $option] = $this->makeOrderLine(stock: 10, quantity: 2, deducted: false);
        $order->forceFill(['order_status' => OrderStatusEnum::PENDING_PAYMENT, 'total_paid_amount' => 0, 'total_due_amount' => 10000])->save();
        $orderOption->forceFill(['option_status' => OrderStatusEnum::PENDING_PAYMENT])->save();
        OrderPaymentFactory::new()->forOrder($order)->create();

        app(OrderProcessingService::class)->completePayment($order->fresh(['options', 'payment']), ['transaction_id' => 'T-STOCK']);

        $line = $this->assertSingleLine(StockChangeReason::PAYMENT, -2, 8, $option);
        $this->assertSame(StockChangeDirection::DEDUCT, $line->direction);
        $this->assertMatchesRegularExpression('/^payment:[0-9a-f-]{36}$/', $line->eventKey);
        $this->assertCount(1, $this->lifecycle['sirsoft-ecommerce.stock.before_deduct'] ?? []);
        $this->assertSame('payment', $this->lifecycle['sirsoft-ecommerce.stock.after_deduct'][0][2] ?? null, '생애 훅 사유 = 결제 완료 처리가 고른 사유');
    }

    /**
     * 상품 등록·삭제 서비스가 고르는 사유 — 등록은 admin_create(재고만큼 +), 삭제는 admin_delete(재고만큼 −) 줄을 낸다.
     *
     * 옵션 동기화 내부 함수가 아니라 관리자 화면이 부르는 `ProductService::create()`·`delete()` 를 거친다.
     *
     * @scenario path=admin_edit
     *
     * @effects stock_change_line_emitted_once_per_operation
     *
     * @return void 반환값 없음
     */
    public function test_product_create_and_delete_services_pick_admin_reasons(): void
    {
        $category = new Category([
            'name' => ['ko' => '재고 훅 분류', 'en' => 'Stock Hook Category'],
            'slug' => 'stock-hook-category',
            'is_active' => true,
            'depth' => 0,
        ]);
        $category->path = 'temp';
        $category->save();
        $category->generatePath();
        $category->save();

        $product = app(ProductService::class)->create([
            'name' => ['ko' => '재고 훅 상품', 'en' => 'Stock Hook Product'],
            'product_code' => 'STOCK-HOOK-001',
            'category_ids' => [$category->id],
            'list_price' => 10000,
            'selling_price' => 8000,
            'stock_quantity' => 10,
            'sales_status' => 'on_sale',
            'display_status' => 'visible',
            'tax_status' => 'taxable',
            // 관리자 등록 요청은 옵션이 필수다(StoreProductRequest `options` required·min:1) — 화면과 같은 입력으로 부른다
            'options' => [
                [
                    'option_code' => 'STOCK-HOOK-001-R',
                    'option_name' => ['ko' => '빨강', 'en' => 'Red'],
                    'option_values' => [['key' => ['ko' => '색상', 'en' => 'Color'], 'value' => ['ko' => '빨강', 'en' => 'Red']]],
                    'price_adjustment' => 0,
                    'stock_quantity' => 4,
                    'is_default' => true,
                    'is_active' => true,
                ],
                [
                    'option_code' => 'STOCK-HOOK-001-B',
                    'option_name' => ['ko' => '파랑', 'en' => 'Blue'],
                    'option_values' => [['key' => ['ko' => '색상', 'en' => 'Color'], 'value' => ['ko' => '파랑', 'en' => 'Blue']]],
                    'price_adjustment' => 0,
                    'stock_quantity' => 6,
                    'is_default' => false,
                    'is_active' => true,
                ],
            ],
        ]);

        $this->assertCount(1, $this->changes, '상품 등록 1회 = after_change 1회');
        $created = $this->changes[0][0];
        $this->assertNotEmpty($created);
        foreach ($created as $line) {
            $this->assertSame(StockChangeReason::ADMIN_CREATE, $line->reason);
            $this->assertSame((int) $product->id, $line->productId);
            $this->assertGreaterThan(0, $line->delta);
        }
        $this->assertSame(10, array_sum(array_map(fn (StockChangeLine $l) => $l->delta, $created)), '등록 줄 합 = 등록한 재고');
        $optionIds = array_map(fn (StockChangeLine $l) => $l->productOptionId, $created);

        $this->changes = [];
        app(ProductService::class)->delete($product->fresh());

        $deleted = $this->assertOneChangeWithLines($optionIds, StockChangeReason::ADMIN_DELETE);
        $this->assertSame(-10, array_sum(array_map(fn (StockChangeLine $l) => $l->delta, $deleted)), '삭제 줄 합 = 사라진 재고');
        foreach ($deleted as $line) {
            $this->assertSame(0, $line->stockAfter);
        }
    }

    /**
     * 재고 쓰기 함수(옵션 증감·일괄 재고)의 운영 호출처 전수가 이 테스트가 덮는 경로 목록과 같다 — 새 경로가 생기면 여기서 깨진다.
     *
     * @scenario path=parity
     *
     * @effects stock_write_call_sites_match_covered_paths
     *
     * @return void 반환값 없음
     */
    public function test_stock_write_call_sites_match_covered_paths(): void
    {
        $src = dirname(__DIR__, 3).'/src';
        $found = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'Repositories')) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            foreach (['incrementStock', 'decrementStock', 'bulkUpdateStock'] as $fn) {
                if (preg_match_all('/->'.$fn.'\(/', $code, $m) > 0) {
                    $found[] = basename($file->getPathname()).'::'.$fn.'×'.count($m[0]);
                }
            }
            // 재고 칸을 직접 덮어쓰는 update(…, ['stock_quantity' => …]) 도 쓰기 경로다
            if (preg_match_all("/->update\\([^;]*\\[\\s*'stock_quantity'\\s*=>/", $code, $m) > 0) {
                $found[] = basename($file->getPathname()).'::update[stock_quantity]×'.count($m[0]);
            }
        }
        sort($found);

        // 경로 → 덮는 테스트 (deprecated 는 호출처 0 이라 줄 없음 — restoreStock(Order)·restoreOptionStock)
        $covered = [
            'EcommerceOptionStock.php::decrementStock×1',        // external_adjust (OptionStockTest)
            'EcommerceOptionStock.php::incrementStock×1',        // external_adjust (OptionStockTest)
            'ProductController.php::bulkUpdateStock×1',         // 컨트롤러 → ProductService::bulkUpdateStock (ProductBulkStockOptionRuleTest)
            'ProductOptionService.php::bulkUpdateStock×1',       // admin_bulk (test_admin_bulk_stock_uses_actual_delta)
            'ProductOptionService.php::update[stock_quantity]×1', // applyStockChange — 상위 bulkUpdateWithStockLines 가 저장 뒤 재조회로 admin_bulk 줄
            'ProductService.php::update[stock_quantity]×2',      // D13 단일 옵션 admin_bulk 줄(ProductBulkStockOptionRuleTest) · 상품 칸 동기화(옵션 아님)
            'ProductService.php::bulkUpdateStock×1',             // 옵션 행 없는 상품의 칸만 — 줄 없음(옵션이 없다). 단일 옵션은 옵션 update + admin_bulk 줄
            'StockService.php::decrementStock×3',                // order/payment/manual_paid/reactivate · exchange_reship · 줄 재활성
            'StockService.php::incrementStock×4',                // deprecated restoreStock(Order)·restoreOptionStock + cancel 계열 · claim 계열
        ];
        sort($covered);

        $this->assertSame($covered, $found);
    }
}

/**
 * 큐 구독 확인용 고정 리스너 — 동기 큐가 잡을 실행한 횟수를 센다.
 */
class StockChangeQueueProbe
{
    /**
     * 실행 횟수
     */
    public static int $calls = 0;

    /**
     * stock.after_change 를 받습니다.
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handleChange(...$args): void
    {
        self::$calls++;
    }
}
