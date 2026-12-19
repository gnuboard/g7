<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Tests\Feature;

use App\Extension\HookListenerRegistrar;
use App\Extension\HookManager;
use App\Models\User;
use App\Services\PluginSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Sirsoft\Ecommerce\Database\Factories\OrderPaymentFactory;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentMethodEnum;
use Modules\Sirsoft\Ecommerce\Enums\PaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Enums\SequenceType;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Sequence;
use PHPUnit\Framework\Attributes\Group;
use Plugins\Sirsoft\PayNhnkcp\Listeners\PaymentRefundListener;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpCredentialService;
use Plugins\Sirsoft\PayNhnkcp\Services\KcpSoapService;
use Plugins\Sirsoft\PayNhnkcp\Services\NhnKcpApiService;
use Plugins\Sirsoft\PayNhnkcp\Services\RestKcpTransport;
use Plugins\Sirsoft\PayNhnkcp\Tests\PluginTestCase;

/**
 * 복합과세 주문의 상품별 취소가 관리자 취소 API 부터 KCP REST 전문까지 이어지는지 검증한다.
 *
 * RefundSpecConformanceTest 는 환불 기록의 세금 값을 손으로 넣어 리스너만 본다. 여기서는 이커머스가 만든 실제 환불
 * 기록으로 과세 분리를 계산하고, KCP 서버만 Http::fake 로 대신한다.
 *
 * 시나리오 매니페스트: `tests/scenarios/kcp-mixed-tax-cancel-flow.yaml`
 */
#[Group('payment')]
class MixedTaxCancelFlowTest extends PluginTestCase
{
    private const MODIFY_URL = 'https://stg-spl.kcp.co.kr/gw/mod/v1/cancel';

    private const TNO = '26110400000009';

    private const TAXABLE = 1000;

    private const TAX_FREE = 15000;

    private User $adminUser;

    /** true 면 KCP 취소 요청이 HTTP 500 으로 끝난다(결과 불명) */
    private bool $modifyFails = false;

    /**
     * REST 모드 설정, 취소 채번, 환불 리스너를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->adminUser = $this->createAdminUser(['sirsoft-ecommerce.orders.read', 'sirsoft-ecommerce.orders.update', 'sirsoft-ecommerce.claims.execute-refund']);

        foreach ([SequenceType::CANCEL, SequenceType::REFUND] as $type) {
            $config = $type->getDefaultConfig();
            Sequence::firstOrCreate(['type' => $type->value], [
                'algorithm' => $config['algorithm']->value,
                'prefix' => $config['prefix'],
                'current_value' => 0,
                'increment' => 1,
                'min_value' => 1,
                'max_value' => $config['max_value'],
                'cycle' => false,
                'pad_length' => $config['pad_length'],
            ]);
        }

        $settings = $this->createMock(PluginSettingsService::class);
        $settings->method('get')->willReturn([
            'api_mode' => 'rest',
            'is_test_mode' => true,
            'test_site_cd' => 'T0000',
            'test_site_key' => '',
            'escrow_test_site_cd' => 'T0007',
            'live_site_cd' => '',
            'live_site_key' => '',
        ]);
        $this->app->instance(PluginSettingsService::class, $settings);

        foreach ([NhnKcpApiService::class, KcpSoapService::class, RestKcpTransport::class, KcpCredentialService::class] as $service) {
            $this->app->forgetInstance($service);
        }

        HookListenerRegistrar::register(PaymentRefundListener::class, 'sirsoft-pay_nhnkcp');

        Http::fake([self::MODIFY_URL => fn (Request $request) => $this->modifyFails ? Http::response('gateway timeout', 500) : Http::response([
            'res_cd' => '0000',
            'tno' => self::TNO,
            'mod_mny' => $request['mod_mny'],
            'rem_mny' => (string) ((int) $request['rem_mny'] - (int) $request['mod_mny']),
            'mod_pcan_seq_no' => '2611040000000'.random_int(1, 9),
        ])]);
    }

    /**
     * 훅과 리스너 등록 캐시를 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        HookManager::resetAll();
        HookListenerRegistrar::clear();
        parent::tearDown();
    }

    /**
     * 면세 상품만 먼저 취소하면 전액 비과세로 나가고, 남은 과세 상품은 다음 회차에 과세로 나간다.
     *
     * @scenario order=free_first
     *
     * @effects free_item_cancel_sends_all_free, later_taxable_round_keeps_tg03, order_totals_follow_cancelled_item
     *
     * @return void 반환값 없음
     */
    public function test_free_item_first_then_taxable_item(): void
    {
        [$order, $taxable, $free] = $this->mixedTaxOrder();

        $this->cancelItem($order, $free);

        $this->assertLastRequest(mod: '15000', rem: '16000', tax: '0', vat: '0', freeMny: '15000');
        $order->refresh();
        $this->assertEqualsWithDelta(1000, (float) $order->total_tax_amount, 0.001);
        $this->assertEqualsWithDelta(91, (float) $order->total_vat_amount, 0.001);
        $this->assertEqualsWithDelta(0, (float) $order->total_tax_free_amount, 0.001);
        $this->assertEquals(OrderStatusEnum::CANCELLED, $free->refresh()->option_status);
        $this->assertEquals(OrderStatusEnum::PAYMENT_COMPLETE, $taxable->refresh()->option_status);
        $this->assertSame(PaymentStatusEnum::PARTIAL_CANCELLED, $order->payment->refresh()->payment_status);

        $this->cancelItem($order->fresh(), $taxable);

        $this->assertLastRequest(mod: '1000', rem: '1000', tax: '909', vat: '91', freeMny: '0');
    }

