<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Support\LocalizedValue;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;

/**
 * 거래명세서 — 법정 서식이 아닌 「거래 사실 확인서」. 화면은 표시만 하고 금액은 여기서 다 계산한다.
 *
 * 부분취소 뒤에는 남은 주문(취소·반품되지 않은 주문상품) 기준이고, 부분취소 날짜를 함께 싣는다.
 */
class OrderStatementService
{
    /**
     * 명세서에서 빼는 주문상품 상태
     */
    private const EXCLUDED_STATUSES = [OrderStatusEnum::CANCELLED, OrderStatusEnum::RETURNED];

    /**
     * @param  EcommerceSettingsService  $settings  쇼핑몰 기본 정보(공급자)
     */
    public function __construct(private readonly EcommerceSettingsService $settings) {}

    /**
     * 명세서 데이터를 만든다.
     *
     * @param  Order  $order  주문 (options·addresses·cancels 를 읽는다)
     * @param  string|null  $locale  표시 언어 (null 이면 현재 로케일)
     * @return array<string, mixed> 명세서
     */
    public function build(Order $order, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $order->loadMissing(['options', 'cancels']);
        $excluded = array_map(fn (OrderStatusEnum $s) => $s->value, self::EXCLUDED_STATUSES);

        $lines = [];
        foreach ($order->options as $option) {
            /** @var OrderOption $option */
            $status = $option->option_status instanceof OrderStatusEnum ? $option->option_status->value : (string) $option->option_status;
            if (in_array($status, $excluded, true) || (int) $option->quantity <= 0) {
                continue;
            }
            $sale = (float) $option->timesale_discount_amount + (float) $option->exhibition_discount_amount + (float) $option->grade_discount_amount;
            $coupon = (float) $option->product_coupon_discount_amount + (float) $option->order_coupon_discount_amount;
            $lines[] = [
                'product_name' => (string) (LocalizedValue::pick($option->product_name, $locale) ?? ''),
                'option_name' => $this->optionLabel($option, $locale),
                'quantity' => (int) $option->quantity,
                'unit_price' => (float) $option->unit_price,
                'sale_discount' => $sale,
                'coupon_discount' => $coupon,
                'amount' => (float) $option->subtotal_price - $sale - $coupon,
                'tax_type' => $this->taxType($option),
            ];
        }

        $basic = (array) $this->settings->getSetting('basic_info', []);
        $address = $order->shippingAddress;
        $partialCancels = $order->cancels
            ->filter(fn ($c) => $c->cancelled_at !== null)
            ->map(fn ($c) => TimezoneHelper::toSiteDateString($c->cancelled_at))
            ->unique()->values()->all();

        $statement = [
            'order_number' => (string) $order->order_number,
            'ordered_at' => TimezoneHelper::toSiteDateString($order->ordered_at),
            'issued_at' => TimezoneHelper::toSiteDateString(now()),
            'currency' => (string) ($order->currency ?? ''),
            'partial_cancel_dates' => $partialCancels,
            'supplier' => [
                'company_name' => (string) ($basic['company_name'] ?? ''),
                'ceo_name' => (string) ($basic['ceo_name'] ?? ''),
                'business_number' => (string) ($basic['business_number'] ?? ''),
                'address' => trim(((string) ($basic['base_address'] ?? '')).' '.((string) ($basic['detail_address'] ?? ''))),
                'phone' => (string) ($basic['phone'] ?? ''),
            ],
            'receiver' => [
                'name' => (string) ($address?->orderer_name ?? ''),
                'phone' => (string) ($address?->orderer_phone ?? ''),
            ],
            'lines' => $lines,
            'totals' => [
                // total_tax_amount 는 과세 + 영세(부가세 포함) — 과세 공급가액은 영세와 부가세를 뺀다
                'taxable_supply' => (float) $order->total_tax_amount - (float) $order->total_zero_rated_amount - (float) $order->total_vat_amount,
                'vat' => (float) $order->total_vat_amount,
                'tax_free' => (float) $order->total_tax_free_amount,
                'zero_rated' => (float) $order->total_zero_rated_amount,
                'shipping' => (float) $order->total_shipping_amount,
                'points_used' => (float) $order->total_points_used_amount,
                // 결제 전(결제대기) 주문은 결제할 금액을 보인다 — 0 으로 찍히면 거래 금액이 없는 명세서가 된다
                'paid' => (float) $order->total_paid_amount > 0
                    ? (float) $order->total_paid_amount - (float) $order->total_refunded_amount
                    : (float) $order->total_due_amount,
            ],
            'discounts' => array_values(array_filter([
                ['key' => 'timesale', 'amount' => (float) $order->total_timesale_discount_amount],
                ['key' => 'exhibition', 'amount' => (float) $order->total_exhibition_discount_amount],
                ['key' => 'grade', 'amount' => (float) $order->total_grade_discount_amount],
                ['key' => 'product_coupon', 'amount' => (float) $order->total_product_coupon_discount_amount],
                ['key' => 'order_coupon', 'amount' => (float) $order->total_order_coupon_discount_amount],
                ['key' => 'grade_shipping', 'amount' => (float) $order->total_grade_shipping_discount_amount],
            ], fn (array $d) => $d['amount'] > 0)),
        ];

        return HookManager::applyFilters('sirsoft-ecommerce.order.filter_statement', $statement, $order);
    }

