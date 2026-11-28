<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 배너 일별 성과(노출·클릭 수) 테이블을 만듭니다.
     *
     * 날짜는 사이트 표준시 일자다(방문자 통계 일 집계와 같은 기준). 배너를 지우면 그 배너의 성과 행도 함께 지운다.
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (Schema::hasTable('hero_section_banner_metrics_daily')) {
            return;
        }

        Schema::create('hero_section_banner_metrics_daily', function (Blueprint $table) {
            $table->id()->comment('성과 행 ID');
            $table->foreignId('banner_id')->comment('배너 ID')->constrained('hero_section_banners')->cascadeOnDelete();
            $table->date('date')->comment('집계 일자 (사이트 표준시)');
            $table->unsignedInteger('impressions')->default(0)->comment('노출 수 (페이지 진입당 배너별 1회)');
            $table->unsignedInteger('clicks')->default(0)->comment('클릭 수 (같은 사람의 짧은 반복 클릭은 1회)');
            $table->timestamps();

            $table->unique(['banner_id', 'date'], 'hs_banner_metrics_banner_date_unique');
            $table->index('date', 'hs_banner_metrics_date_index');
        });
    }

    /**
     * 테이블을 지웁니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        Schema::dropIfExists('hero_section_banner_metrics_daily');
    }
};