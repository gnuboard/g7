<?php

namespace App\Console\Commands\Template;

use App\Console\Commands\Traits\LabelsMissingDependencies;
use App\Console\Commands\Traits\LocalizesDescription;
use App\Console\Commands\Traits\ReportsIntegrationNotices;
use App\Console\Commands\Traits\ReportsLifecycleWarnings;
use App\Console\Commands\Traits\ReportsStuckUpdateRecovery;
use App\Console\Commands\Traits\RestoresHostLanguagePacks;
use App\Contracts\Repositories\TemplateRepositoryInterface;
use App\Extension\TemplateManager;
use App\Support\PhpBinaryResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ActivateTemplateCommand extends Command
{
    use LabelsMissingDependencies;
    use LocalizesDescription;
    use ReportsIntegrationNotices;
    use ReportsLifecycleWarnings;
    use ReportsStuckUpdateRecovery;
    use RestoresHostLanguagePacks;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'template:activate {identifier : 템플릿 식별자} {--force : 의존성 미충족 시 강제 활성화}';

    /**
     * 템플릿 관리자 및 리포지토리
     *
     * @param  TemplateManager  $templateManager  템플릿 활성화를 수행하는 매니저
     * @param  TemplateRepositoryInterface  $templateRepository  설치 기록 조회 리포지토리
     */
    public function __construct(
        private TemplateManager $templateManager,
        private TemplateRepositoryInterface $templateRepository
    ) {
        parent::__construct();

        $this->addLanguagePackRestoreOption('templates');
    }

    /**
     * Execute the console command.
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        $identifier = $this->argument('identifier');

        try {
            // 템플릿 디렉토리 스캔 및 로드
            $this->templateManager->loadTemplates();

            // 템플릿 존재 확인
            $template = $this->templateRepository->findByIdentifier($identifier);

            if (! $template) {
                $this->error('❌ '.__('templates.commands.activate.not_installed', ['template' => $identifier]));

                return Command::FAILURE;
            }

            // 기존 활성 템플릿 조회
            $previousActive = $this->templateRepository->findActiveByType($template->type);

            // 템플릿 활성화
            $force = $this->option('force');
            $result = $this->templateManager->activateTemplate($identifier, $force);
            $this->reportStuckUpdateRecovery();

            // 경고 응답인 경우 (의존성 미충족)
            if (isset($result['warning']) && $result['warning'] === true) {
                $this->warn('⚠️  '.$result['message']);
                $this->line('');

                if (! empty($result['missing_modules'])) {
                    $this->info(__('templates.commands.activate.required_modules'));
                    foreach ($result['missing_modules'] as $module) {
                        $statusLabel = $this->missingDependencyStatusLabel('templates', $module);
                        $this->line("   - {$module['identifier']} ({$module['name']}) [{$statusLabel}]");
                    }
                }

                if (! empty($result['missing_plugins'])) {
                    $this->info(__('templates.commands.activate.required_plugins'));
                    foreach ($result['missing_plugins'] as $plugin) {
                        $statusLabel = $this->missingDependencyStatusLabel('templates', $plugin);
                        $this->line("   - {$plugin['identifier']} ({$plugin['name']}) [{$statusLabel}]");
                    }
                }

                $this->line('');
                $this->info(__('templates.commands.activate.force_hint'));
                // 강제로 켜면 조건을 맞출 때까지 그 템플릿의 화면이 503 이 된다 — 관리자 템플릿이면 이 명령으로만 되돌릴 수 있다(공개 #152)
                $this->warn(($result['template_type'] ?? $template->type) === 'admin'
                    ? __('templates.commands.activate.force_503_hint_admin', ['command' => PhpBinaryResolver::artisanCommand('template:activate '.($result['current_active_identifier'] ?? $previousActive?->identifier ?? '<identifier>'))])
                    : __('templates.commands.activate.force_503_hint_user'));

                return Command::FAILURE;
            }

            if ($result['success']) {
                // 기존 템플릿 비활성화 메시지
                if ($previousActive && $previousActive->identifier !== $identifier) {
                    $this->warn('ℹ️  '.__('templates.commands.activate.deactivated_previous', [
                        'type' => __('templates.types.'.$template->type),
                        'previous' => $previousActive->identifier,
                    ]));
                }

                // 성공 메시지
                $this->info($this->lifecycleDoneIcon().' '.__('templates.commands.activate.success', ['template' => $identifier]));
                $this->reportIntegrationNotices('template', $identifier);

                $this->restoreHostLanguagePacks('template', $identifier, 'templates');
                Log::info(__('templates.commands.activate.success', ['template' => $identifier]));

                return Command::SUCCESS;
            }

            return Command::FAILURE;
        } catch (\Exception $e) {
            $this->reportStuckUpdateRecovery();
            $this->error('❌ '.$e->getMessage());
            Log::error('템플릿 활성화 실패', [
                'template' => $identifier,
                'error' => $e->getMessage(),
            ]);

            return Command::FAILURE;
        }
    }
}
