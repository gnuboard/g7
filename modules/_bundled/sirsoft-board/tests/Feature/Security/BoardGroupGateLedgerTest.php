<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Security;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Contracts\Extension\ExtensionMiddlewareRegistryInterface;
use Illuminate\Support\Facades\Route;
use Modules\Sirsoft\Board\Http\Middleware\EnsureBoardGroupAccess;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;

/**
 * 게시판 그룹 게이트 원장 — 계획 B-5.
 *
 * (a) 게시판 읽기 키(`posts.read`·`comments.read`·`attachments.download`)를 `PermissionHelper::check(` 에 직접 넘기는 호출은
 *     `BoardReadGate`·`BoardGroupAccess` 밖에 없어야 한다 — 직접 부르면 그룹 명단(D1)을 건너뛴다. 보간·이어붙이기·여러 줄·
 *     sprintf·같은 파일 안 변수 경유를 모두 잡는다(탐지기 표본 시험이 잠근다).
 * (b) 사용자 API 중 `{slug}` 를 가진 라우트는 모두 `EnsureBoardGroupAccess` 를 받는다. 예외는 첨부 미리보기 하나(S15)다.
 *
 * 새 경로를 더하는 사람이 게이트를 빠뜨리면 이 시험이 실패한다.
 */
class BoardGroupGateLedgerTest extends ModuleTestCase
{
    /**
     * 게이트를 받지 않아도 되는 `{slug}` 사용자 라우트 — 이름과 사유
     *
     * @var array<string, string>
     */
    private const ALLOWED_WITHOUT_GATE = [
        'api.modules.sirsoft-board.boards.attachment.preview' => 'S15 — <img> 요청이라 토큰이 실리지 않는다. 내용 게이트만 둔다',
    ];

    /**
     * (a) 읽기 키 직접 판정이 게이트 밖에 0건이다.
     *
     * @scenario subject=ledger, access=denied
     *
     * @effects gate_ledger_complete
     *
     * @return void 반환값 없음
     */
    public function test_no_direct_read_permission_check_outside_gate(): void
    {
        $src = realpath(__DIR__.'/../../../src');
        $gateFiles = [
            $src.DIRECTORY_SEPARATOR.'Support'.DIRECTORY_SEPARATOR.'BoardReadGate.php',
            $src.DIRECTORY_SEPARATOR.'Support'.DIRECTORY_SEPARATOR.'BoardGroupAccess.php',
        ];
        $violations = [];

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php' || in_array($file->getPathname(), $gateFiles, true)) {
                continue;
            }

