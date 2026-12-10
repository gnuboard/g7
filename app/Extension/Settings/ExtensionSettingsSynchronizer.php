<?php

namespace App\Extension\Settings;

use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Settings\DTO\SettingsMergeResult;
use App\Extension\Support\LifecycleWarnings;
use App\Support\ExtensionStoragePath;
use App\Support\RuntimeRole;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * 모듈·플러그인 업데이트 뒤 새 판 기본값을 저장된 설정 파일에 3자 병합합니다.
 *
 * 저장 파일의 모양은 둘이다.
 *  - 카테고리 파일 `settings/{카테고리}.json` — 모듈 설치가 기본값의 카테고리마다 만든다(모듈 전용 설정 서비스가 읽는다)
 *  - 단일 파일 `setting.json`(설정 폴더 바로 아래) — 플러그인과, 전용 서비스가 없는 모듈의 공용 저장
 *
 * 조회 경로는 건드리지 않는다 — 저장 파일을 고쳐 쓰므로 기존 조회(기본값 위에 저장값)가 그대로 새 항목을 읽는다.
 * 비밀값은 암호문 그대로 다룬다(운영자가 넣은 값은 기준과 달라 늘 운영자 값이 남는다).
 *
 * 어느 단계가 실패해도 예외를 던지지 않는다 — 그 파일은 운영자 값을 그대로 두고 경고로 남긴다.
 */
final class ExtensionSettingsSynchronizer
{
    /**
     * @param  SettingsBaseSnapshot  $snapshot  기준 스냅샷
     */
    public function __construct(private SettingsBaseSnapshot $snapshot) {}

    /**
     * 설치 직후 그 판의 기본값을 기준 스냅샷으로 남깁니다 — 이미 기준이 있는 카테고리는 둔다.
     *
     * @param  string  $type  확장 유형 (`modules`·`plugins`)
     * @param  string  $identifier  확장 식별자
     * @param  array<string, mixed>  $defaults  새 판 기본값 (`defaults` 블록, 계산값 키 제외)
     * @return void 반환값 없음
     */
    public function snapshotOnInstall(string $type, string $identifier, array $defaults): void
    {
        $this->snapshot->writeAll($type, $identifier, array_filter(
            $this->byCategory($type, $defaults),
            fn (string $category) => $this->snapshot->read($type, $identifier, $category) === null,
            ARRAY_FILTER_USE_KEY
        ));
    }

    /**
     * 새 판 기본값을 저장 파일에 병합하고 스냅샷을 새 판으로 갈아끼웁니다.
     *
     * @param  string  $type  확장 유형 (`modules`·`plugins`)
     * @param  string  $identifier  확장 식별자
     * @param  array<string, mixed>  $defaults  새 판 기본값 (`defaults` 블록, 계산값 키 제외)
     * @param  array<string, string>  $mergeModes  칸 경로(`카테고리.키`, 플러그인은 `키`) => `three_way`|`replace` (`_meta.merge` 선언)
     * @param  string|null  $backupPath  이 업데이트의 백업 디렉토리
     * @param  \Closure(array<string, mixed>): array<string, mixed>|null  $prepareBase  백업에서 읽은 기본값을 다듬는 함수 (계산값 키 제외 등)
     * @return array{applied_count: int, conflict_count: int, kept_no_base_count: int, kept_invalid_count: int, entries: list<array<string, mixed>>, deferred_to_live?: true} 병합 요약 (검수 서버면 `deferred_to_live`)
     */
    public function sync(string $type, string $identifier, array $defaults, array $mergeModes = [], ?string $backupPath = null, ?\Closure $prepareBase = null): array
    {
        // 검수 서버는 공유 설정 파일을 쓰지 않는다 — 아직 옛 코드인 운영 서버 화면이 새 판 항목을 먼저 받게 된다.
        // 기준 사본도 옛 판에 두어, 운영 서버가 새 파일을 받는 검수 반영(파일 맞추기)에서 그 기준으로 병합한다
        if (RuntimeRole::isStage()) {
            return SettingsSyncReport::deferredToLive();
        }

        $report = new SettingsSyncReport;

        try {
            $this->mergeFiles($type, $identifier, $defaults, $mergeModes, $backupPath, $prepareBase, $report);
        } catch (\Throwable $e) {
            Log::error('확장 설정 병합 실패 — 운영자 값을 그대로 둡니다', ['type' => $type, 'identifier' => $identifier, 'error' => $e->getMessage()]);
            LifecycleWarnings::current()->add('settings_refresh', $identifier, $e->getMessage());
        }

        return $report->toArray();
    }

