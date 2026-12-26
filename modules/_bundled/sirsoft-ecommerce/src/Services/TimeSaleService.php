<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Enums\DiscountUsageKind;
use Modules\Sirsoft\Ecommerce\Exceptions\TimeSaleException;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\DiscountUsageRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\SaleDiscountSourceRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\TimeSaleRepositoryInterface;

/**
 * 타임세일 관리·공개·시작 알림·전환 처리.
 *
 * 상태(예정·진행·종료)는 저장하지 않고 시각으로 계산한다. 같은 상품이 기간이 겹치는 두 타임세일에 들어가면 422.
 */
class TimeSaleService
{
    /** 시작 알림 한 번에 보내는 신청자 수 */
    public const NOTIFY_BATCH = 500;

    /**
     * @param  TimeSaleRepositoryInterface  $timeSales  타임세일 저장소
     * @param  DiscountUsageRepositoryInterface  $usages  할인 사용 원장 저장소
     * @param  SaleDiscountSourceRepositoryInterface  $saleDiscountSources  판매가 할인 원천 저장소 (진행 중 타임세일 행)
     */
    public function __construct(
        private readonly TimeSaleRepositoryInterface $timeSales,
        private readonly DiscountUsageRepositoryInterface $usages,
        private readonly SaleDiscountSourceRepositoryInterface $saleDiscountSources,
    ) {}

    /**
     * 관리자 목록.
     *
     * @param  array<string, mixed>  $filters  필터
     * @return LengthAwarePaginator 페이지
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $page = $this->timeSales->paginate($filters);

        // 한정 수량 세일은 「남은/전체」를 보인다 — 전체 = 상품줄 한정 수량 합, 남은 = 전체 − 활성 원장 수량
        $limitedIds = $page->getCollection()->filter(fn ($sale) => $sale->quota_mode === 'limited')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $used = $this->usages->activeQuantityByRule(DiscountUsageKind::TIMESALE_QUOTA->value, $limitedIds);
        foreach ($page->getCollection() as $sale) {
            if ($sale->quota_mode !== 'limited' || $sale->quota_total === null) {
                $sale->setAttribute('quota_total', null);

                continue;
            }
            $total = (int) $sale->quota_total;
            $sale->setAttribute('quota_total', $total);
            $sale->setAttribute('quota_remaining', max(0, $total - ($used[(int) $sale->id] ?? 0)));
        }

        return $page;
    }

    /**
     * 한 건.
     *
     * @param  int  $id  ID
     * @return TimeSale 세일
     *
     * @throws TimeSaleException 없음
     */
    public function find(int $id): TimeSale
    {
        return $this->timeSales->find($id) ?? throw new TimeSaleException('time_sale_not_found', 404);
    }

    /**
     * 만듭니다.
     *
     * @param  array<string, mixed>  $payload  검증된 값 (products 포함)
     * @return TimeSale 세일
     */
    public function create(array $payload): TimeSale
    {
        $payload = HookManager::applyFilters('sirsoft-ecommerce.time_sale.filter_create_data', $payload);
        HookManager::doAction('sirsoft-ecommerce.time_sale.before_create', $payload);

        $sale = DB::transaction(function () use ($payload) {
            [$data, $products] = $this->split($payload);
            $this->assertNoOverlap($products, $data, null);
            $data['created_by'] = Auth::id();

            return $this->timeSales->save(null, $data, $products ?? []);
        });

        HookManager::doAction('sirsoft-ecommerce.time_sale.after_create', $sale, $payload);

        return $sale;
    }

    /**
     * 고칩니다.
     *
     * @param  int  $id  ID
     * @param  array<string, mixed>  $payload  검증된 값
     * @return TimeSale 세일
     */
    public function update(int $id, array $payload): TimeSale
    {
        $sale = $this->find($id);
        $payload = HookManager::applyFilters('sirsoft-ecommerce.time_sale.filter_update_data', $payload, $sale);
        HookManager::doAction('sirsoft-ecommerce.time_sale.before_update', $sale, $payload);

        $updated = DB::transaction(function () use ($sale, $payload) {
            [$data, $products] = $this->split($payload);
            $checkProducts = $products ?? $sale->products->map(fn ($p) => ['product_id' => (int) $p->product_id])->all();
            $this->assertNoOverlap($checkProducts, array_merge([
                'starts_at' => $sale->starts_at, 'ends_at' => $sale->ends_at,
            ], $data), (int) $sale->id);

            // 기간을 바꾸면 전환 처리를 다시 할 수 있게 비운다 (S35)
            if (array_key_exists('starts_at', $data) && (string) $data['starts_at'] !== (string) $sale->starts_at) {
                $data['started_processed_at'] = null;
            }
            if (array_key_exists('ends_at', $data) && (string) $data['ends_at'] !== (string) $sale->ends_at) {
                $data['ended_processed_at'] = null;
            }

            return $this->timeSales->save($sale, $data, $products);
        });

        HookManager::doAction('sirsoft-ecommerce.time_sale.after_update', $updated, $payload);

        return $updated;
    }

