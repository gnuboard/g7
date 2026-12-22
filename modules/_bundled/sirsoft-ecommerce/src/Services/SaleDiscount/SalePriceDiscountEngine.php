<?php

namespace Modules\Sirsoft\Ecommerce\Services\SaleDiscount;

use App\Extension\HookManager;
use App\Support\LocalizedValue;
use Modules\Sirsoft\Ecommerce\Contracts\SaleDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\Providers\ExhibitionDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\Providers\GradeDiscountRuleProvider;
use Modules\Sirsoft\Ecommerce\Services\SaleDiscount\Providers\TimeSaleRuleProvider;
use Modules\Sirsoft\Ecommerce\Support\BaseMoney;
use Modules\Sirsoft\Ecommerce\Support\RemainingApportioner;

/**
 * 판매가 할인 엔진.
 *
 * 줄 계산 (4-D-3):
 * 1. 줄마다 공급자 후보를 모으고 조건을 판정한다(최소 금액·수량은 그 규칙의 대상 줄 합계 — 판매가 할인 전 소계).
 * 2. 후보별 할인액: 율 = 끝자리(기준 × 율 / 100), 정액 = min(1개당 정액 × 수량, 기준), 세일가 = (판매가 − 세일가) × 수량,
 *    세일가 뒤 등급 추가(율 또는 1개당 정액). 기준 = 옵션 단가 × 수량(S4 — 추가옵션 제외, 옵션 추가금액은 단가에 든 줄 합계).
 *    정액이 줄 합계를 넘으면 0원까지만 깎고 넘는 몫은 버린다.
 * 3. 중복 정책(S6): 서로 배타가 아닌 후보 묶음마다 차례로(타임세일 → 기획전 → 등급, 앞 할인 뒤 금액에 다음 할인) 합산하고,
 *    「가장 유리한 하나」 정책이면 묶음 크기가 1 이다. **한도(4)를 적용한 뒤** 할인액이 가장 큰 묶음을 고르고,
 *    같으면 타임세일 > 기획전 > 등급.
 *    같은 종류 규칙끼리는 함께 적용하지 않는다(등급 규칙이 여럿이면 유리한 하나 — 부록 C-7).
 * 4. 한도: 타임세일 등급 추가 할인의 주문 1건 최대 → 타임세일 상품별 주문 1건 최대 → 규칙의 주문 1건 최대·회원별 월 최대
 *    순으로, 넘으면 그 몫을 줄별 할인액 비율로 줄여 나눈다. 「최대 할인액」은 율·정액 공통이고 비우면 무제한이다.
 * 5. 「쿠폰 사용 불가」 규칙이 적용된 줄은 coupon_blocked.
 *
 * 금액은 기준 통화가 쓰는 소수 자리까지 계산한다(`BaseMoney` — 원·엔은 정수, 달러는 소수 2자리).
 *
 * 스냅샷 모드(부분취소·교환·반품, S12)는 공급자를 부르지 않고 줄 스냅샷의 규칙을 그대로 다시 적용한다 — 최소 금액·수량은
 * 남은 줄로 다시 판정하고, 한도는 스냅샷 값으로 다시 자른다.
 */
class SalePriceDiscountEngine
{
    /** @var array<int, SaleDiscountRuleProvider>|null 공급자 캐시 */
    protected ?array $providers = null;

    /** @var BaseMoney 이번 계산의 기준 통화 자릿수 */
    protected BaseMoney $money;

    /** @var array<string, int|float> 이번 계산에서 읽은 규칙별 회원 월 사용액 (규칙 키 → 금액) */
    protected array $monthUsed = [];

    /**
     * @param  DiscountConditionEvaluator  $evaluator  조건 평가기
     * @param  CurrencyConversionService  $currency  통화 서비스 (끝자리)
     * @param  EcommerceSettingsService  $settings  설정 서비스 (중복 정책)
     */
    public function __construct(
        protected DiscountConditionEvaluator $evaluator,
        protected CurrencyConversionService $currency,
        protected EcommerceSettingsService $settings,
    ) {
        $this->money = new BaseMoney;
    }

