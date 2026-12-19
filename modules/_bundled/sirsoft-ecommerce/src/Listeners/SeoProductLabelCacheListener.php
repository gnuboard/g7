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
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;

/**
 * 상품 라벨 변경 시 SEO 캐시 무효화 리스너
 *
 * 라벨의 이름·색·사용 여부·순서가 바뀌거나 상품에 라벨을 일괄로 붙이고 떼면, 라벨 뱃지가 실리는 목록·상세 화면과
 * 라벨 상품 목록 화면의 봇 캐시, 사이트맵 캐시를 비운다. 저장한 요청 안에서 커밋 뒤에 비운다(sync).
 * 라벨 하나가 생기거나 바뀌거나 지워지면 분류와 같이 사이트맵 색인도 그 자리에서 맞춘다 — 전체 재생성까지
 * 끈 라벨이나 바꾼 주소 이름이 사이트맵에 남지 않게 한다.
 */
class SeoProductLabelCacheListener implements HookListenerInterface
{
    /** 라벨 뱃지 또는 라벨 상품이 실리는 화면 */
    private const LAYOUTS = [
        'shop/index',
        'shop/category',
        'shop/label',
        'shop/show',
        'home',
        'search/index',
        'shop/exhibitions',
        'shop/exhibition',
    ];

    /**
     * 구독할 훅 목록 반환
     *
     * @return array<string, array<string, mixed>> 훅 매핑
     */
    public static function getSubscribedHooks(): array
    {
        $hooks = [];
        foreach ([
            'sirsoft-ecommerce.label.after_create' => 'onLabelChange',
            'sirsoft-ecommerce.label.after_update' => 'onLabelChange',
            'sirsoft-ecommerce.label.after_toggle_status' => 'onLabelChange',
            'sirsoft-ecommerce.label.after_delete' => 'onLabelDelete',
            'sirsoft-ecommerce.label.after_reorder' => 'invalidate',
            'sirsoft-ecommerce.product.after_bulk_label_update' => 'invalidate',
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
     * 라벨이 보이는 화면과 사이트맵 캐시를 비웁니다.
     *
     * @param  mixed  ...$args  훅 인자 (사용하지 않음)
     * @return void 반환값 없음
     */
    public function invalidate(...$args): void
    {
        DB::afterCommit(function () {
            try {
                $cache = app(SeoCacheManagerInterface::class);
                foreach (self::LAYOUTS as $layout) {
                    $cache->invalidateByLayout($layout);
                }
                app(CacheInterface::class)->forget('seo.sitemap');
            } catch (\Throwable $e) {
                Log::warning('[SEO] Product label cache invalidation failed', ['error' => $e->getMessage()]);
            }
        });
    }

    /**
     * 라벨이 생기거나 바뀌면 화면 캐시를 비우고 사이트맵 색인을 맞춥니다.
     *
     * 색인 규칙은 EcommerceSitemapContributor 의 라벨 주소 규칙과 같아야 한다 — 켜진 라벨이고 「라벨 상품 목록」
     * 토글이 켜져 있으면 올리고, 아니면 내린다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: ProductLabel 모델)
     * @return void 반환값 없음
     */
    public function onLabelChange(...$args): void
    {
        $this->invalidate(...$args);

        $label = $args[0] ?? null;
        if (! is_object($label) || ! isset($label->id, $label->slug)) {
            return;
        }

        DB::afterCommit(function () use ($label) {
            try {
                $indexer = app(SitemapIndexer::class);

                if ((bool) ($label->is_active ?? false) && (bool) g7_module_settings('sirsoft-ecommerce', 'seo.seo_label', true)) {
                    $indexer->indexResource('product_label', $label->id, 'sirsoft-ecommerce', [[
                        'url' => EcommerceScreenUrl::label((string) $label->slug),
                        'lastmod' => $label->updated_at?->toW3cString(),
                        'changefreq' => SitemapChangeFreq::Weekly->value,
                        'priority' => 0.6,
                    ]]);
                } else {
                    $indexer->deindexResource('product_label', $label->id);
                }

                GenerateSitemapJob::dispatch();
            } catch (\Throwable $e) {
                Log::warning('[SEO] Product label sitemap index sync failed', ['error' => $e->getMessage(), 'label_id' => $label->id]);
            }
        });
    }

    /**
     * 라벨이 지워지면 화면 캐시를 비우고 사이트맵 색인에서 내립니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: 라벨 ID)
     * @return void 반환값 없음
     */
    public function onLabelDelete(...$args): void
    {
        $this->invalidate(...$args);

        $labelId = is_object($args[0] ?? null) ? $args[0]->id : ($args[0] ?? null);
        if ($labelId === null) {
            return;
        }

        DB::afterCommit(function () use ($labelId) {
            try {
                app(SitemapIndexer::class)->deindexResource('product_label', $labelId);
                GenerateSitemapJob::dispatch();
            } catch (\Throwable $e) {
                Log::warning('[SEO] Product label sitemap index removal failed', ['error' => $e->getMessage()]);
            }
        });
    }
}
