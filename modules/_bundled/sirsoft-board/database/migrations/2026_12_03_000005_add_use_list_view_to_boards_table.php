<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 「글 보기 아래에 목록 보이기」 컬럼을 추가합니다.
 *
 * - use_list_view: 글 보기 화면 맨 아래(댓글 뒤)에 같은 게시판 목록을 한 쪽 건수만큼 보인다
 *
 * 꺼짐(false)으로 추가해 업데이트한 사이트의 기존 글 보기 화면이 달라지지 않습니다.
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

        if (! Schema::hasColumn('boards', 'use_list_view')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('use_list_view')
                    ->default(false)
                    ->comment('글 보기 아래 목록 표시 여부 (true: 표시, false: 숨김)');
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

        if (Schema::hasColumn('boards', 'use_list_view')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('use_list_view');
            });
        }
    }
};
