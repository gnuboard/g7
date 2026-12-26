<?php

namespace App\Upgrades\Data\V7_2_3\Migrations;

use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;

/**
 * 예전 판이 번들 디렉토리(`{modules,plugins,templates,lang-packs}/_bundled`)에 남긴, 7.2.3 에서 지운 파일을 정리합니다.
 *
 * 7.2.0 부터 코어 업데이트는 직전 판의 출하 목록(`storage/app/core-update/bundled-shipped.json`)과 대조해 지워진 번들 파일을
 * 정리한다. 그러나 목록이 없거나(설치 프로그램을 거치지 않고 소스로 띄운 사이트) 다른 판의 목록이 남은 사이트(다시 설치한
 * 사이트 — 설치가 이미 있는 목록을 새로 쓰지 않았다)에서는 대조가 빗나가 옛 화면 파일이 남는다. 7.2.2 를 다시 설치한 뒤 7.2.3 으로
 * 올린 사이트에서 옛 쇼핑몰 화면·문구 파일 53개가 남아, 뒤이은 확장 갱신이 활성 디렉토리와 등록된 레이아웃으로 옮겼다.
 *
 * 7.2.0 의 같은 이름 스텝(`data/7.2.0/migrations/11_PruneStaleBundledFiles`)과 같은 규칙이다 — 다음을 모두 만족하는 파일만 지운다:
 *  - 동결 목록(`upgrades/data/7.2.3/stale_bundled_files.snapshot.json`)에 있는, 번들 확장 디렉토리 *내부* 경로다.
 *  - 본문(CRLF→LF 정규화)의 sha256 이 그 경로가 지금까지 배포본에서 가졌던 값 중 하나다. 누군가 고친 파일은 지우지 않고 경고만 남긴다.
 *  - 일반 파일이다(심볼릭 링크·디렉토리는 건드리지 않는다).
 *  - 확장 소스 폴더(`src/`)의 PHP 클래스 파일이 아니다(옛 클래스맵·훅 캐시가 가리키는 동안 사라지면 요청이 500 이 된다).
 *
 * 활성 디렉토리는 건드리지 않는다. 이 스텝은 번들 확장 일괄 업데이트보다 먼저 돌고, 확장 갱신이 `_bundled` 로 활성 디렉토리를 통째로
 * 바꾸므로 `_bundled` 만 바로잡으면 된다.
 *
 * V-1 안전: PHP 내장 파일 함수와 `$context->logger` 만 쓴다.
 *
 * idempotent: 두 번째 실행에서는 지울 파일이 없어 아무것도 바꾸지 않는다.
 */
class PruneStaleBundledFiles implements DataMigration
{
    /**
     * 번들 확장 루트 경로 패턴 — 이 아래(확장 디렉토리 내부)만 지운다.
     */
    private const BUNDLED_PATH_PATTERN = '#^(modules|plugins|templates|lang-packs)/_bundled/[A-Za-z0-9][A-Za-z0-9_.-]*/.+#';

    /**
     * 지우지 않고 남기는 파일 — 확장 소스 폴더(`src/`)의 PHP 클래스 파일.
     *
     * 확장 갱신은 composer 의존성이 그대로면 활성 폴더의 옛 `vendor/` 를 새 판에 옮겨 심는다(`copyVendorFromActive`). 그
     * `vendor/composer` 클래스맵은 옛 `src/` 기준이라 지운 클래스를 여전히 가리키고, 갱신이 훅 캐시를 다시 굽기 전까지 요청은
     * 옛 훅 캐시로 그 리스너를 부른다 — 파일이 없으면 include 실패로 그 요청이 500 이 된다.
     */
    private const KEEP_PATH_PATTERN = '#^(modules|plugins|templates|lang-packs)/_bundled/[A-Za-z0-9][A-Za-z0-9_.-]*/src/.+\.php$#';

    /**
     * @param  string|null  $basePath  설치 루트 (null 이면 base_path() — 테스트가 임시 루트를 주입한다)
     * @param  array<string, array<int, string>>|null  $manifest  경로 → 허용 해시 목록 (null 이면 동결 목록)
     */
    public function __construct(
        private readonly ?string $basePath = null,
        private readonly ?array $manifest = null,
    ) {}

