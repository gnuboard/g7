<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * 서버가 대신 보낸 요청이 따라가려던 리다이렉트 목적지가 허용되지 않아 끊겼을 때 던지는 예외.
 *
 * 최초 URL 만 검사하면 302 로 내부 주소를 가리키는 공개 호스트에 뚫린다. `OutboundRedirectGuard` 가
 * 매 홉을 다시 검사하고, 거부된 홉에서 이 예외로 전송을 끊는다.
 *
 * **전용 타입인 이유**: 싱크마다 기존 `ConnectionException` catch 보다 **앞에서** 이 타입을 먼저 잡아
 * 자기 도메인 예외·사유 문구로 바꿔야 한다. 연결 실패와 같은 타입이면 「연결할 수 없습니다」로 뭉개져
 * 운영자가 왜 막혔는지 알 수 없고, 재시도 로직이 차단된 요청을 되풀이한다.
 *
 * 차단된 주소(`$url`)는 운영 진단 로그·실행 이력에 쓰라고 보관한다 — 내부 자원의 **응답 본문**은 이
 * 예외에 담지 않는다(담으면 차단의 의미가 없다).
 *
 * @since 7.2.2
 */
class OutboundRedirectBlockedException extends RuntimeException
{
    /**
     * @param  string  $url  차단된 리다이렉트 목적지 URL
     */
    public function __construct(public readonly string $url)
    {
        parent::__construct('outbound redirect blocked: '.$url);
    }
}
