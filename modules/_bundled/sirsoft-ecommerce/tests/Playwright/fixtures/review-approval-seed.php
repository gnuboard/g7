<?php

/**
 * 후기 승인 흐름 E2E 준비물 — 판매 중인 상품과, 주어진 회원이 구매확정한 주문 하나
 *
 * 저장소 루트에서 단독으로 실행한다.
 *
 *   php modules/_bundled/sirsoft-ecommerce/tests/Playwright/fixtures/review-approval-seed.php create {회원 uuid}
 *   php modules/_bundled/sirsoft-ecommerce/tests/Playwright/fixtures/review-approval-seed.php cleanup {상품 id}
 *
 * 시드가 만든 상품(상품 코드 접두 `E2EREV`)만 지운다. 다른 상품 번호를 주면 아무것도 하지 않는다.
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductOption;
use Modules\Sirsoft\Ecommerce\Models\ProductReview;

if (PHP_SAPI !== 'cli' || getenv('G7_PLAYWRIGHT_BYPASS') !== '1') {
    fwrite(STDERR, "G7_PLAYWRIGHT_BYPASS=1 로 명령줄에서만 실행합니다.\n");
    exit(1);
}

$root = getenv('G7_ROOT') ?: dirname(__DIR__, 6);
require $root.'/vendor/autoload.php';
$app = require_once $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** 시드 상품 코드 접두 */
const CODE_PREFIX = 'E2EREV';

[$command, $target] = [$argv[1] ?? '', $argv[2] ?? ''];

if ($command === 'create') {
    $user = User::where('uuid', $target)->firstOrFail();

    $seed = DB::transaction(function () use ($user): array {
        $product = Product::factory()->onSale()->create([
            'product_code' => CODE_PREFIX.strtoupper(substr(uniqid(), -8)),
            'name' => ['ko' => '후기 승인 시험 상품', 'en' => 'Review approval test product'],
        ]);
        $option = ProductOption::factory()->create(['product_id' => $product->id]);
        // 팩토리의 주문번호는 프로세스마다 000001 부터 다시 센다 — 같은 날 앞선 시드 주문이 남아 있으면 유일 제약에 걸리므로 겹치지 않는 번호를 준다
        $order = Order::factory()->create(['user_id' => $user->id, 'order_number' => CODE_PREFIX.'-'.now()->format('YmdHis').'-'.strtoupper(substr(uniqid(), -6))]);
        $line = OrderOption::factory()->forOrder($order)->create([
            'product_id' => $product->id,
            'product_option_id' => $option->id,
            'option_status' => OrderStatusEnum::CONFIRMED,
            'confirmed_at' => now(),
            'quantity' => 1,
        ]);

        return ['product_id' => $product->id, 'order_option_id' => $line->id];
    });

    echo json_encode($seed), PHP_EOL;
    exit(0);
}

if ($command === 'cleanup') {
    $product = Product::withTrashed()->where('product_code', 'like', CODE_PREFIX.'%')->find((int) $target);

    if ($product !== null) {
        DB::transaction(function () use ($product): void {
            $orderIds = OrderOption::where('product_id', $product->id)->pluck('order_id')->unique();
            ProductReview::withTrashed()->where('product_id', $product->id)->forceDelete();
            OrderOption::where('product_id', $product->id)->delete();
            Order::withTrashed()->whereIn('id', $orderIds)->forceDelete();
            ProductOption::where('product_id', $product->id)->delete();
            $product->forceDelete();
        });
    }

    echo json_encode(['cleaned' => $product !== null]), PHP_EOL;
    exit(0);
}

fwrite(STDERR, "create {회원 uuid} 또는 cleanup {상품 id}\n");
exit(1);