    /**
     * 판매가 할인을 계산합니다.
     *
     * @param  array<int|string, array{product_id: int, unit_price: int|float, quantity: int, selling_price?: int|float}>  $lines  줄 키 → 줄
     * @param  DiscountContext  $context  맥락
     * @param  array<string, mixed>|null  $snapshot  스냅샷 재계산 입력 {rules: [key => source], stack_policy, lines: [key => sale_discounts[]]}
     * @param  BaseMoney|null  $money  기준 통화 자릿수 (null 이면 지금 기준 통화 설정)
     * @return array{lines: array<int|string, array<string, mixed>>, rules: array<string, array<string, mixed>>, stack_policy: string, depends_on_payment_method: bool}
     */
    public function apply(array $lines, DiscountContext $context, ?array $snapshot = null, ?BaseMoney $money = null): array
    {
        $this->money = $money ?? BaseMoney::forBaseCurrency(null, $this->currency);
        $this->monthUsed = [];

        $policy = $snapshot !== null
            ? (string) ($snapshot['stack_policy'] ?? 'stack')
            : (string) $this->settings->getSetting('promotion.sale_discount_stack_policy', 'stack');

        // 결제수단 조건이 걸린 후보가 하나라도 있으면 true — 지금 고른 수단의 충족 여부와 무관 (4-H-4). 스냅샷은 주문 당시
        // 적용된 규칙만 있으므로 그 규칙들로 본다.
        $dependsOnPayment = false;
        $candidates = $snapshot !== null
            ? $this->candidatesFromSnapshot($lines, $snapshot)
            : $this->collectCandidates($lines, $context, $dependsOnPayment);

        foreach ($candidates as $rules) {
            foreach ($rules as $rule) {
                $dependsOnPayment = $dependsOnPayment || $this->evaluator->dependsOnPaymentMethod($rule->conditions);
            }
        }

        // 1. 최소 금액·수량 — 그 규칙의 대상 줄 합계(판매가 할인 전). 목록·상세 가격(quote)의 줄은 서로 다른 상품을 각각 하나만
        // 사는 주문이라 줄마다 따로 본다 — 합치면 목록에 함께 나온 상품의 금액으로 조건이 채워진다.
        $totalKey = fn (SaleDiscountRule $rule, int|string $lineKey): string => $rule->key().($context->isQuote() ? '@'.$lineKey : '');
        $totals = [];
        foreach ($candidates as $key => $rules) {
            $line = $lines[$key];
            foreach ($rules as $rule) {
                $totals[$totalKey($rule, $key)]['amount'] = ($totals[$totalKey($rule, $key)]['amount'] ?? 0) + $this->base($line);
                $totals[$totalKey($rule, $key)]['quantity'] = ($totals[$totalKey($rule, $key)]['quantity'] ?? 0) + (int) $line['quantity'];
            }
        }
        foreach ($candidates as $key => $rules) {
            $candidates[$key] = array_values(array_filter($rules, fn (SaleDiscountRule $rule) => $this->evaluator->matchesAmount(
                $rule->conditions,
                $totals[$totalKey($rule, $key)]['amount'] ?? 0,
                (int) ($totals[$totalKey($rule, $key)]['quantity'] ?? 0),
                $context->reads,
            )));
        }

        // 2·3. 줄마다 묶음 선택 (스냅샷은 주문 당시 묶음 그대로)
        $options = [];
        foreach ($lines as $key => $line) {
            $rules = $candidates[$key] ?? [];
            $options[$key] = $snapshot !== null ? [$this->applyInOrder($rules, $line)] : $this->combinations($rules, $line, $policy);
        }
        $result = $this->selectCombinations($options, $lines, $context, $snapshot !== null);

        // 4. 한도 — 주문 1건 최대·회원별 월 최대
        $memberMonthCaps = $this->applyCaps($result, $context, $snapshot !== null);

        // 5. 결과 정리
        $usedRules = [];
        foreach ($result as $key => &$row) {
            $byKind = ['timesale' => 0, 'exhibition' => 0, 'grade' => 0];
            $blocked = false;
            $saleDiscounts = [];
            foreach ($row['entries'] as $entry) {
                /** @var SaleDiscountRule $rule */
                $rule = $entry['rule'];
                if ($entry['amount'] <= 0) {
                    continue;
                }
                $byKind[$rule->kind] = $this->money->of(($byKind[$rule->kind] ?? 0) + $entry['amount']);
                $blocked = $blocked || $rule->couponBlocked;
                $usedRules[$rule->key()] = $rule->source !== [] ? $rule->source : ['kind' => $rule->kind, 'rule_id' => $rule->ruleId, 'name' => $rule->name];
                // 주문 당시 회원 월 한도 잔여를 동결 — 스냅샷 재계산은 이 값으로 주문 1건 한도처럼 다시 자른다(S12·S13)
                if (isset($memberMonthCaps[$rule->key()])) {
                    $usedRules[$rule->key()]['member_month_cap'] = $memberMonthCaps[$rule->key()];
                }
                $saleDiscounts[] = array_filter([
                    'kind' => $rule->kind,
                    'rule_id' => $rule->ruleId,
                    'rule_name' => $rule->name,
                    'grade_id' => $rule->gradeId,
                    'grade_name' => $this->gradeNameOf($rule, $context, $snapshot !== null),
                    'basis' => $rule->basis,
                    'value' => $rule->value,
                    'grade_extra_rate' => $rule->gradeExtraBasis !== SaleDiscountRule::BASIS_FIXED && $rule->gradeExtraRate > 0 ? $rule->gradeExtraRate : null,
                    // 등급 추가 정액·줄 상한 — 부분취소·교환 스냅샷 재계산이 같은 값으로 다시 깎는다(S12)
                    'grade_extra_basis' => $rule->gradeExtraBasis === SaleDiscountRule::BASIS_FIXED && $rule->gradeExtraAmount > 0 ? SaleDiscountRule::BASIS_FIXED : null,
                    'grade_extra_amount' => $rule->gradeExtraBasis === SaleDiscountRule::BASIS_FIXED && $rule->gradeExtraAmount > 0 ? $rule->gradeExtraAmount : null,
                    'grade_extra_max' => $rule->hasGradeExtra() && $rule->gradeExtraMax !== null && $rule->gradeExtraMax > 0 ? $rule->gradeExtraMax : null,
                    'max_product' => $rule->maxDiscountPerProduct !== null && $rule->maxDiscountPerProduct > 0 ? $rule->maxDiscountPerProduct : null,
                    'amount' => $entry['amount'],
                    'exclusive' => $rule->exclusive,
                    'coupon_blocked' => $rule->couponBlocked,
                    'ends_at' => $rule->extra['ends_at'] ?? null,
                    // 타임세일의 운영자 지정 배지 문구 (비웠으면 화면이 기본 「타임세일」 을 쓴다)
                    'badge_text' => LocalizedValue::pick($rule->extra['badge_text'] ?? null) !== null ? $rule->extra['badge_text'] : null,
                    // 타임세일 줄 방식(price·rate·fixed) — 같은 세일 안에서도 상품마다 다르다
                    'line_discount_type' => $rule->extra['line_discount_type'] ?? null,
                ], fn ($v) => $v !== null);
            }
            $row = [
                'amount' => $this->money->sum($byKind),
                'timesale' => $byKind['timesale'] ?? 0,
                'exhibition' => $byKind['exhibition'] ?? 0,
                'grade' => $byKind['grade'] ?? 0,
                'coupon_blocked' => $blocked,
                'sale_discounts' => $saleDiscounts,
            ];
        }
        unset($row);

        return [
            'lines' => $result,
            'rules' => $usedRules,
            'stack_policy' => $policy,
            'depends_on_payment_method' => $dependsOnPayment,
        ];
    }

