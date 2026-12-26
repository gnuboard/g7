<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\Contracts\Extension\CacheInterface;
use App\Contracts\Extension\HookListenerInterface;
use App\Enums\SitemapGenerationMode;
use App\Jobs\GenerateSitemapJob;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 이커머스 모듈 SEO 설정 변경 시 관련 SEO 캐시 무효화 리스너
 *
 * 이커머스 모듈 환경설정에서 SEO 관련 키(meta 템플릿, 토글)가 변경되면
 * 영향받는 레이아웃의 캐시만 선별적으로 무효화합니다.
 *
 * 비우기는 저장한 요청 안에서 한다(sync) — 큐로 가면 워커가 돌 때까지(워커가 없으면 TTL 까지) 봇이 옛 화면을
 * 받는다. 본문은 DB::afterCommit 으로 감싸 트랜잭션 안에서 발화하면 커밋 뒤에 비운다 — 커밋 전에 비우면
 * 다른 요청이 옛 데이터로 다시 채울 틈이 생긴다. 트랜잭션 밖이면 즉시 비운다.
 */
class SeoSettingsCacheListener implements HookListenerInterface
{
    /**
     * SEO 관련 설정 키 → 무효화 대상 레이아웃 매핑
     */
    private const SEO_KEY_LAYOUT_MAP = [
        'meta_product_title' => ['shop/show'],
        'meta_product_description' => ['shop/show'],
        'meta_product_keywords' => ['shop/show'],
        'meta_category_title' => ['shop/category', 'shop/index'],
        'meta_category_description' => ['shop/category', 'shop/index'],
        'meta_category_keywords' => ['shop/category', 'shop/index'],
        'meta_search_title' => ['search/index'],
        'meta_search_description' => ['search/index'],
        'meta_search_keywords' => ['search/index'],
        'seo_product_detail' => ['shop/show', 'shop/time_sales'],
        'seo_shop_index' => ['shop/index', 'shop/coupons'],
        'seo_category' => ['shop/category', 'shop/index'],
        'seo_search_result' => ['search/index'],
        // 기획전
        'meta_exhibition_title' => ['shop/exhibition'],
        'meta_exhibition_description' => ['shop/exhibition'],
        'seo_exhibition' => ['shop/exhibition', 'shop/exhibitions'],
        // 라벨별 상품 목록
        'meta_label_title' => ['shop/label'],
        'meta_label_description' => ['shop/label'],
        'seo_label' => ['shop/label'],
    ];

    /**
     * sitemap에 영향을 주는 토글 키
     */
    private const SITEMAP_TOGGLE_KEYS = [
        'seo_product_detail',
        'seo_shop_index',
        'seo_category',
        'seo_search_result',
        'seo_exhibition',
        'seo_label',
    ];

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
        if (($args[0] ?? null) === 'sirsoft-ecommerce') {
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
            $values[$key] = (bool) g7_module_settings('sirsoft-ecommerce', 'seo.'.$key, true);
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
     * 모듈 설정 저장 시 이커머스 SEO 관련 캐시를 무효화합니다.
     *
     * 이커머스 모듈이 아니면 무시합니다.
     * SEO 관련 키가 변경된 경우에만 해당 레이아웃 캐시를 선별 무효화합니다.
     *
     * @param  mixed  ...$args  훅 인자 ($identifier, $mergedSettings, $result)
     * @return void 반환값 없음
     */
    public function onModuleSettingsSave(...$args): void
    {
        DB::afterCommit(function () use ($args) {
            $identifier = $args[0] ?? null;
            $mergedSettings = $args[1] ?? [];

            // 이커머스 모듈이 아니면 무시
            if ($identifier !== 'sirsoft-ecommerce') {
                return;
            }

            try {
                $cache = app(SeoCacheManagerInterface::class);
                $invalidatedLayouts = [];
                $sitemapAffected = false;

                // SEO 관련 키가 존재하는지 확인 후 해당 레이아웃 무효화
                foreach (self::SEO_KEY_LAYOUT_MAP as $key => $layouts) {
                    if ($this->hasNestedKey($mergedSettings, $key)) {
                        foreach ($layouts as $layout) {
                            if (! in_array($layout, $invalidatedLayouts, true)) {
                                $cache->invalidateByLayout($layout);
                                $invalidatedLayouts[] = $layout;
                            }
                        }

                        // 토글 키인 경우 sitemap도 무효화
                        if (in_array($key, self::SITEMAP_TOGGLE_KEYS, true)) {
                            $sitemapAffected = true;
                        }
                    }
                }

                // SEO 관련 변경이 있었으면 sitemap 캐시 삭제
                if (! empty($invalidatedLayouts) || $sitemapAffected) {
                    app(CacheInterface::class)->forget('seo.sitemap');
                }

                $this->rebuildSitemapWhenTogglesChanged();

                if (! empty($invalidatedLayouts)) {
                    Log::info('[SEO] Ecommerce SEO settings changed — selective cache cleared', [
                        'layouts' => $invalidatedLayouts,
                        'sitemap_affected' => $sitemapAffected,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('[SEO] Ecommerce SEO settings cache invalidation failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * 설정 배열에서 SEO 관련 키가 존재하는지 확인합니다.
     *
     * seo.{key} 경로 또는 플랫 {key}로 탐색합니다.
     *
     * @param  array  $settings  병합된 설정 배열
     * @param  string  $key  검색할 키
     * @return bool 키 존재 여부
     */
    private function hasNestedKey(array $settings, string $key): bool
    {
        // seo 그룹 하위에서 탐색
        if (isset($settings['seo'][$key])) {
            return true;
        }

        // 플랫 구조에서 탐색
        if (array_key_exists($key, $settings)) {
            return true;
        }

        return false;
    }
}
