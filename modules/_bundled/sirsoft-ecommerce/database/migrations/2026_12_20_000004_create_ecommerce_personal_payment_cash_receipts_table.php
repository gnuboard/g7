<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 개인결제 현금영수증 이력 테이블을 생성합니다.
 *
 * 주문용 `ecommerce_order_cash_receipts` 와 같은 열 모양이다(order_id 대신 personal_payment_id).
 * 「건당 활성 발급 1건」은 주문 테이블과 같은 파생 키 + UNIQUE 로 DB 가 강제한다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_personal_payment_cash_receipts')) {
            return;
        }

        Schema::create('ecommerce_personal_payment_cash_receipts', function (Blueprint $table) {
            $table->id()->comment('현금영수증 이력 ID');
            $table->foreignId('personal_payment_id')->comment('개인결제 ID')
                ->constrained('ecommerce_personal_payments', 'id', DB::getTablePrefix().'ecommerce_pp_cash_receipts_payment_fk')->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->comment('개인결제 거래 ID')
                ->constrained('ecommerce_personal_payment_transactions', 'id', DB::getTablePrefix().'ecommerce_pp_cash_receipts_transaction_fk')->nullOnDelete();
            $table->string('provider', 50)->comment('발급 공급자 (tosspayments, kginicis 등)');
            $table->string('receipt_key', 200)->nullable()->comment('공급자 영수증 키');
            $table->string('transaction_type', 20)->comment('거래 유형 (issue: 발급, cancel: 취소)');
            $table->string('receipt_type', 20)->comment('영수증 유형 (income: 소득공제, expense: 지출증빙)');
            $table->decimal('amount', 15, 2)->comment('발급/취소 금액');
            $table->decimal('tax_free_amount', 15, 2)->default(0)->comment('면세 금액');
            $table->string('identifier_masked', 50)->nullable()->comment('식별번호 (뒤 4자리 외 가림)');
            $table->text('receipt_url')->nullable()->comment('영수증 조회 주소');
            $table->string('issue_number', 50)->nullable()->comment('발급 번호');
            $table->string('issue_status', 20)->comment('발급 상태 (IN_PROGRESS: 처리 중, COMPLETED: 완료, FAILED: 실패)');
            $table->string('error_code', 100)->nullable()->comment('실패 코드');
            $table->text('error_message')->nullable()->comment('실패 문구');
            $table->dateTime('issued_at')->nullable()->comment('발급 시각');
            $table->dateTime('slot_released_at')->nullable()->comment('활성 발급 슬롯 해제 시각 (취소 완료 등)');
            $table->unsignedBigInteger('cancel_target_id')->nullable()->comment('취소 대상 발급 이력 ID (취소 행 전용)');
            $table->json('raw_response')->nullable()->comment('공급자 원응답 (민감키 가린 뒤 저장)');
            $table->timestamps();

            $table->unsignedBigInteger('active_issue_key')->nullable()
                ->virtualAs("CASE WHEN `transaction_type` = 'issue' AND `issue_status` IN ('IN_PROGRESS', 'COMPLETED') AND `slot_released_at` IS NULL THEN `personal_payment_id` ELSE NULL END")
                ->comment('건당 활성 발급 1건 강제용 파생 키');

            $table->index(['personal_payment_id', 'transaction_type'], 'ecommerce_pp_cash_receipts_payment_type_index');
            $table->unique('active_issue_key', 'ecommerce_pp_cash_receipts_active_issue_unique');

            $table->comment('개인결제 현금영수증 이력');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_personal_payment_cash_receipts');
    }
};
