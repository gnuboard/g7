<?php

namespace App\Jobs;

use App\Enums\SitemapGenerationMode;
use App\Extension\HookManager;
use App\Seo\SitemapManager;
use App\Seo\SitemapProgress;
use App\Support\FatalSafeLockRegistry;
use App\Support\RuntimeRole;
use Illuminate\Bus\Queueable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sitemap XML 생성 큐 잡
 *
 * 스케줄러, Artisan 커맨드, 관리자 수동 재생성, 봇 요청 캐시 미스에서 디스패치되며,
 * 실제 생성 로직은 SitemapManager 서비스에 위임합니다.
 *
 * 대용량(수백만 URL) 생성은 수 분~수십 분이 걸리므로 동시 실행을 막고(ShouldBeUnique)
 * 타임아웃/재시도 한계를 넉넉히 잡습니다. 재시도는 tries(3)·backoff(120초)로 끝이 정해진다.
 *
 * retryUntil 을 두지 않는다(공개 #139) — 라라벨은 retryUntil 이 있으면 tries 를 무시하고, 마감(30분)이 timeout(30분)과
 * 같아 시간 초과 뒤에는 재시도할 수 없었으며, 큐에서 30분 넘게 기다리면 한 번도 돌지 못하고 실패로 끝났다.
 * 중복 방지 잠금(uniqueFor)은 재시도 전체 기간(timeout×tries + backoff×(tries−1) + 대기 여유)을 덮는다 —
 * 짧으면 첫 시도가 도는 중에 잠금이 풀려 같은 생성이 또 큐에 들어간다. 워커가 강제 종료되면 최대 그 시간
 * 동안 재생성이 막히는 것은 감수한다(설계 결정).
 */
class GenerateSitemapJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var string 전용 큐 이름 — 대용량·장시간 사이트맵 생성을 default 큐에서 분리한다.
     *
     * 이 큐에는 반드시 워커를 1개만 배치한다(동시 중복 생성 방지). 그러면
     * 긴 생성 작업이 default 큐의 방송/알림을 막지 않아 진행상황이 실시간으로 흐르고,
     * 워커가 1개뿐이라 잡이 동시에 두 번 실행되지 않는다.
     */
    public const QUEUE = 'sitemap';

    /**
     * @var int 타임아웃 (초) — 대용량 스트리밍 생성 대응
     */
    public const TIMEOUT_SECONDS = 1800;

    /**
     * @var int 최대 시도 횟수
     */
    public const MAX_TRIES = 3;

    /**
     * @var int 재시도 대기 시간 (초)
     */
    public const BACKOFF_SECONDS = 120;

    /**
     * @var int 큐 대기 여유 (초) — 앞선 잡 뒤에서 기다리는 시간
     */
    public const QUEUE_WAIT_ALLOWANCE_SECONDS = 1800;

    /**
     * @var int 최대 재시도 횟수
     */
    public int $tries = self::MAX_TRIES;

    /**
     * @var int 타임아웃 (초) — 대용량 스트리밍 생성 대응
     */
    public int $timeout = self::TIMEOUT_SECONDS;

    /**
     * @var int 재시도 대기 시간 (초)
     */
    public int $backoff = self::BACKOFF_SECONDS;

    /**
     * @var int 유니크 락 유지 시간 (초) — 재시도 전체 기간(7440초 ≈ 2시간). 잡이 비정상 종료해도 이 시간 후 자동 해제
     */
    public int $uniqueFor = self::TIMEOUT_SECONDS * self::MAX_TRIES
        + self::BACKOFF_SECONDS * (self::MAX_TRIES - 1)
        + self::QUEUE_WAIT_ALLOWANCE_SECONDS;

    /**
     * GenerateSitemapJob 생성자
     *
     * @param  SitemapGenerationMode  $mode  재생성 모드 — SitemapManager 로 전달
     * @param  int|null  $triggeredBy  관리자 수동 재생성을 실행한 사용자 ID(스케줄러/증분/봇 = null).
     *                                 완료/실패 알림의 수신자(수동 실행자) 판정에 사용됩니다.
     */
    public function __construct(
        public SitemapGenerationMode $mode = SitemapGenerationMode::Auto,
        public ?int $triggeredBy = null,
    ) {
        $this->onQueue(self::QUEUE);
    }

    /**
     * 유니크 락 식별자를 반환합니다.
     *
     * 봇 요청 캐시 미스마다 디스패치되어도 큐에는 한 건만 남도록 고정 키를 사용합니다.
     *
     * @return string 유니크 락 키
     */
    public function uniqueId(): string
    {
        return 'seo-sitemap';
    }

    /**
     * Sitemap 을 생성하고 캐시에 저장합니다.
     *
     * @param  SitemapManager  $manager  Sitemap 매니저 서비스
     * @return void 반환값 없음
     */
    public function handle(SitemapManager $manager): void
    {
        // 큐를 따로 돌리지 않는 사이트(sync)는 생성이 그 요청 안에서 돈다. 거기서 메모리 고갈로 죽으면 재시도도 없이
        // 중복 방지 잠금만 유지 시간(약 2시간) 내내 남아 관리자 재생성이 409 로 막혔다 — 종료 함수에 맡겨 둔다.
        // 큐 워커에서 도는 잡은 묶지 않는다: 그 잠금은 재시도 기간 내내 중복 발행을 막는 것이 설계다.
        $lockKey = UniqueLock::getKey($this);
        // 잠금과 함께 진행 상태도 끝낸다 — 관리자 재생성은 발행 전에 「대기 중」을 적어 두는데, 그대로 남으면 화면이
        // [지금 생성] 을 「생성 중…」으로 잠가 잠금이 풀린 뒤에도 진행 상태가 만료될 때까지 다시 시작할 수 없다.
        $tracksLock = $this->job instanceof SyncJob && FatalSafeLockRegistry::trackUnowned(
            $lockKey,
            static fn () => app(SitemapProgress::class)->fail(__('seo.sitemap_regenerate_failed')),
        );

        try {
            $this->generate($manager);
        } finally {
            if ($tracksLock) {
                FatalSafeLockRegistry::untrack($lockKey);
            }
        }
    }

    /**
     * Sitemap 생성 본체 ({@see handle()} 이 잠금 추적으로 감싼다).
     *
     * @param  SitemapManager  $manager  Sitemap 매니저 서비스
     * @return void 반환값 없음
     */
    private function generate(SitemapManager $manager): void
    {
        if (RuntimeRole::isStage()) {
            Log::info('[SEO] Sitemap generation skipped (stage runtime role)');

            return;
        }

        $result = $manager->regenerate($this->mode, $this->triggeredBy);

        if (($result['status'] ?? null) === 'disabled') {
            Log::info('[SEO] Sitemap generation skipped (disabled)');

            return;
        }

        if (! ($result['success'] ?? false)) {
            throw new \RuntimeException($result['message'] ?? 'Sitemap regeneration failed');
        }

        Log::info('[SEO] Sitemap generated and cached', [
            'size' => $result['data']['size_bytes'] ?? null,
            'ttl' => $result['data']['ttl'] ?? null,
        ]);
    }

    /**
     * 잡 실패 시 로그를 기록합니다.
     *
     * @param  \Throwable  $exception  발생한 예외
     * @return void 반환값 없음
     */
    public function failed(\Throwable $exception): void
    {
        // 잡 최종 실패(재시도 소진/타임아웃) 시 진행상황을 'failed' 로 고정 — 무한 running 방지
        app(SitemapProgress::class)->fail($exception->getMessage());

        // 최종 실패 전용 훅 — 매 시도마다 발화하는 core.seo.sitemap.after_regenerate_failed 와 달리
        // 재시도가 모두 소진된 뒤 딱 한 번만 발화한다. 재시도 중 성공하면 발화하지 않으므로
        // 실패 알림이 중복되거나(각 시도) 결국 성공했는데도 발송되는 일이 없다.
        HookManager::doAction('core.seo.sitemap.regenerate_failed_final', [
            'success' => false,
            'status' => 'failed',
            'message' => $exception->getMessage(),
        ], $this->triggeredBy);

        Log::error('[SEO] Sitemap generation failed', [
            'error' => $exception->getMessage(),
        ]);
    }
}
