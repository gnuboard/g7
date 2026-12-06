<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 「회원이 글을 쓸 때 양식을 골라 부를 수 있음」 컬럼을 추가합니다.
 *
 * - allow_post_template_choice: 꺼져 있어도 기본 양식은 본문에 깔립니다.
 *   운영자(관리자 화면)는 이 값과 무관하게 언제나 양식을 고를 수 있습니다.
 *
 * 꺼짐(false)으로 추가해 업데이트한 사이트의 기존 글쓰기 화면이 달라지지 않습니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('boards')) {
            return;
        }

        if (! Schema::hasColumn('boards', 'allow_post_template_choice')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('allow_post_template_choice')
                    ->default(false)
                    ->comment('회원 글쓰기에서 양식 고르기 허용 여부 (true: 허용, false: 미허용)');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('boards')) {
            return;
        }

        if (Schema::hasColumn('boards', 'allow_post_template_choice')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('allow_post_template_choice');
            });
        }
    }
};
