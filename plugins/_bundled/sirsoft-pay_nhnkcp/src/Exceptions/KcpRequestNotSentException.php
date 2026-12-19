<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Exceptions;

/**
 * KCP REST 요청을 보내기 전에 멈췄을 때의 예외
 *
 * 인증 자료를 쓸 수 없거나(인증서·개인키 없음·짝 불일치·만료) 요청 값이 규격에 맞지 않아(거래번호 형식,
 * 부분취소 금액·과세 구분 불일치) KCP 로 아무것도 보내지 않은 경우다. 돈의 움직임이 없으므로 결과 불명이
 * 아니고, 다시 시도해도 같은 이유로 멈추므로 일시적 통신 오류도 아니다. 메시지는 언제나 번역된 고정 안내
 * (`messages.errors.rest.*`)라 요청 값·인증 자료가 담기지 않는다 — 그래서 운영 모드에서도 관리자 실패 안내에
 * 그대로 싣는다.
 */
class KcpRequestNotSentException extends NhnKcpApiException {}
