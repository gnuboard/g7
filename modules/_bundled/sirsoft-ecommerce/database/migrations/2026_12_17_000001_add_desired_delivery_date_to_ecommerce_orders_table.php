<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 주문서에서 고른 희망배송일을 주문 행에 둔다(목록·내보내기가 조인 없이 읽는다). 기존 주문은 비어 있다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_orders')) {
            return;
        }

        Schema::table('ecommerce_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_orders', 'desired_delivery_date')) {
                $table->date('desired_delivery_date')->nullable()->after('ordered_at')
                    ->comment('희망배송일');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_orders')) {
            return;
        }

        foreach (['desired_delivery_date'] as $column) {
            if (Schema::hasColumn('ecommerce_orders', $column)) {
                Schema::table('ecommerce_orders', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
