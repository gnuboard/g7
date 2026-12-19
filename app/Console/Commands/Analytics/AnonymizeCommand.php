<?php

namespace App\Console\Commands\Analytics;

use App\Console\Commands\Traits\HasUnifiedConfirm;
use App\Console\Commands\Traits\LocalizesDescription;
use App\Enums\Analytics\ArchiveRunStatus;
use App\Services\Analytics\AnonymizeService;
use App\Support\PhpBinaryResolver;
use Illuminate\Console\Command;

/**
 * 쌓인 방문 기록 소급 익명화 커맨드
 *
 * 개인정보 수준을 더 엄격하게 바꾼 뒤, 이미 쌓인 기록에도 같은 수준을 적용합니다.
 * 되돌릴 수 없으므로 실행 전에 한 번 묻습니다.
 *
 * @example php artisan analytics:anonymize --mask-octets=2
 * @example php artisan analytics:anonymize --hash --from=2026-01-01 --to=2026-06-30
 */
class AnonymizeCommand extends Command
{
    use HasUnifiedConfirm;
    use LocalizesDescription;

    /**
     * 커맨드 이름 및 시그니처
     *
     * @var string
     */
    protected $signature = 'analytics:anonymize
                            {--mask-octets=0 : 가릴 주소 옥텟 수 (0~3)}
                            {--hash : 주소를 지우고 해시만 남긴다}
                            {--from= : 시작일 (Y-m-d)}
                            {--to= : 종료일 (Y-m-d)}
                            {--force : 확인 없이 진행}
                            {--y|yes : 확인 질문에 「예」로 답하고 진행 (터미널 없는 실행용, 7.1.6 과 같은 형태)}';

    /**
     * 커맨드 실행
     *
     * @param  AnonymizeService  $service  익명화 서비스
     * @return int 종료 코드
     */
    public function handle(AnonymizeService $service): int
    {
        $maskOctets = (int) $this->option('mask-octets');
        $hash = (bool) $this->option('hash');

        if ($maskOctets < 0 || $maskOctets > 3) {
            $this->error(__('analytics.console.anonymize.invalid_octets'));

            return self::FAILURE;
        }

        if ($maskOctets === 0 && ! $hash) {
            $this->error(__('analytics.console.anonymize.option_required'));

            return self::FAILURE;
        }

        // 확인에 답할 수 없는 실행(cron, CI, 원격 명령, --no-interaction)은 종전에 기본값 「아니오」로 취소 문구만 내고
        // 종료 코드 0 으로 끝나 자동화가 성공으로 읽었다. 그런 실행은 사유와 --force 안내를 남기고 실패로 끝낸다.
        // 대화형에서 운영자가 직접 「아니오」를 답한 취소는 의도이므로 종전대로 0 이다.
        if (! $this->option('force')) {
            if (! $this->canAnswerConfirmation()) {
                return $this->refuseUnanswerableConfirmation(
                    __('analytics.console.anonymize.confirm_unavailable'),
                    __('analytics.console.anonymize.confirm_unavailable_hint', ['command' => PhpBinaryResolver::artisanCommand('analytics:anonymize --mask-octets=2 --force')]),
                );
            }

            if (! $this->unifiedConfirm(__('analytics.console.anonymize.confirm'))) {
                $this->info(__('analytics.console.anonymize.cancelled'));

                return $this->confirmAbortExitCode();
            }
        }

        $run = $service->anonymize([
            'mask_octets' => $maskOctets,
            'hash' => $hash,
            'from' => $this->option('from'),
            'to' => $this->option('to'),
            'trigger' => 'manual',
        ]);

        $status = $run->status instanceof ArchiveRunStatus ? $run->status->value : (string) $run->status;

        if ($status === ArchiveRunStatus::Failed->value) {
            $this->error(__('analytics.console.anonymize.failed', ['error' => $run->error]));

            return self::FAILURE;
        }

        $this->info(__('analytics.console.anonymize.done', ['count' => (int) $run->processed_visits]));

        return self::SUCCESS;
    }
}
