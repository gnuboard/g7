<?php

namespace Modules\Sirsoft\Ecommerce\DTO;

use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\EarnedPointsFormatter;

/**
 * 주문 계산 합계 정보 DTO
 *
 * 주문의 전체 금액 합계, 할인, 배송비, 세금 등의 요약 정보를 담습니다.
 */
class Summary
{
    /**
     * @param  int|float  $subtotal  상품 금액 소계 (할인 전)
     * @param  int|float  $productCouponDiscount  상품/카테고리 쿠폰 할인금액 합계
     * @param  int|float  $codeDiscount  할인코드 할인금액 합계
     * @param  int|float  $orderCouponDiscount  주문 쿠폰 할인금액 합계
     * @param  int|float  $totalDiscount  총 할인금액
     * @param  int|float  $baseShippingTotal  기본 배송비 합계
     * @param  int|float  $extraShippingTotal  추가 배송비(도서산간) 합계
     * @param  int|float  $totalShipping  총 배송비 (기본 + 추가)
     * @param  int|float  $shippingDiscount  배송비 할인
     * @param  int|float  $taxableAmount  과세 금액 합계 (과세표준 — 영세 포함)
     * @param  int|float  $taxFreeAmount  면세 금액 합계
     * @param  int|float  $vatAmount  부가세 합계 (옵션별 세율 반영, 과세표준에 내재된 금액)
     * @param  int  $pointsEarning  적립 예정 마일리지 합계
     * @param  int|float  $pointsUsed  사용 마일리지 합계
     * @param  int|float  $paymentAmount  결제금액 (마일리지 사용 전)
     * @param  int|float  $finalAmount  최종 지불금액
     * @param  int|float  $zeroRatedAmount  영세 금액 합계 (과세 금액에 포함, 부가세 0)
     * @param  bool  $vatAmountKnown  부가세가 계산 결과에 실려 있었는가 — 부가세 합산 도입 이전 임시주문을
     *                                복원하면 false (주문 생성이 이때만 과세표준으로 다시 채운다)
     * @param  MultiCurrencyPrices|null  $multiCurrency  다중 통화 변환 금액
     * @param  string|null  $selectedPaymentCurrency  선택된 결제 통화
     * @param  array<string, mixed>  $metadata  플러그인 확장용 메타데이터
     *                                          - deposit_used: 예치금 사용 합계 (예치금 플러그인)
     *                                          - gift_card_used: 상품권 사용 합계 (상품권 플러그인)
     * @param  int|float  $timesaleDiscount  타임세일 할인 합계
     * @param  int|float  $exhibitionDiscount  기획전 할인 합계
     * @param  int|float  $gradeDiscount  등급 상시할인 합계
     * @param  int|float  $saleDiscount  판매가 할인 합계 (위 셋의 합)
     * @param  int|float  $gradeShippingDiscount  등급 배송비 혜택 할인
     * @param  int|float  $autoCouponDiscount  자동 적용 쿠폰 할인 합계 (표시용 — 이미 쿠폰 합에 들어 있다)
     */
    public function __construct(
        public int|float $subtotal = 0,
        public int|float $productCouponDiscount = 0,
        public int|float $codeDiscount = 0,
        public int|float $orderCouponDiscount = 0,
        public int|float $totalDiscount = 0,
        public int|float $baseShippingTotal = 0,
        public int|float $extraShippingTotal = 0,
        public int|float $totalShipping = 0,
        public int|float $shippingDiscount = 0,
        public int|float $taxableAmount = 0,
        public int|float $taxFreeAmount = 0,
        public int|float $vatAmount = 0,
        public int $pointsEarning = 0,
        public int|float $pointsUsed = 0,
        public int|float $paymentAmount = 0,
        public int|float $finalAmount = 0,
        public int|float $zeroRatedAmount = 0,
        public bool $vatAmountKnown = true,
        public ?MultiCurrencyPrices $multiCurrency = null,
        public ?string $selectedPaymentCurrency = null,
        public array $metadata = [],
        public int|float $timesaleDiscount = 0,
        public int|float $exhibitionDiscount = 0,
        public int|float $gradeDiscount = 0,
        public int|float $saleDiscount = 0,
        public int|float $gradeShippingDiscount = 0,
        public int|float $autoCouponDiscount = 0,
    ) {
        // 정수 금액은 int 로 맞춘다 — 원화 주문의 응답·스냅샷 형식이 종전과 같다
        foreach ([
            'subtotal',
            'productCouponDiscount',
            'codeDiscount',
            'orderCouponDiscount',
            'totalDiscount',
            'baseShippingTotal',
            'extraShippingTotal',
            'totalShipping',
            'shippingDiscount',
            'taxableAmount',
            'taxFreeAmount',
            'vatAmount',
            'pointsUsed',
            'paymentAmount',
            'finalAmount',
            'zeroRatedAmount',
            'timesaleDiscount',
            'exhibitionDiscount',
            'gradeDiscount',
            'saleDiscount',
            'gradeShippingDiscount',
            'autoCouponDiscount',
        ] as $field) {
            $this->{$field} = BaseMoney::tidy($this->{$field});
        }
    }

