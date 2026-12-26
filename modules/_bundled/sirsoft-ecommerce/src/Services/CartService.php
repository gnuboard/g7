<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Extension\HookManager;
use App\Support\LocalizedValue;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\CartWithCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Enums\OrderOptionSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\CartOperationException;
use Modules\Sirsoft\Ecommerce\Exceptions\CartQuantityLimitException;
use Modules\Sirsoft\Ecommerce\Exceptions\CartUnavailableException;
use Modules\Sirsoft\Ecommerce\Exceptions\OrderProcessingException;
use Modules\Sirsoft\Ecommerce\Http\Middleware\ResolveShippingCountry;
use Modules\Sirsoft\Ecommerce\Models\Cart;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CartRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\GuestPurchasePolicy;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;
use Modules\Sirsoft\Ecommerce\Traits\ReappliesPermissionScope;

/**
 * 장바구니 서비스
 */
class CartService
{
    use ReappliesPermissionScope;

    /**
     * 상위 데이터 삭제 정리에서 한 번에 지우는 장바구니 행 ID 수
     */
    private const PURGE_CHUNK_SIZE = 1000;

    /**
     * CartService 생성자
     *
     * @param  CartRepositoryInterface  $cartRepository  장바구니 리포지토리
     * @param  ProductOptionRepositoryInterface  $productOptionRepository  상품 옵션 리포지토리
     * @param  OrderCalculationService  $orderCalculationService  주문 금액 계산 서비스
     * @param  OrderRepositoryInterface  $orderRepository  주문 리포지토리
     * @param  ProductRepositoryInterface  $productRepository  상품 리포지토리
     * @param  AdditionalOptionSelectionService  $additionalOptionSelectionService  추가 옵션 선택 서비스
     * @param  UserRepositoryInterface|null  $userRepository  코어 사용자 리포지토리 (관리자 목록 회원 필터 uuid 해석 — 비우면 늦게 해석)
     */
    public function __construct(
        protected CartRepositoryInterface $cartRepository,
        protected ProductOptionRepositoryInterface $productOptionRepository,
        protected OrderCalculationService $orderCalculationService,
        protected OrderRepositoryInterface $orderRepository,
        protected ProductRepositoryInterface $productRepository,
        protected AdditionalOptionSelectionService $additionalOptionSelectionService,
        protected ?UserRepositoryInterface $userRepository = null,
    ) {}

    /**
     * 코어 사용자 리포지토리를 늦게 해석합니다. (기존 6인수 생성 호출부 호환)
     *
     * @return UserRepositoryInterface 코어 사용자 리포지토리
     */
    private function users(): UserRepositoryInterface
    {
        return $this->userRepository ??= app(UserRepositoryInterface::class);
    }

    /**
     * cart_key 발급 (비회원용)
     *
     * 중복되지 않는 유일한 키를 생성합니다.
     *
     * @return string 발급된 cart_key
     */
    public function issueCartKey(): string
    {
        do {
            $cartKey = 'ck_'.Str::random(32);
        } while ($this->cartRepository->existsByCartKey($cartKey));

        return $cartKey;
    }

    /**
     * 장바구니 조회
     *
     * @param  int|null  $userId  회원 ID (null이면 비회원)
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @return Collection 장바구니 아이템 컬렉션
     */
    public function getCart(?int $userId, ?string $cartKey): Collection
    {
        HookManager::doAction('sirsoft-ecommerce.cart.before_list', $userId, $cartKey);

        if ($userId !== null) {
            $items = $this->cartRepository->findByUserId($userId);
        } elseif ($cartKey !== null) {
            $items = $this->cartRepository->findByCartKeyWithoutUser($cartKey);
        } else {
            $items = new Collection;
        }

        $items = HookManager::applyFilters('sirsoft-ecommerce.cart.filter_list_result', $items, $userId, $cartKey);

        HookManager::doAction('sirsoft-ecommerce.cart.after_list', $items, $userId, $cartKey);

        return $items;
    }

    /**
     * 장바구니 조회 + 주문 계산 결과
     *
     * 장바구니 목록과 함께 가격 정보(소계, 할인, 배송비 등)를 계산하여 반환합니다.
     * 쿠폰/마일리지 적용 전 단계에서도 기본 가격 정보를 확인할 수 있습니다.
     *
     * @param  int|null  $userId  회원 ID (null이면 비회원)
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @param  array  $couponIssueIds  적용할 쿠폰 발급 ID 배열 (선택)
     * @param  int  $usePoints  사용할 마일리지 (선택)
     * @param  array|null  $selectedCartIds  계산에 포함할 장바구니 ID 배열
     *                                       - null: 전체 상품 계산 (기존 동작)
     *                                       - []: 빈 배열 → 계산 생략
     *                                       - [1,2,3]: 해당 ID 상품만 계산
     * @return CartWithCalculationResult 장바구니 목록 + 계산 결과
     */
    public function getCartWithCalculation(
        ?int $userId,
        ?string $cartKey,
        array $couponIssueIds = [],
        int $usePoints = 0,
        ?array $selectedCartIds = null
    ): CartWithCalculationResult {
        // 운영자가 비회원 장바구니를 껐으면 끄기 전에 담아 둔 것도 보이지 않는다(로그인하면 회원 장바구니로 합쳐진다)
        if ($userId === null && ! GuestPurchasePolicy::cartAllowed()) {
            return new CartWithCalculationResult(items: new Collection, calculation: new OrderCalculationResult);
        }

        // 장바구니 목록 조회
        $items = $this->getCart($userId, $cartKey);

        // selected_ids 파라미터 처리
        $itemsForCalculation = $items;

        if ($selectedCartIds !== null) {
            // 파라미터가 명시적으로 전달된 경우
            if (empty($selectedCartIds)) {
                // 빈 배열이면 계산 생략 (선택된 상품 없음)
                return new CartWithCalculationResult(
                    items: $items,
                    calculation: new OrderCalculationResult
                );
            }

            // 전달된 ID로 필터링
            $itemsForCalculation = $items->filter(function ($cart) use ($selectedCartIds) {
                return in_array($cart->id, $selectedCartIds);
            });

            // 필터 결과가 비어있으면 빈 계산 결과 반환
            if ($itemsForCalculation->isEmpty()) {
                return new CartWithCalculationResult(
                    items: $items,
                    calculation: new OrderCalculationResult
                );
            }
        }
        // selectedCartIds가 null이면 전체 상품 계산 (기존 동작 유지)

        // 비정상 항목(판매중지/품절/출시예정/전시중지) 합계 제외 (U13②/U4 빈 안전망).
        // 응답 items 에는 남기되(2-f 플래그로 구분) 합계 계산에서만 제외한다.
        // 지금 등급으로 살 수 없는 줄도 같은 방식으로 뺀다 —
        // 선택 id 없이 받는 첫 조회와 선택 목록에 그 줄이 남은 경우에도 합계가 주문될 줄만 센다.
        $eligibility = app(PurchaseEligibilityService::class);
        $itemsForCalculation = $itemsForCalculation->filter(
            fn ($cart) => $cart->product && $cart->product->isPurchasable()
                && (! $cart->productOption || $cart->productOption->is_active)
                && $eligibility->gradeAllows($cart->product, $userId)
        );

        // 비정상 항목 제외 후 계산 대상이 없으면 빈 계산 결과 반환
        if ($itemsForCalculation->isEmpty()) {
            return new CartWithCalculationResult(
                items: $items,
                calculation: new OrderCalculationResult
            );
        }

        // 장바구니 아이템을 CalculationItem으로 변환
        $calculationItems = $itemsForCalculation->map(function ($cart) {
            return new CalculationItem(
                productId: $cart->product_id,
                productOptionId: $cart->product_option_id,
                quantity: $cart->quantity,
                cartId: $cart->id,
                additionalOptionSelections: $cart->additional_option_selections,
            );
        })->all();

        // 주문 계산 실행
        // 배송국가는 요청별 결정값(ResolveShippingCountry: 헤더 X-Shipping-Country > 저장국가 > GeoIP > 기본국가)을
        // 사용한다. 미전달 시 OrderCalculationService 가 'KR' 로 폴백해 장바구니 배송비가 항상 국내가로 계산되는
        // 회귀를 막는다(selected_shipping_country 표시와 배송비 계산 국가 일치). 우편번호 없는 미리보기이므로
        // 국가만으로 해당 국가 배송비를 산정한다(도서산간/주별 세부 차등은 결제 단계 주소 입력 시 반영).
        // 회원 ID 를 넘겨야 등급 상시할인·등급 전용 판정이 주문서와 같아진다.
        $calculationInput = new CalculationInput(
            items: $calculationItems,
            couponIssueIds: $couponIssueIds,
            usePoints: $usePoints,
            shippingAddress: new ShippingAddress(countryCode: ResolveShippingCountry::getCountry()),
            userId: $userId,
            device: DiscountContext::requestDevice(),
        );

        $calculationResult = $this->orderCalculationService->calculate($calculationInput);
        $this->markPriceChanges(array_values($itemsForCalculation->all()), $calculationResult->items);

        return new CartWithCalculationResult(
            items: $items,
            calculation: $calculationResult
        );
    }

