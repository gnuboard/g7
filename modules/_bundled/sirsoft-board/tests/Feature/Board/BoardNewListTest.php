<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Board;

// ModuleTestCase를 수동으로 require (autoload 전에 로드 필요)
require_once __DIR__.'/../../ModuleTestCase.php';

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Sirsoft\Board\Enums\NewSecretVisibility;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\BoardNew;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Repositories\Contracts\BoardNewRepositoryInterface;
use Modules\Sirsoft\Board\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 새글 모음 목록 API 검증
 *
 * 「전체 게시판의 새 글·댓글을 한 화면에서 쪽 나눠 본다」가 요구이고, 수용 기준은 「권한 없는
 * 게시판·비밀글이 새글 모음 어디에도 노출되지 않는다」다. 그래서 이 시험의 중심은 **보이지 않아야
 * 하는 것이 안 보이는가**이고, 권한 축마다 **보여야 하는 것은 보이는가**를 대조군으로 함께 잰다
 * (거부만 재면 목록이 통째로 비어도 초록이 된다).
 *
 * 권한은 쿼리에 밀어넣으므로 총 건수와 페이지 경계가 열람자에 따라 달라진다 — 「캐시 뒤 필터」로는
 * 쪽 나눔을 만들 수 없다는 설계 판단을 건수로 확인한다.
 */
class BoardNewListTest extends ModuleTestCase
{
    /**
     * 목록 주소
     */
    private const ENDPOINT = '/api/modules/sirsoft-board/boards/new';

    /**
     * 비회원도 읽을 수 있는 게시판
     */
    private Board $publicBoard;

    /**
     * 비회원이 읽을 수 없는 게시판 (권한 축 대조군)
     */
    private Board $memberOnlyBoard;

    /**
     * 비밀글을 목록에서 빼는 게시판
     */
    private Board $secretHiddenBoard;

    /**
     * 글 작성자
     */
    private User $author;