    /**
     * 마이그레이션 식별자를 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'PruneStaleBundledFiles';
    }

    /**
     * 동결 목록의 예전 판 번들 파일을 지웁니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $files = $this->manifest ?? $this->loadManifest($context);

        if ($files === null) {
            return;
        }

        $root = rtrim(str_replace('\\', '/', $this->basePath ?? base_path()), '/');
        $removed = [];
        $kept = [];
        $retainedClasses = [];

        foreach ($files as $relative => $hashes) {
            $relative = str_replace('\\', '/', (string) $relative);

            if (! preg_match(self::BUNDLED_PATH_PATTERN, $relative) || str_contains($relative, '..')) {
                $context->logger->warning('[core:7.2.3] 번들 확장 내부가 아닌 경로는 정리하지 않음', ['path' => $relative]);

                continue;
            }

            $absolute = $root.'/'.$relative;

            if (is_link($absolute) || ! is_file($absolute)) {
                continue;
            }

            if (preg_match(self::KEEP_PATH_PATTERN, $relative)) {
                $retainedClasses[] = $relative;

                continue;
            }

            $content = @file_get_contents($absolute);

            if ($content === false) {
                $kept[] = $relative;
                $context->logger->warning('[core:7.2.3] 남은 예전 판 번들 파일을 읽을 수 없어 보존', ['path' => $relative]);

                continue;
            }

            if (! in_array(hash('sha256', str_replace("\r\n", "\n", $content)), (array) $hashes, true)) {
                $kept[] = $relative;
                $context->logger->warning('[core:7.2.3] 7.2.3 에서 지운 번들 파일이지만 본문이 이전 배포본과 달라 보존 — 확인 후 직접 지우세요', ['path' => $relative]);

                continue;
            }

            if (! @unlink($absolute)) {
                $kept[] = $relative;
                $context->logger->warning('[core:7.2.3] 남은 예전 판 번들 파일 삭제 실패 (권한 확인)', ['path' => $relative]);

                continue;
            }

            $removed[] = $relative;
            $this->pruneEmptyParents($root, $relative);
        }

        if ($retainedClasses !== []) {
            $context->logger->info(sprintf(
                '[core:7.2.3] 7.2.3 에서 지운 확장 PHP 클래스 파일 %d건은 남김 — 확장 갱신이 옛 클래스맵·훅 캐시로 부르는 동안 사라지면 그 요청이 500 이 된다. 새 판은 이 클래스를 쓰지 않는다',
                count($retainedClasses)
            ), ['retained' => $retainedClasses]);
        }

        if ($removed === [] && $kept === []) {
            $context->logger->info('[core:7.2.3] 예전 판이 남긴 번들 파일 0건');

            return;
        }

        $context->logger->info(sprintf(
            '[core:7.2.3] 예전 판이 남긴 번들 파일 %d건 정리, %d건 보존',
            count($removed),
            count($kept)
        ), ['removed' => $removed, 'kept' => $kept]);
    }

    /**
     * 동결 목록을 읽습니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return array<string, array<int, string>>|null 경로 → 허용 해시 목록 (읽지 못하면 null)
     */
    private function loadManifest(UpgradeContext $context): ?array
    {
        $path = dirname(__DIR__).'/stale_bundled_files.snapshot.json';
        $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($decoded) || ! is_array($decoded['files'] ?? null)) {
            $context->logger->warning('[core:7.2.3] 동결 목록 stale_bundled_files.snapshot.json 을 읽을 수 없음 — 번들 파일 정리 스킵');

            return null;
        }

        return $decoded['files'];
    }

    /**
     * 지운 파일의 상위 디렉토리 중 비게 된 것을 확장 루트 아래까지만 지웁니다.
     *
     * @param  string  $root  설치 루트
     * @param  string  $relative  지운 파일의 상대 경로
     * @return void 반환값 없음
     */
    private function pruneEmptyParents(string $root, string $relative): void
    {
        // {type}/_bundled/{id} 세 단계는 확장 루트까지 — 그보다 깊은 디렉토리만 정리 대상이다.
        $segments = explode('/', $relative);
        array_pop($segments);

        while (count($segments) > 3) {
            $dir = $root.'/'.implode('/', $segments);

            if (is_link($dir) || ! is_dir($dir) || (scandir($dir) ?: ['.', '..', 'x']) !== ['.', '..'] || ! @rmdir($dir)) {
                return;
            }

            array_pop($segments);
        }
    }
}