    /**
     * 지웁니다.
     *
     * @param  int  $id  ID
     * @return void 반환값 없음
     */
    public function delete(int $id): void
    {
        $sale = $this->find($id);
        HookManager::doAction('sirsoft-ecommerce.time_sale.before_delete', $sale);
        $this->timeSales->delete($sale);
        HookManager::doAction('sirsoft-ecommerce.time_sale.after_delete', $sale);
    }

    /**
     * 노출 여부를 바꿉니다 — 목록의 노출 스위치·일괄 변경(노출 켜기·끄기)이 쓴다 (V1). 수정과 같은 훅을 거친다.
     *
     * @param  array<int, int>  $ids  세일 ID
     * @param  bool  $visible  노출 여부
     * @return int 바꾼 건수
     */
    public function setVisibility(array $ids, bool $visible): int
    {
        $count = 0;
        DB::transaction(function () use ($ids, $visible, &$count) {
            foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
                $sale = $this->find($id);
                $payload = HookManager::applyFilters('sirsoft-ecommerce.time_sale.filter_update_data', ['is_visible' => $visible], $sale);
                HookManager::doAction('sirsoft-ecommerce.time_sale.before_update', $sale, $payload);
                $updated = $this->timeSales->save($sale, ['is_visible' => (bool) ($payload['is_visible'] ?? $visible)], null);
                HookManager::doAction('sirsoft-ecommerce.time_sale.after_update', $updated, $payload);
                $count++;
            }
        });

