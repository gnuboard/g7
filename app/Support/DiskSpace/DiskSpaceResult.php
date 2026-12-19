<?php

namespace App\Support\DiskSpace;

/**
 * 공간 검사 결과 (`DiskSpaceGuard::check()`, 7.2.3).
 *
 * - `measurable`: 여유 공간을 잴 수 있었는지. 못 쟀으면(`disk_free_space` 차단 등) `ok` 는 true — 잴 수 없는 것을 실패로 접으면
 *   그 호스팅에서는 업데이트가 영영 시작되지 않는다.
 * - `source`: `budget`(운영자가 정한 사이트 용량 예산 − 사이트 사용량) 또는 `disk`(디스크 여유 공간).
 */
final class DiskSpaceResult
{
    /**
     * @param  bool  $measurable  여유 공간을 잴 수 있었는지
     * @param  int|null  $freeBytes  여유 바이트 (못 쟀으면 null)
     * @param  int  $requiredBytes  필요 바이트
     * @param  bool  $ok  필요량을 감당하는지 (못 쟀으면 true)
     * @param  string  $source  잰 방식 (`budget`|`disk`)
     */
    public function __construct(
        public readonly bool $measurable,
        public readonly ?int $freeBytes,
        public readonly int $requiredBytes,
        public readonly bool $ok,
        public readonly string $source,
    ) {}

    /**
     * 배열로 돌려줍니다 (API·진단 응답용).
     *
     * @return array{measurable: bool, free_bytes: int|null, required_bytes: int, ok: bool, source: string}
     */
    public function toArray(): array
    {
        return [
            'measurable' => $this->measurable,
            'free_bytes' => $this->freeBytes,
            'required_bytes' => $this->requiredBytes,
            'ok' => $this->ok,
            'source' => $this->source,
        ];
    }
}
