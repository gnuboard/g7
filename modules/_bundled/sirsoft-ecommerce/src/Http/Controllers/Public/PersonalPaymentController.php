<?php

namespace Modules\Sirsoft\Ecommerce\Http\Controllers\Public;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Http\Controllers\Admin\PersonalPaymentController as AdminPersonalPaymentController;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment\PayPersonalPaymentRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment\PersonalPaymentCashReceiptRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment\PersonalPaymentWindowClosedRequest;
use Modules\Sirsoft\Ecommerce\Http\Requests\Public\PersonalPayment\ShowPersonalPaymentRequest;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCashReceiptService;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentReturnTicket;

/**
 * 개인결제 공개 API (로그인 불필요 — 링크 토큰이 권한이다)
 *
 * 토큰이 없거나 삭제·재발급으로 무효면 언제나 같은 404 를 준다(존재 여부를 흘리지 않는다).
 */
class PersonalPaymentController extends PublicBaseController
{
    /**
     * @param  PersonalPaymentCheckoutService  $checkout  결제 흐름
     * @param  PersonalPaymentCashReceiptService  $cashReceipts  현금영수증
     */
    public function __construct(
        private PersonalPaymentCheckoutService $checkout,
        private PersonalPaymentCashReceiptService $cashReceipts,
    ) {}

    /**
     * 결제 화면 데이터
     *
     * @param  ShowPersonalPaymentRequest  $request  요청
     * @param  string  $token  링크 토큰
     * @return JsonResponse 응답
     */
    public function show(ShowPersonalPaymentRequest $request, string $token): JsonResponse
    {
        $payment = $this->checkout->findByToken($token);

        if ($payment === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.link_not_found', 404);
        }

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.retrieved', $this->checkout->publicView($payment, $this->viewer()));
    }

    /**
     * 결제 시작
     *
     * @param  PayPersonalPaymentRequest  $request  요청
     * @param  string  $token  링크 토큰
     * @return JsonResponse 응답
     */
    public function pay(PayPersonalPaymentRequest $request, string $token): JsonResponse
    {
        $payment = $this->checkout->findByToken($token);

        if ($payment === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.link_not_found', 404);
        }

        try {
            $result = $this->checkout->pay($payment, $request->validated(), $this->viewer());

            // 결제를 시작한 브라우저에 복귀 표를 심는다 — 서명 없는 PG 복귀·닫힘 보고가 번호만으로 링크를 얻거나 시도를 닫지 못하게.
            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.pay_started', $result)
                ->withCookie(PersonalPaymentReturnTicket::issue($payment, $token));
        } catch (PersonalPaymentException $e) {
            return AdminPersonalPaymentController::exceptionResponse($e);
        } catch (\Throwable $e) {
            Log::error('[personal_payment] 결제 시작 오류', ['payment_number' => $payment->payment_number, 'error' => $e->getMessage()]);

            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.server_error', 500);
        }
    }

    /**
     * 결제 완료 뒤 현금영수증 신청
     *
     * @param  PersonalPaymentCashReceiptRequest  $request  요청
     * @param  string  $token  링크 토큰
     * @return JsonResponse 응답
     */
    public function cashReceipt(PersonalPaymentCashReceiptRequest $request, string $token): JsonResponse
    {
        $payment = $this->checkout->findByToken($token);

        if ($payment === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.link_not_found', 404);
        }

        try {
            $receipt = $this->cashReceipts->requestByCustomer($payment, (string) $request->validated('type'), (string) $request->validated('identifier'), $request->validated('identifier_type'));

            if ($receipt->issue_status?->value !== 'COMPLETED') {
                return ResponseHelper::error('messages.personal_payment.cash_receipt_failed', 422, ['code' => 'cash_receipt_failed'], ['message' => ''], 'sirsoft-ecommerce', ['code' => 'cash_receipt_failed']);
            }

            return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.cash_receipt_issued', $this->cashReceipts->summary($payment));
        } catch (PersonalPaymentException $e) {
            return AdminPersonalPaymentController::exceptionResponse($e);
        }
    }

    /**
     * 결제창 닫힘 보고 — 진행 중인 시도만 닫고 보류 마일리지를 돌려준다(결제 상태는 그대로, 다시 결제할 수 있다).
     *
     * 링크 토큰이 권한이다(추측할 수 없는 값). 결제 번호만으로 받는 플러그인 공용 보고 주소는 쓰지 않는다 — 번호는 영수증·알림에
     * 보이는 값이라, 그것만으로 남의 시도를 닫을 수 있게 하면 진행 중 결제가 엉뚱하게 끊길 수 있다.
     *
     * @param  PersonalPaymentWindowClosedRequest  $request  요청 (code 선택)
     * @param  string  $token  링크 토큰
     * @return JsonResponse 응답
     */
    public function windowClosed(PersonalPaymentWindowClosedRequest $request, string $token): JsonResponse
    {
        $payment = $this->checkout->findByToken($token);

        if ($payment === null) {
            return ResponseHelper::moduleError('sirsoft-ecommerce', 'messages.personal_payment.link_not_found', 404);
        }

        $code = substr(preg_replace('/[^A-Za-z0-9_.-]/', '', (string) $request->input('code', 'USER_CANCEL')) ?? '', 0, 50) ?: 'USER_CANCEL';
        $closed = $this->checkout->closeOpenAttempt($payment, $code);

        return ResponseHelper::moduleSuccess('sirsoft-ecommerce', 'messages.personal_payment.retrieved', ['closed' => $closed]);
    }

    /**
     * 로그인한 회원을 읽습니다. (공개 라우트라 인증이 없어도 된다)
     *
     * @return User|null 회원
     */
    private function viewer(): ?User
    {
        $user = Auth::guard('sanctum')->user() ?? Auth::user();

        return $user instanceof User ? $user : null;
    }
}
