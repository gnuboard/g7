<?php

namespace Tests\Unit\Services;

use App\Contracts\UniqueIdServiceInterface;
use App\Extension\HookManager;
use Tests\TestCase;

/**
 * 코어 고유 ID 서비스(UniqueIdService) 테스트 (7.2.2)
 *
 * NanoID 는 지정 길이·알파벳만으로 만들어지고, 생성 전후 `core.unique_id.*` 훅이 난다. 이커머스 주문·상품 번호의 NanoID 채번도
 * 이 서비스로 위임돼 운영 경로에서 훅이 난다.
 */
class UniqueIdServiceTest extends TestCase
{
    /**
     * NanoID 는 길이·알파벳을 지키고, 기본 알파벳·길이로도 만들어진다.
     *
     * @scenario case=nanoid_shape
     *
     * @effects nanoid_respects_length_and_alphabet
     *
     * @return void 반환값 없음
     */
    public function test_nanoid_respects_length_and_alphabet(): void
    {
        $service = app(UniqueIdServiceInterface::class);

        $id = $service->generateNanoId(24, 'ABC123');
        $this->assertSame(24, strlen($id));
        $this->assertMatchesRegularExpression('/^[ABC123]{24}$/', $id);
        $this->assertSame(16, strlen($service->generateNanoId()));
        $this->assertNotSame($service->generateNanoId(32), $service->generateNanoId(32));
    }

    /**
     * 생성 전후 훅이 종류(nanoid·uuid)와 결과를 싣고 한 번씩 난다.
     *
     * @scenario case=hooks
     *
     * @effects unique_id_hooks_fire_around_generation
     *
     * @return void 반환값 없음
     */
    public function test_hooks_fire_around_generation(): void
    {
        $events = [];
        $before = function (string $kind) use (&$events) {
            $events[] = ['before', $kind];
        };
        $after = function (string $kind, string $id) use (&$events) {
            $events[] = ['after', $kind, $id];
        };
        HookManager::addAction('core.unique_id.before_generate', $before);
        HookManager::addAction('core.unique_id.after_generate', $after);

        try {
            $nano = app(UniqueIdServiceInterface::class)->generateNanoId(8, 'XYZ');
            $uuid = app(UniqueIdServiceInterface::class)->generateUuid();
        } finally {
            HookManager::removeAction('core.unique_id.before_generate', $before);
            HookManager::removeAction('core.unique_id.after_generate', $after);
        }

        $this->assertSame([['before', 'nanoid'], ['after', 'nanoid', $nano], ['before', 'uuid'], ['after', 'uuid', $uuid]], $events);
    }
}
