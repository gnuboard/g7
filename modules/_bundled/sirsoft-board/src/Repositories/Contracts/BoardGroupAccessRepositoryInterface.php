<?php

namespace Modules\Sirsoft\Board\Repositories\Contracts;

/**
 * 게시판 그룹 접근 명단 저장소 인터페이스
 */
interface BoardGroupAccessRepositoryInterface
{
    /**
     * 그룹들의 명단을 대상 종류별 ID 집합으로 돌려줍니다.
     *
     * @param  array<int, int>  $groupIds  그룹 ID 목록
     * @return array<int, array{user: array<int, int>, role: array<int, int>}> 그룹 ID ⇒ 대상 ID 집합
     */
    public function subjectsForGroups(array $groupIds): array;

    /**
     * 그룹 명단을 바꿉니다 (지우고 다시 넣기).
     *
     * @param  int  $groupId  그룹 ID
     * @param  array<int, int>  $userIds  회원 ID 목록
     * @param  array<int, int>  $roleIds  역할 ID 목록
     * @param  int|null  $actorId  등록자 회원 ID
     * @return void 반환값 없음
     */
    public function replace(int $groupId, array $userIds, array $roleIds, ?int $actorId): void;

    /**
     * 그룹의 명단 행을 모두 지웁니다.
     *
     * @param  int  $groupId  그룹 ID
     * @return int 지운 행 수
     */
    public function deleteByGroup(int $groupId): int;

    /**
     * 대상(회원·역할)의 명단 행을 모두 지웁니다.
     *
     * @param  string  $subjectType  대상 종류 (user|role)
     * @param  int  $subjectId  대상 ID
     * @return array<int, int> 명단 행이 지워진 그룹 ID 목록
     */
    public function deleteBySubject(string $subjectType, int $subjectId): array;

    /**
     * 그룹별 명단 행 수를 돌려줍니다.
     *
     * @param  array<int, int>  $groupIds  그룹 ID 목록
     * @return array<int, int> 그룹 ID ⇒ 행 수
     */
    public function countsForGroups(array $groupIds): array;
}