    /**
     * 과세 상품을 먼저 취소한 주문에서 남은 면세 상품을 취소하면 전액 비과세로 나간다.
     *
     * @scenario order=taxable_first
     *
     * @effects taxable_item_cancel_sends_tax, free_item_cancel_sends_all_free
     *
     * @return void 반환값 없음
     */
    public function test_taxable_item_first_then_free_item(): void
    {
        [$order, $taxable, $free] = $this->mixedTaxOrder();

        $this->cancelItem($order, $taxable);

        $this->assertLastRequest(mod: '1000', rem: '16000', tax: '909', vat: '91', freeMny: '0');

        $this->cancelItem($order->fresh(), $free);

        $this->assertLastRequest(mod: '15000', rem: '15000', tax: '0', vat: '0', freeMny: '15000');
    }

    /**
     * 면세 상품을 수량 일부만 취소하면 취소한 수량의 금액만 비과세로 나간다.
     *
     * @scenario order=free_partial_quantity
     *
     * @effects free_item_cancel_sends_all_free, order_totals_follow_cancelled_item
     *
     * @return void 반환값 없음
     */
    public function test_partial_quantity_of_free_item(): void
    {
        [$order, , $free] = $this->mixedTaxOrder(freeQuantity: 3);

        $this->cancelItem($order, $free);

        $this->assertLastRequest(mod: '5000', rem: '16000', tax: '0', vat: '0', freeMny: '5000');
        $order->refresh();
        $this->assertEqualsWithDelta(1000, (float) $order->total_tax_amount, 0.001);
        $this->assertEqualsWithDelta(10000, (float) $order->total_tax_free_amount, 0.001);
    }

    /**
     * KCP 취소 결과를 알 수 없으면(HTTP 500) 쇼핑몰은 취소를 되돌리지만, 결제 정보에 결과 불명 기록이 남고 관리자 KCP
     * 거래 조회가 그 기록을 낸다 — 이커머스 트랜잭션이 롤백돼도 기록은 남아야 한다.
     *
     * @scenario order=result_unknown
     *
     * @effects refund_result_unknown_survives_the_rollback
     *
     * @return void 반환값 없음
     */
    public function test_unknown_cancel_result_is_recorded_after_the_rollback(): void
    {
        [$order, , $free] = $this->mixedTaxOrder();
        $this->modifyFails = true;

        $status = $this->actingAs($this->adminUser)
            ->postJson("/api/modules/sirsoft-ecommerce/admin/orders/{$order->order_number}/cancel", [
                'type' => 'partial',
                'items' => [['order_option_id' => $free->id, 'cancel_quantity' => 1]],
                'reason' => 'changed_mind',
                'auto_advance_refund' => true,
            ])
            ->status();

        $this->assertNotSame(200, $status);
        $this->assertEquals(OrderStatusEnum::PAYMENT_COMPLETE, $free->refresh()->option_status);

        $record = $order->payment->fresh()->payment_meta['kcp_refund_result_unknown'] ?? null;
        $this->assertIsArray($record);
        $this->assertSame(15000, $record['amount']);
        $this->assertNotEmpty($record['at']);

        $lookup = $this->actingAs($this->adminUser)
            ->getJson("/api/plugins/sirsoft-pay_nhnkcp/admin/orders/{$order->order_number}/transaction-status")
            ->assertOk();
        $this->assertNotEmpty($lookup->json('data.refund_result_unknown_at'));
        $this->assertNotEmpty($lookup->json('data.refund_result_unknown_amount_formatted'));
    }

