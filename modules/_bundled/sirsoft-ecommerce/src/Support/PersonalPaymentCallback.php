<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Support;

use App\Support\ScreenUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Exceptions\PersonalPaymentException;
use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;
use Modules\Sirsoft\Ecommerce\Services\PersonalPaymentCheckoutService;

/**
 * 결제 플러그인 콜백의 개인결제(PP 채번) 승인 공용 흐름입니다.
 *
 * 콜백 컨트롤러가 PP 건을 판별한 뒤의 나머지 — 승인 위임(필터 `personal_payment.approve`), 실패 코드 변환, 결제 링크
 * 화면으로의 리다이렉트 — 는 PG 와 무관하게 같으므로 여기에 모은다(`ClaimPaymentCallback` 과 같은 자리).
 * 승인 뒤 거절(금액 불일치·이중 승인)의 보상은 모듈이 `personal_payment.void_approval` 필터로 요청하고 플러그인의
 * 승인 리스너가 그 필터를 구현한다.
 */
final class PersonalPaymentCallback
{
    /**
     * 개인결제를 승인하고 결제 링크 화면으로 돌려보냅니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, mixed>  $callback  PG 콜백 파라미터
     * @return RedirectResponse 리다이렉트
     */
    public static function approveAndRedirect(PersonalPayment $payment, array $callback): RedirectResponse
    {
        try {
            $result = app(PersonalPaymentCheckoutService::class)->approve($payment, $callback);

            return redirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::success($result)));
        } catch (PersonalPaymentException $e) {
            Log::warning('[personal_payment] 콜백 승인 거절', [
                'payment_number' => $payment->payment_number,
                'code' => $e->getErrorCode(),
            ]);

            // 이미 결제된 건(같은 승인의 재전송 등)은 성공 화면이 맞다 — 화면이 서버를 다시 읽어 완료 상태를 그린다.
            if ($e->getErrorCode() === 'already_paid') {
                return redirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::success($payment)));
            }

            $code = (string) ($e->getData()['error'] ?? $e->getErrorCode());

            return redirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::fail($payment, $code)));
        } catch (\Throwable $e) {
            Log::error('[personal_payment] 콜백 승인 처리 중 예외', [
                'payment_number' => $payment->payment_number,
                'error' => $e->getMessage(),
            ]);

            return redirect(ScreenUrl::toAbsolute(PersonalPaymentRedirect::fail($payment, 'approve_failed')));
        }
    }
}
