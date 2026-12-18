<?php

namespace Modules\Sirsoft\Board\Tests\Concerns;

use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Board\Models\Attachment;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;

/**
 * 글 이동·복사 시험의 게시판·권한·글 묶음 준비
 */
trait BuildsPostRelocation
{
    /** 대상 게시판 */
    protected Board $target;

    /** 원·대상 게시판을 모두 관리하는 관리자 */
    protected User $mover;

    /**
     * 저장소를 가짜로 바꾸고 대상 게시판과 관리자를 만듭니다 (setUp 끝에서 부른다).
     *
     * @param  array<string, mixed>  $targetAttributes  대상 게시판 속성
     * @return void 반환값 없음
     */
    protected function prepareRelocation(array $targetAttributes = []): void
    {
        $this->withHeader('Accept-Language', 'ko');
        Storage::fake('modules');
        DB::table('board_post_relocations')->delete();
        foreach (['board_reactions', 'board_post_scraps', 'board_post_links', 'board_new'] as $table) {
            DB::table($table)->where('board_id', $this->board->id)->delete();
        }
        $this->target = $this->relocationBoard($this->board->slug.'-to', $targetAttributes);
        $this->mover = $this->createAdminUser([
            "sirsoft-board.{$this->board->slug}.admin.manage",
            "sirsoft-board.{$this->board->slug}.admin.posts.read",
            "sirsoft-board.{$this->target->slug}.admin.manage",
            "sirsoft-board.{$this->target->slug}.admin.posts.read",
        ]);
    }

    /**
     * 시험용 게시판을 만들고 딸린 데이터를 비웁니다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return Board 게시판
     */
    protected function relocationBoard(string $slug, array $attributes = []): Board
    {
        $board = Board::updateOrCreate(['slug' => $slug], array_merge($this->getDefaultBoardAttributes($slug), [
            'name' => ['ko' => '대상 '.$slug, 'en' => 'Target '.$slug],
            'is_active' => true, 'secret_mode' => 'enabled', 'use_reply' => true, 'use_comment' => true, 'use_file_upload' => true,
            'use_report' => true, 'use_scrap' => true, 'use_reaction' => true, 'use_link' => true, 'categories' => [],
            'max_file_count' => 10, 'max_file_size' => 10, 'allowed_extensions' => ['txt', 'png'], 'max_reply_depth' => 5,
            'min_title_length' => 1, 'max_title_length' => 200, 'min_content_length' => 1, 'max_content_length' => 10000,
            'show_relocation_history' => false,
        ], $attributes));
        foreach (['boards_reports', 'board_reactions', 'board_post_scraps', 'board_post_links', 'board_new', 'board_attachments', 'board_comments', 'board_posts'] as $table) {
            DB::table($table)->where('board_id', $board->id)->delete();
        }

        return $board->refresh();
    }

    /**
     * 첨부 행과 파일을 만듭니다.
     *
     * @param  int  $postId  게시글 ID
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @param  Board|null  $board  게시판 (없으면 원 게시판)
     * @return Attachment 첨부
     */
    protected function relocationFile(int $postId, array $attributes = [], ?Board $board = null): Attachment
    {
        $board ??= $this->board;
        $media = ($attributes['collection'] ?? '') === Attachment::COLLECTION_CONTENT_MEDIA;
        $name = Str::uuid().($media ? '.png' : '.txt');
        $file = Attachment::create(array_merge([
            'board_id' => $board->id, 'post_id' => $postId, 'original_filename' => $media ? 'body.png' : 'file.txt',
            'stored_filename' => $name, 'disk' => 'modules', 'path' => $board->slug.($media ? '/content-media' : '').'/2026/01/02/'.$name,
            'mime_type' => $media ? 'image/png' : 'text/plain', 'size' => 5, 'collection' => 'attachments', 'order' => 1,
        ], $attributes));
        Storage::disk('modules')->put($this->diskPath($file->path), 'data-'.$file->id);

        return $file;
    }

    /**
     * 저장소 안의 전체 경로를 반환합니다.
     *
     * @param  string  $path  첨부 상대 경로
     * @return string 디스크 경로
     */
    protected function diskPath(string $path): string
    {
        return 'sirsoft-board/attachments/'.$path;
    }