    /**
     * 할인 줄에 함께 남길 등급 이름을 고릅니다 — 어느 등급이라서 받은 할인인지 화면이 이름으로 보인다.
     *
     * 스냅샷 재계산은 주문 때 남긴 이름만 쓴다(지금 등급 이름을 읽지 않는다, INV-10).
     *
     * @param  SaleDiscountRule  $rule  적용된 규칙
     * @param  DiscountContext  $context  판정 맥락
     * @param  bool  $fromSnapshot  스냅샷 재계산 여부
     * @return array<string, string>|null 등급 이름(다국어). 등급과 무관한 할인·이름이 없는 옛 스냅샷은 null
     */
    private function gradeNameOf(SaleDiscountRule $rule, DiscountContext $context, bool $fromSnapshot): ?array
    {
        if ($rule->gradeId === null) {
            return null;
        }
        $name = $fromSnapshot
            ? ($rule->extra['grade_name'] ?? null)
            : ($context->gradeId() === $rule->gradeId ? $context->grade?->name : null);

        return is_array($name) && $name !== [] ? $name : null;
    }

    /**
     * 주문 줄 스냅샷의 판매가 할인 규칙을 다른 단가의 1개에 그대로 적용한 할인액을 구합니다.
     *
     * 교환으로 다른 옵션을 받을 때 그 옵션에 원래 줄의 할인율·정액·세일가를 그대로 쓰기 위한 것이다. 조건(최소 금액·수량)은
     * 원래 줄이 주문 때 이미 충족했으므로 다시 보지 않고, 주문 1건·월 한도도 1개 단가 비교라 적용하지 않는다.
     *
     * @param  array<int, array<string, mixed>>  $entries  줄의 `sale_discounts` 스냅샷 (적용 순서)
     * @param  array<string, array<string, mixed>>  $ruleSources  규칙 원본 스냅샷 `kind:rule_id` → 원본
     * @param  array{product_id: int, unit_price: int|float, selling_price?: int|float}  $line  1개 줄 (단가·상품 판매가)
     * @param  BaseMoney|null  $money  기준 통화 자릿수 (주문의 자릿수 — null 이면 지금 기준 통화 설정)
     * @return int|float 1개 할인액
     */
    public function snapshotUnitDiscount(array $entries, array $ruleSources, array $line, ?BaseMoney $money = null): int|float
    {
        $this->money = $money ?? BaseMoney::forBaseCurrency(null, $this->currency);
        $rules = array_map(
            fn (array $entry) => SaleDiscountRule::fromSnapshot($entry, $ruleSources[($entry['kind'] ?? '').':'.($entry['rule_id'] ?? '')] ?? null),
            array_values(array_filter($entries, 'is_array'))
        );
        if ($rules === []) {
            return 0;
        }

        $line['quantity'] = 1;

        return $this->money->sum(array_column($this->applyInOrder($rules, $line), 'amount'));
    }

