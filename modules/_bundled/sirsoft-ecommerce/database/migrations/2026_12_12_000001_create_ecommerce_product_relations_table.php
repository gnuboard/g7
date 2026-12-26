<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 상품 관련상품 수동 지정 표를 만듭니다.
 *
 * 관리자 상품 수정 화면에서 직접 고른 관련상품과 진열 순서, 「서로 연결」(양방향) 여부를 둡니다.
 * 상품 삭제 시 서비스가 양쪽 줄을 명시적으로 지웁니다(외래 키 연쇄는 안전망).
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
        if (Schema::hasTable('ecommerce_product_relations')) {
            return;
        }

        Schema::create('ecommerce_product_relations', function (Blueprint $table) {
            $table->id()->comment('관련상품 지정 ID');
            $table->foreignId('product_id')->comment('기준 상품 ID')->constrained('ecommerce_products')->cascadeOnDelete();
            $table->foreignId('related_product_id')->comment('관련상품으로 지정한 상품 ID')->constrained('ecommerce_products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->comment('진열 순서 (0부터, 작을수록 앞)');
            $table->boolean('is_mutual')->default(false)->comment('서로 연결 여부 (1: 상대 상품에도 이 상품이 관련상품으로 붙음, 0: 이 상품에만)');
            $table->timestamps();

            $table->unique(['product_id', 'related_product_id'], 'uq_ecpr_product_related');
            $table->index('related_product_id', 'idx_ecpr_related_product_id');
            $table->index(['product_id', 'sort_order'], 'idx_ecpr_product_sort');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_product_relations', function (Blueprint $table) {
                $table->comment('상품 관련상품 수동 지정');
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
        Schema::dropIfExists('ecommerce_product_relations');
    }
};
