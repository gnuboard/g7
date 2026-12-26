<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 타임세일 상품 줄에 정액 할인과 최대 할인액을 둔다.
     *
     * - `discount_amount`: 상품 1개당 정액 할인 (세일 방식 `fixed`). 수량만큼 곱하고 줄 합계(옵션 단가 × 수량)를 넘지 않는다.
     * - `max_discount_amount`: 이 상품이 주문 한 건에서 받는 세일 할인 합계의 상한 (율·정액, 같은 상품의 옵션 줄을 함께 본다). 비우면 무제한.
     *
     * 세일 방식 문자열 `ecommerce_time_sales.discount_type` 은 새 값 `fixed` 를 그대로 받는다(문자열 컬럼).
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_time_sale_products')) {
            return;
        }

        if (! Schema::hasColumn('ecommerce_time_sale_products', 'discount_amount')) {
            Schema::table('ecommerce_time_sale_products', function (Blueprint $table) {
                $table->decimal('discount_amount', 15, 2)->nullable()->after('discount_rate')->comment('정액 할인 (상품 1개당)');
            });
        }
        if (! Schema::hasColumn('ecommerce_time_sale_products', 'max_discount_amount')) {
            Schema::table('ecommerce_time_sale_products', function (Blueprint $table) {
                $table->decimal('max_discount_amount', 15, 2)->nullable()->after('discount_amount')->comment('최대 할인액 (상품별 주문 1건, null = 무제한)');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_time_sale_products')) {
            return;
        }
        $existing = array_values(array_filter(
            ['discount_amount', 'max_discount_amount'],
            fn ($c) => Schema::hasColumn('ecommerce_time_sale_products', $c)
        ));
        if ($existing !== []) {
            Schema::table('ecommerce_time_sale_products', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
