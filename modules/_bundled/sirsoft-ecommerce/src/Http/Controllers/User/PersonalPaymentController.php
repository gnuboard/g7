<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\User;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AuthBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Sirsoft\Ecommerce\Http\Requests\User\PersonalPayment\MyPersonalPaymentListRequest;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPaymentTransaction;
use Modules\Sirsoft\Ecommerce\Services\PaymentMethodResolver;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentUrl;

/**
 * 회원 마이페이지 개인결제 목록 API (본인 것만)
 */
class PersonalPaymentController extends AuthBaseController
{
    /**
     * @param  PersonalPaymentService  $service  관리 서비스
     * @param  PaymentMethodResolver  $resolver  결제수단 이름
     */
    public function __construct(
        private PersonalPaymentService $service,
        private PaymentMethodResolver $resolver,
    ) {}

    /**
     * 목록
     *
     * @param  MyPersonalPaymentListRequest  $request  요청
     * @return JsonResponse 응답
     */
    public function index(MyPersonalPaymentListRequest $request): JsonResponse
    {
        $page = $this->service->paginateForUser((int) Auth::id(), [
            'status' => $request->query('status'),
            'per_page' => (int) $request->query('per_page', 10),
        ]);

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.list_retrieved', [
            'data' => collect($page->items())->map(fn (PersonalPayment $p) => $this->row($p))->values()->all(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * 목록 카드 한 줄 (고객용 — 관리 메모·연락처 없음)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return array<string, mixed> 카드
     */
    public function row(PersonalPayment $payment): array
    {
        $paid = $payment->transactions->first(fn (PersonalPaymentTransaction $t) => $t->isPaid());
        $currency = (string) $payment->currency;

        return [
            'payment_number' => $payment->payment_number,
            'title' => $payment->title,
            'amount' => (float) $payment->amount,
            'amount_formatted' => ecommerce_format_price((float) $payment->amount, $currency),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'status_variant' => $payment->status->variant(),
            'created_at' => $payment->created_at?->toIso8601String(),
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'refunded_amount' => (float) $payment->refunded_amount,
            'payment_method_label' => $paid !== null ? ($paid->payment_method === 'mileage' ? __('sirsoft-ecommerce::messages.personal_payment.mileage_payment') : $this->resolver->label((string) $paid->payment_method)) : null,
            'receipt_url' => $paid?->receipt_url,
            'mileage_used' => (float) ($paid?->mileage_amount ?? 0),
            'mileage_earned' => (float) $payment->mileage_earned_amount,
            // 결제 링크 화면 — 결제하기·입금 안내 보기·완료 확인이 모두 이 화면이다.
            'link_url' => PersonalPaymentUrl::link((string) $payment->link_token_encrypted),
        ];
    }
}
