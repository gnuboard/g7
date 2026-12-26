<?php

namespace Modules\Sirsoft\Ecommerce\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;

/**
 * 상품이 분류(하위 분류 포함) 범위에 속하는지 검증하는 Custom Rule
 *
 * 분류 화면은 하위 분류의 상품까지 함께 보여 준다 — 「상품 순서」에 담을 수 있는 상품도 그 범위다.
 * 범위 판정은 공개 목록과 같은 {@see Category::selfAndDescendantIds()} 를 쓴다.
 */
class ProductInCategoryScope implements ValidationRule
{
    /** @var array<int, int>|null 분류 범위 ID (첫 검증 때 한 번 읽는다) */
    private ?array $scopeIds = null;

    /**
     * @param  int  $categoryId  기준 분류 ID
     */
    public function __construct(
        private int $categoryId,
    ) {}

    /**
     * 검증을 수행합니다.
     *
     * @param  string  $attribute  검증 대상 속성명
     * @param  mixed  $value  검증 대상 값 (상품 ID)
     * @param  Closure  $fail  실패 콜백
     * @return void 반환값 없음
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            return; // 형식 오류는 integer 규칙이 낸다
        }

        $this->scopeIds ??= Category::selfAndDescendantIds($this->categoryId);

        $inScope = Product::query()
            ->whereKey((int) $value)
            ->whereHas('categories', fn ($q) => $q->whereIn('ecommerce_product_categories.category_id', $this->scopeIds))
            ->exists();

        if (! $inScope) {
            $fail(__('sirsoft-ecommerce::validation.category_product_order.product_ids.in_scope'));
        }
    }
}
