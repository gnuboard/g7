<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 기본 품목군의 식별자. 운영자가 만든 템플릿은 비어 있고(NULL 은 유일 제약에 걸리지 않는다),
     * 설치 시더와 업그레이드 스텝이 넣는 기본 품목군만 값을 가진다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_product_notice_templates')) {
            return;
        }

        if (! Schema::hasColumn('ecommerce_product_notice_templates', 'code')) {
            Schema::table('ecommerce_product_notice_templates', function (Blueprint $table) {
                $table->string('code', 100)->nullable()->after('id')
                    ->comment('기본 품목군 식별자 (운영자가 만든 템플릿은 NULL)');
            });
        }

        // 컬럼만 생기고 멈춘 뒤 다시 실행해도 유일 제약이 빠지지 않게 따로 본다
        if (! Schema::hasIndex('ecommerce_product_notice_templates', 'uq_ecommerce_product_notice_templates_code')) {
            Schema::table('ecommerce_product_notice_templates', function (Blueprint $table) {
                $table->unique('code', 'uq_ecommerce_product_notice_templates_code');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_product_notice_templates')) {
            return;
        }

        if (Schema::hasColumn('ecommerce_product_notice_templates', 'code')) {
            if (Schema::hasIndex('ecommerce_product_notice_templates', 'uq_ecommerce_product_notice_templates_code')) {
                Schema::table('ecommerce_product_notice_templates', function (Blueprint $table) {
                    $table->dropUnique('uq_ecommerce_product_notice_templates_code');
                });
            }

            Schema::table('ecommerce_product_notice_templates', function (Blueprint $table) {
                $table->dropColumn('code');
            });
        }
    }
};
