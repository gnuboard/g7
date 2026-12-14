<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 분류 표를 만듭니다.
 *
 * 사용자 기획전 목록의 분류 탭에 쓰는, 운영자가 이름을 붙이는 목록입니다(상품 분류와 무관).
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
        if (Schema::hasTable('ecommerce_exhibition_categories')) {
            return;
        }

        Schema::create('ecommerce_exhibition_categories', function (Blueprint $table) {
            $table->id()->comment('기획전 분류 ID');
            $table->text('name')->comment('분류 이름 (다국어 JSON: {"ko": "...", "en": "..."})');
            $table->unsignedInteger('sort_order')->default(0)->comment('탭 순서 (작을수록 앞)');
            $table->boolean('is_active')->default(true)->comment('사용 여부 (1: 사용자 목록 탭에 보임, 0: 숨김)');
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'idx_ecexc_active_sort');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibition_categories', function (Blueprint $table) {
                $table->comment('기획전 분류');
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
        Schema::dropIfExists('ecommerce_exhibition_categories');
    }
};
