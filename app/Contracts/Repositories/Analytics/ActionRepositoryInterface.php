<?php

namespace App\Contracts\Repositories\Analytics;

use App\Models\Analytics\AnalyticsAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 액션 원장 Repository 인터페이스
 */
interface ActionRepositoryInterface
{
    /**
     * 액션을 기록합니다.
     *
     * @param  array<string, mixed>  $attributes  액션 속성
     * @return AnalyticsAction 생성된 액션
     */
    public function create(array $attributes): AnalyticsAction;

    /**
     * 액션을 갱신합니다.
     *
     * @param  AnalyticsAction  $action  대상 액션
     * @param  array<string, mixed>  $attributes  갱신할 속성
     * @return bool 갱신 성공 여부
     */
    public function update(AnalyticsAction $action, array $attributes): bool;

    /**
     * 액션 한 건을 지웁니다.
     *
     * 페이지 요청과 첫 비콘의 신원이 어긋났을 때, 서버가 다른 신원의 방문에 남긴 자리표시
     * 페이지뷰를 거둘 때 씁니다 — 같은 페이지는 비콘 쪽 방문에 한 번만 남아야 합니다.
     *
     * @param  AnalyticsAction  $action  대상 액션
     * @return bool 삭제 성공 여부
     */
    public function delete(AnalyticsAction $action): bool;

    /**
     * 한 방문의 모든 액션에 복제된 방문자 키를 바꿉니다.
     *
     * 서버 폴백의 임시 키 방문을 첫 비콘이 이어받을 때 씁니다 — 액션 행이 옛 키를
     * 들고 있으면 방문자별 조회가 그 액션을 잃습니다.
     *
     * @param  int  $visitId  방문 ID
     * @param  string  $visitorKey  새 방문자 키
     * @return int 갱신한 행 수
     */
    public function renameVisitorKey(int $visitId, string $visitorKey): int;

    /**
     * 방문의 가장 최근 액션을 조회합니다.
     *
     * 직전 페이지의 체류 시간을 확정하고 이탈 페이지를 갱신하는 데 씁니다.
     *
     * @param  int  $visitId  방문 ID
     * @param  string|null  $actionType  액션 종류로 좁히려면 지정
     * @return AnalyticsAction|null 최근 액션 (없으면 null)
     */
    public function findLatestForVisit(int $visitId, ?string $actionType = null): ?AnalyticsAction;

    /**
     * 서버 폴백으로 남긴 같은 URL 의 최근 액션을 찾습니다.
     *
     * 서버 폴백과 첫 비콘이 같은 페이지를 두 번 세지 않도록, 비콘이 도착하면 방금
     * 서버가 적은 행을 찾아 그 행을 채웁니다.
     *
     * @param  int  $visitId  방문 ID
     * @param  int  $actionNameId  이름 사전 ID
     * @param  Carbon  $since  이 시각 이후 액션만 대상
     * @return AnalyticsAction|null 병합 대상 액션 (없으면 null)
     */
    public function findRecentServerPageview(int $visitId, int $actionNameId, Carbon $since): ?AnalyticsAction;

    /**
     * 방문 목록에 속한 액션을 조회합니다.
     *
     * @param  array<int, int>  $visitIds  방문 ID 목록
     * @return Collection<int, AnalyticsAction> 액션 목록
     */
    public function findForVisits(array $visitIds): Collection;

    /**
     * 보존기간이 지난 액션을 나눠서 삭제합니다.
     *
     * @param  Carbon  $before  이 시각 이전 액션이 대상
     * @param  int  $chunkSize  한 번에 지울 건수
     * @return int 삭제한 행 수
     */
    public function deleteOlderThanInBatches(Carbon $before, int $chunkSize = 1000): int;

    /**
     * 방문 ID 목록에 속한 액션을 삭제합니다.
     *
     * @param  array<int, int>  $visitIds  방문 ID 목록
     * @return int 삭제한 행 수
     */
    public function deleteForVisits(array $visitIds): int;

