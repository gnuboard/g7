<?php

namespace Tests\Feature\Support;

use App\Contracts\Extension\ModuleInterface;
use App\Enums\ExtensionStatus;
use App\Enums\LayoutExtensionType;
use App\Enums\LayoutSourceType;
use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Layout\LayoutRowSynchronizer;
use App\Extension\ModuleManager;
use App\Models\LayoutExtension;
use App\Models\Template;
use App\Models\TemplateLayout;
use App\Models\TemplateLayoutVersion;
use App\Services\LayoutExtensionService;
use App\Services\StorageLeftoverPruneService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 끝나지 않는 순회 3곳 · 결과 전량 보유 1곳 · 앞 라운드 처리분의 되돌림 잠금 1곳.
 *
 * - 레이아웃 빈 객체 복구 명령이 모든 템플릿 원본 디코드 결과를 명령 끝까지 쥐지 않는다.
 * - 조각이 자기(또는 서로의) 확장점을 품어도 확장점 주입이 끝난다.
 * - 남은 파일 정리의 잔해 탐색과 파일 권한 헬퍼의 복사가 지나온 폴더로 되돌아가는 링크를 따라가지 않는다.
 * - 확장 소유 레이아웃 행을 흘려 읽는다(4회차까지 잠금 시험이 없던 자리).
 *
 * 스키마를 새로 만들지 않는다(DatabaseTransactions) — 테스트 DB 의 기존 행과 공존하므로 이 시험이 만든 행만 본다.
 */
class GuardParityTraversalRetentionTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> 만든 디렉터리 링크 (정리용, 만든 역순으로 먼저 지운다) */
    private array $links = [];

    private ?string $workDir = null;

    /**
     * 링크를 먼저 걷고 작업 폴더를 지웁니다 — 정션을 남긴 채 지우면 대상 폴더 내용까지 지워진다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        foreach (array_reverse($this->links) as $link) {
            if (PHP_OS_FAMILY === 'Windows') {
                @rmdir($link);
            } else {
                @unlink($link);
            }
        }
        if ($this->workDir !== null) {
            File::deleteDirectory($this->workDir);
        }

        parent::tearDown();
    }

    /**
     * 복구 명령은 미리보기를 끝낸 뒤 레이아웃·조각 원본 디코드 결과를 쥐고 있지 않다 — 버전 행 기준은 묶음마다 읽고 버린다.
     *
     * @scenario case=repair_command_holds_no_decoded_originals
     *
     * @effects repair_command_streams_reference_originals
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function repair_command_holds_no_decoded_originals_after_a_preview_run(): void
    {
        $template = Template::factory()->create(['type' => 'user', 'status' => ExtensionStatus::Active->value]);

        foreach (['probe_a', 'probe_b', 'probe_c'] as $name) {
            $layout = TemplateLayout::factory()->create(['template_id' => $template->id, 'name' => $name, 'content' => ['layout_name' => $name]]);
            DB::table('template_layouts')->where('id', $layout->id)->update([
                'original_content' => '{"layout_name":"'.$name.'","initLocal":{"filters":{}}}',
                'content' => '{"layout_name":"'.$name.'","initLocal":{"filters":[]}}',
            ]);
            $version = TemplateLayoutVersion::create([
                'layout_id' => $layout->id,
                'version' => 1,
                'content' => ['layout_name' => $name],
                'changes_summary' => ['added' => 0, 'removed' => 0, 'char_diff' => 0],
            ]);
            DB::table('template_layout_versions')->where('id', $version->id)->update([
                'content' => '{"layout_name":"'.$name.'","initLocal":{"filters":[]}}',
            ]);
        }

        Artisan::call('layout:repair-empty-objects', ['--template' => $template->identifier]);
        $output = Artisan::output();

        // 동작은 그대로 — 버전 행도 소속 레이아웃 원본을 기준으로 판정한다
        $this->assertStringContainsString('template_layout_versions', $output, '버전 행이 소속 원본 기준으로 판정되지 않았다');

        $command = Artisan::all()['layout:repair-empty-objects'];
        $held = $this->decodedObjectsHeldBy($command);

        $this->assertSame(0, $held, "명령이 끝난 뒤에도 원본 디코드 결과 {$held}개를 쥐고 있다 — 전 템플릿 원본을 한꺼번에 보유하면 명령줄 한도가 작은 호스팅에서 미리보기만으로 메모리가 바닥난다.");
    }

    /**
     * 조각이 자기 확장점을 품어도(자기 순환·상호 순환) 확장점 주입이 끝나고, 순환 자리에는 기본 내용만 남는다.
     *
     * @scenario case=extension_point_self_cycle_terminates
     *
     * @effects extension_point_injection_stops_at_name_cycles
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function extension_point_injection_terminates_when_a_fragment_contains_its_own_point(): void
    {
        $this->activateModule('acme-cycle');
        $template = Template::factory()->create(['type' => 'user', 'status' => ExtensionStatus::Active->value]);

        $this->fragment($template, 'cycle_self', [
            ['id' => 'self_inner', 'type' => 'extension_point', 'name' => 'cycle_self'],
            ['id' => 'self_child', 'type' => 'basic', 'name' => 'Div'],
        ]);
        $this->fragment($template, 'cycle_a', [
            ['id' => 'a_child', 'type' => 'basic', 'name' => 'Div'],
            ['id' => 'a_to_b', 'type' => 'extension_point', 'name' => 'cycle_b'],
        ]);
        $this->fragment($template, 'cycle_b', [
            ['id' => 'b_child', 'type' => 'basic', 'name' => 'Div'],
            ['id' => 'b_to_a', 'type' => 'extension_point', 'name' => 'cycle_a', 'default' => [['id' => 'b_default', 'type' => 'basic', 'name' => 'Span']]],
        ]);

        $layout = app(LayoutExtensionService::class)->applyExtensions([
            'layout_name' => 'cycle_host',
            'components' => [
                ['id' => 'host_self', 'type' => 'extension_point', 'name' => 'cycle_self'],
                ['id' => 'host_a', 'type' => 'extension_point', 'name' => 'cycle_a'],
            ],
        ], $template->id);

        $self = collect($layout['components'])->firstWhere('id', 'host_self');
        $this->assertSame(['self_inner', 'self_child'], array_column($self['children'], 'id'));
        $this->assertSame([], $self['children'][0]['children'], '자기 확장점 자리는 기본 내용(없음)만 남는다');

        $a = collect($layout['components'])->firstWhere('id', 'host_a');
        $this->assertSame(['a_child', 'a_to_b'], array_column($a['children'], 'id'));
        $b = $a['children'][1];
        $this->assertSame(['b_child', 'b_to_a'], array_column($b['children'], 'id'));
        $this->assertSame(['b_default'], array_column($b['children'][1]['children'], 'id'), '되돌아온 확장점 자리에는 그 자리의 기본 내용만 남는다');
    }

    /**
     * 남은 파일 정리의 잔해 탐색은 지나온 폴더로 되돌아가는 링크를 따라가지 않는다 — 잔해를 한 번만 찾고 끝난다.
     *
     * @scenario case=leftover_scan_stops_at_link_cycles
     *
     * @effects leftover_scan_stops_at_link_cycles
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function leftover_swap_scan_skips_a_link_back_to_an_ancestor(): void
    {
        $root = $this->workDir().DIRECTORY_SEPARATOR.'ext';
        File::ensureDirectoryExists($root.DIRECTORY_SEPARATOR.'custom');
        $stale = $root.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'Kernel.php.g7stale_0123456789abc';
        file_put_contents($stale, 'x');
        $this->makeDirectoryLink($root, $root.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'loop');

        $scan = new \ReflectionMethod(StorageLeftoverPruneService::class, 'findStaleSwapFiles');
        $found = $scan->invoke(app(StorageLeftoverPruneService::class), $root);

        $this->assertSame([$stale], $found, '되돌아가는 링크를 따라 같은 트리를 거듭 훑으면 같은 잔해가 경로마다 겹쳐 쌓인다');
    }

    /**
     * 링크 재생성이 실패해 일반 복사로 넘어온 링크(`symlink` 가 막힌 호스팅)도, 지나온 폴더로 되돌아가면 따라가지 않는다.
     * 한 번에 복사·나눠 복사 두 갈래 모두.
     *
     * @scenario case=permission_helper_copy_stops_at_link_cycles
     *
     * @effects extension_copy_stops_at_link_cycles
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function permission_helper_copy_skips_a_failed_link_back_to_an_ancestor(): void
    {
        $source = $this->workDir().DIRECTORY_SEPARATOR.'src';
        File::ensureDirectoryExists($source.DIRECTORY_SEPARATOR.'custom');
        file_put_contents($source.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'keep.txt', 'keep');
        $this->makeDirectoryLink($source, $source.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'loop');

        // 링크를 링크째 다시 만들지 못하는 호스팅(`symlink` 차단)을 흉내 낸다 — 진짜 심볼릭 링크는 재생성 실패 뒤
        // 일반 복사 갈래로 넘어간다. Windows 정션은 재생성 실패 시 원래 건너뛰는 갈래라 이 결함이 없다(리눅스 호스팅 결함).
        $helper = new class extends FilePermissionHelper
        {
            /**
             * 링크 재생성을 언제나 실패시킵니다 (`symlink` 가 막힌 호스팅).
             *
             * @param  string  $source  원본 링크 경로
             * @param  string  $destination  대상 경로
             * @return bool 언제나 false
             */
            protected static function copyLink(string $source, string $destination): bool
            {
                return false;
            }
        };

        $whole = $this->workDir().DIRECTORY_SEPARATOR.'whole';
        $helper::copyDirectory($source, $whole);
        $this->assertFileExists($whole.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'keep.txt');
        $this->assertDirectoryDoesNotExist($whole.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'loop', '되돌아가는 링크를 따라 같은 트리를 거듭 복사했다');

        $chunked = $this->workDir().DIRECTORY_SEPARATOR.'chunked';
        $result = $helper::copyDirectoryChunk($source, $chunked);
        $this->assertTrue($result['done']);
        $this->assertFileExists($chunked.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'keep.txt');
        $this->assertDirectoryDoesNotExist($chunked.DIRECTORY_SEPARATOR.'custom'.DIRECTORY_SEPARATOR.'loop', '나눠 복사도 되돌아가는 링크를 따라갔다');
    }

    /**
     * 확장이 소유한 레이아웃 행은 흘려 읽는다 — 제너레이터이고, 레이아웃 테이블 조회는 모두 묶음 단위다.
     *
     * @scenario case=owned_layout_rows_stream
     *
     * @effects owned_layout_rows_stream_in_chunks
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function rows_owned_by_an_extension_are_streamed_in_chunks(): void
    {
        $template = Template::factory()->create(['type' => 'user', 'status' => ExtensionStatus::Active->value]);
        TemplateLayout::factory()->count(30)->fromModule('acme-stream-probe')->sequence(
            fn ($sequence) => ['name' => 'stream_probe_'.$sequence->index]
        )->create(['template_id' => $template->id]);

        $selects = [];
        DB::listen(static function (QueryExecuted $query) use (&$selects): void {
            if (stripos($query->sql, 'select') === 0 && str_contains($query->sql, 'template_layouts')) {
                $selects[] = $query->sql;
            }
        });

        $rows = (new \ReflectionMethod(LayoutRowSynchronizer::class, 'rowsOwnedBy'))
            ->invoke(app(LayoutRowSynchronizer::class), 'modules', 'acme-stream-probe');

        $this->assertInstanceOf(\Generator::class, $rows, '소유 행을 전량 컬렉션으로 돌려준다 — 레이아웃 수만큼의 본문이 한꺼번에 올라온다');

        $names = [];
        foreach ($rows as $row) {
            $names[] = $row->name;
        }

        $this->assertCount(30, $names);

        // 열쇠(id)만 고르는 조회는 본문이 없어 괜찮다. 행(본문 포함)을 싣는 조회는 묶음 단위(id 목록 또는 limit)여야 한다.
        $rowLoads = array_values(array_filter($selects, static fn (string $sql): bool => preg_match('/^select\s+`[^`]+`\.`id`\s+from/i', $sql) !== 1));
        $this->assertNotEmpty($rowLoads);
        foreach ($rowLoads as $sql) {
            $this->assertMatchesRegularExpression('/\blimit\b|`id`\s+in\s*\(/i', $sql, "묶음 없이 레이아웃 행을 한꺼번에 읽었다: {$sql}");
        }
    }

    /**
     * 확장점 조각 행을 만듭니다.
     *
     * @param  Template  $template  템플릿
     * @param  string  $point  확장점 이름
     * @param  list<array<string, mixed>>  $components  주입할 컴포넌트
     * @return void 반환값 없음
     */
    private function fragment(Template $template, string $point, array $components): void
    {
        LayoutExtension::create([
            'template_id' => $template->id,
            'extension_type' => LayoutExtensionType::ExtensionPoint,
            'target_name' => $point,
            'source_type' => LayoutSourceType::Module,
            'source_identifier' => 'acme-cycle',
            'content' => ['extension_point' => $point, 'components' => $components],
            'priority' => 100,
            'is_active' => true,
        ]);
    }

    /**
     * 모듈 하나를 활성으로 보이게 합니다 (확장점 주입은 활성 출처의 조각만 붙인다).
     *
     * @param  string  $identifier  모듈 식별자
     * @return void 반환값 없음
     */
    private function activateModule(string $identifier): void
    {
        $module = $this->createMock(ModuleInterface::class);
        $module->method('getIdentifier')->willReturn($identifier);
        $manager = $this->createMock(ModuleManager::class);
        $manager->method('getActiveModules')->willReturn([$identifier => $module]);
        $this->app->instance(ModuleManager::class, $manager);
        $this->app->forgetInstance(LayoutExtensionService::class);
    }

    /**
     * 명령 인스턴스가 쥔 디코드 객체(stdClass) 수 — 클래스가 선언한 속성만 훑는다.
     *
     * @param  object  $command  명령 인스턴스
     * @return int 객체 수
     */
    private function decodedObjectsHeldBy(object $command): int
    {
        $count = 0;
        $walk = static function (mixed $value) use (&$walk, &$count): void {
            if ($value instanceof \stdClass) {
                $count++;

                return;
            }
            if (is_array($value)) {
                foreach ($value as $item) {
                    $walk($item);
                }
            }
        };

        foreach ((new \ReflectionClass($command))->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() !== $command::class || $property->isStatic()) {
                continue;
            }
            $walk($property->getValue($command));
        }

        return $count;
    }

    /**
     * 시험 작업 폴더 (없으면 만든다).
     *
     * @return string 절대 경로
     */
    private function workDir(): string
    {
        if ($this->workDir === null) {
            $this->workDir = storage_path('framework/testing/guard-parity-r5-'.uniqid());
            File::ensureDirectoryExists($this->workDir);
        }

        return $this->workDir;
    }

    /**
     * 디렉터리 링크를 만듭니다 — Windows 는 권한 없이 만들 수 있는 정션, 그 밖은 심볼릭 링크.
     *
     * @param  string  $target  가리킬 폴더
     * @param  string  $link  링크 경로
     * @return void 반환값 없음
     */
    private function makeDirectoryLink(string $target, string $link): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J '.escapeshellarg($link).' '.escapeshellarg($target), $output, $code);
            $made = $code === 0;
        } else {
            $made = @symlink($target, $link);
        }

        $this->assertTrue($made, "디렉터리 링크를 만들지 못했다({$link}) — 이 시험의 전제가 성립하지 않는다.");

        $this->links[] = $link;
    }
}
