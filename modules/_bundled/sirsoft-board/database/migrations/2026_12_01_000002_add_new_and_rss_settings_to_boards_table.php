<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 설정에 새글 모음 비밀글 표시와 RSS 피드 설정 3종을 더합니다.
 *
 * - `new_secret_visibility` — 새글 모음에서 비밀글을 「제목 보이기」(기본)/「목록에서 제외」로 고른다.
 * - `use_rss` — 게시판 RSS 피드 사용. **기본 꺼짐**이다(공개 주소를 운영자 동의 없이 열지 않는다).
 * - `rss_include_content` — 피드에 본문까지 실을지. 꺼지면 제목과 링크만 싣는다.
 * - `rss_item_count` — 피드 항목 수(1~100).
 *
 * RSS 설정 3종과 새글 모음 설정 1종을 한 마이그레이션에 넣는다 — 같은 작업 단위에서 더하는
 * 게시판 설정이고, 기설치본은 어차피 한 번의 업그레이드로 네 컬럼을 함께 받는다.
 *
 * 기설치본의 기존 행은 컬럼 기본값으로 채워진다(별도 백필 불필요) — 기본값이 종전 동작과 같다
 * (RSS 는 없던 기능이라 꺼짐, 비밀글 표시는 기존 목록과 같은 「제목 보이기」).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            if (! Schema::hasColumn('boards', 'new_secret_visibility')) {
                $table->string('new_secret_visibility', 20)
                    ->default('title')
                    ->after('new_display_hours')
                    ->comment('새글 모음의 비밀글 표시 (title: 제목 보이기, hidden: 목록에서 제외)');
            }

            if (! Schema::hasColumn('boards', 'use_rss')) {
                $table->boolean('use_rss')
                    ->default(false)
                    ->after('new_secret_visibility')
                    ->comment('RSS 피드 사용 여부');
            }

            if (! Schema::hasColumn('boards', 'rss_include_content')) {
                $table->boolean('rss_include_content')
                    ->default(false)
                    ->after('use_rss')
                    ->comment('RSS 피드에 본문까지 싣는지 (꺼지면 제목과 링크만)');
            }

            if (! Schema::hasColumn('boards', 'rss_item_count')) {
                $table->unsignedSmallInteger('rss_item_count')
                    ->default(30)
                    ->after('rss_include_content')
                    ->comment('RSS 피드 항목 수 (1~100)');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            foreach (['rss_item_count', 'rss_include_content', 'use_rss', 'new_secret_visibility'] as $column) {
                if (Schema::hasColumn('boards', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
