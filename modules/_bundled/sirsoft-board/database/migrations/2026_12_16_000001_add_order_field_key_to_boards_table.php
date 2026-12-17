<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 기본 정렬에 쓰는 글 추가 항목 키 칸을 더합니다.
 *
 * 정렬 기준(order_by)이 `field` 일 때만 값이 있다. 기존 게시판은 NULL 이고 정렬이 바뀌지 않는다.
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
        if (! Schema::hasTable('boards') || Schema::hasColumn('boards', 'order_field_key')) {
            return;
        }

        Schema::table('boards', function (Blueprint $table) {
            $table->string('order_field_key', 50)->nullable()->after('order_direction')
                ->comment('기본 정렬에 쓰는 글 추가 항목 키 (order_by=field 일 때)');
        });
    }

    /**
     * 마이그레이션 롤백
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        if (Schema::hasTable('boards') && Schema::hasColumn('boards', 'order_field_key')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('order_field_key');
            });
        }
    }
};
