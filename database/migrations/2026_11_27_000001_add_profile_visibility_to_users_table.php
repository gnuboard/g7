<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users 에 회원이 고르는 프로필 공개 여부 컬럼을 추가합니다.
 *
 * - profile_public            : 공개 프로필을 남에게 보일지 회원이 고른 값. 기본은 공개라서 기존 회원도 지금처럼 보인다.
 * - profile_public_changed_at : 회원이 공개 여부를 마지막으로 바꾼 시각. 재변경 기간 판정에 쓰고, 바꾼 적이 없으면 NULL.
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

        // 컬럼마다 존재를 확인한다 — 일부만 추가된 채 실패한 뒤 다시 실행해도 남은 컬럼을 채운다.
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'profile_public')) {
                $table->boolean('profile_public')->default(true)
                    ->comment('공개 프로필 공개 여부 (회원이 고름)');
            }
            if (! Schema::hasColumn('users', 'profile_public_changed_at')) {
                $table->timestamp('profile_public_changed_at')->nullable()
                    ->comment('프로필 공개 여부 마지막 변경 시각 — 재변경 기간 판정용');
            }
        });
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

        $columns = array_values(array_filter(
            ['profile_public', 'profile_public_changed_at'],
            fn (string $column) => Schema::hasColumn('users', $column),
        ));

        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
