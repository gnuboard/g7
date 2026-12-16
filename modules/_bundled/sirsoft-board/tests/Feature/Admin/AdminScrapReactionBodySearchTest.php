<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Admin;

require_once __DIR__.'/../../ModuleTestCase.php';

use App\Enums\ScopeType;
use App\Helpers\PermissionHelper;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Database\Seeders\BoardReactionTypeSeeder;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\ReactionType;
use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 관리자 스크랩·반응 목록의 본문 검색이 그 관리자가 볼 수 있는 본문으로만 걸리는지 검증하는 테스트 (KVE-2026-3719)
 *
 * 두 목록은 조회 권한(scraps.view·reactions.view)만으로 열려, 비밀글을 볼 수 없는 부관리자도 본문 검색으로 비밀글·블라인드
 * 글·삭제된 글의 내용을 맞혀 볼 수 있었다. 이제 게시판마다 비밀글 열람 권한(전체 범위)·게시판 관리 권한을 따로 본다.
 *
 * 검색은 코어 LIKE 폴백으로 돌린다 — InnoDB FULLTEXT 는 시험 트랜잭션 안의 커밋 전 행을 보지 못한다.
 */
class AdminScrapReactionBodySearchTest extends BoardTestCase
{
    /** 본문에만 들어가는 낱말 */
    private const WORD = '숨은낱말';

    /** 글 작성자 */
    private User $author;

    /** 스크랩·반응을 남긴 회원 */
    private User $member;

    /** @var array<string, int> 상태별 글 ID */
    private array $posts = [];

    /** @var array<string, int> 상태별 댓글 ID */
    private array $comments = [];

    /**
     * 테스트 게시판 슬러그를 반환합니다.
     *
     * @return string 게시판 슬러그
     */
    protected function getTestBoardSlug(): string
    {
        return 'admin-body-search';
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
            'name' => ['ko' => '관리자 본문 검색 게시판', 'en' => 'Admin Body Search Board'],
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
     * 공개·비밀·블라인드·삭제된 글과 댓글을 만들고 회원의 스크랩·반응을 남깁니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['scout.driver' => 'null']);
        DB::table('board_reactions')->delete();
        DB::table('board_post_scraps')->delete();
        ReactionType::query()->delete();
        $this->seed(BoardReactionTypeSeeder::class);

        $this->author = $this->createUser();
        $this->member = $this->createUser();

        $base = ['user_id' => $this->author->id, 'author_name' => null, 'content' => self::WORD.' 이 들어간 본문입니다.'];
        $this->posts = [
            'open' => $this->createTestPost(['title' => '공개 제목'] + $base),
            'secret' => $this->createTestPost(['title' => '비밀 제목', 'is_secret' => true] + $base),
            'blinded' => $this->createTestPost(['title' => '블라인드 제목', 'status' => 'blinded'] + $base),
            'deleted' => $this->createTestPost(['title' => '삭제된 제목', 'deleted_at' => now()] + $base),
        ];

        $comment = ['user_id' => $this->author->id, 'author_name' => null, 'content' => self::WORD.' 댓글'];
        $this->comments = [
            'open' => $this->createTestComment($this->posts['open'], $comment),
            'secret' => $this->createTestComment($this->posts['open'], ['is_secret' => true] + $comment),
            'blinded' => $this->createTestComment($this->posts['open'], ['status' => 'blinded'] + $comment),
            'on_secret' => $this->createTestComment($this->posts['secret'], $comment),
        ];

