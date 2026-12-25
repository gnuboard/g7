<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount;

use App\Support\LocalizedValue;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;

/**
 * 저장하려는 기획전·등급 할인으로 판매가가 0원이 되는 상품을 찾습니다.
 *
 * 등록 화면은 상품 판매가를 모르므로 서버가 저장 전에 찾아 알려 준다(타임세일은 화면이 판매가를 갖고 있어 스스로 판정한다).
 * 할인 하나만 놓고 상품 1개 값으로 본다 — 다른 할인과 겹쳐 0원이 되는 경우와 옵션 추가금액, 끝자리 처리는 보지 않는다.
 * 시기·회원·결제수단·최소 금액 조건은 언젠가 채워질 수 있어 판정에서 빼고, 대상·제외 상품만 가린다.
 */
class ZeroPriceDiscountChecker
{
    /** 이름을 돌려줄 최대 상품 수 — 넘으면 `has_more` */
    public const MAX_PRODUCTS = 100;

    /** 한 번에 읽는 상품 수 */
    private const CHUNK = 500;

    /**
     * @param  DiscountConditionEvaluator  $evaluator  조건 평가기
     * @param  SaleDiscountSourceRepositoryInterface  $sources  판매가 할인 원천 저장소
     */
    public function __construct(
        private readonly DiscountConditionEvaluator $evaluator,
        private readonly SaleDiscountSourceRepositoryInterface $sources,
    ) {}

    /**
     * 기획전 저장 값에서 0원이 되는 상품을 찾습니다.
     *
     * 묶음에 덮어쓰기가 있으면 그 할인으로, 없으면 기획전 기본 할인으로 본다.
     *
     * @param  array<string, mixed>|null  $discount  기획전 기본 할인
     * @param  array<int, array<string, mixed>>  $sections  구역
     * @return array{products: array<int, array{id: int, name: string}>, count: int, has_more: bool} 0원이 되는 상품
     */
    public function forExhibition(?array $discount, array $sections): array
    {
        $checks = [];
        foreach ($sections as $section) {
            $productIds = array_values(array_unique(array_map('intval', (array) ($section['product_ids'] ?? []))));
            $own = $section['discount'] ?? null;
            $applied = is_array($own) && ! empty($own['override']) ? $own : $discount;
            if ($productIds === [] || ! is_array($applied) || empty($applied['is_active'])) {
                continue;
            }
            foreach ((array) ($applied['rates'] ?? []) as $row) {
                $parsed = ExhibitionDiscount::parseRow($row);
                if ($parsed !== null) {
                    $checks[] = $this->check($parsed['discount_type'], $parsed['value'], $parsed['max_discount_amount'], $applied['conditions'] ?? null, $productIds);
                }
            }
        }

        return $this->find($checks, false);
    }

    /**
     * 등급 상시할인 규칙에서 0원이 되는 상품을 찾습니다.
     *
     * @param  array<int, array<string, mixed>>  $rules  상시할인 규칙
     * @return array{products: array<int, array{id: int, name: string}>, count: int, has_more: bool} 0원이 되는 상품
     */
    public function forGradeRules(array $rules): array
    {
        $checks = [];
        foreach ($rules as $rule) {
            if (($rule['is_active'] ?? true) == false) {
                continue;
            }
            $max = $rule['max_discount_amount'] ?? null;
            $checks[] = $this->check((string) ($rule['discount_type'] ?? 'rate'), (float) ($rule['discount_value'] ?? 0), $max !== null ? (float) $max : null, $rule['conditions'] ?? null, null);
        }

        return $this->find($checks, true);
    }

    /**
     * 할인 하나를 「판매가가 이 금액 이하면 0원」 조건으로 바꿉니다.
     *
     * @param  string  $type  rate · fixed
     * @param  float  $value  율(%)·1개당 정액
     * @param  float|null  $max  최대 할인액 (null·0 = 무제한)
     * @param  mixed  $conditions  공통 조건
     * @param  array<int, int>|null  $productIds  대상 상품 (null = 전체)
     * @return array{max_price: float|null, conditions: array<string, mixed>|null, product_ids: array<int, int>|null}|null 0원이 될 수 없는 할인이면 null
     */
    private function check(string $type, float $value, ?float $max, mixed $conditions, ?array $productIds): ?array
    {
        $conditions = is_array($conditions) ? $conditions : null;
        if ($value <= 0 || ($type !== 'fixed' && $value < 100)) {
            return null;
        }
        $limits = array_filter([
            $type === 'fixed' ? $value : null,
            $max,
            isset($conditions['max_discount_per_order']) ? (float) $conditions['max_discount_per_order'] : null,
            isset($conditions['max_discount_per_member_month']) ? (float) $conditions['max_discount_per_member_month'] : null,
        ], fn ($limit) => $limit !== null && $limit > 0);

        return ['max_price' => $limits === [] ? null : (float) min($limits), 'conditions' => $conditions, 'product_ids' => $productIds];
    }

    /**
     * 조건에 걸리는 상품을 모읍니다.
     *
     * @param  array<int, array{max_price: float|null, conditions: array<string, mixed>|null, product_ids: array<int, int>|null}|null>  $checks  판정 조건
     * @param  bool  $gradeDiscountOnly  등급 할인에서 빠지는 상품은 뺄지
     * @return array{products: array<int, array{id: int, name: string}>, count: int, has_more: bool} 0원이 되는 상품
     */
    private function find(array $checks, bool $gradeDiscountOnly): array
    {
        $found = [];
        foreach (array_filter($checks) as $check) {
            $afterId = 0;
            do {
                $products = $this->sources->productsPricedUpTo($check['max_price'], $check['product_ids'], $gradeDiscountOnly, $afterId, self::CHUNK);
                $facts = $check['conditions'] === null ? [] : $this->evaluator->loadFacts($products->pluck('id')->all());
                foreach ($products as $product) {
                    $id = (int) $product->id;
                    $afterId = $id;
                    if (isset($found[$id]) || ! $this->evaluator->matchesProduct($check['conditions'], $facts[$id] ?? ['product_id' => $id])) {
                        continue;
                    }
                    if (count($found) >= self::MAX_PRODUCTS) {
                        return $this->result($found, true);
                    }
                    $found[$id] = ['id' => $id, 'name' => (string) (LocalizedValue::pick($product->name) ?? $product->product_code ?? '#'.$id)];
                }
            } while ($products->count() === self::CHUNK);
        }

        return $this->result($found, false);
    }

    /**
     * 응답 모양으로 바꿉니다.
     *
     * @param  array<int, array{id: int, name: string}>  $found  찾은 상품
     * @param  bool  $hasMore  더 있는지
     * @return array{products: array<int, array{id: int, name: string}>, count: int, has_more: bool} 결과
     */
    private function result(array $found, bool $hasMore): array
    {
        return ['products' => array_values($found), 'count' => count($found), 'has_more' => $hasMore];
    }
}
