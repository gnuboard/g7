<?php

namespace App\Support\LayoutMarkup;

/**
 * 레이아웃 배열 트리의 중첩 깊이 상한 — 같은 저장 요청에 붙는 검증 규칙들이 **한 값**을 공유한다.
 *
 * 레이아웃 저장 요청에는 규칙 여럿이 함께 붙고 각자 트리 전체를 재귀로 훑는다. 그중 구조 규칙
 * (`ValidLayoutStructure`·`ValidLayoutExtensionStructure`)만 깊이 상한을 갖고 있었고, 같은 요청의 형제 규칙
 * (`NoExternalUrls`·`SafeLayoutExpressions`·`ComponentExists`·`WhitelistedEndpoint`·`ValidSlotStructure`)은
 * 상한이 없었다 — Laravel 은 한 규칙이 실패해도 나머지 규칙을 모두 돌리므로 구조 규칙의 상한이 형제를 보호하지 못한다.
 *
 * 상한은 정상 데이터보다 넉넉하다 — 번들 관리자 레이아웃 228개의 최대 배열 중첩 깊이는 27 이었다(실측).
 * 판정은 재귀가 아니라 명시 스택으로 하고, 상한을 넘는 순간 멈춘다(판정 자체가 깊은 입력에 비례하지 않게).
 * 배열 트리에는 참조가 없어 순환이 구조적으로 불가능하므로 방문 기록은 두지 않는다.
 */
final class LayoutTraversalDepth
{
    /** 허용하는 최대 배열 중첩 깊이 (최상위 = 1) */
    public const MAX_DEPTH = 64;

    /**
     * 배열의 중첩 깊이가 상한을 넘는지 판정합니다.
     *
     * @param  array<mixed>  $value  검사 대상
     * @param  int  $max  상한 (기본 {@see MAX_DEPTH})
     * @return bool 넘으면 true
     */
    public static function exceeds(array $value, int $max = self::MAX_DEPTH): bool
    {
        /** @var array<int, array{0: array<mixed>, 1: int}> $stack */
        $stack = [[$value, 1]];

        while ($stack !== []) {
            [$node, $depth] = array_pop($stack);

            if ($depth > $max) {
                return true;
            }

            foreach ($node as $child) {
                if (is_array($child) && $child !== []) {
                    $stack[] = [$child, $depth + 1];
                }
            }
        }

        return false;
    }
}
