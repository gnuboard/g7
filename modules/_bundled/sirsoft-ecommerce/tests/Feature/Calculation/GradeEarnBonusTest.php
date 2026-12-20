<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Calculation;

use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\BuildsSaleDiscountScenarios;
use Modules\Sirsoft\Ecommerce\Tests\Concerns\CalcInvariantAssertions;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 등급 적립 추가분 — % 는 적립 기준액(7-b 줄 금액) × %, 정액은 주문상품 줄마다(수량 무관),
 * 상품별 적립값이 정해진 줄에도 얹을지는 `member_grade.earn_bonus_on_option_value`.
 */
class GradeEarnBonusTest extends ModuleTestCase
{
    use BuildsSaleDiscountScenarios;
    use CalcInvariantAssertions;

    /**
     * 등급·통화·적립금(기본 1%) 정책을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSaleScenario();
    }

    /**
     * 케이스 — [등급 적립 유형, 값, 상품별 적립값 줄에도 얹음].
     *
     * @return array<string, array{0: string, 1: float, 2: bool}> 이름 → 케이스
     */
    public static function cases(): array
    {
        return [
            'percent_on_option_value' => ['percent', 2, true],
            'percent_not_on_option_value' => ['percent', 2, false],
            'fixed_on_option_value' => ['fixed', 500, true],
            'fixed_not_on_option_value' => ['fixed', 500, false],
            'none' => ['none', 0, true],
        ];
    }

    #[DataProvider('cases')]
    /**
     * 줄 3개(기본 적립 20,000 × 2 · 기본 적립 15,000 × 1 · 상품별 정액 적립 300 짜리 9,900 × 3) 에 판매가 할인 10% 를 걸고
     * 등급 적립을 켜면, 줄 적립액이 「기본(또는 상품별) 적립 + 등급 추가분」이고 추가분이 % 는 줄 금액 × %, 정액은 줄마다 한 번이며
     * 상품별 적립값 줄에는 설정에 따라 얹히는지 확인한다.
     *
     * @scenario case=grade_earn_bonus
     *
     * @effects grade_earn_bonus
     *
     * @param  string  $type  등급 적립 유형
     * @param  float  $value  값
     * @param  bool  $onOptionValue  상품별 적립값 줄에도 얹음
     * @return void 반환값 없음
     */
    public function test_grade_earn_bonus_per_line(string $type, float $value, bool $onOptionValue): void
    {
        $this->goldGrade->update(['earn_bonus_type' => $type, 'earn_bonus_value' => $value]);
        app(EcommerceSettingsService::class)->setSetting('member_grade.earn_bonus_on_option_value', $onOptionValue);
        app()->forgetInstance(MemberGradeService::class);
        $policy = $this->scenarioShippingPolicy(ChargePolicyEnum::FIXED, 3000, null);
        [$p1, $o1] = $this->scenarioProduct(20000, 'taxable', 0, $policy);
        [$p2, $o2] = $this->scenarioProduct(15000, 'tax_free', 0, $policy);
        [$p3, $o3] = $this->scenarioProduct(9900, 'taxable', 0, $policy);
        $o3->forceFill(['mileage_type' => 'fixed', 'mileage_value' => 300])->save();
        $member = $this->scenarioMember();
        $this->applySaleKind('grade_rate', [$p1, $p2, $p3]);

        $r = $this->scenarioCalc($this->scenarioInput([[$o1, 2], [$o2, 1], [$o3, 3]], $member->id));

        $this->assertCalcInvariants($r, "earn|{$type}");
        foreach ($r->items as $item) {
            $optionValue = $item->productOptionId === $o3->id;
            $base = $optionValue ? 300 * 3 : (int) floor($item->finalAmount * 1 / 100);
            $bonus = match (true) {
                $type === 'none', $optionValue && ! $onOptionValue => 0,
                $type === 'fixed' => 500,
                default => (int) floor($item->finalAmount * $value / 100),
            };
            $this->assertSame($base + $bonus, (int) $item->pointsEarning, "줄 {$item->productOptionId} 적립 = 기본 {$base} + 등급 {$bonus}");
            $this->assertSame($bonus === 0 ? null : $bonus, $item->metadata['grade_earn_bonus']['amount'] ?? null, "줄 {$item->productOptionId} 등급 적립 메타");
        }
    }
}