    /**
     * 장바구니 담기 (동일 옵션 존재 시 수량 증가)
     *
     * @param  array  $data  장바구니 데이터 {product_id, product_option_id, quantity, user_id?, cart_key?}
     * @return Cart 생성/수정된 장바구니 아이템
     */
    private function addToCart(array $data): Cart
    {
        HookManager::doAction('sirsoft-ecommerce.cart.before_add', $data);

        $data = HookManager::applyFilters('sirsoft-ecommerce.cart.filter_add_data', $data);

        // 추가옵션 선택 검증·정규화 (서버 SSoT — D9/D12)
        $additionalSelections = $this->additionalOptionSelectionService->validateAndNormalize(
            $data['product_id'],
            $data['additional_option_selections'] ?? null
        );
        $selectionHash = Cart::normalizeAdditionalOptionSelectionHash($additionalSelections);

        // 동일 옵션 + 동일 추가옵션 조합 존재 여부 확인 (합산 판정에 추가옵션 해시 포함 — D3)
        $existingItem = null;
        $candidates = collect();
        if (! empty($data['user_id'])) {
            $candidates = $this->cartRepository->findAllByUserAndOption(
                $data['user_id'],
                $data['product_option_id']
            );
        } elseif (! empty($data['cart_key'])) {
            $candidates = $this->cartRepository->findAllByCartKeyAndOption(
                $data['cart_key'],
                $data['product_option_id']
            );
        }
        $existingItem = $candidates->first(
            fn ($cart) => $cart->getAdditionalOptionSelectionHash() === $selectionHash
        );

        // 판매상태 검증 (판매중지/품절/출시예정/전시중지 차단 — 재고보다 우선)
        $this->validatePurchasable($data['product_option_id']);

        // 재고 검증 (기존 수량 + 추가 수량)
        $currentQuantity = $existingItem ? $existingItem->quantity : 0;
        $this->validateStock($data['product_option_id'], $data['quantity'] ?? 1, $currentQuantity);

        // 장바구니 수량 상한 — 필드 규칙은 이번 요청분만 보므로 누적 합산은 여기서 판정한다
        $this->validateCartQuantityLimit($currentQuantity + (int) ($data['quantity'] ?? 1));

        // 구매수량 한도 — 담기 경로에서도 상품 정책(min/max_purchase_qty)을 강제한다
        $this->validatePurchaseQuantityLimit(
            (int) $data['product_id'],
            $this->cartRepository->sumQuantityByProduct(
                (int) $data['product_id'],
                $data['user_id'] ?? null,
                $data['cart_key'] ?? null,
                $existingItem?->id
            ) + $currentQuantity + (int) ($data['quantity'] ?? 1)
        );

        $cart = DB::transaction(function () use ($data, $existingItem, $additionalSelections) {
            if ($existingItem) {
                // 동일 옵션 + 동일 추가옵션 조합 존재: 수량 증가
                return $this->cartRepository->update($existingItem, [
                    'quantity' => $existingItem->quantity + ($data['quantity'] ?? 1),
                ]);
            }

            // 새 아이템 생성
            return $this->cartRepository->create([
                'cart_key' => $data['cart_key'] ?? null,
                'user_id' => $data['user_id'] ?? null,
                'product_id' => $data['product_id'],
                'product_option_id' => $data['product_option_id'],
                'additional_option_selections' => ! empty($additionalSelections) ? $additionalSelections : null,
                'quantity' => $data['quantity'] ?? 1,
            ]);
        });

        if (! $existingItem) {
            $this->recordQuotedUnitPrices(collect([$cart]), isset($data['user_id']) ? (int) $data['user_id'] : null);
        }

        HookManager::doAction('sirsoft-ecommerce.cart.after_add', $cart, $data);

        return $cart;
    }

    /**
     * 판매가 할인 뒤 단가 = (소계 − 판매가 할인) ÷ 수량.
     *
     * @param  ItemCalculation  $item  계산 줄
     * @return int|float 단가 (기준 통화 최소 단위 아래는 버린다)
     */
    private function saleUnitPriceOf($item): int|float
    {
        return $item->quantity > 0 ? BaseMoney::forBaseCurrency()->floor(max(0, $item->subtotal - $item->saleDiscountAmount) / $item->quantity) : 0;
    }

    /**
     * 장바구니 줄에 담을 때 단가를 기록합니다. 실패해도 담기는 막지 않는다.
     *
     * @param  \Illuminate\Support\Collection  $carts  장바구니 줄
     * @param  int|null  $userId  회원 ID
     * @return void 반환값 없음
     */
    public function recordQuotedUnitPrices(\Illuminate\Support\Collection $carts, ?int $userId): void
    {
        $carts = $carts->filter(fn ($c) => $c instanceof Cart)->values();
        if ($carts->isEmpty()) {
            return;
        }
        try {
            $result = $this->orderCalculationService->calculate(new CalculationInput(
                items: $carts->map(fn (Cart $c) => new CalculationItem(
                    productId: $c->product_id,
                    productOptionId: $c->product_option_id,
                    quantity: $c->quantity,
                    cartId: $c->id,
                    additionalOptionSelections: $c->additional_option_selections,
                ))->all(),
                shippingAddress: new ShippingAddress(countryCode: ResolveShippingCountry::getCountry()),
                userId: $userId,
                device: DiscountContext::requestDevice(),
            ));
        } catch (\Throwable $e) {
            Log::warning('장바구니 담을 때 단가 기록 실패', ['error' => $e->getMessage()]);

            return;
        }
        $prices = [];
        foreach ($carts as $i => $cart) {
            $item = $result->items[$i] ?? null;
            if ($item !== null && $item->productOptionId === (int) $cart->product_option_id) {
                $prices[$cart->id] = $this->saleUnitPriceOf($item);
            }
        }
        $this->cartRepository->updateQuotedUnitPrices($prices);
    }

