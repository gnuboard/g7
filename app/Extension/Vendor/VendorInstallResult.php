<?php

namespace App\Extension\Vendor;

/**
 * Vendor 설치 결과 DTO.
 */
class VendorInstallResult
{
    /**
     * @param  VendorMode  $mode  실제로 사용된 모드 (auto가 resolver에 의해 해석된 결과)
     * @param  string  $strategy  'composer' | 'bundled' | 'skipped'
     * @param  int  $packageCount  설치된 패키지 수 (bundled일 때 manifest 기준)
     * @param  float  $durationSeconds  설치 소요 시간
     * @param  array<string, mixed>  $details  부가 정보 (composer 출력, bundle 크기 등)
     */
    public function __construct(
        public readonly VendorMode $mode,
        public readonly string $strategy,
        public readonly int $packageCount = 0,
        public readonly float $durationSeconds = 0.0,
        public readonly array $details = [],
    ) {}

    /**
     * composer 실행이 실패해 번들로 넘어온 결과인지 알려줍니다.
     *
     * 호출부는 이 값으로 운영자에게 전환 사실을 알리고, 확장은 설치 방식을 「번들」로 굳히지 않는다
     * (다음 업데이트에서 다시 자동 판정하도록).
     *
     * @return bool 번들 전환 결과이면 true
     */
    public function isFallback(): bool
    {
        return isset($this->details['fallback_from']);
    }

    /**
     * 번들 전환의 원인이 된 실패 사유를 돌려줍니다.
     *
     * @return string|null 전환 결과가 아니면 null
     */
    public function fallbackReason(): ?string
    {
        return $this->isFallback() ? (string) ($this->details['fallback_reason'] ?? '') : null;
    }

    /**
     * 확장 레코드에 남길 설치 방식을 돌려줍니다.
     *
     * 전환 결과를 「번들」로 기록하면 다음 업데이트가 그 방식을 이어받아, 번들을 싣지 않은 판에서
     * 「번들 파일 없음」으로 멈춘다. 전환은 이번 실행에 한한 대처이므로 자동으로 남긴다.
     *
     * @return VendorMode 기록할 설치 방식
     */
    public function modeToRecord(): VendorMode
    {
        return $this->isFallback() ? VendorMode::Auto : $this->mode;
    }

    /**
     * 설치를 건너뛴 결과를 만듭니다.
     *
     * @param  VendorMode  $mode  적용 중인 모드
     * @param  string  $reason  건너뛴 사유
     * @return self 건너뜀 결과
     */
    public static function skipped(VendorMode $mode, string $reason): self
    {
        return new self(
            mode: $mode,
            strategy: 'skipped',
            details: ['skip_reason' => $reason],
        );
    }
}
