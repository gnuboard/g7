<?php

namespace App\Seo;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\StorageInterface;
use App\Contracts\Repositories\ConfigRepositoryInterface;
use App\Contracts\Repositories\SitemapUrlRepositoryInterface;
use App\Enums\SitemapGenerationMode;
use App\Extension\HookManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

/**
 * Sitemap 재생성 / 상태 조회 서비스.
 *
 * 큐 잡(GenerateSitemapJob)과 관리자 수동 트리거(SeoCacheController)에서 공통으로 사용합니다.
 * Sitemap 을 SitemapWriter 로 스트리밍 생성하여 비공개 디스크에 분할 파일로 커밋하고,
 * 마지막 업데이트 시각을 settings 의 seo 카테고리(sitemap_last_updated_at)에 기록합니다.
 * 캐시에는 XML 본문이 아니라 메타데이터만 저장합니다.
 */
class SitemapManager
{
    /**
     * Sitemap 메타데이터 캐시 키
     */
    public const META_CACHE_KEY = 'seo.sitemap.meta';

    /**
     * 구 버전 Sitemap XML 본문 캐시 키 (디스크 서빙 전환으로 폐기 — 잔여분 정리용)
     */
    private const LEGACY_XML_CACHE_KEY = 'seo.sitemap';

    /**
     * 사이트맵 생성에 쓰는 생성기·캐시·설정·저장소를 주입받습니다.
     *
     * @param  SitemapGenerator  $generator  사이트맵 생성기
     * @param  CacheInterface  $cache  캐시
     * @param  ConfigRepositoryInterface  $configRepository  설정 저장소
     * @param  StorageInterface  $storage  파일 저장소
     * @param  SitemapUrlRepositoryInterface  $repository  사이트맵 URL 저장소
     * @param  SitemapProgress  $progress  진행 상태 기록기
     */
    public function __construct(
        private SitemapGenerator $generator,
        private CacheInterface $cache,
        private ConfigRepositoryInterface $configRepository,
        private StorageInterface $storage,
        private SitemapUrlRepositoryInterface $repository,
        private SitemapProgress $progress,
    ) {}

    /**
     * Sitemap 을 즉시 생성하여 디스크에 커밋하고 last_updated_at 을 기록합니다.
     *
     * 모드에 따라 사이트맵 저장소(sitemap_urls) 활용 방식이 달라집니다:
     * - full: 각 기여자를 스트리밍해 저장소를 전량 대체한 뒤 저장소 → 파일 재작성.
     * - incremental: 저장소의 현재 상태(리스너가 반영한 델타)를 그대로 파일로 재작성.
     * - auto: 저장소가 비어 있으면 full, 아니면 incremental.
     *
     * @param  SitemapGenerationMode  $mode  재생성 모드
     * @param  int|null  $triggeredBy  이 재생성을 유발한 관리자 사용자 ID(관리자 수동 재생성만 지정, 스케줄러/증분/봇 = null).
     *                                 완료/실패 훅에 함께 전달되어 알림 발송 대상(수동 실행자) 판정에 쓰입니다.
     * @return array{success: bool, status: string, message?: string, data?: array<string, mixed>}
     *                                                                                             status: 'updated' | 'disabled' | 'failed'
     */
    public function regenerate(SitemapGenerationMode $mode = SitemapGenerationMode::Auto, ?int $triggeredBy = null): array
    {
        $enabled = (bool) g7_core_settings('seo.sitemap_enabled', true);
        if (! $enabled) {
            return [
                'success' => false,
                'status' => 'disabled',
                'message' => __('seo.sitemap_disabled'),
            ];
        }

        HookManager::doAction('core.seo.sitemap.before_regenerate');

        try {
            $effectiveMode = $mode->resolve($this->repository->countVisible());

            if ($effectiveMode === SitemapGenerationMode::Full) {
                $this->rebuildStore();
            }

            $this->progress->writing($this->repository->countVisible());

            $meta = $this->generator->generateToWriterFromEntries(
                $this->makeWriter(),
                $this->streamStoreEntries(),
            );

            // 고급 탭(cache.seo_sitemap_ttl)이 메인, SEO 탭에 별도 지정이 있으면 그것이 우선 (D19)
            $ttl = SeoCacheSettings::sitemapCacheTtl();

            // 디스크 서빙 전환 — 캐시에는 메타만 저장하고 구 XML 본문 캐시는 정리합니다.
            $this->cache->forget(self::LEGACY_XML_CACHE_KEY);
            $this->cache->put(self::META_CACHE_KEY, $meta, $ttl);

            $lastUpdatedAt = $meta['generated_at'];
            $this->updateLastUpdatedAt($lastUpdatedAt);

            $result = [
                'success' => true,
                'status' => 'updated',
                'message' => __('seo.sitemap_regenerated'),
                'data' => [
                    'last_updated_at' => $lastUpdatedAt,
                    'size_bytes' => $meta['size_bytes'],
                    'url_count' => $meta['url_count'],
                    'child_count' => $meta['child_count'],
                    'ttl' => $ttl,
                ],
            ];

            $this->progress->complete($meta);
        } catch (\Throwable $e) {
            Log::error('[SEO] Sitemap regeneration failed', [
                'error' => $e->getMessage(),
            ]);

            $this->progress->fail($e->getMessage());

            $result = [
                'success' => false,
                'status' => 'failed',
                'message' => __('seo.sitemap_generate_failed', ['error' => $e->getMessage()]),
            ];

            // 실패 훅도 리스너 단위로 격리한다 — 리스너가 던져 진짜 실패 원인이 그 예외로 덮이면 안 된다.
            HookManager::doActionIsolated('core.seo.sitemap.after_regenerate_failed', [$result, $triggeredBy]);

            return $result;
        }

        // 완료 훅은 성공/실패를 가르는 try 밖에서 리스너 단위로 격리해 부른다 — 리스너가 던져도 이미 만든 사이트맵의
        // 성공 판정은 바뀌지 않는다(공개 #170).
        HookManager::doActionIsolated('core.seo.sitemap.after_regenerate', [$result, $triggeredBy]);

        return $result;
    }

