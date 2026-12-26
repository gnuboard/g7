<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 상품에 「등급할인 제외」와 등급 전용 판매(구매 가능 최소 등급·낮은 등급에게 보이는 방식)를 둔다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        if (! Schema::hasColumn('ecommerce_products', 'exclude_grade_discount')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->boolean('exclude_grade_discount')->default(false)->comment('등급 상시할인 제외 (예: 상품권)');
            });
        }
        if (! Schema::hasColumn('ecommerce_products', 'min_grade_id')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->unsignedBigInteger('min_grade_id')->nullable()->comment('구매 가능 최소 등급 ID (null = 제한 없음)');
            });
        }
        if (! Schema::hasColumn('ecommerce_products', 'grade_restriction_mode')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->string('grade_restriction_mode', 16)->default('visible_locked')
                    ->comment('낮은 등급에게: visible_locked(보이되 구매 불가), hidden(숨기기)');
            });
        }
        if (! Schema::hasIndex('ecommerce_products', 'ecommerce_products_min_grade_index')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->index('min_grade_id', 'ecommerce_products_min_grade_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }
        if (Schema::hasIndex('ecommerce_products', 'ecommerce_products_min_grade_index')) {
            Schema::table('ecommerce_products', fn (Blueprint $table) => $table->dropIndex('ecommerce_products_min_grade_index'));
        }
        $existing = array_values(array_filter(
            ['exclude_grade_discount', 'min_grade_id', 'grade_restriction_mode'],
            fn ($c) => Schema::hasColumn('ecommerce_products', $c)
        ));
        if ($existing !== []) {
            Schema::table('ecommerce_products', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
