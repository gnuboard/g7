<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_2\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 집계 컬럼(posts_count·comments_count)을 공개 글 기준으로 한 번 다시 셉니다.
 *
 * 1.3.2 는 세는 기준을 「살아 있는 행」에서 **공개 글**로 바꿨다 — 글은 `status = published` 이고
 * `parent_id IS NULL` 인 원글만, 댓글은 `status = published` 만 센다(비밀글·비밀 댓글은 센다).
 * 기존 설치본의 컬럼 값은 옛 기준으로 구워져 있어, 다시 세지 않으면 게시판 목록의 글 수와 인기
 * 게시판 순위가 그 게시판 목록 화면에서 셀 수 있는 수와 계속 어긋난다.
 *
 * **운영자가 보는 숫자가 줄어든다** — 블라인드 글·삭제 대기 글·답글이 빠지기 때문이다. 루트
 * CHANGELOG `### Changed` 에 그 사실을 적는다.
 *
 * 멱등하다 — 같은 기준으로 다시 세는 것이라 재실행해도 결과가 같다.
 *
 * V-1 안전: 코어 파사드만 쓰고 모듈 클래스(모델·Repository·Artisan 커맨드)에 의존하지 않는다 —
 * 같은 기준의 쿼리를 여기에 동결해 둔다. 운영자가 나중에 손으로 다시 셀 때는 모듈이 제공하는
 * `php artisan sirsoft-board:recount` 를 쓴다.
 */
class RecountPublishedBoardCounts implements DataMigration
{
    /**
     * 한 배치에 처리할 게시판 수
     */
    private const CHUNK = 100;

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'RecountPublishedBoardCounts';
    }

    /**
     * 전 게시판의 집계 컬럼을 다시 셉니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        foreach (['boards', 'board_posts', 'board_comments'] as $table) {
            if (! Schema::hasTable($table)) {
                $context->logger->info('[board:1.3.2] '.$table.' 테이블 미존재 — 집계 재계산 스킵');

                return;
            }
        }

        $changed = 0;
        $total = 0;
        $lastId = 0;

        while (true) {
            $boards = DB::table('boards')
                ->select(['id', 'posts_count', 'comments_count'])
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();

            if ($boards->isEmpty()) {
                break;
            }

            $lastId = (int) $boards->last()->id;

            foreach ($boards as $board) {
                $total++;

                $posts = DB::table('board_posts')
                    ->where('board_id', $board->id)
                    ->whereNull('deleted_at')
                    ->whereNull('parent_id')
                    ->where('status', 'published')
                    ->count();

                $comments = DB::table('board_comments')
                    ->where('board_id', $board->id)
                    ->whereNull('deleted_at')
                    ->where('status', 'published')
                    ->count();

                if ((int) $board->posts_count === $posts && (int) $board->comments_count === $comments) {
                    continue;
                }

                DB::table('boards')->where('id', $board->id)->update([
                    'posts_count' => $posts,
                    'comments_count' => $comments,
                ]);
                $changed++;
            }

            if ($boards->count() < self::CHUNK) {
                break;
            }
        }

        $context->logger->info('[board:1.3.2] 게시판 집계 재계산 완료 — 게시판 '.$total.'개 중 '.$changed.'개의 값이 바뀜(공개 글 기준)');
    }
}
