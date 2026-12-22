<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Unit\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestingSchema\ColumnOrder;
use Tests\Support\TestingSchema\StructureChecksum;

/**
 * 타임세일 상품 줄 할인 방식 컬럼 마이그레이션 왕복.
 *
 * up → down → up 을 돌려 컬럼이 지워졌다 되살아나고, 두 번 돌려도(재실행) 죽지 않으며, 끝난 뒤 테스트 DB 구조가 시작 전과 같은지 본다.
 */
class TimeSaleProductDiscountTypeMigrationTest extends ModuleTestCase
{
    /** 테스트 시작 시점의 테스트 DB 구조 지문 */
    private string $structureBefore = '';

    /**
     * 테스트 시작 시점의 컬럼 순서
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $columnOrder = [];

    /**
     * 구조 지문과 컬럼 순서를 기록합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->structureBefore = StructureChecksum::compute(DB::connection(), DB::connection()->getDatabaseName());
        $this->columnOrder = ColumnOrder::capture(DB::connection(), ['ecommerce_time_sale_products']);
    }

    /**
     * 컬럼 순서까지 되돌린 뒤 구조가 시작 전과 같은지 확인합니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        $this->migration()->up();
        ColumnOrder::restore(DB::connection(), $this->columnOrder);
        $after = StructureChecksum::compute(DB::connection(), DB::connection()->getDatabaseName());

        parent::tearDown();

        $this->assertSame($this->structureBefore, $after, '왕복 뒤 테스트 DB 구조가 시작 전과 달라졌다');
    }

    /**
     * 대상 마이그레이션 인스턴스를 반환합니다.
     *
     * @return Migration 마이그레이션(2026_12_20_000020)
     */
    private function migration(): Migration
    {
        return require dirname(__DIR__, 3)
            .'/database/migrations/2026_12_20_000020_add_discount_type_to_ecommerce_time_sale_products_table.php';
    }

    /**
     * up → down → up 왕복과 재실행이 통과하고, 컬럼은 null 허용(기존 줄 = 세일 방식)이다.
     *
     * @scenario case=migration_round_trip
     *
     * @effects migration_reversible
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function migration_round_trips_and_reruns(): void
    {
        $this->migration()->up();
        $this->assertTrue(Schema::hasColumn('ecommerce_time_sale_products', 'discount_type'));

        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('ecommerce_time_sale_products', 'discount_type'));
        $this->migration()->down();

        $this->migration()->up();
        $this->migration()->up();
        $this->assertTrue(Schema::hasColumn('ecommerce_time_sale_products', 'discount_type'));
        $column = collect(Schema::getColumns('ecommerce_time_sale_products'))->firstWhere('name', 'discount_type');
        $this->assertTrue((bool) $column['nullable']);
    }
}
