<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 구역 표를 만듭니다.
 *
 * 구역 종류는 본문(content)·이미지(image)·상품 묶음(products)·쿠폰(coupons)이고, 위치는 공통(탭 없음) 또는 탭 하나입니다.
 * 종류마다 쓰는 칸이 다르며 만든 뒤 종류를 바꾸지 않습니다.
 */
return new class extends Migration
{
    /**
     * 표를 만듭니다 (이미 있으면 건너뜁니다).
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_exhibition_sections')) {
            return;
        }

        Schema::create('ecommerce_exhibition_sections', function (Blueprint $table) {
            $table->id()->comment('기획전 구역 ID');
            $table->foreignId('exhibition_id')->comment('기획전 ID')->constrained('ecommerce_exhibitions')->cascadeOnDelete();
            $table->foreignId('exhibition_tab_id')->nullable()->comment('위치 탭 ID (null: 공통 구역)')->constrained('ecommerce_exhibition_tabs')->cascadeOnDelete();
            $table->string('type', 20)->comment('구역 종류 (content: 본문, image: 이미지, products: 상품 묶음, coupons: 쿠폰)');
            $table->unsignedInteger('sort_order')->default(0)->comment('같은 위치 안의 순서 (작을수록 앞)');
            $table->text('title')->nullable()->comment('상품 묶음 제목 (다국어 JSON, 비우면 제목 줄 없음)');
            $table->longText('content')->nullable()->comment('본문 구역 글 (다국어 JSON, 정화 뒤·style 블록 제거 뒤 HTML)');
            $table->mediumText('content_css')->nullable()->comment('본문에서 뽑아 구역 안으로 가둔 스타일 (로케일별 JSON, 저장 때 계산)');
            $table->mediumText('source_css')->nullable()->comment('운영자가 쓴 원래 스타일 (로케일별 JSON, 관리자 수정 화면 복원용)');
            $table->string('scope_key', 16)->comment('스타일을 가두는 열쇠 (영소문자·숫자 임의 값)');
            $table->unsignedSmallInteger('initial_count')->default(10)->comment('상품 묶음의 처음 보일 개수 (0: 전부)');
            $table->string('link_url', 2048)->nullable()->comment('이미지 구역 링크 주소 (내부 경로 또는 http(s))');
            $table->boolean('link_new_window')->default(false)->comment('이미지 링크를 새 창으로 열지 (1: 새 창, 0: 같은 창)');
            $table->timestamps();

            $table->index(['exhibition_id', 'exhibition_tab_id', 'sort_order'], 'idx_ecexs_exhibition_tab_sort');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibition_sections', function (Blueprint $table) {
                $table->comment('기획전 구역');
            });
        }
    }

    /**
     * 표를 지웁니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_exhibition_sections');
    }
};
