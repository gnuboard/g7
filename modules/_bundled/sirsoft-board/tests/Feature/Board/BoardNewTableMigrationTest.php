<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 집계 테이블 구조 시험
 *
 * 이 표의 구조에는 두 가지 **의도된 부재**가 있다 — 외래키가 없고, 상태 컬럼이 없다. 둘 다 나중에
 * 「빠뜨린 것」으로 보여 누군가 채워 넣기 쉬우므로, 없다는 사실 자체를 잠근다.
 *
 * - 외래키 없음: 대상이 다형성이라 FK 를 걸 수 없고, `board_id` 는 게시판 삭제 훅 리스너가 지운다
 *   (「DB CASCADE 에 의존한 삭제 금지」 규정과도 맞는다)
 * - 상태 컬럼 없음: 조회가 원본을 `EXISTS` 로 본다. 베껴 두면 동기화 지점이 폭발한다
 * - `(newable_type, newable_id)` unique: 백필 재실행·중복 훅 발화가 같은 대상을 두 번 싣지 못한다
 */
class BoardNewTableMigrationTest extends ModuleTestCase
{
    /**
     * 표 이름 (프리픽스 없는 논리 이름)
     */
    private const TABLE = 'board_new';

    /**
     * 표가 있고, 화면이 읽는 컬럼이 모두 있다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_table_has_unique_target_and_no_foreign_keys
     *
     * @return void 반환값 없음
     */
    public function test_table_exists_with_the_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), '모듈 마이그레이션이 집계 표를 만들어야 한다.');

        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'id', 'board_id', 'newable_type', 'newable_id', 'user_id', 'created_at',
        ]));
    }

    /**
     * 상태 컬럼은 **없다** — 조회가 원본을 보기 때문이다.
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_table_has_unique_target_and_no_foreign_keys
     *
     * @return void 반환값 없음
     */
    public function test_table_does_not_duplicate_source_state(): void
    {
        foreach (['status', 'deleted_at', 'is_secret', 'is_blinded', 'title'] as $column) {
            $this->assertFalse(
                Schema::hasColumn(self::TABLE, $column),
                "`{$column}` 을 집계 표에 두면 동기화 지점이 늘고, 한 곳만 빠지면 지운 글이 목록에 남는다."
            );
        }
    }

    /**
     * `updated_at` 이 없다 — 집계 행은 갱신되지 않는다(모델도 타임스탬프를 끈다).
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_table_has_unique_target_and_no_foreign_keys
     *
     * @return void 반환값 없음
     */
    public function test_table_has_no_updated_at(): void
    {
        $this->assertFalse(Schema::hasColumn(self::TABLE, 'updated_at'));
    }

    /**
     * 같은 대상을 두 번 넣을 수 없다 (unique 가 멱등 적재를 보장한다).
     *
     * @scenario event=create, target=post
     *
     * @effects board_new_table_has_unique_target_and_no_foreign_keys
     *
     * @return void 반환값 없음
     */
    public function test_duplicate_target_rows_are_rejected_by_the_unique_index(): void
    {
        $table = DB::getTablePrefix().self::TABLE;

        $payload = [
            'board_id' => 1,
            'newable_type' => Post::class,
            'newable_id' => 123456,
            'user_id' => null,
            'created_at' => now()->toDateTimeString(),
        ];

        DB::table(self::TABLE)->insert($payload);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        DB::table(self::TABLE)->insert($payload);

        // 표 이름을 한 번 읽어 둔다 — 예외 전 단계에서 접두사 해석이 깨지면 그것도 드러난다
        $this->assertNotSame('', $table);
    }

    /**
     * 외래키가 없다 — 대상이 다형성이고 게시판 삭제는 리스너가 처리한다.
     *
     * @scenario event=board_delete, target=post
     *
     * @effects board_new_table_has_unique_target_and_no_foreign_keys
     *
     * @return void 반환값 없음
     */
    public function test_table_declares_no_foreign_keys(): void
    {
        $table = DB::getTablePrefix().self::TABLE;

        $constraints = DB::select(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = "FOREIGN KEY"',
            [$table]
        );

        $this->assertSame([], $constraints, '외래키를 걸면 게시판 삭제가 DB CASCADE 에 의존하게 된다.');
    }

    /**
     * 통합 정렬·필터가 쓰는 인덱스가 모두 있다.
     *
     * @scenario event=prune, target=post
     *
     * @effects board_new_table_has_unique_target_and_no_foreign_keys
     *
     * @return void 반환값 없음
     */
    public function test_sorting_and_filter_indexes_exist(): void
    {
        $table = DB::getTablePrefix().self::TABLE;

        $names = array_map(
            fn (object $row) => $row->INDEX_NAME,
            DB::select(
                'SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            )
        );

        foreach ([
            'board_new_target_unique',
            'board_new_created_index',
            'board_new_board_index',
            'board_new_user_index',
            'board_new_type_index',
        ] as $index) {
            $this->assertContains($index, $names, "인덱스 `{$index}` 가 없으면 그 필터가 전수 스캔이 된다.");
        }
    }
}
