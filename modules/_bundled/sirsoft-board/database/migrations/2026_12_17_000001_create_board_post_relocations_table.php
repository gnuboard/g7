<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시글 이동·복사 기록 테이블(board_post_relocations)을 만듭니다.
 *
 * 글을 다른 게시판으로 옮기거나 복사할 때 원글과 함께 간 답변글마다 한 행을 남깁니다. 글 보기의 「어디서 · 언제 · 누가」
 * 표시와, 옮기기 전 주소로 들어온 방문자를 새 주소로 보내는 판정이 이 테이블을 씁니다.
 * 원 게시판이 지워져도 기록은 남습니다(이름과 슬러그 사본을 함께 저장합니다).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_post_relocations')) {
            return;
        }

        Schema::create('board_post_relocations', function (Blueprint $table) {
            $table->id()->comment('이동·복사 기록 ID');
            $table->string('action', 10)->comment('처리 종류 (move: 이동, copy: 복사)');
            $table->unsignedBigInteger('post_id')->comment('기록이 붙는 게시글 ID (이동: 옮겨진 글, 복사: 복사본)');
            $table->unsignedBigInteger('source_post_id')->nullable()->comment('복사 원본 게시글 ID (이동이면 null)');
            $table->foreignId('from_board_id')
                ->nullable()
                ->comment('원 게시판 ID (게시판이 지워지면 null)')
                ->constrained('boards')
                ->nullOnDelete();
            $table->string('from_board_slug')->comment('처리 당시 원 게시판 슬러그');
            $table->text('from_board_name')->comment('처리 당시 원 게시판 이름 (다국어 JSON)');
            $table->unsignedBigInteger('to_board_id')->comment('대상 게시판 ID');
            $table->unsignedBigInteger('actor_id')->nullable()->comment('처리한 회원 ID');
            $table->string('actor_name')->comment('처리 당시 표시 이름');
            $table->timestamp('created_at')->nullable()->comment('처리 시각');

            $table->index(['post_id', 'id'], 'board_post_relocations_post_index');
            $table->index(['from_board_id', 'post_id', 'action'], 'board_post_relocations_from_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_post_relocations');
    }
};
