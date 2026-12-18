<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 상품에 제조사·원산지·모델명 칸을 둔다(그누보드5 `it_maker`·`it_origin`·`it_model`). 상품정보제공고시 값과 달리
     * 구조화된 값이라 상품 상세·검색·구조화 데이터에 쓴다. 기존 상품은 비어 있다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        Schema::table('ecommerce_products', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_products', 'manufacturer')) {
                $table->string('manufacturer', 100)->nullable()->after('hs_code')->comment('제조사');
            }
            if (! Schema::hasColumn('ecommerce_products', 'origin')) {
                $table->string('origin', 100)->nullable()->after('manufacturer')->comment('원산지');
            }
            if (! Schema::hasColumn('ecommerce_products', 'model_name')) {
                $table->string('model_name', 100)->nullable()->after('origin')->comment('모델명');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        Schema::table('ecommerce_products', function (Blueprint $table) {
            foreach (['model_name', 'origin', 'manufacturer'] as $column) {
                if (Schema::hasColumn('ecommerce_products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
