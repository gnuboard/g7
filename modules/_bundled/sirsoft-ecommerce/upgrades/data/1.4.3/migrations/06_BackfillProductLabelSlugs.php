<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftEcommerce\V1_4_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 주소 이름이 없는 기존 상품 라벨에 `label-번호` 를 채웁니다 (1.4.3 — 라벨별 상품 목록 화면).
 *
 * idempotent: 주소 이름이 비어 있는 라벨만 채우므로 여러 번 실행해도 결과가 같고, 운영자가 정한 값은 바꾸지 않는다.
 * V-1 안전: DB 파사드만 쓴다 — 모듈 클래스를 참조하지 않는다(표·칸 이름은 1.4.3 시점 동결본).
 */
class BackfillProductLabelSlugs implements DataMigration
{
    /** 라벨 표 (1.4.3 동결본) */
    private const TABLE = 'ecommerce_product_labels';

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'BackfillProductLabelSlugs';
    }

    /**
     * 빈 주소 이름을 채웁니다. 같은 값을 운영자가 이미 다른 라벨에 썼으면 뒤에 번호를 붙여 피합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'slug')) {
            $context->logger->warning('[ecommerce:1.4.3] 상품 라벨 표 또는 주소 이름 칸이 없어 채우기를 건너뜀');

            return;
        }

        $filled = 0;
        $ids = DB::table(self::TABLE)
            ->where(fn ($query) => $query->whereNull('slug')->orWhere('slug', ''))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $slug = 'label-'.$id;
            for ($n = 2; DB::table(self::TABLE)->where('slug', $slug)->exists(); $n++) {
                $slug = 'label-'.$id.'-'.$n;
            }
            $filled += DB::table(self::TABLE)->where('id', $id)->update(['slug' => $slug]);
        }

        $context->logger->info("[ecommerce:1.4.3] 상품 라벨 {$filled}개의 주소 이름을 채움");
    }
}
