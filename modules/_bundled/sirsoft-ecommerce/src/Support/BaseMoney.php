<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;

/**
 * 기준 통화 금액의 자릿수 규칙
 *
 * 주문 계산은 기준 통화가 쓰는 소수 자리까지 한다 — 원·엔처럼 소수를 쓰지 않는 통화는 정수, 달러·유로는 소수 2자리다.
 * 금액을 만드는 자리(할인·배송비·안분·부가세)는 `(int)`·`floor` 를 직접 쓰지 않고 이 값 객체를 지난다.
 *
 * 자릿수가 0 이면 모든 메서드가 종전 정수 연산과 같은 값·같은 형식(int)을 돌려준다. 소수 통화에서는 이진 부동소수 잔차
 * (45.05 가 45.050000000000004)가 남지 않게 자릿수로 다듬은 float 를 돌려준다.
 */
final class BaseMoney
{
    /** 금액 칸(decimal(n,2))이 담을 수 있는 최대 소수 자릿수 */
    public const MAX_SCALE = 2;

    /** 소수 자릿수 */
    public readonly int $scale;

    /** 최소 단위 1을 만드는 배수 (10^scale) */
    private readonly int $factor;

    /**
     * @param  int  $scale  기준 통화 소수 자릿수 (0 ~ 2 로 맞춘다)
     */
    public function __construct(int $scale = 0)
    {
        $this->scale = max(0, min(self::MAX_SCALE, $scale));
        $this->factor = 10 ** $this->scale;
    }

    /**
     * 기준 통화의 자릿수로 만듭니다.
     *
     * 주문 재계산은 주문 시점 스냅샷을 넘긴다 — 이후 통화 설정이 바뀌어도 과거 주문은 그때 자릿수로 계산한다.
     * 자릿수가 적히지 않은 통화 설정은 정수로 본다(주문 스냅샷을 만드는 쪽과 같은 기본값).
     *
     * @param  array|null  $currencySnapshot  주문의 통화 스냅샷 (새 계산이면 null)
     * @param  CurrencyConversionService|null  $currency  통화 서비스 (null 이면 컨테이너에서 얻는다)
     * @return self 자릿수 규칙
     */
    public static function forBaseCurrency(?array $currencySnapshot = null, ?CurrencyConversionService $currency = null): self
    {
        $currency ??= app(CurrencyConversionService::class);
        $code = (string) ($currencySnapshot['base_currency'] ?? $currency->getDefaultCurrency());

        $snapshotRate = $currencySnapshot['exchange_rates'][$code] ?? null;
        if (is_array($snapshotRate) && isset($snapshotRate['decimal_places'])) {
            return new self((int) $snapshotRate['decimal_places']);
        }

        foreach ((array) $currency->getCurrencySettings() as $setting) {
            if (($setting['code'] ?? null) === $code) {
                return new self((int) ($setting['decimal_places'] ?? 0));
            }
        }

        return new self;
    }

    /**
     * 주문의 자릿수로 만듭니다.
     *
     * 계산 판이 없는 1.5.0 이전 주문은 정수로 계산해 저장했으므로 정수를 유지한다 — 재계산 결과가 저장값과 어긋나지 않게 한다.
     *
     * @param  Order  $order  주문
     * @return self 자릿수 규칙
     */
    public static function forOrder(Order $order): self
    {
        return (int) ($order->order_meta['calculation_version'] ?? 1) >= 2
            ? self::forBaseCurrency($order->currency_snapshot ?? [])
            : new self;
    }

    /**
     * 합산 잔차를 지우고, 소수 아래가 없는 금액은 정수 형식으로 맞춥니다 (10000.0 → 10000, 45.050000000000004 → 45.05).
     *
     * 계산 결과 DTO 가 쓴다 — 응답 JSON 과 스냅샷에 원화 금액이 `10000.0` 으로 실리지 않게 한다.
     *
     * @param  mixed  $amount  금액 (DB 소수 문자열 포함, null 은 0)
     * @return int|float 정수면 int, 소수가 있으면 float
     */
    public static function tidy(mixed $amount): int|float
    {
        if (is_int($amount)) {
            return $amount;
        }
        $amount = round((float) $amount, self::MAX_SCALE);

        return $amount === floor($amount) && abs($amount) < PHP_INT_MAX ? (int) $amount : $amount;
    }

    /**
     * 이미 확정된 금액을 자릿수에 맞춘 수로 읽습니다.
     *
     * 자릿수 0 에서는 종전 `(int)` 변환과 같다(소수 아래를 버린다).
     *
     * @param  mixed  $amount  금액 (DB 소수 문자열 포함, null 은 0)
     * @return int|float 금액
     */
    public function of(mixed $amount): int|float
    {
        return $this->scale === 0 ? (int) $amount : round((float) $amount, $this->scale);
    }

    /**
     * 최소 단위 아래를 버립니다.
     *
     * @param  int|float  $amount  계산한 금액
     * @return int|float 금액
     */
    public function floor(int|float $amount): int|float
    {
        // 소수 통화: 4.35 × 100 = 434.99999999999994 가 한 단위 아래로 떨어지지 않게 잔차를 먼저 지운다
        return $this->scale === 0 ? (int) floor($amount) : $this->fromUnits((int) floor(round($amount * $this->factor, 6)));
    }

    /**
     * 최소 단위로 반올림합니다.
     *
     * @param  int|float  $amount  계산한 금액
     * @return int|float 금액
     */
    public function round(int|float $amount): int|float
    {
        return $this->scale === 0 ? (int) round($amount) : $this->fromUnits((int) round(round($amount * $this->factor, 6)));
    }

    /**
     * 금액 목록을 더합니다 (부동소수 잔차 없이).
     *
     * @param  array<int|string, int|float>  $amounts  금액 목록
     * @return int|float 합계
     */
    public function sum(array $amounts): int|float
    {
        return $this->of(array_sum($amounts));
    }

    /**
     * 금액을 최소 단위 개수(정수)로 바꿉니다 (안분은 이 정수 위에서 한다).
     *
     * @param  int|float  $amount  금액
     * @return int 최소 단위 개수 (단위 아래는 버린다)
     */
    public function toUnits(int|float $amount): int
    {
        return $this->scale === 0 ? (int) floor($amount) : (int) floor(round($amount * $this->factor, 6));
    }

    /**
     * 최소 단위 개수를 금액으로 되돌립니다.
     *
     * @param  int  $units  최소 단위 개수
     * @return int|float 금액
     */
    public function fromUnits(int $units): int|float
    {
        return $this->scale === 0 ? $units : round($units / $this->factor, $this->scale);
    }

    /**
     * 최소 단위 금액(원 1, 달러 0.01)을 반환합니다.
     *
     * @return int|float 최소 단위 금액
     */
    public function step(): int|float
    {
        return $this->fromUnits(1);
    }
}
