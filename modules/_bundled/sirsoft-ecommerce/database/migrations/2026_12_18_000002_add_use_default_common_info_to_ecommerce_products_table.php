<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 상품 공통정보의 「기본값 따라가기」를 저장한다. 켜 둔 상품은 상세가 그때그때의 기본 공통정보를 보인다.
     * 종전에는 켤 때의 공통정보 번호만 저장돼, 기본값을 바꿔도 상품은 옛 공통정보를 보였다. 기존 상품은 꺼진 값(종전 동작)이다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        Schema::table('ecommerce_products', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_products', 'use_default_common_info')) {
                $table->boolean('use_default_common_info')->default(false)->after('common_info_id')
                    ->comment('공통정보 기본값 따라가기 (켜면 그때그때의 기본 공통정보를 보인다)');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_products') && Schema::hasColumn('ecommerce_products', 'use_default_common_info')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->dropColumn('use_default_common_info');
            });
        }
    }
};
