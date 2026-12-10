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
     * 주소 사전 행 중 주어진 조각이 들었고 호출측 판정을 통과한 것을 찾습니다.
     *
     * 검색어 삭제가 「그 검색어를 질의 값으로 실은 주소」를 고르는 데 쓴다. 주소는 경로와 다른 질의가 제각각이라
     * 해시로는 찾을 수 없어 글자 그대로 찾는다 — `$fragments` 중 하나와 `$markers` 중 하나가 모두 든 주소를
     * 나눠 읽으면서 `$accept` 가 참인 것만 남긴다. 짧은 검색어(「a」·「1」)는 조각이 거의 모든 주소에 들어 있으므로,
     * 후보를 한꺼번에 모으지 않고 읽는 자리에서 걸러 메모리에는 맞는 주소만 남는다.
     *
     * @param  array<int, string>  $fragments  찾을 조각 목록 (저장 형태로 인코딩된 값) — 하나라도 들어야 한다
     * @param  array<int, string>  $markers  함께 들어야 하는 조각 목록 (예: `q=`) — 비면 이 조건을 걸지 않는다
     * @param  \Closure(string): bool  $accept  주소를 받아 남길지 판정
     * @return array<int, string> 사전 행 ID => 이름
     */
    public function findUrlNamesContaining(array $fragments, array $markers, \Closure $accept): array;

    /**
     * 그 종류의 사전 행 중 아무도 가리키지 않는 것을 ID 로 지웁니다.
     *
     * 원장(`analytics_actions`)·집계(`analytics_dimension_stats`)·방문의 진입/이탈 주소가 아직 가리키는
     * 행은 건너뜁니다 — 가리키는 행이 남은 사전을 지우면 그 행의 이름이 끊깁니다.
     *
     * @param  string  $type  이름 종류 (url, title, download, outlink, search)
     * @param  array<int, int>  $ids  지울 사전 행 ID 목록
     * @return int 지운 행 수
     */
    public function deleteUnreferencedByIds(string $type, array $ids): int;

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
