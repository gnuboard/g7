<?php

namespace App\Extension\Settings;

use App\Extension\Settings\DTO\SettingsMergeResult;

/**
 * 한 번의 확장 업데이트에서 나온 설정 카테고리별 병합 결과를 모읍니다.
 *
 * 알림 요약·활동 로그·CLI 표가 같은 숫자를 쓰도록 집계를 여기 한 곳에서 한다(레이아웃 쪽 보고와 같은 모양).
 */
final class SettingsSyncReport
{
    /** 판정 목록 — 표의 열 순서 */
    public const VERDICTS = ['took_theirs', 'merged', 'conflict', 'kept', 'kept_no_base', 'kept_invalid'];

    /** @var array<string, SettingsMergeResult> 카테고리 => 결과 */
    private array $results = [];

    /**
     * 카테고리 하나의 결과를 더합니다.
     *
     * @param  string  $category  카테고리
     * @param  SettingsMergeResult  $result  병합 결과
     * @return void 반환값 없음
     */
    public function add(string $category, SettingsMergeResult $result): void
    {
        $this->results[$category] = $result;
    }

    /**
     * 판정별 개수를 셉니다.
     *
     * @param  string  $verdict  판정
     * @return int 개수
     */
    public function count(string $verdict): int
    {
        return count(array_filter($this->results, fn (SettingsMergeResult $r) => $r->verdict === $verdict));
    }

    /**
     * 검수 서버(stage)가 병합을 미뤘다는 보고 — 공유 설정 파일과 기준 사본을 쓰지 않았고, 운영 서버의 검수 반영(파일 맞추기)이 병합한다.
     *
     * @return array{applied_count: int, conflict_count: int, kept_no_base_count: int, kept_invalid_count: int, entries: list<array<string, mixed>>, deferred_to_live: true} 보고
     */
    public static function deferredToLive(): array
    {
        return (new self)->toArray() + ['deferred_to_live' => true];
    }

    /**
     * 요약·보고용 배열 — `entries` 에는 운영자에게 알릴 것이 있는 카테고리만 싣는다.
     *
     * 병합된 값 자체는 싣지 않는다(비밀값이 섞일 수 있다) — 어느 자리에 무엇이 일어났는지만 경로로 남긴다.
     *
     * @return array{applied_count: int, conflict_count: int, kept_no_base_count: int, kept_invalid_count: int, entries: list<array{category: string, verdict: string, applied: list<array{path: string, kind: string}>, conflicts: list<array{path: string, reason: string}>}>} 요약
     */
    public function toArray(): array
    {
        $entries = [];
        $applied = 0;
        $conflicts = 0;

        foreach ($this->results as $category => $result) {
            $applied += count($result->applied);
            $conflicts += count($result->conflicts);

            if ($result->verdict === 'kept' && $result->applied === [] && $result->conflicts === []) {
                continue;
            }

            $prefix = fn (array $row): array => ['path' => $category.'.'.$row['path']] + $row;

            $entries[] = [
                'category' => (string) $category,
                'verdict' => $result->verdict,
                'applied' => array_map($prefix, $result->applied),
                'conflicts' => array_map($prefix, $result->conflicts),
            ];
        }

        return [
            'applied_count' => $applied,
            'conflict_count' => $conflicts,
            'kept_no_base_count' => $this->count('kept_no_base'),
            'kept_invalid_count' => $this->count('kept_invalid'),
            'entries' => $entries,
        ];
    }
}
