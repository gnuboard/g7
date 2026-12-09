<?php

namespace Tests\Feature\Support;

use App\Console\Commands\Layout\LayoutCheckInstalledCommand;
use App\Enums\ExtensionStatus;
use App\Enums\LayoutExtensionType;
use App\Enums\LayoutSourceType;
use App\Extension\Helpers\ExtensionPendingHelper;
use App\Models\LanguagePack;
use App\Models\LayoutExtension;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Services\LanguagePack\LanguagePackSeedInjector;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 가드는 있는데 되돌리면 실패하는 시험이 없던 자리 + 운영자 안내 점검 명령의 본문 전량 적재.
 *
 * - `layout:check-installed`(관리자 경고가 운영자에게 실행을 안내)는 레이아웃·조각 행을 묶음으로 읽는다.
 * - 확장 대기 폴더 정리의 빈 폴더 제거는 디렉터리 링크를 따라가지 않는다(링크 너머 폴더를 지우지 않는다).
 * - 조각 소스 목록·언어팩 seed 는 판(변경 시각)이 같은 동안 다시 읽지 않는다.
 *
 * 스키마를 새로 만들지 않는다(DatabaseTransactions) — 테스트 DB 의 기존 행과 공존하므로 이 시험이 만든 행만 본다.
 */
class GuardParityUnlockedGuardsTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> 만든 디렉터리 링크 (정리용, 먼저 지운다) */
    private array $links = [];

    private ?string $workDir = null;

    /**
     * 링크를 먼저 걷고 작업 폴더를 지웁니다 — 링크를 남긴 채 지우면 대상 폴더 내용까지 지워질 수 있다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach (array_reverse($this->links) as $link) {
            @unlink($link);
        }
        if ($this->workDir !== null) {
            File::deleteDirectory($this->workDir);
        }

        parent::tearDown();
    }

    /**
     * 점검 명령은 템플릿의 레이아웃·조각 행을 본문째 한꺼번에 읽지 않는다 — 행을 싣는 조회는 모두 묶음 단위이고,
     * 결과는 종전과 같은 순서(레이아웃 이름 · 조각 대상·키)로 전부 점검된다.
     *
     * @scenario case=check_installed_command_streams_rows
     *
     * @effects check_installed_command_streams_rows
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function installed_layout_check_reads_layout_and_fragment_rows_in_chunks(): void
    {
        $template = Template::factory()->create(['identifier' => 'acme-check-stream', 'type' => 'user', 'status' => ExtensionStatus::Active->value]);
        TemplateLayout::factory()->count(30)->sequence(
            fn ($sequence) => ['name' => sprintf('check_probe_%02d', 29 - $sequence->index)]
        )->create(['template_id' => $template->id]);

        foreach (range(0, 29) as $i) {
            LayoutExtension::create([
                'template_id' => $template->id,
                'extension_type' => LayoutExtensionType::ExtensionPoint,
                'target_name' => sprintf('point_%02d', 29 - $i),
                'source_type' => LayoutSourceType::Module,
                'source_identifier' => 'acme-check-stream',
                'content' => ['extension_point' => sprintf('point_%02d', 29 - $i), 'components' => []],
                'priority' => 100,
                'is_active' => true,
            ]);
        }

        $selects = [];
        DB::listen(static function (QueryExecuted $query) use (&$selects): void {
            if (stripos($query->sql, 'select') === 0 && preg_match('/(template_layouts|template_layout_extensions)`/', $query->sql) === 1) {
                $selects[] = $query->sql;
            }
        });

        $command = app(LayoutCheckInstalledCommand::class);
        (new \ReflectionMethod($command, 'checkLayouts'))->invoke($command, $template);
        (new \ReflectionMethod($command, 'checkExtensions'))->invoke($command, $template);

        $rows = (new \ReflectionProperty($command, 'rows'))->getValue($command);
        $layoutNames = array_column(array_filter($rows, static fn (array $r): bool => $r['kind'] === 'layout'), 'name');
        $fragmentNames = array_column(array_filter($rows, static fn (array $r): bool => $r['kind'] === 'extension'), 'name');

        $expectedLayouts = array_map(static fn (int $i): string => sprintf('check_probe_%02d', $i), range(0, 29));
        $expectedFragments = array_map(static fn (int $i): string => sprintf('point_%02d', $i), range(0, 29));
        $this->assertSame($expectedLayouts, array_values($layoutNames), '레이아웃을 빠짐없이 이름순으로 점검해야 한다');
        $this->assertSame($expectedFragments, array_values($fragmentNames), '조각을 빠짐없이 대상 이름순으로 점검해야 한다');

        // 명령이 점검할 행(본문·원본 본문 포함 전 열)을 싣는 조회는 묶음 단위(id 목록 또는 limit)여야 한다. 열쇠(id)만 고르는
        // 조회와, 조각 적용 판정이 확장점 이름으로 거른 레이아웃의 `content` 만 읽는 조회는 이 축이 아니다.
        $rowLoads = array_values(array_filter($selects, static fn (string $sql): bool => preg_match('/^select\s+\*\s+from/i', $sql) === 1));
        foreach ($rowLoads as $sql) {
            $this->assertMatchesRegularExpression('/\blimit\b|`id`\s+in\s*\(/i', $sql, "묶음 없이 행을 한꺼번에 읽었다: {$sql}");
        }
        $this->assertGreaterThanOrEqual(4, count($rowLoads), '30행씩을 25개 묶음으로 읽으면 표마다 행 조회가 2번 이상이다');
    }

    /**
     * 대기 폴더의 빈 폴더 정리는 디렉터리 링크를 따라 들어가지 않는다 — 링크 너머(다른 확장·사이트 폴더)의 빈 폴더를
     * 지우지 않고, 정리 대상이 링크 자체여도 그 안을 훑지 않는다. 상위로 되돌아가는 링크면 끝없이 내려가는 자리다.
     *
     * 리눅스 호스팅 결함이다. Windows 는 권한 없이 심볼릭 링크를 만들 수 없어(정션은 PHP 가 링크로 보지 않는다) 이 PC
     * 에서는 건너뛰고, 되돌림 red 는 WSL 리눅스 실제 symlink 로 잰다.
     *
     * @scenario case=pending_empty_dir_cleanup_skips_links
     *
     * @effects pending_cleanup_never_follows_links
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function pending_empty_directory_cleanup_never_follows_a_directory_link(): void
    {
        $outside = $this->workDir().DIRECTORY_SEPARATOR.'outside';
        File::ensureDirectoryExists($outside.DIRECTORY_SEPARATOR.'keep-empty');
        $staging = $this->workDir().DIRECTORY_SEPARATOR.'staging';
        File::ensureDirectoryExists($staging.DIRECTORY_SEPARATOR.'gone-empty');

        if (! $this->makeSymlink($outside, $staging.DIRECTORY_SEPARATOR.'link')
            || ! $this->makeSymlink($outside, $this->workDir().DIRECTORY_SEPARATOR.'staging-link')) {
            $this->markTestSkipped('symlink 생성 실패 (Windows SeCreateSymbolicLink 권한 부족) — 되돌림 red 는 WSL 프로브');
        }

        $remove = new \ReflectionMethod(ExtensionPendingHelper::class, 'removeEmptyDirectories');

        $remove->invoke(null, $staging);
        $this->assertDirectoryDoesNotExist($staging.DIRECTORY_SEPARATOR.'gone-empty', '정리 대상 안의 빈 폴더는 지워야 한다');
        $this->assertDirectoryExists($outside.DIRECTORY_SEPARATOR.'keep-empty', '링크를 따라 들어가 링크 너머의 빈 폴더를 지웠다');

        $this->assertFalse($remove->invoke(null, $this->workDir().DIRECTORY_SEPARATOR.'staging-link'));
        $this->assertDirectoryExists($outside.DIRECTORY_SEPARATOR.'keep-empty', '정리 대상이 링크인데 그 안을 훑어 빈 폴더를 지웠다');
    }

    /**
     * 조각 소스 목록은 디렉터리 판(변경 시각)이 같은 동안 다시 나열하지 않는다 — 판이 바뀌면 다시 나열한다.
     *
     * 판을 그대로 둔 채 파일을 하나 더 넣어, 두 번째 호출이 목록을 다시 만들었는지(새 파일이 보이는지)로 기억을 잰다.
     *
     * @scenario case=fragment_source_listing_memoized
     *
     * @effects repeated_scans_reuse_unchanged_sources
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function fragment_source_listing_is_reused_while_the_directory_version_is_unchanged(): void
    {
        $dir = $this->workDir().DIRECTORY_SEPARATOR.'fragments';
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.DIRECTORY_SEPARATOR.'a.json', '{}');
        $old = time() - 30;
        $this->assertTrue(touch($dir, $old), '디렉터리 변경 시각을 맞추지 못했다 — 이 시험의 전제가 성립하지 않는다');
        clearstatcache(true, $dir);

        $command = app(LayoutCheckInstalledCommand::class);
        $collect = new \ReflectionMethod($command, 'collectFragmentSources');
        $names = static fn (array $sources): array => array_map(static fn (array $s): string => basename($s['path']), $sources);

        $this->assertSame(['a.json'], $names($collect->invoke($command, $dir, [])));

        file_put_contents($dir.DIRECTORY_SEPARATOR.'b.json', '{}');
        touch($dir, $old);
        clearstatcache(true, $dir);
        $this->assertSame(['a.json'], $names($collect->invoke($command, $dir, [])), '판이 같은데 디렉터리를 다시 나열했다 — 기억이 없다');

        touch($dir, $old + 10);
        clearstatcache(true, $dir);
        $again = $names($collect->invoke($command, $dir, []));
        sort($again);
        $this->assertSame(['a.json', 'b.json'], $again, '판이 바뀌었는데 낡은 목록을 썼다');
    }

    /**
     * 언어팩 seed 는 파일 판(변경 시각·크기)이 같은 동안 다시 읽어 디코드하지 않는다 — 판이 바뀌면 다시 읽는다.
     *
     * @scenario case=language_pack_seed_memoized
     *
     * @effects repeated_scans_reuse_unchanged_sources
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function language_pack_seed_is_decoded_once_per_file_version(): void
    {
        $relative = 'storage/framework/testing/'.basename($this->workDir()).'/pack';
        $seedDir = base_path($relative).DIRECTORY_SEPARATOR.'seed';
        File::ensureDirectoryExists($seedDir);
        $seedFile = $seedDir.DIRECTORY_SEPARATOR.'menus.json';
        file_put_contents($seedFile, '{"v":"one"}');
        $old = time() - 30;
        touch($seedFile, $old);

        $pack = new LanguagePack(['identifier' => 'acme-seed-probe', 'source_type' => 'bundled_with_extension', 'source_url' => $relative]);
        $injector = app()->build(LanguagePackSeedInjector::class);
        $load = new \ReflectionMethod($injector, 'loadPackSeed');

        $this->assertSame(['v' => 'one'], $load->invoke($injector, $pack, 'menus'));

        file_put_contents($seedFile, '{"v":"two"}');
        touch($seedFile, $old);
        $this->assertSame(['v' => 'one'], $load->invoke($injector, $pack, 'menus'), '판이 같은데 seed 를 다시 읽어 디코드했다 — 기억이 없다');

        touch($seedFile, $old + 10);
        $this->assertSame(['v' => 'two'], $load->invoke($injector, $pack, 'menus'), '판이 바뀌었는데 낡은 seed 를 썼다');
    }

    /**
     * 시험 작업 폴더 (없으면 만든다).
     *
     * @return string 절대 경로
     */
    private function workDir(): string
    {
        if ($this->workDir === null) {
            $this->workDir = storage_path('framework/testing/guard-parity-r6-'.uniqid());
            File::ensureDirectoryExists($this->workDir);
        }

        return $this->workDir;
    }

    /**
     * 디렉터리 심볼릭 링크를 만듭니다.
     *
     * @param  string  $target  가리킬 폴더
     * @param  string  $link  링크 경로
     * @return bool 만들었으면 true
     */
    private function makeSymlink(string $target, string $link): bool
    {
        if (! @symlink($target, $link)) {
            return false;
        }

        $this->links[] = $link;

        return true;
    }
}
