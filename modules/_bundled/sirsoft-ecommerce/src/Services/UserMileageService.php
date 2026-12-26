<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\ActivityLog\Traits\ResolvesActivityLogType;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\UserStatus;
use App\Extension\HookManager;
use App\Helpers\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Mileage\Data\MileageBalanceChange;
use Modules\Sirsoft\Ecommerce\DTO\MileageAdminDeductDto;
use Modules\Sirsoft\Ecommerce\DTO\MileageAdminEarnDto;
use Modules\Sirsoft\Ecommerce\Enums\MileageTransactionTypeEnum;
use Modules\Sirsoft\Ecommerce\Enums\RefundSourceTypeEnum;
use Modules\Sirsoft\Ecommerce\Exceptions\MileageValidationException;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Models\MileageTransaction;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ClaimPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageBalanceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\MileageTransactionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\OrderOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Support\EarnFamilyCalculator;
use Modules\Sirsoft\Ecommerce\Support\MileageRounding;
use Modules\Sirsoft\Ecommerce\Traits\ReappliesPermissionScope;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 사용자 마일리지 서비스 (원장 SSoT + 표시 캐시)
 *
 * 잔액 변경 경로는 모두 동일 트랜잭션 내 마지막 단계에서 캐시(MileageBalanceRepository)를 재계산합니다.
 * 금전 검증(차감/검증)은 캐시가 아닌 원장 FOR UPDATE 재검증을 사용합니다.
 */
class UserMileageService
{
    use ReappliesPermissionScope;
    use ResolvesActivityLogType;

    /**
     * @param  MileageTransactionRepositoryInterface  $ledger  원장 Repository
     * @param  MileageBalanceRepositoryInterface  $cache  잔액 캐시 Repository
     * @param  EcommerceSettingsService  $settings  환경설정 서비스
     * @param  ClaimPaymentRepositoryInterface  $claimPaymentRepository  클레임 추가결제 Repository (차감·환급 멱등 잠금 축)
     * @param  UserRepositoryInterface  $userRepository  회원 Repository (탈퇴 회원 판정 — Q18)
     * @param  OrderOptionRepositoryInterface  $orderOptionRepository  주문옵션 Repository (주문 목록 합계 적립 계산)
     * @param  PersonalPaymentRepositoryInterface  $personalPaymentRepository  개인결제 Repository (적립·사용 멱등 잠금 축)
     */
    public function __construct(
        private MileageTransactionRepositoryInterface $ledger,
        private MileageBalanceRepositoryInterface $cache,
        private EcommerceSettingsService $settings,
        private ClaimPaymentRepositoryInterface $claimPaymentRepository,
        private UserRepositoryInterface $userRepository,
        private OrderOptionRepositoryInterface $orderOptionRepository,
        private PersonalPaymentRepositoryInterface $personalPaymentRepository,
    ) {}

    /**
     * 관리자 내역 목록을 조회합니다 (필터/페이지네이션).
     *
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이터
     */
    public function paginateAdminHistory(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->ledger->paginateWithFilters($filters, $perPage);
    }

    /**
     * 회원 uuid 를 정수 user_id 로 해석합니다 (관리자 수동 액션용).
     *
     * 코어 UserResource 가 정수 id 를 노출하지 않으므로 관리자 화면은 회원을 uuid 로 전달합니다.
     *
     * @param  string  $uuid  회원 uuid
     * @return int|null 정수 user_id (미존재 시 null)
     */
    public function resolveUserIdByUuid(string $uuid): ?int
    {
        return $this->ledger->resolveUserIdByUuid($uuid);
    }

    /**
     * 통화 필터 옵션 목록을 반환합니다 (설정 currency_rules 기준).
     *
     * 관리자 내역 통화 필터의 선택지 = 설정에 등록된 통화. 미설정 시 기본통화 단독.
     *
     * @return array<int, string> 통화 코드 배열
     */
    public function getFilterCurrencies(): array
    {
        $rules = (array) $this->settings->getSetting('mileage.currency_rules', []);

        $currencies = [];
        foreach ($rules as $rule) {
            $code = $rule['currency_code'] ?? null;
            if (is_string($code) && $code !== '') {
                $currencies[$code] = true;
            }
        }

        $codes = array_keys($currencies);

        return $codes !== [] ? $codes : [$this->defaultCurrency()];
    }

    /**
     * 마이페이지 회원 내역을 조회합니다.
     *
     * @param  int  $userId  회원 ID
     * @param  array  $filters  필터 조건
     * @param  int  $perPage  페이지당 개수
     * @return LengthAwarePaginator 페이지네이터
     */
    public function paginateUserHistory(int $userId, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->ledger->paginateForUser($userId, $filters, $perPage);
    }

    /**
     * 거래 ID 로 연결 거래를 조회합니다 (행 확장용).
     *
     * @param  int  $id  거래 ID
     * @return Collection|null 연결 거래 (거래 없으면 null)
     */
    public function getLinkedTransactions(int $id): ?Collection
    {
        $transaction = $this->ledger->findById($id);
        if ($transaction === null) {
            return null;
        }

        // 라우트가 `{id}` 라 미들웨어 스코프 검사가 돌지 않는다 — 기준 거래가 `mileage.read` 범위 안이어야 한다
        $this->assertWithinScope($transaction, 'sirsoft-ecommerce.mileage.read');

        return $this->ledger->getLinkedTransactions($transaction);
    }

    /**
     * 사용자 마일리지 잔액 조회 (화면/주입용 — 캐시 O(1) 조회)
     *
     * @param  int  $userId  사용자 ID
     * @return array 마일리지 정보 (enabled/available/pending/expiring_soon/expiring_date/expiring_date_formatted/total_earned/total_used/by_currency)
     */
    public function getBalance(int $userId): array
    {
        HookManager::doAction('sirsoft-ecommerce.user_mileage.before_balance', $userId);

        $cached = $this->cache->getCachedBalance($userId);

        $balance = [
            'enabled' => (bool) $this->settings->getSetting('mileage.enabled', false),
            'available' => $cached['available'] ?? 0,
            'pending' => $cached['pending'] ?? 0,
            'expiring_soon' => $cached['expiring_soon'] ?? 0,
            'expiring_date' => $cached['expiring_date'] ?? null,
            'expiring_date_formatted' => $cached['expiring_date_formatted'] ?? null,
            'total_earned' => $cached['total_earned'] ?? 0,
            'total_used' => $cached['total_used'] ?? 0,
            'by_currency' => $cached['by_currency'] ?? [],
        ];

        $balance = HookManager::applyFilters('sirsoft-ecommerce.user_mileage.filter_balance', $balance, $userId);

        HookManager::doAction('sirsoft-ecommerce.user_mileage.after_balance', $balance, $userId);

        return $balance;
    }

    /**
     * 마일리지 사용 가능 여부 확인 (잔액 기준)
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $amount  사용할 마일리지 금액
     * @param  string|null  $currency  통화 코드 (null 시 기본통화)
     * @return bool 사용 가능 여부
     */
    public function canUse(int $userId, int $amount, ?string $currency = null): bool
    {
        $currency = $currency ?? $this->defaultCurrency();

        return $this->ledger->getBalanceByCurrency($userId, $currency) >= $amount;
    }

    /**
     * 원장 기준 사용 가능 마일리지 잔액 (정수, floor)
     *
     * getBalance()는 표시 캐시 기준이라 캐시 지연 시 어긋날 수 있으므로,
     * 사용 검증/안내 문구는 원장(getBalanceByCurrency) 기준으로 통일합니다.
     *
     * @param  int  $userId  사용자 ID
     * @param  string|null  $currency  통화 코드 (null 시 기본통화)
     * @return int 원장 기준 가용 잔액
     */
    public function availableBalance(int $userId, ?string $currency = null): int
    {
        $currency = $currency ?? $this->defaultCurrency();

        return (int) floor($this->ledger->getBalanceByCurrency($userId, $currency));
    }

    /**
     * 사용 가능한 최대 마일리지 조회 (잔액 + 통화 규칙 캡)
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $orderAmount  주문 금액 (사용 한도 계산용)
     * @param  string|null  $currency  통화 코드 (null 시 기본통화)
     * @param  int|null  $productTotal  상품 합계 (판매가 × 수량 합, 쿠폰·배송비 반영 전 — 「사용 가능 최소 상품 합계」 판정용. null 이면 판정하지 않음)
     * @return int 사용 가능한 최대 마일리지
     */
    public function getMaxUsable(int $userId, int $orderAmount, ?string $currency = null, ?int $productTotal = null): int
    {
        // 기능이 꺼졌거나 기본 통화 사용 규칙이 없으면 마일리지 사용 불가 (M2)
        if (! $this->isMileageEnabled() || ! $this->isMileageUsable()) {
            return 0;
        }

        // 상품 합계가 기준에 못 미치면 사용 자체가 불가 — 안내값도 0 (검증과 같은 기준)
        if ($this->isBelowMinProductTotal($productTotal)) {
            return 0;
        }

        $currency = $currency ?? $this->defaultCurrency();
        $rule = $this->currencyRule($currency);

        $balance = (int) floor($this->ledger->getBalanceByCurrency($userId, $currency));

        // 최대 사용 한도 (percent / fixed)
        $maxByLimit = $this->resolveMaxUseLimit($rule, $orderAmount);

        // 결제금액 캡 (사용액은 결제금액을 넘을 수 없음)
        $cap = min($balance, $maxByLimit, $orderAmount);

        // 사용 단위 내림 보정
        $unit = (int) ($rule['use_unit'] ?? 1);
        if ($unit > 1) {
            $cap = intdiv($cap, $unit) * $unit;
        }

        // 최소 사용 금액 미만이면 애초에 사용이 불가하므로 안내값도 0 이어야 한다.
        // (안내값이 하한을 모르면 "화면이 허용한 값인데 결제에서 거부" 가 된다)
        $minUse = (int) ($rule['min_use_amount'] ?? 0);
        if ($cap < $minUse) {
            return 0;
        }

        return max(0, $cap);
    }

    /**
     * 마일리지 사용 정책(하한/단위/상한)을 반환합니다 (주문서 안내용).
     *
     * 검증(validateUsage)이 실제로 적용하는 값과 동일한 출처(통화 규칙)를 사용해,
     * 화면 안내와 서버 판정이 어긋나지 않도록 합니다.
     *
     * @param  int  $paymentAmount  결제 금액 (정률 상한 계산 기준, 마일리지 차감 전)
     * @param  string|null  $currency  통화 코드 (null 시 기본통화)
     * @return array{min_use_amount: int, use_unit: int, max_use_amount: int, min_product_total_for_use: int, min_product_total_for_use_formatted: string} 사용 정책
     */
    public function getUsagePolicy(int $paymentAmount, ?string $currency = null): array
    {
        if (! $this->isMileageUsable()) {
            return ['min_use_amount' => 0, 'use_unit' => 1, 'max_use_amount' => 0, 'min_product_total_for_use' => 0, 'min_product_total_for_use_formatted' => ''];
        }

        $currency ??= $this->defaultCurrency();
        $rule = $this->currencyRule($currency);
        $minProductTotal = $this->minProductTotalForUse();

        return [
            'min_use_amount' => (int) ($rule['min_use_amount'] ?? 0),
            'use_unit' => max(1, (int) ($rule['use_unit'] ?? 1)),
            'max_use_amount' => $this->resolveAllowedUseAmount($rule, $paymentAmount),
            // 상품 합계가 이 금액 미만이면 사용 불가 (꺼져 있으면 0)
            'min_product_total_for_use' => $minProductTotal,
            // 화면 안내용 — 거절 사유(below_min_product_total)와 같은 금액 표기
            'min_product_total_for_use_formatted' => $minProductTotal > 0 ? ecommerce_format_price($minProductTotal, $currency) : '',
        ];
    }

    /**
     * 「사용 가능 최소 상품 합계」 기준을 반환합니다.
     *
     * @return int 기준 상품 합계 (꺼져 있으면 0)
     */
    private function minProductTotalForUse(): int
    {
        if (! (bool) $this->settings->getSetting('mileage.min_product_total_for_use_enabled', false)) {
            return 0;
        }

        return max(0, (int) $this->settings->getSetting('mileage.min_product_total_for_use', 0));
    }

    /**
     * 상품 합계가 「사용 가능 최소 상품 합계」에 못 미치는지 판정합니다.
     *
     * @param  int|null  $productTotal  상품 합계 (null 이면 판정하지 않음)
     * @return bool 기준 미만이면 true
     */
    private function isBelowMinProductTotal(?int $productTotal): bool
    {
        $min = $this->minProductTotalForUse();

        return $min > 0 && $productTotal !== null && $productTotal < $min;
    }

    /**
     * 이 결제수단으로 낸 주문이 적립에서 빠지는지 반환합니다.
     *
     * 결제수단은 코어 수단으로 바꾸지 않은 id 그대로 견준다 — 운영자가 간편결제 하나만 골라 뺄 수 있어야 한다.
     *
     * @param  string|null  $paymentMethod  구매자가 고른 결제수단 id
     * @param  array<int, string>  $excludedMethods  적립하지 않을 결제수단 id 목록
     * @return bool 적립하지 않으면 true (결제수단을 모르면 false)
     */
    public static function isEarnExcludedMethod(?string $paymentMethod, array $excludedMethods): bool
    {
        return $paymentMethod !== null && in_array($paymentMethod, $excludedMethods, true);
    }

