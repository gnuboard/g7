<?php

namespace Tests\Feature\Layout;

use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Enums\LayoutSourceType;
use App\Extension\Traits\InvalidatesLayoutCache;
use App\Models\Template;
use App\Models\TemplateLayout;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 레이아웃 본문 전량 적재 회귀 테스트
 *
 * `LayoutRepository` 는 자기 주석에 「sirsoft-admin_basic 102행 = 17MB 이상, 전량 적재는 메모리 한계를 넘는다」를
 * 적어 두고 4개 메서드만 컬럼 선택·청크로 고쳤다. 같은 파일의 형제 조회와 그 소비처는 본문(`content`)이
 * 필요 없거나 한 행씩만 필요한데도 `->get()` 으로 전량을 실었다. 캐시 무효화 경로는 키만 만드는데 본문을 읽고,
 * 루프 안에서 행마다 템플릿을 지연 로드(N+1)했다.
 */
class LayoutQueryContentOmissionTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> 기록한 SQL */
    private array $queries = [];

    /**
     * 이후 실행되는 SQL 을 기록하기 시작합니다.
     *
     * @return void 반환값 없음
     */
    private function listenQueries(): void
    {
        $this->queries = [];
        DB::listen(function (QueryExecuted $query): void {
            $this->queries[] = $query->sql;
        });
    }

    /**
     * 레이아웃 테이블을 본문까지 읽은 질의 수 (`select *` 또는 `content` 컬럼 명시).
     *
     * @return int 질의 수
     */
    private function contentLoadingLayoutQueries(): int
    {
        return count(array_filter($this->queries, static function (string $sql): bool {
            if (! preg_match('/from [`"]?\w*template_layouts[`"]?/i', $sql)) {
                return false;
            }

            return (bool) preg_match('/select\s+\*|select [`"]?\w*template_layouts[`"]?\.\*|[`"]content[`"]/i', $sql);
        }));
    }

    /**
     * 템플릿 테이블 단건 조회 수 (지연 로드 N+1 관찰용).
     *
     * @return int 질의 수
     */
    private function templateLookups(): int
    {
        return count(array_filter($this->queries, static fn (string $sql): bool => (bool) preg_match('/from [`"]?\w*templates[`"]?\s/i', $sql)));
    }

    /**
     * 확장 레이아웃 캐시 무효화는 본문을 읽지 않고 템플릿을 행마다 조회하지 않는다.
     *
     * @scenario case=cache_invalidation_reads_no_body
     *
     * @effects layout_queries_omit_body_when_unused
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function extension_layout_cache_invalidation_reads_no_layout_body_and_no_per_row_template_lookup(): void
    {
        $templates = Template::factory()->count(3)->create();
        foreach ($templates as $template) {
            TemplateLayout::factory()->count(4)->fromModule('acme-omission')->create(['template_id' => $template->id]);
        }

        $subject = new class(app(LayoutRepositoryInterface::class))
        {
            use InvalidatesLayoutCache;

            /**
             * 트레이트가 쓸 레이아웃 저장소를 받습니다.
             *
             * @param  LayoutRepositoryInterface  $layoutRepository  레이아웃 저장소
             */
            public function __construct(public LayoutRepositoryInterface $layoutRepository) {}

            /**
             * 확장 레이아웃 캐시 무효화를 실행합니다.
             *
             * @param  string  $identifier  모듈 식별자
             * @return void 반환값 없음
             */
            public function run(string $identifier): void
            {
                $this->invalidateExtensionLayoutCache($identifier, 'module');
            }
        };

        $this->listenQueries();
        $subject->run('acme-omission');

        $this->assertSame(0, $this->contentLoadingLayoutQueries(), "캐시 키만 만드는 경로가 레이아웃 본문을 읽었다:\n".implode("\n", $this->queries));
        $this->assertLessThanOrEqual(1, $this->templateLookups(), '레이아웃 12행에 템플릿 조회가 행마다 따로 났다(N+1):'."\n".implode("\n", $this->queries));
    }

    /**
     * 캐시 키 행은 식별 컬럼만 싣고 본문은 싣지 않는다.
     *
     * @scenario case=cache_key_rows_identity_only
     *
     * @effects layout_queries_omit_body_when_unused
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function cache_key_rows_carry_identity_columns_but_not_the_body(): void
    {
        $template = Template::factory()->create();
        TemplateLayout::factory()->count(2)->fromPlugin('acme-keys')->create(['template_id' => $template->id]);

        $rows = app(LayoutRepositoryInterface::class)->getCacheKeyRowsBySource('acme-keys', LayoutSourceType::Plugin);

        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('content', $row->getAttributes());
            $this->assertSame($template->identifier, $row->template?->identifier);
            $this->assertNotNull($row->name);
        }
    }

    /**
     * 템플릿이 덮어쓴 레이아웃의 캐시 키 행도 식별 컬럼만 싣는다 (템플릿 갱신 때 캐시 지우기).
     *
     * 위 시험의 형제 조회다. 템플릿 갱신은 덮어쓴 레이아웃의 캐시를 지우려고 이 행들을 읽는데 쓰는 것은 이름과
     * 템플릿뿐이다 — 컬럼 제한이 빠지면 덮어쓴 레이아웃 본문 전량이 그 요청에 올라간다.
     *
     * @scenario case=override_cache_key_rows_identity_only
     *
     * @effects layout_queries_omit_body_when_unused
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function override_cache_key_rows_carry_identity_columns_but_not_the_body(): void
    {
        $template = Template::factory()->create();
        TemplateLayout::factory()->count(2)->create([
            'template_id' => $template->id,
            'source_type' => LayoutSourceType::Template,
            'source_identifier' => $template->identifier,
        ]);

        $rows = app(LayoutRepositoryInterface::class)->getOverrideCacheKeyRowsByTemplateId($template->id);

        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('content', $row->getAttributes());
            $this->assertNotNull($row->name);
        }
    }

    /**
     * 흘려 읽은 행이 청크 경계를 넘어도 전량 조회와 같은 순서·집합이다.
     *
     * @scenario case=streamed_rows_match_full_load
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function streamed_rows_match_the_full_load_across_chunk_boundaries_in_name_order(): void
    {
        $template = Template::factory()->create();
        // 청크(25행) 경계를 두 번 넘긴다 — 이름 순서와 기본키 순서를 일부러 어긋나게 만든다
        foreach (range(60, 1) as $i) {
            TemplateLayout::factory()->fromModule('acme-stream')->create([
                'template_id' => $template->id,
                'name' => sprintf('acme-stream.layout_%03d', $i),
            ]);
        }

        $repository = app(LayoutRepositoryInterface::class);

        $full = $repository->getByTemplateIdWithFilter($template->id, 'module', 'acme-stream')->pluck('id')->all();
        $streamed = $repository->streamByTemplateIdWithFilter($template->id, 'module', 'acme-stream')->map(fn ($row) => $row->id)->all();

        $this->assertSame($full, array_values($streamed), '흘려 읽은 결과가 전량 조회와 다르다 — 누락 또는 순서 어긋남.');

        $bySource = $repository->streamBySourceIdentifier('acme-stream', LayoutSourceType::Module)->map(fn ($row) => $row->id)->all();
        $this->assertEqualsCanonicalizing($full, array_values($bySource));
    }

    /**
     * 본문을 싣는 질의는 청크 단위 키 목록으로 묶인다.
     *
     * @scenario case=streaming_loads_one_chunk_per_query
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function streaming_never_loads_more_than_one_chunk_of_bodies_per_query(): void
    {
        $template = Template::factory()->create();
        TemplateLayout::factory()->count(60)->fromModule('acme-chunk')->create(['template_id' => $template->id]);

        $this->listenQueries();

        $count = 0;
        foreach (app(LayoutRepositoryInterface::class)->streamBySourceIdentifier('acme-chunk', LayoutSourceType::Module) as $row) {
            $this->assertIsArray($row->content, '흘려 읽는 행에도 본문은 실려 있어야 한다.');
            $count++;
        }

        $this->assertSame(60, $count);

        $bodyQueries = array_values(array_filter($this->queries, static fn (string $sql): bool => (bool) preg_match('/select \*.*template_layouts/i', $sql)));
        $this->assertGreaterThanOrEqual(3, count($bodyQueries), '본문 질의가 청크로 나뉘지 않았다 — 60행을 한 번에 실었다.');
        foreach ($bodyQueries as $sql) {
            $this->assertMatchesRegularExpression('/ in \(/i', $sql, '본문을 싣는 질의가 키 목록으로 묶이지 않았다: '.$sql);
        }
    }
}
