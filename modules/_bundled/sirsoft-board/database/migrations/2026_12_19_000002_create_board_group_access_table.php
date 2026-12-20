<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 그룹 접근 명단 테이블을 만듭니다.
 *
 * 그룹의 접근 제한이 켜져 있을 때 그룹 게시판을 볼 수 있는 회원·역할 목록이다.
 * `subject_type` 은 `user`(회원 ID) 또는 `role`(역할 ID)이다. 다형 열이라 외래키를 걸 수 없어,
 * 회원·역할이 지워지면 리스너가 그 행을 지운다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_group_access')) {
            return;
        }

        Schema::create('board_group_access', function (Blueprint $table) {
            $table->id()->comment('접근 명단 행 ID');
            $table->foreignId('board_group_id')->comment('게시판 그룹 ID')->constrained('board_groups')->cascadeOnDelete();
            $table->string('subject_type', 10)->comment('대상 종류 (user: 회원, role: 역할)');
            $table->unsignedBigInteger('subject_id')->comment('대상 ID (회원 ID 또는 역할 ID)');
            $table->foreignId('created_by')->nullable()->comment('등록자 회원 ID')->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['board_group_id', 'subject_type', 'subject_id'], 'uq_board_group_access_subject');
            $table->index(['subject_type', 'subject_id'], 'idx_board_group_access_subject');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_group_access');
    }
};
