<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * users 프로필 공개 여부 컬럼 마이그레이션 왕복과 기존 행 기본값 (7.2.2).
 *
 * DDL 은 트랜잭션에 묶이지 않으므로 RefreshDatabase 없이 돌리고, 끝에 반드시 up 상태로 되돌린다.
 */
class ProfileVisibilityColumnsMigrationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_27_000001_add_profile_visibility_to_users_table.php';

    /**
     * up → up(멱등) → down → up 이 오류 없이 지나고, 기존 행은 공개(true)·변경 시각 NULL 이 된다.
     *
     * @scenario case=migration_round_trip
     *
     * @effects profile_visibility_migration_round_trip, existing_rows_default_public
     *
     * @return void 반환값 없음
     */
    public function test_up_down_up_round_trip_and_existing_rows_public(): void
    {
        $migration = require base_path(self::MIGRATION);

        try {
            $migration->up();
            $migration->up();
            $this->assertTrue(Schema::hasColumns('users', ['profile_public', 'profile_public_changed_at']));

            $migration->down();
            $this->assertFalse(Schema::hasColumn('users', 'profile_public'));
            $this->assertFalse(Schema::hasColumn('users', 'profile_public_changed_at'));

            // 컬럼이 없던 때의 기존 회원 행을 남겨 두고 up 하면 기본값으로 공개가 된다.
            $id = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => 'i960-migration',
                'email' => 'i960-migration-'.uniqid().'@example.test',
                'password' => 'x',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $migration->up();

            $row = DB::table('users')->where('id', $id)->first();
            $this->assertSame(1, (int) $row->profile_public);
            $this->assertNull($row->profile_public_changed_at);
        } finally {
            $migration->up();
            DB::table('users')->where('name', 'i960-migration')->delete();
        }
    }
}
