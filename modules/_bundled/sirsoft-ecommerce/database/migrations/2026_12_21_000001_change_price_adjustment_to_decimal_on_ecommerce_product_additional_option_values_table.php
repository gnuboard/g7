<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 추가옵션 선택지 추가금을 소수 칸으로 바꾼다 — 기준 통화가 달러처럼 소수 통화면 1.25 가 1 로 잘리던 것을 막는다.
     *
     * 다른 상품 가격 칸(상품·옵션 가격, 2026_06_25_000001)과 같은 decimal(15, 2) 이다. 저장 값은 서비스가 기준 통화 자릿수로 반올림한다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_product_additional_option_values')) {
            return;
        }
        Schema::table('ecommerce_product_additional_option_values', function (Blueprint $table) {
            $table->decimal('price_adjustment', 15, 2)->default(0)->comment('추가금 (기본통화 기준, 0 이상)')->change();
        });
    }

    /**
     * 추가금 칸을 다시 정수로 되돌린다 — 소수부가 있던 값은 잘린다(소수 통화 데이터 손실 가능).
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_product_additional_option_values')) {
            return;
        }
        Schema::table('ecommerce_product_additional_option_values', function (Blueprint $table) {
            $table->bigInteger('price_adjustment')->default(0)->comment('추가금 (KRW 기준, 0 이상)')->change();
        });
    }
};
