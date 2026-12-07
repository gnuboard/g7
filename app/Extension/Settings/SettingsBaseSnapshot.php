<?php

namespace App\Extension\Settings;

use App\Extension\Helpers\FilePermissionHelper;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * 설정 3자 병합의 기준(base) 보관소 — 그 사이트에 **실제로 설치돼 있던 판**의 기본값 사본.
 *
 * 설치할 때 그 판의 기본값을 쓰고, 업데이트마다 병합을 마친 뒤 새 판 기본값으로 갈아끼운다. 그래서 같은 업데이트를
 * 다시 돌리면 기준과 새 판이 같아져 아무것도 바뀌지 않는다(멱등).
 *
 * 위치: `storage/app/{templates|modules|plugins}/{식별자}/settings/.base/{카테고리}.json` — 설정 저장 파일과 같은
 * 디렉토리의 하위라 확장을 지우며 설정을 지울 때 함께 지워진다. 하위 디렉토리이므로 카테고리 파일만 읽는 조회·저장과
 * `File::files()` 로 세는 설치 시드 판정에는 잡히지 않는다.
 *
 * 스냅샷이 없는 기존 설치는 그 업데이트의 백업({@see BackupSettingsReader})에서 기준을 뜬다.
 */
final class SettingsBaseSnapshot
{
    /** 스냅샷 디렉토리 이름 (설정 디렉토리 아래) */
    public const DIRECTORY = '.base';

    /** 카테고리가 없는 설정(플러그인의 단일 파일)을 담는 이름 */
    public const SINGLE = 'setting';

    /**
     * @param  BackupSettingsReader  $backupReader  업데이트 백업의 기본값 읽기 (기준의 두 번째 출처)
     */
    public function __construct(private BackupSettingsReader $backupReader) {}

    /**
     * 한 카테고리의 기준을 읽습니다.
     *
     * @param  string  $type  확장 유형 (`templates`·`modules`·`plugins`)
     * @param  string  $identifier  확장 식별자
     * @param  string  $category  카테고리
     * @return array<string, mixed>|null 기준 (없거나 깨졌으면 null)
     *
     * @throws \InvalidArgumentException 확장 유형·카테고리 이름이 올바르지 않을 때
     */
    public function read(string $type, string $identifier, string $category): ?array
    {
        $path = $this->path($type, $identifier, $category);

        if (! File::exists($path)) {
            return null;
        }

        $decoded = json_decode((string) File::get($path), true);

        if (! is_array($decoded)) {
            Log::warning('설정 기준 스냅샷을 읽지 못했습니다 — 그 카테고리는 다른 기준을 찾습니다', [
                'type' => $type,
                'identifier' => $identifier,
                'category' => $category,
            ]);

            return null;
        }

        return $decoded;
    }

    /**
     * 카테고리별 기본값을 스냅샷으로 씁니다 — 주어진 카테고리만 갈아끼운다(나머지는 둔다).
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @param  array<string, array<string, mixed>>  $defaultsByCategory  카테고리 => 기본값
     * @return void 반환값 없음
     *
     * @throws \InvalidArgumentException 확장 유형이 올바르지 않을 때
     */
    public function writeAll(string $type, string $identifier, array $defaultsByCategory): void
    {
        if ($defaultsByCategory === []) {
            return;
        }

        $directory = $this->directory($type, $identifier);

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
            FilePermissionHelper::inheritOwnershipFromParent(dirname($directory));
            FilePermissionHelper::inheritOwnershipFromParent($directory);
        }

