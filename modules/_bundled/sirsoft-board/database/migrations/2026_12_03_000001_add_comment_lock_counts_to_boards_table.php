<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 댓글 수 기준 글 수정·삭제 잠금 임계값 컬럼을 추가합니다.
 *
 * - comment_lock_modify_count: 댓글이 이 수 이상 달리면 글쓴이가 글을 수정하지 못한다
 * - comment_lock_delete_count: 댓글이 이 수 이상 달리면 글쓴이가 글을 삭제하지 못한다
 *
 * 둘 다 0(제한 없음)으로 추가해 업데이트한 사이트의 기존 동작이 달라지지 않습니다.
 * 관리 권한자는 이 잠금과 무관하게 통과합니다.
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

        if (! Schema::hasColumn('boards', 'comment_lock_modify_count')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->unsignedInteger('comment_lock_modify_count')
                    ->default(0)
                    ->comment('댓글 수 수정 잠금 (0: 제한 없음)');
            });
        }

        if (! Schema::hasColumn('boards', 'comment_lock_delete_count')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->unsignedInteger('comment_lock_delete_count')
                    ->default(0)
                    ->comment('댓글 수 삭제 잠금 (0: 제한 없음)');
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

        foreach (['comment_lock_delete_count', 'comment_lock_modify_count'] as $column) {
            if (Schema::hasColumn('boards', $column)) {
                Schema::table('boards', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
