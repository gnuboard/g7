<?php

namespace Modules\Sirsoft\Board\Tests\Feature\User;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Database\Seeders\BoardReactionTypeSeeder;
use Modules\Sirsoft\Board\Models\ReactionType;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 볼 수 없는 글의 본문이 검색으로 새지 않는지 검증하는 테스트 (KVE-2026-3719)
 *
 * 응답이 본문을 가려도 「검색 결과에 그 글이 나오는가」만으로 본문을 한 글자씩 맞혀 볼 수 있다. 게시판 목록·내 스크랩·
 * 내 반응 세 경로가 모두 블라인드 글과 남의 비밀글을 본문으로 찾지 못해야 한다. 제목 검색·내 글·게시판 관리자는 그대로다.
 *
 * 검색은 코어 LIKE 폴백으로 돌린다 — InnoDB FULLTEXT 는 시험 트랜잭션 안의 커밋 전 행을 보지 못한다.
 */
class BodySearchVisibilityTest extends BoardTestCase
{
    /** 본문에만 들어가는 낱말 */
    private const WORD = '숨은낱말';

    /** 글 작성자 */
    private User $author;

    /** 검색하는 회원 */
    private User $member;

    /** 공개 글 ID */
    private int $openId;

    /** 블라인드 글 ID */
    private int $blindedId;

