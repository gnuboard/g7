<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판별 RSS 본문 길이 상한을 더합니다.
 *
 * - `rss_content_length` — 피드에 싣는 본문의 최대 글자 수. **0 이면 제한 없음**(전문).
 *   기본 **1000자**. 상한을 넘기면 자르고 말줄임표(…)를 붙인다.
 *
 * 길이 상한이 없으면 긴 글 30건이 그대로 피드에 실려 응답이 수 MB 가 되고, 리더가 목록을
 * 그리는 데 쓰지 않을 본문까지 매번 내려받는다. 업계 피드가 요약 길이를 두는 이유가 같다.
 */
return new class extends Migration
{
    /**
     * 컬럼을 추가합니다.
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            if (! Schema::hasColumn('boards', 'rss_content_length')) {
                $table->unsignedSmallInteger('rss_content_length')
                    ->default(1000)
                    ->after('rss_include_content')
                    ->comment('RSS 피드 본문 길이 상한(글자). 0 이면 제한 없음');
            }
        });
    }

    /**
     * 컬럼을 되돌립니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            if (Schema::hasColumn('boards', 'rss_content_length')) {
                $table->dropColumn('rss_content_length');
            }
        });
    }
};
