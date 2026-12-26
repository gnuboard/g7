<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin\Concerns;

use Illuminate\Validation\Validator;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;

/**
 * 쿠폰 적용대상(상품/카테고리) 미선택 저장 차단 검증 trait
 *
 * target_scope 가 products/categories 인데 include 타입 대상이 0건이면 검증 오류를 추가합니다.
 * (exclude 만 있으면 적용 대상 공집합이라 무의미하므로 차단)
 * 주문금액·배송비 쿠폰은 전체 상품만 받습니다.
 */
trait ValidatesCouponTargetScope
{
    /**
     * target_scope 기준 적용대상 선택 필수 검증을 등록합니다.
     *
     * @param  Validator  $validator  검증기 인스턴스
     * @return void
     */
    protected function validateTargetScopeSelection(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $scope = $this->input('target_scope', CouponTargetScope::ALL->value);

            // 주문금액·배송비 쿠폰은 주문 전체에 걸린다 — 상품·분류를 골라도 계산에 쓰이지 않으므로 받지 않는다
            if (! $this->effectiveCouponTargetType()->supportsItemScope()) {
                if ($scope !== null && $scope !== CouponTargetScope::ALL->value) {
                    $validator->errors()->add(
                        'target_scope',
                        __('sirsoft-ecommerce::validation.coupon.target_scope_all_only')
                    );
                }

                return;
            }

            if ($scope === CouponTargetScope::PRODUCTS->value
                && ! $this->hasIncludeEntry($this->input('products', []))) {
                $validator->errors()->add(
                    'products',
                    __('sirsoft-ecommerce::validation.coupon.target_products_required')
                );
            }

            if ($scope === CouponTargetScope::CATEGORIES->value
                && ! $this->hasIncludeEntry($this->input('categories', []))) {
                $validator->errors()->add(
                    'categories',
                    __('sirsoft-ecommerce::validation.coupon.target_categories_required')
                );
            }
        });
    }

    /**
     * 이 요청이 끝난 뒤의 쿠폰 종류를 반환합니다. 수정에서 종류를 보내지 않았으면 저장된 종류다.
     *
     * @return CouponTargetType 쿠폰 종류
     */
    private function effectiveCouponTargetType(): CouponTargetType
    {
        $type = $this->input('target_type');
        if (is_string($type) && ($sent = CouponTargetType::tryFrom($type)) !== null) {
            return $sent;
        }

        $id = $this->route('id');

        return (is_numeric($id) ? app(CouponRepositoryInterface::class)->findById((int) $id)?->target_type : null)
            ?? CouponTargetType::PRODUCT_AMOUNT;
    }

    /**
     * 배열에 type=include 항목이 1건 이상 있는지 확인합니다.
     *
     * @param  mixed  $entries  products/categories 입력 배열
     * @return bool include 항목 존재 여부
     */
    private function hasIncludeEntry(mixed $entries): bool
    {
        if (! is_array($entries)) {
            return false;
        }

        foreach ($entries as $entry) {
            if (is_array($entry) && ($entry['type'] ?? null) === 'include') {
                return true;
            }
        }

        return false;
    }
}
