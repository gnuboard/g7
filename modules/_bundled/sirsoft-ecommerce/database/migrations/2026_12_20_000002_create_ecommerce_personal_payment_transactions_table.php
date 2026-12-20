<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 개인결제 거래(결제 시도) 테이블을 생성합니다.
 *
 * 결제 시작마다 1행이 생기고, 성공한 시도는 한 건에 최대 1행만 paid 가 된다. transaction_id UNIQUE 가
 * PG 재통보 멱등의 축이다. 포인트(마일리지)는 시도마다 보류한 양을 mileage_amount 에 남기고,
 * PG·무통장으로 받을 몫은 pg_amount 다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_personal_payment_transactions')) {
            return;
        }

        Schema::create('ecommerce_personal_payment_transactions', function (Blueprint $table) {
            $table->id()->comment('개인결제 거래 ID');
            $table->foreignId('personal_payment_id')->comment('개인결제 ID')
                ->constrained('ecommerce_personal_payments', 'id', DB::getTablePrefix().'ecommerce_pp_tx_payment_fk')->cascadeOnDelete();
            $table->string('payment_method', 30)->comment('결제수단 id (card, bank, vbank, dbank, phone, mileage, 간편결제 id)');
            $table->string('pg_provider', 50)->nullable()->comment('PG id (무통장 manual, 마일리지 전액 none)');
            $table->string('status', 30)->comment('거래 상태 (in_progress: 결제창 진행, waiting_deposit: 입금 대기, paid: 결제 완료, failed: 실패, cancelled: 취소, expired: 기한 만료)');
            $table->decimal('amount', 15, 2)->comment('이 시도의 요청 금액 (포인트 포함)');
            $table->decimal('pg_amount', 15, 2)->default(0)->comment('PG·무통장으로 받을 금액 (요청 금액 − 포인트)');
            $table->decimal('mileage_amount', 12, 2)->default(0)->comment('이 시도에 보류한 마일리지');
            $table->string('transaction_id', 100)->nullable()->unique('ecommerce_pp_tx_transaction_id_unique')->comment('PG 거래 ID (멱등 축)');
            $table->string('approval_number', 50)->nullable()->comment('승인 번호');
            $table->string('card_name', 50)->nullable()->comment('카드사');
            $table->string('card_number_masked', 30)->nullable()->comment('가린 카드 번호');
            $table->unsignedSmallInteger('installment_months')->nullable()->comment('할부 개월');
            $table->string('vbank_name', 50)->nullable()->comment('가상계좌 은행');
            $table->string('vbank_number', 50)->nullable()->comment('가상계좌 번호');
            $table->string('vbank_holder', 100)->nullable()->comment('가상계좌 예금주');
            $table->dateTime('vbank_due_at')->nullable()->comment('입금 기한');
            $table->string('depositor_name', 100)->nullable()->comment('입금자명 (무통장)');
            $table->json('deposit_bank_account')->nullable()->comment('안내한 입금 계좌 스냅숏 (무통장)');
            $table->text('receipt_url')->nullable()->comment('PG 영수증 주소');
            $table->string('pg_error_code', 100)->nullable()->comment('PG 오류 코드');
            $table->text('pg_error_message')->nullable()->comment('PG 오류 문구');
            $table->json('raw_response')->nullable()->comment('PG 원응답 (민감값 제외)');
            $table->json('cash_receipt_request')->nullable()->comment('고객이 신청한 현금영수증 (유형·식별 종류·가린 식별번호·암호화한 식별번호 — 입금 확정 때 자동 발급과 부분 환불 재발급에 쓴다)');
            $table->dateTime('paid_at')->nullable()->comment('결제 완료 시각');
            $table->dateTime('cancelled_at')->nullable()->comment('취소 시각');
            $table->timestamps();

            $table->index(['personal_payment_id', 'status'], 'ecommerce_pp_transactions_payment_status_index');
            $table->index('paid_at', 'ecommerce_pp_transactions_paid_at_index');

            $table->comment('개인결제 거래 (결제 시도)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_personal_payment_transactions');
    }
};
