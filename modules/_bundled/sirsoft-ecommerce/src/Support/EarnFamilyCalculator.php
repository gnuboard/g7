<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;

/**
 * 구매 적립의 한도를 나뉜 주문상품 묶음(가족) 단위로 계산합니다.
 *
 * 적립 거래는 주문상품 행에 붙는데, 교환·반품·부분 확정은 행을 나눈다. 행마다 따로 한도를 보면 이미
 * 적립한 행에서 떨어져 나온 조각이 「받은 적 없음」이 되어 같은 구매에 또 적립된다. 그래서 갈라진 행을
 * 한 가족으로 묶고, 가족이 받을 합계에서 가족이 이미 받은 합계를 뺀 만큼만 더 지급한다.
 *
 * 가족을 잇는 끈은 둘이다.
 *  - `parent_option_id` : 상태 변경이 만든 분할 조각
 *  - `source_option_id` : 교환으로 보낸 상품과 그 원 행(출처가 교환인 행만). 교환품을 다시 나눈 조각은
 *    부모가 비어 있어 이 끈으로만 이어진다
 *
 * 지급·적립 예정 표시·배치 대상이 모두 이 계산을 쓴다. 조회는 하지 않는다(순수 계산).
 */
final class EarnFamilyCalculator
{
    /** 계산에 필요한 주문상품 컬럼 */
    public const COLUMNS = ['id', 'order_id', 'parent_option_id', 'source_option_id', 'source_type', 'option_status', 'subtotal_earned_points_amount'];

    /** 부동소수 비교 허용 오차 */
    private const EPSILON = 0.000001;

    /** 더 이상 적립이 일어나지 않는 상태 */
    public const ENDED_STATUSES = [
        OrderStatusEnum::CANCELLED->value,
        OrderStatusEnum::RETURNED->value,
        OrderStatusEnum::EXCHANGED->value,
    ];

    /**
     * 상품 행마다 지금 더 적립할 수 있는 금액을 계산합니다. (여러 주문을 함께 넘겨도 가족은 섞이지 않는다)
     *
     * - `payable` : 이 행을 지금 확정하면 지급될 금액 = min(행 목표 − 행 지급 순액, 가족 목표 합 − 가족 지급 순액)
     * - `allocated` : 가족의 남은 한도를 행 번호 순서로 나눈 몫 — 더해도 가족 한도를 넘지 않아 합계 표시에 쓴다
     * - `root` : 가족의 뿌리 행(가장 작은 행 번호) — 동시 지급을 막는 잠금 대상
     *
     * @param  iterable<object>  $options  주문마다 빠짐없이 읽은 상품 행 (모델 또는 같은 이름의 컬럼을 가진 객체)
     * @param  array<int, float>  $netEarned  주문상품 행 ID → 지급 순액 (지급 − 회수)
     * @return array<int, array{payable: float, allocated: float, root: int}> 행 ID → 남은 적립
     */
    public static function evaluate(iterable $options, array $netEarned): array
    {
        $rows = self::normalize($options, $netEarned);
        $result = [];

        foreach (self::families($rows) as $ids) {
            $remaining = -array_sum(array_map(static fn (int $id): float => $rows[$id]['paid'], $ids));
            foreach ($ids as $id) {
                $remaining += self::target($rows, $id);
            }
            $remaining = $remaining > self::EPSILON ? $remaining : 0.0;

            $unallocated = $remaining;
            foreach ($ids as $id) {
                $own = $rows[$id]['ended'] ? 0.0 : max(0.0, $rows[$id]['target'] - $rows[$id]['paid']);
                $payable = min($own, $remaining);
                $allocated = min($own, $unallocated);
                $unallocated -= $allocated;

                $result[$id] = ['payable' => $payable, 'allocated' => $allocated, 'root' => $ids[0]];
            }
        }

        return $result;
    }

    /**
     * 가족마다 받을 수 있던 최대 적립과 실제 지급 순액의 차이를 계산합니다. (점검 명령)
     *
     * 이미 적립한 뒤 반품·취소된 행은 정책상 회수하지 않으므로 그 행의 목표를 그대로 인정한다 — 그러지 않으면
     * 적립 뒤 일부 반품한 정상 주문이 모두 의심으로 나온다.
     *
     * @param  iterable<object>  $options  주문마다 빠짐없이 읽은 상품 행
     * @param  array<int, float>  $netEarned  주문상품 행 ID → 지급 순액
     * @return float 목표보다 더 지급된 합계 (0 이상)
     */
    public static function overEarned(iterable $options, array $netEarned): float
    {
        $rows = self::normalize($options, $netEarned);
        $over = 0.0;

        foreach (self::families($rows) as $ids) {
            $excess = 0.0;
            foreach ($ids as $id) {
                $excess += $rows[$id]['paid'] - max(0.0, $rows[$id]['target'] - self::carriedTarget($rows, $id));
            }
            if ($excess > self::EPSILON) {
                $over += $excess;
            }
        }

        return $over;
    }

