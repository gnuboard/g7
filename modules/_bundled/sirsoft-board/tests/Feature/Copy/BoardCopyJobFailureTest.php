<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Copy;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Contracts\Extension\StorageInterface;
use App\Fields\FieldSetRegistry;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Modules\Sirsoft\Board\Exceptions\BoardCopyFailedException;
use Modules\Sirsoft\Board\Exceptions\BoardCopyInProgressException;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Jobs\CopyBoardPostsJob;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardCopyJob;
use Modules\Sirsoft\Board\Models\BoardType;
use Modules\Sirsoft\Board\Services\BoardCopyService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostRelocationService;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 글 포함 복사 작업의 실패·취소·멈춤·sync 완주
 *
 * 작업은 원글을 50개씩 묶어 옮긴다. 묶음 사이에 예외가 나거나 원본이 사라지면 `failed` 로 닫고 복사본 게시판과 그 파일을
 * 지운 뒤 `board.copy_failed` 활동 로그를 남긴다. 복사본이 사라지면 `cancelled` 다. 30분 넘게 진행이 멈춘 작업은 진행 API 가
 * `failed`(stalled) 로 정리한다. sync 큐 드라이버면 저장 요청 안에서 끝까지 돈다.
 *
 * 묶음 중간 사건은 제품 코드를 고치지 않고, 묶음 복사({@see PostRelocationService::copyForBoardClone})를 감싼 대역으로 만든다.
 *
 * @scenario board-copy-with-posts
 */
class BoardCopyJobFailureTest extends ModuleTestCase
{
    private const PREFIX = 'cpf-';

    private User $admin;

    private StorageInterface $storage;

