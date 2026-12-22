<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Support;

use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\RemainingApportioner;
use Modules\Sirsoft\Ecommerce\Support\VatCalculator;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 기준 통화 금액 자릿수 규칙 — 정수 통화는 종전 정수 연산 그대로, 소수 통화는 최소 단위까지.
 */
class BaseMoneyTest extends ModuleTestCase
{
    /**
     * 자릿수 0 은 종전 `(int)`·`floor`·`round` 와 값과 형식이 같다.
     *
     * @scenario case=base_money_integer_currency_matches_legacy_int
     *
     * @effects base_money_integer_currency_matches_legacy_int
     *
     * @return void 반환값 없음
     */
    public function test_integer_currency_matches_legacy_integer_math(): void
    {
        $won = new BaseMoney(0);
        foreach ([0, 1, 999.4, 999.5, 999.999, 12345.67, '1500.50', null] as $value) {
            $this->assertSame((int) $value, $won->of($value));
            $this->assertSame((int) floor((float) $value), $won->floor((float) $value));
            $this->assertSame((int) round((float) $value), $won->round((float) $value));
        }
        $this->assertSame(1, $won->step());
    }

    /**
     * 소수 통화는 이진 부동소수 잔차로 한 단위가 어긋나지 않는다.
     *
     * @scenario case=base_money_cent_math_has_no_float_residue
     *
     * @effects base_money_cent_math_has_no_float_residue
     *
     * @return void 반환값 없음
     */
    public function test_cent_math_has_no_float_residue(): void
    {
        $usd = new BaseMoney(2);

        $this->assertSame(4.35, $usd->floor(4.35), '4.35 × 100 = 434.999… 가 4.34 로 떨어지지 않는다');
        $this->assertSame(0.3, $usd->sum([0.1, 0.2]));
        $this->assertSame(5.99, $usd->floor(5.997));
        $this->assertSame(6.0, $usd->round(5.997));
        $this->assertSame(0.01, $usd->step());
        for ($cents = 0; $cents <= 20000; $cents++) {
            $this->assertSame($cents, $usd->toUnits($cents / 100));
        }
        $this->assertSame(10000, BaseMoney::tidy(10000.0));
        $this->assertSame(45.05, BaseMoney::tidy(45.050000000000004));
        $this->assertSame(2, (new BaseMoney(5))->scale, '금액 칸이 담는 2자리를 넘지 않는다');
    }

    /**
     * 안분은 센트 단위로도 합계가 정확하고 줄별 남은 금액을 넘지 않는다.
     *
     * @scenario case=base_money_apportion_preserves_cents
     *
     * @effects base_money_apportion_preserves_cents
     *
     * @return void 반환값 없음
     */
    public function test_apportion_preserves_cent_total(): void
    {
        $usd = new BaseMoney(2);
        $remaining = ['a' => 19.99, 'b' => 0.05, 'c' => 33.33];
        for ($cents = 1; $cents <= 5337; $cents += 7) {
            $shares = RemainingApportioner::apportion($remaining, $cents / 100, $usd);
            $this->assertSame($cents, array_sum(array_map($usd->toUnits(...), $shares)));
            foreach ($shares as $key => $share) {
                $this->assertLessThanOrEqual($remaining[$key], $share);
            }
        }
        $this->assertSame(['a' => 1, 'b' => 0], RemainingApportioner::apportion(['a' => 3, 'b' => 2], 1), '자릿수를 안 주면 정수');
    }

    /**
     * 부가세는 기준 통화 최소 단위로 반올림한다.
     *
     * @scenario case=base_money_vat_rounds_to_minor_unit
     *
     * @effects base_money_vat_rounds_to_minor_unit
     *
     * @return void 반환값 없음
     */
    public function test_vat_rounds_to_minor_unit(): void
    {
        $this->assertSame(1.82, VatCalculator::fromTaxableAmount(19.99, 10.0, new BaseMoney(2)));
        $this->assertSame(909, VatCalculator::fromTaxableAmount(10000, 10.0));
    }
}
