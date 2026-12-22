<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 판매가 할인 금액 칸(타임세일·기획전·등급 상시할인·합), 영세 금액, 확정 출처, 자동 확정 예고 시각을 주문상품에 둔다.
     * 기존 주문상품은 0·null — 기존 주문은 바뀌지 않는다.
     *
     * @var array<string, string> 컬럼 => 한국어 설명
     */
    private const AMOUNTS = [
        'timesale_discount_amount' => '타임세일 할인 금액',
        'exhibition_discount_amount' => '기획전 할인 금액',
        'grade_discount_amount' => '등급 상시할인 금액',
        'sale_discount_amount' => '판매가 할인 합계 (타임세일+기획전+등급)',
        'subtotal_zero_rated_amount' => '영세 금액 (과세표준 중 세율 0%)',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_order_options')) {
            return;
        }

        foreach (self::AMOUNTS as $column => $comment) {
            if (! Schema::hasColumn('ecommerce_order_options', $column)) {
                Schema::table('ecommerce_order_options', function (Blueprint $table) use ($column, $comment) {
                    $table->decimal($column, 15, 2)->default(0)->comment($comment);
                });
            }
            if (! Schema::hasColumn('ecommerce_order_options', 'mc_'.$column)) {
                Schema::table('ecommerce_order_options', function (Blueprint $table) use ($column, $comment) {
                    $table->json('mc_'.$column)->nullable()->comment($comment.' (다중 통화)');
                });
            }
        }

        if (! Schema::hasColumn('ecommerce_order_options', 'confirm_source')) {
            Schema::table('ecommerce_order_options', function (Blueprint $table) {
                $table->string('confirm_source', 16)->nullable()->comment('구매확정 출처: user, guest, admin, auto');
            });
        }
        if (! Schema::hasColumn('ecommerce_order_options', 'auto_confirm_notified_at')) {
            Schema::table('ecommerce_order_options', function (Blueprint $table) {
                $table->timestamp('auto_confirm_notified_at')->nullable()->comment('자동 구매확정 예고 알림 보낸 시각');
            });
        }
        if (! Schema::hasIndex('ecommerce_order_options', 'ecommerce_order_options_status_delivered_index')) {
            Schema::table('ecommerce_order_options', function (Blueprint $table) {
                $table->index(['option_status', 'delivered_at'], 'ecommerce_order_options_status_delivered_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_order_options')) {
            return;
        }
        if (Schema::hasIndex('ecommerce_order_options', 'ecommerce_order_options_status_delivered_index')) {
            Schema::table('ecommerce_order_options', fn (Blueprint $table) => $table->dropIndex('ecommerce_order_options_status_delivered_index'));
        }
        $columns = ['confirm_source', 'auto_confirm_notified_at'];
        foreach (array_keys(self::AMOUNTS) as $column) {
            $columns[] = $column;
            $columns[] = 'mc_'.$column;
        }
        $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn('ecommerce_order_options', $c)));
        if ($existing !== []) {
            Schema::table('ecommerce_order_options', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
