<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'ecommerce_promotion_coupon_issues';

    private const INDEX = 'idx_used_at';

    /**
     * 대시보드 「오늘 사용」 수를 셀 때 발급 내역 전체를 읽지 않게 사용일시에 색인을 둔다.
     */
    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index('used_at', self::INDEX));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};
