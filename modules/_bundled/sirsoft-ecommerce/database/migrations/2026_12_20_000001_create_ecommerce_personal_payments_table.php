<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 개인결제 테이블을 생성합니다.
 *
 * 운영자가 금액·내용을 정해 만든 결제 요청 한 건이다. 주문과 분리된 결제 건이며(상품·재고·쿠폰 없음),
 * payment_number 는 SequenceType::PERSONAL_PAYMENT(접두사 PP)로 채번되어 PG merchant_order_id 로도 쓰인다.
 * 고객은 link_token 으로 만든 주소로 로그인 없이 들어온다 — DB 에는 토큰의 sha256 해시만 조회 키로 두고,
 * 관리자 재복사용 원문은 암호화해 둔다(DB 가 유출돼도 해시로는 링크를 만들 수 없다).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_personal_payments')) {
            return;
        }

        Schema::create('ecommerce_personal_payments', function (Blueprint $table) {
            $table->id()->comment('개인결제 ID');
            $table->string('payment_number', 50)->unique('ecommerce_pp_payment_number_unique')->comment('개인결제 번호 (SequenceType::PERSONAL_PAYMENT, 접두사 PP = PG merchant_order_id)');
            $table->string('status', 30)->index('ecommerce_personal_payments_status_index')->comment('상태 (PersonalPaymentStatusEnum — pending: 결제 대기, waiting_deposit: 입금 대기, paid: 결제 완료, partial_refunded: 부분 환불, refunded: 환불 완료, expired: 기한 만료, cancelled: 취소)');
            $table->string('title', 200)->comment('결제 내용 (고객에게 보이는 이름, PG 상품명)');
            $table->text('content')->nullable()->comment('고객에게 보이는 상세 설명 (평문)');
            $table->decimal('amount', 15, 2)->comment('요청 금액');
            $table->char('currency', 3)->default('KRW')->comment('통화 코드 (사이트 기본 통화)');
            $table->string('tax_type', 20)->default('taxable')->comment('과세 구분 (taxable: 과세, tax_free: 면세)');
            $table->foreignId('user_id')->nullable()->comment('회원 받는 사람 ID (비회원이면 NULL)')
                ->constrained('users', 'id', DB::getTablePrefix().'ecommerce_pp_user_fk')->nullOnDelete();
            $table->string('recipient_name', 100)->comment('받는 사람 이름 (스냅숏)');
            $table->string('recipient_phone', 30)->comment('받는 사람 휴대폰 (스냅숏, 필수)');
            $table->string('recipient_email', 255)->nullable()->comment('받는 사람 이메일 (스냅숏, 선택)');
            $table->string('recipient_locale', 10)->nullable()->comment('알림 언어');
            $table->foreignId('order_id')->nullable()->comment('연결한 원 주문 ID (단독 개인결제면 NULL)')
                ->constrained('ecommerce_orders', 'id', DB::getTablePrefix().'ecommerce_pp_order_fk')->nullOnDelete();
            $table->json('allowed_payment_methods')->comment('허용 결제수단 id 배열');
            $table->dateTime('expires_at')->index('ecommerce_personal_payments_expires_at_index')->comment('결제 기한');
            $table->char('link_token_hash', 64)->unique('ecommerce_pp_link_token_hash_unique')->comment('결제 링크 토큰 sha256 (조회 키)');
            $table->text('link_token_encrypted')->comment('결제 링크 토큰 원문 (암호화, 관리자 재복사용)');
            $table->text('admin_memo')->nullable()->comment('관리 메모 (고객에게 보이지 않음)');
            $table->decimal('paid_amount', 15, 2)->default(0)->comment('결제 받은 금액 (포인트 포함)');
            $table->decimal('refunded_amount', 15, 2)->default(0)->comment('환불 누적액 (포인트 복원 포함)');
            $table->dateTime('paid_at')->nullable()->comment('결제 완료 시각');
            $table->dateTime('refunded_at')->nullable()->comment('마지막 환불 시각');
            $table->dateTime('cancelled_at')->nullable()->comment('결제 전 취소 시각');
            $table->dateTime('expired_at_marked')->nullable()->comment('기한 만료 처리 시각');
            $table->dateTime('payment_started_at')->nullable()->comment('마지막 결제 시작 시각 (결제 진행 중 판정)');
            $table->boolean('allow_mileage_use')->default(false)->comment('마일리지 사용 허용 여부');
            $table->decimal('mileage_earn_amount', 12, 2)->default(0)->comment('적립 예정 마일리지 (운영자 지정)');
            $table->decimal('mileage_used_amount', 12, 2)->default(0)->comment('사용한 마일리지 (보류 포함)');
            $table->decimal('mileage_earned_amount', 12, 2)->default(0)->comment('실제 적립한 마일리지');
            $table->decimal('mileage_earn_reclaimed_amount', 12, 2)->default(0)->comment('환불로 회수한 적립 마일리지');
            $table->decimal('mileage_use_restored_amount', 12, 2)->default(0)->comment('환불로 돌려준 사용 마일리지');
            $table->foreignId('created_by')->nullable()->comment('만든 관리자 ID')->constrained('users', 'id', DB::getTablePrefix().'ecommerce_pp_created_by_fk')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->comment('마지막으로 고친 관리자 ID')->constrained('users', 'id', DB::getTablePrefix().'ecommerce_pp_updated_by_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('created_at', 'ecommerce_personal_payments_created_at_index');
            $table->index('paid_at', 'ecommerce_personal_payments_paid_at_index');

            $table->comment('개인결제 (운영자가 만든 결제 요청)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_personal_payments');
    }
};
