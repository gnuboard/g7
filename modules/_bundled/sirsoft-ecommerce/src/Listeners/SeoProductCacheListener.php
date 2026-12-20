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
use Modules\Sirsoft\Ecommerce\Enums\ProductDisplayStatus;
use Modules\Sirsoft\Ecommerce\Enums\ReviewStatus;
use Modules\Sirsoft\Ecommerce\Support\EcommerceScreenUrl;

/**
 * 상품 변경 시 SEO 캐시 무효화 리스너
 *
 * 상품의 생성, 수정, 삭제 시 관련 SEO 캐시를 자동으로 무효화합니다.
 * 상품 상세, 쇼핑몰 메인, 카테고리 목록, 검색, 홈 페이지 등의 캐시가 대상입니다.
 *
 * 무효화와 사이트맵 색인 한 건은 저장한 요청 안에서 한다(sync) — 큐로 가면 워커가 돌 때까지(워커가 없으면
 * TTL 까지) 봇이 옛 상품 정보를 받는다. 본문은 DB::afterCommit 으로 감싸 트랜잭션 안에서 발화하면 커밋 뒤에
 * 비운다. 상세 페이지를 미리 다시 그리는 무거운 일은 {@see SeoProductDetailRegenerateListener}(큐)가 맡는다.
 */
