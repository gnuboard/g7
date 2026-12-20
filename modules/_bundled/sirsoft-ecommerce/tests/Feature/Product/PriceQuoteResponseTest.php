<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Product;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionSectionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 목록 가격 견적 — 쿼리 수 상한(N+1 없음), 비회원 = 타임세일·기획전 기본.
 */
class PriceQuoteResponseTest extends ModuleTestCase
{
    /**
     * 상품 수를 2 → 10 으로 늘려도 가격 견적(등급 제한·등급가·타임세일)을 붙이는 쿼리 수가 늘지 않는다(상한 = 2개일 때 수) — 비회원·회원 모두.
     *
     * @scenario case=price_quote_query_count_bounded
     *
     * @effects price_quote_query_count_bounded
     *
     * @return void 반환값 없음
     */
    public function test_quote_query_count_does_not_grow_with_product_count(): void
    {
        MemberGrade::query()->delete();
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $sale = TimeSale::create([
            'name' => ['ko' => '진행 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        $ids = [];
        foreach (range(1, 12) as $i) {
            // 절반은 등급 전용(보이되 잠금) — 상품마다 등급을 따로 찾으면 N+1 이 난다
            $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]
                + ($i % 2 === 0 ? ['min_grade_id' => $gold->id, 'grade_restriction_mode' => 'visible_locked'] : []));
            TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000]);
            $ids[] = $product->id;
        }
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        app(MemberGradeService::class)->forget();
        $quotes = app(PriceQuoteService::class);

        $count = function (array $productIds, ?int $viewer) use ($quotes): int {
            $products = Product::query()->whereIn('id', $productIds)->get();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $quotes->attach($products, $viewer);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        foreach ([['비회원', null], ['회원', (int) $member->id]] as [$label, $viewer]) {
            $count([$ids[10], $ids[11]], $viewer); // 데우기 — 한 번만 읽는 규칙·등급 메모를 채운다 (잠금·일반 상품 하나씩)
            $few = $count(array_slice($ids, 0, 2), $viewer);
            $many = $count(array_slice($ids, 0, 10), $viewer);
            $this->assertGreaterThan(0, $few, "{$label}: 견적이 실제로 조회한다");
            $this->assertLessThanOrEqual($few, $many, "{$label}: 상품 2개 {$few}쿼리 vs 10개 {$many}쿼리 — 상품 수에 따라 늘면 N+1");
        }
    }

    /**
     * 비회원 견적은 타임세일가와 기획전 「기본」 줄 할인만 담고 등급 할인은 넣지 않는다 — 세일 상품 8,000(배지 timesale),
     * 기획전 상품 기본 10% → 9,000(골드 줄 20% 무시, 배지 exhibition), 일반 상품 10,000(배지 없음). 같은 상품을 골드 회원이 보면
     * 등급 줄·등급 할인이 들어가 값이 달라진다(대조).
     *
     * @scenario case=price_quote_guest_timesale_and_exhibition_base
     *
     * @effects price_quote_guest_timesale_and_exhibition_base
     *
     * @return void 반환값 없음
     */
    public function test_guest_quote_has_timesale_and_exhibition_base_only(): void
    {
        MemberGrade::query()->delete();
        MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);
        GradeDiscountRule::create(['grade_id' => $gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $make = fn () => ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $saleProduct = $make();
        $exhibitionProduct = $make();
        $plain = $make();
        $sale = TimeSale::create([
            'name' => ['ko' => '진행 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $saleProduct->id, 'sale_price' => 8000]);
        $exhibition = ExhibitionFactory::new()->create();
        $section = ExhibitionSectionFactory::new()->products()->create(['exhibition_id' => $exhibition->id]);
        ExhibitionProduct::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'product_id' => $exhibitionProduct->id, 'sort_order' => 0]);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => null, 'is_active' => true,
            'rates' => [['grade_id' => null, 'rate' => 10], ['grade_id' => $gold->id, 'rate' => 20]], 'period_mode' => 'follow']);
        $member = User::factory()->create();
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        app(MemberGradeService::class)->forget();

        $quote = function (?int $viewer) use ($saleProduct, $exhibitionProduct, $plain): array {
            $products = Product::query()->whereIn('id', [$saleProduct->id, $exhibitionProduct->id, $plain->id])->get()->keyBy('id');
            app(PriceQuoteService::class)->attach($products->values(), $viewer);

            return $products->map(fn (Product $p) => [
                (int) $p->price_quote['sale_price'],
                array_column($p->price_quote['sale_badges'], 'type'),
            ])->all();
        };

        $guest = $quote(null);
        $this->assertSame([8000, ['timesale']], $guest[$saleProduct->id], '비회원: 타임세일가');
        $this->assertSame([9000, ['exhibition']], $guest[$exhibitionProduct->id], '비회원: 기획전 기본 줄 10%');
        $this->assertSame([10000, []], $guest[$plain->id], '비회원: 등급 할인 없음');

        $goldQuote = $quote((int) $member->id);
        $this->assertNotSame($guest[$exhibitionProduct->id], $goldQuote[$exhibitionProduct->id], '골드 회원은 기획전 골드 줄·등급 할인이 들어간다');
        $this->assertNotSame($guest[$plain->id], $goldQuote[$plain->id], '골드 회원은 등급 할인이 들어간다');
    }

    /**
     * 끝나는 시각이 있는 배지는 응답 순간의 서버 시각을 함께 싣는다 — 상품 카드가 기기 시계가 아니라 서버 시각으로 남은 시간을 센다(15차).
     *
     * @scenario case=price_quote_badge_server_time
     *
     * @effects price_quote_badge_server_time
     *
     * @return void 반환값 없음
     */
    public function test_timesale_badge_carries_server_time(): void
    {
        $this->travelTo(now()->startOfSecond());
        $product = ProductFactory::new()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $sale = TimeSale::create([
            'name' => ['ko' => '진행 세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
            'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale',
        ]);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 8000]);

        $products = Product::query()->whereKey($product->id)->get();
        app(PriceQuoteService::class)->attach($products, null);
        $badge = $products->first()->price_quote['sale_badges'][0];

        $this->assertSame('timesale', $badge['type']);
        $this->assertNotNull($badge['ends_at']);
        $this->assertSame(now()->toIso8601String(), $badge['server_time']);
    }
}
