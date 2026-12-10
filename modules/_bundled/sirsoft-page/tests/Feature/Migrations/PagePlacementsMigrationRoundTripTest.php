<?php

namespace Modules\Sirsoft\Page\Tests\Feature\Migrations;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Page\Tests\ModuleTestCase;
use Tests\Support\TestingSchema\StructureChecksum;

/**
 * 화면 노출 배치 테이블 마이그레이션 왕복(up → down → up) 안전성 테스트(매니페스트 page-placements-migration.yaml).
 *
 * 모듈 삭제 시 데이터 삭제 옵션으로 롤백이 실행되므로 down() 이 방어적이어야 하고, 부분 적용된 상태에서 다시 돌아도 SQL 오류가 없어야 한다.
 */
class PagePlacementsMigrationRoundTripTest extends ModuleTestCase
{
    private const MIGRATION = 'modules/_bundled/sirsoft-page/database/migrations/2026_12_06_000001_create_page_placements_table.php';

    /** 테스트 시작 시점의 테스트 DB 구조 지문 */
    private string $structureBefore = '';

    /**
     * 테스트 DB 구조 지문을 기록합니다 — 테스트 스키마는 실행 사이에 재사용되므로 끝날 때 같은 구조로 되돌려야 한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->structureBefore = StructureChecksum::compute(DB::connection(), DB::connection()->getDatabaseName());
    }

    /**
     * 내린 테이블을 up() 으로 되살리고 구조가 시작 전과 같은지 확인합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->migration()->up();
        $after = StructureChecksum::compute(DB::connection(), DB::connection()->getDatabaseName());

        parent::tearDown();

        $this->assertSame($this->structureBefore, $after, '왕복 뒤 테스트 DB 구조가 시작 전과 달라졌다');
    }

    /**
     * 테이블은 왕복 뒤에도 같은 컬럼과 제약으로 만들어지고, up 과 down 을 거듭 돌려도 오류가 없다.
     *
     * @scenario case=table_round_trip
     *
     * @effects placements_migration_round_trip_safe, placements_migration_rerun_is_idempotent
     *
     * @return void 반환값 없음
     */
    public function test_table_round_trip(): void
    {
        $migration = $this->migration();
        $columns = ['id', 'position', 'page_id', 'sort_order', 'is_active', 'show_title', 'show_more_link', 'max_height', 'empty_locale', 'created_by', 'updated_by', 'created_at', 'updated_at'];

        $this->assertTrue(Schema::hasTable('page_placements'));
        $this->assertSame($columns, Schema::getColumnListing('page_placements'));

        $migration->down();
        $this->assertFalse(Schema::hasTable('page_placements'));
        // 이미 내린 상태에서 다시 내려도 오류가 없다
        $migration->down();

        $migration->up();
        $this->assertSame($columns, Schema::getColumnListing('page_placements'));
        // 이미 있는 상태에서 다시 올려도 오류가 없다
        $migration->up();

        $indexes = array_column(Schema::getIndexes('page_placements'), 'name');
        $this->assertContains('page_placements_position_page_unique', $indexes);
        $this->assertContains('page_placements_position_active_sort_index', $indexes);
    }

    /**
     * 마이그레이션 파일을 읽어 up()/down() 을 직접 부를 수 있는 인스턴스를 반환합니다.
     *
     * @return Migration 마이그레이션 인스턴스
     */
    private function migration(): Migration
    {
        return require base_path(self::MIGRATION);
    }
}
