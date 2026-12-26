<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_5_0\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 이미 만든 사이트맵에 기획전 목록·타임세일 목록·쿠폰존 주소를 넣습니다.
 *
 * 사이트맵 자동 생성은 저장된 주소 목록을 다시 쓸 뿐이라 새 화면은 전체 재생성 전까지 실리지 않는다.
 * 상점 주소는 저장된 이웃 주소(쇼핑몰 메인 → 기획전 목록)에서 얻는다 — 운영자가 바꾼 상점 주소를 그대로 따른다.
 * 저장소가 비어 있으면 넣지 않는다 — 첫 생성이 전체를 만든다(일부만 있으면 전체 생성이 건너뛰어진다).
 *
 * idempotent: 같은 유형의 행이 있으면 넣지 않는다.
 * V-1 안전: Illuminate 파사드와 코어 설정 헬퍼만 쓰고 모듈 클래스를 참조하지 않는다.
 */
class AddSitemapScreens implements DataMigration
{
    private const TABLE = 'sitemap_urls';

    private const CONTRIBUTOR = 'sirsoft-ecommerce';

    /** 상점 주소를 얻을 이웃 화면: 리소스 유형 => 주소 끝 */
    private const NEIGHBORS = ['shop_index' => '/products', 'exhibitions' => '/exhibitions'];

    /** 넣을 화면: 리소스 유형 => [주소 끝, 우선순위, 따르는 검색봇 제공 설정] */
    private const SCREENS = [
        'exhibitions' => ['/exhibitions', 0.6, 'seo.seo_exhibition'],
        'time_sales' => ['/time-sales', 0.6, 'seo.seo_product_detail'],
        'coupon_zone' => ['/coupons', 0.5, 'seo.seo_shop_index'],
    ];

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'AddSitemapScreens';
    }

    /**
     * 사이트맵 저장소에 새 화면 주소를 넣습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $base = Schema::hasTable(self::TABLE) ? $this->shopBase() : null;
        if ($base === null) {
            $context->logger->info('[ecommerce:1.5.0] 저장된 사이트맵 주소 없음 — 새 화면 주소 건너뜀');

            return;
        }

        $added = 0;
        foreach (self::SCREENS as $type => [$suffix, $priority, $toggle]) {
            $loc = $base.$suffix;
            if (! (bool) g7_module_settings(self::CONTRIBUTOR, $toggle, true)
                || DB::table(self::TABLE)->where('contributor', self::CONTRIBUTOR)->where('resource_type', $type)->exists()) {
                continue;
            }

            DB::table(self::TABLE)->insert([
                'resource_type' => $type,
                'resource_id' => null,
                'loc' => $loc,
                'loc_hash' => hash('sha256', $loc),
                'changefreq' => 'daily',
                'priority' => $priority,
                'contributor' => self::CONTRIBUTOR,
                'is_visible' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }

        $context->logger->info("[ecommerce:1.5.0] 사이트맵 새 화면 주소 {$added}건 추가");
    }

    /**
     * 저장된 이웃 화면 주소에서 상점 주소를 얻습니다.
     *
     * @return string|null 상점 주소(끝 빗금 없음), 이웃 주소가 없으면 null
     */
    private function shopBase(): ?string
    {
        foreach (self::NEIGHBORS as $type => $suffix) {
            $loc = (string) DB::table(self::TABLE)->where('contributor', self::CONTRIBUTOR)->where('resource_type', $type)->value('loc');
            if (str_ends_with($loc, $suffix)) {
                return substr($loc, 0, -strlen($suffix));
            }
        }

        return null;
    }
}
