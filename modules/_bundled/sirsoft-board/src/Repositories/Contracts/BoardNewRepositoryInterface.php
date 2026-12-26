<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

use App\Support\Query\BoundedCount;
use App\Support\Query\BoundedPage;
use DateTimeInterface;
use Modules\Sirsoft\Board\Support\PostQueryExtensions;

/**
 * 새글 모음 집계 테이블(board_new) 데이터 접근 계약
 *
 * 대상이 `board_new` 이고 글·댓글을 함께 다루므로 `PostRepository`·`CommentRepository` 어디에도
 * 속하지 않는다. 적재(훅 리스너)·조회(새글 모음 화면)·정리(보존 스케줄)가 모두 이 계약을 쓴다.
 */
interface BoardNewRepositoryInterface
{
    /**
     * 집계 행을 멱등하게 싣습니다.
     *
     * `(newable_type, newable_id)` 가 unique 라 같은 대상을 두 번 넣어도 1행이다 — 백필 재실행과
     * 중복 훅 발화가 행을 늘리지 못한다.
     *
     * @param  class-string  $newableType  대상 모델 클래스 (게시글 또는 댓글)
     * @param  int  $newableId  대상 ID
     * @param  int  $boardId  게시판 ID
     * @param  int|null  $userId  작성자 회원 ID (비회원은 null)
     * @param  DateTimeInterface|string|null  $createdAt  원본이 쓰인 시각 (집계 행 생성 시각이 아니다)
     * @return void 반환값 없음
     */
    public function record(string $newableType, int $newableId, int $boardId, ?int $userId, DateTimeInterface|string|null $createdAt): void;

    /**
     * 한 게시판의 집계 행 전부를 지웁니다 (게시판 삭제 시).
     *
     * @param  int  $boardId  게시판 ID
     * @return int 지운 행 수
     */
    public function deleteByBoard(int $boardId): int;

    /**
     * 새글 모음 목록을 조회합니다.
     *
     * 상태(`status`·`deleted_at`·`is_secret`)는 집계 행에 없다 — 원본을 `whereHasMorph()` 로 본다.
     * WHERE 절이라 **총 건수와 페이지 경계가 정확**하다(「캐시 뒤 필터」로는 쪽 나눔을 만들 수 없다).
     *
     * @param  array<int, int>  $boardIds  열람 가능한 게시판 ID 집합 (빈 배열이면 결과도 비어야 한다)
     * @param  array<string, mixed>  $filters  `board_id`·`user_id`·`view`·`from`·`to`
     * @param  int  $perPage  페이지당 건수
     * @param  int  $page  페이지 번호
     * @param  array<string, mixed>  $readScope  읽기 스코프 명세 (`Support\BoardReadScope::resolve()`)
     * @param  array<int, int>  $secretHiddenBoardIds  비밀글을 목록에서 빼는 게시판 ID 집합
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건 (구분값 board_new)
     * @return BoundedPage 상한을 건 페이지 결과
     */
    public function getNewList(
        array $boardIds,
        array $filters,
        int $perPage,
        int $page,
        array $readScope,
        array $secretHiddenBoardIds,
        ?PostQueryExtensions $extensions = null
    ): BoundedPage;

    /**
     * 새글 모음 총 건수를 셉니다 (같은 조건·같은 상한).
     *
     * @param  array<int, int>  $boardIds  열람 가능한 게시판 ID 집합
     * @param  array<string, mixed>  $filters  목록과 같은 필터
     * @param  array<string, mixed>  $readScope  읽기 스코프 명세
     * @param  array<int, int>  $secretHiddenBoardIds  비밀글을 목록에서 빼는 게시판 ID 집합
     * @param  PostQueryExtensions|null  $extensions  목록 쿼리 확장 조건
     * @return BoundedCount 상한을 건 총 건수
     */
    public function countNewList(
        array $boardIds,
        array $filters,
        array $readScope,
        array $secretHiddenBoardIds,
        ?PostQueryExtensions $extensions = null
    ): BoundedCount;

    /**
     * 보존 기간이 지난 집계 행을 나눠 지웁니다.
     *
     * 통째 `DELETE` 를 쓰지 않는다 — 운영 사이트에서 잠금이 길어진다.
     *
     * @param  DateTimeInterface|string  $before  이 시각보다 오래된 행을 지운다
     * @param  int  $chunkSize  한 번에 지울 행 수
     * @return int 지운 행 수
     */
    public function pruneOlderThan(DateTimeInterface|string $before, int $chunkSize = 500): int;

    /**
     * 원본이 사라진 고아 집계 행을 나눠 지웁니다.
     *
     * 이 모듈에는 글·댓글의 **영구 삭제 훅이 없어** 리스너가 그 시점을 잡을 수 없다. 남은 행은
     * 조회의 `whereHasMorph` EXISTS 가 실패해 목록에 보이지 않으므로 노출 결함이 아니지만, 쌓이면
     * 테이블만 커진다 — 보존 정리와 같은 자리에서 함께 지운다.
     *
     * @param  int  $chunkSize  한 번에 지울 행 수
     * @return int 지운 행 수
     */
    public function pruneOrphans(int $chunkSize = 500): int;

    /**
     * 집계 행 수를 셉니다 (백필·정리 검증용).
     *
     * @param  class-string|null  $newableType  대상 유형으로 좁히려면 지정 (null 이면 전체)
     * @return int 행 수
     */
    public function countRows(?string $newableType = null): int;

    /**
     * 대상(글·댓글)들의 집계 행이 가리키는 게시판을 바꿉니다 (글 이동).
     *
     * @param  string  $newableType  대상 모델 타입
     * @param  array<int, int>  $newableIds  대상 ID 목록
     * @param  int  $boardId  대상 게시판 ID
     * @return int 바뀐 행 수
     *
     * @since 1.3.3
     */
    public function updateBoardIdFor(string $newableType, array $newableIds, int $boardId): int;
}
