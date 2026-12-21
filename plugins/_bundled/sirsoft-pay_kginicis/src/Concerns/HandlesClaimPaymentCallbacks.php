<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Concerns;

use App\Helpers\ResponseHelper;
use App\Support\ScreenUrl;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\ClaimPaymentLookup;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\ClaimPaymentRecord;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\OrderRecord;
use Modules\Sirsoft\Ecommerce\Models\ClaimPayment;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Support\ClaimPaymentCallback;
use Modules\Sirsoft\Ecommerce\Support\ClaimPaymentRedirect;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentCallback;
use Modules\Sirsoft\Ecommerce\Support\PersonalPaymentRedirect;

/**
 * PC/모바일 콜백 컨트롤러의 클레임 결제(CP 채번) 공용 분기입니다.
 *
 * 승인 위임·리다이렉트의 PG 무관 흐름은 모듈 `ClaimPaymentCallback` 이 맡고, 여기에는
 * 이 플러그인의 콜백·서명 컨트롤러가 함께 쓰는 조각(결제 건 조회, 결제창 실패 복귀,
 * 콜백 락 안의 승인 위임)만 둔다. 승인 확정 뒤 거절의 보상은 승인 리스너의 `voidApproval()` 이 맡는다.
 *
 * 결제 건 조회·청구액 계산은 이커머스 공개 계약 {@see ClaimPaymentLookup} 로 한다. 공개 Support
 * (`ClaimPaymentCallback`·`ClaimPaymentRedirect`)가 결제 건 Model 을 받으므로 그 인자만 읽기 전용 Model 조회
 * (`findClaimPaymentModel`)로 얻는다.
 *
 * 호스트 요건: 생성자에서 `PaymentGatewayBridge` 를 `$bridge` 로 주입받는다(서비스 로케이터 `app()` 로 꺼내지 않는다).
 * 승인 직렬화 헬퍼 `approveClaimPaymentSerialized()` 를 부르는 호스트는 `SerializesPaymentCallbacks` 도 함께 쓴다.
 */
trait HandlesClaimPaymentCallbacks
{
    /**
     * 클레임 결제 건을 결제번호로 되찾습니다.
     *
     * @param  string  $paymentNumber  클레임 결제번호 (CP 채번)
     * @return ClaimPaymentRecord|null 결제 건
     */
    protected function findClaimPayment(string $paymentNumber): ?ClaimPaymentRecord
    {
        return $this->bridge->findClaimPayment($paymentNumber, 'kginicis');
    }

    /**
     * 공개 Support 에 넘길 클레임 결제 건 Model 을 되찾습니다(읽기 전용 — 쓰기·조회에 쓰지 않는다).
     *
     * @param  string  $paymentNumber  클레임 결제번호 (CP 채번)
     * @return ClaimPayment|null 결제 건
     */
    protected function findClaimPaymentModel(string $paymentNumber): ?ClaimPayment
    {
        return $this->bridge->findClaimPaymentModel($paymentNumber, 'kginicis');
    }

    /**
     * 클레임 결제 건의 부모 주문을 되찾습니다.
     *
     * @param  ClaimPaymentRecord  $payment  결제 건
     * @return OrderRecord|null 부모 주문 (soft-delete 등으로 못 읽으면 null)
     */
    protected function claimPaymentOrder(ClaimPaymentRecord $payment): ?OrderRecord
    {
        return $payment->orderNumber === null
            ? null
            : $this->bridge->findOrderByNumber($payment->orderNumber, 'kginicis');
    }

    /**
     * 클레임 결제 승인을 결제번호 단위 콜백 락 안에서 수행하고 신청서 상세로 돌려보냅니다.
     *
     * 락 획득은 try **안**이다 — 대기 시간을 넘긴 `LockTimeoutException` 이 밖으로 새면 콜백이
     * 500 으로 끝나 구매자는 결제 결과를 볼 수 없다. 락을 못 얻으면 결제 건 상태만 읽어
     * 복귀 주소를 정한다({@see busyClaimCallbackRedirectUrl()}).
     *
     * @param  string  $context  콜백 문맥 (락 키 구분자 — 주문 경로와 같은 값을 쓴다)
     * @param  ClaimPayment  $payment  승인 대상 결제 건 (공개 Support 인자 — 읽기 전용)
     * @param  array  $callback  모듈 승인에 넘길 콜백 파라미터
     * @return RedirectResponse 신청서 상세로 리다이렉트
     */
    protected function approveClaimPaymentSerialized(
        string $context,
        ClaimPayment $payment,
        array $callback,
    ): RedirectResponse {
        $lock = null;

        try {
            $lock = $this->acquireOrderCallbackLock($context, (string) $payment->payment_number);

            // 보상 클로저를 넘기지 않는다 — 승인 뒤 거절의 보상은 모듈의 `claim_payment.void_approval`
            // 필터(이 플러그인 승인 리스너의 `voidApproval()`)가 맡아, API 승인 경로와 같은 한 구현이 된다.
            return ClaimPaymentCallback::approveAndRedirect($payment, $callback);
        } catch (LockTimeoutException) {
            return redirect(ScreenUrl::toAbsolute($this->busyClaimCallbackRedirectUrl($payment)));
        } finally {
            $this->releaseOrderCallbackLock($lock);
        }
    }

