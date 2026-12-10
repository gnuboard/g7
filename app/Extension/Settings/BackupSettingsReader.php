<?php

namespace App\Extension\Settings;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * 확장 업데이트 백업에서 "이전 판 기본값" 을 읽습니다 — 설정 3자 병합 기준의 두 번째 출처.
 *
 * 업데이트는 파일을 바꾸기 전에 확장 디렉토리를 통째로 백업한다. 그 안의 `config/settings/defaults.json` 이
 * 방금까지 설치돼 있던 판의 기본값이다. 기준 스냅샷({@see SettingsBaseSnapshot})이 아직 없는 기존 설치는 이것으로
 * 기준을 얻는다.
 *
 * 읽지 못하면 경고만 남기고 null 을 돌려준다 — 업데이트를 멈추지 않는다.
 */
final class BackupSettingsReader
{
    /** 백업 안 기본값 선언 경로 — 세 유형 모두 같다 */
    private const RELATIVE_PATH = 'config/settings/defaults.json';

    /**
     * 백업의 기본값(`defaults` 블록)을 읽습니다.
     *
     * @param  string  $backupPath  백업 디렉토리
     * @param  string  $type  확장 유형 (`templates`·`modules`·`plugins`)
     * @param  string  $identifier  확장 식별자
     * @return array<string, mixed>|null 기본값 (파일이 없거나 깨졌거나 `defaults` 블록이 없으면 null)
     */
    public function defaults(string $backupPath, string $type, string $identifier): ?array
    {
        $path = rtrim($backupPath, '/\\').'/'.self::RELATIVE_PATH;
        $context = ['type' => $type, 'identifier' => $identifier];

        if (! File::exists($path)) {
            Log::warning('업데이트 백업에 설정 기본값 선언이 없습니다 — 비교 기준 없이 진행합니다', $context);

            return null;
        }

        try {
            $decoded = json_decode((string) File::get($path), true);
        } catch (\Throwable $e) {
            Log::warning('업데이트 백업의 설정 기본값 선언을 읽지 못했습니다 — 비교 기준 없이 진행합니다', $context + ['error' => $e->getMessage()]);

            return null;
        }

        if (! is_array($decoded)) {
            Log::warning('업데이트 백업의 설정 기본값 선언이 깨졌습니다 — 비교 기준 없이 진행합니다', $context + ['error' => json_last_error_msg()]);

            return null;
        }

        if (! is_array($decoded['defaults'] ?? null)) {
            Log::warning('업데이트 백업의 설정 기본값 선언에 defaults 블록이 없습니다 — 비교 기준 없이 진행합니다', $context);

            return null;
        }

        return $decoded['defaults'];
    }
}
