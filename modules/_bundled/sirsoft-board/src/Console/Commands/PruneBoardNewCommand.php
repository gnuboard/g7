<?php

namespace Modules\Sirsoft\Board\Console\Commands;

use Illuminate\Console\Command;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;

/**
 * 새글 모음 집계 행 보존 정리 커맨드
 *
 * 보존 기간은 모듈 환경설정 한 값(`basic_defaults.new_retention_days`, 기본 90일)이다 — 게시판별로
 * 나누지 않는다. 한 화면에 여러 게시판이 섞여 보이는 목록이라, 게시판마다 기간이 다르면 운영자가
 * 「어제 글이 왜 없나」를 설명할 수 없다.
 *
 * `0` 은 영구 보존이다 — 자동(스케줄) 경로는 건너뛰고, 손으로 실행하면 「영구 보존으로 설정돼 있어
 * 지울 대상이 없습니다」를 출력하고 종료 코드 0 으로 끝난다(오류가 아니다).
 *
 * 보존 기간 밖 행과 함께 **고아 행**도 지운다 — 이 모듈에는 글·댓글의 영구 삭제 훅이 없어 적재
 * 리스너가 그 시점을 잡을 수 없다. 남은 행은 조회의 EXISTS 가 실패해 목록에 보이지 않으므로 노출
 * 결함이 아니지만, 쌓이면 테이블만 커진다.
 *
 * 삭제는 `chunk` 로 나눈다 — 통째 `DELETE` 는 운영 사이트에서 잠금이 길어진다.
 *
 * @example php artisan sirsoft-board:new-prune
 * @example php artisan sirsoft-board:new-prune --dry-run
 */
class PruneBoardNewCommand extends Command
{
    /**
     * 커맨드 이름 및 시그니처
     *
     * @var string
     */
    protected $signature = 'sirsoft-board:new-prune
                            {--dry-run : 실제 삭제 없이 대상 건수만 확인}
                            {--chunk=500 : 한 번에 지울 행 수}
                            {--scheduled : 스케줄러 호출 표시 — 영구 보존(0)이면 조용히 건너뜀}';

    /**
     * 커맨드 설명
     *
     * @var string
     */
    protected $description = '보존 기간이 지난 새글 모음 집계 행과 원본이 사라진 고아 행을 정리합니다.';

    /**
     * @param  BoardNewRepositoryInterface  $boardNewRepository  새글 모음 집계 Repository
     */
    public function __construct(
        private readonly BoardNewRepositoryInterface $boardNewRepository
    ) {
        parent::__construct();
    }

    /**
     * 커맨드 실행
     *
     * @return int 종료 코드 (0 성공 — 영구 보존 설정도 성공이다)
     */
    public function handle(): int
    {
        $days = (int) g7_module_settings('sirsoft-board', 'basic_defaults.new_retention_days', 90);
        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        if ($days <= 0) {
            // 영구 보존 — 자동 경로는 조용히, 손으로 실행했으면 왜 아무것도 안 지웠는지 알려 준다.
            if (! $this->option('scheduled')) {
                $this->info(__('sirsoft-board::messages.console.new_prune.retention_disabled'));
            }

            return self::SUCCESS;
        }

        $before = now()->subDays($days);

        if ($dryRun) {
            $count = \Modules\Sirsoft\Board\Models\BoardNew::query()->where('created_at', '<', $before)->count();
            $this->info(__('sirsoft-board::messages.console.new_prune.dry_run', ['days' => $days, 'count' => $count]));

            return self::SUCCESS;
        }

        $deleted = $this->boardNewRepository->pruneOlderThan($before, $chunk);
        $deleted += $this->boardNewRepository->pruneOrphans($chunk);

        $this->info(__('sirsoft-board::messages.console.new_prune.done', ['days' => $days, 'count' => $deleted]));

        return self::SUCCESS;
    }
}