    /**
     * 담을 때 단가와 지금 단가를 비교하고, 붙은 판매가 할인 줄을 함께 줄에 표시값으로 답니다. 기록이 없던 줄은 지금 단가를 기록한다.
     *
     * @param  array<int, Cart>  $carts  계산한 장바구니 줄 (계산 입력 순서)
     * @param  array  $items  계산 결과 줄
     * @return void 반환값 없음
     */
    private function markPriceChanges(array $carts, array $items): void
    {
        $missing = [];
        foreach ($carts as $i => $cart) {
            $item = $items[$i] ?? null;
            if ($item === null || $item->productOptionId !== (int) $cart->product_option_id) {
                continue;
            }
            $cart->saleDiscountLines = $item->saleDiscounts;
            $now = $this->saleUnitPriceOf($item);
            if ($cart->quoted_unit_price === null) {
                $missing[$cart->id] = $now;

                continue;
            }
            $quoted = BaseMoney::tidy($cart->quoted_unit_price);
            if ((float) $quoted !== (float) $now) {
                $cart->priceChange = ['from' => $quoted, 'to' => $now];
            }
        }
        if ($missing !== []) {
            $this->cartRepository->updateQuotedUnitPrices($missing);
        }
    }

    /**
     * 장바구니 일괄 담기
     *
     * 하나의 상품에 대해 여러 옵션 조합을 한 번에 장바구니에 담습니다.
     * product_option_id가 없는 경우(옵션 없는 상품)는 기본 옵션을 자동 조회합니다.
     *
     * @param  array  $data  {product_id, items: [{product_option_id?, quantity}], user_id?, cart_key?}
     * @return array{items: array<Cart>, cart_count: int} 추가된 아이템 목록과 장바구니 총 수량
     */
    public function bulkAddToCart(array $data): array
    {
        $productId = $data['product_id'];
        $userId = $data['user_id'] ?? null;
        $cartKey = $data['cart_key'] ?? null;

        // 상품의 전체 옵션 목록 조회
        $productOptions = $this->productOptionRepository->getByProductId($productId);

        // 상품당 총수량(기존 장바구니 + 이번 요청) 기준 최소/최대 구매수량 검증 (A25, 1차 방어선)
        $requestedTotal = array_sum(array_map(
            fn ($item) => max(1, (int) ($item['quantity'] ?? 1)),
            $data['items']
        ));
        $existingTotal = $this->cartRepository->sumQuantityByProduct($productId, $userId, $cartKey);
        $this->validatePurchaseQuantityLimit($productId, $existingTotal + $requestedTotal);

        $addedItems = [];

        foreach ($data['items'] as $item) {
            $requestedOptionId = $item['product_option_id'] ?? null;
            $quantity = $item['quantity'] ?? 1;

            // 옵션 ID 기반 식별. 상품 소속 옵션 집합 내에서만 조회해 임의 옵션 주입을 차단
            if (! empty($requestedOptionId)) {
                $matchedOption = $productOptions->firstWhere('id', (int) $requestedOptionId);

                if (! $matchedOption) {
                    throw new CartOperationException('option_not_found');
                }

                $productOptionId = $matchedOption->id;
            } else {
                // 옵션을 지정하지 않은 담기: 판매 중인(활성) 옵션 중 첫 번째를 쓴다. 옵션 행이 없거나
                // 전부 비활성이면 구매할 수 있는 옵션이 없는 상품이므로 422 로 거절한다.
                $defaultOption = $productOptions->first(fn ($option) => (bool) $option->is_active);
                if (! $defaultOption) {
                    throw new CartOperationException('no_purchasable_option');
                }
                $productOptionId = $defaultOption->id;
            }

            $cart = $this->addToCart([
                'product_id' => $productId,
                'product_option_id' => $productOptionId,
                'quantity' => $quantity,
                'user_id' => $userId,
                'cart_key' => $cartKey,
                'additional_option_selections' => $item['additional_option_selections'] ?? null,
            ]);

            $addedItems[] = $cart;
        }

        $cartCount = $this->getItemCount($userId, $cartKey);

        return [
            'items' => $addedItems,
            'cart_count' => $cartCount,
        ];
    }

    /**
     * 수량 변경
     *
     * @param  int  $cartId  장바구니 ID
     * @param  int  $quantity  변경할 수량
     * @param  int|null  $userId  회원 ID (권한 확인용)
     * @param  string|null  $cartKey  비회원 장바구니 키 (권한 확인용)
     * @return Cart 수정된 장바구니 아이템
     *
     * @throws \Exception 권한 없음 또는 아이템 없음
     */
    public function updateQuantity(int $cartId, int $quantity, ?int $userId, ?string $cartKey): Cart
    {
        $cart = $this->cartRepository->find($cartId);

        if (! $cart) {
            throw new CartOperationException('item_not_found');
        }

        // 권한 확인
        if (! $this->hasAccessToCart($cart, $userId, $cartKey)) {
            throw new CartOperationException('access_denied');
        }

        // 판매상태 검증 (판매중지/품절/출시예정/전시중지 차단)
        $this->validatePurchasable($cart->product_option_id);

        // 재고 검증 (변경 요청 수량)
        $this->validateStock($cart->product_option_id, $quantity, 0);

        // 상품당 총수량(동일 product 다른 라인 + 변경 후 이 라인) 기준 구매수량 한도 검증 (A25, 우회 차단)
        $otherLinesTotal = $this->cartRepository->sumQuantityByProduct(
            $cart->product_id,
            $userId,
            $cartKey,
            $cart->id
        );
        $this->validatePurchaseQuantityLimit($cart->product_id, $otherLinesTotal + $quantity);

        HookManager::doAction('sirsoft-ecommerce.cart.before_update_quantity', $cart, $quantity);

        $cart = DB::transaction(function () use ($cart, $quantity) {
            return $this->cartRepository->update($cart, ['quantity' => $quantity]);
        });

        HookManager::doAction('sirsoft-ecommerce.cart.after_update_quantity', $cart, $quantity);

        return $cart;
    }

