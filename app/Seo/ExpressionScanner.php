<?php

namespace App\Seo;

/**
 * 식 문자열을 훑을 때 백틱 문자열(`` `…${식}…` ``) 구간을 한 덩어리로 건너뛰게 돕는 보조입니다.
 *
 * 봇 화면 평가기의 분해기들(연산자·삼항·쉼표·파이프·바인딩 끝 찾기)은 따옴표 밖의 글자만 연산자로 본다. 백틱
 * 문자열은 안에 `${…}` 로 다른 식(따옴표·중괄호·또 다른 백틱)을 품으므로 단순한 따옴표 토글로는 끝을 찾을 수 없다.
 * 이 보조가 그 끝을 정확히 찾고, 분해기들이 쓰도록 백틱 안을 중립 글자로 가린 사본(`mask()`)을 만든다 — 가린 사본은
 * 길이가 원문과 같으므로 분해기는 가린 사본에서 위치를 찾고 원문에서 잘라 쓴다.
 *
 * @since 7.2.3
 */
final class ExpressionScanner
{
    /**
     * 가린 자리에 넣는 중립 글자 — 어떤 분해기도 연산자·괄호·따옴표로 보지 않는다.
     */
    private const MASK_CHAR = "\x01";

    /**
     * 백틱 문자열의 닫는 백틱 위치를 찾습니다.
     *
     * 안쪽 이스케이프(`` \` ``)와 `${…}` 구간(그 안의 따옴표 문자열·중괄호·중첩 백틱 문자열 포함)을 건너뛴다.
     *
     * @param  string  $text  식 문자열
     * @param  int  $start  여는 백틱 위치
     * @return int|null 닫는 백틱 위치 (닫히지 않으면 null)
     */
    public static function templateEnd(string $text, int $start): ?int
    {
        $len = strlen($text);

        for ($i = $start + 1; $i < $len; $i++) {
            $char = $text[$i];

            if ($char === '\\') {
                $i++;

                continue;
            }

            if ($char === '`') {
                return $i;
            }

            if ($char === '$' && ($text[$i + 1] ?? '') === '{') {
                $close = self::placeholderEnd($text, $i + 1);
                if ($close === null) {
                    return null;
                }
                $i = $close;
            }
        }

        return null;
    }

    /**
     * 백틱 문자열 안 `${` 의 짝 `}` 위치를 찾습니다.
     *
     * @param  string  $text  식 문자열
     * @param  int  $openBrace  `${` 의 `{` 위치
     * @return int|null 짝 `}` 위치 (없으면 null)
     */
    public static function placeholderEnd(string $text, int $openBrace): ?int
    {
        $len = strlen($text);
        $depth = 0;

        for ($i = $openBrace; $i < $len; $i++) {
            $char = $text[$i];

            if ($char === "'" || $char === '"') {
                $end = self::quoteEnd($text, $i);
                if ($end === null) {
                    return null;
                }
                $i = $end;

                continue;
            }

            if ($char === '`') {
                $end = self::templateEnd($text, $i);
                if ($end === null) {
                    return null;
                }
                $i = $end;

                continue;
            }

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * 따옴표 문자열의 닫는 따옴표 위치를 찾습니다 (역슬래시 이스케이프 포함).
     *
     * @param  string  $text  식 문자열
     * @param  int  $start  여는 따옴표 위치
     * @return int|null 닫는 따옴표 위치 (없으면 null)
     */
    public static function quoteEnd(string $text, int $start): ?int
    {
        $quote = $text[$start];
        $len = strlen($text);

        for ($i = $start + 1; $i < $len; $i++) {
            if ($text[$i] === '\\') {
                $i++;

                continue;
            }
            if ($text[$i] === $quote) {
                return $i;
            }
        }

        return null;
    }

    /**
     * 식에 백틱 문자열이 있는지 봅니다.
     *
     * @param  string  $text  식 문자열
     * @return bool 백틱이 있으면 true
     */
    public static function hasTemplate(string $text): bool
    {
        return str_contains($text, '`');
    }

    /**
     * 백틱 문자열 안쪽을 중립 글자로 가린 사본을 만듭니다 (양 끝 백틱은 남긴다, 길이 보존).
     *
     * 닫히지 않은 백틱은 끝까지 가린다. 백틱이 없으면 원문을 그대로 돌려준다.
     *
     * @param  string  $text  식 문자열
     * @return string 가린 사본
     */
    public static function mask(string $text): string
    {
        if (! self::hasTemplate($text)) {
            return $text;
        }

        $len = strlen($text);
        $out = $text;
        $quote = null;

        for ($i = 0; $i < $len; $i++) {
            $char = $text[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;

                continue;
            }

            if ($char === '`') {
                $end = self::templateEnd($text, $i) ?? $len;
                for ($j = $i + 1; $j < $end && $j < $len; $j++) {
                    $out[$j] = self::MASK_CHAR;
                }
                $i = $end;
            }
        }

        return $out;
    }

    /**
     * 글 속 `{{…}}` 바인딩을 찾아 콜백 결과로 바꿉니다 — 백틱 문자열 안의 `}}` 를 바인딩 끝으로 보지 않는다.
     *
     * 종전 정규식 `/\{\{(.+?)\}\}/` 와 같은 규칙(가장 가까운 `}}` 에서 끝, 줄바꿈을 넘지 않음)을 따르되 백틱 문자열
     * 구간만 건너뛴다. 백틱이 없는 글은 종전 정규식을 그대로 쓴다.
     *
     * @param  string  $text  바인딩이 든 글
     * @param  callable(array{0: string, 1: string}): string  $callback  [전체, 안쪽 식] 을 받아 바꿀 글을 돌려주는 콜백
     * @return string 바꾼 글
     */
    public static function replaceBindings(string $text, callable $callback): string
    {
        if (! self::hasTemplate($text)) {
            return (string) preg_replace_callback('/\{\{(.+?)\}\}/', $callback, $text);
        }

        $out = '';
        $len = strlen($text);
        $i = 0;

        while ($i < $len) {
            $open = strpos($text, '{{', $i);
            if ($open === false) {
                break;
            }

            $end = null;
            for ($j = $open + 2; $j < $len; $j++) {
                $char = $text[$j];
                if ($char === "\n") {
                    break;
                }
                if ($char === '`') {
                    $close = self::templateEnd($text, $j);
                    if ($close === null) {
                        continue;
                    }
                    $j = $close;

                    continue;
                }
                if ($char === '}' && ($text[$j + 1] ?? '') === '}' && $j > $open + 2) {
                    $end = $j;
                    break;
                }
            }

            if ($end === null) {
                $out .= substr($text, $i, $open - $i + 1);
                $i = $open + 1;

                continue;
            }

            $out .= substr($text, $i, $open - $i);
            $out .= $callback([substr($text, $open, $end + 2 - $open), substr($text, $open + 2, $end - $open - 2)]);
            $i = $end + 2;
        }

        return $out.substr($text, $i);
    }
}
