<?php

namespace App\Support;

use Illuminate\Support\Facades\Date;

/**
 * 「부팅 캐시를 굽지 못하고 지운 채 두었다」 표식 — `bootstrap/cache/{routes|config}-cache.unavailable` (JSON).
 *
 * 메모리 예산({@see FreshAppBootBudget})이 굽기를 포기하면 사이트는 비캐시로 정확하게 돌지만 느려진다. 아무도 모르면 그 상태가
 * 영구히 남으므로 표식을 남기고 관리자 확장 목록 화면이 경고한다. 굽기를 시도했다가 실패해 낡은 캐시만 지운
 * 경우도 같은 상태라 같은 표식을 남긴다({@see settle()}). 다음에 굽기가 성공하거나, 운영자가 안내된 명령으로 직접 구워
 * 캐시 파일이 표식보다 새로워지면 지운다({@see summary()}).
 *
 * 자가 치유의 `.retry`(백오프 표식, {@see CacheSelfHeal})와 다르다 — 그쪽은 「곧 다시 시도한다」, 이쪽은 「운영자가 알아야 한다」.
 */
final class BootstrapCacheMarker
{
    /** 라우트 캐시 */
    public const ROUTES = 'routes';

    /** config 캐시 */
    public const CONFIG = 'config';

    /**
     * 표식을 남깁니다.
     *
     * @param  string  $name  캐시 이름 (`routes`·`config`)
     * @param  string  $reason  사유 코드 (`insufficient_memory` 등)
     * @return void 반환값 없음
     */
    public static function mark(string $name, string $reason): void
    {
        $payload = [
            'at' => Date::now()->toIso8601String(),
            'reason' => $reason,
            'limit' => ExecutionEnvironment::hasFunction('ini_get') ? (string) ini_get('memory_limit') : null,
            'target' => FreshAppBootBudget::RAISE_TARGET,
        ];

        @file_put_contents(self::path($name), (string) json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    /**
     * 굽기 시도의 결과를 표식에 반영합니다 — 성공이면 지우고, 실패면 `bake_failed` 로 남깁니다.
     *
     * 헬퍼는 굽기에 실패하면 낡은 캐시를 지운다(비캐시로 정확하지만 느림). 메모리 예산이 포기한 경우(SKIP)와 같은
     * 상태이므로 같은 경고를 남겨야 한다 — 남기지 않으면 사이트가 조용히 느린 채로 머문다.
     *
     * @param  string  $name  캐시 이름
     * @param  bool  $baked  새 캐시로 바꿔 끼웠으면 true
     * @return void 반환값 없음
     */
    public static function settle(string $name, bool $baked): void
    {
        $baked ? self::clear($name) : self::mark($name, 'bake_failed');
    }

    /**
     * 표식을 지웁니다 (굽기 성공).
     *
     * @param  string  $name  캐시 이름
     * @return void 반환값 없음
     */
    public static function clear(string $name): void
    {
        $path = self::path($name);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * 표식 내용을 읽습니다.
     *
     * @param  string  $name  캐시 이름
     * @return array{at: string|null, reason: string, limit: string|null, target: string|null}|null 없으면 null (사유를 읽을 수 없으면 `unknown`)
     */
    public static function read(string $name): ?array
    {
        $path = self::path($name);

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) @file_get_contents($path), true);

        return [
            'at' => is_array($decoded) && is_string($decoded['at'] ?? null) ? $decoded['at'] : null,
            'reason' => is_array($decoded) && is_string($decoded['reason'] ?? null) ? $decoded['reason'] : 'unknown',
            'limit' => is_array($decoded) && is_string($decoded['limit'] ?? null) ? $decoded['limit'] : null,
            'target' => is_array($decoded) && is_string($decoded['target'] ?? null) ? $decoded['target'] : null,
        ];
    }

    /**
     * 화면에 내보낼 요약 — 굽지 못한 캐시마다 사유와 운영자가 한 번 실행할 명령.
     *
     * 관리자 실행 상태(`SystemExecutionService::status()`)와 확장 목록 배너가 같은 모양을 쓴다(한 원천).
     *
     * 배너는 Laravel 기본 명령(`php artisan route:cache` 등)을 안내하는데 그 명령은 이 표식을 모른다. 그래서 읽을 때
     * 실제 캐시 파일이 표식보다 새로우면 「운영자가 다시 구웠다」로 보고 표식을 지운다 — 안내대로 했는데 경고가 남지 않게.
     *
     * @return array{unavailable: list<array{cache: string, at: string|null, reason: string, limit: string|null, command: string}>, php_note: string|null} 요약
     */
    public static function summary(): array
    {
        $unavailable = [];

        foreach ([self::ROUTES => PhpBinaryResolver::artisanCommand('route:cache'), self::CONFIG => PhpBinaryResolver::artisanCommand('config:cache')] as $name => $command) {
            $marker = self::read($name);

            if ($marker === null) {
                continue;
            }

            if (self::bakedAfter($name, $marker['at'])) {
                self::clear($name);

                continue;
            }

            $unavailable[] = [
                'cache' => $name,
                'at' => $marker['at'],
                'reason' => $marker['reason'],
                'limit' => $marker['limit'],
                'command' => $command,
            ];
        }

        // 명령이 `php` 그대로인 웹 안내의 꼬리표(실제 경로를 알면 null) — 배너가 명령 아래 따로 보인다(7.2.3)
        return ['unavailable' => $unavailable, 'php_note' => $unavailable === [] ? null : PhpBinaryResolver::artisanCommandNote()];
    }

    /**
     * 표식 이후에 그 캐시 파일이 다시 만들어졌는지 — 운영자가 안내된 명령을 직접 실행한 경우.
     *
     * @param  string  $name  캐시 이름
     * @param  string|null  $markedAt  표식 시각 (ISO 8601)
     * @return bool 표식 시각 이후(같은 초 포함) 만들어진 캐시 파일이 있으면 true
     */
    private static function bakedAfter(string $name, ?string $markedAt): bool
    {
        $cache = $name === self::ROUTES ? app()->getCachedRoutesPath() : app()->getCachedConfigPath();

        if ($markedAt === null || ! is_file($cache)) {
            return false;
        }

        $marked = strtotime($markedAt);
        $baked = @filemtime($cache);

        return $marked !== false && $baked !== false && $baked >= $marked;
    }

    /**
     * 표식 파일 경로.
     *
     * @param  string  $name  캐시 이름
     * @return string 절대 경로
     */
    public static function path(string $name): string
    {
        return base_path('bootstrap/cache/'.$name.'-cache.unavailable');
    }
}
