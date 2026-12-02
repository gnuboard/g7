<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_2\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기존 글·댓글을 새글 모음 집계 테이블(board_new)에 백필합니다.
 *
 * 1.3.2 는 새글 모음 화면을 신설하고, 그 화면은 집계 테이블을 읽는다. 신규 설치는 빈 테이블로
 * 시작해도 되지만(이후 작성이 적재 리스너를 탄다), 기존 설치본은 이미 쌓인 글·댓글이 집계 테이블에
 * 없어 새 화면이 빈 목록으로 보인다.
 *
 * **한 번에 INSERT SELECT 하지 않는다.** 작은 사이트에서는 가볍지만 운영 사이트는 수십만 행일 수
 * 있고, 그러면 잠금이 길어진다 — id 범위로 나눠(`chunkById` 와 같은 방식) 배치 upsert 한다.
 *
 * 소프트 삭제된 글·댓글도 싣는다 — 복구되면 다시 보여야 하고, 조회가 `deleted_at` 을 보기 때문에
 * 삭제 상태에서는 저절로 빠진다. 블라인드·비밀글도 같은 이유로 싣는다(상태는 집계 행에 없다).
 *
 * 보존 기간 설정(`basic_defaults.new_retention_days`)이 0(영구 보존)이 아니면 그 기간 안의 것만
 * 싣는다 — 어차피 정리 스케줄이 지울 행을 넣느라 업그레이드를 길게 끌 이유가 없다.
 *
 * 멱등하다 — `(newable_type, newable_id)` 가 unique 이고 `insertOrIgnore` 로 넣으므로 재실행이
 * 행을 늘리지 않는다.
 *
 * V-1 안전: 코어 파사드만 쓰고 모듈 클래스(모델·Repository)에 의존하지 않는다. `newable_type` 은
 * 그 시점의 모델 클래스 이름을 **동결한 문자열**이다.
 */
class BackfillBoardNew implements DataMigration
{
    /**
     * 모듈 식별자
     */
    private const MODULE_IDENTIFIER = 'sirsoft-board';

    /**
     * 게시글 대상 유형 (1.3.2 시점 모델 클래스 동결본)
     */
    private const TYPE_POST = 'Modules\\Sirsoft\\Board\\Models\\Post';

    /**
     * 댓글 대상 유형 (1.3.2 시점 모델 클래스 동결본)
     */
    private const TYPE_COMMENT = 'Modules\\Sirsoft\\Board\\Models\\Comment';

    /**
     * 한 배치에 읽고 넣을 행 수
     */
    private const CHUNK = 500;

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'BackfillBoardNew';
    }

    /**
     * 글·댓글을 집계 테이블에 백필합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable('board_new')) {
            $context->logger->info('[board:1.3.2] board_new 테이블 미존재 — 새글 모음 백필 스킵(마이그레이션이 먼저 돌아야 한다)');

            return;
        }

        $since = $this->retentionBoundary();

        $posts = $this->backfill('board_posts', self::TYPE_POST, $since);
        $comments = $this->backfill('board_comments', self::TYPE_COMMENT, $since);

        $context->logger->info(
            '[board:1.3.2] 새글 모음 백필 완료 — 글 '.$posts.'행, 댓글 '.$comments.'행'
            .($since === null ? ' (보존 기간 영구)' : ' (기준 '.$since.' 이후)')
        );
    }

    /**
     * 보존 기간 설정에서 백필 하한 시각을 구합니다.
     *
     * @return string|null 하한 시각 (영구 보존이면 null)
     */
    private function retentionBoundary(): ?string
    {
        $days = (int) g7_module_settings(self::MODULE_IDENTIFIER, 'basic_defaults.new_retention_days', 90);

        return $days > 0 ? now()->subDays($days)->toDateTimeString() : null;
    }

    /**
     * 한 원본 표를 id 범위로 나눠 집계 테이블에 넣습니다.
     *
     * @param  string  $table  원본 표 이름 (`board_posts` 또는 `board_comments`)
     * @param  string  $type  집계 행에 적을 대상 유형
     * @param  string|null  $since  이 시각 이후만 싣는다 (null 이면 전부)
     * @return int 넣은 행 수 (이미 있던 행은 세지 않는다)
     */
    private function backfill(string $table, string $type, ?string $since): int
    {
        $inserted = 0;
        $lastId = 0;

        while (true) {
            $rows = DB::table($table)
                ->select(['id', 'board_id', 'user_id', 'created_at'])
                ->where('id', '>', $lastId)
                ->when($since !== null, fn ($q) => $q->where('created_at', '>=', $since))
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            $lastId = (int) $rows->last()->id;

            $payload = [];
            foreach ($rows as $row) {
                $payload[] = [
                    'board_id' => (int) $row->board_id,
                    'newable_type' => $type,
                    'newable_id' => (int) $row->id,
                    'user_id' => $row->user_id !== null ? (int) $row->user_id : null,
                    'created_at' => $row->created_at,
                ];
            }

            // unique(newable_type, newable_id) 충돌은 이미 적재된 행이다 — 조용히 넘긴다(멱등)
            $inserted += DB::table('board_new')->insertOrIgnore($payload);

            if ($rows->count() < self::CHUNK) {
                break;
            }
        }

        return $inserted;
    }
}