            foreach (self::directReadChecks((string) file_get_contents($file->getPathname())) as $lineNo) {
                $violations[] = str_replace($src, 'src', $file->getPathname()).':'.$lineNo;
            }
        }

        $this->assertSame([], $violations, "게시판 읽기 키를 직접 판정하는 호출이 있다 — BoardReadGate 를 거쳐야 한다:\n".implode("\n", $violations));
    }

    /**
     * 원장 (a) 의 탐지기 자체를 표본으로 잠근다 — 한 줄 보간만 잡던 정규식(부채 D2)은 이어붙이기·여러 줄·변수 경유를 놓쳤다.
     *
     * @scenario subject=ledger, access=denied
     *
     * @effects gate_ledger_complete
     *
     * @return void 반환값 없음
     */
    public function test_direct_read_check_detector_catches_every_spelling(): void
    {
        $caught = [
            '한 줄 보간' => '<?php PermissionHelper::check("sirsoft-board.{$slug}.posts.read", $user);',
            '이어붙이기' => "<?php PermissionHelper::check('sirsoft-board.'.\$board->slug.'.comments.read', \$user);",
            '여러 줄' => "<?php PermissionHelper::check(\n    'sirsoft-board.'.\$slug\n    .'.attachments.download',\n    \$user\n);",
            '변수 경유' => "<?php \$key = 'sirsoft-board.'.\$slug.'.posts.read';\nif (PermissionHelper::check(\$key, \$user)) {}",
            'sprintf' => "<?php PermissionHelper::check(sprintf('sirsoft-board.%s.posts.read', \$slug), \$user);",
        ];
        foreach ($caught as $label => $code) {
            $this->assertNotSame([], self::directReadChecks($code), "{$label} 를 놓쳤다");
        }

        $ignored = [
            '관리 키(S1)' => "<?php PermissionHelper::check('sirsoft-board.'.\$slug.'.admin.posts.read', \$user);",
            '쓰기 키' => '<?php PermissionHelper::check("sirsoft-board.{$slug}.posts.write", $user);',
            '무관 변수' => "<?php \$key = 'sirsoft-board.'.\$slug.'.posts.write';\nPermissionHelper::check(\$key, \$user);",
        ];
        foreach ($ignored as $label => $code) {
            $this->assertSame([], self::directReadChecks($code), "{$label} 를 잘못 잡았다");
        }
    }

    /**
     * 원문에서 게시판 사용자 읽기 키를 `PermissionHelper::check(` 에 넘기는 호출의 줄 번호를 찾습니다.
     *
     * 호출 인자를 괄호 짝으로 끝까지 읽어(여러 줄 포함) 읽기 키 조각(`.posts.read`·`.comments.read`·`.attachments.download`,
     * 앞이 `admin` 이 아닌 것)이 있으면 잡는다. 인자에 변수가 있으면 같은 파일에서 그 변수에 읽기 키를 담는 대입이 있는지도 본다.
     *
     * @param  string  $code  PHP 원문
     * @return array<int, int> 위반 호출의 줄 번호
     */
    private static function directReadChecks(string $code): array
    {
        $readKey = '/(?<!admin)\.(?:posts\.read|comments\.read|attachments\.download)\b|(?<!admin)%s\.(?:posts\.read|comments\.read|attachments\.download)\b/';
        $lines = [];
        $offset = 0;

        while (($pos = strpos($code, 'PermissionHelper::check(', $offset)) !== false) {
            $start = $pos + strlen('PermissionHelper::check(');
            $depth = 1;
            $i = $start;
            $len = strlen($code);
            while ($i < $len && $depth > 0) {
                $c = $code[$i];
                if ($c === '(') {
                    $depth++;
                } elseif ($c === ')') {
                    $depth--;
                }
                $i++;
            }
            $args = substr($code, $start, $i - $start - 1);
            $offset = $i;

            $hit = preg_match($readKey, $args) === 1;
            if (! $hit && preg_match_all('/\$(\w+)/', $args, $vars)) {
                foreach (array_unique($vars[1]) as $var) {
                    if (preg_match_all('/\$'.preg_quote($var, '/').'\s*=(?!=)([^;]*);/s', $code, $assigns)) {
                        foreach ($assigns[1] as $rhs) {
                            if (preg_match($readKey, $rhs) === 1) {
                                $hit = true;
                                break 2;
                            }
                        }
                    }
                }
            }

            if ($hit) {
                $lines[] = substr_count(substr($code, 0, $pos), "\n") + 1;
            }
        }

        return $lines;
    }

    /**
     * (b) `{slug}` 사용자 라우트는 모두 그룹 게이트를 받는다.
     *
     * @scenario subject=ledger, access=denied
     *
     * @effects gate_ledger_complete
     *
     * @return void 반환값 없음
     */
    public function test_every_user_slug_route_runs_group_gate(): void
    {
        $registry = app(ExtensionMiddlewareRegistryInterface::class);
        $checked = 0;
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'api.modules.sirsoft-board.boards.') || ! str_contains($route->uri(), '{slug}')) {
                continue;
            }

            $checked++;
            $classes = $registry->resolveForRoute($name, $route->uri(), 'api', 'after_core');
            $gated = in_array(EnsureBoardGroupAccess::class, $classes, true);

            if (! $gated && ! array_key_exists($name, self::ALLOWED_WITHOUT_GATE)) {
                $missing[] = $name.' ('.$route->uri().')';
            }
            if ($gated && array_key_exists($name, self::ALLOWED_WITHOUT_GATE)) {
                $missing[] = $name.' — 허용 목록에 있는데 게이트를 받는다. 허용 목록을 고친다';
            }
        }

        $this->assertGreaterThan(10, $checked, '사용자 {slug} 라우트를 찾지 못했다 — 라우트 등록을 확인한다');
        $this->assertSame([], $missing, "그룹 게이트가 없는 {slug} 사용자 라우트:\n".implode("\n", $missing));
    }
}