    /**
     * 지난 실행의 잔여를 지우고 관리자·sync 큐를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $old = DB::table('boards')->where('slug', 'like', self::PREFIX.'%')->pluck('id');
        DB::table('board_attachments')->whereIn('board_id', $old)->delete();
        DB::table('board_comments')->whereIn('board_id', $old)->delete();
        DB::table('board_posts')->whereIn('board_id', $old)->delete();
        DB::table('board_copy_jobs')->where('source_board_slug', 'like', self::PREFIX.'%')->delete();
        DB::table('permissions')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('roles')->where('identifier', 'like', 'sirsoft-board.'.self::PREFIX.'%')->delete();
        DB::table('boards')->whereIn('id', $old)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        BoardType::firstOrCreate(
            ['slug' => 'default'],
            ['name' => ['ko' => '기본', 'en' => 'Default'], 'is_active' => true, 'is_default' => true]
        );

        config(['queue.default' => 'sync']);

        $this->admin = $this->createAdminUser([
            'sirsoft-board.boards.read',
            'sirsoft-board.boards.create',
            'sirsoft-board.boards.update',
            'sirsoft-board.boards.delete',
        ]);
        $this->actingAs($this->admin);

        $this->storage = (fn () => $this->storage)->call(app(PostRelocationService::class));
    }

    /**
     * 시험이 끝나면 대역 바인딩을 걷어 낸다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    /**
     * 원글이 한 묶음(50개)을 넘는 원본 게시판을 만든다 — 첫 원글에 첨부 파일 하나.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  int  $roots  원글 수
     * @return array{0: Board, 1: string} 게시판, 원본 첨부 파일 경로
     */
    private function makeSource(string $slug, int $roots = BoardCopyService::CHUNK_SIZE + 1): array
    {
        $board = app(BoardService::class)->createBoard([
            'slug' => $slug,
            'name' => ['ko' => "복사원본 {$slug}", 'en' => "Source {$slug}"],
            'type' => 'default',
            'board_manager_ids' => [$this->admin->uuid],
        ]);

        $first = null;
        for ($i = 1; $i <= $roots; $i++) {
            $id = DB::table('board_posts')->insertGetId([
                'board_id' => $board->id, 'title' => "원글 {$i}", 'content' => '본문', 'content_mode' => 'text', 'author_name' => '작성자',
                'ip_address' => '127.0.0.1', 'is_notice' => false, 'is_secret' => false, 'status' => 'published',
                'trigger_type' => 'admin', 'depth' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $first ??= $id;
        }

        $path = $slug.'/2026/12/21/'.Str::random(12).'.txt';
        $this->storage->put('attachments', $path, 'abc');
        DB::table('board_attachments')->insert([
            'board_id' => $board->id, 'post_id' => $first, 'hash' => Str::random(12), 'original_filename' => 'a.txt',
            'stored_filename' => basename($path), 'disk' => $this->storage->getDisk(), 'path' => $path,
            'mime_type' => 'text/plain', 'size' => 3, 'collection' => 'attachments', 'order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$board, $path];
    }

    /**
     * 비활성 복사본 게시판과 대기 작업을 만든다 (큐는 가짜 — 작업 본문은 시험이 직접 돌린다).
     *
     * @param  Board  $source  원본
     * @param  string  $slug  복사본 슬러그
     * @return array{0: Board, 1: BoardCopyJob} 복사본, 작업
     */
    private function startJob(Board $source, string $slug): array
    {
        $target = app(BoardService::class)->createBoard([
            'slug' => $slug,
            'name' => ['ko' => "복사본 {$slug}", 'en' => "Copy {$slug}"],
            'type' => 'default',
            'is_active' => false,
            'board_manager_ids' => [$this->admin->uuid],
        ]);

        // 작업 넣기만 가짜로 막고 곧바로 진짜 큐로 되돌린다 — 활동 로그 리스너도 큐(sync)를 거치므로 가짜로 두면 로그가 사라진다
        $queue = Queue::getFacadeRoot();
        Queue::fake();
        $job = app(BoardCopyService::class)->start($source, $target, true);
        Queue::swap($queue);

        return [$target, $job];
    }

    /**
     * 묶음 복사를 감싸, 묶음마다 `$onChunk(회차, 진짜 서비스, 인수)` 가 결과를 돌려주게 한다.
     *
     * @param  callable(int, PostRelocationService, array): array  $onChunk  묶음마다 부를 함수
     * @return void 반환값 없음
     */
    private function interceptChunks(callable $onChunk): void
    {
        $real = app(PostRelocationService::class);
        $calls = 0;

        $proxy = Mockery::mock($real);
        $proxy->shouldReceive('copyForBoardClone')->andReturnUsing(function (...$args) use ($real, &$calls, $onChunk) {
            $calls++;

            return $onChunk($calls, $real, $args);
        });

        $this->app->instance(PostRelocationService::class, $proxy);
    }

    /**
     * 복사본 게시판에 생긴 첨부 파일 경로를 읽는다.
     *
     * @param  int  $targetId  복사본 게시판 ID
     * @return array<int, string> 경로
     */
    private function copiedPaths(int $targetId): array
    {
        return DB::table('board_attachments')->where('board_id', $targetId)->pluck('path')->all();
    }

    /**
     * 이 작업의 `board.copy_failed` 활동 로그 행을 읽는다.
     *
     * @param  int  $jobId  작업 ID
     * @return Collection<int, object> 로그 행
     */
    private function failedLogs(int $jobId)
    {
        return DB::table('activity_logs')->where('action', 'board.copy_failed')
            ->where('properties->copy_job_id', $jobId)->get();
    }

    /**
     * 둘째 묶음에서 예외가 나면 작업이 failed(copy_error)로 닫히고, 첫 묶음이 만든 복사본 게시판·글·첨부 파일이 지워지며
     * `board.copy_failed` 활동 로그가 한 줄 남는다. 원본 게시판과 파일은 그대로다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects chunk_exception_fails_and_removes_target_files, copy_failed_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_chunk_exception_fails_job_and_removes_target_with_files(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'err');
        [$target, $job] = $this->startJob($source, self::PREFIX.'err-dst');

        $copied = [];
        $this->interceptChunks(function (int $n, PostRelocationService $real, array $args) use ($target, &$copied): array {
            if ($n === 1) {
                $counts = $real->copyForBoardClone(...$args);
                $copied = $this->copiedPaths((int) $target->id);
                $this->assertNotEmpty($copied, '전제 — 첫 묶음이 첨부 파일을 복사했다');
                $this->assertTrue($this->storage->exists('attachments', $copied[0]), '전제 — 이 시점엔 복사 파일이 있다');

                return $counts;
            }

            throw new \RuntimeException('묶음 복사 실패 (시험)');
        });

        app(BoardCopyService::class)->run($job->id);

        $this->assertNotEmpty($copied);

        $job->refresh();
        $this->assertSame(BoardCopyJob::STATUS_FAILED, $job->status);
        $this->assertSame(BoardCopyJob::ERROR_COPY, $job->error_code);
        $this->assertStringContainsString('묶음 복사 실패 (시험)', (string) $job->error_message);
        $this->assertSame(BoardCopyService::CHUNK_SIZE, $job->processed_roots, '첫 묶음까지는 진행이 기록됐다');
        $this->assertNull($job->target_board_id);

        $this->assertNull(Board::find($target->id), '복사본 게시판이 지워졌다');
        $this->assertSame(0, DB::table('board_posts')->where('board_id', $target->id)->count(), '복사본 글이 지워졌다');
        $this->assertSame(0, DB::table('board_attachments')->where('board_id', $target->id)->count());
        $this->assertFalse($this->storage->exists('attachments', $copied[0]), '복사본 첨부 파일이 지워졌다');

        $this->assertNotNull(Board::find($source->id), '원본은 남는다');
        $this->assertTrue($this->storage->exists('attachments', $sourcePath), '원본 파일은 남는다');

        $logs = $this->failedLogs($job->id);
        $this->assertCount(1, $logs, 'board.copy_failed 활동 로그 한 줄');
        $this->assertSame('sirsoft-board::activity_log.description.board_copy_failed', $logs[0]->description_key);
        $this->assertSame(BoardCopyJob::ERROR_COPY, json_decode((string) $logs[0]->properties, true)['error_code']);
        $this->assertSame((int) $this->admin->id, (int) $logs[0]->user_id, '행위자는 복사를 시작한 관리자');

        // 로그 문장의 사유는 코드가 아니라 보는 사람 언어의 사유 문장이다(ko 원문 리터럴 · en)
        $log = ActivityLog::findOrFail($logs[0]->id);
        app()->setLocale('ko');
        $ko = $log->localized_description;
        $this->assertStringContainsString('사유: 복사 중 오류가 났습니다(파일을 복사하지 못했습니다).', $ko);
        $this->assertStringNotContainsString(BoardCopyJob::ERROR_COPY, $ko);
        app()->setLocale('en');
        $en = $log->localized_description;
        $this->assertStringContainsString('reason: An error occurred while copying (a file could not be copied).', $en);
        $this->assertStringNotContainsString(BoardCopyJob::ERROR_COPY, $en);
        app()->setLocale('ko');

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 진행 중(첫 묶음 뒤) 원본 게시판이 지워지면 failed(source_deleted)로 닫고 복사본 게시판과 파일을 지운다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects source_deleted_mid_run_fails_job, copy_failed_activity_logged
     *
     * @return void 반환값 없음
     */
    public function test_source_deleted_mid_run_fails_job(): void
    {
        [$source] = $this->makeSource(self::PREFIX.'sgone');
        [$target, $job] = $this->startJob($source, self::PREFIX.'sgone-dst');

        $copied = [];
        $this->interceptChunks(function (int $n, PostRelocationService $real, array $args) use ($source, $target, &$copied): array {
            $counts = $real->copyForBoardClone(...$args);
            if ($n === 1) {
                $copied = $this->copiedPaths((int) $target->id);
                app(BoardService::class)->deleteCopiedBoard((int) $source->id);
            }

            return $counts;
        });

        app(BoardCopyService::class)->run($job->id);

        $job->refresh();
        $this->assertSame(BoardCopyJob::STATUS_FAILED, $job->status);
        $this->assertSame(BoardCopyJob::ERROR_SOURCE_DELETED, $job->error_code);
        $this->assertSame(BoardCopyService::CHUNK_SIZE, $job->processed_roots, '둘째 묶음은 돌지 않았다');
        $this->assertNull($job->target_board_id);
        $this->assertNull(Board::find($target->id), '복사본 게시판이 지워졌다');
        $this->assertNotEmpty($copied);
        $this->assertFalse($this->storage->exists('attachments', $copied[0]), '복사본 파일도 지워졌다');
        $this->assertCount(1, $this->failedLogs($job->id));
    }

    /**
     * 묶음이 도는 사이 작업이 취소되면, 그 묶음 뒤에 멈춘다 — 다음 묶음을 돌리지 않고, 완료로 덮어쓰거나 복사본을 켜지 않는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects job_cancelled_mid_run_stops
     *
     * @return void 반환값 없음
     */
    public function test_job_cancelled_mid_run_stops_after_current_chunk(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'cancel');
        [$target, $job] = $this->startJob($source, self::PREFIX.'cancel-dst');

        $chunks = 0;
        $this->interceptChunks(function (int $n, PostRelocationService $real, array $args) use ($job, &$chunks): array {
            $chunks = $n;
            $counts = $real->copyForBoardClone(...$args);
            if ($n === 1) {
                DB::table('board_copy_jobs')->where('id', $job->id)
                    ->update(['status' => BoardCopyJob::STATUS_CANCELLED, 'finished_at' => now()]);
            }

            return $counts;
        });

        app(BoardCopyService::class)->run($job->id);

        $job->refresh();
        $this->assertSame(1, $chunks, '취소 뒤 둘째 묶음은 돌지 않았다');
        $this->assertSame(BoardCopyJob::STATUS_CANCELLED, $job->status, '취소 상태를 완료로 덮어쓰지 않는다');
        $this->assertSame(BoardCopyService::CHUNK_SIZE, $job->processed_roots);
        $this->assertFalse((bool) Board::findOrFail($target->id)->is_active, '반쯤 복사된 게시판을 켜지 않는다');
        $this->assertCount(0, $this->failedLogs($job->id), '취소는 실패 로그를 남기지 않는다');

        foreach ([$sourcePath, ...$this->copiedPaths((int) $target->id)] as $path) {
            $this->storage->delete('attachments', $path);
        }
    }

    /**
     * 진행 중(첫 묶음 뒤) 복사본 게시판이 지워지면 작업은 cancelled 로 닫힌다 — 실패가 아니라 실패 로그·실패 띠가 없다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects target_deleted_mid_run_cancels_job
     *
     * @return void 반환값 없음
     */
    public function test_target_deleted_mid_run_cancels_job(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'tgone');
        [$target, $job] = $this->startJob($source, self::PREFIX.'tgone-dst');

        $this->interceptChunks(function (int $n, PostRelocationService $real, array $args) use ($target): array {
            $counts = $real->copyForBoardClone(...$args);
            if ($n === 1) {
                app(BoardService::class)->deleteCopiedBoard((int) $target->id);
            }

            return $counts;
        });

        app(BoardCopyService::class)->run($job->id);

        $job->refresh();
        $this->assertSame(BoardCopyJob::STATUS_CANCELLED, $job->status);
        $this->assertNull($job->error_code);
        $this->assertNotNull($job->finished_at);
        $this->assertSame(BoardCopyService::CHUNK_SIZE, $job->processed_roots, '둘째 묶음은 돌지 않았다');
        $this->assertCount(0, $this->failedLogs($job->id), '취소는 실패 로그를 남기지 않는다');
        $this->assertNotNull(Board::find($source->id));
        $this->assertSame(BoardCopyService::CHUNK_SIZE + 1, DB::table('board_posts')->where('board_id', $source->id)->count(), '원본 글은 그대로');
        $this->assertTrue($this->storage->exists('attachments', $sourcePath));

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * running 인 채 30분 넘게 진행이 멈춘 작업은 진행 API(GET admin/board-copy-jobs)가 failed(stalled)로 정리하고 복사본을
     * 지운다. 30분이 안 된 작업은 그대로 진행 중이다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects stalled_job_failed_by_progress_api
     *
     * @return void 반환값 없음
     */
    public function test_progress_api_fails_job_stalled_over_30_minutes(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'stall', 2);
        [$stalledTarget, $stalled] = $this->startJob($source, self::PREFIX.'stall-dst');
        [$freshTarget, $fresh] = $this->startJob($source, self::PREFIX.'stall-fresh');

        BoardCopyJob::whereKey($stalled->id)->update([
            'status' => BoardCopyJob::STATUS_RUNNING,
            'started_at' => now()->subMinutes(40),
            'heartbeat_at' => now()->subMinutes(BoardCopyService::STALL_MINUTES + 1),
        ]);
        BoardCopyJob::whereKey($fresh->id)->update([
            'status' => BoardCopyJob::STATUS_RUNNING,
            'started_at' => now()->subMinutes(40),
            'heartbeat_at' => now()->subMinutes(BoardCopyService::STALL_MINUTES - 5),
        ]);

        $res = $this->getJson('/api/modules/sirsoft-board/admin/board-copy-jobs')->assertOk();
        $rows = collect($res->json('data.jobs'))->keyBy('id');

        $this->assertSame('failed', $rows[$stalled->id]['status'] ?? null, '멈춘 작업이 실패로 실린다');
        $this->assertSame(BoardCopyJob::ERROR_STALLED, $rows[$stalled->id]['error_code'] ?? null);
        $this->assertSame('running', $rows[$fresh->id]['status'] ?? null, '30분이 안 된 작업은 그대로');
        $this->assertTrue($res->json('data.has_active'));

        $this->assertSame(BoardCopyJob::STATUS_FAILED, $stalled->fresh()->status);
        $this->assertSame(BoardCopyJob::ERROR_STALLED, $stalled->fresh()->error_code);
        $this->assertNull(Board::find($stalledTarget->id), '멈춘 작업의 복사본은 지워졌다');
        $this->assertNotNull(Board::find($freshTarget->id));
        $this->assertCount(1, $this->failedLogs($stalled->id));

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 차례를 기다리는 작업(queued)은 앞 복사가 진행하는 동안 30분을 넘겨도 멈춘 것으로 보지 않는다 — S18 은 멈춘 작업만 정리한다.
     * 아무 복사도 진행하지 않으면(큐 작업자 꺼짐) 대기 작업도 정리된다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects stalled_job_failed_by_progress_api, queued_job_waits_behind_running_copy
     *
     * @return void 반환값 없음
     */
    public function test_queued_job_is_not_stalled_while_another_copy_progresses(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'wait', 2);
        [, $running] = $this->startJob($source, self::PREFIX.'wait-run');
        [$queuedTarget, $queued] = $this->startJob($source, self::PREFIX.'wait-queue');

        // 다른 시험이 남긴 진행 기록에 기대지 않도록 이 두 작업의 시각만으로 잰다
        BoardCopyJob::whereNotIn('id', [$running->id, $queued->id])->update(['heartbeat_at' => null]);
        BoardCopyJob::whereKey($queued->id)->update(['created_at' => now()->subMinutes(BoardCopyService::STALL_MINUTES + 10)]);
        BoardCopyJob::whereKey($running->id)->update([
            'status' => BoardCopyJob::STATUS_RUNNING, 'started_at' => now()->subMinutes(50), 'heartbeat_at' => now()->subMinute(),
        ]);

        $url = '/api/modules/sirsoft-board/admin/board-copy-jobs';
        $this->getJson($url)->assertOk();
        $this->assertSame(BoardCopyJob::STATUS_QUEUED, $queued->fresh()->status, '앞 복사가 진행 중이면 기다린다');
        $this->assertNotNull(Board::find($queuedTarget->id));

        // 앞 복사가 막 끝난 직후(작업자가 다음 작업을 집기 전)에도 지우지 않는다
        BoardCopyJob::whereKey($running->id)->update(['status' => BoardCopyJob::STATUS_COMPLETED, 'finished_at' => now()]);
        $this->getJson($url)->assertOk();
        $this->assertSame(BoardCopyJob::STATUS_QUEUED, $queued->fresh()->status, '앞 복사가 막 끝났으면 기다린다');

        // 아무 복사도 30분 넘게 진행하지 않으면 정리한다
        BoardCopyJob::whereKey($running->id)->update(['heartbeat_at' => now()->subMinutes(BoardCopyService::STALL_MINUTES + 1)]);
        $this->getJson($url)->assertOk();
        $this->assertSame(BoardCopyJob::STATUS_FAILED, $queued->fresh()->status);
        $this->assertSame(BoardCopyJob::ERROR_STALLED, $queued->fresh()->error_code);
        $this->assertNull(Board::find($queuedTarget->id));

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 글 포함 복사로 채워지는 중인 복사본은 수정할 수 없다(S17 「반쯤 복사된 게시판이 공개되면 안 된다」) — 만들기 저장 뒤 착지하는
     * 편집 화면이나 카드 토글로 「사용」을 켜도 409 이고 비활성 그대로다. 편집 화면 폼 데이터는 `copy_in_progress` 로 읽기 전용을
     * 알린다. 작업이 끝나면 다시 수정된다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects target_locked_while_copying
     *
     * @return void 반환값 없음
     */
    public function test_target_cannot_be_updated_or_activated_while_copying(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'lock', 2);
        [$target, $job] = $this->startJob($source, self::PREFIX.'lock-dst');

        $form = $this->getJson('/api/modules/sirsoft-board/admin/boards/form-data?board_slug='.$target->slug)->assertOk();
        $this->assertTrue($form->json('data.copy_in_progress'), '편집 화면이 복사 중임을 안다');

        $res = $this->withHeader('Accept-Language', 'ko')->putJson('/api/modules/sirsoft-board/admin/boards/'.$target->slug, ['is_active' => true]);
        $res->assertStatus(409);
        $this->assertSame('글 데이터를 복사하는 중인 게시판입니다. 복사가 끝날 때까지 수정할 수 없습니다.', $res->json('message'));
        $res = $this->withHeader('Accept-Language', 'en')->putJson('/api/modules/sirsoft-board/admin/boards/'.$target->slug, ['is_active' => true]);
        $res->assertStatus(409);
        $this->assertSame('Posts are still being copied into this board. It cannot be edited until the copy finishes.', $res->json('message'));
        $this->assertFalse((bool) $target->fresh()->is_active, '반쯤 복사된 게시판이 공개되지 않는다');

        BoardCopyJob::whereKey($job->id)->update(['status' => BoardCopyJob::STATUS_COMPLETED, 'finished_at' => now()]);

        $form = $this->getJson('/api/modules/sirsoft-board/admin/boards/form-data?board_slug='.$target->slug)->assertOk();
        $this->assertFalse($form->json('data.copy_in_progress'));
        $this->putJson('/api/modules/sirsoft-board/admin/boards/'.$target->slug, ['is_active' => true])->assertOk();
        $this->assertTrue((bool) $target->fresh()->is_active, '끝난 뒤에는 다시 수정된다');

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * sync 큐 드라이버에서는 저장 요청 하나 안에서 두 묶음 이상의 복사가 끝까지 돈다 — 응답 직후 작업이 completed, 복사본은
     * 폼 값대로 활성, 글 수가 원본과 같다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects sync_driver_completes_within_request
     *
     * @return void 반환값 없음
     */
    public function test_sync_driver_completes_within_store_request(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'sync');
        $this->assertTrue(BoardCopyService::queueIsSync(), '전제 — sync 드라이버');

        $form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$source->id}&copy_mode=with_posts")
            ->assertOk()->json('data');
        $form['slug'] = self::PREFIX.'sync-dst';
        $form['copy_mode'] = 'with_posts';
        $form['is_active'] = true;
        $this->postJson('/api/modules/sirsoft-board/admin/boards', $form)->assertStatus(201);

        $target = Board::where('slug', self::PREFIX.'sync-dst')->firstOrFail();
        $job = BoardCopyJob::where('target_board_id', $target->id)->firstOrFail();

        $this->assertSame(BoardCopyJob::STATUS_COMPLETED, $job->status, '저장 요청 안에서 끝났다');
        $this->assertSame(BoardCopyService::CHUNK_SIZE + 1, $job->total_roots);
        $this->assertSame($job->total_roots, $job->processed_roots);
        $this->assertTrue((bool) $target->is_active, '폼 값대로 활성');
        $this->assertSame(
            DB::table('board_posts')->where('board_id', $source->id)->whereNull('deleted_at')->count(),
            DB::table('board_posts')->where('board_id', $target->id)->whereNull('deleted_at')->count(),
            '복사본 글 수가 원본과 같다'
        );
        $this->assertSame(BoardCopyService::CHUNK_SIZE + 1, (int) $target->posts_count);

        app(BoardService::class)->deleteBoard($target->id);
        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * sync 큐 드라이버에서 저장 요청 안의 복사가 실패하면 저장 응답이 「생성됨(201)」이 아니다 — 복사본은 이미 지워졌으므로
     * 만들기 폼이 없는 게시판 편집 화면으로 가지 않고, 응답 문장이 실패 띠와 같은 사유(문구 대장 (b) 「복사 중 오류」)를 싣는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects sync_driver_failure_returns_error_with_reason
     *
     * @return void 반환값 없음
     */
    public function test_sync_driver_failure_returns_error_with_reason_instead_of_created(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'syncfail');
        $this->assertTrue(BoardCopyService::queueIsSync(), '전제 — sync 드라이버');

        $form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$source->id}&copy_mode=with_posts")
            ->assertOk()->json('data');
        $form['slug'] = self::PREFIX.'syncfail-dst';
        $form['copy_mode'] = 'with_posts';

        $this->interceptChunks(function (): array {
            throw new \RuntimeException('묶음 복사 실패 (시험)');
        });

        $response = $this->withHeader('Accept-Language', 'ko')->postJson('/api/modules/sirsoft-board/admin/boards', $form);

        $response->assertStatus(500);
        $this->assertSame(
            '「'.$source->getLocalizedName('ko').'」 복사에 실패했습니다: 복사 중 오류가 났습니다(파일을 복사하지 못했습니다). 복사본 게시판과 파일은 지웠습니다.',
            $response->json('message')
        );
        $this->assertNull(Board::where('slug', self::PREFIX.'syncfail-dst')->first(), '복사본 게시판은 지워졌다');
        $this->assertSame(1, BoardCopyJob::where('source_board_id', $source->id)->where('status', BoardCopyJob::STATUS_FAILED)->count());

        // 예외는 키와 치환 파라미터를 들고 다닌다 — en 문장도 같은 키로 맞물린다(exceptions.md 「두 언어」)
        app()->setLocale('en');
        $e = new BoardCopyFailedException('Src', 'source_deleted');
        $this->assertSame('sirsoft-board::messages.boards.copy_failed', $e->getMessageKey());
        $this->assertSame('Copying "Src" failed: The source board was deleted. The copied board and its files were deleted.', $e->getMessage());

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 큰 원본은 원글을 키셋(id 오름차순, 마지막 id 다음부터) 50개 묶음으로만 읽어 복사한다 — 원본 글 전체를 한 번에 올리지 않는다.
     *
     * 대용량 DB 대신 원글 120개와 쿼리 계측으로 성질을 고정한다: 원글 id 조회는 매번 `limit 50` 이고, 기준 id 가 직전 묶음의
     * 마지막 id 로 단조 증가하며, 묶음 수가 ⌈120/50⌉ 이고(끝을 확인하는 빈 조회 1회 더), 복사본 글 수가 원본과 같다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects copy_job_runs_in_keyset_chunks
     *
     * @scale n=100000 asserts=keyset_chunk_bounded_reads, all_roots_copied_across_chunks
     *
     * @return void 반환값 없음
     */
    public function test_large_source_is_copied_in_bounded_keyset_chunks(): void
    {
        $roots = BoardCopyService::CHUNK_SIZE * 2 + 20;
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'scale', $roots);

        $scans = [];
        DB::listen(function ($query) use (&$scans) {
            if (str_contains($query->sql, 'board_posts') && str_contains($query->sql, '`parent_id` is null')
                && str_contains($query->sql, '`id` > ?') && str_contains($query->sql, 'order by `id` asc')) {
                $scans[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
            }
        });

        $form = $this->getJson("/api/modules/sirsoft-board/admin/boards/form-data?copy_id={$source->id}&copy_mode=with_posts")
            ->assertOk()->json('data');
        $form['slug'] = self::PREFIX.'scale-dst';
        $form['copy_mode'] = 'with_posts';
        $this->postJson('/api/modules/sirsoft-board/admin/boards', $form)->assertStatus(201);

        $this->assertCount((int) ceil($roots / BoardCopyService::CHUNK_SIZE) + 1, $scans, '묶음 3번 + 끝을 확인하는 빈 조회 1번');
        $afterIds = [];
        foreach ($scans as $scan) {
            $this->assertStringContainsString('limit '.BoardCopyService::CHUNK_SIZE, $scan['sql'], '원글 id 는 묶음 크기만큼만 읽는다');
            $afterIds[] = (int) $scan['bindings'][1];
        }
        $sorted = $afterIds;
        sort($sorted);
        $this->assertSame($sorted, $afterIds, '기준 id 가 단조 증가한다(키셋)');
        $this->assertSame(count($afterIds), count(array_unique($afterIds)), '같은 묶음을 두 번 읽지 않는다');

        $target = Board::where('slug', self::PREFIX.'scale-dst')->firstOrFail();
        $job = BoardCopyJob::where('target_board_id', $target->id)->firstOrFail();
        $this->assertSame(BoardCopyJob::STATUS_COMPLETED, $job->status);
        $this->assertSame($roots, $job->processed_roots);
        $this->assertSame($roots, DB::table('board_posts')->where('board_id', $target->id)->whereNull('deleted_at')->count());

        app(BoardService::class)->deleteBoard($target->id);
        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 복사본을 켜는 것과 「완료」 저장은 한 트랜잭션이다 — 켜는 단계가 실패하면 완료로 남지 않고, 완료가 저장되지 않으면 켜지지 않는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects complete_is_atomic
     *
     * @return void 반환값 없음
     */
    public function test_activation_and_completion_are_saved_together(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'atom', 2);
        [$target, $job] = $this->startJob($source, self::PREFIX.'atom-dst');

        // 마지막 묶음과 마무리 사이에 다른 요청이 이 작업을 멈춤으로 닫은 상황 — 복사본을 켜면 안 된다
        $service = app(BoardCopyService::class);
        $stale = BoardCopyJob::findOrFail($job->id);
        BoardCopyJob::whereKey($job->id)->update(['status' => BoardCopyJob::STATUS_FAILED, 'error_code' => BoardCopyJob::ERROR_STALLED]);
        $complete = new \ReflectionMethod($service, 'complete');
        $complete->invoke($service, $stale, $source, $target);
        $this->assertFalse((bool) $target->fresh()->is_active, '닫힌 작업이 복사본을 켜지 않는다');
        $this->assertSame(BoardCopyJob::STATUS_FAILED, $job->fresh()->status);

        // 켜는 단계에서 터지면 완료 저장도 되돌아간다
        BoardCopyJob::whereKey($job->id)->update(['status' => BoardCopyJob::STATUS_RUNNING, 'error_code' => null]);
        $boards = Mockery::mock(app(BoardService::class));
        $boards->shouldReceive('finishCopiedBoard')->andThrow(new \RuntimeException('활성 전환 실패 (시험)'));
        $this->app->instance(BoardService::class, $boards);
        try {
            $complete->invoke($service, $job->fresh(), $source, $target);
            $this->fail('예외가 그대로 나와야 한다');
        } catch (\RuntimeException $e) {
            $this->assertSame('활성 전환 실패 (시험)', $e->getMessage());
        }
        $this->app->forgetInstance(BoardService::class);
        $this->assertSame(BoardCopyJob::STATUS_RUNNING, $job->fresh()->status, '완료만 따로 남지 않는다');
        $this->assertFalse((bool) $target->fresh()->is_active);

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 이미 멈춤으로 정리된 작업에 살아 있던 작업자가 늦게 오류를 던져도 먼저 적은 사유와 로그를 덮지 않는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects late_error_keeps_first_reason
     *
     * @return void 반환값 없음
     */
    public function test_late_error_does_not_overwrite_first_failure_reason(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'late', 2);
        [, $job] = $this->startJob($source, self::PREFIX.'late-dst');

        $this->interceptChunks(function () use ($job): array {
            app(BoardCopyService::class)->markFailed($job->id, BoardCopyJob::ERROR_STALLED);

            throw new \RuntimeException('늦은 오류 (시험)');
        });
        app(BoardCopyService::class)->run($job->id);

        $job->refresh();
        $this->assertSame(BoardCopyJob::ERROR_STALLED, $job->error_code, '먼저 적은 사유가 남는다');
        $this->assertStringNotContainsString('늦은 오류', (string) $job->error_message);
        $this->assertCount(1, $this->failedLogs($job->id), '실패 로그는 한 줄');

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 묶음을 복사하는 도중 원본이 지워져 파일 오류로 먼저 터져도 사유는 「원본 삭제」다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects source_deleted_mid_run_fails_job
     *
     * @return void 반환값 없음
     */
    public function test_error_while_source_is_gone_reports_source_deleted(): void
    {
        [$source] = $this->makeSource(self::PREFIX.'sgerr', 2);
        [$target, $job] = $this->startJob($source, self::PREFIX.'sgerr-dst');

        $this->interceptChunks(function () use ($source): array {
            app(BoardService::class)->deleteCopiedBoard((int) $source->id);

            throw new \RuntimeException('파일이 없습니다 (시험)');
        });
        app(BoardCopyService::class)->run($job->id);

        $this->assertSame(BoardCopyJob::ERROR_SOURCE_DELETED, $job->fresh()->error_code);
        $this->assertNull(Board::find($target->id));
    }

    /**
     * 작업을 큐에 넣지 못하면 바로 실패(queue_error)로 닫고 복사본을 지운다 — 꺼진 복사본이 30분 남지 않는다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects dispatch_failure_fails_job
     *
     * @return void 반환값 없음
     */
    public function test_dispatch_failure_closes_job_and_removes_target(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'disp', 2);
        $target = app(BoardService::class)->createBoard([
            'slug' => self::PREFIX.'disp-dst', 'name' => ['ko' => '복사본', 'en' => 'Copy'], 'type' => 'default',
            'is_active' => false, 'board_manager_ids' => [$this->admin->uuid],
        ]);

        // 복사 작업만 넣지 못하게 한다 — 실패 로그 리스너도 큐를 지나므로 드라이버 전체를 끊지 않는다
        $bus = Mockery::mock(app(Dispatcher::class));
        $bus->shouldReceive('dispatch')->with(Mockery::type(CopyBoardPostsJob::class))->andThrow(new \RuntimeException('큐 연결 실패 (시험)'));
        $this->app->instance(Dispatcher::class, $bus);
        $job = app(BoardCopyService::class)->start($source, $target, true);

        $this->assertSame(BoardCopyJob::STATUS_FAILED, $job->fresh()->status);
        $this->assertSame(BoardCopyJob::ERROR_QUEUE, $job->fresh()->error_code);
        $this->assertNull(Board::find($target->id));

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 실패 정리에서 복사본을 지우지 못하면 `target_left_behind` 로 알리고, 지웠으면 false 다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=failed
     *
     * @effects failed_cleanup_reports_left_behind_target
     *
     * @return void 반환값 없음
     */
    public function test_target_that_could_not_be_deleted_is_reported(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'left', 2);
        [$target, $job] = $this->startJob($source, self::PREFIX.'left-dst');
        [, $clean] = $this->startJob($source, self::PREFIX.'left-ok');
        app(BoardCopyService::class)->markFailed($clean->id, BoardCopyJob::ERROR_COPY);

        $boards = Mockery::mock(app(BoardService::class));
        $boards->shouldReceive('deleteCopiedBoard')->andThrow(new \RuntimeException('삭제 실패 (시험)'));
        $this->app->instance(BoardService::class, $boards);
        app(BoardCopyService::class)->markFailed($job->id, BoardCopyJob::ERROR_COPY);
        $this->app->forgetInstance(BoardService::class);

        $this->assertSame((int) $target->id, (int) $job->fresh()->target_board_id);
        $rows = collect($this->getJson('/api/modules/sirsoft-board/admin/board-copy-jobs')->assertOk()->json('data.jobs'))->keyBy('id');
        $this->assertTrue($rows[$job->id]['target_left_behind']);
        $this->assertFalse($rows[$clean->id]['target_left_behind']);

        $this->storage->delete('attachments', $sourcePath);
    }

    /**
     * 복사로 채워지는 중인 복사본은 삭제·일괄 적용·인원 일괄 지정·양식·추가 항목·원본 재선택도 서버가 막는다(S17).
     * 「전체」 대상 일괄 동작은 그 게시판만 사유 copying 으로 건너뛴다. 끝나면 다시 된다.
     *
     * @scenario mode=with_posts, ability=allowed, outcome=completed
     *
     * @effects target_locked_while_copying, copying_board_skipped_by_bulk
     *
     * @return void 반환값 없음
     */
    public function test_copying_target_is_locked_on_every_write_path(): void
    {
        [$source, $sourcePath] = $this->makeSource(self::PREFIX.'every', 2);
        [$target, $job] = $this->startJob($source, self::PREFIX.'every-dst');
        $base = '/api/modules/sirsoft-board/admin/boards';
        $this->actingAs($this->createAdminUser([
            'sirsoft-board.boards.read', 'sirsoft-board.boards.create', 'sirsoft-board.boards.update', 'sirsoft-board.boards.delete',
            'sirsoft-board.settings.read', 'sirsoft-board.settings.update',
        ]));
        $this->withHeader('Accept-Language', 'ko');

        $this->deleteJson("{$base}/{$target->slug}")->assertStatus(409)
            ->assertJsonPath('message', '글 데이터를 복사하는 중인 게시판입니다. 복사가 끝날 때까지 삭제할 수 없습니다.');
        $this->assertNotNull(Board::find($target->id));

        $this->postJson("{$base}/{$target->slug}/post-templates", ['name' => ['ko' => '양식'], 'content' => '본문'])->assertStatus(409);

        $service = app(BoardService::class);
        foreach ([
            fn () => $service->bulkApplySettings(['per_page'], false, [(int) $target->id], ['per_page' => 33]),
            fn () => $service->bulkUpdateBoardMembers(false, [(int) $target->id], [$this->admin->uuid], 'step', 'add'),
            fn () => $service->createBoard(['slug' => self::PREFIX.'again', 'name' => ['ko' => '재복사'], 'type' => 'default', 'copy_from_board_id' => (int) $target->id]),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("복사 중인데 막히지 않았다 ({$i})");
            } catch (BoardCopyInProgressException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertNull(Board::where('slug', self::PREFIX.'again')->first());

        $service->bulkApplySettings(['per_page'], true, [], ['per_page' => 33]);
        $skipped = collect($service->lastBulkApplySkipped())->keyBy('id');
        $this->assertSame('copying', $skipped[$target->id]['reason'] ?? null);
        $this->assertNotSame(33, (int) $target->fresh()->per_page);
        $this->assertSame(33, (int) $source->fresh()->per_page);

        $set = PostFields::setKey((int) $target->id);
        $this->postJson("/api/admin/field-sets/{$set}/fields", [])->assertNotFound();
        // 집합 등록소는 요청마다 새로 선다 — 한 프로세스에서 잇따라 부르는 시험은 앞 요청이 모아 둔 목록을 비운다
        app(FieldSetRegistry::class)->flush();
        $this->getJson("/api/admin/field-sets/{$set}/fields")->assertOk();

        BoardCopyJob::whereKey($job->id)->update(['status' => BoardCopyJob::STATUS_COMPLETED, 'finished_at' => now()]);
        $this->deleteJson("{$base}/{$target->slug}")->assertOk();

        $this->storage->delete('attachments', $sourcePath);
    }
}
