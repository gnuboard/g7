<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 페이지 화면 노출 배치 테이블을 만든다.
     *
     * 운영자가 페이지를 사이트 화면의 자리(사용자 템플릿 확장점)에 올린 기록이다. 자리 키는 레지스트리에 등록되지 않은
     * 값도 남는다 — 자리를 더한 확장을 잠깐 꺼도 올린 목록이 사라지지 않게 FK·Enum 으로 묶지 않는다.
     */
    public function up(): void
    {
        if (Schema::hasTable('page_placements')) {
            return;
        }

        Schema::create('page_placements', function (Blueprint $table) {
            $table->id()->comment('배치 ID');
            $table->string('position', 50)->comment('노출 자리 키 (사용자 템플릿 확장점 이름, 등록되지 않은 값도 남는다)');
            $table->foreignId('page_id')->comment('노출할 페이지 ID')->constrained('pages')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->comment('자리 안 순서 (작을수록 앞)');
            $table->boolean('is_active')->default(true)->comment('노출 여부 (true: 사이트에 보임, false: 꺼 둠)');
            $table->boolean('show_title')->default(false)->comment('제목 보이기 (true: 보임, false: 숨김)');
            $table->boolean('show_more_link')->default(false)->comment('더 보기 링크 (true: 보임, false: 숨김)');
            $table->unsignedSmallInteger('max_height')->nullable()->comment('접는 높이(px), null 이면 제한 없음');
            $table->string('empty_locale', 10)->default('hide')->comment('현재 언어 본문이 빌 때 처리 (hide: 숨김, fallback: 사이트 기본 언어로 대신)');
            $table->unsignedBigInteger('created_by')->nullable()->comment('올린 사람 ID');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('마지막으로 바꾼 사람 ID');
            $table->timestamps();

            $table->unique(['position', 'page_id'], 'page_placements_position_page_unique');
            $table->index(['position', 'is_active', 'sort_order'], 'page_placements_position_active_sort_index');
            $table->index('created_by');
            $table->index('updated_by');

            // 회원을 지워도 배치는 남기고 올린 사람만 비운다 (형제 테이블 pages 와 같은 방침)
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        if (DB::getDriverName() == 'mysql') {
            Schema::table('page_placements', function (Blueprint $table) {
                $table->comment('페이지 화면 노출 배치');
            });
        }
    }

    /**
     * 마이그레이션 롤백
     */
    public function down(): void
    {
        if (Schema::hasTable('page_placements')) {
            Schema::dropIfExists('page_placements');
        }
    }
};
