<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 장바구니에 담을 때의 판매가 할인 후 단가를 둔다 — 세일이 끝나 가격이 바뀌면 장바구니에 알린다.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_carts') && ! Schema::hasColumn('ecommerce_carts', 'quoted_unit_price')) {
            Schema::table('ecommerce_carts', function (Blueprint $table) {
                $table->decimal('quoted_unit_price', 15, 2)->nullable()->comment('담을 때의 판매가 할인 후 단가');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_carts') && Schema::hasColumn('ecommerce_carts', 'quoted_unit_price')) {
            Schema::table('ecommerce_carts', fn (Blueprint $table) => $table->dropColumn('quoted_unit_price'));
        }
    }
};
