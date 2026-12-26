<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 상품 묶음의 상품 연결 표를 만듭니다.
 *
 * 순수 피벗이 아니라 id 를 가진 독립 행입니다 — 나중에 기획전 할인 정책을 이 연결에 붙일 수 있게 둡니다.
 * 같은 상품을 여러 묶음에 넣을 수 있고, 한 묶음 안에서는 한 번만 들어갑니다.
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
        if (Schema::hasTable('ecommerce_exhibition_products')) {
            return;
        }

        Schema::create('ecommerce_exhibition_products', function (Blueprint $table) {
            $table->id()->comment('기획전 상품 연결 ID');
            $table->foreignId('exhibition_id')->comment('기획전 ID')->constrained('ecommerce_exhibitions')->cascadeOnDelete();
            $table->foreignId('exhibition_section_id')->comment('상품 묶음 구역 ID')->constrained('ecommerce_exhibition_sections', 'id', DB::getTablePrefix().'ecommerce_exhibition_products_section_fk')->cascadeOnDelete();
            $table->foreignId('product_id')->comment('상품 ID')->constrained('ecommerce_products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->comment('묶음 안 진열 순서 (작을수록 앞)');
            $table->timestamps();

            $table->unique(['exhibition_section_id', 'product_id'], 'uq_ecexp_section_product');
            $table->index(['exhibition_section_id', 'sort_order'], 'idx_ecexp_section_sort');
            $table->index('product_id', 'idx_ecexp_product_id');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibition_products', function (Blueprint $table) {
                $table->comment('기획전 상품 연결');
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
        Schema::dropIfExists('ecommerce_exhibition_products');
    }
};
