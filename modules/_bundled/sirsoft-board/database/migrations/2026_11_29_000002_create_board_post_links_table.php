<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시글 링크 테이블(board_post_links)을 만듭니다.
 *
 * 글 하나에 링크 여러 개(게시판 설정 1~5개)를 두고, 링크마다 클릭 수를 따로 셉니다.
 * 게시판이나 글이 지워지면 링크 행도 함께 지워집니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_post_links')) {
            return;
        }

        Schema::create('board_post_links', function (Blueprint $table) {
            $table->id()->comment('링크 ID');
            $table->foreignId('board_id')
                ->comment('게시판 ID')
                ->constrained('boards')
                ->cascadeOnDelete();
            $table->foreignId('post_id')
                ->comment('게시글 ID')
                ->constrained('board_posts')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('sort_order')->default(0)->comment('글 안의 링크 순서');
            $table->string('url', 2048)->comment('링크 주소 (http, https 절대 주소)');
            $table->string('title', 100)->nullable()->comment('표시 이름 (비면 주소를 보임)');
            $table->unsignedInteger('click_count')->default(0)->comment('클릭 수');
            $table->timestamps();

            $table->index(['post_id', 'sort_order'], 'board_post_links_post_sort_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_post_links');
    }
};
