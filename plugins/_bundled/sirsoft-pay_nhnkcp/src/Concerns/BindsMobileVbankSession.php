<?php

namespace Plugins\Sirsoft\PayNhnkcp\Concerns;

use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Contracts\Payment\Data\OrderRecord;
use Plugins\Sirsoft\PayNhnkcp\Support\PersonalMobileVbankState;

/**
 * 모바일 가상계좌 콜백을 인증된 결제 세션에 묶는 일회성 state.
 *
 * KCP 모바일(SmartPhone Pay)은 가상계좌 계좌번호를 서버-서버 승인이 아니라 브라우저
 * 평문 POST 로만 전달한다. 그래서 콜백만으로는 그 값이 KCP 에서 온 것인지 확인할 수
 * 없고, 주문번호만 아는 제3자가 위조 계좌를 영속시킬 수 있었다 (KVE-2026-2019).
 *
 * 방어는 KCP 가 passthrough 파라미터를 그대로 되돌려주는 성질을 이용한다 —
 * 소유자 인증을 거친 승인키 발급 시점에 nonce 를 만들어 주문에 저장하고 `param_opt_2`
 * 로 실어 보낸 뒤, 콜백에서 되돌아온 값과 대조한다. `param_opt_1` 은 간편결제 수단
 * 식별자가 이미 점유하고 있으므로 `param_opt_2` 를 쓴다.
 *
 * 발급 지점은 `auth:sanctum` 이라 nonce 는 주문 소유자의 세션에 완전히 묶인다.
 * 공격자는 피해자의 nonce 를 알 수 없다.
 *
 * 호스트 요건: 이커머스 결제 계약 `PaymentGatewayBridge` 를 `$bridge` 로 주입받는다(저장은 계약의 결제 meta 병합).
 */
trait BindsMobileVbankSession
{
    /**
     * payment_meta 안의 state 키
     */
    private const MOBILE_VBANK_STATE_KEY = 'mobile_vbank_state';

    /**
     * 모바일 가상계좌 세션 nonce 를 발급해 주문 결제 meta 에 저장합니다.
     *
     * 저장에 실패하면 null 을 반환한다 — 호출부는 nonce 없이 결제창을 열지 않는다
     * (검증 불가능한 콜백을 만들지 않기 위해서다).
     *
     * 서버가 정한 결제창 사실(에스크로 여부·결제창 site_cd)도 함께 남긴다 — 모바일 평문 발급 콜백에는 서버 승인 응답이
     * 없어, 에스크로 표식과 거래 site_cd 의 근거를 브라우저 값 대신 이 기록에서 얻는다.
     *
     * @param  OrderRecord  $order  대상 주문
     * @param  bool  $escrow  서버가 결제창에 에스크로(escw_used=Y)를 실었는지
     * @param  string  $siteCd  서버가 결제창에 실은 site_cd
     * @return string|null 발급된 nonce, 저장 실패 시 null
     */
    protected function issueMobileVbankState(OrderRecord $order, bool $escrow = false, string $siteCd = ''): ?string
    {
        if ($order->payment === null) {
            return null;
        }

        $nonce = bin2hex(random_bytes(16));

        try {
            $this->bridge->mergePaymentMeta($order->orderNumber, 'nhnkcp', [
                self::MOBILE_VBANK_STATE_KEY => [
                    'nonce' => $nonce,
                    'escrow' => $escrow,
                    'site_cd' => $siteCd,
                    // audit:allow datetime-display-user-timezone reason: ISO8601(오프셋 포함) API 기계값 — 표시는 *_formatted
                    'issued_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('KCP: failed to persist mobile vbank session state', [
                'order_number' => $order->orderNumber,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        return $nonce;
    }

    /**
     * 콜백으로 되돌아온 `param_opt_2` 가 저장된 nonce 와 일치하는지 확인합니다.
     *
     * 저장된 state 가 없거나 값이 다르면 false 다. 일치 여부는 timing-safe 비교로
     * 판정한다.
     *
     * @param  OrderRecord  $order  대상 주문
     * @param  string|null  $echoedState  콜백이 되돌려준 param_opt_2
     * @return bool 일치 여부
     */
    protected function mobileVbankStateMatches(OrderRecord $order, ?string $echoedState): bool
    {
        if (! is_string($echoedState) || $echoedState === '') {
            return false;
        }

        if ($order->payment === null) {
            return false;
        }

        $stored = $order->payment->paymentMeta[self::MOBILE_VBANK_STATE_KEY]['nonce'] ?? null;

        if (! is_string($stored) || $stored === '') {
            return false;
        }

        return hash_equals($stored, $echoedState);
    }

    /**
     * 승인키 발급 때 서버가 남긴 모바일 결제창 사실을 돌려줍니다.
     *
     * state 를 대조한 뒤에만 쓴다 — 기록이 없으면 에스크로 아님·site_cd 없음이다.
     *
     * @param  OrderRecord  $order  대상 주문
     * @return array{escrow: bool, site_cd: string} 에스크로 여부와 결제창 site_cd
     */
    protected function mobileVbankWindowFacts(OrderRecord $order): array
    {
        $state = $order->payment?->paymentMeta[self::MOBILE_VBANK_STATE_KEY] ?? [];

        return [
            'escrow' => is_array($state) && ($state['escrow'] ?? false) === true,
            'site_cd' => is_array($state) && is_string($state['site_cd'] ?? null) ? $state['site_cd'] : '',
        ];
    }

    /**
     * 개인결제(PP 채번) 모바일 가상계좌 세션 nonce 를 발급합니다.
     *
     * 개인결제는 주문 결제 meta 가 없어 같은 nonce 를 결제번호 키의 확장 캐시에 둔다(`PersonalMobileVbankState`).
     * 콜백은 `personalMobileVbankStateMatches()` 로 대조하고 한 번 쓰면 지운다.
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @param  bool  $escrow  서버가 결제창에 에스크로를 실었는지
     * @param  string  $siteCd  서버가 결제창에 실은 site_cd
     * @return string|null 발급된 nonce, 저장 실패 시 null
     */
    protected function issuePersonalMobileVbankState(string $paymentNumber, bool $escrow = false, string $siteCd = ''): ?string
    {
        try {
            return app(PersonalMobileVbankState::class)->issue($paymentNumber, $escrow, $siteCd);
        } catch (\Exception $e) {
            Log::error('KCP: failed to persist personal payment mobile vbank state', [
                'payment_number' => $paymentNumber,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 개인결제 모바일 가상계좌 콜백의 `param_opt_2` 가 발급한 nonce 와 같은지 확인하고, 같으면 그 기록을 지웁니다(1회용).
     *
     * @param  string  $paymentNumber  개인결제 번호
     * @param  string|null  $echoedState  콜백이 되돌려준 param_opt_2
     * @return bool 일치 여부
     */
    protected function personalMobileVbankStateMatches(string $paymentNumber, ?string $echoedState): bool
    {
        return app(PersonalMobileVbankState::class)->consume($paymentNumber, $echoedState);
    }
}
