<?php

namespace Tests\Feature\Support;

use App\Contracts\Repositories\LayoutRepositoryInterface;
use App\Enums\ExtensionStatus;
use App\Enums\LayoutSourceType;
use App\Extension\Layout\LayoutRowSynchronizer;
use App\Models\Template;
use App\Models\TemplateLayout;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * 레이아웃 본문 흘려 읽기 — 소비처·메서드 안 수정 잠금
 *
 * 계획 §3-2 가 이름으로 짚은 조회(`getByTemplateIdWithFilter`·`getWithTrashedByTemplateId`·`getOverridesByTemplateId`·
 * `softDeleteBySource` 외)는 흘려 읽기판(`stream…`)을 새로 두고 소비처를 그쪽으로 옮겨 고쳤다. 저장소 메서드 자체는 잠겨
 * 있었지만, 소비처를 옛 전량판으로 되돌리거나 메서드 안의 흘려 읽기를 `->get()` 으로 되돌려도 초록이었다.
 */
class GuardParityConsumerStreamingTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> 기록한 SQL */
    private array $queries = [];

    /**
     * 이후 실행되는 레이아웃 테이블 SELECT 를 기록하기 시작합니다.
     *
     * @return void 반환값 없음
     */
    private function listenLayoutSelects(): void
    {
        $this->queries = [];
        DB::listen(function (QueryExecuted $query): void {
            if (stripos($query->sql, 'select') === 0 && preg_match('/from [`"]?\w*template_layouts[`"]?(\s|$)/i', $query->sql)) {
                $this->queries[] = $query->sql;
            }
        });
    }

    /**
     * 행(본문 포함)을 싣는 레이아웃 조회가 모두 묶음 단위(id 목록 또는 limit)인지 단언합니다.
     *
     * @param  string  $path  관찰한 경로 이름
     * @return void 반환값 없음
     */
    private function assertLayoutRowsReadInChunks(string $path): void
    {
        // 열쇠(id)만 고르는 조회는 본문이 없어 괜찮다.
        $rowLoads = array_values(array_filter($this->queries, static fn (string $sql): bool => preg_match('/^select\s+[`"]?[^`"\s]+[`"]?\.[`"]?id[`"]?\s+from/i', $sql) !== 1));

        $this->assertNotEmpty($rowLoads, "{$path}: 레이아웃 행을 싣는 조회가 없다 — 관찰 대상이 실행되지 않았다.");
        foreach ($rowLoads as $sql) {
            $this->assertMatchesRegularExpression('/\blimit\b|[`"]?id[`"]?\s+in\s*\(/i', $sql, "{$path}: 묶음 없이 레이아웃 본문을 한꺼번에 읽었다:\n{$sql}");
        }
    }

    /**
     * 흘려 읽기판이 있는 전량 조회 이름 — `LayoutRepository` 에 `streamX` 와 `getX` 가 함께 있으면 `getX` 다.
     *
     * @return array<int, string> 전량 조회 메서드 이름
     */
    private function fullLoadSiblingsOfStreamedQueries(): array
    {
        $source = (string) file_get_contents(app_path('Repositories/LayoutRepository.php'));
        preg_match_all('/public function stream(\w+)\s*\(/', $source, $streams);

        return array_values(array_filter(
            array_map(static fn (string $suffix): string => 'get'.$suffix, $streams[1]),
            static fn (string $get): bool => preg_match('/public function '.$get.'\s*\(/', $source) === 1,
        ));
    }

    /**
     * 레이아웃 저장소를 부르는 코드(저장소·시험 밖)는 흘려 읽기판이 있는 조회를 옛 전량판으로 부르지 않는다.
     *
     * 모집단은 저장소 소스에서 파생한다 — `streamX`/`getX` 짝. 레이아웃 저장소를 받는 이름(`layoutRepository`·`layouts`·
     * 인터페이스 해석)으로 부른 호출만 센다. 같은 이름의 다른 저장소(첨부의 `getBySourceIdentifier` 등)는 대상이 아니다.
     *
     * @scenario case=layout_consumers_use_streamed_reads
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function layout_consumers_never_call_the_full_load_sibling_of_a_streamed_query(): void
    {
        $siblings = $this->fullLoadSiblingsOfStreamedQueries();
        $this->assertNotEmpty($siblings, '흘려 읽기판을 가진 전량 조회를 하나도 찾지 못했다 — 파생식이 낡았다.');

        $receiver = '(?:->\s*(?:layoutRepository|layouts)|LayoutRepositoryInterface::class\s*\))\s*->\s*';
        $fullLoad = '/'.$receiver.'('.implode('|', $siblings).')\s*\(/';
        $streamed = '/'.$receiver.'stream\w+\s*\(/';

        $finder = Finder::create()->files()->name('*.php')
            ->in(array_filter([app_path(), base_path('modules/_bundled'), base_path('plugins/_bundled'), base_path('templates/_bundled')], 'is_dir'))
            ->exclude(['vendor', 'node_modules', 'tests'])
            ->notPath('#^Repositories/#');

        $violations = [];
        $streamedCalls = 0;
        foreach ($finder as $file) {
            $code = $file->getContents();
            $streamedCalls += preg_match_all($streamed, $code);
            if (preg_match_all($fullLoad, $code, $m, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($m[1] as [$name, $offset]) {
                    $violations[] = $file->getRelativePathname().':'.(substr_count(substr($code, 0, $offset), "\n") + 1).' '.$name;
                }
            }
        }

        $this->assertGreaterThan(0, $streamedCalls, '흘려 읽기 소비처를 하나도 찾지 못했다 — 받는 이름 패턴이 낡았다.');
        $this->assertSame([], $violations, "흘려 읽기판이 있는데 레이아웃 본문을 전량으로 읽는 소비처:\n".implode("\n", $violations));
    }

    /**
     * 조각 저장소도 흘려 읽기판이 있는 조회를 소비처가 전량판으로 부르지 않는다 (계획 §3-2 「조각 저장소 — 수정본 판정·고아 정리·복원」).
     *
     * 위 시험은 레이아웃 저장소만 본다. 조각 저장소의 소비처(업데이트 모달의 수정본 판정, 템플릿 고아 조각 정리,
     * 편집기 검색)는 받는 이름이 제각각이라 그 시험 밖이었고, 전량판으로 되돌려도 초록이었다. 여기서는 받는 이름을
     * 손으로 적지 않고 **파일마다 조각 저장소 인터페이스로 선언한 변수 이름**에서 파생한다.
     *
     * 예외는 조각 목록 화면 하나다 — (종류, 대상) 범위를 통째로 묶어 「화면에 적용되는 조각」을 판정하므로 한 번에
     * 읽는다(관리자 템플릿 41행 실측 1.3MB). 그 파일에서 그 메서드를 **한 번만** 허용해, 같은 파일의 다른 자리가
     * 전량판으로 돌아가면 잡힌다.
     *
     * @scenario case=fragment_consumers_use_streamed_reads
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function fragment_consumers_never_call_the_full_load_sibling_of_a_streamed_query(): void
    {
        $source = (string) file_get_contents(app_path('Repositories/LayoutExtensionRepository.php'));
        preg_match_all('/public function stream(\w+)\s*\(/', $source, $streams);
        $siblings = array_values(array_filter(
            array_map(static fn (string $suffix): string => 'get'.$suffix, $streams[1]),
            static fn (string $get): bool => preg_match('/public function '.$get.'\s*\(/', $source) === 1,
        ));
        $this->assertNotEmpty($siblings, '흘려 읽기판을 가진 조각 전량 조회를 하나도 찾지 못했다 — 파생식이 낡았다.');

        $allowed = ['Services/LayoutExtensionService.php' => ['getByTemplateId' => 1]];

        $finder = Finder::create()->files()->name('*.php')
            ->in(array_filter([app_path(), base_path('modules/_bundled'), base_path('plugins/_bundled'), base_path('templates/_bundled')], 'is_dir'))
            ->exclude(['vendor', 'node_modules', 'tests'])
            ->notPath('#^Repositories/#')
            ->contains('LayoutExtensionRepositoryInterface');

        $violations = [];
        $streamedCalls = 0;
        $allowedSeen = [];
        foreach ($finder as $file) {
            $code = $file->getContents();
            preg_match_all('/LayoutExtensionRepositoryInterface\s+\$(\w+)/', $code, $declared);
            $names = array_map(static fn (string $name): string => preg_quote($name, '/'), array_unique($declared[1]));
            $receiver = '(?:'.($names === [] ? '' : '->\s*(?:'.implode('|', $names).')|').'LayoutExtensionRepositoryInterface::class\s*\))\s*->\s*';

            $streamedCalls += preg_match_all('/'.$receiver.'stream\w+\s*\(/', $code);
            if (preg_match_all('/'.$receiver.'('.implode('|', $siblings).')\s*\(/', $code, $m, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            $path = str_replace('\\', '/', $file->getRelativePathname());
            foreach ($m[1] as [$name, $offset]) {
                $allowedSeen[$path][$name] = ($allowedSeen[$path][$name] ?? 0) + 1;
                if ($allowedSeen[$path][$name] > ($allowed[$path][$name] ?? 0)) {
                    $violations[] = $path.':'.(substr_count(substr($code, 0, $offset), "\n") + 1).' '.$name;
                }
            }
        }

        $this->assertGreaterThan(0, $streamedCalls, '조각 흘려 읽기 소비처를 하나도 찾지 못했다 — 받는 이름 파생이 낡았다.');
        $this->assertSame([], $violations, "흘려 읽기판이 있는데 조각 본문을 전량으로 읽는 소비처:\n".implode("\n", $violations));
        $this->assertSame($allowed, $allowedSeen, '허용 목록이 실제 호출과 다르다 — 낡은 허용 항목은 새 전량 조회를 가린다.');
    }

    /**
     * 출처의 레이아웃을 지울 때(모듈·플러그인 비활성화) 본문을 묶음 단위로 읽는다.
     *
     * @scenario case=source_soft_delete_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function soft_deleting_an_extensions_layouts_reads_bodies_in_chunks(): void
    {
        $template = Template::factory()->create(['user_modified_at' => null, 'status' => ExtensionStatus::Active->value]);
        TemplateLayout::factory()->count(30)->fromModule('acme-soft-delete')->sequence(
            fn ($sequence) => ['name' => 'soft_delete_probe_'.$sequence->index]
        )->create(['template_id' => $template->id]);

        $this->listenLayoutSelects();
        $deleted = app(LayoutRepositoryInterface::class)->softDeleteBySource('acme-soft-delete', LayoutSourceType::Module);

        $this->assertSame(30, $deleted);
        $this->assertLayoutRowsReadInChunks('softDeleteBySource');
    }

    /**
     * 출처의 지운 레이아웃을 되살릴 때 본문을 묶음 단위로 읽는다.
     *
     * @scenario case=source_restore_chunked
     *
     * @effects layout_body_reads_are_chunked
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function restoring_an_extensions_layouts_reads_bodies_in_chunks(): void
    {
        $template = Template::factory()->create(['user_modified_at' => null, 'status' => ExtensionStatus::Active->value]);
        TemplateLayout::factory()->count(30)->fromModule('acme-restore')->sequence(
            fn ($sequence) => ['name' => 'restore_probe_'.$sequence->index]
        )->create(['template_id' => $template->id])->each->delete();

        $this->listenLayoutSelects();
        $restored = app(LayoutRepositoryInterface::class)->restoreBySource('acme-restore', LayoutSourceType::Module);

        $this->assertSame(30, $restored);
        $this->assertLayoutRowsReadInChunks('restoreBySource');
    }

    /**
     * 템플릿이 소유한 레이아웃 행(자기 레이아웃 + 오버라이드)도 흘려 읽는다 — 계획 §3-2 의 「같은 전량 조회를 두 번 불러
     * concat」 갈래다.
     *
     * @scenario case=template_owned_layout_rows_stream
     *
     * @effects owned_layout_rows_stream_in_chunks
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function rows_owned_by_a_template_are_streamed_in_chunks(): void
    {
        $template = Template::factory()->create(['user_modified_at' => null, 'type' => 'user', 'status' => ExtensionStatus::Active->value]);
        TemplateLayout::factory()->count(30)->sequence(
            fn ($sequence) => ['name' => 'template_probe_'.$sequence->index]
        )->create(['template_id' => $template->id, 'source_type' => LayoutSourceType::Template, 'source_identifier' => null]);

        $this->listenLayoutSelects();
        $rows = (new \ReflectionMethod(LayoutRowSynchronizer::class, 'rowsOwnedBy'))
            ->invoke(app(LayoutRowSynchronizer::class), 'templates', $template->identifier);

        $this->assertInstanceOf(\Generator::class, $rows);
        $names = [];
        foreach ($rows as $row) {
            $names[] = $row->name;
        }

        $this->assertCount(30, $names);
        $this->assertLayoutRowsReadInChunks('rowsOwnedBy(templates)');
    }
}
