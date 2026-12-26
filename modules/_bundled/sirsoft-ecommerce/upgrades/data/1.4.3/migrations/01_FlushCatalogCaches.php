<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Contracts\Extension\CacheInterface;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 관련상품 목록 캐시와 공개 분류 트리 캐시를 비웁니다 (1.4.3 — 사용자 목록에서 판매중지 제외, 관련상품 직접 지정).
 *
 * idempotent: 캐시를 비우는 일이라 여러 번 실행해도 결과가 같다. 분류 표가 없으면 루트 트리 키만 지운다.
 * V-1 안전: 코어 캐시 계약과 DB 파사드만 쓴다 — 모듈 클래스를 참조하지 않는다(키·태그는 1.4.3 시점 동결본).
 */
class FlushCatalogCaches implements DataMigration
{
    /** 관련상품 ID 목록 캐시 태그 (1.4.3 동결본) */
    private const RELATED_CACHE_TAG = 'sirsoft-ecommerce.related_products';

    /** 분류 트리 캐시 키 형식 (1.4.3 동결본 — 부모·활성 여부·상품 수 기준 접미사) */
    private const TREE_KEY = 'sirsoft-ecommerce.category.tree.%s.%s%s';

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'FlushCatalogCaches';
    }

    /**
     * 관련상품 캐시 태그와 분류 트리 캐시 키(옛 `.visible`·새 `.listable`·전체)를 비웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $cache = app(CacheInterface::class);

        $cache->flushTags([self::RELATED_CACHE_TAG]);

        $parents = ['root'];
        if (Schema::hasTable('ecommerce_categories')) {
            foreach (DB::table('ecommerce_categories')->pluck('id') as $id) {
                $parents[] = (string) $id;
            }
        }

        $forgotten = 0;
        foreach ($parents as $parent) {
            foreach (['active', 'all'] as $scope) {
                foreach (['', '.visible', '.listable'] as $suffix) {
                    $cache->forget(sprintf(self::TREE_KEY, $parent, $scope, $suffix));
                    $forgotten++;
                }
            }
        }

        $context->logger->info("[ecommerce:1.4.3] 관련상품 캐시 태그와 분류 트리 캐시 키 {$forgotten}개를 비움");
    }
}
