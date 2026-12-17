<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Models\User;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;
use PHPUnit\Framework\Attributes\Group;

/**
 * 게시판 안 검색에서 글 추가 항목을 검색 대상으로 고른 경우
 *
 * 고른 항목 하나의 값으로만 찾고, 볼 수 없는 비밀글은 값으로도 걸리지 않으며, 총 건수가 결과와 맞는다.
 *
 * @scenario-manifest tests/scenarios/board-post-fields.yaml
 */
#[Group('board')]
#[Group('fields')]
class PostFieldSearchTest extends BoardTestCase
{
    use BuildsPostFields;

    /**
     * 이 테스트가 쓰는 게시판 slug 를 돌려줍니다.
     *
     * @return string 게시판 slug
     */
    protected function getTestBoardSlug(): string
    {
        return 'post-field-search';
    }

    /**
     * 행사 항목 세 개로 시작합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetPostFields();
        $this->updateBoardSettings(['secret_mode' => 'enabled']);
        $this->setGuestPermissions(['posts.read']);
        $this->grantUserRolePermissions(['posts.read']);
        $this->defineEventFields();
    }

    /**
     * 검색 결과의 글 ID 를 읽고, 총 건수가 결과 수와 같은지 확인합니다.
     *
     * @param  string  $field  검색 대상
     * @param  string  $keyword  검색어
     * @param  User|null  $viewer  보는 사람 (비회원 null)
     * @return array<int, int> 글 ID (오름차순)
     */
    private function search(string $field, string $keyword, ?User $viewer = null): array
    {
        $this->app['auth']->forgetGuards();
        $request = $viewer === null ? $this : $this->actingAs($viewer);
        $response = $request->getJson($this->postsUrl('?'.http_build_query(['search' => $keyword, 'search_field' => $field])))->assertOk();
        $ids = array_column($response->json('data.data'), 'id');
        $this->assertSame(count($ids), $response->json('data.pagination.total'), '총 건수가 결과 수와 같아야 한다');
        sort($ids);

        return $ids;
    }

    /**
     * 유형마다 화면에 보이는 값으로 찾고 총 건수가 결과와 맞는다.
     *
     * @scenario case=match_by_type
     *
     * @effects choice_matches_label, other_option_matches_text, number_matches_with_and_without_comma, date_matches_part, other_fields_do_not_match, total_reflects_field_search
     *
     * @return void 반환값 없음
     */
    public function test_total_reflects_field_search(): void
    {
        $a = $this->postWithFields(['region' => 'seoul', 'fee' => 10000, 'event_date' => '2026-12-25'], ['title' => '첫 행사']);
        $b = $this->postWithFields(['region' => 'busan', 'fee' => 500, 'event_date' => '2027-01-02']);
        $c = $this->postWithFields(['region' => ['value' => '__other__', 'other' => '제주 애월']]);
        $this->createTestPost(['title' => '부산 이야기', 'content' => '부산 서울 제주']);

        $this->assertSame([$a], $this->search('field:region', '서울'));
        $this->assertSame([$b], $this->search('field:region', '부산'));
        $this->assertSame([$c], $this->search('field:region', '애월'));
        $this->assertSame([], $this->search('field:region', '없는 지역'));
        $this->assertSame([$a], $this->search('field:fee', '10,000'));
        $this->assertSame([$a], $this->search('field:fee', '10000'));
        $this->assertSame([$a], $this->search('field:event_date', '2026-12'));
        $this->assertSame([], $this->search('field:event_date', '%'));
    }