    /**
     * 공급자를 반환합니다 (필터 훅 `sirsoft-ecommerce.sale_discount.providers` 로 확장이 더한다).
     *
     * @return array<int, SaleDiscountRuleProvider> 공급자
     */
    public function providers(): array
    {
        if ($this->providers === null) {
            $providers = HookManager::applyFilters('sirsoft-ecommerce.sale_discount.providers', [
                app(TimeSaleRuleProvider::class),
                app(ExhibitionDiscountRuleProvider::class),
                app(GradeDiscountRuleProvider::class),
            ]);
            $this->providers = array_values(array_filter((array) $providers, fn ($p) => $p instanceof SaleDiscountRuleProvider));
        }

        return $this->providers;
    }

    /**
     * 공급자에게서 줄별 후보를 모읍니다.
     *
     * @param  array<int|string, array<string, mixed>>  $lines  줄
     * @param  DiscountContext  $context  맥락
     * @param  bool  $dependsOnPayment  (출력) 결제수단 조건이 걸린 후보가 있었는가 — 지금 수단으로 걸러지기 전 기준 (4-H-4)
     * @return array<int|string, array<int, SaleDiscountRule>> 줄 키 → 후보
     */
    protected function collectCandidates(array $lines, DiscountContext $context, bool &$dependsOnPayment = false): array
    {
        $productIds = array_values(array_unique(array_map(fn ($line) => (int) $line['product_id'], $lines)));
        // 공급자는 결제수단 판정을 미룬 맥락으로 부르고, 결제수단 조건 유무를 본 뒤 원래 맥락으로 거른다.
        $context->reads?->expectProducts($productIds);
        $byProduct = [];
        foreach ($this->providerCandidates($productIds, $context) as $candidatesByProduct) {
            foreach ($candidatesByProduct as $productId => $rules) {
                if (! in_array((int) $productId, $productIds, true)) {
                    continue;
                }
                foreach ($rules as $rule) {
                    if ($rule instanceof SaleDiscountRule && $this->evaluator->dependsOnPaymentMethod($rule->conditions)) {
                        $dependsOnPayment = true;
                        if (! $this->evaluator->matchesPaymentMethod($rule->conditions, $context)) {
                            continue;
                        }
                    }
                    $byProduct[(int) $productId][] = $rule;
                }
            }
        }

        $byProduct = HookManager::applyFilters('sirsoft-ecommerce.calculation.before_sale_discount', $byProduct, $lines, $context);

        $candidates = [];
        foreach ($lines as $key => $line) {
            $candidates[$key] = array_values(array_filter(
                (array) ($byProduct[(int) $line['product_id']] ?? []),
                fn ($rule) => $rule instanceof SaleDiscountRule
            ));
        }

        return $candidates;
    }

    /**
     * 공급자별 후보를 읽습니다 (결제수단 판정은 미룬 상태).
     *
     * 자료 보관함이 있으면 함께 계산할 상품 전부를 한 번에 물어 두고, 같은 맥락의 다음 계산은 그 답을 쓴다 — 목록 가격이
     * 상품마다 계산기를 돌려도 공급자(확장 포함)는 한 번만 불린다.
     *
     * @param  array<int, int>  $productIds  이번 계산의 상품 ID
     * @param  DiscountContext  $context  맥락
     * @return array<int, array<int, array<int, SaleDiscountRule>>> 공급자 순서 → 상품 ID → 후보
     */
    protected function providerCandidates(array $productIds, DiscountContext $context): array
    {
        $deferred = $context->withDeferredPaymentMethod();
        $ask = fn (array $ids): array => array_map(fn (SaleDiscountRuleProvider $provider) => $provider->candidatesFor($ids, $deferred), $this->providers());
        if ($context->reads === null) {
            return $ask($productIds);
        }

        $ids = $context->reads->expectedProductIds();
        sort($ids);
        $key = 'sale_candidates:'.md5(serialize([
            $ids, $context->userId, $context->gradeId(), $context->now->getTimestamp(), $context->shippingCountry,
            $context->device, $context->birthdayMonth, $context->currency, $context->mode, $context->guestKey,
        ]));

        return $context->reads->remember($key, fn (): array => $ask($ids));
    }

