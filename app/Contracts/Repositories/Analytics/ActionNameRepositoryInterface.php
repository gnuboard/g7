<?php

namespace App\Contracts\Repositories\Analytics;

use App\Models\Analytics\AnalyticsActionName;

/**
 * 방문자 통계 이름 사전 Repository 인터페이스
 */
interface ActionNameRepositoryInterface
{
    /**
     * 종류와 이름으로 사전 항목을 찾고 없으면 만듭니다.
     *
     * 같은 이름이 동시에 두 요청에서 들어오면 유니크 제약에 걸립니다. 그 예외를
     * 밖으로 던지면 비콘 하나가 통째로 실패 로그가 되므로, 구현은 제약 위반을
     * 잡아 다시 조회하는 것까지 책임집니다.
     *
     * @param  string  $type  이름 종류 (url, title, download, outlink, search)
     * @param  string  $name  정규화된 이름
     * @param  int|null  $urlPrefix  URL 접두 (0 http, 1 http+www, 2 https, 3 https+www)
     * @return AnalyticsActionName 사전 항목
     */
    public function firstOrCreateByHash(string $type, string $name, ?int $urlPrefix = null): AnalyticsActionName;

    /**
     * ID 목록으로 사전 항목을 조회합니다.
     *
     * @param  array<int, int>  $ids  사전 항목 ID 목록
     * @return array<int, AnalyticsActionName> ID 를 키로 하는 사전 항목 배열
     */
    public function findManyById(array $ids): array;

    /**
     * 사전을 전부 지웁니다.
     *
     * 보존 정리는 사전을 건드리지 않습니다 — 집계가 `action_name_id` 로 이름을
     * 참조하므로 원장이 지워져도 사전은 남아야 합니다. 전체 삭제에서만 부릅니다.
     *
     * @param  int  $chunkSize  한 번에 지울 행 수
     * @return int 지운 행 수
     */
    public function deleteAllInBatches(int $chunkSize = 1000): int;

    /**
     * 그 종류의 사전 행 중 이름이 주어진 목록에 든 것의 ID 를 찾습니다.
     *
     * 검색어를 지울 때 원장(`analytics_actions`)의 어느 행을 지워야 하는지는 이 ID 로 가린다 —
     * 원장은 이름 문자열이 아니라 사전 ID 로 그 검색어를 가리킨다.
     *
     * @param  string  $type  이름 종류 (url, title, download, outlink, search)
     * @param  array<int, string>  $names  찾을 이름 목록
     * @return array<int, int> 사전 행 ID 목록
     */
    public function findIdsByNames(string $type, array $names): array;

    /**
     * 그 종류의 사전 행 중 이름이 주어진 목록에 든 것을 지웁니다.
     *
     * 원장(`analytics_actions`)이 아직 가리키는 사전은 건너뜁니다 — 가리키는 행이 남은 사전을
     * 지우면 원장의 이름이 끊깁니다.
     *
     * @param  string  $type  이름 종류 (url, title, download, outlink, search)
     * @param  array<int, string>  $names  지울 이름 목록
     * @return int 지운 행 수
     */
    public function deleteUnreferencedByNames(string $type, array $names): int;

    /**
     * 그 종류의 사전 행 중 아무 집계·원장도 가리키지 않는 고아 행을 지웁니다.
     *
     * 보존일 정리가 집계를 지운 뒤, 그 집계만 가리키던 사전 행을 함께 걷어냅니다.
     *
     * @param  string  $type  이름 종류
     * @return int 지운 행 수
     */
    public function deleteOrphansByType(string $type): int;

    /**
     * 그 차원 집계를 기준일 이전으로 지우면 고아가 될 사전 행 수를 셉니다.
     *
     * `--dry-run` 미리보기용입니다. 지금 고아인 행만 세면 실제 실행보다 적게 보고됩니다.
     *
     * @param  string  $type  이름 종류
     * @param  array<int, string>  $dimensions  지워질 차원 이름 목록
     * @param  string  $cutoff  기준일 (Y-m-d)
     * @return int 고아가 될 행 수
     */
    public function countOrphansAfterDimensionPrune(string $type, array $dimensions, string $cutoff): int;
}