    /**
     * 총 할인금액을 계산합니다.
     *
     * @return int|float 총 할인금액
     */
    public function calculateTotalDiscount(): int|float
    {
        // 등급 배송비 할인도 총 할인에 든다
        return BaseMoney::tidy($this->saleDiscount + $this->productCouponDiscount + $this->codeDiscount + $this->orderCouponDiscount + $this->gradeShippingDiscount);
    }

    /**
     * 총 배송비를 계산합니다 (기본 + 추가).
     *
     * @return int|float 총 배송비
     */
    public function calculateTotalShipping(): int|float
    {
        return BaseMoney::tidy($this->baseShippingTotal + $this->extraShippingTotal);
    }

    /**
     * 결제금액을 계산합니다.
     *
     * @return int|float 결제금액
     */
    public function calculatePaymentAmount(): int|float
    {
        // 등급 배송비 할인은 totalDiscount 에 들어 있다 — 따로 빼지 않는다
        return BaseMoney::tidy(max(0, $this->subtotal - $this->totalDiscount + $this->totalShipping - $this->shippingDiscount));
    }

    /**
     * 최종 지불금액을 계산합니다.
     *
     * @return int|float 최종 지불금액
     */
    public function calculateFinalAmount(): int|float
    {
        return BaseMoney::tidy(max(0, $this->paymentAmount - $this->pointsUsed));
    }

    /**
     * 배열로 변환합니다.
     *
     * @return array<string, mixed> 직렬화된 합계 배열
     */
    public function toArray(): array
    {
        $result = [
            'subtotal' => $this->subtotal,
            'subtotal_formatted' => ecommerce_format_price($this->subtotal),
            'product_coupon_discount' => $this->productCouponDiscount,
            'product_coupon_discount_formatted' => ecommerce_format_price($this->productCouponDiscount),
            'code_discount' => $this->codeDiscount,
            'code_discount_formatted' => ecommerce_format_price($this->codeDiscount),
            'order_coupon_discount' => $this->orderCouponDiscount,
            'order_coupon_discount_formatted' => ecommerce_format_price($this->orderCouponDiscount),
            'total_coupon_discount' => $this->productCouponDiscount + $this->orderCouponDiscount,
            'total_coupon_discount_formatted' => ecommerce_format_price($this->productCouponDiscount + $this->orderCouponDiscount),
            'timesale_discount' => $this->timesaleDiscount,
            'timesale_discount_formatted' => ecommerce_format_price($this->timesaleDiscount),
            'exhibition_discount' => $this->exhibitionDiscount,
            'exhibition_discount_formatted' => ecommerce_format_price($this->exhibitionDiscount),
            'grade_discount' => $this->gradeDiscount,
            'grade_discount_formatted' => ecommerce_format_price($this->gradeDiscount),
            'sale_discount' => $this->saleDiscount,
            'sale_discount_formatted' => ecommerce_format_price($this->saleDiscount),
            'grade_shipping_discount' => $this->gradeShippingDiscount,
            'grade_shipping_discount_formatted' => ecommerce_format_price($this->gradeShippingDiscount),
            'auto_coupon_discount' => $this->autoCouponDiscount,
            'auto_coupon_discount_formatted' => ecommerce_format_price($this->autoCouponDiscount),
            'total_discount' => $this->totalDiscount,
            'discount_formatted' => ecommerce_format_price($this->totalDiscount),
            'base_shipping_total' => $this->baseShippingTotal,
            'extra_shipping_total' => $this->extraShippingTotal,
            'total_shipping' => $this->totalShipping,
            'total_shipping_fee' => $this->totalShipping,
            'shipping_fee_formatted' => ecommerce_format_price($this->totalShipping),
            'shipping_discount' => $this->shippingDiscount,
            'shipping_discount_formatted' => ecommerce_format_price($this->shippingDiscount),
            'taxable_amount' => $this->taxableAmount,
            'tax_free_amount' => $this->taxFreeAmount,
            'vat_amount' => $this->vatAmount,
            'zero_rated_amount' => $this->zeroRatedAmount,
            'zero_rated_amount_formatted' => ecommerce_format_price($this->zeroRatedAmount),
            'points_earning' => $this->pointsEarning,
            'total_mileage' => $this->pointsEarning,
            // 적립 표기는 공용 포맷터 한 곳이다(단위 글자는 다국어 키) — 주문 응답·신청 미리보기와 같은 문자열.
            'mileage_formatted' => EarnedPointsFormatter::format($this->pointsEarning),
            'points_used' => $this->pointsUsed,
            // 마일리지 사용액(차감) 포맷 — 다른 금액과 동일한 통화 포맷 (요약/결제완료 화면이 바인딩).
            // 마일리지는 base_currency 단일 정산이므로 multi_currency 변환 없이 루트 키로만 제공.
            'points_used_formatted' => ecommerce_format_price($this->pointsUsed),
            'payment_amount' => $this->paymentAmount,
            'payment_amount_formatted' => ecommerce_format_price($this->paymentAmount),
            'final_amount' => $this->finalAmount,
            'final_amount_formatted' => ecommerce_format_price($this->finalAmount),
            // 하위 호환 (deprecated)
            'coupon_discount' => $this->productCouponDiscount,
            'coupon_discount_formatted' => ecommerce_format_price($this->productCouponDiscount),
            'order_discount' => $this->orderCouponDiscount,
            'order_discount_formatted' => ecommerce_format_price($this->orderCouponDiscount),
        ];

        if ($this->selectedPaymentCurrency !== null) {
            $result['selected_payment_currency'] = $this->selectedPaymentCurrency;
        }

        if ($this->multiCurrency !== null) {
            $result['multi_currency'] = $this->multiCurrency->toArray();
        }

        if (! empty($this->metadata)) {
            $result['metadata'] = $this->metadata;
        }

        return $result;
    }

