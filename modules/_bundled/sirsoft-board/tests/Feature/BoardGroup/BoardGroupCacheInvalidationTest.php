<?php

namespace Modules\Sirsoft\Board\Tests\Feature\BoardGroup;

require_once __DIR__.'/../../ModuleTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsBoardGroups.php';

use App\Contracts\Extension\CacheInterface;
use App\Extension\HookManager;
use App\Jobs\GenerateSitemapJob;
use App\Models\SitemapUrl;
use Illuminate\Support\Facades\Queue;
use Modules\Sirsoft\Board\Services\BoardGroupService;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsBoardGroups;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use ReflectionProperty;

/**
 * 그룹 소속 변경의 읽기 범위 알림과 공용 캐시 태그 비우기(B-6, ⑧).
 *
 * 게시판이 제한 그룹에 들어가거나 나오면 그 게시판마다 `read_roles_changed` 를 한 번 낸다(SEO·사이트맵 구독자).
 * 그룹 조작(정보 수정·명단 저장·삭제·소속 변경)은 `board-menu`·`board-list`·`board-posts` 태그 캐시를 비운다.
 */
class BoardGroupCacheInvalidationTest extends ModuleTestCase
{
    use BuildsBoardGroups;

    private const BOARDS = '/api/modules/sirsoft-board/admin/boards';

    private const TAGS = ['board-menu', 'board-list', 'board-posts'];

    /**
     * read_roles_changed 를 받은 게시판 slug
     *
     * @var array<int, string>
     */
    private array $readChanged = [];

    /**
     * 테스트 환경 설정
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createDefaultRoles();

        HookManager::addAction('sirsoft-board.permissions.read_roles_changed', function ($board): void {
            $this->readChanged[] = $board->slug;
        });
    }

    /**
     * 관리자 API 로 게시판을 제한 그룹에 넣으면 그 게시판에 1회, 빼면 다시 1회. 제한 없는 그룹 사이의 이동은 0회.
     *
     * @scenario subject=admin, access=allowed
     *
     * @effects read_change_announced_per_board
     *
     * @return void 반환값 없음
     */
    public function test_membership_change_announces_read_change_once_per_board(): void
    {
        $admin = $this->makeSuperAdmin();
        $restricted = $this->makeGroup('gr941-cache-vip', ['use_access_restriction' => true]);
        $openA = $this->makeGroup('gr941-cache-a');
        $openB = $this->makeGroup('gr941-cache-b');
        $board = $this->makeBoard('gr941-cache-board');
        $bystander = $this->makeBoard('gr941-cache-other');
        $this->readChanged = [];

        $this->actingAs($admin)->putJson(self::BOARDS."/{$board->id}", ['board_group_id' => $restricted->id])->assertOk();
        $this->assertSame(['gr941-cache-board'], $this->readChanged, '제한 그룹으로 들어갈 때');

        $this->readChanged = [];
        $this->actingAs($admin)->putJson(self::BOARDS."/{$board->id}", ['board_group_id' => null])->assertOk();
        $this->assertSame(['gr941-cache-board'], $this->readChanged, '제한 그룹에서 나올 때');

        $this->readChanged = [];
        $this->actingAs($admin)->putJson(self::BOARDS."/{$bystander->id}", ['board_group_id' => $openA->id])->assertOk();
        $this->actingAs($admin)->putJson(self::BOARDS."/{$bystander->id}", ['board_group_id' => $openB->id])->assertOk();
        $this->assertSame([], $this->readChanged, '제한 없는 그룹 사이 이동은 읽기 범위를 바꾸지 않는다');
    }

    /**
     * 그룹 변경 뒤 사이트맵 — 게시판을 제한 그룹에 넣으면 그 게시판 주소가 사이트맵 색인에서 빠지고, 빼면 다시 실린다.
     * 정적 상태(Exposure·PublicApi)만 잠겨 있어 그룹 변경이 사이트맵 색인을 다시 맞추는지는 시험이 없었다(부채 D17).
     *
     * @scenario subject=admin, access=allowed
     *
     * @effects read_change_announced_per_board
     *
     * @return void 반환값 없음
     */
    public function test_group_change_resyncs_board_sitemap_row(): void
    {
        Queue::fake([GenerateSitemapJob::class]);
        config(['g7_settings.modules.sirsoft-board.seo.seo_board' => true]);
        $admin = $this->makeSuperAdmin();
        $restricted = $this->makeGroup('gr941-cache-smap', ['use_access_restriction' => true]);
        $board = $this->putBoardInGroup($this->makeBoard('gr941-cache-smap-board'), $restricted);
        $row = fn () => SitemapUrl::query()->where('resource_type', 'board')->where('resource_id', $board->id)->first();

        $this->actingAs($admin)->putJson(self::BOARDS."/{$board->id}", ['board_group_id' => null])->assertOk();
        $this->assertNotNull($row(), '제한 그룹에서 빼면 게시판 주소가 사이트맵에 실린다');
        $this->assertStringContainsString('gr941-cache-smap-board', (string) $row()->loc);

        $this->actingAs($admin)->putJson(self::BOARDS."/{$board->id}", ['board_group_id' => $restricted->id])->assertOk();
        $this->assertNull($row(), '제한 그룹에 넣으면 게시판 주소가 사이트맵에서 빠진다');

        // 그룹의 제한을 끄면(게시판 이동 없이) 다시 실린다
        $this->actingAs($admin)->putJson("/api/modules/sirsoft-board/admin/board-groups/{$restricted->id}/access", [
            'use_access_restriction' => false, 'access_role_ids' => [], 'access_user_uuids' => [],
        ])->assertOk();
        $this->assertNotNull($row(), '그룹 제한을 끄면 게시판 주소가 다시 실린다');

        Queue::assertPushed(GenerateSitemapJob::class);
    }

