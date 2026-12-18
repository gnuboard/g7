<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 분류 담당 회원을 둔다(그누보드5 분류 담당 회원 대응, 분류마다 여러 명). 상품·주문 권한을 「본인만」 범위로 받은
     * 관리자는 자기 상품에 더해 담당 분류(와 그 하위 분류)의 상품과 그 상품이 든 주문까지 보고 고친다.
     * 분류나 회원이 지워지면 그 줄도 지운다.
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_category_managers')) {
            return;
        }

        Schema::create('ecommerce_category_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->comment('분류 ID')
                ->constrained('ecommerce_categories')->cascadeOnDelete();
            $table->foreignId('user_id')->comment('담당 회원 ID')
                ->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['category_id', 'user_id'], 'ecommerce_category_managers_category_user_unique');
            $table->index('user_id', 'ecommerce_category_managers_user_index');
            $table->comment('분류 담당 회원 — 「본인만」 범위 관리자가 담당 분류의 상품·주문을 보고 고친다');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_category_managers');
    }
};