    /**
     * 줄 스냅샷에서 후보를 되살립니다 (S12).
     *
     * @param  array<int|string, array<string, mixed>>  $lines  줄
     * @param  array<string, mixed>  $snapshot  스냅샷 입력
     * @return array<int|string, array<int, SaleDiscountRule>> 줄 키 → 규칙 (주문 당시 적용 순서)
     */
    protected function candidatesFromSnapshot(array $lines, array $snapshot): array
    {
        $sources = (array) ($snapshot['rules'] ?? []);
        $candidates = [];
        foreach ($lines as $key => $line) {
            $entries = (array) ($snapshot['lines'][$key] ?? []);
            $candidates[$key] = array_map(
                fn (array $entry) => SaleDiscountRule::fromSnapshot($entry, $sources[($entry['kind'] ?? '').':'.($entry['rule_id'] ?? '')] ?? null),
                array_values(array_filter($entries, 'is_array'))
            );
        }

        return $candidates;
    }

    /**
     * 한 줄에 적용할 수 있는 묶음(서로 배타가 아닌 규칙들)을 모두 계산합니다 (S6).
     *
     * 앞 순위 규칙(타임세일 > 기획전 > 등급)이 든 묶음이 먼저 온다 — 할인액이 같으면 앞의 것을 고른다.
     *
     * @param  array<int, SaleDiscountRule>  $rules  후보
     * @param  array<string, mixed>  $line  줄
     * @param  string  $policy  stack · best_one
     * @return array<int, array<int, array{rule: SaleDiscountRule, amount: int|float, extra: int|float}>> 묶음별 적용 결과 (한도 전)
     */
    protected function combinations(array $rules, array $line, string $policy): array
    {
        usort($rules, fn (SaleDiscountRule $a, SaleDiscountRule $b) => $a->priority() <=> $b->priority());

        $combinations = [];
        $count = count($rules);
        for ($mask = 1; $mask < (1 << $count); $mask++) {
            $set = [];
            for ($i = 0; $i < $count; $i++) {
                if ($mask & (1 << $i)) {
                    $set[] = $rules[$i];
                }
            }
            if (($policy === 'best_one' && count($set) > 1) || ! $this->compatible($set)) {
                continue;
            }
            $combinations[] = [
                'rank' => min(array_map(fn (SaleDiscountRule $r) => $r->priority(), $set)),
                'entries' => $this->applyInOrder($set, $line),
            ];
        }
        usort($combinations, fn (array $a, array $b) => $a['rank'] <=> $b['rank']);

        return array_column($combinations, 'entries');
    }

    /**
     * 줄마다 한도를 적용한 뒤 할인액이 가장 큰 묶음을 고릅니다.
     *
     * 한도(주문 1건·회원 월·상품별)는 여러 줄이 나눠 쓰므로 줄 하나만 보고는 정할 수 없다. 먼저 줄마다 혼자 있을 때의 한도 후
     * 금액으로 고르고, 한 줄씩 다른 묶음으로 바꿔 한도 후 **합계**가 커지면 바꾸기를 더 나아지지 않을 때까지 되풀이한다.
     * 바꿀 때마다 합계가 커지므로 반드시 끝난다. 줄마다 묶음이 하나뿐이면(스냅샷 재계산 포함) 고를 것이 없다.
     *
     * 한계(알려진 것, PO 결정으로 이 방식 유지 — N4): 한 번에 한 줄만 바꿔 보는 지역 개선이라, 같은 한도를 여러 줄이 나눠 쓰는
     * 조합에서 두 줄 이상을 동시에 바꿔야 커지는 경우는 찾지 못한다 — 그때 고른 합계가 전역 최대보다 작을 수 있다. 모든 조합을
     * 다 보는 방식은 줄 수에 대해 지수적으로 늘어 주문 계산에 쓰지 않는다. 줄마다 한도가 따로인 목록·상세 가격은 이 한계가 없다.
     *
     * @param  array<int|string, array<int, array<int, array{rule: SaleDiscountRule, amount: int|float, extra: int|float}>>>  $options  줄 키 → 묶음들
     * @param  array<int|string, array<string, mixed>>  $lines  줄
     * @param  DiscountContext  $context  맥락
     * @param  bool  $snapshotMode  스냅샷 재계산
     * @return array<int|string, array{entries: array<int, array{rule: SaleDiscountRule, amount: int|float, extra: int|float}>, product_id: int}> 고른 묶음 (한도 전)
     */
    protected function selectCombinations(array $options, array $lines, DiscountContext $context, bool $snapshotMode): array
    {
        $row = fn (int|string $key, array $entries): array => ['entries' => $entries, 'product_id' => (int) ($lines[$key]['product_id'] ?? 0)];
        $totalOf = function (array $rows) use ($context, $snapshotMode): int|float {
            $this->applyCaps($rows, $context, $snapshotMode);

            return $this->money->sum(array_map(fn (array $r) => array_sum(array_column($r['entries'], 'amount')), $rows));
        };

        $selected = [];
        $sharesCap = false;
        foreach ($options as $key => $combinations) {
            $best = [];
            $bestTotal = 0;
            foreach ($combinations as $entries) {
                $total = count($combinations) > 1 ? $totalOf([$key => $row($key, $entries)]) : PHP_INT_MAX;
                if ($total > $bestTotal) {
                    [$best, $bestTotal] = [$entries, $total];
                }
                $sharesCap = $sharesCap || array_filter($entries, fn (array $entry) => $entry['rule']->hasCap()) !== [];
            }
            $selected[$key] = $row($key, $best);
        }

        $choices = array_filter($options, fn (array $combinations) => count($combinations) > 1);
        // 목록·상세 가격은 한도를 줄마다 따로 보므로 위에서 고른 것이 곧 가장 큰 묶음이다
        if (! $sharesCap || $choices === [] || count($options) < 2 || $context->mode === DiscountContext::MODE_QUOTE) {
            return $selected;
        }

        $total = $totalOf($selected);
        do {
            $improved = false;
            foreach ($choices as $key => $combinations) {
                foreach ($combinations as $entries) {
                    $trial = array_replace($selected, [$key => $row($key, $entries)]);
                    $trialTotal = $totalOf($trial);
                    if ($trialTotal > $total) {
                        [$selected, $total, $improved] = [$trial, $trialTotal, true];
                    }
                }
            }
        } while ($improved);

        return $selected;
    }

