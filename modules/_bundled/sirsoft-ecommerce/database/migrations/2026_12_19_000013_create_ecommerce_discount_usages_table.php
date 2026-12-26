<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 할인 사용 원장을 둔다 — 회원별 월 한도·타임세일 한정 수량·1인 한도의 금전 판정 근거(캐시 아님).
     * 주문 생성 때 active, 취소·반품 확정·결제대기 자동취소 때 released.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_discount_usages')) {
            return;
        }

        Schema::create('ecommerce_discount_usages', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32)->comment('원장 종류: member_month_cap, timesale_quota, timesale_per_user');
            $table->string('rule_type', 32)->comment('규칙 종류: timesale, exhibition, grade');
            $table->unsignedBigInteger('rule_id')->comment('규칙 ID');
            $table->unsignedBigInteger('product_id')->nullable()->comment('상품 ID');
            $table->unsignedBigInteger('user_id')->nullable()->comment('회원 ID');
            $table->string('guest_key', 64)->nullable()->comment('비회원 식별 (주문 이메일 해시)');
            $table->unsignedBigInteger('order_id')->comment('주문 ID');
            $table->unsignedBigInteger('order_option_id')->nullable()->comment('주문상품 ID');
            $table->unsignedInteger('quantity')->default(0)->comment('수량');
            $table->decimal('amount', 15, 2)->default(0)->comment('할인 금액');
            $table->string('period_key', 7)->nullable()->comment('월 키 (YYYY-MM)');
            $table->string('status', 16)->default('active')->comment('상태: active, released');
            $table->timestamps();

            $table->index(['kind', 'rule_id', 'status'], 'ecommerce_discount_usages_kind_rule_index');
            $table->index(['kind', 'user_id', 'period_key', 'status'], 'ecommerce_discount_usages_kind_user_index');
            $table->index('order_id', 'ecommerce_discount_usages_order_index');
            $table->comment('할인 사용 원장 (월 한도·한정 수량·1인 한도)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_discount_usages');
    }
};
