<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 개인결제 환불 테이블을 생성합니다. (환불 1회당 1행 — 부분 환불을 여러 번 나눌 수 있다)
 *
 * refund_number(RF 채번)가 PG 부분 취소의 멱등 키다. 같은 요청을 다시 보내면 같은 행으로 끝난다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_personal_payment_refunds')) {
            return;
        }

        Schema::create('ecommerce_personal_payment_refunds', function (Blueprint $table) {
            $table->id()->comment('개인결제 환불 ID');
            $table->foreignId('personal_payment_id')->comment('개인결제 ID')
                ->constrained('ecommerce_personal_payments', 'id', DB::getTablePrefix().'ecommerce_pp_refunds_payment_fk')->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->comment('환불 대상 거래 ID (ecommerce_personal_payment_transactions)')
                ->constrained('ecommerce_personal_payment_transactions', 'id', DB::getTablePrefix().'ecommerce_pp_refunds_transaction_fk')->nullOnDelete();
            $table->string('refund_number', 50)->unique('ecommerce_pp_refunds_number_unique')->comment('환불 번호 (SequenceType::REFUND, 멱등 키)');
            $table->decimal('amount', 15, 2)->comment('환불 금액 (PG·송금 몫 + 마일리지 복원 몫)');
            $table->decimal('pg_amount', 15, 2)->default(0)->comment('PG 취소·송금 금액');
            $table->decimal('mileage_restore_amount', 12, 2)->default(0)->comment('이 환불로 돌려준 사용 마일리지');
            $table->decimal('mileage_earn_reclaim_amount', 12, 2)->default(0)->comment('이 환불로 회수한 적립 마일리지');
            $table->string('reason', 500)->nullable()->comment('환불 사유');
            $table->string('method', 30)->comment('환불 방식 (pg: PG 취소, manual_transfer: 수동 송금, mileage: 마일리지 복원만)');
            $table->string('status', 20)->comment('상태 (pending: 처리 중, completed: 완료, failed: 실패)');
            $table->string('refund_bank_name', 50)->nullable()->comment('환불 은행 (수동 송금)');
            $table->text('refund_bank_account')->nullable()->comment('환불 계좌 번호 (암호화)');
            $table->string('refund_bank_holder', 100)->nullable()->comment('환불 예금주');
            $table->string('pg_transaction_id', 100)->nullable()->comment('PG 취소 거래 ID');
            $table->string('pg_error_code', 100)->nullable()->comment('PG 오류 코드');
            $table->text('pg_error_message')->nullable()->comment('PG 오류 문구');
            $table->foreignId('processed_by')->nullable()->comment('처리한 관리자 ID')->constrained('users', 'id', DB::getTablePrefix().'ecommerce_pp_refunds_processed_by_fk')->nullOnDelete();
            $table->dateTime('refunded_at')->nullable()->comment('환불 완료 시각');
            $table->timestamps();

            $table->index(['personal_payment_id', 'status'], 'ecommerce_pp_refunds_payment_status_index');
            $table->index('refunded_at', 'ecommerce_pp_refunds_refunded_at_index');

            $table->comment('개인결제 환불');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_personal_payment_refunds');
    }
};
