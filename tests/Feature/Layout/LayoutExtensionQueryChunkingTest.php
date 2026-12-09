<?php

namespace Tests\Feature\Layout;

use App\Contracts\Repositories\LayoutExtensionRepositoryInterface;
use App\Enums\LayoutSourceType;
use App\Extension\ModuleManager;
use App\Models\LayoutExtension;
use App\Models\Template;
use App\Services\Layout\LayoutDeletionService;
use App\Services\LayoutExtensionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 레이아웃 확장 조각 본문 전량 적재 회귀 테스트 (`LayoutExtensionRepository`)
 *
 * 계획 §4-G2 는 `LayoutRepository` 의 청크 규율을 `LayoutExtensionRepository` 에도 적용하기로 했다. 조각 행도 본문
 * (`content`)·원본 본문(`original_content`)을 통째로 싣는데, 수정본 판정·고아 정리·복원·영구 삭제는 행을 한 번씩
 * 훑기만 하면서 `->get()` 으로 전량을 한 요청 메모리에 올렸다(조각 수 × 템플릿 수 × 본문). 같은 서비스 안에서
 * 레이아웃 루프만 흘려 읽기로 바뀌고 조각 루프는 전량 그대로인 비대칭이 남아 있었다.
 */
class LayoutExtensionQueryChunkingTest extends TestCase
{
    use RefreshDatabase;

    /** 청크 경계를 두 번 넘는 행 수 */
    private const ROWS = 60;

    /** @var array<int, string> 기록한 SQL */
    private array $queries = [];

    /**
     * 이후 실행되는 SQL 을 기록하기 시작합니다.
     *
     * @return void 반환값 없음
     */
    private function listenQueries(): void
    {
        $this->queries = [];
        DB::listen(function (QueryExecuted $query): void {
            $this->queries[] = $query->sql;
        });
    }

    /**
     * 조각 테이블을 본문까지 읽은 질의 (`select *`).
     *
     * @return array<int, string> 질의
     */
    private function bodyQueries(): array
    {
        return array_values(array_filter($this->queries, static fn (string $sql): bool => (bool) preg_match('/select \*.*from [`"]?\w*template_layout_extensions[`"]?/i', $sql)));
    }

    /**
     * 본문을 싣는 질의가 모두 청크 단위 키 목록으로 묶였는지 단언합니다.
     *
     * @param  string  $path  관찰한 경로 이름
     * @return void 반환값 없음
     */
    private function assertBodiesReadInChunks(string $path): void
    {
        $bodies = $this->bodyQueries();

        $this->assertNotEmpty($bodies, "{$path}: 조각 본문을 읽는 질의가 없다 — 관찰 대상이 실행되지 않았다.");
        foreach ($bodies as $sql) {
            $this->assertMatchesRegularExpression('/ in \(/i', $sql, "{$path}: 조각 본문을 키 목록 없이 전량으로 읽었다 — ".self::ROWS."행이 한 번에 올라온다:\n{$sql}");
        }
    }

    /**
     * 한 템플릿에 모듈 조각 행을 만듭니다.
     *
     * @param  string  $identifier  모듈 식별자
     * @param  bool  $trashed  지운(soft delete) 상태로 만들지
     * @return Template 템플릿
     */
    private function seedFragments(string $identifier, bool $trashed = false): Template
    {
        $template = Template::factory()->create(['status' => 'active']);
        $rows = LayoutExtension::factory()->count(self::ROWS)->extensionPoint()->fromModule($identifier)->create(['template_id' => $template->id]);

        if ($trashed) {
            $rows->each->delete();
        }

        return $template;
    }

