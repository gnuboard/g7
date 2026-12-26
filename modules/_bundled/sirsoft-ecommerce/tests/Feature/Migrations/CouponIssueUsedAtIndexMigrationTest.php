<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Migrations;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 쿠폰 발급 내역 사용일시 색인 마이그레이션 왕복(up → down → up) 테스트.
 *
 * 구조를 바꾸는 문장은 트랜잭션을 끝내므로 데이터를 만들지 않고, 끝날 때 색인을 되살려 둔다.
 */
class CouponIssueUsedAtIndexMigrationTest extends ModuleTestCase
{
    private const TABLE = 'ecommerce_promotion_coupon_issues';

    private const FILE = '2026_12_22_000002_add_used_at_index_to_ecommerce_promotion_coupon_issues_table.php';

    /**
     * 색인을 내렸다 올려도 같은 상태이고, 다시 실행해도 오류가 없다.
     *
     * @scenario card=coupon_status, viewer=with_permission
     *
     * @effects coupon_used_at_index_migration_round_trip
     *
     * @return void 반환값 없음
     */
    public function test_used_at_index_round_trip(): void
    {
        $migration = require dirname(__DIR__, 3).'/database/migrations/'.self::FILE;
        try {
            $this->assertTrue(Schema::hasIndex(self::TABLE, 'idx_used_at'));
            $migration->down();
            $migration->down();
            $this->assertFalse(Schema::hasIndex(self::TABLE, 'idx_used_at'));
        } finally {
            $migration->up();
        }
        $migration->up();
        $this->assertTrue(Schema::hasIndex(self::TABLE, 'idx_used_at'));
    }
}
