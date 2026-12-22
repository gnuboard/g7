<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 기획전 할인(판매가 할인)을 둔다 — 기획전 기본 표(구역 null)와 상품 묶음 구역별 덮어쓰기.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_exhibition_discounts')) {
            return;
        }

        Schema::create('ecommerce_exhibition_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exhibition_id')->comment('기획전 ID')->constrained('ecommerce_exhibitions')->cascadeOnDelete();
            $table->foreignId('exhibition_section_id')->nullable()->comment('구역 ID (null = 기획전 기본)')
                // 자동 이름(60자)은 최대 접두사 6자를 더하면 식별자 한도 64자를 넘어 짧은 이름을 접두사와 함께 준다
                ->constrained('ecommerce_exhibition_sections', 'id', DB::getTablePrefix().'ecommerce_exh_discounts_section_fk')->cascadeOnDelete();
            $table->boolean('is_active')->default(false)->comment('할인 사용');
            $table->json('rates')->nullable()->comment('등급별 할인율 표 [{grade_id: null|int, rate}] (null = 기본 줄)');
            $table->string('period_mode', 16)->default('follow')->comment('할인 기간: follow(기획전 기간), custom(직접)');
            $table->timestamp('starts_at')->nullable()->comment('할인 시작 (custom)');
            $table->timestamp('ends_at')->nullable()->comment('할인 끝 (custom)');
            $table->json('conditions')->nullable()->comment('공통 할인 조건');
            $table->boolean('exclusive')->default(true)->comment('중복 적용 불가 (기본: 타임세일과 상호 배타)');
            $table->boolean('coupon_blocked')->default(false)->comment('쿠폰 사용 불가');
            $table->json('rounding')->nullable()->comment('통화별 끝자리');
            $table->timestamp('started_processed_at')->nullable()->comment('시작 부수효과 처리 시각');
            $table->timestamp('ended_processed_at')->nullable()->comment('종료 부수효과 처리 시각');
            $table->timestamps();

            $table->unique(['exhibition_id', 'exhibition_section_id'], 'ecommerce_exhibition_discounts_exh_section_unique');
            $table->comment('기획전 할인 (등급별 할인율 표, 구역 덮어쓰기)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_exhibition_discounts');
    }
};
