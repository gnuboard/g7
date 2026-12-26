<?php

namespace Modules\Sirsoft\Ecommerce\Listeners;

use App\ActivityLog\ChangeDetector;
use App\ActivityLog\Traits\ResolvesActivityLogType;
use App\Contracts\Extension\HookListenerInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRelationRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;

/**
 * 상품 활동 로그 리스너
 *
 * 상품의 생성, 수정, 삭제, 일괄 변경 시 활동 로그를 자동으로 기록합니다.
 * ActivityLog 표준 패턴(ResolvesActivityLogType + ChangeDetector) 사용.
 *
 * Monolog 기반 아키텍처:
 * Service → doAction → ProductActivityLogListener → Log::channel('activity') → ActivityLogHandler → DB
 */
class ProductActivityLogListener implements HookListenerInterface
{
    use ResolvesActivityLogType;

    /**
     * @param  ProductRepositoryInterface  $productRepository  상품 bulk lookup
     */
    public function __construct(
        protected ProductRepositoryInterface $productRepository,
    ) {}

    /**
     * 구독은 모두 동기(`'sync' => true`)다 — 상품 수정 화면이 처리 직후 자기 활동 기록 표를 다시 부르는데,
     * 큐로 돌면 응답 뒤에 줄이 쓰여 방금 한 일이 표에 없다. 기록 실패는 `logActivity()` 가 삼킨다.
     *
     * 구독할 훅 목록 반환
     *
     * @return array 훅 매핑 배열
     */
    public static function getSubscribedHooks(): array
    {
        return [
            // 상품 생성 후 로그
            'sirsoft-ecommerce.product.after_create' => [
                'method' => 'handleProductAfterCreate',
                'priority' => 20,
                'sync' => true,
            ],
            // 수정 후 변경사항 로그
            'sirsoft-ecommerce.product.after_update' => [
                'method' => 'handleProductAfterUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            // 삭제 후 로그
            'sirsoft-ecommerce.product.after_delete' => [
                'method' => 'handleProductAfterDelete',
                'priority' => 20,
                'sync' => true,
            ],

            // ─── Bulk 로그 기록 ───
            'sirsoft-ecommerce.product.after_bulk_update' => [
                'method' => 'handleProductAfterBulkUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-ecommerce.product.after_bulk_price_update' => [
                'method' => 'handleProductAfterBulkPriceUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-ecommerce.product.after_bulk_stock_update' => [
                'method' => 'handleProductAfterBulkStockUpdate',
                'priority' => 20,
                'sync' => true,
            ],
            'sirsoft-ecommerce.product.after_bulk_label_update' => [
                'method' => 'handleProductAfterBulkLabelUpdate',
                'priority' => 20,
                'sync' => true,
            ],

            // ─── 옵션 재고 동기화 후 상품 재고 변경 로그 ───
            'sirsoft-ecommerce.product.after_stock_sync' => [
                'method' => 'handleProductAfterStockSync',
                'priority' => 20,
                'sync' => true,
            ],
        ];
    }

    /**
     * 기본 훅 핸들러 (HookListenerInterface 필수 메서드)
     *
     * @param  mixed  ...$args  훅 인자
     * @return void
     */
    public function handle(...$args): void
    {
        // 개별 메서드에서 처리
    }

    // ═══════════════════════════════════════════
    // ProductService 핸들러
    // ═══════════════════════════════════════════

    /**
     * 상품 생성 후 로그 기록
     *
     * @param  Product  $product  생성된 상품
     * @return void 반환값 없음
     */
    public function handleProductAfterCreate(Product $product): void
    {
        $this->logActivity('product.create', [
            'loggable' => $product,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.product_create',
            'description_params' => ['product_id' => $product->id],
            'properties' => [
                'product_code' => $product->product_code,
            ],
        ]);
    }

    /**
     * 상품 수정 후 로그 기록
     *
     * @param  Product  $product  수정된 상품
     * @param  array|null  $snapshot  수정 전 스냅샷 (Service에서 전달)
     * @return void 반환값 없음
     */
    public function handleProductAfterUpdate(Product $product, ?array $snapshot = null): void
    {
        $changes = ChangeDetector::detect($product, $snapshot);

        // 관련상품 직접 지정은 상품 칸이 아니라 별도 표다 — 그 수정에서만 스냅샷에 요약이 실리므로 그때만 비교한다
        if (is_array($snapshot) && array_key_exists('related_products', $snapshot)) {
            $after = app(ProductRelationRepositoryInterface::class)->logSummaryForProduct((int) $product->id);
            if ((string) $snapshot['related_products'] !== $after) {
                $changes = [...($changes ?? []), [
                    'field' => 'related_products',
                    'label_key' => 'sirsoft-ecommerce::activity_log.fields.related_products',
                    'old' => (string) $snapshot['related_products'],
                    'new' => $after,
                    'type' => 'text',
                ]];
            }
        }

        $this->logActivity('product.update', [
            'loggable' => $product,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.product_update',
            'description_params' => ['product_id' => $product->id],
            'changes' => $changes,
        ]);
    }

    /**
     * 상품 삭제 후 로그 기록
     *
     * @param  Product  $product  삭제된 상품
     * @return void 반환값 없음
     */
    public function handleProductAfterDelete(Product $product): void
    {
        $this->logActivity('product.delete', [
            'loggable' => $product,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.product_delete',
            'description_params' => ['product_id' => $product->id],
            'properties' => [
                'product_id' => $product->id,
                'product_code' => $product->product_code,
                'product_name' => $product->getLocalizedName(),
            ],
        ]);
    }

    // ═══════════════════════════════════════════
    // Bulk 로그 기록 (after 훅, priority 20)
    // ═══════════════════════════════════════════

    /**
     * 상품 일괄 수정 후 per-item 로그 기록
     *
     * bulkUpdateStatus(): ($ids, $updatedCount, $snapshots)
     * bulkUpdate(): ($result, $data, $snapshots)
     *
     * @param  mixed  $idsOrResult  ID 배열 또는 결과 배열
     * @param  mixed  $countOrData  업데이트 수 또는 원본 데이터
     * @param  array  $snapshots  변경 전 스냅샷 배열 (Service에서 전달)
     * @return void 반환값 없음
     */
    public function handleProductAfterBulkUpdate(mixed $idsOrResult, mixed $countOrData = null, array $snapshots = []): void
    {
        // bulkUpdateStatus: ($ids, $updatedCount, $snapshots) — $ids는 순차 배열
        // bulkUpdate: ($result, $data, $snapshots) — $result는 연관 배열 (products_updated 키)
        if (is_array($idsOrResult) && isset($idsOrResult['products_updated'])) {
            $data = $countOrData;
            $ids = $data['ids'] ?? [];
        } else {
            $ids = $idsOrResult;
        }

        if (empty($ids)) {
            return;
        }

        $products = $this->productRepository->findByIdsKeyed($ids);

        // 묶음 전체를 한 트랜잭션으로 — 잡이 중간에 끊겨 재시도되면 앞부분이 두 번 기록되던 것을 막는다 (공개 #139)
        try {
            DB::transaction(function () use ($ids, $products, $snapshots) {
                foreach ($ids as $productId) {
                    $product = $products->get($productId);
                    if (! $product) {
                        continue;
                    }

                    $snapshot = $snapshots[$productId] ?? null;
                    $changes = $snapshot ? ChangeDetector::detect($product, $snapshot) : null;

                    $this->logActivity('product.bulk_update', [
                        'loggable' => $product,
                        'description_key' => 'sirsoft-ecommerce::activity_log.description.product_bulk_update',
                        'description_params' => ['count' => 1],
                        'properties' => ['product_id' => $productId],
                        'changes' => $changes,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('활동 로그 일괄 기록 실패 — 묶음 전체를 되돌렸습니다', ['handler' => __METHOD__, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 상품 일괄 가격 변경 후 per-item 로그 기록
     *
     * @param  array  $ids  상품 ID 배열
     * @param  int  $updatedCount  변경된 수
     * @param  array  $snapshots  변경 전 스냅샷 배열 (Service에서 전달)
     * @return void 반환값 없음
     */
    public function handleProductAfterBulkPriceUpdate(array $ids, int $updatedCount, array $snapshots = []): void
    {
        $products = $this->productRepository->findByIdsKeyed($ids);

        // 묶음 전체를 한 트랜잭션으로 — 잡이 중간에 끊겨 재시도되면 앞부분이 두 번 기록되던 것을 막는다 (공개 #139)
        try {
            DB::transaction(function () use ($ids, $products, $snapshots) {
                foreach ($ids as $productId) {
                    $product = $products->get($productId);
                    if (! $product) {
                        continue;
                    }

                    $snapshot = $snapshots[$productId] ?? null;
                    $changes = $snapshot ? ChangeDetector::detect($product, $snapshot) : null;

                    $this->logActivity('product.bulk_price_update', [
                        'loggable' => $product,
                        'description_key' => 'sirsoft-ecommerce::activity_log.description.product_bulk_price_update',
                        'description_params' => ['count' => 1],
                        'properties' => ['product_id' => $productId],
                        'changes' => $changes,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('활동 로그 일괄 기록 실패 — 묶음 전체를 되돌렸습니다', ['handler' => __METHOD__, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 상품 일괄 라벨 붙이기/떼기 후 per-item 로그 기록
     *
     * @param  array<int, int>  $ids  상품 ID 배열
     * @param  string  $action  `attach` 또는 `detach`
     * @param  array<int, int>  $labelIds  라벨 ID 배열
     * @param  array<string, int>  $result  처리 건수
     * @return void 반환값 없음
     */
    public function handleProductAfterBulkLabelUpdate(array $ids, string $action, array $labelIds, array $result = []): void
    {
        $products = $this->productRepository->findByIdsKeyed($ids);
        $key = $action === 'detach' ? 'bulk_label_detach' : 'bulk_label_attach';

        try {
            DB::transaction(function () use ($ids, $products, $labelIds, $key) {
                foreach ($ids as $productId) {
                    $product = $products->get($productId);
                    if (! $product) {
                        continue;
                    }

                    $this->logActivity('product.'.$key, [
                        'loggable' => $product,
                        'description_key' => 'sirsoft-ecommerce::activity_log.description.product_'.$key,
                        'description_params' => ['count' => count($labelIds)],
                        'properties' => ['product_id' => $productId, 'label_ids' => $labelIds],
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('활동 로그 일괄 기록 실패 — 묶음 전체를 되돌렸습니다', ['handler' => __METHOD__, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 상품 일괄 재고 변경 후 per-item 로그 기록
     *
     * @param  array  $ids  상품 ID 배열
     * @param  int  $updatedCount  변경된 수
     * @param  array  $snapshots  변경 전 스냅샷 배열 (Service에서 전달)
     * @return void 반환값 없음
     */
    public function handleProductAfterBulkStockUpdate(array $ids, int $updatedCount, array $snapshots = []): void
    {
        $products = $this->productRepository->findByIdsKeyed($ids);

        // 묶음 전체를 한 트랜잭션으로 — 잡이 중간에 끊겨 재시도되면 앞부분이 두 번 기록되던 것을 막는다 (공개 #139)
        try {
            DB::transaction(function () use ($ids, $products, $snapshots) {
                foreach ($ids as $productId) {
                    $product = $products->get($productId);
                    if (! $product) {
                        continue;
                    }

                    $snapshot = $snapshots[$productId] ?? null;
                    $changes = $snapshot ? ChangeDetector::detect($product, $snapshot) : null;

                    $this->logActivity('product.bulk_stock_update', [
                        'loggable' => $product,
                        'description_key' => 'sirsoft-ecommerce::activity_log.description.product_bulk_stock_update',
                        'description_params' => ['count' => 1],
                        'properties' => ['product_id' => $productId],
                        'changes' => $changes,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('활동 로그 일괄 기록 실패 — 묶음 전체를 되돌렸습니다', ['handler' => __METHOD__, 'error' => $e->getMessage()]);
        }
    }

    // ═══════════════════════════════════════════
    // 옵션 재고 동기화 → 상품 재고 변경 로그
    // ═══════════════════════════════════════════

    /**
     * 옵션 재고 동기화로 인한 상품 재고 변경 로그 기록
     *
     * SyncProductFromOptionListener에서 재고 동기화 후 발행한 훅을 수신합니다.
     *
     * @param  Product  $product  재고가 변경된 상품
     * @param  array|null  $snapshot  변경 전 스냅샷
     * @return void
     */
    public function handleProductAfterStockSync(Product $product, ?array $snapshot = null): void
    {
        $changes = ChangeDetector::detect($product, $snapshot);

        if (! $changes) {
            return;
        }

        $this->logActivity('product.stock_sync', [
            'loggable' => $product,
            'description_key' => 'sirsoft-ecommerce::activity_log.description.product_stock_sync',
            'description_params' => ['product_id' => $product->id],
            'properties' => ['product_id' => $product->id],
            'changes' => $changes,
        ]);
    }
}
