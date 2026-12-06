<?php

namespace Tests\Feature\Analytics;

use App\Analytics\SearchKeywordGate;
use App\Enums\Analytics\ActionType;
use App\Extension\HookManager;
use App\Models\Analytics\AnalyticsAction;
use Tests\Feature\Analytics\Api\AnalyticsApiTestCase;

/**
 * 검색어 노출 금지어 — 수집 차단과 노출 필터 두 자리.
 *
 * 한쪽만 막으면 반쪽입니다. 수집만 막으면 이미 쌓인 과거가 관리자 표와 사용자 위젯에 그대로
 * 남고, 노출만 막으면 금지어가 계속 쌓여 저장소에 개인정보가 누적됩니다. 그래서 같은 판정식
 * ({@see SearchKeywordGate})을 수집·관리자 표·공개 API 세 곳이 나눠 씁니다.
 *
 * 판정은 코어 금지어 규칙에 위임하므로 전각·대소문자·공백 우회가 막혀야 합니다 — 금지어를
 * 「ㄱ ㄴ」처럼 띄워 넣으면 통과하는 판정식은 금지어가 아니라 불편입니다.
 */
class SearchBlockedWordsTest extends AnalyticsApiTestCase
{
    /**
     * 금지어가 든 검색은 기록되지 않지만 검색 자체는 정상 동작한다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects blocked_search_terms_are_never_recorded
     *
     * @return void 없음
     */
    public function test_blocked_keyword_is_not_recorded_but_search_still_answers(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['비속어']]);

        $this->getJson('/api/search?q=비속어&type=board')->assertOk();

        $this->assertSame(
            0,
            AnalyticsAction::where('action_type', ActionType::SiteSearch->value)->count(),
            '금지어가 든 검색어는 적재하지 않는다',
        );
    }

    /**
     * 금지어가 없는 검색은 종전대로 기록된다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects blocked_search_terms_are_never_recorded
     *
     * @return void 없음
     */
    public function test_allowed_keyword_is_still_recorded(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => ['비속어']]);

        $this->getJson('/api/search?q=그누보드&type=board')->assertOk();

        $this->assertSame(
            1,
            AnalyticsAction::where('action_type', ActionType::SiteSearch->value)->count(),
            '금지어 설정은 걸리지 않는 검색어의 수집을 바꾸지 않는다',
        );
    }

    /**
     * 금지어 목록이 비면 아무것도 막지 않는다 — 기본값이 지금까지의 동작이다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects empty_blocked_list_changes_nothing
     *
     * @return void 없음
     */
    public function test_empty_blocked_list_blocks_nothing(): void
    {
        config(['g7_settings.core.analytics.search_blocked_words' => []]);

        $this->getJson('/api/search?q=비속어&type=board')->assertOk();

        $this->assertSame(1, AnalyticsAction::where('action_type', ActionType::SiteSearch->value)->count());
    }

    /**
     * 부분 일치로 막는다 — 금지어를 품은 긴 검색어도 걸린다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects blocked_word_matching_is_normalized_against_evasion
     *
     * @return void 없음
     */
    public function test_partial_match_is_blocked(): void
    {
        $this->assertFalse(
            SearchKeywordGate::allows('아주 비속어 같은 말', ['비속어']),
            '금지어를 품은 검색어도 걸러야 한다 — 완전 일치만 보면 앞뒤에 한 글자만 붙여 우회한다',
        );
    }

    /**
     * 대소문자·전각·공백으로 우회하지 못한다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects blocked_word_matching_is_normalized_against_evasion
     *
     * @return void 없음
     */
    public function test_normalized_evasion_is_blocked(): void
    {
        $this->assertFalse(SearchKeywordGate::allows('SPAM', ['spam']), '대소문자를 무시한다');
        $this->assertFalse(SearchKeywordGate::allows('ｓｐａｍ', ['spam']), '전각을 반각으로 본다');
        $this->assertFalse(SearchKeywordGate::allows('s p a m', ['spam']), '사이에 넣은 공백을 걷는다');
    }

    /**
     * 금지어에 걸리지 않는 검색어는 허용한다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects blocked_word_matching_is_normalized_against_evasion
     *
     * @return void 없음
     */
    public function test_unrelated_keyword_is_allowed(): void
    {
        $this->assertTrue(SearchKeywordGate::allows('그누보드', ['비속어', 'spam']));
    }

    /**
     * 목록 필터는 걸리는 항목만 걷어내고 키를 다시 매긴다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects blocked_terms_are_filtered_out_of_listings
     *
     * @return void 없음
     */
    public function test_filter_drops_only_the_blocked_entries(): void
    {
        $filtered = SearchKeywordGate::filter(['그누보드', '비속어', '라라벨'], ['비속어']);

        $this->assertSame(['그누보드', '라라벨'], $filtered, '걸린 항목만 빠지고 키는 0부터 다시 매긴다');
    }

    /**
     * 확장이 필터 훅으로 추가 판정을 끼울 수 있다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects extensions_can_add_their_own_search_keyword_judgement
     *
     * @return void 없음
     */
    public function test_extension_hook_can_block_a_keyword(): void
    {
        HookManager::addFilter(
            'core.analytics.filter_search_keyword',
            static fn (bool $allowed, string $keyword): bool => $allowed && $keyword !== '사내비밀',
            20,
        );

        $this->assertFalse(SearchKeywordGate::allows('사내비밀', []), '설정 목록에 없어도 확장이 막을 수 있다');
        $this->assertTrue(SearchKeywordGate::allows('그누보드', []), '훅은 다른 검색어의 판정을 바꾸지 않는다');
    }

    /**
     * 확장 훅은 금지어 판정을 느슨하게 바꾸지도 못하게 두지 않는다 — 판정은 훅의 결론을 따른다.
     *
     * 금지어에 걸린 검색어를 확장이 되살릴 수 있다는 사실을 계약으로 못박는다(그 책임은 확장에
     * 있다). 못박지 않으면 코어가 조용히 막아 확장 개발자가 원인을 찾을 수 없다.
     *
     * @scenario source=search, exclusion=none
     *
     * @effects extensions_can_add_their_own_search_keyword_judgement
     *
     * @return void 없음
     */
    public function test_extension_hook_decision_is_final(): void
    {
        HookManager::addFilter(
            'core.analytics.filter_search_keyword',
            static fn (): bool => true,
            20,
        );

        $this->assertTrue(
            SearchKeywordGate::allows('비속어', ['비속어']),
            '훅의 결론이 최종이다 — 확장이 되살린 검색어는 통과한다',
        );
    }
}
