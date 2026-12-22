<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\TimeSale;

use App\Enums\PermissionType;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ExhibitionSectionFactory;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionDiscountService;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 기획전 할인 저장 — 권한 `exhibitions.discount` 가 있어야 저장, 없으면 읽기 전용.
 * 계산 반영 — 여러 구역/기획전이면 고객에게 유리한 하나(D32), 비공개 기획전은 무효.
 */
class ExhibitionDiscountTest extends ModuleTestCase
{
    /**
     * 기획전 할인은 할인 권한이 있을 때만 저장되고(빈 율은 버림), 폼 데이터에 편집 가능 여부가 실리며, null 을 보내면 지워지는지 확인한다.
     *
     * @scenario case=discount_saved_only_with_permission_and_cleared_with_null
     *
     * @effects discount_saved_only_with_permission_and_cleared_with_null
     *
     * @return void 반환값 없음
     */
    public function test_discount_saved_only_with_permission_and_cleared_with_null(): void
    {
        $exhibition = ExhibitionFactory::new()->create();
        $service = app(ExhibitionDiscountService::class);
        $payload = ['discount' => ['is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10], ['rate' => '']], 'period_mode' => 'follow']];

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.exhibitions.update']));
        $service->saveFromPayload($exhibition, $payload, []);
        $this->assertSame(0, ExhibitionDiscount::count(), '권한이 없으면 건드리지 않는다');

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.exhibitions.update', 'sirsoft-ecommerce.exhibitions.discount']));
        $service->saveFromPayload($exhibition, $payload, []);
        $row = ExhibitionDiscount::first();
        $this->assertEquals([['grade_id' => null, 'rate' => 10]], $row->rates, '빈 율은 버린다');
        $this->assertSame('follow', $row->period_mode);

        $form = $service->forForm((int) $exhibition->id);
        $this->assertTrue($form['can_edit']);
        $this->assertSame(10, (int) $form['base']['rates'][0]['rate']);

        $service->saveFromPayload($exhibition, ['discount' => null], []);
        $this->assertSame(0, ExhibitionDiscount::count());
    }

    /**
     * 기획전을 지우면 할인 행을 DB CASCADE 에 맡기지 않고 먼저 지운다 — 할인 테이블에 대한 DELETE 문이 실제로 나간다.
     *
     * @scenario case=discount_rows_deleted_explicitly_with_exhibition
     *
     * @effects discount_rows_deleted_explicitly_with_exhibition
     *
     * @return void 반환값 없음
     */
    public function test_discount_rows_deleted_explicitly_with_exhibition(): void
    {
        $exhibition = ExhibitionFactory::new()->create();
        $section = ExhibitionSectionFactory::new()->create(['exhibition_id' => $exhibition->id]);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => null, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10]], 'period_mode' => 'follow']);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 5]], 'period_mode' => 'follow']);
        $table = (new ExhibitionDiscount)->getTable();
        $deletes = [];
        DB::listen(function ($query) use (&$deletes, $table) {
            if (preg_match('/^delete from [`"]?[a-z0-9_]*'.preg_quote($table, '/').'[`"]?/i', $query->sql)) {
                $deletes[] = $query->sql;
            }
        });

        $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.exhibitions.delete']));
        app(ExhibitionService::class)->delete($exhibition->fresh());

        $this->assertNotEmpty($deletes, '할인 행을 명시적으로 지운다');
        $this->assertSame(0, ExhibitionDiscount::query()->where('exhibition_id', $exhibition->id)->count());
    }

    /**
     * 공개 기획전 상세의 머리 배지 값 `discount_badge_rate` 가 보는 사람에게 적용되는 표의 최댓값(묶음 덮어쓰기 포함)이고, 할인이 꺼졌거나 기간 밖이면 null 인지 확인한다 (V17).
     *
     * @scenario case=public_detail_discount_badge_rate_per_viewer
     *
     * @effects public_detail_discount_badge_rate_per_viewer
     *
     * @return void 반환값 없음
     */
    public function test_public_detail_discount_badge_rate_per_viewer(): void
    {
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $exhibition = ExhibitionFactory::new()->create();
        $section = ExhibitionSectionFactory::new()->create(['exhibition_id' => $exhibition->id]);
        // 기본 표: 비회원·표에 없는 등급 10%, 골드 15% / 묶음 덮어쓰기: 기본 12%, 골드 20%
        $base = ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => null, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10], ['grade_id' => $gold->id, 'rate' => 15]], 'period_mode' => 'follow']);
        $over = ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 12], ['grade_id' => $gold->id, 'rate' => 20]], 'period_mode' => 'follow']);
        $url = '/api/modules/sirsoft-ecommerce/exhibitions/'.$exhibition->slug;

        $this->getJson($url)->assertOk()->assertJsonPath('data.discount_badge_rate', 12);
        $member = User::factory()->create();
        $permission = Permission::firstOrCreate(['identifier' => 'sirsoft-ecommerce.user-products.read'], ['name' => ['ko' => 'user-products.read'], 'type' => PermissionType::User]);
        $role = Role::firstOrCreate(['identifier' => 'user'], ['name' => ['ko' => 'user'], 'is_active' => true]);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $member->roles()->syncWithoutDetaching([$role->id]);
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $this->actingAs($member)->getJson($url)->assertOk()->assertJsonPath('data.discount_badge_rate', 20);

        // 덮어쓰기 기간 밖 → 기본 표만, 전부 꺼짐 → null
        $over->update(['period_mode' => 'custom', 'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(6)]);
        $this->actingAs($member)->getJson($url)->assertOk()->assertJsonPath('data.discount_badge_rate', 15);
        $base->update(['is_active' => false]);
        $this->actingAs($member)->getJson($url)->assertOk()->assertJsonPath('data.discount_badge_rate', null);
    }

    /**
     * 공개 기획전 상세의 상품 묶음 구역마다 `discount_rate` 가 할인 엔진과 같은 표 선택(구역 덮어쓰기, 없으면 기획전 기본)으로
     * 보는 사람 기준 할인율을 싣고, 덮어쓰기 표가 꺼졌으면 기본 표로 내려가지 않고 null 인지 확인한다 (V17 「묶음 제목 옆 그 묶음 할인 안내」).
     *
     * @scenario case=public_detail_section_discount_rate
     *
     * @effects public_detail_section_discount_rate
     *
     * @return void 반환값 없음
     */
    public function test_public_detail_section_discount_rate(): void
    {
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
        $exhibition = ExhibitionFactory::new()->create();
        $sections = [];
        foreach (['override', 'base', 'off'] as $i => $name) {
            $sections[$name] = ExhibitionSectionFactory::new()->products()->create(['exhibition_id' => $exhibition->id, 'sort_order' => $i]);
            $product = Product::factory()->onSale()->create();
            ExhibitionProduct::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $sections[$name]->id, 'product_id' => $product->id, 'sort_order' => 0]);
        }
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => null, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10]], 'period_mode' => 'follow']);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $sections['override']->id, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 20]], 'period_mode' => 'follow']);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $sections['off']->id, 'is_active' => false, 'rates' => [['grade_id' => null, 'rate' => 30]], 'period_mode' => 'follow']);

        $rates = collect($this->getJson('/api/modules/sirsoft-ecommerce/exhibitions/'.$exhibition->slug)->assertOk()->json('data.sections'))
            ->mapWithKeys(fn (array $section) => [$section['id'] => array_key_exists('discount_rate', $section) ? $section['discount_rate'] : 'missing']);

        $this->assertSame(20, $rates[$sections['override']->id]);
        $this->assertSame(10, $rates[$sections['base']->id]);
        $this->assertNull($rates[$sections['off']->id]);
    }

    /**
     * 기획전 상품 묶음 구역을 하나 만들고 상품을 넣는다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  array<int, Product>  $products  넣을 상품
     * @return int 구역 ID
     */
    private function sectionWith(int $exhibitionId, array $products): int
    {
        $section = ExhibitionSectionFactory::new()->products()->create(['exhibition_id' => $exhibitionId]);
        foreach ($products as $i => $product) {
            ExhibitionProduct::query()->create(['exhibition_id' => $exhibitionId, 'exhibition_section_id' => $section->id, 'product_id' => $product->id, 'sort_order' => $i]);
        }

        return (int) $section->id;
    }

    /**
     * 기획전 할인 표(기본 줄 율 하나)를 만든다.
     *
     * @param  int  $exhibitionId  기획전 ID
     * @param  int|null  $sectionId  구역 ID (null = 기획전 기본)
     * @param  int  $rate  기본 줄 율
     * @return ExhibitionDiscount 할인
     */
    private function discountRow(int $exhibitionId, ?int $sectionId, int $rate): ExhibitionDiscount
    {
        return ExhibitionDiscount::create(['exhibition_id' => $exhibitionId, 'exhibition_section_id' => $sectionId, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => $rate]], 'period_mode' => 'follow']);
    }

    /**
     * 비회원 견적 판매가를 상품별로 구한다.
     *
     * @param  array<int, Product>  $products  상품
     * @return array<int, int> 상품 ID => 견적 판매가
     */
    private function guestQuotedPrices(array $products): array
    {
        $fresh = Product::query()->whereIn('id', array_map(fn (Product $p) => $p->id, $products))->get();
        app(PriceQuoteService::class)->attach($fresh, null);

        return $fresh->mapWithKeys(fn (Product $p) => [$p->id => (int) ($p->price_quote['sale_price'] ?? -1)])->all();
    }

    /**
     * 한 상품이 여러 구역(덮어쓰기 15% 구역 + 덮어쓰기 없는 구역 = 기획전 기본 10%)에 있으면 15%, 여러 기획전(10%·25%)에 있으면
     * 25% — 후보는 상품마다 하나이고 고객에게 유리한 쪽이다 (D32). 판매가 10,000원 기준.
     *
     * @scenario case=exhibition_discount_multi_section_and_exhibition_max
     *
     * @effects exhibition_discount_multi_section_and_exhibition_max
     *
     * @return void 반환값 없음
     */
    public function test_multiple_sections_and_exhibitions_take_the_largest_rate(): void
    {
        $twoSections = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $twoExhibitions = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $first = ExhibitionFactory::new()->create();
        $second = ExhibitionFactory::new()->create();
        $this->discountRow($first->id, null, 10);
        $override = $this->sectionWith($first->id, [$twoSections]);
        $this->sectionWith($first->id, [$twoSections, $twoExhibitions]);
        $this->discountRow($first->id, $override, 15);
        $this->discountRow($second->id, null, 25);
        $this->sectionWith($second->id, [$twoExhibitions]);

        $prices = $this->guestQuotedPrices([$twoSections, $twoExhibitions]);

        $this->assertSame(8500, $prices[$twoSections->id], '여러 구역: 덮어쓰기 15% 가 기본 10% 보다 크다');
        $this->assertSame(7500, $prices[$twoExhibitions->id], '여러 기획전: 25% 가 10% 보다 크다');
    }

    /**
     * 비공개 기획전(is_visible=false)의 할인은 진행 중·할인 켜짐이어도 무효다 — 상품이 공개 기획전(10%)과 비공개 기획전(30%)에
     * 함께 있으면 10%(9,000원)만 붙고, 그 기획전을 공개로 바꾸면 30%(7,000원)가 붙는다(대조).
     *
     * @scenario case=exhibition_discount_hidden_exhibition_ignored
     *
     * @effects exhibition_discount_hidden_exhibition_ignored
     *
     * @return void 반환값 없음
     */
    public function test_hidden_exhibition_discount_is_not_applied(): void
    {
        $product = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $visible = ExhibitionFactory::new()->create();
        $hidden = ExhibitionFactory::new()->create(['is_visible' => false]);
        $this->discountRow($visible->id, null, 10);
        $this->sectionWith($visible->id, [$product]);
        $this->discountRow($hidden->id, null, 30);
        $this->sectionWith($hidden->id, [$product]);

        $this->assertSame(9000, $this->guestQuotedPrices([$product])[$product->id], '비공개 기획전 30% 는 무효');

        $hidden->update(['is_visible' => true]);
        $this->assertSame(7000, $this->guestQuotedPrices([$product])[$product->id], '공개로 바꾸면 30% 가 붙는다');
    }

    /**
     * 「기간 따름」(period_mode=follow) 할인은 기획전 기간을 그대로 쓴다 — 진행 중 기획전이면 10%(9,000원)가 붙고 배지 종료 시각이
     * 기획전 종료 시각이며, 시작 전·종료 뒤 기획전이면 붙지 않는다(10,000원). 종료 뒤에도 보이는 기획전(show_ended) 상세의
     * 할인 배지도 null 이다(계획 8절 ExhibitionDiscountTest 「기간 따름」).
     *
     * @scenario case=follow_period_discount_applies_only_within_exhibition_period
     *
     * @effects follow_period_discount_applies_only_within_exhibition_period
     *
     * @return void 반환값 없음
     */
    public function test_follow_period_discount_applies_only_within_exhibition_period(): void
    {
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
        $ongoingProduct = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $scheduledProduct = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $endedProduct = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $ongoing = ExhibitionFactory::new()->create();
        $scheduled = ExhibitionFactory::new()->scheduled()->create();
        $ended = ExhibitionFactory::new()->ended()->create();
        foreach ([[$ongoing, $ongoingProduct], [$scheduled, $scheduledProduct], [$ended, $endedProduct]] as [$exhibition, $product]) {
            $row = $this->discountRow($exhibition->id, null, 10);
            $this->assertSame('follow', $row->period_mode);
            // 할인 줄에 남은 옛 직접 기간은 무시한다 — 시작·종료 모두 기획전 시각이다. 가격은 진행 중 기획전만 읽는 조회가
            // 한 번 더 막으므로, 시작 시각이 되돌아가도 가격만으로는 드러나지 않아 기간 판정을 직접 본다.
            $row->update(['starts_at' => now()->subYear(), 'ends_at' => now()->addYear()]);
            $row = $row->fresh(['exhibition']);
            $this->assertTrue($exhibition->fresh()->starts_at->equalTo($row->effectiveStartsAt()), '따름 할인의 시작 = 기획전 시작');
            $this->assertTrue($exhibition->fresh()->ends_at->equalTo($row->effectiveEndsAt()), '따름 할인의 끝 = 기획전 끝');
            $this->assertSame($exhibition->is($ongoing), $row->isActiveAt(now()), '기획전 기간 안에서만 켜진다');
            $this->sectionWith($exhibition->id, [$product]);
        }

        $prices = $this->guestQuotedPrices([$ongoingProduct, $scheduledProduct, $endedProduct]);
        $this->assertSame(9000, $prices[$ongoingProduct->id], '기획전 기간 안: 10% 적용');
        $this->assertSame(10000, $prices[$scheduledProduct->id], '기획전 시작 전: 적용 안 됨');
        $this->assertSame(10000, $prices[$endedProduct->id], '기획전 종료 뒤: 적용 안 됨');

        $quoted = Product::query()->whereKey($ongoingProduct->id)->get();
        app(PriceQuoteService::class)->attach($quoted, null);
        $badge = collect($quoted->first()->price_quote['sale_badges'] ?? [])->firstWhere('type', 'exhibition');
        $this->assertNotNull($badge['ends_at'] ?? null, '따름 할인의 종료 시각은 기획전 종료 시각');
        $this->assertSame($ongoing->ends_at->getTimestamp(), Carbon::parse($badge['ends_at'])->getTimestamp());

        $this->getJson('/api/modules/sirsoft-ecommerce/exhibitions/'.$ended->slug)
            ->assertOk()
            ->assertJsonPath('data.discount_badge_rate', null);
    }

    /**
     * 「등급가 보여주기」를 끄면 기획전 상세의 머리 배지와 묶음 할인율이 등급 회원에게도 비회원 기준으로 나온다 — 상품 카드 가격과 같은 기준이다.
     *
     * @scenario case=exhibition_rates_follow_guest_when_grade_price_hidden
     *
     * @effects exhibition_rates_follow_guest_when_grade_price_hidden
     *
     * @return void 반환값 없음
     */
    public function test_public_detail_rates_are_guest_rates_when_grade_price_is_hidden(): void
    {
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $exhibition = ExhibitionFactory::new()->create();
        $this->sectionWith($exhibition->id, [Product::factory()->onSale()->create()]);
        ExhibitionDiscount::create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => null, 'is_active' => true, 'rates' => [['grade_id' => null, 'rate' => 10], ['grade_id' => $gold->id, 'rate' => 15]], 'period_mode' => 'follow']);
        $member = User::factory()->create();
        $permission = Permission::firstOrCreate(['identifier' => 'sirsoft-ecommerce.user-products.read'], ['name' => ['ko' => 'user-products.read'], 'type' => PermissionType::User]);
        $role = Role::firstOrCreate(['identifier' => 'user'], ['name' => ['ko' => 'user'], 'is_active' => true]);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $member->roles()->syncWithoutDetaching([$role->id]);
        UserGrade::create(['user_id' => $member->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        $url = '/api/modules/sirsoft-ecommerce/exhibitions/'.$exhibition->slug;

        $settings = app(EcommerceSettingsService::class);
        foreach ([[true, 15], [false, 10]] as [$show, $rate]) {
            $settings->setSetting('member_grade.show_grade_price', $show);
            $this->actingAs($member)->getJson($url)->assertOk()
                ->assertJsonPath('data.discount_badge_rate', $rate)
                ->assertJsonPath('data.sections.0.discount_rate', $rate);
        }
    }
}
