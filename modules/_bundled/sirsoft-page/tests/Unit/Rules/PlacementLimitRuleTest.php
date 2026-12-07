<?php

namespace Modules\Sirsoft\Page\Tests\Unit\Rules;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/RegistersPlacementPosition.php';

use Modules\Sirsoft\Page\Rules\PlacementLimitRule;
use Modules\Sirsoft\Page\Rules\RegisteredPlacementPosition;
use Modules\Sirsoft\Page\Tests\Concerns\RegistersPlacementPosition;
use Modules\Sirsoft\Page\Tests\ModuleTestCase;

/**
 * 자리에 페이지를 올릴 수 있는지 판정하는 규칙 — 상한, 중복, 등록되지 않은 자리(매니페스트 page-placements-admin.yaml).
 */
class PlacementLimitRuleTest extends ModuleTestCase
{
    use RegistersPlacementPosition;

    /**
     * 규칙을 돌려 실패 문구를 모읍니다.
     *
     * @param  PlacementLimitRule|RegisteredPlacementPosition  $rule  규칙
     * @param  mixed  $value  자리 키
     * @param  array<string, mixed>  $data  함께 검증되는 데이터
     * @return array<int, string> 실패 문구
     */
    private function failures(PlacementLimitRule|RegisteredPlacementPosition $rule, mixed $value, array $data = []): array
    {
        $messages = [];
        if ($rule instanceof PlacementLimitRule) {
            $rule->setData($data);
        }
        $rule->validate('position', $value, function (string $message) use (&$messages) {
            $messages[] = $message;
        });

        return $messages;
    }

    /**
     * 상한은 박힌 값이 아니라 자리 정의의 limit 을 따르고, 정의에 없으면 5 다.
     *
     * @scenario case=limit_follows_the_position_definition
     *
     * @effects rule_follows_definition_limit, rule_defaults_to_five
     *
     * @return void 반환값 없음
     */
    public function test_limit_follows_the_position_definition(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_two', 'label' => 'acme.two', 'limit' => 2]);
        $this->place($this->publishedPage(), 'acme_two');
        $candidate = $this->publishedPage();

        $this->assertSame([], $this->failures(new PlacementLimitRule, 'acme_two', ['page_id' => $candidate->id]));

        $this->place($this->publishedPage(), 'acme_two');
        $this->assertSame(
            [__('sirsoft-page::validation.placement.limit_exceeded', ['limit' => 2])],
            $this->failures(new PlacementLimitRule, 'acme_two', ['page_id' => $candidate->id])
        );

        foreach (range(1, 4) as $i) {
            $this->place($this->publishedPage(), 'home_content_top');
        }
        $this->assertSame([], $this->failures(new PlacementLimitRule, 'home_content_top', ['page_id' => $candidate->id]));
        $this->place($this->publishedPage(), 'home_content_top');
        $this->assertSame(
            [__('sirsoft-page::validation.placement.limit_exceeded', ['limit' => 5])],
            $this->failures(new PlacementLimitRule, 'home_content_top', ['page_id' => $candidate->id])
        );
    }

    /**
     * 같은 페이지가 이미 그 자리에 있으면 거부하고, 이미 올라간 자리를 통과시키는 모드에서는 상한에 닿아도 통과한다.
     *
     * @scenario case=duplicate_is_rejected_unless_existing_is_allowed
     *
     * @effects rule_rejects_duplicate, rule_allows_existing_when_asked
     *
     * @return void 반환값 없음
     */
    public function test_duplicate_is_rejected_unless_existing_is_allowed(): void
    {
        $this->registerPlacementPosition(['key' => 'acme_one', 'label' => 'acme.one', 'limit' => 1]);
        $page = $this->publishedPage();
        $this->place($page, 'acme_one');

        $this->assertSame(
            [__('sirsoft-page::validation.placement.duplicate')],
            $this->failures(new PlacementLimitRule, 'acme_one', ['page_id' => $page->id])
        );
        $this->assertSame([], $this->failures(new PlacementLimitRule($page->id, allowExisting: true), 'acme_one'));
        $this->assertSame(
            [__('sirsoft-page::validation.placement.limit_exceeded', ['limit' => 1])],
            $this->failures(new PlacementLimitRule($this->publishedPage()->id, allowExisting: true), 'acme_one')
        );
    }

    /**
     * 등록되지 않은 자리는 거부한다 — 자리를 더한 확장을 끄면 새로 올릴 수 없다.
     *
     * @scenario case=unregistered_position_is_rejected
     *
     * @effects rule_rejects_unregistered_position
     *
     * @return void 반환값 없음
     */
    public function test_unregistered_position_is_rejected(): void
    {
        $expected = [__('sirsoft-page::validation.placement.position_unregistered')];
        $page = $this->publishedPage();

        $this->assertSame($expected, $this->failures(new PlacementLimitRule, 'no_such_slot', ['page_id' => $page->id]));
        $this->assertSame($expected, $this->failures(new PlacementLimitRule, ['array'], ['page_id' => $page->id]));
        $this->assertSame($expected, $this->failures(new RegisteredPlacementPosition, 'no_such_slot'));
        $this->assertSame([], $this->failures(new RegisteredPlacementPosition, 'home_content_bottom'));

        $this->registerPlacementPosition(['key' => 'acme_event_content', 'label' => 'acme.event']);
        $this->assertSame([], $this->failures(new PlacementLimitRule, 'acme_event_content', ['page_id' => $page->id]));
        $this->unregisterPlacementPositions();
        $this->assertSame($expected, $this->failures(new PlacementLimitRule, 'acme_event_content', ['page_id' => $page->id]));
    }
}