    /**
     * 시험 환경 — 게시판 3개와 권한, 작성자.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->publicBoard = $this->makeBoard('bn-pub-', ['guest', 'user']);
        $this->memberOnlyBoard = $this->makeBoard('bn-mem-', ['user']);
        $this->secretHiddenBoard = $this->makeBoard('bn-hid-', ['guest', 'user'], [
            'new_secret_visibility' => NewSecretVisibility::Hidden->value,
        ]);

        $this->author = $this->createUser();

        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 게시판을 만들고 읽기 권한을 역할에 붙입니다.
     *
     * @param  string  $prefix  슬러그 앞글자
     * @param  array<int, string>  $readRoles  `posts.read` 를 줄 역할
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Board 생성된 게시판
     */
    private function makeBoard(string $prefix, array $readRoles, array $attributes = []): Board
    {
        $board = Board::factory()->create(array_merge([
            'is_active' => true,
            'use_comment' => true,
            'secret_mode' => 'enabled',
            'slug' => $prefix.uniqid(),
        ], $attributes));

        $permission = Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$board->slug}.posts.read"],
            ['name' => ['ko' => '글 조회', 'en' => 'Read posts'], 'type' => 'user']
        );
        Permission::firstOrCreate(
            ['identifier' => "sirsoft-board.{$board->slug}.comments.read"],
            ['name' => ['ko' => '댓글 조회', 'en' => 'Read comments'], 'type' => 'user']
        );

        // `admin` 역할에는 언제나 읽기 권한을 준다 — 실제 게시판은 생성 서비스가 기본 ACL 로
        // admin 을 붙이므로, 모델로 바로 만든 시험 게시판에서도 같은 전제를 세운다. 그러지 않으면
        // 관리 권한만 가진 열람자가 「읽을 수 있는 게시판 0개」가 되어 측정하려는 축이 사라진다.
        foreach (array_unique([...$readRoles, 'admin']) as $identifier) {
            Role::where('identifier', $identifier)->firstOrFail()
                ->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $board;
    }

    /**
     * 글을 만들고 집계 행까지 넣습니다 (적재 리스너와 같은 결과).
     *
     * @param  Board  $board  게시판
     * @param  string  $title  제목
     * @param  array<string, mixed>  $attributes  추가 속성
     * @param  bool  $deleted  만든 뒤 소프트 삭제할지
     * @return Post 생성된 글
     */
    private function makePost(Board $board, string $title, array $attributes = [], bool $deleted = false): Post
    {
        $post = Post::create(array_merge([
            'board_id' => $board->id,
            'title' => $title,
            'content' => '본문 '.$title,
            'content_mode' => 'text',
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        $this->record(Post::class, $post->id, $board->id, $post->user_id, $post->created_at);

        if ($deleted) {
            $post->delete();
        }

        return $post;
    }

    /**
     * 댓글을 만들고 집계 행까지 넣습니다.
     *
     * @param  Board  $board  게시판
     * @param  Post  $post  부모 글
     * @param  string  $content  본문
     * @param  array<string, mixed>  $attributes  추가 속성
     * @return Comment 생성된 댓글
     */
    private function makeComment(Board $board, Post $post, string $content, array $attributes = []): Comment
    {
        $comment = Comment::create(array_merge([
            'board_id' => $board->id,
            'post_id' => $post->id,
            'content' => $content,
            'user_id' => $this->author->id,
            'author_name' => '작성자',
            'status' => PostStatus::Published->value,
            'depth' => 0,
        ], $attributes));

        $this->record(Comment::class, $comment->id, $board->id, $comment->user_id, $comment->created_at);

        return $comment;
    }

    /**
     * 집계 행을 넣습니다.
     *
     * @param  class-string  $type  대상 유형
     * @param  int  $id  대상 ID
     * @param  int  $boardId  게시판 ID
     * @param  int|null  $userId  작성자 회원 ID
     * @param  mixed  $createdAt  원본 작성 시각
     * @return void 반환값 없음
     */
    private function record(string $type, int $id, int $boardId, ?int $userId, $createdAt): void
    {
        app(BoardNewRepositoryInterface::class)->record($type, $id, $boardId, $userId, $createdAt);
    }

    /**
     * 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $query  질의
     * @param  User|null  $viewer  열람자 (null 이면 비회원)
     * @return array<string, mixed> 응답 data
     */
    private function fetch(array $query = [], ?User $viewer = null): array
    {
        $request = $viewer !== null ? $this->actingAs($viewer) : $this;
        $response = $request->getJson(self::ENDPOINT.'?'.http_build_query($query));
        $response->assertStatus(200);

        return $response->json('data');
    }

    /**
     * 비회원이 읽을 수 없는 게시판의 글은 목록에 0건이고, 읽을 수 있는 게시판 글은 보인다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_excludes_unreadable_board
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function guest_does_not_see_posts_from_unreadable_boards(): void
    {
        $this->makePost($this->publicBoard, '[공개] 보여야 하는 글');
        $this->makePost($this->memberOnlyBoard, '[회원전용] 보이면 안 되는 글');

        $titles = array_column($this->fetch()['data'], 'title');

        $this->assertContains('[공개] 보여야 하는 글', $titles, '비회원이 읽을 수 있는 게시판 글은 보여야 한다(대조군).');
        $this->assertNotContains('[회원전용] 보이면 안 되는 글', $titles, '비회원이 읽을 수 없는 게시판 글은 0건이어야 한다.');
    }

    /**
     * 총 건수가 열람자의 권한 집합에 따라 달라진다 (권한을 쿼리에 밀어넣은 증거).
     *
     * @scenario viewer=member, content_state=published
     *
     * @effects board_new_pagination_total_follows_permission
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function total_count_follows_the_viewer_permission_set(): void
    {
        $this->makePost($this->publicBoard, '[공개] 글');
        $this->makePost($this->memberOnlyBoard, '[회원전용] 글');

        $guestTotal = $this->fetch()['pagination']['total'];
        $memberTotal = $this->fetch([], $this->createUser())['pagination']['total'];

        $this->assertSame(1, $guestTotal, '비회원에게는 공개 게시판 1건만 세어야 한다.');
        $this->assertSame(2, $memberTotal, '회원에게는 두 게시판 2건이 세어져야 한다 — 총 건수가 권한을 따라간다.');
    }

    /**
     * 비밀글 설정이 「제목 보이기」면 행과 제목은 남고 본문 미리보기만 빈 문자열이다.
     *
     * @scenario viewer=guest, content_state=secret_title
     *
     * @effects board_new_list_masks_secret_preview
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function secret_post_keeps_title_and_masks_preview_when_setting_is_title(): void
    {
        $this->makePost($this->publicBoard, '[비밀] 제목은 보인다', ['is_secret' => true]);

        $rows = $this->fetch()['data'];
        $row = collect($rows)->firstWhere('title', '[비밀] 제목은 보인다');

        $this->assertNotNull($row, '설정이 「제목 보이기」면 비밀글 행이 남아야 한다.');
        $this->assertTrue($row['is_secret'], '비밀글 표식이 실려야 한다(화면이 자물쇠를 그린다).');
        $this->assertSame('', $row['content_preview'], '본문 미리보기는 빈 문자열이어야 한다.');
    }

    /**
     * 비밀글 설정이 「목록에서 제외」면 **작성자 본인에게도** 행이 보이지 않는다.
     *
     * 숨김이 열람자마다 달라지면 같은 주소의 총 건수와 페이지 경계가 사람마다 갈려 쪽나눔 설계가
     * 통째로 흔들린다 — 그래서 열람자와 무관하게 행을 뺀다.
     *
     * @scenario viewer=author, content_state=secret_hidden
     *
     * @effects board_new_list_hidden_setting_removes_row
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function secret_post_row_is_removed_for_everyone_when_setting_is_hidden(): void
    {
        $this->makePost($this->secretHiddenBoard, '[비밀] 숨김 설정 글', ['is_secret' => true]);
        $this->makePost($this->secretHiddenBoard, '[공개] 같은 게시판 글');

        foreach ([null, $this->author] as $viewer) {
            $titles = array_column($this->fetch([], $viewer)['data'], 'title');

            $this->assertNotContains('[비밀] 숨김 설정 글', $titles, '숨김 설정 게시판의 비밀글은 작성자에게도 보이지 않아야 한다.');
            $this->assertContains('[공개] 같은 게시판 글', $titles, '같은 게시판의 공개 글은 그대로 보여야 한다(대조군).');
        }
    }

    /**
     * 블라인드·삭제 글은 행 자체가 빠진다 (집계 행은 남아 있어도).
     *
     * @scenario viewer=guest, content_state=blinded, content_state=deleted
     *
     * @effects board_new_list_excludes_unreadable_board
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function blinded_and_deleted_posts_are_excluded(): void
    {
        $this->makePost($this->publicBoard, '[공개] 남아야 하는 글');
        $blinded = $this->makePost($this->publicBoard, '[블라인드] 빠져야 하는 글', ['status' => PostStatus::Blinded->value]);
        $deleted = $this->makePost($this->publicBoard, '[삭제] 빠져야 하는 글', [], deleted: true);

        $titles = array_column($this->fetch()['data'], 'title');

        $this->assertContains('[공개] 남아야 하는 글', $titles, '공개 글은 남아야 한다(대조군).');
        $this->assertNotContains('[블라인드] 빠져야 하는 글', $titles, '블라인드 글은 목록에서 빠져야 한다.');
        $this->assertNotContains('[삭제] 빠져야 하는 글', $titles, '삭제 글은 목록에서 빠져야 한다.');

        // 집계 행은 **유지**된다 — 복구되면 다시 보여야 하므로 상태로 거르고 행은 지우지 않는다
        $this->assertDatabaseHas('board_new', ['newable_type' => Post::class, 'newable_id' => $blinded->id]);
        $this->assertDatabaseHas('board_new', ['newable_type' => Post::class, 'newable_id' => $deleted->id]);
    }

    /**
     * `view` 필터가 글·댓글을 가른다. `posts` 는 원글과 답글을 모두 싣는다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_view_filter_splits_posts_and_comments
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function view_filter_splits_posts_and_comments(): void
    {
        $root = $this->makePost($this->publicBoard, '[글] 원글');
        $this->makePost($this->publicBoard, '[글] 답글', ['parent_id' => $root->id, 'depth' => 1]);
        $this->makeComment($this->publicBoard, $root, '[댓글] 본문');

        $all = $this->fetch(['view' => 'all'])['data'];
        $posts = $this->fetch(['view' => 'posts'])['data'];
        $comments = $this->fetch(['view' => 'comments'])['data'];

        $this->assertCount(3, $all, '전체는 원글·답글·댓글 3건이다.');
        $this->assertCount(2, $posts, '글 필터는 원글과 답글을 모두 싣는다 — 답변형 게시판에서 답글도 「새 글」이다.');
        $this->assertCount(1, $comments, '댓글 필터는 댓글만 싣는다.');
        $this->assertTrue(collect($comments)->every(fn ($row) => $row['type'] === 'comment'), '댓글 필터 결과는 모두 댓글이어야 한다.');
    }

    /**
     * 게시판 필터와 회원 필터가 걸린다. 회원 필터는 uuid 로 받는다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_board_and_user_filters
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function board_and_user_filters_narrow_the_list(): void
    {
        $other = $this->createUser();
        $this->makePost($this->publicBoard, '[작성자A] 공개 게시판 글');
        $this->makePost($this->secretHiddenBoard, '[작성자A] 다른 게시판 글');
        $this->makePost($this->publicBoard, '[작성자B] 공개 게시판 글', ['user_id' => $other->id]);

        $byBoard = array_column($this->fetch(['board' => $this->publicBoard->slug])['data'], 'title');
        $byUser = array_column($this->fetch(['user' => $other->uuid])['data'], 'title');

        $this->assertContains('[작성자A] 공개 게시판 글', $byBoard);
        $this->assertNotContains('[작성자A] 다른 게시판 글', $byBoard, '게시판 필터는 그 게시판만 남긴다.');
        $this->assertSame(['[작성자B] 공개 게시판 글'], $byUser, '회원 필터는 그 회원의 것만 남긴다.');
    }

    /**
     * 열람할 수 없는 게시판을 필터로 지목하면 빈 목록이다 (존재 여부를 알려 주지 않는다).
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_excludes_unreadable_board
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function filtering_by_an_unreadable_board_returns_an_empty_list(): void
    {
        $this->makePost($this->memberOnlyBoard, '[회원전용] 글');

        $result = $this->fetch(['board' => $this->memberOnlyBoard->slug]);

        $this->assertSame([], $result['data'], '열람할 수 없는 게시판을 지목하면 빈 목록이어야 한다.');
        $this->assertSame(0, $result['pagination']['total'], '총 건수도 0 이어야 한다.');
        $this->assertSame('', $result['query']['board'], '적용되지 않은 게시판 필터는 빈 값으로 되돌려준다.');
    }

    /**
     * 정렬이 전순서다 — 작성 시각이 같아도 행이 겹치거나 빠지지 않는다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_total_ordering_is_stable
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function ordering_is_a_total_order_across_pages(): void
    {
        $sameMoment = now()->subMinute();

        for ($i = 1; $i <= 7; $i++) {
            $post = $this->makePost($this->publicBoard, "[동률] 글 {$i}");
            BoardNew::query()
                ->where('newable_type', Post::class)
                ->where('newable_id', $post->id)
                ->update(['created_at' => $sameMoment]);
        }

        $firstPage = array_column($this->fetch(['per_page' => 3, 'page' => 1])['data'], 'target_id');
        $secondPage = array_column($this->fetch(['per_page' => 3, 'page' => 2])['data'], 'target_id');
        $thirdPage = array_column($this->fetch(['per_page' => 3, 'page' => 3])['data'], 'target_id');

        $collected = array_merge($firstPage, $secondPage, $thirdPage);

        $this->assertCount(7, $collected, '세 페이지를 합치면 7건이어야 한다(중복·누락 0).');
        $this->assertCount(7, array_unique($collected), '같은 행이 두 페이지에 나타나면 안 된다.');
    }

    /**
     * 비회원·일반 회원에게는 삭제 권한이 닫혀 있고, `new.manage` 보유자에게 열린다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_exposes_manage_ability
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function manage_ability_follows_the_module_permission(): void
    {
        $this->makePost($this->publicBoard, '[공개] 글');

        $this->assertFalse($this->fetch()['abilities']['can_manage'], '비회원에게는 삭제가 닫혀야 한다.');
        $this->assertFalse($this->fetch([], $this->createUser())['abilities']['can_manage'], '일반 회원에게도 닫혀야 한다.');

        $manager = $this->createAdminUser(['sirsoft-board.new.manage']);
        $this->assertTrue($this->fetch([], $manager)['abilities']['can_manage'], 'new.manage 보유자에게는 열려야 한다(대조군).');
    }

    /**
     * 목록에서 뺀 글의 댓글은 **함께** 빠진다 — 그 글의 제목이 댓글 행을 통해 되돌아오지 않는다.
     *
     * 댓글 행은 부모 글의 제목을 싣고 링크도 그 글로 간다. 부모를 판정하지 않으면 블라인드·삭제·
     * 숨김 설정 비밀글의 제목이 그 글의 댓글을 통해 목록에 다시 들어오고, 링크는 열 수 없는 글을
     * 가리킨다(2026-12-01 라이브 실측으로 발견한 결함).
     *
     * @scenario viewer=guest, content_state=blinded
     *
     * @effects board_new_list_comment_follows_parent_post_visibility
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function comments_on_hidden_posts_are_excluded_too(): void
    {
        $visible = $this->makePost($this->publicBoard, '[부모] 보이는 글');
        $blinded = $this->makePost($this->publicBoard, '[부모] 블라인드 글', ['status' => PostStatus::Blinded->value]);
        $deleted = $this->makePost($this->publicBoard, '[부모] 삭제 글', [], deleted: true);

        $this->makeComment($this->publicBoard, $visible, '[댓글] 보이는 글의 댓글');
        $this->makeComment($this->publicBoard, $blinded, '[댓글] 블라인드 글의 댓글');
        $this->makeComment($this->publicBoard, $deleted, '[댓글] 삭제 글의 댓글');

        $titles = array_column($this->fetch(['view' => 'comments'])['data'], 'title');

        $this->assertContains('[부모] 보이는 글', $titles, '보이는 글의 댓글 행은 남아야 한다(대조군).');
        $this->assertNotContains('[부모] 블라인드 글', $titles, '블라인드 글의 제목이 댓글 행으로 되돌아오면 안 된다.');
        $this->assertNotContains('[부모] 삭제 글', $titles, '삭제 글의 제목이 댓글 행으로 되돌아오면 안 된다.');
    }

    /**
     * 열람자 × 콘텐츠 상태 전 조합의 노출 여부를 한 번에 고정합니다.
     *
     * 수용 기준이 「권한 없는 게시판·비밀글이 새글 모음 어디에도 노출되지 않는다」이므로, 그 판정이
     * **열람자에 따라 흔들리지 않는다**는 것 자체가 계약이다. 상태별 기대는 열람자와 무관하게 같고
     * (행의 유무는 쿼리가 정하므로), 달라지는 것은 「제목 보이기」 비밀글의 본문 미리보기뿐이다 —
     * 작성자는 자기 비밀글 본문을 보고 남은 보지 못한다.
     *
     * 블라인드·삭제 글이 **작성자에게도** 빠지는 것은 의도다. 새글 모음은 공개 목록이고 행의 유무가
     * 열람자마다 달라지면 총 건수와 페이지 경계가 사람마다 갈린다.
     *
     * @scenario viewer=guest, viewer=member, viewer=author, viewer=admin_manage, content_state=published, content_state=secret_title, content_state=secret_hidden, content_state=blinded, content_state=deleted
     *
     * @effects board_new_list_visibility_matrix_is_viewer_independent
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function visibility_matrix_is_the_same_for_every_viewer(): void
    {
        $published = $this->makePost($this->publicBoard, '[상태] 공개');
        $secretTitle = $this->makePost($this->publicBoard, '[상태] 비밀-제목보이기', ['is_secret' => true]);
        $secretHidden = $this->makePost($this->secretHiddenBoard, '[상태] 비밀-목록제외', ['is_secret' => true]);
        $blinded = $this->makePost($this->publicBoard, '[상태] 블라인드', ['status' => PostStatus::Blinded->value]);
        $deleted = $this->makePost($this->publicBoard, '[상태] 삭제', [], deleted: true);

        $viewers = [
            'guest' => null,
            'member' => $this->createUser(),
            'author' => $this->author,
            'admin_manage' => $this->createAdminUser(['sirsoft-board.new.manage']),
        ];

        foreach ($viewers as $label => $viewer) {
            $rows = collect($this->fetch([], $viewer)['data'])->keyBy('title');

            $this->assertTrue($rows->has($published->title), "[{$label}] 공개 글은 보여야 한다.");
            $this->assertTrue($rows->has($secretTitle->title), "[{$label}] 「제목 보이기」 비밀글은 행이 남아야 한다.");
            $this->assertFalse($rows->has($secretHidden->title), "[{$label}] 「목록에서 제외」 비밀글은 보이면 안 된다.");
            $this->assertFalse($rows->has($blinded->title), "[{$label}] 블라인드 글은 보이면 안 된다.");
            $this->assertFalse($rows->has($deleted->title), "[{$label}] 삭제 글은 보이면 안 된다.");

            // 「제목 보이기」 비밀글의 본문 미리보기 — 작성자만 본다(비밀글 게이트 판정 그대로)
            $preview = $rows->get($secretTitle->title)['content_preview'];

            if ($label === 'author') {
                $this->assertNotSame('', $preview, '작성자는 자기 비밀글 본문 미리보기를 본다.');
            } else {
                $this->assertSame('', $preview, "[{$label}] 비밀글 본문 미리보기는 빈 문자열이어야 한다.");
            }
        }
    }

    /**
     * 해석되지 않는 게시판·회원 필터는 **빈 목록**이다 — 전체 목록으로 되돌아가지 않는다.
     *
     * 열람 집합 밖 게시판과 없는 게시판을 같은 모양으로 응답하는 것이 설계다(존재 여부를 알려 주지
     * 않는다). 그런데 전체 목록으로 폴백하면 「그 게시판만」을 요청한 사람이 전체를 받는다 —
     * 주소를 공유받은 사람이 자기가 무엇을 보고 있는지 알 수 없고, 화면의 필터 표시와 목록 내용이
     * 어긋난다(2026-12-01 라이브 실측으로 발견: `?board=qa950-private` 요청에 총 411건이 돌아왔다).
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_unresolved_filter_returns_empty
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function unresolved_board_or_user_filter_returns_an_empty_list(): void
    {
        $this->makePost($this->publicBoard, '[필터] 보이면 안 되는 글');

        $all = $this->fetch();
        $this->assertGreaterThan(0, $all['pagination']['total'], '대조군 — 필터 없이 열면 목록이 있어야 한다.');

        $unreadableBoard = $this->fetch(['board' => $this->memberOnlyBoard->slug]);

        $this->assertSame(0, $unreadableBoard['pagination']['total'], '열람 집합 밖 게시판을 지정하면 빈 목록이어야 한다.');
        $this->assertSame([], $unreadableBoard['data']);

        $missingBoard = $this->fetch(['board' => 'no-such-board-950']);

        $this->assertSame(0, $missingBoard['pagination']['total'], '없는 게시판도 같은 모양이어야 한다.');
        $this->assertSame([], $missingBoard['data']);

        $missingUser = $this->fetch(['user' => '00000000-0000-4000-8000-000000000000']);

        $this->assertSame(0, $missingUser['pagination']['total'], '없는 회원을 지정하면 빈 목록이어야 한다.');
        $this->assertSame([], $missingUser['data']);
    }

    /**
     * 통합 피드 주소는 RSS 를 켠 게시판이 있을 때만 응답에 실린다.
     *
     * 화면은 이 값 하나로 아이콘을 그릴지 정한다. 켠 게시판이 없으면 통합 피드 자체가 404 라,
     * 값이 남아 있으면 운영자가 죽은 링크를 보게 된다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_feed_url_follows_rss_boards
     *
     * @return void 반환값 없음
     */
    public function test_feed_url_is_present_only_when_a_board_enables_rss(): void
    {
        $board = $this->makeBoard('qa980-feed', ['guest'], ['use_rss' => false]);
        $this->makePost($board, '피드 주소 판정용 글');

        $off = $this->getJson('/api/modules/sirsoft-board/boards/new')->assertOk()->json('data');
        $this->assertNull($off['feed_url'], 'RSS 를 켠 게시판이 없으면 통합 피드 주소가 없어야 한다.');

        $board->forceFill(['use_rss' => true])->save();

        $on = $this->getJson('/api/modules/sirsoft-board/boards/new')->assertOk()->json('data');
        $this->assertIsString($on['feed_url'], 'RSS 를 켠 게시판이 있으면 통합 피드 주소가 실려야 한다.');
        $this->assertStringContainsString('rss', $on['feed_url']);
    }

    /**
     * 작성자 이름이 저장되지 않은 글도 글 목록과 같은 값(null)을 줍니다.
     *
     * 이 목록만 빈 문자열로 바꿔 주면 화면의 「알 수 없음」 대체 문구가 걸리지 않아 작성자 칸이 빈다.
     *
     * @effects board_new_list_author_matches_post_list
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function nameless_guest_author_matches_the_board_post_list(): void
    {
        $board = $this->makeBoard('bn-noname-', ['guest']);
        $this->makePost($board, '이름 없는 글', ['user_id' => null, 'author_name' => null]);

        $rowName = $this->getJson(self::ENDPOINT."?board={$board->slug}")->assertOk()->json('data.data.0.author');
        $postName = $this->getJson("/api/modules/sirsoft-board/boards/{$board->slug}/posts")->assertOk()->json('data.data.0.author');

        $this->assertTrue($rowName['is_guest']);
        $this->assertNull($postName['name']);
        $this->assertNull($rowName['name']);
    }

    /**
     * 작성자 블록이 글 목록과 같은 키를 싣고 이름도 같은 값입니다.
     *
     * 이 목록은 여러 게시판을 가로지른다. 작성자 이름을 회원 관계에서 바로 읽으면 게시판이
     * 정한 표시 이름(닉네임·아이디·가린 이름)이 이 화면에서만 풀려 더 넓게 샌다. 아바타와 이름
     * 메뉴를 그리는 화면 컴포넌트가 `avatar`·`status`·`profile_public` 을 읽으므로 그 세 키도
     * 함께 잠근다 — 하나라도 빠지면 이 화면에서만 아바타가 사라지거나 프로필을 닫은 회원의
     * 메뉴가 열린다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_author_matches_post_list
     *
     * @return void 반환값 없음
     */
    public function test_author_block_matches_the_board_post_list(): void
    {
        // 게시판이 이름을 가리도록 해 둔다 — 설정을 거치지 않으면 닉네임이 그대로 나온다.
        $board = $this->makeBoard('qa983-author', ['guest'], [
            'display_name_setting' => ['mode' => 'fixed', 'kind' => 'masked_id'],
        ]);
        $this->makePost($board, '작성자 블록 대조용 글');

        $newAuthor = $this->getJson('/api/modules/sirsoft-board/boards/new?board='.$board->slug)
            ->assertOk()
            ->json('data.data.0.author');

        $listAuthor = $this->getJson('/api/modules/sirsoft-board/boards/'.$board->slug.'/posts')
            ->assertOk()
            ->json('data.data.0.author');

        $this->assertSame(
            $listAuthor['name'] ?? null,
            $newAuthor['name'] ?? null,
            '새글 모음의 작성자 이름이 그 게시판 글 목록과 달라서는 안 된다.'
        );

        foreach (['uuid', 'name', 'avatar', 'status', 'profile_public', 'is_guest'] as $key) {
            $this->assertArrayHasKey(
                $key,
                $newAuthor,
                "작성자 블록에 `{$key}` 가 있어야 한다 — 아바타·이름 메뉴가 읽는 키다."
            );
        }

        $this->assertFalse($newAuthor['is_guest'], '회원이 쓴 글은 비회원으로 표시되지 않아야 한다.');
        $this->assertSame($this->author->uuid, $newAuthor['uuid']);
        $this->assertNotSame(
            $this->author->nickname,
            $newAuthor['name'],
            '게시판이 가린 이름이 새글 모음에서 풀려서는 안 된다.'
        );
    }

    /**
     * 공개 글의 본문 미리보기는 작성자가 아닌 열람자에게도 실린다.
     *
     * 블라인드 열람 판정(작성자 본인·게시판 관리자만 참)을 블라인드가 아닌 글에도 걸면 공개 글의
     * 미리보기가 남에게는 항상 빈 문자열이 된다. 비밀글 가림은 그대로다(대조군).
     *
     * @scenario viewer=guest, content_state=published
     * @scenario viewer=member, content_state=published
     *
     * @effects board_new_list_public_post_preview_is_visible
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function public_post_preview_is_visible_to_non_authors(): void
    {
        $this->makePost($this->publicBoard, '[공개] 미리보기 글', ['content' => '공개 글 본문입니다.']);
        $this->makePost($this->publicBoard, '[비밀] 미리보기 글', ['content' => '비밀 본문', 'is_secret' => true]);

        foreach (['비회원' => null, '다른 회원' => $this->createUser()] as $label => $viewer) {
            $rows = collect($this->fetch([], $viewer)['data']);

            $this->assertSame(
                '공개 글 본문입니다.',
                $rows->firstWhere('title', '[공개] 미리보기 글')['content_preview'] ?? null,
                "공개 글의 미리보기는 {$label}에게도 실려야 한다."
            );
            $this->assertSame(
                '',
                $rows->firstWhere('title', '[비밀] 미리보기 글')['content_preview'] ?? null,
                "비밀글 미리보기는 {$label}에게 빈 문자열이어야 한다(대조군)."
            );
        }
    }

    /**
     * 끝을 넘긴 쪽을 요청하면 빈 목록과 **실제** 총 건수·마지막 쪽이 돌아온다.
     *
     * 낡은 공유 주소나 글이 지워져 쪽이 줄어든 뒤의 즐겨찾기로 들어오는 경로다. 요청한 쪽 번호로
     * 총 건수를 지어내면 화면이 0건 게시판에 건수가 있는 것처럼 말한다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_pagination_past_end_reports_real_total
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function page_past_the_end_reports_the_real_total(): void
    {
        foreach (range(1, 3) as $i) {
            $this->makePost($this->publicBoard, "[쪽] 글 {$i}");
        }

        $past = $this->fetch(['board' => $this->publicBoard->slug, 'per_page' => 2, 'page' => 9]);

        $this->assertSame([], $past['data']);
        $this->assertSame(3, $past['pagination']['total'], '끝을 넘긴 쪽에서도 총 건수는 실제 값이어야 한다.');
        $this->assertSame('exact', $past['pagination']['total_relation']);
        $this->assertSame(2, $past['pagination']['last_page'], '마지막 쪽은 실제 건수로 계산해야 한다.');
        $this->assertFalse($past['pagination']['has_more_pages']);

        $empty = $this->fetch(['board' => $this->secretHiddenBoard->slug, 'page' => 4]);

        $this->assertSame(0, $empty['pagination']['total'], '글이 없는 게시판은 어느 쪽을 열어도 0건이다.');
        $this->assertSame(1, $empty['pagination']['last_page']);
    }

    /**
     * 날짜만 보낸 기간 필터는 종료일 당일을 끝까지 포함하고, 날짜는 보는 사람 시간대의 하루다.
     *
     * 화면(빠른 단추·날짜 칸)은 날짜만 보낸다. `<= '2026-10-06'` 으로 비교하면 그날 0시 뒤의 행이 통째로
     * 빠져 「오늘」 을 고르면 항상 빈 목록이 된다. 저장값은 UTC 이므로 한국 시간 새벽 글은 UTC 로는 전날이다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_date_filter_includes_end_day
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function date_only_range_includes_the_whole_end_day_in_viewer_timezone(): void
    {
        config(['app.default_user_timezone' => 'Asia/Seoul']);

        // 서울 2026-10-06 01:00 (= UTC 10-05 16:00) / 서울 10-06 23:30 (= UTC 10-06 14:30) / 서울 10-07 00:30 (= UTC 10-06 15:30)
        foreach (['[기간] 6일 새벽' => '2026-10-05 16:00:00', '[기간] 6일 밤' => '2026-10-06 14:30:00', '[기간] 7일 새벽' => '2026-10-06 15:30:00'] as $title => $utc) {
            $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
            $this->makePost($this->publicBoard, $title);
        }
        $this->travelTo(CarbonImmutable::parse('2026-10-08 00:00:00', 'UTC'));

        $titles = fn (array $query): array => collect($this->fetch($query + ['board' => $this->publicBoard->slug])['data'])
            ->pluck('title')->sort()->values()->all();

        $this->assertSame(
            ['[기간] 6일 밤', '[기간] 6일 새벽'],
            $titles(['from' => '2026-10-06', 'to' => '2026-10-06']),
            '시작·종료가 같은 날이면 그날(보는 사람 시간대) 글이 전부 나와야 한다.'
        );
        $this->assertSame(
            ['[기간] 6일 밤', '[기간] 6일 새벽'],
            $titles(['to' => '2026-10-06']),
            '종료일만 보내도 그날 끝까지 포함한다.'
        );
        $this->assertSame(
            ['[기간] 7일 새벽'],
            $titles(['from' => '2026-10-07']),
            '시작일은 그날 0시(보는 사람 시간대)부터다.'
        );
    }

    /**
     * 관리자 새글 모음도 같은 기간 계약을 쓴다 — 「오늘」 하루를 고르면 오늘 글이 나온다.
     *
     * @scenario viewer=admin_manage, content_state=published
     *
     * @effects board_new_list_date_filter_includes_end_day
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function admin_list_includes_the_end_day_of_a_date_only_range(): void
    {
        config(['app.default_user_timezone' => 'Asia/Seoul']);

        // 서울 2026-10-06 12:00
        $this->travelTo(CarbonImmutable::parse('2026-10-06 03:00:00', 'UTC'));
        $this->makePost($this->publicBoard, '[관리자 기간] 오늘 글');

        $admin = $this->createAdminUser(['sirsoft-board.new.view']);
        $data = $this->actingAs($admin)
            ->getJson('/api/modules/sirsoft-board/admin/new?'.http_build_query([
                'board' => $this->publicBoard->slug,
                'from' => '2026-10-06',
                'to' => '2026-10-06',
            ]))
            ->assertOk()
            ->json('data');

        $this->assertSame(['[관리자 기간] 오늘 글'], array_column($data['data'], 'title'));
        $this->assertSame(1, $data['pagination']['total']);
    }

    /**
     * 회원 필터를 걸면 그 쪽에 행이 없어도 필터 대상 회원의 표시 이름이 응답에 실린다.
     *
     * 화면의 필터 칩은 이 값으로 이름을 그린다. 이름을 그 쪽의 행에서 찾으면 새글이 없는 회원·끝을 넘긴
     * 쪽에서 자리표시가 그대로 보인다. 이름은 목록 행과 같은 표시 이름 규칙을 거친 값이다.
     *
     * @scenario viewer=guest, content_state=published
     *
     * @effects board_new_list_user_filter_carries_display_name
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function user_filter_carries_the_display_name_even_without_rows(): void
    {
        $writer = $this->createUser();
        $this->makePost($this->publicBoard, '[칩] 글', ['user_id' => $writer->id]);

        $withRows = $this->fetch(['user' => $writer->uuid]);
        $rowName = $withRows['data'][0]['author']['name'];

        $this->assertNotSame('', $rowName);
        $this->assertSame($rowName, $withRows['query']['user_name'], '칩의 이름은 목록 행의 표시 이름과 같은 값이어야 한다.');

        $pastEnd = $this->fetch(['user' => $writer->uuid, 'page' => 5]);
        $this->assertSame([], $pastEnd['data']);
        $this->assertSame($rowName, $pastEnd['query']['user_name'], '행이 없는 쪽에서도 이름이 실려야 한다.');

        $noPosts = $this->createUser();
        $none = $this->fetch(['user' => $noPosts->uuid]);
        $this->assertSame([], $none['data']);
        $this->assertIsString($none['query']['user_name']);
        $this->assertNotSame('', $none['query']['user_name'], '새글이 없는 회원도 이름이 실려야 한다.');

        // 필터가 없거나 해석되지 않으면 null — 화면은 이름 없는 문구를 쓴다
        $this->assertNull($this->fetch()['query']['user_name']);
        $this->assertNull($this->fetch(['user' => '00000000-0000-4000-8000-000000000000'])['query']['user_name']);
    }

    /**
     * 쪽나눔에 지금 쪽의 행 범위(`from`·`to`)가 실린다 — 관리자 목록의 「총 N건 중 a–b」 가 이 값을 쓴다.
     *
     * 행이 없으면 둘 다 null 이다(끝을 넘긴 쪽·조건에 맞는 글 없음).
     *
     * @scenario viewer=admin_manage, content_state=published
     *
     * @effects board_new_pagination_carries_row_range
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function pagination_carries_the_row_range_of_the_page(): void
    {
        foreach (range(1, 5) as $i) {
            $this->makePost($this->publicBoard, "[범위] 글 {$i}");
        }

        $admin = $this->createAdminUser(['sirsoft-board.new.view']);
        $page = fn (array $query): array => $this->actingAs($admin)
            ->getJson('/api/modules/sirsoft-board/admin/new?'.http_build_query($query + ['board' => $this->publicBoard->slug, 'per_page' => 2]))
            ->assertOk()
            ->json('data.pagination');

        $this->assertSame([1, 2], [$page([])['from'], $page([])['to']]);
        $this->assertSame([5, 5], [$page(['page' => 3])['from'], $page(['page' => 3])['to']]);
        $this->assertSame([null, null], [$page(['page' => 9])['from'], $page(['page' => 9])['to']], '행이 없는 쪽은 범위가 없다.');

        $unresolved = $this->fetch(['board' => 'no-such-board-950'])['pagination'];
        $this->assertArrayHasKey('from', $unresolved);
        $this->assertNull($unresolved['from']);
        $this->assertNull($unresolved['to']);
    }
}
