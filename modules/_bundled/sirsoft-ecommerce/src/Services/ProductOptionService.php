<?php

namespace Modules\Sirsoft\Ecommerce\Services;

use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\StockChangeReason;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductOptionRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Services\Stock\StockChangeRecorder;
use Modules\Sirsoft\Ecommerce\Traits\ReappliesPermissionScope;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * 상품 옵션 서비스
 */
class ProductOptionService
{
    use ReappliesPermissionScope;

    /**
     * ProductOptionService 생성자
     *
     * @param  ProductOptionRepositoryInterface  $repository  상품 옵션 리포지토리
     * @param  ProductRepositoryInterface  $productRepository  상품 리포지토리
     */
    public function __construct(
        protected ProductOptionRepositoryInterface $repository,
        protected ProductRepositoryInterface $productRepository
    ) {}

    /**
     * "productId-optionId" 형식의 문자열 배열에서 옵션 ID만 추출
     *
     * @param  array  $mixedIds  "productId-optionId" 형식의 문자열 배열
     * @return array 옵션 ID 배열
     */
    private function parseOptionIdsFromMixed(array $mixedIds): array
    {
        $optionIds = [];
        foreach ($mixedIds as $mixed) {
            $parts = explode('-', $mixed);
            if (count($parts) === 2 && is_numeric($parts[1])) {
                $optionIds[] = (int) $parts[1];
            }
        }

        return $optionIds;
    }

    /**
     * 일괄 변경 대상 상품 전량이 액터의 `products.update` 스코프 안인지 단언합니다.
     *
     * 옵션 일괄 경로는 정적 경로라 미들웨어 스코프 검사가 돌지 않는다. 대상 상품은 요청의 상품 ID 와
     * **옵션이 실제로 속한 상품**의 합집합이다 — 「상품ID-옵션ID」 의 상품 자리는 요청자가 쓴 값이라
     * 그것으로 판정하면 자기 상품 ID 를 붙인 남의 옵션이 통과한다. 하나라도 범위 밖이면 전량 거부한다.
     *
     * @param  array<int, int>  $productIds  요청이 지정한 상품 ID 목록
     * @param  array<int, int>  $optionIds  해석된 옵션 ID 목록
     * @return void
     *
     * @throws AccessDeniedHttpException 스코프 밖 상품이 하나라도 있는 경우
     */
    private function assertOptionProductsWithinScope(array $productIds, array $optionIds): void
    {
        // 범위가 「전체」인 액터(와 비인증 내부 호출)는 판정 결과가 같으므로 대상 상품을 다시 읽지 않는다
        if (PermissionHelper::getEffectiveScope('sirsoft-ecommerce.products.update') === null) {
            return;
        }

        $targetIds = array_values(array_unique(array_map('intval', array_merge(
            $productIds,
            $this->repository->pluckProductIds($optionIds)
        ))));

        if ($targetIds === []) {
            return;
        }

        $this->assertAllWithinScope($this->productRepository->findByIdsKeyed($targetIds), 'sirsoft-ecommerce.products.update');
    }

    /**
     * 상품 ID와 옵션 ID를 병합하여 최종 옵션 ID 배열 생성
     *
     * @param  array  $productIds  상품 ID 배열 (해당 상품의 모든 옵션 포함)
     * @param  array  $mixedOptionIds  "productId-optionId" 형식의 문자열 배열
     * @return array 중복 제거된 옵션 ID 배열
     */
    private function mergeOptionIds(array $productIds, array $mixedOptionIds): array
    {
        // 1. 상품 ID로 해당 상품의 모든 옵션 ID 조회
        $optionIdsFromProducts = [];
        if (! empty($productIds)) {
            $optionIdsFromProducts = $this->repository->getIdsByProductIds($productIds);
        }

        // 2. 개별 선택된 옵션 ID 파싱
        $directOptionIds = $this->parseOptionIdsFromMixed($mixedOptionIds);

        // 3. 병합 및 중복 제거
        return array_unique(array_merge($optionIdsFromProducts, $directOptionIds));
    }

