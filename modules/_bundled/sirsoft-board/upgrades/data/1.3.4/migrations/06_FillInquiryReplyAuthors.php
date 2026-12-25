<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_4\Migrations;

use App\Extension\Cache\CacheDriverFactory;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 작성자 없이 저장된 상품문의 답변의 글쓴이를 활동 기록으로 채웁니다.
 *
 * 1.3.3 까지 상품문의 답변은 답변한 회원을 남기지 않아 「비회원」 글로 보였다. 답변자는 문의 표에도 없고, 답변 글의
 * 등록 활동 기록(`post.create`)에만 남아 있다.
 *
 * 대상: `ecommerce_product_inquiries` 로 이어진 원글의 답변(휴지통 포함) 가운데 회원도 이름도 빈 글. 등록 기록의 회원이 지금도
 * 있을 때만 채운다. 기록이 보관 기간이 지나 지워졌거나 회원이 없으면 추측하지 않고 그대로 둔다. `updated_at` 은 바꾸지 않는다.
 *
 * idempotent: 채운 글은 다음 실행에서 대상이 아니다.
 * V-1 안전: Illuminate 파사드(DB·Schema)와 코어 캐시 팩토리만 쓴다.
 */
class FillInquiryReplyAuthors implements DataMigration
{
    /** 한 번에 처리하는 답변 수 */
    private const CHUNK = 500;

    /** 글 모델 이름 (활동 기록·상품문의의 연결 대상 값) */
    private const POST = 'Modules\\Sirsoft\\Board\\Models\\Post';

    /** 채운 뒤 비울 게시판 캐시 태그 (05번 스텝과 같은 범위) */
    private const CACHE_TAGS = ['board-menu', 'board-list', 'board-posts', 'board-stats'];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'FillInquiryReplyAuthors';
    }

    /**
     * 작성자가 빈 상품문의 답변을 채웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        foreach (['board_posts', 'ecommerce_product_inquiries', 'activity_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $context->logger->info("[board:1.3.4] {$table} 표 없음 — 문의 답변 작성자 채우기 건너뜀");

                return;
            }
        }

        $filled = 0;
        $unknown = 0;
        $lastId = 0;

        do {
            $ids = DB::table('board_posts as r')
                ->where('r.id', '>', $lastId)
                ->whereNull('r.user_id')
                ->where(fn ($query) => $query->whereNull('r.author_name')->orWhere('r.author_name', ''))
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('ecommerce_product_inquiries as i')
                    ->whereColumn('i.inquirable_id', 'r.parent_id')
                    ->where('i.inquirable_type', self::POST))
                ->orderBy('r.id')
                ->limit(self::CHUNK)
                ->pluck('r.id');

            if ($ids->isNotEmpty()) {
                $lastId = (int) $ids->last();
                $authors = $this->authorsOf($ids->all());
                foreach ($authors as $postId => $userId) {
                    $filled += DB::table('board_posts')->where('id', $postId)->whereNull('user_id')->update(['user_id' => $userId]);
                }
                $unknown += $ids->count() - count($authors);
            }
        } while ($ids->count() === self::CHUNK);

        if ($filled > 0) {
            try {
                CacheDriverFactory::extension('module', 'sirsoft-board')->flushTags(self::CACHE_TAGS);
            } catch (\Throwable $e) {
                $context->logger->warning('[board:1.3.4] 게시판 캐시 비우기 실패(다음 저장 때 갱신됨): '.$e->getMessage());
            }
        }

        $context->logger->info("[board:1.3.4] 문의 답변 작성자 채우기 완료 — 채움 {$filled}건, 활동 기록이나 회원이 없어 그대로 둔 답변 {$unknown}건");
    }

    /**
     * 글마다 등록 활동 기록에 남은, 지금도 있는 회원을 찾습니다.
     *
     * @param  array<int, int>  $postIds  글 번호
     * @return array<int, int> 글 번호 => 회원 번호
     */
    private function authorsOf(array $postIds): array
    {
        return DB::table('activity_logs as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.loggable_type', self::POST)
            ->whereIn('a.loggable_id', $postIds)
            ->where('a.action', 'post.create')
            ->orderByDesc('a.id')
            ->pluck('a.user_id', 'a.loggable_id')
            ->map(fn ($userId): int => (int) $userId)
            ->all();
    }
}
