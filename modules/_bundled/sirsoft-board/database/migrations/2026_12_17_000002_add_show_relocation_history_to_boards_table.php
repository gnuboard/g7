<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 「이동·복사 기록 표시」 컬럼을 추가합니다.
 *
 * - show_relocation_history: 켜면 옮겨지거나 복사된 글의 글 보기 화면에 「어디서 · 언제 · 누가」가 방문자에게도 보인다.
 *   끄면 게시판 관리 권한자에게만 보인다. 새 게시판과 기존 게시판 모두 꺼짐으로 시작한다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('boards')) {
            return;
        }

        if (! Schema::hasColumn('boards', 'show_relocation_history')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('show_relocation_history')
                    ->default(false)
                    ->comment('이동·복사 기록을 방문자에게 표시할지 여부 (true: 표시, false: 관리 권한자에게만)');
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

        if (Schema::hasColumn('boards', 'show_relocation_history')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('show_relocation_history');
            });
        }
    }
};
