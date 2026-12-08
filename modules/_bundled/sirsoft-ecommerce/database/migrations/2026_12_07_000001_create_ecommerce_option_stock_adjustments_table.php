<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 옵션 재고 외부 조정 멱등 표를 만듭니다.
 *
 * 공개 계약 `OptionStock::adjust()` 로 다른 확장이 옵션 재고를 증감할 때, 같은 멱등 키로 두 번 불러도 한 번만 반영하도록
 * 첫 결과를 남깁니다(공개 #174). 키는 호출 확장이 자기 식별자를 앞에 붙여 만들므로 단일 컬럼 UNIQUE 입니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_option_stock_adjustments')) {
            return;
        }

        Schema::create('ecommerce_option_stock_adjustments', function (Blueprint $table) {
            $table->id()->comment('조정 ID');
            $table->string('idempotency_key', 191)->unique('uq_ecosa_idempotency_key')->comment('멱등 키 (호출 확장 식별자를 앞에 붙인 값)');
            $table->unsignedBigInteger('product_option_id')->comment('조정한 상품 옵션 ID');
            $table->integer('delta')->comment('부호 있는 조정량');
            $table->string('reason', 100)->comment('호출 확장이 준 조정 사유');
            $table->integer('stock_after')->comment('조정 직후 옵션 재고');
            $table->timestamp('created_at')->nullable()->comment('조정 시각');

            $table->index('product_option_id', 'idx_ecosa_product_option_id');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_option_stock_adjustments', function (Blueprint $table) {
                $table->comment('옵션 재고 외부 조정 멱등 기록');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_option_stock_adjustments');
    }
};
