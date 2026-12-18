<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Enums;

use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * ReviewStatus Enum 단위 테스트
 *
 * ReviewStatus의 값, 라벨, variant, badgeColor, values(), toSelectOptions() 메서드를 검증합니다.
 *
 * @scenario-manifest modules/_bundled/sirsoft-ecommerce/tests/scenarios/review-approval.yaml
 */
class ReviewStatusTest extends ModuleTestCase
{
    /**
     * 네 상태의 저장 값이 정해진 글자와 같다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_has_correct_values(): void
    {
        $this->assertEquals('visible', ReviewStatus::VISIBLE->value);
        $this->assertEquals('hidden', ReviewStatus::HIDDEN->value);
        $this->assertEquals('pending', ReviewStatus::PENDING->value);
        $this->assertEquals('rejected', ReviewStatus::REJECTED->value);
    }

    /**
     * 상태는 노출·숨김·승인 대기·반려 네 가지다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_cases_count(): void
    {
        $this->assertCount(4, ReviewStatus::cases());
    }

    /**
     * 라벨은 빈 글자가 아니다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_label_returns_string(): void
    {
        $label = ReviewStatus::VISIBLE->label();

        $this->assertIsString($label);
        $this->assertNotEmpty($label);
    }

    /**
     * 상태마다 배지 종류가 정해져 있다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_variant_returns_correct_values(): void
    {
        $this->assertEquals('success', ReviewStatus::VISIBLE->variant());
        $this->assertEquals('secondary', ReviewStatus::HIDDEN->variant());
        $this->assertEquals('warning', ReviewStatus::PENDING->variant());
        $this->assertEquals('danger', ReviewStatus::REJECTED->variant());
    }

    /**
     * 상태마다 배지 색이 정해져 있다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_badge_color_returns_correct_values(): void
    {
        $this->assertEquals('blue', ReviewStatus::VISIBLE->badgeColor());
        $this->assertEquals('gray', ReviewStatus::HIDDEN->badgeColor());
        $this->assertEquals('yellow', ReviewStatus::PENDING->badgeColor());
        $this->assertEquals('red', ReviewStatus::REJECTED->badgeColor());
    }

    /**
     * 값 목록에 네 상태가 모두 들어 있다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_values_returns_all_string_values(): void
    {
        $values = ReviewStatus::values();

        $this->assertIsArray($values);
        $this->assertCount(4, $values);
        $this->assertContains('visible', $values);
        $this->assertContains('hidden', $values);
        $this->assertContains('pending', $values);
        $this->assertContains('rejected', $values);
    }

    /**
     * 선택 목록은 상태마다 값과 라벨을 글자로 준다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_to_select_options_returns_correct_structure(): void
    {
        $options = ReviewStatus::toSelectOptions();

        $this->assertIsArray($options);
        $this->assertCount(4, $options);

        foreach ($options as $option) {
            $this->assertArrayHasKey('value', $option);
            $this->assertArrayHasKey('label', $option);
            $this->assertIsString($option['value']);
            $this->assertIsString($option['label']);
        }
    }

    /**
     * 선택 목록에 네 상태가 모두 들어 있다.
     *
     * @scenario step=moderate
     *
     * @effects review_status_enum_has_four_states
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function test_to_select_options_contains_all_cases(): void
    {
        $options = ReviewStatus::toSelectOptions();
        $values = array_column($options, 'value');

        $this->assertContains('visible', $values);
        $this->assertContains('hidden', $values);
        $this->assertContains('pending', $values);
        $this->assertContains('rejected', $values);
    }
}
