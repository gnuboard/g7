<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 비회원 주문에 붙은 자동 적용 쿠폰도 발급 행을 남기도록 `user_id` 를 비워 둘 수 있게 한다(외래키 유지).
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_promotion_coupon_issues')) {
            return;
        }

        Schema::table('ecommerce_promotion_coupon_issues', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->comment('회원 ID (비회원 자동 적용 null)')->change();
        });
    }

    /**
     * `user_id` 를 다시 NOT NULL 로 되돌린다.
     *
     * 비회원 자동 적용 발급 행(user_id null)이 남아 있으면 NOT NULL 로 바꿀 수 없다 — 그 행을 지우면 비회원 주문의 쿠폰 사용
     * 기록이 사라지므로 지우지 않고 컬럼을 그대로 둔다(되돌리기는 비회원 자동 적용 행이 없는 사이트에서만 컬럼을 바꾼다).
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_promotion_coupon_issues')) {
            return;
        }
        if (DB::table('ecommerce_promotion_coupon_issues')->whereNull('user_id')->exists()) {
            return;
        }

        Schema::table('ecommerce_promotion_coupon_issues', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->comment('회원 ID')->change();
        });
    }
};
