<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 「사이트 통합검색에 포함」 컬럼을 추가합니다.
 *
 * - use_search: 끄면 통합검색 결과와 검색 화면의 게시판 선택 목록에서 이 게시판이 빠진다
 *
 * 다른 새 설정과 달리 기본값이 켜짐(true)입니다 — 지금은 모든 활성 게시판이 검색 대상이라
 * 꺼짐으로 추가하면 업데이트 즉시 전 사이트 통합검색 결과가 비어 버립니다.
 * 게시판 안 검색, 최근글·인기글 위젯, 공개 프로필 작성글, 사이트맵은 이 값과 무관하게 동작합니다.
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

        if (! Schema::hasColumn('boards', 'use_search')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('use_search')
                    ->default(true)
                    ->comment('사이트 통합검색 포함 여부 (true: 포함, false: 제외)');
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

        if (Schema::hasColumn('boards', 'use_search')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('use_search');
            });
        }
    }
};