    /**
     * 묶음 안 규칙이 서로 배타가 아닌지 판정합니다.
     *
     * 「중복 적용 불가」 타임세일·기획전은 서로만 배타(S6 기본값), 「중복 적용 불가」 등급 규칙은 모두와 배타.
     * 같은 종류 규칙은 함께 쓰지 않는다.
     *
     * @param  array<int, SaleDiscountRule>  $set  묶음
     * @return bool 함께 적용할 수 있으면 true
     */
    protected function compatible(array $set): bool
    {
        $kinds = array_map(fn (SaleDiscountRule $r) => $r->kind, $set);
        if (count($kinds) !== count(array_unique($kinds))) {
            return false;
        }
        foreach ($set as $a) {
            foreach ($set as $b) {
                if ($a === $b) {
                    continue;
                }
                if (in_array($b->kind, $this->exclusiveWith($a), true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * 규칙이 함께 쓰지 않는 종류를 반환합니다.
     *
     * @param  SaleDiscountRule  $rule  규칙
     * @return array<int, string> 종류
     */
    protected function exclusiveWith(SaleDiscountRule $rule): array
    {
        if (! $rule->exclusive) {
            return [];
        }

        return in_array($rule->kind, ['timesale', 'exhibition'], true)
            ? ['timesale', 'exhibition']
            : ['timesale', 'exhibition', 'grade'];
    }

    /**
     * 규칙을 차례로 적용합니다 (앞 할인 뒤 금액에 다음 할인).
     *
     * @param  array<int, SaleDiscountRule>  $rules  규칙 (적용 순서)
     * @param  array<string, mixed>  $line  줄
     * @return array<int, array{rule: SaleDiscountRule, amount: int|float}> 적용 결과
     */
    protected function applyInOrder(array $rules, array $line): array
    {
        usort($rules, fn (SaleDiscountRule $a, SaleDiscountRule $b) => $a->priority() <=> $b->priority());
        $base = $this->base($line);
        $remaining = $base;
        $entries = [];
        foreach ($rules as $rule) {
            ['amount' => $amount, 'extra' => $extra] = $this->splitAmount($rule, $line, $remaining);
            $entries[] = ['rule' => $rule, 'amount' => $amount, 'extra' => $extra];
            $remaining = $this->money->of($remaining - $amount);
        }

        return $entries;
    }

    /**
     * 규칙 하나의 할인액과 그 안의 타임세일 등급 추가 할인 몫을 계산합니다.
     *
     * 기본 할인: 율 = 끝자리(남은 금액 × 율), 1개당 정액 = 정액 × 수량, 세일가 = (판매가 − 세일가) × 수량. 등급 추가: 율은 기본
     * 할인 뒤 금액에, 1개당 정액은 × 수량. 어느 쪽이든 남은 금액(0원)까지만 깎고 넘는 몫은 버린다.
     *
     * @param  SaleDiscountRule  $rule  규칙
     * @param  array<string, mixed>  $line  줄
     * @param  int|float  $remaining  앞 할인 뒤 기준 금액
     * @return array{amount: int|float, extra: int|float} 할인액 합계 · 그중 등급 추가 몫
     */
    protected function splitAmount(SaleDiscountRule $rule, array $line, int|float $remaining): array
    {
        $remaining = max(0, $remaining);
        $quantity = (int) $line['quantity'];
        $amount = match ($rule->basis) {
            SaleDiscountRule::BASIS_FIXED => $this->money->floor(min($rule->value * $quantity, $remaining)),
            SaleDiscountRule::BASIS_SALE_PRICE => $this->money->floor(max(0, ((float) ($line['selling_price'] ?? $line['unit_price']) - $rule->value) * $quantity)),
            default => $this->round($remaining * $rule->value / 100, $rule),
        };
        $amount = max(0, min($amount, $remaining));

        $extra = 0;
        if ($rule->hasGradeExtra()) {
            $left = $this->money->of($remaining - $amount);
            $extra = $rule->gradeExtraBasis === SaleDiscountRule::BASIS_FIXED
                ? $this->money->floor(min($rule->gradeExtraAmount * $quantity, $left))
                : $this->round($left * $rule->gradeExtraRate / 100, $rule);
            $extra = max(0, min($extra, $left));
        }

        return ['amount' => $this->money->of($amount + $extra), 'extra' => $extra];
    }

    /**
     * 할인액에 끝자리 규칙을 적용합니다 (규칙의 기준통화 항목 → 쇼핑몰 기준통화 규칙, D35).
     *
     * @param  float  $amount  할인액
     * @param  SaleDiscountRule  $rule  규칙
     * @return int|float 처리된 할인액
     */
    protected function round(float $amount, SaleDiscountRule $rule): int|float
    {
        $base = $this->currency->getDefaultCurrency();
        $ruleRounding = is_array($rule->rounding[$base] ?? null) ? $rule->rounding[$base] : null;
        [$unit, $method] = $ruleRounding !== null
            ? [(string) ($ruleRounding['unit'] ?? '1'), (string) ($ruleRounding['method'] ?? 'floor')]
            : $this->baseRounding($base);

        // 율 할인(기준 × 율 / 100)은 이진 부동소수에서 정수 경계 바로 아래로 떨어질 수 있다
        // (30000 × 33.3 / 100 = 9989.999…). 끝자리 규칙(floor·ceil)이 한 단위 어긋나지 않게
        // 금액 단위보다 충분히 작은 자릿수(소수 6자리)로 먼저 다듬은 뒤 규칙을 적용한다.
        $amount = round($amount, 6);

        return $this->money->floor($this->currency->applyRounding($amount, $unit, $method));
    }

    /**
     * 쇼핑몰 기준통화의 끝자리 규칙을 읽습니다.
     *
     * @param  string  $base  기준통화
     * @return array{0: string, 1: string} [단위, 방식]
     */
    protected function baseRounding(string $base): array
    {
        foreach ((array) $this->settings->getSetting('language_currency.currencies', []) as $currency) {
            if (($currency['code'] ?? null) === $base) {
                $unit = (string) ($currency['rounding_unit'] ?? '1');

                // 기준통화가 쓰는 자릿수보다 잘게 자르지 않는다 — 원화에 소수 단위가 있으면 1 로 올린다
                return [(float) $unit < $this->money->step() ? (string) $this->money->step() : $unit, (string) ($currency['rounding_method'] ?? 'floor')];
            }
        }

        return ['1', 'floor'];
    }

    /**
     * 판매가 할인 기준 금액(옵션 단가 × 수량, S4)을 반환합니다.
     *
     * @param  array<string, mixed>  $line  줄
     * @return int|float 기준 금액
     */
    protected function base(array $line): int|float
    {
        return $this->money->floor((float) $line['unit_price'] * (int) $line['quantity']);
    }

    /**
     * 묶음별 한도를 적용합니다 — 묶음 합계가 한도를 넘으면 그 몫을 줄별 금액 비율로 줄인다.
     *
     * `$field` 가 extra 면 등급 추가 몫만 줄이고(할인액 합계도 같은 만큼 준다), amount 면 할인액 합계를 줄인다.
     *
     * @param  array<int|string, array{entries: array<int, array{rule: SaleDiscountRule, amount: int|float, extra?: int|float}>, product_id: int}>  $result  줄별 결과 (참조)
     * @param  bool  $perLine  줄마다 따로 (목록·상세 가격)
     * @param  string  $field  줄일 몫 (amount · extra)
     * @param  callable(SaleDiscountRule, int|string, array): (array{0: string, 1: float|null}|null)  $groupOf  규칙·줄 키·줄 → [묶음 키, 한도]
     * @return void 반환값 없음
     */
    protected function capGroups(array &$result, bool $perLine, string $field, callable $groupOf): void
    {
        $groups = [];
        foreach ($result as $key => $row) {
            foreach ($row['entries'] as $i => $entry) {
                $group = $groupOf($entry['rule'], $key, $row);
                if ($group === null || $group[1] === null || $group[1] <= 0) {
                    continue;
                }
                $groupKey = $perLine ? $group[0].'|'.$key : $group[0];
                $groups[$groupKey]['cap'] = $this->money->floor($group[1]);
                $groups[$groupKey]['lines'][] = [$key, $i, $entry[$field] ?? 0];
            }
        }
        foreach ($groups as $group) {
            $total = $this->money->sum(array_column($group['lines'], 2));
            if ($total <= $group['cap']) {
                continue;
            }
            $shares = RemainingApportioner::apportion(array_column($group['lines'], 2), $group['cap'], $this->money);
            foreach ($group['lines'] as $idx => [$key, $i, $value]) {
                $cut = $value - ($shares[$idx] ?? 0);
                $result[$key]['entries'][$i]['amount'] = $this->money->of($result[$key]['entries'][$i]['amount'] - $cut);
                if ($field === 'extra') {
                    $result[$key]['entries'][$i]['extra'] = $this->money->of($result[$key]['entries'][$i]['extra'] - $cut);
                }
            }
        }
    }

    /**
     * 주문 1건 최대·회원별 월 최대 한도를 적용합니다.
     *
     * @param  array<int|string, array{entries: array<int, array{rule: SaleDiscountRule, amount: int|float}>}>  $result  줄별 결과 (참조)
     * @param  DiscountContext  $context  맥락
     * @param  bool  $snapshotMode  스냅샷 재계산 (월 한도는 원장을 다시 읽지 않는다 — 규칙 스냅샷의 `member_month_cap` 이
     *                              주문 1건 한도에 합쳐져 있다, SaleDiscountRule::fromSnapshot)
     * @return array<string, int|float> 규칙 키 → 이번 계산에 쓴 회원 월 한도 잔여 (새 계산에서 월 한도가 있는 규칙만)
     */
    protected function applyCaps(array &$result, DiscountContext $context, bool $snapshotMode): array
    {
        $memberMonthCaps = [];
        // 목록·상세 가격(quote)은 상품마다 따로 판다 — 한도를 상품끼리 합치지 않고 줄마다 적용한다
        $perLine = $context->mode === DiscountContext::MODE_QUOTE;

        // 타임세일 등급 추가 할인의 주문 1건 최대(등급 줄 최대 할인액) — 추가 몫만 줄인다
        $this->capGroups($result, $perLine, 'extra',
            fn (SaleDiscountRule $rule, $key, array $row) => $rule->hasGradeExtra() ? [$rule->key(), $rule->gradeExtraMax] : null);
        // 타임세일 상품별 주문 1건 최대(상품 줄 최대 할인액) — 같은 상품의 여러 옵션 줄을 함께 본다
        $this->capGroups($result, $perLine, 'amount',
            fn (SaleDiscountRule $rule, $key, array $row) => [$rule->key().'|p'.$row['product_id'], $rule->maxDiscountPerProduct]);
        $byRule = [];
        foreach ($result as $key => $row) {
            foreach ($row['entries'] as $i => $entry) {
                $groupKey = $perLine ? $entry['rule']->key().'|'.$key : $entry['rule']->key();
                $byRule[$groupKey]['rule'] = $entry['rule'];
                $byRule[$groupKey]['lines'][] = [$key, $i, $entry['amount']];
            }
        }

        foreach ($byRule as $ruleKey => $group) {
            /** @var SaleDiscountRule $rule */
            $rule = $group['rule'];
            $total = $this->money->sum(array_column($group['lines'], 2));
            $cap = $rule->maxDiscountPerOrder !== null && $rule->maxDiscountPerOrder > 0 ? $this->money->floor($rule->maxDiscountPerOrder) : null;
            if (! $snapshotMode && $context->userId !== null && $rule->maxDiscountPerMemberMonth !== null && $rule->maxDiscountPerMemberMonth > 0) {
                // audit:allow datetime-display-user-timezone reason: 회원 월 한도 원장 키(기계값) — context->now 는 사이트 시간대
                $period = $context->now->format('Y-m');
                $read = fn () => app(DiscountUsageRepositoryInterface::class)->activeMonthAmount($rule->kind, (int) $rule->ruleId, (int) $context->userId, $period);
                $used = $this->monthUsed[$rule->key()] ??= $context->reads?->remember("month_used:{$rule->key()}:{$context->userId}:{$period}", $read) ?? $read();
                $monthLeft = max(0, $this->money->floor($rule->maxDiscountPerMemberMonth - $used));
                $memberMonthCaps[$rule->key()] = $monthLeft;
                $cap = $cap === null ? $monthLeft : min($cap, $monthLeft);
            }
            if ($cap === null || $total <= $cap) {
                continue;
            }
            $weights = [];
            foreach ($group['lines'] as $idx => [$key, $i, $amount]) {
                $weights[$idx] = $amount;
            }
            $shares = RemainingApportioner::apportion($weights, $cap, $this->money);
            foreach ($group['lines'] as $idx => [$key, $i, $amount]) {
                $result[$key]['entries'][$i]['amount'] = $shares[$idx] ?? 0;
            }
        }

        return $memberMonthCaps;
    }
}
