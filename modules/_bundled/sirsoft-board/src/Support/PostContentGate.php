<?php

namespace Modules\Sirsoft\Board\Support;

use App\Enums\PermissionType;
use App\Helpers\PermissionHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Board\Enums\PostStatus;
use Modules\Sirsoft\Board\Models\Comment;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Traits\ChecksBoardPermission;

/**
 * 게시글 본문을 이 요청에 보여도 되는지 판정합니다 (삭제·블라인드·비밀 3단 게이트).
 *
 * 글 상세 본문(PostResource 의 content)·첨부 목록·링크 목록 직렬화, 링크 클릭 집계 API, 사용자 상세 조회수가
 * 모두 이 판정 하나를 쓴다. 같은 규칙을 경로마다 복사하면 한쪽만 고쳐져 어긋난다(KVE-2026-1914 규율).
 *
 * - 삭제된 글: 게시판 관리자만 (Admin 화면: admin.manage / 사용자 화면: manager 또는 admin.manage). 작성자 본인은 아니다.
 * - 블라인드 글: 회원 작성자 본인 또는 게시판 관리자 (비밀번호·posts.read-secret 은 인정하지 않는다 — 운영 제재)
 * - 비밀글: SecretContentGate::canView() (작성자·비밀번호 확인·비밀글 열람 권한·게시판 관리자·스레드 경로)
 */
class PostContentGate
{
    use ChecksBoardPermission;

    /**
     * 이 요청이 글 본문(과 본문에 딸린 첨부·링크)을 받을 수 있는지 판정합니다.
     *
     * @param  Post  $post  대상 게시글
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그 (없으면 관리 권한 판정을 할 수 없어 관리자 예외가 닫힌다)
     * @return bool 본문 열람 가능 여부
     */
    public function canReadBody(Post $post, Request $request, ?string $slug): bool
    {
        if ($post->deleted_at && ! $this->canViewDeleted($request, $slug)) {
            return false;
        }

        if ($post->status === PostStatus::Blinded && ! $this->canViewBlinded($post->user_id, $request, $slug)) {
            return false;
        }

        if ($post->is_secret && ! $this->canViewSecret($post, $request)) {
            return false;
        }

        return true;
    }

    /**
     * 목록 검색에서 이 게시판의 **모든** 비밀글 본문으로 걸려도 되는 사람인지 판정합니다.
     *
     * 사용자 화면: 게시판 관리 권한(manager·admin.manage) 보유자, 또는 비밀글 열람 권한(posts.read-secret)을 게시판 전체 범위로
     * 가진 사람만 참. 관리자 화면: 관리자용 권한(admin.manage·admin.posts.read-secret)만 본다 — 관리자 글 상세와 같은 규칙. 「본인만/소유 역할」 범위·비밀번호로 연 비회원 글·스레드 경로 독자는 거짓 — 검색 쿼리에서 글마다 SecretContentGate 를
     * 돌릴 수 없어 좁게 연다(본문 매칭이 덜 될 뿐, 제목 검색과 내 비밀글 본문 검색은 그대로 걸린다).
     *
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $admin  관리자 화면 검색 여부
     * @return bool 모든 비밀글 본문 매칭 허용 여부
     */
    public function canSearchAllSecretBodies(string $slug, bool $admin = false): bool
    {
        if ($admin ? $this->checkBoardPermission($slug, 'admin.manage') : $this->hasBoardManagePermission($slug)) {
            return true;
        }

        $action = $admin ? 'admin.posts.read-secret' : 'posts.read-secret';

        return $this->checkBoardPermission($slug, $action, $admin ? PermissionType::Admin : PermissionType::User)
            && PermissionHelper::getEffectiveScope("sirsoft-board.{$slug}.{$action}") === null;
    }

    /**
     * 목록 검색에서 이 게시판의 **모든** 블라인드 글 본문으로 걸려도 되는 사람인지 판정합니다.
     *
     * 블라인드 글 열람(canViewBlinded)과 같은 권한 — 사용자 화면은 게시판 관리자(manager), 관리자 화면은 admin.manage 만
     * 참이다. 비밀글 열람 권한은 인정하지 않는다(운영 제재). 작성자 본인의 글은 검색 쿼리가 따로 연다.
     *
     * @param  string  $slug  게시판 슬러그
     * @param  bool  $admin  관리자 화면 검색 여부
     * @return bool 모든 블라인드 글 본문 매칭 허용 여부
     */
    public function canSearchAllBlindedBodies(string $slug, bool $admin = false): bool
    {
        return $admin
            ? $this->checkBoardPermission($slug, 'admin.manage')
            : $this->checkBoardPermission($slug, 'manager', PermissionType::User);
    }

