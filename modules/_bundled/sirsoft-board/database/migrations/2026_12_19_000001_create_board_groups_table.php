<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 그룹 테이블을 만듭니다.
 *
 * 게시판을 묶어 그룹 메인 화면·그룹 관리자 위임·그룹 접근 제한을 적용하는 단위다.
 * 게시판은 그룹 하나에만 속한다(`boards.board_group_id`). 그룹 slug 는 만든 뒤 바꾸지 않는다 —
 * 그룹 관리자 역할 식별자(`sirsoft-board.groups.{slug}.admin`)가 slug 를 쓴다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_groups')) {
            return;
        }

        Schema::create('board_groups', function (Blueprint $table) {
            $table->id()->comment('게시판 그룹 ID');
            $table->string('slug', 50)->unique()->comment('그룹 주소(slug) — 그룹 메인 /boards/group/{slug}, 만든 뒤 변경 불가');
            $table->text('name')->comment('그룹 이름 (다국어 JSON)');
            $table->mediumText('description')->nullable()->comment('그룹 설명 (다국어 JSON, HTML 불가)');
            $table->unsignedInteger('display_order')->default(0)->comment('표시 순서 (오름차순)');
            $table->boolean('is_active')->default(true)->comment('사용 여부 — 끄면 그룹 메인·그룹 묶음 표시만 끈다(접근 제한·위임은 유지)');
            $table->boolean('use_access_restriction')->default(false)->comment('접근 제한 사용 여부 — 켜면 접근 명단의 회원·역할만 그룹 게시판을 본다');
            $table->foreignId('created_by')->nullable()->comment('생성자 회원 ID')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->comment('최종 수정자 회원 ID')->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'display_order'], 'idx_board_groups_active_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_groups');
    }
};