    /**
     * 상품 ID 배열과 옵션 ID 배열을 병합하여 옵션 판매가 일괄 변경
     *
     * @param  array  $productIds  상품 ID 배열 (해당 상품의 모든 옵션 대상)
     * @param  array  $mixedOptionIds  "productId-optionId" 형식의 문자열 배열 (개별 선택된 옵션)
     * @param  string  $method  변경 방식 (increase, decrease, fixed)
     * @param  float  $value  변경 값 (소수 통화 대응)
     * @param  string  $unit  단위 (won, percent)
     * @return array 결과 (updated_count, requested_product_count)
     */
    public function bulkUpdatePriceByMixedIds(
        array $productIds,
        array $mixedOptionIds,
        string $method,
        float $value,
        string $unit
    ): array {
        // 1. 옵션 ID 병합
        $optionIds = $this->mergeOptionIds($productIds, $mixedOptionIds);

        if (empty($optionIds)) {
            return [
                'updated_count' => 0,
                'requested_product_count' => count($productIds),
            ];
        }

        $this->assertOptionProductsWithinScope($productIds, $optionIds);

        // 2. 수정 전 스냅샷 캡처 (after 훅에 전달)
        $snapshots = $this->repository->getSnapshotsByIds($optionIds);

        // 3. before 훅
        HookManager::doAction('sirsoft-ecommerce.product_option.before_bulk_price_update', $optionIds, [
            'method' => $method,
            'value' => $value,
            'unit' => $unit,
        ]);

        // 4. 옵션 판매가 일괄 변경
        $updatedCount = $this->repository->bulkUpdatePrice($optionIds, $method, $value, $unit);

        // 5. after 훅 (리스너에서 변경 감지 + 로깅)
        HookManager::doAction('sirsoft-ecommerce.product_option.after_bulk_price_update', $optionIds, $updatedCount, $snapshots);

        return [
            'updated_count' => $updatedCount,
            'requested_product_count' => count($productIds),
        ];
    }

    /**
     * 상품 ID 배열과 옵션 ID 배열을 병합하여 옵션 재고 일괄 변경
     *
     * @param  array  $productIds  상품 ID 배열 (해당 상품의 모든 옵션 대상)
     * @param  array  $mixedOptionIds  "productId-optionId" 형식의 문자열 배열 (개별 선택된 옵션)
     * @param  string  $method  변경 방식 (increase, decrease, set)
     * @param  int  $value  변경 값
     * @return array 결과 (updated_count, requested_product_count)
     */
    public function bulkUpdateStockByMixedIds(
        array $productIds,
        array $mixedOptionIds,
        string $method,
        int $value
    ): array {
        // 1. 옵션 ID 병합
        $optionIds = $this->mergeOptionIds($productIds, $mixedOptionIds);

        if (empty($optionIds)) {
            return [
                'updated_count' => 0,
                'requested_product_count' => count($productIds),
            ];
        }

        $this->assertOptionProductsWithinScope($productIds, $optionIds);

        // 2~5 를 한 트랜잭션으로 — 이 경로는 컨트롤러가 바로 부르므로 바깥 트랜잭션이 없다. 재고 변동 줄
        // (stock.after_change)은 상품 재고 동기화(after_bulk_stock_update 의 sync 리스너) 뒤, 커밋 전에 난다(공개 #174).
        [$updatedCount] = DB::transaction(function () use ($optionIds, $method, $value) {
            // 2. 수정 전 스냅샷 캡처 (after 훅에 전달)
            $snapshots = $this->repository->getSnapshotsByIds($optionIds);

            // 3. before 훅
            HookManager::doAction('sirsoft-ecommerce.product_option.before_bulk_stock_update', $optionIds, [
                'method' => $method,
                'value' => $value,
            ]);

            return app(StockChangeRecorder::class)->capture(StockChangeReason::ADMIN_BULK, null, function () use ($optionIds, $method, $value, $snapshots) {
                // 4. 옵션 재고 일괄 변경
                $updatedCount = $this->repository->bulkUpdateStock($optionIds, $method, $value);

                // 5. after 훅 (리스너에서 변경 감지 + 로깅)
                HookManager::doAction('sirsoft-ecommerce.product_option.after_bulk_stock_update', $optionIds, $updatedCount, $snapshots);

                // 0 에서 멈춘 감소도 반영하도록 저장 뒤 다시 읽은 실제 변동량을 줄로 남긴다
                $this->recordStockLines($optionIds, $snapshots, StockChangeReason::ADMIN_BULK);

                return [$updatedCount];
            });
        });

        return [
            'updated_count' => $updatedCount,
            'requested_product_count' => count($productIds),
        ];
    }

