<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 소속 그룹 컬럼을 추가합니다.
 *
 * - board_group_id: 게시판이 속한 그룹. 비어 있으면 그룹 없음이다. 기존 게시판은 모두 비어 있어
 *   그룹을 쓰지 않는 사이트의 동작이 그대로다. 그룹을 지우는 흐름은 서비스가 소속 게시판을 먼저
 *   해제하거나 옮기지만, 마지막 안전장치로 외래키를 nullOnDelete 로 둔다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('boards') || ! Schema::hasTable('board_groups')) {
            return;
        }

        if (! Schema::hasColumn('boards', 'board_group_id')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->foreignId('board_group_id')
                    ->nullable()
                    ->after('display_order')
                    ->comment('소속 게시판 그룹 ID (없으면 그룹 없음)')
                    ->constrained('board_groups')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('boards')) {
            return;
        }

        if (Schema::hasColumn('boards', 'board_group_id')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropConstrainedForeignId('board_group_id');
            });
        }
    }
};