class SeoProductCacheListener implements HookListenerInterface
{
    /**
     * 구독할 훅 목록 반환
     *
     * @return array 훅 이름 → 메서드/우선순위 매핑
     */
    public static function getSubscribedHooks(): array
    {
        return [
            'sirsoft-ecommerce.product.after_create' => [
                'method' => 'onProductCreate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-ecommerce.product.after_update' => [
                'method' => 'onProductUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-ecommerce.product.after_delete' => [
                'method' => 'onProductDelete',
                'priority' => 20,
                'sync' => true,
            ],
            // 리뷰가 노출되거나 내려가면 상품 상세의 리뷰 목록·평점이 바뀐다(1.4.3)
            'sirsoft-ecommerce.review.after_status_change' => [
                'method' => 'onReviewStatusChange',
                'priority' => 20,
                'sync' => true,
            ],
            // 관리자 목록의 일괄 변경(판매중지·숨김 등)도 사용자 목록에서 상품을 넣고 뺀다 — 봇 화면에 옛 목록이 남지 않게(1.4.3)
            'sirsoft-ecommerce.product.after_bulk_update' => [
                'method' => 'onProductBulkUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            // 타임세일·기획전 할인이 시작·종료하면 봇 화면의 가격이 바뀐다 — (규칙, 상품 ID 목록)
            'sirsoft-ecommerce.time_sale.after_start' => ['method' => 'onSaleTransition', 'priority' => 20, 'sync' => true],
            'sirsoft-ecommerce.time_sale.after_end' => ['method' => 'onSaleTransition', 'priority' => 20, 'sync' => true],
            'sirsoft-ecommerce.exhibition_discount.after_start' => ['method' => 'onSaleTransition', 'priority' => 20, 'sync' => true],
            'sirsoft-ecommerce.exhibition_discount.after_end' => ['method' => 'onSaleTransition', 'priority' => 20, 'sync' => true],
        ];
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
     * 상품 생성 시 SEO 캐시를 무효화하고 사이트맵 색인을 갱신합니다 (상세 재생성은 큐 리스너).
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Product 모델)
     * @return void 반환값 없음
     */
    public function onProductCreate(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $this->invalidateRelatedCaches($args);
            $this->syncSitemapIndex($args, false);
        });
    }

    /**
     * 상품 수정 시 SEO 캐시를 무효화하고 사이트맵 색인을 갱신합니다 (상세 재생성은 큐 리스너).
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Product 모델)
     * @return void 반환값 없음
     */
    public function onProductUpdate(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $this->invalidateRelatedCaches($args);
            $this->syncSitemapIndex($args, false);
        });
    }

    /**
     * 상품 삭제 시 SEO 캐시를 무효화합니다.
     *
     * 삭제 시에는 재생성 없이 무효화만 수행합니다.
     *
     * @param  mixed  ...$args  훅 인자 (첫 번째: Product 모델)
     * @return void 반환값 없음
     */
    public function onProductDelete(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $this->invalidateRelatedCaches($args);
            $this->syncSitemapIndex($args, true);
        });
    }

    /**
     * 리뷰의 노출 여부가 바뀌면 그 상품의 상세·목록 SEO 캐시를 무효화합니다.
     *
     * 숨김 → 반려처럼 어느 쪽도 보이지 않는 전환은 화면이 그대로라 비우지 않는다.
     *
     * @param  mixed  ...$args  훅 인자 (리뷰, 이전 상태값, 새 상태값)
     * @return void 반환값 없음
     */
    public function onReviewStatusChange(...$args): void
    {
        $visible = ReviewStatus::VISIBLE->value;
        if (($args[1] ?? null) !== $visible && ($args[2] ?? null) !== $visible) {
            return;
        }

        DB::afterCommit(fn () => $this->invalidateRelatedCaches([$args[0]?->product]));
    }

    /**
     * 판매가 할인 시작·종료 때 대상 상품 상세와 목록의 SEO 캐시를 무효화합니다.
     *
     * @param  mixed  ...$args  (규칙 모델, 상품 ID 목록)
     * @return void 반환값 없음
     */
    public function onSaleTransition(...$args): void
    {
        $this->onProductBulkUpdate(array_values(array_map('intval', (array) ($args[1] ?? []))));
    }

    /**
     * 상품 일괄 변경 시 목록 화면과 대상 상품 상세의 SEO 캐시를 무효화합니다.
     *
     * 같은 훅이 두 모양으로 발화한다 — 단일 필드 일괄 변경은 `(ID 목록, 건수, 스냅샷)`, 통합 일괄 변경은
     * `(결과, 요청 데이터, 스냅샷)`. 대상 ID 는 첫 인자가 정수 목록이면 그것을, 아니면 요청 데이터의 `ids` 를 쓴다.
     * 사이트맵 색인은 상품 단건 이벤트가 맡으므로 여기서는 사이트맵 캐시만 비운다.
     *
     * @param  mixed  ...$args  훅 인자
     * @return void 반환값 없음
     */
    public function onProductBulkUpdate(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $first = $args[0] ?? null;
            $ids = is_array($first) && array_is_list($first)
                ? $first
                : (is_array($args[1] ?? null) ? (array) ($args[1]['ids'] ?? []) : []);
            $snapshots = is_array($args[2] ?? null) ? $args[2] : [];

            try {
                $cache = app(SeoCacheManagerInterface::class);

                foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
                    if ($id <= 0) {
                        continue;
                    }
                    $this->invalidateDetailScreen($cache, (string) $id);
                    $code = $this->productCodesToInvalidate((object) ['product_code' => ''], $snapshots[$id] ?? null);
                    foreach ($code as $productCode) {
                        $this->invalidateDetailScreen($cache, $productCode);
                    }
                }

                $this->invalidateListLayouts($cache);
                app(CacheInterface::class)->forget('seo.sitemap');

                Log::debug('[SEO] Product bulk cache invalidated', ['count' => count($ids)]);
            } catch (\Throwable $e) {
                Log::warning('[SEO] Product bulk cache invalidation failed', ['error' => $e->getMessage()]);
            }
        });
    }

    /**
     * 상품 상세 주소 하나의 봇 화면을 비웁니다 — 쿼리가 붙은 주소(`?locale=en`)까지.
     *
     * 봇 화면은 쿼리가 다른 주소마다 따로 저장된다. 정확한 주소만 비우면 고치거나 지운 상품의 옛 내용이 그 주소로 계속 나간다.
     *
     * @param  SeoCacheManagerInterface  $cache  SEO 캐시 관리자
     * @param  string  $key  상세 주소의 마지막 칸 (상품 번호 또는 상품 코드)
     * @return void 반환값 없음
     */
    private function invalidateDetailScreen(SeoCacheManagerInterface $cache, string $key): void
    {
        $cache->invalidateByUrl("*/products/{$key}");
        $cache->invalidateByUrl("*/products/{$key}?*");
    }

    /**
     * 상품이 실리는 목록 화면의 SEO 캐시를 비웁니다.
     *
     * 쇼핑몰 목록·분류·홈(신상품/인기상품)·검색·기획전(목록 카드의 대표 상품, 상세의 상품 묶음)·라벨 상품 목록이 대상이다.
     *
     * @param  SeoCacheManagerInterface  $cache  SEO 캐시 관리자
     * @return void 반환값 없음
     */
    private function invalidateListLayouts(SeoCacheManagerInterface $cache): void
    {
        $cache->invalidateByLayout('shop/index');
        $cache->invalidateByLayout('shop/category');
        $cache->invalidateByLayout('home');
        $cache->invalidateByLayout('search/index');
        $cache->invalidateByLayout('shop/exhibitions');
        $cache->invalidateByLayout('shop/exhibition');
        $cache->invalidateByLayout('shop/label');
    }

    /**
     * 상품 변경과 관련된 모든 SEO 캐시를 무효화합니다.
     *
     * @param  array  $args  훅 인자 배열
     * @return void 반환값 없음
     */
    private function invalidateRelatedCaches(array $args): void
    {
        $product = $args[0] ?? null;

        if (! $product) {
            return;
        }

        try {
            $cache = app(SeoCacheManagerInterface::class);

            // 상품 상세 페이지 캐시 무효화 — 상세 라우트는 번호와 상품 코드를 모두 받는다(Product::resolveRouteBinding).
            // 화면 주소·사이트맵은 상품 코드 주소를, 이전에 공유·색인된 링크는 번호 주소를 쓰므로 두 주소를 함께 비운다.
            $this->invalidateDetailScreen($cache, (string) $product->id);
            foreach ($this->productCodesToInvalidate($product, $args[1] ?? null) as $productCode) {
                $this->invalidateDetailScreen($cache, $productCode);
            }

            // 쇼핑몰 목록·분류·홈(신상품/인기상품)·검색·기획전 화면 캐시 무효화
            $this->invalidateListLayouts($cache);

            // Sitemap 캐시 무효화
            app(CacheInterface::class)->forget('seo.sitemap');

            Log::debug('[SEO] Product cache invalidated', [
                'product_id' => $product->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[SEO] Product cache invalidation failed', [
                'error' => $e->getMessage(),
                'product_id' => $product->id ?? null,
            ]);
        }
    }

    /**
     * 캐시를 비울 상품 코드 주소 목록을 만듭니다 (현재 코드 + 수정으로 바뀐 옛 코드).
     *
     * 수정 훅은 수정 전 스냅샷(`ProductService::update` 의 `$product->toArray()`)을 두 번째 인자로 넘긴다.
     * 상품 코드를 바꾼 저장이면 이미 공유·색인된 옛 코드 주소의 화면도 옛 내용으로 남지 않게 함께 비운다.
     * 생성·삭제 훅은 두 번째 인자가 없어 현재 코드만 돌려준다.
     *
     * @param  object  $product  변경된 상품
     * @param  mixed  $before  수정 전 스냅샷 (배열 또는 객체, 없으면 null)
     * @return array<int, string> 상품 코드 목록 (중복 없음)
     */
    private function productCodesToInvalidate(object $product, mixed $before): array
    {
        $previous = is_array($before) ? ($before['product_code'] ?? null) : (is_object($before) ? ($before->product_code ?? null) : null);

        $codes = array_filter(
            [(string) ($product->product_code ?? ''), (string) ($previous ?? '')],
            fn (string $code) => $code !== '',
        );

        return array_values(array_unique($codes));
    }

    /**
     * 상품의 사이트맵 색인을 증분 갱신합니다.
     *
     * 전시(display_status=VISIBLE)이며 'SEO 제공 페이지(상품 상세)' 토글이 켜져 있으면 색인(upsert),
     * 비공개/토글 OFF/삭제이면 색인 해제(remove)한 뒤, 사이트맵 재생성 잡을 디바운스 디스패치합니다.
     * 색인 규칙은 EcommerceSitemapContributor 의 상품 URL 규칙과 일치해야 합니다.
     *
     * @param  array  $args  훅 인자 배열 (첫 번째: Product 모델)
     * @param  bool  $deleted  삭제 이벤트 여부
     * @return void 반환값 없음
     */
    private function syncSitemapIndex(array $args, bool $deleted): void
    {
        $product = $args[0] ?? null;

        if (! $product || ! isset($product->id)) {
            return;
        }

        try {
            $indexer = app(SitemapIndexer::class);

            $visible = ! $deleted
                && ($product->display_status ?? null) === ProductDisplayStatus::VISIBLE
                && (bool) g7_module_settings('sirsoft-ecommerce', 'seo.seo_product_detail', true);

            if ($visible) {
                $indexer->indexResource('product', $product->id, 'sirsoft-ecommerce', [[
                    'url' => EcommerceScreenUrl::product((string) $product->product_code),
                    'lastmod' => $product->updated_at?->toW3cString(),
                    'changefreq' => SitemapChangeFreq::Weekly->value,
                    'priority' => 0.8,
                ]]);
            } else {
                $indexer->deindexResource('product', $product->id);
            }

            // 파일 재작성은 잡에 위임 (ShouldBeUnique 로 디바운스). auto 모드 → 저장소 기반 증분.
            GenerateSitemapJob::dispatch();
        } catch (\Throwable $e) {
            Log::warning('[SEO] Product sitemap index sync failed', [
                'error' => $e->getMessage(),
                'product_id' => $product->id ?? null,
            ]);
        }
    }
}