    /**
     * 상품 ID 배열로 해당 상품들의 모든 옵션 판매가 일괄 변경
     *
     * @deprecated Use bulkUpdatePriceByMixedIds instead
     *
     * @param  array  $productIds  상품 ID 배열
     * @param  string  $method  변경 방식 (increase, decrease, fixed)
     * @param  float  $value  변경 값 (소수 통화 대응)
     * @param  string  $unit  단위 (won, percent)
     * @return array 결과 (updated_count, requested_product_count)
     */
    public function bulkUpdatePriceByProductIds(array $productIds, string $method, float $value, string $unit): array
    {
        return $this->bulkUpdatePriceByMixedIds($productIds, [], $method, $value, $unit);
    }

    /**
     * 상품 ID 배열로 해당 상품들의 모든 옵션 재고 일괄 변경
     *
     * @deprecated Use bulkUpdateStockByMixedIds instead
     *
     * @param  array  $productIds  상품 ID 배열
     * @param  string  $method  변경 방식 (increase, decrease, set)
     * @param  int  $value  변경 값
     * @return array 결과 (updated_count, requested_product_count)
     */
    public function bulkUpdateStockByProductIds(array $productIds, string $method, int $value): array
    {
        return $this->bulkUpdateStockByMixedIds($productIds, [], $method, $value);
    }

    /**
     * 옵션 통합 일괄 업데이트 (일괄 변경 + 개별 인라인 수정 동시 처리)
     *
     * 일괄 변경 조건이 설정된 필드는 우선 적용되며, 나머지는 개별 수정이 적용됩니다.
     *
     * @param  array  $data  업데이트 데이터 (product_ids/ids, bulk_changes, items)
     * @return array 업데이트 결과 (options_updated)
     */
    public function bulkUpdate(array $data): array
    {
        // 재고가 바뀌면 줄을 남긴다 — 일괄 변경은 admin_bulk, 개별 인라인 수정은 admin_edit. 상품 재고 동기화 뒤
        // stock.after_change 한 번(공개 #174). 컨트롤러가 바로 부르는 경로라 트랜잭션으로 감싼다(상품 일괄 수정 안에서는 중첩).
        return DB::transaction(fn () => app(StockChangeRecorder::class)->capture(
            StockChangeReason::ADMIN_BULK,
            null,
            fn () => $this->bulkUpdateWithStockLines($data)
        ));
    }

