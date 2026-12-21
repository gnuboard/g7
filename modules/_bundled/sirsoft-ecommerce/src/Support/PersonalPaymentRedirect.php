<?php

declare(strict_types=1);

namespace Modules\Sirsoft\Ecommerce\Support;

use Modules\Sirsoft\Ecommerce\Models\PersonalPayment;

/**
 * 개인결제 PG 콜백 뒤 돌아갈 결제 링크 화면 주소를 만듭니다. (단일 출처)
 *
 * 결제 플러그인 4종의 콜백·결제창 닫힘 처리가 이 주소로 돌려보낸다. 쿼리 계약:
 * 성공 `?pp_result=success`, 사용자 중단 `?pp_result=cancelled`, 실패 `?pp_result=failed&error={code}`.
 * 화면은 결과 배너를 쿼리로 고르고, 내용(상태·금액)은 서버를 다시 읽어 그린다. PG 원문 메시지는 싣지 않는다.
 *
 * 반환값은 경로다 — 플러그인은 `ScreenUrl::toAbsolute()` 로 절대화해 리다이렉트한다.
 */
final class PersonalPaymentRedirect
{
    /**
     * 결제 성공 뒤 주소
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string 경로
     */
    public static function success(PersonalPayment $payment): string
    {
        return self::resolve($payment, ['pp_result' => 'success']);
    }

    /**
     * 사용자가 결제창을 닫았을 때 주소 (실패가 아니다 — 오류 안내 없이 다시 결제할 수 있게)
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string 경로
     */
    public static function cancelled(PersonalPayment $payment): string
    {
        return self::resolveForTicketHolder($payment, ['pp_result' => 'cancelled']);
    }

    /**
     * 결제 시작 응답(`pg_payment_data.return_url`)에 싣는 결제창 닫힘 복귀 주소 — 언제나 결제 링크다.
     *
     * 결제 시작은 링크 토큰을 아는 브라우저만 부를 수 있고, 그 응답이 바로 복귀 표를 심는다. 그래서 이 응답 안의 주소는
     * 요청 쿠키(표)로 판정하지 않는다 — 첫 시도에는 표가 아직 요청에 없어 `cancelled()` 가 마이페이지로 보내 버린다.
     * 서명 없는 PG 복귀 경로(실패 GET·닫힘 보고)는 여전히 `cancelled()`·`fail()` 의 표 검사를 거친다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @return string 경로
     */
    public static function cancelledForPayStarter(PersonalPayment $payment): string
    {
        return self::resolve($payment, ['pp_result' => 'cancelled']);
    }

    /**
     * 결제 실패 뒤 주소
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  string|null  $error  실패 코드 (영문·숫자·`_.-` 50자 이내만 싣는다)
     * @return string 경로
     */
    public static function fail(PersonalPayment $payment, ?string $error = null): string
    {
        $query = ['pp_result' => 'failed'];

        if ($error !== null && preg_match('/^[A-Za-z0-9_.-]{1,50}$/', $error) === 1) {
            $query['error'] = $error;
        }

        return self::resolveForTicketHolder($payment, $query);
    }

    /**
     * 실패·취소 복귀 주소 — 결제를 시작한 브라우저(복귀 표 보유)에게만 결제 링크를 준다.
     *
     * 실패·취소 복귀는 PG 서명이 없는 경로로도 들어오므로 결제 번호만 아는 사람이 부를 수 있다. 표가 없으면 링크 토큰이
     * 든 주소 대신 마이페이지 개인결제 탭으로 보낸다(회원은 거기서 다시 결제, 비회원은 받은 링크를 다시 연다).
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, string>  $query  쿼리
     * @return string 경로
     */
    private static function resolveForTicketHolder(PersonalPayment $payment, array $query): string
    {
        if (PersonalPaymentReturnTicket::matches((string) $payment->payment_number)) {
            return self::resolve($payment, $query);
        }

        return PersonalPaymentUrl::mypage().'?'.http_build_query($query);
    }

    /**
     * 결제 링크 경로에 쿼리를 붙입니다.
     *
     * @param  PersonalPayment  $payment  개인결제
     * @param  array<string, string>  $query  쿼리
     * @return string 경로
     */
    private static function resolve(PersonalPayment $payment, array $query): string
    {
        return PersonalPaymentUrl::link((string) $payment->link_token_encrypted).'?'.http_build_query($query);
    }
}