    /**
     * 콜백 락을 얻지 못한 클레임 결제의 복귀 주소를 정합니다.
     *
     * 락을 쥔 앞 요청이 이미 결제를 확정했으면 성공으로, 아니면 재시도 안내(`callback_locked`)로
     * 보낸다. 결제 건 상태만 읽고 아무것도 바꾸지 않는다.
     *
     * @param  ClaimPayment  $payment  결제 건
     * @return string 리다이렉트 URL
     */
    protected function busyClaimCallbackRedirectUrl(ClaimPayment $payment): string
    {
        $latest = $this->findClaimPaymentModel((string) $payment->payment_number) ?? $payment;
        $record = $this->bridge->describeClaimPayment($latest);

        Log::warning('KG Inicis: claim payment callback skipped because the callback lock is busy', [
            'payment_number' => $payment->payment_number,
            'payment_status' => $record->paymentStatus?->value,
        ]);

        return $record->isPaid
            ? ClaimPaymentRedirect::success($latest)
            : ClaimPaymentRedirect::fail($latest, 'callback_locked');
    }

    /**
     * 결제창 단계 실패(승인 이전)를 신청서 상세로 돌려보냅니다.
     *
     * @param  string  $paymentNumber  클레임 결제번호
     * @param  string|null  $errorCode  실패 코드 (null 이면 사용자 취소 — 오류 안내 없이 복귀)
     * @return RedirectResponse|null 리다이렉트 (결제 건을 못 찾으면 null — 호출부 실패 URL 로 폴백)
     */
    protected function redirectClaimWindowFailure(string $paymentNumber, ?string $errorCode): ?RedirectResponse
    {
        $payment = $this->findClaimPaymentModel($paymentNumber);

        if (! $payment) {
            Log::error('KG Inicis: claim payment not found on window failure', [
                'payment_number' => $paymentNumber,
                'error_code' => $errorCode,
            ]);

            return null;
        }

        return $errorCode === null
            ? redirect(ScreenUrl::toAbsolute(ClaimPaymentRedirect::cancelled($payment)))
            : redirect(ScreenUrl::toAbsolute(ClaimPaymentRedirect::fail($payment, $errorCode)));
    }

    /**
     * 서명 발급 요청의 클레임 결제 맥락을 검증합니다. (주문 검증 경로의 CP 대응)
     *
     * 결제창을 열기 전 클라이언트가 보낸 금액을 결제 건의 기대 청구액과 대조한다 — 주문
     * 경로의 `validateOrderContext()` 와 같은 강도(대상 존재 / 결제 가능 상태 / KRW / 구매자
     * 대조 / 금액 일치)를 클레임 결제 건에 적용한다.
     *
     * @param  Request  $request  서명 요청
     * @param  string  $paymentNumber  클레임 결제번호 (CP 채번)
     * @param  int  $price  클라이언트가 보낸 결제 금액
     * @return JsonResponse|null 거절 응답 (통과 시 null)
     */
    protected function validateClaimPaymentContext($request, string $paymentNumber, int $price)
    {
        $payment = $this->findClaimPayment($paymentNumber);

        if (! $payment) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.claim_payment_not_found', 404);
        }

