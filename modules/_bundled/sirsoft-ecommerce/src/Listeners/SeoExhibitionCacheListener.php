<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\HookListenerInterface;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 기획전 변경 시 SEO 캐시 무효화 리스너
 *
 * 기획전·기획전 분류가 바뀌면 기획전 목록·상세 화면의 봇 캐시와 사이트맵 캐시를 비운다. 조회수 증가는 비우지 않는다
 * (훅을 내지 않는다). 저장한 요청 안에서 커밋 뒤에 비운다(sync).
 */
class SeoExhibitionCacheListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array<string, mixed>> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        $hooks = [];
        foreach ([
            'sirsoft-ecommerce.exhibition.after_create',
            'sirsoft-ecommerce.exhibition.after_update',
            'sirsoft-ecommerce.exhibition.after_delete',
            'sirsoft-ecommerce.exhibition.after_bulk_update',
            'sirsoft-ecommerce.exhibition.after_bulk_delete',
            'sirsoft-ecommerce.exhibition_category.after_create',
            'sirsoft-ecommerce.exhibition_category.after_update',
            'sirsoft-ecommerce.exhibition_category.after_delete',
            'sirsoft-ecommerce.exhibition_category.after_reorder',
        ] as $hook) {
            $hooks[$hook] = ['method' => 'invalidate', 'priority' => 20, 'sync' => true];
        }

        return $hooks;
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function handle(...$args): void
    {
        $this->invalidate(...$args);
    }

    /**
     * 기획전 목록·상세 화면과 사이트맵 캐시를 비웁니다.
     *
     * @param  mixed  ...$args  훅 인자 (사용하지 않음)
     * @return void 반환값 없음
     */
    public function invalidate(...$args): void
    {
        DB::afterCommit(function () {
            try {
                $cache = app(SeoCacheManagerInterface::class);
                $cache->invalidateByLayout('shop/exhibitions');
                $cache->invalidateByLayout('shop/exhibition');
                app(CacheInterface::class)->forget('seo.sitemap');
            } catch (\Throwable $e) {
                Log::warning('[SEO] Exhibition cache invalidation failed', ['error' => $e->getMessage()]);
            }
        });
    }
}
