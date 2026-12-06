<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * boards 테이블에 글쓴이 IP 표시 설정 컬럼을 추가합니다.
 *
 * - use_ip_view: 일반 사용자에게도 작성 IP 일부를 보일지 여부
 * - ip_view_mask_octets: 가릴 자리 수 (1~3, 코어 IpAddress::mask() 상한)
 * - ip_view_targets: 보여 줄 자리 (post: 글, reply: 답변글, comment: 댓글)
 *
 * 꺼짐(false)으로 추가해 업데이트한 사이트에서 IP 가 새로 노출되지 않습니다.
 * 관리 권한자는 이 설정과 무관하게 종전처럼 원본 IP 를 봅니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('boards')) {
            return;
        }

        if (! Schema::hasColumn('boards', 'use_ip_view')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->boolean('use_ip_view')
                    ->default(false)
                    ->comment('글쓴이 IP 표시 여부 (true: 표시, false: 숨김)');
            });
        }

        if (! Schema::hasColumn('boards', 'ip_view_mask_octets')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->unsignedTinyInteger('ip_view_mask_octets')
                    ->default(2)
                    ->comment('IP 가릴 자리 수 (1~3)');
            });
        }

        if (! Schema::hasColumn('boards', 'ip_view_targets')) {
            Schema::table('boards', function (Blueprint $table) {
                $table->text('ip_view_targets')
                    ->nullable()
                    ->comment('IP 를 보일 자리 목록 JSON (post, reply, comment)');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('boards')) {
            return;
        }

        foreach (['ip_view_targets', 'ip_view_mask_octets', 'use_ip_view'] as $column) {
            if (Schema::hasColumn('boards', $column)) {
                Schema::table('boards', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