    /**
     * 그 검색어들의 원장 행을 지웁니다.
     *
     * 검색어 집계만 지우면 **같은 기간을 다시 집계할 때 원장에서 되살아난다**(2026-12-01 실측:
     * 지운 뒤 집계 4건 → 재집계 뒤 5건). 운영자가 지우는 이유는 검색창에 들어온 전화번호·실명을
     * 없애는 것이므로, 되살아날 원본까지 함께 걷어 낸다(제품 결정 2026-12-01).
     *
     * 지우는 것은 **검색 액션**(`action_type='site_search'`)뿐이다 — 같은 방문의 페이지뷰·다운로드는
     * 그 검색어와 무관하므로 남긴다.
     *
     * @param  array<int, int>  $actionNameIds  지울 검색어의 사전 행 ID 목록
     * @param  string|null  $from  시작일 (Y-m-d, 사이트 표준시. 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 사이트 표준시. 생략 시 전 기간)
     * @return int 삭제한 행 수
     */
    public function deleteSearchActionsByNameIds(array $actionNameIds, ?string $from = null, ?string $to = null): int;

    /**
     * 그 이름들을 가리키는 원장 행이 속한 방문 ID 를 찾습니다.
     *
     * 주소를 원장에서 지우기 **전에** 부른다 — 지운 뒤에는 어느 방문의 진입·이탈 주소를 고쳐야 하는지
     * 알 길이 없다.
     *
     * @param  array<int, int>  $actionNameIds  사전 행 ID 목록
     * @param  string|null  $from  시작일 (Y-m-d, 사이트 표준시. 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 사이트 표준시. 생략 시 전 기간)
     * @return array<int, int> 방문 ID 목록
     */
    public function findVisitIdsByNameIds(array $actionNameIds, ?string $from = null, ?string $to = null): array;

    /**
     * 그 이름들을 가리키는 원장 행을 종류와 무관하게 삭제합니다.
     *
     * 검색어를 지울 때 그 검색어를 실은 주소의 페이지뷰를 걷어 내는 데 쓴다. 같은 주소를 가리키는
     * 다른 종류(이름 없는 이벤트·목표가 일어난 주소)도 함께 지운다 — 남기면 방문자 상세에 그 주소가
     * 그대로 보이고 사전 행도 지울 수 없다.
     *
     * @param  array<int, int>  $actionNameIds  사전 행 ID 목록
     * @param  string|null  $from  시작일 (Y-m-d, 사이트 표준시. 생략 시 전 기간)
     * @param  string|null  $to  종료일 (Y-m-d, 사이트 표준시. 생략 시 전 기간)
     * @return int 삭제한 행 수
     */
    public function deleteByNameIds(array $actionNameIds, ?string $from = null, ?string $to = null): int;

    /**
     * 방문들의 차원 칸에서 지정한 이름을 지웁니다.
     *
     * 개인정보로 선언된 확장 차원을 소급 익명화 때 걷어 낼 때 씁니다. 데이터베이스마다 JSON
     * 함수가 달라 행을 읽어 고쳐 씁니다 — 익명화는 청크 단위 배치라 비용을 감당합니다.
     *
     * @param  array<int, int>  $visitIds  방문 ID 목록
     * @param  array<int, string>  $keys  지울 차원 이름
     * @return int 고친 행 수
     */
    public function forgetDimensionsForVisits(array $visitIds, array $keys): int;

    /**
     * 액션 원장의 전체 행 수를 셉니다.
     *
     * @return int 행 수
     */
    public function countAll(): int;

    /**
     * 여러 방문의 액션을 방문별로 묶어 시간순으로 읽습니다.
     *
     * @param  array<int, int>  $visitIds  방문 ID 목록
     * @return Collection<int|string, Collection<int, AnalyticsAction>> 방문 ID 로 묶인 액션
     */
    public function groupedForVisits(array $visitIds): Collection;

    /**
     * 기준 시각보다 오래된 액션 수를 셉니다.
     *
     * 마른 실행이 「무엇을 얼마나 지울지」를 미리 보이는 데 씁니다.
     *
     * @param  Carbon  $before  이 시각 이전이 대상
     * @return int 해당 건수
     */
    public function countOlderThan(Carbon $before): int;
}
