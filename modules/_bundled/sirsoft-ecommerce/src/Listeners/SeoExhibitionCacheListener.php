<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\HookListenerInterface;
use App\Enums\SitemapChangeFreq;
use App\Jobs\GenerateSitemapJob;
use App\Seo\Contracts\SeoCacheManagerInterface;
use App\Seo\SitemapIndexer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ExhibitionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;

/**
 * 기획전 변경 시 SEO 캐시 무효화 리스너
 *
 * 기획전·기획전 분류가 바뀌면 기획전 목록·상세 화면의 봇 캐시와 사이트맵 캐시를 비운다. 조회수 증가는 비우지 않는다
 * (훅을 내지 않는다). 저장한 요청 안에서 커밋 뒤에 비운다(sync).
 * 기획전이 생기거나 바뀌거나 지워지면 라벨과 같이 사이트맵 색인도 그 자리에서 맞춘다 — 사이트맵 자동 생성은 저장된 주소
 * 목록만 다시 쓰므로, 여기서 넣지 않으면 관리자가 전체를 다시 만들 때까지 새 기획전이 실리지 않는다.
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
            'sirsoft-ecommerce.exhibition.after_create' => 'onExhibitionChange',
            'sirsoft-ecommerce.exhibition.after_update' => 'onExhibitionChange',
            'sirsoft-ecommerce.exhibition.after_delete' => 'onExhibitionChange',
            'sirsoft-ecommerce.exhibition.after_bulk_update' => 'onExhibitionChange',
            'sirsoft-ecommerce.exhibition.after_bulk_delete' => 'onExhibitionChange',
            'sirsoft-ecommerce.exhibition_category.after_create' => 'invalidate',
            'sirsoft-ecommerce.exhibition_category.after_update' => 'invalidate',
            'sirsoft-ecommerce.exhibition_category.after_delete' => 'invalidate',
            'sirsoft-ecommerce.exhibition_category.after_reorder' => 'invalidate',
        ] as $hook => $method) {
            $hooks[$hook] = ['method' => $method, 'priority' => 20, 'sync' => true];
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

    /**
     * 기획전이 생기거나 바뀌거나 지워지면 화면 캐시를 비우고 사이트맵 색인을 맞춥니다.
     *
     * 색인 규칙은 EcommerceSitemapContributor 의 기획전 주소 규칙과 같아야 한다 — 지금 사용자에게 보이는 기획전이고
     * 「기획전」 제공이 켜져 있으면 올리고, 아니면(지워진 것 포함) 내린다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 기획전 모델 · 기획전 ID · 기획전 ID 목록)
     * @return void 반환값 없음
     */
    public function onExhibitionChange(...$args): void
    {
        $this->invalidate(...$args);

        $target = $args[0] ?? null;
        $ids = array_values(array_filter(array_map('intval', is_object($target) ? [$target->id ?? 0] : (array) $target)));
        if ($ids === []) {
            return;
        }

        DB::afterCommit(function () use ($ids) {
            try {
                $entries = array_fill_keys($ids, []);
                if ((bool) g7_module_settings('sirsoft-ecommerce', 'seo.seo_exhibition', true)) {
                    foreach (app(ExhibitionRepositoryInterface::class)->findByIds($ids) as $exhibition) {
                        if ($exhibition->isPubliclyVisible()) {
                            $entries[(int) $exhibition->id] = [[
                                'url' => EcommerceScreenUrl::exhibition((string) $exhibition->slug),
                                'lastmod' => $exhibition->updated_at?->toW3cString(),
                                'changefreq' => SitemapChangeFreq::Weekly->value,
                                'priority' => 0.6,
                            ]];
                        }
                    }
                }

                // 항목이 빈 기획전은 기존 색인이 지워진다
                app(SitemapIndexer::class)->indexResources('exhibition', 'sirsoft-ecommerce', $entries);
                GenerateSitemapJob::dispatch();
            } catch (\Throwable $e) {
                Log::warning('[SEO] Exhibition sitemap index sync failed', ['error' => $e->getMessage(), 'exhibition_ids' => $ids]);
            }
        });
    }
}