    /**
     * 옵션 변경 (수량 포함)
     *
     * @param  int  $cartId  장바구니 ID
     * @param  int  $newProductOptionId  새 상품 옵션 ID
     * @param  int  $quantity  수량
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @param  array|null  $additionalOptionSelections  새 추가옵션 선택 (null이면 기존 선택 유지)
     * @return Cart 수정된 장바구니 아이템
     *
     * @throws \Exception
     */
    public function changeOption(int $cartId, int $newProductOptionId, int $quantity, ?int $userId, ?string $cartKey, ?array $additionalOptionSelections = null): Cart
    {
        $cart = $this->cartRepository->find($cartId);

        if (! $cart) {
            throw new CartOperationException('item_not_found');
        }

        if (! $this->hasAccessToCart($cart, $userId, $cartKey)) {
            throw new CartOperationException('access_denied');
        }

        // 동일 상품 옵션 검증 (다른 상품의 옵션으로 변경 불가)
        $this->validateSameProduct($cart, $newProductOptionId);

        // 판매상태 검증 (판매중지/품절/출시예정/전시중지 차단)
        $this->validatePurchasable($newProductOptionId);

        // 추가옵션: 미전달 시 기존 선택 유지, 전달 시 검증·정규화 (서버 SSoT — D3/D9/D12)
        $newSelections = $additionalOptionSelections === null
            ? ($cart->additional_option_selections ?? [])
            : $this->additionalOptionSelectionService->validateAndNormalize($cart->product_id, $additionalOptionSelections);
        $newSelectionHash = Cart::normalizeAdditionalOptionSelectionHash($newSelections);

        // 변경하려는 (옵션 + 추가옵션 조합)이 이미 장바구니에 있는지 확인 (재고 검증 전에 확인 — D3)
        $candidates = collect();
        if ($userId !== null) {
            $candidates = $this->cartRepository->findAllByUserAndOption($userId, $newProductOptionId);
        } elseif ($cartKey !== null) {
            $candidates = $this->cartRepository->findAllByCartKeyAndOption($cartKey, $newProductOptionId);
        }
        $existingItem = $candidates->first(
            fn ($candidate) => $candidate->id !== $cart->id
                && $candidate->getAdditionalOptionSelectionHash() === $newSelectionHash
        );

        // 재고 검증 (합산된 수량 기준)
        if ($existingItem) {
            $this->validateStock($newProductOptionId, $quantity, $existingItem->quantity);
        } else {
            $this->validateStock($newProductOptionId, $quantity, 0);
        }

        // 장바구니 수량 상한 (합산 기준)
        $this->validateCartQuantityLimit($quantity + ($existingItem?->quantity ?? 0));

        // 구매수량 한도 — 사용자가 명시적으로 조작하는 경로이므로 예외로 차단한다
        $this->validatePurchaseQuantityLimit(
            (int) $cart->product_id,
            $this->cartRepository->sumQuantityByProduct((int) $cart->product_id, $userId, $cartKey, $cart->id)
                - ($existingItem?->quantity ?? 0)
                + $quantity + ($existingItem?->quantity ?? 0)
        );

        HookManager::doAction('sirsoft-ecommerce.cart.before_change_option', $cart, $newProductOptionId, $quantity);

        $cart = DB::transaction(function () use ($cart, $newProductOptionId, $quantity, $existingItem, $newSelections) {
            if ($existingItem) {
                // 이미 존재(동일 옵션+추가옵션 조합)하면 수량 합산 후 기존 아이템 삭제
                $this->cartRepository->update($existingItem, [
                    'quantity' => $existingItem->quantity + $quantity,
                ]);
                $this->cartRepository->delete($cart);

                return $existingItem->fresh();
            }

            // 옵션·수량·추가옵션 변경
            return $this->cartRepository->update($cart, [
                'product_option_id' => $newProductOptionId,
                'quantity' => $quantity,
                'additional_option_selections' => ! empty($newSelections) ? $newSelections : null,
            ]);
        });

        HookManager::doAction('sirsoft-ecommerce.cart.after_change_option', $cart, $newProductOptionId, $quantity);

        return $cart;
    }

    /**
     * 단일 삭제
     *
     * @param  int  $cartId  장바구니 ID
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @return bool 삭제 성공 여부
     *
     * @throws \Exception
     */
    public function deleteItem(int $cartId, ?int $userId, ?string $cartKey): bool
    {
        $cart = $this->cartRepository->find($cartId);

        if (! $cart) {
            throw new CartOperationException('item_not_found');
        }

        if (! $this->hasAccessToCart($cart, $userId, $cartKey)) {
            throw new CartOperationException('access_denied');
        }

        HookManager::doAction('sirsoft-ecommerce.cart.before_delete', $cart);

        $result = DB::transaction(function () use ($cart) {
            return $this->cartRepository->delete($cart);
        });

        HookManager::doAction('sirsoft-ecommerce.cart.after_delete', $cartId);

        return $result;
    }

    /**
     * 선택 삭제
     *
     * @param  array  $ids  장바구니 ID 배열
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @return int 삭제된 개수
     */
    public function deleteItems(array $ids, ?int $userId, ?string $cartKey): int
    {
        HookManager::doAction('sirsoft-ecommerce.cart.before_delete_multiple', $ids);

        $deletedCount = DB::transaction(function () use ($ids, $userId, $cartKey) {
            $items = $this->cartRepository->findByIds($ids);

            // 권한 있는 아이템만 필터링
            $authorizedIds = $items->filter(function ($item) use ($userId, $cartKey) {
                return $this->hasAccessToCart($item, $userId, $cartKey);
            })->pluck('id')->toArray();

            if (empty($authorizedIds)) {
                return 0;
            }

            return $this->cartRepository->deleteByIds($authorizedIds);
        });

        HookManager::doAction('sirsoft-ecommerce.cart.after_delete_multiple', $ids, $deletedCount);

        return $deletedCount;
    }

    /**
     * 회원의 장바구니를 모두 지웁니다 (회원 삭제 정리 — 소유자 판정 없음).
     *
     * @param  int  $userId  회원 ID
     * @return int 삭제된 개수
     */
    public function purgeForUser(int $userId): int
    {
        return $this->purgeItems($this->cartRepository->getIdsByUserId($userId));
    }

    /**
     * 상품을 담은 장바구니 행을 소유자와 무관하게 모두 지웁니다 (상품 삭제 정리).
     *
     * @param  int  $productId  상품 ID
     * @return int 삭제된 개수
     */
    public function purgeForProduct(int $productId): int
    {
        return $this->purgeItems($this->cartRepository->getIdsByProductId($productId));
    }

    /**
     * 상품 옵션들을 담은 장바구니 행을 소유자와 무관하게 모두 지웁니다 (옵션 삭제 정리).
     *
     * @param  array<int, int>  $productOptionIds  지워질 상품 옵션 ID 목록
     * @return int 삭제된 개수
     */
    public function purgeForProductOptions(array $productOptionIds): int
    {
        return $this->purgeItems($this->cartRepository->getIdsByProductOptionIds($productOptionIds));
    }

    /**
     * 상위 데이터(회원·상품·옵션) 삭제에 딸린 장바구니 행을 지웁니다.
     *
     * 선택 삭제와 같은 `before_delete_multiple` / `after_delete_multiple` 훅을 낸다 — 사용자 활동 로그를 남기는
     * 단건·전체 삭제 훅은 쓰지 않는다(삭제 주체가 장바구니 주인이 아니다). 대상이 없으면 훅도 내지 않는다.
     *
     * 인기 상품 하나를 수많은 회원이 담아 둘 수 있어 ID 를 {@see self::PURGE_CHUNK_SIZE} 건씩 나눠 지운다 —
     * 한 번의 `whereIn` 이 바인딩 한도를 넘지 않게 하고, 훅 리스너도 청크마다 한정된 ID 목록만 받는다.
     * 훅 한 쌍은 청크마다 한 번씩 난다.
     *
     * @param  array<int, int>  $ids  장바구니 행 ID 목록
     * @return int 삭제된 개수
     */
    private function purgeItems(array $ids): int
    {
        $deletedCount = 0;

        foreach (array_chunk($ids, self::PURGE_CHUNK_SIZE) as $chunkIds) {
            HookManager::doAction('sirsoft-ecommerce.cart.before_delete_multiple', $chunkIds);

            $chunkDeleted = DB::transaction(fn () => $this->cartRepository->deleteByIds($chunkIds));

            HookManager::doAction('sirsoft-ecommerce.cart.after_delete_multiple', $chunkIds, $chunkDeleted);

            $deletedCount += $chunkDeleted;
        }

        return $deletedCount;
    }

