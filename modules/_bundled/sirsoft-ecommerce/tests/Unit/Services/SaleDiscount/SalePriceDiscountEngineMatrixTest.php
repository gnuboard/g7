<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Services\SaleDiscount;

use Modules\Sirsoft\Ecommerce\Support\RemainingApportioner;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 판매가 할인 엔진 매트릭스 — 「B 15 × D 3(과세·면세·혼합) × 옵션 조정 있음/없음 = 90」.
 *
 * 실제 규칙 행(타임세일·기획전·등급 상시할인)을 만들고 계산기로 돌린 줄별 할인액을 독립 계산(오라클)과 비교한다.
 * 줄 2개(판매가 23,000 × 2 · 17,500 × 1), 골드 회원. 케이스 이름 = `B|D|adj`.
 */
class SalePriceDiscountEngineMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** D 3종 — [줄0, 줄1] 과세 */
    public const D = ['taxable' => ['taxable', 'taxable'], 'tax_free' => ['tax_free', 'tax_free'], 'mixed' => ['taxable', 'tax_free']];

    /**
     * 등급·통화·적립금 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * B × D × 옵션 조정 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: int}> 이름 → [B, D, 옵션 조정]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (self::SALE_KINDS as $b) {
            foreach (array_keys(self::D) as $d) {
                foreach ([0, 2000] as $adj) {
                    $cases["{$b}|{$d}|adj{$adj}"] = [$b, $d, $adj];
                }
            }
        }

        return $cases;
    }

    /**
     * 차원값마다 독립 계산한 줄별 종류별 할인액.
     *
     * @param  string  $b  판매가 할인 차원
     * @param  array<int, array{price: int, qty: int, unit: int}>  $lines  줄
     * @return array<int, array{timesale: int, exhibition: int, grade: int}> 줄 → 종류별 금액
     */
    private function oracle(string $b, array $lines): array
    {
        $out = [];
        $pct = fn (int $base, float $rate) => (int) floor($base * $rate / 100);
        foreach ($lines as $i => $l) {
            $base = $l['unit'] * $l['qty'];
            $salePrice = (int) round($l['price'] * 0.8);
            $ts = $ex = $gr = 0;
            switch ($b) {
                case 'timesale_price': $ts = min($base, ($l['price'] - $salePrice) * $l['qty']);
                    break;
                case 'timesale_rate': $ts = $pct($base, 15);
                    break;
                case 'timesale_grade': $ts = min($base, ($l['price'] - $salePrice) * $l['qty']);
                    $ts += $pct($base - $ts, 5);
                    break;
                case 'exhibition_base': $ex = $pct($base, 12);
                    break;
                case 'exhibition_grade': $ex = $pct($base, 18);
                    break;
                case 'exhibition_section': $ex = $pct($base, 20);
                    break;
                case 'grade_rate': $gr = $pct($base, 10);
                    break;
                case 'grade_fixed': $gr = min($base, 1500 * $l['qty']);
                    break;
                case 'stack': $ts = $pct($base, 10);
                    $gr = $pct($base - $ts, 10);
                    break;
                case 'best_one': $gr = $pct($base, 15);
                    break;
                case 'exclusive': $ex = $pct($base, 25);
                    $gr = $pct($base - $ex, 10);
                    break;
                case 'order_cap':
                case 'month_cap': $gr = $pct($base, 30);
                    break;
            }
            $out[$i] = ['timesale' => $ts, 'exhibition' => $ex, 'grade' => $gr];
        }
        // 한도 — 주문 1건 4,000 · 월 9,000 − 사용 4,000 = 5,000 을 할인액 비율로
        $cap = ['order_cap' => 4000, 'month_cap' => 5000][$b] ?? null;
        if ($cap !== null && array_sum(array_column($out, 'grade')) > $cap) {
            $shares = RemainingApportioner::apportion(array_column($out, 'grade'), $cap);
            foreach ($out as $i => $row) {
                $out[$i]['grade'] = (int) $shares[$i];
            }
        }

        return $out;
    }

    #[DataProvider('cases')]
    /**
     * 판매가 할인 15종 × 과세 구성 × 옵션 조정마다 줄별 타임세일·기획전·등급 할인액이 독립 계산과 같고, 과세 구성과
     * 무관하게(할인은 과세 종류를 보지 않는다) 같은 값이며, 계산 결과가 INV-1~5 를 지키는지 확인한다.
     *
     * @scenario case=engine_matrix_matches_oracle
     *
     * @effects engine_matrix_matches_oracle
     *
     * @param  string  $b  판매가 할인 차원
     * @param  string  $d  과세 구성
     * @param  int  $adj  옵션 가격 조정
     * @return void 반환값 없음
     */
    public function test_engine_matrix_matches_oracle(string $b, string $d, int $adj): void
    {
        $case = "{$b}|{$d}|adj{$adj}";
        $specs = [['price' => 23000, 'qty' => 2], ['price' => 17500, 'qty' => 1]];
        $products = $lines = [];
        $options = [];
        foreach (self::D[$d] as $i => $tax) {
            [$products[$i], $options[$i]] = $this->scenarioProduct($specs[$i]['price'], $tax, $adj);
            $lines[] = [$options[$i], $specs[$i]['qty']];
            $specs[$i]['unit'] = $specs[$i]['price'] + $adj;
        }
        $member = $this->scenarioMember();
        $this->applySaleKind($b, $products, $member->id);

        $result = $this->scenarioCalc($this->scenarioInput($lines, $member->id));
        $expected = $this->oracle($b, $specs);

        $byOption = collect($result->items)->keyBy('productOptionId');
        foreach ($options as $i => $option) {
            $item = $byOption[$option->id];
            $this->assertSame($expected[$i], [
                'timesale' => $item->timesaleDiscountAmount,
                'exhibition' => $item->exhibitionDiscountAmount,
                'grade' => $item->gradeDiscountAmount,
            ], "[{$case}] 줄 {$i} 종류별 할인액");
            $this->assertSame(array_sum($expected[$i]), $item->saleDiscountAmount, "[{$case}] 줄 {$i} 판매가 할인");
        }
        $this->assertCalcInvariants($result, $case);
    }
}