    /**
     * 배열에서 DTO를 생성합니다.
     *
     * @param  array  $data  배열 데이터
     * @return self 생성된 Summary DTO
     */
    public static function fromArray(array $data): self
    {
        return new self(
            subtotal: $data['subtotal'] ?? 0,
            productCouponDiscount: $data['product_coupon_discount'] ?? $data['coupon_discount'] ?? 0,
            codeDiscount: $data['code_discount'] ?? 0,
            orderCouponDiscount: $data['order_coupon_discount'] ?? $data['order_discount'] ?? 0,
            totalDiscount: $data['total_discount'] ?? 0,
            baseShippingTotal: $data['base_shipping_total'] ?? 0,
            extraShippingTotal: $data['extra_shipping_total'] ?? 0,
            totalShipping: $data['total_shipping'] ?? 0,
            shippingDiscount: $data['shipping_discount'] ?? 0,
            taxableAmount: $data['taxable_amount'] ?? 0,
            taxFreeAmount: $data['tax_free_amount'] ?? 0,
            vatAmount: $data['vat_amount'] ?? 0,
            pointsEarning: $data['points_earning'] ?? 0,
            pointsUsed: $data['points_used'] ?? 0,
            paymentAmount: $data['payment_amount'] ?? 0,
            finalAmount: $data['final_amount'] ?? 0,
            // 영세 도입 이전 임시주문에는 키가 없다 — 그때는 영세가 없었으므로 0 이 맞다
            zeroRatedAmount: $data['zero_rated_amount'] ?? 0,
            vatAmountKnown: array_key_exists('vat_amount', $data),
            multiCurrency: isset($data['multi_currency'])
                ? MultiCurrencyPrices::fromArray($data['multi_currency'])
                : null,
            selectedPaymentCurrency: $data['selected_payment_currency'] ?? null,
            metadata: $data['metadata'] ?? [],
            timesaleDiscount: $data['timesale_discount'] ?? 0,
            exhibitionDiscount: $data['exhibition_discount'] ?? 0,
            gradeDiscount: $data['grade_discount'] ?? 0,
            saleDiscount: $data['sale_discount'] ?? 0,
            gradeShippingDiscount: $data['grade_shipping_discount'] ?? 0,
            autoCouponDiscount: $data['auto_coupon_discount'] ?? 0,
        );
    }
}
