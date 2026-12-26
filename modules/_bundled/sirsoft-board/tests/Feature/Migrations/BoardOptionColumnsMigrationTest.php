<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Migrations;

require_once __DIR__.'/../../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * 게시판 설정 소항목 마이그레이션 왕복 테스트
 *
 * 검증 목적:
 * - 새 컬럼 12개와 양식 표·이동 기록 표가 up 으로 생긴다
 * - down 이 그것들을 되돌린다 (컬럼·표가 사라진다)
 * - up 을 다시 걸면 같은 모양으로 돌아온다 (왕복)
 * - DB 기본값이 계획대로다 — use_search 만 켜짐(1), 나머지 토글은 꺼짐(0)
 * - 왕복 중에 **기존 행이 보존된다** (게시판이 지워지지 않는다)
 * - 양식 표의 FK 가 cascade 다 (게시판을 지우면 양식 행도 사라진다)
 *
 * 마이그레이션 파일을 직접 인스턴스화해 돌린다 — `migrate:fresh` 는 이 클론의 로컬 MySQL 에서
 * 파티션·인덱스 DDL 로 OOM 을 낸 전례가 있어 쓰지 않는다.
 */
#[Group('board')]
class BoardOptionColumnsMigrationTest extends BoardTestCase
{
    /** 이번에 더한 boards 컬럼 전수 */
    private const NEW_COLUMNS = [
        'comment_lock_modify_count',
        'comment_lock_delete_count',
        'allow_post_template_choice',
        'reply_order',
        'use_list_view',
        'use_signature',
        'content_tail',
        'use_ip_view',
        'ip_view_mask_octets',
        'ip_view_targets',
        'use_search',
        'show_relocation_history',
    ];

