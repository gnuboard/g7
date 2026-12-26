<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Contracts\Repositories\FieldValueRepositoryInterface;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use App\Models\FieldValue;
use App\Support\OutboundUrlValidator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\DTO\AppliedPromotions;
use Modules\Sirsoft\Ecommerce\DTO\AppliedShippingPolicy;
use Modules\Sirsoft\Ecommerce\DTO\CalculationInput;
use Modules\Sirsoft\Ecommerce\DTO\CalculationItem;
use Modules\Sirsoft\Ecommerce\DTO\CouponApplication;
use Modules\Sirsoft\Ecommerce\DTO\ItemCalculation;
use Modules\Sirsoft\Ecommerce\DTO\MultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\DTO\OrderCalculationResult;
use Modules\Sirsoft\Ecommerce\DTO\PromotionsSummary;
use Modules\Sirsoft\Ecommerce\DTO\ShippingAddress;
use Modules\Sirsoft\Ecommerce\DTO\SnapshotProduct;
use Modules\Sirsoft\Ecommerce\DTO\SnapshotProductOption;
use Modules\Sirsoft\Ecommerce\DTO\Summary;
use Modules\Sirsoft\Ecommerce\DTO\ValidationError;
use Modules\Sirsoft\Ecommerce\Enums\ChargePolicyEnum;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetScope;
use Modules\Sirsoft\Ecommerce\Enums\CouponTargetType;
use Modules\Sirsoft\Ecommerce\Enums\ProductTaxStatus;
use Modules\Sirsoft\Ecommerce\Enums\ShippingApiAuthType;
use Modules\Sirsoft\Ecommerce\Enums\ShippingApiHttpMethod;
use Modules\Sirsoft\Ecommerce\Enums\ShippingApiResponseType;
use Modules\Sirsoft\Ecommerce\Enums\ShippingFeeTaxPolicy;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\CouponIssue;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicy;
use Modules\Sirsoft\Ecommerce\Models\ShippingPolicyCountrySetting;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\CouponIssueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductAdditionalOptionValueRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ShippingPolicyRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationReads;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CalculationRules;
use Modules\Sirsoft\Ecommerce\Services\Calculation\CouponRules;
use Modules\Sirsoft\Ecommerce\Services\Calculation\LineAmountAllocator;
use Modules\Sirsoft\Ecommerce\Services\Concerns\ResolvesAdditionalOptions;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\DiscountContext;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\SalePriceDiscountEngine;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\MileageRounding;
use Modules\Sirsoft\Ecommerce\Support\RemainingApportioner;
use Modules\Sirsoft\Ecommerce\Support\VatCalculator;

/**
 * 주문 계산 서비스
 *
 * 9단계 계산 로직을 구현하는 핵심 서비스입니다.
 *
 * 사용처:
 * - 상품상세: 자동할인쿠폰, 유저 기본배송지에 따른 배송비 계산
 * - 장바구니: 자동할인쿠폰, 유저 기본배송지에 따른 배송비 계산
 * - 체크아웃: 쿠폰/마일리지 적용, 최종 결제금액 계산
 * - 주문서 생성: 최종 결제금액 확정
 * - 결제완료 처리: 최종 결제금액 검증
 * - 부분취소: 취소 금액 계산
 *
 * 계산 순서:
 * 1. 옵션별 판매금액 계산
 * 2. 상품/카테고리 할인쿠폰 적용
 *    2-a. 옵션별 적립 마일리지 계산
 *    2-b. 과세/면세 금액 분류
 * 3. 배송비 계산 (정책별 그룹)
 * 4. 배송비 할인쿠폰 적용
 * 5. 주문금액 할인쿠폰 적용
 * 6. 적립 마일리지 합계
 * 7. 최종 결제금액 계산
 * 8. 마일리지 사용 차감
 * 9. 최종 지불금액 계산
 *
 * @todo 결제완료 검증 시 Order 모델에서 CalculationInput 복원 메서드 필요
 *       - Order::toCalculationInput() 또는
 *       - OrderCalculationService::fromOrder(Order $order) 정적 메서드
 * @todo 부분취소는 별도 RefundCalculationService로 분리 권장
 *       - 이미 적용된 할인의 안분 비율 계산
 *       - 마일리지 환불 처리
 *       - 배송비 환불 여부 판단
 */
class OrderCalculationService
{
    /**
     * 이번 계산에서 외부 배송비 API 대신 기본 배송비를 쓴 정책 (B9)
     *
     * @var array<int, array{policy_id: int, country_code: string, reason: string}>
     */
    protected array $shippingApiFallbacks = [];

    /** @var CalculationReads|null 이번 계산의 자료 보관함 */
    protected ?CalculationReads $reads = null;

    /** @var CouponRules|null 쿠폰 규칙 */
    protected ?CouponRules $couponRules = null;

    /** @var CalculationRules 이번 계산의 판 규칙 */
    protected ?CalculationRules $activeRules = null;

    /** @var BaseMoney 이번 계산의 기준 통화 자릿수 (판 1 주문은 정수) */
    protected BaseMoney $money;

    /** @var array<string, mixed>|null 이번 계산의 판매가 할인 메타 (규칙 원본·중복 정책·결제수단 영향) */
    protected ?array $saleDiscountMeta = null;

    /** @var array{coupon_ids?: array<int, int>, replaced_coupon_issue_ids?: array<int, int>}|null 자동 적용 쿠폰 결과 */
    protected ?array $autoCouponMeta = null;

    /**
     * 결제수단 조건이 걸린 자동 적용 쿠폰 후보가 있었는가
     */
    protected bool $autoCouponDependsOnPaymentMethod = false;

    /** @var DiscountContext|null 이번 계산의 할인 판정 문맥 (쿠폰 대상 등급·조건) */
    protected ?DiscountContext $currentDiscountContext = null;

    /** @var array<int|string, int> 이번 계산의 상품옵션 ID → 상품 ID (쿠폰 공통 조건의 상품 판정) */
    protected array $optionProductMap = [];

    /** @var array<int, int|float> 이번 계산에서 쿠폰별로 쓴 회원 월 한도 잔여 (쿠폰 ID → 잔여, 스냅샷 동결용) */
    protected array $couponMonthCaps = [];

    /** @var array<int|string, array<string, mixed>> 이번 계산의 줄별 등급 추가 적립 {type, value, amount} */
    protected array $gradeEarnBonus = [];

    /** @var array<string, mixed>|null 이번 계산의 등급 정책 스냅샷 (등급 배송비·적립 혜택 판정) */
    protected ?array $gradeSnapshot = null;

    use ResolvesAdditionalOptions;

    /**
     * @param  CurrencyConversionService  $currencyService  통화 변환 서비스
     * @param  ProductOptionRepositoryInterface  $productOptionRepository  상품 옵션 Repository
     * @param  CouponIssueRepositoryInterface  $couponIssueRepository  쿠폰 발급 Repository
     * @param  ShippingPolicyRepositoryInterface  $shippingPolicyRepository  배송정책 Repository
     * @param  EcommerceSettingsService  $settingsService  이커머스 설정 서비스
     * @param  ProductAdditionalOptionValueRepositoryInterface  $additionalOptionValueRepository  추가옵션 선택지 Repository
     * @param  ShippingPolicyResolver  $shippingPolicyResolver  주문 항목에 적용할 배송정책 해석기
     */
    public function __construct(
        protected CurrencyConversionService $currencyService,
        protected ProductOptionRepositoryInterface $productOptionRepository,
        protected CouponIssueRepositoryInterface $couponIssueRepository,
        protected ShippingPolicyRepositoryInterface $shippingPolicyRepository,
        protected EcommerceSettingsService $settingsService,
        protected ProductAdditionalOptionValueRepositoryInterface $additionalOptionValueRepository,
        protected ShippingPolicyResolver $shippingPolicyResolver,
    ) {
        $this->money = new BaseMoney;
    }

    /**
     * 배송비·안분 메서드를 계산 밖에서 부를 때 쓸 기준 통화 자릿수를 정합니다.
     *
     * `calculate()` 는 입력에서 자릿수를 다시 정한다. 클레임 배송비처럼 공개 배송비 메서드만 쓰는 쪽은
     * 그 주문의 자릿수(`BaseMoney::forOrder()`)를 먼저 넘긴다.
     *
     * @param  BaseMoney  $money  기준 통화 자릿수
     * @return static 자신
     */
    public function usingMoney(BaseMoney $money): static
    {
        $this->money = $money;

        return $this;
    }

    /**
     * 쿠폰 판정·할인액 규칙을 반환합니다 (최대 혜택 쿠폰 찾기와 같은 규칙).
     *
     * @return CouponRules 규칙
     */
    protected function couponRules(): CouponRules
    {
        return $this->couponRules ??= app(CouponRules::class);
    }

    /**
     * 이번 계산의 자료 보관함으로 한 번만 읽습니다.
     *
     * @param  string  $key  키
     * @param  \Closure  $load  읽기
     * @return mixed 값
     */
    protected function remember(string $key, \Closure $load): mixed
    {
        return $this->reads !== null ? $this->reads->remember($key, $load) : $load();
    }

    /**
     * 이번 계산의 기준 통화 자릿수를 정합니다.
     *
     * 판 1(1.5.0 이전 주문 재계산)은 그때처럼 정수, 스냅샷 재계산은 주문 시점 통화 스냅샷, 새 계산은 지금 설정을 따른다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @return BaseMoney 자릿수 규칙
     */
    protected function resolveMoney(CalculationInput $input): BaseMoney
    {
        if ($input->calculationVersion() < 2) {
            return new BaseMoney;
        }
        $snapshot = $input->metadata['currency_snapshot'] ?? null;

        return BaseMoney::forBaseCurrency(is_array($snapshot) ? $snapshot : null, $this->currencyService);
    }

    /**
     * 소수 통화의 합산 잔차를 지웁니다 (정수 통화는 받은 값 그대로).
     *
     * @param  int|float  $amount  금액
     * @return int|float 금액
     */
    protected function settle(int|float $amount): int|float
    {
        return $this->money->scale === 0 ? $amount : $this->money->of($amount);
    }

