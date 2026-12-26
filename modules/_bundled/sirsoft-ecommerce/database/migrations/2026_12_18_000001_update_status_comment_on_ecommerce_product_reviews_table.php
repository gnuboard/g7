<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 사용후기 승인(1.4.3)으로 상태가 넷이 됐는데 상태 컬럼 주석은 「visible / hidden」 둘뿐이었다.
     * 저장된 값은 그대로 두고 주석만 고친다.
     */
    public function up(): void
    {
        $this->applyStatusComment('리뷰 상태: visible(노출) / hidden(숨김) / pending(승인 대기) / rejected(반려)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->applyStatusComment('리뷰 상태: visible / hidden');
    }

    /**
     * 상태 컬럼의 주석만 바꿉니다 (형식·기본값은 그대로).
     *
     * @param  string  $comment  컬럼 주석
     * @return void 반환값 없음
     */
    private function applyStatusComment(string $comment): void
    {
        if (! Schema::hasTable('ecommerce_product_reviews') || ! Schema::hasColumn('ecommerce_product_reviews', 'status')) {
            return;
        }

        Schema::table('ecommerce_product_reviews', function (Blueprint $table) use ($comment) {
            $table->string('status', 20)->default('visible')->comment($comment)->change();
        });
    }
};
