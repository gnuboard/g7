<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 쿠폰 구역의 쿠폰 연결 표를 만듭니다.
 *
 * 쿠폰 구역에는 다운로드 쿠폰만 담습니다. 쿠폰 삭제 시 서비스가 연결을 지웁니다(외래 키 연쇄는 안전망).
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
        if (Schema::hasTable('ecommerce_exhibition_coupons')) {
            return;
        }

        Schema::create('ecommerce_exhibition_coupons', function (Blueprint $table) {
            $table->id()->comment('기획전 쿠폰 연결 ID');
            $table->foreignId('exhibition_id')->comment('기획전 ID')->constrained('ecommerce_exhibitions')->cascadeOnDelete();
            $table->foreignId('exhibition_section_id')->comment('쿠폰 구역 ID')->constrained('ecommerce_exhibition_sections')->cascadeOnDelete();
            $table->foreignId('coupon_id')->comment('다운로드 쿠폰 ID')->constrained('ecommerce_promotion_coupons')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->comment('구역 안 진열 순서 (작을수록 앞)');
            $table->timestamps();

            $table->unique(['exhibition_section_id', 'coupon_id'], 'uq_ecexc_section_coupon');
            $table->index('coupon_id', 'idx_ecexcp_coupon_id');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibition_coupons', function (Blueprint $table) {
                $table->comment('기획전 쿠폰 연결');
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
        Schema::dropIfExists('ecommerce_exhibition_coupons');
    }
};
