<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Listeners;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\Sirsoft\Ecommerce\Listeners\ExhibitionActivityLogListener;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use Psr\Log\LoggerInterface;

/**
 * 기획전 활동 로그 리스너
 *
 * @scenario-manifest tests/scenarios/exhibition-admin.yaml
 */
class ExhibitionActivityLogListenerTest extends ModuleTestCase
{
    /** 활동 로그 채널 목 */
    private $logChannel;

    /**
     * 요청과 활동 로그 채널 목을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('request', Request::create('/api/admin/sirsoft-ecommerce/test'));
        $this->logChannel = Mockery::mock(LoggerInterface::class);
        Log::shouldReceive('channel')->with('activity')->andReturn($this->logChannel);
        Log::shouldReceive('error')->byDefault();
    }

    /**
     * 테스트가 바꾼 상태를 정리합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 등록·수정·삭제 로그 키와 수정의 바뀐 칸
     *
     * @scenario case=activity_log
     *
     * @effects exhibition_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_logs_create_update_delete(): void
    {
        $this->assertSame('handleAfterCreate', ExhibitionActivityLogListener::getSubscribedHooks()['sirsoft-ecommerce.exhibition.after_create']['method']);

        $logged = [];
        $this->logChannel->shouldReceive('info')->andReturnUsing(function ($type, $context) use (&$logged) {
            $logged[] = [$type, $context];
        });

        $listener = app(ExhibitionActivityLogListener::class);
        $exhibition = Exhibition::factory()->create(['slug' => 'log-me', 'is_visible' => true]);
        $snapshot = $exhibition->toArray();
        $exhibition->is_visible = false;

        $listener->handleAfterCreate($exhibition);
        $listener->handleAfterUpdate($exhibition, $snapshot);
        $listener->handleAfterDelete((int) $exhibition->id, $snapshot);

        $types = array_map(fn ($row) => $row[1]['description_key'] ?? null, $logged);
        $this->assertSame([
            'sirsoft-ecommerce::activity_log.description.exhibition_create',
            'sirsoft-ecommerce::activity_log.description.exhibition_update',
            'sirsoft-ecommerce::activity_log.description.exhibition_delete',
        ], $types);
        $changes = $logged[1][1]['changes'] ?? [];
        $this->assertSame(['is_visible'], array_column((array) $changes, 'field'));
    }

    /**
     * 일괄 노출·삭제 로그 — 기획전마다 한 줄, 노출은 바뀐 칸을 싣는다
     *
     * @scenario case=activity_log
     *
     * @effects exhibition_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_logs_bulk_visibility_and_delete(): void
    {
        $hooks = ExhibitionActivityLogListener::getSubscribedHooks();
        $this->assertSame('handleAfterBulkUpdate', $hooks['sirsoft-ecommerce.exhibition.after_bulk_update']['method']);
        $this->assertSame('handleAfterBulkDelete', $hooks['sirsoft-ecommerce.exhibition.after_bulk_delete']['method']);

        $logged = [];
        $this->logChannel->shouldReceive('info')->andReturnUsing(function ($type, $context) use (&$logged) {
            $logged[] = [$type, $context];
        });

        $listener = app(ExhibitionActivityLogListener::class);
        $a = Exhibition::factory()->create(['slug' => 'bulk-a', 'is_visible' => true]);
        $b = Exhibition::factory()->create(['slug' => 'bulk-b', 'is_visible' => true]);
        $snapshots = [$a->id => $a->toArray(), $b->id => $b->toArray()];
        Exhibition::query()->whereKey([$a->id, $b->id])->update(['is_visible' => false]);

        $listener->handleAfterBulkUpdate([$a->id, $b->id], ['is_visible' => false], $snapshots);
        $listener->handleAfterBulkDelete([$a->id], [$a->id => $snapshots[$a->id]]);

        $this->assertSame(['exhibition.bulk_update', 'exhibition.bulk_update', 'exhibition.bulk_delete'], array_column($logged, 0));
        $this->assertSame(['is_visible'], array_column((array) $logged[0][1]['changes'], 'field'));
        $this->assertSame('sirsoft-ecommerce::activity_log.description.exhibition_bulk_delete', $logged[2][1]['description_key']);
        $this->assertSame('bulk-a', $logged[2][1]['properties']['slug']);
    }
}
