<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Support;

/**
 * INIpay PRO 값으로 공개 훅 `before_authorize`·`after_authorize` 의 PC 인자를 채웁니다.
 *
 * 해시키가 있는 상점은 PC 카드 결제도 PRO 로 승인한다. 공개 훅의 인자 모양은 마이너에서 바꿀 수 없으므로,
 * 구독자가 읽던 PC 키를 값 체계까지 맞춰 덧붙이고 `P_*` 키는 그대로 둔다. 훅 인자에만 쓰고 승인 처리와
 * 결제 레코드에는 넘기지 않는다. PRO 에 대응 값이 없는 `authUrl`·`netCancelUrl` 은 싣지 않는다.
 */
final class ProHookPayload
{
    private const PC_SUCCESS_CODE = '0000';

    private const PRO_SUCCESS_STATUS = '00';

    /** @var array<string, string> PRO 결제수단 → PC 결제수단 */
    private const PAY_METHODS = [
        'CARD' => 'Card',
        'VBANK' => 'VBank',
        'BANK' => 'DirectBank',
        'HPP' => 'HPP',
    ];

    /**
     * `before_authorize` 인자를 만듭니다.
     *
     * @param  array<string, mixed>  $callback  PRO 인증결과 콜백 값
     * @return array<string, mixed> PC 키가 추가된 콜백 값
     */
    public static function authorizeRequest(array $callback): array
    {
        return $callback + self::filled([
            'resultCode' => self::resultCode($callback),
            'resultMsg' => $callback['P_RMESG'] ?? $callback['P_RMESG1'] ?? null,
            'authToken' => $callback['P_AUTH_TID'] ?? null,
            'idc_name' => $callback['P_IDCNAME'] ?? null,
            'MOID' => $callback['P_OID'] ?? null,
            'TotPrice' => $callback['P_AMT'] ?? null,
        ]);
    }

    /**
     * `after_authorize` 인자를 만듭니다.
     *
     * @param  array<string, mixed>  $response  모바일 키가 추가된 PRO 승인 응답
     * @return array<string, mixed> PC 키가 추가된 승인 응답
     */
    public static function authorizeResponse(array $response): array
    {
        $payType = strtoupper((string) ($response['P_TYPE'] ?? ''));
        // 실제 PRO 가상계좌 응답은 은행을 P_FN_* 로 준다. 카드의 P_FN_* 는 카드사라 가상계좌에서만 읽는다.
        $vbank = $payType === 'VBANK' ? $response : [];

        return $response + self::filled([
            'resultCode' => self::resultCode($response),
            'resultMsg' => $response['P_RMESG1'] ?? null,
            'tid' => $response['P_TID'] ?? null,
            'MOID' => $response['P_OID'] ?? null,
            'TotPrice' => $response['P_AMT'] ?? null,
            'payMethod' => self::PAY_METHODS[$payType] ?? ($response['P_TYPE'] ?? null),
            'applNum' => $response['P_APPL_NUM'] ?? null,
            'applDate' => $response['P_AUTH_DT'] ?? null,
            'cardNum' => $response['P_CARD_NUM'] ?? null,
            'cardName' => $response['P_CARD_ISSUER_NAME'] ?? null,
            'cardQuota' => $response['P_CARD_QUOTA'] ?? null,
            'VACT_Num' => $response['P_VACT_NUM'] ?? null,
            'VACT_Name' => $response['P_VACT_NAME'] ?? $vbank['P_RVACTNM'] ?? null,
            'VACT_BankCode' => $response['P_VACT_BANK_CODE'] ?? $vbank['P_FN_CD1'] ?? null,
            'vactBankName' => $response['P_VACT_BANK_NAME'] ?? $vbank['P_FN_NM'] ?? null,
            'VACT_Date' => $response['P_VACT_DATE'] ?? null,
            'VACT_Time' => $response['P_VACT_TIME'] ?? null,
        ]);
    }

    /**
     * PRO 상태를 PC 결과 코드로 옮깁니다. 거절 코드는 그대로 둔다.
     *
     * @param  array<string, mixed>  $values  PRO 값
     * @return string|null PC 결과 코드
     */
    private static function resultCode(array $values): ?string
    {
        $status = (string) ($values['P_STATUS'] ?? '');

        if ($status === '') {
            return null;
        }

        return $status === self::PRO_SUCCESS_STATUS ? self::PC_SUCCESS_CODE : $status;
    }

    /**
     * 값이 있는 항목만 남깁니다.
     *
     * @param  array<string, mixed>  $values  항목
     * @return array<string, mixed> 값이 있는 항목
     */
    private static function filled(array $values): array
    {
        return array_filter($values, fn ($value) => $value !== null && $value !== '');
    }
}
