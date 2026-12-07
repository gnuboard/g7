<?php

namespace Modules\Sirsoft\Page\Support\Placements;

use App\Support\LocalizedValue;

/**
 * 노출 자리 정의 한 건 — 필터 `sirsoft-page.placement.registered_positions` 가 모은 배열을 검증해 만든다.
 *
 * 이름은 문구 키(프론트 다국어 키) 또는 언어별 객체다. 문구 키는 화면이 풀고, 언어별 객체는 서버가 현재 언어로 고른다.
 */
final class PlacementPositionDefinition
{
    /**
     * 자리 키 형식 — 사용자 템플릿 확장점 이름이자 DB `position string(50)` 값
     */
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{1,49}$/';

    /**
     * 정의가 순서를 주지 않았을 때의 탭 순서
     */
    public const DEFAULT_ORDER = 1000;

    /**
     * 정의가 상한을 주지 않았을 때 한 자리에 올릴 수 있는 항목 수
     */
    public const DEFAULT_LIMIT = 5;

    /**
     * 정의가 줄 수 있는 상한의 최댓값 — 한 자리가 첫 화면 응답을 지나치게 키우지 않게 한다
     */
    public const MAX_LIMIT = 20;

    /**
     * PlacementPositionDefinition 생성자
     *
     * @param  string  $key  자리 키
     * @param  string|array<string, string>  $label  이름(문구 키 또는 언어별 객체)
     * @param  int  $order  탭 정렬 순서
     * @param  int  $limit  올릴 수 있는 항목 수
     */
    public function __construct(
        public readonly string $key,
        public readonly string|array $label,
        public readonly int $order = self::DEFAULT_ORDER,
        public readonly int $limit = self::DEFAULT_LIMIT,
    ) {}

    /**
     * 이름의 문구 키를 반환합니다.
     *
     * @return string|null 문구 키 (언어별 객체로 받았으면 null)
     */
    public function labelKey(): ?string
    {
        return is_string($this->label) ? $this->label : null;
    }

    /**
     * 언어별 객체로 받은 이름을 현재 언어로 고릅니다.
     *
     * @param  string|null  $locale  언어 (기본 현재 언어)
     * @return string|null 이름 (문구 키로 받았으면 null)
     */
    public function label(?string $locale = null): ?string
    {
        if (! is_array($this->label)) {
            return null;
        }

        // 현재 언어 → 사이트 기본 언어 → en → 첫 값(코어 다국어 고르기 규칙)
        return LocalizedValue::pick($this->label, $locale) ?? '';
    }
}
