<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_4\Migrations;

use App\Extension\Cache\CacheDriverFactory;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 비밀 상품문의의 공개 답변을 비밀로 돌리고, 자동 제목이 샌 답변 제목을 기본 제목으로 맞춥니다(결함 D3·D4, L14).
 *
 * 1.3.3 까지 상품문의가 비밀이어도 그 답변(대댓 원글)은 공개로 남을 수 있었고, 원글 제목을 내용 앞 50자로 자동 생성하면
 * 비밀 문의인데도 제목과 `Re: {제목}` 답변에 내용 일부가 노출됐다. 1.3.4 런타임(EcommerceInquiryHookListener)은
 * 신규·변경 문의에서 이를 막지만, 이미 저장된 글은 그대로다 — 이 스텝이 과거 데이터를 맞춘다.
 *
 * 대상: `ecommerce_product_inquiries`(inquirable = 게시글)로 이어진 비밀 원글. EC 테이블이 없으면 건너뛴다. 일반 글은 안 건드린다.
 *   - 살아 있거나 소프트 삭제된 공개 하위 글(답변의 답변 포함)을 비밀로 바꾼다(복원하면 공개로 되살아나므로 휴지통도 포함).
 *   - 원글 제목이 내용 앞 50자 자동 생성값(`mb_substr(strip_tags(content),0,50)`)과 같으면 기본 제목으로 바꾸고,
 *     하위 글의 `Re: {옛 제목}`(Re: 가 여러 번이어도) 을 `Re: {기본 제목}` 으로 맞춘다. 사용자가 직접 쓴 제목은 건드리지 않는다.
 * `updated_at` 은 바꾸지 않는다. 끝에 게시판 캐시 태그를 비워 목록·최근글에 옛 제목이 남지 않게 한다.
 *
 * idempotent: 공개 하위 글을 비밀로 바꾼 뒤에는 공개 하위가 없고, 제목을 기본값으로 바꾼 뒤에는 자동생성 조건이 거짓이라 다시 실행해도 그대로다.
 * V-1 안전: Illuminate 파사드(DB·Schema)와 코어 캐시 팩토리만 쓴다.
 */
class AlignSecretInquiryReplies implements DataMigration
{
    /** 한 번에 처리하는 원글 수 */
    private const CHUNK = 500;

    /** 정정 뒤 비울 게시판 캐시 태그 (03번 스텝과 같은 범위) */
    private const CACHE_TAGS = ['board-menu', 'board-list', 'board-posts', 'board-stats'];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'AlignSecretInquiryReplies';
    }

    /**
     * 비밀 상품문의의 하위 글 공개 여부와 자동 생성 제목을 바로잡습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        if (! Schema::hasTable('board_posts') || ! Schema::hasTable('ecommerce_product_inquiries')) {
            $context->logger->info('[board:1.3.4] 게시글 또는 상품문의 표 없음 — 비밀 문의 정정 건너뜀');

            return;
        }

        $default = (string) __('sirsoft-board::messages.inquiry.default_title');
        $counts = ['secured' => 0, 'parents' => 0, 'replies' => 0];
        $lastId = 0;

        do {
            $parents = DB::table('board_posts as p')
                ->where('p.id', '>', $lastId)
                ->where('p.is_secret', 1)
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('ecommerce_product_inquiries as i')
                    ->whereColumn('i.inquirable_id', 'p.id')
                    ->where('i.inquirable_type', 'Modules\\Sirsoft\\Board\\Models\\Post'))
                ->orderBy('p.id')
                ->limit(self::CHUNK)
                ->get(['p.id', 'p.title', 'p.content']);

            if ($parents->isNotEmpty()) {
                $lastId = (int) $parents->last()->id;
                DB::transaction(function () use ($parents, $default, &$counts): void {
                    $this->alignChunk($parents, $default, $counts);
                });
            }
        } while ($parents->count() === self::CHUNK);

        try {
            CacheDriverFactory::extension('module', 'sirsoft-board')->flushTags(self::CACHE_TAGS);
        } catch (\Throwable $e) {
            $context->logger->warning('[board:1.3.4] 게시판 캐시 비우기 실패(다음 저장 때 갱신됨): '.$e->getMessage());
        }

        $context->logger->info(
            '[board:1.3.4] 비밀 문의 정정 완료 — 비밀 전환 답변 '.$counts['secured'].'건, 제목 교정 원글 '.$counts['parents'].'건·답변 '.$counts['replies'].'건',
        );
    }

    /**
     * 원글 한 묶음의 하위 글을 비밀로 바꾸고 자동 생성 제목을 교체합니다.
     *
     * @param  Collection<int, object>  $parents  비밀 원글 (id·title·content)
     * @param  string  $default  기본 제목
     * @param  array{secured: int, parents: int, replies: int}  $counts  처리 건수 (더해서 돌려준다)
     * @return void 반환값 없음
     */
    private function alignChunk(Collection $parents, string $default, array &$counts): void
    {
        $oldTitles = [];
        foreach ($parents as $parent) {
            $generated = mb_substr(strip_tags((string) $parent->content), 0, 50);
            if ($generated !== '' && $generated !== $default && (string) $parent->title === $generated) {
                $oldTitles[(int) $parent->id] = $generated;
            }
        }

        if ($oldTitles !== []) {
            $counts['parents'] += DB::table('board_posts')->whereIn('id', array_keys($oldTitles))->update(['title' => $default]);
        }

        foreach ($this->descendants($parents) as $reply) {
            $changes = (int) $reply->is_secret === 0 ? ['is_secret' => 1] : [];
            $old = $oldTitles[$reply->root] ?? null;
            if ($old !== null && preg_match('/^((?:Re: )+)'.preg_quote($old, '/').'$/u', (string) $reply->title, $match) === 1) {
                $changes['title'] = $match[1].$default;
            }
            if ($changes !== []) {
                DB::table('board_posts')->where('id', $reply->id)->update($changes);
                $counts['secured'] += isset($changes['is_secret']) ? 1 : 0;
                $counts['replies'] += isset($changes['title']) ? 1 : 0;
            }
        }
    }

    /**
     * 원글들의 모든 하위 글(답변의 답변, 휴지통 포함)을 뿌리 원글 번호와 함께 모읍니다.
     *
     * @param  Collection<int, object>  $parents  원글
     * @return array<int, object> 하위 글 (id·title·is_secret·root)
     */
    private function descendants(Collection $parents): array
    {
        $roots = [];
        foreach ($parents as $parent) {
            $roots[(int) $parent->id] = (int) $parent->id;
        }

        $found = [];
        $frontier = array_keys($roots);
        while ($frontier !== []) {
            $next = [];
            foreach (array_chunk($frontier, self::CHUNK) as $ids) {
                foreach (DB::table('board_posts')->whereIn('parent_id', $ids)->get(['id', 'parent_id', 'title', 'is_secret']) as $row) {
                    $id = (int) $row->id;
                    if (isset($roots[$id])) {
                        continue; // 이미 본 글 — 부모가 도는 손상 데이터에서도 끝난다
                    }
                    $row->root = $roots[$id] = $roots[(int) $row->parent_id];
                    $found[] = $row;
                    $next[] = $id;
                }
            }
            $frontier = $next;
        }

        return $found;
    }
}
