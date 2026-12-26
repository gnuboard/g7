<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 상품 부가 항목 4개 — 전화 문의 상품 표시, 판매자 이메일, 상점 메모(관리자만 봄), 기본설명(한 줄 요약, 다국어).
     * 기본설명은 공개 응답·검색엔진용 설명이 이미 읽던 이름인데 컬럼이 없어 늘 비어 있었다.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        Schema::table('ecommerce_products', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_products', 'short_description')) {
                $table->text('short_description')->nullable()->after('name')
                    ->comment('기본설명 — 한 줄 요약 (다국어 JSON)');
            }
            if (! Schema::hasColumn('ecommerce_products', 'is_phone_inquiry')) {
                $table->boolean('is_phone_inquiry')->default(false)->after('display_status')
                    ->comment('전화 문의 상품 여부 (가격을 감추고 장바구니에 담을 수 없음)');
            }
            if (! Schema::hasColumn('ecommerce_products', 'seller_email')) {
                $table->string('seller_email', 255)->nullable()->after('common_info_id')
                    ->comment('판매자 이메일 (판매자 주문 알림 수신 주소. 비면 대표 분류의 주소)');
            }
            if (! Schema::hasColumn('ecommerce_products', 'admin_memo')) {
                $table->text('admin_memo')->nullable()->after('seller_email')
                    ->comment('상점 메모 (관리자 전용)');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ecommerce_products')) {
            return;
        }

        foreach (['admin_memo', 'seller_email', 'is_phone_inquiry', 'short_description'] as $column) {
            if (Schema::hasColumn('ecommerce_products', $column)) {
                Schema::table('ecommerce_products', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