        foreach ($defaultsByCategory as $category => $defaults) {
            if (! is_array($defaults) || ! $this->validCategory((string) $category)) {
                continue;
            }

            $path = $this->path($type, $identifier, (string) $category);
            File::put($path, json_encode($defaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            FilePermissionHelper::inheritOwnershipFromParent($path);
        }
    }

    /**
     * 그 확장의 스냅샷을 모두 지웁니다.
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @return void 반환값 없음
     *
     * @throws \InvalidArgumentException 확장 유형이 올바르지 않을 때
     */
    public function drop(string $type, string $identifier): void
    {
        $directory = $this->directory($type, $identifier);

        if (File::isDirectory($directory)) {
            File::deleteDirectory($directory);
        }
    }

    /**
     * 카테고리별 기준을 정합니다 — 스냅샷이 1차, 없는 카테고리는 업데이트 백업의 기본값이 2차.
     *
     * 백업에서 뜬 기준은 그 자리에서 스냅샷으로도 채운다(스냅샷 도입 전에 설치된 사이트).
     * 어느 쪽에도 없는 카테고리는 결과에 없다 — 호출하는 쪽이 「기준 없음」으로 운영자 값을 통째로 둔다.
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @param  list<string>  $categories  기준이 필요한 카테고리
     * @param  string|null  $backupPath  업데이트 백업 디렉토리 (없으면 스냅샷만 본다)
     * @param  \Closure(array<string, mixed>): array<string, array<string, mixed>>|null  $fromBackup  백업의 `defaults` 블록을 카테고리 맵으로 바꾸는 함수 (없으면 그대로)
     * @return array<string, array<string, mixed>> 카테고리 => 기준
     *
     * @throws \InvalidArgumentException 확장 유형·카테고리 이름이 올바르지 않을 때
     */
    public function resolve(string $type, string $identifier, array $categories, ?string $backupPath, ?\Closure $fromBackup = null): array
    {
        $bases = [];
        $missing = [];

        foreach ($categories as $category) {
            $base = $this->read($type, $identifier, $category);

            if ($base !== null) {
                $bases[$category] = $base;
            } else {
                $missing[] = $category;
            }
        }

        if ($missing === [] || $backupPath === null) {
            return $bases;
        }

        $defaults = $this->backupReader->defaults($backupPath, $type, $identifier);

        if ($defaults === null) {
            return $bases;
        }

        $byCategory = $fromBackup !== null ? $fromBackup($defaults) : $defaults;
        $recovered = [];

        foreach ($missing as $category) {
            if (is_array($byCategory[$category] ?? null)) {
                $recovered[$category] = $byCategory[$category];
            }
        }

        try {
            $this->writeAll($type, $identifier, $recovered);
        } catch (\Throwable $e) {
            // 스냅샷을 못 써도 이번 병합의 기준은 유효하다
            Log::warning('백업에서 뜬 설정 기준을 스냅샷으로 쓰지 못했습니다', ['type' => $type, 'identifier' => $identifier, 'error' => $e->getMessage()]);
        }

        return $bases + $recovered;
    }

    /**
     * 스냅샷 디렉토리 경로.
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @return string 절대 경로
     *
     * @throws \InvalidArgumentException 확장 유형이 올바르지 않을 때
     */
    public function directory(string $type, string $identifier): string
    {
        $settings = match ($type) {
            'templates' => ExtensionStoragePath::template($identifier, 'settings'),
            'modules' => ExtensionStoragePath::module($identifier, 'settings'),
            'plugins' => ExtensionStoragePath::plugin($identifier, 'settings'),
            default => throw new \InvalidArgumentException(__('extensions.settings_sync.errors.unknown_type', ['type' => $type])),
        };

        return $settings.'/'.self::DIRECTORY;
    }

    /**
     * 카테고리 스냅샷 파일 경로.
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @param  string  $category  카테고리
     * @return string 절대 경로
     *
     * @throws \InvalidArgumentException 확장 유형·카테고리 이름이 올바르지 않을 때
     */
    private function path(string $type, string $identifier, string $category): string
    {
        if (! $this->validCategory($category)) {
            throw new \InvalidArgumentException(__('extensions.settings_sync.errors.invalid_category', ['category' => $category]));
        }

        return $this->directory($type, $identifier).'/'.$category.'.json';
    }

    /**
     * 카테고리 이름이 파일 이름으로 안전한지.
     *
     * @param  string  $category  카테고리
     * @return bool 안전하면 true
     */
    private function validCategory(string $category): bool
    {
        return preg_match('/^[A-Za-z0-9_][A-Za-z0-9_-]*$/', $category) === 1;
    }
}
