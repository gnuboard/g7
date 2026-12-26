<?php

namespace Modules\Sirsoft\Ecommerce\DTO;

use Modules\Sirsoft\Ecommerce\Enums\ConfirmSource;

/**
 * 구매확정 문맥.
 *
 * 값 객체 — 누가 확정했는지(고객·비회원·관리자·자동)와 행위자 ID. 주문상품 `confirm_source` 와 훅
 * `order-option.after_confirm` 의 네 번째 인자로 남는다.
 */
final class ConfirmContext
{
    /**
     * @param  ConfirmSource  $source  확정 주체
     * @param  int|null  $actorId  행위자 ID (자동·비회원 null)
     */
    public function __construct(
        public readonly ConfirmSource $source,
        public readonly ?int $actorId = null,
    ) {}

    /**
     * 자동 확정 문맥을 만듭니다.
     *
     * @return self 문맥
     */
    public static function auto(): self
    {
        return new self(ConfirmSource::AUTO);
    }

    /**
     * 관리자 확정 문맥을 만듭니다.
     *
     * @param  int|null  $actorId  관리자 ID
     * @return self 문맥
     */
    public static function admin(?int $actorId): self
    {
        return new self(ConfirmSource::ADMIN, $actorId);
    }

    /**
     * 훅·로그에 싣는 배열로 바꿉니다.
     *
     * @return array{source: string, actor_id: int|null} 문맥
     */
    public function toArray(): array
    {
        return ['source' => $this->source->value, 'actor_id' => $this->actorId];
    }
}
