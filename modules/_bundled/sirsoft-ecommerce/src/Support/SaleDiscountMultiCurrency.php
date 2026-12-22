<?php

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;

/**
 * 판매가 할인의 다통화(mc_) 금액 — 규칙의 통화별 끝자리.
 *
 * 기준통화 할인액을 주문 통화 스냅샷으로 바꾼 뒤, 규칙 `rounding` 에 그 통화 항목(`{unit, method}`)이 있으면 그 단위·방식을
 * 한 번 더 적용한다. 규칙에 다른 통화 항목이 하나도 없으면 null 을 돌려 호출자가 종전 변환(종류별 합계를 한 번에 변환)을 쓴다.
 */
final class SaleDiscountMultiCurrency
{
    /**
     * 줄의 판매가 할인을 종류별 다통화 금액으로 바꿉니다.
     *
     * @param  array<int, array<string, mixed>>  $saleDiscounts  줄의 적용 결과 (sale_discounts — kind·rule_id·amount)
     * @param  array<int|string, array<string, mixed>>  $rules  규칙 원본 (sale_discount_rules — kind·rule_id·rounding)
     * @param  array<string, mixed>  $currencySnapshot  주문 통화 스냅샷
     * @param  CurrencyConversionService  $currency  통화 서비스
     * @return array{timesale: array<string, int|float>, exhibition: array<string, int|float>, grade: array<string, int|float>, sale: array<string, int|float>}|null 종류별 다통화 (규칙 통화 끝자리가 없으면 null)
     */
    public static function convertLine(array $saleDiscounts, array $rules, array $currencySnapshot, CurrencyConversionService $currency): ?array
    {
        $base = (string) ($currencySnapshot['base_currency'] ?? $currency->getDefaultCurrency());
        $roundingByRule = [];
        foreach ($rules as $rule) {
            if (! is_array($rule) || ! isset($rule['kind'], $rule['rule_id']) || ! is_array($rule['rounding'] ?? null)) {
                continue;
            }
            $foreign = array_filter(
                $rule['rounding'],
                fn ($setting, $code) => $code !== $base && is_array($setting) && isset($setting['unit']),
                ARRAY_FILTER_USE_BOTH
            );
            if ($foreign !== []) {
                $roundingByRule[$rule['kind'].':'.(int) $rule['rule_id']] = $foreign;
            }
        }

        $used = array_filter($saleDiscounts, fn ($e) => is_array($e) && isset($roundingByRule[($e['kind'] ?? '').':'.(int) ($e['rule_id'] ?? 0)]));
        if ($used === []) {
            return null;
        }

        $result = ['timesale' => [], 'exhibition' => [], 'grade' => [], 'sale' => []];
        foreach ($saleDiscounts as $entry) {
            if (! is_array($entry) || (float) ($entry['amount'] ?? 0) <= 0) {
                continue;
            }
            $kind = (string) ($entry['kind'] ?? '');
            $converted = $currency->convertToMultiCurrencyWithSnapshot(BaseMoney::tidy($entry['amount']), $currencySnapshot);
            foreach ($roundingByRule[$kind.':'.(int) ($entry['rule_id'] ?? 0)] ?? [] as $code => $setting) {
                if (isset($converted[$code])) {
                    $converted[$code] = $currency->applyRounding((float) $converted[$code], (string) $setting['unit'], (string) ($setting['method'] ?? 'floor'));
                }
            }
            foreach ($converted as $code => $amount) {
                if (isset($result[$kind])) {
                    $result[$kind][$code] = ($result[$kind][$code] ?? 0) + $amount;
                }
                $result['sale'][$code] = ($result['sale'][$code] ?? 0) + $amount;
            }
        }

        // 할인이 없는 종류도 통화 키를 채운다 (종전 변환과 같은 모양)
        $zero = $currency->convertToMultiCurrencyWithSnapshot(0, $currencySnapshot);
        foreach ($result as $kind => $amounts) {
            $result[$kind] = array_map(fn ($v) => is_float($v) ? round($v, 4) : $v, $amounts + $zero);
        }

        return $result;
    }
}
