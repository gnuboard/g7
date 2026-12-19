<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 상품 라벨에 주소 이름(slug) 칸을 더합니다.
 *
 * 라벨별 상품 목록 화면의 주소(`{상점 주소}/label/{주소 이름}`)에 쓴다. 기존 라벨이 있는 표에 유일 색인을 붙이므로
 * 빈 값을 허용하고, 기존 라벨의 값은 업그레이드 스텝이 `label-번호` 로 채운다. 새 라벨은 서비스가 항상 채운다.
 */
return new class extends Migration
{
    /**
     * 칸과 유일 색인을 더합니다 (이미 있으면 건너뜁니다).
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_product_labels')) {
            return;
        }

        if (! Schema::hasColumn('ecommerce_product_labels', 'slug')) {
            Schema::table('ecommerce_product_labels', function (Blueprint $table) {
                $table->string('slug', 100)->nullable()->after('name')->comment('라벨 상품 목록 화면의 주소 이름 (영소문자·숫자·하이픈)');
            });
        }

        // 칸만 만들고 끊긴 뒤 다시 실행해도 색인이 빠지지 않게 따로 확인한다
        if (! Schema::hasIndex('ecommerce_product_labels', 'ec_prod_labels_slug_uq')) {
            Schema::table('ecommerce_product_labels', function (Blueprint $table) {
                $table->unique('slug', 'ec_prod_labels_slug_uq');
            });
        }
    }

    /**
     * 칸과 유일 색인을 지웁니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_product_labels') || ! Schema::hasColumn('ecommerce_product_labels', 'slug')) {
            return;
        }

        if (Schema::hasIndex('ecommerce_product_labels', 'ec_prod_labels_slug_uq')) {
            Schema::table('ecommerce_product_labels', function (Blueprint $table) {
                $table->dropUnique('ec_prod_labels_slug_uq');
            });
        }

        Schema::table('ecommerce_product_labels', function (Blueprint $table) {
            $table->dropColumn('slug');
        });
    }
};
