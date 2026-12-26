<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 이커머스 테이블의 외래키 이름이 DB 접두사를 달고, 허용 최대 접두사에서도 식별자 한도를 넘지 않는지 고정합니다.
 *
 * 외래키 이름은 데이터베이스 전체에서 유일하다. 접두사 없는 이름이 하나라도 있으면 같은 DB 에 다른 접두사로
 * 이커머스를 설치할 때 그 마이그레이션에서 멈추고, 이름이 너무 길면 긴 접두사를 고른 설치가 멈춘다.
 */
class ForeignKeyNamePrefixTest extends ModuleTestCase
{
    /** MySQL 식별자 한도(64자) − 설치기가 허용하는 최대 접두사(6자) */
    private const MAX_BASE_LENGTH = 58;

    /**
     * 모든 이커머스 외래키 이름이 접두사로 시작하고 접두사를 뺀 길이가 58자 이하입니다.
     *
     * @return void 반환값 없음
     *
     * @scenario check=names
     *
     * @effects ecommerce_foreign_keys_carry_table_prefix, ecommerce_foreign_keys_fit_max_prefix
     */
    public function test_every_foreign_key_carries_the_prefix_and_fits_the_longest_prefix(): void
    {
        $prefix = DB::getTablePrefix();
        $this->assertNotSame('', $prefix, '접두사가 없는 테스트 DB 에서는 잴 수 없습니다.');

        $names = array_map(fn (object $row): string => $row->name, DB::select(
            "SELECT CONSTRAINT_NAME AS name FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND TABLE_NAME LIKE ?",
            [str_replace('_', '\\_', $prefix.'ecommerce_').'%'],
        ));
        $this->assertGreaterThan(100, count($names));

        $this->assertSame([], array_values(array_filter($names, fn (string $name): bool => ! str_starts_with($name, $prefix))), '접두사 없는 외래키 이름');
        $this->assertSame([], array_values(array_filter($names, fn (string $name): bool => strlen($name) - strlen($prefix) > self::MAX_BASE_LENGTH)), '최대 접두사에서 64자를 넘는 외래키 이름');
    }
}
