<?php

namespace Modules\Sirsoft\Board\Support;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Modules\Sirsoft\Board\Enums\PostStatus;

/**
 * 검색어가 **본문으로** 걸려도 되는 글·댓글의 범위입니다 (KVE-2026-3719).
 *
 * 응답이 본문을 가려도 「검색 결과에 그 글이 나오는가」만으로 본문을 한 글자씩 맞혀 볼 수 있다. 그래서 글 본문을 찾는
 * 검색(게시판 목록·내 스크랩·내 반응, 관리자의 글·스크랩·반응 목록, 남이 보는 작성글)은 모두 이 조건을 건다.
 * 행의 노출과 제목 검색은 다루지 않는다.
 *
 * - 열린 글: 공개 상태이고 비밀글도 삭제된 글도 아니다. 비밀글 전체 열람·블라인드 열람 권한이 있는 게시판은 그 조건을 뺀다
 *   (삭제된 글은 블라인드와 같은 게시판 관리 권한을 따른다 — 상세 화면의 열람 규칙과 같다).
 * - 내 글: 상태와 무관하게 본문으로 걸린다.
 *
 * 여러 게시판을 가로지르는 목록(내 스크랩·내 반응·관리자 스크랩·반응)은 글 읽기 권한이 없는 게시판의 글이 섞이므로, 읽기 범위를
 * 함께 받아 남의 글은 읽을 수 있는 게시판에서만 본문으로 건다. 한 게시판 목록은 라우트와 저장소가 이미 읽기 권한을 본다.
 *
 * 검색 쿼리에서 글마다 열람 게이트를 돌릴 수 없어 좁게 연다 — 비밀번호나 스레드 경로로만 볼 수 있는 비밀글은 본문으로
 * 걸리지 않는다. 글과 댓글은 `user_id`·`board_id`·`is_secret`·`status`·`deleted_at` 컬럼 이름이 같아 함께 쓴다.
 */
final class PostBodySearchScope
{
    /**
     * @param  int|null  $viewerId  검색하는 회원 ID (비회원 null)
     * @param  bool|array<int, int>  $secretBoards  비밀글 본문까지 걸려도 되는 게시판 (true = 조회하는 게시판 전부)
     * @param  bool|array<int, int>  $blindedBoards  블라인드·삭제된 글의 본문까지 걸려도 되는 게시판 (true = 조회하는 게시판 전부)
     * @param  array{full: array<int, int>, role: array<int, int>, role_ids: array<int, int>}|null  $readScope  글을 읽을 수 있는 게시판 명세 (BoardReadScope::resolve(), null = 호출 경로가 이미 읽기 권한을 봤다)
     */
    public function __construct(
        public readonly ?int $viewerId,
        private readonly bool|array $secretBoards = [],
        private readonly bool|array $blindedBoards = [],
        private readonly ?array $readScope = null,
    ) {}

    /**
     * 좁힐 것이 없는지 확인합니다.
     *
     * @return bool 모든 글의 본문이 걸려도 되면 true
     */
    public function isUnrestricted(): bool
    {
        return $this->secretBoards === true && $this->blindedBoards === true && $this->readScope === null;
    }

    /**
     * 열린 글만 남깁니다 (내 글은 따로 다룬다).
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $prefix  컬럼 접두 (`테이블명.` — 조인·하위 쿼리용)
     * @return void 반환값 없음
     */
    public function whereOpen(Builder $query, string $prefix = ''): void
    {
        $this->whereUnlessBoard($query, $prefix, fn ($q) => $q->where($prefix.'is_secret', false), $this->secretBoards);
        $this->whereVisible($query, $prefix);
    }

    /**
     * 읽을 수 있는 게시판의 열린 글과 내 글만 남깁니다.
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $prefix  컬럼 접두 (`테이블명.` — 조인·하위 쿼리용)
     * @return void 반환값 없음
     */
    public function whereReadable(Builder $query, string $prefix = ''): void
    {
        if ($this->isUnrestricted()) {
            return;
        }

        $query->where(function ($q) use ($prefix) {
            $q->where(function ($open) use ($prefix) {
                $this->whereOpen($open, $prefix);
                $this->whereBoardReadable($open, $prefix);
            });

            if ($this->viewerId !== null) {
                $q->orWhere($prefix.'user_id', $this->viewerId);
            }
        });
    }

