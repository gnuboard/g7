<?php

namespace App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

/**
 * 본문 같은 큰 컬럼을 가진 행을 **청크 단위로 흘려** 읽는다 — 결과 전량을 한 번에 들지 않는다.
 *
 * 레이아웃 행 하나는 본문 JSON 을 통째로 싣는다(sirsoft-admin_basic 102행 = 17MB 이상, LayoutRepository
 * 자체 실측). `->get()` 으로 전량을 읽으면 그 합계가 한 요청의 메모리에 그대로 올라가고, 확장 생명주기는
 * 한 요청 안에서 그런 조회를 여러 번 한다. 이 트레이트는 같은 저장소에 이미 있던 청크 순회 규율
 * (`getListByTemplateId()`·`eachWithContent()`)을 형제 조회가 함께 쓰도록 옮긴 것이다.
 *
 * 순서: 먼저 정렬 기준으로 **기본키만** 뽑고(가볍다), 그 순서대로 청크마다 행을 읽는다. `chunkById` 는
 * 기본키를 커서로 쓰므로 이름순 정렬과 함께 걸면 행이 조용히 누락된다(실측 102행 중 58행) — 정렬을
 * 유지하면서 청크로 읽으려면 키 목록을 먼저 고정해야 한다. 순회 중 지워진 행은 다음 청크에서 빠질 뿐이다.
 */
trait StreamsRowsInChunks
{
    /**
     * 질의 결과를 정렬 순서대로 청크 단위로 흘려 읽습니다.
     *
     * @param  Builder  $query  대상 질의 (정렬·select 를 걸지 않은 상태)
     * @param  int  $chunkSize  한 번에 읽을 행 수
     * @param  string|array<int, string>|null  $orderColumns  정렬 컬럼(여럿이면 앞에서부터) — null 이면 기본키 순. 마지막 동률은 기본키 순
     * @return LazyCollection<int, Model> 행 스트림
     */
    protected function streamRowsInChunks(Builder $query, int $chunkSize, string|array|null $orderColumns = null): LazyCollection
    {
        $model = $query->getModel();
        $key = $model->getKeyName();
        $keyQuery = clone $query;

        foreach ((array) $orderColumns as $orderColumn) {
            $keyQuery->orderBy($orderColumn);
        }

        $ids = $keyQuery->orderBy($key)->pluck($model->qualifyColumn($key))->all();

        return LazyCollection::make(function () use ($query, $ids, $chunkSize, $key) {
            foreach (array_chunk($ids, max(1, $chunkSize)) as $chunk) {
                $rows = (clone $query)->whereIn($query->getModel()->qualifyColumn($key), $chunk)->get()->keyBy($key);

                foreach ($chunk as $id) {
                    if ($rows->has($id)) {
                        yield $rows->get($id);
                    }
                }

                unset($rows);
            }
        });
    }
}
