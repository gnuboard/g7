<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 표를 만듭니다.
 *
 * 기획전 하나는 머리 정보(제목·부제·기간·조회수)와 배너, 운영자가 쌓는 구역 목록(별도 표)으로 이루어집니다.
 */
return new class extends Migration
{
    /**
     * 표를 만듭니다 (이미 있으면 건너뜁니다).
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_exhibitions')) {
            return;
        }

        Schema::create('ecommerce_exhibitions', function (Blueprint $table) {
            $table->id()->comment('기획전 ID');
            $table->string('slug', 100)->unique('uq_ecex_slug')->comment('주소 식별자 (영소문자·숫자·하이픈)');
            $table->foreignId('exhibition_category_id')->nullable()->comment('기획전 분류 ID (null: 분류 없음)')->constrained('ecommerce_exhibition_categories')->nullOnDelete();
            $table->text('title')->comment('제목 (다국어 JSON)');
            $table->text('subtitle')->nullable()->comment('부제 한 줄 (다국어 JSON)');
            $table->dateTime('starts_at')->nullable()->comment('시작 일시 (null: 즉시)');
            $table->dateTime('ends_at')->nullable()->comment('종료 일시 (null: 상시)');
            $table->string('after_end', 20)->default('show_ended')->comment('종료 후 처리 (show_ended: 종료 표시로 남김, hide: 숨김)');
            $table->boolean('is_visible')->default(true)->comment('노출 여부 (1: 노출, 0: 숨김)');
            $table->unsignedBigInteger('view_count')->default(0)->comment('조회수 (같은 방문자는 24시간에 한 번)');
            $table->unsignedInteger('style_version')->default(0)->comment('본문 스타일 파일 판 번호 (스타일이 바뀌면 +1)');
            $table->foreignId('created_by')->nullable()->comment('등록자 회원 ID')->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_visible', 'starts_at', 'ends_at'], 'idx_ecex_visible_period');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibitions', function (Blueprint $table) {
                $table->comment('기획전');
            });
        }
    }

    /**
     * 표를 지웁니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_exhibitions');
    }
};
