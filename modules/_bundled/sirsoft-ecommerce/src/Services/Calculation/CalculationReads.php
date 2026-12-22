<?php

namespace Modules\Sirsoft\Ecommerce\Services\Calculation;

use Closure;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;

/**
 * 계산에 쓰는 자료를 한 번만 읽게 하는 보관함.
 *
 * 계산기는 계산마다 새 보관함을 만들어 판매가 할인 공급자·쿠폰 판정이 같은 자료를 다시 읽지 않게 한다. 목록·상세 가격은
 * 상품 여러 개의 자료를 미리 채운 보관함 하나를 상품마다의 계산에 함께 넘긴다 — 상품 수가 늘어도 조회 수가 늘지 않는다.
 *
 * 값은 담는 시점의 것이다. 주문 생성처럼 지금 값이 필요한 계산에 앞 요청의 보관함을 넘기지 않는다.
 */
final class CalculationReads
{
    /** @var array<string, mixed> 키 → 읽은 값 (null 도 읽은 값이다) */
    private array $values = [];

    /** @var array<int, true> 이번 묶음에서 함께 읽을 상품 ID */
    private array $expectedProducts = [];

    /** @var array<int, array<string, mixed>> 상품 ID → 상품 사실 */
    private array $facts = [];

    /** @var array<int, ProductOption> 상품옵션 ID → 옵션 (상품·분류 관계 포함) */
    private array $options = [];

    /** @var array<int, string> 판정하며 만난 결제수단 조건의 결제수단 ID */
    private array $paymentMethodHints = [];

    /** @var array<int, int> 판정하며 만난, 지금 수량보다 큰 최소 수량 */
    private array $quantityHints = [];

    /** 수량 조건을 판정할 수량의 상한 (null 이면 실제 수량) */
    private ?int $conditionQuantityLimit = null;

    /** @var array<int, CouponIssue> 발급 ID → 발급 (쿠폰·적용 범위 관계 포함) */
    private array $couponIssues = [];

    /**
     * 값을 읽습니다 — 처음 한 번만 `$load` 를 부릅니다.
     *
     * 확장도 자기 키(확장 식별자로 시작)로 쓸 수 있다.
     *
     * @param  string  $key  키
     * @param  Closure  $load  읽기 `fn (): mixed`
     * @return mixed 값
     */
    public function remember(string $key, Closure $load): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            $this->values[$key] = $load();
        }

        return $this->values[$key];
    }

    /**
     * 이미 읽은 키인지 반환합니다.
     *
     * @param  string  $key  키
     * @return bool 읽었으면 true
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    /**
     * 할인 조건에 걸린 결제수단을 남깁니다 — 상품 상세가 「○○ 결제 시」 줄을 어느 결제수단으로 계산할지 안다.
     *
     * @param  array<int, string>  $methodIds  결제수단 ID
     * @return void 반환값 없음
     */
    public function hintPaymentMethods(array $methodIds): void
    {
        $this->paymentMethodHints = array_values(array_unique([...$this->paymentMethodHints, ...$methodIds]));
    }

    /**
     * 판정하며 만난 결제수단을 반환합니다.
     *
     * @return array<int, string> 결제수단 ID
     */
    public function paymentMethodHints(): array
    {
        return $this->paymentMethodHints;
    }

    /**
     * 지금 수량보다 큰 최소 수량 조건을 남깁니다 — 상품 상세가 「N개 구매 시」 줄을 몇 개로 계산할지 안다.
     *
     * @param  int  $quantity  최소 수량
     * @return void 반환값 없음
     */
    public function hintQuantity(int $quantity): void
    {
        $this->quantityHints[$quantity] = $quantity;
    }

    /**
     * 판정하며 만난 최소 수량을 작은 것부터 반환합니다.
     *
     * @return array<int, int> 최소 수량
     */
    public function quantityHints(): array
    {
        $hints = array_values($this->quantityHints);
        sort($hints);

        return $hints;
    }

    /**
     * 수량 조건을 이 수량까지만 산 것으로 판정하게 합니다 — 같은 수량에서 수량 조건 할인이 있을 때와 없을 때를 견준다.
     *
     * @param  int|null  $quantity  상한 (null 이면 실제 수량)
     * @return void 반환값 없음
     */
    public function limitConditionQuantity(?int $quantity): void
    {
        $this->conditionQuantityLimit = $quantity;
    }

    /**
     * 수량 조건을 판정할 수량을 반환합니다.
     *
     * @param  int  $quantity  실제 수량
     * @return int 판정할 수량
     */
    public function conditionQuantity(int $quantity): int
    {
        return $this->conditionQuantityLimit === null ? $quantity : min($quantity, $this->conditionQuantityLimit);
    }

    /**
     * 함께 계산할 상품을 알립니다 — 상품별 자료를 처음 읽을 때 이 상품들을 한 번에 읽는다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @return void 반환값 없음
     */
    public function expectProducts(array $productIds): void
    {
        foreach ($productIds as $productId) {
            if ((int) $productId > 0) {
                $this->expectedProducts[(int) $productId] = true;
            }
        }
    }

    /**
     * 함께 계산할 상품 ID 를 반환합니다.
     *
     * @return array<int, int> 상품 ID
     */
    public function expectedProductIds(): array
    {
        return array_keys($this->expectedProducts);
    }

    /**
     * 상품 사실을 읽습니다 — 없는 상품이 있으면 함께 계산할 상품까지 한 번에 읽는다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  Closure  $load  읽기 `fn (array $ids): array<int, array>`
     * @return array<int, array<string, mixed>> 상품 ID → 사실 (지워진 상품은 빠진다)
     */
    public function facts(array $productIds, Closure $load): array
    {
        $wanted = array_fill_keys(array_map('intval', $productIds), true);
        if (array_diff_key($wanted, $this->facts) !== []) {
            $missing = array_keys(array_diff_key($wanted + $this->expectedProducts, $this->facts));
            $loaded = $load($missing);
            foreach ($missing as $productId) {
                $this->facts[$productId] = $loaded[$productId] ?? [];
            }
        }

        return array_filter(array_intersect_key($this->facts, $wanted), fn (array $facts) => $facts !== []);
    }

    /**
     * 상품 옵션을 담습니다 (product·product.categories 관계를 읽어 둔 것).
     *
     * @param  ProductOption  $option  옵션
     * @return void 반환값 없음
     */
    public function putOption(ProductOption $option): void
    {
        $this->options[(int) $option->id] = $option;
    }

    /**
     * 담아 둔 상품 옵션을 반환합니다.
     *
     * @param  int  $optionId  상품옵션 ID
     * @return ProductOption|null 옵션 (담지 않았으면 null)
     */
    public function option(int $optionId): ?ProductOption
    {
        return $this->options[$optionId] ?? null;
    }

    /**
     * 쿠폰 발급을 담습니다 (쿠폰·적용 범위 관계를 읽어 둔 것).
     *
     * @param  CouponIssue  $issue  발급
     * @return void 반환값 없음
     */
    public function putCouponIssue(CouponIssue $issue): void
    {
        $this->couponIssues[(int) $issue->id] = $issue;
    }

    /**
     * 담아 둔 쿠폰 발급을 반환합니다.
     *
     * @param  int  $issueId  발급 ID
     * @return CouponIssue|null 발급 (담지 않았으면 null)
     */
    public function couponIssue(int $issueId): ?CouponIssue
    {
        return $this->couponIssues[$issueId] ?? null;
    }
}
