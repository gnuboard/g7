<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 타임세일(판매가 할인)을 둔다 — 세일 본체, 세일 상품(세일가·율·한정 수량), 시작 알림 신청.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_time_sales')) {
            Schema::create('ecommerce_time_sales', function (Blueprint $table) {
                $table->id();
                $table->json('name')->comment('세일 이름 (다국어)');
                $table->json('description')->nullable()->comment('설명 (다국어)');
                $table->timestamp('starts_at')->nullable()->comment('시작 일시');
                $table->timestamp('ends_at')->nullable()->comment('종료 일시');
                $table->boolean('is_visible')->default(true)->comment('노출');
                $table->string('discount_type', 16)->default('price')->comment('상품 기본 방식: price(세일가), rate(할인율)');
                $table->json('grade_rates')->nullable()->comment('등급별 추가 할인율 [{grade_id, rate}]');
                $table->json('conditions')->nullable()->comment('공통 할인 조건');
                $table->boolean('exclusive')->default(true)->comment('중복 적용 불가 (기본: 기획전과 상호 배타)');
                $table->boolean('coupon_blocked')->default(false)->comment('쿠폰 사용 불가');
                $table->string('quota_mode', 16)->default('none')->comment('수량: none(제한 없음), limited(한정 수량)');
                $table->string('sold_out_action', 16)->default('end_sale')->comment('소진 시: end_sale(세일 종료), regular_price(원래 가격 판매)');
                $table->unsignedInteger('per_user_limit')->nullable()->comment('1인 구매 한도 (개)');
                $table->boolean('allow_guest')->default(true)->comment('비회원 구매 허용');
                $table->json('badge_text')->nullable()->comment('배지 문구 (다국어)');
                $table->boolean('notify_enabled')->default(true)->comment('시작 알림 신청 받기');
                $table->timestamp('started_processed_at')->nullable()->comment('시작 부수효과 처리 시각');
                $table->timestamp('ended_processed_at')->nullable()->comment('종료 부수효과 처리 시각');
                $table->json('rounding')->nullable()->comment('통화별 끝자리');
                $table->unsignedBigInteger('created_by')->nullable()->comment('등록자 회원 ID');
                $table->timestamps();
                $table->softDeletes();

                $table->index(['starts_at', 'ends_at'], 'ecommerce_time_sales_period_index');
                $table->comment('타임세일');
            });
        }

        if (! Schema::hasTable('ecommerce_time_sale_products')) {
            Schema::create('ecommerce_time_sale_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('time_sale_id')->comment('타임세일 ID')->constrained('ecommerce_time_sales')->cascadeOnDelete();
                $table->foreignId('product_id')->comment('상품 ID')->constrained('ecommerce_products')->cascadeOnDelete();
                $table->decimal('sale_price', 15, 2)->nullable()->comment('세일가 (상품 판매가 대신)');
                $table->decimal('discount_rate', 5, 2)->nullable()->comment('할인율 (%)');
                $table->unsignedInteger('quota')->nullable()->comment('세일 전용 수량');
                $table->unsignedInteger('sort_order')->default(0)->comment('정렬 순서');
                $table->timestamps();

                $table->unique(['time_sale_id', 'product_id'], 'ecommerce_time_sale_products_sale_product_unique');
                $table->index('product_id', 'ecommerce_time_sale_products_product_index');
                $table->comment('타임세일 상품');
            });
        }

        if (! Schema::hasTable('ecommerce_time_sale_subscriptions')) {
            Schema::create('ecommerce_time_sale_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('time_sale_id')->comment('타임세일 ID')->constrained('ecommerce_time_sales')->cascadeOnDelete();
                $table->foreignId('user_id')->comment('회원 ID')->constrained('users')->cascadeOnDelete();
                $table->timestamp('notified_at')->nullable()->comment('시작 알림 보낸 시각');
                $table->timestamp('created_at')->nullable()->comment('신청 시각');

                $table->unique(['time_sale_id', 'user_id'], 'ecommerce_time_sale_subscriptions_sale_user_unique');
                $table->comment('타임세일 시작 알림 신청');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_time_sale_subscriptions');
        Schema::dropIfExists('ecommerce_time_sale_products');
        Schema::dropIfExists('ecommerce_time_sales');
    }
};