    /**
     * 옵션 통합 일괄 업데이트 본체 (재고 변동 줄 포함)
     *
     * @param  array  $data  업데이트 데이터 (product_ids/ids, bulk_changes, items)
     * @return array 업데이트 결과 (options_updated)
     */
    protected function bulkUpdateWithStockLines(array $data): array
    {
        // 1. before 훅 실행
        HookManager::doAction('sirsoft-ecommerce.option.before_bulk_update', $data);

        // 2. filter 훅으로 데이터 변형 허용
        $data = HookManager::applyFilters('sirsoft-ecommerce.option.filter_bulk_update_data', $data);

        $optionsUpdated = 0;

        // 3. 옵션 ID 추출 (product_ids 또는 ids에서)
        $optionIds = [];
        if (! empty($data['product_ids'])) {
            // 상품 API에서 호출됨 - 상품 ID로 옵션 ID 추출
            $optionIds = $this->repository->getIdsByProductIds($data['product_ids']);
        } elseif (! empty($data['ids'])) {
            // 옵션 API에서 직접 호출됨 - "productId-optionId" 형식
            $optionIds = $this->parseOptionIdsFromMixed($data['ids']);
        }

        // 4. 수정 전 스냅샷 캡처 (after 훅에 전달)
        $snapshots = $this->repository->getSnapshotsByIds($optionIds);

        if (empty($optionIds)) {
            return ['options_updated' => 0];
        }

        $this->assertOptionProductsWithinScope($data['product_ids'] ?? [], $optionIds);

        $bulkChanges = $data['bulk_changes'] ?? [];
        $items = $data['items'] ?? [];

        // 5. 일괄 변경 조건 처리 (bulk_changes)
        if (! empty($bulkChanges)) {
            // price_adjustment 일괄 변경
            if (isset($bulkChanges['price_adjustment'])) {
                $priceChange = $bulkChanges['price_adjustment'];
                $method = $priceChange['method'] ?? 'set';
                $value = (float) ($priceChange['value'] ?? 0);

                foreach ($optionIds as $optionId) {
                    $this->applyPriceAdjustment($optionId, $method, $value);
                    $optionsUpdated++;
                }
            }

            // stock_quantity 일괄 변경
            if (isset($bulkChanges['stock_quantity'])) {
                $stockChange = $bulkChanges['stock_quantity'];
                $method = $stockChange['method'] ?? 'set';
                $value = (int) ($stockChange['value'] ?? 0);

                foreach ($optionIds as $optionId) {
                    $this->applyStockChange($optionId, $method, $value);
                    $optionsUpdated++;
                }

                // 재고 변경 후 상품 재고 동기화 훅 호출 — 단독 일괄 재고 경로와 같은 3인자(옵션 ID·건수·변경 전 스냅샷)
                HookManager::doAction('sirsoft-ecommerce.product_option.after_bulk_stock_update', $optionIds, count($optionIds), $snapshots);
            }
        }

        // 6. 개별 인라인 수정 처리 (bulk_changes 필드 제외)
        if (! empty($items)) {
            foreach ($items as $item) {
                $optionId = $item['option_id'] ?? null;
                if (! $optionId || ! in_array($optionId, $optionIds)) {
                    continue;
                }

                $updateData = $this->filterBulkFields($item, $bulkChanges);
                if (! empty($updateData)) {
                    $this->repository->update($optionId, $updateData);
                    $optionsUpdated++;
                }
            }
        }

        // 7. 옵션 재고 변경 시 상품 재고 동기화
        $hasStockChange = isset($bulkChanges['stock_quantity']);
        $hasItemStockChange = collect($items)->contains(fn ($item) => isset($item['stock_quantity']));

        if ($hasStockChange || $hasItemStockChange) {
            // product_ids 또는 ids("productId-optionId")에서 상품 ID 추출
            $affectedProductIds = collect($data['product_ids'] ?? []);

            if (! empty($data['ids'])) {
                $idsFromMixed = collect($data['ids'])->map(fn ($id) => (int) explode('-', $id)[0]);
                $affectedProductIds = $affectedProductIds->merge($idsFromMixed);
            }

            $affectedProductIds = $affectedProductIds
                ->merge(collect($items)->pluck('product_id'))
                ->unique()
                ->filter()
                ->values();

            foreach ($affectedProductIds as $productId) {
                $this->productRepository->syncStockFromOptions((int) $productId);
            }

            // 재고 변동 줄 — 일괄 변경 대상은 admin_bulk, 그 밖에 개별 수정으로 바뀐 옵션은 admin_edit
            if ($hasStockChange) {
                $this->recordStockLines($optionIds, $snapshots, StockChangeReason::ADMIN_BULK);
            } else {
                $itemOptionIds = collect($items)
                    ->filter(fn ($item) => isset($item['stock_quantity'], $item['option_id']))
                    ->pluck('option_id')
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => in_array($id, $optionIds))
                    ->values()
                    ->all();
                $this->recordStockLines($itemOptionIds, $snapshots, StockChangeReason::ADMIN_EDIT);
            }
        }

        $result = ['options_updated' => $optionsUpdated];

        // 8. after 훅 (리스너에서 변경 감지 + 로깅)
        HookManager::doAction('sirsoft-ecommerce.option.after_bulk_update', $result, $data, $snapshots);

