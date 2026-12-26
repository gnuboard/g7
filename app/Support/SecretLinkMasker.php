<?php

namespace App\Support;

/**
 * 주소에 실린 비밀 값(재설정 토큰·서명)을 가립니다.
 *
 * 비밀번호 재설정 링크처럼 주소 자체가 권한인 링크는 받는 사람만 알아야 한다. 발송 이력·회원 알림함처럼
 * 관리자가 남의 알림을 보는 화면에 원문이 실리면, 조회 권한만으로 그 회원의 계정을 열 수 있게 된다.
 * 쿼리의 `token`(`…_token` 포함)·`signature`·`sig` 값과, 결제 링크처럼 경로 한 칸을 통째로 차지하는 긴 무작위
 * 토큰(대문자와 소문자가 섞인 40자 이상)을 가리고 나머지 주소는 그대로 둔다.
 */
final class SecretLinkMasker
{
    /** 가린 자리에 넣는 글자 */
    public const MASK = '******';

    /** 쿼리의 비밀 값 — 본문은 HTML 이라 `&amp;` 로 이스케이프된 형태도 본다 */
    private const PATTERN = '/((?:[?&]|&amp;)(?:[a-z0-9_]*_)?(?:token|signature|sig)=)[^&"\'<>\s#]+/i';

    /**
     * 경로 한 칸을 차지하는 무작위 토큰 — 파일 이름(뒤에 확장자)과 base64 조각(뒤에 `/`·`+`·`=`)은 건드리지 않는다.
     *
     * 대소문자를 가려야 긴 영문 주소(슬러그)를 토큰으로 보지 않는다. MySQL·MariaDB 의 정규식도 읽는 문법만 쓴다.
     */
    private const PATH_TOKEN = '(?<=\/)(?=[A-Za-z0-9_-]*[A-Z])(?=[A-Za-z0-9_-]*[a-z])[A-Za-z0-9_-]{40,}(?![A-Za-z0-9_\/+=-]|\.[A-Za-z0-9])';

    /**
     * 가릴 자리를 찾는 정규식을 SQL(`REGEXP_REPLACE`)에 넘길 모양으로 돌려줍니다.
     *
     * 화면에서 가린 값이 검색으로는 찾히면 한 글자씩 맞춰 보아 토큰을 알아낼 수 있어, 검색도 가린 글에서 해야 한다.
     *
     * @return string 구분자 없는 정규식 (바인딩으로 넘긴다)
     */
    public static function sqlPattern(): string
    {
        return '(?i:(?:[?&]|&amp;)(?:[a-z0-9_]*_)?(?:token|signature|sig)=[^&"\'<>\\s#]+)|(?-i:'.self::PATH_TOKEN.')';
    }

    /**
     * 글 안의 주소에서 비밀 값을 가립니다.
     *
     * @param  string|null  $text  본문·제목 또는 주소
     * @return string|null 가린 글 (비밀 값이 없으면 원문 그대로)
     */
    public static function mask(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        $masked = preg_replace(self::PATTERN, '${1}'.self::MASK, $text);

        return ($masked === null ? null : preg_replace('/'.self::PATH_TOKEN.'/', self::MASK, $masked)) ?? self::MASK;
    }

    /**
     * 비밀 값이 실린 주소인지 확인합니다.
     *
     * @param  string|null  $url  주소
     * @return bool 비밀 값이 있으면 true
     */
    public static function hasSecret(?string $url): bool
    {
        return $url !== null && (preg_match(self::PATTERN, $url) !== 0 || preg_match('/'.self::PATH_TOKEN.'/', $url) !== 0);
    }
}
