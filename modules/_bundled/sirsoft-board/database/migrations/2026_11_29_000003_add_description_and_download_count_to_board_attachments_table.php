<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * board_attachments 테이블에 파일 설명과 다운로드 횟수 컬럼을 추가합니다.
 *
 * - description: 첨부 파일 설명 (게시판의 파일 설명 사용이 켜졌을 때 입력)
 * - download_count: 사용자 화면 내려받기 횟수. 기존 첨부는 0 에서 시작합니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('board_attachments')) {
            return;
        }

        if (! Schema::hasColumn('board_attachments', 'description')) {
            Schema::table('board_attachments', function (Blueprint $table) {
                $table->string('description', 255)
                    ->nullable()
                    ->after('original_filename')
                    ->comment('파일 설명');
            });
        }

        if (! Schema::hasColumn('board_attachments', 'download_count')) {
            Schema::table('board_attachments', function (Blueprint $table) {
                $table->unsignedInteger('download_count')
                    ->default(0)
                    ->comment('다운로드 횟수');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('board_attachments')) {
            return;
        }

        foreach (['download_count', 'description'] as $column) {
            if (Schema::hasColumn('board_attachments', $column)) {
                Schema::table('board_attachments', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
