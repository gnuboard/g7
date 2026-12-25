<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 마일리지 소멸 예정 알림과 등급 강등 예고를 보낸 표시를 더합니다.
 *
 * 소멸 예정 알림은 적립 묶음마다, 강등 예고는 산정일마다 한 번만 보낸다. 표시가 없으면 매일 도는
 * 일정이 같은 알림을 되풀이한다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_mileage_transactions') && ! Schema::hasColumn('ecommerce_mileage_transactions', 'expiry_notified_at')) {
            Schema::table('ecommerce_mileage_transactions', function (Blueprint $table) {
                $table->dateTime('expiry_notified_at')->nullable()->after('expired_at')
                    ->comment('소멸 예정 알림을 보낸 시각 (적립 묶음마다 한 번, 만료일이 바뀌면 비움)');
            });
        }

        if (Schema::hasTable('ecommerce_user_grades') && ! Schema::hasColumn('ecommerce_user_grades', 'demotion_notified_for')) {
            Schema::table('ecommerce_user_grades', function (Blueprint $table) {
                $table->date('demotion_notified_for')->nullable()->after('evaluated_at')
                    ->comment('강등 예고를 보낸 산정일 (산정일마다 한 번)');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ecommerce_mileage_transactions') && Schema::hasColumn('ecommerce_mileage_transactions', 'expiry_notified_at')) {
            Schema::table('ecommerce_mileage_transactions', function (Blueprint $table) {
                $table->dropColumn('expiry_notified_at');
            });
        }

        if (Schema::hasTable('ecommerce_user_grades') && Schema::hasColumn('ecommerce_user_grades', 'demotion_notified_for')) {
            Schema::table('ecommerce_user_grades', function (Blueprint $table) {
                $table->dropColumn('demotion_notified_for');
            });
        }
    }
};
