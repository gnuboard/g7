<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users 에 휴대폰 중복 키 컬럼과 unique 인덱스를 추가합니다 (7.2.2).
 *
 * - mobile_unique_key           : 휴대폰 번호의 숫자만 남긴 값. 회원 항목 「휴대폰」의 중복 금지가 켜져 있을 때만 채운다.
 * - uq_users_mobile_unique_key  : 휴대폰 중복 금지의 최종 방어선(동시 가입 경합). 값이 NULL 인 회원은 제약을 받지 않는다.
 *
 * 기존 행은 NULL 이다 — 중복 금지는 기본 꺼짐이고, 켤 때 서비스가 채운다. 재실행·부분 실패에 견디도록 존재를 검사한다.
 *
 * @since 7.2.2
 */
return new class extends Migration
{
    /**
     * 마이그레이션 실행
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (! Schema::hasColumn('users', 'mobile_unique_key')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('mobile_unique_key', 32)->nullable()->after('mobile')
                    ->comment('휴대폰 중복 키(숫자만) — 휴대폰 중복 금지가 켜져 있을 때만 채움');
            });
        }

        $existing = array_column(Schema::getIndexes('users'), 'name');

        if (! in_array('uq_users_mobile_unique_key', $existing, true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('mobile_unique_key', 'uq_users_mobile_unique_key');
            });
        }
    }

    /**
     * 마이그레이션 롤백
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $existing = array_column(Schema::getIndexes('users'), 'name');

        Schema::table('users', function (Blueprint $table) use ($existing) {
            if (in_array('uq_users_mobile_unique_key', $existing, true)) {
                $table->dropUnique('uq_users_mobile_unique_key');
            }
        });

        if (Schema::hasColumn('users', 'mobile_unique_key')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('mobile_unique_key');
            });
        }
    }
};
