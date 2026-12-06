<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 양식 테이블(board_post_templates)을 만듭니다.
 *
 * 게시판마다 글쓰기 양식을 여러 개(상한은 config 의 post_template_max) 두고,
 * 그중 하나를 기본 양식으로 지정해 글쓰기 본문에 미리 깔아 줍니다.
 * 게시판이 지워지면 그 게시판의 양식도 함께 지워집니다(FK cascade).
 *
 * 양식은 이력을 남길 대상이 아니라 설정의 일부이므로 소프트 삭제를 두지 않습니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_post_templates')) {
            return;
        }

        Schema::create('board_post_templates', function (Blueprint $table) {
            $table->id()->comment('양식 ID');
            $table->foreignId('board_id')
                ->comment('게시판 ID')
                ->constrained('boards')
                ->cascadeOnDelete();
            $table->json('name')->comment('양식 이름 (다국어 JSON)');
            $table->mediumText('content')->comment('양식 본문');
            $table->string('content_mode', 8)->default('text')->comment('본문 형태 (text: 일반 글자, html: HTML)');
            $table->boolean('is_default')->default(false)->comment('기본 양식 여부 (게시판당 최대 1개)');
            $table->boolean('is_active')->default(true)->comment('사용 여부 (true: 사용, false: 미사용)');
            $table->unsignedInteger('sort_order')->default(0)->comment('표시 순서');
            $table->unsignedBigInteger('created_by')->nullable()->comment('생성자 회원 ID');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('수정자 회원 ID');
            $table->timestamps();

            $table->index(['board_id', 'is_active', 'sort_order'], 'board_post_templates_board_active_sort_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_post_templates');
    }
};
