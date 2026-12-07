<?php

namespace App\Extension\Settings\DTO;

/**
 * 설정 3자 병합 결과 (Value Object) — 설정 카테고리 하나의 병합 결과다.
 *
 * `verdict`:
 *  - `took_theirs` 운영자가 고치지 않아 새 판 변경을 그대로 받음
 *  - `kept` 새 판이 바꾼 것이 없어(또는 반영할 것이 없어) 운영자 값 유지
 *  - `merged` 운영자 값은 두고 새 판 변경을 한 곳 이상 반영
 *  - `conflict` 반영한 곳은 없고 겹친 곳만 있음 — 운영자 값 유지
 *  - `kept_no_base` 비교 기준이 없어 통째로 유지
 *  - `kept_invalid` 병합 결과가 검증을 통과하지 못해 운영자 값 유지
 */
final readonly class SettingsMergeResult
{
    /**
     * @param  array<string, mixed>  $merged  병합된 값
     * @param  string  $verdict  판정
     * @param  list<array{path: string, kind: string}>  $applied  새 판 변경을 반영한 자리 (kind: key|item|element)
     * @param  list<array{path: string, reason: string}>  $conflicts  운영자 값을 남긴 자리와 사유
     */
    public function __construct(
        public array $merged,
        public string $verdict,
        public array $applied = [],
        public array $conflicts = [],
    ) {}

    /**
     * 기준이 없어 운영자 값을 통째로 둔 결과를 만듭니다.
     *
     * @param  array<string, mixed>  $ours  운영자 값
     * @return self 결과
     */
    public static function keptNoBase(array $ours): self
    {
        return new self($ours, 'kept_no_base');
    }

    /**
     * 판정만 바꾼 사본을 만듭니다 (검증 실패 시 운영자 값으로 되돌릴 때). 원본은 바뀌지 않는다.
     *
     * @param  string  $verdict  새 판정
     * @param  array<string, mixed>  $merged  새 값
     * @param  list<array{path: string, reason: string}>  $extraConflicts  덧붙일 사유
     * @return self 사본
     */
    public function withVerdict(string $verdict, array $merged, array $extraConflicts = []): self
    {
        return new self(
            $merged,
            $verdict,
            $verdict === 'kept_invalid' ? [] : $this->applied,
            [...$this->conflicts, ...$extraConflicts],
        );
    }

    /**
     * 저장 파일을 다시 써야 하는지 — 새 판 변경을 한 곳이라도 반영했을 때만.
     *
     * @return bool 써야 하면 true
     */
    public function changed(): bool
    {
        return $this->applied !== [] && in_array($this->verdict, ['took_theirs', 'merged'], true);
    }

    /**
     * 배열로 바꿉니다 (보고·로그용 — 병합된 값은 싣지 않는다. 비밀값이 섞일 수 있다).
     *
     * @return array{verdict: string, applied: list<array{path: string, kind: string}>, conflicts: list<array{path: string, reason: string}>} 배열
     */
    public function toArray(): array
    {
        return [
            'verdict' => $this->verdict,
            'applied' => $this->applied,
            'conflicts' => $this->conflicts,
        ];
    }
}
