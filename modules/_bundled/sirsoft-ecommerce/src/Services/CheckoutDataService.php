<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\Fields\OrderContactFields;
use Modules\Sirsoft\Ecommerce\Http\Middleware\ResolveShippingCountry;
use Modules\Sirsoft\Ecommerce\Http\Resources\CheckoutItemResource;
use Modules\Sirsoft\Ecommerce\Models\TempOrder;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\LineAmountAllocator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountConditionEvaluator;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\GuestPurchasePolicy;

/**
 * 체크아웃 데이터 서비스
 *
 * 체크아웃 응답에 필요한 부가 데이터(쿠폰, 마일리지, 상품 정보)를 조합합니다.
 * CheckoutController의 show/update 공통 로직을 담당합니다.
 */
class CheckoutDataService
{
    /**
     * 체크아웃 데이터 서비스를 생성합니다.
     *
     * @param  UserCouponService  $userCouponService  회원 쿠폰 서비스
     * @param  UserMileageService  $userMileageService  회원 마일리지 서비스
     * @param  EcommerceSettingsService  $settings  쇼핑몰 설정 서비스
     * @param  CheckoutPaymentMethodFilter  $paymentMethodFilter  결제 통화별 결제수단 필터
     * @param  PaymentMethodResolver  $paymentMethodResolver  결제수단 카탈로그 해석기
     * @param  OrderCalculationService  $orderCalculationService  주문 금액 계산 서비스
     */
    public function __construct(
        protected UserCouponService $userCouponService,
        protected UserMileageService $userMileageService,
        protected EcommerceSettingsService $settings,
        protected CheckoutPaymentMethodFilter $paymentMethodFilter,
        protected PaymentMethodResolver $paymentMethodResolver,
        protected OrderCalculationService $orderCalculationService,
    ) {}

