<?php

namespace Modules\Sirsoft\Ecommerce\Exceptions;

use RuntimeException;

/**
 * 회원등급 관리 예외.
 *
 * 사유 식별자는 `exceptions.*` 키와 같은 이름이고, 컨트롤러가 상태 코드와 함께 응답을 만든다.
 */
class MemberGradeException extends RuntimeException
{
    /**
     * @param  string  $reason  사유 식별자 (exceptions.* 키)
     * @param  int  $status  HTTP 상태 코드
     * @param  array<string, mixed>  $params  문구 치환 값
     */
    public function __construct(
        private readonly string $reason,
        private readonly int $status = 422,
        private readonly array $params = [],
    ) {
        parent::__construct(__("sirsoft-ecommerce::exceptions.{$reason}", $params));
    }

    /**
     * 사유 식별자.
     *
     * @return string 식별자
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * HTTP 상태 코드.
     *
     * @return int 상태 코드
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * 문구 치환 값.
     *
     * @return array<string, mixed> 값
     */
    public function getParams(): array
    {
        return $this->params;
    }
}
