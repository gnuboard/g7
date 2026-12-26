<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 타임세일 상품 줄마다 할인 방식을 고르게 한다.
     *
     * - `discount_type`: 줄 할인 방식 price(세일가)·rate(정율)·fixed(1개당 정액). null 이면 세일 방식
     *   (`ecommerce_time_sales.discount_type`)을 따른다 — 기존 줄은 백필 없이 null 로 남아 종전과 같게 계산된다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_time_sale_products') || Schema::hasColumn('ecommerce_time_sale_products', 'discount_type')) {
            return;
        }

        Schema::table('ecommerce_time_sale_products', function (Blueprint $table) {
            $table->string('discount_type', 16)->nullable()->after('product_id')->comment('줄 할인 방식: price(세일가)·rate(정율)·fixed(1개당 정액), null = 세일 방식');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_time_sale_products') && Schema::hasColumn('ecommerce_time_sale_products', 'discount_type')) {
            Schema::table('ecommerce_time_sale_products', fn (Blueprint $table) => $table->dropColumn('discount_type'));
        }
    }
};
