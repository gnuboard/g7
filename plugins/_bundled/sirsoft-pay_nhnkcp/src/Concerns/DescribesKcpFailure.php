<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Concerns;

use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpRequestNotSentException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\KcpResultUnknownException;
use Plugins\Sirsoft\PayNhnkcp\Exceptions\NhnKcpRejectedException;

/**
 * KCP 호출 실패를 운영자 화면·결과에 남길 사유로 바꾼다
 *
 * 그대로 싣는 것 — 셋 다 운영자가 조치에 쓰는 정보이고 원문·비밀이 섞이지 않는다:
 * - NHN KCP 가 돌려준 거절 사유(res_msg, `NhnKcpRejectedException`)
 * - REST 결과 불명(`KcpResultUnknownException`) — 고정 안내 「KCP 상점관리자에서 결과를 확인」. 다시 시도하기 전에
 *   대사하라는 안내라 일반 실패와 구분해 보인다
 * - REST 를 보내기 전에 멈춘 사유(`KcpRequestNotSentException`) — 인증 자료 사용 불가·요청 값 거절의 고정 안내.
 *   다시 시도해도 풀리지 않으므로 「잠시 후 다시 시도」 일반 문구로 바꾸지 않는다
 *
 * 그 밖의 예외(CLI 실행 실패의 서버 절대 경로, 통신 예외의 API 주소·cURL 문구, DB 예외의 SQL)는 운영 모드에서 일반
 * 문구로 바꾼다(원문은 호출 측이 서버 로그에 남긴다). 디버그 모드는 코어 관례(SafeExceptionMessage)대로 원문을 둔다.
 *
 * 회원·비회원 화면에는 이 사유가 나가지 않는다 — 쇼핑몰이 PG 원문을 품은 실패 키를 공개 면에서 일반 문구로 바꾼다.
 */
trait DescribesKcpFailure
{
    /**
     * KCP 호출 실패 사유를 고릅니다.
     *
     * @param  \Throwable  $e  처리 중 잡은 예외
     * @param  string  $genericKey  그대로 싣지 않을 때의 일반 문구 키(`sirsoft-pay_nhnkcp::messages.` 아래)
     * @return string 결과·응답에 실을 사유
     */
    protected function kcpFailureReason(\Throwable $e, string $genericKey): string
    {
        if ($e instanceof NhnKcpRejectedException
            || $e instanceof KcpResultUnknownException
            || $e instanceof KcpRequestNotSentException
            || config('app.debug')) {
            return $e->getMessage();
        }

        return (string) __('sirsoft-pay_nhnkcp::messages.'.$genericKey);
    }
}
