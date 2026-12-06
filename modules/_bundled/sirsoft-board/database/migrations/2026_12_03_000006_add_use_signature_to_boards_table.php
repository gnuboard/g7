<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 「글쓴이 서명 보이기」 컬럼을 추가합니다.
 *
 * - use_signature: 회원 글의 본문 아래에 작성자 서명(users.signature)을 보인다
 *
 * 회원 항목에서 서명을 끈 사이트에서는 이 값이 켜져 있어도 보이지 않습니다(회원 항목 설정이 상위).
 * 꺼짐(false)으로 추가해 업데이트한 사이트의 기존 글 보기 화면이 달라지지 않습니다.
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

        if (! Schema::hasColumn('boards', 'use_signature')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('use_signature')
                    ->default(false)
                    ->comment('글쓴이 서명 표시 여부 (true: 표시, false: 숨김)');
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

        if (Schema::hasColumn('boards', 'use_signature')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->dropColumn('use_signature');
            });
        }
    }
};
