<?php

namespace App\Console\Commands\Plugin;

use App\Console\Commands\Traits\HasProgressBar;
use App\Console\Commands\Traits\HasUnifiedConfirm;
use App\Console\Commands\Traits\LocalizesDescription;
use App\Console\Commands\Traits\ReportsIntegrationNotices;
use App\Console\Commands\Traits\ReportsLifecycleWarnings;
use App\Contracts\Repositories\PluginRepositoryInterface;
use App\Enums\ExtensionOwnerType;
use App\Extension\PluginManager;
use App\Models\Permission;
use App\Support\PhpBinaryResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class UninstallPluginCommand extends Command
{
    use HasProgressBar;
    use HasUnifiedConfirm;
    use LocalizesDescription;
    use ReportsIntegrationNotices;
    use ReportsLifecycleWarnings;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'plugin:uninstall
        {identifier : 제거할 플러그인 식별자}
        {--force : 확인 없이 삭제}
        {--y|yes : 확인 질문만 생략 (--force 의 다른 효과 없이)}
        {--delete-data : 플러그인 데이터(테이블, 환경설정) 함께 삭제}';

    /**
     * 플러그인 관리자 및 리포지토리
     *
     * @param  PluginManager  $pluginManager  플러그인 관리자
     * @param  PluginRepositoryInterface  $pluginRepository  플러그인 리포지토리
     */
    public function __construct(
        private PluginManager $pluginManager,
        private PluginRepositoryInterface $pluginRepository
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int 종료 코드 (성공 0, 실패 1)
     */
    public function handle(): int
    {
        $identifier = $this->argument('identifier');

        try {
            // 플러그인 디렉토리 스캔 및 로드
            $this->pluginManager->loadPlugins();

            // 플러그인이 설치되어 있는지 확인
            $pluginRecord = $this->pluginRepository->findByIdentifier($identifier);
            if (! $pluginRecord) {
                $this->error('❌ '.__('plugins.commands.uninstall.not_installed', ['plugin' => $identifier]));

                return Command::FAILURE;
            }

            // 플러그인 인스턴스에서 role 개수 조회
            $pluginInstance = $this->pluginManager->getPlugin($identifier);
            $rolesCount = 0;
            if ($pluginInstance && method_exists($pluginInstance, 'getRoles')) {
                $rolesCount = count($pluginInstance->getRoles());
            }

            // 권한, 레이아웃 개수 조회
            $permissionsCount = Permission::byExtension(ExtensionOwnerType::Plugin, $identifier)->count();
            $layoutsCount = $this->pluginManager->getPluginLayoutsCount($identifier);

            // 확인 프롬프트 (--force 옵션이 없는 경우)
            if (! $this->option('force')) {
                $this->warn(__('plugins.commands.uninstall.confirm_prompt', ['plugin' => $identifier]));
                $this->line(trans_choice('plugins.commands.uninstall.confirm_details.roles', $rolesCount));
                $this->line(trans_choice('plugins.commands.uninstall.confirm_details.permissions', $permissionsCount));
                $this->line(trans_choice('plugins.commands.uninstall.confirm_details.layouts', $layoutsCount));
                $this->line(__('plugins.commands.uninstall.confirm_details.data'));
                if ($this->option('delete-data')) {
                    $this->warn('⚠️  '.__('plugins.commands.uninstall.delete_data_warning'));
                }
                $this->newLine();

                // 확인에 답할 수 없는 실행(cron, CI, 원격 명령, --no-interaction)은 종전에 기본값 「아니오」로 취소 문구만 내고
                // 종료 코드 0 으로 끝나 자동화가 성공으로 읽었다. 그런 실행은 사유와 --force 안내를 남기고 실패로 끝낸다.
                // 대화형에서 운영자가 직접 「아니오」를 답한 취소는 의도이므로 종전대로 0 이다.
                if (! $this->canAnswerConfirmation()) {
                    return $this->refuseUnanswerableConfirmation(
                        '❌ '.__('plugins.commands.uninstall.confirm_unavailable', ['plugin' => $identifier]),
                        __('plugins.commands.uninstall.confirm_unavailable_hint', ['command' => PhpBinaryResolver::artisanCommand('plugin:uninstall '.$identifier.' --yes')]),
                    );
                }

                if (! $this->unifiedConfirm(__('plugins.commands.uninstall.confirm_question'), false)) {
                    $this->info(__('plugins.commands.uninstall.aborted'));

                    return $this->confirmAbortExitCode();
                }
            }

            // 플러그인 제거
            $deleteData = $this->option('delete-data');
            $onProgress = $this->createProgressCallback(PluginManager::UNINSTALL_STEPS);
            try {
                $result = $this->pluginManager->uninstallPlugin(
                    $identifier,
                    $deleteData,
                    $onProgress,
                    $uninstallFailureReason,
                    $preservedBackups
                );
                $this->finishProgress();
            } catch (\Exception $e) {
                $this->finishProgress();
                throw $e;
            }

            if ($result) {
                $this->info($this->lifecycleDoneIcon().' '.__('plugins.commands.uninstall.success', ['plugin' => $identifier]));
                $this->reportIntegratedBy('plugin', $identifier);
                $this->info('   - '.trans_choice('plugins.commands.uninstall.roles_deleted', $rolesCount));
                $this->info('   - '.trans_choice('plugins.commands.uninstall.permissions_deleted', $permissionsCount));
                $this->info('   - '.trans_choice('plugins.commands.uninstall.layouts_deleted', $layoutsCount));

                // 운영자가 넣은 `custom/` 은 삭제 전에 사본을 남긴다 — 그 경로를 알리지 않으면
                // 로그를 뒤지지 않는 한 사본의 존재를 알 수 없다.
                foreach ($preservedBackups ?? [] as $backup) {
                    $this->info('   - '.__('plugins.commands.uninstall.custom_preserved', [
                        'directory' => $backup['directory'],
                        'archive' => $backup['archive'],
                    ]));
                }

                Log::info(__('plugins.commands.uninstall.success', ['plugin' => $identifier]));

                return Command::SUCCESS;
            }

            return Command::FAILURE;
        } catch (\Exception $e) {
            $this->error('❌ '.$e->getMessage());
            Log::error('플러그인 제거 실패', [
                'plugin' => $identifier,
                'error' => $e->getMessage(),
            ]);

            return Command::FAILURE;
        }
    }
}
