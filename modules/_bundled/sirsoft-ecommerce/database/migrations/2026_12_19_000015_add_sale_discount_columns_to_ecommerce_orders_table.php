<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 주문 합계 판매가 할인 칸·등급 배송비 할인 칸과 주문 당시 회원 등급(ID·정책 스냅샷)을 둔다.
     * 기존 주문은 0·null — 기존 주문은 바뀌지 않는다.
     *
     * @var array<string, string> 컬럼 => 한국어 설명
     */
    private const AMOUNTS = [
        'total_timesale_discount_amount' => '타임세일 할인 합계',
        'total_exhibition_discount_amount' => '기획전 할인 합계',
        'total_grade_discount_amount' => '등급 상시할인 합계',
        'total_sale_discount_amount' => '판매가 할인 합계',
        'total_grade_shipping_discount_amount' => '등급 배송비 혜택 할인 (주문 합계 칸에만 둔다)',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_orders')) {
            return;
        }

        foreach (self::AMOUNTS as $column => $comment) {
            if (! Schema::hasColumn('ecommerce_orders', $column)) {
                Schema::table('ecommerce_orders', function (Blueprint $table) use ($column, $comment) {
                    $table->decimal($column, 15, 2)->default(0)->comment($comment);
                });
            }
            if (! Schema::hasColumn('ecommerce_orders', 'mc_'.$column)) {
                Schema::table('ecommerce_orders', function (Blueprint $table) use ($column, $comment) {
                    $table->json('mc_'.$column)->nullable()->comment($comment.' (다중 통화)');
                });
            }
        }

        if (! Schema::hasColumn('ecommerce_orders', 'user_grade_id')) {
            Schema::table('ecommerce_orders', function (Blueprint $table) {
                $table->unsignedBigInteger('user_grade_id')->nullable()->comment('주문 당시 회원 등급 ID (비회원 null)');
            });
        }
        if (! Schema::hasColumn('ecommerce_orders', 'user_grade_snapshot')) {
            Schema::table('ecommerce_orders', function (Blueprint $table) {
                $table->json('user_grade_snapshot')->nullable()->comment('주문 당시 등급 정책 스냅샷 {id, name, rank, badge_color, benefits}');
            });
        }
        if (! Schema::hasIndex('ecommerce_orders', 'ecommerce_orders_user_grade_index')) {
            Schema::table('ecommerce_orders', function (Blueprint $table) {
                $table->index('user_grade_id', 'ecommerce_orders_user_grade_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_orders')) {
            return;
        }
        if (Schema::hasIndex('ecommerce_orders', 'ecommerce_orders_user_grade_index')) {
            Schema::table('ecommerce_orders', fn (Blueprint $table) => $table->dropIndex('ecommerce_orders_user_grade_index'));
        }
        $columns = ['user_grade_id', 'user_grade_snapshot'];
        foreach (array_keys(self::AMOUNTS) as $column) {
            $columns[] = $column;
            $columns[] = 'mc_'.$column;
        }
        $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn('ecommerce_orders', $c)));
        if ($existing !== []) {
            Schema::table('ecommerce_orders', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
