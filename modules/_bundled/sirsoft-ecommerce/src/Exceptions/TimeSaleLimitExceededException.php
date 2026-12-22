<?php

namespace Modules\Sirsoft\Ecommerce\Exceptions;

use RuntimeException;

/**
 * 타임세일 한정 수량·1인 한도 초과.
 *
 * 주문 생성 트랜잭션의 원장 재확인에서 던진다 — 주문은 롤백되고 고객은 422 로 수량을 줄이거나 주문서를 다시 본다.
 */
class TimeSaleLimitExceededException extends RuntimeException
{
    /**
     * @param  string  $limitType  quota(한정 수량)·per_user(1인 한도)
     * @param  int  $limit  남은 수량(quota) 또는 1인 한도(per_user)
     */
    public function __construct(
        private readonly string $limitType,
        private readonly int $limit,
    ) {
        parent::__construct(__('sirsoft-ecommerce::exceptions.time_sale_'.$limitType.'_exceeded', ['count' => $limit]));
    }

    /**
     * 한도 종류.
     *
     * @return string quota·per_user
     */
    public function getLimitType(): string
    {
        return $this->limitType;
    }

    /**
     * 남은 수량 또는 1인 한도.
     *
     * @return int 수량
     */
    public function getLimit(): int
    {
        return $this->limit;
    }
}