    /** 이번에 더한 마이그레이션 파일 (실행 순서) */
    private const MIGRATION_FILES = [
        '2026_12_03_000001_add_comment_lock_counts_to_boards_table.php',
        '2026_12_03_000002_create_board_post_templates_table.php',
        '2026_12_03_000003_add_allow_post_template_choice_to_boards_table.php',
        '2026_12_03_000004_add_reply_order_to_boards_table.php',
        '2026_12_03_000005_add_use_list_view_to_boards_table.php',
        '2026_12_03_000006_add_use_signature_to_boards_table.php',
        '2026_12_03_000007_add_content_tail_to_boards_table.php',
        '2026_12_03_000008_add_ip_view_settings_to_boards_table.php',
        '2026_12_03_000009_add_use_search_to_boards_table.php',
        '2026_12_17_000001_create_board_post_relocations_table.php',
        '2026_12_17_000002_add_show_relocation_history_to_boards_table.php',
    ];

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'migration-roundtrip';
    }

    /**
     * 마이그레이션 인스턴스를 순서대로 반환합니다.
     *
     * @return array<int, object> 마이그레이션 인스턴스
     */
    private function migrations(): array
    {
        $dir = __DIR__.'/../../../database/migrations/';

        return array_map(fn (string $file) => require $dir.$file, self::MIGRATION_FILES);
    }

    /**
     * 더한 것들을 되돌립니다 (역순 down).
     *
     * @return void 반환값 없음
     */
    private function runDown(): void
    {
        foreach (array_reverse($this->migrations()) as $migration) {
            $migration->down();
        }
    }

    /**
     * 더한 것들을 다시 올립니다.
     *
     * @return void 반환값 없음
     */
    private function runUp(): void
    {
        foreach ($this->migrations() as $migration) {
            $migration->up();
        }
    }

    /**
     * 새 컬럼과 양식 표가 모두 있는지 단정합니다.
     *
     * @param  string  $phase  단정 시점 설명 (실패 메시지용)
     * @return void 반환값 없음
     */
    private function assertSchemaPresent(string $phase): void
    {
        foreach (self::NEW_COLUMNS as $column) {
            $this->assertTrue(
                Schema::hasColumn('boards', $column),
                "{$phase}: boards.{$column} 가 없다"
            );
        }

        $this->assertTrue(Schema::hasTable('board_post_templates'), "{$phase}: 양식 표가 없다");
        $this->assertTrue(Schema::hasTable('board_post_relocations'), "{$phase}: 이동·복사 기록 표가 없다");

        foreach (['board_id', 'name', 'content', 'content_mode', 'is_default', 'is_active', 'sort_order'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('board_post_templates', $column),
                "{$phase}: board_post_templates.{$column} 가 없다"
            );
        }
    }

    /**
     * up down up 왕복에서 스키마가 같은 모양으로 돌아온다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=migration_01
     *
     * @effects migration_01
     */
    #[Test]
    public function up_down_up_왕복에서_스키마가_같은_모양으로_돌아온다(): void
    {
        $this->assertSchemaPresent('초기');

        $this->runDown();

        foreach (self::NEW_COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('boards', $column), "down 뒤에도 boards.{$column} 가 남았다");
        }
        $this->assertFalse(Schema::hasTable('board_post_templates'), 'down 뒤에도 양식 표가 남았다');
        $this->assertFalse(Schema::hasTable('board_post_relocations'), 'down 뒤에도 이동·복사 기록 표가 남았다');

        $this->runUp();

        $this->assertSchemaPresent('재적용');
    }

    /**
     * 왕복에서 기존 게시판 행이 보존된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=migration_02
     *
     * @effects migration_02
     */
    #[Test]
    public function 왕복에서_기존_게시판_행이_보존된다(): void
    {
        $slug = $this->board->slug;
        $boardId = (int) $this->board->id;

        $this->runDown();
        $this->runUp();

        $row = DB::table('boards')->where('id', $boardId)->first();

        $this->assertNotNull($row, '왕복 중에 게시판 행이 사라졌다');
        $this->assertSame($slug, $row->slug);
    }

    /**
     * DB 기본값은 검색만 켜짐이고 나머지 토글은 꺼짐이다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=migration_03
     *
     * @effects migration_03
     */
    #[Test]
    public function DB_기본값은_검색만_켜짐이고_나머지_토글은_꺼짐이다(): void
    {
        // 컬럼 기본값으로만 만든 행 — 모델 기본값·팩토리가 끼지 않게 raw insert 로 만든다
        $id = DB::table('boards')->insertGetId([
            'slug' => 'migration-default-probe',
            'name' => json_encode(['ko' => '기본값 확인', 'en' => 'Default Probe'], JSON_UNESCAPED_UNICODE),
            'type' => 'basic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('boards')->where('id', $id)->first();

        $this->assertSame(0, (int) $row->comment_lock_modify_count);
        $this->assertSame(0, (int) $row->comment_lock_delete_count);
        $this->assertSame('oldest', $row->reply_order);
        $this->assertSame(0, (int) $row->use_list_view);
        $this->assertSame(0, (int) $row->use_signature);
        $this->assertNull($row->content_tail);
        $this->assertSame(0, (int) $row->use_ip_view);
        $this->assertSame(2, (int) $row->ip_view_mask_octets);
        $this->assertSame(0, (int) $row->allow_post_template_choice);

        // 통합검색만 기본 켜짐 — 꺼짐이면 업데이트 즉시 전 사이트 검색 결과가 빈다
        $this->assertSame(1, (int) $row->use_search);

        DB::table('boards')->where('id', $id)->delete();
    }

    /**
     * 양식 표의 FK 는 게시판 삭제에 연쇄된다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=migration_04
     *
     * @effects migration_04
     */
    #[Test]
    public function 양식_표의_FK_는_게시판_삭제에_연쇄된다(): void
    {
        // 마이그레이션의 CASCADE 는 안전망이다(명시 삭제는 서비스가 한다) — 안전망이 실제로
        // 걸려 있는지 본다. 서비스를 거치지 않는 raw 삭제로 잰다.
        $boardId = DB::table('boards')->insertGetId([
            'slug' => 'migration-cascade-probe',
            'name' => json_encode(['ko' => 'cascade 확인', 'en' => 'Cascade Probe'], JSON_UNESCAPED_UNICODE),
            'type' => 'basic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $templateId = DB::table('board_post_templates')->insertGetId([
            'board_id' => $boardId,
            'name' => json_encode(['ko' => '연쇄 확인 양식'], JSON_UNESCAPED_UNICODE),
            'content' => '본문',
            'content_mode' => 'text',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('boards')->where('id', $boardId)->delete();

        $this->assertDatabaseMissing('board_post_templates', ['id' => $templateId]);
    }

    /**
     * up 을 두 번 걸어도 같다 — 를 단정합니다.
     *
     * @return void 반환값 없음
     *
     * @scenario case=migration_05
     *
     * @effects migration_05
     */
    #[Test]
    public function up_을_두_번_걸어도_같다(): void
    {
        // 강제 업데이트·재실행에서 두 번 돌 수 있다 — hasColumn·hasTable 가드로 멱등이다
        $this->runUp();
        $this->runUp();

        $this->assertSchemaPresent('두 번 적용');
    }
}
