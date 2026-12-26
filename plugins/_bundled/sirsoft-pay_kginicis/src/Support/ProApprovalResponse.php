<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayKginicis\Support;

/**
 * INIpay PRO 승인 응답을 모바일 승인 응답 키로 맞춥니다.
 *
 * PRO 승인 응답은 모바일 승인 응답과 같은 P_ 계열이지만 거래번호·메시지·승인번호·승인일시의 키가 다르다.
 * 결제 레코드와 영수증·관리자 화면은 모바일 키로 읽으므로, 원본 키를 지우지 않고 모바일 키를 덧붙인다.
 */
final class ProApprovalResponse
{
    /**
     * 모바일 승인 응답 키를 덧붙인 응답을 돌려줍니다.
     *
     * @param  array<string, mixed>  $response  PRO 승인 응답
     * @return array<string, mixed> 모바일 키가 추가된 응답
     */
    public static function normalize(array $response): array
    {
        $approvedAt = (string) ($response['P_APPL_DT'] ?? '').(string) ($response['P_APPL_TM'] ?? '');

        return array_merge($response, array_filter([
            'P_TID' => $response['P_APPL_TID'] ?? null,
            'P_RMESG1' => $response['P_RMESG'] ?? null,
            'P_APPL_NUM' => $response['P_APPL_NO'] ?? null,
            'P_AUTH_DT' => $approvedAt,
        ], fn ($value) => $value !== null && $value !== ''));
    }
}
