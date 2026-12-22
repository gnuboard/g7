<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';
require_once __DIR__.'/../../Concerns/BuildsPostFields.php';

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Tests\BoardTestCase;
use Modules\Sirsoft\Board\Tests\Concerns\BuildsPostFields;

/**
 * 목록만 받은 사람의 목록 행 필드
 *
 * 목록 보기(`posts.list`)만 있고 글 읽기(`posts.read`)가 없으면 목록 행의 본문 계열 값 — `content_preview`·`thumbnail`·
 * `extra_fields` — 이 빈 값이다. 제목·첨부 표시(`attachment_count`·`has_attachment`)는 목록 판정이라 그대로 남고,
 * 비밀글 행은 목록만이어도 전(목록+읽기)과 같은 모양이다(비밀글 처리는 원래 본문 계열을 비운다).
 *
 * 같은 글을 목록+읽기 상태와 견주어, 빈 값이 「값이 원래 없어서」가 아니라 「목록만이라서」임을 함께 잰다.
 *
 * @scenario board-list-read-split
 */
class ListOnlyRowFieldsTest extends BoardTestCase
{
    use BuildsPostFields;

    /** 분리 자체를 시험한다 — 도우미가 posts.list 를 덧붙이지 않게 한다 */
    protected static bool $mirrorListWithRead = false;

    private User $member;

    private int $postId;

    private int $secretId;

