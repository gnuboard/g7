<?php

namespace Modules\Sirsoft\Ecommerce\Exceptions;

use Exception;

/**
 * 개인결제 도메인 예외
 *
 * 응답에 필요한 세 가지(HTTP 상태·화면이 분기하는 짧은 코드·메시지 키)를 함께 들고 다닌다. 컨트롤러는
 * `getStatus()`·`getErrorCode()`·`getMessageKey()` 로 응답을 만들고, 예외 원문을 메시지 키 자리에 넘기지 않는다.
 */
class PersonalPaymentException extends Exception
{
    /**
     * @param  string  $errorCode  화면 분기용 코드 (예: amount_changed)
     * @param  int  $status  HTTP 상태
     * @param  string  $messageKey  메시지 키 (sirsoft-ecommerce::exceptions.personal_payment.*)
     * @param  array<string, mixed>  $params  메시지 치환 값
     * @param  array<string, mixed>  $data  응답에 함께 실을 값
     */
    public function __construct(
        private string $errorCode,
        private int $status,
        private string $messageKey,
        private array $params = [],
        private array $data = [],
    ) {
        parent::__construct(__('sirsoft-ecommerce::'.$messageKey, $params));
    }

    /**
     * 같은 코드 이름의 메시지 키로 예외를 만듭니다.
     *
     * @param  string  $code  코드
     * @param  int  $status  HTTP 상태
     * @param  array<string, mixed>  $params  메시지 치환 값
     * @param  array<string, mixed>  $data  응답 데이터
     * @return self 예외
     */
    public static function of(string $code, int $status, array $params = [], array $data = []): self
    {
        return new self($code, $status, 'exceptions.personal_payment.'.$code, $params, $data);
    }

    /**
     * 화면 분기용 코드를 반환합니다.
     *
     * @return string 코드
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * HTTP 상태를 반환합니다.
     *
     * @return int 상태
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * 메시지 키를 반환합니다. (모듈 도메인 상대 키)
     *
     * @return string 키
     */
    public function getMessageKey(): string
    {
        return $this->messageKey;
    }

    /**
     * 메시지 치환 값을 반환합니다.
     *
     * @return array<string, mixed> 치환 값
     */
    public function getMessageParams(): array
    {
        return $this->params;
    }

    /**
     * 응답에 함께 실을 값을 반환합니다.
     *
     * @return array<string, mixed> 값
     */
    public function getData(): array
    {
        return $this->data;
    }
}