    /**
     * 임시 주문에 저장된 자동 적용 쿠폰 끄기 목록을 이름과 함께 만듭니다.
     *
     * @param  TempOrder  $tempOrder  임시 주문
     * @return array<int, array{coupon_id: int, name: string, target_type: string|null}> 끈 쿠폰 목록(없는 쿠폰은 뺀다)
     */
    protected function buildAutoCouponOptOuts(TempOrder $tempOrder): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($tempOrder->calculation_input['auto_coupon_opt_outs'] ?? [])))));
        if ($ids === []) {
            return [];
        }

        $coupons = app(CouponRepositoryInterface::class)->findByIdsKeyed($ids);
        $rows = [];
        foreach ($ids as $id) {
            $coupon = $coupons->get($id);
            if ($coupon === null) {
                continue;
            }
            $rows[] = ['coupon_id' => $id, 'name' => (string) ($coupon->getLocalizedName() ?? ''), 'target_type' => $coupon->target_type?->value];
        }

        return $rows;
    }

    /**
     * 결제 통화에서 고를 수 있는 결제수단 id 목록을 만듭니다.
     *
     * 후보는 결제수단 화이트리스트 전체이고, 통화 판정은 확장이 필터 훅으로 뺀다. 통화는 계산 결과의 결제 통화를 먼저
     * 쓰고, 없으면 주문 생성과 같은 규칙으로 구한다.
     *
     * @param  array  $calculationArray  계산 결과 배열
     * @return array<int, string> 허용 결제수단 id
     */
    protected function buildAllowedPaymentMethods(array $calculationArray): array
    {
        $currency = $calculationArray['summary']['selected_payment_currency'] ?? null;

        return $this->paymentMethodFilter->allowedFor(
            $this->paymentMethodResolver->allValidIds(),
            is_string($currency) && $currency !== '' ? $currency : $this->paymentMethodFilter->currentCurrency(),
        );
    }

    /**
     * 체크아웃 응답 데이터 구성
     *
     * TempOrder와 계산 결과를 기반으로 쿠폰, 마일리지, 상품 정보를 조합합니다.
     *
     * @param  TempOrder  $tempOrder  임시 주문
     * @param  OrderCalculationResult|array  $calculation  계산 결과 (DTO 또는 배열)
     * @param  int|null  $userId  사용자 ID (비회원인 경우 null)
     * @param  array  $unavailableItems  구매불가 상품 목록 (선택)
     * @return array 체크아웃 응답 데이터
     */
    public function buildResponseData(TempOrder $tempOrder, OrderCalculationResult|array $calculation, ?int $userId, array $unavailableItems = []): array
    {
        // 계산 결과를 배열로 통일
        $calculationArray = $calculation instanceof OrderCalculationResult
            ? $calculation->toArray()
            : $calculation;
        // 같은 옵션이 여러 줄이면 계산 결과의 줄마다 옵션 합계가 실려 있다 — 화면·쿠폰 조건·할인 합계는 줄 몫으로 본다
        $calculationArray['items'] = $this->splitLineAmounts($calculationArray['items'] ?? []);

        // 회원인 경우 쿠폰/마일리지 조회
        $availableCoupons = [];
        $productCoupons = [];
        $mileageInfo = null;

        if ($userId !== null) {
            $couponData = $this->buildCouponData($tempOrder, $calculationArray, $userId);
            $availableCoupons = $couponData['available_coupons'];
            $productCoupons = $couponData['product_coupons'];
            $mileageInfo = $couponData['mileage_info'];
        }

        // 현재 선택된 상품 쿠폰 (optionId => [발급ID, ...]) — per_user_limit 중복 비활성화 계산용
        $selectedItemCoupons = $tempOrder->getPromotions()['item_coupons'] ?? [];

        // 상품 정보 enrichment
        $enrichedItems = CheckoutItemResource::collectionFromArray(
            $tempOrder->items ?? [],
            $calculationArray['items'] ?? [],
            $productCoupons,
            $selectedItemCoupons
        );

        // 담은 뒤 전화 문의로 바뀐 상품이 있으면 합계에서도 그 가격을 알 수 없게 한다 (이 주문서로는 살 수 없다).
        // 쓸 수 있는 쿠폰 목록도 비운다 — 목록은 최소 주문금액으로 거른 결과라, 어느 쿠폰이 남는지로 숨긴 가격대를 짐작할 수 있다.
        if (collect($enrichedItems)->contains('is_phone_inquiry', true)) {
            $calculationArray = $this->withoutPhoneInquiryAmounts($calculationArray, $enrichedItems, $tempOrder, $userId);
            $availableCoupons = [];
            $productCoupons = [];
            $enrichedItems = CheckoutItemResource::collectionFromArray($tempOrder->items ?? [], $calculationArray['items'], $productCoupons, $selectedItemCoupons);
            if ($mileageInfo !== null) {
                $mileageInfo['max_usable'] = 0;
                $mileageInfo['usage_policy'] = $this->userMileageService->getUsagePolicy(0);
            }
        }

        $enrichedItems = $this->withTimeSaleRemaining($enrichedItems, $calculationArray['items'] ?? []);

        $response = [
            'temp_order_id' => $tempOrder->id,
            'items' => $enrichedItems,
            'calculation' => $calculationArray,
            'promotions' => $tempOrder->getPromotions(),
            'use_points' => $tempOrder->getUsedPoints(),
            'shipping_address' => $tempOrder->getShippingAddress(),
            'expires_at' => $tempOrder->expires_at->toIso8601String(),
            'available_coupons' => $availableCoupons,
            'mileage' => $mileageInfo,
            // 쿠폰 검증 오류 소프트 표면화 (U14/MP06): 위반 쿠폰은 할인에서 자동 제외되되
            // 프론트가 사유(min_amount/per_user_limit/not_combinable 등)를 안내할 수 있도록 최상위 노출.
            'validation_errors' => $calculationArray['validation_errors'] ?? [],
            // 선택된 배송국가로 배송 불가한 상품이 1개라도 있으면 주문하기 차단 플래그 (D1 — layer 2)
            'has_unshippable_items' => collect($enrichedItems)
                ->contains(fn ($i) => ($i['is_shippable_to_selected_country'] ?? true) === false),
            'selected_shipping_country' => ResolveShippingCountry::getCountry(),
            // 결제 통화에서 고를 수 있는 결제수단 id — 템플릿이 결제수단 버튼을 이 목록으로 거른다.
            // 주문 생성 검증(CreateOrderRequest)과 같은 판정이다.
            'allowed_payment_methods' => $this->buildAllowedPaymentMethods($calculationArray),
            // 이 수단으로 내면 구매 적립이 없다 — 화면이 고른 결제수단에 맞춰 「적립 예정」을 0 으로 보인다.
            // 결제수단을 바꾸면 화면이 다시 계산을 요청하지만, 주문서를 막 연 때의 적립 예정액은 수단을 모르는 값이다.
            'no_earn_payment_methods' => array_values((array) $this->settings->getSetting('mileage.no_earn_payment_methods', [])),
            // 비회원 주문의 개인정보 수집·이용 동의 (동의를 받지 않으면 null)
            'guest_privacy_consent' => $this->buildGuestPrivacyConsent($userId),
            // 결제수단 조건 할인 (V8) — 고른 결제수단 때문에 붙은 판매가 할인·자동 적용 쿠폰 합계. 결제수단 카드 아래 「무통장입금 결제 시 500원 추가 할인」
            'payment_method_discount' => $this->buildPaymentMethodDiscount($calculationArray, $tempOrder),
        ];

        // 고객이 끈 자동 적용 쿠폰 — 끈 쿠폰은 계산 결과에서 빠지므로, 새로고침 뒤에도 「사용 안 함」 줄로 다시 켤 수 있게 이름을 함께 싣는다
        $response['auto_coupon_opt_outs'] = $this->buildAutoCouponOptOuts($tempOrder);
        $response['auto_coupon_opt_out_ids'] = array_column($response['auto_coupon_opt_outs'], 'coupon_id');

        // 가장 많이 깎이는 쿠폰을 미리 골라 두었고 구매자가 바꾸지 않았는가
        $response['coupons_preselected'] = ($tempOrder->calculation_input['coupons_preselected'] ?? false) === true;

        // 구매불가 상품이 있는 경우에만 포함
        if (! empty($unavailableItems)) {
            $response['unavailable_items'] = $unavailableItems;
            $response['has_stock_issue'] = collect($unavailableItems)->contains('reason', 'stock');
            $response['has_status_issue'] = collect($unavailableItems)->contains(fn ($item) => in_array($item['reason'] ?? '', ['status', 'phone_inquiry'], true));
        }

        // 주문서 항목 설정: 주문자 이메일, 상세 주소, 배송 메모, 희망배송일의 사용과 필수, 구획별 추가 항목 계약.
        // 조회와 다시 계산 응답이 같은 값을 싣는다(화면이 주문서 데이터를 응답으로 통째로 바꾼다).
        $actor = $userId !== null ? Auth::user() : null;
        $response['order_fields'] = app(OrderContactFields::class)->formPayload($actor instanceof User ? $actor : null);

        // 필터 훅: 체크아웃 응답 데이터 변환 (외부 확장이 본인인증 hint 등 추가 가능)
        $response = HookManager::applyFilters(
            'sirsoft-ecommerce.checkout.filter_response_data',
            $response,
            $tempOrder,
            $userId,
        );

        return is_array($response) ? $response : [];
    }

    /**
     * 계산 결과에서 전화 문의 상품의 가격을 알 수 있는 금액을 null 로 바꿉니다.
     *
     * 그 상품의 줄 금액과 함께 합계·프로모션 금액도 뺀다 — 합계에서 다른 줄을 빼면 가격이 나온다.
     * 나머지 줄은 전화 문의 상품 없이 다시 계산한 값으로 바꾼다 — 주문 쿠폰·마일리지·배송비는 줄 금액 비율로 나뉘어 다른 줄의 몫에서도 가격이 나온다.
     *
     * @param  array<string, mixed>  $calculation  계산 결과 배열
     * @param  array<int, array<string, mixed>>  $enrichedItems  주문서 줄 목록
     * @param  TempOrder  $tempOrder  임시 주문
     * @param  int|null  $userId  사용자 ID (비회원인 경우 null)
     * @return array<string, mixed> 금액을 뺀 계산 결과
     */
    private function withoutPhoneInquiryAmounts(array $calculation, array $enrichedItems, TempOrder $tempOrder, ?int $userId): array
    {
        $productIds = array_column(array_filter($enrichedItems, fn (array $item): bool => $item['is_phone_inquiry']), 'product_id');
        $blank = function (array $values) use (&$blank): array {
            return array_map(fn (mixed $value): ?array => is_array($value) ? $blank($value) : null, $values);
        };
        $identity = array_flip(['product_id', 'product_option_id', 'product_name', 'option_name', 'quantity']);

        $hidden = array_filter($calculation['items'] ?? [], fn (array $item): bool => in_array($item['product_id'] ?? null, $productIds));
        $calculation['items'] = [
            ...array_map(fn (array $item): array => array_intersect_key($item, $identity) + $blank($item), array_values($hidden)),
            ...$this->splitLineAmounts($this->calculateLinesExcept($productIds, $tempOrder, $userId)),
        ];
        foreach (['summary', 'promotions'] as $section) {
            if (is_array($calculation[$section] ?? null)) {
                $calculation[$section] = $blank($calculation[$section]);
            }
        }
        // 쿠폰 오류는 사유만 남긴다 — 최소 주문금액 미달 오류가 지금 합계를 싣는다
        foreach ($calculation['validation_errors'] ?? [] as $index => $error) {
            $calculation['validation_errors'][$index]['context'] = [];
        }

        return $calculation;
    }

    /**
     * 같은 상품옵션이 여러 줄인 계산 결과를 줄 몫으로 나눕니다 — 줄이 하나인 옵션은 그대로 둔다.
     *
     * @param  array<int, array<string, mixed>>  $items  계산 결과 줄 (옵션 합계)
     * @return array<int, array<string, mixed>> 같은 순서의 줄 몫
     */
    private function splitLineAmounts(array $items): array
    {
        $items = array_values($items);
        $lineCounts = array_count_values(array_map('strval', array_column($items, 'product_option_id')));
        if ($lineCounts === [] || max($lineCounts) === 1) {
            return $items;
        }

        $lines = LineAmountAllocator::forResult(
            new OrderCalculationResult(items: array_map(ItemCalculation::fromArray(...), $items)),
            BaseMoney::forBaseCurrency(),
            $this->userMileageService->earnRounding(),
        );
        foreach ($lines as $index => $line) {
            if ($lineCounts[(string) $line->productOptionId] > 1) {
                $line->multiCurrency = $this->orderCalculationService->buildItemMultiCurrency($line);
                $items[$index] = $line->toArray() + $items[$index];
            }
        }

        return $items;
    }

    /**
     * 지정한 상품을 뺀 나머지 줄만 상품 쿠폰까지 적용해 계산합니다 (주문 쿠폰·마일리지는 적용하지 않는다).
     *
     * @param  array<int, int>  $productIds  뺄 상품 ID 목록
     * @param  TempOrder  $tempOrder  임시 주문
     * @param  int|null  $userId  사용자 ID (비회원인 경우 null)
     * @return array<int, array<string, mixed>> 줄별 계산 결과 (남는 줄이 없으면 빈 배열)
     */
    private function calculateLinesExcept(array $productIds, TempOrder $tempOrder, ?int $userId): array
    {
        $items = array_values(array_filter($tempOrder->items ?? [], fn (array $item): bool => ! in_array($item['product_id'] ?? null, $productIds)));
        if ($items === []) {
            return [];
        }

        $address = $tempOrder->getShippingAddress();

        return $this->orderCalculationService->calculate(new CalculationInput(
            items: array_map(fn (array $item): CalculationItem => CalculationItem::fromArray($item), $items),
            itemCoupons: array_intersect_key($tempOrder->getPromotions()['item_coupons'] ?? [], array_flip(array_column($items, 'product_option_id'))),
            shippingAddress: $address !== null ? ShippingAddress::fromArray($address) : null,
            userId: $userId,
            paymentMethod: $tempOrder->calculation_input['payment_method'] ?? null,
            device: DiscountContext::requestDevice(),
        ))->toArray()['items'] ?? [];
    }

    /**
     * 비회원 주문의 개인정보 수집·이용 동의 칸에 쓸 값을 만듭니다.
     *
     * @param  int|null  $userId  사용자 ID (비회원인 경우 null)
     * @return array{required: bool, text: string}|null 동의 문구 (회원이거나 운영자가 문구를 적지 않았으면 null)
     */
    protected function buildGuestPrivacyConsent(?int $userId): ?array
    {
        $text = $userId === null ? GuestPurchasePolicy::privacyConsentText() : null;

        return $text === null ? null : ['required' => true, 'text' => $text];
    }

    /**
     * 쿠폰 및 마일리지 데이터 조회
     *
     * @param  TempOrder  $tempOrder  임시 주문
     * @param  array  $calculationArray  계산 결과 배열
     * @param  int  $userId  사용자 ID
     * @return array 쿠폰/마일리지 데이터
     */
    protected function buildCouponData(TempOrder $tempOrder, array $calculationArray, int $userId): array
    {
        $productIds = array_map('intval', array_column($tempOrder->items ?? [], 'product_id'));
        $subtotal = (float) ($calculationArray['summary']['subtotal'] ?? 0);
        $totalShipping = (float) ($calculationArray['summary']['total_shipping'] ?? 0);

        // 상품별 소계 계산
        $itemSubtotals = $this->calculateItemSubtotals($calculationArray['items'] ?? []);

        // 쿠폰 조회
        $availableCoupons = $this->userCouponService->getCheckoutCoupons(
            $userId,
            $productIds,
            $subtotal,
            $totalShipping
        );

        $productCoupons = $this->userCouponService->getProductCouponsGrouped(
            $userId,
            $productIds,
            $itemSubtotals
        );

        // 마일리지 조회.
        // 안내 기준 금액은 서버 검증(validateUsage)과 동일하게 "마일리지 차감 전 결제금액"이다.
        // subtotal 로 안내하면 쿠폰·배송비 반영 후 실제 허용액보다 크게 안내되어
        // "화면이 허용한 값인데 결제에서 422" 가 된다.
        $paymentAmount = (int) ($calculationArray['summary']['payment_amount'] ?? $subtotal);
        $mileageInfo = $this->userMileageService->getBalance($userId);
        // 상품 합계(할인 전 소계)를 함께 넘겨 「사용 가능 최소 상품 합계」에 못 미치면 안내값도 0 이 되게 한다
        $mileageInfo['max_usable'] = $this->userMileageService->getMaxUsable($userId, $paymentAmount, null, (int) $subtotal);
        // 기본 통화 사용 규칙 미설정 시 사용 불가(M2) — 적립(enabled)과 분리된 "사용 가능" 플래그
        $mileageInfo['usable'] = $this->userMileageService->isMileageUsable();
        // 사용 정책(최소 사용액/사용 단위/정책상 최대) — 입력 UI 가 서버 판정과 같은 기준을 쓰도록 노출
        $mileageInfo['usage_policy'] = $this->userMileageService->getUsagePolicy($paymentAmount);

        return [
            'available_coupons' => $availableCoupons,
            'product_coupons' => $productCoupons,
            'mileage_info' => $mileageInfo,
        ];
    }

    /**
     * 상품별 소계 계산
     *
     * 동일 상품이 여러 옵션으로 존재할 수 있으므로 product_id 기준으로 합산합니다.
     *
     * @param  array  $calculationItems  계산 결과의 items 배열
     * @return array 상품별 소계 (product_id => subtotal)
     */
    protected function calculateItemSubtotals(array $calculationItems): array
    {
        $itemSubtotals = [];

        foreach ($calculationItems as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            if ($productId > 0) {
                $subtotalValue = (float) ($item['subtotal'] ?? 0);
                $itemSubtotals[$productId] = ($itemSubtotals[$productId] ?? 0) + $subtotalValue;
            }
        }

        return $itemSubtotals;
    }

    /**
     * 주문서 상품 줄에 한정 수량 타임세일의 남은 수량을 붙입니다 — 「남은 수량 N」 = 세일 수량 − 원장 활성 사용량 (4-F S14).
     * 이 줄에 그 타임세일 할인이 실제로 들어갔을 때만 `time_sale_remaining` 에 수를 싣고, 아니면 null 이다.
     *
     * @param  array<int, array<string, mixed>>  $items  상품 줄
     * @param  array<int, array<string, mixed>>  $calculationItems  계산 결과 줄 (줄별 `sale_discounts`)
     * @return array<int, array<string, mixed>> 남은 수량을 붙인 상품 줄
     */
    private function withTimeSaleRemaining(array $items, array $calculationItems): array
    {
        $saleLines = [];
        foreach ($calculationItems as $calc) {
            $saleLines[(int) ($calc['product_option_id'] ?? 0)] = (array) ($calc['sale_discounts'] ?? []);
        }
        $quota = app(TimeSaleService::class)->quotaStatusFor(array_map(fn ($item) => (int) ($item['product_id'] ?? 0), $items));

        foreach ($items as $index => $item) {
            $status = $quota[(int) ($item['product_id'] ?? 0)] ?? null;
            $applied = $status !== null && collect($saleLines[(int) ($item['product_option_id'] ?? 0)] ?? [])
                ->contains(fn ($line) => ($line['kind'] ?? null) === 'timesale' && (int) ($line['rule_id'] ?? 0) === $status['time_sale_id']);
            $items[$index]['time_sale_remaining'] = $applied ? $status['remaining'] : null;
        }

        return $items;
    }

    /**
     * 고른 결제수단 때문에 붙은 할인 합계를 만듭니다 (V8 — 결제수단 카드 아래 안내 줄).
     *
     * 줄별 적용 할인(`sale_discounts`) 가운데 규칙 원본(`metadata.sale_discount_rules`)의 조건에 결제수단이 걸린 것과,
     * 적용된 자동 적용 쿠폰(`promotions.*.coupons`, auto_applied) 가운데 공통 조건에 결제수단이 걸린 것을 더한다 —
     * `metadata.payment_method_affects_price` 와 같은 모집단(판매가 할인 규칙 + 자동 적용 쿠폰, 4-H-4).
     * 결제수단을 아직 고르지 않았거나 그런 할인이 없으면 null.
     *
     * @param  array<string, mixed>  $calculationArray  계산 결과
     * @param  TempOrder  $tempOrder  임시 주문
     * @return array{payment_method: string, amount: int, amount_formatted: string}|null 결제수단 조건 할인
     */
    private function buildPaymentMethodDiscount(array $calculationArray, TempOrder $tempOrder): ?array
    {
        $method = $tempOrder->calculation_input['payment_method'] ?? null;
        // 규칙 원본은 목록으로 실린다 — 종류:ID 로 다시 묶는다
        $rules = [];
        foreach ((array) ($calculationArray['metadata']['sale_discount_rules'] ?? []) as $rule) {
            $rules[($rule['kind'] ?? '').':'.($rule['rule_id'] ?? '')] = $rule;
        }
        if (! is_string($method) || $method === '') {
            return null;
        }

        $evaluator = app(DiscountConditionEvaluator::class);
        $amount = 0;
        foreach ((array) ($calculationArray['items'] ?? []) as $item) {
            foreach ((array) ($item['sale_discounts'] ?? []) as $line) {
                $rule = $rules[($line['kind'] ?? '').':'.($line['rule_id'] ?? '')] ?? null;
                if ($rule !== null && $evaluator->dependsOnPaymentMethod((array) ($rule['conditions'] ?? []))) {
                    $amount += $line['amount'] ?? 0;
                }
            }
        }
        // 결제수단 조건이 걸린 자동 적용 쿠폰 (상품 쿠폰은 줄마다 한 항목이라 그대로 더하면 쿠폰 합계다)
        foreach (['product_promotions', 'order_promotions'] as $slot) {
            foreach ((array) ($calculationArray['promotions'][$slot]['coupons'] ?? []) as $coupon) {
                if (($coupon['auto_applied'] ?? false) === true && $evaluator->dependsOnPaymentMethod(is_array($coupon['conditions'] ?? null) ? $coupon['conditions'] : null)) {
                    $amount += $coupon['total_discount'] ?? 0;
                }
            }
        }

        return $amount > 0 ? ['payment_method' => $method, 'amount' => BaseMoney::tidy($amount), 'amount_formatted' => ecommerce_format_price(BaseMoney::tidy($amount))] : null;
    }
}
