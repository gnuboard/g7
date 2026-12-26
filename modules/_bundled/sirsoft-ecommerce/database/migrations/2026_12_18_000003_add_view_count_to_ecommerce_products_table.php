<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 상품 조회수를 둔다. 상품 상세를 볼 때 세고(검색봇 제외, 같은 회원·IP 는 24시간에 한 번) 「조회순」 정렬에 쓴다.
     * 기존 상품은 0 부터 센다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        if (! Schema::hasColumn('ecommerce_products', 'view_count')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->unsignedBigInteger('view_count')->default(0)->after('display_status')
                    ->comment('조회수 (같은 방문자는 24시간에 한 번, 검색봇 제외)');
            });
        }

        // 색인은 따로 가드한다 — 컬럼을 만든 뒤 여기서 멈췄다 다시 돌아도 이어서 만든다(MySQL 은 DDL 을 되돌리지 않는다)
        if (! Schema::hasIndex('ecommerce_products', 'ecommerce_products_view_count_index')) {
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->index('view_count', 'ecommerce_products_view_count_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_products') && Schema::hasColumn('ecommerce_products', 'view_count')) {
            if (Schema::hasIndex('ecommerce_products', 'ecommerce_products_view_count_index')) {
                Schema::table('ecommerce_products', function (Blueprint $table) {
                    $table->dropIndex('ecommerce_products_view_count_index');
                });
            }
            Schema::table('ecommerce_products', function (Blueprint $table) {
                $table->dropColumn('view_count');
            });
        }
    }
};