    /**
     * 딸린 데이터가 모두 있는 원글 묶음을 만듭니다.
     *
     * 원글(본문 이미지 1·첨부 1·링크 1) + 답변글 2(하나는 삭제됨) + 댓글 3(대댓글 1·삭제 1), 반응·스크랩·신고·새글 모음.
     *
     * @param  array<string, mixed>  $attributes  원글 속성
     * @return array{root: int, reply: int, deletedReply: int, comment: int, child: int, deletedComment: int, media: Attachment, file: Attachment} 만든 행
     */
    protected function seedBundle(array $attributes = []): array
    {
        $member = $this->createUser();
        $past = now()->subDays(3)->startOfSecond();
        $root = $this->createTestPost(['title' => '원글', 'content_mode' => 'html', 'user_id' => $member->id, 'view_count' => 77,
            'created_at' => $past, 'updated_at' => $past, ...$attributes]);
        $media = $this->relocationFile($root, ['collection' => Attachment::COLLECTION_CONTENT_MEDIA]);
        $url = "/api/modules/sirsoft-board/boards/{$this->board->slug}/content-media/{$media->hash}";
        DB::table('board_posts')->where('id', $root)->update(['content' => '<p>본문<img src="'.$url.'"></p>', 'content_thumbnail_url' => $url]);
        $file = $this->relocationFile($root, ['description' => '파일 설명']);
        DB::table('board_attachments')->where('id', $file->id)->update(['download_count' => 9]);

        $reply = $this->createTestPost(['title' => '답변', 'parent_id' => $root, 'depth' => 1]);
        $deletedReply = $this->createTestPost(['title' => '삭제된 답변', 'parent_id' => $root, 'depth' => 1, 'status' => 'deleted', 'deleted_at' => now()]);
        $comment = $this->createTestComment($root, ['content' => '댓글']);
        $child = $this->createTestComment($root, ['content' => '대댓글', 'parent_id' => $comment, 'depth' => 1]);
        $deletedComment = $this->createTestComment($reply, ['content' => '삭제된 댓글', 'status' => 'deleted', 'deleted_at' => now()]);

        $now = ['created_at' => now(), 'updated_at' => now()];
        $typeId = DB::table('board_reaction_types')->value('id')
            ?? DB::table('board_reaction_types')->insertGetId(['code' => 'like', 'name' => json_encode(['ko' => '좋아요', 'en' => 'Like']), 'is_active' => true] + $now);
        foreach ([['post', $root], ['comment', $comment]] as [$type, $id]) {
            DB::table('board_reactions')->insert(['user_id' => $member->id, 'target_type' => $type, 'target_id' => $id, 'reaction_type_id' => $typeId, 'board_id' => $this->board->id] + $now);
            DB::table('boards_reports')->insert(['board_id' => $this->board->id, 'target_type' => $type, 'target_id' => $id, 'author_id' => $member->id, 'status' => 'pending'] + $now);
        }
        DB::table('board_post_scraps')->insert(['user_id' => $member->id, 'post_id' => $root, 'board_id' => $this->board->id, 'created_at' => now()]);
        DB::table('board_post_links')->insert(['board_id' => $this->board->id, 'post_id' => $root, 'sort_order' => 0, 'url' => 'https://example.com', 'title' => '링크', 'click_count' => 4] + $now);
        foreach ([[Post::class, $root], [Comment::class, $comment]] as [$type, $id]) {
            DB::table('board_new')->insert(['board_id' => $this->board->id, 'newable_type' => $type, 'newable_id' => $id, 'created_at' => now()]);
        }
        DB::table('board_posts')->where('id', $root)->update(['scrap_count' => 1, 'reaction_counts' => json_encode([(string) $typeId => 1]), 'replies_count' => 1, 'comments_count' => 2, 'attachments_count' => 1]);
        DB::table('board_comments')->where('id', $comment)->update(['replies_count' => 1]);
        DB::table('boards')->where('id', $this->board->id)->update(['posts_count' => 1, 'comments_count' => 2]);

        return compact('root', 'reply', 'deletedReply', 'comment', 'child', 'deletedComment', 'media', 'file');
    }

    /**
     * 이동·복사를 요청합니다.
     *
     * @param  string  $action  처리 종류 (move | copy)
     * @param  array<int, int>  $ids  글 ID 목록
     * @param  array<int, array<string, mixed>>|null  $targets  대상 (없으면 대상 게시판 하나)
     * @param  User|null  $user  요청자 (없으면 관리자)
     * @param  bool  $admin  관리자 API 인지 여부
     * @return TestResponse 응답
     */
    protected function relocate(string $action, array $ids, ?array $targets = null, ?User $user = null, bool $admin = true): TestResponse
    {
        return $this->actingAs($user ?? $this->mover)->postJson($this->relocateUrl('relocate', $admin), [
            'action' => $action, 'ids' => $ids, 'targets' => $targets ?? [['board_id' => $this->target->id]],
        ]);
    }

    /**
     * 사전 점검을 요청합니다.
     *
     * @param  string  $action  처리 종류 (move | copy)
     * @param  array<int, int>  $ids  글 ID 목록
     * @param  array<int, int>|null  $boardIds  대상 게시판 ID 목록
     * @param  User|null  $user  요청자 (없으면 관리자)
     * @param  bool  $admin  관리자 API 인지 여부
     * @return TestResponse 응답
     */
    protected function relocatePreflight(string $action, array $ids, ?array $boardIds = null, ?User $user = null, bool $admin = true): TestResponse
    {
        return $this->actingAs($user ?? $this->mover)->postJson($this->relocateUrl('relocate-preflight', $admin), [
            'action' => $action, 'ids' => $ids, 'target_board_ids' => $boardIds ?? [$this->target->id],
        ]);
    }

    /**
     * 이동·복사 API 주소를 만듭니다.
     *
     * @param  string  $path  마지막 경로
     * @param  bool  $admin  관리자 API 인지 여부
     * @return string 주소
     */
    protected function relocateUrl(string $path, bool $admin = true): string
    {
        return '/api/modules/sirsoft-board/'.($admin ? 'admin/board/' : 'boards/').$this->board->slug.'/posts/'.$path;
    }

    /**
     * 훅이 불린 인자를 모읍니다.
     *
     * @param  string  $hook  훅 이름
     * @return \ArrayObject<int, array<int, mixed>> 호출마다 인자 목록
     */
    protected function spyHook(string $hook): \ArrayObject
    {
        $calls = new \ArrayObject;
        HookManager::addAction($hook, function (...$args) use ($calls): void {
            $calls[] = $args;
        }, 99);

        return $calls;
    }
}
