<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 쿠폰마다 상품 화면의 「쿠폰 적용가」에 넣을지 정하는 칸을 둔다 (기존 쿠폰은 넣는다).
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_promotion_coupons') || Schema::hasColumn('ecommerce_promotion_coupons', 'show_in_product_price')) {
            return;
        }

        Schema::table('ecommerce_promotion_coupons', function (Blueprint $table) {
            $table->boolean('show_in_product_price')->default(true)->comment('상품 화면 쿠폰 적용가에 반영');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_promotion_coupons') && Schema::hasColumn('ecommerce_promotion_coupons', 'show_in_product_price')) {
            Schema::table('ecommerce_promotion_coupons', fn (Blueprint $table) => $table->dropColumn('show_in_product_price'));
        }
    }
};
