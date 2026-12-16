<?php

namespace Modules\Sirsoft\Board\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Modules\Sirsoft\Board\Enums\PostStatus;

/**
 * 검색어가 **본문으로** 걸려도 되는 글·댓글의 범위입니다 (KVE-2026-3719).
 *
 * 응답이 본문을 가려도 「검색 결과에 그 글이 나오는가」만으로 본문을 한 글자씩 맞혀 볼 수 있다. 그래서 사용자 화면의 본문
 * 검색(게시판 목록·내 스크랩·내 반응)은 모두 이 조건을 건다. 행의 노출과 제목 검색은 다루지 않는다.
 *
 * - 열린 글: 공개 상태이고 비밀글이 아니다. 비밀글 전체 열람·블라인드 열람 권한이 있는 게시판은 그 조건을 뺀다.
 * - 내 글: 상태와 무관하게 본문으로 걸린다.
 *
 * 검색 쿼리에서 글마다 열람 게이트를 돌릴 수 없어 좁게 연다 — 비밀번호나 스레드 경로로만 볼 수 있는 비밀글은 본문으로
 * 걸리지 않는다. 글과 댓글은 `user_id`·`board_id`·`is_secret`·`status` 컬럼 이름이 같아 함께 쓴다.
 */
final class PostBodySearchScope
{
    /**
     * @param  int|null  $viewerId  검색하는 회원 ID (비회원 null)
     * @param  bool|array<int, int>  $secretBoards  비밀글 본문까지 걸려도 되는 게시판 (true = 조회하는 게시판 전부)
     * @param  bool|array<int, int>  $blindedBoards  공개 상태가 아닌 글의 본문까지 걸려도 되는 게시판 (true = 조회하는 게시판 전부)
     */
    public function __construct(
        public readonly ?int $viewerId,
        private readonly bool|array $secretBoards = [],
        private readonly bool|array $blindedBoards = [],
    ) {}

    /**
     * 좁힐 것이 없는지 확인합니다.
     *
     * @return bool 모든 글의 본문이 걸려도 되면 true
     */
    public function isUnrestricted(): bool
    {
        return $this->secretBoards === true && $this->blindedBoards === true;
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
        $this->whereUnlessBoard($query, $prefix, 'is_secret', false, $this->secretBoards);
        $this->whereUnlessBoard($query, $prefix, 'status', PostStatus::Published->value, $this->blindedBoards);
    }

    /**
     * 열린 글과 내 글만 남깁니다.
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
            $q->where(fn ($open) => $this->whereOpen($open, $prefix));

            if ($this->viewerId !== null) {
                $q->orWhere($prefix.'user_id', $this->viewerId);
            }
        });
    }

    /**
     * 권한이 있는 게시판을 뺀 나머지에 조건을 겁니다.
     *
     * @param  Builder  $query  대상 쿼리
     * @param  string  $prefix  컬럼 접두
     * @param  string  $column  조건 컬럼
     * @param  bool|string  $value  비교 값
     * @param  bool|array<int, int>  $boards  조건을 걸지 않을 게시판 (true = 전부)
     * @return void 반환값 없음
     */
    private function whereUnlessBoard(Builder $query, string $prefix, string $column, bool|string $value, bool|array $boards): void
    {
        if ($boards === true) {
            return;
        }

        $query->where(function ($q) use ($prefix, $column, $value, $boards) {
            $q->where($prefix.$column, $value);

            if (is_array($boards) && $boards !== []) {
                $q->orWhereIn($prefix.'board_id', $boards);
            }
        });
    }
}