    /**
     * 저장 파일마다 병합합니다.
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @param  array<string, mixed>  $defaults  새 판 기본값
     * @param  array<string, string>  $mergeModes  칸별 병합 방식
     * @param  string|null  $backupPath  백업 디렉토리
     * @param  \Closure|null  $prepareBase  백업 기본값 다듬기
     * @param  SettingsSyncReport  $report  결과를 모을 보고
     * @return void 반환값 없음
     */
    private function mergeFiles(string $type, string $identifier, array $defaults, array $mergeModes, ?string $backupPath, ?\Closure $prepareBase, SettingsSyncReport $report): void
    {
        $theirs = $this->byCategory($type, $defaults);

        if ($theirs === []) {
            return;
        }

        $directory = $this->settingsDirectory($type, $identifier);
        $bases = $this->snapshot->resolve(
            $type,
            $identifier,
            array_keys($theirs),
            $backupPath,
            fn (array $backupDefaults): array => $this->byCategory($type, $prepareBase !== null ? $prepareBase($backupDefaults) : $backupDefaults),
        );

        $merger = new SettingsThreeWayMerger;
        // 스냅샷을 새 판으로 올리지 않을 카테고리 — 실패한 것은 다음 업데이트가 같은 기준으로 다시 시도한다
        $holdBase = [];

        // 카테고리 파일 (모듈 설치가 만든 `{카테고리}.json`)
        if ($type === 'modules') {
            foreach ($theirs as $category => $categoryDefaults) {
                $path = $directory.'/'.$category.'.json';

                if (! File::exists($path)) {
                    continue;
                }

                $result = $this->mergeFile(
                    $path,
                    $bases[$category] ?? null,
                    $categoryDefaults,
                    $this->fieldsFor($mergeModes, $category.'.'),
                    $merger,
                    $identifier,
                );

                if ($result === null) {
                    $holdBase[] = $category;

                    continue;
                }

                $report->add((string) $category, $result);
            }
        }

        // 단일 파일 (`setting.json`) — 플러그인은 기본값 전체, 모듈 공용 저장은 카테고리 맵 전체가 한 파일이다
        $single = $directory.'/'.SettingsBaseSnapshot::SINGLE.'.json';

        if (File::exists($single)) {
            $base = $type === 'plugins'
                ? ($bases[SettingsBaseSnapshot::SINGLE] ?? null)
                : ($bases === [] ? null : $bases);
            // 기준 없이 이미 저장돼 있는 카테고리 — 병합에서 빼 운영자 값 그대로 두고, 카테고리 파일 저장과 같게 「기준 없음」으로 알린다
            $baseless = $type === 'modules' && $base !== null ? $this->baselessStored($single, $theirs, $bases) : [];
            $result = $this->mergeFile(
                $single,
                $base,
                $type === 'plugins' ? $theirs[SettingsBaseSnapshot::SINGLE] : Arr::except($theirs, array_keys($baseless)),
                $this->fieldsFor($mergeModes, ''),
                $merger,
                $identifier,
            );

            if ($result === null) {
                $holdBase = array_keys($theirs);
            } else {
                $report->add(SettingsBaseSnapshot::SINGLE, $result);

                foreach ($baseless as $category => $ours) {
                    $report->add((string) $category, SettingsMergeResult::keptNoBase($ours));
                }
            }
        }

        $this->snapshot->writeAll($type, $identifier, Arr::except($theirs, $holdBase));
    }

