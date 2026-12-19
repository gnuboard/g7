<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Exceptions;

/**
 * KCP REST 요청의 결과를 알 수 없을 때의 예외
 *
 * 통신 단절·타임아웃·HTTP 200 아님·JSON 아님·결과 코드 형식 위반처럼, 요청이 KCP 에 닿았는지
 * 처리됐는지 우리 쪽에서 단정할 수 없는 경우다. 승인 요청이면 실제 승인이 성립했을 수 있으므로
 * 자동 재시도하거나 기존 방식으로 다시 보내지 않는다 — 운영자가 KCP 관리자에서 주문번호로 대조한다.
 * 메시지에는 응답 본문·인증 자료를 싣지 않는다.
 */
class KcpResultUnknownException extends NhnKcpApiException {}
