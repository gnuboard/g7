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
     * @param  array{full: array<int, int>, self: array<int, int>, role: array<int, int>, role_ids: array<int, int>}|null  $readScope  글을 읽을 수 있는 게시판 명세 (BoardReadScope::resolve(), null = 호출 경로가 이미 읽기 권한을 봤다)
     * @param  bool  $bodyDenied  글 읽기 권한이 없는 열람자인지 (게시판 안 검색 — 목록 보기만 있으면 제목·작성자로만 찾는다, 1.3.4 S9)
     * @param  array{full: array<int, int>, self: array<int, int>, role: array<int, int>, role_ids: array<int, int>}|null  $commentScope  댓글을 볼 수 있는 게시판 명세 (BoardReadScope::resolve(…, 'comments.read'), null = 보지 않는다)
     */
    public function __construct(
        public readonly ?int $viewerId,
        private readonly bool|array $secretBoards = [],
        private readonly bool|array $blindedBoards = [],
        private readonly ?array $readScope = null,
        public readonly bool $bodyDenied = false,
        private readonly ?array $commentScope = null,
    ) {}

    /**
     * 좁힐 것이 없는지 확인합니다.
     *
     * @return bool 모든 글의 본문이 걸려도 되면 true
     */
    public function isUnrestricted(): bool
    {
        if ($this->bodyDenied) {
            return false;
        }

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
     * 읽을 수 있는 게시판(읽기 범위 포함)의 열린 글만 남깁니다 (내 글은 따로 다룬다).
     *
     * 목록 범위보다 읽기 범위가 좁은 역할(목록 전체·읽기 본인만)이 남의 글을 본문으로 맞혀 보지 못하게,
     * 제목+내용 검색의 「본문까지 걸리는 글」 갈래가 이 조건을 쓴다(1.3.4 S9).
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $prefix  컬럼 접두 (`테이블명.` — 조인·하위 쿼리용)
     * @return void 반환값 없음
     */
    public function whereOpenReadable(Builder $query, string $prefix = ''): void
    {
        $this->whereOpen($query, $prefix);
        $this->whereBoardReadable($query, $prefix);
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

        // 글 읽기 권한이 없는 열람자(목록 보기만) — 본문 계열 값으로는 어떤 글도 찾거나 줄 세우지 못한다(S9)
        if ($this->bodyDenied) {
            $query->whereRaw('1 = 0');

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
            $this->whereReadGranted($post, "{$postsTable}.");
            $this->whereCommentGranted($post, "{$commentsTable}.");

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
     * 내용을 볼 수 없는 비밀글만 남깁니다 (신고 사본처럼 글 밖에 남은 본문을 검색에서 뺄 때 쓴다).
     *
     * 글 작성자와 비밀글 열람 권한자가 볼 수 있는 글은 남기지 않는다. 답변 경로로 열리는 비밀글은 검색 조건으로 옮기지
     * 않아 함께 남는다(본문 매칭이 덜 될 뿐이다).
     *
     * @param  Builder  $query  글 테이블이 보이는 쿼리
     * @param  string  $postsTable  글 테이블
     * @return void 반환값 없음
     */
    public function whereHiddenSecretPost(Builder $query, string $postsTable): void
    {
        $query->where("{$postsTable}.is_secret", true);

        if ($this->secretBoards === true) {
            $query->whereIn("{$postsTable}.id", []);
        } elseif ($this->secretBoards !== []) {
            $query->whereNotIn("{$postsTable}.board_id", $this->secretBoards);
        }

        if ($this->viewerId !== null) {
            $query->where(fn ($q) => $q->whereNull("{$postsTable}.user_id")->orWhere("{$postsTable}.user_id", '!=', $this->viewerId));
        }
    }

    /**
     * 글 읽기 권한(범위 포함)으로 읽을 수 있는 게시판의 글과 내 글만 남깁니다 — 글의 공개 상태는 보지 않습니다.
     *
     * 신고 사본처럼 글 밖에 남은 본문을 찾을 때 쓴다. 사본은 신고 당시 본 내용이라 비밀·블라인드 판정은 따로 하고,
     * 「지금 그 게시판의 글을 읽을 수 있는가」만 여기서 본다(1.3.4 B-3 마이페이지 「본문 검색=읽기」).
     *
     * @param  Builder  $query  글 쿼리
     * @param  string  $prefix  컬럼 접두 (`테이블명.` — 하위 쿼리용)
     * @return void 반환값 없음
     */
    public function whereInReadableBoard(Builder $query, string $prefix = ''): void
    {
        if ($this->readScope === null) {
            return;
        }

        $query->where(function ($q) use ($prefix) {
            $q->where(fn ($board) => $this->whereBoardReadable($board, $prefix));

            if ($this->viewerId !== null) {
                $q->orWhere($prefix.'user_id', $this->viewerId);
            }
        });
    }

    /**
     * 글 읽기 권한이 있는 게시판의 글만 남깁니다 — 범위(전체·본인만·소유역할)는 보지 않습니다.
     *
     * 「내 글」 예외는 내가 쓴 본문을 찾게 하려는 것이라, 내 글에 달린 **남의 댓글**까지 열면 읽기 권한이 없는 게시판의 댓글을
     * 낱말로 맞혀 볼 수 있다. 댓글 본문 검색은 이 조건을 함께 건다(1.3.4 B-3 「본문 검색=읽기」 — 발췌의 canOpen 과 같은 기준).
     *
     * @param  Builder  $query  글 쿼리
     * @param  string  $prefix  컬럼 접두 (`테이블명.` — 하위 쿼리용)
     * @return void 반환값 없음
     */
    public function whereReadGranted(Builder $query, string $prefix = ''): void
    {
        if ($this->readScope === null) {
            return;
        }

        $query->whereIn($prefix.'board_id', [...$this->readScope['full'], ...$this->readScope['self'], ...$this->readScope['role']]);
    }

    /**
     * 댓글 조회 권한과 그 범위(본인 댓글만·소유역할) 안의 댓글만 남깁니다.
     *
     * 글 상세의 댓글 목록에서 볼 수 없는 댓글의 본문을 검색어로 맞혀 보지 못하게 한다.
     *
     * @param  Builder  $query  댓글 테이블이 보이는 쿼리
     * @param  string  $prefix  댓글 컬럼 접두
     * @return void 반환값 없음
     */
    public function whereCommentGranted(Builder $query, string $prefix): void
    {
        $scope = $this->commentScope;
        if ($scope === null) {
            return;
        }

        $query->where(function ($q) use ($prefix, $scope) {
            $q->whereIn($prefix.'board_id', $scope['full']);

            if ($scope['self'] !== [] && $this->viewerId !== null) {
                $q->orWhere(fn ($own) => $own->whereIn($prefix.'board_id', $scope['self'])->where($prefix.'user_id', $this->viewerId));
            }

            if ($scope['role'] !== [] && $scope['role_ids'] !== []) {
                $q->orWhere(fn ($peer) => $peer->whereIn($prefix.'board_id', $scope['role'])
                    ->whereIn($prefix.'user_id', fn ($sub) => $sub->select('user_id')->from('user_roles')->whereIn('role_id', $scope['role_ids'])));
            }
        });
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
                // 비회원 글(user_id 없음)은 「범위 밖」으로 확정한다 — 비워 두면 조건이 NULL 이 되어 이 조건을 뒤집어 쓰는
                // 제목 검색 갈래에서도 빠진다
                $q->orWhere(fn ($peer) => $peer->whereIn($prefix.'board_id', $this->readScope['role'])
                    ->whereNotNull($prefix.'user_id')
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
