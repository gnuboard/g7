<?php

namespace App\Extension\Settings;

use App\Extension\Support\ComputedSettingKeys;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * 모듈·플러그인의 설정 기본값 선언(`config/settings/defaults.json`)에서 3자 병합에 쓰는 것만 읽습니다.
 *
 *  - `defaults` — 기본값. 계산값 키는 저장 파일에 없으므로 여기서도 뺀다.
 *  - `_meta.merge` — 칸별 병합 방식. `{"카테고리.키": "replace"}` 처럼 적으면 그 칸은 값을 통째로 본다
 *    (운영자가 고쳤으면 운영자 값 그대로, 안 고쳤으면 새 판 값). 적지 않은 칸은 3자 병합이다.
 */
final class ExtensionSettingsDeclaration
{
    /**
     * 확장 인스턴스의 선언을 읽습니다.
     *
     * @param  object  $extension  모듈·플러그인 인스턴스 (`getSettingsDefaultsPath()` 를 가진다)
     * @return array{defaults: array<string, mixed>, merge: array<string, string>}|null 선언 (파일이 없거나 깨졌거나 기본값이 없으면 null)
     */
    public static function read(object $extension): ?array
    {
        $path = method_exists($extension, 'getSettingsDefaultsPath') ? $extension->getSettingsDefaultsPath() : null;
        $data = [];

        if (is_string($path) && File::exists($path)) {
            $data = json_decode((string) File::get($path), true);

            if (! is_array($data)) {
                Log::warning('확장 설정 기본값 선언을 읽지 못했습니다 — 설정 병합을 건너뜁니다', ['path' => basename(dirname($path, 3)), 'error' => json_last_error_msg()]);

                return null;
            }
        }

        $defaults = is_array($data['defaults'] ?? null) ? $data['defaults'] : self::codeDefaults($extension);
        $defaults = ComputedSettingKeys::strip($defaults, ComputedSettingKeys::of($extension));

        if ($defaults === []) {
            return null;
        }

        $merge = is_array($data['_meta']['merge'] ?? null)
            ? array_filter($data['_meta']['merge'], fn ($mode, $path) => is_string($path) && is_string($mode), ARRAY_FILTER_USE_BOTH)
            : [];

        return ['defaults' => $defaults, 'merge' => $merge];
    }

    /**
     * 선언 파일에 `defaults` 블록이 없는 확장의 기본값 — 코드(`getConfigValues()`)가 돌려주는 값.
     *
     * 설치가 설정 파일을 만들 때와 같은 범위다: 설정 스키마가 있으면 스키마에 있는 키만 쓴다(스키마 밖 키는 저장 파일에
     * 쓰이지 않는다). 이 기본값은 백업에서 다시 읽을 수 없으므로(이전 판 코드를 실행할 수 없다) 기준은 스냅샷뿐이다.
     *
     * @param  object  $extension  모듈·플러그인 인스턴스
     * @return array<string, mixed> 기본값 (읽지 못하면 빈 배열)
     */
    private static function codeDefaults(object $extension): array
    {
        if (! method_exists($extension, 'getConfigValues')) {
            return [];
        }

        try {
            $values = $extension->getConfigValues();
            $schema = method_exists($extension, 'getSettingsSchema') ? $extension->getSettingsSchema() : [];
        } catch (\Throwable $e) {
            Log::warning('확장 설정 기본값을 코드에서 읽지 못했습니다 — 설정 병합을 건너뜁니다', ['error' => $e->getMessage()]);

            return [];
        }

        if (! is_array($values)) {
            return [];
        }

        return is_array($schema) && $schema !== [] ? array_intersect_key($values, $schema) : $values;
    }
}
