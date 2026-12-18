<?php

namespace Modules\Sirsoft\Ecommerce\Database\Seeders\Concerns;

/**
 * 이미 넣은 기본 글에 나중에 켠 언어팩의 번역을 더합니다.
 *
 * 쇼핑몰을 설치할 때는 언어팩이 아직 없을 수 있다. 언어팩을 켜면 설치 시더가 다시 도는데,
 * 그때 운영자가 고치지 않은 기본 글에만 없는 언어를 채운다.
 */
trait FillsMissingLocales
{
    /**
     * 저장된 다국어 값이 기본값 그대로면 없는 언어만 채운 값을, 운영자가 고쳤으면 null 을 반환합니다.
     *
     * @param  mixed  $stored  저장된 다국어 값 (언어 => 글)
     * @param  array<string, string>  $default  번역을 더하기 전 기본값
     * @param  array<string, string>  $translated  번역을 더한 기본값
     * @return array<string, string>|null 채운 값 (기본값과 다르면 null)
     */
    private function fillMissingLocales(mixed $stored, array $default, array $translated): ?array
    {
        if (! is_array($stored) || array_replace($stored, $default) !== $stored) {
            return null;
        }

        return $stored + $translated;
    }
}