        if (! $payment->isPending) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.claim_payment_not_payable', 422);
        }

        $charge = $this->bridge->resolveClaimCharge($paymentNumber);

        if ($charge === null) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.currency_not_chargeable', 422);
        }

        if (strtoupper($charge->currency) !== 'KRW') {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.krw_only', 422);
        }

        // 부모를 못 읽으면(soft-delete 등) 통과가 아니라 차단이다 — 주문이 사라진 결제 건에서
        // 구매자 대조를 통째로 건너뛰지 않는다.
        $order = $this->claimPaymentOrder($payment);
        if (! $order || ! $this->requestMatchesOrderBuyer($request, $order)) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.buyer_verification_failed', 403);
        }

        if ($price !== $charge->minorUnitAmount) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.claim_amount_mismatch', 422);
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────
    // 개인결제(PP 채번) — 클레임 결제와 같은 자리에 같은 모양의 분기를 둔다
    // ─────────────────────────────────────────────────────────────────────

    /**
     * 공개 Support 에 넘길 개인결제 Model 을 되찾습니다(읽기 전용).
     *
     * @param  string  $paymentNumber  개인결제 번호 (PP 채번)
     * @return PersonalPayment|null 개인결제
     */
    protected function findPersonalPaymentModel(string $paymentNumber): ?PersonalPayment
    {
        return $this->bridge->findPersonalPaymentModel($paymentNumber, 'kginicis');
    }

    /**
     * 개인결제 승인을 결제번호 단위 콜백 락 안에서 수행하고 결제 링크 화면으로 돌려보냅니다.
     *
     * @param  string  $context  콜백 문맥 (락 키 구분자)
     * @param  PersonalPayment  $payment  개인결제 (읽기 전용)
     * @param  array  $callback  모듈 승인에 넘길 콜백 파라미터
     * @return RedirectResponse 결제 링크 화면으로 리다이렉트
     */
    protected function approvePersonalPaymentSerialized(string $context, PersonalPayment $payment, array $callback): RedirectResponse
    {
        $lock = null;

        try {
            $lock = $this->acquireOrderCallbackLock($context, (string) $payment->payment_number);

            return PersonalPaymentCallback::approveAndRedirect($payment, $callback);
        } catch (LockTimeoutException) {
            $latest = $this->findPersonalPaymentModel((string) $payment->payment_number) ?? $payment;

            return redirect(ScreenUrl::toAbsolute($this->bridge->describePersonalPayment($latest)->isPaid
                ? PersonalPaymentRedirect::success($latest)
                : PersonalPaymentRedirect::fail($latest, 'callback_locked')));
        } finally {
            $this->releaseOrderCallbackLock($lock);
        }
    }

    /**
     * 결제창 단계 실패(승인 이전)를 결제 링크 화면으로 돌려보내고 그 시도를 닫습니다.
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @param  string|null  $errorCode  실패 코드 (null 이면 사용자 취소)
     * @return RedirectResponse|null 리다이렉트 (못 찾으면 null)
     */
    protected function redirectPersonalWindowFailure(string $paymentNumber, ?string $errorCode): ?RedirectResponse
    {
        $payment = $this->findPersonalPaymentModel($paymentNumber);

        if (! $payment) {
            Log::error('KG Inicis: personal payment not found on window failure', ['payment_number' => $paymentNumber, 'error_code' => $errorCode]);

            return null;
        }

        $this->bridge->markPersonalPaymentWindowClosed($paymentNumber, 'kginicis', $errorCode ?? 'USER_CANCEL');

        return $errorCode === null
            ? redirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::cancelled($payment)))
            : redirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::fail($payment, $errorCode)));
    }

    /**
     * 서명 발급 요청의 개인결제 맥락을 검증합니다. (결제 대기·원화·금액 일치)
     *
     * 개인결제에는 구매자 대조 축이 없다 — 링크 토큰이 권한이고, 결제 시작 API 가 이미 그 시도를 만들었다. 금액은 그 시도의
     * PG 청구액(마일리지를 뺀 몫)과 대조한다.
     *
     * @param  mixed  $request  서명 요청
     * @param  string  $paymentNumber  개인결제 번호
     * @param  int  $price  클라이언트가 보낸 결제 금액
     * @return JsonResponse|null 거절 응답 (통과 시 null)
     */
    protected function validatePersonalPaymentContext($request, string $paymentNumber, int $price)
    {
        $payment = $this->findPersonalPaymentModel($paymentNumber);

        if (! $payment) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.personal_payment_not_found', 404);
        }

        $record = $this->bridge->describePersonalPayment($payment);
        if ($record->status !== 'pending') {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.personal_payment_not_payable', 422);
        }

        $charge = $this->bridge->resolvePersonalPaymentCharge($payment);

        if (strtoupper($charge->currency) !== 'KRW') {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.krw_only', 422);
        }

        if ($price !== $charge->minorUnitAmount) {
            return ResponseHelper::pluginError('sirsoft-pay_kginicis', 'messages.responses.claim_amount_mismatch', 422);
        }

        return null;
    }
}
