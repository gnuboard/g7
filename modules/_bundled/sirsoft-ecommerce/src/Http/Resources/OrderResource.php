<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources;

use App\Helpers\PermissionHelper;
use App\Http\Resources\BaseApiResource;
use App\Support\LocalizedValue;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Enums\TaxInvoiceStatusEnum;
use Modules\Sirsoft\Ecommerce\Fields\OrderContactFields;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\ExposesOrderEarnSummary;
use Modules\Sirsoft\Ecommerce\Http\Resources\Traits\HasMultiCurrencyPrices;
use Modules\Sirsoft\Ecommerce\Models\OrderCashReceipt;
use Modules\Sirsoft\Ecommerce\Services\ClaimPaymentService;
use Modules\Sirsoft\Ecommerce\Services\ClaimScopeGuard;
use Modules\Sirsoft\Ecommerce\Services\CurrencyConversionService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\OrderRefundRequestService;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;
use Modules\Sirsoft\Ecommerce\Support\MemberDisplayName;
use Modules\Sirsoft\Ecommerce\Support\OrderPersonalPayments;
use Modules\Sirsoft\Ecommerce\Support\OrderProgressSteps;
use Modules\Sirsoft\Ecommerce\Support\ShippingPolicySnapshot;

/**
 * 주문 상세 리소스
 */
class OrderResource extends BaseApiResource
{
    use ExposesOrderEarnSummary;
    use HasMultiCurrencyPrices;