    /**
     * 주문 시점 마일리지 사용 정책 스냅샷을 생성합니다.
     *
     * 통화/프로모션/배송정책과 동일하게, 주문을 지배한 정책을 주문 행에 고정합니다.
     * 관리자가 이후 한도를 바꿔도 그 주문이 어떤 정책 아래 성립했는지 재현 가능해야
     * 합니다(정산·감사·분쟁 대응). 사용액 자체는 원장(MileageTransaction)이 SSoT 이며,
     * 이 스냅샷은 판정 근거를 보존하는 용도입니다.
     *
     * @param  int  $paymentAmount  판정 기준 결제금액 (마일리지 차감 전)
     * @param  int  $usedPoints  실제 사용된 마일리지
     * @param  string|null  $currency  정산 통화 (null 시 기본통화)
     * @param  string|null  $paymentMethod  구매자가 고른 결제수단 id (적립 제외 판정 근거)
     * @return array 사용 정책 스냅샷
     */
    public function buildUsagePolicySnapshot(int $paymentAmount, int $usedPoints, ?string $currency = null, ?string $paymentMethod = null): array
    {
        $currency = $currency ?? $this->defaultCurrency();
        $usable = $this->isMileageUsable();
        $rule = $usable ? $this->currencyRule($currency) : [];

        // 적립 절사 기준은 사용 가능 여부와 무관하게 기록한다 — 마일리지 "사용" 이 막혀 있어도
        // 적립은 별개로 일어나므로, 사용 불가 주문의 재계산에도 절사 기준이 필요하다.
        $earnRounding = MileageRounding::normalize($this->currencyRule($currency));

        return [
            'usable' => $usable,
            'currency' => $currency,
            'rule' => [
                'point_value' => (float) ($rule['point_value'] ?? 1),
                'min_use_amount' => (int) ($rule['min_use_amount'] ?? 0),
                'use_unit' => max(1, (int) ($rule['use_unit'] ?? 1)),
                'max_use_type' => (string) ($rule['max_use_type'] ?? 'percent'),
                'max_use_percent' => (float) ($rule['max_use_percent'] ?? 100),
                'max_use_value' => (int) ($rule['max_use_value'] ?? 0),
                // 주문 시점의 「사용 가능 최소 상품 합계」 (꺼져 있으면 0)
                'min_product_total_for_use' => $this->minProductTotalForUse(),
                MileageRounding::UNIT_KEY => $earnRounding['unit'],
                MileageRounding::METHOD_KEY => $earnRounding['method'],
            ],
            // 적립 정책 — 재계산(부분취소 등)은 설정을 다시 읽지 않고 이 값을 따른다
            'earn_policy' => [
                'no_earn_when_points_used' => (bool) $this->settings->getSetting('mileage.no_earn_when_points_used', false),
                'no_earn_payment_methods' => array_values((array) $this->settings->getSetting('mileage.no_earn_payment_methods', [])),
                'payment_method' => $paymentMethod,
            ],
            // 판정 근거 — 이 결제금액에 이 정책을 적용해 아래 상한이 나왔고, 그 안에서 사용됐다.
            'payment_amount_basis' => $paymentAmount,
            'max_use_amount' => $usable ? $this->resolveAllowedUseAmount($rule, $paymentAmount) : 0,
            'used_points' => $usedPoints,
        ];
    }

    /**
     * 마일리지 사용 검증 (min/use_unit/max/잔액) → 보정값 반환 또는 예외
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $usePoints  사용 요청 마일리지
     * @param  int  $paymentAmount  결제 금액 (마일리지 차감 전)
     * @param  string|null  $currency  통화 코드 (null 시 기본통화 — canUse/getMaxUsable 과 동일 기준)
     * @param  int|null  $productTotal  상품 합계 (판매가 × 수량 합, 쿠폰·배송비 반영 전 — null 이면 「사용 가능 최소 상품 합계」를 판정하지 않음)
     * @return int 검증/보정된 사용 마일리지
     *
     * @throws MileageValidationException 검증 실패 시
     */
    public function validateUsage(int $userId, int $usePoints, int $paymentAmount, ?string $currency = null, ?int $productTotal = null): int
    {
        if ($usePoints <= 0) {
            return 0;
        }

        // 주문서를 연 뒤 기능이 꺼졌을 수 있다 — 화면에는 칸이 없으므로 다시 열어 풀게 한다
        if (! $this->isMileageEnabled()) {
            throw new MileageValidationException(__('sirsoft-ecommerce::exceptions.mileage.disabled'));
        }

        // 기본 통화 사용 규칙 미설정 시 마일리지 사용 불가 (M2)
        if (! $this->isMileageUsable()) {
            throw new MileageValidationException(
                __('sirsoft-ecommerce::exceptions.mileage.base_currency_rule_missing')
            );
        }

        $currency = $currency ?? $this->defaultCurrency();
        $rule = $this->currencyRule($currency);

        // 상품 합계가 기준 미만이면 마일리지 종류·금액과 무관하게 사용 불가
        if ($this->isBelowMinProductTotal($productTotal)) {
            throw new MileageValidationException(
                __('sirsoft-ecommerce::exceptions.mileage.below_min_product_total', [
                    'amount' => ecommerce_format_price($this->minProductTotalForUse(), $currency),
                ])
            );
        }

        $minUse = (int) ($rule['min_use_amount'] ?? 0);
        if ($usePoints < $minUse) {
            throw new MileageValidationException(
                trans_choice('sirsoft-ecommerce::exceptions.mileage.below_min_use_amount', $minUse, ['amount' => number_format($minUse)])
            );
        }

        $unit = (int) ($rule['use_unit'] ?? 1);
        if ($unit > 1 && $usePoints % $unit !== 0) {
            throw new MileageValidationException(
                __('sirsoft-ecommerce::exceptions.mileage.invalid_use_unit', ['unit' => $unit])
            );
        }

        $maxByLimit = $this->resolveMaxUseLimit($rule, $paymentAmount);
        if ($usePoints > $maxByLimit || $usePoints > $paymentAmount) {
            // 사용 가능한 최대 금액을 함께 안내 — 얼마로 줄여야 결제되는지 알 수 없으면
            // 사용자는 값을 낮춰가며 재시도할 수밖에 없다.
            throw new MileageValidationException(
                trans_count('sirsoft-ecommerce::exceptions.mileage.exceeds_max_use', [
                    'amount' => $allowed = $this->resolveAllowedUseAmount($rule, $paymentAmount),
                    'count' => $allowed,
                ])
            );
        }

        if ($this->ledger->getBalanceByCurrency($userId, $currency) < $usePoints) {
            throw new MileageValidationException(
                __('sirsoft-ecommerce::exceptions.mileage.insufficient_balance')
            );
        }

        return $usePoints;
    }

    /**
     * 주문옵션 적립 (존재검사 → subtotal_earned_points_amount 기준 적립)
     *
     * @param  Order  $order  주문
     * @param  OrderOption  $option  주문옵션
     * @param  MileageTransactionTypeEnum  $type  적립 유형
     * @return MileageTransaction|null 생성된 적립 거래 (이미 적립됐거나 0원이면 null)
     */
    public function earnForOrderOption(Order $order, OrderOption $option, MileageTransactionTypeEnum $type): ?MileageTransaction
    {
        if ($order->user_id === null) {
            return null;
        }

        // 가족의 뿌리 행은 트랜잭션을 열기 전에 정한다 — 안에서 먼저 읽으면 잠금을 기다리는 동안 다른 요청이
        // 지급한 금액이 뒤이은 조회에 보이지 않는다.
        $rootId = $this->earnStates([(int) $order->id])[(int) $option->id]['root'] ?? null;
        if ($rootId === null) {
            return null;
        }

        $currency = $this->baseCurrencyForOrder($order);
        $nested = DB::transactionLevel() > 0;

        // 한도 확인과 지급은 가족의 뿌리 행을 잠근 한 트랜잭션에서 한다. 나뉜 행을 동시에 확정하면 두 요청이
        // 같은 남은 한도를 읽고 각자 지급한다.
        [$tx, $amount] = DB::transaction(function () use ($order, $option, $type, $currency, $rootId, $nested) {
            $this->orderOptionRepository->lockById($rootId);

            // 금액 델타 멱등: 가족 한도 안에서 이 행이 아직 받지 못한 금액만 적립한다. 나눠 확정·병합으로 목표액이
            // 늘면 차액을 추가 지급하고, 재확정·스케줄러 재실행·이미 적립한 상품에서 나뉜 조각·교환품은 0 이라 no-op.
            $amount = $this->earnStates([(int) $order->id], $nested)[(int) $option->id]['payable'] ?? 0.0;
            if ($amount <= 0) {
                return [null, 0.0];
            }

            // 방식 A: 기존 purchase_earn lot 이 있으면 그 lot 에 델타를 증액(적립 내역 한 줄 유지).
            // 취소 회수(findEarnLotForOption 단일 lot 가정)·유효기간 정합을 위해 신규 lot 을 늘리지 않는다.
            if ($type === MileageTransactionTypeEnum::PURCHASE_EARN
                && $this->ledger->findEarnLotForOption($option->id) !== null) {
                return [$this->applyDeltaToExistingEarnLot($order, $option, $currency, $amount), $amount];
            }

            return [$this->createEarnLot($order, $option, $type, $currency, $amount), $amount];
        });

        // 알림은 지급이 확정된 뒤에 보낸다. 증액 경로는 이번에 늘어난 **증액분**만 알린다.
        if ($tx !== null && $type === MileageTransactionTypeEnum::PURCHASE_EARN) {
            $this->notifyEarned((int) $order->user_id, $amount, $currency, 'purchase', $tx);
        }

        return $tx;
    }

    /**
     * 주문상품의 새 적립건(lot)을 만듭니다. (가족의 뿌리 행을 잠근 트랜잭션 안에서 호출)
     *
     * @param  Order  $order  주문
     * @param  OrderOption  $option  주문옵션
     * @param  MileageTransactionTypeEnum  $type  적립 유형
     * @param  string  $currency  기준 통화
     * @param  float  $amount  지급액
     * @return MileageTransaction|null 생성(또는 증액)된 적립 거래
     */
    private function createEarnLot(Order $order, OrderOption $option, MileageTransactionTypeEnum $type, string $currency, float $amount): ?MileageTransaction
    {
        try {
            $tx = $this->createLedgerTransaction([
                'user_id' => $order->user_id,
                'currency' => $currency,
                'type' => $type->value,
                'amount' => $amount,
                'remaining_amount' => $amount,
                'balance_after' => $this->ledger->getBalanceByCurrency($order->user_id, $currency) + $amount,
                'order_id' => $order->id,
                'order_option_id' => $option->id,
                'expires_at' => $this->resolveEarnExpiry(),
                'description' => __('sirsoft-ecommerce::activity_log.description.mileage_earn', ['amount' => ecommerce_format_price($amount, $currency)]),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // 최초 적립이 동시에 겹쳐 다른 요청이 먼저 lot 을 만들었다. 옵션당 적립 lot 은
            // 한 줄이어야 하므로(취소 회수가 그 한 줄을 되돌린다) 새로 만들지 않고 증액 경로로
            // 흡수한다 — 델타는 잠근 행 기준으로 다시 산정되므로 이중 적립이 되지 않는다.
            if ($type !== MileageTransactionTypeEnum::PURCHASE_EARN) {
                throw $e;
            }

            return $this->applyDeltaToExistingEarnLot($order, $option, $currency, $amount);
        }

        $this->cache->recalculateForUser($order->user_id, $currency);
        $this->cache->recalculatePending($order->user_id, $currency);

        $this->logActivity('mileage.earn', [
            'loggable' => $tx,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_earn',
            'description_params' => ['amount' => ecommerce_format_price((int) $amount, $currency)],
            'properties' => ['order_id' => $order->id, 'order_option_id' => $option->id, 'currency' => $currency],
        ]);

        $this->forfeitIfWithdrawn($tx);

        return $tx;
    }

    /**
     * 주문들의 상품 행마다 남은 적립을 계산합니다. (지급·적립 예정 표시 공용)
     *
     * @param  array<int, int>  $orderIds  주문 ID 목록
     * @param  bool  $lock  최신 값을 잠그며 읽을지 여부 (이미 열린 트랜잭션 안의 지급 판단, 주문 1건)
     * @return array<int, array{payable: float, allocated: float, root: int}> 주문옵션 ID → 남은 적립
     */
    public function earnStates(array $orderIds, bool $lock = false): array
    {
        $options = $lock && count($orderIds) === 1
            ? $this->orderOptionRepository->getByOrderIdForUpdate($orderIds[0])
            : $this->orderOptionRepository->getByOrderIds($orderIds);

        return EarnFamilyCalculator::evaluate($options, $this->netEarnedOf($options, $lock));
    }

    /**
     * 상품 행들의 구매 적립 순액을 읽습니다.
     *
     * @param  iterable<OrderOption>  $options  주문상품 행
     * @param  bool  $lock  최신 값을 잠그며 읽을지 여부
     * @return array<int, float> 주문옵션 ID → 순액
     */
    private function netEarnedOf(iterable $options, bool $lock = false): array
    {
        $ids = [];
        foreach ($options as $option) {
            if ($option->exists) {
                $ids[] = (int) $option->id;
            }
        }

        return $this->ledger->sumNetEarnedByOption($ids, $lock);
    }

    /**
     * FIFO 차감 (FOR UPDATE → 재검증 → lot 소비)
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $amount  차감액
     * @param  string  $currency  통화 코드
     * @param  Order  $order  주문
     * @return MileageTransaction 생성된 사용 거래 (음수)
     *
     * @throws MileageValidationException 잔액 부족 시
     */
    public function deductFifo(int $userId, int $amount, string $currency, Order $order): MileageTransaction
    {
        return $this->consumeFifo(
            $userId,
            $amount,
            $currency,
            MileageTransactionTypeEnum::ORDER_USE,
            ['order_id' => $order->id],
            null,
            null,
        );
    }

    /**
     * 취소 주문·상품을 되살릴 때 취소로 돌려준 사용 마일리지를 다시 차감합니다. (Q14)
     *
     * 일반 주문 사용(`deductFifo`)과 같은 FIFO 차감이되 `metadata.reason=reactivation` 을 남긴다 —
     * 회수 가능액(`reclaimablePointsForReactivation`)이 이 표시로 이미 다시 뺀 몫을 빼서, 두 번 되살려도
     * 두 번 빼지 않는다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $amount  차감액
     * @param  string  $currency  기준 통화
     * @param  Order  $order  주문
     * @return MileageTransaction 사용 거래 (음수)
     *
     * @throws MileageValidationException 잔액 부족 시
     */
    public function deductForReactivation(int $userId, int $amount, string $currency, Order $order): MileageTransaction
    {
        return $this->consumeFifo(
            $userId,
            $amount,
            $currency,
            MileageTransactionTypeEnum::ORDER_USE,
            ['order_id' => $order->id, 'metadata' => ['reason' => 'reactivation']],
            null,
            null,
        );
    }

    /**
     * 재활성으로 다시 뺄 수 있는 사용 마일리지를 돌려줍니다. (원장 순계산 — Q14)
     *
     * 「취소로 돌려준 합 − 재활성으로 다시 뺀 합」이다. `is_mileage_deducted` 로 판정하지 않는다 — 취소
     * 복원은 그 플래그를 내리지 않으므로 「한 번이라도 차감했는가」만 말한다. 반품·교환 발 복원과 클레임
     * 추가결제 축은 저장소가 뺀다.
     *
     * @param  Order  $order  주문
     * @return float 회수 가능액 (0 이상)
     */
    public function reclaimablePointsForReactivation(Order $order): float
    {
        $restored = $this->ledger->sumCancellationRestoredForOrder(
            (int) $order->id,
            RefundSourceTypeEnum::cancellationSourceValues(),
        );
        $reclaimed = $this->ledger->sumReactivationUsageForOrder((int) $order->id);

        return max(0.0, $restored - $reclaimed);
    }

    /**
     * 사용 복원 (mileage.restore payload 기반, order_cancel_id 멱등, 신규 lot)
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $orderId  주문 ID
     * @param  int  $orderCancelId  주문취소 ID (멱등 기준)
     * @param  float  $amount  복원액
     * @param  string  $currency  통화 코드
     * @return MileageTransaction|null 복원 거래 (이미 복원됐거나 0원이면 null)
     */
    public function restoreForCancel(int $userId, int $orderId, int $orderCancelId, float $amount, string $currency): ?MileageTransaction
    {
        if ($this->ledger->existsRestoreForCancel($orderCancelId)) {
            return null;
        }

        if ($amount <= 0) {
            return null;
        }

        // 복원 lot 은 원본 expires_at 승계가 아닌 신규 lot (복원 시점 + expiry_days)
        $expiresAt = $this->resolveEarnExpiry();

        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $currency,
            'type' => MileageTransactionTypeEnum::ORDER_CANCEL_RESTORE->value,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $amount,
            'order_id' => $orderId,
            'order_cancel_id' => $orderCancelId,
            'expires_at' => $expiresAt,
            'description' => __('sirsoft-ecommerce::activity_log.description.mileage_restore', ['amount' => ecommerce_format_price($amount, $currency)]),
        ]);

        // 원 사용 거래에 동일 order_cancel_id 역주입 — 복원 ↔ 원 사용 거래 연결 (행 확장 정합)
        $this->ledger->linkUsageToCancel($orderId, $orderCancelId);

        $this->cache->recalculateForUser($userId, $currency);

        $this->logActivity('mileage.restore', [
            'loggable' => $tx,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_restore',
            'description_params' => ['amount' => ecommerce_format_price((int) $amount, $currency)],
            'properties' => ['order_id' => $orderId, 'order_cancel_id' => $orderCancelId, 'currency' => $currency],
        ]);

        $this->forfeitIfWithdrawn($tx);

        $this->notifyRestored($userId, (float) $tx->amount, $currency, 'cancel', $tx);

        return $tx;
    }