    /** 비밀글 ID */
    private int $secretId;

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'body-search-visibility';
    }

    /**
     * 비밀글·스크랩·반응을 켠 게시판 속성을 반환합니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @return array<string, mixed> 게시판 속성
     */
    protected function getDefaultBoardAttributes(string $slug): array
    {
        return [
            'slug' => $slug,
            'name' => ['ko' => '본문 검색 게시판', 'en' => 'Body Search Board'],
            'is_active' => true,
            'use_scrap' => true,
            'use_comment' => true,
            'use_reaction' => true,
            'use_comment_reaction' => true,
            'secret_mode' => 'enabled',
            'blocked_keywords' => [],
        ];
    }

    /**
     * 공개·블라인드·비밀 글을 하나씩 만듭니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['scout.driver' => 'null']);
        $this->grantUserRolePermissions(['posts.read', 'comments.read']); // 1.3.4 — 남의 댓글 발췌·검색은 댓글 조회도 본다

        DB::table('board_reactions')->delete();
        ReactionType::query()->delete();
        $this->seed(BoardReactionTypeSeeder::class);

        $this->author = $this->createUser();
        $this->member = $this->createUser();

        $base = ['user_id' => $this->author->id, 'author_name' => null, 'content' => self::WORD.' 이 들어간 본문입니다.'];
        $this->openId = $this->createTestPost(['title' => '공개 제목'] + $base);
        $this->blindedId = $this->createTestPost(['title' => '블라인드 제목', 'status' => 'blinded'] + $base);
        $this->secretId = $this->createTestPost(['title' => '비밀 제목', 'is_secret' => true] + $base);
    }

    /**
     * 비회원·다른 회원의 게시판 목록 본문 검색에 블라인드 글이 걸리지 않고, 제목으로는 걸린다.
     *
     * @scenario case=board_list_hides_blinded_body
     *
     * @effects blinded_body_not_matched_in_board_list, blinded_title_still_matched, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_board_list_body_search_does_not_match_blinded_post(): void
    {
        foreach ([null, $this->member] as $viewer) {
            if ($viewer !== null) {
                $this->actingAs($viewer);
            }

            foreach (['content', 'title_content', 'all'] as $field) {
                $this->assertSame([$this->openId], $this->boardIds(self::WORD, $field), "{$field} 본문 검색 결과가 다르다");
            }
            foreach (['title', 'title_content', 'all'] as $field) {
                $this->assertSame([$this->blindedId], $this->boardIds('블라인드 제목', $field), "{$field} 제목 검색 결과가 다르다");
            }
        }
    }

    /**
     * 작성자는 자기 블라인드 글을 본문으로 찾는다.
     *
     * @scenario case=author_matches_own_blinded_body
     *
     * @effects own_blinded_body_matched, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_author_matches_own_blinded_body(): void
    {
        $this->actingAs($this->author);

        foreach (['content', 'title_content', 'all'] as $field) {
            $this->assertSame([$this->openId, $this->blindedId, $this->secretId], $this->boardIds(self::WORD, $field));
        }
    }

    /**
     * 비밀글 열람 권한만으로는 블라인드 글이 본문으로 걸리지 않고, 게시판 관리자는 걸린다.
     *
     * @scenario case=only_manager_matches_blinded_body
     *
     * @effects secret_reader_does_not_match_blinded_body, manager_matches_blinded_body, list_total_matches_rows
     *
     * @return void 반환값 없음
     */
    public function test_only_board_manager_matches_blinded_body(): void
    {
        $reader = $this->createUser();
        $this->grantTo($reader, 'posts.read-secret');
        $this->actingAs($reader);
        foreach (['content', 'title_content', 'all'] as $field) {
            $this->assertSame([$this->openId, $this->secretId], $this->boardIds(self::WORD, $field), "{$field}: 비밀글 열람 권한자");
        }

        $manager = $this->createUser();
        $this->grantTo($manager, 'manager');
        $this->actingAs($manager);
        foreach (['content', 'title_content', 'all'] as $field) {
            $this->assertSame([$this->openId, $this->blindedId, $this->secretId], $this->boardIds(self::WORD, $field), "{$field}: 게시판 관리자");
        }
    }

    /**
     * 내 스크랩 본문 검색에 남의 비밀글·블라인드 글이 걸리지 않고, 제목으로는 걸린다.
     *
     * @scenario case=my_scraps_hide_unreadable_body
     *
     * @effects unreadable_body_not_matched_in_my_scraps, unreadable_title_still_matched_in_my_scraps, manager_matches_body_in_my_scraps
     *
     * @return void 반환값 없음
     */
    public function test_my_scraps_body_search_does_not_match_unreadable_posts(): void
    {
        $manager = $this->createUser();
        $this->grantTo($manager, 'manager');

        foreach ([$this->member, $manager] as $user) {
            foreach ([$this->openId, $this->blindedId, $this->secretId] as $id) {
                // 볼 수 없는 글은 이제 담을 수 없으므로, 담은 뒤 비밀·블라인드가 된 행을 직접 만든다
                DB::table('board_post_scraps')->insert([
                    'user_id' => $user->id,
                    'post_id' => $id,
                    'board_id' => $this->board->id,
                    'created_at' => now(),
                ]);
            }
        }

        foreach (['content', 'title_content'] as $field) {
            $this->assertSame([$this->openId], $this->mypageIds($this->member, 'scraps', self::WORD, $field), "{$field} 본문 검색 결과가 다르다");
            $this->assertSame([$this->openId, $this->blindedId, $this->secretId], $this->mypageIds($manager, 'scraps', self::WORD, $field));
        }
        $this->assertSame([$this->secretId], $this->mypageIds($this->member, 'scraps', '비밀 제목', 'title_content'));
        $this->assertSame([$this->blindedId], $this->mypageIds($this->member, 'scraps', '블라인드 제목', 'title'));
    }

    /**
     * 내 반응 본문 검색에 남의 비밀글·블라인드 글과 볼 수 없는 댓글이 걸리지 않고, 글 제목으로는 걸린다.
     *
     * @scenario case=my_reactions_hide_unreadable_body
     *
     * @effects unreadable_body_not_matched_in_my_reactions, unreadable_title_still_matched_in_my_reactions, unreadable_comment_not_matched_in_my_reactions, manager_matches_body_in_my_reactions
     *
     * @return void 반환값 없음
     */
    public function test_my_reactions_body_search_does_not_match_unreadable_targets(): void
    {
        $comment = ['user_id' => $this->author->id, 'author_name' => null, 'content' => self::WORD.' 댓글'];
        $openComment = $this->createTestComment($this->openId, $comment);
        $hiddenComments = [
            $this->createTestComment($this->openId, ['status' => 'blinded'] + $comment),
            $this->createTestComment($this->openId, ['is_secret' => true] + $comment),
            $this->createTestComment($this->secretId, $comment),
            $this->createTestComment($this->blindedId, $comment),
        ];

        $manager = $this->createUser();
        $this->grantTo($manager, 'manager');

        foreach ([$this->member, $manager] as $user) {
            foreach ([$this->openId, $this->blindedId, $this->secretId] as $id) {
                $this->react($user, 'post', $id);
            }
            foreach ([$openComment, ...$hiddenComments] as $id) {
                $this->react($user, 'comment', $id);
            }
        }

        foreach (['content', 'title_content'] as $field) {
            $this->assertSame([$this->openId], $this->mypageIds($this->member, 'reactions', self::WORD, $field, 'post'), "{$field} 글 본문 검색 결과가 다르다");
            $this->assertSame([$openComment], $this->mypageIds($this->member, 'reactions', self::WORD, $field, 'comment'), "{$field} 댓글 검색 결과가 다르다");
            $this->assertSame([$this->openId, $this->blindedId, $this->secretId], $this->mypageIds($manager, 'reactions', self::WORD, $field, 'post'));
            $this->assertCount(5, $this->mypageIds($manager, 'reactions', self::WORD, $field, 'comment'));
        }
        $this->assertSame([$this->secretId], $this->mypageIds($this->member, 'reactions', '비밀 제목', 'title_content', 'post'));
        $this->assertSame([$this->blindedId], $this->mypageIds($this->member, 'reactions', '블라인드 제목', 'title', 'post'));
    }

    /**
     * 내 반응 본문 검색에 내 글·내 댓글과, 내 글에 달린 비밀 댓글은 걸린다 (블라인드 댓글은 글 작성자에게도 걸리지 않는다).
     *
     * @scenario case=my_reactions_match_own_content
     *
     * @effects own_body_matched_in_my_reactions, post_author_matches_secret_comment_in_my_reactions, post_author_does_not_match_blinded_comment
     *
     * @return void 반환값 없음
     */
    public function test_my_reactions_body_search_matches_own_content(): void
    {
        $theirs = ['user_id' => $this->member->id, 'author_name' => null, 'content' => self::WORD.' 댓글'];
        $secretOnMine = $this->createTestComment($this->openId, ['is_secret' => true] + $theirs);
        $blindedOnMine = $this->createTestComment($this->openId, ['status' => 'blinded'] + $theirs);
        $ownBlinded = $this->createTestComment($this->openId, ['user_id' => $this->author->id, 'status' => 'blinded'] + $theirs);

        foreach ([$this->openId, $this->blindedId, $this->secretId] as $id) {
            $this->react($this->author, 'post', $id);
        }
        foreach ([$secretOnMine, $blindedOnMine, $ownBlinded] as $id) {
            $this->react($this->author, 'comment', $id);
        }

        $this->assertSame([$this->openId, $this->blindedId, $this->secretId], $this->mypageIds($this->author, 'reactions', self::WORD, 'content', 'post'));
        $this->assertSame([$secretOnMine, $ownBlinded], $this->mypageIds($this->author, 'reactions', self::WORD, 'content', 'comment'));
    }

    /**
     * 반응을 남긴 뒤 글 읽기 권한을 잃은 게시판의 글·댓글은 본문으로 걸리지 않고, 제목과 내 글은 그대로 걸린다.
     *
     * @scenario case=my_reactions_hide_body_of_unreadable_board
     *
     * @effects unreadable_board_body_not_matched_in_my_reactions, unreadable_board_title_still_matched_in_my_reactions
     *
     * @return void 반환값 없음
     */
    public function test_my_reactions_body_search_excludes_boards_without_read_permission(): void
    {
        $commentId = $this->createTestComment($this->openId, ['user_id' => $this->author->id, 'author_name' => null, 'content' => self::WORD.' 댓글']);
        // 글 작성자의 글에 남이 단 댓글 — 「내 글」 예외가 남의 댓글까지 열면 안 된다(B-3 「본문 검색=읽기」)
        $othersOnMine = $this->createTestComment($this->openId, ['user_id' => $this->member->id, 'author_name' => null, 'content' => self::WORD.' 남의 댓글']);
        $this->react($this->author, 'comment', $othersOnMine);
        $this->assertContains($othersOnMine, $this->mypageIds($this->author, 'reactions', self::WORD, 'content', 'comment'), '읽기가 있으면 걸린다(대조군)');
        foreach ([$this->member, $this->author] as $user) {
            $this->react($user, 'post', $this->openId);
            $this->react($user, 'comment', $commentId);
        }
        $this->assertSame([$this->openId], $this->mypageIds($this->member, 'reactions', self::WORD, 'content', 'post'));
        $this->assertSame([$commentId], $this->mypageIds($this->member, 'reactions', self::WORD, 'content', 'comment'));

        foreach ([$this->member, $this->author] as $user) {
            $user->roles()->detach();
        }
        // 1.3.4 — 목록 보기와 글 읽기가 나뉘었다. 「읽기 권한 없는 게시판」은 목록 보기만 있는 회원으로 만든다
        // (목록 보기도 없으면 내 반응 목록에서 행 자체가 빠진다 — 계획 D7)
        $this->splitMirrorPaused = true;
        $listOnly = Role::create(['identifier' => 'bsv_list_only', 'name' => ['ko' => '목록만', 'en' => 'list only'], 'is_active' => true]);
        $listOnly->permissions()->attach(Permission::where('identifier', "sirsoft-board.{$this->board->slug}.posts.list")->value('id'));
        $this->member->roles()->attach($listOnly->id);
        $this->author->roles()->attach($listOnly->id);
        $this->resetPermissionMiddlewareCache();
        $member = User::findOrFail($this->member->id);
        $title = (string) DB::table('board_posts')->where('id', $this->openId)->value('title');

        foreach (['content', 'title_content'] as $field) {
            $this->assertSame([], $this->mypageIds($member, 'reactions', self::WORD, $field, 'post'), $field);
            $this->assertSame([], $this->mypageIds($member, 'reactions', self::WORD, $field, 'comment'), $field);
        }
        $this->assertSame([$this->openId], $this->mypageIds($member, 'reactions', $title, 'title', 'post'));
        $this->assertSame([$this->openId], $this->mypageIds(User::findOrFail($this->author->id), 'reactions', self::WORD, 'content', 'post'), '내 글');
        foreach (['content', 'title_content'] as $field) {
            $this->assertSame([], $this->mypageIds(User::findOrFail($this->author->id), 'reactions', self::WORD, $field, 'comment'), "내 글에 달린 댓글({$field})");
        }
    }

    /**
     * 내 반응 목록은 검색하지 않아도 볼 수 없는 댓글의 발췌를 내지 않고, 게시판 관리자와 댓글 작성자에게는 낸다.
     *
     * 반응을 남긴 뒤 댓글이 블라인드가 되면 본문 80자가 목록에 그대로 나오고 있었다(브라우저 실측).
     *
     * @scenario case=my_reactions_hide_unreadable_excerpt
     *
     * @effects unreadable_comment_excerpt_hidden_in_my_reactions, manager_sees_comment_excerpt_in_my_reactions
     *
     * @return void 반환값 없음
     */
    public function test_my_reactions_hide_excerpt_of_unreadable_comments(): void
    {
        $comment = ['user_id' => $this->author->id, 'author_name' => null, 'content' => self::WORD.' 댓글'];
        $open = $this->createTestComment($this->openId, $comment);
        $hidden = [
            $this->createTestComment($this->openId, ['status' => 'blinded'] + $comment),
            $this->createTestComment($this->openId, ['is_secret' => true] + $comment),
            $this->createTestComment($this->secretId, $comment),
            $this->createTestComment($this->blindedId, $comment),
        ];
        $manager = $this->createUser();
        $this->grantTo($manager, 'manager');
        foreach ([$this->member, $manager, $this->author] as $user) {
            foreach ([$open, ...$hidden] as $id) {
                $this->react($user, 'comment', $id);
            }
        }

        $excerpts = fn (User $user): array => collect($this->actingAs($user)->getJson('/api/modules/sirsoft-board/me/reactions')->assertOk()->json('data.data'))
            ->pluck('excerpt', 'target_id')->filter()->keys()->sort()->values()->all();

        $this->assertSame([$open], $excerpts($this->member));
        $this->assertSame([$open, ...$hidden], $excerpts($manager));
        $this->assertSame([$open, ...$hidden], $excerpts($this->author));
    }

    /**
     * 글 읽기 범위가 「소유역할」이어도 비회원 글은 제목으로 걸리고 본문으로는 걸리지 않는다.
     *
     * @scenario case=board_list_role_read_scope_guest_post
     *
     * @effects guest_title_matched_with_role_read_scope
     *
     * @return void 반환값 없음
     */
    public function test_role_read_scope_still_matches_guest_post_title(): void
    {
        $guestPost = $this->createTestPost(['user_id' => null, 'author_name' => '손님', 'title' => '손님제목찾기', 'content' => '손님본문낱말']);
        $this->splitMirrorPaused = true;
        $reader = $this->createUser();
        $reader->roles()->detach();
        $role = Role::create(['identifier' => 'bsv_role_scope', 'name' => ['ko' => '소유역할', 'en' => 'role scope'], 'is_active' => true]);
        foreach (['posts.list' => null, 'posts.read' => 'role'] as $key => $scope) {
            $perm = Permission::where('identifier', "sirsoft-board.{$this->board->slug}.{$key}")->firstOrFail();
            $perm->update(['resource_route_key' => 'post', 'owner_key' => 'user_id']);
            $role->permissions()->attach($perm->id, ['scope_type' => $scope]);
        }
        $reader->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();
        PermissionHelper::clearPermissionScopeCache();
        $this->actingAs(User::findOrFail($reader->id));

        foreach (['title', 'title_content', 'all'] as $field) {
            $this->assertSame([$guestPost], $this->boardIds('손님제목찾기', $field), $field);
        }
        foreach (['content', 'title_content', 'all'] as $field) {
            $this->assertSame([], $this->boardIds('손님본문낱말', $field), $field);
        }
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 게시판 목록을 검색해 글 ID 를 오름차순으로 돌려주고 총 건수가 같은지 확인합니다.
     *
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상
     * @return array<int, int> 글 ID
     */
    private function boardIds(string $keyword, string $field): array
    {
        $response = $this->getJson("/api/modules/sirsoft-board/boards/{$this->board->slug}/posts?search=".urlencode($keyword)."&search_field={$field}")
            ->assertOk();
        $ids = array_map('intval', array_column($response->json('data.data') ?? [], 'id'));
        sort($ids);
        $this->assertSame(count($ids), (int) $response->json('data.pagination.total'), "{$field} 목록 건수와 총 건수가 다르다");

        return $ids;
    }

    /**
     * 내 스크랩·내 반응을 검색해 대상 ID 를 오름차순으로 돌려줍니다.
     *
     * @param  User  $user  검색하는 회원
     * @param  string  $list  조회할 목록 (scraps 또는 reactions)
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상
     * @param  string|null  $targetType  반응 대상 유형
     * @return array<int, int> 대상 ID
     */
    private function mypageIds(User $user, string $list, string $keyword, string $field, ?string $targetType = null): array
    {
        $query = http_build_query(array_filter(['search' => $keyword, 'search_field' => $field, 'target_type' => $targetType]));
        $response = $this->actingAs($user)->getJson("/api/modules/sirsoft-board/me/{$list}?{$query}")->assertOk();
        $ids = array_map('intval', array_column($response->json('data.data') ?? [], $list === 'scraps' ? 'post_id' : 'target_id'));
        sort($ids);

        return $ids;
    }

    /**
     * 반응 행을 직접 만듭니다 (반응 뒤에 글이 비밀·블라인드가 된 상황까지 재현).
     *
     * @param  User  $user  반응한 회원
     * @param  string  $type  대상 유형 (post 또는 comment)
     * @param  int  $id  대상 ID
     * @return void 반환값 없음
     */
    private function react(User $user, string $type, int $id): void
    {
        DB::table('board_reactions')->insert([
            'user_id' => $user->id,
            'target_type' => $type,
            'target_id' => $id,
            'reaction_type_id' => ReactionType::query()->where('code', 'like')->value('id'),
            'board_id' => $this->board->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 회원에게 이 게시판의 사용자 권한을 줍니다.
     *
     * @param  User  $user  회원
     * @param  string  $action  권한 액션
     * @return void 반환값 없음
     */
    private function grantTo(User $user, string $action): void
    {
        $role = Role::create(['identifier' => 'body-search-'.uniqid(), 'name' => ['ko' => '본문 검색', 'en' => 'Body Search'], 'is_active' => true]);
        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$this->board->slug}.{$action}"],
            ['name' => ['ko' => $action, 'en' => $action], 'type' => 'user']
        );
        $role->permissions()->attach($permission->id, ['scope_type' => null, 'granted_at' => now()]);
        $user->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();
    }
}
