<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 탭 표를 만듭니다.
 *
 * 탭을 쓰는 기획전에서 구역의 위치가 되는 탭입니다. 기획전 저장 때 보낸 값으로 전체 교체됩니다.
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
        if (Schema::hasTable('ecommerce_exhibition_tabs')) {
            return;
        }

        Schema::create('ecommerce_exhibition_tabs', function (Blueprint $table) {
            $table->id()->comment('기획전 탭 ID');
            $table->foreignId('exhibition_id')->comment('기획전 ID')->constrained('ecommerce_exhibitions')->cascadeOnDelete();
            $table->text('name')->comment('탭 이름 (다국어 JSON)');
            $table->unsignedInteger('sort_order')->default(0)->comment('탭 순서 (작을수록 앞)');
            $table->timestamps();

            $table->index(['exhibition_id', 'sort_order'], 'idx_ecext_exhibition_sort');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibition_tabs', function (Blueprint $table) {
                $table->comment('기획전 탭');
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
        Schema::dropIfExists('ecommerce_exhibition_tabs');
    }
};