    /**
     * 여러 글의 댓글을 섞어 보이는 목록(내 반응·관리자 반응)에서 댓글 본문을 보여도 되는지 판정합니다.
     *
     * 댓글 작성자 본인이거나, 댓글이 달린 글과 댓글을 모두 볼 수 있어야 한다 — 본문 검색 범위
     * (PostBodySearchScope::whereReadableComment)와 같은 기준이다. 글에는 board 관계가 실려 있어야 한다.
     *
     * @param  Comment  $comment  대상 댓글
     * @param  Post|null  $post  댓글이 달린 글
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 댓글 본문 열람 가능 여부
     */
    public function canReadCommentBody(Comment $comment, ?Post $post, Request $request, ?string $slug): bool
    {
        if ($comment->user_id !== null && (int) $comment->user_id === (int) Auth::id()) {
            return true;
        }

        if ($post === null || ! $this->canReadBody($post, $request, $slug)) {
            return false;
        }

        if ($comment->deleted_at && ! $this->canViewDeleted($request, $slug)) {
            return false;
        }

        if ($comment->status === PostStatus::Blinded && ! $this->canViewBlinded(null, $request, $slug)) {
            return false;
        }

        return ! $comment->is_secret || app(SecretContentGate::class)->canViewSecretComment($comment, $post, $request);
    }

    /**
     * 비밀글 원문 열람 가능 여부 (SecretContentGate 위임).
     *
     * @param  Post  $post  대상 게시글
     * @param  Request|null  $request  HTTP 요청
     * @return bool 열람 가능 여부
     */
    public function canViewSecret(Post $post, ?Request $request = null): bool
    {
        return app(SecretContentGate::class)->canView($post, $request);
    }

    /**
     * 블라인드 글 원문 열람 가능 여부 — 회원 작성자 본인 또는 게시판 관리자.
     *
     * @param  int|null  $authorId  글 작성자 회원 ID (비회원 글이면 null — 본인 판정 불가)
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 열람 가능 여부
     */
    public function canViewBlinded(?int $authorId, Request $request, ?string $slug): bool
    {
        $user = Auth::user();
        if ($user && $authorId && $authorId === $user->id) {
            return true;
        }

        if (! $slug) {
            return false;
        }

        if ($this->isAdminRequest($request)) {
            return $this->checkBoardPermission($slug, 'admin.manage');
        }

        return $this->checkBoardPermission($slug, 'manager', PermissionType::User);
    }

    /**
     * 블라인드 글 **첨부 서빙**의 열람 가능 여부 — 회원 작성자 본인 또는 게시판 관리 권한자.
     *
     * `canViewBlinded()` 과 규칙이 한 군데 다르다 — 사용자 화면 요청에서도 `admin.manage` 를 인정한다
     * (`hasBoardManagePermission()` = `admin.manage` OR `manager`). 첨부 다운로드는 화면 요청 종류와
     * 무관한 서빙 라우트로 들어오고, 종전 `AttachmentService` 의 사설 판정이 이 모양이었다. 좁히면
     * `admin.manage` 만 가진 권한자가 받던 파일이 막히므로 규칙을 그대로 옮겼다(전수조사 ④ —
     * 판정의 집을 한 곳으로 모으되 규칙은 바꾸지 않는다).
     *
     * @param  int|null  $authorId  글 작성자 회원 ID (비회원 글이면 null — 본인 판정 불가)
     * @param  string  $slug  게시판 슬러그
     * @return bool 열람 가능 여부
     */
    public function canViewBlindedAttachment(?int $authorId, string $slug): bool
    {
        $userId = Auth::id();

        if ($userId !== null && $authorId !== null && (int) $authorId === (int) $userId) {
            return true;
        }

        // 게시판 관리 권한은 게시판 스코프까지 본다 — 보유만 보면 「본인이 만든 게시판만」 위임 관리자가
        // 남의 게시판 블라인드 글 첨부를 받는다.
        return $this->hasBoardManagePermission($slug);
    }

    /**
     * 삭제된 글 원문 열람 가능 여부 — 게시판 관리자만.
     *
     * @param  Request  $request  HTTP 요청
     * @param  string|null  $slug  게시판 슬러그
     * @return bool 열람 가능 여부
     */
    public function canViewDeleted(Request $request, ?string $slug): bool
    {
        if (! $slug) {
            return false;
        }

        if ($this->isAdminRequest($request)) {
            return $this->checkBoardPermission($slug, 'admin.manage');
        }

        return $this->checkBoardPermission($slug, 'manager', PermissionType::User)
            || $this->checkBoardPermission($slug, 'admin.manage');
    }
}
