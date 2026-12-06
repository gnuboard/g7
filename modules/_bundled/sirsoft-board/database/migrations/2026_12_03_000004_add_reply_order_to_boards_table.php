<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 답변글 정렬 방향 컬럼을 추가합니다.
 *
 * - reply_order: oldest(등록순 — 원글 바로 아래에 오래된 답변 먼저) / newest(최신순 — 최근 답변 먼저)
 *
 * 기본값 oldest 로 추가해 업데이트한 사이트의 기존 목록 순서가 달라지지 않습니다.
 * 형제 답변의 정렬 방향만 바꾸며, 답변은 두 경우 모두 원글에 붙어 있습니다.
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

        if (! Schema::hasColumn('boards', 'reply_order')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->string('reply_order', 16)
                    ->default('oldest')
                    ->comment('답변글 정렬 (oldest: 등록순, newest: 최신순)');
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

        if (Schema::hasColumn('boards', 'reply_order')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('reply_order');
            });
        }
    }
};
