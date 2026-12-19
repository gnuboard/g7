<?php

namespace Modules\Sirsoft\Ecommerce\Http\Resources\Traits;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Services\UserMileageService;

/**
 * 주문 응답의 합계 적립 필드 — 「적립 완료」·「남은 적립 예정」
 *
 * 저장 목표액(`total_earned_points_amount`)은 줄 목표액 합이라 클레임 뒤 실제와 어긋나고 확정이 끝난 주문에도 「예정」 을
 * 말했다. 관리자 주문 상세·목록, 회원 주문 상세·목록, 비회원 주문 상세가 같은 두 값을 읽도록 한 곳에서 만든다 —
 * 계산은 `UserMileageService::orderEarnSummary()`(주문상품 응답의 남은 몫과 같은 판정).
 *
 * 이 트레이트를 쓰는 리소스는 `HasMultiCurrencyPrices::formatEarnedPoints()` 를 함께 가져야 한다.
 */
trait ExposesOrderEarnSummary
{
    /**
     * 목록 컬렉션이 한 번에 센 이 주문의 합계 적립 (없으면 리소스가 직접 센다).
     *
     * @var array{done: float, remaining: float}|null
     */
    protected ?array $earnSummary = null;

    /**
     * 목록 컬렉션이 한 번에 센 합계 적립을 주입합니다 (`UserMileageService::orderEarnSummaries()` — 행마다 질의하지 않게).
     *
     * @param  array{done: float, remaining: float}|null  $summary  이 주문의 합계 적립
     * @return static 체이닝용 자신
     */
    public function withEarnSummary(?array $summary): static
    {
        $this->earnSummary = $summary;

        return $this;
    }

    /**
     * 주문 합계 적립 필드를 만듭니다.
     *
     * @param  mixed  $order  주문 (다른 리소스로 감싼 주문이면 풀어서 쓴다)
     * @return array<string, float|string> 적립 완료·남은 예정과 그 표기 (주문을 알 수 없으면 빈 배열 — 화면은 종전 목표액으로 떨어진다)
     */
    protected function orderEarnSummaryFields(mixed $order): array
    {
        while ($order instanceof JsonResource) {
            $order = $order->resource;
        }

        if (! $order instanceof Order) {
            return [];
        }

        $summary = $this->earnSummary ?? app(UserMileageService::class)->orderEarnSummary($order);

        return [
            'earned_points_done_amount' => $summary['done'],
            'earned_points_done_amount_formatted' => $this->formatEarnedPoints($summary['done']),
            'earned_points_remaining_amount' => $summary['remaining'],
            'earned_points_remaining_amount_formatted' => $this->formatEarnedPoints($summary['remaining']),
        ];
    }
}