    /**
     * 리소스를 배열로 변환
     *
     * @param  Request  $request  요청
     * @return array<string, mixed> 직렬화된 주문 리소스 배열
     */
    public function toArray(Request $request): array
    {
        // 주문 시점 기준 통화 — 과거 주문의 *_formatted 는 설정 변경과 무관하게 이 통화로 고정 표기한다.
        $orderCurrency = $this->resolveOrderBaseCurrencyCode($this->resource);
        // 주문 시점 통화 스냅샷 — 소수 자릿수를 현재 설정이 아닌 주문 시점 값으로 고정 (공개 #91 후속).
        $currencySnapshot = $this->resource->currency_snapshot ?? null;
        $this->withCurrencySnapshot($currencySnapshot);

        // 클레임 추가결제 실수납 합계 — 결제 완료 건의 청구액에서 부분 환급을 뺀 값. 주문 1건당 집계 1회.
        // 산정은 ClaimPaymentService 의 게터를 경유한다 — 같은 값을 리소스가 저장소에서 따로 집계하면
        // 뒤에 이 합계의 정의가 바뀔 때(예: 환급 반영 범위) 두 곳이 갈린다. 단건 상세 전용이라
        // 목록에서 행마다 해석되지 않는다(목록은 OrderListResource).
        $claimPaid = app(ClaimPaymentService::class)->paidTotalForOrder($this->resource);

        // 현금 환불 중 「마일리지로 환불」로 지급한 몫(Q3) — `total_refunded_amount` 안에 들어 있는 그중
        // 내역이다. 결제행은 결제완료로 남으므로(Q16) 상세가 따로 말하지 않으면 그 돈의 행방이 보이지
        // 않는다. 단건 상세 전용이다(목록은 OrderListResource).
        $mileageCredited = app(OrderRefundRequestService::class)->mileageCreditedTotalForOrder($this->resource);

        // 결제 통화(order_currency) — 유저가 선택·결제한 통화. base 통화와 다를 때 화면에 함께 표기한다.
        $paymentCurrency = $this->currency
            ?: (data_get($this->currency_snapshot, 'order_currency') ?: $orderCurrency);

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            // 주문 금액 표기 기준 통화(base_currency) — 모든 *_formatted 의 통화. 다통화 병기 시 base 제외 필터에 사용.
            'base_currency' => $orderCurrency,
            // 결제 통화(order_currency) + base≠결제 통화 여부.
            'payment_currency' => $paymentCurrency,
            'is_cross_currency' => $paymentCurrency !== $orderCurrency,
            'order_status' => $this->order_status,
            'order_status_label' => $this->order_status ? $this->order_status->label() : null,
            'order_status_variant' => $this->order_status ? $this->order_status->variant() : null,
            // 아이콘 의미 토큰(status-*) — 글리프 이름이 아니다. 템플릿 Icon 이 해석한다.
            'order_status_icon' => $this->order_status ? $this->order_status->icon() : null,
            // 진행단계 배열 — 관리자·회원·비회원 상세가 같은 배열로 스텝퍼를 그린다(OrderProgressSteps 단일 출처).
            'progress_steps' => OrderProgressSteps::for($this->resource),
            // 부분취소 파생 플래그 — 일부 옵션만 취소된 주문(취소옵션 ∧ 잔여 활성옵션). 별도 order_status 아님.
            // 주문 상태는 잔여 활성 옵션 기준으로 결정되고, "일부 취소됨" 표시는 이 플래그로 한다 (partial_cancelled 제거).
            'is_partially_cancelled' => $this->isPartiallyCancelled(),
            // 결제 이후 단계(결제완료 ~ 구매확정) — 관리자 입금확인 창이 상태 문자열 대신 이 값으로 안내를 가른다.
            'is_past_payment' => $this->order_status?->isPastPayment() ?? false,
            'order_device' => $this->order_device,
            'order_device_label' => $this->order_device ? $this->order_device->label() : null,
            'is_first_order' => $this->is_first_order,

            // 금액
            'subtotal_amount' => $this->roundToOrderCurrency($this->subtotal_amount, $orderCurrency),
            'subtotal_amount_formatted' => $this->formatOrderCurrency($this->subtotal_amount, $orderCurrency),
            'total_discount_amount' => $this->roundToOrderCurrency($this->total_discount_amount, $orderCurrency),
            'total_discount_amount_formatted' => $this->formatOrderCurrency($this->total_discount_amount, $orderCurrency),
            // 판매가 할인 종류별·등급 배송비 혜택
            ...collect(['total_timesale_discount_amount', 'total_exhibition_discount_amount', 'total_grade_discount_amount', 'total_sale_discount_amount', 'total_grade_shipping_discount_amount'])
                ->flatMap(fn (string $key) => [
                    $key => $this->roundToOrderCurrency((float) $this->{$key}, $orderCurrency),
                    $key.'_formatted' => $this->formatOrderCurrency((float) $this->{$key}, $orderCurrency),
                ])->all(),
            // 주문 당시 등급 (스냅샷 — 등급 이름을 바꾸거나 지워도 주문 때 이름)
            'user_grade' => is_array($this->user_grade_snapshot) ? [
                'id' => $this->user_grade_snapshot['id'] ?? null,
                'name' => LocalizedValue::pick($this->user_grade_snapshot['name'] ?? [], app()->getLocale()),
                'color' => $this->user_grade_snapshot['badge_color'] ?? null,
                // 아이콘은 스냅샷에 없다 — 지금 등급의 것을 쓰고, 지워진 등급이면 화면이 이름으로 그린다
                'icon_spec' => app(MemberGradeService::class)->badgeOf($this->user_grade_snapshot['id'] ?? null)['badge_icon_spec'] ?? null,
            ] : null,
            'total_shipping_amount' => $this->roundToOrderCurrency($this->total_shipping_amount, $orderCurrency),
            'total_shipping_amount_formatted' => $this->formatOrderCurrency($this->total_shipping_amount, $orderCurrency),
            'total_amount' => $this->roundToOrderCurrency($this->total_amount, $orderCurrency),
            'total_amount_formatted' => $this->formatOrderCurrency($this->total_amount, $orderCurrency),
            'total_paid_amount' => $this->roundToOrderCurrency($this->total_paid_amount, $orderCurrency),
            'total_paid_amount_formatted' => $this->formatOrderCurrency($this->total_paid_amount, $orderCurrency),
            // 입금 필요액 — base 통화(base_currency) 기준. 금액 구성 표시에만 쓴다.
            'total_due_amount' => $this->roundToOrderCurrency((float) $this->total_due_amount, $orderCurrency),
            'total_due_amount_formatted' => $this->formatOrderCurrency((float) $this->total_due_amount, $orderCurrency),
            // 결제 통화(payment_currency) 기준 실청구액 — 무통장 입금확인 모달의 표시·기본 입금액 SSoT.
            // 서버의 금액 검증(OrderProcessingService::validatePaymentAmount 2단계)이 이 값과 대조하므로,
            // 화면이 base 금액을 대신 보내면 base≠결제 통화인 주문은 **항상** 422 가 되어 입금확인이 불가능해진다.
            // 최소 화폐단위 정수(KRW ×1, 소수통화 ×10^n) — 서버가 받는 단위와 동일하다.
            'total_due_charge_amount' => $this->resolvePaymentChargeAmount(),
            'total_due_charge_amount_formatted' => $this->formatCurrencyPrice(
                $this->resolvePaymentChargeAmount() / (10 ** $this->getDecimalPlacesForCurrency($paymentCurrency)),
                $paymentCurrency
            ),
            // 입금자명(무통장 입금확인 모달 기본값) — payment 관계 로드 시에만 노출 (N+1 방지)
            'depositor_name' => $this->whenLoaded('payment', fn () => $this->payment?->depositor_name),
            'total_cancelled_amount' => $this->roundToOrderCurrency($this->total_cancelled_amount, $orderCurrency),
            'total_cancelled_amount_formatted' => $this->formatOrderCurrency($this->total_cancelled_amount, $orderCurrency),
            // 취소가 일어났는데 발급 완료 세금계산서가 그대로 남아 있는가 (P15).
            //
            // 세금계산서는 취소·부분취소에 반응하지 않는다 — 현금영수증과 달리 취소·재발급
            // 경로가 없고, 국세청 연동 자동화는 이번 범위 밖이다(§12-A). 그래서 **누락을
            // 드러내는** 플래그를 낸다: 관리자 주문상세가 이 값으로 경고 배지를 세운다.
            // 표시가 없으면 운영자는 계산서가 이미 정리된 줄 알고 넘어가고, 어긋남은 신고
            // 시점에야 드러난다.
            //
            // 판정은 **적재된 관계에서만** 한다. Resource 는 행마다 실행되므로 여기서
            // `taxInvoices()` 를 재쿼리하면 주문 목록 한 페이지가 행 수만큼의 추가 쿼리를
            // 부른다. 이 값을 읽는 곳은 관리자 주문상세 하나뿐이고 그 경로는 관계를 적재하므로
            // (`OrderRepository::findWithRelations`), 목록에서는 키 자체가 나오지 않는다 —
            // 화면은 `=== true` 로 판정하므로 키 부재는 배지 미표시와 같다.
            'tax_invoice_needs_review' => $this->whenLoaded(
                'taxInvoices',
                fn (): bool => (float) $this->total_cancelled_amount > 0
                    && $this->taxInvoices->contains(
                        fn ($invoice): bool => ($invoice->invoice_status instanceof TaxInvoiceStatusEnum
                            ? $invoice->invoice_status->value
                            : (string) $invoice->invoice_status) === TaxInvoiceStatusEnum::ISSUED->value
                    ),
            ),
            'total_refunded_amount' => $this->roundToOrderCurrency($this->total_refunded_amount, $orderCurrency),
            'total_refunded_amount_formatted' => $this->formatOrderCurrency($this->total_refunded_amount, $orderCurrency),
            'total_refunded_points_amount' => $this->roundToOrderCurrency($this->total_refunded_points_amount, $orderCurrency),
            'total_refunded_points_amount_formatted' => $this->formatOrderCurrency($this->total_refunded_points_amount, $orderCurrency),
            'total_refunded_mileage_credit_amount' => $this->roundToOrderCurrency($mileageCredited, $orderCurrency),
            'total_refunded_mileage_credit_amount_formatted' => $this->formatOrderCurrency($mileageCredited, $orderCurrency),

            // 클레임 추가결제 합계 (교환·반품 청구액의 실수납 합계 — 부분 환급 차감, 0원이면 화면 미표시)
            // 주문 총 배송비와 분리해 표기한다(§2 해석 확정). ClaimPaymentService::paidTotalForOrder 가 SSoT.
            'claim_additional_paid_total' => $this->roundToOrderCurrency($claimPaid['amount'], $orderCurrency),
            'claim_additional_paid_total_formatted' => $this->formatOrderCurrency($claimPaid['amount'], $orderCurrency),
            'mc_claim_additional_paid_total' => $this->formatStoredMultiCurrency($claimPaid['mc'] ?: null),

            // 할인 상세
            'total_product_coupon_discount_amount' => $this->roundToOrderCurrency($this->total_product_coupon_discount_amount, $orderCurrency),
            'total_product_coupon_discount_amount_formatted' => $this->formatOrderCurrency($this->total_product_coupon_discount_amount, $orderCurrency),
            'total_order_coupon_discount_amount' => $this->roundToOrderCurrency($this->total_order_coupon_discount_amount, $orderCurrency),
            'total_order_coupon_discount_amount_formatted' => $this->formatOrderCurrency($this->total_order_coupon_discount_amount, $orderCurrency),
            'total_coupon_discount_amount' => $this->roundToOrderCurrency($this->total_coupon_discount_amount, $orderCurrency),
            'total_coupon_discount_amount_formatted' => $this->formatOrderCurrency($this->total_coupon_discount_amount, $orderCurrency),
            'total_code_discount_amount' => $this->roundToOrderCurrency($this->total_code_discount_amount, $orderCurrency),
            'total_code_discount_amount_formatted' => $this->formatOrderCurrency($this->total_code_discount_amount, $orderCurrency),
            // 배송비 쿠폰 할인 — 총 할인(total_discount_amount)에 들지 않으므로 결제정보가 따로 줄을 그려야 내역이 최종 결제금액과 맞는다
            'shipping_discount_amount' => $this->roundToOrderCurrency($this->shipping_discount_amount, $orderCurrency),
            'shipping_discount_amount_formatted' => $this->formatOrderCurrency($this->shipping_discount_amount, $orderCurrency),

            // 마일리지/예치금
            'total_points_used_amount' => $this->roundToOrderCurrency($this->total_points_used_amount, $orderCurrency),
            // 사용 마일리지를 차감하지 않은 주문인가(Q15) — 그 마일리지는 고객이 낸 적 없는 돈이라 취소·반품·환불에서 돌려주지
            // 않는다. 회원 신청 화면이 「0 (차감되지 않은 마일리지)」로 이유를 보이고 환불 우선순위 선택을 숨기는 근거다.
            'points_not_deducted' => (float) $this->total_points_used_amount > 0 && ! $this->is_mileage_deducted,
            'total_points_used_amount_formatted' => $this->formatOrderCurrency($this->total_points_used_amount, $orderCurrency),
            'total_deposit_used_amount' => $this->roundToOrderCurrency($this->total_deposit_used_amount, $orderCurrency),
            'total_deposit_used_amount_formatted' => $this->formatOrderCurrency($this->total_deposit_used_amount, $orderCurrency),
            'total_earned_points_amount' => $this->roundToOrderCurrency($this->total_earned_points_amount, $orderCurrency),
            'total_earned_points_amount_formatted' => $this->formatEarnedPoints($this->total_earned_points_amount),
            // 클레임 뒤 실제 기준의 적립 완료·남은 예정(Q13) — 화면은 이 두 값을 그린다. 위 목표액은 호환을 위해 그대로 둔다.
            ...$this->orderEarnSummaryFields($this->resource),

            // 다중 통화 금액 (주문 시점 스냅샷)
            'mc_subtotal_amount' => $this->formatStoredMultiCurrency($this->mc_subtotal_amount),
            'mc_total_discount_amount' => $this->formatStoredMultiCurrency($this->mc_total_discount_amount),
            'mc_total_shipping_amount' => $this->formatStoredMultiCurrency($this->mc_total_shipping_amount),
            'mc_total_amount' => $this->formatStoredMultiCurrency($this->mc_total_amount),
            'mc_total_product_coupon_discount_amount' => $this->formatStoredMultiCurrency($this->mc_total_product_coupon_discount_amount),
            'mc_total_order_coupon_discount_amount' => $this->formatStoredMultiCurrency($this->mc_total_order_coupon_discount_amount),
            'mc_total_coupon_discount_amount' => $this->formatStoredMultiCurrency($this->mc_total_coupon_discount_amount),
            'mc_total_code_discount_amount' => $this->formatStoredMultiCurrency($this->mc_total_code_discount_amount),
            'mc_total_points_used_amount' => $this->formatStoredMultiCurrency($this->mc_total_points_used_amount),
            'mc_total_deposit_used_amount' => $this->formatStoredMultiCurrency($this->mc_total_deposit_used_amount),

            // 수량
            'item_count' => $this->item_count,
            // 수량·정가 합계는 판매가·결제액(헤더)과 같은 「남은 상품」 기준이다 — 취소 행·교환완료 원 행·
            // 진행 중 교환 후속 행을 빼야 합계 줄이 한 기준으로 선다(부분취소 주문에서 정가만 취소분을 더했다).
            'total_quantity' => $this->whenLoaded('options', fn () => $this->resource->accountableOptions()->sum('quantity'), 0),

            // 정가 합계 (스냅샷 기준)
            'total_list_price' => $this->whenLoaded('options', fn () => $this->roundToOrderCurrency($this->accountableListPriceTotal(), $orderCurrency), 0),
            'total_list_price_formatted' => $this->whenLoaded('options', fn () => $this->formatOrderCurrency($this->accountableListPriceTotal(), $orderCurrency), $this->formatOrderCurrency(0, $orderCurrency)),

            // 일시 — raw ISO 와 사용자 타임존 변환된 *_formatted 를 함께 제공 (프론트 raw 처리 + 백엔드 사전 포맷 양쪽 지원)
            'ordered_at' => $this->ordered_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: paired with *_formatted user-tz field
            'ordered_at_formatted' => $this->formatDateTimeStringForUser($this->ordered_at),
            'paid_at' => $this->paid_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: paired with *_formatted user-tz field
            'paid_at_formatted' => $this->formatDateTimeStringForUser($this->paid_at),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: paired with *_formatted user-tz field
            'confirmed_at_formatted' => $this->formatDateTimeStringForUser($this->confirmed_at),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: paired with *_formatted user-tz field
            'cancelled_at_formatted' => $this->formatDateTimeStringForUser($this->cancelled_at),
            'delivered_at' => $this->delivered_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: raw ISO consumed by FE (legacy field, no *_formatted pair)

            // 세금
            'total_tax_amount' => $this->roundToOrderCurrency($this->total_tax_amount, $orderCurrency),
            'total_tax_amount_formatted' => $this->formatOrderCurrency($this->total_tax_amount, $orderCurrency),
            'total_vat_amount' => $this->roundToOrderCurrency($this->total_vat_amount, $orderCurrency),
            'total_vat_amount_formatted' => $this->formatOrderCurrency($this->total_vat_amount, $orderCurrency),
            // 과세 공급가액(과세금액 − 영세 − 부가세) — 영수증의 "과세금액" 표시 SSoT (PG 영수증 레이아웃 인라인 계산 대체).
            // 영세는 결제사에 면세로 넘기므로 영수증 블록에서는 「영세 금액」 줄로 따로 보이고 공급가액에 섞지 않는다.
            'total_taxable_supply_amount' => $this->roundToOrderCurrency($this->taxableSupplyAmount(), $orderCurrency),
            'total_taxable_supply_amount_formatted' => $this->formatOrderCurrency($this->taxableSupplyAmount(), $orderCurrency),
            // 영세 금액(과세금액에 포함, 부가세 0)
            'total_zero_rated_amount' => $this->roundToOrderCurrency((float) ($this->total_zero_rated_amount ?? 0), $orderCurrency),
            'total_zero_rated_amount_formatted' => $this->formatOrderCurrency((float) ($this->total_zero_rated_amount ?? 0), $orderCurrency),
            'total_tax_free_amount' => $this->roundToOrderCurrency($this->total_tax_free_amount, $orderCurrency),
            'total_tax_free_amount_formatted' => $this->formatOrderCurrency($this->total_tax_free_amount, $orderCurrency),

            // 회원 정보 — 이름은 표시 이름이다(관리자 화면은 이커머스 관리자 영역, 그 밖은 사이트 기본). 실명은 회원 조회 권한이
            // 있는 관리자에게만 `real_name` 으로 더해진다. 아래 주문자 이름과 수령인은 표시 이름과 무관하게 주문서에 적힌 그대로다.
            'user' => $this->whenLoaded('user', fn () => [
                'uuid' => $this->user->uuid,
                ...MemberDisplayName::staffFields($this->user, $request),
                'email' => $this->canExposeMemberEmail($request, $this->user->id) ? $this->user->email : null,
            ]),
            'user_id' => $this->user?->uuid,
            'user_login_id' => $this->user?->login_id,

            // 주문자 정보 (배송지에서 플래튼)
            'orderer_name' => $this->shippingAddress?->orderer_name,
            'orderer_phone' => $this->shippingAddress?->orderer_phone,
            'orderer_tel' => $this->shippingAddress?->orderer_tel,
            'orderer_email' => $this->shippingAddress?->orderer_email,

            // 수취인 정보 (배송지에서 플래튼)
            'recipient_name' => $this->shippingAddress?->recipient_name,
            'recipient_phone' => $this->shippingAddress?->recipient_phone,
            'recipient_tel' => $this->shippingAddress?->recipient_tel,
            'recipient_zipcode' => $this->shippingAddress?->zipcode,
            'recipient_address' => $this->shippingAddress?->address,
            'recipient_detail_address' => $this->shippingAddress?->address_detail,
            'delivery_memo' => $this->shippingAddress?->delivery_memo,
            'delivery_memo_label' => $this->shippingAddress?->delivery_memo_label,
            // 희망배송일 — 시각이 없는 달력 날짜. 라벨은 요일을 붙인 보기용 글자
            'desired_delivery_date' => $this->desired_delivery_date,
            'desired_delivery_date_label' => $this->desiredDeliveryDateLabel(),

            // 주문서 추가 항목 값 (운영자가 추가한 항목, 다른 확장이 기여한 항목). 값이 있는 것만 `{key, label, section, display_value}`
            'extra_fields' => app(OrderContactFields::class)->valuesFor($this->resource),
            // 추가 항목의 수정 칸 (배송 전 주문에만 항목 계약과 저장값이 실린다)
            'extra_fields_form' => app(OrderContactFields::class)->editForm($this->resource),

            // 주문 옵션 (품목) — 주문 시점 통화를 자식에 전파. 클레임 점유 수량은 옵션마다 구하면
            // 옵션 수 × 3 쿼리라 여기서 한 번에 구해 주입한다.
            'options' => $this->whenLoaded('options', function () use ($orderCurrency, $currencySnapshot) {
                $locked = OrderOptionResource::lockedQuantitiesFor($this->options);
                $earnStates = $this->id ? app(UserMileageService::class)->earnStates([(int) $this->id]) : [];

                return OrderOptionResource::collection($this->options)->each(
                    fn ($r) => $r->withOrderCurrency($orderCurrency)
                        ->withCurrencySnapshot($currencySnapshot)
                        ->withClaimLockedQuantity($locked[(int) $r->resource->id] ?? null)
                        ->withEarnState($earnStates[(int) $r->resource->id] ?? null)
                );
            }),

            // 배송지 정보
            'shipping_address' => new OrderAddressResource($this->whenLoaded('shippingAddress')),
            'billing_address' => new OrderAddressResource($this->whenLoaded('billingAddress')),

            // 결제 정보
            'payment' => $this->whenLoaded('payment', fn () => (new OrderPaymentResource($this->payment))->withOrderCurrency($orderCurrency)->withCurrencySnapshot($currencySnapshot)),
            'payments' => $this->whenLoaded('payments', fn () => OrderPaymentResource::collection($this->payments)->each(
                fn ($r) => $r->withOrderCurrency($orderCurrency)->withCurrencySnapshot($currencySnapshot)
            )),

            // 현금영수증 — 현재 활성 영수증 1건(없으면 null). 발급 카드의 "발급완료" 상태 근거.
            // 통화 스냅샷은 명시 캡처가 필요하다 — 형제 항목들이 쓰는 화살표 함수와 달리 이
            // 클로저는 자동 캡처가 없어, use 목록에서 빠지면 undefined 로 떨어져 주문 시점
            // 통화(자릿수·절사 규칙)가 전파되지 않는다.
            'cash_receipt' => $this->whenLoaded('cashReceipts', function () use ($orderCurrency, $paymentCurrency, $currencySnapshot) {
                $active = OrderCashReceipt::filterActive($this->cashReceipts)[0] ?? null;

                return $active
                    ? (new CashReceiptResource($active))->withOrderCurrency($orderCurrency)->withCurrencySnapshot($currencySnapshot)->withReceiptCurrency($paymentCurrency)
                    : null;
            }),
            // 발급/취소 전체 이력 — 관리자 화면의 "취소 성공 + 재발급 실패" 경고 배지 판정 근거.
            'cash_receipts' => $this->whenLoaded('cashReceipts', fn () => CashReceiptResource::collection(
                $this->cashReceipts->sortByDesc('id')->values()
            )->each(fn ($r) => $r->withOrderCurrency($orderCurrency)->withCurrencySnapshot($currencySnapshot)->withReceiptCurrency($paymentCurrency))),

            // 배송 정보
            'shippings' => $this->whenLoaded('shippings', fn () => OrderShippingResource::collection($this->shippings)->each(
                fn ($r) => $r->withOrderCurrency($orderCurrency)->withCurrencySnapshot($currencySnapshot)
            )),

            // 취소 이력 (취소 사유·상세 사유·취소일시 표시용) — 최근 취소가 먼저 오도록 정렬
            'cancels' => OrderCancelResource::collection($this->whenLoaded('cancels')),

            // 프로모션/배송정책 스냅샷
            'promotions_applied_snapshot' => $this->promotions_applied_snapshot,
            // 항상 신형 구조(`{items: [...], address: {...}}`)로 정규화해 내보낸다.
            // 백필 전 구형 행이 남아 있어도 화면은 한 형태만 보면 되고, `items` 가 JSON
            // 배열로 직렬화되므로 프론트의 `.find(...)` 가 안전하다. 상품별 배송비 표기는 보는 사람의 언어로 다시 만든다.
            'shipping_policy_applied_snapshot' => ShippingPolicySnapshot::forViewer(
                $this->shipping_policy_applied_snapshot
            ),

            // 메모 — 관리자 메모는 관리자 응답에만 싣는다. 고객 주문 상세도 이 Resource 를 쓰므로
            // 게이트가 없으면 고객이 자기 주문에 달린 관리자 내부 메모를 받는다(필드는 유지, 값만 null).
            'admin_memo' => $this->canExposeAdminNote($request) ? $this->admin_memo : null,
            'customer_memo' => $this->customer_memo,

            // 원 주문에 연결된 개인결제 — 주문 상세 「추가 결제」 칸. 주문 금액에는 합치지 않는다(D4).
            'personal_payments' => OrderPersonalPayments::summaries($this->resource),

            // 시스템 — raw ISO 메타 (프론트가 자체 타임존 처리)
            'created_at' => $this->created_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: system meta raw ISO consumed by FE
            'updated_at' => $this->updated_at?->toIso8601String(), // audit:allow datetime-display-user-timezone reason: system meta raw ISO consumed by FE

            ...$this->resourceMeta($request),
        ];
    }

    /**
     * 소유자 필드명을 반환합니다.
     *
     * @return string|null 소유자 필드명
     */
    protected function ownerField(): ?string
    {
        return 'user_id';
    }

    /**
     * 리소스별 권한 매핑을 반환합니다.
     *
     * @return array<string, string>
     */
    protected function abilityMap(): array
    {
        return [
            'can_read' => 'sirsoft-ecommerce.orders.read',
            'can_update' => 'sirsoft-ecommerce.orders.update',
        ];
    }

    /**
     * 능력 맵에 주문 취소 가능 여부와 환불 실행 가능 여부를 추가합니다.
     *
     * can_cancel은 단순 권한이 아닌 "상태 + 환경설정 + 권한" 복합 조건이므로
     * resolveAbilities()를 override하여 동적으로 계산합니다.
     *
     * 이 리소스는 관리자 주문 상세와 회원 주문 상세가 함께 쓰므로 두 축의 키가 한 맵에 실린다 —
     * `can_read`·`can_update`·`can_execute_refund` 는 관리자 축(`orders.*`·`claims.execute-refund`),
     * `can_cancel` 은 회원 축(`user-orders.cancel`)이다. 각 화면은 자기 축의 키만 읽는다(관리자 화면은 can_cancel 을,
     * 회원 화면은 관리자 키를 쓰지 않는다). 회원 응답에서 관리자 키는 늘 false 다.
     *
     * @param  Request  $request  HTTP 요청 객체
     * @return array<string, bool> 능력 불리언 맵
     */
    protected function resolveAbilities(Request $request): array
    {
        $abilities = parent::resolveAbilities($request);

        $cancellableStatuses = module_setting(
            'sirsoft-ecommerce',
            'order_settings.cancellable_statuses',
            ['payment_complete']
        );

        $abilities['can_cancel'] = $this->resource->isCancellable($cancellableStatuses)
            && PermissionHelper::check('sirsoft-ecommerce.user-orders.cancel');

        // 관리자 주문 상세의 환불 실행 축 — 취소 창 「환불까지 한 번에 처리」·결제 플러그인 [환불 재시도] 를 잠그는 키다.
        // 주문(orders) 리소스의 권한이 아니라 클레임 환불 실행 권한이라 abilityMap 에 섞지 않고 여기서 계산한다.
        // 서버는 같은 권한과 권한 범위(「본인만」 등)로 403 을 낸다(`OrderClaimController::canAutoAdvanceRefund()`). 회원 응답에서는 늘 false 다.
        $abilities['can_execute_refund'] = app(ClaimScopeGuard::class)->canAccessOrder($this->resource, 'sirsoft-ecommerce.claims.execute-refund');

        return $abilities;
    }

    /**
     * 결제 통화 기준 실청구액(최소 화폐단위 정수)을 반환합니다.
     *
     * 서버의 금액 검증과 같은 해석기를 쓴다 — 화면과 서버가 다른 함수로 각자 계산하면
     * 반올림·절사 규칙이 어긋나는 순간 조용히 갈라진다.
     *
     * @return int 결제 통화 최소 화폐단위 청구액 (환율 미설정 등 산출 불가 시 base 금액으로 폴백)
     */
    protected function resolvePaymentChargeAmount(): int
    {
        try {
            return app(CurrencyConversionService::class)->resolveOrderPaymentChargeAmount($this->resource);
        } catch (\Throwable $e) {
            // 환율 스냅샷이 비었거나 손상된 과거 주문 — 응답 전체를 500 으로 만들지 않는다.
            return (int) round((float) $this->total_due_amount);
        }
    }

    /**
     * 회계 주체 행(`Order::accountableOptions()`)의 정가 × 수량 합계를 구합니다.
     *
     * 정가는 주문 시점 스냅샷을 쓰고, 스냅샷에 정가가 없는 옛 주문은 단가로 떨어진다.
     *
     * @return float 정가 합계 (주문 통화 반올림 전)
     */
    protected function accountableListPriceTotal(): float
    {
        return (float) $this->resource->accountableOptions()->sum(
            fn ($option) => ($option->getSnapshotListPrice() ?? $option->unit_price) * $option->quantity
        );
    }

    /**
     * 과세 공급가액(영세 제외 과세금액 − 부가세)을 구합니다.
     *
     * @return float 공급가액
     */
    private function taxableSupplyAmount(): float
    {
        return (float) $this->total_tax_amount - (float) ($this->total_zero_rated_amount ?? 0) - (float) $this->total_vat_amount;
    }
}
