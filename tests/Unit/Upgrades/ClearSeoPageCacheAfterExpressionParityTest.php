<?php

namespace Tests\Unit\Upgrades;

require_once __DIR__.'/../../../upgrades/data/7.2.3/migrations/01_ClearSeoPageCacheAfterExpressionParity.php';

use App\Extension\Cache\CoreCacheDriver;
use App\Extension\UpgradeContext;
use App\Upgrades\Data\V7_2_3\Migrations\ClearSeoPageCacheAfterExpressionParity;
use Tests\TestCase;

/**
 * 7.2.3 업그레이드 스텝 — 봇 페이지 캐시 1회 무효화
 *
 * 7.2.3 봇 렌더러는 레이아웃 식을 브라우저와 같은 결과로 계산한다(공개 #168). 7.2.2 렌더러가 빈 값·빠진 묶음·비워진
 * 본문으로 저장한 결과물이 캐시 수명 동안 서빙되지 않도록 업그레이드 때 한 번 비운다.
 */
class ClearSeoPageCacheAfterExpressionParityTest extends TestCase
{
    private ClearSeoPageCacheAfterExpressionParity $migration;

    private CoreCacheDriver $cache;

    /**
     * 테스트 초기화 - 배열 캐시 스토어와 마이그레이션을 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cache.default', 'array');
        $this->cache = new CoreCacheDriver('array');
        $this->cache->flush();
        $this->migration = new ClearSeoPageCacheAfterExpressionParity;
    }

    /**
     * 업그레이드 컨텍스트를 만듭니다.
     *
     * @return UpgradeContext 7.2.2 → 7.2.3 컨텍스트
     */
    private function context(): UpgradeContext
    {
        return new UpgradeContext('7.2.2', '7.2.3', '7.2.3');
    }

    /**
     * 인덱스에 등록된 캐시 항목과 인덱스 자체가 모두 삭제됩니다.
     *
     * @effects stale_page_cache_is_cleared_on_upgrade, cache_index_is_cleared_on_upgrade
     *
     * @return void 반환값 없음
     */
    public function test_clears_indexed_page_cache_entries_and_index(): void
    {
        $this->cache->put('seo.page.abc', '<footer><p>$t:footer.about</p></footer>', 3600);
        $this->cache->put('seo.cached_urls', [['key' => 'seo.page.abc', 'url' => '/']], 3600);

        $this->migration->run($this->context());

        $this->assertNull($this->cache->get('seo.page.abc'));
        $this->assertNull($this->cache->get('seo.cached_urls'));
    }

    /**
     * 인덱스가 없거나 다시 돌려도 부작용이 없습니다(멱등).
     *
     * @effects invalidation_is_idempotent, unrelated_cache_namespaces_are_preserved
     *
     * @return void 반환값 없음
     */
    public function test_no_index_and_rerun_are_noop(): void
    {
        $this->cache->put('unrelated.key', 'keep', 3600);

        $this->migration->run($this->context());
        $this->migration->run($this->context());

        $this->assertSame('keep', $this->cache->get('unrelated.key'));
    }

    /**
     * 인덱스가 다른 네임스페이스 키를 가리켜도 그 키는 지우지 않습니다.
     *
     * @effects unrelated_cache_namespaces_are_preserved, stale_page_cache_is_cleared_on_upgrade
     *
     * @return void 반환값 없음
     */
    public function test_index_entries_outside_page_cache_namespace_are_not_forgotten(): void
    {
        $this->cache->put('extension.middleware_index', ['a'], 3600);
        $this->cache->put('seo.page.abc', '<html></html>', 3600);
        $this->cache->put('seo.cached_urls', [
            ['key' => 'seo.page.abc', 'url' => '/'],
            ['key' => 'extension.middleware_index', 'url' => '/'],
            'not-an-array',
        ], 3600);

        $this->migration->run($this->context());

        $this->assertSame(['a'], $this->cache->get('extension.middleware_index'));
        $this->assertNull($this->cache->get('seo.page.abc'));
    }
}
