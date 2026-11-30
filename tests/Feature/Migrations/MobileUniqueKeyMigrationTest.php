<?php

namespace Tests\Feature\Migrations;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 휴대폰 중복 키 마이그레이션(7.2.2)의 왕복과 NULL 다중 허용을 고정합니다.
 *
 * DDL 은 트랜잭션으로 되돌릴 수 없어 테스트 격리 트레이트를 쓰지 않는다 — 어떤 경우에도 up() 으로 끝나게 하고,
 * 만든 행은 직접 지운다.
 */
class MobileUniqueKeyMigrationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_27_000001_add_mobile_unique_key_to_users_table.php';

    /**
     * 내려갔다 다시 올라가도 컬럼·인덱스가 그대로이고, 저장소 조회가 동작하며, NULL 은 여러 행이 가질 수 있습니다.
     *
     * @return void 반환값 없음
     *
     * @effects mobile_unique_key_migration_round_trip
     */
    public function test_round_trip_keeps_column_index_and_repository_queries(): void
    {
        $migration = require base_path(self::MIGRATION);
        $ids = [];

        try {
            $migration->down();
            $this->assertFalse(Schema::hasColumn('users', 'mobile_unique_key'));

            $migration->up();
            $migration->up(); // 멱등
            $this->assertTrue(Schema::hasColumn('users', 'mobile_unique_key'));
            $this->assertContains('uq_users_mobile_unique_key', array_column(Schema::getIndexes('users'), 'name'));

            $suffix = Str::lower(Str::random(6));
            foreach (['a', 'b'] as $local) {
                $ids[] = User::factory()->create(['email' => "i935-mig-{$local}-{$suffix}@example.com", 'mobile' => null])->id;
            }
            $this->assertSame(2, DB::table('users')->whereIn('id', $ids)->whereNull('mobile_unique_key')->count(), 'NULL 은 여러 회원이 가질 수 있어야 합니다.');

            $repository = app(UserRepositoryInterface::class);
            $repository->updateMobileUniqueKey($ids[0], '01093509999');
            $this->assertTrue($repository->mobileUniqueKeyTaken('01093509999'));
            $this->assertFalse($repository->mobileUniqueKeyTaken('01093509999', $ids[0]));
            $this->assertGreaterThanOrEqual(1, $repository->clearMobileUniqueKeys());
        } finally {
            $migration->up();
            DB::table('users')->whereIn('id', $ids)->delete();
        }
    }
}