    /**
     * 주문 계산 실행 (9단계)
     *
     * @param  CalculationInput  $input  계산 입력 데이터
     * @return OrderCalculationResult 계산 결과
     */
    public function calculate(CalculationInput $input): OrderCalculationResult
    {
        // 이번 계산의 외부 배송비 API 폴백 기록을 비운다(B9) — 서비스 인스턴스가 재사용돼도 앞 계산의 기록이 섞이지 않게.
        $this->shippingApiFallbacks = [];
        $this->reads = $input->reads ?? new CalculationReads;
        $this->activeRules = CalculationRules::forVersion($input->calculationVersion());
        $this->money = $this->resolveMoney($input);
        $this->saleDiscountMeta = null;
        $this->autoCouponMeta = null;
        $this->autoCouponDependsOnPaymentMethod = false;
        $this->currentDiscountContext = ! ($input->metadata['snapshot_mode'] ?? false) ? $this->buildDiscountContext($input) : null;
        $this->couponMonthCaps = [];
        $this->gradeEarnBonus = [];
        $this->gradeSnapshot = $this->resolveGradeSnapshot($input);

        // 아이템 데이터 준비 (상품/옵션 정보 로드 또는 스냅샷 사용)
        $preparedItems = $this->prepareItems($input->items, $input);

        if (empty($preparedItems)) {
            return new OrderCalculationResult;
        }
        $this->optionProductMap = [];
        foreach ($preparedItems as $item) {
            $this->optionProductMap[$item['product_option_id']] = (int) ($item['product']->id ?? $item['product_id'] ?? 0);
        }

        // 쿠폰 정보 로드 (주문/배송비 쿠폰)
        // 스냅샷 재계산(부분취소·교환·반품)은 주문 뒤 삭제(soft delete)된 쿠폰도 그대로 읽는다
        $snapshotCoupons = (bool) ($input->metadata['snapshot_mode'] ?? false);
        $coupons = $this->loadCoupons($input->couponIssueIds, $snapshotCoupons);

        // 상품별 쿠폰 정보 로드
        $itemCouponIds = $this->extractCouponIdsFromItemCoupons($input->itemCoupons);
        $itemCouponIssues = $this->loadCoupons($itemCouponIds, $snapshotCoupons);

        $validationErrors = [];

        // 단계 1: 옵션별 판매금액 계산
        // Before: 단가/수량 조작 가능 (회원등급 할인, 프로모션 단가 등)
        $preparedItems = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_item_subtotals',
            $preparedItems,
            $input
        );
        $itemSubtotals = $this->calculateItemSubtotals($preparedItems);
        // After: 계산된 소계 수정 가능
        $itemSubtotals = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_item_subtotals',
            $itemSubtotals,
            $preparedItems
        );

        // 단계 1-b: 판매가 할인 — 타임세일·기획전·등급 상시할인. v1(1.5.0 이전 주문 재계산)은 판 분기로 건너뛴다.
        if ($this->activeRules->hasSaleDiscountStep()) {
            $itemSubtotals = $this->applySaleDiscounts($itemSubtotals, $preparedItems, $input);
            // After: 판매가 할인 결과 수정 가능 (줄별 sale_discount·sale_discounts·coupon_blocked)
            $itemSubtotals = HookManager::applyFilters(
                'sirsoft-ecommerce.calculation.after_sale_discount',
                $itemSubtotals,
                $preparedItems,
                $input
            );
        }

        // 자동 적용 쿠폰 — 판매가 할인 층이 있는 v2 계산, 스냅샷 재계산이 아닐 때만. 확정된 주문은 실제
        // 발급 ID 로 바뀌어 있어 위 로드가 읽는다. 판매가 할인(쿠폰 사용 불가 줄·판매가 할인 받은 줄) 뒤에 골라야 후보가
        // 쿠폰 자체 제한(적용 범위·최소 주문금액·공통 조건)을 실제 적용과 같은 줄로 판정한다.
        if ($this->activeRules->hasSaleDiscountStep() && ! ($input->metadata['snapshot_mode'] ?? false)) {
            [$coupons, $itemCouponIssues] = $this->injectAutoCoupons($coupons, $itemCouponIssues, $preparedItems, $input, $itemSubtotals);
        }

        // 쿠폰 조합 가능 여부 검증 (is_combinable) — 전체 슬롯 통합 1회 (A15/MP06)
        // 슬롯별 독립 검증은 "상품별(false) 1개 + 주문(true) 1개" 같은 슬롯 교차 조합을
        // 각 슬롯 count=1 이라 놓친다. 적용 대상 전체 쿠폰을 한 집합으로 모아 1회 검증한다.
        // 스냅샷 모드(환불 재계산)에서도 동일 검증한다(2026-06-19 확정).
        $allAppliedCoupons = $this->collectAllCouponsForCombination($coupons, $itemCouponIssues);
        $combinationViolations = $this->findNonCombinableViolations($allAppliedCoupons);
        foreach ($combinationViolations as $violationIssue) {
            $validationErrors[] = ValidationError::notCombinable($violationIssue->coupon->id)->forIssue($violationIssue->id);
        }
        // 위반(중복불가) 쿠폰은 할인 적용에서 제외 — 에러만 담고 할인은 먹는 모순 방지 (소프트 표면화/MP06).
        // 적용 입력(주문/배송/상품 슬롯 + itemCoupons 매핑)에서 위반 발급ID 를 미리 걸러낸다.
        // 단, 스냅샷 모드(환불 재계산)는 이미 확정된 주문이 실제로 적용한 쿠폰을 그대로 재현해야 하므로
        // 제외하지 않는다(검증 오류는 위에서 동일하게 표면화). 위반 조합은 주문 확정 시점 422 하드 차단으로
        // 애초에 확정될 수 없으므로 정상 흐름에서 스냅샷에 위반 조합이 존재하지 않는다.
        $combinationSnapshotMode = $input->metadata['snapshot_mode'] ?? false;
        if (! empty($combinationViolations) && ! $combinationSnapshotMode) {
            $excludedCouponIssueIds = array_map(fn ($issue) => $issue->id, $combinationViolations);
            $coupons = array_values(array_filter(
                $coupons,
                fn ($issue) => ! in_array($issue->id, $excludedCouponIssueIds, true)
            ));
            $itemCouponIssues = array_values(array_filter(
                $itemCouponIssues,
                fn ($issue) => ! in_array($issue->id, $excludedCouponIssueIds, true)
            ));
            $filteredItemCoupons = [];
            foreach ($input->itemCoupons as $optionId => $issueIds) {
                $kept = array_values(array_filter(
                    (array) $issueIds,
                    fn ($issueId) => ! in_array((int) $issueId, $excludedCouponIssueIds, true)
                ));
                if (! empty($kept)) {
                    $filteredItemCoupons[$optionId] = $kept;
                }
            }
            $input->itemCoupons = $filteredItemCoupons;
        }

        // 단계 2: 상품/카테고리 할인쿠폰 적용
        $productCoupons = $this->filterCouponsByType($coupons, CouponTargetType::PRODUCT_AMOUNT);
        // Before: 쿠폰 목록 조작 가능 (자동 쿠폰 주입 등)
        $productCoupons = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_product_discount',
            $productCoupons,
            $itemSubtotals,
            $preparedItems
        );
        [$itemsAfterProductDiscount, $productPromotions, $productErrors] = $this->applyProductCoupons(
            $itemSubtotals,
            $productCoupons,
            $preparedItems,
            $input->itemCoupons,
            $itemCouponIssues,
            $input
        );
        // After: 할인 결과 수정 가능
        $itemsAfterProductDiscount = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_product_discount',
            $itemsAfterProductDiscount,
            $productCoupons,
            $preparedItems
        );
        $validationErrors = array_merge($validationErrors, $productErrors);

        // 단계 2-b: 과세/면세 금액 분류
        $taxClassification = $this->classifyTaxStatus($preparedItems, $itemsAfterProductDiscount);
        $taxClassification = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_tax_classification',
            $taxClassification,
            $preparedItems,
            $itemsAfterProductDiscount
        );

        // 단계 3: 배송비 계산 (정책별 그룹)
        // Before: 배송정책 그룹 조작 가능 (지역별 정책 변경 등)
        $shippingContext = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_shipping_fee',
            [
                'prepared_items' => $preparedItems,
                'discounted_items' => $itemsAfterProductDiscount,
                'shipping_address' => $input->shippingAddress,
            ],
            $input
        );
        $shippingCalculation = $this->calculateShippingFee(
            $shippingContext['prepared_items'],
            $shippingContext['discounted_items'],
            $shippingContext['shipping_address'] ?? $input->shippingAddress,
            $input
        );
        // After: 계산된 배송비 수정 가능
        $shippingCalculation = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_shipping_fee',
            $shippingCalculation,
            $preparedItems,
            $itemsAfterProductDiscount
        );

        // 단계 3-b: 등급 배송비 혜택 — 배송비쿠폰보다 먼저, 할인 줄로(배송 행 금액은 그대로)
        if ($this->activeRules->hasGradeShippingBenefit()) {
            $shippingCalculation = $this->applyGradeShippingBenefit($shippingCalculation, $input);
        }

        // 단계 4: 배송비 할인쿠폰 적용
        $shippingCoupons = $this->filterCouponsByType($coupons, CouponTargetType::SHIPPING_FEE);
        // Before: 배송비 쿠폰 목록 조작 가능
        $shippingCoupons = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_shipping_discount',
            $shippingCoupons,
            $shippingCalculation
        );
        [$shippingAfterDiscount, $shippingPromotions, $shippingErrors] = $this->applyShippingCoupon(
            $shippingCalculation,
            $shippingCoupons,
            $input,
            $itemsAfterProductDiscount
        );
        // After: 배송비 할인 결과 수정 가능
        $shippingAfterDiscount = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_shipping_discount',
            $shippingAfterDiscount,
            $shippingCoupons
        );
        $validationErrors = array_merge($validationErrors, $shippingErrors);

        // 단계 5: 주문금액 할인쿠폰 적용
        $orderCoupons = $this->filterCouponsByType($coupons, CouponTargetType::ORDER_AMOUNT);
        // Before: 주문 쿠폰 목록 조작 가능
        $orderCoupons = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_order_discount',
            $orderCoupons,
            $itemsAfterProductDiscount,
            $preparedItems
        );
        [$itemsAfterOrderDiscount, $orderPromotions, $orderErrors] = $this->applyOrderCoupon(
            $itemsAfterProductDiscount,
            $orderCoupons,
            $preparedItems,
            $input
        );
        // After: 주문 할인 결과 수정 가능
        $itemsAfterOrderDiscount = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_order_discount',
            $itemsAfterOrderDiscount,
            $orderCoupons,
            $preparedItems
        );
        $validationErrors = array_merge($validationErrors, $orderErrors);

        // 자동 적용 쿠폰은 고객이 고르지 않았다 — 실제 적용 단계에서 조건 불충족으로 빠진 자동 쿠폰은 오류가 아니라
        // 후보에서 빠진 것이다. 오류로 남기면 주문 생성이 막힌다.
        $validationErrors = $this->dropAutoCouponErrors($validationErrors);

        // 단계 6: 최종 결제금액 계산
        // Before: 결제금액 계산 전 데이터 조작 가능 (수수료 추가 등)
        $paymentContext = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_payment_amount',
            [
                'discounted_items' => $itemsAfterOrderDiscount,
                'shipping_result' => $shippingAfterDiscount,
            ],
            $input
        );
        $paymentCalculation = $this->calculatePaymentAmount(
            $paymentContext['discounted_items'],
            $paymentContext['shipping_result']
        );
        // After: 계산된 결제금액 수정 가능
        $paymentCalculation = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_payment_amount',
            $paymentCalculation,
            $itemsAfterOrderDiscount,
            $shippingAfterDiscount
        );

        // 단계 7: 마일리지 사용 차감
        $pointsUsageResult = $this->applyPointsUsage(
            $paymentCalculation['payment_amount'],
            $input->usePoints,
            $itemsAfterOrderDiscount,
            $input
        );
        // After: 마일리지 사용 후 추가 결제 수단 처리 가능 (예치금, 상품권 등)
        $pointsUsageResult = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_points_usage',
            $pointsUsageResult,
            $paymentCalculation['payment_amount'],
            $itemsAfterOrderDiscount,
            $input
        );

        // 단계 7-b: 과세 확정 — v2 는 모든 공제(판매가 할인·상품쿠폰·주문쿠폰 몫·적립금 몫) 뒤 금액으로
        // 과세·면세·영세 금액과 부가세를 다시 낸다. 2-b 는 종류만 정한 잠정 값이다.
        if ($this->activeRules->finalizesTaxAfterDeductions()) {
            $taxClassification = $this->finalizeTaxClassification($taxClassification, $itemsAfterOrderDiscount, $pointsUsageResult);
            $taxClassification = HookManager::applyFilters(
                'sirsoft-ecommerce.calculation.after_tax_finalization',
                $taxClassification,
                $preparedItems,
                $itemsAfterOrderDiscount,
                $pointsUsageResult,
                $input
            );
        }

        // 단계 8: 적립 마일리지 계산 (마일리지 사용 후 금액 기준)
        $pointsPerItem = $this->calculatePointsEarning(
            $preparedItems,
            $itemsAfterOrderDiscount,
            $pointsUsageResult,
            $input
        );
        $pointsPerItem = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_points_earning',
            $pointsPerItem,
            $preparedItems,
            $itemsAfterOrderDiscount,
            $pointsUsageResult
        );
        $totalPointsEarning = $this->sumPointsEarning($pointsPerItem);

        // 단계 9: 최종 지불금액 계산
        // Before: 최종 결과 빌드 전 데이터 조작 가능 (마일리지 사용 수정 등)
        $finalContext = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.before_final_result',
            [
                'prepared_items' => $preparedItems,
                'item_subtotals' => $itemSubtotals,
                'items_after_product_discount' => $itemsAfterProductDiscount,
                'items_after_order_discount' => $itemsAfterOrderDiscount,
                'points_per_item' => $pointsPerItem,
                'tax_classification' => $taxClassification,
                'shipping_result' => $shippingAfterDiscount,
                'points_usage_result' => $pointsUsageResult,
                'payment_calculation' => $paymentCalculation,
            ],
            $input
        );
        $finalResult = $this->buildFinalResult(
            $finalContext['prepared_items'],
            $finalContext['item_subtotals'],
            $finalContext['items_after_product_discount'],
            $finalContext['items_after_order_discount'],
            $finalContext['points_per_item'],
            $finalContext['tax_classification'],
            $finalContext['shipping_result'],
            $finalContext['points_usage_result'],
            $finalContext['payment_calculation'],
            $productPromotions,
            $orderPromotions,
            $shippingPromotions,
            $totalPointsEarning,
            $validationErrors,
            $input
        );
        // After: 최종 결과 수정 가능
        // - 플러그인에서 metadata 추가 (리워드, 예치금, 회원등급 할인 등)
        // - 검증 오류 추가
        // - items[].metadata, summary.metadata, metadata 모두 수정 가능
        $finalResult = HookManager::applyFilters(
            'sirsoft-ecommerce.calculation.after_final_result',
            $finalResult,
            $input
        );

        return $finalResult;
    }

    /**
     * 계산용 아이템 데이터를 준비합니다.
     *
     * 스냅샷이 있으면 DB 조회 대신 스냅샷 데이터를 사용합니다 (환불 재계산용).
     *
     * @param  CalculationItem[]  $items  계산 아이템 목록
     * @param  CalculationInput|null  $input  계산 입력 (스냅샷 모드 판별용)
     * @return array 상품/옵션 정보가 로드된 아이템 배열
     */
    protected function prepareItems(array $items, ?CalculationInput $input = null): array
    {
        $preparedItems = [];
        $shippingPolicySnapshots = $input?->shippingPolicySnapshots ?? [];

        foreach ($items as $item) {
            // 스냅샷 모드: 주문 시점 데이터로 구성 (DB 조회 없음)
            if ($item->productSnapshot !== null && $item->optionSnapshot !== null) {
                $shippingPolicyId = null;
                if (isset($shippingPolicySnapshots[$item->productOptionId]['policy_id'])) {
                    $shippingPolicyId = (int) $shippingPolicySnapshots[$item->productOptionId]['policy_id'];
                }

                $snapshotProduct = new SnapshotProduct($item->productSnapshot, $shippingPolicyId);
                $snapshotOption = new SnapshotProductOption($item->optionSnapshot, $snapshotProduct->selling_price);

                // 스냅샷 모드(환불 재계산): 주문 시점 동결된 추가옵션 스냅샷을 그대로 사용
                $additionalSnapshot = $item->additionalOptionsSnapshot ?? [];
                $additionalTotal = $this->sumAdditionalOptionsSnapshot($additionalSnapshot);

                $preparedItems[] = [
                    'cart_id' => $item->cartId,
                    'product_id' => $item->productId,
                    'product_option_id' => $item->productOptionId,
                    'quantity' => $item->quantity,
                    'product' => $snapshotProduct,
                    'product_option' => $snapshotOption,
                    'unit_price' => $snapshotOption->getSellingPrice(),
                    'additional_options_total' => $additionalTotal,
                    'additional_options_snapshot' => $additionalSnapshot,
                    '_snapshot_mode' => true,
                ];

                continue;
            }

            // 통상 모드: DB에서 상품/옵션 정보 로드
            $productOption = $this->reads?->option((int) $item->productOptionId) ?? $this->productOptionRepository->findWithRelations(
                $item->productOptionId,
                ['product.categories', 'product.shippingPolicy']
            );

            if (! $productOption || ! $productOption->product) {
                continue;
            }

            // 추가옵션: value_id 기준 서버 재조회 (클라 가격 신뢰 금지)
            [$additionalTotal, $additionalSnapshot] = $this->resolveAdditionalOptions(
                $item->productId,
                $item->additionalOptionSelections ?? []
            );

            $preparedItems[] = [
                'cart_id' => $item->cartId,
                'product_id' => $item->productId,
                'product_option_id' => $item->productOptionId,
                'quantity' => $item->quantity,
                'product' => $productOption->product,
                'product_option' => $productOption,
                'unit_price' => $productOption->getSellingPrice(),
                'additional_options_total' => $additionalTotal,
                'additional_options_snapshot' => $additionalSnapshot,
            ];
        }

        return $preparedItems;
    }

    /**
     * 쿠폰 정보를 로드합니다.
     *
     * 스냅샷 재계산이면 주문 뒤 삭제(soft delete)된 쿠폰도 읽는다 — 확정된 주문이 실제로 쓴 쿠폰을
     * 현재 쿠폰 상태와 무관하게 재현해야 한다. 쿠폰 행 자체가 없는 발급은 뺀다(널 안전).
     *
     * @param  int[]  $couponIssueIds  쿠폰 발급 ID 배열
     * @param  bool  $includeTrashedCoupons  삭제된 쿠폰 포함 여부 (스냅샷 재계산)
     * @return CouponIssue[] 쿠폰 발급 정보 배열
     */
    protected function loadCoupons(array $couponIssueIds, bool $includeTrashedCoupons = false): array
    {
        if (empty($couponIssueIds)) {
            return [];
        }

        $ready = [];
        if (! $includeTrashedCoupons) {
            foreach ($couponIssueIds as $issueId) {
                if (($issue = $this->reads?->couponIssue((int) $issueId)) !== null) {
                    $ready[(int) $issueId] = $issue;
                }
            }
            $couponIssueIds = array_values(array_filter($couponIssueIds, fn ($id) => ! isset($ready[(int) $id])));
            if ($couponIssueIds === []) {
                return array_values(array_filter($ready, fn (CouponIssue $issue) => $issue->coupon !== null));
            }
        }

        $with = ['coupon.includedProducts', 'coupon.excludedProducts', 'coupon.includedCategories', 'coupon.excludedCategories'];
        if ($includeTrashedCoupons) {
            // 'coupon' 제약을 중첩 관계보다 먼저 둬야 Eloquent 가 이 제약으로 쿠폰을 읽는다
            $with = ['coupon' => fn ($query) => $query->withTrashed(), ...$with];
        }

        return array_values(array_filter(
            [...array_values($ready), ...$this->couponIssueRepository->findByIdsWithRelations($couponIssueIds, $with)],
            fn (CouponIssue $issue) => $issue->coupon !== null
        ));
    }

    /**
     * 쿠폰을 타입별로 필터링합니다.
     *
     * @param  CouponIssue[]  $coupons  쿠폰 발급 목록
     * @param  CouponTargetType  $type  쿠폰 적용 대상 타입
     * @return CouponIssue[] 필터링된 쿠폰 목록
     */
    protected function filterCouponsByType(array $coupons, CouponTargetType $type): array
    {
        return array_filter($coupons, fn (CouponIssue $issue) => $issue->coupon->target_type === $type);
    }

    /**
     * 단계 1: 옵션별 판매금액을 계산합니다.
     *
     * @param  array  $preparedItems  준비된 아이템 배열
     * @return array 옵션별 소계 배열 [product_option_id => subtotal]
     */
    protected function calculateItemSubtotals(array $preparedItems): array
    {
        $subtotals = [];

        foreach ($preparedItems as $item) {
            // 안B: unit_price 는 원옵션가 유지, 추가옵션은 단위 합계로 분리 보유.
            // subtotal = (원옵션가 + 추가옵션 단위 합계) × 수량 (D6)
            $additionalTotal = $this->money->of($item['additional_options_total'] ?? 0);
            $subtotal = $this->settle(($item['unit_price'] + $additionalTotal) * $item['quantity']);
            $optionId = $item['product_option_id'];

            // 같은 상품옵션이 여러 아이템으로 올 수 있다 — 대입하지 말고 누적한다.
            //
            // 한 주문에 같은 상품옵션이 여러 행으로 남는 것은 정상이다: 교환·반품의 수량 분할,
            // per-line 상태 분할, 같은 옵션 재구매가 모두 그렇게 만든다. 재계산은 살아 있는
            // 주문행을 그대로 아이템으로 넘기므로 같은 `product_option_id` 가 두 번 온다.
            //
            // 종전에는 여기서 대입해 뒤 행이 앞 행을 덮어썼다. 그러면 두 행 중 하나가 통째로
            // 사라져 **그 행을 빼도 합계가 그대로**이고, 환불 미리보기의 차액이 0이 되어
            // 정당한 환불이 막혔다(S3-D4 · 실측: 텀블러 28,000 한 행 증발).
            //
            // 키 구조(`[product_option_id => …]`)는 그대로 둔다 — 쿠폰 안분·마일리지·과세 분류·
            // 배송정책 그룹이 이 키로 결과를 되찾는다. 이미 취소·교환으로 닫힌 행은 호출자
            // (`OrderAdjustmentService::buildRecalcInput()`)가 아이템에서 빼고 넘기므로,
            // 누적이 닫힌 행까지 더해 과다 계상하는 일은 없다.
            if (isset($subtotals[$optionId])) {
                $subtotals[$optionId]['quantity'] += $item['quantity'];
                $subtotals[$optionId]['subtotal'] = $this->settle($subtotals[$optionId]['subtotal'] + $subtotal);

                continue;
            }

            $subtotals[$optionId] = [
                'unit_price' => $item['unit_price'],
                'additional_options_total' => $additionalTotal,
                'quantity' => $item['quantity'],
                'subtotal' => $subtotal,
            ];
        }

        return $subtotals;
    }

    /**
     * itemCoupons에서 모든 쿠폰 발급 ID를 추출합니다.
     *
     * @param  array<int, int[]>  $itemCoupons  상품옵션별 쿠폰 매핑
     * @return int[] 쿠폰 발급 ID 배열
     */
    protected function extractCouponIdsFromItemCoupons(array $itemCoupons): array
    {
        $allCouponIds = [];
        foreach ($itemCoupons as $couponIds) {
            $allCouponIds = array_merge($allCouponIds, $couponIds);
        }

        return array_values(array_unique($allCouponIds));
    }

    /**
     * 단계 2: 상품/카테고리 할인쿠폰을 적용합니다.
     *
     * 스냅샷 모드에서는 쿠폰 규칙(할인값/유형)을 스냅샷 값으로 사용하고,
     * 스코프 검증(상품/카테고리 범위)을 스킵합니다.
     *
     * @param  array  $itemSubtotals  옵션별 소계 배열
     * @param  array  $coupons  상품쿠폰 목록 (주문 레벨에서 지정된 상품 쿠폰)
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  array<int, int[]>  $itemCoupons  상품옵션별 쿠폰 매핑 [상품옵션ID => [쿠폰발급ID, ...]]
     * @param  CouponIssue[]  $itemCouponIssues  상품별 쿠폰 발급 정보
     * @param  CalculationInput|null  $input  계산 입력 (스냅샷 모드용)
     * @return array [아이템별 할인 후 금액, AppliedPromotions, ValidationError[]]
     */
    protected function applyProductCoupons(
        array $itemSubtotals,
        array $coupons,
        array $preparedItems,
        array $itemCoupons = [],
        array $itemCouponIssues = [],
        ?CalculationInput $input = null
    ): array {
        $discountedItems = $itemSubtotals;
        $appliedPromotions = new AppliedPromotions;
        $validationErrors = [];

        $snapshotMode = $input->metadata['snapshot_mode'] ?? false;
        $couponSnapshots = $input->metadata['coupon_snapshots'] ?? [];

        // per_user_limit: 이번 주문에서 동일 coupon_id 적용 누적 (축2 — 주문 내 중복).
        // 상품별 슬롯(itemCoupons)·주문레벨 상품 슬롯에서 공유한다 (U13b/MP06).
        $couponUsageCount = [];
        // 공통 조건 한도를 쿠폰별로 누적한다
        $itemCouponCapUsed = [];
        // 이번 주문에서 할인에 쓴 발급 ID — 발급 쿠폰 한 장은 한 주문에서 한 번만 쓴다. 상품별 자리와 주문 자리가 함께 쓴다.
        $usedIssueIds = [];

        // 상품별 쿠폰 적용 (itemCoupons)
        if (! empty($itemCoupons) && ! empty($itemCouponIssues)) {
            // 쿠폰 발급 ID를 키로 하는 맵 생성
            $couponIssueMap = [];
            foreach ($itemCouponIssues as $couponIssue) {
                $couponIssueMap[$couponIssue->id] = $couponIssue;
            }

            // 각 상품옵션에 지정된 쿠폰 적용
            foreach ($itemCoupons as $optionId => $couponIds) {
                // 이번 계산에 없는 줄(부분취소로 다 빠진 줄)의 쿠폰은 적용하지 않는다. 빈 줄에 0원으로 「적용」하면
                // 재계산 적용 목록에 남아 쿠폰 반환(detectRestoredCoupons)에서 빠지고, 고객 쿠폰이 전체 취소 때까지 묶인다.
                if (! isset($discountedItems[$optionId])) {
                    continue;
                }
                foreach ($couponIds as $couponIssueId) {
                    if (! isset($couponIssueMap[$couponIssueId])) {
                        continue;
                    }

                    $couponIssue = $couponIssueMap[$couponIssueId];
                    $coupon = $couponIssue->coupon;
                    $snapshot = $couponSnapshots[$couponIssueId] ?? null;

                    // 이미 확정된 주문의 재계산은 주문 당시 금액을 재현해야 하므로 새로 판정하지 않는다
                    if (! $snapshotMode) {
                        $slotError = $this->checkItemCouponSlot($couponIssue, $optionId, $preparedItems, $usedIssueIds);
                        if ($slotError !== null) {
                            $validationErrors[] = $slotError;

                            continue;
                        }
                    }

                    // 「쿠폰 사용 불가」 판매가 할인 줄·판매가 할인 받은 줄 제외 쿠폰,
                    // 쿠폰 공통 조건의 대상·제외·이미 할인 중 제외 (4-G 「target_scope 와 AND」)
                    if ($this->lineBlockedForCoupon($discountedItems[$optionId] ?? [], $coupon, $snapshot)
                        || ! $this->couponLineMatches($coupon, $discountedItems[$optionId] ?? [], $optionId, $preparedItems)) {
                        $validationErrors[] = ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);

                        continue;
                    }

                    // 상품 쿠폰 min_order_amount: 적용 대상 옵션 소계 기준 (U13b/MP06)
                    $applicableSubtotal = $this->money->of(
                        $discountedItems[$optionId]['discounted_subtotal']
                        ?? $discountedItems[$optionId]['subtotal']
                        ?? 0
                    );

                    // 쿠폰 검증
                    $error = $this->validateCoupon(
                        $couponIssue,
                        $itemSubtotals,
                        $preparedItems,
                        $snapshotMode,
                        $this->money->of($snapshot['min_order_amount'] ?? 0),
                        $applicableSubtotal
                    );
                    if ($error !== null) {
                        $validationErrors[] = $error;

                        continue;
                    }

                    // 사용자별 사용 한도 검증 (per_user_limit 축1+축2 — U13b/MP06)
                    $limitError = $this->checkPerUserLimit($couponIssue, $input, $snapshotMode, $couponUsageCount);
                    if ($limitError !== null) {
                        $validationErrors[] = $limitError;

                        continue;
                    }

                    // 해당 상품옵션에만 할인 적용
                    $currentSubtotal = $discountedItems[$optionId]['discounted_subtotal']
                        ?? $discountedItems[$optionId]['subtotal']
                        ?? 0;

                    // 같은 옵션이 여러 번 적힌 기록은 줄마다 거듭 깎인 과거 주문이다 — 재계산이 그때 할인(원래 소계 기준, 남은
                    // 줄 수까지)을 재현하지 않으면 일부만 반품한 고객이 덜 돌려받는다
                    $recorded = $snapshotMode
                        ? array_filter((array) ($snapshot['applied_items'] ?? []), fn ($row) => (string) ($row['product_option_id'] ?? '') === (string) $optionId)
                        : [];
                    $times = 1;
                    $discountBase = $currentSubtotal;
                    if (count($recorded) > 1) {
                        $times = count($this->couponLinesOncePerOption(
                            array_filter($preparedItems, fn ($item) => (string) $item['product_option_id'] === (string) $optionId),
                            $recorded
                        ));
                        $discountBase = $this->settle(($discountedItems[$optionId]['subtotal'] ?? 0) - ($discountedItems[$optionId]['sale_discount'] ?? 0));
                    }

                    // 상품금액 쿠폰 정액할인: 수량만큼 할인
                    $targetType = $snapshot['target_type'] ?? $coupon->target_type->value;
                    $itemQuantity = ($targetType === CouponTargetType::PRODUCT_AMOUNT->value || $targetType === 'product_amount')
                        ? ($discountedItems[$optionId]['quantity'] ?? 1)
                        : 1;

                    $discount = $this->calculateCouponDiscount($coupon, $discountBase, $this->couponSnapshotForLine($snapshot, $optionId), $itemQuantity);
                    if ($times > 1) {
                        $discount = $this->settle($discount * $times);
                        $maxDiscountAmount = $this->money->of($snapshot['max_discount_amount'] ?? 0);
                        if ($maxDiscountAmount > 0) {
                            $discount = min($discount, $maxDiscountAmount);
                        }
                    }
                    // 공통 조건 한도 (주문 1건·회원 월) — 같은 쿠폰이 여러 줄에 걸리면 누적으로 자른다
                    $conditionCap = $this->couponConditionCap($coupon, $snapshot, $snapshotMode);
                    if ($conditionCap !== null) {
                        $discount = max(0, min($discount, $this->settle($conditionCap - ($itemCouponCapUsed[$coupon->id] ?? 0))));
                        $itemCouponCapUsed[$coupon->id] = $this->settle(($itemCouponCapUsed[$coupon->id] ?? 0) + $discount);
                    }

                    $discountedItems[$optionId]['coupon_discount'] = $this->settle(($discountedItems[$optionId]['coupon_discount'] ?? 0) + $discount);
                    $discountedItems[$optionId]['discounted_subtotal'] = $this->settle($currentSubtotal - $discount);

                    // 적용 프로모션 기록 (스냅샷 규칙 우선)
                    $defaultCurrency = $this->currencyService->getDefaultCurrency();
                    $appliedPromotions->addCoupon(new CouponApplication(
                        couponId: $coupon->id,
                        couponIssueId: $couponIssue->id,
                        autoApplied: (bool) $couponIssue->getAttribute('auto_applied'),
                        name: $coupon->getLocalizedName(),
                        targetType: $snapshot['target_type'] ?? $coupon->target_type->value,
                        targetScope: $snapshot['target_scope'] ?? $coupon->target_scope?->value,
                        discountType: $snapshot['discount_type'] ?? $coupon->discount_type->value,
                        discountValue: (float) ($snapshot['discount_value'] ?? $coupon->discount_value),
                        totalDiscount: $discount,
                        totalDiscountFormatted: $this->currencyService->formatPrice($discount, $defaultCurrency),
                        minOrderAmount: $this->money->of($coupon->min_order_amount),
                        maxDiscountAmount: $this->money->of($coupon->discount_max_amount ?? 0),
                        allowOnSaleDiscounted: $this->couponPolicyValue($coupon, $snapshot, 'allow_on_sale_discounted', true),
                        conditions: $this->couponPolicyValue($coupon, $snapshot, 'conditions'),
                        targetGradeIds: $this->couponPolicyValue($coupon, $snapshot, 'target_grade_ids'),
                        memberMonthCap: $this->couponMonthCapFor($coupon, $snapshot),
                        appliedItems: array_map(fn ($share) => [
                            'product_option_id' => $optionId,
                            'discount_amount' => $share,
                            'discount_amount_formatted' => $this->currencyService->formatPrice($share, $defaultCurrency),
                        ], LineAmountAllocator::splitByWeight($discount, array_fill(0, $times, 1), $this->money)),
                    ));
                    $usedIssueIds[$couponIssue->id] = true;
                }
            }
        }

        // 기존 로직: 주문 레벨 상품 쿠폰 적용 (target_scope에 따라 적용)
        // is_combinable 검증은 calculate() 에서 전체 슬롯 통합 1회로 이동(A15/MP06).
        if (! empty($coupons)) {
            foreach ($coupons as $couponIssue) {
                $coupon = $couponIssue->coupon;
                $snapshot = $couponSnapshots[$couponIssue->id] ?? null;

                // 상품별 자리에서 이미 쓴 발급분은 다시 할인하지 않는다
                if (! $snapshotMode && isset($usedIssueIds[$couponIssue->id])) {
                    $validationErrors[] = ValidationError::duplicateIssue($coupon->id)->forIssue($couponIssue->id);

                    continue;
                }

                // 쿠폰 검증 (주문레벨 상품쿠폰: 전체 합계 기준 유지 — override 미전달)
                $error = $this->validateCoupon(
                    $couponIssue,
                    $itemSubtotals,
                    $preparedItems,
                    $snapshotMode,
                    $this->money->of($snapshot['min_order_amount'] ?? 0)
                );
                if ($error !== null) {
                    $validationErrors[] = $error;

                    continue;
                }

                // 사용자별 사용 한도 검증 (per_user_limit 축1+축2 — U13b/MP06)
                $limitError = $this->checkPerUserLimit($couponIssue, $input, $snapshotMode, $couponUsageCount);
                if ($limitError !== null) {
                    $validationErrors[] = $limitError;

                    continue;
                }

                // 적용 대상 아이템 필터링
                // 스냅샷 모드: applied_items가 있으면 해당 상품옵션만, 없으면 전체
                if ($snapshotMode) {
                    $snapshotAppliedItems = $snapshot['applied_items'] ?? null;
                    if ($snapshotAppliedItems !== null) {
                        $appliedOptionIds = array_column($snapshotAppliedItems, 'product_option_id');
                        $targetItems = array_filter($preparedItems, fn ($item) => in_array($item['product_option_id'], $appliedOptionIds));
                    } else {
                        $targetItems = $preparedItems;
                    }
                } else {
                    $targetItems = $this->filterItemsByScope($preparedItems, $coupon);
                    // 「쿠폰 사용 불가」 판매가 할인 줄·판매가 할인 받은 줄 제외 쿠폰
                    $targetItems = array_filter(
                        $targetItems,
                        fn ($item) => ! $this->lineBlockedForCoupon($discountedItems[$item['product_option_id']] ?? [], $coupon, $snapshot)
                            && $this->couponLineMatches($coupon, $discountedItems[$item['product_option_id']] ?? [], $item['product_option_id'], $preparedItems)
                    );
                }
                if (empty($targetItems)) {
                    $validationErrors[] = ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);

                    continue;
                }
                $targetItems = $this->couponLinesOncePerOption($targetItems, $snapshotMode ? (array) ($snapshot['applied_items'] ?? []) : []);

                // 할인 계산 (1단계: 아이템별 할인 산출)
                $totalDiscount = 0;
                $appliedItems = [];

                foreach ($targetItems as $item) {
                    $optionId = $item['product_option_id'];
                    // 원래 소계 기준으로 할인 계산 (병렬 적용) — 판매가 할인 뒤 금액
                    $originalSubtotal = ($discountedItems[$optionId]['subtotal'] ?? 0) - ($discountedItems[$optionId]['sale_discount'] ?? 0);

                    // 상품금액 쿠폰 정액할인: 수량만큼 할인
                    $itemQuantity = $discountedItems[$optionId]['quantity'] ?? 1;

                    $discount = $this->calculateCouponDiscount($coupon, $originalSubtotal, $this->couponSnapshotForLine($snapshot, $optionId), $itemQuantity);
                    // 앞서 적용된 쿠폰을 뺀 남은 금액까지만 깎는다 — 넘으면 줄이 음수가 되어 다른 상품 값까지 깎는다.
                    // 확정된 주문의 재계산은 주문 당시 할인을 재현해야 하므로 자르지 않는다.
                    if (! $snapshotMode) {
                        $discount = max(0, min($discount, $this->settle($originalSubtotal - ($discountedItems[$optionId]['coupon_discount'] ?? 0))));
                    }

                    $totalDiscount = $this->settle($totalDiscount + $discount);
                    $appliedItems[] = [
                        'product_option_id' => $optionId,
                        'discount_amount' => $discount,
                    ];
                }

                // 2단계: 글로벌 최대 할인금액 제한
                // 복수 아이템 적용 시 per-item cap 통과해도 합계가 글로벌 cap 초과 가능
                $maxDiscountAmount = $this->money->of($coupon->discount_max_amount ?? 0);
                if ($maxDiscountAmount > 0 && $totalDiscount > $maxDiscountAmount) {
                    // 비례 안분: 각 아이템 할인액 비율에 따라 cap을 배분
                    $adjustedTotal = 0;
                    for ($i = 0; $i < count($appliedItems); $i++) {
                        if ($i === count($appliedItems) - 1) {
                            // 마지막 아이템: 반올림 오차 보정
                            $appliedItems[$i]['discount_amount'] = $this->money->of($maxDiscountAmount - $adjustedTotal);
                        } else {
                            $appliedItems[$i]['discount_amount'] = $this->money->floor(
                                $maxDiscountAmount * $appliedItems[$i]['discount_amount'] / $totalDiscount
                            );
                            $adjustedTotal += $appliedItems[$i]['discount_amount'];
                        }
                    }
                    $totalDiscount = $maxDiscountAmount;
                }

                // 공통 조건 한도 (주문 1건·회원 월) — 넘으면 줄 할인 비율로 줄인다
                $conditionCap = $this->couponConditionCap($coupon, $snapshot, $snapshotMode);
                if ($conditionCap !== null && $totalDiscount > $conditionCap) {
                    $shares = RemainingApportioner::apportion(array_column($appliedItems, 'discount_amount'), $conditionCap, $this->money);
                    foreach ($appliedItems as $i => $appliedItem) {
                        $appliedItems[$i]['discount_amount'] = $shares[$i] ?? 0;
                    }
                    $totalDiscount = $this->money->sum(array_column($appliedItems, 'discount_amount'));
                }

                // 3단계: discountedItems 업데이트 (글로벌 cap 반영 후)
                foreach ($appliedItems as $appliedItem) {
                    $optionId = $appliedItem['product_option_id'];
                    $discountedItems[$optionId]['coupon_discount'] = $this->settle(($discountedItems[$optionId]['coupon_discount'] ?? 0) + $appliedItem['discount_amount']);
                    $originalSubtotal = ($discountedItems[$optionId]['subtotal'] ?? 0) - ($discountedItems[$optionId]['sale_discount'] ?? 0);
                    $discountedItems[$optionId]['discounted_subtotal'] = $this->settle($originalSubtotal - ($discountedItems[$optionId]['coupon_discount'] ?? 0));
                }

                // 적용 프로모션 기록 (스냅샷 규칙 우선)
                $defaultCurrency = $this->currencyService->getDefaultCurrency();
                $appliedPromotions->addCoupon(new CouponApplication(
                    couponId: $coupon->id,
                    couponIssueId: $couponIssue->id,
                    autoApplied: (bool) $couponIssue->getAttribute('auto_applied'),
                    name: $coupon->getLocalizedName(),
                    targetType: $snapshot['target_type'] ?? $coupon->target_type->value,
                    targetScope: $snapshot['target_scope'] ?? $coupon->target_scope?->value,
                    discountType: $snapshot['discount_type'] ?? $coupon->discount_type->value,
                    discountValue: (float) ($snapshot['discount_value'] ?? $coupon->discount_value),
                    totalDiscount: $totalDiscount,
                    totalDiscountFormatted: $this->currencyService->formatPrice($totalDiscount, $defaultCurrency),
                    minOrderAmount: $this->money->of($coupon->min_order_amount),
                    maxDiscountAmount: $this->money->of($coupon->discount_max_amount ?? 0),
                    allowOnSaleDiscounted: $this->couponPolicyValue($coupon, $snapshot, 'allow_on_sale_discounted', true),
                    conditions: $this->couponPolicyValue($coupon, $snapshot, 'conditions'),
                    targetGradeIds: $this->couponPolicyValue($coupon, $snapshot, 'target_grade_ids'),
                    memberMonthCap: $this->couponMonthCapFor($coupon, $snapshot),
                    appliedItems: array_map(fn ($item) => [
                        'product_option_id' => $item['product_option_id'],
                        'discount_amount' => $item['discount_amount'],
                        'discount_amount_formatted' => $this->currencyService->formatPrice($item['discount_amount'], $defaultCurrency),
                    ], $appliedItems),
                ));
                $usedIssueIds[$couponIssue->id] = true;
            }
        }

        return [$discountedItems, $appliedPromotions, $validationErrors];
    }

    /**
     * 주문 단위 상품 쿠폰을 걸 줄을 옵션마다 한 줄로 줄입니다.
     *
     * 할인은 옵션 합계 금액·수량으로 계산하므로 같은 옵션의 줄마다 걸면 줄 수만큼 거듭 깎인다. 재계산은 주문 당시 할인을
     * 재현한다 — 이미 거듭 깎인 과거 주문은 적용 기록에 같은 옵션이 그 횟수만큼 적혀 있어, 그 횟수와 남은 줄 수 가운데 작은
     * 값만큼 건다. 주문 뒤 행이 나뉜 주문은 기록이 하나라 한 번이고, 적용 기록이 없는 옛 주문도 한 번이다.
     *
     * @param  array<int, array<string, mixed>>  $lines  쿠폰 대상 줄
     * @param  array<int, array<string, mixed>>  $recorded  주문 당시 적용 기록 (새 계산이면 빈 배열)
     * @return array<int, array<string, mixed>> 할인을 계산할 줄
     */
    protected function couponLinesOncePerOption(array $lines, array $recorded): array
    {
        $allowed = array_count_values(array_map('strval', array_column($recorded, 'product_option_id')));
        $seen = [];

        return array_filter($lines, function (array $line) use ($allowed, &$seen): bool {
            $optionId = (string) $line['product_option_id'];
            $seen[$optionId] = ($seen[$optionId] ?? 0) + 1;

            return $seen[$optionId] <= max(1, $allowed[$optionId] ?? 1);
        });
    }

    /**
     * 상품별 쿠폰 자리에 놓인 쿠폰이 그 자리에 쓸 수 있는 것인지 판정합니다.
     *
     * 주문 단위 상품 쿠폰은 종류(`filterCouponsByType`)와 적용 상품(`filterItemsByScope`)을 거르고 들어온다. 상품별
     * 자리는 요청이 준 발급 ID 를 그대로 받으므로 같은 규칙을 여기서 적용한다. 다른 종류의 쿠폰은 제자리로 옮겨 주지
     * 않고 거절한다.
     *
     * @param  CouponIssue  $couponIssue  쿠폰 발급
     * @param  int|string  $optionId  쿠폰을 놓은 상품옵션 ID
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  array<int, bool>  $usedIssueIds  이번 주문에서 이미 할인에 쓴 발급 ID
     * @return ValidationError|null 쓸 수 없으면 오류
     */
    protected function checkItemCouponSlot(CouponIssue $couponIssue, int|string $optionId, array $preparedItems, array $usedIssueIds): ?ValidationError
    {
        $coupon = $couponIssue->coupon;

        if (isset($usedIssueIds[$couponIssue->id])) {
            return ValidationError::duplicateIssue($coupon->id)->forIssue($couponIssue->id);
        }

        $lineItems = array_filter($preparedItems, fn ($item) => (int) $item['product_option_id'] === (int) $optionId);
        if ($coupon->target_type !== CouponTargetType::PRODUCT_AMOUNT || $this->filterItemsByScope($lineItems, $coupon) === []) {
            return ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);
        }

        return null;
    }

    /**
     * 단계 8-a: 옵션별 적립 마일리지를 계산합니다.
     *
     * 적립 마일리지는 주문쿠폰 적용 및 마일리지 사용 후 금액 기준으로 계산됩니다.
     *
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  array  $discountedItems  할인 후 아이템 배열 (주문쿠폰 적용 후)
     * @param  array  $pointsUsageResult  마일리지 사용 결과 (points_by_option 포함)
     * @param  CalculationInput|null  $input  계산 입력 (재계산 시 주문 시점 절사 기준 복원용)
     * @return array 옵션별 마일리지 배열 [product_option_id => points]
     */
    protected function calculatePointsEarning(array $preparedItems, array $discountedItems, array $pointsUsageResult = [], ?CalculationInput $input = null): array
    {
        $pointsPerItem = [];

        // 적립 절사 기준. 재계산(부분취소·추가결제)은 주문 스냅샷을 우선한다 — 설정을 다시 읽으면
        // 운영자가 이후에 바꾼 절사 기준이 과거 주문에 소급 적용돼, 취소하지 않은 잔여분의
        // 적립액이 취소 처리만으로 달라진다.
        $rounding = $input?->mileagePolicySnapshot !== null
            ? MileageRounding::fromOrderSnapshot($input->mileagePolicySnapshot)
            : MileageRounding::normalize($this->resolveMileageCurrencyRule($input));

        // 「적립금을 쓴 주문은 구매 적립 없음」 정책. 재계산은 주문 스냅샷의 정책·사용액을, 새 주문은
        // 지금 설정과 이번 계산의 실제 사용액을 본다 — 절사 기준과 같은 이유로 설정을 과거 주문에 소급하지 않는다.
        // 스냅샷에 키가 없는 옛 주문은 정책이 없던 것으로 본다.
        $noEarnForThisOrder = $input?->mileagePolicySnapshot !== null
            ? (bool) ($input->mileagePolicySnapshot['earn_policy']['no_earn_when_points_used'] ?? false)
                && (float) ($input->mileagePolicySnapshot['used_points'] ?? 0) > 0
            : (bool) $this->settingsService->getSetting('mileage.no_earn_when_points_used', false)
                && (float) ($pointsUsageResult['actual_points'] ?? array_sum($pointsUsageResult['points_by_option'] ?? [])) > 0;

        // 「적립하지 않을 결제수단」 정책. 같은 이유로 재계산은 주문 스냅샷에 남긴 목록과 그 주문의 결제수단을 본다.
        $noEarnForThisOrder = $noEarnForThisOrder || ($input?->mileagePolicySnapshot !== null
            ? UserMileageService::isEarnExcludedMethod(
                $input->mileagePolicySnapshot['earn_policy']['payment_method'] ?? null,
                (array) ($input->mileagePolicySnapshot['earn_policy']['no_earn_payment_methods'] ?? [])
            )
            : UserMileageService::isEarnExcludedMethod(
                $input?->paymentMethod,
                (array) $this->settingsService->getSetting('mileage.no_earn_payment_methods', [])
            ));

        // 비회원 주문은 적립 대상이 아니다 — 적립 발행(`UserMileageService::earnForOrderOption()`)이 회원 ID 없는 주문을 건너뛰므로
        // 「적립 예정」도 0 이어야 받지 못할 적립금을 주문서·완료 화면·주문 상세에 보이지 않는다. 재계산(스냅샷 모드)은 입력에
        // 회원 ID 를 싣지 않으므로 조정 서비스가 남긴 비회원 표시(`metadata.guest_order`)를 본다.
        $snapshotRecalc = $input?->mileagePolicySnapshot !== null || ($input?->metadata['snapshot_mode'] ?? false);
        $noEarnForThisOrder = $noEarnForThisOrder || ($input !== null && ($snapshotRecalc
            ? (bool) ($input->metadata['guest_order'] ?? false)
            : $input->userId === null));

        // 같은 상품옵션 라인이 여럿이면(상태·클레임 분할 뒤 재계산) 결과는 키 하나로 합쳐진다. 정액 적립은
        // 키 전체 수량에 곱해야 한다 — 라인 수량을 키에 대입하면 마지막 라인 수량만 남는다(S-Q26-c).
        $keyQuantity = [];
        foreach ($preparedItems as $item) {
            $keyQuantity[$item['product_option_id']] = ($keyQuantity[$item['product_option_id']] ?? 0) + (int) $item['quantity'];
        }

        foreach ($preparedItems as $item) {
            $optionId = $item['product_option_id'];
            $option = $item['product_option'];

            $baseAmount = $discountedItems[$optionId]['discounted_subtotal']
                ?? $discountedItems[$optionId]['subtotal']
                ?? 0;

            // 주문쿠폰 안분액 차감
            $orderDiscountShare = $discountedItems[$optionId]['order_discount_share'] ?? 0;
            // 마일리지 사용 안분액 차감
            $pointsUsedShare = $pointsUsageResult['points_by_option'][$optionId] ?? 0;

            // 마일리지 기능 비활성 시 주문 시점 적립 "계산" 자체를 수행하지 않는다 (전부 0).
            // mileage_value/mileage_type 은 상품 옵션(상품 등록 당시) 속성이므로,
            // 전역 OFF 면 상품옵션 명시 적립률·기본 적립률 모두 계산 대상에서 제외된다 (정책 확정).
            if (! (bool) $this->settingsService->getSetting('mileage.enabled', false)) {
                $pointsPerItem[$optionId] = 0;

                continue;
            }

            // 적립금을 쓴 주문·적립 제외 결제수단이면 모든 항목 0
            if ($noEarnForThisOrder) {
                $pointsPerItem[$optionId] = 0;

                continue;
            }

            // 적립 대상 금액 계산 (상품쿠폰 할인 후 금액 - 주문쿠폰 안분 - 마일리지 안분)
            $earnableAmount = max(0, $baseAmount - $orderDiscountShare - $pointsUsedShare);

            // 옵션별 마일리지 설정이 있는 경우 활용
            if ($option->mileage_value !== null && $option->mileage_type !== null) {
                if ($option->mileage_type === 'fixed') {
                    // 정액 적립: mileage_value를 그대로 사용 (키 전체 수량 곱)
                    $pointsPerItem[$optionId] = MileageRounding::apply($option->mileage_value * $keyQuantity[$optionId], $rounding);
                } else {
                    // 정률 적립: earnableAmount 기준으로 계산
                    $pointsPerItem[$optionId] = MileageRounding::apply($earnableAmount * $option->mileage_value / 100, $rounding);
                }
            } else {
                // 기본 마일리지 적립율 (설정값, 기본 1%)
                $defaultRate = (float) $this->settingsService->getSetting('mileage.default_earn_rate', 1);
                $pointsPerItem[$optionId] = MileageRounding::apply($earnableAmount * $defaultRate / 100, $rounding);
            }

            // 등급 추가 적립 — % 는 적립 기준액 × %, 정액은 주문상품 줄마다(수량 무관). 상품별 적립값이 정해진
            // 줄에도 얹을지는 주문 당시 설정(등급 스냅샷의 earn_bonus_on_option_value).
            $bonus = $this->gradeEarnBonusFor($earnableAmount, $option->mileage_value !== null && $option->mileage_type !== null, $rounding);
            if ($bonus !== null) {
                $pointsPerItem[$optionId] += $bonus['amount'];
                $this->gradeEarnBonus[$optionId] = $bonus;
            }
        }

        return $pointsPerItem;
    }

    /**
     * 적립 절사 기준을 담은 통화별 마일리지 규칙을 조회합니다.
     *
     * 마일리지는 표시통화가 아니라 기준통화(base_currency)로 적립·정산되므로, 규칙도
     * 기준통화 기준으로 고른다. 스냅샷 모드에서는 주문 시점 기준통화를, 신규 주문에서는
     * 현재 기본 통화를 쓴다. 해당 통화 규칙이 없으면 첫 행(기본 통화 규칙)으로 폴백한다 —
     * `UserMileageService::currencyRule()` 과 같은 해석 규칙이다.
     *
     * @param  CalculationInput|null  $input  계산 입력
     * @return array|null 통화별 마일리지 규칙 (없으면 null → 절사 기본값 적용)
     */
    protected function resolveMileageCurrencyRule(?CalculationInput $input): ?array
    {
        $rules = (array) $this->settingsService->getSetting('mileage.currency_rules', []);

        if ($rules === []) {
            return null;
        }

        $currency = $input->metadata['currency_snapshot']['base_currency']
            ?? $this->currencyService->getDefaultCurrency();

        foreach ($rules as $rule) {
            if (is_array($rule) && ($rule['currency_code'] ?? null) === $currency) {
                return $rule;
            }
        }

        return is_array($rules[0] ?? null) ? $rules[0] : null;
    }

    /**
     * 단계 2-b: 과세/면세/영세 금액을 분류합니다.
     *
     * 실제 과세 종류 = 옵션 지정값 ?? 상품 기본값. 스냅샷 모드는 주문 시점 옵션·상품 스냅샷 값을 쓴다.
     * 영세는 과세표준(taxable_amount)에 들고 그중 영세 몫을 zero_rated_amount 로 따로 싣는다 — 세율 0%.
     *
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  array  $discountedItems  할인 후 아이템 배열
     * @return array 옵션별 분류 [product_option_id => {taxable_amount, zero_rated_amount, tax_free_amount, tax_rate, vat_amount, tax_status}]
     */
    protected function classifyTaxStatus(array $preparedItems, array $discountedItems): array
    {
        $classification = [];

        foreach ($preparedItems as $item) {
            $optionId = $item['product_option_id'];
            $product = $item['product'];
            $amount = $discountedItems[$optionId]['discounted_subtotal']
                ?? $discountedItems[$optionId]['subtotal']
                ?? 0;

            $taxStatus = ProductTaxStatus::resolveEffective(
                $this->optionTaxStatus($item['product_option'] ?? null),
                $product->tax_status instanceof ProductTaxStatus ? $product->tax_status : null,
            );

            // 세율은 상품별로 다를 수 있다. 스냅샷 모드에서는 주문 시점 세율이 그대로 쓰여
            // 관리자가 이후 상품 세율을 바꿔도 기존 주문의 부가세가 소급 변경되지 않는다.
            // 영세는 상품 세율과 무관하게 0% 다(상품의 tax_rate 저장값은 건드리지 않는다).
            $taxRate = match ($taxStatus) {
                ProductTaxStatus::TAXABLE => $this->taxableRateOf($product),
                ProductTaxStatus::ZERO_RATED => 0.0,
                ProductTaxStatus::TAX_FREE => null,
            };
            $taxableAmount = $taxStatus->isInTaxBase() ? $amount : 0;

            $classification[$optionId] = [
                'taxable_amount' => $taxableAmount,
                'zero_rated_amount' => $taxStatus === ProductTaxStatus::ZERO_RATED ? $amount : 0,
                'tax_free_amount' => $taxStatus->isInTaxBase() ? 0 : $amount,
                'tax_rate' => $taxRate,
                'vat_amount' => $taxStatus === ProductTaxStatus::TAXABLE
                    ? VatCalculator::fromTaxableAmount($taxableAmount, $taxRate, $this->money)
                    : 0,
                'tax_status' => $taxStatus->value,
            ];
        }

        return $classification;
    }

    /**
     * 과세로 분류된 옵션에 적용할 세율을 정합니다. (규칙은 VatCalculator::taxableRate)
     *
     * @param  mixed  $product  Product 또는 SnapshotProduct
     * @return float 세율(%)
     */
    private function taxableRateOf(mixed $product): float
    {
        $productStatus = $product->tax_status instanceof ProductTaxStatus ? $product->tax_status : ProductTaxStatus::TAXABLE;

        return VatCalculator::taxableRate(
            $productStatus === ProductTaxStatus::TAXABLE,
            isset($product->tax_rate) ? (float) $product->tax_rate : null,
        );
    }

    /**
     * 옵션(모델 또는 스냅샷)에 지정된 과세 종류를 읽습니다.
     *
     * @param  mixed  $option  ProductOption 또는 SnapshotProductOption
     * @return ProductTaxStatus|null 지정값 (null = 상품 따름)
     */
    private function optionTaxStatus(mixed $option): ?ProductTaxStatus
    {
        $value = is_object($option) ? ($option->tax_status ?? null) : null;

        return $value instanceof ProductTaxStatus ? $value : null;
    }

    /**
     * 배송비 할인을 반영한 실질 배송비를 반환합니다.
     *
     * @param  array  $paymentCalculation  결제금액 계산 결과
     * @return int|float 할인 후 배송비 (0 이상)
     */
    protected function resolveNetShippingFee(array $paymentCalculation): int|float
    {
        $totalShipping = $this->money->of($paymentCalculation['total_shipping'] ?? 0);
        $shippingDiscount = $this->money->of($paymentCalculation['shipping_discount'] ?? 0);
        $gradeShippingDiscount = $this->money->of($paymentCalculation['grade_shipping_discount'] ?? 0);

        return max(0, $this->money->of($totalShipping - $shippingDiscount - $gradeShippingDiscount));
    }

    /**
     * 단계 2-c: 배송비를 과세/영세/면세로 분류합니다.
     *
     * 부가가치세법 제14조는 주된 재화에 부수되는 용역이 주된 재화의 과세/면세를 따른다고 정할 뿐,
     * 과세·면세 상품이 혼합된 장바구니의 배송비 안분에 관한 명문 규정은 없다.
     * 상점의 세무 판단에 따라 3가지 정책 중 선택한다. 영세 재화에 부수되는 운송은 영세 성격이라,
     * 안분·주된 재화 정책은 과세(영세 제외)·영세·면세 세 갈래로 나눈다.
     *
     * 상품 분류(classifyTaxStatus)와 달리 이 메서드는 배송비 할인이 확정된 뒤에 호출되어야 한다.
     *
     * @param  int|float  $netShippingFee  할인 후 배송비
     * @param  int|float  $productTaxable  상품 과세금액 합계 (영세 제외)
     * @param  int|float  $productTaxFree  상품 면세금액 합계
     * @param  int|float  $productZeroRated  상품 영세금액 합계
     * @return array{taxable_amount: int|float, zero_rated_amount: int|float, tax_free_amount: int|float} 배송비 분류 (taxable 은 영세 제외)
     */
    protected function classifyShippingFeeTaxStatus(
        int|float $netShippingFee,
        int|float $productTaxable,
        int|float $productTaxFree,
        int|float $productZeroRated = 0,
    ): array {
        $buckets = fn (int|float $taxable, int|float $zero, int|float $free): array => [
            'taxable_amount' => $taxable,
            'zero_rated_amount' => $zero,
            'tax_free_amount' => $free,
        ];

        if ($netShippingFee <= 0) {
            return $buckets(0, 0, 0);
        }

        $policy = $this->resolveShippingFeeTaxPolicy();
        $productTotal = $productTaxable + $productZeroRated + $productTaxFree;

        // 상품 금액이 전부 0 이면 안분 기준이 없다 — 전액 과세로 처리한다.
        if ($productTotal <= 0) {
            return $buckets($netShippingFee, 0, 0);
        }

        return match ($policy) {
            ShippingFeeTaxPolicy::TAXABLE => $buckets($netShippingFee, 0, 0),
            // 가장 큰 갈래를 따른다 — 동률이면 과세 > 영세 > 면세
            ShippingFeeTaxPolicy::FOLLOW_MAIN_ITEM => match (true) {
                $productTaxable >= $productZeroRated && $productTaxable >= $productTaxFree => $buckets($netShippingFee, 0, 0),
                $productZeroRated >= $productTaxFree => $buckets(0, $netShippingFee, 0),
                default => $buckets(0, 0, $netShippingFee),
            },
            ShippingFeeTaxPolicy::PROPORTIONAL => $this->apportionShippingFeeTax(
                $netShippingFee,
                $productTaxable,
                $productZeroRated,
                $productTotal,
            ),
        };
    }

    /**
     * 배송비를 상품 갈래(과세·영세·면세) 비율로 안분합니다.
     *
     * 과세분을 먼저 반올림하고(종전 두 갈래 안분과 같은 순서 — 기존 주문을 재계산해도 생성 시점과 같은 값이 나온다),
     * 영세분을 반올림한 뒤 잔차를 면세 쪽에 귀속시켜 합계를 보존한다. 영세가 없으면 종전 결과와 같다.
     *
     * @param  int|float  $netShippingFee  할인 후 배송비
     * @param  int|float  $productTaxable  상품 과세금액 합계 (영세 제외)
     * @param  int|float  $productZeroRated  상품 영세금액 합계
     * @param  int|float  $productTotal  상품 총액 (과세 + 영세 + 면세)
     * @return array{taxable_amount: int|float, zero_rated_amount: int|float, tax_free_amount: int|float} 안분 결과 (taxable 은 영세 제외)
     */
    protected function apportionShippingFeeTax(int|float $netShippingFee, int|float $productTaxable, int|float $productZeroRated, int|float $productTotal): array
    {
        $taxableShipping = max(0, min($this->money->round($netShippingFee * $productTaxable / $productTotal), $netShippingFee));
        $zeroRatedShipping = max(0, min($this->money->round($netShippingFee * $productZeroRated / $productTotal), $this->money->of($netShippingFee - $taxableShipping)));

        return [
            'taxable_amount' => $taxableShipping,
            'zero_rated_amount' => $zeroRatedShipping,
            'tax_free_amount' => $this->money->of($netShippingFee - $taxableShipping - $zeroRatedShipping),
        ];
    }

    /**
     * 배송비 과세 정책을 조회합니다.
     *
     * @return ShippingFeeTaxPolicy 배송비 과세 정책
     */
    protected function resolveShippingFeeTaxPolicy(): ShippingFeeTaxPolicy
    {
        return app(EcommerceSettingsService::class)->getShippingFeeTaxPolicy();
    }

    /**
     * 단계 3: 배송비를 계산합니다 (정책별 그룹).
     *
     * 스냅샷 모드 시 DB 조회 대신 shippingPolicySnapshots의 정책 데이터를 사용합니다.
     *
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  array  $discountedItems  할인 후 아이템 배열
     * @param  ShippingAddress|null  $shippingAddress  배송 주소 정보
     * @param  CalculationInput|null  $input  계산 입력 (스냅샷 모드용)
     * @return array 배송비 계산 결과
     */
    protected function calculateShippingFee(array $preparedItems, array $discountedItems, ?ShippingAddress $shippingAddress = null, ?CalculationInput $input = null): array
    {
        // 상품 금액만 구하는 계산(목록·상세 가격)은 배송비를 내지 않는다
        if ($input?->priceOnly) {
            return ['shipping_by_option' => [], 'base_shipping_total' => 0, 'extra_shipping_total' => 0, 'total_shipping' => 0, 'policy_groups' => []];
        }

        // 배송정책별로 그룹화
        $policyGroups = $this->groupByShippingPolicy($preparedItems, $discountedItems, $input);

        $shippingResults = [];
        $baseShippingTotal = 0;
        $extraShippingTotal = 0;
        $zipcode = $shippingAddress?->zipcode;
        $countryCode = $shippingAddress?->countryCode ?? 'KR';

        foreach ($policyGroups as $policyId => $group) {
            $policy = $group['policy'];
            $groupItems = $group['items'];

            // 배송정책이 삭제되었거나 조회 불가한 경우 배송비 0으로 처리
            if (! $policy) {
                Log::warning('배송정책을 조회할 수 없어 배송비를 0원으로 처리했습니다', [
                    'policy_id' => $policyId,
                    'country_code' => $countryCode,
                ]);

                foreach ($groupItems as $item) {
                    $shippingResults[$item['product_option_id']] = new AppliedShippingPolicy(
                        policyId: $policyId,
                        policyName: '',
                        countryCode: $countryCode,
                        chargePolicy: '',
                        policySnapshot: ['country_setting' => null],
                    );
                }

                continue;
            }

            // 수신자 국가코드 기준으로 국가별 설정 조회 (스냅샷 모드 시 스냅샷 데이터 사용)
            $countrySetting = $group['_snapshot_country_setting']
                ?? $this->resolveCountrySetting($policy, $countryCode);

            if (! $countrySetting) {
                // 해당 국가 설정이 없으면 배송비 0으로 처리
                Log::warning('국가별 배송 설정이 없어 배송비를 0원으로 처리했습니다', [
                    'policy_id' => $policyId,
                    'country_code' => $countryCode,
                ]);

                foreach ($groupItems as $item) {
                    $shippingResults[$item['product_option_id']] = new AppliedShippingPolicy(
                        policyId: $policyId,
                        policyName: $policy->getLocalizedName(),
                        countryCode: $countryCode,
                        chargePolicy: '',
                        policySnapshot: ['country_setting' => null],
                    );
                }

                continue;
            }

            // 기본 배송비 계산 (국가별 설정 기반)
            $shippingFee = $this->calculateCountryShippingFee($countrySetting, $group);
            $baseShippingTotal = $this->settle($baseShippingTotal + $shippingFee);

            // 추가 배송비(도서산간) 계산 - KR 전용
            $extraShippingFee = $this->calculateExtraShippingFee($countrySetting, $countryCode, $zipcode, $group);
            $extraShippingTotal = $this->settle($extraShippingTotal + $extraShippingFee);

            // 배송비를 그룹 내 아이템들에게 안분
            $apportionedShipping = $this->apportionShippingFee($groupItems, $shippingFee);
            $apportionedExtraShipping = $this->apportionShippingFee($groupItems, $extraShippingFee);

            foreach ($apportionedShipping as $optionId => $shippingInfo) {
                $baseAmount = $shippingInfo['amount'];
                $extraAmount = $apportionedExtraShipping[$optionId]['amount'] ?? 0;

                // 단독 구매 시 예상 배송비 계산 (해당 아이템만 구매하는 경우)
                $standaloneShippingAmount = $this->calculateStandaloneShippingFee($countrySetting, $countryCode, $groupItems, $optionId, $zipcode);

                $shippingResults[$optionId] = new AppliedShippingPolicy(
                    policyId: $policyId,
                    policyName: $policy->getLocalizedName(),
                    countryCode: $countryCode,
                    chargePolicy: $countrySetting->charge_policy->value,
                    shippingAmount: $baseAmount,
                    extraShippingAmount: $extraAmount,
                    totalShippingAmount: $this->settle($baseAmount + $extraAmount),
                    policySnapshot: [
                        'country_code' => $countrySetting->country_code,
                        'shipping_method' => $countrySetting->shipping_method,
                        'custom_shipping_name' => $countrySetting->custom_shipping_name,
                        'currency_code' => $countrySetting->currency_code,
                        'charge_policy' => $countrySetting->charge_policy->value,
                        'base_fee' => $this->money->round((float) $countrySetting->base_fee),
                        'free_threshold' => $countrySetting->free_threshold ? $this->money->of($countrySetting->free_threshold) : null,
                        'ranges' => $countrySetting->ranges,
                        'extra_fee_enabled' => $countrySetting->extra_fee_enabled,
                        'extra_fee_multiply' => $countrySetting->extra_fee_multiply ?? false,
                        'extra_fee_settings' => $countrySetting->extra_fee_settings ?? [],
                    ],
                    standaloneShippingAmount: $standaloneShippingAmount,
                    hookOverridden: ! empty($group['_hook_overridden']),
                );
            }
        }

        return [
            'shipping_by_option' => $shippingResults,
            'base_shipping_total' => $baseShippingTotal,
            'extra_shipping_total' => $extraShippingTotal,
            'total_shipping' => $this->settle($baseShippingTotal + $extraShippingTotal),
            'policy_groups' => $policyGroups,
        ];
    }

    /**
     * 추가 배송비(도서산간)를 계산합니다 - KR 전용.
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  string  $countryCode  수신자 국가코드
     * @param  string|null  $zipcode  우편번호
     * @param  array  $group  그룹 정보 (total_amount, total_quantity, total_weight, total_volume)
     * @return int|float 추가 배송비
     */
    public function calculateExtraShippingFee(ShippingPolicyCountrySetting $countrySetting, string $countryCode, ?string $zipcode, array $group): int|float
    {
        // 도서산간 추가배송비는 KR 전용
        if ($countryCode !== 'KR') {
            return 0;
        }

        if (empty($zipcode)) {
            return 0;
        }

        // 국가별 설정에서 우편번호 기반 추가배송비 조회
        $extraFee = $this->money->of($countrySetting->getExtraFeeForZipcode($zipcode));

        if ($extraFee <= 0) {
            return 0;
        }

        // per_* 정책에서 extra_fee_multiply가 true면 배송 단위 수만큼 중복 부과
        // (기본 배송비와 동일한 단위 수를 사용해야 "단위당" 의미가 어긋나지 않는다)
        if ($countrySetting->extra_fee_multiply && $this->isPerUnitPolicy($countrySetting)) {
            return $this->settle($extraFee * $this->resolveChargeUnits($countrySetting, $group));
        }

        // 기본: 1회만 부과
        return $extraFee;
    }

    /**
     * per_* 부과정책인지 확인합니다.
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @return bool per_* 정책 여부
     */
    protected function isPerUnitPolicy(ShippingPolicyCountrySetting $countrySetting): bool
    {
        return in_array($countrySetting->charge_policy, ChargePolicyEnum::perUnitPolicies(), true);
    }

    /**
     * 단독 구매 시 예상 배송비를 계산합니다.
     *
     * 해당 상품옵션만 단독 구매하는 상황을 가정하여 배송비를 계산합니다.
     * UI에서 각 상품별 예상 배송비를 표시하기 위해 사용됩니다.
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  string  $countryCode  수신자 국가코드
     * @param  array  $groupItems  그룹 내 모든 아이템
     * @param  int  $targetOptionId  대상 상품옵션 ID
     * @param  string|null  $zipcode  우편번호 (추가배송비 계산용)
     * @return int|float 단독 구매 시 예상 배송비
     */
    protected function calculateStandaloneShippingFee(ShippingPolicyCountrySetting $countrySetting, string $countryCode, array $groupItems, int $targetOptionId, ?string $zipcode): int|float
    {
        // 대상 아이템 찾기
        $targetItem = null;
        foreach ($groupItems as $item) {
            if ($item['product_option_id'] === $targetOptionId) {
                $targetItem = $item;
                break;
            }
        }

        if (! $targetItem) {
            return 0;
        }

        // 해당 아이템만의 가상 그룹 생성
        $standaloneGroup = [
            'total_amount' => $targetItem['subtotal'],
            'total_quantity' => $targetItem['quantity'],
            'total_weight' => $targetItem['weight'] ?? 0.0,
            'total_volume' => $targetItem['volume'] ?? 0.0,
        ];

        // 기본 배송비 계산 (단독 구매 기준, 국가별 설정 기반)
        $baseShippingFee = $this->calculateCountryShippingFee($countrySetting, $standaloneGroup);

        // 추가 배송비 계산 (도서산간 - KR 전용)
        $extraShippingFee = $this->calculateExtraShippingFee($countrySetting, $countryCode, $zipcode, $standaloneGroup);

        return $this->settle($baseShippingFee + $extraShippingFee);
    }

    /**
     * 단계 4: 배송비 할인쿠폰을 적용합니다.
     *
     * @param  array  $shippingCalculation  배송비 계산 결과
     * @param  array  $coupons  배송비쿠폰 목록
     * @param  CalculationInput|null  $input  계산 입력 (스냅샷 모드 메타데이터 포함)
     * @param  array  $discountedItems  상품할인 후 아이템 배열 (최소 주문금액 판정 기준 — 상품소계)
     * @return array [배송비 할인 후 결과, AppliedPromotions, ValidationError[]]
     */
    protected function applyShippingCoupon(
        array $shippingCalculation,
        array $coupons,
        ?CalculationInput $input = null,
        array $discountedItems = []
    ): array {
        $shippingResult = $shippingCalculation;
        $appliedPromotions = new AppliedPromotions;
        $validationErrors = [];

        if (empty($coupons)) {
            return [$shippingResult, $appliedPromotions, $validationErrors];
        }

        $snapshotMode = $input->metadata['snapshot_mode'] ?? false;
        $couponSnapshots = $input->metadata['coupon_snapshots'] ?? [];

        // 할인 대상은 총 배송비 (기본 + 추가) − 등급 배송비 할인 (무료배송이 된 주문에 음수 배송비를 만들지 않게)
        $totalShipping = $this->money->of($shippingCalculation['total_shipping'] - ($shippingCalculation['grade_shipping_discount'] ?? 0));

        // 최소 주문금액 판정 기준은 상품소계 — 주문쿠폰(applyShippingCoupon 다음 단계)과 같다.
        // 배송비 총액과 비교하면 최소금액이 배송비보다 큰 쿠폰은 어떤 주문에도 적용되지 않는다.
        // 할인 상한만 배송비 총액이 유지한다(calculateCouponDiscount 의 base).
        $totalOrderAmount = 0;
        foreach ($discountedItems as $item) {
            $totalOrderAmount = $this->settle($totalOrderAmount + ($item['discounted_subtotal'] ?? $item['subtotal'] ?? 0));
        }

        foreach ($coupons as $couponIssue) {
            $coupon = $couponIssue->coupon;
            $snapshot = $couponSnapshots[$couponIssue->id] ?? null;

            // 대상 등급·공통 조건 (모든 쿠폰, 상품쿠폰의 validateCoupon 과 같은 판정). v2 새 계산에서만 본다
            // (스냅샷 재계산은 주문 당시 이미 충족, v1 은 그때 규칙).
            if (! $snapshotMode && $this->activeRules?->hasSaleDiscountStep() && ! $this->couponAudienceMatches($coupon, $discountedItems)) {
                $validationErrors[] = ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);

                continue;
            }

            // 최소 주문금액 검증 (스냅샷 모드에서는 스냅샷 규칙 사용)
            $minAmount = $snapshotMode && $snapshot
                ? $this->money->of($snapshot['min_order_amount'] ?? 0)
                : $this->money->of($coupon->min_order_amount);

            if ($minAmount > 0 && $totalOrderAmount < $minAmount) {
                $validationErrors[] = ValidationError::minAmountNotMet(
                    $coupon->id,
                    $minAmount,
                    $totalOrderAmount
                )->forIssue($couponIssue->id);

                continue;
            }

            $discount = $this->calculateCouponDiscount($coupon, $totalShipping, $snapshot);
            $conditionCap = $this->couponConditionCap($coupon, $snapshot, (bool) $snapshotMode);
            if ($conditionCap !== null) {
                $discount = min($discount, $conditionCap);
            }

            $shippingResult['shipping_discount'] = $this->settle(($shippingResult['shipping_discount'] ?? 0) + $discount);
            $shippingResult['total_shipping_after_discount'] = $this->settle($totalShipping - $shippingResult['shipping_discount']);

            $defaultCurrency = $this->currencyService->getDefaultCurrency();
            $appliedPromotions->addCoupon(new CouponApplication(
                couponId: $coupon->id,
                couponIssueId: $couponIssue->id,
                autoApplied: (bool) $couponIssue->getAttribute('auto_applied'),
                name: $coupon->getLocalizedName(),
                targetType: $snapshot['target_type'] ?? $coupon->target_type->value,
                discountType: $snapshot['discount_type'] ?? $coupon->discount_type->value,
                discountValue: (float) ($snapshot['discount_value'] ?? $coupon->discount_value),
                totalDiscount: $discount,
                totalDiscountFormatted: $this->currencyService->formatPrice($discount, $defaultCurrency),
                minOrderAmount: $this->money->of($coupon->min_order_amount),
                maxDiscountAmount: $this->money->of($coupon->discount_max_amount ?? 0),
                allowOnSaleDiscounted: $this->couponPolicyValue($coupon, $snapshot, 'allow_on_sale_discounted', true),
                conditions: $this->couponPolicyValue($coupon, $snapshot, 'conditions'),
                targetGradeIds: $this->couponPolicyValue($coupon, $snapshot, 'target_grade_ids'),
                memberMonthCap: $this->couponMonthCapFor($coupon, $snapshot),
            ));

            // 배송비 쿠폰은 하나만 적용
            break;
        }

        return [$shippingResult, $appliedPromotions, $validationErrors];
    }

    /**
     * 단계 5: 주문금액 할인쿠폰을 적용합니다.
     *
     * @param  array  $discountedItems  할인 후 아이템 배열
     * @param  array  $coupons  주문쿠폰 목록
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  CalculationInput|null  $input  계산 입력 (스냅샷 모드 메타데이터 포함)
     * @return array [아이템별 할인 후 금액, AppliedPromotions, ValidationError[]]
     */
    protected function applyOrderCoupon(array $discountedItems, array $coupons, array $preparedItems, ?CalculationInput $input = null): array
    {
        $appliedPromotions = new AppliedPromotions;
        $validationErrors = [];

        if (empty($coupons)) {
            return [$discountedItems, $appliedPromotions, $validationErrors];
        }

        $snapshotMode = $input->metadata['snapshot_mode'] ?? false;
        $couponSnapshots = $input->metadata['coupon_snapshots'] ?? [];

        // 전체 주문금액 계산
        $totalOrderAmount = 0;
        foreach ($discountedItems as $item) {
            $totalOrderAmount = $this->settle($totalOrderAmount + ($item['discounted_subtotal'] ?? $item['subtotal'] ?? 0));
        }

        foreach ($coupons as $couponIssue) {
            $coupon = $couponIssue->coupon;
            $snapshot = $couponSnapshots[$couponIssue->id] ?? null;

            // 대상 등급·공통 조건 (모든 쿠폰, 상품쿠폰의 validateCoupon 과 같은 판정). v2 새 계산에서만 본다
            // (스냅샷 재계산은 주문 당시 이미 충족, v1 은 그때 규칙).
            if (! $snapshotMode && $this->activeRules?->hasSaleDiscountStep() && ! $this->couponAudienceMatches($coupon, $discountedItems)) {
                $validationErrors[] = ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);

                continue;
            }

            // 최소 주문금액 검증 (스냅샷 모드에서는 스냅샷 규칙 사용)
            $minAmount = $snapshotMode && $snapshot
                ? $this->money->of($snapshot['min_order_amount'] ?? 0)
                : $this->money->of($coupon->min_order_amount);

            if ($minAmount > 0 && $totalOrderAmount < $minAmount) {
                $validationErrors[] = ValidationError::minAmountNotMet(
                    $coupon->id,
                    $minAmount,
                    $totalOrderAmount
                )->forIssue($couponIssue->id);

                continue;
            }

            if ($this->usesRemainingApportion()) {
                // v2: 「쿠폰 사용 불가」 줄을 빼고, 판매가 할인·상품쿠폰 뒤 남은 금액 비율로 나눈다
                $remaining = [];
                $frozenLines = $this->couponFrozenTargetLines($snapshotMode, $snapshot);
                foreach ($discountedItems as $optionId => $item) {
                    // 쿠폰 공통 조건의 대상 줄만 — 재계산은 주문 당시 적용 줄(applied_items)로
                    $inTarget = $frozenLines !== null
                        ? in_array((int) $optionId, $frozenLines, true)
                        : $this->couponLineMatches($coupon, $item, $optionId, $preparedItems ?? []);
                    if (empty($item['coupon_blocked']) && $inTarget) {
                        $remaining[$optionId] = $this->money->of($item['discounted_subtotal'] ?? $item['subtotal'] ?? 0);
                    }
                }
                if ($remaining === [] || array_sum($remaining) <= 0) {
                    $validationErrors[] = ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);

                    continue;
                }
                $totalDiscount = $this->calculateCouponDiscount($coupon, $this->money->sum($remaining), $snapshot);
                $conditionCap = $this->couponConditionCap($coupon, $snapshot, $snapshotMode);
                if ($conditionCap !== null) {
                    $totalDiscount = min($totalDiscount, $conditionCap);
                }
                $apportioned = RemainingApportioner::apportion($remaining, $totalDiscount, $this->money);
                $totalDiscount = $this->money->sum($apportioned);
            } else {
                // 주문 할인 계산 (스냅샷 오버라이드)
                $totalDiscount = $this->calculateCouponDiscount($coupon, $totalOrderAmount, $snapshot);

                // 각 옵션별로 안분
                $apportioned = $this->apportionAmount($discountedItems, $totalDiscount);
            }
            $appliedItems = [];

            foreach ($apportioned as $optionId => $share) {
                $discountedItems[$optionId]['order_discount_share'] = $this->settle(($discountedItems[$optionId]['order_discount_share'] ?? 0) + $share);
                $appliedItems[] = [
                    'product_option_id' => $optionId,
                    'discount_amount' => $share,
                ];
            }

            $defaultCurrency = $this->currencyService->getDefaultCurrency();
            $appliedPromotions->addCoupon(new CouponApplication(
                couponId: $coupon->id,
                couponIssueId: $couponIssue->id,
                autoApplied: (bool) $couponIssue->getAttribute('auto_applied'),
                name: $coupon->getLocalizedName(),
                targetType: $snapshot['target_type'] ?? $coupon->target_type->value,
                discountType: $snapshot['discount_type'] ?? $coupon->discount_type->value,
                discountValue: (float) ($snapshot['discount_value'] ?? $coupon->discount_value),
                totalDiscount: $totalDiscount,
                totalDiscountFormatted: $this->currencyService->formatPrice($totalDiscount, $defaultCurrency),
                minOrderAmount: $this->money->of($coupon->min_order_amount),
                maxDiscountAmount: $this->money->of($coupon->discount_max_amount ?? 0),
                allowOnSaleDiscounted: $this->couponPolicyValue($coupon, $snapshot, 'allow_on_sale_discounted', true),
                conditions: $this->couponPolicyValue($coupon, $snapshot, 'conditions'),
                targetGradeIds: $this->couponPolicyValue($coupon, $snapshot, 'target_grade_ids'),
                memberMonthCap: $this->couponMonthCapFor($coupon, $snapshot),
                appliedItems: array_map(fn ($item) => [
                    'product_option_id' => $item['product_option_id'],
                    'discount_amount' => $item['discount_amount'],
                    'discount_amount_formatted' => $this->currencyService->formatPrice($item['discount_amount'], $defaultCurrency),
                ], $appliedItems),
            ));

            // 주문금액 쿠폰은 하나만 적용
            break;
        }

        return [$discountedItems, $appliedPromotions, $validationErrors];
    }

    /**
     * 단계 6: 적립 마일리지 합계를 계산합니다.
     *
     * @param  array  $pointsPerItem  옵션별 마일리지 배열
     * @return int 마일리지 합계
     */
    protected function sumPointsEarning(array $pointsPerItem): int
    {
        return array_sum($pointsPerItem);
    }

    /**
     * 단계 7: 결제금액을 계산합니다.
     *
     * @param  array  $discountedItems  할인 후 아이템 배열
     * @param  array  $shippingResult  배송비 결과
     * @return array 결제금액 계산 결과
     */
    protected function calculatePaymentAmount(array $discountedItems, array $shippingResult): array
    {
        $subtotal = 0;
        $totalCouponDiscount = 0;
        $totalOrderDiscount = 0;
        $saleByKind = ['sale_discount' => 0, 'timesale_discount' => 0, 'exhibition_discount' => 0, 'grade_discount' => 0];

        foreach ($discountedItems as $item) {
            $subtotal += $item['subtotal'] ?? 0;
            $totalCouponDiscount += $item['coupon_discount'] ?? 0;
            $totalOrderDiscount += $item['order_discount_share'] ?? 0;
            foreach ($saleByKind as $key => $sum) {
                $saleByKind[$key] = $this->money->of($sum + ($item[$key] ?? 0));
            }
        }
        $gradeShippingDiscount = $this->money->of($shippingResult['grade_shipping_discount'] ?? 0);

        $baseShippingTotal = $shippingResult['base_shipping_total'] ?? 0;
        $extraShippingTotal = $shippingResult['extra_shipping_total'] ?? 0;
        $totalShipping = $shippingResult['total_shipping'] ?? ($baseShippingTotal + $extraShippingTotal);
        $shippingDiscount = $shippingResult['shipping_discount'] ?? 0;

        $paymentAmount = $subtotal - $saleByKind['sale_discount'] - $totalCouponDiscount - $totalOrderDiscount
            + $totalShipping - $shippingDiscount - $gradeShippingDiscount;

        return [
            ...$saleByKind,
            'grade_shipping_discount' => $gradeShippingDiscount,
            'subtotal' => $this->settle($subtotal),
            'coupon_discount' => $this->settle($totalCouponDiscount),
            'order_discount' => $this->settle($totalOrderDiscount),
            'base_shipping_total' => $baseShippingTotal,
            'extra_shipping_total' => $extraShippingTotal,
            'total_shipping' => $totalShipping,
            'shipping_discount' => $shippingDiscount,
            'payment_amount' => max(0, $this->settle($paymentAmount)),
        ];
    }

    /**
     * 단계 8: 마일리지 사용을 적용합니다.
     *
     * @param  int|float  $paymentAmount  결제금액
     * @param  int  $usePoints  사용할 마일리지
     * @param  array  $discountedItems  할인 후 아이템 배열
     * @param  CalculationInput|null  $input  계산 입력 (이 본문은 읽지 않는다 — 재정의하는 하위 클래스가 주문 맥락을 읽도록 넘긴다)
     * @return array 마일리지 사용 결과
     */
    protected function applyPointsUsage(int|float $paymentAmount, int $usePoints, array $discountedItems, ?CalculationInput $input = null): array
    {
        // 사용 가능한 마일리지는 결제금액을 초과할 수 없음
        $paymentAmount = $this->money->of($paymentAmount);
        // 적립금은 정수 포인트다 — 결제금액에 소수가 있으면(달러 등) 남는 소수는 결제로 받는다
        $actualPoints = min($usePoints, (int) floor($paymentAmount));

        if ($this->usesRemainingApportion()) {
            // v2: 상품 줄의 남은 금액(판매가 할인·상품쿠폰·주문쿠폰 몫 뒤) 비율. 상품 줄 남은 금액 합을 넘는 몫은
            // 배송비에서 낸 것이다 — 7-b 가 배송비 과세분에서 뺀다.
            $remaining = [];
            foreach ($discountedItems as $optionId => $item) {
                $remaining[$optionId] = $this->money->of($this->money->of($item['discounted_subtotal'] ?? $item['subtotal'] ?? 0) - $this->money->of($item['order_discount_share'] ?? 0));
            }
            $apportioned = RemainingApportioner::apportion($remaining, $actualPoints, $this->money);

            return [
                'requested_points' => $usePoints,
                'actual_points' => $actualPoints,
                'points_by_option' => $apportioned,
                'points_shipping_share' => $this->money->of($actualPoints - array_sum($apportioned)),
                'final_amount' => max(0, $this->money->of($paymentAmount - $actualPoints)),
            ];
        }

        // 마일리지를 각 옵션별로 안분
        $apportioned = $this->apportionAmount($discountedItems, $actualPoints);

        return [
            'requested_points' => $usePoints,
            'actual_points' => $actualPoints,
            'points_by_option' => $apportioned,
            'final_amount' => max(0, $this->money->of($paymentAmount - $actualPoints)),
        ];
    }

    /**
     * 최종 결과를 빌드합니다.
     *
     * @param  array  $preparedItems  준비된 아이템 배열 [{product_id, product_option_id, quantity, unit_price, …}]
     * @param  array  $itemSubtotals  옵션별 소계 {옵션ID => {subtotal, …}}
     * @param  array  $itemsAfterProductDiscount  상품 할인 반영 결과 {옵션ID => {coupon_discount, …}}
     * @param  array  $itemsAfterOrderDiscount  주문 할인 안분 결과 {옵션ID => {order_discount_share, …}}
     * @param  array  $pointsPerItem  옵션별 적립 예정 마일리지 {옵션ID => 적립액}
     * @param  array  $taxClassification  옵션별 과세·면세 분류 {옵션ID => {taxable_amount, tax_free_amount}}
     * @param  array  $shippingResult  배송비 산정 결과 {shipping_by_option, …}
     * @param  array  $pointsUsageResult  마일리지 사용 결과 {points_by_option, final_amount, …}
     * @param  array  $paymentCalculation  결제금액 계산 결과 (합계·차감 내역)
     * @param  AppliedPromotions  $productPromotions  적용된 상품 프로모션
     * @param  AppliedPromotions  $orderPromotions  적용된 주문 프로모션
     * @param  AppliedPromotions  $shippingPromotions  적용된 배송비 프로모션
     * @param  int  $totalPointsEarning  총 적립 예정 마일리지
     * @param  array  $validationErrors  검증 오류 목록
     * @param  CalculationInput  $input  계산 입력 데이터 (paymentCurrency 접근용)
     * @return OrderCalculationResult 반환값
     */
    protected function buildFinalResult(
        array $preparedItems,
        array $itemSubtotals,
        array $itemsAfterProductDiscount,
        array $itemsAfterOrderDiscount,
        array $pointsPerItem,
        array $taxClassification,
        array $shippingResult,
        array $pointsUsageResult,
        array $paymentCalculation,
        AppliedPromotions $productPromotions,
        AppliedPromotions $orderPromotions,
        AppliedPromotions $shippingPromotions,
        int $totalPointsEarning,
        array $validationErrors,
        CalculationInput $input
    ): OrderCalculationResult {
        $items = [];

        // 각 옵션별 적용된 쿠폰 매핑 생성
        $promotionsByOption = $this->buildPromotionsByOption($productPromotions);

        foreach ($preparedItems as $item) {
            $optionId = $item['product_option_id'];

            $itemCalc = new ItemCalculation(
                productId: $item['product_id'],
                productOptionId: $optionId,
                quantity: $item['quantity'],
                unitPrice: $this->money->of($item['unit_price']),
                additionalOptionsTotal: $this->money->of($item['additional_options_total'] ?? 0),
                subtotal: $this->money->of($itemSubtotals[$optionId]['subtotal'] ?? 0),
                productCouponDiscountAmount: $this->money->of($itemsAfterProductDiscount[$optionId]['coupon_discount'] ?? 0),
                codeDiscountAmount: 0,
                orderCouponDiscountShare: $this->money->of($itemsAfterOrderDiscount[$optionId]['order_discount_share'] ?? 0),
                pointsUsedShare: $this->money->of($pointsUsageResult['points_by_option'][$optionId] ?? 0),
                pointsEarning: $pointsPerItem[$optionId] ?? 0,
                taxableAmount: $this->money->of($taxClassification[$optionId]['taxable_amount'] ?? 0),
                taxFreeAmount: $this->money->of($taxClassification[$optionId]['tax_free_amount'] ?? 0),
                zeroRatedAmount: $this->money->of($taxClassification[$optionId]['zero_rated_amount'] ?? 0),
                taxStatus: $taxClassification[$optionId]['tax_status'] ?? null,
                finalAmount: $this->calculateItemFinalAmount($optionId, $itemsAfterOrderDiscount, $pointsUsageResult),
                appliedShippingPolicy: $shippingResult['shipping_by_option'][$optionId] ?? null,
                appliedPromotions: $promotionsByOption[$optionId] ?? null,
                productName: $item['product']->getLocalizedName(),
                optionName: $item['product_option']->getLocalizedOptionName(),
                additionalOptionsSnapshot: $item['additional_options_snapshot'] ?? [],
                metadata: isset($this->gradeEarnBonus[$optionId]) ? ['grade_earn_bonus' => $this->gradeEarnBonus[$optionId]] : [],
                timesaleDiscountAmount: $this->money->of($itemSubtotals[$optionId]['timesale_discount'] ?? 0),
                exhibitionDiscountAmount: $this->money->of($itemSubtotals[$optionId]['exhibition_discount'] ?? 0),
                gradeDiscountAmount: $this->money->of($itemSubtotals[$optionId]['grade_discount'] ?? 0),
                saleDiscountAmount: $this->money->of($itemSubtotals[$optionId]['sale_discount'] ?? 0),
                saleDiscounts: (array) ($itemSubtotals[$optionId]['sale_discounts'] ?? []),
                couponBlocked: (bool) ($itemSubtotals[$optionId]['coupon_blocked'] ?? false),
            );

            $items[] = $itemCalc;
        }

        // Summary 계산 — 과세표준(taxable)은 영세를 포함한다
        $totalTaxable = 0;
        $totalZeroRated = 0;
        $totalTaxFree = 0;
        foreach ($taxClassification as $tax) {
            $totalTaxable += $tax['taxable_amount'];
            $totalZeroRated += $tax['zero_rated_amount'] ?? 0;
            $totalTaxFree += $tax['tax_free_amount'];
        }

        // 부가세는 옵션별 부가세의 합 — 세율이 섞인 주문에서는 이것만이 정확하다
        // (전체 과세표준에 단일 세율을 적용하면 면세·영세·다른 세율 상품이 섞였을 때 어긋난다)
        $totalVat = VatCalculator::sumFromClassification($taxClassification, $this->money);

        // 배송비 과세 분류 — 상품 분류(단계 2-b)와 달리 할인 후 최종 배송비가 확정된 이 시점에서만
        // 계산할 수 있다. 옵션별 taxable_amount 는 상품분만 담으므로 배송비는 Summary 에만 합산한다.
        // 안분 기준의 과세 갈래는 영세를 뺀 값이다(영세는 따로 한 갈래).
        // v2: 적립금 중 상품 줄 남은 금액을 넘어 배송비로 낸 몫은 배송비 과세분에서 뺀다
        $shippingTax = $this->classifyShippingFeeTaxStatus(
            max(0, $this->money->of($this->resolveNetShippingFee($paymentCalculation) - ($pointsUsageResult['points_shipping_share'] ?? 0))),
            $totalTaxable - $totalZeroRated,
            $totalTaxFree,
            $totalZeroRated,
        );
        $totalTaxable += $shippingTax['taxable_amount'] + $shippingTax['zero_rated_amount'];
        $totalZeroRated += $shippingTax['zero_rated_amount'];
        $totalTaxFree += $shippingTax['tax_free_amount'];

        // 배송비 과세분에 내재된 부가세도 합산 — 배송비는 옵션별 세율이 없으므로 기본 세율을 적용한다
        // (과세표준(taxableAmount)에 배송비가 포함되므로 부가세도 같은 기준을 따라야 정합). 영세분은 0%.
        $totalVat += VatCalculator::fromTaxableAmount($shippingTax['taxable_amount'], null, $this->money);

        $summary = new Summary(
            subtotal: $this->money->of($paymentCalculation['subtotal']),
            productCouponDiscount: $this->money->of($paymentCalculation['coupon_discount']),
            codeDiscount: 0,
            orderCouponDiscount: $this->money->of($paymentCalculation['order_discount']),
            // 총 할인 = 판매가 할인 + 상품쿠폰 + 주문쿠폰 + 등급 배송비 할인. 배송비 쿠폰은 지금처럼 shippingDiscount 따로
            totalDiscount: $this->money->of(($paymentCalculation['sale_discount'] ?? 0) + $paymentCalculation['coupon_discount'] + $paymentCalculation['order_discount']
                + ($paymentCalculation['grade_shipping_discount'] ?? 0)),
            baseShippingTotal: $this->money->of($paymentCalculation['base_shipping_total']),
            extraShippingTotal: $this->money->of($paymentCalculation['extra_shipping_total']),
            totalShipping: $this->money->of($paymentCalculation['total_shipping']),
            shippingDiscount: $this->money->of($paymentCalculation['shipping_discount']),
            taxableAmount: $this->money->of($totalTaxable),
            taxFreeAmount: $this->money->of($totalTaxFree),
            vatAmount: $this->money->of($totalVat),
            zeroRatedAmount: $this->money->of($totalZeroRated),
            pointsEarning: $totalPointsEarning,
            pointsUsed: $pointsUsageResult['actual_points'],
            paymentAmount: $this->money->of($paymentCalculation['payment_amount']),
            finalAmount: $this->money->of($pointsUsageResult['final_amount']),
            timesaleDiscount: $this->money->of($paymentCalculation['timesale_discount'] ?? 0),
            exhibitionDiscount: $this->money->of($paymentCalculation['exhibition_discount'] ?? 0),
            gradeDiscount: $this->money->of($paymentCalculation['grade_discount'] ?? 0),
            saleDiscount: $this->money->of($paymentCalculation['sale_discount'] ?? 0),
            gradeShippingDiscount: $this->money->of($paymentCalculation['grade_shipping_discount'] ?? 0),
            autoCouponDiscount: $this->sumAutoCouponDiscount($productPromotions, $orderPromotions, $shippingPromotions),
        );

        // 다통화 변환 적용 — 상품 금액만 볼 때는 건너뛴다(목록은 상품 수만큼 계산하고, 상품 응답이 통화별 표기를 따로 만든다)
        if (! $input->priceOnly) {
            foreach ($items as $itemCalc) {
                $itemCalc->multiCurrency = $this->buildItemMultiCurrency($itemCalc);
            }
            $summary->multiCurrency = $this->buildSummaryMultiCurrency($summary);
        }

        // 결제 통화 선택
        if ($input->paymentCurrency !== null) {
            $summary->selectedPaymentCurrency = $input->paymentCurrency;
        }

        // 프로모션 요약
        $promotionsSummary = new PromotionsSummary(
            productPromotions: $productPromotions,
            orderPromotions: new AppliedPromotions(
                coupons: array_merge($orderPromotions->coupons, $shippingPromotions->coupons),
            ),
        );

        return new OrderCalculationResult(
            items: $items,
            summary: $summary,
            promotions: $promotionsSummary,
            validationErrors: $validationErrors,
            // 외부 배송비 API 가 실패해 기본 배송비로 계산한 정책(B9) — 주문 생성이 order_meta 로 남긴다.
            metadata: array_filter([
                'shipping_fee_fallback' => $this->shippingApiFallbacks === [] ? null : $this->shippingApiFallbacks,
                // 계산 판·판매가 할인 규칙 원본·중복 정책·등급 스냅샷 — 주문 생성이 정책 스냅샷으로 동결한다
                'calculation_version' => $this->activeRules?->version,
                'sale_discount_rules' => $this->saleDiscountMeta['rules'] ?? null,
                'sale_discount_stack_policy' => $this->saleDiscountMeta['stack_policy'] ?? null,
                'payment_method_affects_price' => $this->autoCouponDependsOnPaymentMethod
                    ? true
                    : ($this->saleDiscountMeta['depends_on_payment_method'] ?? null),
                'user_grade_snapshot' => $this->gradeSnapshot,
                // 장바구니·주문서 요약이 등급 엠블럼을 그리는 값 — 주문에는 남기지 않는다
                'user_grade_badge' => $this->gradeSnapshot === null ? null : app(MemberGradeService::class)->badgeOf($this->gradeSnapshot['id'] ?? null),
                'auto_coupons' => $this->autoCouponMeta,
            ], fn ($v) => $v !== null),
        );
    }

    /**
     * 직전 계산에서 외부 배송비 API 대신 기본 배송비를 쓴 정책 목록을 반환합니다. (B9)
     *
     * @return array<int, array{policy_id: int, country_code: string, reason: string}> 폴백 기록
     */
    public function shippingApiFallbacks(): array
    {
        return $this->shippingApiFallbacks;
    }

    /**
     * 외부 배송비 API 폴백을 기록합니다. (B9)
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  string  $reason  폴백 사유 (no_endpoint · http_error · unparsable · exception)
     * @return int|float 기본 배송비
     */
    protected function fallbackShippingFee(ShippingPolicyCountrySetting $countrySetting, string $reason): int|float
    {
        $this->shippingApiFallbacks[] = [
            'policy_id' => (int) $countrySetting->shipping_policy_id,
            'country_code' => (string) $countrySetting->country_code,
            'reason' => $reason,
        ];

        return $this->money->round((float) $countrySetting->base_fee);
    }

    /**
     * 아이템의 최종 금액을 계산합니다.
     *
     * @param  int  $optionId  상품 옵션 ID
     * @param  array  $discountedItems  할인 안분까지 끝난 아이템 배열 {옵션ID => {subtotal, coupon_discount, order_discount_share}}
     * @param  array  $pointsUsageResult  마일리지 사용 결과 {points_by_option, …}
     * @return int|float 반환값
     */
    protected function calculateItemFinalAmount(int $optionId, array $discountedItems, array $pointsUsageResult): int|float
    {
        $item = $discountedItems[$optionId] ?? [];
        $subtotal = $item['subtotal'] ?? 0;
        $saleDiscount = $item['sale_discount'] ?? 0;
        $couponDiscount = $item['coupon_discount'] ?? 0;
        $orderDiscount = $item['order_discount_share'] ?? 0;
        $pointsUsed = $pointsUsageResult['points_by_option'][$optionId] ?? 0;

        return max(0, $this->money->of($subtotal - $saleDiscount - $couponDiscount - $orderDiscount - $pointsUsed));
    }

    /**
     * 아이템의 다통화 변환 금액을 생성합니다.
     *
     * @param  ItemCalculation  $item  아이템 계산 결과
     * @return MultiCurrencyPrices 다통화 변환 금액
     */
    public function buildItemMultiCurrency(ItemCalculation $item): MultiCurrencyPrices
    {
        $amounts = [
            'unit_price' => $item->unitPrice,
            'additional_options_total' => $item->additionalOptionsTotal,
            'subtotal' => $item->subtotal,
            'timesale_discount_amount' => $item->timesaleDiscountAmount,
            'exhibition_discount_amount' => $item->exhibitionDiscountAmount,
            'grade_discount_amount' => $item->gradeDiscountAmount,
            'sale_discount_amount' => $item->saleDiscountAmount,
            'product_coupon_discount_amount' => $item->productCouponDiscountAmount,
            'code_discount_amount' => $item->codeDiscountAmount,
            'order_coupon_discount_share' => $item->orderCouponDiscountShare,
            'points_used_share' => $item->pointsUsedShare,
            'taxable_amount' => $item->taxableAmount,
            'tax_free_amount' => $item->taxFreeAmount,
            'zero_rated_amount' => $item->zeroRatedAmount,
            'final_amount' => $item->finalAmount,
        ];

        return new MultiCurrencyPrices(
            currencies: $this->currencyService->convertMultipleAmounts($amounts)
        );
    }

    /**
     * Summary의 다통화 변환 금액을 생성합니다.
     *
     * @param  Summary  $summary  합계 정보
     * @return MultiCurrencyPrices 다통화 변환 금액
     */
    protected function buildSummaryMultiCurrency(Summary $summary): MultiCurrencyPrices
    {
        $amounts = [
            'subtotal' => $summary->subtotal,
            'timesale_discount' => $summary->timesaleDiscount,
            'exhibition_discount' => $summary->exhibitionDiscount,
            'grade_discount' => $summary->gradeDiscount,
            'sale_discount' => $summary->saleDiscount,
            'grade_shipping_discount' => $summary->gradeShippingDiscount,
            'product_coupon_discount' => $summary->productCouponDiscount,
            'code_discount' => $summary->codeDiscount,
            'order_coupon_discount' => $summary->orderCouponDiscount,
            'total_discount' => $summary->totalDiscount,
            'base_shipping_total' => $summary->baseShippingTotal,
            'extra_shipping_total' => $summary->extraShippingTotal,
            'total_shipping' => $summary->totalShipping,
            'shipping_discount' => $summary->shippingDiscount,
            'taxable_amount' => $summary->taxableAmount,
            'tax_free_amount' => $summary->taxFreeAmount,
            'zero_rated_amount' => $summary->zeroRatedAmount,
            'payment_amount' => $summary->paymentAmount,
            'final_amount' => $summary->finalAmount,
        ];

        return new MultiCurrencyPrices(
            currencies: $this->currencyService->convertMultipleAmounts($amounts)
        );
    }

    /**
     * 쿠폰을 검증합니다.
     *
     * 스냅샷 모드에서는 만료/유효기간 검증을 스킵하고, 스냅샷의 min_order_amount를 사용합니다.
     *
     * @param  CouponIssue  $couponIssue  쿠폰 발급 정보
     * @param  array  $itemSubtotals  아이템 소계 배열
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  bool  $snapshotMode  스냅샷 모드 여부
     * @param  int|float  $snapshotMinOrderAmount  스냅샷의 최소 주문금액
     * @param  int|float|null  $applicableAmountOverride  최소 주문금액 판정에 쓸 적용 대상 금액 (null 이면 이 쿠폰의 대상 합계)
     * @return ?ValidationError 반환값
     */
    protected function validateCoupon(
        CouponIssue $couponIssue,
        array $itemSubtotals,
        array $preparedItems,
        bool $snapshotMode = false,
        int|float $snapshotMinOrderAmount = 0,
        int|float|null $applicableAmountOverride = null
    ): ?ValidationError {
        $coupon = $couponIssue->coupon;

        // 스냅샷 모드: 만료/유효기간 검증 스킵 (이미 적용 완료된 쿠폰)
        if (! $snapshotMode) {
            // 만료·유효기간(valid_from, valid_to) 검증
            if ($this->couponRules()->isOutOfPeriod($couponIssue)) {
                return ValidationError::couponExpired($coupon->id)->forIssue($couponIssue->id);
            }

            // 이미 사용된 쿠폰 검증
            if ($couponIssue->used_at !== null) {
                return ValidationError::alreadyUsed($coupon->id)->forIssue($couponIssue->id);
            }

            // 대상 등급·공통 조건 (모든 쿠폰). v2 계산에서만 본다(v1 주문 재계산은 그때 규칙).
            if ($this->activeRules?->hasSaleDiscountStep() && ! $this->couponAudienceMatches($coupon, $itemSubtotals)) {
                return ValidationError::invalidTarget($coupon->id)->forIssue($couponIssue->id);
            }
        }

        // 최소 주문금액 검증 (스냅샷 모드: 스냅샷 값 사용)
        // 상품 쿠폰(itemCoupons, optionId별 1:1 적용)은 적용 대상 옵션 소계 기준으로 검증한다
        // ($applicableAmountOverride). null 이면 기존 전체 합계 기준(주문/배송비 쿠폰 — U13b/MP06).
        $minAmount = $snapshotMode ? $snapshotMinOrderAmount : $this->money->of($coupon->min_order_amount);
        if ($minAmount > 0) {
            $amount = $applicableAmountOverride
                ?? $this->money->sum(array_column($itemSubtotals, 'subtotal'));
            if ($amount < $minAmount) {
                return ValidationError::minAmountNotMet(
                    $coupon->id,
                    $minAmount,
                    $amount
                )->forIssue($couponIssue->id);
            }
        }

        return null;
    }

    /**
     * 쿠폰 조합 가능 여부를 검증합니다. (is_combinable)
     *
     * @param  CouponIssue[]  $coupons  쿠폰 발급 목록
     * @return ValidationError[] 검증 오류 목록
     */
    protected function validateCouponCombination(array $coupons): array
    {
        $errors = [];
        foreach ($this->findNonCombinableViolations($coupons) as $couponIssue) {
            $errors[] = ValidationError::notCombinable($couponIssue->coupon->id)->forIssue($couponIssue->id);
        }

        return $errors;
    }

    /**
     * 조합 불가(is_combinable=false) 위반 쿠폰 발급건을 찾습니다. (A15/MP06)
     *
     * 적용 전체 쿠폰이 2개 이상이고 그중 is_combinable=false 쿠폰이 있으면, 그 false 쿠폰들이
     * 위반 대상이다(다른 어떤 쿠폰과도 함께 적용 불가). 쿠폰이 1개뿐이면 위반 없음.
     *
     * @param  CouponIssue[]  $coupons  적용 대상 전체 쿠폰(슬롯 통합)
     * @return CouponIssue[] issueId 기준 중복 제거된 위반 쿠폰 발급건
     */
    protected function findNonCombinableViolations(array $coupons): array
    {
        return $this->couponRules()->nonCombinable($coupons);
    }

    /**
     * 사용자별 쿠폰 사용 한도(per_user_limit)를 검증합니다. (U13b/MP06)
     *
     * 축1=과거 사용(used_at IS NOT NULL, 동일 사용자·쿠폰) + 축2=주문 내 동일 쿠폰 다중 라인.
     * 두 축 합 + 이번 적용 1건이 한도를 초과하면 검증 오류를 반환한다.
     * 스냅샷 모드(환불 재계산)는 이미 확정된 쿠폰이므로 검증하지 않는다.
     * per_user_limit = 0 은 무제한이다.
     *
     * @param  CouponIssue  $couponIssue  쿠폰 발급 내역
     * @param  CalculationInput  $input  계산 입력 (userId 보유)
     * @param  bool  $snapshotMode  스냅샷(환불 재계산) 모드 여부
     * @param  array<int, int>  $couponUsageCount  coupon_id => 이번 주문 적용 누적 (참조 갱신)
     * @return ValidationError|null 한도 초과 시 오류, 통과 시 null
     */
    protected function checkPerUserLimit(
        CouponIssue $couponIssue,
        CalculationInput $input,
        bool $snapshotMode,
        array &$couponUsageCount
    ): ?ValidationError {
        $coupon = $couponIssue->coupon;
        $limit = (int) $coupon->per_user_limit;

        // 스냅샷 모드 또는 무제한(0)이면 검증 없이 누적만 갱신
        if ($snapshotMode || $limit <= 0) {
            $couponUsageCount[$coupon->id] = ($couponUsageCount[$coupon->id] ?? 0) + 1;

            return null;
        }

        // 축1: 과거 사용 완료 건수 (회원만 — 비회원은 0)
        $priorUsed = ($input->userId !== null)
            ? $this->remember("coupon_used:{$input->userId}:{$coupon->id}", fn (): int => $this->couponIssueRepository->getUserUsedCountForCoupon($input->userId, $coupon->id))
            : 0;

        // 축2: 이번 주문 내 동일 쿠폰 적용 누적
        $current = $couponUsageCount[$coupon->id] ?? 0;

        if ($priorUsed + $current + 1 > $limit) {
            return ValidationError::perUserLimitExceeded(
                $coupon->id,
                $limit,
                $priorUsed + $current
            )->forIssue($couponIssue->id);
        }

        $couponUsageCount[$coupon->id] = $current + 1;

        return null;
    }

    /**
     * 조합 검증 대상 전체 쿠폰을 수집합니다. (4개 슬롯 통합, 중복 발급건 제거)
     *
     * @param  CouponIssue[]  $coupons  주문/배송/상품(PRODUCT_AMOUNT) 슬롯 쿠폰
     * @param  CouponIssue[]  $itemCouponIssues  상품별(itemCoupons) 슬롯 쿠폰
     * @return CouponIssue[] issueId 기준 중복 제거된 전체 적용 쿠폰
     */
    protected function collectAllCouponsForCombination(array $coupons, array $itemCouponIssues): array
    {
        $merged = array_merge(array_values($coupons), array_values($itemCouponIssues));
        $byId = [];
        foreach ($merged as $issue) {
            $byId[$issue->id] = $issue;
        }

        return array_values($byId);
    }

    /**
     * 쿠폰 할인액을 계산합니다.
     *
     * 스냅샷 모드에서는 쿠폰 규칙(할인유형/할인값)을 스냅샷 값으로 오버라이드합니다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  int|float  $amount  적용 대상 금액
     * @param  array|null  $snapshotOverride  스냅샷 오버라이드 [discount_type, discount_value, max_discount_amount]
     * @param  int  $quantity  정액 할인에 곱할 수량 (상품금액 쿠폰의 줄 수량)
     * @return int|float 할인액
     */
    protected function calculateCouponDiscount(Coupon $coupon, int|float $amount, ?array $snapshotOverride = null, int $quantity = 1): int|float
    {
        return $this->couponRules()->discountAmount($coupon, $amount, $this->money, $snapshotOverride, $quantity);
    }

    /**
     * 라인별 상한 오버라이드가 있으면 그 라인의 쿠폰 스냅샷으로 바꿉니다.
     *
     * 환불 재계산의 옵션 치환(교환 후 열, `OrderAdjustmentService::applySubstitutions()`)은 한 주문 행을
     * 원 라인과 치환 라인으로 가른다. 정률+상한 쿠폰은 라인마다 `min(정률, 상한)` 이라 갈린 두 라인에
     * 상한이 두 번 걸리므로, 치환 쪽이 수량 비례로 나눈 상한을 `max_discount_amount_by_line[라인키]` 로
     * 싣는다. 그 키가 없으면(주문 생성·일반 재계산 전부) 스냅샷은 그대로다.
     *
     * @param  array|null  $snapshot  쿠폰 스냅샷 오버라이드
     * @param  int|string  $optionId  라인 키 (product_option_id 또는 치환 라인의 음수 키)
     * @return array|null 라인용 스냅샷
     */
    protected function couponSnapshotForLine(?array $snapshot, int|string $optionId): ?array
    {
        if ($snapshot === null || ! isset($snapshot['max_discount_amount_by_line'][$optionId])) {
            return $snapshot;
        }

        $snapshot['max_discount_amount'] = $this->money->of($snapshot['max_discount_amount_by_line'][$optionId]);

        return $snapshot;
    }

    /**
     * 아이템을 쿠폰 적용 범위로 필터링합니다.
     *
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  Coupon  $coupon  쿠폰
     * @return array 필터링된 아이템 배열
     */
    protected function filterItemsByScope(array $preparedItems, Coupon $coupon): array
    {
        $rules = $this->couponRules();

        return array_filter($preparedItems, fn ($item) => $rules->coversProduct(
            $coupon,
            (int) $item['product_id'],
            $coupon->target_scope === CouponTargetScope::ALL ? [] : $item['product']->categories->pluck('id')->all()
        ));
    }

    /**
     * 아이템을 배송정책별로 그룹화합니다.
     *
     * 스냅샷 모드 시 shippingPolicySnapshots에서 정책 데이터를 가져옵니다.
     *
     * @param  array  $preparedItems  준비된 아이템 배열
     * @param  array  $discountedItems  할인 후 아이템 배열
     * @param  CalculationInput|null  $input  계산 입력 (스냅샷 모드용)
     * @return array 배송정책별 그룹
     */
    protected function groupByShippingPolicy(array $preparedItems, array $discountedItems, ?CalculationInput $input = null): array
    {
        $groups = [];
        $shippingPolicySnapshots = $input?->shippingPolicySnapshots ?? [];

        // 같은 상품옵션 라인 수 — 키 금액을 라인에 나눌 때 마지막 라인을 가린다(S-Q26-c)
        $keyLineCount = [];
        foreach ($preparedItems as $item) {
            $keyLineCount[$item['product_option_id']] = ($keyLineCount[$item['product_option_id']] ?? 0) + 1;
        }
        $keySeen = [];
        $keyAllocated = [];

        foreach ($preparedItems as $item) {
            $product = $item['product'];
            $isSnapshotMode = ! empty($item['_snapshot_mode']);
            $policyId = $product->shipping_policy_id;

            // 통상 모드에서 상품에 정책이 없으면(shipping_policy_id=null) 기본 배송정책으로 폴백한다.
            // 폴백된 기본정책 ID 로 그룹화되어, 주문 생성 시 그 기본정책 전체가 스냅샷에 동결되고
            // (delivery_policy_snapshot) 환불 재계산은 동결된 스냅샷 기준으로 동작한다.
            // 스냅샷 모드는 주문 시점 동결된 policy_id(폴백 결과 포함)를 그대로 사용한다.
            $fallbackPolicy = null;
            if (! $policyId && ! $isSnapshotMode) {
                $fallbackPolicy = $this->shippingPolicyResolver->getDefaultPolicy();
                $policyId = $fallbackPolicy?->id;
            }

            if (! $policyId) {
                continue;
            }

            $optionId = $item['product_option_id'];

            if (! isset($groups[$policyId])) {
                $policy = null;
                $snapshotCountrySetting = null;

                if ($isSnapshotMode && isset($shippingPolicySnapshots[$optionId])) {
                    // 스냅샷 모드: DB 조회 없이 스냅샷의 정책 데이터 사용
                    $policySnapshotData = $shippingPolicySnapshots[$optionId];
                    $policy = $this->buildSnapshotShippingPolicy($policyId, $policySnapshotData);
                    $snapshotCountrySetting = $this->buildSnapshotCountrySetting($policySnapshotData);
                } elseif ($fallbackPolicy !== null) {
                    // 통상 모드 + 기본정책 폴백: 해석된 기본 배송정책 사용
                    $policy = $fallbackPolicy;
                    if (! $policy->relationLoaded('countrySettings')) {
                        $policy->load('countrySettings');
                    }
                } else {
                    // 통상 모드: DB에서 배송정책 로드
                    $policy = $product->shippingPolicy;
                    if ($policy && ! $policy->relationLoaded('countrySettings')) {
                        $policy->load('countrySettings');
                    }
                    $policy = $policy ?? $this->shippingPolicyRepository->find($policyId);
                }

                $groups[$policyId] = [
                    'policy' => $policy,
                    'items' => [],
                    'total_amount' => 0,
                    'total_quantity' => 0,
                    'total_weight' => 0.0,
                    'total_volume' => 0.0,
                    '_snapshot_country_setting' => $snapshotCountrySetting,
                ];
            } elseif ($isSnapshotMode && $groups[$policyId]['_snapshot_country_setting'] === null && isset($shippingPolicySnapshots[$optionId])) {
                // 같은 정책 그룹에 이미 들어갔지만 스냅샷 국가설정이 아직 없는 경우
                $groups[$policyId]['_snapshot_country_setting'] = $this->buildSnapshotCountrySetting($shippingPolicySnapshots[$optionId]);
            }

            // 같은 상품옵션 라인이 둘이면 discountedItems 는 키 합계라, 라인마다 그대로 더하면 그룹 금액이 두 배가
            // 되어 조건부무료 기준을 잘못 넘긴다(S-Q26-c 엔진 측). 키 금액을 라인 소계 비중으로 나누고 마지막 라인이
            // 나머지를 받는다. 주문서에도 같은 옵션이 여러 줄로 온다(추가옵션이 다르거나 바로구매에 같은 줄을 담은 경우).
            $keyAmount = $this->money->of($discountedItems[$optionId]['discounted_subtotal']
                ?? $discountedItems[$optionId]['subtotal']
                ?? 0);
            $keySeen[$optionId] = ($keySeen[$optionId] ?? 0) + 1;
            if ($keyLineCount[$optionId] === 1) {
                $amount = $keyAmount;
            } elseif ($keySeen[$optionId] === $keyLineCount[$optionId]) {
                $amount = $this->money->of($keyAmount - ($keyAllocated[$optionId] ?? 0));
            } else {
                $keySubtotal = $this->money->of($discountedItems[$optionId]['subtotal'] ?? 0);
                $lineSubtotal = ($this->money->of($item['unit_price']) + $this->money->of($item['additional_options_total'] ?? 0)) * (int) $item['quantity'];
                $amount = $keySubtotal > 0
                    ? $this->money->floor($keyAmount * $lineSubtotal / $keySubtotal)
                    : $this->money->floor($keyAmount / $keyLineCount[$optionId]);
                $keyAllocated[$optionId] = ($keyAllocated[$optionId] ?? 0) + $amount;
            }

            $productOption = $item['product_option'];
            $itemWeight = (float) ($productOption->weight ?? 0) * $item['quantity'];
            $itemVolume = (float) ($productOption->volume ?? 0) * $item['quantity'];

            $groups[$policyId]['items'][] = [
                'product_option_id' => $optionId,
                'subtotal' => $amount,
                'quantity' => $item['quantity'],
                'weight' => $itemWeight,
                'volume' => $itemVolume,
            ];
            $groups[$policyId]['total_amount'] = $this->settle($groups[$policyId]['total_amount'] + $amount);
            $groups[$policyId]['total_quantity'] += $item['quantity'];
            $groups[$policyId]['total_weight'] += $itemWeight;
            $groups[$policyId]['total_volume'] += $itemVolume;

            // 스냅샷 모드 + 훅 오버라이드 배송비: 원 주문 시 훅이 계산한 배송비를 그룹에 누적
            // → 훅 비활성 시에도 스냅샷 기반 환불 정확성 보장 (내장 정책은 재계산으로 처리)
            if ($isSnapshotMode
                // 스냅샷 배송비는 옵션 합계라 같은 옵션의 줄이 여럿이어도 한 번만 더한다
                && $keySeen[$optionId] === 1
                && ! empty($shippingPolicySnapshots[$optionId]['hook_overridden'])
                && isset($shippingPolicySnapshots[$optionId]['shipping_amount'])
            ) {
                $groups[$policyId]['_snapshot_shipping_fee'] = ($groups[$policyId]['_snapshot_shipping_fee'] ?? 0)
                    + $this->money->of($shippingPolicySnapshots[$optionId]['shipping_amount']);
            }
        }

        return $groups;
    }

    /**
     * 배송정책의 국가별 설정을 조회합니다.
     *
     * @param  ShippingPolicy  $policy  배송정책
     * @param  string  $countryCode  국가코드
     * @return ShippingPolicyCountrySetting|null 국가별 설정
     */
    protected function resolveCountrySetting(ShippingPolicy $policy, string $countryCode): ?ShippingPolicyCountrySetting
    {
        $settings = $policy->relationLoaded('countrySettings')
            ? $policy->countrySettings
            : $policy->countrySettings()->get();

        return $settings
            ->where('country_code', $countryCode)
            ->where('is_active', true)
            ->first();
    }

    /**
     * 국가별 설정에 따라 배송비를 계산합니다.
     *
     * 부과정책 14종의 분기가 이 메서드 한 곳에 있다. 클레임 배송비의 '원 배송정책 기준' 모드도
     * 같은 분기를 타야 하므로(`ClaimShippingFeeService`) public 이다 — 두 벌로 두면 정책이
     * 늘어날 때 한쪽만 갱신되어 주문 배송비와 클레임 배송비가 조용히 갈린다.
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  array  $group  그룹 정보 (total_amount, total_quantity, total_weight, total_volume)
     * @return int|float 배송비
     */
    public function calculateCountryShippingFee(ShippingPolicyCountrySetting $countrySetting, array &$group): int|float
    {
        // 스냅샷 모드: 원 주문 시 계산된 배송비를 직접 사용 (플러그인 훅 미호출)
        // → 플러그인 ON/OFF 무관하게 환불 정확성 보장
        if (isset($group['_snapshot_shipping_fee'])) {
            return $this->money->of($group['_snapshot_shipping_fee']);
        }

        // 플러그인 우선 계산 (비스냅샷 모드: 주문 생성, 가격 미리보기 등)
        // 플러그인이 non-null을 반환하면 내장 match 로직을 건너뜀
        $pluginFee = HookManager::applyFilters(
            'sirsoft-ecommerce.shipping.calculate_fee',
            null,
            $countrySetting,
            $group
        );
        if ($pluginFee !== null) {
            $group['_hook_overridden'] = true;

            return $this->money->of($pluginFee);
        }

        // 내장 정책 계산 (플러그인 미개입 시)
        $groupTotal = $group['total_amount'];
        $groupQuantity = $group['total_quantity'];
        $groupWeight = $group['total_weight'] ?? 0.0;
        $groupVolume = $group['total_volume'] ?? 0.0;

        // 단위 환산은 이 지점 한 곳에서만 수행한다.
        // 상품 옵션은 g / cm³ 로 저장되고, 배송정책 구간·단위값은 kg / L 로 입력받는다.
        $volumeWeightDivisor = $countrySetting->ranges['volume_weight_divisor'] ?? 6000;
        $weightKg = $groupWeight / 1000;
        $volumeLiter = $groupVolume / 1000;
        // 부피무게(kg) = 부피(cm³) / 부피무게 계수 (기본 6000)
        $volumetricWeightKg = $volumeWeightDivisor > 0 ? $groupVolume / $volumeWeightDivisor : 0.0;
        $chargeableWeightKg = max($weightKg, $volumetricWeightKg);

        return match ($countrySetting->charge_policy) {
            ChargePolicyEnum::FREE => 0,
            ChargePolicyEnum::FIXED => $this->money->round((float) $countrySetting->base_fee),
            ChargePolicyEnum::CONDITIONAL_FREE => $groupTotal >= $countrySetting->free_threshold ? 0 : $this->money->round((float) $countrySetting->base_fee),
            ChargePolicyEnum::RANGE_AMOUNT => $this->calculateRangeFee($countrySetting->ranges, $groupTotal, $countrySetting),
            ChargePolicyEnum::RANGE_QUANTITY => $this->calculateRangeFee($countrySetting->ranges, $groupQuantity, $countrySetting),
            ChargePolicyEnum::RANGE_WEIGHT => $this->calculateRangeFee($countrySetting->ranges, $weightKg, $countrySetting),
            ChargePolicyEnum::RANGE_VOLUME => $this->calculateRangeFee($countrySetting->ranges, $volumeLiter, $countrySetting),
            ChargePolicyEnum::RANGE_VOLUME_WEIGHT => $this->calculateRangeFee($countrySetting->ranges, $chargeableWeightKg, $countrySetting),
            ChargePolicyEnum::PER_QUANTITY => $this->calculatePerUnitFee($countrySetting->base_fee, $groupQuantity, $countrySetting->ranges['unit_value'] ?? 1),
            ChargePolicyEnum::PER_WEIGHT => $this->calculatePerUnitFee($countrySetting->base_fee, $weightKg, $countrySetting->ranges['unit_value'] ?? 0.5),
            ChargePolicyEnum::PER_VOLUME => $this->calculatePerUnitFee($countrySetting->base_fee, $volumeLiter, $countrySetting->ranges['unit_value'] ?? 1),
            ChargePolicyEnum::PER_VOLUME_WEIGHT => $this->calculatePerUnitFee($countrySetting->base_fee, $chargeableWeightKg, $countrySetting->ranges['unit_value'] ?? 0.5),
            ChargePolicyEnum::PER_AMOUNT => $this->money->round($this->amountChargeUnits($groupTotal, $countrySetting->ranges['unit_value'] ?? 10000) * (float) $countrySetting->base_fee),
            ChargePolicyEnum::API => $this->calculateApiShippingFee($countrySetting, $group),
            default => $this->money->round((float) $countrySetting->base_fee),
        };
    }

    /**
     * 구간별 배송비를 계산합니다 (상한 포함 사다리 매칭).
     *
     * 구간을 상한 오름차순(무제한 구간을 마지막)으로 정렬한 뒤, 값이 상한 이하인 첫 구간의
     * 배송비를 반환합니다. 시작값(min)은 화면 표시용이며 매칭에 사용하지 않습니다. 이 방식은
     * 상한 포함형(max+1=다음 min)과 반개형(max=다음 min) 어느 형태로 저장된 데이터에서도
     * 간극 없이 동작합니다.
     *
     * @param  array|null  $ranges  구간 설정
     * @param  int|float  $value  비교 값 (금액·수량·kg·L)
     * @param  ShippingPolicyCountrySetting|null  $countrySetting  로그 맥락용 국가별 설정
     * @return int|float 배송비
     */
    protected function calculateRangeFee(?array $ranges, int|float $value, ?ShippingPolicyCountrySetting $countrySetting = null): int|float
    {
        $tiers = is_array($ranges) ? ($ranges['tiers'] ?? []) : [];

        if (! is_array($tiers) || count($tiers) === 0) {
            $this->logZeroShippingFallback(
                '구간별 배송비 구간(tiers)이 비어 있어 배송비를 0원으로 처리했습니다',
                $countrySetting,
                ['value' => $value]
            );

            return 0;
        }

        // 상한 오름차순 정렬 (무제한 구간은 항상 마지막)
        $sortedTiers = array_values($tiers);
        usort($sortedTiers, function ($a, $b) {
            $aMax = $this->resolveTierMax($a);
            $bMax = $this->resolveTierMax($b);

            if ($aMax === null && $bMax === null) {
                return 0;
            }
            if ($aMax === null) {
                return 1;
            }
            if ($bMax === null) {
                return -1;
            }

            return $aMax <=> $bMax;
        });

        foreach ($sortedTiers as $tier) {
            $max = $this->resolveTierMax($tier);

            if ($max === null || (float) $value <= $max) {
                return $this->money->round((float) ($tier['fee'] ?? 0));
            }
        }

        // 마지막 구간의 max 가 null 이면 도달하지 않는 경로 (저장 시점 검증이 1차 방어)
        $this->logZeroShippingFallback(
            '구간별 배송비에서 매칭되는 구간을 찾지 못해 0원으로 처리했습니다',
            $countrySetting,
            ['value' => $value]
        );

        return 0;
    }

    /**
     * 구간의 상한값을 정규화합니다 (무제한이면 null).
     *
     * @param  array  $tier  구간 정의
     * @return float|null 상한값 (무제한이면 null)
     */
    protected function resolveTierMax(array $tier): ?float
    {
        $max = $tier['max'] ?? null;

        if ($max === null || $max === '') {
            return null;
        }

        return (float) $max;
    }

    /**
     * 배송비 0원 폴백을 경고 로그로 남깁니다.
     *
     * 설정 오류로 인한 무음 0원(무료배송)은 화면상 정상 주문과 구분되지 않으므로
     * 운영자가 사후에 원인을 추적할 수 있도록 맥락을 남깁니다.
     *
     * @param  string  $message  로그 메시지
     * @param  ShippingPolicyCountrySetting|null  $countrySetting  국가별 설정
     * @param  array  $context  추가 맥락
     * @return void 반환값 없음
     */
    protected function logZeroShippingFallback(string $message, ?ShippingPolicyCountrySetting $countrySetting, array $context = []): void
    {
        Log::warning($message, array_merge([
            'policy_id' => $countrySetting?->shipping_policy_id,
            'country_code' => $countrySetting?->country_code,
            'charge_policy' => $countrySetting?->charge_policy?->value,
        ], $context));
    }

    /**
     * 단위당 배송비를 계산합니다.
     *
     * @param  int|float|string  $baseFee  기본 배송비 (decimal 캐스트로 문자열이 올 수 있음)
     * @param  int|float  $value  계산 기준 값 (수량, kg, L, 금액 등)
     * @param  int|float  $unitValue  단위 값
     * @return int|float 배송비
     */
    protected function calculatePerUnitFee(int|float|string $baseFee, int|float $value, int|float $unitValue): int|float
    {
        if ($unitValue <= 0) {
            $unitValue = 1;
        }

        return $this->money->round($this->measuredChargeUnits($value, $unitValue) * (float) $baseFee);
    }

    /**
     * 측정값(수량·kg·L)의 부과 단위 수 — 나눈 값의 이진 잔차를 지운 뒤 올림한다.
     *
     * 2.1kg ÷ 0.3kg 은 부동소수로 7.000000000000001 이라 그대로 올림하면 8단위가 된다(한 단위 더). 소수 9자리 반올림으로 잔차만
     * 지우고 올림하므로, 측정값이 단위를 실제로 넘으면(2.11kg ÷ 0.3kg = 7.03…) 종전대로 한 단위 더 붙는다.
     *
     * @param  int|float  $value  측정값
     * @param  int|float  $unitValue  단위 값 (0 초과)
     * @return int 부과 단위 수
     */
    protected function measuredChargeUnits(int|float $value, int|float $unitValue): int
    {
        return max(0, (int) ceil(round($value / $unitValue, 9)));
    }

    /**
     * per_* 정책에서 부과 단위 수를 계산합니다 (기본 배송비와 도서산간 곱의 공통 기준).
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  array  $group  그룹 정보 (total_amount, total_quantity, total_weight, total_volume)
     * @return int 부과 단위 수
     */
    protected function resolveChargeUnits(ShippingPolicyCountrySetting $countrySetting, array $group): int
    {
        $groupWeight = (float) ($group['total_weight'] ?? 0.0);
        $groupVolume = (float) ($group['total_volume'] ?? 0.0);
        $volumeWeightDivisor = $countrySetting->ranges['volume_weight_divisor'] ?? 6000;

        $weightKg = $groupWeight / 1000;
        $volumeLiter = $groupVolume / 1000;
        $volumetricWeightKg = $volumeWeightDivisor > 0 ? $groupVolume / $volumeWeightDivisor : 0.0;

        [$value, $defaultUnitValue] = match ($countrySetting->charge_policy) {
            ChargePolicyEnum::PER_WEIGHT => [$weightKg, 0.5],
            ChargePolicyEnum::PER_VOLUME => [$volumeLiter, 1],
            ChargePolicyEnum::PER_VOLUME_WEIGHT => [max($weightKg, $volumetricWeightKg), 0.5],
            ChargePolicyEnum::PER_AMOUNT => [(float) ($group['total_amount'] ?? 0), 10000],
            default => [(float) ($group['total_quantity'] ?? 0), 1],
        };

        $unitValue = $countrySetting->ranges['unit_value'] ?? $defaultUnitValue;
        if ($unitValue <= 0) {
            $unitValue = 1;
        }

        return $countrySetting->charge_policy === ChargePolicyEnum::PER_AMOUNT
            ? $this->amountChargeUnits($value, $unitValue)
            : $this->measuredChargeUnits($value, $unitValue);
    }

    /**
     * 금액 단위당 배송비의 부과 단위 수를 계산합니다.
     *
     * 소수 통화는 나눈 값의 이진 잔차를 먼저 지운다 — 29.85 ÷ 9.95 가 3.0000000000000004 가 되어 한 단위 더 붙지 않게 한다.
     * 정수 통화는 종전 식 그대로다.
     *
     * @param  int|float  $amount  그룹 금액
     * @param  int|float|string  $unitValue  단위 금액 (0 이하면 1)
     * @return int 부과 단위 수
     */
    protected function amountChargeUnits(int|float $amount, int|float|string $unitValue): int
    {
        $unitValue = (float) $unitValue > 0 ? (float) $unitValue : 1.0;
        $units = $amount / $unitValue;

        return max(0, (int) ceil($this->money->scale === 0 ? $units : round($units, 9)));
    }

    /**
     * API를 통해 배송비를 계산합니다.
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  array  $group  그룹 정보
     * @return int|float 배송비
     */
    protected function calculateApiShippingFee(ShippingPolicyCountrySetting $countrySetting, array $group): int|float
    {
        $apiEndpoint = $countrySetting->api_endpoint;

        // 엔드포인트 미설정 시 기본 배송비 폴백
        if (empty($apiEndpoint)) {
            return $this->fallbackShippingFee($countrySetting, 'no_endpoint');
        }

        try {
            $config = is_array($countrySetting->api_config) ? $countrySetting->api_config : [];

            $requestData = $this->buildApiRequestData($countrySetting, $group, $config);
            $response = $this->dispatchApiRequest($apiEndpoint, $requestData, $config);

            if ($response === null || ! $response->successful()) {
                return $this->fallbackShippingFee($countrySetting, 'http_error');
            }

            $fee = $this->extractFeeFromApiResponse($response, $countrySetting, $config);

            return $fee ?? $this->fallbackShippingFee($countrySetting, 'unparsable');
        } catch (\Throwable $e) {
            // 예외 발생 시 기본 배송비 반환 (토큰 등 민감값은 로그에 남기지 않음)
            Log::warning('API 배송비 계산 실패', [
                'policy_id' => $countrySetting->shipping_policy_id,
                'country_code' => $countrySetting->country_code,
                'http_method' => $countrySetting->api_config['http_method'] ?? 'POST',
                'auth_type' => $countrySetting->api_config['auth_type'] ?? 'none',
                'error' => $e->getMessage(),
            ]);

            return $this->fallbackShippingFee($countrySetting, 'exception');
        }
    }

    /**
     * 외부 배송비 계산 API 요청 데이터를 구성합니다 (후보 필터 + 외부 키 매핑 적용).
     *
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  array  $group  그룹 정보
     * @param  array  $config  api_config 설정
     * @return array<string, mixed> 전송할 요청 데이터
     */
    protected function buildApiRequestData(ShippingPolicyCountrySetting $countrySetting, array $group, array $config): array
    {
        $requestData = [
            'policy_id' => $countrySetting->shipping_policy_id,
            'country_code' => $countrySetting->country_code,
            'items' => array_map(fn ($item) => [
                'product_option_id' => $item['product_option_id'],
                'quantity' => $item['quantity'],
                'subtotal' => $item['subtotal'],
                'weight' => $item['weight'] ?? 0,
                'volume' => $item['volume'] ?? 0,
            ], $group['items'] ?? []),
            'group_total' => $group['total_amount'] ?? 0,
            'total_quantity' => $group['total_quantity'] ?? 0,
        ];

        // 전송 필드가 지정된 경우 후보만 포함 (silent drop 차단 — 후보 SSoT 검증 완료)
        if (! empty($countrySetting->api_request_fields)) {
            $filteredData = [];
            foreach ($countrySetting->api_request_fields as $field) {
                if (array_key_exists($field, $requestData)) {
                    $filteredData[$field] = $requestData[$field];
                }
            }
            $requestData = $filteredData;
        }

        // 외부 키 매핑(field_map) 적용 — 우리 키를 외부 API 가 요구하는 키 이름으로 리네임
        $fieldMap = $config['field_map'] ?? [];
        if (is_array($fieldMap) && ! empty($fieldMap)) {
            $mapped = [];
            foreach ($requestData as $key => $value) {
                $externalKey = ! empty($fieldMap[$key]) ? $fieldMap[$key] : $key;
                $mapped[$externalKey] = $value;
            }
            $requestData = $mapped;
        }

        return $requestData;
    }

    /**
     * 설정에 따라 HTTP 메서드/인증 헤더를 적용해 외부 API 를 호출합니다.
     *
     * GET 은 query string(bracket 표기 자동 직렬화), POST 는 JSON body 로 전송합니다.
     *
     * @param  string  $endpoint  API 엔드포인트 URL
     * @param  array  $requestData  전송 데이터
     * @param  array  $config  api_config 설정
     * @return Response|null 응답 (실패 시 null)
     */
    protected function dispatchApiRequest(string $endpoint, array $requestData, array $config): ?Response
    {
        // 이 호출은 공개 체크아웃 트래픽으로도 유발되므로, 저장된 엔드포인트가 내부망을
        // 가리키면 요청 자체를 보내지 않는다. 저장 시점 검증(FormRequest) 도입 이전에
        // 기록된 값이나 DB 직접 수정으로 들어온 값을 여기서 막는다.
        if (! $this->isEndpointAllowed($endpoint)) {
            Log::warning('배송비 계산 API 엔드포인트가 내부 네트워크를 가리켜 호출을 차단했습니다', [
                'host' => parse_url($endpoint, PHP_URL_HOST),
            ]);

            return null;
        }

        $request = Http::timeout(10)->withoutRedirecting();

        // 인증 헤더 부착
        $authType = $config['auth_type'] ?? ShippingApiAuthType::NONE->value;
        $token = $config['auth_token'] ?? null;

        if ($authType === ShippingApiAuthType::BEARER->value && ! empty($token)) {
            $request = $request->withToken($token);
        } elseif ($authType === ShippingApiAuthType::CUSTOM_HEADER->value
            && ! empty($token) && ! empty($config['auth_header_name'])) {
            $request = $request->withHeaders([$config['auth_header_name'] => $token]);
        }

        $method = strtoupper($config['http_method'] ?? ShippingApiHttpMethod::POST->value);

        // GET 은 query string(items 배열은 bracket 표기로 자동 직렬화), POST 는 JSON body
        return $method === ShippingApiHttpMethod::GET->value
            ? $request->get($endpoint, $requestData)
            : $request->post($endpoint, $requestData);
    }

    /**
     * 배송비 계산 API 엔드포인트가 호출 가능한 주소인지 판정합니다.
     *
     * 사설 IP·localhost 등 내부 네트워크 주소는 기본 차단합니다. 사내 서버를 배송비 API 로
     * 쓰는 운영 환경을 위해 관리자 환경설정의 `security.allow_internal_outbound_urls` 로
     * 허용할 수 있으며, 그 경우에도 userinfo 위장·비 HTTP scheme 은 계속 거부합니다.
     *
     * @param  string  $endpoint  API 엔드포인트 URL
     * @return bool 호출을 허용하면 true
     */
    protected function isEndpointAllowed(string $endpoint): bool
    {
        $options = ['schemes' => ['http', 'https']];

        if ((bool) g7_core_settings('security.allow_internal_outbound_urls', false)) {
            return OutboundUrlValidator::isStructurallySafeUrl($endpoint, $options);
        }

        return OutboundUrlValidator::isPublicHttpUrl($endpoint, $options);
    }

    /**
     * 외부 API 응답에서 배송비 값을 추출합니다 (응답 형식별 분기).
     *
     * - json: response_path 점표기 중첩 경로로 추출
     * - text: 본문에서 숫자/소수점만 남겨 캐스팅 (통화기호·콤마 제거)
     *
     * @param  Response  $response  API 응답
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @param  array  $config  api_config 설정
     * @return int|float|null 추출된 배송비 (추출 실패 시 null)
     */
    protected function extractFeeFromApiResponse($response, ShippingPolicyCountrySetting $countrySetting, array $config): int|float|null
    {
        $responseType = $config['response_type'] ?? ShippingApiResponseType::JSON->value;

        if ($responseType === ShippingApiResponseType::TEXT->value) {
            // 텍스트 응답: 숫자/소수점/부호만 남겨 추출 ("₩3,000" → 3000)
            $cleaned = preg_replace('/[^0-9.\-]/', '', $response->body());

            return is_numeric($cleaned) ? $this->normalizeApiFee($this->money->of($cleaned), $countrySetting) : null;
        }

        // JSON 응답: response_path 점표기 중첩 경로 추출 (없으면 기존 api_response_fee_field 폴백)
        $path = $config['response_path']
            ?? $countrySetting->api_response_fee_field
            ?? 'shipping_fee';

        $value = data_get($response->json(), $path);

        return is_numeric($value) ? $this->normalizeApiFee($this->money->of($value), $countrySetting) : null;
    }

    /**
     * 외부 API 가 돌려준 배송비를 검증합니다.
     *
     * 음수 배송비는 주문 총액을 깎아 금전 손실로 이어지므로 추출 실패로 처리해
     * 기본 배송비 폴백 경로에 태웁니다.
     *
     * @param  int|float  $fee  추출된 배송비
     * @param  ShippingPolicyCountrySetting  $countrySetting  국가별 설정
     * @return int|float|null 검증을 통과한 배송비 (음수면 null)
     */
    protected function normalizeApiFee(int|float $fee, ShippingPolicyCountrySetting $countrySetting): int|float|null
    {
        if ($fee < 0) {
            Log::warning('배송비 계산 API 가 음수 배송비를 반환해 기본 배송비로 폴백합니다', [
                'policy_id' => $countrySetting->shipping_policy_id,
                'country_code' => $countrySetting->country_code,
                'fee' => $fee,
            ]);

            return null;
        }

        return $fee;
    }

    /**
     * 관리자 입력 설정으로 배송비 계산 API 를 1회 테스트 호출합니다.
     *
     * 요청 미리보기 + 응답(상태/본문 일부) + 추출 배송비를 반환합니다. 응답 본문은 길이를
     * 제한하며, 인증 토큰은 반환값에 노출하지 않습니다.
     *
     * @param  string  $endpoint  API 엔드포인트
     * @param  array  $config  api_config 설정 (auth_token 평문 허용 — 호출에만 사용, 미반환)
     * @param  array|null  $requestFields  api_request_fields
     * @param  array  $sample  샘플 데이터 (group_total/total_quantity/country_code)
     * @return array<string, mixed> 테스트 결과
     */
    public function testApiCall(string $endpoint, array $config, ?array $requestFields, array $sample = []): array
    {
        // 시험 결과도 실제 주문과 같은 기준 통화 자릿수로 읽는다
        $this->money = BaseMoney::forBaseCurrency();

        // transient country setting (DB 저장 없음) — 계산 헬퍼 재사용
        $countrySetting = new ShippingPolicyCountrySetting([
            'shipping_policy_id' => 0,
            'country_code' => $sample['country_code'] ?? 'KR',
            'api_endpoint' => $endpoint,
            'api_request_fields' => $requestFields,
            'base_fee' => 0,
        ]);

        // 현 정책 기준 더미 그룹 (관리자 샘플 값으로 일부 덮어쓰기)
        $group = [
            'items' => [
                ['product_option_id' => 0, 'quantity' => 1, 'subtotal' => $sample['group_total'] ?? 10000, 'weight' => 1, 'volume' => 1],
            ],
            'total_amount' => $sample['group_total'] ?? 10000,
            'total_quantity' => $sample['total_quantity'] ?? 1,
        ];

        $requestData = $this->buildApiRequestData($countrySetting, $group, $config);
        $method = strtoupper($config['http_method'] ?? ShippingApiHttpMethod::POST->value);

        // 요청 미리보기는 성공/실패와 무관하게 항상 반환 (진단 목적)
        $requestPreview = [
            'method' => $method,
            'endpoint' => $endpoint,
            'data' => $requestData,
            'body' => json_encode($requestData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];

        try {
            $response = $this->dispatchApiRequest($endpoint, $requestData, $config);

            if ($response === null) {
                return [
                    'ok' => false,
                    'reason' => 'no_response',
                    'request' => $requestPreview,
                ];
            }

            $extracted = $this->extractFeeFromApiResponse($response, $countrySetting, $config);

            return [
                // HTTP 응답을 받았으면 ok=true (응답 자체는 도달). 추출 성공 여부는 extracted_fee 로 구분.
                'ok' => $response->successful(),
                'http_ok' => $response->successful(),
                'request' => $requestPreview,
                'response' => [
                    'status' => $response->status(),
                    // 응답 본문은 4KB 로 제한 (과대 응답 방어). 성공/실패 무관하게 항상 노출.
                    'body' => mb_substr($response->body(), 0, 4096),
                ],
                'extracted_fee' => $extracted,
                // 화면이 통화 단위를 이어 붙이지 않도록 포맷 문자열을 함께 내보낸다 —
                // 배송비는 기본 통화 기준이므로 원화를 못 박으면 그 상점에서 단위만 틀린다.
                'extracted_fee_formatted' => $extracted !== null
                    ? ecommerce_format_price((float) $extracted, $countrySetting->currency_code ?? null)
                    : null,
            ];
        } catch (\Throwable $e) {
            // 연결 실패·타임아웃 등 — 요청 미리보기 + 에러 메시지를 함께 반환 (진단)
            return [
                'ok' => false,
                'reason' => 'request_failed',
                'error' => $e->getMessage(),
                'request' => $requestPreview,
            ];
        }
    }

    /**
     * 배송비를 그룹 내 아이템들에게 안분합니다.
     *
     * @param  array  $items  그룹 내 아이템 배열
     * @param  int|float  $totalFee  총 배송비
     * @return array 아이템별 배송비 안분 결과
     */
    protected function apportionShippingFee(array $items, int|float $totalFee): array
    {
        // 결과는 상품옵션 키로 모은다 — 같은 키 라인이 둘이면 몫을 더한다(대입하면 앞 라인 몫이 사라진다, S-Q26-c).
        if (empty($items) || $totalFee <= 0) {
            $result = [];
            foreach ($items as $item) {
                $result[$item['product_option_id']] = ['amount' => 0];
            }

            return $result;
        }

        $groupTotal = array_sum(array_column($items, 'subtotal'));
        if ($groupTotal <= 0) {
            // 균등 분배
            $share = $this->money->floor($totalFee / count($items));
            $result = [];
            $allocated = 0;

            foreach ($items as $index => $item) {
                $isLast = ($index === count($items) - 1);
                $result[$item['product_option_id']] = [
                    'amount' => ($result[$item['product_option_id']]['amount'] ?? 0) + ($isLast ? $this->money->of($totalFee - $allocated) : $share),
                ];
                $allocated += $share;
            }

            return $result;
        }

        $result = [];
        $allocated = 0;
        $itemCount = count($items);

        foreach ($items as $index => $item) {
            $isLast = ($index === $itemCount - 1);

            if ($isLast) {
                $share = $this->money->of($totalFee - $allocated);
            } else {
                $ratio = $item['subtotal'] / $groupTotal;
                $share = $this->money->round($totalFee * $ratio);
                $allocated += $share;
            }

            $result[$item['product_option_id']] = ['amount' => ($result[$item['product_option_id']]['amount'] ?? 0) + $share];
        }

        return $result;
    }

    /**
     * 상품 프로모션에서 옵션별 적용 쿠폰을 추출합니다.
     *
     * @param  AppliedPromotions  $productPromotions  상품 프로모션 정보
     * @return array<int, AppliedPromotions> 옵션별 적용 프로모션 [product_option_id => AppliedPromotions]
     */
    protected function buildPromotionsByOption(AppliedPromotions $productPromotions): array
    {
        $promotionsByOption = [];

        foreach ($productPromotions->coupons as $couponApplication) {
            if (empty($couponApplication->appliedItems)) {
                continue;
            }

            foreach ($couponApplication->appliedItems as $appliedItem) {
                $optionId = $appliedItem['product_option_id'] ?? null;
                if ($optionId === null) {
                    continue;
                }

                // 해당 옵션에 대한 AppliedPromotions가 없으면 생성
                if (! isset($promotionsByOption[$optionId])) {
                    $promotionsByOption[$optionId] = new AppliedPromotions;
                }

                // 해당 옵션에 대한 CouponApplication 생성 (해당 옵션의 할인액만 포함)
                $optionCouponApplication = new CouponApplication(
                    couponId: $couponApplication->couponId,
                    couponIssueId: $couponApplication->couponIssueId,
                    name: $couponApplication->name,
                    targetType: $couponApplication->targetType,
                    targetScope: $couponApplication->targetScope,
                    discountType: $couponApplication->discountType,
                    discountValue: $couponApplication->discountValue,
                    totalDiscount: $appliedItem['discount_amount'] ?? 0,
                    totalDiscountFormatted: $appliedItem['discount_amount_formatted'] ?? '',
                    appliedItems: [$appliedItem],
                    isExclusive: $couponApplication->isExclusive,
                    minOrderAmount: $couponApplication->minOrderAmount,
                    maxDiscountAmount: $couponApplication->maxDiscountAmount,
                    autoApplied: $couponApplication->autoApplied,
                    allowOnSaleDiscounted: $couponApplication->allowOnSaleDiscounted,
                    conditions: $couponApplication->conditions,
                    targetGradeIds: $couponApplication->targetGradeIds,
                    memberMonthCap: $couponApplication->memberMonthCap,
                );

                $promotionsByOption[$optionId]->addCoupon($optionCouponApplication);
            }
        }

        return $promotionsByOption;
    }

    /**
     * 금액을 아이템별로 안분합니다 (플러그인용 공개 메서드).
     *
     * 플러그인에서 예치금, 상품권 등 추가 결제 수단의 안분 계산에 사용합니다.
     *
     * @param  array  $items  아이템 배열 [product_option_id => ['subtotal' => int, ...], ...]
     * @param  int|float  $totalAmount  안분할 총 금액
     * @return array 아이템별 안분 금액 [product_option_id => amount]
     *
     * @example
     * // 예치금 플러그인에서 사용
     * $depositShares = $calculationService->apportionAmountByItems(
     *     $discountedItems,  // 할인 후 아이템 배열
     *     $useDeposit        // 사용할 예치금
     * );
     * // 결과: [option_1 => 3000, option_2 => 2000]
     */
    public function apportionAmountByItems(array $items, int|float $totalAmount): array
    {
        return $this->apportionAmount($items, $totalAmount);
    }

    /**
     * 금액을 아이템별로 안분합니다.
     *
     * @param  array  $items  아이템 배열
     * @param  int|float  $totalAmount  안분할 총 금액
     * @return array 아이템별 안분 금액 [product_option_id => amount]
     */
    protected function apportionAmount(array $items, int|float $totalAmount): array
    {
        if (empty($items) || $totalAmount <= 0) {
            $result = [];
            foreach ($items as $optionId => $item) {
                $result[$optionId] = 0;
            }

            return $result;
        }

        $totalSubtotal = 0;
        foreach ($items as $item) {
            $totalSubtotal += $item['subtotal'] ?? 0;
        }

        if ($totalSubtotal <= 0) {
            // 균등 분배
            $count = count($items);
            $share = $this->money->floor($totalAmount / $count);
            $result = [];
            $allocated = 0;
            $index = 0;

            foreach ($items as $optionId => $item) {
                $isLast = ($index === $count - 1);
                $result[$optionId] = $isLast ? $this->money->of($totalAmount - $allocated) : $share;
                $allocated += $share;
                $index++;
            }

            return $result;
        }

        $result = [];
        $allocated = 0;
        $itemCount = count($items);
        $index = 0;

        foreach ($items as $optionId => $item) {
            $isLast = ($index === $itemCount - 1);

            if ($isLast) {
                $share = $this->money->of($totalAmount - $allocated);
            } else {
                $subtotal = $item['subtotal'] ?? 0;
                $ratio = $subtotal / $totalSubtotal;
                $share = $this->money->round($totalAmount * $ratio);
                $allocated += $share;
            }

            $result[$optionId] = $share;
            $index++;
        }

        return $result;
    }

    /**
     * 단계 1-b: 판매가 할인을 계산해 줄에 붙입니다.
     *
     * 새 계산은 공급자에서 규칙을 모으고, 스냅샷 재계산은 주문 당시 규칙(`saleDiscountContext.snapshot`)만 다시 적용한다
     * — 현재 규칙을 읽지 않는다(INV-10). 판매가 할인이 0 인 줄은 손대지 않아 종전 계산과 같다.
     *
     * @param  array  $itemSubtotals  옵션별 소계 {옵션ID => {unit_price, quantity, subtotal, …}}
     * @param  array  $preparedItems  준비된 아이템
     * @param  CalculationInput  $input  계산 입력
     * @return array 판매가 할인이 붙은 옵션별 소계 (sale_discount·timesale_discount·exhibition_discount·grade_discount·sale_discounts·coupon_blocked·discounted_subtotal)
     */
    protected function applySaleDiscounts(array $itemSubtotals, array $preparedItems, CalculationInput $input): array
    {
        $snapshotMode = (bool) ($input->metadata['snapshot_mode'] ?? false);
        $snapshot = $snapshotMode ? ($input->saleDiscountContext['snapshot'] ?? null) : null;
        if ($snapshotMode && ! is_array($snapshot)) {
            return $itemSubtotals;
        }

        $productByOption = [];
        foreach ($preparedItems as $item) {
            $productByOption[$item['product_option_id']] = $item;
        }

        $lines = [];
        foreach ($itemSubtotals as $optionId => $row) {
            $prepared = $productByOption[$optionId] ?? null;
            if ($prepared === null) {
                continue;
            }
            $lines[$optionId] = [
                // 입력에 상품 ID 가 빠진 호출(옵션 ID 만)도 있다 — 불러온 상품의 ID 를 먼저 쓴다
                'product_id' => (int) ($prepared['product']->id ?? $prepared['product_id']),
                'unit_price' => (float) $row['unit_price'],
                'quantity' => (int) $row['quantity'],
                'selling_price' => (float) ($prepared['product']->selling_price ?? $row['unit_price']),
            ];
        }
        if ($lines === []) {
            return $itemSubtotals;
        }

        $engine = app(SalePriceDiscountEngine::class);
        $result = $engine->apply($lines, $this->buildDiscountContext($input), $snapshot, $this->money);

        foreach ($result['lines'] as $optionId => $line) {
            $itemSubtotals[$optionId]['sale_discount'] = $line['amount'];
            $itemSubtotals[$optionId]['timesale_discount'] = $line['timesale'];
            $itemSubtotals[$optionId]['exhibition_discount'] = $line['exhibition'];
            $itemSubtotals[$optionId]['grade_discount'] = $line['grade'];
            $itemSubtotals[$optionId]['sale_discounts'] = $line['sale_discounts'];
            $itemSubtotals[$optionId]['coupon_blocked'] = (bool) $line['coupon_blocked'];
            if ($line['amount'] > 0) {
                $itemSubtotals[$optionId]['discounted_subtotal'] = $this->money->of($this->money->of($itemSubtotals[$optionId]['subtotal']) - $line['amount']);
            }
        }

        $this->saleDiscountMeta = [
            'rules' => array_values($result['rules']),
            'stack_policy' => $result['stack_policy'],
            'depends_on_payment_method' => $result['depends_on_payment_method'],
        ];

        return $itemSubtotals;
    }

    /**
     * 이 입력을 계산할 때 쓰는 할인 판정 맥락을 반환합니다 — 계산 밖에서 같은 기준으로 판정할 때 쓴다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @return DiscountContext 맥락
     */
    public function discountContextFor(CalculationInput $input): DiscountContext
    {
        $this->reads = $input->reads ?? new CalculationReads;

        return $this->buildDiscountContext($input);
    }

    /**
     * 계산 입력으로 판매가 할인 맥락을 만듭니다.
     *
     * @param  CalculationInput  $input  계산 입력
     * @return DiscountContext 맥락
     */
    protected function buildDiscountContext(CalculationInput $input): DiscountContext
    {
        $userId = $input->userId ?? (isset($input->metadata['user_id']) ? (int) $input->metadata['user_id'] : null);
        $snapshotMode = (bool) ($input->metadata['snapshot_mode'] ?? false);
        // 「상품 화면에 내 등급가 표시」를 끈 목록·상세 가격은 등급 없이 계산한다 (without_grade)
        $grade = $snapshotMode || ! empty($input->saleDiscountContext['without_grade']) ? null : app(MemberGradeService::class)->gradeOf($userId);
        $now = isset($input->saleDiscountContext['now'])
            ? CarbonImmutable::parse((string) $input->saleDiscountContext['now'])->setTimezone(TimezoneHelper::getSiteTimezone())
            : CarbonImmutable::now(TimezoneHelper::getSiteTimezone());

        return new DiscountContext(
            userId: $userId,
            grade: $grade,
            now: $now,
            paymentMethod: $input->paymentMethod,
            shippingCountry: $input->shippingAddress?->countryCode,
            device: $input->device,
            birthdayMonth: $snapshotMode ? null : $this->remember('birthday_month:'.($userId ?? 0), fn (): ?int => $this->birthdayMonthOf($userId)),
            currency: $this->currencyService->getDefaultCurrency(),
            mode: $snapshotMode ? DiscountContext::MODE_SNAPSHOT : (string) ($input->saleDiscountContext['mode'] ?? DiscountContext::MODE_CART),
            guestKey: $input->saleDiscountContext['guest_key'] ?? null,
            reads: $this->reads,
        );
    }

    /**
     * 회원의 생일 달을 읽습니다 (BirthdayFieldResolver 가 가리키는 회원 항목).
     *
     * @param  int|null  $userId  회원 ID
     * @return int|null 1~12 (설정·값이 없거나 비회원이면 null)
     */
    protected function birthdayMonthOf(?int $userId): ?int
    {
        if ($userId === null) {
            return null;
        }
        $definition = app(BirthdayFieldResolver::class)->resolveDefinition();
        if ($definition?->id === null) {
            return null;
        }
        $value = app(FieldValueRepositoryInterface::class)
            ->forOwners(FieldValue::OWNER_USER, [$userId], [(int) $definition->id])
            ->first()?->value_date;

        return $value !== null ? (int) CarbonImmutable::parse((string) $value)->month : null;
    }

    /**
     * 이번 계산의 등급 정책 스냅샷을 정합니다.
     *
     * 스냅샷 재계산은 주문 당시 등급 스냅샷(`saleDiscountContext.grade_snapshot`)만 쓴다. 새 계산은 지금 등급.
     *
     * @param  CalculationInput  $input  계산 입력
     * @return array<string, mixed>|null 등급 스냅샷 (비회원·등급 없음 null)
     */
    protected function resolveGradeSnapshot(CalculationInput $input): ?array
    {
        if ($this->activeRules === null || ! $this->activeRules->hasGradeShippingBenefit()) {
            return null;
        }
        if ($input->metadata['snapshot_mode'] ?? false) {
            $snapshot = $input->saleDiscountContext['grade_snapshot'] ?? null;

            return is_array($snapshot) ? $snapshot : null;
        }
        if (! empty($input->saleDiscountContext['without_grade'])) {
            return null;
        }
        $userId = $input->userId ?? (isset($input->metadata['user_id']) ? (int) $input->metadata['user_id'] : null);
        $service = app(MemberGradeService::class);

        return $service->snapshotOf($service->gradeOf($userId));
    }

    /**
     * 단계 3-b: 등급 배송비 혜택을 할인 줄로 적용합니다.
     *
     * 무료배송 = 기본 배송비 전액, 기준금액 낮추기 = 조건부 무료 정책을 낮춘 기준으로 다시 판정해 무료가 되면 그 정책의
     * 기본 배송비 전액. 추가배송비(도서산간)는 그대로. 해외 배송은 등급의 해외 스위치가 켜졌을 때만.
     *
     * @param  array  $shippingCalculation  배송비 계산 결과
     * @param  CalculationInput  $input  계산 입력
     * @return array grade_shipping_discount 가 붙은 배송비 계산 결과
     */
    protected function applyGradeShippingBenefit(array $shippingCalculation, CalculationInput $input): array
    {
        $shippingCalculation['grade_shipping_discount'] = 0;
        $benefits = (array) ($this->gradeSnapshot['benefits'] ?? []);
        $type = (string) ($benefits['shipping_benefit_type'] ?? 'none');
        if ($type === 'none' || (float) ($shippingCalculation['base_shipping_total'] ?? 0) <= 0) {
            return $shippingCalculation;
        }
        $country = strtoupper((string) ($input->shippingAddress?->countryCode ?? 'KR'));
        if ($country !== 'KR' && empty($benefits['shipping_benefit_overseas'])) {
            return $shippingCalculation;
        }

        // 정책별 기본 배송비·조건부 무료 판정
        $byPolicy = [];
        foreach ((array) ($shippingCalculation['shipping_by_option'] ?? []) as $applied) {
            if (! $applied instanceof AppliedShippingPolicy) {
                continue;
            }
            $pid = (string) $applied->policyId;
            $byPolicy[$pid]['fee'] = ($byPolicy[$pid]['fee'] ?? 0) + $applied->shippingAmount;
            $byPolicy[$pid]['charge_policy'] = $applied->chargePolicy;
        }

        $discount = 0;
        foreach ($byPolicy as $pid => $row) {
            if ($row['fee'] <= 0) {
                continue;
            }
            if ($type === 'free') {
                $discount += $row['fee'];

                continue;
            }
            // 기준금액 낮추기: 조건부 무료 정책만, 그 정책 묶음의 할인 후 금액이 낮춘 기준 이상이면 무료
            $threshold = (float) ($benefits['shipping_benefit_threshold'] ?? 0);
            $group = $shippingCalculation['policy_groups'][$pid] ?? $shippingCalculation['policy_groups'][(int) $pid] ?? null;
            if ($row['charge_policy'] === ChargePolicyEnum::CONDITIONAL_FREE->value && $threshold > 0 && is_array($group)
                && (float) ($group['total_amount'] ?? 0) >= $threshold) {
                $discount += $row['fee'];
            }
        }

        $shippingCalculation['grade_shipping_discount'] = min($this->money->of($discount), $this->money->of($shippingCalculation['base_shipping_total']));

        return $shippingCalculation;
    }

    /**
     * 단계 7-b: 모든 공제 뒤 금액으로 과세를 확정합니다.
     *
     * 줄 과세표준 = 소계 − 판매가 할인 − 상품쿠폰 − 주문쿠폰 몫 − 적립금 몫(0 미만 0). 종류·세율은 2-b 결과를 그대로 쓴다.
     *
     * @param  array  $taxClassification  2-b 분류 {옵션ID => {tax_status, tax_rate, …}}
     * @param  array  $discountedItems  주문쿠폰 안분까지 끝난 아이템
     * @param  array  $pointsUsageResult  적립금 사용 결과
     * @return array 확정된 분류
     */
    protected function finalizeTaxClassification(array $taxClassification, array $discountedItems, array $pointsUsageResult): array
    {
        foreach ($taxClassification as $optionId => $row) {
            $item = $discountedItems[$optionId] ?? [];
            $amount = max(0, $this->money->of($this->money->of($item['discounted_subtotal'] ?? $item['subtotal'] ?? 0)
                - $this->money->of($item['order_discount_share'] ?? 0)
                - $this->money->of($pointsUsageResult['points_by_option'][$optionId] ?? 0)));
            $status = ProductTaxStatus::tryFrom((string) ($row['tax_status'] ?? '')) ?? ProductTaxStatus::TAXABLE;
            $taxClassification[$optionId] = [
                ...$row,
                'taxable_amount' => $status->isInTaxBase() ? $amount : 0,
                'zero_rated_amount' => $status === ProductTaxStatus::ZERO_RATED ? $amount : 0,
                'tax_free_amount' => $status->isInTaxBase() ? 0 : $amount,
                'vat_amount' => $status === ProductTaxStatus::TAXABLE
                    ? VatCalculator::fromTaxableAmount($amount, $row['tax_rate'] ?? null, $this->money)
                    : 0,
                'finalized' => true,
            ];
        }

        return $taxClassification;
    }

    /**
     * 이 줄에 쿠폰을 걸 수 없는지 판정합니다.
     *
     * 「쿠폰 사용 불가」 판매가 할인이 걸린 줄, 또는 쿠폰이 「판매가 할인 받은 상품 제외」(allow_on_sale_discounted=false)인데
     * 판매가 할인을 받은 줄.
     *
     * @param  array  $line  줄 (sale_discount·coupon_blocked)
     * @param  Coupon|null  $coupon  쿠폰
     * @param  array|null  $snapshot  쿠폰 스냅샷 (재계산)
     * @return bool 걸 수 없으면 true
     */
    protected function lineBlockedForCoupon(array $line, ?Coupon $coupon, ?array $snapshot = null): bool
    {
        return $this->couponRules()->blocksLine($line, $coupon, $snapshot);
    }

    /**
     * 쿠폰 정책 값을 읽습니다 — 재계산 스냅샷에 있으면 그 값(주문 당시), 없으면 지금 쿠폰 값.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array|null  $snapshot  쿠폰 스냅샷 (재계산)
     * @param  string  $key  키 (allow_on_sale_discounted·conditions·target_grade_ids)
     * @param  mixed  $default  둘 다 없을 때 값
     * @return mixed 값 (allow_on_sale_discounted 는 bool)
     */
    protected function couponPolicyValue(Coupon $coupon, ?array $snapshot, string $key, mixed $default = null): mixed
    {
        $value = is_array($snapshot) && array_key_exists($key, $snapshot)
            ? $snapshot[$key]
            : ($coupon->getAttribute($key) ?? $default);

        return $key === 'allow_on_sale_discounted' ? (bool) ($value ?? $default) : $value;
    }

    /**
     * 주문쿠폰·적립금을 남은 금액 비율로 나누는가 (v2).
     *
     * @return bool v2 이면 true
     */
    protected function usesRemainingApportion(): bool
    {
        return ($this->activeRules?->apportioner() ?? 'remaining') === 'remaining';
    }

    /**
     * 등급 추가 적립액을 계산합니다.
     *
     * @param  int|float  $earnableAmount  적립 기준액
     * @param  bool  $hasOptionValue  상품별 적립값이 정해진 줄인가
     * @param  array  $rounding  적립 절사 기준
     * @return array{type: string, value: float, amount: int}|null 추가 적립 (없으면 null)
     */
    protected function gradeEarnBonusFor(int|float $earnableAmount, bool $hasOptionValue, array $rounding): ?array
    {
        if ($this->activeRules === null || $this->activeRules->version < 2) {
            return null;
        }
        $benefits = (array) ($this->gradeSnapshot['benefits'] ?? []);
        $type = (string) ($benefits['earn_bonus_type'] ?? 'none');
        $value = (float) ($benefits['earn_bonus_value'] ?? 0);
        if ($type === 'none' || $value <= 0) {
            return null;
        }
        if ($hasOptionValue && ! ($benefits['earn_bonus_on_option_value'] ?? true)) {
            return null;
        }
        $amount = $type === 'fixed'
            ? (int) floor($value)
            : (int) MileageRounding::apply($earnableAmount * $value / 100, $rounding);

        return $amount > 0 ? ['type' => $type, 'value' => $value, 'amount' => $amount] : null;
    }

    /**
     * 자동 적용 쿠폰 할인 합계를 구합니다 (표시용 — 이미 쿠폰 합에 들어 있다).
     *
     * @param  AppliedPromotions  ...$promotions  적용 프로모션
     * @return int|float 합계
     */
    protected function sumAutoCouponDiscount(AppliedPromotions ...$promotions): int|float
    {
        $sum = 0;
        foreach ($promotions as $promotion) {
            foreach ($promotion->coupons as $coupon) {
                if ($coupon->autoApplied) {
                    $sum += $coupon->totalDiscount;
                }
            }
        }

        return $sum;
    }

    /**
     * 스냅샷 데이터에서 가상 ShippingPolicy 모델을 생성합니다.
     *
     * @param  int  $policyId  배송정책 ID
     * @param  array  $snapshotData  AppliedShippingPolicy 직렬화 데이터
     * @return ShippingPolicy 스냅샷 기반 가상 배송정책
     */
    protected function buildSnapshotShippingPolicy(int $policyId, array $snapshotData): ShippingPolicy
    {
        $policyName = $snapshotData['policy_name'] ?? '';

        $policy = new ShippingPolicy;
        $policy->id = $policyId;
        $policy->name = ['ko' => $policyName, 'en' => $policyName];
        $policy->is_active = true;

        return $policy;
    }

    /**
     * 스냅샷의 policy_snapshot 데이터에서 ShippingPolicyCountrySetting 모델을 생성합니다.
     *
     * 클레임 배송비의 '원 배송정책 기준' 모드가 주문 시점 정책을 복원할 때도 쓰므로 public 이다.
     * 이 재구성물에는 `api_endpoint` / `api_config` 가 없다 — 스냅샷 페이로드가 그 둘을 담지
     * 않기 때문이며, 그래서 재계산 경로의 `api` 부과정책은 외부 호출 없이 `base_fee` 로 떨어진다.
     *
     * @param  array  $snapshotData  AppliedShippingPolicy 직렬화 데이터
     * @return ShippingPolicyCountrySetting|null 스냅샷 기반 국가별 설정
     */
    public function buildSnapshotCountrySetting(array $snapshotData): ?ShippingPolicyCountrySetting
    {
        $policySnapshot = $snapshotData['policy_snapshot'] ?? null;

        if (! $policySnapshot || ($policySnapshot['country_setting'] ?? null) === null && empty($policySnapshot['charge_policy'])) {
            return null;
        }

        return new ShippingPolicyCountrySetting([
            'country_code' => $policySnapshot['country_code'] ?? 'KR',
            'shipping_method' => $policySnapshot['shipping_method'] ?? null,
            'currency_code' => $policySnapshot['currency_code'] ?? 'KRW',
            'charge_policy' => $policySnapshot['charge_policy'] ?? 'fixed',
            'base_fee' => $policySnapshot['base_fee'] ?? 0,
            'free_threshold' => $policySnapshot['free_threshold'] ?? null,
            'ranges' => $policySnapshot['ranges'] ?? [],
            'extra_fee_enabled' => $policySnapshot['extra_fee_enabled'] ?? false,
            'extra_fee_multiply' => $policySnapshot['extra_fee_multiply'] ?? false,
            'extra_fee_settings' => $policySnapshot['extra_fee_settings'] ?? [],
            'is_active' => true,
        ]);
    }

    /**
     * 자동 적용 쿠폰을 고객 쿠폰과 합칩니다.
     *
     * 같은 자리에서 고객 쿠폰과 겹치면 둘 다 중복 가능일 때만 함께 쓰고, 아니면 추정 할인액이 큰 쪽을 미리 고른다 — 자동이
     * 크면 고객 쿠폰 선택을 풀고 `replaced_coupon_issue_ids` 로 알린다. 다른 자리의 고객 쿠폰과 중복 불가로 부딪히면 고객
     * 선택을 지키고 자동 쿠폰을 뺀다.
     *
     * @param  array<int, CouponIssue>  $coupons  주문·배송비·주문 단위 상품 쿠폰
     * @param  array<int, CouponIssue>  $itemCouponIssues  상품별 쿠폰
     * @param  array<int, array<string, mixed>>  $preparedItems  준비된 줄
     * @param  CalculationInput  $input  입력 (itemCoupons 를 고칠 수 있다)
     * @param  array<int|string, array<string, mixed>>  $itemSubtotals  판매가 할인 뒤 줄별 소계 (후보의 쿠폰 자체 제한 판정, 비면 생략)
     * @return array{0: array<int, CouponIssue>, 1: array<int, CouponIssue>} [쿠폰, 상품별 쿠폰]
     */
    protected function injectAutoCoupons(array $coupons, array $itemCouponIssues, array $preparedItems, CalculationInput $input, array $itemSubtotals = []): array
    {
        $subtotal = 0.0;
        $quantity = 0;
        foreach ($preparedItems as $item) {
            $subtotal += ((float) $item['unit_price'] + (float) ($item['additional_options_total'] ?? 0)) * (int) $item['quantity'];
            $quantity += (int) $item['quantity'];
        }
        // 배송비 자리는 배송비 계산 전이라 추정 기준을 넉넉히 둔다(정률 무료배송 쿠폰끼리 비교용)
        $bases = [
            CouponTargetType::PRODUCT_AMOUNT->value => $subtotal,
            CouponTargetType::ORDER_AMOUNT->value => $subtotal,
            CouponTargetType::SHIPPING_FEE->value => 100000.0,
        ];

        $resolver = app(AutoCouponResolver::class);
        // 후보마다 쿠폰 자체 제한(적용 범위·최소 주문금액·쿠폰 사용 불가 줄)과 공통 조건을 실제 적용과 같은 줄로 판정한다 (4-G ①)
        $applicable = $itemSubtotals !== []
            ? fn (Coupon $coupon): ?float => $this->autoCouponBase($coupon, $itemSubtotals, $preparedItems)
            : null;
        // 상품금액 정액 쿠폰은 1개당 금액이라 추정에 걸리는 줄의 수량을 곱한다
        $quantityOf = fn (Coupon $coupon): int => $this->autoCouponQuantity($coupon, $itemSubtotals, $preparedItems);
        $selection = $input->autoCoupons !== []
            ? $input->autoCoupons
            : $resolver->resolve($this->buildDiscountContext($input), $bases, $quantity, $input->autoCouponOptOuts, $applicable, $quantityOf);
        // 결제수단 조건이 걸린 자동 적용 쿠폰 후보도 결제수단 재계산 대상이다 (4-H-4)
        if ($input->autoCoupons === [] && $resolver->dependsOnPaymentMethod()) {
            $this->autoCouponDependsOnPaymentMethod = true;
        }
        if ($selection === []) {
            return [$coupons, $itemCouponIssues];
        }

        $replaced = [];
        $autoAll = [];
        foreach ($selection as $slot => $autoIssues) {
            $autoIssues = array_values(array_filter($autoIssues, fn ($i) => $i instanceof CouponIssue));
            if ($autoIssues === []) {
                continue;
            }
            $customer = array_values(array_filter($coupons, fn (CouponIssue $c) => $c->coupon->target_type->value === $slot));
            if ($slot === CouponTargetType::PRODUCT_AMOUNT->value) {
                $customer = array_merge($customer, $itemCouponIssues);
            }

            if ($customer !== []) {
                $everyCombinable = collect(array_merge($customer, $autoIssues))->every(fn (CouponIssue $c) => (bool) $c->coupon->is_combinable);
                if (! $everyCombinable) {
                    $base = (float) ($bases[$slot] ?? 0);
                    $autoEstimate = array_sum(array_map(fn (CouponIssue $c) => $resolver->estimate($c->coupon, $base, $quantityOf($c->coupon)), $autoIssues));
                    $customerEstimate = array_sum(array_map(fn (CouponIssue $c) => $resolver->estimate($c->coupon, $base, $this->customerCouponQuantity($c, $input, $preparedItems, $quantityOf)), $customer));
                    if ($autoEstimate <= $customerEstimate) {
                        continue;
                    }
                    // 자동이 유리 — 그 자리의 고객 쿠폰 선택을 푼다
                    $customerIds = array_map(fn (CouponIssue $c) => (int) $c->id, $customer);
                    $replaced = array_merge($replaced, $customerIds);
                    $coupons = array_values(array_filter($coupons, fn (CouponIssue $c) => ! in_array((int) $c->id, $customerIds, true)));
                    if ($slot === CouponTargetType::PRODUCT_AMOUNT->value) {
                        $itemCouponIssues = [];
                        $input->itemCoupons = [];
                    }
                }
            }
            $autoAll = array_merge($autoAll, $autoIssues);
        }

        // 다른 자리의 고객 쿠폰과 중복 불가로 부딪히는 자동 쿠폰은 뺀다 (고객 선택 우선)
        if ($autoAll !== [] && ($coupons !== [] || $itemCouponIssues !== [])) {
            $union = array_merge($coupons, $itemCouponIssues, $autoAll);
            $violating = array_map(fn (CouponIssue $c) => (int) $c->id, $this->findNonCombinableViolations($union));
            if ($violating !== []) {
                $autoAll = array_values(array_filter($autoAll, fn (CouponIssue $c) => ! in_array((int) $c->id, $violating, true) && (bool) $c->coupon->is_combinable));
                // 중복 가능한 자동 쿠폰이라도 고객의 중복 불가 쿠폰과는 함께 쓸 수 없다
                $customerExclusive = collect(array_merge($coupons, $itemCouponIssues))->contains(fn (CouponIssue $c) => ! $c->coupon->is_combinable);
                if ($customerExclusive) {
                    $autoAll = [];
                }
            }
        }

        $this->autoCouponMeta = [
            'coupon_ids' => array_map(fn (CouponIssue $c) => (int) $c->coupon->id, $autoAll),
            'replaced_coupon_issue_ids' => array_values(array_unique($replaced)),
        ];

        return [array_merge($coupons, $autoAll), $itemCouponIssues];
    }

    /**
     * 쿠폰 대상 등급·공통 조건이 지금 주문에 맞는지.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array<int, array<string, mixed>>  $itemSubtotals  줄별 소계
     * @return bool 맞음 여부
     */
    protected function couponAudienceMatches(Coupon $coupon, array $itemSubtotals): bool
    {
        $context = $this->currentDiscountContext;
        if ($context === null) {
            return true;
        }

        if (! $this->couponRules()->contextMatches($coupon, $context)) {
            return false;
        }
        if ($coupon->conditions === null || $coupon->conditions === []) {
            return true;
        }

        // 최소 금액·수량은 조건의 대상 줄 합계 (4-D-2) — 대상 줄이 하나도 없으면 이 쿠폰은 이 주문에 맞지 않는다
        $amount = 0.0;
        $quantity = 0;
        $matched = false;
        foreach ($itemSubtotals as $optionId => $line) {
            if (! $this->couponLineMatches($coupon, $line, $optionId)) {
                continue;
            }
            $matched = true;
            $amount += (float) ($line['subtotal'] ?? 0);
            $quantity += (int) ($line['quantity'] ?? 0);
        }

        return $matched && $this->couponRules()->amountMatches($coupon, $amount, $quantity, $this->reads);
    }

    /**
     * 쿠폰 공통 조건의 상품 조건(대상·제외·이미 할인 중 제외)에 이 줄이 맞는지.
     *
     * 새 계산(v2)에서만 본다 — 스냅샷 재계산은 주문 당시 적용 줄(applied_items)을 쓰고, v1 은 그때 규칙. 「이미 할인 중」은
     * 정가보다 싼 판매가이거나 판매가 할인을 받은 줄.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array<string, mixed>  $line  줄 소계 (sale_discount 포함)
     * @param  int|string  $optionId  상품옵션 ID
     * @param  array<int, array<string, mixed>>  $preparedItems  준비된 줄 (상품 ID 조회, 비면 줄의 product_id)
     * @return bool 맞으면 true
     */
    protected function couponLineMatches(Coupon $coupon, array $line, int|string $optionId, array $preparedItems = []): bool
    {
        $conditions = $coupon->conditions;
        if ($this->currentDiscountContext === null || ! is_array($conditions) || $conditions === []
            || ! $this->activeRules?->hasSaleDiscountStep()) {
            return true;
        }

        $productId = (int) ($line['product_id'] ?? $this->optionProductMap[$optionId] ?? 0);
        if ($productId <= 0) {
            foreach ($preparedItems as $item) {
                if ((string) ($item['product_option_id'] ?? '') === (string) $optionId) {
                    $productId = (int) ($item['product_id'] ?? 0);
                    break;
                }
            }
        }
        if ($productId <= 0) {
            return true;
        }

        return $this->couponRules()->lineMatches($coupon, $line, $productId, $this->reads);
    }

    /**
     * 재계산에서 쿠폰의 주문 당시 적용 줄을 돌려줍니다 — 공통 조건의 상품 조건이 있는 쿠폰만.
     *
     * @param  bool  $snapshotMode  스냅샷 재계산 여부
     * @param  array|null  $snapshot  쿠폰 스냅샷
     * @return array<int, int>|null 상품옵션 ID (제한 없음 null)
     */
    protected function couponFrozenTargetLines(bool $snapshotMode, ?array $snapshot): ?array
    {
        if (! $snapshotMode || ! is_array($snapshot) || ! is_array($snapshot['applied_items'] ?? null)) {
            return null;
        }
        $conditions = is_array($snapshot['conditions'] ?? null) ? $snapshot['conditions'] : [];
        $hasProductCondition = ! empty($conditions['exclude_already_discounted'])
            || array_filter((array) ($conditions['targets'] ?? []), fn ($ids) => ! empty($ids)) !== []
            || array_filter((array) ($conditions['excludes'] ?? []), fn ($ids) => ! empty($ids)) !== [];
        if (! $hasProductCondition) {
            return null;
        }

        return array_values(array_map(fn ($row) => (int) ($row['product_option_id'] ?? 0), $snapshot['applied_items']));
    }

    /**
     * 쿠폰 공통 조건의 한도(주문 1건 최대·회원 월 최대)를 정합니다.
     *
     * 새 계산은 원장의 이번 달 사용액을 뺀 잔여로 월 한도를 자르고 그 잔여를 남긴다(couponMonthCaps → 쿠폰 스냅샷
     * `member_month_cap`). 재계산은 원장을 다시 읽지 않고 동결된 잔여로 자른다 — 주문 1건 한도와 같은 방식(S12).
     * v1 계산은 보지 않는다.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array|null  $snapshot  쿠폰 스냅샷 (재계산)
     * @param  bool  $snapshotMode  스냅샷 재계산 여부
     * @return int|float|null 이 쿠폰의 이번 주문 할인 상한 (없으면 null)
     */
    protected function couponConditionCap(Coupon $coupon, ?array $snapshot, bool $snapshotMode): int|float|null
    {
        if (! $this->activeRules?->hasSaleDiscountStep()) {
            return null;
        }
        $conditions = $this->couponPolicyValue($coupon, $snapshot, 'conditions');
        $conditions = is_array($conditions) ? $conditions : [];
        $caps = [];
        if ((float) ($conditions['max_discount_per_order'] ?? 0) > 0) {
            $caps[] = $this->money->floor((float) $conditions['max_discount_per_order']);
        }

        if ($snapshotMode) {
            if (is_array($snapshot) && isset($snapshot['member_month_cap']) && is_numeric($snapshot['member_month_cap'])) {
                $caps[] = $this->money->of($snapshot['member_month_cap']);
            }
        } elseif ((float) ($conditions['max_discount_per_member_month'] ?? 0) > 0 && $this->currentDiscountContext?->userId !== null) {
            if (! array_key_exists((int) $coupon->id, $this->couponMonthCaps)) {
                $this->couponMonthCaps[(int) $coupon->id] = $this->couponRules()->monthCapLeft($coupon, $this->currentDiscountContext, $this->money);
            }
            $caps[] = $this->couponMonthCaps[(int) $coupon->id];
        }

        return $caps === [] ? null : min($caps);
    }

    /**
     * 쿠폰 적용 기록에 남길 회원 월 한도 잔여 (재계산 동결용).
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array|null  $snapshot  쿠폰 스냅샷 (재계산이면 그 값을 이어 쓴다)
     * @return int|float|null 잔여 (월 한도가 없으면 null)
     */
    protected function couponMonthCapFor(Coupon $coupon, ?array $snapshot): int|float|null
    {
        if (is_array($snapshot) && isset($snapshot['member_month_cap']) && is_numeric($snapshot['member_month_cap'])) {
            return $this->money->of($snapshot['member_month_cap']);
        }

        return $this->couponMonthCaps[(int) $coupon->id] ?? null;
    }

    /**
     * 쿠폰이 걸리는 줄의 수량 합 — 상품금액 정액 쿠폰 추정용. 그 밖의 쿠폰은 1.
     *
     * 기준액(autoCouponBase)과 같은 줄을 센다 — 적용 범위 안이고, 줄별 소계가 있으면 쿠폰 사용 불가·공통 조건을 통과한 줄.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array<int|string, array<string, mixed>>  $itemSubtotals  판매가 할인 뒤 줄별 소계 (비면 적용 범위만 본다)
     * @param  array<int, array<string, mixed>>  $preparedItems  준비된 줄
     * @return int 수량 (최소 1)
     */
    protected function autoCouponQuantity(Coupon $coupon, array $itemSubtotals, array $preparedItems): int
    {
        if ($coupon->target_type !== CouponTargetType::PRODUCT_AMOUNT) {
            return 1;
        }
        $quantity = 0;
        foreach ($this->filterItemsByScope($preparedItems, $coupon) as $item) {
            $optionId = $item['product_option_id'];
            if ($itemSubtotals !== []) {
                $line = $itemSubtotals[$optionId] ?? [];
                if ($this->lineBlockedForCoupon($line, $coupon) || ! $this->couponLineMatches($coupon, $line, $optionId, $preparedItems)) {
                    continue;
                }
            }
            $quantity += (int) $item['quantity'];
        }

        return max(1, $quantity);
    }

    /**
     * 고객 쿠폰의 추정용 수량 — 상품별 쿠폰은 그 쿠폰을 지정한 옵션의 줄 수량 합, 그 밖은 적용 범위의 수량 합.
     *
     * @param  CouponIssue  $issue  고객 쿠폰 발급
     * @param  CalculationInput  $input  입력 (itemCoupons: 상품옵션 ID => 발급 ID 목록)
     * @param  array<int, array<string, mixed>>  $preparedItems  준비된 줄
     * @param  callable  $quantityOf  적용 범위 수량 `fn (Coupon): int`
     * @return int 수량
     */
    protected function customerCouponQuantity(CouponIssue $issue, CalculationInput $input, array $preparedItems, callable $quantityOf): int
    {
        if ($issue->coupon->target_type !== CouponTargetType::PRODUCT_AMOUNT) {
            return 1;
        }
        foreach ($input->itemCoupons as $optionId => $issueIds) {
            if (in_array((int) $issue->id, array_map('intval', (array) $issueIds), true)) {
                $quantity = 0;
                foreach ($preparedItems as $item) {
                    if ((string) $item['product_option_id'] === (string) $optionId) {
                        $quantity += (int) $item['quantity'];
                    }
                }
                if ($quantity > 0) {
                    return $quantity;
                }
            }
        }

        return (int) $quantityOf($issue->coupon);
    }

    /**
     * 자동 적용 쿠폰 후보의 기준액을 정합니다 — 실제 적용 단계와 같은 줄·같은 최소 주문금액 판정.
     *
     * @param  Coupon  $coupon  쿠폰
     * @param  array<int|string, array<string, mixed>>  $itemSubtotals  판매가 할인 뒤 줄별 소계
     * @param  array<int, array<string, mixed>>  $preparedItems  준비된 줄
     * @return float|null 기준액 (이 주문에 걸 수 없으면 null)
     */
    protected function autoCouponBase(Coupon $coupon, array $itemSubtotals, array $preparedItems): ?float
    {
        if (! $this->couponAudienceMatches($coupon, $itemSubtotals)) {
            return null;
        }
        $minAmount = $this->money->of($coupon->min_order_amount);
        $discountedTotal = 0;
        foreach ($itemSubtotals as $line) {
            $discountedTotal = $this->settle($discountedTotal + $this->money->of($line['discounted_subtotal'] ?? $line['subtotal'] ?? 0));
        }

        $type = $coupon->target_type->value;
        if ($type === CouponTargetType::PRODUCT_AMOUNT->value) {
            // 주문 단위 상품 쿠폰의 최소 주문금액은 전체 소계 기준 (validateCoupon 과 같다)
            if ($minAmount > 0 && $this->money->sum(array_column($itemSubtotals, 'subtotal')) < $minAmount) {
                return null;
            }
            $base = 0;
            $found = false;
            // 줄별 소계는 옵션 합계라 옵션마다 한 번만 더한다
            foreach ($this->couponLinesOncePerOption($this->filterItemsByScope($preparedItems, $coupon), []) as $item) {
                $optionId = $item['product_option_id'];
                $line = $itemSubtotals[$optionId] ?? [];
                if ($this->lineBlockedForCoupon($line, $coupon) || ! $this->couponLineMatches($coupon, $line, $optionId, $preparedItems)) {
                    continue;
                }
                $found = true;
                $base += $this->money->of($line['subtotal'] ?? 0) - $this->money->of($line['sale_discount'] ?? 0);
            }

            return $found ? (float) $base : null;
        }

        if ($minAmount > 0 && $discountedTotal < $minAmount) {
            return null;
        }
        if ($type === CouponTargetType::ORDER_AMOUNT->value) {
            $base = 0;
            foreach ($itemSubtotals as $optionId => $line) {
                if (empty($line['coupon_blocked']) && $this->couponLineMatches($coupon, $line, $optionId, $preparedItems)) {
                    $base += $this->money->of($line['discounted_subtotal'] ?? $line['subtotal'] ?? 0);
                }
            }

            return $base > 0 ? (float) $base : null;
        }

        // 배송비 자리는 배송비 계산 전이라 추정 기준을 넉넉히 둔다 (자리 기본값)
        return 100000.0;
    }

    /**
     * 자동 적용 쿠폰의 검증 오류를 걷어냅니다 — 적용 단계에서 빠진 자동 쿠폰은 후보에서 빠진 것으로 본다.
     *
     * 고객이 고른 쿠폰의 오류는 쿠폰이 같아도 남긴다. 자동 쿠폰의 임시 발급은 ID 가 음수라 발급 ID 로 가린다. 발급 ID 를
     * 적지 않은 오류(확장이 만든 것)만 쿠폰 ID 로 본다.
     *
     * @param  array<int, ValidationError>  $errors  검증 오류
     * @return array<int, ValidationError> 남은 오류
     */
    protected function dropAutoCouponErrors(array $errors): array
    {
        $autoIds = array_map('intval', (array) ($this->autoCouponMeta['coupon_ids'] ?? []));
        if ($autoIds === [] || $errors === []) {
            return $errors;
        }

        $dropped = [];
        $kept = [];
        foreach ($errors as $error) {
            if ($error instanceof ValidationError && $error->isCouponError()
                && ($error->couponIssueId === null || $error->couponIssueId < 0)
                && in_array((int) $error->couponId, $autoIds, true)) {
                $dropped[] = (int) $error->couponId;

                continue;
            }
            $kept[] = $error;
        }
        if ($dropped !== []) {
            $this->autoCouponMeta['coupon_ids'] = array_values(array_diff($autoIds, $dropped));
        }

        return $kept;
    }
}