        return $result;
    }

    /**
     * 변경 전 스냅샷과 지금 값을 비교해 재고 변동 줄을 남깁니다 (변동 0 은 남기지 않음).
     *
     * @param  array<int, int>  $optionIds  대상 옵션 ID
     * @param  array<int, array<string, mixed>>  $snapshots  변경 전 스냅샷 (id => 옵션 배열)
     * @param  StockChangeReason  $reason  사유
     * @return void 반환값 없음
     */
    protected function recordStockLines(array $optionIds, array $snapshots, StockChangeReason $reason): void
    {
        if ($optionIds === []) {
            return;
        }

        $recorder = app(StockChangeRecorder::class);

        foreach ($this->repository->findByIds($optionIds) as $option) {
            $before = (int) ($snapshots[$option->id]['stock_quantity'] ?? $option->stock_quantity);
            $after = (int) $option->stock_quantity;
            $recorder->recordSet((int) $option->id, (int) $option->product_id, $option->sku, $after - $before, $after, $reason);
        }
    }

    /**
     * 가격 조정 적용
     *
     * 옵션 판매가는 「상품 판매가 + 조정액」이다. 인하(subtract)·음수 가산·비율 변경 결과가
     * 옵션 판매가를 0 아래로 끌어내리지 않도록 조정액 하한을 `-상품 판매가` 로 둔다.
     *
     * @param  int  $optionId  옵션 ID
     * @param  string  $method  변경 방식 (set, set_price, add, subtract, percent)
     * @param  float  $value  변경 값 (소수 통화 대응)
     * @return void
     */
    private function applyPriceAdjustment(int $optionId, string $method, float $value): void
    {
        $option = $this->repository->findByIdWithProduct($optionId);
        if (! $option) {
            return;
        }

        $productSellingPrice = (float) ($option->product?->selling_price ?? 0);

        // 소수 통화 대응: 정수 절사 대신 소수 2자리로 반올림 보존.
        // 비율(percent)은 옵션 판매가(상품 판매가 + 조정액)를 기준으로 계산한 뒤 조정액으로 되돌린다 —
        // 조정액에만 곱하면 조정액 0 인 옵션은 「판매가 10% 인하」 를 해도 값이 그대로였다(EC-699).
        // set 은 조정액을, set_price 는 옵션 판매가를 입력값으로 맞춘다(판매가 일괄 변경 창의 「으로 변경」).
        $newValue = match ($method) {
            'set' => $value,
            'set_price' => round($value - $productSellingPrice, 2),
            'add' => (float) $option->price_adjustment + $value,
            'subtract' => (float) $option->price_adjustment - $value,
            'percent' => round(($productSellingPrice + (float) $option->price_adjustment) * (1 + $value / 100) - $productSellingPrice, 2),
            default => (float) $option->price_adjustment,
        };

        // 옵션 판매가 하한 0 — 조정액이 상품 판매가만큼 음수가 되면 그 이상 내려가지 않는다
        $floor = -1 * $productSellingPrice;
        $newValue = max($newValue, $floor);

        $this->repository->update($optionId, ['price_adjustment' => $newValue]);
    }

    /**
     * 재고 변경 적용
     *
     * @param  int  $optionId  옵션 ID
     * @param  string  $method  변경 방식 (set, add, subtract)
     * @param  int  $value  변경 값
     * @return void
     */
    private function applyStockChange(int $optionId, string $method, int $value): void
    {
        $option = $this->repository->findById($optionId);
        if (! $option) {
            return;
        }

        $newValue = match ($method) {
            'set' => max(0, $value),
            'add' => max(0, $option->stock_quantity + $value),
            'subtract' => max(0, $option->stock_quantity - $value),
            default => $option->stock_quantity,
        };

        $this->repository->update($optionId, ['stock_quantity' => $newValue]);
    }

    /**
     * bulk_changes에 설정된 필드를 제외한 데이터 반환
     *
     * @param  array  $item  개별 수정 데이터
     * @param  array  $bulkChanges  일괄 변경 조건
     * @return array bulk_changes 필드가 제외된 데이터
     */
    private function filterBulkFields(array $item, array $bulkChanges): array
    {
        $filtered = $item;
        unset($filtered['product_id'], $filtered['option_id']);

        // bulk_changes에 설정된 필드 제외
        if (isset($bulkChanges['price_adjustment'])) {
            unset($filtered['price_adjustment']);
        }
        if (isset($bulkChanges['stock_quantity'])) {
            unset($filtered['stock_quantity']);
        }

        return $filtered;
    }
}