    /**
     * 비회원 장바구니를 회원 계정으로 병합
     *
     * @param  string  $cartKey  비회원 cart_key
     * @param  int  $userId  로그인한 회원 ID
     * @return int 병합된 아이템 수
     */
    public function mergeGuestCartToUser(string $cartKey, int $userId): int
    {
        HookManager::doAction('sirsoft-ecommerce.cart.before_merge', $cartKey, $userId);

        $adjustments = [];

        $mergedCount = DB::transaction(function () use ($cartKey, $userId, &$adjustments) {
            $guestItems = $this->cartRepository->findByCartKeyWithoutUser($cartKey);
            $count = 0;

            // 병합할 항목이 없으면 사전 조회도 하지 않는다 (빈 cart_key·존재하지 않는 키)
            if ($guestItems->isEmpty()) {
                return $count;
            }

            // 항목마다 옵션과 회원 장바구니 라인을 조회하면 로그인 한 번에 항목 수 × 2 만큼
            // 쿼리가 난다. 루프 밖에서 한 번씩만 읽어 맵으로 들고 간다.
            $guestOptionIds = $guestItems->pluck('product_option_id')->all();
            $optionsById = $this->productOptionRepository->findByIds($guestOptionIds)->keyBy('id');
            $memberLinesByOption = $this->cartRepository->findAllByUserAndOptions($userId, $guestOptionIds);

            // 구매 수량 한도 판정에 쓰는 상품별 합계도 시작 시점 값을 한 번만 읽는다.
            // 루프가 회원 장바구니를 바꾸므로 그 변동분은 아래에서 메모리로 누적한다 —
            // 매 항목 합계를 다시 조회하면 항목 수만큼 쿼리가 더 난다.
            $memberTotalByProduct = $this->cartRepository->sumQuantityByProducts(
                $guestItems->pluck('product_id')->all(),
                $userId
            );

            foreach ($guestItems as $guestItem) {
                // 재고 확인
                $productOption = $optionsById->get($guestItem->product_option_id);
                $availableStock = $productOption?->stock_quantity ?? 0;

                // 회원 장바구니에 동일 옵션 + 동일 추가옵션 조합이 있는지 확인 (D3)
                $guestHash = $guestItem->getAdditionalOptionSelectionHash();
                $existingItem = ($memberLinesByOption->get($guestItem->product_option_id) ?? collect())
                    ->first(fn ($candidate) => $candidate->getAdditionalOptionSelectionHash() === $guestHash);

                if ($existingItem) {
                    // 동일 옵션 존재: 수량 합산 (재고 초과 시 재고 최대치로 조정)
                    $totalQuantity = $existingItem->quantity + $guestItem->quantity;
                    $finalQuantity = $availableStock > 0 ? min($totalQuantity, $availableStock) : $totalQuantity;

                    // 로그인 시 자동 병합이라 예외를 던지면 로그인 자체가 실패한다 →
                    // 상한까지 클램프하고 조정 내역을 반환값에 담아 화면이 안내하게 한다.
                    // 같은 상품의 다른 라인 수량까지 합산해 판정한다 (옵션 분할 우회 차단).
                    // 지금 합치는 라인 자신은 빼야 하므로 그 수량만 제외한다.
                    $productTotal = $memberTotalByProduct[$guestItem->product_id] ?? 0;
                    $otherLinesTotal = max(0, $productTotal - (int) $existingItem->quantity);

                    $clamped = $this->clampToPurchaseQuantityLimit(
                        $guestItem->product_id,
                        $finalQuantity,
                        $otherLinesTotal,
                    );

                    // 이미 한도를 넘겨 저장돼 있던 라인을 병합이 깎지는 않는다 —
                    // 병합이 막아야 하는 것은 '이번 병합으로 늘어나는 분' 이다.
                    $clamped = max($clamped, (int) $existingItem->quantity);

                    if ($clamped !== $finalQuantity) {
                        $adjustments[] = [
                            'product_id' => $guestItem->product_id,
                            'product_option_id' => $guestItem->product_option_id,
                            'requested' => $finalQuantity,
                            'applied' => $clamped,
                        ];
                    }

                    // 이 라인의 수량이 바뀐 만큼 상품 합계도 옮겨 둔다 (다음 항목 판정용).
                    $memberTotalByProduct[$guestItem->product_id] = $otherLinesTotal + $clamped;

                    $this->cartRepository->update($existingItem, [
                        'quantity' => $clamped,
                    ]);
                    $this->cartRepository->delete($guestItem);
                } else {
                    // 동일 옵션 없음: 재고 초과 시 조정 후 user_id 업데이트 (cart_key 유지)
                    $finalQuantity = $availableStock > 0 ? min($guestItem->quantity, $availableStock) : $guestItem->quantity;

                    // 회원 장바구니에 같은 옵션이 없으므로 기존 합계 전부가 '다른 라인' 이다.
                    $otherLinesTotal = $memberTotalByProduct[$guestItem->product_id] ?? 0;

                    $clamped = $this->clampToPurchaseQuantityLimit(
                        $guestItem->product_id,
                        $finalQuantity,
                        $otherLinesTotal,
                    );

                    if ($clamped !== $finalQuantity) {
                        $adjustments[] = [
                            'product_id' => $guestItem->product_id,
                            'product_option_id' => $guestItem->product_option_id,
                            'requested' => $finalQuantity,
                            'applied' => $clamped,
                        ];
                    }

                    if ($clamped <= 0) {
                        // 회원 장바구니가 이미 한도를 채웠다 — 0 수량 라인을 만들지 않고 버린다.
                        // 버린 사실은 위 조정 내역(applied = 0)으로 사용자에게 전달된다.
                        $this->cartRepository->delete($guestItem);
                    } else {
                        $this->cartRepository->update($guestItem, [
                            'user_id' => $userId,
                            'quantity' => $clamped,
                        ]);

                        // 이 라인이 회원 장바구니로 넘어왔으므로 상품 합계에 더한다.
                        $memberTotalByProduct[$guestItem->product_id] = $otherLinesTotal + $clamped;
                    }
                }

                $count++;
            }

            return $count;
        });

        HookManager::doAction('sirsoft-ecommerce.cart.after_merge', $cartKey, $userId, $mergedCount, $adjustments);

        // 조용한 클램프 금지 — 조정이 있었으면 호출 측이 사용자에게 알릴 수 있도록 노출한다
        $this->lastMergeAdjustments = $adjustments;

        return $mergedCount;
    }