    /**
     * 본문을 볼 수 있는 댓글만 남깁니다 — 댓글이 달린 글과 댓글을 모두 볼 수 있어야 한다.
     *
     * 비밀 댓글은 댓글 작성자·글 작성자·비밀글 열람 권한자에게, 블라인드 댓글은 댓글 작성자·게시판 관리자에게만 걸린다.
     * 부모 댓글 작성자와 비밀번호로 연 글의 비밀 댓글은 검색 조건으로 옮기지 않는다(본문 매칭이 덜 될 뿐이다).
     *
     * @param  Builder  $query  댓글 쿼리
     * @param  string  $commentsTable  댓글 테이블
     * @param  string  $postsTable  글 테이블
     * @return void 반환값 없음
     */
    public function whereReadableComment(Builder $query, string $commentsTable, string $postsTable): void
    {
        if ($this->isUnrestricted()) {
            return;
        }

        $query->whereExists(function ($post) use ($commentsTable, $postsTable) {
            $post->selectRaw('1')
                ->from($postsTable)
                ->whereColumn("{$postsTable}.id", "{$commentsTable}.post_id");
            $this->whereReadable($post, "{$postsTable}.");

            $post->where(function ($q) use ($commentsTable, $postsTable) {
                $q->where(fn ($open) => $this->whereOpen($open, "{$commentsTable}."));

                if ($this->viewerId !== null) {
                    $q->orWhere("{$commentsTable}.user_id", $this->viewerId)
                        ->orWhere(function ($onMyPost) use ($commentsTable, $postsTable) {
                            $onMyPost->where("{$postsTable}.user_id", $this->viewerId);
                            $this->whereVisible($onMyPost, "{$commentsTable}.");
                        });
                }
            });
        });
    }

    /**
     * 내용을 볼 수 없는 비밀 댓글만 남깁니다 (신고 사본처럼 댓글 밖에 남은 본문을 검색에서 뺄 때 쓴다).
     *
     * 댓글 작성자·글 작성자·비밀글 열람 권한자가 볼 수 있는 댓글은 남기지 않는다.
     *
     * @param  Builder  $query  댓글 쿼리
     * @param  string  $commentsTable  댓글 테이블
     * @param  string  $postsTable  글 테이블
     * @return void 반환값 없음
     */
    public function whereHiddenSecretComment(Builder $query, string $commentsTable, string $postsTable): void
    {
        $query->where("{$commentsTable}.is_secret", true);

        if ($this->secretBoards === true) {
            $query->whereIn("{$commentsTable}.id", []);
        } elseif ($this->secretBoards !== []) {
            $query->whereNotIn("{$commentsTable}.board_id", $this->secretBoards);
        }

        if ($this->viewerId !== null) {
            $query->where(fn ($q) => $q->whereNull("{$commentsTable}.user_id")->orWhere("{$commentsTable}.user_id", '!=', $this->viewerId))
                ->whereNotExists(fn ($post) => $post->selectRaw('1')
                    ->from($postsTable)
                    ->whereColumn("{$postsTable}.id", "{$commentsTable}.post_id")
                    ->where("{$postsTable}.user_id", $this->viewerId));
        }
    }

    /**
     * 글을 읽을 수 있는 게시판의 글만 남깁니다 (읽기 범위 「본인만」은 내 글 조건이 따로 연다).
     *
     * @param  Builder  $query  글 쿼리
     * @param  string  $prefix  컬럼 접두
     * @return void 반환값 없음
     */
    private function whereBoardReadable(Builder $query, string $prefix): void
    {
        if ($this->readScope === null) {
            return;
        }

        $query->where(function ($q) use ($prefix) {
            $q->whereIn($prefix.'board_id', $this->readScope['full']);

            if ($this->readScope['role'] !== [] && $this->readScope['role_ids'] !== []) {
                // 「소유역할」 범위 — 코어 권한 범위 판정과 같이 역할을 공유하는 회원의 글만
                $q->orWhere(fn ($peer) => $peer->whereIn($prefix.'board_id', $this->readScope['role'])
                    ->whereIn($prefix.'user_id', fn ($sub) => $sub->select('user_id')->from('user_roles')->whereIn('role_id', $this->readScope['role_ids'])));
            }
        });
    }

    /**
     * 블라인드·삭제된 글을 뺍니다 (그 글을 볼 수 있는 게시판은 그대로).
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $prefix  컬럼 접두
     * @return void 반환값 없음
     */
    private function whereVisible(Builder $query, string $prefix): void
    {
        $this->whereUnlessBoard(
            $query,
            $prefix,
            fn ($q) => $q->where($prefix.'status', PostStatus::Published->value)->whereNull($prefix.'deleted_at'),
            $this->blindedBoards
        );
    }

    /**
     * 권한이 있는 게시판을 뺀 나머지에 조건을 겁니다.
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $prefix  컬럼 접두
     * @param  Closure  $condition  거는 조건 (AND 로만 잇는다)
     * @param  bool|array<int, int>  $boards  조건을 걸지 않을 게시판 (true = 전부)
     * @return void 반환값 없음
     */
    private function whereUnlessBoard(Builder $query, string $prefix, Closure $condition, bool|array $boards): void
    {
        if ($boards === true) {
            return;
        }

        $query->where(function ($q) use ($prefix, $condition, $boards) {
            // 조건은 모두 AND 라 뒤의 OR 보다 먼저 묶인다
            $condition($q);

            if (is_array($boards) && $boards !== []) {
                $q->orWhereIn($prefix.'board_id', $boards);
            }
        });
    }
}
