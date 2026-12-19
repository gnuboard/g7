<?php

namespace App\Extension\Settings;

use App\Support\PhpBinaryResolver;

/**
 * 확장 업데이트의 설정 병합 요약 문구 — 업데이트 완료 알림(API 메시지)·CLI 가 같은 문장을 쓰게 한 곳에 둔다.
 *
 * 반영한 것도 겹친 것도 기준 없이 둔 것도 없으면 요약을 붙이지 않는다(null). 검수 서버가 병합을 미뤘으면 그 안내 한 줄이다.
 */
final class SettingsSyncSummary
{
    /**
     * 보고(`SettingsSyncReport::toArray()`)에서 요약 문구를 만듭니다.
     *
     * @param  array<string, mixed>|null  $settingsSync  보고 배열
     * @return string|null 요약 문구, 붙일 것이 없으면 null
     */
    public static function text(?array $settingsSync): ?string
    {
        if ($settingsSync === null) {
            return null;
        }

        if (($settingsSync['deferred_to_live'] ?? false) === true) {
            return __('extensions.settings_sync.deferred_to_live', ['command' => PhpBinaryResolver::artisanCommand('stage:apply-to-live')]);
        }

        $parts = [];
        $applied = (int) ($settingsSync['applied_count'] ?? 0);
        $conflicts = (int) ($settingsSync['conflict_count'] ?? 0);

        // 검증 실패는 아래 「검증을 통과하지 못한 N개 설정 묶음」 절이 따로 알린다 — 같은 실패를 두 번 세지 않는다
        foreach ($settingsSync['entries'] ?? [] as $entry) {
            $conflicts -= count(array_filter(
                $entry['conflicts'] ?? [],
                fn (array $row): bool => ($row['reason'] ?? null) === 'validation_failed'
            ));
        }

        $conflicts = max(0, $conflicts);

        // 한 문장에 수가 둘이라 수마다 「수+명사」를 따로 단·복수로 만들어 넘긴다(영어 문구가 쓴다).
        // 한쪽이 0건이면 그 절을 뺀 문구를 쓴다 — 「0건은 유지」 같은 말을 하지 않는다.
        if ($applied + $conflicts > 0) {
            $key = match (true) {
                $conflicts === 0 => 'extensions.settings_sync.summary_applied',
                $applied === 0 => 'extensions.settings_sync.summary_conflicts',
                default => 'extensions.settings_sync.summary',
            };
            $parts[] = __($key, [
                'applied' => $applied,
                'conflicts' => $conflicts,
                'applied_items' => trans_choice('extensions.settings_sync.counted.items', $applied),
                'conflict_places' => trans_choice('extensions.settings_sync.counted.places', $conflicts),
            ]);
        }

        if (($settingsSync['kept_no_base_count'] ?? 0) > 0) {
            $parts[] = trans_choice('extensions.settings_sync.no_base', (int) $settingsSync['kept_no_base_count']);
        }

        if (($settingsSync['kept_invalid_count'] ?? 0) > 0) {
            $parts[] = trans_choice('extensions.settings_sync.invalid', (int) $settingsSync['kept_invalid_count']);
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    /**
     * 업데이트 성공 문구에 설정 병합 요약을 붙일 메시지 키·치환값을 만듭니다 — 모듈·플러그인·템플릿 업데이트 API 공용.
     *
     * 레이아웃 요약을 붙인 뒤에 이어 부른다. 업데이트할 것이 없었으면(`success=false`) 붙이지 않는다.
     *
     * @param  string  $messageKey  성공 메시지 키
     * @param  array<string, mixed>  $messageParams  성공 메시지 치환값
     * @param  array<string, mixed>  $result  업데이트 결과 (`success`·`settings_sync`)
     * @return array{0: string, 1: array<string, mixed>} [메시지 키, 치환값]
     */
    public static function messageFor(string $messageKey, array $messageParams, array $result): array
    {
        $summary = ($result['success'] ?? true) === false ? null : self::text($result['settings_sync'] ?? null);

        if ($summary === null) {
            return [$messageKey, $messageParams];
        }

        return ['extensions.settings_sync.message', ['message' => trans_count($messageKey, $messageParams), 'summary' => $summary]];
    }

    /**
     * 보고의 자리 하나를 사람이 읽는 한 줄로 만듭니다 — 활동 로그·CLI.
     *
     * @param  array{path: string, reason?: string, kind?: string}  $row  반영 또는 충돌 한 건
     * @return string `경로 — 사유` (반영이면 경로만)
     */
    public static function line(array $row): string
    {
        return isset($row['reason'])
            ? $row['path'].' — '.__('extensions.settings_sync.reason.'.$row['reason'])
            : $row['path'];
    }
}
