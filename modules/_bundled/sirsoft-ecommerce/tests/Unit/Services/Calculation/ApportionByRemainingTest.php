<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services\Calculation;

use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationRules;
use Modules\Sirsoft\Ecommerce\Support\RemainingApportioner;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 남은 금액 비례 배분과 계산 판 규칙.
 */
class ApportionByRemainingTest extends ModuleTestCase
{
    /**
     * 배분 경우.
     *
     * @return array<string, array{0: array, 1: int, 2: array}> 남은 금액, 나눌 금액, 기대 몫
     */
    public static function cases(): array
    {
        return [
            'proportional' => [['a' => 30000, 'b' => 10000], 4000, ['a' => 3000, 'b' => 1000]],
            'largest_remainder' => [['a' => 1, 'b' => 1, 'c' => 1], 2, ['a' => 1, 'b' => 1, 'c' => 0]],
            'cap_and_redistribute' => [['a' => 100, 'b' => 10000], 5000, ['a' => 50, 'b' => 4950]],
            'amount_exceeds_total' => [['a' => 300, 'b' => 200], 1000, ['a' => 300, 'b' => 200]],
            'zero_line_gets_nothing' => [['a' => 0, 'b' => 5000], 1000, ['a' => 0, 'b' => 1000]],
            'negative_amount' => [['a' => 1000], -5, ['a' => 0]],
        ] + self::matrixCases();
    }

