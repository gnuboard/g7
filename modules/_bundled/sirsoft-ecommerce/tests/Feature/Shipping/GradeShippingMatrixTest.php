<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Shipping;

use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 등급 배송비 혜택 매트릭스 — 「F 8 × 등급 혜택 3(없음·무료·기준 낮춤) × 해외 스위치 2 × 부분취소 후 조건 재판정 = 96」.
 *
 * 등급 배송비 혜택(S24)은 기본 배송비에만 할인 줄로 걸리고(도서산간 추가비는 유지), 기준 낮춤은 조건부 무료 정책에만,
 * 해외 배송은 스위치가 켜졌을 때만 적용된다. 재판정 케이스는 같은 정책 줄(10,000원)을 더해 주문한 뒤 그 줄을 부분취소해
 * 남은 줄로 배송비·등급 혜택이 다시 판정되는지 본다. 케이스 이름 = `F|혜택|해외스위치|재판정`.
 */
class GradeShippingMatrixTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /** F 8종 — [정책 정의 키, 줄 [가격, 정책 키], 국가, 우편번호] */
    public const F = [
        'domestic_fixed' => [['A' => ['fixed', 3000, null, 0]], [[30000, 'A']], 'KR', '06236'],
        'conditional_minus1' => [['A' => ['conditional', 3000, 50000, 0]], [[49999, 'A']], 'KR', '06236'],
        'conditional_exact' => [['A' => ['conditional', 3000, 50000, 0]], [[50000, 'A']], 'KR', '06236'],
        'conditional_plus1' => [['A' => ['conditional', 3000, 50000, 0]], [[50001, 'A']], 'KR', '06236'],
        'remote_extra' => [['A' => ['fixed', 3000, null, 5000]], [[30000, 'A']], 'KR', '63100'],
        'overseas_us' => [['A' => ['fixed', 3000, null, 0, ['US' => 15000]]], [[30000, 'A']], 'US', '10001'],
        'two_policies' => [['A' => ['fixed', 3000, null, 0], 'B' => ['fixed', 2500, null, 0]], [[30000, 'A'], [20000, 'B']], 'KR', '06236'],
        'conditional_remote' => [['A' => ['conditional', 3000, 50000, 5000]], [[40000, 'A']], 'KR', '63100'],
    ];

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
     * 케이스.
     *
     * @return array<string, array{0: string, 1: string, 2: bool, 3: bool}> 이름 → [F, 혜택, 해외 스위치, 재판정]
     */
    public static function cases(): array
    {
        $cases = [];
        foreach (array_keys(self::F) as $f) {
            foreach (['none', 'free', 'threshold'] as $benefit) {
                foreach ([true, false] as $overseas) {
                    foreach ([false, true] as $rejudge) {
                        $cases["{$f}|{$benefit}|".($overseas ? 'overseas_on' : 'overseas_off').'|'.($rejudge ? 'after_partial_cancel' : 'at_order')] = [$f, $benefit, $overseas, $rejudge];
                    }
                }
            }
        }

        return $cases;
    }

    /**
     * 기대 배송비 — [기본 배송비 합, 추가 배송비 합, 등급 배송비 할인].
     *
     * @param  string  $f  배송 차원
     * @param  string  $benefit  등급 혜택
     * @param  bool  $overseas  해외 스위치
     * @return array{0: int, 1: int, 2: int} 기대
     */
    private function oracle(string $f, string $benefit, bool $overseas): array
    {
        [$policies, $lines, $country] = self::F[$f];
        $base = $extra = $grade = 0;
        foreach ($policies as $key => $def) {
            [$charge, $fee, $threshold, $remote] = $def;
            $total = array_sum(array_map(fn ($l) => $l[0], array_filter($lines, fn ($l) => $l[1] === $key)));
            if ($total === 0) {
                continue;
            }
            $policyFee = $country !== 'KR' ? (int) ($def[4][$country] ?? 0) : (($charge === 'conditional' && $total >= $threshold) ? 0 : $fee);
            $base += $policyFee;
            $extra += $country === 'KR' ? $remote : 0;
            if ($policyFee <= 0 || ($country !== 'KR' && ! $overseas)) {
                continue;
            }
            $isConditional = $country === 'KR' && $charge === 'conditional';
            $grade += match ($benefit) {
                'free' => $policyFee,
                'threshold' => ($isConditional && $total >= 30000) ? $policyFee : 0,
                default => 0,
            };
        }

        return [$base, $extra, min($grade, $base)];
    }

    #[DataProvider('cases')]
    /**
     * 배송 8종 × 등급 혜택 3종 × 해외 스위치 × 재판정마다 기본·추가 배송비와 등급 배송비 할인이 독립 계산과 같고(도서산간 추가비 유지·
     * 기준 낮춤은 조건부 무료만·해외는 스위치), 부분취소 뒤에도 남은 줄로 다시 판정되며 INV-1~5 를 지키는지 확인한다.
     *
     * @scenario case=grade_shipping_matrix
     *
     * @effects grade_shipping_matrix
     *
     * @param  string  $f  배송 차원
     * @param  string  $benefit  등급 혜택
     * @param  bool  $overseas  해외 스위치
     * @param  bool  $rejudge  부분취소 후 재판정
     * @return void 반환값 없음
     */
    public function test_grade_shipping_matrix(string $f, string $benefit, bool $overseas, bool $rejudge): void
    {
        $case = "{$f}|{$benefit}|".($overseas ? 'on' : 'off').'|'.($rejudge ? 'rejudge' : 'order');
        $this->goldGrade->update([
            'shipping_benefit_type' => $benefit,
            'shipping_benefit_threshold' => $benefit === 'threshold' ? 30000 : null,
            'shipping_benefit_overseas' => $overseas,
        ]);
        [$policyDefs, $lineDefs, $country, $zip] = self::F[$f];
        $policies = [];
        foreach ($policyDefs as $key => $def) {
            $policies[$key] = $this->scenarioShippingPolicy(
                $def[0] === 'conditional' ? ChargePolicyEnum::CONDITIONAL_FREE : ChargePolicyEnum::FIXED,
                $def[1], $def[2], $def[3], $def[4] ?? [],
            );
        }
        $lines = [];
        foreach ($lineDefs as [$price, $key]) {
            [, $option] = $this->scenarioProduct($price, 'taxable', 0, $policies[$key]);
            $lines[] = [$option, 1];
        }
        $member = $this->scenarioMember();
        [$base, $extra, $grade] = $this->oracle($f, $benefit, $overseas);

        if (! $rejudge) {
            $r = $this->scenarioCalc($this->scenarioInput($lines, $member->id, [], 0, $country, $zip));
            $this->assertShipping($r, $base, $extra, $grade, $case);

            return;
        }

        // 같은 정책 줄 10,000원을 더해 주문 → 그 줄 부분취소 → 남은 줄로 재판정
        [, $extraOption] = $this->scenarioProduct(10000, 'taxable', 0, $policies[array_key_first($policies)]);
        $order = $this->placeScenarioOrder($this->scenarioInput([...$lines, [$extraOption, 1]], $member->id, [], 0, $country, $zip));
        $row = $order->options->firstWhere('product_option_id', $extraOption->id);
        $paid = (float) $order->total_paid_amount;
        $preview = $this->cancelScenarioLines($order, [['order_option_id' => $row->id, 'cancel_quantity' => 1]]);

        $this->assertShipping($preview->recalculated, $base, $extra, $grade, $case);
        $this->assertRefundInvariant($preview, $paid, 0, $preview->refundAmount + $preview->refundPointsAmount, $paid, $case);
    }

    /**
     * 배송비 단언.
     *
     * @param  OrderCalculationResult  $r  계산 결과
     * @param  int  $base  기본 배송비
     * @param  int  $extra  추가 배송비
     * @param  int  $grade  등급 배송비 할인
     * @param  string  $case  케이스 이름
     * @return void 반환값 없음
     */
    private function assertShipping(OrderCalculationResult $r, int $base, int $extra, int $grade, string $case): void
    {
        $s = $r->summary;
        $this->assertSame([$base, $extra, $grade], [$s->baseShippingTotal, $s->extraShippingTotal, $s->gradeShippingDiscount], "[{$case}] [기본, 추가, 등급 할인]");
        $this->assertSame($base + $extra - $grade, $s->totalShipping - $s->shippingDiscount - $s->gradeShippingDiscount, "[{$case}] 배송 순액 (도서산간 추가비 유지)");
        $this->assertCalcInvariants($r, $case);
    }
}