    /**
     * 행 하나가 가족 목표에 보태는 금액을 계산합니다.
     *
     * 끝난 행은 이미 받은 만큼만 인정하고, 교환으로 상품을 새로 보낸 원 행은 그 권리가 교환품으로 넘어갔으므로
     * 살아 있는 교환품의 목표를 뺀다. 교환품이 반품·취소되면 뺄 것이 없어 원 행이 받은 적립이 그대로 인정된다.
     *
     * @param  array<int, array<string, mixed>>  $rows  정규화한 행
     * @param  int  $id  행 ID
     * @return float 가족 목표에 보탤 금액
     */
    private static function target(array $rows, int $id): float
    {
        $row = $rows[$id];
        $base = $row['ended'] ? min($row['target'], $row['paid']) : $row['target'];

        return max(0.0, $base - self::carriedTarget($rows, $id));
    }

    /**
     * 이 행을 교환해 보낸 상품 가운데 아직 살아 있는 행들의 목표 합을 구합니다.
     *
     * @param  array<int, array<string, mixed>>  $rows  정규화한 행
     * @param  int  $sourceId  교환 원 행 ID
     * @return float 살아 있는 교환품의 목표 합
     */
    private static function carriedTarget(array $rows, int $sourceId): float
    {
        $sum = 0.0;
        $visited = [$sourceId => true];
        $queue = [];
        foreach ($rows as $id => $row) {
            if ($row['source'] === $sourceId) {
                $queue[] = $id;
            }
        }

        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;

            // 다시 교환된 교환품은 다음 교환품이 목표를 이어받는다 — 진행 중이어도 두 번 세지 않는다
            $next = array_keys(array_filter($rows, static fn (array $row): bool => $row['source'] === $id));
            if (! $rows[$id]['ended'] && $next === []) {
                $sum += $rows[$id]['target'];
            }

            foreach ($rows as $childId => $row) {
                if ($row['parent'] === $id || $row['source'] === $id) {
                    $queue[] = $childId;
                }
            }
        }

        return $sum;
    }

    /**
     * 행들을 가족으로 묶습니다.
     *
     * 한 바퀴 도는 부모 관계(자기 자신을 가리키는 옛 행 포함)가 있어도 합집합이라 멈추지 않는 일이 없다.
     *
     * @param  array<int, array<string, mixed>>  $rows  정규화한 행
     * @return array<int, array<int, int>> 가족별 행 ID 목록 (각 목록은 오름차순)
     */
    private static function families(array $rows): array
    {
        $leader = [];
        $find = static function (string $key) use (&$leader): string {
            $leader[$key] ??= $key;
            while ($leader[$key] !== $key) {
                $key = $leader[$key];
            }

            return $key;
        };

        foreach ($rows as $id => $row) {
            $own = $find('r'.$id);
            foreach ([$row['parent'], $row['source']] as $linked) {
                // 이어진 행이 지워졌어도 같은 행을 가리키는 조각끼리는 한 가족이다
                if ($linked !== null) {
                    $leader[$find('r'.$linked)] = $own;
                    $own = $find('r'.$id);
                }
            }
        }

        $families = [];
        foreach (array_keys($rows) as $id) {
            $families[$find('r'.$id)][] = $id;
        }

        return array_values($families);
    }

    /**
     * 모델·조회 행을 계산에 쓰는 형태로 맞춥니다.
     *
     * @param  iterable<object>  $options  상품 행
     * @param  array<int, float>  $netEarned  행 ID → 지급 순액
     * @return array<int, array{parent: int|null, source: int|null, ended: bool, target: float, paid: float}> 행 ID 오름차순
     */
    private static function normalize(iterable $options, array $netEarned): array
    {
        $rows = [];
        foreach ($options as $option) {
            $id = (int) $option->id;
            $status = $option->option_status instanceof OrderStatusEnum ? $option->option_status->value : (string) $option->option_status;
            $sourceType = $option->source_type instanceof OrderOptionSourceTypeEnum ? $option->source_type->value : $option->source_type;
            $parent = $option->parent_option_id !== null ? (int) $option->parent_option_id : null;

            $rows[$id] = [
                'parent' => $parent === $id ? null : $parent,
                'source' => $sourceType === OrderOptionSourceTypeEnum::EXCHANGE->value && $option->source_option_id !== null
                    ? (int) $option->source_option_id
                    : null,
                'ended' => in_array($status, self::ENDED_STATUSES, true),
                'target' => max(0.0, (float) $option->subtotal_earned_points_amount),
                'paid' => (float) ($netEarned[$id] ?? 0),
            ];
        }
        ksort($rows);

        return $rows;
    }
}