    /**
     * 과거 주문에서 재주문 — 주문 옵션을 장바구니에 추가.
     *
     * 사용자의 과거 주문 (취소된 주문 포함) 에서 상품 옵션을 추출하여
     * 현재 장바구니에 일괄 추가한다. 품절/단종/옵션 변경 등으로 추가 불가한
     * 항목은 skip 하고 사유를 누적해 반환한다.
     *
     * @param  int  $orderId  대상 주문 ID
     * @param  int  $userId  요청 사용자 ID (소유권 검증)
     * @return array{added_count:int, skipped:list<array{product_name:string,reason:string}>, cart_count:int}
     *
     * @throws \Exception 주문 미존재 또는 사용자 권한 불일치 시
     */
    public function reorderFromOrder(int $orderId, int $userId): array
    {
        $order = $this->orderRepository->findWithRelations($orderId);

        if (! $order) {
            throw new OrderProcessingException(__('sirsoft-ecommerce::exceptions.order_not_found'));
        }

        if ((int) $order->user_id !== $userId) {
            throw new OrderProcessingException(__('sirsoft-ecommerce::exceptions.unauthorized'));
        }

        HookManager::doAction('sirsoft-ecommerce.cart.before_reorder', $order, $userId);

        $addedCount = 0;
        $skipped = [];

        // 최상위 행 = 자식이 아닌 행. 수량 분할이 일어나면 **분할 가족의 머리 행이
        // `parent_option_id` 에 자기 id** 를 담으므로(자식만 남의 id 를 가리킨다),
        // `null` 만 최상위로 보면 분할을 겪은 상품이 통째로 빠진다. 루프 이전에 걸러져
        // `skipped` 에도 안 잡혀 **조용히 사라졌다**(S1-D5 — 실측: 3상품 주문 재주문이
        // `added_count=1 · skipped=[]`, 분할된 2상품 소실).
        //
        // 교환으로 새로 생긴 줄은 뺀다 — 원래 산 줄이 「교환완료」로 남아 있어 함께 담으면 한 건이 둘이 된다.
        $topLevelOptions = $order->options->filter(
            fn ($opt) => ($opt->parent_option_id === null || (int) $opt->parent_option_id === (int) $opt->id)
                && $opt->source_type !== OrderOptionSourceTypeEnum::EXCHANGE
        );
        $purchasedQuantities = $this->purchasedQuantities($order->options);

        $locale = app()->getLocale();
        foreach ($topLevelOptions as $orderOption) {
            $rawName = $orderOption->product_name;
            if (is_array($rawName)) {
                // 보는 언어 → 사이트 기본 언어 → 영어 → 남은 아무 언어 순 (공개 #148)
                $productName = (string) (LocalizedValue::pick($rawName, $locale) ?? __('sirsoft-ecommerce::messages.cart.unknown_product'));
            } else {
                $productName = (string) ($rawName ?? __('sirsoft-ecommerce::messages.cart.unknown_product'));
            }
            $quantity = max(1, $purchasedQuantities[(int) $orderOption->id] ?? (int) $orderOption->quantity);

            $productOption = $this->productOptionRepository->findById((int) $orderOption->product_option_id);
            if (! $productOption) {
                $skipped[] = [
                    'product_name' => $productName,
                    'reason' => __('sirsoft-ecommerce::messages.cart.reorder_option_not_found'),
                ];

                continue;
            }

            try {
                $this->addToCart([
                    'product_id' => (int) $orderOption->product_id,
                    'product_option_id' => (int) $orderOption->product_option_id,
                    'quantity' => $quantity,
                    'user_id' => $userId,
                    'cart_key' => null,
                    // 주문 때 고른 추가옵션과 직접 입력한 글도 함께 담는다 — 빼고 담으면 더 싼 다른 주문이 된다.
                    // 지금은 없는 추가옵션이면 담기 검증이 거절해 사유와 함께 skipped 로 간다.
                    'additional_option_selections' => $this->reorderSelections($orderOption->additional_options_snapshot),
                ]);
                $addedCount++;
            } catch (\Exception $e) {
                $skipped[] = [
                    'product_name' => $productName,
                    // 구매불가 사유는 `getUserMessage()` 가 구체 문구(필수 추가옵션 미선택·재고
                    // 부족·구매수량 한도 등)를 만든다. `getMessage()` 만 쓰면 전부 일반 문구
                    // 「구매할 수 없는 상품이 있습니다.」 로 뭉개져 **왜 못 담았는지 알 수 없다**
                    // (S1-D7 — 실측: 필수 A/S 보증이 걸린 상품이 그 문구로만 표시됐다).
                    'reason' => $e instanceof CartUnavailableException
                        ? $e->getUserMessage()
                        : $e->getMessage(),
                ];
            }
        }

        $cartCount = $this->getItemCount($userId, null);

        HookManager::doAction('sirsoft-ecommerce.cart.after_reorder', $order, $userId, $addedCount, $skipped);

        return [
            'added_count' => $addedCount,
            'skipped' => $skipped,
            'cart_count' => $cartCount,
        ];
    }

    /**
     * 최상위 줄마다 산 수량을 셉니다 — 나눠 취소·반품해 갈라져 나간 줄의 수량을 머리 줄에 되돌려 더합니다.
     *
     * 교환으로 생긴 줄이 갈라진 것은 그 교환 줄(최상위)로 모이므로 원래 산 줄의 수량에 섞이지 않는다.
     *
     * @param  Collection<int, OrderOption>  $options  주문의 모든 옵션 줄
     * @return array<int, int> 최상위 줄 ID → 산 수량
     */
    private function purchasedQuantities(Collection $options): array
    {
        $parents = $options->mapWithKeys(fn ($option) => [(int) $option->id => $option->parent_option_id === null ? null : (int) $option->parent_option_id])->all();
        $totals = [];

        foreach ($options as $option) {
            $rootId = (int) $option->id;
            $seen = [];
            while (($parent = $parents[$rootId] ?? null) !== null && $parent !== $rootId && array_key_exists($parent, $parents) && ! isset($seen[$parent])) {
                $seen[$rootId] = true;
                $rootId = $parent;
            }
            $totals[$rootId] = ($totals[$rootId] ?? 0) + (int) $option->quantity;
        }

        return $totals;
    }

    /**
     * 주문에 남은 추가옵션 스냅샷을 장바구니 담기의 선택 모양으로 바꿉니다.
     *
     * @param  array<int, array<string, mixed>>|null  $snapshot  주문 옵션의 추가옵션 스냅샷
     * @return array<int, array{additional_option_id: int, value_id: int, custom_text?: string}> 추가옵션 선택
     */
    private function reorderSelections(?array $snapshot): array
    {
        $selections = [];
        foreach ($snapshot ?? [] as $entry) {
            if (! is_array($entry) || empty($entry['value_id'])) {
                continue;
            }

            $selection = [
                'additional_option_id' => (int) ($entry['additional_option_id'] ?? 0),
                'value_id' => (int) $entry['value_id'],
            ];
            if (($entry['custom_text'] ?? '') !== '') {
                $selection['custom_text'] = (string) $entry['custom_text'];
            }
            $selections[] = $selection;
        }

        return $selections;
    }

    /**
     * 장바구니 아이템 수 조회 (비회원 장바구니를 끈 상점의 비회원은 0)
     *
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @return int 아이템 수
     */
    public function getItemCount(?int $userId, ?string $cartKey): int
    {
        if ($userId === null && ! GuestPurchasePolicy::cartAllowed()) {
            return 0;
        }

        return $this->cartRepository->countItems($userId, $cartKey);
    }

    /**
     * 장바구니 전체 삭제
     *
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @return int 삭제된 개수
     */
    public function deleteAll(?int $userId, ?string $cartKey): int
    {
        HookManager::doAction('sirsoft-ecommerce.cart.before_delete_all', $userId, $cartKey);

        $deletedCount = DB::transaction(function () use ($userId, $cartKey) {
            if ($userId !== null) {
                return $this->cartRepository->deleteByUserId($userId);
            } elseif ($cartKey !== null) {
                return $this->cartRepository->deleteByCartKey($cartKey);
            }

            return 0;
        });

        HookManager::doAction('sirsoft-ecommerce.cart.after_delete_all', $userId, $cartKey, $deletedCount);

        return $deletedCount;
    }