        foreach ($this->posts as $id) {
            $this->seedScrap($id);
            $this->seedReaction('post', $id);
        }
        foreach ($this->comments as $id) {
            $this->seedReaction('comment', $id);
        }
    }

    /**
     * 조회 권한만 가진 관리자의 스크랩 목록 검색에는 공개 글만 본문으로 걸리고, 제목으로는 모두 걸린다.
     *
     * @scenario case=admin_scraps_follow_admin_body_permission
     *
     * @effects unreadable_body_not_matched_in_admin_scraps, unreadable_title_still_matched_in_admin_scraps, secret_reader_matches_only_secret_body_in_admin_scraps, manager_matches_body_in_admin_scraps
     *
     * @return void 반환값 없음
     */
    public function test_admin_scraps_body_search_follows_board_permissions(): void
    {
        $viewer = $this->adminWith(['sirsoft-board.scraps.view', $this->boardPermission('admin.posts.read')]);
        $reader = $this->adminWith(['sirsoft-board.scraps.view', $this->boardPermission('admin.posts.read'), $this->boardPermission('admin.posts.read-secret')]);
        $manager = $this->adminWith(['sirsoft-board.scraps.view', $this->boardPermission('admin.posts.read'), $this->boardPermission('admin.manage')]);

        foreach (['post_content', 'all'] as $field) {
            $this->assertSame(['open'], $this->scrapKeys($viewer, self::WORD, $field), "{$field}: 조회 권한만");
            $this->assertSame(['open', 'secret'], $this->scrapKeys($reader, self::WORD, $field), "{$field}: 비밀글 열람 권한");
            $this->assertSame(['blinded', 'deleted', 'open', 'secret'], $this->scrapKeys($manager, self::WORD, $field), "{$field}: 게시판 관리 권한");
        }

        foreach (['post_title', 'all'] as $field) {
            foreach (['secret' => '비밀 제목', 'blinded' => '블라인드 제목', 'deleted' => '삭제된 제목'] as $key => $title) {
                $this->assertSame([$key], $this->scrapKeys($viewer, $title, $field), "{$field}: 제목 검색");
            }
        }
    }

    /**
     * 조회 권한만 가진 관리자의 반응 목록 검색에는 볼 수 있는 글·댓글만 본문으로 걸리고, 제목으로는 모두 걸린다.
     *
     * @scenario case=admin_reactions_follow_admin_body_permission
     *
     * @effects unreadable_body_not_matched_in_admin_reactions, unreadable_title_still_matched_in_admin_reactions, unreadable_comment_not_matched_in_admin_reactions, secret_reader_matches_only_secret_body_in_admin_reactions, manager_matches_body_in_admin_reactions
     *
     * @return void 반환값 없음
     */
    public function test_admin_reactions_body_search_follows_board_permissions(): void
    {
        $viewer = $this->adminWith(['sirsoft-board.reactions.view', $this->boardPermission('admin.posts.read')]);
        $reader = $this->adminWith(['sirsoft-board.reactions.view', $this->boardPermission('admin.posts.read'), $this->boardPermission('admin.posts.read-secret')]);
        $manager = $this->adminWith(['sirsoft-board.reactions.view', $this->boardPermission('admin.posts.read'), $this->boardPermission('admin.manage')]);

        foreach (['target_content', 'all'] as $field) {
            $this->assertSame(['open'], $this->reactionKeys($viewer, self::WORD, $field, 'post'), "{$field}: 조회 권한만");
            $this->assertSame(['open'], $this->reactionKeys($viewer, self::WORD, $field, 'comment'), "{$field}: 조회 권한만 — 댓글");

            $this->assertSame(['open', 'secret'], $this->reactionKeys($reader, self::WORD, $field, 'post'), "{$field}: 비밀글 열람 권한");
            $this->assertSame(['on_secret', 'open', 'secret'], $this->reactionKeys($reader, self::WORD, $field, 'comment'), "{$field}: 비밀글 열람 권한 — 댓글");

            $this->assertSame(['blinded', 'deleted', 'open', 'secret'], $this->reactionKeys($manager, self::WORD, $field, 'post'), "{$field}: 게시판 관리 권한");
            $this->assertSame(['blinded', 'on_secret', 'open', 'secret'], $this->reactionKeys($manager, self::WORD, $field, 'comment'), "{$field}: 게시판 관리 권한 — 댓글");
        }

        foreach (['target_title', 'all'] as $field) {
            foreach (['secret' => '비밀 제목', 'blinded' => '블라인드 제목', 'deleted' => '삭제된 제목'] as $key => $title) {
                $this->assertSame([$key], $this->reactionKeys($viewer, $title, $field, 'post'), "{$field}: 제목 검색");
            }
        }
    }

    /**
     * 비밀글 열람 권한이 「본인만」 범위면 게시판 전체 비밀글이 본문으로 걸리지 않는다.
     *
     * @scenario case=scoped_admin_secret_reader_is_not_board_wide
     *
     * @effects scoped_secret_reader_does_not_match_others_secret_body
     *
     * @return void 반환값 없음
     */
    public function test_scoped_secret_reader_does_not_match_others_secret_body(): void
    {
        $scoped = $this->adminWith(
            ['sirsoft-board.scraps.view', 'sirsoft-board.reactions.view', $this->boardPermission('admin.posts.read'), $this->boardPermission('admin.posts.read-secret')],
            [$this->boardPermission('admin.posts.read-secret')],
        );

        $this->assertSame(['open'], $this->scrapKeys($scoped, self::WORD, 'post_content'));
        $this->assertSame(['open'], $this->reactionKeys($scoped, self::WORD, 'target_content', 'post'));
    }

    /**
     * 글 읽기 권한이 없는 게시판의 글·댓글은 공개 글이어도 본문으로 걸리지 않고, 제목으로는 걸린다.
     *
     * @scenario case=admin_without_board_read_matches_no_body
     *
     * @effects unreadable_board_body_not_matched_in_admin_lists, unreadable_board_title_still_matched_in_admin_lists
     *
     * @return void 반환값 없음
     */
    public function test_admin_without_board_read_permission_matches_no_body(): void
    {
        $views = ['sirsoft-board.scraps.view', 'sirsoft-board.reactions.view'];
        $admin = $this->adminWith($views);
        $reader = $this->adminWith([...$views, $this->boardPermission('admin.posts.read')]);

        foreach (['post_content', 'all'] as $field) {
            $this->assertSame([], $this->scrapKeys($admin, self::WORD, $field), "스크랩 {$field}");
            $this->assertSame(['open'], $this->scrapKeys($reader, self::WORD, $field), "스크랩 {$field}: 읽기 권한자");
        }
        foreach (['target_content', 'all'] as $field) {
            foreach (['post', 'comment'] as $type) {
                $this->assertSame([], $this->reactionKeys($admin, self::WORD, $field, $type), "반응 {$field} {$type}");
                $this->assertSame(['open'], $this->reactionKeys($reader, self::WORD, $field, $type), "반응 {$field} {$type}: 읽기 권한자");
            }
        }

        $this->assertSame(['open'], $this->scrapKeys($admin, '공개 제목', 'all'));
        $this->assertSame(['open'], $this->reactionKeys($admin, '공개 제목', 'all', 'post'));
    }

    /**
     * 글 읽기 권한이 「소유역할」 범위면 역할을 공유하는 회원의 글만 본문으로 걸린다.
     *
     * @scenario case=role_scoped_admin_reader_matches_role_peers_only
     *
     * @effects role_scoped_reader_matches_only_role_peer_body
     *
     * @return void 반환값 없음
     */
    public function test_role_scoped_reader_matches_only_role_peer_body(): void
    {
        $read = $this->boardPermission('admin.posts.read');
        $admin = $this->adminWith(['sirsoft-board.scraps.view', 'sirsoft-board.reactions.view', $read], [$read]);
        $role = $admin->roles()->first();
        DB::table('role_permissions')->where('role_id', $role->id)
            ->where('permission_id', Permission::where('identifier', $read)->value('id'))
            ->update(['scope_type' => ScopeType::Role->value]);

        $this->assertSame([], $this->scrapKeys($admin, self::WORD, 'post_content'), '역할을 공유하지 않는 작성자');

        $this->author->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();
        $admin = User::findOrFail($admin->id);

        $this->assertSame(['open'], $this->scrapKeys($admin, self::WORD, 'post_content'), '역할을 공유하는 작성자');
        $this->assertSame(['open'], $this->reactionKeys($admin, self::WORD, 'target_content', 'post'));
    }

    /**
     * 관리자 반응 목록도 그 관리자가 볼 수 없는 댓글의 발췌를 내지 않는다.
     *
     * @scenario case=admin_reactions_hide_unreadable_excerpt
     *
     * @effects unreadable_comment_excerpt_hidden_in_admin_reactions, permitted_admin_sees_comment_excerpt
     *
     * @return void 반환값 없음
     */
    public function test_admin_reactions_hide_excerpt_of_unreadable_comments(): void
    {
        $expected = [
            ['open'],
            ['on_secret', 'open', 'secret'],
            ['blinded', 'on_secret', 'open', 'secret'],
        ];
        $extra = [[], [$this->boardPermission('admin.posts.read-secret')], [$this->boardPermission('admin.manage')]];

        foreach ($extra as $i => $permissions) {
            $admin = $this->adminWith(['sirsoft-board.reactions.view', ...$permissions]);
            $rows = $this->actingAs($admin)
                ->getJson('/api/modules/sirsoft-board/admin/reactions?target_type=comment')
                ->assertOk()
                ->json('data.data');

            $this->assertCount(4, $rows, '행은 그대로 남는다');
            $visible = array_column(array_filter($rows, fn ($row) => ($row['target_excerpt'] ?? null) !== null), 'target_id');
            $this->assertSame($expected[$i], $this->keysOf($visible, $this->comments));
        }
    }

    /**
     * 본문 검색 범위를 정할 때 게시판마다 게시판을 다시 조회하지 않는다.
     *
     * @scenario case=admin_body_scope_reads_boards_once
     *
     * @effects body_scope_does_not_query_each_board
     *
     * @return void 반환값 없음
     */
    public function test_body_search_scope_does_not_query_each_board(): void
    {
        $permissions = ['sirsoft-board.scraps.view', $this->boardPermission('admin.posts.read'), $this->boardPermission('admin.manage')];
        foreach (['body-scope-a', 'body-scope-b', 'body-scope-c'] as $slug) {
            Board::create($this->getDefaultBoardAttributes($slug));
            $permissions[] = "sirsoft-board.{$slug}.admin.manage";
        }
        $admin = $this->adminWith($permissions);
        // 실제 게시판 관리 권한과 같은 범위 정보 — 이 값이 있어야 게시판 범위 판정이 게시판을 조회한다
        Permission::where('identifier', 'like', '%.admin.manage')->update(['resource_route_key' => 'board', 'owner_key' => 'created_by']);
        PermissionHelper::clearPermissionScopeCache();

        DB::enableQueryLog();
        $this->assertSame(['blinded', 'deleted', 'open', 'secret'], $this->scrapKeys($admin, self::WORD, 'post_content'));
        $perBoard = array_filter(DB::getQueryLog(), fn (array $query) => preg_match('/from `[^`]*boards` where `slug` = /', $query['query']) === 1);
        DB::disableQueryLog();

        $this->assertCount(0, $perBoard);
    }

    // =========================================================================
    // 도우미
    // =========================================================================

    /**
     * 이 게시판의 권한 식별자를 만듭니다.
     *
     * @param  string  $action  권한 액션
     * @return string 권한 식별자
     */
    private function boardPermission(string $action): string
    {
        return "sirsoft-board.{$this->board->slug}.{$action}";
    }

    /**
     * 전용 역할로 지정한 권한만 가진 관리자를 만듭니다.
     *
     * @param  array<int, string>  $identifiers  권한 식별자
     * @param  array<int, string>  $selfScoped  「본인만」 범위로 줄 권한 식별자
     * @return User 관리자
     */
    private function adminWith(array $identifiers, array $selfScoped = []): User
    {
        $role = Role::create(['identifier' => 'body-search-admin-'.uniqid(), 'name' => ['ko' => '부관리자', 'en' => 'Sub Admin'], 'is_active' => true]);
        foreach ($identifiers as $identifier) {
            $scoped = in_array($identifier, $selfScoped, true);
            $permission = Permission::firstOrCreate(
                ['identifier' => $identifier],
                ['name' => ['ko' => $identifier, 'en' => $identifier], 'type' => 'admin', 'resource_route_key' => $scoped ? 'post' : null, 'owner_key' => $scoped ? 'user_id' : null]
            );
            if ($scoped) {
                $permission->update(['resource_route_key' => 'post', 'owner_key' => 'user_id']);
            }
            $role->permissions()->attach($permission->id, ['scope_type' => $scoped ? ScopeType::Self->value : null, 'granted_at' => now()]);
        }

        $admin = User::factory()->create(['status' => 'active']);
        $admin->roles()->attach($role->id);
        $this->resetPermissionMiddlewareCache();

        return $admin;
    }

    /**
     * 관리자 스크랩 목록을 검색해 걸린 글의 이름표를 정렬해 돌려줍니다.
     *
     * @param  User  $admin  검색하는 관리자
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상
     * @return array<int, string> 글 이름표
     */
    private function scrapKeys(User $admin, string $keyword, string $field): array
    {
        $rows = $this->actingAs($admin)
            ->getJson('/api/modules/sirsoft-board/admin/scraps?'.http_build_query(['filters' => [['field' => $field, 'value' => $keyword]]]))
            ->assertOk()
            ->json('data.data') ?? [];

        return $this->keysOf(array_column($rows, 'post_id'), $this->posts);
    }

    /**
     * 관리자 반응 목록을 검색해 걸린 대상의 이름표를 정렬해 돌려줍니다.
     *
     * @param  User  $admin  검색하는 관리자
     * @param  string  $keyword  검색어
     * @param  string  $field  검색 대상
     * @param  string  $targetType  대상 유형 (post 또는 comment)
     * @return array<int, string> 대상 이름표
     */
    private function reactionKeys(User $admin, string $keyword, string $field, string $targetType): array
    {
        $rows = $this->actingAs($admin)
            ->getJson('/api/modules/sirsoft-board/admin/reactions?'.http_build_query(['target_type' => $targetType, 'filters' => [['field' => $field, 'value' => $keyword]]]))
            ->assertOk()
            ->json('data.data') ?? [];

        return $this->keysOf(array_column($rows, 'target_id'), $targetType === 'post' ? $this->posts : $this->comments);
    }

    /**
     * 대상 ID 를 이름표로 바꿔 정렬합니다.
     *
     * @param  array<int, int|string>  $ids  대상 ID
     * @param  array<string, int>  $map  이름표별 ID
     * @return array<int, string> 이름표
     */
    private function keysOf(array $ids, array $map): array
    {
        $names = array_flip($map);
        $keys = array_map(fn ($id) => (string) ($names[(int) $id] ?? "미상 {$id}"), $ids);
        sort($keys);

        return $keys;
    }

    /**
     * 회원의 스크랩 행을 직접 만듭니다.
     *
     * @param  int  $postId  글 ID
     * @return void 반환값 없음
     */
    private function seedScrap(int $postId): void
    {
        DB::table('board_post_scraps')->insert([
            'user_id' => $this->member->id,
            'post_id' => $postId,
            'board_id' => $this->board->id,
            'created_at' => now(),
        ]);
    }

    /**
     * 회원의 반응 행을 직접 만듭니다.
     *
     * @param  string  $type  대상 유형
     * @param  int  $id  대상 ID
     * @return void 반환값 없음
     */
    private function seedReaction(string $type, int $id): void
    {
        DB::table('board_reactions')->insert([
            'user_id' => $this->member->id,
            'target_type' => $type,
            'target_id' => $id,
            'reaction_type_id' => ReactionType::query()->where('code', 'like')->value('id'),
            'board_id' => $this->board->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
