<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 팝업 일별 성과(노출·클릭 수) 테이블을 만듭니다.
     *
     * 날짜는 사이트 표준시 일자다(방문자 통계 일 집계와 같은 기준). 팝업를 지우면 그 팝업의 성과 행도 함께 지운다.
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (Schema::hasTable('popup_metrics_daily')) {
            return;
        }

        Schema::create('popup_metrics_daily', function (Blueprint $table) {
            $table->id()->comment('성과 행 ID');
            $table->foreignId('popup_id')->comment('팝업 ID')->constrained('popups')->cascadeOnDelete();
            $table->date('date')->comment('집계 일자 (사이트 표준시)');
            $table->unsignedInteger('impressions')->default(0)->comment('노출 수 (페이지 진입당 팝업별 1회)');
            $table->unsignedInteger('clicks')->default(0)->comment('클릭 수 (같은 사람의 짧은 반복 클릭은 1회)');
            $table->timestamps();

            $table->unique(['popup_id', 'date'], 'popup_metrics_popup_date_unique');
            $table->index('date', 'popup_metrics_date_index');
        });
    }

    /**
     * 테이블을 지웁니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        Schema::dropIfExists('popup_metrics_daily');
    }
};