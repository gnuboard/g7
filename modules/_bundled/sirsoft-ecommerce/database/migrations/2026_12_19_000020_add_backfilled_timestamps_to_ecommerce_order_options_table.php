<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 1.5.0 업그레이드 백필이 채운 시각 칸을 주문상품에 표시한다 — 지연 적립이 백필 시각으로 적립금을 소급 지급하지 않게 한다.
     *
     * 000014 와 나눈 이유: 000014 를 이미 실행한 설치본에도 이 칸이 생기게 한다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_order_options') || Schema::hasColumn('ecommerce_order_options', 'backfilled_timestamps')) {
            return;
        }
        Schema::table('ecommerce_order_options', function (Blueprint $table) {
            $table->string('backfilled_timestamps', 32)->nullable()->comment('1.5.0 업그레이드 백필이 채운 시각 칸 (쉼표 구분: delivered_at, confirmed_at) — 지연 적립 소급 제외용');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_order_options') && Schema::hasColumn('ecommerce_order_options', 'backfilled_timestamps')) {
            Schema::table('ecommerce_order_options', fn (Blueprint $table) => $table->dropColumn('backfilled_timestamps'));
        }
    }
};
