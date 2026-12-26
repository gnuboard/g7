<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services;

use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasMultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Tests\PureTestCase;

/**
 * 통화 절사·올림의 이진 부동소수 잔차 테스트
 *
 * 환산값은 곱셈 결과라 정확한 정수여야 할 값이 한 칸 모자라거나 넘친다
 * (19.99 × 1300 = 25986.999999999996, 0.1 + 0.2 = 0.30000000000000004). 그대로 `floor`·`ceil` 하면
 * 25,987원이 25,986원이 되고 0.30달러가 0.31달러가 된다. 단위로 나눈 값을 소수 9자리로 다듬은 뒤
 * 절사·올림한다 — 적립 절사(`MileageRounding`)·무게 단위 올림과 같은 규칙이다.
 */
class CurrencyBinaryResidueRoundingTest extends PureTestCase
{
    /**
     * 결제·주문 경로(`CurrencyConversionService`)의 절사·올림은 이진 잔차로 한 단위 어긋나지 않는다
     *
     * @scenario case=server_floor_ceil_ignores_binary_residue
     *
     * @effects floor_ceil_ignore_binary_residue
     *
     * @return void 반환값 없음
     */
    public function test_conversion_service_ignores_binary_residue(): void
    {
        $this->assertRoundingIgnoresResidue(fn (float $p, string $u, string $m) => (new CurrencyConversionService)->applyRounding($p, $u, $m));
    }

    /**
     * 상품·리소스 표시 경로(`HasMultiCurrencyPrices`)도 같은 값을 낸다
     *
     * @scenario case=server_floor_ceil_ignores_binary_residue
     *
     * @effects floor_ceil_ignore_binary_residue
     *
     * @return void 반환값 없음
     */
    public function test_resource_trait_ignores_binary_residue(): void
    {
        $host = new class
        {
            use HasMultiCurrencyPrices {
                applyRounding as public;
            }
        };

        $this->assertRoundingIgnoresResidue(fn (float $p, string $u, string $m) => $host->applyRounding($p, $u, $m));
    }

    /**
     * 잔차 사례와 정상 사례를 함께 검사합니다.
     *
     * @param  callable(float, string, string): float  $round  검사할 절사 함수
     * @return void 반환값 없음
     */
    private function assertRoundingIgnoresResidue(callable $round): void
    {
        $this->assertSame(25987.0, $round((19.99 / 1) * 1300, '1', 'floor'), '19.99달러 × 1300 은 25,987원이다(잔차로 25,986 이 되면 안 됨)');
        $this->assertSame(-25987.0, $round(-(19.99 / 1) * 1300, '1', 'floor'));
        $this->assertSame(0.3, $round(0.1 + 0.2, '0.01', 'ceil'), '0.30000000000000004 를 올림해 0.31 이 되면 안 됨');
        $this->assertSame(1.15, $round(1.15, '0.01', 'floor'), '1.15 / 0.01 = 114.99999999999999 를 절사해 1.14 가 되면 안 됨');

        // 잔차가 아닌 실제 끝자리는 그대로 절사·올림한다.
        $this->assertSame(25986.0, $round(25986.9, '1', 'floor'));
        $this->assertSame(25987.0, $round(25986.0001, '1', 'ceil'));
        $this->assertSame(0.31, $round(0.301, '0.01', 'ceil'));
    }
}
