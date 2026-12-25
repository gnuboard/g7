<?php

namespace Modules\Sirsoft\Board\Listeners;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\HookListenerInterface;
use App\Enums\SitemapGenerationMode;
use App\Jobs\GenerateSitemapJob;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 게시판 모듈 설정 변경 시 관련 SEO 캐시 무효화 리스너
 *
 * 게시판 모듈 환경설정이 변경되면 게시판 관련 SEO 캐시를 무효화합니다.
 * 게시판 목록, 게시글 상세, 게시판 인덱스 등의 캐시가 대상입니다.
 *
 * 비우기는 저장한 요청 안에서 한다(sync) — 큐로 가면 워커가 돌 때까지(워커가 없으면 TTL 까지) 봇이 옛 화면을
 * 받는다. 본문은 DB::afterCommit 으로 감싸 트랜잭션 안에서 발화하면 커밋 뒤에 비운다 — 커밋 전에 비우면
 * 다른 요청이 옛 데이터로 다시 채울 틈이 생긴다. 트랜잭션 밖이면 즉시 비운다.
 */
class SeoBoardSettingsCacheListener implements HookListenerInterface
{
    /** 사이트맵에 영향을 주는 검색엔진 제공 스위치 */
    private const SITEMAP_TOGGLE_KEYS = ['seo_boards', 'seo_board', 'seo_post_detail'];

    /** @var array<string, bool>|null 저장 전 스위치 값 — 같은 요청의 저장 뒤 훅이 견주고 비운다 */
    private static ?array $togglesBefore = null;

    /**
     * 구독할 훅 목록 반환
     *
     * @return array 훅 이름 → 메서드/우선순위 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'core.module_settings.before_save' => [
                'method' => 'rememberSitemapToggles',
                'priority' => 20,
                'sync' => true,
            ],
            'core.module_settings.after_save' => [
                'method' => 'onModuleSettingsSave',
                'priority' => 20,
                'sync' => true,
            ],
            // 환경설정 기본값 일괄 적용도 게시판 화면 출력을 바꾸므로 같은 무효화가 필요하다.
            // payload 가 ($fields, $updatedCount) 라 식별자 인자가 없어 전용 핸들러로 받는다.
            'sirsoft-board.settings.after_bulk_apply' => [
                'method' => 'onBulkApply',
                'priority' => 20,
                'sync' => true,
            ],
        ];
    }

    /**
     * 저장 전 검색엔진 제공 스위치 값을 기억합니다.
     *
     * @param  mixed  ...$args  훅 인자 ($identifier, $settings)
     * @return void 반환값 없음
     */
    public function rememberSitemapToggles(...$args): void
    {
        if (($args[0] ?? null) === 'sirsoft-board') {
            self::$togglesBefore = $this->sitemapToggles();
        }
    }

    /**
     * 스위치가 바뀌었으면 사이트맵을 전체 다시 만듭니다.
     *
     * 자동 생성은 저장된 주소 목록만 다시 쓰므로, 끈 종류의 주소가 계속 남고 켠 종류는 실리지 않는다.
     *
     * @return void 반환값 없음
     */
    private function rebuildSitemapWhenTogglesChanged(): void
    {
        $before = self::$togglesBefore;
        self::$togglesBefore = null;

        if ($before !== null && $before !== $this->sitemapToggles()) {
            GenerateSitemapJob::dispatch(SitemapGenerationMode::Full);
        }
    }

    /**
     * 사이트맵에 영향을 주는 스위치의 지금 값을 반환합니다.
     *
     * @return array<string, bool> 스위치 이름 => 켜짐 여부
     */
    private function sitemapToggles(): array
    {
        $values = [];
        foreach (self::SITEMAP_TOGGLE_KEYS as $key) {
            $values[$key] = (bool) g7_module_settings('sirsoft-board', 'seo.'.$key, true);
        }

        return $values;
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    /**
     * 모듈 설정 저장 시 게시판 SEO 관련 캐시를 무효화합니다.
     *
     * 게시판 모듈이 아니면 무시합니다.
     *
     * @param  mixed  ...$args  훅 인자 ($identifier, $mergedSettings, $result)
     * @return void 반환값 없음
     */
    public function onModuleSettingsSave(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $identifier = $args[0] ?? null;

            // 게시판 모듈이 아니면 무시
            if ($identifier !== 'sirsoft-board') {
                return;
            }

            $this->invalidateBoardSeoCache();
            $this->rebuildSitemapWhenTogglesChanged();
        });
    }

    /**
     * 환경설정 기본값 일괄 적용 후 게시판 SEO 캐시를 무효화합니다.
     *
     * 이 훅의 payload 는 ($fields, $updatedCount) 로 모듈 식별자를 담지 않는다 —
     * 게시판 모듈이 발행하는 훅이므로 식별자 가드 자체가 불필요하다.
     *
     * @param  mixed  ...$args  훅 인자 ($fields, $updatedCount)
     * @return void 반환값 없음
     */
    public function onBulkApply(...$args): void
    {
        DB::afterCommit(function () {
            $this->invalidateBoardSeoCache();
        });
    }

    /**
     * 게시판 관련 SEO 레이아웃 캐시와 sitemap 캐시를 무효화합니다.
     *
     * @return void 반환값 없음
     */
    private function invalidateBoardSeoCache(): void
    {
        try {
            $cache = app(SeoCacheManagerInterface::class);

            // 게시판 관련 레이아웃 캐시 무효화
            $cache->invalidateByLayout('board/index');
            $cache->invalidateByLayout('board/show');
            $cache->invalidateByLayout('board/boards');
            // 그룹 메인은 게시판 모음 스위치를, 새글·인기글은 게시판 모음의 제목·설명 틀을 쓴다
            $cache->invalidateByLayout('board/group');
            $cache->invalidateByLayout('board/new');
            $cache->invalidateByLayout('board/popular');

            // Sitemap 캐시 무효화
            app(CacheInterface::class)->forget('seo.sitemap');

            Log::info('[SEO] Board module settings changed — board cache cleared');
        } catch (\Throwable $e) {
            Log::warning('[SEO] Board settings cache invalidation failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