    /**
     * 장바구니 접근 권한 확인
     *
     * @param  Cart  $cart  장바구니 아이템
     * @param  int|null  $userId  회원 ID
     * @param  string|null  $cartKey  비회원 장바구니 키
     * @return bool 접근 권한 여부
     */
    protected function hasAccessToCart(Cart $cart, ?int $userId, ?string $cartKey): bool
    {
        // 회원 장바구니
        if ($cart->user_id !== null) {
            return $cart->user_id === $userId;
        }

        // 비회원 장바구니
        return $cart->cart_key === $cartKey;
    }

    /**
     * 재고 검증
     *
     * @param  int  $productOptionId  상품 옵션 ID
     * @param  int  $requestedQuantity  요청 수량
     * @param  int  $currentQuantity  현재 장바구니에 담긴 수량 (합산용, 기본값 0)
     * @return void 반환값 없음
     *
     * @throws \Exception 재고 초과 시 예외
     */
    protected function validateStock(int $productOptionId, int $requestedQuantity, int $currentQuantity = 0): void
    {
        $productOption = $this->productOptionRepository->findById($productOptionId);

        if (! $productOption) {
            throw new CartOperationException('option_not_found');
        }

        $totalQuantity = $currentQuantity + $requestedQuantity;
        $availableStock = $productOption->stock_quantity ?? 0;

        // 재고 0 이하(품절) 또는 요청 수량 초과 — 둘 다 422 (CartUnavailableException reason=stock).
        // generic \Exception 으로 던지면 컨트롤러 catch-all 에 걸려 500 이 되므로,
        // 도메인 예외로 던져 cartUnavailableResponse() 의 422 + getUserMessage() 경로를 타게 한다.
        // (MP07 §1-b — U9/U8 5b 담기 500 결함)
        if ($availableStock <= 0 || $totalQuantity > $availableStock) {
            $product = $productOption->product
                ?? $this->productOptionRepository->findByIdWithProduct($productOptionId)?->product;

            throw CartUnavailableException::fromItems([[
                'product_id' => $product?->id,
                'product_option_id' => $productOptionId,
                'name' => $product?->getLocalizedName() ?? '',
                // getUserMessage() 의 stock 분기가 quantity→:requested, stock→:available 로 치환
                'quantity' => $totalQuantity,
                'stock' => max(0, (int) $availableStock),
                'reason' => 'stock',
            ]]);
        }
    }

    /**
     * 상품 판매 가능 여부를 검증합니다. (담기/수량변경/옵션변경 시)
     *
     * 판매중지/품절/출시예정/전시중지(hidden) 상품, 전화 문의 상품과, 상품은 판매 중이어도 판매 중지(비활성)된 옵션은 담을 수 없습니다.
     * 재고 검증보다 먼저 호출하여 판매상태 메시지를 우선 노출합니다.
     *
     * @param  int  $productOptionId  상품 옵션 ID
     * @return void 반환값 없음
     *
     * @throws CartUnavailableException 판매중지/품절/출시예정/전시중지 상품이거나 옵션이 판매 중지인 경우
     * @throws CartOperationException 옵션/상품을 찾을 수 없는 경우(option_not_found)
     */
    protected function validatePurchasable(int $productOptionId): void
    {
        $option = $this->productOptionRepository->findByIdWithProduct($productOptionId);

        if (! $option || ! $option->product) {
            throw new CartOperationException('option_not_found');
        }

        // 상품이 판매 중이어도 옵션이 판매 중지(비활성)면 살 수 없다 — 옵션 id 를 직접 지정한 담기·옵션 변경도 막는다.
        if (! $option->product->isPurchasable() || ! $option->is_active) {
            throw CartUnavailableException::fromItems([[
                'product_id' => $option->product->id,
                'product_option_id' => $productOptionId,
                'name' => $option->product->getLocalizedName(),
                // 상품은 살 수 있는데 옵션이 판매 중지면 판매 상태 사유다
                'reason' => $option->product->purchaseBlockReason() ?? 'status',
            ]]);
        }

        // 등급 전용 상품 — 담기·수량 변경도 주문과 같은 판정
        $eligibility = app(PurchaseEligibilityService::class);
        if (! $eligibility->gradeAllows($option->product, Auth::id() !== null ? (int) Auth::id() : null)) {
            throw CartUnavailableException::fromItems([[
                'product_id' => $option->product->id,
                'product_option_id' => $productOptionId,
                'name' => $option->product->getLocalizedName(),
                'reason' => 'grade_restricted',
                'min_grade_name' => $eligibility->gradeRestrictionOf($option->product, null)['min_grade_name'] ?? null,
            ]]);
        }
    }

    /**
     * 상품당 총수량 기준 최소/최대 구매수량 한도를 검증합니다. (담기/수량변경 시 1차 방어선)
     *
     * 동일 상품의 모든 옵션 라인 합산 수량으로 판정합니다 (옵션 분할 우회 차단).
     * max_purchase_qty = 0 은 무제한(상한 skip), min_purchase_qty 기본 1.
     *
     * @param  int  $productId  상품 ID
     * @param  int  $totalQuantity  검증 후 상품 총수량 (기존 장바구니 + 이번 요청)
     * @return void 반환값 없음
     *
     * @throws CartUnavailableException 최소 미달/최대 초과 시
     */
    protected function validatePurchaseQuantityLimit(int $productId, int $totalQuantity): void
    {
        $product = $this->productRepository->find($productId);

        if (! $product) {
            return;
        }

        $min = (int) ($product->min_purchase_qty ?? 1);
        $max = (int) ($product->max_purchase_qty ?? 0);

        if ($min > 0 && $totalQuantity < $min) {
            throw CartUnavailableException::fromItems([[
                'product_id' => $productId,
                'name' => $product->getLocalizedName(),
                'requested' => $totalQuantity,
                'limit' => $min,
                'reason' => 'min_qty',
            ]]);
        }

        if ($max > 0 && $totalQuantity > $max) {
            throw CartUnavailableException::fromItems([[
                'product_id' => $productId,
                'name' => $product->getLocalizedName(),
                'requested' => $totalQuantity,
                'limit' => $max,
                'reason' => 'max_qty',
            ]]);
        }
    }

    /**
     * 동일 상품 옵션 검증 (옵션 변경 시)
     *
     * @param  Cart  $cart  현재 장바구니 아이템
     * @param  int  $newProductOptionId  변경하려는 옵션 ID
     * @return void 반환값 없음
     *
     * @throws \Exception 다른 상품의 옵션으로 변경 시도 시
     */
    protected function validateSameProduct(Cart $cart, int $newProductOptionId): void
    {
        $newOption = $this->productOptionRepository->findById($newProductOptionId);

        if (! $newOption) {
            throw new CartOperationException('option_not_found');
        }

        if ($cart->product_id !== $newOption->product_id) {
            throw new CartOperationException('invalid_option');
        }
    }

    /**
     * 병합 과정에서 수량이 조정된 내역 (조용한 클램프 방지).
     *
     * @var array<int, array{product_id: int, product_option_id: int, requested: int, applied: int}>
     */
    protected array $lastMergeAdjustments = [];

    /**
     * 직전 병합에서 수량이 조정된 내역을 반환합니다.
     *
     * @return array<int, array{product_id: int, product_option_id: int, requested: int, applied: int}> 조정 내역
     */
    public function getLastMergeAdjustments(): array
    {
        return $this->lastMergeAdjustments;
    }

