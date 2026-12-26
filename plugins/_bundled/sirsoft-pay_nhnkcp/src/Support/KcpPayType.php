<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Support;

use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpApiException;

/**
 * 주문·클레임 결제에 저장된 결제수단을 KCP REST 승인의 `pay_type` 으로 바꾼다.
 *
 * 승인 요청의 `pay_type` 은 「실제 결제수단」이고 KCP 가 결제창에서 인증된 수단과 대조한다.
 * 그래서 값은 서버가 저장한 결제수단에서만 만든다 — 브라우저가 보낸 `use_pay_method` 로 만들면
 * 다른 수단으로 인증한 결과를 이 주문의 수단으로 승인하게 된다.
 */
final class KcpPayType
{
    /** 신용카드 (제휴 간편결제 포함) */
    public const CARD = 'PACA';

    /** 계좌이체 */
    public const BANK = 'PABK';

    /** 가상계좌 */
    public const VBANK = 'PAVC';

    /** 휴대폰 */
    public const PHONE = 'PAMC';

    /** 플러그인이 등록하는 간편결제 결제수단 식별자 접두사 (예: nhnkcp_payco) */
    private const EASY_PAY_PREFIX = 'nhnkcp_';

    /**
     * 승인 응답 `pay_method` 로 올 수 있는 값 — 카드 계열은 머니·포인트 수단으로 응답할 수 있다.
     *
     * @var array<string, list<string>>
     */
    private const RESPONSE_METHODS = [
        self::CARD => ['PACA', 'PAKM', 'PANP', 'PATO', 'PASG', 'PASM'],
        self::BANK => ['PABK'],
        self::VBANK => ['PAVC'],
        self::PHONE => ['PAMC'],
    ];

    /**
     * 저장된 결제수단 식별자를 `pay_type` 으로 바꾼다.
     *
     * @param  string  $paymentMethodId  주문·클레임 결제의 결제수단 식별자 (card·bank·vbank·phone·nhnkcp_*)
     * @return string KCP pay_type
     *
     * @throws NhnKcpApiException KCP 로 승인할 수 없는 결제수단일 때
     */
    public static function fromPaymentMethodId(string $paymentMethodId): string
    {
        $paymentMethodId = strtolower(trim($paymentMethodId));

        if (str_starts_with($paymentMethodId, self::EASY_PAY_PREFIX)) {
            return self::CARD;
        }

        return match ($paymentMethodId) {
            'card' => self::CARD,
            'bank' => self::BANK,
            'vbank' => self::VBANK,
            'phone' => self::PHONE,
            default => throw new NhnKcpApiException(__('sirsoft-pay_nhnkcp::messages.errors.rest.unsupported_method')),
        };
    }

    /**
     * 승인 응답의 `pay_method` 가 요청한 `pay_type` 계열인지 판정한다.
     *
     * @param  string  $payType  요청한 pay_type
     * @param  string  $responseMethod  응답 pay_method
     * @return bool 같은 계열이면 true
     */
    public static function matchesResponse(string $payType, string $responseMethod): bool
    {
        return in_array($responseMethod, self::RESPONSE_METHODS[$payType] ?? [], true);
    }
}
