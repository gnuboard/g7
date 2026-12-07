<?php

namespace App\Console\Commands\Traits;

use App\Extension\Settings\SettingsSyncSummary;

/**
 * 확장 업데이트 커맨드가 설정 병합 결과를 콘솔에 보여 주는 공통 부분.
 *
 * 새 판 기본값이 저장된 설정에 반영됐거나 운영자 값과 겹쳤으면 표(설정 묶음·결과·반영·겹침)와 겹친 자리의 사유,
 * 요약 한 줄을 낸다. 알릴 것이 없으면 아무것도 내지 않는다.
 */
trait RendersSettingsSyncResult
{
    /**
     * 업데이트 결과의 설정 병합 표와 요약을 출력합니다.
     *
     * @param  mixed  $settingsSync  보고 (`SettingsSyncReport::toArray()`)
     * @return void 반환값 없음
     */
    protected function renderSettingsSyncResult(mixed $settingsSync): void
    {
        $summary = SettingsSyncSummary::text(is_array($settingsSync) ? $settingsSync : null);

        if ($summary === null) {
            return;
        }

        $entries = $settingsSync['entries'] ?? [];

        if ($entries !== []) {
            $this->newLine();
            $this->info(__('extensions.settings_sync.cli.header'));
            $this->table(
                __('extensions.settings_sync.cli.columns'),
                array_map(fn (array $entry) => [
                    $entry['category'] ?? '',
                    __('extensions.settings_sync.verdict.'.($entry['verdict'] ?? '')),
                    count($entry['applied'] ?? []),
                    count($entry['conflicts'] ?? []),
                ], $entries)
            );

            foreach ($entries as $entry) {
                foreach ($entry['conflicts'] ?? [] as $conflict) {
                    $this->line('  - '.SettingsSyncSummary::line($conflict));
                }
            }
        }

        $this->info($summary);
    }

    /**
     * 확장 하나의 설정 병합 요약을 한 줄로 출력합니다 — core:update 는 확장마다 요약만 낸다.
     *
     * @param  mixed  $result  확장 업데이트 결과
     * @return void 반환값 없음
     */
    protected function lineSettingsSyncSummary(mixed $result): void
    {
        $summary = is_array($result) && is_array($result['settings_sync'] ?? null)
            ? SettingsSyncSummary::text($result['settings_sync'])
            : null;

        if ($summary !== null) {
            $this->line('  '.$summary);
        }
    }
}
