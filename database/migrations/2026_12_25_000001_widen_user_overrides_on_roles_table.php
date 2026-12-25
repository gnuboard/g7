<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * roles.user_overrides 를 MEDIUMTEXT 로 넓힙니다 (7.2.3).
 *
 * 이 컬럼에는 운영자가 역할에서 더하거나 뺀 권한 식별자가 하나씩 쌓인다. 게시판마다 권한이 생기므로 게시판이 많은
 * 사이트에서 「전체 권한」을 켜거나 끄면 TEXT(64KB)를 넘어 기록이 통째로 실패했고, 다음 업데이트가 운영자가 고친
 * 권한을 기본값으로 되돌릴 수 있었다. 데이터 변환은 없다.
 */
return new class extends Migration
{
    /**
     * user_overrides 컬럼을 MEDIUMTEXT 로 바꿉니다.
     *
     * @return void
     */
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasColumn('roles', 'user_overrides')) {
            return;
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->mediumText('user_overrides')->nullable()->comment('유저가 수정한 필드명·권한 식별자 목록 (예: ["name", "sirsoft-board.boards.read"])')->change();
        });
    }

    /**
     * user_overrides 컬럼을 TEXT 로 되돌립니다 — 64KB 를 넘는 값이 있으면 데이터 손실을 막기 위해 거부합니다.
     *
     * @return void
     */
    public function down(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasColumn('roles', 'user_overrides')) {
            return;
        }

        // 길이 판정은 PHP 에서 한다 — DB 전용 함수에 기대지 않는다
        $overflow = 0;
        DB::table('roles')->whereNotNull('user_overrides')->select(['id', 'user_overrides'])->orderBy('id')
            ->chunkById(500, function ($rows) use (&$overflow): void {
                foreach ($rows as $row) {
                    if (strlen((string) $row->user_overrides) > 65535) {
                        $overflow++;
                    }
                }
            });

        if ($overflow > 0) {
            throw new RuntimeException("roles.user_overrides 를 TEXT 로 되돌릴 수 없습니다 — 64KB 를 넘는 값이 {$overflow}건 있습니다.");
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->text('user_overrides')->nullable()->comment('유저가 수정한 필드명 목록 (예: ["name", "permissions"])')->change();
        });
    }
};
