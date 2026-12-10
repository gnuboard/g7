<?php

namespace Modules\Sirsoft\Board\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 게시글 링크 주소 검증 — http·https 절대 주소만 받는다.
 *
 * 공백·제어문자·역슬래시(`\`)는 스킴 우회·외부 이동(`/\host` 를 브라우저가 `//host` 로 읽음)에 쓰이므로 통째로 거부한다.
 * 스킴은 http·https 만, 호스트가 있어야 하고 FILTER_VALIDATE_URL 을 통과해야 한다. 사이트 안 상대 경로는 받지 않는다
 * (글 링크는 외부 자료 소개용이고, 상대 경로는 하위 폴더 설치에서 뜻이 바뀐다).
 * 스킴이 없는 값은 요청의 prepareForValidation() 이 저장 전에 `https://` 를 붙인다.
 */
class SafeBoardLinkUrl implements ValidationRule
{
    /**
     * 최대 길이 (board_post_links.url 컬럼 길이)
     */
    public const MAX_LENGTH = 2048;

    /**
     * 검증을 실행합니다.
     *
     * @param  string  $attribute  필드명
     * @param  mixed  $value  검증 값
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail(__('sirsoft-board::validation.links.url_invalid'));

            return;
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            $fail(__('sirsoft-board::validation.links.url_max', ['max' => self::MAX_LENGTH]));

            return;
        }

        if (! self::isSafe($value)) {
            $fail(__('sirsoft-board::validation.links.url_invalid'));
        }
    }

    /**
     * 주소가 허용 형식인지 판정합니다.
     *
     * @param  string  $url  링크 주소
     * @return bool 허용이면 true
     */
    public static function isSafe(string $url): bool
    {
        // 판정 실패(false — 잘못된 UTF-8 바이트가 섞인 값)도 거부한다. `=== 1` 로 보면 깨진 바이트 하나로 역슬래시 검사가 꺼진다
        if (preg_match('/[\s\x00-\x1F\x7F\\\\]/u', $url) !== 0) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return false;
        }

        // FILTER_VALIDATE_URL 은 ASCII 만 받는다 — 한글 도메인·경로·쿼리는 브라우저가 보내는 모양(호스트 퓨니코드,
        // 나머지 퍼센트 인코딩)으로 바꾼 사본으로 형식만 판정한다. 저장은 입력한 그대로다.
        return filter_var(self::asciiForm($url, $host), FILTER_VALIDATE_URL) !== false;
    }

    /**
     * 형식 판정용 ASCII 사본을 만듭니다 — 호스트는 퓨니코드(intl 이 없으면 자리표시 문자), 나머지 비 ASCII 바이트는 퍼센트 인코딩.
     *
     * @param  string  $url  링크 주소
     * @param  string  $host  parse_url 이 읽은 호스트
     * @return string ASCII 사본 (비 ASCII 가 없으면 입력 그대로)
     */
    private static function asciiForm(string $url, string $host): string
    {
        if (preg_match('/[^\x00-\x7F]/', $url) !== 1) {
            return $url;
        }

        $asciiHost = $host;
        if (preg_match('/[^\x00-\x7F]/', $host) === 1) {
            $converted = function_exists('idn_to_ascii') ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
            $asciiHost = is_string($converted) && $converted !== '' ? $converted : (string) preg_replace('/[^\x00-\x7F]+/', 'x', $host);
        }

        $pos = strpos($url, $host);
        $withHost = $pos === false ? $url : substr_replace($url, $asciiHost, $pos, strlen($host));

        return (string) preg_replace_callback('/[^\x00-\x7F]/', fn (array $m) => rawurlencode($m[0]), $withHost);
    }

    /**
     * 스킴이 없는 주소에 https:// 를 붙입니다 (저장 전 정규화).
     *
     * `example.com/a` → `https://example.com/a`. 이미 스킴(`xxx:`)이 있거나 `/`·`\` 로 시작하면 그대로 둔다 —
     * 그 값은 규칙이 판정한다(`javascript:`·`/\host` 를 정규화로 살리지 않는다). 점이 든 호스트 뒤 숫자 포트
     * (`example.com:8080/x`)는 스킴이 아니라 `host:port` 라 https:// 를 붙인다.
     *
     * @param  string  $url  입력 주소 (앞뒤 공백 제거됨)
     * @return string 정규화한 주소
     */
    public static function normalize(string $url): string
    {
        if ($url === '' || str_starts_with($url, '/') || str_starts_with($url, '\\')) {
            return $url;
        }

        $isHostPort = preg_match('/^[^\/:?#]*\.[^\/:?#]*:\d+(?:[\/?#]|$)/', $url) === 1;
        if (! $isHostPort && preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) === 1) {
            return $url;
        }

        return 'https://'.$url;
    }
}