    /**
     * 그룹 삭제(제한 그룹, 해제)는 소속 게시판마다 1회 알린다.
     *
     * @scenario subject=admin, access=allowed
     *
     * @effects read_change_announced_per_board
     *
     * @return void 반환값 없음
     */
    public function test_deleting_restricted_group_announces_per_board(): void
    {
        $admin = $this->makeSuperAdmin();
        $group = $this->makeGroup('gr941-cache-del', ['use_access_restriction' => true]);
        $this->putBoardInGroup($this->makeBoard('gr941-cache-del-a'), $group);
        $this->putBoardInGroup($this->makeBoard('gr941-cache-del-b'), $group);
        $this->readChanged = [];

        $this->actingAs($admin)->deleteJson("/api/modules/sirsoft-board/admin/board-groups/{$group->id}", ['boards_action' => 'release'])->assertOk();

        sort($this->readChanged);
        $this->assertSame(['gr941-cache-del-a', 'gr941-cache-del-b'], $this->readChanged);
    }

    /**
     * 그룹 조작마다 공용 태그 캐시가 비워지고, 다른 태그 캐시는 남는다.
     *
     * @scenario subject=admin, access=allowed
     *
     * @effects public_cache_tags_flushed
     *
     * @return void 반환값 없음
     */
    public function test_group_operations_flush_public_cache_tags(): void
    {
        $admin = $this->makeSuperAdmin();
        $member = $this->makeMember();
        $group = $this->makeGroup('gr941-cache-tag');
        $board = $this->makeBoard('gr941-cache-tag-board');
        $base = '/api/modules/sirsoft-board/admin/board-groups';

        $operations = [
            '정보 수정' => fn () => $this->actingAs($admin)->putJson("{$base}/{$group->id}", ['name' => ['ko' => '바꾼 이름', 'en' => 'Renamed']])->assertOk(),
            '명단 저장' => fn () => $this->actingAs($admin)->putJson("{$base}/{$group->id}/access", ['use_access_restriction' => true, 'access_user_uuids' => [$member->uuid], 'access_role_ids' => []])->assertOk(),
            '소속 변경' => fn () => $this->actingAs($admin)->putJson(self::BOARDS."/{$board->id}", ['board_group_id' => $group->id])->assertOk(),
            '그룹 삭제' => fn () => $this->actingAs($admin)->deleteJson("{$base}/{$group->id}", ['boards_action' => 'release'])->assertOk(),
        ];

        foreach ($operations as $label => $operation) {
            $this->seedTaggedEntries();
            $operation();

            foreach (self::TAGS as $tag) {
                $this->assertFalse($this->cache()->has("gr941-probe-{$tag}"), "{$label} 뒤 {$tag} 태그 캐시가 남았다");
            }
            $this->assertTrue($this->cache()->has('gr941-probe-unrelated'), "{$label} 이 다른 태그 캐시까지 비웠다(대조군)");
        }
    }

    /**
     * 그룹 서비스가 쓰는 모듈 캐시 — 같은 인스턴스여야 태그 비우기를 관찰할 수 있다.
     *
     * @return CacheInterface 모듈 캐시
     */
    private function cache(): CacheInterface
    {
        $property = new ReflectionProperty(BoardGroupService::class, 'cache');

        return $property->getValue(app(BoardGroupService::class));
    }

    /**
     * 공용 태그 셋과 대조군 태그 하나에 캐시 항목을 하나씩 넣습니다.
     *
     * @return void 반환값 없음
     */
    private function seedTaggedEntries(): void
    {
        foreach (self::TAGS as $tag) {
            $this->cache()->remember("gr941-probe-{$tag}", fn () => 'cached', 600, [$tag]);
            $this->assertTrue($this->cache()->has("gr941-probe-{$tag}"), "전제 — {$tag} 캐시가 들어갔다");
        }
        $this->cache()->remember('gr941-probe-unrelated', fn () => 'cached', 600, ['gr941-unrelated']);
    }
}
