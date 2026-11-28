<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * analytics_visits.last_seen_at 을 더합니다 (7.2.2).
 *
 * 현재 접속자는 「최근 N분 안에 화면을 본 방문자」다. 지금까지는 마지막 액션 시각(last_action_at)으로 셌는데,
 * 한 페이지에 N분 넘게 머문 사람은 액션이 없어 빠졌다. 탭이 보이는 동안 브라우저가 보내는 살아 있음 신호와
 * 액션이 이 컬럼을 갱신하고, 현재 접속자 판정만 이 컬럼을 쓴다. 방문 이어짐 판정·체류 시간·일 집계는
 * last_action_at 그대로다 — 탭을 열어 둔 것만으로 방문이 끝나지 않으면 방문 수·이탈률이 바뀐다.
 *
 * 기존 행은 last_action_at 으로 채운다(원장 보존 기간 안의 행만 있어 작다).
 */
return new class extends Migration
{
    /**
     * 컬럼과 인덱스를 더하고 기존 행을 채웁니다.
     *
     * @return void
     */
    public function up(): void
    {
        if (! Schema::hasTable('analytics_visits')) {
            return;
        }

        if (! Schema::hasColumn('analytics_visits', 'last_seen_at')) {
            Schema::table('analytics_visits', function (Blueprint $table) {
                $table->dateTime('last_seen_at')->nullable()->after('last_action_at')
                    ->comment('마지막으로 화면을 보고 있던 시각 (UTC) — 살아 있음 신호와 액션이 갱신, 현재 접속자 판정 전용');
            });
        }

        // MySQL 은 DDL 을 되돌리지 않는다 — 컬럼 뒤 인덱스 단계에서 멈췄다가 다시 돌 때 중복 이름으로 실패하지 않게 따로 가드한다.
        if (! Schema::hasIndex('analytics_visits', 'idx_analytics_visits_last_seen')) {
            Schema::table('analytics_visits', function (Blueprint $table) {
                $table->index('last_seen_at', 'idx_analytics_visits_last_seen');
            });
        }

        DB::table('analytics_visits')->whereNull('last_seen_at')->update(['last_seen_at' => DB::raw('last_action_at')]);
    }

    /**
     * 인덱스와 컬럼을 지웁니다.
     *
     * @return void
     */
    public function down(): void
    {
        if (! Schema::hasTable('analytics_visits') || ! Schema::hasColumn('analytics_visits', 'last_seen_at')) {
            return;
        }

        if (Schema::hasIndex('analytics_visits', 'idx_analytics_visits_last_seen')) {
            Schema::table('analytics_visits', function (Blueprint $table) {
                $table->dropIndex('idx_analytics_visits_last_seen');
            });
        }

        Schema::table('analytics_visits', function (Blueprint $table) {
            $table->dropColumn('last_seen_at');
        });
    }
};
