<?php

namespace App\DisplayName;

/**
 * 남에게 보이는 표시 이름을 글자 수로 자르는 한 곳 (환경설정 > 회원 > 표시 이름 > 최대 글자 수).
 *
 * - 글자 단위로 자른다. `intl` 이 있으면 화면에 한 글자로 보이는 단위(grapheme)로 세어 이모지 묶음이 반쪽으로
 *   깨지지 않는다. 없으면 코드 포인트(`mb_*`)로 센다.
 * - 잘랐으면 뒤에 말줄임표 `…`(U+2026) 한 글자를 붙인다. 이 글자는 최대 글자 수에 넣지 않는다.
 * - 최대 글자 수가 0 이하이면 자르지 않는다.
 *
 * @since 7.2.2
 */
class DisplayNameTruncator
{
    /** 잘린 이름 뒤에 붙이는 말줄임표 */
    public const ELLIPSIS = "\u{2026}";

    /**
     * 글자 세기에 grapheme 함수를 쓸지 (테스트에서 intl 없는 경로를 고를 때 바꾼다)
     *
     * @var bool|null null 이면 `grapheme_strlen` 존재로 정한다
     */
    public static ?bool $useGrapheme = null;

    /**
     * 이름을 최대 글자 수로 자릅니다.
     *
     * @param  string|null  $name  표시 이름
     * @param  int  $max  최대 글자 수 (0 이하면 자르지 않음)
     * @return string|null 자른 이름 (입력이 null 이면 null)
     */
    public static function apply(?string $name, int $max): ?string
    {
        if ($name === null || $name === '' || $max <= 0) {
            return $name;
        }

        if (self::graphemeAvailable()) {
            $length = grapheme_strlen($name);
            if ($length !== false && $length !== null) {
                if ($length <= $max) {
                    return $name;
                }
                $cut = grapheme_substr($name, 0, $max);
                if (is_string($cut)) {
                    return $cut.self::ELLIPSIS;
                }
            }
            // 잘못된 UTF-8 등으로 grapheme 함수가 실패하면 mb 경로로 넘어간다.
        }

        if (mb_strlen($name) <= $max) {
            return $name;
        }

        return mb_substr($name, 0, $max).self::ELLIPSIS;
    }

    /**
     * grapheme 함수를 쓸 수 있는지 반환합니다.
     *
     * @return bool 쓸 수 있으면 true
     */
    protected static function graphemeAvailable(): bool
    {
        return self::$useGrapheme ?? function_exists('grapheme_strlen');
    }
}
