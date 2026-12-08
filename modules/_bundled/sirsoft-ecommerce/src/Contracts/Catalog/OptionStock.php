<?php

namespace Modules\Sirsoft\Ecommerce\Contracts\Catalog;

use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\OptionStockAdjustment;
use Modules\Sirsoft\Ecommerce\Contracts\Catalog\Data\OptionStockSnapshot;
use Modules\Sirsoft\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Sirsoft\Ecommerce\Exceptions\OptionStockMismatchException;

/**
 * 옵션 재고 공개 계약
 *
 * 다른 확장(외부 재고 연동·오프라인 매장 등)이 상품 옵션 재고를 읽고 증감할 때 쓴다. 상품 옵션 Model·Repository 는 이커머스
 * 내부라 다른 확장이 직접 쓰지 않는다. 서비스 컨테이너로 주입받는다(`app(OptionStock::class)`).
 *
 * - 식별자는 옵션 id 다. SKU 는 비어 있을 수 있고 유일하지 않아 대조용이다 — `adjust()` 의 `$expectedSku` 로 엇갈린 대응을 걸러낸다.
 * - 증감은 `sirsoft-ecommerce.stock.after_change`(사유 external_adjust) 를 낸다. 호출 확장 자신도 그 훅을 받으므로 멱등 키로 자기
 *   변동을 가려낸다(줄의 `eventKey` = 넘긴 멱등 키).
 *
 * @since 1.4.2
 */
interface OptionStock
{
    /** 계약 판 — 메서드 추가는 판을 올리지 않는다(구현은 이커머스만) */
    public const VERSION = 1;

    /**
     * 옵션 재고를 읽습니다.
     *
     * @param  int  $optionId  상품 옵션 id
     * @return OptionStockSnapshot|null 없으면 null
     */
    public function get(int $optionId): ?OptionStockSnapshot;

    /**
     * 옵션 재고를 증감합니다 (한 트랜잭션, 멱등).
     *
     * 같은 `$idempotencyKey` 로 다시 부르면 다시 반영하지 않고 첫 결과를 `replayed = true` 로 돌려준다. 키는 호출 확장이
     * 자기 식별자를 앞에 붙여 만든다(예: `acme-pos:sale:20261207-0001`) — 키 하나가 이커머스 전체에서 유일하다(최대 191자).
     *
     * @param  int  $optionId  상품 옵션 id
     * @param  int  $delta  부호 있는 증감량 (감소는 음수)
     * @param  string  $idempotencyKey  멱등 키 (호출 확장 식별자를 앞에 붙인 값, 1~191자)
     * @param  string  $reason  조정 사유 (자유 문자열, 1~100자 — `stock.after_change` 문맥 `externalReason` 에 실린다)
     * @param  string|null  $expectedSku  기대 SKU — 주면 현재 옵션 SKU 와 다를 때 거부한다
     * @return OptionStockAdjustment 결과
     *
     * @throws \InvalidArgumentException 옵션이 없거나 키·사유 형식이 틀릴 때
     * @throws OptionStockMismatchException 기대 SKU 와 현재 SKU 가 다를 때
     * @throws InsufficientStockException 결과 재고가 음수가 될 때
     */
    public function adjust(int $optionId, int $delta, string $idempotencyKey, string $reason, ?string $expectedSku = null): OptionStockAdjustment;
}
