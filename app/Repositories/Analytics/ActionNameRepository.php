<?php

namespace App\Repositories\Analytics;

use App\Contracts\Repositories\Analytics\ActionNameRepositoryInterface;
use App\Models\Analytics\AnalyticsActionName;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * 방문자 통계 이름 사전 Repository
 */
class ActionNameRepository implements ActionNameRepositoryInterface
{
    /**
     * 종류와 이름으로 사전 항목을 찾고 없으면 만듭니다.
     *
     * 같은 페이지를 여러 방문자가 동시에 열면 두 요청이 같은 이름을 함께 만들려
     * 합니다. 하나는 유니크 제약에 걸리는데, 그 예외를 그대로 두면 비콘 하나가
     * 통째로 실패 로그가 됩니다. 제약 위반은 「누군가 방금 만들었다」는 뜻이므로
     * 다시 조회해서 그 행을 씁니다.
     *
     * @param  string  $type  이름 종류 (url, title, download, outlink, search)
     * @param  string  $name  정규화된 이름
     * @param  int|null  $urlPrefix  URL 접두 (0 http, 1 http+www, 2 https, 3 https+www)
     * @return AnalyticsActionName 사전 항목
     */
    public function firstOrCreateByHash(string $type, string $name, ?int $urlPrefix = null): AnalyticsActionName
    {
        $hash = $this->hash($type, $name);

        $existing = AnalyticsActionName::query()
            ->where('type', $type)
            ->where('name_hash', $hash)
            ->first();

        if ($existing) {
            return $existing;
        }

        try {
            return AnalyticsActionName::query()->create([
                'type' => $type,
                'name' => $name,
                'name_hash' => $hash,
                'url_prefix' => $urlPrefix,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // 다른 요청이 같은 이름을 먼저 넣고 확정했다. 적재 트랜잭션 안에서는 일반 조회가
            // 트랜잭션 첫 조회 시점의 스냅샷을 읽어(REPEATABLE READ) 그 행을 보지 못하고, 그러면
            // 비콘 하나가 통째로 버려진다 — 잠금 읽기로 최신 확정 값을 읽는다. 고유 색인 일치
            // 조회라 그 행 하나만 잠근다.
            $raced = AnalyticsActionName::query()
                ->where('type', $type)
                ->where('name_hash', $hash)
                ->sharedLock()
                ->first();

            if ($raced) {
                return $raced;
            }

            throw $e;
        }
    }

    /**
     * ID 목록으로 사전 항목을 조회합니다.
     *
     * @param  array<int, int>  $ids  사전 항목 ID 목록
     * @return array<int, AnalyticsActionName> ID 를 키로 하는 사전 항목 배열
     */
    public function findManyById(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return [];
        }

        return AnalyticsActionName::query()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * 사전을 전부 지웁니다.
     *
     * @param  int  $chunkSize  한 번에 지울 행 수
     * @return int 지운 행 수
     */
    public function deleteAllInBatches(int $chunkSize = 1000): int
    {
        $deleted = 0;

        do {
            $count = AnalyticsActionName::query()->limit(max(1, $chunkSize))->delete();
            $deleted += $count;
        } while ($count > 0);

        return $deleted;
    }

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
    public function findIdsByNames(string $type, array $names): array
    {
        $hashes = [];

        foreach ($names as $name) {
            if (is_string($name) && $name !== '') {
                $hashes[] = $this->hash($type, $name);
            }
        }

        if ($hashes === []) {
            return [];
        }

        return AnalyticsActionName::query()
            ->where('type', $type)
            ->whereIn('name_hash', array_values(array_unique($hashes)))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * 그 종류의 사전 행 중 이름이 주어진 목록에 든 것을 지웁니다.
     *
     * 원장(`analytics_actions`)이 아직 그 사전을 가리키고 있으면 **건너뛴다** — 가리키는 행이
     * 남은 사전을 지우면 원장의 이름이 끊긴다. 검색어 삭제는 같은 범위의 원장을 먼저 걷어 내므로
     * 전 기간 삭제에서는 이 건너뜀에 걸리지 않는다.
     *
     * @param  string  $type  이름 종류 (url, title, download, outlink, search)
     * @param  array<int, string>  $names  지울 이름 목록
     * @return int 지운 행 수
     */
    public function deleteUnreferencedByNames(string $type, array $names): int
    {
        $hashes = [];

        foreach ($names as $name) {
            if (is_string($name) && $name !== '') {
                $hashes[] = $this->hash($type, $name);
            }
        }

        if ($hashes === []) {
            return 0;
        }

        return AnalyticsActionName::query()
            ->where('type', $type)
            ->whereIn('name_hash', array_values(array_unique($hashes)))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_actions')
                ->whereColumn('analytics_actions.action_name_id', 'analytics_action_names.id'))
            ->delete();
    }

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
    public function findUrlNamesContaining(array $fragments, array $markers, \Closure $accept): array
    {
        $clean = static fn (array $list): array => array_values(array_unique(array_filter(
            $list,
            static fn ($item): bool => is_string($item) && $item !== '',
        )));
        $fragments = $clean($fragments);
        $markers = $clean($markers);

        if ($fragments === []) {
            return [];
        }

        // 조각은 글자 그대로 찾는다 — 퍼센트 인코딩의 `%` 를 풀어 두면 아무 글자와나 맞는다.
        $anyOf = static fn (array $list) => static function ($any) use ($list): void {
            foreach ($list as $item) {
                $any->orWhere('name', 'like', '%'.addcslashes($item, '%_\\').'%');
            }
        };

        $found = [];

        AnalyticsActionName::query()
            ->where('type', 'url')
            ->where($anyOf($fragments))
            ->when($markers !== [], fn ($query) => $query->where($anyOf($markers)))
            ->select(['id', 'name'])
            ->lazyById(1000)
            ->each(function (AnalyticsActionName $row) use (&$found, $accept): void {
                $name = (string) $row->name;

                if ($accept($name)) {
                    $found[(int) $row->id] = $name;
                }
            });

        return $found;
    }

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
    public function deleteUnreferencedByIds(string $type, array $ids): int
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return 0;
        }

        return AnalyticsActionName::query()
            ->where('type', $type)
            ->whereIn('id', $ids)
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_actions')
                ->whereColumn('analytics_actions.action_name_id', 'analytics_action_names.id'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_dimension_stats')
                ->whereColumn('analytics_dimension_stats.action_name_id', 'analytics_action_names.id'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_visits')
                ->whereColumn('analytics_visits.entry_action_name_id', 'analytics_action_names.id'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_visits')
                ->whereColumn('analytics_visits.exit_action_name_id', 'analytics_action_names.id'))
            ->delete();
    }

    /**
     * 그 종류의 사전 행 중 아무 집계·원장도 가리키지 않는 고아 행을 지웁니다.
     *
     * 보존일 정리가 검색어 집계를 지운 뒤, 그 집계만 가리키던 사전 행을 함께 걷어낸다.
     *
     * @param  string  $type  이름 종류
     * @return int 지운 행 수
     */
    public function deleteOrphansByType(string $type): int
    {
        return AnalyticsActionName::query()
            ->where('type', $type)
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_actions')
                ->whereColumn('analytics_actions.action_name_id', 'analytics_action_names.id'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_dimension_stats')
                ->whereColumn('analytics_dimension_stats.action_name_id', 'analytics_action_names.id'))
            ->delete();
    }

    /**
     * 그 차원 집계를 기준일 이전으로 지우면 고아가 될 사전 행 수를 셉니다.
     *
     * `--dry-run` 이 쓰는 값이다. 지금 고아인 행만 세면 **실제 실행보다 적게** 보고된다 —
     * 실행은 집계를 먼저 지우고 그때 고아가 된 행을 지우므로, 미리보기도 「지워질 집계를
     * 뺀 뒤」를 기준으로 세야 운영자가 보는 수와 실제 삭제 수가 같다.
     *
     * @param  string  $type  이름 종류
     * @param  array<int, string>  $dimensions  지워질 차원 이름 목록
     * @param  string  $cutoff  기준일 (Y-m-d) — 이보다 이전 집계가 지워진다
     * @return int 고아가 될 행 수
     */
    public function countOrphansAfterDimensionPrune(string $type, array $dimensions, string $cutoff): int
    {
        return AnalyticsActionName::query()
            ->where('type', $type)
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_actions')
                ->whereColumn('analytics_actions.action_name_id', 'analytics_action_names.id'))
            // 살아남을 집계가 하나라도 그 이름을 가리키면 고아가 되지 않는다.
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('analytics_dimension_stats')
                ->whereColumn('analytics_dimension_stats.action_name_id', 'analytics_action_names.id')
                ->where(fn ($survivor) => $survivor
                    ->whereNotIn('analytics_dimension_stats.dimension', array_values($dimensions))
                    ->orWhere('analytics_dimension_stats.date', '>=', $cutoff)))
            ->count();
    }

    /**
     * 종류와 이름으로 사전 해시를 만듭니다.
     *
     * @param  string  $type  이름 종류
     * @param  string  $name  정규화된 이름
     * @return string 32자 해시
     */
    private function hash(string $type, string $name): string
    {
        return md5($type.'|'.$name);
    }
}
