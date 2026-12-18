<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 분류의 판매자 이메일(상품의 판매자 이메일이 비었을 때 쓰는 주소)과 새 상품 옵션의 기본 재고.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_categories')) {
            return;
        }

        Schema::table('ecommerce_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_categories', 'seller_email')) {
                $table->string('seller_email', 255)->nullable()->after('slug')
                    ->comment('판매자 이메일 (상품의 판매자 이메일이 비었을 때 쓴다)');
            }
            if (! Schema::hasColumn('ecommerce_categories', 'default_stock_quantity')) {
                $table->unsignedInteger('default_stock_quantity')->nullable()->after('seller_email')
                    ->comment('새 상품 옵션의 기본 재고 (비면 1)');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_categories')) {
            return;
        }

        foreach (['default_stock_quantity', 'seller_email'] as $column) {
            if (Schema::hasColumn('ecommerce_categories', $column)) {
                Schema::table('ecommerce_categories', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
