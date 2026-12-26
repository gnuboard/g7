<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use Illuminate\Database\Eloquent\Collection;
use Mockery;
use Modules\Sirsoft\Ecommerce\Jobs\EvaluateMemberGradesJob;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\UserGradeRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\MemberGrade\MemberGradeEvaluator;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 등급 산정 규모 시험 (정기 산정 잡 EvaluateMemberGradesJob 이 부르는 산정 엔진).
 *
 * 실제 10만 회원 DB 대신 합성 반복자로 회원 ID 묶음을 흘려 보내고(저장소 대역), 산정 엔진은 실제 코드를 그대로 돈다.
 * 회원을 한꺼번에 싣지 않고 묶음(CHUNK)마다 실적을 모아 판정하는지, 메모리가 회원 수에 비례해 늘지 않는지를 고정한다.
 */
class MemberGradeEvaluationScaleTest extends ModuleTestCase
{
    /**
     * 10만 회원을 미리보기(저장 없음)로 산정하면 묶음 크기를 넘는 실적 조회가 없고, 결과 합계가 맞고, 최고 메모리 증가가 유계다.
     *
     * @scenario case=evaluation_scale_100k
     *
     * @effects evaluation_scale_100k
     *
     * @scale n=100000 asserts=chunked_metrics_queries_bounded, all_members_evaluated_across_chunks, bounded_peak_memory
     *
     * @return void 반환값 없음
     */
    public function test_hundred_thousand_members_are_evaluated_in_bounded_chunks(): void
    {
        $total = 100000;
        $rank = (int) MemberGrade::max('rank');
        $signup = $this->grade('일반', $rank + 1, [], true);
        $gold = $this->grade('골드', $rank + 2, ['purchase_amount' => ['enabled' => true, 'min' => 100000]]);

        $largestBatch = 0;
        $metricsCalls = 0;
        $repo = Mockery::mock(UserGradeRepositoryInterface::class);
        // 합성 반복자 — 실제 저장소처럼 chunkById 크기만큼 ID 묶음을 넘긴다
        $repo->shouldReceive('chunkActiveUserIds')->once()->andReturnUsing(function (int $size, callable $callback) use ($total) {
            for ($start = 1; $start <= $total; $start += $size) {
                $callback(range($start, min($total, $start + $size - 1)));
            }
        });
        $repo->shouldReceive('purchaseMetrics')->andReturnUsing(function (array $ids) use (&$largestBatch, &$metricsCalls) {
            $largestBatch = max($largestBatch, count($ids));
            $metricsCalls++;
            $rows = [];
            foreach ($ids as $id) {
                // 짝수 회원만 골드 조건을 채운다
                $rows[$id] = ['purchase_amount' => $id % 2 === 0 ? 150000.0 : 1000.0, 'order_count' => 1, 'last_confirmed_at' => null];
            }

            return $rows;
        });
        $repo->shouldReceive('reviewCounts')->andReturn([]);
        $repo->shouldReceive('joinedAt')->andReturn([]);
        $repo->shouldReceive('findManyByUsers')->andReturn(new Collection);
        $repo->shouldNotReceive('upsert');
        $this->app->instance(UserGradeRepositoryInterface::class, $repo);

        $evaluator = $this->app->make(MemberGradeEvaluator::class);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $summary = $evaluator->evaluate(null, MemberGradeEvaluator::MODE_PERIODIC, true);
        $peakGrowth = memory_get_peak_usage() - $before;

        $this->assertSame($total, $summary['evaluated']);
        $this->assertSame($total / 2, $summary['promoted']);
        $this->assertSame($total / 2, $summary['unchanged']);
        $this->assertSame($total, array_sum($summary['distribution']));
        $this->assertSame($total / 2, $summary['distribution'][$gold->id]);
        $this->assertSame($total / 2, $summary['distribution'][$signup->id]);
        $this->assertLessThanOrEqual(MemberGradeEvaluator::CHUNK, $largestBatch, '실적 조회는 묶음 크기를 넘지 않는다');
        $this->assertSame((int) ceil($total / MemberGradeEvaluator::CHUNK), $metricsCalls);
        // 결과 요약만 남기고 회원별 값을 쌓지 않는다 — 10만 명을 다 들고 있으면 수십 MB 를 넘는다
        $this->assertLessThan(16 * 1024 * 1024, $peakGrowth, '최고 메모리 증가가 묶음 하나 분량 안에 머문다 ('.$peakGrowth.' B)');
        $this->assertTrue(class_exists(EvaluateMemberGradesJob::class));
    }

    /**
     * 시험 등급을 만든다.
     *
     * @param  string  $name  이름
     * @param  int  $rank  순위
     * @param  array<string, mixed>  $conditions  조건
     * @param  bool  $signup  가입 등급
     * @return MemberGrade 등급
     */
    private function grade(string $name, int $rank, array $conditions, bool $signup = false): MemberGrade
    {
        return MemberGrade::query()->create([
            'name' => ['ko' => $name, 'en' => $name],
            'rank' => $rank,
            'badge_color' => '#101828',
            'is_signup_default' => $signup,
            'is_invite_only' => false,
            'transition_mode' => 'auto',
            'condition_logic' => 'and',
            'conditions' => $conditions,
            'earn_bonus_type' => 'none',
            'earn_bonus_value' => 0,
            'shipping_benefit_type' => 'none',
            'shipping_benefit_overseas' => false,
        ]);
    }
}
