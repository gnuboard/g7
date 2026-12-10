<?php

namespace Modules\Sirsoft\Page\Enums;

/**
 * 현재 언어 본문이 비었을 때 화면 노출 항목을 어떻게 할지 — 숨김(hide) 또는 사이트 기본 언어 본문으로 대신(fallback).
 */
enum PlacementEmptyLocale: string
{
    case Hide = 'hide';
    case Fallback = 'fallback';

    /**
     * 저장할 수 있는 값 목록을 반환합니다.
     *
     * @return array<int, string> 값 목록
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
