<?php

namespace Modules\Sirsoft\Board\Tests\Feature;

require_once __DIR__.'/../ModuleTestCase.php';

use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Services\PostService;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 글이 많은 게시판의 항목순 목록과 이전/다음 글
 *
 * 글 수는 환경 변수 `G7_POST_FIELD_SCALE` 로 바꾼다(기본 3,000건. 10만 건 실측은 100000 을 준다). 기본 실행은 순서가 맞는지를,
 * 1만 건 이상에서는 목록 첫 화면이 1초 안에 나오는지도 잰다.
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldSortScaleTest extends BoardTestCase
{
    use BuildsPostFields;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-scale';
    }

    /**
     * 항목을 비우고 비회원이 읽을 수 있는 게시판으로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        $this->setGuestPermissions(['posts.read']);
    }

    /**
     * 글을 한꺼번에 넣고 열에 여덟 건에 숫자와 지역 값을 답니다 (열에 하나는 비밀글).
     *
     * @param  int  $count  글 수
     * @param  int  $feeId  숫자 항목 ID
     * @param  int  $regionId  선택 항목 ID
     * @return int 첫 글 ID
     */
    private function seedPosts(int $count, int $feeId, int $regionId): int
    {
        $template = DB::table('board_posts')->where('id', $this->createTestPost(['title' => '견본']))->first();
        $first = (int) $template->id + 1;
        $owner = PostFields::OWNER_POST;

        for ($offset = 0; $offset < $count; $offset += 2000) {
            $posts = $fees = $regions = [];
            for ($n = $offset; $n < min($offset + 2000, $count); $n++) {
                $id = $first + $n;
                $at = now()->subMinutes($count - $n)->toDateTimeString();
                $posts[] = ['id' => $id, 'title' => '글 '.$n, 'is_secret' => $n % 10 === 3, 'created_at' => $at, 'updated_at' => $at] + (array) $template;
                if ($n % 10 < 8) {
                    $fee = ($n * 7919) % 50000;
                    $fees[] = ['field_definition_id' => $feeId, 'owner_type' => $owner, 'owner_id' => $id, 'value_number' => $fee, 'value_index' => (string) $fee];
                    $regions[] = ['field_definition_id' => $regionId, 'owner_type' => $owner, 'owner_id' => $id, 'value_index' => $n % 3 === 0 ? 'busan' : 'seoul'];
                }
            }
            DB::table('board_posts')->insert($posts);
            DB::table('field_values')->insert($fees);
            DB::table('field_values')->insert($regions);
        }

        return $first;
    }

    /**
     * 항목순 목록이 값 순서대로 나오고(값 없는 글과 볼 수 없는 비밀글은 뒤), 이전/다음 글이 그 순서와 같다.
     *
     * @scenario case=sort_scale
     *
     * @effects field_sort_is_correct_and_fast_on_large_board
     *
     * @return void 반환값 없음
     */
    public function test_field_sorted_list_on_large_board(): void
    {
        $count = max(100, (int) (getenv('G7_POST_FIELD_SCALE') ?: 3000));
        $fields = $this->defineEventFields();
        $this->seedPosts($count, (int) $fields['fee']->id, (int) $fields['region']->id);

        $report = [];
        foreach (['fee' => ['ASC', 'DESC'], 'region' => ['ASC']] as $key => $directions) {
            foreach ($directions as $direction) {
                $this->updateBoardSettings(['order_by' => 'field', 'order_direction' => $direction, 'order_field_key' => $key]);
                foreach ([1, (int) ceil($count * 0.6 / 20), (int) floor($count * 0.95 / 20)] as $page) {
                    $start = microtime(true);
                    $rows = $this->getJson($this->postsUrl('?page='.$page))->assertOk()->json('data.data');
                    $seconds = round(microtime(true) - $start, 3);
                    $report["{$key} {$direction} {$page}쪽"] = $seconds;

                    // 같은 조건을 PHP 로 다시 정렬한 결과와 같은 쪽인지 본다
                    $this->assertSame($this->expectedPage($fields[$key]->id, $key === 'fee' ? 'value_number' : 'value_index', $direction, $page, count($rows)), array_column($rows, 'id'), "{$key} {$direction} {$page}쪽");
                    if ($count >= 10000 && $page === 1) {
                        $this->assertLessThan(1.0, $seconds, "목록 첫 화면 {$key} {$direction}");
                    }
                }

                $ids = array_column($this->getJson($this->postsUrl('?page=1'))->json('data.data'), 'id');
                $start = microtime(true);
                $adjacent = app(PostService::class)->getAdjacentPosts($this->board->slug, $ids[5], context: 'user');
                $report["{$key} {$direction} 이전/다음"] = round(microtime(true) - $start, 3);
                $this->assertSame([$ids[4], $ids[6]], [$adjacent['prev']?->id, $adjacent['next']?->id]);
            }
        }

        if ($count >= 10000) {
            fwrite(STDERR, PHP_EOL.json_encode(['posts' => $count, 'seconds' => $report], JSON_UNESCAPED_UNICODE).PHP_EOL);
        }
    }

    /**
     * 한 쪽에 놓여야 할 글 ID 를 PHP 정렬로 구합니다.
     *
     * @param  int  $definitionId  항목 ID
     * @param  string  $column  값 칸
     * @param  string  $direction  정렬 방향
     * @param  int  $page  쪽 번호
     * @param  int  $perPage  쪽당 글 수
     * @return array<int, int> 글 ID 순서
     */
    private function expectedPage(int $definitionId, string $column, string $direction, int $page, int $perPage): array
    {
        $values = DB::table('field_values')->where('field_definition_id', $definitionId)->pluck($column, 'owner_id')->all();
        $rows = [];
        foreach (DB::table('board_posts')->where('board_id', $this->board->id)->orderBy('id')->pluck('is_secret', 'id') as $id => $secret) {
            // 비회원은 비밀글을 볼 수 없으므로 값 없는 글로 놓인다
            $rows[] = [(int) $id, $secret ? null : ($values[$id] ?? null)];
        }
        $sign = $direction === 'ASC' ? 1 : -1;
        usort($rows, fn (array $a, array $b) => [$a[1] === null] <=> [$b[1] === null]
            ?: $sign * ($a[1] <=> $b[1]) ?: $sign * ($a[0] <=> $b[0]));
        $size = (int) ($this->getJson($this->postsUrl('?page=1'))->json('data.pagination.per_page') ?? $perPage);

        return array_column(array_slice($rows, ($page - 1) * $size, $perPage), 0);
    }
}