    /**
     * 장바구니 수량을 상한까지 클램프합니다.
     *
     * 예외를 던질 수 없는 경로(로그인 시 자동 병합)에서만 사용합니다.
     *
     * @param  int  $quantity  요청 수량
     * @return int 상한 이내로 조정된 수량
     */
    protected function clampToCartQuantityLimit(int $quantity): int
    {
        $max = (int) config('sirsoft-ecommerce.cart.max_quantity', 99);

        return $max > 0 ? min($quantity, $max) : $quantity;
    }

    /**
     * 장바구니 전역 상한과 상품별 구매수량 한도를 함께 적용해 클램프합니다.
     *
     * 예외를 던질 수 없는 경로(로그인 시 자동 병합) 전용입니다. 담기/수량변경 경로가
     * `validatePurchaseQuantityLimit()` 로 422 를 내는 것과 같은 한도를, 던질 수 없는
     * 자리에서는 클램프로 강제합니다. 두 곳 중 한 곳만 한도를 보면 비회원으로 담고
     * 로그인하는 것만으로 상품 정책이 무력화됩니다.
     *
     * 상품 총수량 기준으로 판정하므로 옵션을 나눠 담는 우회도 함께 막힙니다.
     * 최소 구매수량(`min_purchase_qty`)은 여기서 강제하지 않습니다 — 요청하지 않은 수량을
     * 늘리는 것은 클램프가 아니라 사용자 의사에 반하는 변경입니다.
     *
     * @param  int  $productId  상품 ID
     * @param  int  $lineQuantity  이 라인에 적용하려는 수량
     * @param  int  $otherLinesTotal  같은 상품의 다른 라인 수량 합계
     * @return int 두 한도 이내로 조정된 수량 (여유가 없으면 0)
     */
    protected function clampToPurchaseQuantityLimit(int $productId, int $lineQuantity, int $otherLinesTotal = 0): int
    {
        $allowed = $this->clampToCartQuantityLimit($lineQuantity);

        $product = $this->productRepository->find($productId);
        $productMax = (int) ($product->max_purchase_qty ?? 0);

        if ($product && $productMax > 0) {
            $allowed = min($allowed, max(0, $productMax - $otherLinesTotal));
        }

        return $allowed;
    }

    /**
     * 장바구니 라인 수량이 상한을 넘지 않는지 검증합니다.
     *
     * 필드 규칙(`max:`)은 이번 요청분만 보므로, 기존 수량과 합산되는 경로는 여기서 판정합니다.
     *
     * @param  int  $totalQuantity  합산 후 라인 수량
     * @return void 반환값 없음
     *
     * @throws CartOperationException 상한 초과 시
     */
    protected function validateCartQuantityLimit(int $totalQuantity): void
    {
        $max = (int) config('sirsoft-ecommerce.cart.max_quantity', 99);

        if ($max > 0 && $totalQuantity > $max) {
            throw new CartQuantityLimitException($max, $totalQuantity);
        }
    }

    /**
     * 관리자용 전 회원 장바구니 목록을 조회합니다.
     *
     * @param  array<string, mixed>  $filters  필터 (검색 대상·검색어·회원·기간·정렬)
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 목록
     */
    public function paginateForAdmin(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->cartRepository->paginateForAdmin($filters, $perPage);
    }

    /**
     * 관리자 목록의 회원 필터(`user_id` / `user_uuid`)를 회원 ID 로 해석해 전 회원 장바구니 목록을 조회합니다.
     *
     * 회원 소유 데이터라 회원 상세에서 `user_uuid` 를 달고 넘어오는 경로가 있다. 해석 규칙은 예전에
     * 컨트롤러에 있었다(컨트롤러는 저장소를 직접 주입받지 않는다).
     *
     * @param  array<string, mixed>  $filters  검증된 필터
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이션된 목록
     */
    public function paginateForAdminWithMemberFilter(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $filters['user_id'] = $this->resolveAdminFilterUserId($filters);

        return $this->paginateForAdmin($filters, $perPage);
    }

    /**
     * 회원 필터를 user_id 로 해석합니다.
     *
     * user_uuid 가 왔는데 그런 회원이 없으면 -1 을 돌려 빈 결과를 만든다 — 필터를 무시하고
     * 전체를 보여주면 "이 회원의 데이터" 를 요청한 화면에 남의 데이터가 뜬다.
     *
     * @param  array<string, mixed>  $filters  검증된 필터
     * @return int|null 회원 ID (필터 없으면 null)
     */
    private function resolveAdminFilterUserId(array $filters): ?int
    {
        if (! empty($filters['user_id'])) {
            return (int) $filters['user_id'];
        }

        if (empty($filters['user_uuid'])) {
            return null;
        }

        return (int) ($this->users()->findByUuid((string) $filters['user_uuid'])?->id ?? -1);
    }

    /**
     * 관리자가 장바구니 한 건을 삭제합니다 (소유자 무관).
     *
     * @param  int  $id  행 ID
     * @return bool 삭제 성공 여부
     */
    public function deleteByAdmin(int $id): bool
    {
        $row = $this->cartRepository->find($id);
        if ($row === null) {
            return false;
        }

        // 라우트가 `{id}` 라 미들웨어 스코프 검사가 돌지 않는다 — `carts.manage` 범위를 재적용
        $this->assertWithinScope($row, 'sirsoft-ecommerce.carts.manage');

        return $this->cartRepository->deleteById($id);
    }

    /**
     * 관리자가 장바구니를 일괄 삭제합니다 (소유자 무관).
     *
     * 훅을 루프 앞뒤로 한 번씩만 발화한다 — 항목마다 발화하면 활동 로그가 폭주하고,
     * IDV 같은 before 훅 소비자가 루프 중간에 끼어들어 앞부분만 지워진 상태가 된다.
     *
     * @param  array<int, int>  $ids  행 ID 목록
     * @return int 실제로 삭제된 건수
     */
    public function bulkDeleteByAdmin(array $ids): int
    {
        // 스냅샷은 삭제 «전» 에 뜬다 — 장바구니는 소프트 삭제가 아니라 지우고 나면 행이
        // 사라져 활동 로그에 남은 id 로는 「누구의 무엇」을 되짚을 수 없다.
        $rows = $this->cartRepository->findByIds($ids);

        // 정적 경로라 미들웨어 스코프 검사가 돌지 않는다 — 대상 전량이 `carts.manage` 범위 안이어야 한다(전량 거부)
        $this->assertAllWithinScope($rows, 'sirsoft-ecommerce.carts.manage');

        $snapshots = $rows
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'user_id' => $row->user_id !== null ? (int) $row->user_id : null,
                'user_uuid' => $row->user?->uuid,
                // 활동 로그에 남는 이름은 삭제 시점의 이커머스 관리자 영역 표시 이름이다(기록물 — 이미 남은 기록은 바꾸지 않는다)
                'user_name' => MemberDisplayName::name($row->user),
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'product_name' => $row->product?->getLocalizedName(),
                'quantity' => $row->quantity !== null ? (int) $row->quantity : null,
            ])
            ->all();

        HookManager::doAction('sirsoft-ecommerce.cart.before_bulk_delete', $ids);

        $count = $this->cartRepository->bulkDelete($ids);

        HookManager::doAction('sirsoft-ecommerce.cart.after_bulk_delete', $ids, $count, $snapshots);

        return $count;
    }

    /**
     * 회원의 장바구니 건수를 조회합니다 (회원 상세 요약용).
     *
     * @param  int  $userId  회원 ID
     * @return int 건수
     */
    public function countByUserForAdmin(int $userId): int
    {
        return $this->cartRepository->countByUser($userId);
    }
}
