<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Enums\PersonalPaymentStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\PersonalPaymentRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;

/**
 * 주문 상세(회원·비회원)의 「추가 결제」 칸 — 원 주문에 연결된 개인결제 요약
 *
 * 주문 「결제 정보」 금액은 바꾸지 않는다(D4) — 이 목록은 따로 보인다. 고객 응답이라 관리 메모·연락처는 싣지 않는다.
 * 결제 링크는 결제 대기·입금 대기·결제 완료 건에만 싣는다(주문 주인만 이 응답을 받는다 — 회원 본인·비회원 조회 토큰).
 */
final class OrderPersonalPayments
{
    /**
     * 주문의 연결 개인결제 요약을 만듭니다.
     *
     * @param  Order  $order  주문
     * @return array<int, array<string, mixed>> 요약 목록
     */
    public static function summaries(Order $order): array
    {
        $resolver = app(PaymentMethodResolver::class);

        return app(PersonalPaymentRepositoryInterface::class)->listForOrder((int) $order->id)
            ->map(function (PersonalPayment $payment) use ($resolver) {
                $paid = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid());
                $currency = (string) $payment->currency;
                $status = $payment->status;
                $showLink = $status->isOpen() || $status->isSettled();

                return [
                    'payment_number' => $payment->payment_number,
                    'title' => $payment->title,
                    'amount' => (float) $payment->amount,
                    'amount_formatted' => ecommerce_format_price((float) $payment->amount, $currency),
                    'status' => $status->value,
                    'status_label' => $status->label(),
                    'status_variant' => $status->variant(),
                    'created_at' => $payment->created_at?->toIso8601String(),
                    'expires_at' => $payment->expires_at?->toIso8601String(),
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                    'payment_method_label' => $paid !== null ? ($paid->payment_method === 'mileage' ? __('sirsoft-ecommerce::messages.personal_payment.mileage_payment') : $resolver->label((string) $paid->payment_method)) : null,
                    'receipt_url' => $paid?->receipt_url,
                    'mileage_used' => (float) ($paid?->mileage_amount ?? 0),
                    'mileage_earned' => (float) $payment->mileage_earned_amount,
                    'can_pay' => $status === PersonalPaymentStatusEnum::PENDING && ! $payment->isPastDue(),
                    'link_url' => $showLink ? PersonalPaymentUrl::link((string) $payment->link_token_encrypted) : null,
                ];
            })
            ->values()
            ->all();
    }
}
