<?php

namespace App\Console\Commands;

use App\Console\Commands\Traits\LocalizesDescription;
use App\Console\Commands\Traits\ParsesDaysOption;
use App\Services\StorageLeftoverPruneService;
use App\Support\DiskSpace\DiskSpaceGuard;
use Illuminate\Console\Command;

/**
 * 스토리지 잔존물 정리 커맨드
 *
 * 확장/코어 업데이트·설치가 중단되며 남긴 임시 산출물(_pending 스테이징 ·
 * storage/app/temp · vendor 번들 스테이징)과 오래된 백업본, 레거시 브라우저 로그를
 * 회수한다. 로직은 `StorageLeftoverPruneService` 가 소유한다
 * (`CleanupExtensionBundlesCommand` 위임 패턴 미러).
 */
class PruneStorageLeftoversCommand extends Command
{
    use LocalizesDescription;
    use ParsesDaysOption;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'storage:prune-leftovers
                            {--days=3 : 임시 산출물 보존일 (mtime 기준, 경과분 삭제)}
                            {--backup-days=30 : 백업 보존일 (identifier 별 최신 1개는 나이와 무관하게 보존)}
                            {--dry-run : 실제 삭제 없이 대상 목록만 확인}
                            {--json : 묶음별 경로·용량·합계를 JSON 으로 출력}';

    /**
     * 대상군 키 → 출력 라벨.
     *
     * @var array<string, string>
     */
    private const GROUP_LABELS = [
        'staging' => 'common.console.storage_prune_leftovers.groups.staging',
        'temp' => 'common.console.storage_prune_leftovers.groups.temp',
        'storage_temp' => 'common.console.storage_prune_leftovers.groups.storage_temp',
        'core_pending' => 'common.console.storage_prune_leftovers.groups.core_pending',
        'core_pending_staging' => 'common.console.storage_prune_leftovers.groups.core_pending_staging',
        'core_update_preserved' => 'common.console.storage_prune_leftovers.groups.core_update_preserved',
        'core_update_reports' => 'common.console.storage_prune_leftovers.groups.core_update_reports',
        'public_storage_broken' => 'common.console.storage_prune_leftovers.groups.public_storage_broken',
        'public_storage_broken_docroot' => 'common.console.storage_prune_leftovers.groups.public_storage_broken_docroot',
        'installer_probes' => 'common.console.storage_prune_leftovers.groups.installer_probes',
        'installer_state_corrupt' => 'common.console.storage_prune_leftovers.groups.installer_state_corrupt',
        'vendor_bundle_staging' => 'common.console.storage_prune_leftovers.groups.vendor_bundle_staging',
        'extension_backups' => 'common.console.storage_prune_leftovers.groups.extension_backups',
        'core_backups' => 'common.console.storage_prune_leftovers.groups.core_backups',
        'root_entry_temp' => 'common.console.storage_prune_leftovers.groups.root_entry_temp',
        'stale_swap_files' => 'common.console.storage_prune_leftovers.groups.stale_swap_files',
        'env_backups' => 'common.console.storage_prune_leftovers.groups.env_backups',
        'legacy_browser_log' => 'common.console.storage_prune_leftovers.groups.legacy_browser_log',
        'carried_class_files' => 'common.console.storage_prune_leftovers.groups.carried_class_files',
    ];

    /**
     * Execute the console command.
     *
     * @param  StorageLeftoverPruneService  $service  잔존물 정리 서비스
     * @return int 명령 실행 결과 코드
     */
    public function handle(StorageLeftoverPruneService $service): int
    {
        $days = $this->parseDaysOption();
        $backupDays = $days === false ? false : $this->parseDaysOption('backup-days');

        if ($days === false || $backupDays === false) {
            return self::FAILURE;
        }

        $days ??= 3;
        $backupDays ??= 30;
        $dryRun = (bool) $this->option('dry-run');

        // 묶음별 바이트 합을 함께 받는다(F27, 7.2.3) — 공간이 모자라 멈춘 운영자가 무엇을 지우면 얼마가 생기는지 먼저 본다
        $sized = $service->pruneWithSizes($days, $backupDays, $dryRun);
        $result = $sized['groups'];

        if ((bool) $this->option('json')) {
            $groups = [];
            foreach (array_keys(self::GROUP_LABELS) as $key) {
                $groups[$key] = ['count' => count($result[$key] ?? []), 'bytes' => (int) ($sized['bytes'][$key] ?? 0), 'paths' => array_values($result[$key] ?? [])];
            }
            $this->line((string) json_encode([
                'dry_run' => $dryRun,
                'groups' => $groups,
                'total_count' => array_sum(array_column($groups, 'count')),
                'total_bytes' => $sized['total_bytes'],
                'latest_core_backup' => $sized['latest_core_backup'],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $total = 0;

        foreach (self::GROUP_LABELS as $key => $label) {
            $paths = $result[$key] ?? [];
            $count = count($paths);
            $total += $count;

            $this->line(__('common.console.storage_prune_leftovers.group_count', [
                'label' => __($label),
                'count' => $count,
                'size' => DiskSpaceGuard::humanBytes((int) ($sized['bytes'][$key] ?? 0)),
            ]));

            if ($dryRun) {
                foreach ($paths as $path) {
                    $this->line("  - {$path}");
                }
            }
        }

        $this->info($dryRun
            ? __('common.console.storage_prune_leftovers.dry_run_total', ['count' => $total])
            : __('common.console.storage_prune_leftovers.done', ['count' => $total, 'days' => $days, 'backup_days' => $backupDays]));
        $this->line(__($dryRun ? 'common.console.storage_prune_leftovers.dry_run_total_bytes' : 'common.console.storage_prune_leftovers.done_total_bytes', [
            'size' => DiskSpaceGuard::humanBytes($sized['total_bytes']),
        ]));

        if (is_array($sized['latest_core_backup'])) {
            $this->line(__('common.console.storage_prune_leftovers.latest_core_backup', [
                'path' => $sized['latest_core_backup']['path'],
                'size' => DiskSpaceGuard::humanBytes($sized['latest_core_backup']['bytes']),
            ]));
        }

        return self::SUCCESS;
    }
}