    /**
     * 현재 sitemap 의 메타데이터와 진행상황을 반환합니다.
     *
     * realtime_enabled 는 설정 SSoT(drivers.websocket_enabled)와 실제 적용 config
     * (broadcasting.default) 를 함께 확인해 판정합니다 — 프론트가 실시간(구독)/폴링을
     * 분기하는 근거입니다.
     *
     * @return array{last_updated_at: ?string, progress: ?array<string, mixed>, realtime_enabled: bool}
     */
    public function getStatus(): array
    {
        $lastUpdatedAt = (string) g7_core_settings('seo.sitemap_last_updated_at', '');

        return [
            'last_updated_at' => $lastUpdatedAt !== '' ? $lastUpdatedAt : null,
            'progress' => $this->progress->get(),
            'realtime_enabled' => (bool) g7_core_settings('drivers.websocket_enabled', false)
                && config('broadcasting.default') !== 'null',
        ];
    }

    /**
     * 각 기여자를 스트리밍하여 사이트맵 저장소를 전량 대체합니다(전체 재생성).
     *
     * 기여자별로 격리하여, 한 기여자가 실패해도 나머지 기여자의 재적재는 계속됩니다.
     * 꺼진 모듈·플러그인의 기여자는 재적재하지 않습니다.
     *
     * @return void 반환값 없음
     */
    private function rebuildStore(): void
    {
        // 스트림 삽입 건수를 누적해 running 단계의 "누적 URL 수" 를 표기합니다(D4).
        // countVisible() 같은 사전 count 쿼리 없이 삽입 결과만 합산하므로 1.4M 에서도 부담이 없습니다.
        $total = 0;
        foreach ($this->generator->getActiveContributors() as $contributor) {
            try {
                // 현재 기여자 진입 시점의 누적치(직전 기여자들까지)를 표시합니다.
                $this->progress->phase($contributor->getIdentifier(), $total);

                $total += $this->repository->replaceAllForContributor(
                    $contributor->getIdentifier(),
                    $this->generator->streamContributorEntries($contributor),
                );
            } catch (\Throwable $e) {
                Log::warning('[SEO] Sitemap 저장소 재적재 실패', [
                    'contributor' => $contributor->getIdentifier(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 사이트맵 저장소의 공개 URL 을 writer 항목 형태로 지연 스트리밍합니다.
     *
     * @return iterable<array{loc: string, lastmod: ?string, changefreq: ?string, priority: ?float}> writer 항목 순회자
     */
    private function streamStoreEntries(): iterable
    {
        // 꺼진 모듈·플러그인이 쌓아 둔 행은 내보내지 않는다 — 다시 켜면 행이 그대로 남아 있어 바로 돌아온다
        $inactive = array_flip($this->generator->inactiveExtensionIdentifiers());

        foreach ($this->repository->streamVisible() as $row) {
            if (isset($inactive[(string) $row->contributor])) {
                continue;
            }

            yield [
                'loc' => (string) $row->loc,
                'lastmod' => $row->lastmod?->toW3cString(),
                'changefreq' => $row->changefreq,
                'priority' => $row->priority !== null ? (float) $row->priority : null,
            ];
        }
    }

    /**
     * 설정값을 반영한 SitemapWriter 를 생성합니다.
     *
     * @return SitemapWriter 분할 기록기
     */
    private function makeWriter(): SitemapWriter
    {
        return new SitemapWriter(
            $this->storage,
            SitemapXmlRenderer::fromConfig(),
            (int) g7_core_settings('seo.sitemap_urls_per_file', SitemapWriter::HARD_URL_CAP),
            (bool) g7_core_settings('seo.sitemap_gzip', false),
        );
    }

    /**
     * settings 의 seo 카테고리에 sitemap_last_updated_at 을 기록합니다.
     *
     * 부팅 때 읽어 둔 같은 요청의 설정 값도 함께 맞춥니다 — 즉시 실행(sync) 큐에서는 생성이 관리자 요청 안에서 끝나고
     * 같은 요청이 getStatus() 로 마지막 생성 시각을 응답하므로, 파일만 고치면 직전 시각이 나간다(공개 #155).
     *
     * @param  string  $iso8601  ISO8601 형식 타임스탬프
     * @return void 반환값 없음
     */
    private function updateLastUpdatedAt(string $iso8601): void
    {
        try {
            $current = $this->configRepository->getCategory('seo');
            $current['sitemap_last_updated_at'] = $iso8601;
            $this->configRepository->saveCategory('seo', $current);
            Config::set('g7_settings.core.seo.sitemap_last_updated_at', $iso8601);
        } catch (\Throwable $e) {
            Log::warning('Sitemap last_updated_at 갱신 실패', ['error' => $e->getMessage()]);
        }
    }
}
