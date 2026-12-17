<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 글 추가 항목의 파일과 이미지를 구분할 항목 키 칸을 첨부 표에 더합니다.
 *
 * 기존 첨부는 NULL 이고 바뀌지 않는다.
 */
return new class extends Migration
{
    /**
     * 마이그레이션 실행
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (! Schema::hasTable('board_attachments') || Schema::hasColumn('board_attachments', 'field_key')) {
            return;
        }

        Schema::table('board_attachments', function (Blueprint $table) {
            $table->string('field_key', 50)->nullable()->after('collection')
                ->comment('글 추가 항목 키 (collection=post_field 일 때)');
        });
    }

    /**
     * 마이그레이션 롤백
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        if (Schema::hasTable('board_attachments') && Schema::hasColumn('board_attachments', 'field_key')) {
            Schema::table('board_attachments', function (Blueprint $table) {
                $table->dropColumn('field_key');
            });
        }
    }
};
