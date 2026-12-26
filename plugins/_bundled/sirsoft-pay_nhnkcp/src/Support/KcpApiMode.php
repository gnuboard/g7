<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Support;

/**
 * KCP 서버 통신 방식 설정(`api_mode`) 값.
 *
 * 1.x 는 기존 방식(CLI 실행파일·SOAP)과 REST API 중 하나를 고른다. 선택한 방식 하나만 쓰고,
 * REST 가 실패해도 기존 방식으로 다시 보내지 않는다(이중 승인·취소 방지). 기존 방식은 2.0.0 에서 제거한다.
 */
final class KcpApiMode
{
    /** 기존 방식 — `bin/pp_cli*` 실행과 모바일 SOAP */
    public const LEGACY = 'legacy';

    /** KCP REST API (HTTPS JSON) */
    public const REST = 'rest';

    /**
     * 설정에서 통신 방식을 읽는다.
     *
     * 값이 없거나 모르는 값이면 기존 방식으로 본다 — 업그레이드 전 설치가 업데이트만으로
     * 통신 방식이 바뀌지 않게 한다(신규 설치는 기본값 파일이 `rest` 를 넣는다).
     *
     * @param  array<string, mixed>  $settings  플러그인 설정값
     * @return string KcpApiMode::LEGACY 또는 KcpApiMode::REST
     */
    public static function fromSettings(array $settings): string
    {
        return ($settings['api_mode'] ?? null) === self::REST ? self::REST : self::LEGACY;
    }
}
