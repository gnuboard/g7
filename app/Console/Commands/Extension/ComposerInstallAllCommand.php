<?php

namespace App\Console\Commands\Extension;

use App\Console\Commands\Traits\LocalizesDescription;
use App\Services\Extension\CascadeInstallOrchestrator;
use Illuminate\Console\Command;

class ComposerInstallAllCommand extends Command
{
    use LocalizesDescription;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'extension:composer-install
                            {--no-dev : dev 의존성 제외}';

    /**
     * 커맨드를 실행합니다.
     *
     * @return int 종료 코드
     */
    public function handle(): int
    {
        $noDev = $this->option('no-dev');
        $noDevOption = $noDev ? ' --no-dev' : '';

        $this->info('📦 '.__('extensions.commands.composer_install.start'));
        $this->line('');

        // 두 하위 명령이 끝마다 오토로드를 갱신하며 설정 캐시를 따로 굽는다 — 같은 프로세스라 굽기마다 일회용 앱이 회수되지 않고
        // 쌓인다(회차마다 약 12MB). 한 범위로 묶어 캐시마다 한 번만 굽는다(연쇄 설치 명령과 같은 장치).
        [$moduleResult, $pluginResult] = CascadeInstallOrchestrator::coalesceCacheRebuilds(function () use ($noDev): array {
            // 모듈 Composer 설치
            $this->info('=== '.__('extensions.commands.composer_install.section_modules').' ===');
            $moduleResult = $this->call('module:composer-install', [
                '--all' => true,
                '--no-dev' => $noDev,
            ]);
            $this->line('');

            // 플러그인 Composer 설치
            $this->info('=== '.__('extensions.commands.composer_install.section_plugins').' ===');
            $pluginResult = $this->call('plugin:composer-install', [
                '--all' => true,
                '--no-dev' => $noDev,
            ]);
            $this->line('');

            return [$moduleResult, $pluginResult];
        });

        if ($moduleResult === Command::SUCCESS && $pluginResult === Command::SUCCESS) {
            $this->info('✅ '.__('extensions.commands.composer_install.done'));

            return Command::SUCCESS;
        }

        $this->warn('⚠️  '.__('extensions.commands.composer_install.partial_failure'));

        return Command::FAILURE;
    }
}