    /**
     * 수정본 판정(출처별·템플릿별)은 조각 본문을 청크로 읽는다.
     *
     * @scenario case=fragment_modified_check_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function modified_fragment_checks_read_bodies_in_chunks(): void
    {
        $template = $this->seedFragments('acme-frag-mod');
        $service = app(LayoutExtensionService::class);

        $this->listenQueries();
        $service->getModifiedExtensionsBySource(LayoutSourceType::Module, 'acme-frag-mod');
        $this->assertBodiesReadInChunks('getModifiedExtensionsBySource');

        $this->listenQueries();
        $service->hasModifiedExtensions($template->id);
        $this->assertBodiesReadInChunks('hasModifiedExtensions');

        $this->listenQueries();
        app(ModuleManager::class)->hasModifiedLayouts('acme-frag-mod');
        $this->assertBodiesReadInChunks('ModuleManager::hasModifiedLayouts');
    }

    /**
     * 고아 조각 정리는 조각 본문을 청크로 읽고, 살아 있는 키의 행은 그대로 둔다.
     *
     * @scenario case=fragment_orphan_cleanup_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function orphan_fragment_cleanup_reads_bodies_in_chunks(): void
    {
        $template = $this->seedFragments('acme-frag-orphan');
        $liveKeys = LayoutExtension::query()->where('source_identifier', 'acme-frag-orphan')->pluck('fragment_key')->all();

        $this->listenQueries();
        $deleted = app(LayoutExtensionService::class)->removeOrphanFragments(LayoutSourceType::Module, 'acme-frag-orphan', $template->id, $liveKeys);

        $this->assertSame(0, $deleted, '살아 있는 키의 조각을 지웠다.');
        $this->assertBodiesReadInChunks('removeOrphanFragments');
    }

    /**
     * 재활성화 복원은 지운 조각 본문을 청크로 읽고, 청크 경계를 넘어도 모두 되살린다.
     *
     * @scenario case=fragment_restore_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function restore_reads_trashed_bodies_in_chunks_and_restores_across_chunk_boundaries(): void
    {
        $this->seedFragments('acme-frag-restore', trashed: true);

        $this->listenQueries();
        $restored = app(LayoutExtensionService::class)->restoreBySource(LayoutSourceType::Module, 'acme-frag-restore');

        $this->assertBodiesReadInChunks('restoreBySource');
        $this->assertSame(
            $restored,
            LayoutExtension::query()->where('source_identifier', 'acme-frag-restore')->count(),
            '복원했다고 센 수와 실제로 살아난 행 수가 다르다 — 청크 경계에서 행이 빠졌다.'
        );
    }

    /**
     * 영구 삭제(출처·템플릿)는 스냅샷을 위해 본문을 청크로 읽고 행을 모두 지운다.
     *
     * @scenario case=fragment_force_delete_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function force_delete_reads_bodies_in_chunks_and_removes_every_row(): void
    {
        $this->seedFragments('acme-frag-del');
        $other = $this->seedFragments('acme-frag-del-tpl');

        $this->listenQueries();
        $bySource = app(LayoutDeletionService::class)->forceDeleteExtensionsBySource(LayoutSourceType::Module, 'acme-frag-del', 'test');
        $this->assertBodiesReadInChunks('forceDeleteExtensionsBySource');
        $this->assertSame(self::ROWS, $bySource);
        $this->assertSame(0, LayoutExtension::withTrashed()->where('source_identifier', 'acme-frag-del')->count());

        $this->listenQueries();
        $byTemplate = app(LayoutDeletionService::class)->forceDeleteExtensionsByTemplate($other->id, 'test');
        $this->assertBodiesReadInChunks('forceDeleteExtensionsByTemplate');
        $this->assertSame(self::ROWS, $byTemplate);
    }

    /**
     * 흘려 읽은 조각이 청크 경계를 넘어도 전량 조회와 같은 집합이다.
     *
     * @scenario case=fragment_stream_matches_full_load
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function streamed_fragments_match_the_full_load(): void
    {
        $template = $this->seedFragments('acme-frag-eq');
        $repository = app(LayoutExtensionRepositoryInterface::class);

        $full = $repository->getBySource(LayoutSourceType::Module, 'acme-frag-eq')->pluck('id')->all();
        $this->assertCount(self::ROWS, $full);

        $this->assertEqualsCanonicalizing($full, $repository->streamBySource(LayoutSourceType::Module, 'acme-frag-eq')->map(fn ($row) => $row->id)->values()->all());
        $this->assertEqualsCanonicalizing($full, $repository->streamWithTrashedBySource(LayoutSourceType::Module, 'acme-frag-eq')->map(fn ($row) => $row->id)->values()->all());
        $this->assertEqualsCanonicalizing($full, $repository->streamByTemplateId($template->id)->map(fn ($row) => $row->id)->values()->all());
        $this->assertEqualsCanonicalizing($full, $repository->streamWithTrashedByTemplateId($template->id)->map(fn ($row) => $row->id)->values()->all());
    }
}