    /**
     * 미리보기·썸네일·추가 항목 값·첨부가 모두 있는 공개 글 하나와, 다른 회원의 비밀글 하나를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetPostFields();
        $this->defineEventFields();

        $this->member = $this->createUser();
        $author = $this->createUser();

        $this->postId = $this->postWithFields(['event_date' => '2026-12-25', 'region' => 'seoul'], [
            'title' => '행 필드 제목',
            'content' => '행 필드 본문 미리보기 문장',
            'user_id' => $author->id,
            'content_thumbnail_url' => 'https://example.test/row-thumb.jpg',
            'attachments_count' => 1,
        ]);
        $this->secretId = $this->postWithFields(['region' => 'busan'], [
            'title' => '행 필드 비밀글',
            'content' => '비밀글 본문 문장',
            'user_id' => $author->id,
            'is_secret' => true,
            'content_thumbnail_url' => 'https://example.test/secret-thumb.jpg',
            'attachments_count' => 1,
        ]);

        // 목록의 첨부 표시는 글 행의 집계 컬럼(attachments_count)을 읽는다 — 실제 첨부 행도 함께 둔다
        foreach ([$this->postId => 'rowHash001', $this->secretId => 'rowHash002'] as $postId => $hash) {
            DB::table('board_attachments')->insert([
                'board_id' => $this->board->id,
                'post_id' => $postId,
                'hash' => $hash,
                'original_filename' => 'a.txt',
                'stored_filename' => 'a.txt',
                'disk' => 'modules',
                'path' => $this->board->slug.'/a.txt',
                'mime_type' => 'text/plain',
                'size' => 3,
                'collection' => 'attachments',
                'order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * user 역할의 이 게시판 권한을 주어진 키로 바꿉니다.
     *
     * @param  array<int, string>  $keys  권한 키
     * @return void 반환값 없음
     */
    private function setUserPermissions(array $keys): void
    {
        $role = Role::where('identifier', 'user')->first();
        $ids = $role->permissions()->where('identifier', 'like', "sirsoft-board.{$this->board->slug}.%")->pluck('permissions.id');
        $role->permissions()->detach($ids);
        foreach ($keys as $key) {
            $perm = Permission::firstOrCreate(
                ['identifier' => "sirsoft-board.{$this->board->slug}.{$key}"],
                ['name' => ['ko' => $key, 'en' => $key], 'type' => 'user']
            );
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->resetPermissionMiddlewareCache();
        // 한 시험 안에서 권한을 바꿔 다시 부르므로 회원의 권한 메모도 비운다
        $this->member->flushPermissionCaches();
        $this->member->unsetRelation('roles');
    }

    /**
     * 회원으로 목록을 받아 행을 글 ID 로 묶어 돌려줍니다.
     *
     * @return array<int, array<string, mixed>> 글 ID => 행
     */
    private function memberRows(): array
    {
        $this->app['auth']->forgetGuards();
        $this->forgetPostFieldMemo();
        $response = $this->actingAs($this->member, 'sanctum')->getJson($this->postsUrl());
        $response->assertOk();

        return collect($response->json('data.data'))->keyBy('id')->all();
    }

    /**
     * 회원 목록만: 공개 글 행의 미리보기·썸네일·추가 항목 값이 빈 값이고, 제목·첨부 표시는 남는다.
     * 목록+읽기로 바꾸면 같은 글의 세 값이 채워진다(대조군).
     *
     * @scenario actor=member, list=granted, read=denied, access=denied
     *
     * @effects list_only_hides_body_fields, list_only_keeps_attachment_and_secret_shape
     *
     * @return void 반환값 없음
     */
    public function test_member_list_only_row_has_empty_body_fields_but_keeps_attachment_marks(): void
    {
        $this->setUserPermissions(['posts.list']);
        $row = $this->memberRows()[$this->postId];

        $this->assertSame('행 필드 제목', $row['title']);
        $this->assertSame('', $row['content_preview']);
        $this->assertNull($row['thumbnail']);
        $this->assertSame([], $row['extra_fields']);
        $this->assertSame(1, $row['attachment_count']);
        $this->assertTrue($row['has_attachment']);

        $this->setUserPermissions(['posts.list', 'posts.read']);
        $full = $this->memberRows()[$this->postId];

        $this->assertStringContainsString('미리보기 문장', $full['content_preview']);
        $this->assertSame('https://example.test/row-thumb.jpg', $full['thumbnail']);
        $this->assertSame(['event_date', 'region'], array_column($full['extra_fields'], 'key'));
        $this->assertSame(1, $full['attachment_count']);
        $this->assertTrue($full['has_attachment']);
    }

    /**
     * 비회원 목록만: 같은 세 값이 빈 값이고 첨부 표시는 남는다.
     *
     * @scenario actor=guest, list=granted, read=denied, access=allowed
     *
     * @effects list_only_hides_body_fields, list_only_keeps_attachment_and_secret_shape
     *
     * @return void 반환값 없음
     */
    public function test_guest_list_only_row_has_empty_body_fields(): void
    {
        $this->setGuestPermissions(['posts.list']);
        $this->forgetPostFieldMemo();

        $response = $this->getJson($this->postsUrl());
        $response->assertOk();
        $row = collect($response->json('data.data'))->firstWhere('id', $this->postId);

        $this->assertSame('', $row['content_preview']);
        $this->assertNull($row['thumbnail']);
        $this->assertSame([], $row['extra_fields']);
        $this->assertSame(1, $row['attachment_count']);
        $this->assertTrue($row['has_attachment']);
    }

    /**
     * 남의 비밀글 행: 목록만일 때와 목록+읽기일 때 행 모양이 같다 — 비밀글 처리(본문 계열 빈 값, `is_secret`, 제목, 첨부 표시)는
     * 목록/읽기 분리로 바뀌지 않는다.
     *
     * @scenario actor=member, list=granted, read=denied, access=allowed
     *
     * @effects list_only_keeps_attachment_and_secret_shape
     *
     * @return void 반환값 없음
     */
    public function test_secret_row_shape_is_unchanged_by_list_only(): void
    {
        $this->setUserPermissions(['posts.list', 'posts.read']);
        $withRead = $this->memberRows()[$this->secretId];

        $this->setUserPermissions(['posts.list']);
        $listOnly = $this->memberRows()[$this->secretId];

        $this->assertSame($withRead, $listOnly);
        $this->assertTrue($listOnly['is_secret']);
        $this->assertSame('', $listOnly['content_preview']);
        $this->assertNull($listOnly['thumbnail']);
        $this->assertSame([], $listOnly['extra_fields']);
        $this->assertSame(1, $listOnly['attachment_count']);
    }
}