        return $count;
    }

    /**
     * 여러 건을 지웁니다 — 목록의 일괄 변경(삭제) (V1). 한 건 삭제와 같은 훅을 거친다.
     *
     * @param  array<int, int>  $ids  세일 ID
     * @return int 지운 건수
     */
    public function deleteMany(array $ids): int
    {
        $count = 0;
        DB::transaction(function () use ($ids, &$count) {
            foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
                $this->delete($id);
                $count++;
            }
        });

        return $count;
    }

    /**
     * 진행 중인 한정 수량 타임세일의 상품별 남은 수량 — 주문서 「남은 수량 N」(A-07)·상품 상세 「세일 수량이 모두 팔렸어요」(V9).
     *
     * 남은 수량 = 상품별 세일 수량 − 할인 사용 원장의 활성 사용량(주문 생성 때 잡히고 취소·반품 때 풀린다). 같은 상품은
     * 기간이 겹치는 두 세일에 들 수 없어 상품마다 한 줄이다.
     *
     * @param  array<int, int>  $productIds  상품 ID
     * @param  CarbonImmutable|null  $now  기준 시각 (없으면 지금)
     * @return array<int, array{time_sale_id: int, quota: int, remaining: int, sold_out: bool}> 상품 ID => 수량 상태
     */
    public function quotaStatusFor(array $productIds, ?CarbonImmutable $now = null): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($productIds === []) {
            return [];
        }
        $rows = $this->saleDiscountSources
            ->ongoingTimeSaleRows($productIds, $now ?? CarbonImmutable::now())
            ->filter(fn ($row) => $row->timeSale?->quota_mode === 'limited' && $row->quota !== null);
        if ($rows->isEmpty()) {
            return [];
        }
        $used = $this->usages->activeQuantityByRuleProduct(
            DiscountUsageKind::TIMESALE_QUOTA->value,
            $rows->pluck('time_sale_id')->map(fn ($id) => (int) $id)->all(),
            $rows->pluck('product_id')->map(fn ($id) => (int) $id)->all(),
        );

        $status = [];
        foreach ($rows as $row) {
            $quota = (int) $row->quota;
            $remaining = max(0, $quota - (int) ($used[$row->time_sale_id.':'.$row->product_id] ?? 0));
            $status[(int) $row->product_id] = [
                'time_sale_id' => (int) $row->time_sale_id,
                'quota' => $quota,
                'remaining' => $remaining,
                'sold_out' => $remaining === 0,
            ];
        }

        return $status;
    }

    /**
     * 기간이 겹치는 다른 세일에 든 상품 — 상품 고르기 창의 「다른 세일과 기간 겹침」 배지 (V2).
     *
     * @param  CarbonImmutable  $startsAt  시작(UTC)
     * @param  CarbonImmutable  $endsAt  끝(UTC)
     * @param  int|null  $exceptId  수정 중인 세일
     * @return array<int, string> 상품 ID → 겹치는 세일 이름
     */
    public function overlappingProducts(CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $exceptId): array
    {
        return $this->timeSales->overlappingProductNames($startsAt, $endsAt, $exceptId);
    }

    /**
     * 공개 목록 (진행 중·예정).
     *
     * @param  string  $status  ongoing|upcoming
     * @param  int|null  $userId  보는 회원 (신청 여부 표시)
     * @return Collection<int, TimeSale> 세일 (`subscribed` 속성)
     */
    public function publicList(string $status, ?int $userId): Collection
    {
        $sales = $this->timeSales->publicList($status === TimeSale::STATUS_UPCOMING ? TimeSale::STATUS_UPCOMING : TimeSale::STATUS_ONGOING, now());
        $this->markSubscribed($sales, $userId);

        return $sales;
    }

    /**
     * 공개 한 건 (보이는 세일만).
     *
     * @param  int  $id  ID
     * @param  int|null  $userId  보는 회원
     * @return TimeSale 세일
     *
     * @throws TimeSaleException 없거나 숨김
     */
    public function publicFind(int $id, ?int $userId): TimeSale
    {
        $sale = $this->timeSales->find($id);
        if ($sale === null || ! $sale->is_visible) {
            throw new TimeSaleException('time_sale_not_found', 404);
        }
        $this->markSubscribed(collect([$sale]), $userId);

        return $sale;
    }

    /**
     * 공개 응답용으로 세일마다 상품 카드(목록 노출 가능 + 등급 숨김 제외 + 가격 견적)를 붙입니다.
     *
     * @param  Collection<int, TimeSale>  $sales  세일
     * @return void 반환값 없음
     */
    public function preparePublic(Collection $sales): void
    {
        $hidden = $this->soldOutHiddenKeys($sales);
        $ids = $sales->flatMap(fn (TimeSale $s) => $s->products->pluck('product_id'))->map(fn ($v) => (int) $v)->unique()->values()->all();
        $products = app(ProductRepositoryInterface::class)->findByIds($ids);
        app(ProductService::class)->attachPublicListViewerContext($products);
        $byId = $products->keyBy('id');

        foreach ($sales as $sale) {
            $sale->setAttribute('public_view', true);
            $sale->setAttribute('public_products', $sale->products
                ->reject(fn ($row) => isset($hidden[$sale->id.':'.$row->product_id]))
                ->map(fn ($row) => $byId->get((int) $row->product_id))
                ->filter()
                ->values()
                ->all());
        }
    }

    /**
     * 보일 상품이 하나도 없는 진행 중 세일을 목록에서 뺍니다 — `preparePublic()` 뒤에 부릅니다.
     *
     * 상품이 모두 팔려 숨겨지면 이름과 남은 시간만 있는 빈 묶음이 남는다. 예정 세일은 시작 알림 신청·취소 자리라 두고,
     * 상세(한 건 조회)는 거르지 않는다.
     *
     * @param  Collection<int, TimeSale>  $sales  `public_products` 가 붙은 세일
     * @return Collection<int, TimeSale> 보일 세일
     */
    public function withoutEmptyOngoing(Collection $sales): Collection
    {
        return $sales
            ->reject(fn (TimeSale $sale) => $sale->status() === TimeSale::STATUS_ONGOING && $sale->getAttribute('public_products') === [])
            ->values();
    }

    /**
     * 한정 수량이 다 팔려 공개 목록에서 뺄 (세일, 상품) 쌍 — 소진 동작이 「목록에서 숨김」(`end_sale`)인 세일만.
     *
     * 「정가로 판매」(`regular_price`)는 목록에 두고 원래 가격으로 견적한다(세일가는 두 동작 모두 소진 뒤 붙지 않는다 —
     * TimeSaleRuleProvider). 남은 수량 = 상품별 세일 수량 − 할인 사용 원장의 활성 사용량.
     *
     * @param  Collection<int, TimeSale>  $sales  세일
     * @return array<string, true> `세일ID:상품ID` → true
     */
    private function soldOutHiddenKeys(Collection $sales): array
    {
        $rows = $sales
            ->filter(fn (TimeSale $s) => $s->quota_mode === 'limited' && $s->sold_out_action === TimeSale::SOLD_OUT_HIDE)
            ->flatMap(fn (TimeSale $s) => $s->products->filter(fn ($row) => $row->quota !== null));
        if ($rows->isEmpty()) {
            return [];
        }
        $used = $this->usages->activeQuantityByRuleProduct(
            DiscountUsageKind::TIMESALE_QUOTA->value,
            $rows->pluck('time_sale_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
            $rows->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
        );

        $hidden = [];
        foreach ($rows as $row) {
            $key = $row->time_sale_id.':'.$row->product_id;
            if ((int) ($used[$key] ?? 0) >= (int) $row->quota) {
                $hidden[$key] = true;
            }
        }

        return $hidden;
    }

    /**
     * 시작 알림 신청·취소 (회원만, 예정이 아니거나 시작 알림을 끈 세일은 신청 불가).
     *
     * @param  int  $id  세일 ID
     * @param  int  $userId  회원 ID
     * @param  bool  $subscribe  신청 여부
     * @return void 반환값 없음
     *
     * @throws TimeSaleException 없음·예정 아님·알림 꺼짐
     */
    public function setSubscription(int $id, int $userId, bool $subscribe): void
    {
        $sale = $this->publicFind($id, null);
        // 신청은 예정인 동안만 (발송 규칙 8) — 취소는 언제든
        if ($subscribe && $sale->status() !== TimeSale::STATUS_UPCOMING) {
            throw new TimeSaleException('time_sale_not_upcoming', 422);
        }
        // 시작 알림을 끈 세일은 신청해도 알림이 가지 않는다 — 화면이 단추를 숨기는 것과 같은 기준
        if ($subscribe && ! $sale->notify_enabled) {
            throw new TimeSaleException('time_sale_notify_disabled', 422);
        }
        $this->timeSales->setSubscription($id, $userId, $subscribe);
    }

    /**
     * 시작·종료 전환 처리 (S35) — 캐시 무효화 훅, 시작 알림.
     *
     * @param  CarbonImmutable|null  $now  기준 시각
     * @param  bool  $dryRun  처리 없이 셈
     * @return array{started: int, ended: int, notified: int} 처리 건수
     */
    public function processTransitions(?CarbonImmutable $now = null, bool $dryRun = false): array
    {
        $now ??= CarbonImmutable::now();
        $summary = ['started' => 0, 'ended' => 0, 'notified' => 0];

        foreach ($this->timeSales->dueTransitions('start', $now) as $sale) {
            $summary['started']++;
            if ($dryRun) {
                continue;
            }
            // 이미 끝난 세일은 시작 처리만 기록하고 알림·훅을 건너뛴다
            if ($sale->ends_at !== null && $now->gte($sale->ends_at)) {
                $this->timeSales->markProcessed((int) $sale->id, 'started_processed_at');

                continue;
            }
            // 숨긴 세일은 알리지 않고 처리 기록도 남기지 않는다 — 진행 중에 다시 노출하면 그때 보낸다 (발송 규칙 3)
            if (! $sale->is_visible) {
                continue;
            }
            // 신청자가 500명을 넘어 다음 회차로 넘어가면 시작 훅이 다시 난다 — 캐시 무효화는 멱등이다
            $this->fireTransition($sale, 'after_start');
            $summary['notified'] += $this->notifySubscribers($sale);
            // 남은 신청자가 있으면 다음 실행에서 마저 보낸다 — 시작 처리 기록은 다 보낸 뒤에
            if ($this->timeSales->unnotifiedSubscriptions((int) $sale->id, 1)->isEmpty() || ! $sale->notify_enabled) {
                $this->timeSales->markProcessed((int) $sale->id, 'started_processed_at');
            }
        }

        foreach ($this->timeSales->dueTransitions('end', $now) as $sale) {
            $summary['ended']++;
            if ($dryRun) {
                continue;
            }
            $this->fireTransition($sale, 'after_end');
            $this->timeSales->markProcessed((int) $sale->id, 'ended_processed_at');
        }

        return $summary;
    }

    /**
     * 신청자에게 시작 알림을 보냅니다 (한 번에 500명).
     *
     * @param  TimeSale  $sale  세일
     * @return int 보낸 수
     */
    private function notifySubscribers(TimeSale $sale): int
    {
        if (! $sale->notify_enabled) {
            return 0;
        }
        $subscriptions = $this->timeSales->unnotifiedSubscriptions((int) $sale->id, self::NOTIFY_BATCH);
        $sent = [];
        foreach ($subscriptions as $subscription) {
            try {
                HookManager::doAction('sirsoft-ecommerce.time_sale.notify_started', $sale, $subscription->user);
            } catch (\Throwable $e) {
                Log::warning('TimeSaleService: 시작 알림 실패', ['time_sale_id' => $sale->id, 'user_id' => $subscription->user_id, 'error' => $e->getMessage()]);
            }
            $sent[] = (int) $subscription->id;
        }
        $this->timeSales->markNotified($sent);

        return count($sent);
    }

    /**
     * 전환 훅 (대상 상품 ID 와 함께 — SEO 캐시 무효화가 구독).
     *
     * @param  TimeSale  $sale  세일
     * @param  string  $edge  after_start|after_end
     * @return void 반환값 없음
     */
    private function fireTransition(TimeSale $sale, string $edge): void
    {
        try {
            HookManager::doAction('sirsoft-ecommerce.time_sale.'.$edge, $sale, $this->timeSales->productIds((int) $sale->id));
        } catch (\Throwable $e) {
            Log::warning('TimeSaleService: 전환 훅 실패', ['time_sale_id' => $sale->id, 'edge' => $edge, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 신청 여부 속성을 붙입니다.
     *
     * @param  Collection<int, TimeSale>  $sales  세일
     * @param  int|null  $userId  회원
     * @return void 반환값 없음
     */
    private function markSubscribed(Collection $sales, ?int $userId): void
    {
        $ids = $userId !== null ? $this->timeSales->subscribedSaleIds($userId, $sales->pluck('id')->map(fn ($v) => (int) $v)->all()) : [];
        foreach ($sales as $sale) {
            $sale->setAttribute('subscribed', in_array((int) $sale->id, $ids, true));
        }
    }

    /**
     * 페이로드를 세일 값과 상품 줄로 나눕니다.
     *
     * @param  array<string, mixed>  $payload  페이로드
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>|null} [세일 값, 상품 줄]
     */
    private function split(array $payload): array
    {
        $products = array_key_exists('products', $payload) ? array_values((array) $payload['products']) : null;
        unset($payload['products']);
        // 등급별 추가 할인 줄 — 율(rate)·1개당 정액(amount) 중 방식에 맞는 값만, 최대 할인액은 비우면 무제한
        if (array_key_exists('grade_rates', $payload) && is_array($payload['grade_rates'])) {
            $payload['grade_rates'] = array_values(array_filter(array_map(function ($row) {
                $parsed = ExhibitionDiscount::parseRow($row);

                return $parsed === null || $parsed['grade_id'] === null ? null : array_filter([
                    'grade_id' => $parsed['grade_id'],
                    'discount_type' => $parsed['discount_type'] === 'fixed' ? 'fixed' : null,
                    $parsed['discount_type'] === 'fixed' ? 'amount' : 'rate' => $parsed['value'],
                    'max_discount_amount' => $parsed['max_discount_amount'],
                ], fn ($v) => $v !== null);
            }, $payload['grade_rates'])));
        }

        return [$payload, $products];
    }

    /**
     * 기간이 겹치는 다른 세일에 같은 상품이 있으면 422.
     *
     * @param  array<int, array<string, mixed>>|null  $products  상품 줄
     * @param  array<string, mixed>  $data  starts_at·ends_at
     * @param  int|null  $exceptId  자기 자신
     * @return void 반환값 없음
     *
     * @throws TimeSaleException 겹침
     */
    private function assertNoOverlap(?array $products, array $data, ?int $exceptId): void
    {
        $productIds = array_values(array_unique(array_map(fn ($p) => (int) $p['product_id'], $products ?? [])));
        if ($productIds === [] || empty($data['starts_at']) || empty($data['ends_at'])) {
            return;
        }
        $overlap = $this->timeSales->findOverlapping(
            $productIds,
            CarbonImmutable::parse($data['starts_at']),
            CarbonImmutable::parse($data['ends_at']),
            $exceptId
        );
        if ($overlap !== null) {
            throw new TimeSaleException('time_sale_overlap', 422, ['name' => $overlap->getLocalizedName()]);
        }
    }
}