    /**
     * 검색 대상이 아닌 항목이나 없는 항목은 제목과 내용 검색으로 바뀐다.
     *
     * @scenario case=fallback
     *
     * @effects unsearchable_field_falls_back, unknown_field_falls_back, title_content_search_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_unsearchable_field_falls_back_to_title_and_content(): void
    {
        $this->definePostField('memo', 'text', ['admin_searchable' => false]);
        $this->postWithFields(['memo' => 'hiddenword', 'region' => 'seoul'], ['title' => '첫 글']);
        // 비밀글의 제목 검색은 LIKE 다 — 시험 트랜잭션 안의 글은 FULLTEXT 색인에 아직 없다
        $byTitle = $this->createTestPost(['title' => 'hiddenword 안내', 'is_secret' => true]);

        $this->assertSame([$byTitle], $this->search('field:memo', 'hiddenword'));
        $this->assertSame([$byTitle], $this->search('field:nope', 'hiddenword'));
        // 「제목+내용」 검색은 항목 값을 보지 않는다
        $this->assertSame([], $this->search('title_content', '서울'));
    }

    /**
     * 볼 수 없는 비밀글과 블라인드 글은 항목 값으로 걸리지 않는다.
     *
     * @scenario case=hidden_posts
     *
     * @effects others_secret_post_not_matched, own_secret_post_matched, secret_reader_matches_all, blinded_post_not_matched
     *
     * @return void 반환값 없음
     */
    public function test_hidden_posts_are_not_matched_by_value(): void
    {
        $author = $this->createUser();
        $open = $this->postWithFields(['region' => 'seoul'], ['user_id' => $author->id]);
        $secret = $this->postWithFields(['region' => 'seoul'], ['user_id' => $author->id, 'is_secret' => true]);
        $this->postWithFields(['region' => 'seoul'], ['user_id' => $this->createUser()->id, 'status' => 'blinded']);

        $this->assertSame([$open], $this->search('field:region', '서울'));
        $this->assertSame([$open], $this->search('field:region', '서울', $this->createUser()));
        $this->assertSame([$open, $secret], $this->search('field:region', '서울', $author));

        $this->grantUserRolePermissions(['posts.read-secret']);
        $this->resetPermissionMiddlewareCache();
        $this->assertSame([$open, $secret], $this->search('field:region', '서울', $this->createUser()));
    }

    /**
     * 관리자 목록도 같은 검색 대상을 받고, 답글에 걸리면 원글이 나온다.
     *
     * @scenario case=admin_list
     *
     * @effects admin_filter_matches_field, admin_reply_match_returns_root, admin_unknown_field_falls_back
     *
     * @return void 반환값 없음
     */
    public function test_admin_list_accepts_field_filter(): void
    {
        $root = $this->postWithFields(['region' => 'busan']);
        $this->postWithFields(['region' => 'seoul'], ['parent_id' => $root, 'depth' => 1]);
        $this->postWithFields(['region' => 'busan']);
        $admin = $this->createAdminUser(["sirsoft-board.{$this->board->slug}.admin.posts.read", "sirsoft-board.{$this->board->slug}.admin.manage"]);
        $this->resetPermissionMiddlewareCache();

        $get = fn (string $field, string $value) => $this->actingAs($admin)->getJson("/api/modules/sirsoft-board/admin/board/{$this->board->slug}/posts?".http_build_query([
            'filters' => [['field' => $field, 'value' => $value]],
        ]))->assertOk();

        $found = $get('field:region', '서울');
        $this->assertSame(1, $found->json('data.pagination.total'));
        $this->assertContains($root, array_column($found->json('data.data'), 'id'));
        $this->assertSame(2, $get('field:region', '부산')->json('data.pagination.total'));
        $this->assertSame(0, $get('field:nope', '서울')->json('data.pagination.total'));
    }

    /**
     * 예/아니오 항목은 화면에 보이는 글자로 찾는다.
     *
     * @scenario case=boolean
     *
     * @effects boolean_matches_label
     *
     * @return void 반환값 없음
     */
    public function test_boolean_matches_its_label(): void
    {
        $this->definePostField('agree', 'boolean', ['admin_searchable' => true]);
        $yes = $this->postWithFields(['agree' => true]);
        $no = $this->postWithFields(['agree' => false]);

        $this->assertSame([$no], $this->search('field:agree', '아니오'));
        $this->assertSame([$yes], $this->search('field:agree', '예'));
    }
}
