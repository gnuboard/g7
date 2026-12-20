<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 마일리지 거래에 개인결제 연결 컬럼을 더합니다.
 *
 * 개인결제 적립·사용·사용 복원·적립 회수 거래가 어느 개인결제(와 어느 환불)의 것인지 남긴다 —
 * 적립은 건당 1회, 회수·복원은 환불 행당 1회라는 멱등 판정의 근거다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_mileage_transactions')) {
            return;
        }

        if (! Schema::hasColumn('ecommerce_mileage_transactions', 'personal_payment_id')) {
            Schema::table('ecommerce_mileage_transactions', function (Blueprint $table) {
                $table->foreignId('personal_payment_id')->nullable()->comment('개인결제 ID')
                    ->constrained('ecommerce_personal_payments', 'id', DB::getTablePrefix().'ecommerce_mileage_tx_pp_fk')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('ecommerce_mileage_transactions', 'personal_payment_refund_id')) {
            Schema::table('ecommerce_mileage_transactions', function (Blueprint $table) {
                $table->unsignedBigInteger('personal_payment_refund_id')->nullable()->comment('개인결제 환불 ID (회수·복원 멱등 기준)');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_mileage_transactions')) {
            return;
        }

        if (Schema::hasColumn('ecommerce_mileage_transactions', 'personal_payment_id')) {
            Schema::table('ecommerce_mileage_transactions', function (Blueprint $table) {
                if (($foreignKey = $this->foreignKeyName('ecommerce_mileage_transactions', 'ecommerce_mileage_tx_pp_fk')) !== null) {
                    $table->dropForeign($foreignKey);
                }
                $table->dropColumn('personal_payment_id');
            });
        }

        if (Schema::hasColumn('ecommerce_mileage_transactions', 'personal_payment_refund_id')) {
            Schema::table('ecommerce_mileage_transactions', function (Blueprint $table) {
                $table->dropColumn('personal_payment_refund_id');
            });
        }
    }

    /**
     * 지정한 외래키의 실제 이름을 찾습니다. (DB 접두사를 붙인 이름 먼저, 없으면 접두사 없이 만든 이전 설치본의 이름)
     *
     * 외래키 이름은 테이블이 아니라 데이터베이스 전체에서 유일해야 해서, 새로 만들 때는 DB 접두사를 붙인다.
     *
     * @param  string  $table  테이블명 (프리픽스 없는 논리명)
     * @param  string  $name  외래키 제약 이름 (프리픽스 제외)
     * @return string|null 실제 이름 (없으면 null)
     */
    private function foreignKeyName(string $table, string $name): ?string
    {
        $names = array_column(Schema::getForeignKeys($table), 'name');

        foreach ([DB::getTablePrefix().$name, $name] as $candidate) {
            if (in_array($candidate, $names, true)) {
                return $candidate;
            }
        }

        return null;
    }
};
