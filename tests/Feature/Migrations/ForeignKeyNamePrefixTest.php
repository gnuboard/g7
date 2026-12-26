<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 외래키 이름이 DB 접두사를 달아, 같은 DB 에 다른 접두사로 설치한 사이트와 겹치지 않는지 고정합니다.
 *
 * MySQL 의 외래키 이름은 테이블이 아니라 데이터베이스 전체에서 유일하다. 접두사 없는 고정 이름이면 두 번째 설치의
 * 마이그레이션이 「Duplicate foreign key constraint name」 으로 멈춘다.
 *
 * DDL 은 트랜잭션으로 되돌릴 수 없어 테스트 격리 트레이트를 쓰지 않는다 — 다른 접두사로 만든 테이블은 끝에서 직접 지운다.
 */
class ForeignKeyNamePrefixTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_11_15_000002_create_stage_layout_tables.php';

    /** 두 번째 설치를 흉내 내는 접두사 (설치기가 허용하는 최대 6자) */
    private const SECOND_PREFIX = 'fktwo_';

    /** 마이그레이션이 전제하는 원 테이블 */
    private const PARENTS = ['templates', 'template_layouts', 'template_layout_extensions', 'template_layout_versions', 'template_layout_extension_versions', 'template_layout_previews'];

    /** 마이그레이션이 만드는 테이블 => 외래키 이름(접두사 제외) */
    private const STAGE_FOREIGN_KEYS = [
        'stage_template_layouts' => 'stg_tl_template_fk',
        'stage_template_layout_extensions' => 'stg_tle_template_fk',
        'stage_template_layout_versions' => 'stg_tlv_layout_fk',
        'stage_template_layout_extension_versions' => 'stg_tlev_extension_fk',
    ];

    private string $originalConnection;

    private string $originalPrefix;

    /**
     * 트랜잭션 트레이트 없이도 테스트 스키마 판정을 받습니다 — 낡은 스키마의 옛 외래키 이름과 부딪히지 않게 합니다.
     *
     * @return bool 늘 true
     */
    protected function needsTestingSchema(): bool
    {
        return true;
    }

    /**
     * 같은 DB 를 가리키되 접두사만 다른 연결로 바꾸고 원 테이블을 복제합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalConnection = DB::getDefaultConnection();
        $this->originalPrefix = DB::getTablePrefix();
        config(['database.connections.fk_second' => ['prefix' => self::SECOND_PREFIX] + config("database.connections.{$this->originalConnection}")]);
        DB::setDefaultConnection('fk_second');

        $this->dropSecondTables();
        foreach (self::PARENTS as $table) {
            DB::statement('CREATE TABLE '.self::SECOND_PREFIX.$table.' LIKE '.$this->originalPrefix.$table);
        }
    }

    /**
     * 두 번째 접두사 테이블을 지우고 원래 연결로 되돌립니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->dropSecondTables();
        DB::purge('fk_second');
        DB::setDefaultConnection($this->originalConnection);

        parent::tearDown();
    }

    /**
     * 첫 설치의 외래키가 있는 DB 에서 다른 접두사로 설치해도 마이그레이션이 끝나고, 이름에 접두사가 붙습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario install=second_prefix
     *
     * @effects second_prefix_install_creates_prefixed_foreign_keys
     */
    public function test_second_prefix_in_the_same_database_gets_its_own_foreign_key_names(): void
    {
        $this->assertNotSame([], $this->foreignKeyNames($this->originalPrefix.'stage_template_layouts'), '첫 설치의 외래키가 있어야 겹침을 잴 수 있습니다.');

        $migration = require base_path(self::MIGRATION);
        $migration->up();
        $migration->up(); // 재실행 안전

        foreach (self::STAGE_FOREIGN_KEYS as $table => $name) {
            $this->assertSame([self::SECOND_PREFIX.$name], $this->foreignKeyNames(self::SECOND_PREFIX.$table));
        }
    }

    /**
     * 접두사 없는 이름으로 이미 설치한 사이트에서 다시 돌아도 같은 외래키를 하나 더 만들지 않습니다.
     *
     * @return void 반환값 없음
     *
     * @scenario install=existing_unprefixed_name
     *
     * @effects legacy_foreign_key_name_is_recognized
     */
    public function test_rerun_keeps_the_unprefixed_name_of_an_existing_install(): void
    {
        $migration = require base_path(self::MIGRATION);
        $migration->up();

        $table = self::SECOND_PREFIX.'stage_template_layouts';
        $legacy = self::STAGE_FOREIGN_KEYS['stage_template_layouts'];
        DB::statement("ALTER TABLE {$table} DROP FOREIGN KEY ".self::SECOND_PREFIX.$legacy);
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$legacy} FOREIGN KEY (template_id) REFERENCES ".self::SECOND_PREFIX.'templates (id) ON DELETE CASCADE');

        $migration->up();

        $this->assertSame([$legacy], $this->foreignKeyNames($table));

        $migration->down();
        $this->assertFalse(Schema::hasTable('stage_template_layouts'));
    }

    /**
     * 테이블의 외래키 이름을 읽습니다.
     *
     * @param  string  $table  접두사를 포함한 실제 테이블 이름
     * @return array<int, string> 외래키 이름
     */
    private function foreignKeyNames(string $table): array
    {
        return array_map(fn (object $row): string => $row->name, DB::select(
            "SELECT CONSTRAINT_NAME AS name FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [$table],
        ));
    }

    /**
     * 두 번째 접두사 테이블만 지웁니다.
     *
     * @return void 반환값 없음
     */
    private function dropSecondTables(): void
    {
        foreach ([...array_reverse(array_keys(self::STAGE_FOREIGN_KEYS)), ...array_reverse(self::PARENTS)] as $table) {
            DB::statement('DROP TABLE IF EXISTS '.self::SECOND_PREFIX.$table);
        }
    }
}
