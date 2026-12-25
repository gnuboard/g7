<?php

namespace Tests\Feature\Upgrades;

use App\Extension\UpgradeContext;
use App\Upgrades\Data\V7_2_3\Migrations\PruneStaleBundledFiles;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * 7.2.3 업그레이드 — 7.2.3 에서 지운 번들 파일이 남은 사이트를 정리한다.
 *
 * 출하 목록이 없거나 다른 판의 목록이 남은 사이트에서는 업데이트의 목록 대조가 빗나가 옛 화면 파일이 남는다(다시 설치한
 * 7.2.2 → 7.2.3 실측 53개). 규칙 자체(고친 파일 보존·줄바꿈·클래스 파일)는 같은 코드를 쓰는 7.2.0 스텝의 시험이 함께 잠근다.
 *
 * 시나리오 SSoT: tests/scenarios/upgrade-723-prune-stale-bundled-files.yaml
 */
#[Group('core')]
#[Group('upgrade')]
class Upgrade723PruneStaleBundledFilesTest extends TestCase
{
    /** 동결 목록이 대조하는 태그 */
    private const SOURCE_TAGS = ['7.2.1', '7.2.2'];

    /** 실측에서 남은 옛 화면 */
    private const LEFTOVER = 'modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/admin_ecommerce_deposit_index.json';

    /** 임시 설치 루트 */
    private string $root;

    /**
     * 업그레이드 데이터 파일을 불러오고 임시 설치 루트를 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('upgrades/data/7.2.3/migrations/02_PruneStaleBundledFiles.php');
        $this->root = storage_path('framework/testing/prune-stale-bundled-723-'.uniqid());
        File::ensureDirectoryExists($this->root);
    }

    /**
     * 임시 설치 루트를 지웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /**
     * 목록에 있고 본문이 배포본과 같은 파일만 지운다. 고친 파일·목록 밖 파일·활성 폴더는 남기고, 다시 돌려도 같다.
     *
     * @scenario case=leftovers
     *
     * @effects stale_7_2_x_bundled_file_removed, edited_and_unlisted_files_kept, active_dir_untouched, prune_rerun_is_noop
     *
     * @return void 반환값 없음
     */
    public function test_removes_only_untouched_leftovers(): void
    {
        $edited = 'modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/admin_ecommerce_order_index.json';
        $unlisted = 'modules/_bundled/sirsoft-ecommerce/resources/layouts/admin/mine.json';
        $active = 'modules/sirsoft-ecommerce/resources/layouts/admin/admin_ecommerce_deposit_index.json';
        $files = [self::LEFTOVER => "{\"v\":1}\r\n", $edited => '{"edited":true}', $unlisted => '{}', $active => "{\"v\":1}\n"];
        foreach ($files as $path => $body) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$path));
            File::put($this->root.'/'.$path, $body);
        }
        $hash = hash('sha256', "{\"v\":1}\n");

        foreach ([1, 2] as $ignored) {
            (new PruneStaleBundledFiles($this->root, [self::LEFTOVER => [$hash], $edited => [$hash]]))->run(new UpgradeContext('7.2.2', '7.2.3', '7.2.3'));

            $this->assertFileDoesNotExist($this->root.'/'.self::LEFTOVER);
            foreach ([$edited, $unlisted, $active] as $kept) {
                $this->assertSame($files[$kept], File::get($this->root.'/'.$kept));
            }
        }
    }

    /**
     * 동결 목록은 번들 확장 내부 경로만 담고, 지금 번들에 있는 파일은 하나도 담지 않는다.
     *
     * @scenario case=frozen_manifest
     *
     * @effects manifest_723_targets_only_removed_files
     *
     * @return void 반환값 없음
     */
    public function test_frozen_manifest_targets_only_removed_files(): void
    {
        $files = $this->frozenFiles();
        $this->assertArrayHasKey(self::LEFTOVER, $files);
        $tracked = array_flip($this->git(['ls-files', '--', 'modules/_bundled', 'plugins/_bundled', 'templates/_bundled', 'lang-packs/_bundled']) ?? []);

        foreach ($files as $relative => $hashes) {
            $this->assertMatchesRegularExpression('#^(modules|plugins|templates|lang-packs)/_bundled/[a-z0-9][a-z0-9_-]*-[a-z0-9_-]+/.+#', $relative);
            $this->assertStringNotContainsString('..', $relative);
            $this->assertArrayNotHasKey($relative, $tracked, "지금 번들에 있는 파일이 정리 목록에 있다: {$relative}");
            $this->assertNotEmpty($hashes);
            $this->assertSame([], preg_grep('/^[0-9a-f]{64}$/', $hashes, PREG_GREP_INVERT));
        }
    }

    /**
     * 7.2.x 태그의 번들에 있었고 지금 번들에 없는 파일을 그 본문 해시까지 빠짐없이 담는다. 태그를 읽을 수 없는 복제본에서는 건너뛴다.
     *
     * @scenario case=frozen_manifest
     *
     * @effects manifest_723_covers_every_removed_file
     *
     * @return void 반환값 없음
     */
    public function test_frozen_manifest_covers_every_removed_file(): void
    {
        $files = $this->frozenFiles();
        $roots = ['modules/_bundled', 'plugins/_bundled', 'templates/_bundled', 'lang-packs/_bundled'];
        $current = $this->git(['ls-tree', '-r', '--name-only', '--full-tree', 'HEAD', '--', ...$roots]);
        $missing = [];

        foreach (self::SOURCE_TAGS as $tag) {
            $shipped = $this->git(['ls-tree', '-r', '--name-only', '--full-tree', $tag, '--', ...$roots]);
            if ($shipped === null || $current === null) {
                $this->markTestSkipped($tag.' 태그를 읽을 수 없는 복제본이다');
            }

            foreach (array_diff($shipped, $current) as $relative) {
                $body = str_replace("\r\n", "\n", (string) $this->gitRaw(['show', $tag.':'.$relative]));
                if (! in_array(hash('sha256', $body), $files[$relative] ?? [], true)) {
                    $missing[$relative] = $tag;
                }
            }
        }

        $this->assertSame([], $missing, '지워진 번들 파일이 동결 목록에 없다 — upgrades/data/7.2.3/stale_bundled_files.snapshot.json 을 다시 산출할 것');
    }

    /**
     * 동결 목록의 파일 표를 읽습니다.
     *
     * @return array<string, array<int, string>> 경로 → 허용 해시 목록
     */
    private function frozenFiles(): array
    {
        return (array) (json_decode((string) file_get_contents(base_path('upgrades/data/7.2.3/stale_bundled_files.snapshot.json')), true)['files'] ?? []);
    }

    /**
     * git 명령의 출력 줄을 돌려줍니다.
     *
     * @param  array<int, string>  $arguments  인자
     * @return list<string>|null 줄 목록 (실패하면 null)
     */
    private function git(array $arguments): ?array
    {
        $output = $this->gitRaw($arguments);

        return $output === null ? null : array_values(array_filter(preg_split('~\R~u', $output) ?: [], static fn (string $line): bool => $line !== ''));
    }

    /**
     * git 명령의 출력을 그대로 돌려줍니다.
     *
     * @param  array<int, string>  $arguments  인자
     * @return string|null 출력 (실패하면 null)
     */
    private function gitRaw(array $arguments): ?string
    {
        $process = new Process(['git', '-c', 'core.quotepath=off', ...$arguments], base_path());
        $process->setTimeout(120);
        $process->run();

        return $process->isSuccessful() ? $process->getOutput() : null;
    }
}