    /**
     * 계획 8-2 차원 조합 — 줄 수(1·2·5) × 금액(0·1원·나머지 발생·몫 초과) × 남은 금액 0 줄(없음·있음) = 24.
     *
     * 기대 몫은 손으로 계산한 값이다(내림 + 큰 나머지 순, 같으면 앞 줄). 「몫 초과」는 나눌 금액이 남은 금액 합보다 커서
     * 줄마다 남은 금액에서 잘리는 경우다.
     *
     * @return array<string, array{0: array, 1: int, 2: array}> 이름(차원값을 이은 문자열) → 남은 금액, 나눌 금액, 기대 몫
     */
    private static function matrixCases(): array
    {
        // [줄 수][0 줄 포함 여부] → [남은 금액, [금액 종류 → [나눌 금액, 기대 몫]]]
        $grid = [
            1 => [
                'no' => [['a' => 1000], [
                    'zero' => [0, ['a' => 0]],
                    'one' => [1, ['a' => 1]],
                    'remainder' => [333, ['a' => 333]],
                    'overflow' => [1500, ['a' => 1000]],
                ]],
                'yes' => [['a' => 0], [
                    'zero' => [0, ['a' => 0]],
                    'one' => [1, ['a' => 0]],
                    'remainder' => [333, ['a' => 0]],
                    'overflow' => [1500, ['a' => 0]],
                ]],
            ],
            2 => [
                'no' => [['a' => 2000, 'b' => 1000], [
                    'zero' => [0, ['a' => 0, 'b' => 0]],
                    'one' => [1, ['a' => 1, 'b' => 0]],
                    'remainder' => [100, ['a' => 67, 'b' => 33]],
                    'overflow' => [4000, ['a' => 2000, 'b' => 1000]],
                ]],
                'yes' => [['a' => 0, 'b' => 3000], [
                    'zero' => [0, ['a' => 0, 'b' => 0]],
                    'one' => [1, ['a' => 0, 'b' => 1]],
                    'remainder' => [100, ['a' => 0, 'b' => 100]],
                    'overflow' => [4000, ['a' => 0, 'b' => 3000]],
                ]],
            ],
            5 => [
                'no' => [['a' => 100, 'b' => 200, 'c' => 300, 'd' => 150, 'e' => 250], [
                    'zero' => [0, ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0, 'e' => 0]],
                    'one' => [1, ['a' => 0, 'b' => 0, 'c' => 1, 'd' => 0, 'e' => 0]],
                    // 정확 몫 0.7·1.4·2.1·1.05·1.75 → 내림 0·1·2·1·1(5) + 나머지 큰 순 e(.75)·a(.7)
                    'remainder' => [7, ['a' => 1, 'b' => 1, 'c' => 2, 'd' => 1, 'e' => 2]],
                    'overflow' => [1500, ['a' => 100, 'b' => 200, 'c' => 300, 'd' => 150, 'e' => 250]],
                ]],
                'yes' => [['a' => 0, 'b' => 300, 'c' => 0, 'd' => 300, 'e' => 400], [
                    'zero' => [0, ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0, 'e' => 0]],
                    'one' => [1, ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0, 'e' => 1]],
                    // 정확 몫 2.1·2.1·2.8 → 내림 2·2·2(6) + 나머지 큰 순 e(.8)
                    'remainder' => [7, ['a' => 0, 'b' => 2, 'c' => 0, 'd' => 2, 'e' => 3]],
                    'overflow' => [1500, ['a' => 0, 'b' => 300, 'c' => 0, 'd' => 300, 'e' => 400]],
                ]],
            ],
        ];

        $cases = [];
        foreach ($grid as $lines => $byZero) {
            foreach ($byZero as $zeroLine => [$remaining, $byAmount]) {
                foreach ($byAmount as $amountKind => [$amount, $expected]) {
                    $cases["lines{$lines}|{$amountKind}|zeroLine:{$zeroLine}"] = [$remaining, $amount, $expected];
                }
            }
        }

        return $cases;
    }

    /**
     * 남은 금액 비례 배분이 기대 몫과 같고, 몫의 합이 나눌 금액(0 이상·남은 합 이하)으로 보존되며 줄마다 남은 금액을 넘지 않는지 확인한다.
     *
     * @scenario case=apportion_by_remaining
     *
     * @effects sum_preserved_and_capped
     *
     * @param  array<string, int>  $remaining  줄별 남은 금액
     * @param  int  $amount  나눌 금액
     * @param  array<string, int>  $expected  줄별 기대 몫
     * @return void 반환값 없음
     */
    #[DataProvider('cases')]
    public function test_apportion(array $remaining, int $amount, array $expected): void
    {
        $shares = RemainingApportioner::apportion($remaining, $amount);

        $this->assertSame($expected, $shares);
        $this->assertSame(min(max(0, $amount), (int) array_sum($remaining)), array_sum($shares), '합계 보존');
        foreach ($shares as $key => $share) {
            $this->assertGreaterThanOrEqual(0, $share);
            $this->assertLessThanOrEqual((int) $remaining[$key], $share, '줄 상한');
        }
    }

    /**
     * 계산 판 규칙이 v1 은 판매가 할인·등급 배송 혜택·차감 뒤 과세 확정 없이 소계 배분을, v2 는 모두 켜고 남은 금액 배분을 쓰며, 모르는 판은 v2 로 떨어지는지 확인한다.
     *
     * @scenario case=calculation_rules_by_version
     *
     * @effects v1_v2_branch_values
     *
     * @return void 반환값 없음
     */
    public function test_calculation_rules_by_version(): void
    {
        $v1 = CalculationRules::forVersion(1);
        $v2 = CalculationRules::forVersion(2);
        $this->assertFalse($v1->hasSaleDiscountStep());
        $this->assertFalse($v1->hasGradeShippingBenefit());
        $this->assertFalse($v1->finalizesTaxAfterDeductions());
        $this->assertSame('subtotal', $v1->apportioner());
        $this->assertTrue($v2->hasSaleDiscountStep());
        $this->assertTrue($v2->hasGradeShippingBenefit());
        $this->assertTrue($v2->finalizesTaxAfterDeductions());
        $this->assertSame('remaining', $v2->apportioner());
        $this->assertSame(2, CalculationRules::forVersion(7)->version);
    }
}