    /**
     * 저장 파일 하나를 병합해 바뀌었으면 다시 씁니다.
     *
     * @param  string  $path  저장 파일 경로
     * @param  array<string, mixed>|null  $base  기준 (없으면 통째 유지)
     * @param  array<string, mixed>  $theirs  새 판 기본값
     * @param  array<string, array<string, mixed>>  $fields  칸 선언
     * @param  SettingsThreeWayMerger  $merger  병합기
     * @param  string  $identifier  확장 식별자 (로그·경고 문맥)
     * @return SettingsMergeResult|null 결과 (읽기·쓰기·병합이 실패하면 null — 운영자 값은 그대로다)
     */
    private function mergeFile(string $path, ?array $base, array $theirs, array $fields, SettingsThreeWayMerger $merger, string $identifier): ?SettingsMergeResult
    {
        try {
            $ours = json_decode((string) File::get($path), true);

            if (! is_array($ours)) {
                throw new \RuntimeException(__('extensions.settings_sync.errors.invalid_json', ['file' => basename($path)]));
            }

            if ($base === null) {
                return SettingsMergeResult::keptNoBase($ours);
            }

            $result = $merger->merge($base, $ours, $theirs, $fields);

            if ($result->changed()) {
                File::put($path, json_encode($result->merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                FilePermissionHelper::inheritOwnershipFromParent($path);
            }

            return $result;
        } catch (\Throwable $e) {
            Log::error('확장 설정 파일 병합 실패 — 그 파일은 운영자 값을 그대로 둡니다', [
                'identifier' => $identifier, 'file' => basename($path), 'error' => $e->getMessage(),
            ]);
            LifecycleWarnings::current()->add('settings_refresh', $identifier.':'.basename($path, '.json'), $e->getMessage());

            return null;
        }
    }

    /**
     * 모듈 공용 저장 파일에서 기준이 없는데 이미 저장돼 있는 카테고리를 찾습니다 — 병합에서 뺄 카테고리.
     *
     * 그 카테고리는 무엇이 새 항목인지 가를 수 없어 운영자 값을 그대로 두고 「기준 없음」으로 알린다. 기준도 저장값도
     * 없는 카테고리는 새 판이 더한 것이라 여기 들지 않는다(새 항목으로 들어간다).
     *
     * @param  string  $path  저장 파일 경로
     * @param  array<string, array<string, mixed>>  $theirs  새 판 기본값 (카테고리 => 기본값)
     * @param  array<string, array<string, mixed>>  $bases  카테고리 => 기준
     * @return array<string, array<string, mixed>> 기준 없는 기존 카테고리 => 운영자 값
     */
    private function baselessStored(string $path, array $theirs, array $bases): array
    {
        $stored = json_decode((string) File::get($path), true);

        if (! is_array($stored)) {
            return [];
        }

        $baseless = [];
        foreach (array_intersect_key($stored, $theirs) as $category => $ours) {
            if (! isset($bases[$category])) {
                $baseless[$category] = is_array($ours) ? $ours : [];
            }
        }

        return $baseless;
    }

    /**
     * 기본값을 카테고리 맵으로 바꿉니다 — 모듈은 값이 구조체인 최상위 키가 카테고리, 플러그인은 전체가 한 카테고리.
     *
     * @param  string  $type  확장 유형
     * @param  array<string, mixed>  $defaults  기본값
     * @return array<string, array<string, mixed>> 카테고리 => 기본값
     */
    private function byCategory(string $type, array $defaults): array
    {
        if ($defaults === []) {
            return [];
        }

        if ($type === 'plugins') {
            return [SettingsBaseSnapshot::SINGLE => $defaults];
        }

        return array_filter($defaults, fn ($values) => is_array($values));
    }

    /**
     * `_meta.merge` 선언에서 한 파일에 해당하는 칸 선언을 뽑습니다.
     *
     * @param  array<string, string>  $mergeModes  칸 경로 => 병합 방식
     * @param  string  $prefix  이 파일의 경로 접두어 (카테고리 파일이면 `카테고리.`, 단일 파일이면 빈 문자열)
     * @return array<string, array<string, mixed>> 파일 안 경로 => 칸 선언
     */
    private function fieldsFor(array $mergeModes, string $prefix): array
    {
        $fields = [];

        foreach ($mergeModes as $path => $mode) {
            if (! is_string($path) || ! in_array($mode, ['three_way', 'replace'], true)) {
                continue;
            }

            if ($prefix === '') {
                $fields[$path] = ['merge' => $mode];
            } elseif (str_starts_with($path, $prefix)) {
                $fields[substr($path, strlen($prefix))] = ['merge' => $mode];
            }
        }

        return $fields;
    }

    /**
     * 설정 저장 디렉토리.
     *
     * @param  string  $type  확장 유형
     * @param  string  $identifier  확장 식별자
     * @return string 절대 경로
     */
    private function settingsDirectory(string $type, string $identifier): string
    {
        return $type === 'plugins'
            ? ExtensionStoragePath::plugin($identifier, 'settings')
            : ExtensionStoragePath::module($identifier, 'settings');
    }
}
