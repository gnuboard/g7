<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 링크 사용, 링크 개수, 다운로드 횟수 표시, 파일 설명 사용 컬럼을 추가합니다.
 *
 * - use_link: 글쓰기에 링크 입력 칸을 둘지 여부
 * - link_count: 글 하나에 넣을 수 있는 링크 수 (1~5)
 * - show_download_count: 글 보기의 첨부 줄에 다운로드 횟수를 보일지 여부
 * - use_file_description: 첨부마다 설명을 받을지 여부
 *
 * 토글은 모두 꺼짐(false)으로 추가해 업데이트한 사이트의 기존 게시판 화면과 동작이 달라지지 않습니다.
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

        if (! Schema::hasColumn('boards', 'use_link')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('use_link')
                    ->default(false)
                    ->after('allowed_extensions')
                    ->comment('링크 사용 여부 (true: 사용, false: 미사용)');
            });
        }

        if (! Schema::hasColumn('boards', 'link_count')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->unsignedTinyInteger('link_count')
                    ->default(2)
                    ->after('use_link')
                    ->comment('글 하나의 링크 개수 (1~5)');
            });
        }

        if (! Schema::hasColumn('boards', 'show_download_count')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('show_download_count')
                    ->default(false)
                    ->after('link_count')
                    ->comment('첨부 다운로드 횟수 표시 여부 (true: 표시, false: 숨김)');
            });
        }

        if (! Schema::hasColumn('boards', 'use_file_description')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('use_file_description')
                    ->default(false)
                    ->after('show_download_count')
                    ->comment('첨부 파일 설명 사용 여부 (true: 사용, false: 미사용)');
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

        foreach (['use_file_description', 'show_download_count', 'link_count', 'use_link'] as $column) {
            if (Schema::hasColumn('boards', $column)) {
                Schema::table('boards', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
