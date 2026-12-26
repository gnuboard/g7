<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 분류 안 상품 수동 정렬 표를 만듭니다.
 *
 * 분류 화면 「기본순」에서 맨 앞에 세울 상품과 그 순서를 분류마다 둡니다. 지정하지 않은 상품은 최신순으로 뒤를 잇습니다.
 * 상품·분류 삭제 시 서비스가 줄을 명시적으로 지웁니다(외래 키 연쇄는 안전망).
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
        if (Schema::hasTable('ecommerce_category_product_orders')) {
            return;
        }

        Schema::create('ecommerce_category_product_orders', function (Blueprint $table) {
            $table->id()->comment('분류 상품 순서 ID');
            $table->foreignId('category_id')->comment('순서를 정한 분류 ID')->constrained('ecommerce_categories')->cascadeOnDelete();
            $table->foreignId('product_id')->comment('앞에 세울 상품 ID')->constrained('ecommerce_products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->comment('진열 순서 (0부터, 작을수록 앞)');
            $table->timestamps();

            $table->unique(['category_id', 'product_id'], 'uq_eccpo_category_product');
            $table->index(['category_id', 'sort_order'], 'idx_eccpo_category_sort');
            $table->index('product_id', 'idx_eccpo_product_id');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_category_product_orders', function (Blueprint $table) {
                $table->comment('분류 안 상품 수동 정렬');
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
        Schema::dropIfExists('ecommerce_category_product_orders');
    }
};