    /**
     * 클레임 환불 실행 시 사용 마일리지를 환급합니다. (order_refund_id 멱등, 신규 lot)
     *
     * 취소 발 복원(`restoreForCancel`)과 같은 정책(신규 lot, 복원 시점 + expiry_days)이며
     * 멱등 축만 다르다 — 클레임 환불(교환·반품·직접 환불신청)은 OrderCancel 이 없어
     * 환불 레코드(`order_refund_id`)가 멱등 기준이다. 같은 환불의 실행이 재시도되어도
     * 환급 lot 은 한 번만 발행된다.
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $orderId  주문 ID
     * @param  int  $orderRefundId  주문 환불 ID (멱등 기준)
     * @param  float  $amount  환급액
     * @param  string  $currency  통화 코드
     * @return MileageTransaction|null 환급 거래 (이미 환급됐거나 0원이면 null)
     */
    public function restoreForRefund(int $userId, int $orderId, int $orderRefundId, float $amount, string $currency): ?MileageTransaction
    {
        if ($this->ledger->existsRestoreForRefund($orderRefundId)) {
            return null;
        }

        if ($amount <= 0) {
            return null;
        }

        $expiresAt = $this->resolveEarnExpiry();

        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $currency,
            // 환불 발 환급이므로 '환불 복원' 이다 — 취소 발과 같은 타입을 쓰면 원장 라벨이
            // "주문취소 복원" 으로 나가 실제 사유와 어긋난다. 멱등 판정(existsRestoreForRefund)은
            // 두 타입을 모두 받으므로 축은 그대로다.
            'type' => MileageTransactionTypeEnum::REFUND_RESTORE->value,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $amount,
            'order_id' => $orderId,
            'order_refund_id' => $orderRefundId,
            'expires_at' => $expiresAt,
            'description' => __('sirsoft-ecommerce::activity_log.description.mileage_restore', ['amount' => ecommerce_format_price($amount, $currency)]),
        ]);

        // 원 사용 거래에 동일 order_refund_id 역주입 — 환급 ↔ 원 사용 거래 연결 (취소 축과 대칭)
        $this->ledger->linkUsageToRefund($orderId, $orderRefundId);

        $this->cache->recalculateForUser($userId, $currency);

        $this->logActivity('mileage.restore', [
            'loggable' => $tx,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_restore',
            'description_params' => ['amount' => ecommerce_format_price((int) $amount, $currency)],
            'properties' => ['order_id' => $orderId, 'order_refund_id' => $orderRefundId, 'currency' => $currency],
        ]);

        $this->forfeitIfWithdrawn($tx);

        $this->notifyRestored($userId, (float) $tx->amount, $currency, 'refund', $tx);

        return $tx;
    }

    /**
     * 클레임 환불의 현금분을 마일리지로 지급합니다. (order_refund_id + refund_credit 멱등, 신규 lot, 무기한)
     *
     * 환불 수단을 「마일리지로 환불」로 실행하면 PG·계좌로 나갈 현금 환불액을 회원 원장으로 지급한다.
     * 사용 마일리지 환급(`restoreForRefund`)과 같은 환불에서 함께 생길 수 있어 타입으로 축을 가른다 —
     * 같은 `refund_restore` 를 재사용하면 `existsRestoreForRefund()` 가 두 번째 행을 「이미 환급됨」으로
     * 보고 조용히 건너뛴다.
     *
     * 현금을 대신하는 돈이라 유효기간을 붙이지 않는다(expires_at=null) — 소멸 배치 대상이 아니고 FIFO
     * 차감 순서는 가장 나중이다. 트랜잭션은 열지 않는다 — 호출자(환불 실행)의 트랜잭션 안에서 동기
     * 리스너로 실행되어 환불이 롤백되면 함께 사라진다.
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $orderId  주문 ID
     * @param  int  $orderRefundId  주문 환불 ID (멱등 기준)
     * @param  float  $amount  지급액 (기준 통화)
     * @param  string  $currency  통화 코드
     * @return MileageTransaction|null 지급 거래 (이미 지급됐거나 0원이면 null)
     */
    public function creditForRefund(int $userId, int $orderId, int $orderRefundId, float $amount, string $currency): ?MileageTransaction
    {
        if ($this->ledger->existsCreditForRefund($orderRefundId)) {
            return null;
        }

        if ($amount <= 0) {
            return null;
        }

        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $currency,
            'type' => MileageTransactionTypeEnum::REFUND_CREDIT->value,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $amount,
            'order_id' => $orderId,
            'order_refund_id' => $orderRefundId,
            'expires_at' => null,
            'description' => __('sirsoft-ecommerce::activity_log.description.mileage_refund_credit', ['amount' => ecommerce_format_price($amount, $currency)]),
        ]);

        $this->cache->recalculateForUser($userId, $currency);

        $this->logActivity('mileage.refund_credit', [
            'loggable' => $tx,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_refund_credit',
            'description_params' => ['amount' => ecommerce_format_price($amount, $currency)],
            'properties' => ['order_id' => $orderId, 'order_refund_id' => $orderRefundId, 'currency' => $currency],
        ]);

        $this->forfeitIfWithdrawn($tx);

        $this->notifyRestored($userId, (float) $tx->amount, $currency, 'refund_credit', $tx);

        return $tx;
    }

    /**
     * 결제 실패/결제창 닫기로 인한 주문 취소 시 사용 마일리지를 복원합니다.
     *
     * 정식 주문취소(OrderCancel 레코드 + 환불 정산)와 달리, 결제 완료 전 주문이
     * failPayment 로 취소되는 경로는 OrderCancel 이 없다. 따라서 order_cancel_id 없이
     * 주문 단위로 복원하며, 멱등성은 호출자(OrderProcessingService::failPayment)가
     * is_mileage_deducted 플래그 + 결제 전 상태 가드로 보장한다 (복원 후 플래그 해제).
     * 복원 lot 은 신규 발행(복원 시점 + expiry_days) — 정식 취소 복원과 동일 정책.
     *
     * @param  int  $userId  사용자 ID
     * @param  int  $orderId  주문 ID
     * @param  float  $amount  복원액
     * @param  string  $currency  통화 코드
     * @return MileageTransaction|null 복원 거래 (0원이면 null)
     */
    public function restoreForFailedPayment(int $userId, int $orderId, float $amount, string $currency): ?MileageTransaction
    {
        if ($amount <= 0) {
            return null;
        }

        $expiresAt = $this->resolveEarnExpiry();

        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $currency,
            'type' => MileageTransactionTypeEnum::ORDER_CANCEL_RESTORE->value,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $amount,
            'order_id' => $orderId,
            'expires_at' => $expiresAt,
            'description' => __('sirsoft-ecommerce::activity_log.description.mileage_restore', ['amount' => ecommerce_format_price($amount, $currency)]),
        ]);

        $this->cache->recalculateForUser($userId, $currency);

        $this->logActivity('mileage.restore', [
            'loggable' => $tx,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_restore',
            'description_params' => ['amount' => ecommerce_format_price((int) $amount, $currency)],
            'properties' => ['order_id' => $orderId, 'currency' => $currency, 'reason' => 'payment_failed'],
        ]);

        $this->notifyRestored($userId, (float) $tx->amount, $currency, 'failed_payment', $tx);

        return $tx;
    }

    /**
     * 적립 회수 — **이미 적립이 끝난 건은 회수하지 않는다.** (운영 결정 2026-09-23)
     *
     * 원장에 확정된 적립은 되돌리지 않는다. 운영자가 반품·교환·취소를 늦게 처리해 적립이 먼저
     * 나갔다면 그것은 운영의 책임이고, 뒤늦게 회수하면 **회원이 이미 쓰거나 소멸시킨 적립을
     * 살아 있는 다른 적립에서 대신 빼 오게 된다.**
     *
     * 왜 그렇게 되는가 — 회수액 기준이 lot 의 `amount`(원 적립액)인데, 그 lot 의 `remaining_amount`
     * 는 사용·만료로 이미 줄어 있을 수 있다. 모자란 만큼은 `recoverPoints()` 가 **다른 lot 에서
     * FIFO 로** 가져갔고, 전액을 가져가면 `shortfall` 이 0 이라 `metadata` 에 흔적조차 남지 않았다.
     * (2026-09-22 실측: 만료로 잔여 0 이 된 1,260원 적립을 회수하자
     *  관리자 지급 lot 이 34,000 → 32,740 으로 깎였다. 회원은 같은 1,260원을 소멸과 회수로 두 번 잃었다.)
     *
     * 부분 반품에서 과다 회수되던 것도 함께 사라진다 — 주문옵션이 분할돼도 적립 lot 은 분할 전
     * 금액을 그대로 들고 있었고(`applyDeltaToExistingEarnLot()` 이 증액 전용이라 줄지 않는다),
     * 회수가 그 값을 기준으로 돌아 수량 2 반품에 3개분이 빠졌다. 회수 자체를 하지 않으므로 무관해진다.
     *
     * 적립 **전**이면 lot 이 없어 아래 존재 확인에서 그대로 `null` 을 돌려주므로 별도 분기가 없다.
     * 적립 예정분이 나가지 않게 막는 것은 이 메서드가 아니라 **주문옵션의 상태**가 한다 —
     * 적립 대상 조회(`getEarnableOptions()`)가 `option_status` 를 보므로, 반품완료(`returned`)·
     * 교환완료(`exchanged`)·취소(`cancelled`)로 바뀐 옵션은 스케줄러 대상에서 자동으로 빠진다.
     *
     * 호출부(주문옵션 취소 전이 · 교환 완료 · 반품 완료) 3곳은 그대로 두었다 — 정책이 바뀌면
     * 이 한 곳만 되돌리면 되고, 호출 흐름을 지우면 되살릴 때 세 곳을 다시 찾아야 한다.
     *
     * @param  Order  $order  주문
     * @param  OrderOption  $option  주문옵션
     * @return MileageTransaction|null 항상 null (회수하지 않는다)
     */
    public function cancelEarnForOption(Order $order, OrderOption $option): ?MileageTransaction
    {
        // 적립이 끝났든(lot 존재) 아직이든(lot 없음) 결과는 같다 — 아무것도 하지 않는다.
        // 시그니처와 호출부 3곳은 유지한다: 정책이 바뀌면 이 본문만 되돌리면 된다.
        //
        // `EARN_CANCEL` 거래 유형과 그 언어팩(`activity_log.description.mileage_earn_cancel`)은
        // 남겨 둔다 — 이 결정 전에 쌓인 회수 기록을 마이페이지·관리자 내역이 계속 보여 줘야 한다
        // (운영 결정 2026-09-23: 「앞으로만 막고 지나간 건은 둔다」).
        return null;
    }

    /**
     * 관리자 수동 지급
     *
     * @param  int  $userId  대상 사용자 ID
     * @param  MileageAdminEarnDto  $dto  지급 DTO
     * @return MileageTransaction 생성된 지급 거래
     *
     * @throws MileageValidationException 대상 회원이 탈퇴 상태일 때
     */
    public function adminEarn(int $userId, MileageAdminEarnDto $dto): MileageTransaction
    {
        $this->assertMemberWithinManageScope($userId);

        // 탈퇴 회원에게는 지급하지 않는다 — 주문 적립·환불 반환은 탈퇴 즉시 소멸(forfeitIfWithdrawn)을 거치지만
        // 관리자 지급은 그 길을 지나지 않아 잔액이 남았다(7.1.1). 요청 검증이 먼저 막고, 서비스를 바로 부르는 경로도 여기서 막는다.
        if ($this->isWithdrawnUser($userId)) {
            throw new MileageValidationException(__('sirsoft-ecommerce::validation.mileage.user_withdrawn'));
        }

        // 이미 지난 만료일은 받지 않는다 — 지급은 끝난 것으로 보이는데 회원은 한 번도 쓸 수 없다
        $expiresAt = $this->resolveAdminEarnExpiry($dto);
        if ($dto->expiresAt !== null && $expiresAt?->isPast()) {
            throw new MileageValidationException(__('sirsoft-ecommerce::validation.mileage.expires_at_past'));
        }

        $tx = DB::transaction(function () use ($userId, $dto, $expiresAt) {
            $tx = $this->recordEarnLot(
                $userId,
                $dto->currency,
                MileageTransactionTypeEnum::ADMIN_EARN,
                $dto->amount,
                $dto->grantedBy,
                $dto->memo,
                $expiresAt,
                $dto->description
                    ?? __('sirsoft-ecommerce::activity_log.description.mileage_admin_earn', ['amount' => ecommerce_format_price($dto->amount, $dto->currency)]),
            );

            $this->logActivity('mileage.admin_earn', [
                'loggable' => $tx,
                'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_admin_earn',
                'description_params' => ['amount' => ecommerce_format_price($dto->amount, $dto->currency)],
                'properties' => ['granted_by' => $dto->grantedBy, 'currency' => $dto->currency],
            ]);

            return $tx;
        });

        $this->notifyEarned($userId, (float) $dto->amount, $dto->currency, 'admin', $tx);

        return $tx;
    }

    /**
     * 시스템 지급 (가입 적립 등 — 지급자 없는 적립)
     *
     * 관리자 지급과 달리 로그인한 관리자의 권한 범위를 검사하지 않는다 — 가입 요청처럼 관리자가 없는
     * 흐름에서 부른다. 원장에는 지급자 없음(`granted_by` NULL)으로 남고, 유효기간은 환경설정을 따른다.
     *
     * @param  int  $userId  대상 사용자 ID
     * @param  MileageTransactionTypeEnum  $type  적립 유형 (적립계만)
     * @param  int  $amount  지급 금액 (기본 통화)
     * @param  string  $memo  메모 (지급 사유)
     * @param  int|null  $expiryDays  유효기간 일수 (null 이면 환경설정 기본 — 등급 혜택 적립의 유효기간)
     * @param  string|null  $notifyReason  적립 알림(`mileage.after_earn` → mileage_earned) 사유 — null 이면 알리지 않는다(호출부가 직접 알림)
     * @return MileageTransaction|null 생성된 지급 거래 (적립 유형이 아니거나 금액이 0 이하이거나 탈퇴 회원이면 null)
     */
    public function systemEarn(int $userId, MileageTransactionTypeEnum $type, int $amount, string $memo, ?int $expiryDays = null, ?string $notifyReason = null): ?MileageTransaction
    {
        // 적립 유형이 아니거나 금액이 없거나 탈퇴 회원이면 지급하지 않는다
        if (! $type->isEarning() || $amount <= 0 || $this->isWithdrawnUser($userId)) {
            return null;
        }

        $currency = $this->defaultCurrency();

        $tx = DB::transaction(function () use ($userId, $type, $amount, $memo, $currency, $expiryDays) {
            $descriptionKey = 'sirsoft-ecommerce::activity_log.description.mileage_'.$type->value;
            $params = ['amount' => ecommerce_format_price($amount, $currency)];

            $tx = $this->recordEarnLot(
                $userId,
                $currency,
                $type,
                $amount,
                null,
                $memo,
                $expiryDays !== null && $expiryDays > 0 ? now()->addDays($expiryDays) : $this->resolveEarnExpiry(),
                __($descriptionKey, $params),
            );

            $this->logActivity('mileage.'.$type->value, [
                'loggable' => $tx,
                'description_key' => $descriptionKey,
                'description_params' => $params,
                'properties' => ['granted_by' => null, 'currency' => $currency],
            ]);

            return $tx;
        });

        if ($notifyReason !== null) {
            $this->notifyEarned($userId, (float) $amount, $currency, $notifyReason, $tx);
        }

        return $tx;
    }

    /**
     * 가입 적립금을 지급합니다 (한 회원에 한 번).
     *
     * 환경설정이 꺼져 있거나 금액이 0 이면 아무것도 하지 않는다. 같은 회원에 가입 적립 거래가
     * 이미 있으면 건너뛴다 — 가입 훅과 활성화 훅이 모두 와도 한 건이다.
     *
     * @param  int  $userId  대상 사용자 ID
     * @return MileageTransaction|null 생성된 지급 거래 (지급하지 않았으면 null)
     */
    public function grantSignupMileage(int $userId): ?MileageTransaction
    {
        if (! (bool) $this->settings->getSetting('mileage.enabled', false)
            || ! (bool) $this->settings->getSetting('mileage.signup_earn_enabled', false)) {
            return null;
        }

        $amount = (int) $this->settings->getSetting('mileage.signup_earn_amount', 0);
        if ($amount <= 0) {
            return null;
        }

        $tx = DB::transaction(function () use ($userId, $amount) {
            if ($this->ledger->existsForUserByTypeForUpdate($userId, MileageTransactionTypeEnum::SIGNUP_EARN->value)) {
                return null;
            }

            return $this->systemEarn(
                $userId,
                MileageTransactionTypeEnum::SIGNUP_EARN,
                $amount,
                __('sirsoft-ecommerce::enums.mileage_transaction_type.signup_earn')
            );
        });

        if ($tx !== null) {
            $this->notifyEarned($userId, (float) $amount, (string) $tx->currency, 'signup', $tx);
        }

        return $tx;
    }

    /**
     * 적립 lot 한 건을 원장에 기록하고 잔액 캐시를 다시 계산합니다. (호출자가 트랜잭션을 연다)
     *
     * @param  int  $userId  대상 사용자 ID
     * @param  string  $currency  통화 코드
     * @param  MileageTransactionTypeEnum  $type  적립 유형
     * @param  float|int  $amount  지급 금액
     * @param  int|null  $grantedBy  지급한 관리자 ID (시스템 지급이면 null)
     * @param  string|null  $memo  메모
     * @param  Carbon|null  $expiresAt  만료일 (무기한이면 null)
     * @param  string  $description  거래 설명
     * @return MileageTransaction 생성된 지급 거래
     */
    private function recordEarnLot(
        int $userId,
        string $currency,
        MileageTransactionTypeEnum $type,
        float|int $amount,
        ?int $grantedBy,
        ?string $memo,
        ?Carbon $expiresAt,
        string $description,
    ): MileageTransaction {
        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $currency,
            'type' => $type->value,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $amount,
            'granted_by' => $grantedBy,
            'memo' => $memo,
            'expires_at' => $expiresAt,
            'description' => $description,
        ]);

        $this->cache->recalculateForUser($userId, $currency);

        return $tx;
    }

    /**
     * 관리자 수동 차감 (FIFO 소비 + 잔액 한도)
     *
     * @param  int  $userId  대상 사용자 ID
     * @param  MileageAdminDeductDto  $dto  차감 DTO
     * @return MileageTransaction 생성된 차감 거래 (음수)
     *
     * @throws MileageValidationException 잔액 초과 차감 시
     */
    public function adminDeduct(int $userId, MileageAdminDeductDto $dto): MileageTransaction
    {
        $this->assertMemberWithinManageScope($userId);

        $tx = $this->consumeFifo(
            $userId,
            $dto->amount,
            $dto->currency,
            MileageTransactionTypeEnum::ADMIN_DEDUCT,
            ['granted_by' => $dto->grantedBy, 'memo' => $dto->memo],
            $dto->grantedBy,
            $dto->memo,
            'deduct_exceeds_balance',
        );

        // 관리자 차감 알림 — 금액은 양수로 넘긴다
        try {
            $user = $this->userRepository->findById($userId);
            if ($user !== null) {
                HookManager::doAction(
                    'sirsoft-ecommerce.mileage.after_admin_deduct',
                    $user,
                    (float) $dto->amount,
                    $dto->currency,
                    (float) $this->ledger->getBalanceByCurrency($userId, $dto->currency),
                    (string) ($dto->memo ?? ''),
                    $tx,
                );
            }
        } catch (\Throwable $e) {
            Log::warning('마일리지 차감 알림 훅 실패', ['user_id' => $userId, 'message' => $e->getMessage()]);
        }

        return $tx;
    }

    /**
     * 마일리지 적립 알림 훅을 발화합니다.
     *
     * 탈퇴 즉시 소멸(forfeit)된 적립·0원 적립·회원이 없는 적립에서는 발화하지 않는다. 기존 `mileage.earn`(결제완료 시점의
     * 「적립 예정」)과는 다른 사건이다. 알림 실패가 적립을 막지 않는다.
     *
     * @param  int  $userId  회원 ID
     * @param  float  $amount  이번에 적립된 금액 (증액이면 증액분)
     * @param  string  $currency  통화 코드
     * @param  string  $reason  적립 사유 (purchase·admin·signup)
     * @param  MileageTransaction|null  $tx  적립 거래
     * @return void 반환값 없음
     */
    private function notifyEarned(int $userId, float $amount, string $currency, string $reason, ?MileageTransaction $tx): void
    {
        if ($tx === null || $amount <= 0) {
            return;
        }

        try {
            if ($this->isWithdrawnUser($userId)) {
                return;
            }

            $user = $this->userRepository->findById($userId);
            if ($user === null) {
                return;
            }

            HookManager::doAction(
                'sirsoft-ecommerce.mileage.after_earn',
                $user,
                $amount,
                $currency,
                (float) $this->ledger->getBalanceByCurrency($userId, $currency),
                $reason,
                $tx->expires_at !== null ? (TimezoneHelper::toSiteDateString($tx->expires_at) ?? '') : '',
                $tx,
            );
        } catch (\Throwable $e) {
            Log::warning('마일리지 적립 알림 훅 실패', ['user_id' => $userId, 'message' => $e->getMessage()]);
        }
    }

    /**
     * 장부에 거래를 쓰고 장부 변동 훅을 예약합니다 — 모든 거래 기록이 이 한 곳을 지난다.
     *
     * @param  array<string, mixed>  $data  거래 값
     * @return MileageTransaction 만든 거래
     */
    private function createLedgerTransaction(array $data): MileageTransaction
    {
        $tx = $this->ledger->createTransaction($data);

        $this->announceBalanceChange($tx, (float) $tx->amount);

        return $tx;
    }

    /**
     * `sirsoft-ecommerce.mileage.after_balance_change` 를 커밋 뒤에 냅니다 (트랜잭션 밖이면 바로).
     *
     * 실제로 쓴 거래에만 부른다 — 멱등 재호출(기존 행 반환)·0원(null 반환) 경로는 이 함수를 지나지 않는다. 알림 정의는 이
     * 훅에 붙이지 않는다(장부 연동용). 롤백되면 나지 않는다.
     *
     * @param  MileageTransaction  $tx  거래 (적립 증액이면 증액된 적립 거래)
     * @param  float  $signedAmount  부호 있는 변동액
     * @param  float|null  $balanceAfter  변동 직후 잔액 (null 이면 거래의 balance_after)
     * @return void 반환값 없음
     */
    private function announceBalanceChange(MileageTransaction $tx, float $signedAmount, ?float $balanceAfter = null): void
    {
        if ($signedAmount == 0.0) {
            return;
        }

        $metadata = is_array($tx->metadata ?? null) ? $tx->metadata : [];
        $type = $tx->type instanceof MileageTransactionTypeEnum ? $tx->type : MileageTransactionTypeEnum::from((string) $tx->type);

        $change = new MileageBalanceChange(
            transactionId: (int) $tx->id,
            userId: (int) $tx->user_id,
            type: $type,
            signedAmount: $signedAmount,
            currency: (string) $tx->currency,
            balanceAfter: $balanceAfter ?? (float) $tx->balance_after,
            reason: isset($metadata['reason']) && is_string($metadata['reason']) ? $metadata['reason'] : null,
            orderId: $tx->order_id !== null ? (int) $tx->order_id : null,
            orderCancelId: $tx->order_cancel_id !== null ? (int) $tx->order_cancel_id : null,
            orderRefundId: $tx->order_refund_id !== null ? (int) $tx->order_refund_id : null,
            claimPaymentId: $tx->claim_payment_id !== null ? (int) $tx->claim_payment_id : null,
        );

        DB::afterCommit(fn () => HookManager::doAction('sirsoft-ecommerce.mileage.after_balance_change', $change));
    }

    /**
     * 마일리지 복원 고객 알림 훅을 냅니다 (`mileage.after_restore` → 알림 `mileage_restored`).
     *
     * 취소·환불 복원, 환불의 마일리지 지급, 결제 실패 복원, 클레임 추가결제 환급에서 부른다. 탈퇴한 회원·없는 회원은 받지 않는다.
     *
     * @param  int  $userId  회원 ID
     * @param  float  $amount  복원액
     * @param  string  $currency  통화
     * @param  string  $reason  복원 사유 (cancel·refund·refund_credit·failed_payment·claim_payment)
     * @param  MileageTransaction  $tx  복원 거래
     * @return void 반환값 없음
     */
    private function notifyRestored(int $userId, float $amount, string $currency, string $reason, MileageTransaction $tx): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            if ($this->isWithdrawnUser($userId)) {
                return;
            }

            $user = $this->userRepository->findById($userId);
            if ($user === null) {
                return;
            }

            HookManager::doAction(
                'sirsoft-ecommerce.mileage.after_restore',
                $user,
                $amount,
                $currency,
                (float) $this->ledger->getBalanceByCurrency($userId, $currency),
                $reason,
                $tx,
            );
        } catch (\Throwable $e) {
            Log::warning('마일리지 복원 알림 훅 실패', ['user_id' => $userId, 'message' => $e->getMessage()]);
        }
    }

    /**
     * 마일리지 소멸 고객 알림 훅을 냅니다 (`mileage.after_expire` → 알림 `mileage_expired`).
     *
     * 유효기간 만료(예약 작업)에서만 부른다 — 탈퇴 몰수·회원 삭제는 받을 사람이 없어 알리지 않는다.
     *
     * @param  int  $userId  회원 ID
     * @param  float  $amount  소멸액
     * @param  string  $currency  통화
     * @param  MileageTransaction  $tx  소멸 거래
     * @return void 반환값 없음
     */
    private function notifyExpired(int $userId, float $amount, string $currency, MileageTransaction $tx): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            if ($this->isWithdrawnUser($userId)) {
                return;
            }

            $user = $this->userRepository->findById($userId);
            if ($user === null) {
                return;
            }

            HookManager::doAction(
                'sirsoft-ecommerce.mileage.after_expire',
                $user,
                $amount,
                $currency,
                (float) $this->ledger->getBalanceByCurrency($userId, $currency),
                $tx,
            );
        } catch (\Throwable $e) {
            Log::warning('마일리지 소멸 알림 훅 실패', ['user_id' => $userId, 'message' => $e->getMessage()]);
        }
    }

    /**
     * 일괄 유효기간 연장 (지급계 lot 의 expires_at 갱신)
     *
     * 회원을 지정하지 않으면(null) 고른 lot 이 여러 회원에 걸쳐 있어도 전부 연장한다 — 관리자
     * 마일리지 내역 화면은 회원을 섞어 고를 수 있다. 잔액 캐시 재계산과 활동 로그는 회원별로 남긴다.
     *
     * @param  int|null  $userId  대상 사용자 ID (null 이면 회원 제한 없음)
     * @param  array<int, int>  $lotIds  연장 대상 lot ID 목록
     * @param  int  $days  연장 일수
     * @return int 연장된 lot 수
     *
     * @throws MileageValidationException 고른 lot 중 탈퇴 회원의 것이 있을 때(전량 거부)
     */
    public function extendLotExpiry(?int $userId, array $lotIds, int $days): int
    {
        if ($userId !== null) {
            $this->assertMemberWithinManageScope($userId);
        }

        return DB::transaction(function () use ($userId, $lotIds, $days) {
            // 현금 대체 지급분(refund_credit)은 유효기간이 없는 돈이다(Q2) — 무기한 lot 에 기간을
            // 「연장」하면 오히려 없던 만료일이 새로 붙어 소멸 배치 대상이 된다.
            $lots = $this->ledger->getRemainingLotsByIds($userId, $lotIds)
                ->reject(fn ($lot) => $this->isRefundCredit($lot))
                ->values();

            // 정적 경로라 미들웨어가 건너뛴다 — 회원을 섞어 고를 수 있으므로 고른 lot 전량이 범위 안이어야 한다(전량 거부)
            $this->assertAllWithinScope($lots, 'sirsoft-ecommerce.mileage.manage');

            // 탈퇴 회원의 적립건은 늘리지 않는다 — 쓸 수 없는 잔액을 연장하는 쓰기다(7.1.1, 전량 거부).
            // 남은 잔액은 수동 차감으로 정리한다.
            foreach ($lots->pluck('user_id')->unique() as $ownerId) {
                if ($ownerId !== null && $this->isWithdrawnUser((int) $ownerId)) {
                    throw new MileageValidationException(__('sirsoft-ecommerce::messages.mileage.withdrawn_lot_not_extendable'));
                }
            }

            foreach ($lots as $lot) {
                $base = $lot->expires_at !== null ? $lot->expires_at->copy() : now();
                $this->ledger->updateExpiry($lot, $base->addDays($days));
            }

            foreach ($lots->groupBy('user_id') as $ownerId => $ownerLots) {
                foreach ($ownerLots->pluck('currency')->unique() as $currency) {
                    $this->cache->recalculateForUser((int) $ownerId, $currency);
                }

                $this->logActivity('mileage.extend_expiry', [
                    'loggable' => $ownerLots->first(),
                    'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_extend_expiry',
                    'description_params' => ['days' => $days, 'count' => $days],
                    'properties' => ['user_id' => (int) $ownerId, 'lot_count' => $ownerLots->count(), 'days' => $days],
                ]);
            }

            return $lots->count();
        });
    }

    /**
     * 관리자 적립건 편집 — 사유(memo) 변경 + 만료일(expires_at) 직접 지정.
     *
     * 마일리지 원장은 불변이므로 거래를 삭제하지 않고, 적립계 거래의 부가 필드만 보정한다.
     * 적립계가 아닌 거래는 편집 불가(not_earning). 이미 소멸(expired_at 존재)되었거나 전액
     * 사용(remaining 0)된 적립건은 만료일 변경 불가(expiry_not_editable) — memo 만 변경 가능.
     *
     * @param  int  $id  거래 ID
     * @param  string|null  $memo  변경할 관리자 메모 (null 이면 미변경 — Controller 가 키 존재로 판정)
     * @param  Carbon|string|null  $expiresAt  변경할 만료일 (null 이면 미변경). 문자열은 관리자 입력값으로 보고
     *                                         수동 지급과 같은 규칙(날짜만이면 사이트 기준 그날 끝)으로 해석한다
     * @param  bool  $touchMemo  memo 키 전달 여부 (null 로 지우기와 미전달 구분)
     * @param  bool  $touchExpiry  expires_at 키 전달 여부
     * @return MileageTransaction 갱신된 거래
     *
     * @throws MileageValidationException 적립계 아님 / 만료일 변경 불가
     */
    public function updateAdminTransaction(
        int $id,
        ?string $memo,
        Carbon|string|null $expiresAt,
        bool $touchMemo,
        bool $touchExpiry
    ): MileageTransaction {
        if (is_string($expiresAt)) {
            $expiresAt = $expiresAt === '' ? null : $this->parseAdminExpiryInput($expiresAt);
        }

        return DB::transaction(function () use ($id, $memo, $expiresAt, $touchMemo, $touchExpiry) {
            $transaction = $this->ledger->findById($id);
            if ($transaction === null) {
                throw new MileageValidationException(__('sirsoft-ecommerce::messages.mileage.not_found'));
            }

            // 라우트가 `{id}` 라 미들웨어 스코프 검사가 돌지 않는다 — `mileage.manage` 범위를 재적용
            $this->assertWithinScope($transaction, 'sirsoft-ecommerce.mileage.manage');

            $type = $transaction->type instanceof MileageTransactionTypeEnum
                ? $transaction->type
                : MileageTransactionTypeEnum::tryFrom((string) $transaction->type);

            if (! ($type?->isEarning() ?? false)) {
                throw new MileageValidationException(__('sirsoft-ecommerce::messages.mileage.not_earning'));
            }

            $fields = [];
            if ($touchMemo) {
                $fields['memo'] = $memo;
            }

            if ($touchExpiry) {
                $isExpiredOrUsedUp = $transaction->expired_at !== null
                    || (float) $transaction->remaining_amount <= 0;
                // 현금 대체 지급분에는 유효기간을 붙일 수 없다(Q2) — 고객이 현금 대신 받은 돈이다.
                if ($isExpiredOrUsedUp || $type === MileageTransactionTypeEnum::REFUND_CREDIT) {
                    throw new MileageValidationException(__('sirsoft-ecommerce::messages.mileage.expiry_not_editable'));
                }

                // 만료일은 적립일시(created_at)보다 이전일 수 없다 (무기한 = null 은 허용)
                if ($expiresAt !== null
                    && $transaction->created_at instanceof Carbon
                    && $expiresAt->lessThan($transaction->created_at)
                ) {
                    throw new MileageValidationException(__('sirsoft-ecommerce::messages.mileage.expiry_before_earned'));
                }

                $fields['expires_at'] = $expiresAt;
            }

            $transaction = $this->ledger->updateAdminFields($transaction, $fields);

            // 만료일 변경 시 소멸 임박 윈도우 캐시 영향 — 사용자 통화 재계산
            if ($touchExpiry) {
                $this->cache->recalculateForUser($transaction->user_id, $transaction->currency);
            }

            $this->logActivity('mileage.adjust', [
                'loggable' => $transaction,
                'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_adjust',
                'description_params' => ['amount' => ecommerce_format_price((int) abs((float) $transaction->amount), $transaction->currency)],
                'properties' => [
                    'user_id' => $transaction->user_id,
                    'currency' => $transaction->currency,
                    'memo_changed' => $touchMemo,
                    'expiry_changed' => $touchExpiry,
                ],
            ]);

            return $transaction;
        });
    }

    /**
     * 만료 lot 소멸 처리 (배치용 — 만료 lot마다 per-item expired 거래 + expired_at)
     *
     * @param  Carbon  $now  기준 시각
     * @param  int|null  $limit  최대 처리 건수
     * @return int 소멸 처리된 lot 수
     */
    public function expireLots(Carbon $now, ?int $limit = null): int
    {
        $lots = $this->ledger->getExpiringLots($now, $limit);
        $affected = [];

        foreach ($lots as $lot) {
            DB::transaction(function () use ($lot, $now, &$affected) {
                $remaining = (float) $lot->remaining_amount;

                // 묶음을 먼저 소멸 표시한 뒤 잔액을 읽는다 — 만료 시각이 지난 묶음은 이미 잔액 합계에서 빠져 있어
                // 「합계 − 소멸액」으로 쓰면 소멸액이 두 번 빠진다. 표시 뒤 합계가 곧 소멸 뒤 잔액이다
                $this->ledger->markExpired($lot, $now);

                $tx = $this->createLedgerTransaction([
                    'user_id' => $lot->user_id,
                    'currency' => $lot->currency,
                    'type' => MileageTransactionTypeEnum::EXPIRED->value,
                    'amount' => -$remaining,
                    'remaining_amount' => 0,
                    'balance_after' => $this->ledger->getBalanceByCurrency($lot->user_id, $lot->currency),
                    'source_transaction_id' => $lot->id,
                    'expired_at' => $now,
                    'description' => __('sirsoft-ecommerce::activity_log.description.mileage_expire', ['amount' => ecommerce_format_price($remaining, $lot->currency)]),
                ]);

                $this->cache->recalculateForUser($lot->user_id, $lot->currency);

                $this->logActivity('mileage.expire', [
                    'loggable' => $tx,
                    'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_expire',
                    'description_params' => ['amount' => ecommerce_format_price((int) $remaining, $lot->currency)],
                    'properties' => ['user_id' => $lot->user_id, 'currency' => $lot->currency],
                ]);

                $this->notifyExpired((int) $lot->user_id, $remaining, (string) $lot->currency, $tx);

                $affected[] = $lot->id;
            });
        }

        return count($affected);
    }

    /**
     * 회원 탈퇴 시 남은 마일리지를 「탈퇴로 소멸」 거래로 기록합니다. (E3 — 거래 행 보존)
     *
     * 예전에는 활동로그만 남기고 원장·잔액 캐시 행을 지워 지급·사용·소멸 경위가 사라졌다. 이제 활성 lot 마다
     * `expired` 거래(`metadata.reason=withdrawal`)를 쓰고 lot 을 소멸시킨 뒤 잔액 캐시를 다시 계산한다(0).
     * 활성 lot 을 잠가 동시 사용·소멸 배치와 겹치지 않게 한다. 두 번째 호출은 활성 lot 이 없어 0건이다.
     *
     * @param  int  $userId  탈퇴 회원 ID
     * @param  string  $reason  사유 (`withdrawal` · `deletion`)
     * @return int 소멸 기록한 lot 수
     */
    public function forfeitForWithdrawal(int $userId, string $reason = 'withdrawal'): int
    {
        return DB::transaction(function () use ($userId, $reason) {
            $now = now();
            $currencies = [];
            $count = 0;

            foreach ($this->ledger->getActiveLotsForUserForUpdate($userId) as $lot) {
                if ((float) $lot->remaining_amount <= 0) {
                    continue;
                }

                $this->expireLotForRemoval($lot, $now, $reason);
                $currencies[$lot->currency] = true;
                $count++;
            }

            foreach (array_keys($currencies) as $currency) {
                $this->cache->recalculateForUser($userId, $currency);
            }

            return $count;
        });
    }

    /**
     * 회원 완전 삭제 시 남은 마일리지를 소멸 기록하고 거래 행의 회원 연결만 끊습니다. (E3)
     *
     * 거래 행은 지우지 않는다 — 주문(`ecommerce_orders.user_id` nullOnDelete)·동의 이력과 같이 기록은 남기고
     * 식별자만 끊는다. 잔액 캐시는 회원 없이 의미가 없는 파생값이라 지운다. 탈퇴를 거친 회원이면 소멸 0건이다.
     *
     * @param  int  $userId  삭제 회원 ID
     * @return void 반환값 없음
     */
    public function detachForUserDeletion(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            $this->forfeitForWithdrawal($userId, 'deletion');
            $this->ledger->detachUser($userId);
            $this->cache->deleteForUser($userId);
        });
    }

    /**
     * FIFO 차감 공통 처리 (사용/관리자 차감)
     *
     * @param  int  $userId  사용자 ID
     * @param  float  $amount  차감액 (통화 소수 자릿수까지 — 클레임 마일리지 결제는 소수 통화를 그대로 차감한다, S9)
     * @param  string  $currency  통화 코드
     * @param  MileageTransactionTypeEnum  $type  거래 유형
     * @param  array  $extra  거래 추가 필드 (order_id/granted_by/memo)
     * @param  int|null  $grantedBy  부여 관리자 ID (활동로그용)
     * @param  string|null  $memo  메모
     * @param  string  $insufficientKey  잔액 부족 예외 메시지 키
     * @return MileageTransaction 생성된 차감 거래
     *
     * @throws MileageValidationException 잔액 부족 시
     */
    private function consumeFifo(
        int $userId,
        float $amount,
        string $currency,
        MileageTransactionTypeEnum $type,
        array $extra,
        ?int $grantedBy,
        ?string $memo,
        string $insufficientKey = 'insufficient_balance',
    ): MileageTransaction {
        return DB::transaction(function () use ($userId, $amount, $currency, $type, $extra, $grantedBy, $insufficientKey) {
            $lots = $this->ledger->getActiveLotsForUpdate($userId, $currency);

            $available = $lots->sum(fn ($lot) => (float) $lot->remaining_amount);
            if ($available < $amount) {
                throw new MileageValidationException(
                    __("sirsoft-ecommerce::exceptions.mileage.{$insufficientKey}")
                );
            }

            $remaining = (float) $amount;
            $firstSource = null;
            foreach ($lots as $lot) {
                if ($remaining <= 0) {
                    break;
                }
                $take = min((float) $lot->remaining_amount, $remaining);
                $this->ledger->decrementRemaining($lot, $take);
                $remaining -= $take;
                $firstSource ??= $lot->id;
            }

            // 지급(adminEarn)은 description 을 채우는데 차감·사용은 비워 두면
            // 회원 마일리지 내역의 「내용」 열이 음수 행에서만 공백이 된다.
            // 활동 로그와 같은 키를 써서 지급/차감 표기를 대칭으로 맞춘다.
            $descriptionKey = $type === MileageTransactionTypeEnum::ADMIN_DEDUCT
                ? 'sirsoft-ecommerce::activity_log.description.mileage_admin_deduct'
                : 'sirsoft-ecommerce::activity_log.description.mileage_use';

            $tx = $this->createLedgerTransaction(array_merge([
                'user_id' => $userId,
                'currency' => $currency,
                'type' => $type->value,
                'amount' => -$amount,
                'remaining_amount' => 0,
                'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency),
                'source_transaction_id' => $firstSource,
                'description' => __($descriptionKey, ['amount' => ecommerce_format_price($amount, $currency)]),
            ], $extra));

            $this->cache->recalculateForUser($userId, $currency);

            $action = $type === MileageTransactionTypeEnum::ADMIN_DEDUCT ? 'mileage.admin_deduct' : 'mileage.use';
            $descKey = $type === MileageTransactionTypeEnum::ADMIN_DEDUCT
                ? 'sirsoft-ecommerce::activity_log.description.mileage_admin_deduct'
                : 'sirsoft-ecommerce::activity_log.description.mileage_use';

            $this->logActivity($action, [
                'loggable' => $tx,
                'description_key' => $descKey,
                'description_params' => ['amount' => ecommerce_format_price($amount, $currency)],
                'properties' => array_merge(['currency' => $currency], $grantedBy !== null ? ['granted_by' => $grantedBy] : []),
            ]);

            return $tx;
        });
    }

    /**
     * 기존 구매 적립 lot 에 목표액 대비 델타만 증액합니다 (방식 A — 적립 내역 한 줄 유지).
     *
     * 상한은 두 겹이다: 부르는 쪽이 가족 한도 안에서 정한 금액, 그리고 적립건을 잠근 뒤 다시 읽은 이 행의
     * 목표와 순액의 차이. 두 확정 요청이 같은 합계를 읽고 각자 증액하는 일을 막는다.
     *
     * @param  Order  $order  주문
     * @param  OrderOption  $option  주문옵션
     * @param  string  $currency  기준 통화
     * @param  float  $amount  가족 한도 안에서 정한 증액분
     * @return MileageTransaction|null 증액된 적립건 (대상 없으면 null)
     */
    private function applyDeltaToExistingEarnLot(Order $order, OrderOption $option, string $currency, float $amount): ?MileageTransaction
    {
        return DB::transaction(function () use ($order, $option, $currency, $amount) {
            $existingLot = $this->ledger->findEarnLotForOptionForUpdate($option->id);

            if ($existingLot === null) {
                return null;
            }

            $delta = min($amount, $this->earnStates([(int) $order->id], true)[(int) $option->id]['payable'] ?? 0.0);

            if ($delta <= 0) {
                return $existingLot;
            }

            $this->ledger->incrementEarnLotAmount($existingLot, $delta);

            $this->cache->recalculateForUser($order->user_id, $currency);
            $this->cache->recalculatePending($order->user_id, $currency);

            // 장부 훅 — 적립 증액도 잔액 변동이다(증액분만큼)
            $this->announceBalanceChange($existingLot, $delta, (float) $this->ledger->getBalanceByCurrency((int) $order->user_id, $currency));

            $this->logActivity('mileage.earn', [
                'loggable' => $existingLot,
                'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_earn',
                'description_params' => ['amount' => ecommerce_format_price((int) $delta, $currency)],
                'properties' => ['order_id' => $order->id, 'order_option_id' => $option->id, 'currency' => $currency, 'delta' => (int) $delta],
            ]);

            $this->forfeitIfWithdrawn($existingLot);

            return $existingLot;
        });
    }

    // 적립 회수 계산(`recoverPoints()`)은 제거했다 — `cancelEarnForOption()` 이 유일한 호출부였고
    // 그 메서드가 더 이상 회수하지 않는다(운영 결정 2026-09-23). 되살릴 일이 생기면 git 이력에서
    // 꺼낸다. 남겨 두면 「자기 lot 잔여 → 타 lot FIFO」 라는 잠식 규칙이 호출부 없이 살아 있어,
    // 다음에 회수를 되살리는 사람이 같은 결함을 그대로 다시 켜게 된다.

    /**
     * 적립 만료일을 설정값 기준으로 계산합니다.
     *
     * @return Carbon|null 만료일 (유효기간 비활성 시 null)
     */
    private function resolveEarnExpiry(): ?Carbon
    {
        if (! (bool) $this->settings->getSetting('mileage.expiry_enabled', true)) {
            return null;
        }

        $days = (int) $this->settings->getSetting('mileage.expiry_days', 365);

        return now()->addDays($days);
    }

    /**
     * 관리자 지급 만료일을 계산합니다.
     *
     * @param  MileageAdminEarnDto  $dto  지급 DTO
     * @return Carbon|null 만료일
     */
    private function resolveAdminEarnExpiry(MileageAdminEarnDto $dto): ?Carbon
    {
        if ($dto->expiresAt !== null) {
            return $this->parseAdminExpiryInput($dto->expiresAt);
        }

        if (! $dto->useDefaultExpiry) {
            return null;
        }

        return $this->resolveEarnExpiry();
    }

    /**
     * 관리자가 입력한 만료일을 UTC 시각으로 해석합니다. (수동 지급·적립건 편집 공용)
     *
     * 날짜만(`YYYY-MM-DD`) 오면 **사이트 기준 그날 23:59:59** 에 만료되게 한다 — 쿠폰 유효기간과 같은 기준이고,
     * 수정 모달이 같은 사이트 날짜(`expires_at_date`)로 다시 보여 주므로 저장을 반복해도 날짜가 밀리지 않는다.
     * 시각이 함께 오면 그 시각을 사이트 시간대 벽시계로 읽는다.
     *
     * @param  string  $value  입력값 (YYYY-MM-DD 또는 날짜+시각)
     * @return Carbon UTC 만료 시각
     */
    private function parseAdminExpiryInput(string $value): Carbon
    {
        $value = trim($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? TimezoneHelper::fromSiteDateEndOfDay($value)
            : TimezoneHelper::fromSiteDateTime($value);
    }

    /**
     * 통화별 최대 사용 한도를 계산합니다 (percent / fixed).
     *
     * @param  array  $rule  통화 규칙
     * @param  int  $paymentAmount  결제 금액
     * @return int 최대 사용 한도
     */
    private function resolveMaxUseLimit(array $rule, int $paymentAmount): int
    {
        $type = $rule['max_use_type'] ?? 'percent';

        if ($type === 'percent') {
            $percent = (float) ($rule['max_use_percent'] ?? 100);

            return (int) floor($paymentAmount * $percent / 100);
        }

        return (int) ($rule['max_use_value'] ?? PHP_INT_MAX);
    }

    /**
     * 실제로 사용 가능한 최대 금액을 계산합니다 (한도 · 결제금액 · 사용단위 반영).
     *
     * 잔액은 반영하지 않습니다 — 정책상 허용 한도이며, 잔액 부족은 별도 사유로 구분됩니다.
     *
     * @param  array  $rule  통화 규칙
     * @param  int  $paymentAmount  결제 금액 (마일리지 차감 전)
     * @return int 정책상 사용 가능한 최대 금액
     */
    private function resolveAllowedUseAmount(array $rule, int $paymentAmount): int
    {
        $allowed = min($this->resolveMaxUseLimit($rule, $paymentAmount), $paymentAmount);

        $unit = (int) ($rule['use_unit'] ?? 1);
        if ($unit > 1) {
            $allowed = intdiv($allowed, $unit) * $unit;
        }

        return max(0, $allowed);
    }

    /**
     * 통화 규칙을 조회합니다.
     *
     * @param  string  $currency  통화 코드
     * @return array 통화 규칙
     */
    private function currencyRule(string $currency): array
    {
        $rules = (array) $this->settings->getSetting('mileage.currency_rules', []);

        foreach ($rules as $rule) {
            if (($rule['currency_code'] ?? null) === $currency) {
                return $rule;
            }
        }

        return $rules[0] ?? [];
    }

    /**
     * 기본 통화 적립의 절사 기준을 돌려줍니다 — 주문 전 화면이 적립 예정액을 줄로 나눌 때 쓴다.
     *
     * @return array{unit: string, method: string} 절사 기준
     */
    public function earnRounding(): array
    {
        return MileageRounding::normalize($this->currencyRule($this->defaultCurrency()));
    }

    /**
     * 기본 통화를 반환합니다.
     *
     * @return string 기본 통화 코드
     */
    private function defaultCurrency(): string
    {
        $rules = (array) $this->settings->getSetting('mileage.currency_rules', []);

        return $rules[0]['currency_code'] ?? 'KRW';
    }

    /**
     * 마일리지 기능이 켜져 있는지 반환합니다.
     *
     * 꺼져 있으면 화면이 마일리지 칸을 모두 숨긴다 — 주문에서 쓰는 쪽도 같은 기준이어야 한다.
     *
     * @return bool 켜져 있으면 true
     */
    public function isMileageEnabled(): bool
    {
        return (bool) $this->settings->getSetting('mileage.enabled', false);
    }

    /**
     * 마일리지 사용이 가능한지 여부를 반환합니다.
     *
     * 기본 통화(base_currency)에 대한 마일리지 통화별 사용 단위 규칙이 설정되어 있지 않으면
     * 마일리지 사용을 허용하지 않는다(정책). 마일리지는 base_currency 기준으로 사용/정산되므로
     * base 규칙이 없으면 사용 단위·최소 사용액·한도를 알 수 없어 사용 자체가 불가하다.
     *
     * @return bool 기본 통화 마일리지 사용 규칙이 설정되어 있으면 true
     */
    public function isMileageUsable(): bool
    {
        $rules = (array) $this->settings->getSetting('mileage.currency_rules', []);
        if ($rules === []) {
            return false;
        }

        $base = $this->settings->getSetting('language_currency.default_currency', null)
            ?? ($rules[0]['currency_code'] ?? null);

        if (! is_string($base) || $base === '') {
            return false;
        }

        foreach ($rules as $rule) {
            if (($rule['currency_code'] ?? null) === $base) {
                return true;
            }
        }

        return false;
    }

    /**
     * 주문의 마일리지 정산 통화(기본화폐 base_currency)를 반환합니다.
     *
     * 마일리지는 주문서/PG 정산과 동일하게 base_currency 기준으로 적립·사용·복원된다.
     * 유저가 선택한 표시통화(order_currency/X-Currency)와 무관하다 — 표시통화는 화면 환산 전용.
     * 주문 통화 스냅샷의 base_currency 를 우선 사용하고, 없으면 마일리지 설정의 기본 통화로 폴백.
     *
     * @param  Order  $order  주문
     * @return string 기준통화 코드
     */
    public function baseCurrencyForOrder(Order $order): string
    {
        $snapshot = $order->currency_snapshot ?? [];

        return $snapshot['base_currency'] ?? $this->defaultCurrency();
    }

    /**
     * 거래가 환불 현금분 지급(refund_credit) lot 인지 판정합니다.
     *
     * @param  MileageTransaction  $lot  거래
     * @return bool 환불 지급 lot 이면 true
     */
    private function isRefundCredit(MileageTransaction $lot): bool
    {
        $type = $lot->type instanceof MileageTransactionTypeEnum
            ? $lot->type
            : MileageTransactionTypeEnum::tryFrom((string) $lot->type);

        return $type === MileageTransactionTypeEnum::REFUND_CREDIT;
    }

    /**
     * 클레임 추가결제를 마일리지로 결제합니다. (FIFO 차감, claim_payment_id 멱등 축)
     *
     * 주문 시 사용(`ORDER_USE`)과 같은 거래 유형을 쓰되 `claim_payment_id` 로 결제 건에 묶는다 —
     * 결제에 쓴 마일리지는 주문 사용과 성격이 같아 분류·배지를 그대로 공유하므로 별도 유형을 두지 않는다.
     *
     * 멱등은 **이 메서드가 스스로 지킨다**(validate P2 10). 결제 건 행을 잠근 트랜잭션
     * 안에서 같은 결제 건의 사용 거래가 있는지 다시 보고, 있으면 그 거래를 돌려준다. 호출부
     * (`ClaimPaymentService::payWithMileage()`)도 잠그지만, 그 계약에만 기대면 잠그지 않는 새
     * 호출부 하나가 같은 결제 건으로 두 번 차감한다.
     *
     * @param  int  $userId  사용자 ID
     * @param  float  $amount  차감액 (결제 통화의 소수 자릿수까지)
     * @param  string  $currency  통화 코드
     * @param  ClaimPayment  $payment  클레임 추가결제 건
     * @return MileageTransaction 생성된(또는 이미 있던) 사용 거래 (음수)
     *
     * @throws MileageValidationException 잔액 부족 시
     */
    public function deductForClaimPayment(int $userId, float $amount, string $currency, ClaimPayment $payment): MileageTransaction
    {
        return DB::transaction(function () use ($userId, $amount, $currency, $payment) {
            $this->claimPaymentRepository->findForUpdate((int) $payment->id);

            $existing = $this->ledger->findUsageForClaimPayment((int) $payment->id);

            if ($existing !== null) {
                return $existing;
            }

            return $this->consumeFifo(
                $userId,
                $amount,
                $currency,
                MileageTransactionTypeEnum::ORDER_USE,
                ['order_id' => $payment->order_id, 'claim_payment_id' => $payment->id],
                null,
                null,
            );
        });
    }

    /**
     * 클레임 추가결제의 마일리지를 환급합니다. (철회·반려 전액 환급 / 재발송지 수정 차액 부분 환급)
     *
     * 환급 누적이 결제액을 넘지 않도록 같은 결제 건의 기환급액(`sumRestoredForClaimPayment`)을
     * 상한으로 삼는다 — 전액 환급을 두 번 부르면 두 번째는 0 이 되어 아무 일도 하지 않는다(멱등).
     * 환급 lot 은 원본 만료를 승계하지 않고 신규 발행한다(취소 복원과 같은 정책).
     *
     * 「기환급액 확인 → 환급 거래 생성」은 **결제 건 행을 잠근 트랜잭션 안**에서 한다
     * (validate P2 10). 잠금 없이 두 요청(철회와 차액 정산 등)이 같은 기환급액을 읽으면
     * 둘 다 상한 안이라고 판단해 각자 lot 을 발행한다 — 낸 마일리지보다 더 돌려준다.
     *
     * @param  int  $userId  사용자 ID
     * @param  float  $amount  환급액
     * @param  string  $currency  통화 코드
     * @param  ClaimPayment  $payment  클레임 추가결제 건
     * @return MileageTransaction|null 환급 거래 (환급할 몫이 없으면 null)
     */
    public function restoreForClaimPayment(int $userId, float $amount, string $currency, ClaimPayment $payment): ?MileageTransaction
    {
        return DB::transaction(fn () => $this->restoreForClaimPaymentLocked($userId, $amount, $currency, $payment));
    }

    /**
     * 결제 건 행을 잠근 채 클레임 추가결제 마일리지를 환급합니다. (`restoreForClaimPayment()` 본체)
     *
     * @param  int  $userId  사용자 ID
     * @param  float  $amount  환급액
     * @param  string  $currency  통화 코드
     * @param  ClaimPayment  $payment  클레임 추가결제 건
     * @return MileageTransaction|null 환급 거래 (환급할 몫이 없으면 null)
     */
    private function restoreForClaimPaymentLocked(int $userId, float $amount, string $currency, ClaimPayment $payment): ?MileageTransaction
    {
        // 상한의 근거(`points_amount`)도 잠근 행에서 읽는다 — 호출부가 들고 온 모델은 낡았을 수 있다.
        $locked = $this->claimPaymentRepository->findForUpdate((int) $payment->id) ?? $payment;

        $alreadyRestored = $this->ledger->sumRestoredForClaimPayment((int) $payment->id);
        $restorable = min($amount, max(0.0, (float) $locked->points_amount - $alreadyRestored));

        if ($restorable <= 0) {
            return null;
        }

        $expiresAt = $this->resolveEarnExpiry();

        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $currency,
            'type' => MileageTransactionTypeEnum::REFUND_RESTORE->value,
            'amount' => $restorable,
            'remaining_amount' => $restorable,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $restorable,
            'order_id' => $payment->order_id,
            'claim_payment_id' => $payment->id,
            'expires_at' => $expiresAt,
            'description' => __('sirsoft-ecommerce::activity_log.description.mileage_restore', ['amount' => ecommerce_format_price($restorable, $currency)]),
        ]);

        $this->cache->recalculateForUser($userId, $currency);

        $this->logActivity('mileage.restore', [
            'loggable' => $tx,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_restore',
            'description_params' => ['amount' => ecommerce_format_price((int) $restorable, $currency)],
            'properties' => ['order_id' => $payment->order_id, 'claim_payment_id' => $payment->id, 'currency' => $currency],
        ]);

        $this->forfeitIfWithdrawn($tx);

        $this->notifyRestored($userId, (float) $tx->amount, $currency, 'claim_payment', $tx);

        return $tx;
    }

    // ─────────────────────────────────────────────────────────────────────────────
    // 개인결제 (D13 적립 · D14 사용) — 주문 경로(earnForOrderOption 등)와 섞지 않는 전용 경로
    // ─────────────────────────────────────────────────────────────────────────────

    /**
     * 개인결제 기본 적립 마일리지를 계산합니다. (작성 화면 기본값)
     *
     * 사이트 기본 적립률(`default_earn_rate`)과 기본 통화 규칙의 반올림 단위·방식을 쓴다 — 주문 적립과 같은 계산식이다.
     * 마일리지가 꺼져 있으면 0 이다.
     *
     * @param  float  $amount  요청 금액
     * @return int 기본 적립 마일리지
     */
    public function previewPersonalPaymentEarn(float $amount): int
    {
        if (! (bool) $this->settings->getSetting('mileage.enabled', false) || $amount <= 0) {
            return 0;
        }

        $rate = (float) $this->settings->getSetting('mileage.default_earn_rate', 0);
        $rule = $this->currencyRule($this->defaultCurrency());

        // audit:allow service-config-value-clamp 100 은 백분율 환산 상수이고 max(0, …) 는 음수 방지다 — 적립률 설정을 다시 깎지 않는다
        return max(0, MileageRounding::applyRule($amount * $rate / 100, $rule));
    }

    /**
     * 개인결제 마일리지 사용 한도(안내값)를 반환합니다. (결제 화면)
     *
     * 주문서의 한도 계산(`getMaxUsable`)을 요청 금액 기준으로 그대로 쓴다 — 개인결제에는 상품 합계가 없으므로
     * 「사용 가능 최소 상품 합계」는 요청 금액을 상품 합계로 본다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $amount  요청 금액
     * @return array{balance: int, max_usable: int, min_use: int, use_unit: int} 사용 정책
     */
    public function personalPaymentUsage(int $userId, int $amount): array
    {
        $currency = $this->defaultCurrency();
        $rule = $this->currencyRule($currency);

        return [
            'balance' => (int) floor($this->ledger->getBalanceByCurrency($userId, $currency)),
            'max_usable' => $this->getMaxUsable($userId, $amount, $currency, $amount),
            'min_use' => (int) ($rule['min_use_amount'] ?? 0),
            'use_unit' => (int) ($rule['use_unit'] ?? 1),
        ];
    }

    /**
     * 개인결제 결제 시작 때 사용 마일리지를 차감해 보류합니다. (`personal_payment_use`)
     *
     * 주문의 「주문 시 차감」과 같은 순서다 — 결제창을 연 동안 같은 잔액을 다른 곳에 또 쓰지 못하게 먼저 뺀다.
     * 결제창 닫힘·실패·만료·취소는 `restoreForPersonalPayment()` 가 같은 양을 돌려준다.
     *
     * @param  int  $userId  회원 ID
     * @param  int  $amount  사용 마일리지
     * @param  PersonalPayment  $payment  개인결제
     * @param  int  $attemptId  거래(시도) ID
     * @return MileageTransaction 사용 거래 (음수)
     *
     * @throws MileageValidationException 잔액 부족·규칙 위반 시
     */
    public function deductForPersonalPayment(int $userId, int $amount, PersonalPayment $payment, int $attemptId): MileageTransaction
    {
        $currency = $this->defaultCurrency();
        $this->validateUsage($userId, $amount, (int) round((float) $payment->amount), $currency, (int) round((float) $payment->amount));

        $tx = $this->consumeFifo(
            $userId,
            $amount,
            $currency,
            MileageTransactionTypeEnum::PERSONAL_PAYMENT_USE,
            [
                'personal_payment_id' => $payment->id,
                'description' => __('sirsoft-ecommerce::activity_log.description.mileage_personal_payment_use', [
                    'number' => $payment->payment_number,
                    'amount' => ecommerce_format_price($amount, $currency),
                ]),
                'metadata' => ['personal_payment_transaction_id' => $attemptId],
            ],
            null,
            null,
        );

        return $tx;
    }

    /**
     * 개인결제에 보류·사용한 마일리지를 돌려줍니다. (`personal_payment_use_restore`)
     *
     * 돌려줄 수 있는 양은 「이 건의 사용 합계 − 이미 돌려준 합계」를 넘지 않는다(멱등 상한). 환불로 돌려주는 경우는
     * 환불 행 id 를 함께 받아 환불 한 건에 한 번만 기록한다.
     *
     * @param  int  $userId  회원 ID
     * @param  float  $amount  돌려줄 양
     * @param  PersonalPayment  $payment  개인결제
     * @param  int|null  $refundId  환불 행 ID (환불 복원일 때)
     * @param  string  $reason  사유 코드 (window_closed·failed·expired·cancelled·refund·void)
     * @return MileageTransaction|null 복원 거래 (돌려줄 몫이 없으면 null)
     */
    public function restoreForPersonalPayment(int $userId, float $amount, PersonalPayment $payment, ?int $refundId, string $reason): ?MileageTransaction
    {
        return DB::transaction(function () use ($userId, $amount, $payment, $refundId, $reason) {
            $locked = $this->personalPaymentRepository->findForUpdate((int) $payment->id) ?? $payment;

            if ($refundId !== null && $this->ledger->existsForPersonalPaymentRefund($refundId, MileageTransactionTypeEnum::PERSONAL_PAYMENT_USE_RESTORE->value)) {
                return null;
            }

            $used = $this->ledger->sumAbsForPersonalPayment((int) $payment->id, MileageTransactionTypeEnum::PERSONAL_PAYMENT_USE->value);
            $restored = $this->ledger->sumAbsForPersonalPayment((int) $payment->id, MileageTransactionTypeEnum::PERSONAL_PAYMENT_USE_RESTORE->value);
            // audit:allow service-config-value-clamp 2 는 소수 자릿수(round 정밀도)다 — 복원액을 쓴 몫(사용−기복원) 안으로 묶을 뿐 설정 한계값 재클램프가 아니다
            $restorable = round(min($amount, max(0.0, $used - $restored)), 2);

            if ($restorable <= 0) {
                return null;
            }

            $currency = $this->defaultCurrency();

            $tx = $this->createLedgerTransaction([
                'user_id' => $userId,
                'currency' => $currency,
                'type' => MileageTransactionTypeEnum::PERSONAL_PAYMENT_USE_RESTORE->value,
                'amount' => $restorable,
                'remaining_amount' => $restorable,
                'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $restorable,
                'personal_payment_id' => $payment->id,
                'personal_payment_refund_id' => $refundId,
                'expires_at' => $this->resolveEarnExpiry(),
                'description' => __('sirsoft-ecommerce::activity_log.description.mileage_personal_payment_restore', [
                    'number' => $payment->payment_number,
                    'amount' => ecommerce_format_price($restorable, $currency),
                ]),
                'metadata' => ['reason' => $reason],
            ]);

            $this->cache->recalculateForUser($userId, $currency);

            $this->logActivity('mileage.restore', [
                'loggable' => $tx,
                'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_restore',
                'description_params' => ['amount' => ecommerce_format_price($restorable, $currency)],
                'properties' => ['personal_payment_id' => $payment->id, 'reason' => $reason, 'currency' => $currency],
            ]);

            // 결제가 되지 않은 시도의 보류를 푼 것(창 닫힘·실패·만료·결제 전 취소·이중 승인 취소)은 「사용」이 아니다 —
            // `mileage_used_amount` 를 순 사용(보류 중 + 결제에 쓴 몫)으로 되돌린다. 환불 복원은 결제에 쓴 몫을 돌려준 것이라
            // 사용액은 그대로 두고 `mileage_use_restored_amount` 에 쌓는다(환불 서비스). 상세·목록·내보내기가 이 순 사용을 쓴다.
            if ($refundId === null) {
                $this->personalPaymentRepository->update($payment, [
                    // audit:allow service-config-value-clamp 0 은 음수 방지, 2 는 소수 자릿수다 — 설정 한계값 재클램프가 아니다
                    'mileage_used_amount' => round(max(0.0, (float) $locked->mileage_used_amount - $restorable), 2),
                ]);
            }

            $this->forfeitIfWithdrawn($tx);

            if ($reason === 'refund') {
                $this->notifyRestored($userId, (float) $tx->amount, $currency, 'personal_payment', $tx);
            }

            return $tx;
        });
    }

    /**
     * 개인결제 결제 완료 때 운영자가 정한 마일리지를 적립합니다. (`personal_payment_earn`, 건당 1회)
     *
     * 적립 제외: 사이트 설정 `no_earn_payment_methods` 의 수단으로 결제했거나, `no_earn_when_points_used` 가 켜져 있는데
     * 마일리지를 썼으면 적립하지 않고 사유를 돌려준다(주문과 같은 규칙). 구매확정 뒤 적립(`earn_trigger`)은 상품·구매확정이 없는
     * 개인결제에 적용하지 않는다 — 결제 완료 즉시 적립한다.
     *
     * @param  PersonalPayment  $payment  결제 완료 개인결제
     * @param  string  $paymentMethod  실제 결제수단
     * @param  float  $mileageUsed  이 결제에 쓴 마일리지
     * @return array{transaction: ?MileageTransaction, skipped_reason: ?string} 적립 결과
     */
    public function earnForPersonalPayment(PersonalPayment $payment, string $paymentMethod, float $mileageUsed): array
    {
        $userId = $payment->user_id;
        $target = round((float) $payment->mileage_earn_amount, 2);

        if ($userId === null || $target <= 0 || ! (bool) $this->settings->getSetting('mileage.enabled', false)) {
            return ['transaction' => null, 'skipped_reason' => null];
        }

        $noEarnMethods = (array) $this->settings->getSetting('mileage.no_earn_payment_methods', []);
        if (in_array($paymentMethod, $noEarnMethods, true)) {
            return ['transaction' => null, 'skipped_reason' => 'no_earn_payment_method'];
        }

        if ($mileageUsed > 0 && (bool) $this->settings->getSetting('mileage.no_earn_when_points_used', false)) {
            return ['transaction' => null, 'skipped_reason' => 'points_used'];
        }

        $tx = DB::transaction(function () use ($payment, $userId, $target) {
            $this->personalPaymentRepository->findForUpdate((int) $payment->id);

            if ($this->ledger->sumAbsForPersonalPayment((int) $payment->id, MileageTransactionTypeEnum::PERSONAL_PAYMENT_EARN->value) > 0) {
                return null;
            }

            $currency = $this->defaultCurrency();
            $description = __('sirsoft-ecommerce::activity_log.description.mileage_personal_payment_earn', [
                'number' => $payment->payment_number,
                'amount' => ecommerce_format_price($target, $currency),
            ]);

            $tx = $this->createLedgerTransaction([
                'user_id' => $userId,
                'currency' => $currency,
                'type' => MileageTransactionTypeEnum::PERSONAL_PAYMENT_EARN->value,
                'amount' => $target,
                'remaining_amount' => $target,
                'balance_after' => $this->ledger->getBalanceByCurrency($userId, $currency) + $target,
                'personal_payment_id' => $payment->id,
                'expires_at' => $this->resolveEarnExpiry(),
                'description' => $description,
            ]);

            $this->cache->recalculateForUser($userId, $currency);

            $this->logActivity('mileage.earn', [
                'loggable' => $tx,
                'description_key' => 'sirsoft-ecommerce::activity_log.description.mileage_personal_payment_earn',
                'description_params' => ['number' => $payment->payment_number, 'amount' => ecommerce_format_price($target, $currency)],
                'properties' => ['personal_payment_id' => $payment->id, 'currency' => $currency],
            ]);

            $this->forfeitIfWithdrawn($tx);

            return $tx;
        });

        if ($tx !== null) {
            $this->notifyEarned($userId, (float) $tx->amount, (string) $tx->currency, 'personal_payment', $tx);
        }

        return ['transaction' => $tx, 'skipped_reason' => null];
    }

    /**
     * 개인결제 환불 비율만큼 적립 마일리지를 회수합니다. (`personal_payment_earn_cancel`, 환불 행당 1회)
     *
     * 회수 목표 = floor(적립액 × 누적 환불액 / 결제액) − 이미 회수한 양. 회원 잔액이 모자라면 남은 잔액까지만 회수하고
     * 모자란 양은 결과의 `shortfall` 로 돌려준다(잔액을 음수로 만들지 않는다 — 부록 C-2).
     *
     * @param  PersonalPayment  $payment  개인결제 (누적 환불액이 이번 환불까지 반영된 상태)
     * @param  int  $refundId  환불 행 ID
     * @return array{reclaimed: float, shortfall: float} 회수 결과
     */
    public function cancelEarnForPersonalPayment(PersonalPayment $payment, int $refundId): array
    {
        $userId = $payment->user_id;
        if ($userId === null) {
            return ['reclaimed' => 0.0, 'shortfall' => 0.0];
        }

        return DB::transaction(function () use ($payment, $userId, $refundId) {
            $locked = $this->personalPaymentRepository->findForUpdate((int) $payment->id) ?? $payment;

            if ($this->ledger->existsForPersonalPaymentRefund($refundId, MileageTransactionTypeEnum::PERSONAL_PAYMENT_EARN_CANCEL->value)) {
                return ['reclaimed' => 0.0, 'shortfall' => 0.0];
            }

            $earned = $this->ledger->sumAbsForPersonalPayment((int) $payment->id, MileageTransactionTypeEnum::PERSONAL_PAYMENT_EARN->value);
            $reclaimed = $this->ledger->sumAbsForPersonalPayment((int) $payment->id, MileageTransactionTypeEnum::PERSONAL_PAYMENT_EARN_CANCEL->value);
            $paid = (float) $locked->paid_amount;

            if ($earned <= 0 || $paid <= 0) {
                return ['reclaimed' => 0.0, 'shortfall' => 0.0];
            }

            $ratio = min(1.0, (float) $locked->refunded_amount / $paid);
            $target = $ratio >= 1.0 ? $earned : floor($earned * $ratio);
            $toReclaim = round(max(0.0, $target - $reclaimed), 2);

            if ($toReclaim <= 0) {
                return ['reclaimed' => 0.0, 'shortfall' => 0.0];
            }

            $currency = $this->defaultCurrency();
            $available = (float) $this->ledger->getBalanceByCurrency($userId, $currency);
            $take = round(min($toReclaim, max(0.0, $available)), 2);
            $shortfall = round($toReclaim - $take, 2);

            if ($take > 0) {
                $this->consumeFifo(
                    $userId,
                    $take,
                    $currency,
                    MileageTransactionTypeEnum::PERSONAL_PAYMENT_EARN_CANCEL,
                    [
                        'personal_payment_id' => $payment->id,
                        'personal_payment_refund_id' => $refundId,
                        'description' => __('sirsoft-ecommerce::activity_log.description.mileage_personal_payment_earn_cancel', [
                            'number' => $payment->payment_number,
                            'amount' => ecommerce_format_price($take, $currency),
                        ]),
                        'metadata' => $shortfall > 0 ? ['shortfall' => $shortfall] : null,
                    ],
                    null,
                    null,
                );
            }

            return ['reclaimed' => $take, 'shortfall' => $shortfall];
        });
    }

    /**
     * 개인결제 건의 마일리지 거래를 반환합니다. (관리자 상세)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return \Illuminate\Support\Collection<int, MileageTransaction> 거래 목록
     */
    public function personalPaymentLedger(PersonalPayment $payment): \Illuminate\Support\Collection
    {
        return $this->ledger->listForPersonalPayment((int) $payment->id);
    }

    /**
     * 이 주문상품 줄의 남은 적립 예정을 반환합니다. (지급과 같은 계산)
     *
     * 취소·반품완료·교환완료(원 행)는 0, 이미 적립한 상품에서 나뉜 조각과 교환품은 묶음이 받은 만큼 뺀다.
     * 목록에서는 줄마다 부르지 말고 `earnStates()` 로 한 번에 구한다.
     *
     * @param  OrderOption  $option  주문상품 줄
     * @return array{payable: float, allocated: float, root: int} 남은 적립 (`allocated` 가 표시 금액)
     */
    public function earnStateOf(OrderOption $option): array
    {
        $states = $option->exists && $option->order_id
            ? $this->earnStates([(int) $option->order_id])
            : EarnFamilyCalculator::evaluate([$option], []);

        return $states[(int) $option->id] ?? ['payable' => 0.0, 'allocated' => 0.0, 'root' => (int) $option->id];
    }

    /**
     * 주문 합계 적립을 실제 기준으로 셉니다 (교환품 적립과 같은 기준).
     *
     * 저장 목표액(`orders.total_earned_points_amount`)은 줄 목표액 합이라 클레임 뒤에도 반품 줄·교환 원 행·교환품 줄을 모두
     * 세었다(주문 B: 470P, 실제 335P). 「적립 완료」 는 그 주문의 구매 적립 거래 합, 「남은 적립 예정」 은 줄마다
     * 남은 적립(`EarnFamilyCalculator`)의 합이다 — 구매확정이 끝난 주문은 예정이 0 이 된다.
     *
     * @param  Order  $order  주문
     * @return array{done: float, remaining: float} 적립 완료 · 남은 적립 예정
     */
    public function orderEarnSummary(Order $order): array
    {
        $options = $order->relationLoaded('options') ? $order->options : $order->options()->get();
        $earnedByOption = $order->id ? $this->ledger->sumPurchaseEarnedByOptionForOrder((int) $order->id) : [];

        return $this->summarizeEarn($options, $earnedByOption);
    }

    /**
     * 여러 주문의 합계 적립을 한 번에 셉니다 — 주문 목록이 행마다 원장·상품 줄을 읽지 않게(Q13, 목록 N+1 방지).
     *
     * 원장 2회(지급 합·순액) + 상품 줄 1회로 끝난다.
     *
     * @param  iterable<Order>  $orders  주문들
     * @return array<int, array{done: float, remaining: float}> 주문 ID → 적립 완료 · 남은 적립 예정
     */
    public function orderEarnSummaries(iterable $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            if ($order instanceof Order && $order->id) {
                $ids[] = (int) $order->id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $earned = $this->ledger->sumPurchaseEarnedByOptionForOrders($ids);
        $options = $this->orderOptionRepository->getByOrderIds($ids);
        $net = $this->netEarnedOf($options);
        $optionsByOrder = $options->groupBy('order_id');

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $this->summarizeEarn($optionsByOrder->get($id, collect()), $earned[$id] ?? [], $net);
        }

        return $result;
    }

    /**
     * 상품 줄과 줄별 구매 적립으로 합계 적립을 만듭니다.
     *
     * @param  iterable<OrderOption>  $options  주문 상품 줄
     * @param  array<int, float>  $earnedByOption  주문옵션 ID → 구매 적립 총액
     * @param  array<int, float>|null  $netByOption  주문옵션 ID → 구매 적립 순액 (null 이면 조회)
     * @return array{done: float, remaining: float} 적립 완료 · 남은 적립 예정
     */
    private function summarizeEarn(iterable $options, array $earnedByOption, ?array $netByOption = null): array
    {
        $remaining = (float) array_sum(array_column(EarnFamilyCalculator::evaluate($options, $netByOption ?? $this->netEarnedOf($options)), 'allocated'));

        return ['done' => (float) array_sum($earnedByOption), 'remaining' => $remaining];
    }

    /**
     * 교환 후속 행의 원 행 사슬이 이미 받은 구매 적립 합을 화면용으로 돌려줍니다. (D22)
     *
     * 적립 계산(`earnForOrderOption`)과 같은 기준으로 「적립 예정」을 말해야 한다 — 표시만 목표액을 읽으면
     * 확정해도 적립되지 않는 교환품 줄에 「적립 예정」이 남는다.
     *
     * @param  OrderOption  $option  주문상품 행
     * @return float 원 행 사슬의 기적립 합 (교환 후속 행이 아니면 0)
     */
    public function exchangeChainEarnedPoints(OrderOption $option): float
    {
        return $option->isExchanged() ? $this->earnedByExchangeSource($option) : 0.0;
    }

    /**
     * 교환 후속 행이 거슬러 오르는 원 행들이 이미 받은 구매 적립을 합산합니다. (S1)
     *
     * 교환 후속 행은 원 행을 복제해 적립 예정액을 그대로 갖는다. 적립 멱등은 주문상품 행 단위라, 원 상품이 이미
     * 적립된 뒤 교환품이 배송완료되면 같은 구매에 한 번 더 적립됐다. 원 행이 분할 조각이면 적립 거래는 분할 전
     * 부모 행에 붙어 있다 — 부모가 자기 목표(남은 수량 몫)보다 더 받은 만큼을 그 조각의 기적립으로 본다.
     * 교환이 거듭되면 사슬을 따라 오른다(최대 5단).
     *
     * @param  OrderOption  $option  적립 대상 행
     * @return float 원 행 사슬의 기적립 합 (교환 후속 행이 아니면 0)
     */
    private function earnedByExchangeSource(OrderOption $option): float
    {
        $total = 0.0;
        $current = $option;

        for ($depth = 0; $depth < 5 && $current->isExchanged(); $depth++) {
            $source = $current->sourceOption;
            if ($source === null) {
                break;
            }

            $total += $this->ledger->sumPurchaseEarnedForOption((int) $source->id);

            $parent = ($source->parent_option_id && (int) $source->parent_option_id !== (int) $source->id)
                ? $source->parentOption
                : null;
            if ($parent !== null) {
                $total += max(0.0, $this->ledger->sumPurchaseEarnedForOption((int) $parent->id) - (float) $parent->subtotal_earned_points_amount);
            }

            $current = $source;
        }

        return $total;
    }

    /**
     * 탈퇴한 회원에게 막 지급된 lot 을 그 자리에서 소멸 기록합니다. (Q18)
     *
     * 탈퇴 뒤에도 진행 중이던 주문의 적립·환불 반환이 도착할 수 있다. 탈퇴 회원은 마일리지를 쓸 수 없으므로
     * 지급하지 않되, 「왜 지급되지 않았나」 의 근거가 장부에 남도록 원래 거래 행은 그대로 기록하고 바로
     * 「탈퇴로 소멸」 거래로 0 을 만든다(같은 트랜잭션).
     *
     * @param  MileageTransaction  $lot  방금 지급·증액한 lot
     * @return void 반환값 없음
     */
    private function forfeitIfWithdrawn(MileageTransaction $lot): void
    {
        if ($lot->user_id === null || ! $this->isWithdrawnUser((int) $lot->user_id)) {
            return;
        }

        $lot->refresh();
        if ((float) $lot->remaining_amount <= 0) {
            return;
        }

        $this->expireLotForRemoval($lot, now(), 'withdrawal');
        $this->cache->recalculateForUser((int) $lot->user_id, $lot->currency);
    }

    /**
     * 회원이 탈퇴 상태인지 판정합니다.
     *
     * @param  int  $userId  회원 ID
     * @return bool 탈퇴 상태면 true
     */
    private function isWithdrawnUser(int $userId): bool
    {
        $user = $this->userRepository->findById($userId);

        return $user !== null && $user->status === UserStatus::Withdrawn->value;
    }

    /**
     * lot 하나를 탈퇴·삭제 사유로 소멸 기록합니다. (원장 행 + lot 소멸 + 활동로그)
     *
     * 정기 소멸(`expireLots`)과 같은 모양의 `expired` 거래를 쓰고, 사유는 `metadata.reason` 과 설명이 가른다(Q19 —
     * 유형을 늘리지 않는다). 잔액 캐시 재계산은 호출자가 통화별로 한 번 한다.
     *
     * @param  MileageTransaction  $lot  소멸할 lot
     * @param  Carbon  $now  소멸 시각
     * @param  string  $reason  사유 (`withdrawal` 탈퇴 · `deletion` 회원 삭제)
     * @return MileageTransaction 소멸 거래
     */
    private function expireLotForRemoval(MileageTransaction $lot, Carbon $now, string $reason): MileageTransaction
    {
        $remaining = (float) $lot->remaining_amount;
        $userId = (int) $lot->user_id;
        $key = $reason === 'deletion'
            ? 'sirsoft-ecommerce::activity_log.description.mileage_deletion_expire'
            : 'sirsoft-ecommerce::activity_log.description.mileage_withdrawal_expire';

        $tx = $this->createLedgerTransaction([
            'user_id' => $userId,
            'currency' => $lot->currency,
            'type' => MileageTransactionTypeEnum::EXPIRED->value,
            'amount' => -$remaining,
            'remaining_amount' => 0,
            'balance_after' => $this->ledger->getBalanceByCurrency($userId, $lot->currency) - $remaining,
            'source_transaction_id' => $lot->id,
            'expired_at' => $now,
            'metadata' => ['reason' => $reason],
            'description' => __($key, ['amount' => ecommerce_format_price($remaining, $lot->currency)]),
        ]);

        $this->ledger->markExpired($lot, $now);

        $this->logActivity('mileage.expire', [
            'loggable' => $tx,
            'description_key' => $key,
            'description_params' => ['amount' => ecommerce_format_price((int) $remaining, $lot->currency)],
            'properties' => ['user_id' => $userId, 'currency' => $lot->currency, 'reason' => $reason],
        ]);

        return $tx;
    }

    /**
     * 대상 회원이 액터의 `mileage.manage` 범위 안인지 단언합니다.
     *
     * 수동 지급·차감·회원 지정 연장은 아직 대상 거래 행이 없거나(지급) 회원 단위로 지정되므로, 그 회원을
     * 소유자로 채운 가상 거래 모델로 행 단위 판정기에 묻는다 — 판정식을 여기서 재구현하지 않는다.
     *
     * @param  int  $userId  대상 회원 ID
     * @return void
     *
     * @throws AccessDeniedHttpException 범위 밖 회원인 경우
     */
    private function assertMemberWithinManageScope(int $userId): void
    {
        $this->assertWithinScope($this->ledger->makeOwnedBy($userId), 'sirsoft-ecommerce.mileage.manage');
    }
}
