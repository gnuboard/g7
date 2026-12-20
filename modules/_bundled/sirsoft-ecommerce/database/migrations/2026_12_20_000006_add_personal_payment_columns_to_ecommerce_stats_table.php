<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 일별 매출 집계에 개인결제 칸을 더합니다.
 *
 * 개인결제는 주문 매출(sales_amount)과 섞지 않고 따로 쌓는다 — 대시보드 그래프의 별도 계열과
 * 매출 보고서의 「주문 / 개인결제 / 합계」 구분이 이 칸을 읽는다. 기존 행은 0 이다(개인결제 데이터가 없었다).
 */
return new class extends Migration
{
    /** @var array<string, string> 더할 칸과 설명 */
    private const COLUMNS = [
        'personal_payment_count' => '해당 날짜 개인결제 결제 완료 건수',
        'personal_payment_amount' => '해당 날짜 개인결제 결제액 (거래 결제 시각 기준, 마일리지 포함)',
        'personal_payment_refund_amount' => '해당 날짜 개인결제 환불액 (환불 완료 시각 기준)',
        'personal_payment_mileage_used' => '해당 날짜 개인결제 마일리지 결제분',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_stats')) {
            return;
        }

        foreach (self::COLUMNS as $column => $comment) {
            if (Schema::hasColumn('ecommerce_stats', $column)) {
                continue;
            }

            Schema::table('ecommerce_stats', function (Blueprint $table) use ($column, $comment) {
                if ($column === 'personal_payment_count') {
                    $table->unsignedInteger($column)->default(0)->comment($comment);
                } else {
                    $table->decimal($column, 15, 2)->default(0)->comment($comment);
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_stats')) {
            return;
        }

        foreach (array_keys(self::COLUMNS) as $column) {
            if (Schema::hasColumn('ecommerce_stats', $column)) {
                Schema::table('ecommerce_stats', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
