<?php

namespace Modules\Sirsoft\Ecommerce\Support;

/**
 * 남은 금액 기준 안분.
 *
 * 비율 기준은 **앞 단계 할인을 뺀 남은 금액**이다. 줄마다 남은 금액을 넘지 않게 자르고, 넘친 몫은 아직 여유가 있는 줄에
 * 다시 나눈다. 반올림은 내림 + 큰 나머지 순 배분(같으면 앞 줄)이라 합계가 늘 보존된다. 남은 금액 합보다 큰 금액은
 * 남은 금액 합까지만 나눈다(호출자가 넘친 몫을 다른 곳 — 배송비 — 에서 처리한다).
 */
final class RemainingApportioner
{
    /**
     * 금액을 줄별 남은 금액 비율로 나눕니다.
     *
     * @param  array<int|string, int|float>  $remaining  줄 키 → 남은 금액 (0 이하는 받지 않는다)
     * @param  int|float  $amount  나눌 금액
     * @param  BaseMoney|null  $money  기준 통화 자릿수 (null 이면 정수 단위)
     * @return array<int|string, int|float> 줄 키 → 몫 (입력 키를 모두 담는다)
     */
    public static function apportion(array $remaining, int|float $amount, ?BaseMoney $money = null): array
    {
        // 나누는 계산은 최소 단위 정수 위에서 한다 — 소수 통화에서도 합계가 한 단위도 어긋나지 않는다
        $money ??= new BaseMoney;

        return array_map(
            $money->fromUnits(...),
            self::apportionUnits(array_map(fn ($value) => $money->toUnits(max(0, (float) $value)), $remaining), $money->toUnits($amount))
        );
    }

    /**
     * 최소 단위 정수를 줄별 남은 단위 비율로 나눕니다.
     *
     * @param  array<int|string, int>  $remaining  줄 키 → 남은 단위
     * @param  int  $amount  나눌 단위
     * @return array<int|string, int> 줄 키 → 몫
     */
    private static function apportionUnits(array $remaining, int $amount): array
    {
        $result = array_map(fn () => 0, $remaining);
        $caps = [];
        foreach ($remaining as $key => $value) {
            if ($value > 0) {
                $caps[$key] = $value;
            }
        }

        $left = min(max(0, $amount), array_sum($caps));
        // 넘친 몫 재분배 — 매 회 최소 한 줄이 꽉 차므로 줄 수만큼 돌면 끝난다
        while ($left > 0 && $caps !== []) {
            $base = array_sum($caps);
            $shares = [];
            $remainders = [];
            $allocated = 0;
            foreach ($caps as $key => $cap) {
                $exact = $left * $cap / $base;
                $shares[$key] = (int) floor($exact);
                $remainders[$key] = $exact - $shares[$key];
                $allocated += $shares[$key];
            }
            $rest = $left - $allocated;
            if ($rest > 0) {
                $order = array_keys($remainders);
                usort($order, function ($a, $b) use ($remainders, $caps) {
                    $diff = $remainders[$b] <=> $remainders[$a];
                    if ($diff !== 0) {
                        return $diff;
                    }

                    return array_search($a, array_keys($caps), true) <=> array_search($b, array_keys($caps), true);
                });
                foreach ($order as $key) {
                    if ($rest <= 0) {
                        break;
                    }
                    $shares[$key]++;
                    $rest--;
                }
            }

            $overflow = 0;
            foreach ($shares as $key => $share) {
                $take = min($share, $caps[$key]);
                $result[$key] += $take;
                $caps[$key] -= $take;
                $overflow += $share - $take;
                if ($caps[$key] <= 0) {
                    unset($caps[$key]);
                }
            }
            $left = $overflow;
        }

        return $result;
    }
}
