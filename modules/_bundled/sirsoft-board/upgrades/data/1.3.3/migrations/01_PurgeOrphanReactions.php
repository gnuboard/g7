<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 지워진 글·댓글을 가리키는 주인 없는 반응 행을 지웁니다.
 *
 * 1.3.2 까지 게시판을 삭제하면 글과 댓글은 영구 삭제되는데 그 반응은 게시판 번호만 빈 채 남았다. 관리자 반응 목록에는
 * 대상이 없는 행으로 보인다. 글이나 댓글이 남아 있는 행(휴지통에 있는 것 포함)은 건드리지 않는다.
 *
 * 스크랩과 신고의 보존은 의도이므로(회원의 기록) 정리하지 않는다. 멱등하다.
 *
 * V-1 안전: 코어 파사드만 쓰고 모듈 클래스에 의존하지 않는다.
 */
class PurgeOrphanReactions implements DataMigration
{
    /** 한 배치에 볼 반응 수 */
    private const CHUNK = 1000;

    /** 대상 종류 => 대상 테이블 (1.3.3 시점 동결본) */
    private const TARGET_TABLES = ['post' => 'board_posts', 'comment' => 'board_comments'];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'PurgeOrphanReactions';
    }

    /**
     * 주인 없는 반응 행을 지웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        foreach (['board_reactions', ...array_values(self::TARGET_TABLES)] as $table) {
            if (! Schema::hasTable($table)) {
                $context->logger->info('[board:1.3.3] '.$table.' 테이블 미존재 — 주인 없는 반응 정리 스킵');

                return;
            }
        }

        foreach (self::TARGET_TABLES as $type => $table) {
            $deleted = 0;
            $lastId = 0;

            do {
                $rows = DB::table('board_reactions')
                    ->where('target_type', $type)
                    ->where('id', '>', $lastId)
                    ->orderBy('id')
                    ->limit(self::CHUNK)
                    ->pluck('target_id', 'id');

                if ($rows->isEmpty()) {
                    break;
                }

                $lastId = (int) $rows->keys()->last();
                $alive = DB::table($table)->whereIn('id', $rows->unique()->values()->all())->pluck('id')->flip();
                $orphanIds = $rows->reject(fn ($targetId) => $alive->has($targetId))->keys()->all();

                if ($orphanIds !== []) {
                    $deleted += DB::table('board_reactions')->whereIn('id', $orphanIds)->delete();
                }
            } while ($rows->count() === self::CHUNK);

            $context->logger->info("[board:1.3.3] 주인 없는 반응 정리 — {$type} {$deleted}건");
        }
    }
}
