<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount;

use Carbon\CarbonImmutable;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;

/**
 * 판매가 할인 판정 맥락.
 *
 * 값 객체 — 한 번 만들어 엔진·공급자·평가기에 그대로 넘긴다.
 */
final class DiscountContext
{
    public const MODE_QUOTE = 'quote';

    public const MODE_CART = 'cart';

    public const MODE_ORDER = 'order';

    public const MODE_SNAPSHOT = 'snapshot';

    /**
     * @param  int|null  $userId  회원 ID (비회원 null)
     * @param  MemberGrade|null  $grade  회원 등급 (비회원 null)
     * @param  CarbonImmutable  $now  판정 시각 (사이트 시간대)
     * @param  string|null  $paymentMethod  결제수단 ID (고르기 전 null)
     * @param  string|null  $shippingCountry  배송 국가 코드
     * @param  string|null  $device  기기 (desktop·mobile·tablet)
     * @param  int|null  $birthdayMonth  생일 달 (1~12, 모르면 null)
     * @param  string|null  $currency  기준 통화
     * @param  string  $mode  quote(목록·상세) · cart · order · snapshot
     * @param  string|null  $guestKey  비회원 1인 한도 식별 키 (주문서 이메일 소문자 해시, S15)
     * @param  bool  $deferPaymentMethod  결제수단 조건 판정을 미룸 — 후보를 모은 쪽이 결제수단 조건 유무를 알고 나서 거른다 (4-H-4)
     * @param  CalculationReads|null  $reads  이 계산이 읽은 자료 보관함 (null 이면 그때그때 읽는다)
     */
    public function __construct(
        public readonly ?int $userId,
        public readonly ?MemberGrade $grade,
        public readonly CarbonImmutable $now,
        public readonly ?string $paymentMethod = null,
        public readonly ?string $shippingCountry = null,
        public readonly ?string $device = null,
        public readonly ?int $birthdayMonth = null,
        public readonly ?string $currency = null,
        public readonly string $mode = self::MODE_CART,
        public readonly ?string $guestKey = null,
        public readonly bool $deferPaymentMethod = false,
        public readonly ?CalculationReads $reads = null,
    ) {}

    /**
     * 결제수단 조건 판정을 미룬 사본을 만듭니다.
     *
     * `payment_method_affects_price` 는 「결제수단 조건이 걸린 후보가 하나라도 있는가」라, 지금 고른 수단으로 걸러진 뒤에는
     * 알 수 없다. 후보를 이 사본으로 모은 뒤 `DiscountConditionEvaluator::matchesPaymentMethod()` 로 원래 맥락에 대해 거른다.
     *
     * @return self 결제수단 판정을 미룬 맥락
     */
    public function withDeferredPaymentMethod(): self
    {
        return new self(
            userId: $this->userId,
            grade: $this->grade,
            now: $this->now,
            paymentMethod: $this->paymentMethod,
            shippingCountry: $this->shippingCountry,
            device: $this->device,
            birthdayMonth: $this->birthdayMonth,
            currency: $this->currency,
            mode: $this->mode,
            guestKey: $this->guestKey,
            deferPaymentMethod: true,
            reads: $this->reads,
        );
    }

    /**
     * 지금 요청의 기기를 판정합니다 — 기기 조건(devices) 판정용 (UserAgentClassifier).
     *
     * 장바구니·주문서·주문 생성이 같은 값을 써야 주문서 금액과 주문 생성 금액이 어긋나지 않는다.
     *
     * @return string|null desktop·mobile·tablet (요청이 없거나 판정 불가면 null)
     */
    public static function requestDevice(): ?string
    {
        if (! app()->bound('request')) {
            return null;
        }
        $type = \App\Analytics\UserAgentClassifier::classify(request()->userAgent())['device_type'] ?? null;
        $value = $type instanceof \BackedEnum ? (string) $type->value : null;

        return in_array($value, ['desktop', 'mobile', 'tablet'], true) ? $value : null;
    }

    /**
     * 목록·상세 가격 모드인가 — 줄마다 그 상품 1개만 사는 주문으로 보고 조건·한도를 판정한다.
     *
     * @return bool quote 모드면 true
     */
    public function isQuote(): bool
    {
        return $this->mode === self::MODE_QUOTE;
    }

    /**
     * 등급 ID 를 반환합니다.
     *
     * @return int|null 등급 ID (비회원 null)
     */
    public function gradeId(): ?int
    {
        return $this->grade?->id !== null ? (int) $this->grade->id : null;
    }

    /**
     * 배열로 변환합니다 (로그·디버그용).
     *
     * @return array<string, mixed> 맥락
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'grade_id' => $this->gradeId(),
            'now' => $this->now->toIso8601String(),
            'payment_method' => $this->paymentMethod,
            'shipping_country' => $this->shippingCountry,
            'device' => $this->device,
            'birthday_month' => $this->birthdayMonth,
            'currency' => $this->currency,
            'mode' => $this->mode,
        ];
    }
}
