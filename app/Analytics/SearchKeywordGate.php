<?php

namespace App\Analytics;

use App\Extension\HookManager;
use App\Rules\ForbiddenWords;

/**
 * 내부 검색어의 노출 금지어 판정
 *
 * 같은 판정을 쓰는 곳이 셋이다 — 수집(기록할지), 관리자 리포트(표에 보일지), 공개 인기검색어
 * API(응답에 실을지). 수집만 막으면 이미 쌓인 과거가 남고, 노출만 막으면 계속 쌓인다.
 *
 * 판정은 코어 금지어 규칙({@see ForbiddenWords::firstMatch()})에 위임한다 — 부분 일치·대소문자
 * 무시·전각/공백 정규화가 거기 있고, 닉네임 금지어·게시판 금지어가 쓰는 규칙과 갈리지 않는다.
 *
 * 확장은 필터 훅 `core.analytics.filter_search_keyword` 로 추가 판정을 끼울 수 있다 — 개인별
 * 최근 검색어의 `core.search_history.filter_keyword` 와 대응하는 자리다.
 *
 * @since 7.2.2
 */
class SearchKeywordGate
{
    /**
     * 그 검색어를 기록·노출해도 되는지 판정합니다.
     *
     * @param  string  $keyword  검색어
     * @param  array<int, string>  $blockedWords  노출 금지어 목록
     * @return bool 허용하면 true
     */
    public static function allows(string $keyword, array $blockedWords): bool
    {
        // 정규화해서 견준다 — 전각·대소문자·공백으로 금지어를 우회하는 것을 막는다.
        $allowed = ForbiddenWords::firstMatch($keyword, $blockedWords, normalized: true) === null;

        /** @var bool $filtered */
        $filtered = HookManager::applyFilters(
            'core.analytics.filter_search_keyword',
            $allowed,
            $keyword,
            $blockedWords,
        );

        return (bool) $filtered;
    }

    /**
     * 검색어 목록에서 금지어에 걸리는 항목을 걸러냅니다.
     *
     * @param  array<int, mixed>  $keywords  검색어 목록
     * @param  array<int, string>  $blockedWords  노출 금지어 목록
     * @return array<int, mixed> 걸러낸 목록 (키는 다시 매긴다)
     */
    public static function filter(array $keywords, array $blockedWords): array
    {
        return array_values(array_filter(
            $keywords,
            static fn ($keyword): bool => ! is_string($keyword) || self::allows($keyword, $blockedWords),
        ));
    }
}
