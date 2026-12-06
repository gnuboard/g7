<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 게시판 하단 내용 컬럼을 추가합니다.
 *
 * - content_tail: 목록 맨 아래(페이지 번호 밑)에 보일 안내 글자 (다국어 JSON {"ko": "...", "en": "..."})
 *
 * 상단 설명(description)과 같은 꼴이며 줄바꿈만 반영합니다.
 * nullable 로 추가해 업데이트한 사이트의 기존 목록 화면이 달라지지 않습니다.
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

        if (! Schema::hasColumn('boards', 'content_tail')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->mediumText('content_tail')
                    ->nullable()
                    ->comment('게시판 하단 내용 (다국어 JSON)');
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

        if (Schema::hasColumn('boards', 'content_tail')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('content_tail');
            });
        }
    }
};
