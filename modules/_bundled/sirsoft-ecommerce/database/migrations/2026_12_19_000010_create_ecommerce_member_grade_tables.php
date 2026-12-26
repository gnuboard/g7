<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 회원등급(구매 실적 기반 쇼핑 등급)을 둔다 — 등급 정의, 회원별 현재 등급(행이 없으면 가입 등급),
     * 등급 변경 이력, 등급 혜택 지급 기록(주기 중복 방지), 등급 상시할인 규칙.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_member_grades')) {
            Schema::create('ecommerce_member_grades', function (Blueprint $table) {
                $table->id();
                $table->json('name')->comment('등급 이름 (다국어)');
                $table->unsignedSmallInteger('rank')->comment('등급 순서 (클수록 높은 등급)');
                $table->string('badge_color', 7)->default('#6B7280')->comment('배지 색상 (#RRGGBB)');
                $table->json('badge_icon_spec')->nullable()->comment('배지 아이콘 (class·image·svg 구조형 값)');
                $table->json('benefit_text')->nullable()->comment('고객용 혜택 안내문 (다국어)');
                $table->boolean('is_signup_default')->default(false)->comment('회원가입 시 등급 여부 (정확히 1개)');
                $table->boolean('is_invite_only')->default(false)->comment('초대 전용 등급 (관리자만 지정, 자동 산정 제외)');
                $table->string('transition_mode', 16)->default('auto')->comment('전환 방식: auto(자동), approval(관리자 승인 후)');
                $table->string('condition_logic', 8)->default('and')->comment('조건 묶음: and(모두 충족), or(하나만 충족)');
                $table->json('conditions')->nullable()->comment('승급 조건 (구매확정 금액·횟수·가입일수·리뷰·마지막 구매)');
                $table->string('earn_bonus_type', 16)->default('none')->comment('적립 추가: none, percent, fixed');
                $table->decimal('earn_bonus_value', 15, 2)->default(0)->comment('적립 추가 값 (% 또는 줄마다 정액)');
                $table->string('shipping_benefit_type', 16)->default('none')->comment('배송비 혜택: none, free(무료배송), threshold(무료 기준금액 낮추기)');
                $table->decimal('shipping_benefit_threshold', 15, 2)->nullable()->comment('낮춘 무료배송 기준금액');
                $table->boolean('shipping_benefit_overseas')->default(false)->comment('해외 배송에도 배송비 혜택 적용');
                $table->json('periodic_mileage')->nullable()->comment('정기 적립금 {amount, cycle, cycle_day, expiry_days}');
                $table->decimal('promotion_mileage', 15, 2)->nullable()->comment('승급 축하 적립금');
                $table->timestamps();

                $table->unique('rank', 'ecommerce_member_grades_rank_unique');
                $table->comment('회원등급 정의 (최대 10개)');
            });
        }

        if (! Schema::hasTable('ecommerce_user_grades')) {
            Schema::create('ecommerce_user_grades', function (Blueprint $table) {
                $table->foreignId('user_id')->primary()->comment('회원 ID')
                    ->constrained('users')->cascadeOnDelete();
                $table->foreignId('grade_id')->comment('현재 등급 ID')
                    ->constrained('ecommerce_member_grades');
                $table->timestamp('assigned_at')->nullable()->comment('현재 등급이 된 시각');
                $table->timestamp('last_promoted_at')->nullable()->comment('마지막 승급 시각 (최소 유지 기간 기산)');
                $table->boolean('locked')->default(false)->comment('등급 고정 (자동 산정 제외)');
                $table->date('locked_until')->nullable()->comment('고정 끝나는 날 (null = 무기한)');
                $table->unsignedBigInteger('pending_grade_id')->nullable()->comment('승인 대기 중인 대상 등급 ID');
                $table->string('pending_direction', 8)->nullable()->comment('대기 방향: up, down');
                $table->timestamp('pending_since')->nullable()->comment('대기 시작 시각');
                $table->timestamp('pending_rejected_at')->nullable()->comment('지난번 반려 시각');
                $table->json('pending_metrics')->nullable()->comment('대기 등재 때 실적');
                $table->json('metrics')->nullable()->comment('마지막 산정 실적');
                $table->timestamp('evaluated_at')->nullable()->comment('마지막 산정 시각');
                $table->timestamps();

                $table->index('grade_id', 'ecommerce_user_grades_grade_index');
                $table->index('pending_grade_id', 'ecommerce_user_grades_pending_index');
                $table->comment('회원별 현재 등급 (행이 없으면 가입 등급)');
            });
        }

        if (! Schema::hasTable('ecommerce_user_grade_histories')) {
            Schema::create('ecommerce_user_grade_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->comment('회원 ID')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('from_grade_id')->nullable()->comment('이전 등급 ID');
                $table->unsignedBigInteger('to_grade_id')->nullable()->comment('바뀐 등급 ID');
                $table->json('from_grade_name')->nullable()->comment('이전 등급 이름 (동결)');
                $table->json('to_grade_name')->nullable()->comment('바뀐 등급 이름 (동결)');
                $table->string('reason_type', 32)->comment('변경 사유 유형');
                $table->text('reason')->nullable()->comment('사유 (수동 지정·승인·반려)');
                $table->unsignedBigInteger('actor_id')->nullable()->comment('변경자 회원 ID (시스템 null)');
                $table->json('metrics')->nullable()->comment('변경 때 실적');
                $table->timestamp('created_at')->nullable()->comment('변경 시각');

                $table->index(['user_id', 'created_at'], 'ecommerce_user_grade_histories_user_created_index');
                $table->comment('회원 등급 변경 이력 (탈퇴 시 파기)');
            });
        }

        if (! Schema::hasTable('ecommerce_user_grade_rewards')) {
            Schema::create('ecommerce_user_grade_rewards', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->comment('회원 ID')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('grade_id')->comment('등급 ID');
                $table->string('reward_type', 32)->comment('혜택 유형: promotion_coupon, promotion_mileage, periodic_mileage');
                $table->string('reward_key', 64)->comment('중복 방지 키 (주기·승급 축하)');
                $table->unsignedBigInteger('ref_id')->nullable()->comment('발급 ID 또는 적립 거래 ID');
                $table->timestamp('created_at')->nullable()->comment('지급 시각');

                $table->unique(['user_id', 'reward_key'], 'ecommerce_user_grade_rewards_user_key_unique');
                $table->comment('등급 혜택 지급 기록 (같은 주기 중복·승급 축하 1회 방지)');
            });
        }

        if (! Schema::hasTable('ecommerce_grade_discount_rules')) {
            Schema::create('ecommerce_grade_discount_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('grade_id')->comment('등급 ID')->constrained('ecommerce_member_grades')->cascadeOnDelete();
                $table->json('name')->comment('규칙 이름 (다국어)');
                $table->string('discount_type', 16)->default('rate')->comment('할인 방식: rate(율), fixed(정액)');
                $table->decimal('discount_value', 15, 2)->default(0)->comment('할인 값');
                $table->decimal('max_discount_amount', 15, 2)->nullable()->comment('최대 할인액 (줄마다)');
                $table->json('conditions')->nullable()->comment('공통 할인 조건');
                $table->boolean('exclusive')->default(false)->comment('중복 적용 불가');
                $table->json('rounding')->nullable()->comment('통화별 끝자리 {통화: {unit, method}}');
                $table->boolean('is_active')->default(true)->comment('사용 여부');
                $table->unsignedInteger('sort_order')->default(0)->comment('정렬 순서');
                $table->timestamps();

                $table->comment('등급 상시할인 규칙 (판매가 할인)');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_grade_discount_rules');
        Schema::dropIfExists('ecommerce_user_grade_rewards');
        Schema::dropIfExists('ecommerce_user_grade_histories');
        Schema::dropIfExists('ecommerce_user_grades');
        Schema::dropIfExists('ecommerce_member_grades');
    }
};
