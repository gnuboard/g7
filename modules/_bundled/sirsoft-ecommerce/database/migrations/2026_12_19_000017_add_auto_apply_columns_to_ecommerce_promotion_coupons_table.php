<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 쿠폰에 자동 적용·등급 혜택·공통 조건을 둔다.
     *
     * - `issue_method`·`issue_condition` 은 DB enum 이었다 — 새 값(auto_apply·grade_periodic·grade_promotion)을 받도록
     *   문자열로 바꾼다(모듈 관례: 문자열 + PHP Enum). 기존 값은 그대로 남는다. NOT NULL enum 은 값을 주지 않으면 첫 값을
     *   썼으므로(direct·manual) 그 값을 기본값으로 둬 종전 동작을 지킨다.
     * - 대상 등급·공통 조건·정기 주기·「판매가 할인 상품에도 사용」(기존 쿠폰은 판매가 할인이 없던 시절이라 true 가 지금 동작).
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_promotion_coupons')) {
            return;
        }

        Schema::table('ecommerce_promotion_coupons', function (Blueprint $table) {
            $table->string('issue_method', 20)->default('direct')->comment('발급방법: direct(직접발급), download(다운로드), auto(자동 발급), auto_apply(자동 적용)')->change();
            $table->string('issue_condition', 32)->default('manual')->comment('발급조건: manual, signup, first_purchase, birthday, grade_periodic(등급 정기 지급), grade_promotion(승급 축하)')->change();
        });

        if (! Schema::hasColumn('ecommerce_promotion_coupons', 'target_grade_ids')) {
            Schema::table('ecommerce_promotion_coupons', function (Blueprint $table) {
                $table->json('target_grade_ids')->nullable()->comment('대상 등급 ID 목록 (null = 모든 회원·비회원)');
            });
        }
        if (! Schema::hasColumn('ecommerce_promotion_coupons', 'conditions')) {
            Schema::table('ecommerce_promotion_coupons', function (Blueprint $table) {
                $table->json('conditions')->nullable()->comment('공통 할인 조건 (대상·시기·주문)');
            });
        }
        if (! Schema::hasColumn('ecommerce_promotion_coupons', 'periodic_cycle')) {
            Schema::table('ecommerce_promotion_coupons', function (Blueprint $table) {
                $table->json('periodic_cycle')->nullable()->comment('등급 정기 지급 주기 {type: monthly_day|weekday|quarter_first, day}');
            });
        }
        if (! Schema::hasColumn('ecommerce_promotion_coupons', 'allow_on_sale_discounted')) {
            Schema::table('ecommerce_promotion_coupons', function (Blueprint $table) {
                $table->boolean('allow_on_sale_discounted')->default(true)->comment('판매가 할인 받은 상품에도 사용');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * 새 값을 쓰는 행이 있으면 enum 으로 되돌릴 수 없으므로 컬럼 타입은 문자열로 둔다.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_promotion_coupons')) {
            return;
        }
        $existing = array_values(array_filter(
            ['target_grade_ids', 'conditions', 'periodic_cycle', 'allow_on_sale_discounted'],
            fn ($c) => Schema::hasColumn('ecommerce_promotion_coupons', $c)
        ));
        if ($existing !== []) {
            Schema::table('ecommerce_promotion_coupons', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
