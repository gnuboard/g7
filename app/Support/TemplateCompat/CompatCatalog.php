<?php

namespace App\Support\TemplateCompat;

/**
 * 자동으로 판별할 수 없는 템플릿 변경 목록(`resources/template-compat/catalog.json`)을 읽습니다.
 *
 * 컴포넌트 속성이 생겼거나 서버 검증이 바뀐 것처럼, 사이트 템플릿의 파일만 보고는 깨졌는지 알 수 없는 변경이다. 점검은 템플릿이
 * 선언한 코어 하한보다 뒤에 생긴 항목을 「확인 필요」로 보인다. 문구는 번역 키 `template_compat.catalog.{slug}` 다.
 *
 * 이 파일은 개발 원장에서 만들어지는 생성물이다 — 직접 고치지 않는다.
 */
final class CompatCatalog
{
    /** 목록 파일 (base_path 기준) */
    public const PATH = 'resources/template-compat/catalog.json';

    /** 이 클래스가 읽는 형식 번호 */
    public const SCHEMA = 1;

    /**
     * 목록을 읽습니다. 파일이 없거나 형식이 다르면 빈 목록이다(점검 자체는 계속한다).
     *
     * @param  string|null  $path  파일 경로 (없으면 기본 위치)
     * @return array<int, array{slug: string, since: string, applies_to: string, ledger_keys: array<int, string>, where: string, doc: string}> 항목 목록
     */
    public static function items(?string $path = null): array
    {
        $path ??= base_path(self::PATH);
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($data) || ($data['schema'] ?? null) !== self::SCHEMA || ! is_array($data['items'] ?? null)) {
            return [];
        }

        return array_values(array_filter($data['items'], static fn (mixed $item): bool => is_array($item)
            && is_string($item['slug'] ?? null)
            && is_string($item['since'] ?? null)
            && is_string($item['applies_to'] ?? null)
            && is_array($item['ledger_keys'] ?? null)
            && is_string($item['where'] ?? null)
            && is_string($item['doc'] ?? null)));
    }
}
