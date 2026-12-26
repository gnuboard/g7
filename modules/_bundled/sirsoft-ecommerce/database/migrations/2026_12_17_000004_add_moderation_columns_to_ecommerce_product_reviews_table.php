<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 사용후기 승인 — 반려 사유와 관리자가 상태를 바꾼 시각.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_product_reviews')) {
            return;
        }

        Schema::table('ecommerce_product_reviews', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_product_reviews', 'reject_reason')) {
                $table->string('reject_reason', 500)->nullable()->after('status')
                    ->comment('반려 사유 (반려 상태일 때만)');
            }
            if (! Schema::hasColumn('ecommerce_product_reviews', 'moderated_at')) {
                $table->timestamp('moderated_at')->nullable()->after('reject_reason')
                    ->comment('관리자가 상태를 바꾼 시각');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_product_reviews')) {
            return;
        }

        foreach (['moderated_at', 'reject_reason'] as $column) {
            if (Schema::hasColumn('ecommerce_product_reviews', $column)) {
                Schema::table('ecommerce_product_reviews', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