    /**
     * 관리자 취소 API 로 상품 하나를 환불까지 취소합니다.
     *
     * @param  Order  $order  주문
     * @param  OrderOption  $option  취소할 주문 옵션
     * @return void 반환값 없음
     */
    private function cancelItem(Order $order, OrderOption $option): void
    {
        $this->actingAs($this->adminUser)
            ->postJson("/api/modules/sirsoft-ecommerce/admin/orders/{$order->order_number}/cancel", [
                'type' => 'partial',
                'items' => [['order_option_id' => $option->id, 'cancel_quantity' => 1]],
                'reason' => 'changed_mind',
                'auto_advance_refund' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    /**
     * 마지막 KCP 취소 전문의 금액을 확인합니다.
     *
     * @param  string  $mod  취소 금액
     * @param  string  $rem  취소 가능 금액
     * @param  string  $tax  공급가
     * @param  string  $vat  부가세
     * @param  string  $freeMny  비과세
     * @return void 반환값 없음
     */
    private function assertLastRequest(string $mod, string $rem, string $tax, string $vat, string $freeMny): void
    {
        $request = Http::recorded()->last()[0];

        $this->assertSame(
            ['STPC', $mod, $rem, 'TG03', $tax, $vat, $freeMny],
            [$request['mod_type'], $request['mod_mny'], $request['rem_mny'], $request['tax_flag'] ?? null, $request['mod_tax_mny'] ?? null, $request['mod_vat_mny'] ?? null, $request['mod_free_mny'] ?? null],
        );
    }

    /**
     * 과세 1,000원·면세 15,000원 복합과세 결제 주문을 만듭니다.
     *
     * @param  int  $freeQuantity  면세 상품 수량(합계 15,000원을 수량으로 나눈다)
     * @return array{0: Order, 1: OrderOption, 2: OrderOption} 주문, 과세 옵션, 면세 옵션
     */
    private function mixedTaxOrder(int $freeQuantity = 1): array
    {
        $total = self::TAXABLE + self::TAX_FREE;
        $order = Order::factory()->create([
            'user_id' => User::factory()->create()->id,
            'order_status' => OrderStatusEnum::PAYMENT_COMPLETE,
            'subtotal_amount' => $total,
            'total_amount' => $total,
            'total_paid_amount' => $total,
            'total_due_amount' => 0,
            'total_cancelled_amount' => 0,
            'total_shipping_amount' => 0,
            'total_discount_amount' => 0,
            'total_tax_amount' => self::TAXABLE,
            'total_vat_amount' => 91,
            'total_tax_free_amount' => self::TAX_FREE,
            'total_zero_rated_amount' => 0,
            'cancellation_count' => 0,
            'paid_at' => now(),
            'promotions_applied_snapshot' => [],
            'shipping_policy_applied_snapshot' => [],
        ]);

        $taxable = $this->orderOption($order, self::TAXABLE, 'taxable');
        $free = $this->orderOption($order, self::TAX_FREE, 'tax_free', $freeQuantity);

        OrderPaymentFactory::new()->forOrder($order)->create([
            'payment_status' => PaymentStatusEnum::PAID,
            'payment_method' => PaymentMethodEnum::CARD,
            'pg_provider' => 'nhnkcp',
            'paid_amount_local' => $total,
            'paid_amount_base' => $total,
            'cancelled_amount' => 0,
            'paid_at' => now(),
            'transaction_id' => self::TNO,
        ]);

        return [$order, $taxable, $free];
    }

    /**
     * 결제완료 주문 옵션을 만듭니다.
     *
     * @param  Order  $order  주문
     * @param  int  $price  수량 합계 금액
     * @param  string  $taxStatus  과세 구분(taxable·tax_free)
     * @param  int  $quantity  수량
     * @return OrderOption 주문 옵션
     */
    private function orderOption(Order $order, int $price, string $taxStatus, int $quantity = 1): OrderOption
    {
        $isTaxable = $taxStatus === 'taxable';
        $unitPrice = (int) ($price / $quantity);

        return OrderOption::factory()->forOrder($order)->create([
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'subtotal_price' => $price,
            'subtotal_paid_amount' => $price,
            'subtotal_discount_amount' => 0,
            'subtotal_tax_amount' => $isTaxable ? $price : 0,
            'subtotal_tax_free_amount' => $isTaxable ? 0 : $price,
            'tax_status' => $taxStatus,
            'option_status' => OrderStatusEnum::PAYMENT_COMPLETE,
            'product_snapshot' => [
                'id' => null, 'name' => ['ko' => '테스트상품', 'en' => 'Test Product'],
                'product_code' => null, 'sku' => null, 'brand_id' => null,
                'list_price' => $unitPrice, 'selling_price' => $unitPrice,
                'currency_code' => 'KRW', 'stock_quantity' => 100,
                'tax_status' => $taxStatus, 'tax_rate' => $isTaxable ? 10 : 0,
                'has_options' => false, 'option_groups' => null, 'thumbnail_url' => null,
            ],
            'option_snapshot' => [
                'id' => null, 'option_code' => null, 'option_values' => null,
                'option_name' => '기본', 'price_adjustment' => 0,
                'list_price' => $unitPrice, 'selling_price' => $unitPrice,
                'currency_code' => 'KRW', 'stock_quantity' => 100,
                'weight' => 0.5, 'volume' => 0.01, 'sku' => null, 'is_default' => true,
            ],
        ]);
    }
}