    /**
     * 옵션 칸 글 — 옵션 값 뒤에 추가옵션 이름·직접 입력 글·1개당 추가금을 잇는다. 추가금은 단가에 들지 않고 금액에만 들어,
     * 적지 않으면 단가 × 수량과 금액이 어긋나 보인다.
     *
     * @param  OrderOption  $option  주문상품
     * @param  string  $locale  표시 언어
     * @return string 「색상: 빨강, 각인: 축하 (+1,500)」 모양
     */
    private function optionLabel(OrderOption $option, string $locale): string
    {
        $labels = [(string) (LocalizedValue::pick($option->option_value, $locale) ?? '')];
        foreach ((array) ($option->additional_options_snapshot ?? []) as $entry) {
            $name = is_array($entry['name'] ?? null) ? (string) (LocalizedValue::pick($entry['name'], $locale) ?? '') : (string) ($entry['name'] ?? '');
            // 구매자가 적은 글 — 한 칸에 이어 적으므로 태그와 줄바꿈을 걷는다
            $text = Str::squish(strip_tags((string) ($entry['custom_text'] ?? '')));
            $price = (float) ($entry['price_adjustment'] ?? 0);
            $decimals = fmod($price, 1.0) === 0.0 ? 0 : 2;
            $labels[] = implode(': ', array_filter([$name, $text], fn (string $part): bool => $part !== ''))
                .($price > 0 ? ' (+'.number_format($price, $decimals).')' : '');
        }

        return implode(', ', array_filter($labels, fn (string $label): bool => trim($label) !== ''));
    }

    /**
     * 줄의 과세 구분.
     *
     * @param  OrderOption  $option  주문상품
     * @return string taxable|tax_free|zero_rated|mixed
     */
    private function taxType(OrderOption $option): string
    {
        $kinds = array_keys(array_filter([
            // subtotal_tax_amount 는 과세 + 영세(과세표준) — 영세분을 빼야 순수 과세분이다
            'taxable' => (float) $option->subtotal_tax_amount - (float) $option->subtotal_zero_rated_amount > 0,
            'tax_free' => (float) $option->subtotal_tax_free_amount > 0,
            'zero_rated' => (float) $option->subtotal_zero_rated_amount > 0,
        ]));

        return count($kinds) === 1 ? $kinds[0] : (count($kinds) === 0 ? 'taxable' : 'mixed');
    }
}
