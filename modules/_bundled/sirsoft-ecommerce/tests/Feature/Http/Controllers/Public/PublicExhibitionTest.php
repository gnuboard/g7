<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Public;

use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Models\Coupon;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCoupon;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionTab;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\TimeSale;
use Modules\Sirsoft\Ecommerce\Models\TimeSaleProduct;
use Modules\Sirsoft\Ecommerce\Services\Exhibition\ExhibitionContentCompiler;
use Modules\Sirsoft\Ecommerce\Services\ExhibitionService;
use Modules\Sirsoft\Ecommerce\Services\ProductService;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon\AutoIssue\Concerns\CreatesAutoIssueCoupons;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 사용자 기획전 API — 목록·상세·구역·이동 줄·더보기·쿠폰·조회수·스타일 파일·진행 중 조회
 *
 * @scenario-manifest tests/scenarios/exhibition-public.yaml
 */
class PublicExhibitionTest extends ModuleTestCase
{
    use CreatesAutoIssueCoupons;

    /** 공개 API 접두 */
    private const BASE = '/api/modules/sirsoft-ecommerce/exhibitions';

    /**
     * 비회원 역할 캐시를 비운다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        PermissionMiddleware::clearGuestRoleCache();
        Cache::flush();
    }

    /**
     * 상품 묶음 구역을 만들고 상품을 순서대로 넣는다.
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  array<int, Product>  $products  상품
     * @param  array<string, mixed>  $attrs  구역 속성
     * @return ExhibitionSection 구역
     */
    private function group(Exhibition $exhibition, array $products, array $attrs = []): ExhibitionSection
    {
        $section = ExhibitionSection::factory()->products()->create(['exhibition_id' => $exhibition->id] + $attrs);
        foreach (array_values($products) as $i => $product) {
            ExhibitionProduct::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'product_id' => $product->id, 'sort_order' => $i]);
        }

        return $section;
    }

    /**
     * 목록에는 진행 중·종료(표시)만, 진행 중 먼저 / 분류 필터 / 카드의 대표 상품 3개(판매중지·숨김 제외)
     *
     * @scenario case=list
     *
     * @effects exhibition_public_list
     *
     * @return void 반환값 없음
     */
    public function test_list_visibility_order_category_and_preview(): void
    {
        $sale = ExhibitionCategory::query()->create(['name' => ['ko' => '세일'], 'sort_order' => 0, 'is_active' => true]);
        $ongoing = Exhibition::factory()->create(['exhibition_category_id' => $sale->id, 'starts_at' => now()->subDays(2)]);
        $newer = Exhibition::factory()->create(['starts_at' => now()->subHour()]);
        $ended = Exhibition::factory()->ended()->create(['exhibition_category_id' => $sale->id]);
        Exhibition::factory()->scheduled()->create();
        Exhibition::factory()->hideAfterEnd()->create();
        Exhibition::factory()->hidden()->create();

        [$p1, $p2, $p3] = Product::factory()->count(3)->onSale()->create()->all();
        $suspended = Product::factory()->suspended()->create();
        $hidden = Product::factory()->hidden()->create();
        $this->group($ongoing, [$suspended, $p3, $hidden, $p1, $p2]);

        $res = $this->getJson(self::BASE)->assertOk();
        $this->assertSame([$newer->id, $ongoing->id, $ended->id], array_column($res->json('data.data'), 'id'));
        $card = collect($res->json('data.data'))->firstWhere('id', $ongoing->id);
        $this->assertSame([$p3->id, $p1->id, $p2->id], array_column($card['preview_products'], 'id'));
        $this->assertSame($ongoing->getLocalizedSubtitle(), $card['subtitle']);
        $this->assertSame([], collect($res->json('data.data'))->firstWhere('id', $newer->id)['preview_products']);
        $this->assertTrue(collect($res->json('data.data'))->firstWhere('id', $ended->id)['is_ended']);

        $this->assertSame([$ongoing->id, $ended->id], array_column($this->getJson(self::BASE.'?category_id='.$sale->id)->json('data.data'), 'id'));
        $this->assertSame([$sale->id], array_column($this->getJson('/api/modules/sirsoft-ecommerce/exhibition-categories')->json('data'), 'id'));
    }

    /**
     * 상세 404 4종(예정·노출 끔·종료 숨김·없는 주소)과 종료 표시 상세 200
     *
     * @scenario case=detail_404
     *
     * @effects exhibition_public_visibility
     *
     * @return void 반환값 없음
     */
    public function test_detail_visibility(): void
    {
        $this->getJson(self::BASE.'/'.Exhibition::factory()->scheduled()->create()->slug)->assertNotFound();
        $this->getJson(self::BASE.'/'.Exhibition::factory()->hidden()->create()->slug)->assertNotFound();
        $this->getJson(self::BASE.'/'.Exhibition::factory()->hideAfterEnd()->create()->slug)->assertNotFound();
        $this->getJson(self::BASE.'/no-such-slug')->assertNotFound();

        $ended = Exhibition::factory()->ended()->create();
        $this->getJson(self::BASE.'/'.$ended->slug)->assertOk()->assertJsonPath('data.status', 'ended');
    }

    /**
     * 공통 구역이 순서대로·종류별 모양, 보일 것 없는 구역 제외, 이동 줄(탭 없음), 더보기
     *
     * @scenario case=sections
     *
     * @effects exhibition_public_sections
     *
     * @return void 반환값 없음
     */
    public function test_sections_nav_and_more(): void
    {
        $exhibition = Exhibition::factory()->create();
        $products = Product::factory()->count(5)->onSale()->create()->all();
        $suspended = Product::factory()->suspended()->create();
        $soldOut = Product::factory()->soldOut()->create();

        $compiled = app(ExhibitionContentCompiler::class)->compile(['ko' => '<style>.a{color:red}</style><p class="a">본문</p>'], 'k1');
        ExhibitionSection::factory()->create(['exhibition_id' => $exhibition->id, 'type' => 'content', 'title' => null, 'sort_order' => 0, 'scope_key' => 'k1', 'content' => $compiled['content'], 'content_css' => $compiled['content_css']]);
        $best = $this->group($exhibition, [$products[0], $suspended, $products[1], $soldOut, $products[2]], ['sort_order' => 1, 'title' => ['ko' => 'BEST'], 'initial_count' => 2]);
        $this->group($exhibition, [], ['sort_order' => 2, 'title' => ['ko' => '빈 묶음']]);
        ExhibitionSection::factory()->content('<p></p>')->create(['exhibition_id' => $exhibition->id, 'sort_order' => 3]);
        $outer = $this->group($exhibition, [$products[3]], ['sort_order' => 4, 'title' => ['ko' => '아우터']]);
        $untitled = $this->group($exhibition, [$products[4]], ['sort_order' => 5, 'title' => null]);

        $data = $this->getJson(self::BASE.'/'.$exhibition->slug)->assertOk()->json('data');

        $this->assertSame(['content', 'products', 'products', 'products'], array_column($data['sections'], 'type'));
        $this->assertSame('gxs-k1', $data['sections'][0]['scope_class']);
        $this->assertStringContainsString('gx-a', $data['sections'][0]['html']);
        $this->assertSame($best->id, $data['sections'][1]['id']);
        $this->assertSame(4, $data['sections'][1]['products_count']);
        $this->assertSame([$products[0]->id, $products[1]->id], array_column($data['sections'][1]['products'], 'id'));
        $this->assertTrue($data['sections'][1]['has_more']);
        $this->assertSame([], $data['tabs']);
        $this->assertSame(['show' => true, 'before_index' => 1, 'items' => [
            ['section_id' => $best->id, 'title' => 'BEST'],
            ['section_id' => $outer->id, 'title' => '아우터'],
        ]], $data['nav']);
        $this->assertNotNull($data['stylesheet_url']);
        $this->assertStringContainsString('/style.css?v=', $data['stylesheet_url']);

        $more = $this->getJson(self::BASE.'/'.$exhibition->slug.'/sections/'.$best->id.'/products?offset=2&limit=20')->assertOk()->json('data');
        $this->assertSame([$soldOut->id, $products[2]->id], array_column($more['products'], 'id'));
        $this->assertFalse($more['has_more']);

        $this->getJson(self::BASE.'/'.$exhibition->slug.'/sections/'.$best->id.'/products?limit=61')->assertStatus(422);
        $other = Exhibition::factory()->create();
        $this->getJson(self::BASE.'/'.$other->slug.'/sections/'.$best->id.'/products')->assertNotFound();
        $this->getJson(self::BASE.'/'.$exhibition->slug.'/sections/'.$data['sections'][0]['id'].'/products')->assertNotFound();
        $this->assertNotNull($untitled);
    }

    /**
     * 탭 있는 상세 — 공통 + 첫 탭, ?tab= 으로 다른 탭, 없는 탭은 첫 탭, 탭 구역 API, 이동 줄은 탭 구역 기준
     *
     * @scenario case=tabs
     *
     * @effects exhibition_public_sections
     *
     * @return void 반환값 없음
     */
    public function test_tabs(): void
    {
        $exhibition = Exhibition::factory()->create();
        $men = ExhibitionTab::query()->create(['exhibition_id' => $exhibition->id, 'name' => ['ko' => '남성'], 'sort_order' => 0]);
        $women = ExhibitionTab::query()->create(['exhibition_id' => $exhibition->id, 'name' => ['ko' => '여성'], 'sort_order' => 1]);
        $p = Product::factory()->onSale()->create();
        ExhibitionSection::factory()->content('<p>공통</p>')->create(['exhibition_id' => $exhibition->id, 'sort_order' => 0]);
        $m1 = $this->group($exhibition, [$p], ['exhibition_tab_id' => $men->id, 'title' => ['ko' => 'BEST']]);
        $w1 = $this->group($exhibition, [$p], ['exhibition_tab_id' => $women->id, 'title' => ['ko' => '코트']]);

        $data = $this->getJson(self::BASE.'/'.$exhibition->slug)->json('data');
        $this->assertSame([['id' => $men->id, 'name' => '남성'], ['id' => $women->id, 'name' => '여성']], $data['tabs']);
        $this->assertSame($men->id, $data['active_tab_id']);
        $this->assertCount(1, $data['sections']);
        $this->assertSame([$m1->id], array_column($data['tab_sections'], 'id'));
        $this->assertSame(['show' => true, 'before_index' => null, 'items' => [['section_id' => $m1->id, 'title' => 'BEST']]], $data['nav']);

        $this->assertSame($women->id, $this->getJson(self::BASE.'/'.$exhibition->slug.'?tab='.$women->id)->json('data.active_tab_id'));
        $this->assertSame($men->id, $this->getJson(self::BASE.'/'.$exhibition->slug.'?tab=999999')->json('data.active_tab_id'));

        $tab = $this->getJson(self::BASE.'/'.$exhibition->slug.'/tabs/'.$women->id.'/sections')->assertOk()->json('data');
        $this->assertSame([$w1->id], array_column($tab['tab_sections'], 'id'));
        $this->getJson(self::BASE.'/'.$exhibition->slug.'/tabs/999999/sections')->assertNotFound();
    }

    /**
     * 쿠폰 구역 — 지금 받을 수 있는 다운로드 쿠폰만, 회원은 받은 여부, 받을 쿠폰이 없으면 구역이 빠짐
     *
     * @scenario case=coupons
     *
     * @effects exhibition_public_coupons
     *
     * @return void 반환값 없음
     */
    public function test_coupon_section(): void
    {
        $exhibition = Exhibition::factory()->create();
        $ok = $this->makeDownloadCoupon();
        $stopped = $this->makeDownloadCoupon(['issue_status' => 'stopped']);
        $section = ExhibitionSection::factory()->coupons()->create(['exhibition_id' => $exhibition->id]);
        foreach ([$stopped, $ok] as $i => $coupon) {
            ExhibitionCoupon::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'coupon_id' => $coupon->id, 'sort_order' => $i]);
        }

        $guest = $this->getJson(self::BASE.'/'.$exhibition->slug)->json('data.sections.0');
        $this->assertSame('coupons', $guest['type']);
        $this->assertSame([$ok->id], array_column($guest['coupons'], 'coupon_id'));
        $this->assertArrayNotHasKey('is_downloaded', $guest['coupons'][0]);

        $member = $this->createUser();
        $this->assertFalse($this->actingAs($member)->getJson(self::BASE.'/'.$exhibition->slug)->json('data.sections.0.coupons.0.is_downloaded'));

        Coupon::query()->whereKey($ok->id)->update(['issue_status' => 'stopped']);
        $this->assertSame([], $this->getJson(self::BASE.'/'.$exhibition->slug)->json('data.sections'));
    }

    /**
     * 조회수 — 첫 조회 +1, 같은 방문자 재조회 그대로, 다른 회원 +1, 봇은 그대로, 탭·더보기·스타일 호출은 그대로, 수정 시각 불변
     *
     * @scenario case=view_count
     *
     * @effects exhibition_view_counted
     *
     * @return void 반환값 없음
     */
    public function test_view_count(): void
    {
        $exhibition = Exhibition::factory()->create(['updated_at' => now()->subDay()]);
        $updatedAt = $exhibition->fresh()->updated_at->toIso8601String();
        $url = self::BASE.'/'.$exhibition->slug;

        $this->getJson($url)->assertOk();
        $this->getJson($url)->assertOk();
        $this->assertSame(1, $exhibition->fresh()->view_count);

        $this->actingAs($this->createUser())->getJson($url)->assertOk();
        $this->assertSame(2, $exhibition->fresh()->view_count);

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->getJson($url)->assertOk();
        $this->getJson($url.'/style.css')->assertOk();
        $this->assertSame(2, $exhibition->fresh()->view_count);
        $this->assertSame($updatedAt, $exhibition->fresh()->updated_at->toIso8601String());
    }

    /**
     * 스타일 파일 — text/css·nosniff, 로케일별 가둔 스타일, 없으면 빈 본문 200, 보이지 않는 기획전 404
     *
     * @scenario case=stylesheet
     *
     * @effects exhibition_stylesheet_served
     *
     * @return void 반환값 없음
     */
    public function test_stylesheet(): void
    {
        $exhibition = Exhibition::factory()->create();
        $compiled = app(ExhibitionContentCompiler::class)->compile(['ko' => '<style>.a{color:red}</style><p>ko</p>', 'en' => '<style>.a{color:blue}</style><p>en</p>'], 'k9');
        ExhibitionSection::factory()->create(['exhibition_id' => $exhibition->id, 'type' => 'content', 'title' => null, 'scope_key' => 'k9', 'content' => $compiled['content'], 'content_css' => $compiled['content_css']]);

        $ko = $this->get(self::BASE.'/'.$exhibition->slug.'/style.css?locale=ko&v=1')->assertOk();
        $this->assertStringStartsWith('text/css', (string) $ko->headers->get('Content-Type'));
        $this->assertSame('nosniff', $ko->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('.gxs-k9 .gx-a', $ko->getContent());
        $this->assertStringContainsString('red', $ko->getContent());
        $this->assertStringContainsString('blue', $this->get(self::BASE.'/'.$exhibition->slug.'/style.css?locale=en')->getContent());

        $plain = Exhibition::factory()->create();
        $this->assertSame('', $this->get(self::BASE.'/'.$plain->slug.'/style.css')->assertOk()->getContent());
        $this->assertNull($this->getJson(self::BASE.'/'.$plain->slug)->json('data.stylesheet_url'));

        $this->get(self::BASE.'/'.Exhibition::factory()->hidden()->create()->slug.'/style.css')->assertNotFound();
    }

    /**
     * 진행 중 기획전 조회 — 노출 켠 진행 중만, 예정·종료(표시 포함)·노출 끔 제외, 두 기획전이면 둘 다
     *
     * @scenario case=ongoing_lookup
     *
     * @effects exhibition_ongoing_lookup
     *
     * @return void 반환값 없음
     */
    public function test_ongoing_for(): void
    {
        $p = Product::factory()->create();
        $a = Exhibition::factory()->create();
        $b = Exhibition::factory()->create();
        $scheduled = Exhibition::factory()->scheduled()->create();
        $ended = Exhibition::factory()->ended()->create();
        $hidden = Exhibition::factory()->hidden()->create();
        foreach ([$a, $b, $scheduled, $ended, $hidden] as $exhibition) {
            $this->group($exhibition, [$p]);
        }

        $this->assertSame([$p->id => [$a->id, $b->id]], app(ExhibitionService::class)->ongoingFor([$p->id]));
    }

    /**
     * 기획전 이미지 행을 만든다 (파일 없이 행만 — 응답 주소 비교용).
     *
     * @param  Exhibition  $exhibition  기획전
     * @param  string  $collection  자리 (banner_pc·section_pc 등)
     * @param  ExhibitionSection|null  $section  이미지 구역 (구역 이미지일 때)
     * @return ExhibitionImage 이미지
     */
    private function image(Exhibition $exhibition, string $collection, ?ExhibitionSection $section = null): ExhibitionImage
    {
        return ExhibitionImage::query()->create([
            'exhibition_id' => $exhibition->id,
            'exhibition_section_id' => $section?->id,
            'section_key' => $section !== null ? (string) $section->id : null,
            'original_filename' => $collection.'.jpg',
            'stored_filename' => Str::uuid().'.jpg',
            'disk' => 'local',
            'path' => 'exhibition/test/'.Str::uuid().'.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
            'collection' => $collection,
        ]);
    }

    /**
     * 상세의 배너 — PC·모바일 주소, 모바일 배너가 없으면 모바일 주소는 PC 것
     *
     * @scenario case=banner
     *
     * @effects exhibition_public_banner
     *
     * @return void 반환값 없음
     */
    public function test_banner_urls(): void
    {
        $both = Exhibition::factory()->create();
        $pc = $this->image($both, 'banner_pc');
        $mobile = $this->image($both, 'banner_mobile');

        $data = $this->getJson(self::BASE.'/'.$both->slug)->assertOk()->json('data');
        $this->assertSame($pc->download_url, $data['banner_pc_url']);
        $this->assertSame($mobile->download_url, $data['banner_mobile_url']);
        $this->assertNotSame($data['banner_pc_url'], $data['banner_mobile_url']);

        $pcOnly = Exhibition::factory()->create();
        $only = $this->image($pcOnly, 'banner_pc');

        $data = $this->getJson(self::BASE.'/'.$pcOnly->slug)->assertOk()->json('data');
        $this->assertSame($only->download_url, $data['banner_pc_url']);
        $this->assertSame($only->download_url, $data['banner_mobile_url']);
    }

    /**
     * 이미지 구역 응답 모양 — 주소 2개(모바일 없으면 PC 것)와 링크·새 창 여부
     *
     * @scenario case=image_section
     *
     * @effects exhibition_public_sections
     *
     * @return void 반환값 없음
     */
    public function test_image_section_shape(): void
    {
        $exhibition = Exhibition::factory()->create();
        $linked = ExhibitionSection::factory()->image()->create(['exhibition_id' => $exhibition->id, 'sort_order' => 0, 'link_url' => '/shop/products', 'link_new_window' => true]);
        $plain = ExhibitionSection::factory()->image()->create(['exhibition_id' => $exhibition->id, 'sort_order' => 1]);
        $pc = $this->image($exhibition, 'section_pc', $linked);
        $mobile = $this->image($exhibition, 'section_mobile', $linked);
        $plainPc = $this->image($exhibition, 'section_pc', $plain);

        $sections = $this->getJson(self::BASE.'/'.$exhibition->slug)->assertOk()->json('data.sections');

        $this->assertSame([
            'id' => $linked->id,
            'type' => 'image',
            'image_pc_url' => $pc->download_url,
            'image_mobile_url' => $mobile->download_url,
            'link_url' => '/shop/products',
            'link_new_window' => true,
        ], $sections[0]);
        $this->assertSame([
            'id' => $plain->id,
            'type' => 'image',
            'image_pc_url' => $plainPc->download_url,
            'image_mobile_url' => $plainPc->download_url,
            'link_url' => null,
            'link_new_window' => false,
        ], $sections[1]);
    }

    /**
     * 이동 줄 — 탭이 없고 제목 있는 묶음이 1개 이하면 그리지 않는다(제목 없는 묶음은 항목에서 빠짐)
     *
     * @scenario case=nav_hidden
     *
     * @effects exhibition_public_sections
     *
     * @return void 반환값 없음
     */
    public function test_nav_hidden_with_one_titled_group(): void
    {
        $exhibition = Exhibition::factory()->create();
        $p = Product::factory()->onSale()->create();
        ExhibitionSection::factory()->content('<p>머리</p>')->create(['exhibition_id' => $exhibition->id, 'sort_order' => 0]);
        $titled = $this->group($exhibition, [$p], ['sort_order' => 1, 'title' => ['ko' => 'BEST']]);
        $this->group($exhibition, [$p], ['sort_order' => 2, 'title' => null]);

        $data = $this->getJson(self::BASE.'/'.$exhibition->slug)->assertOk()->json('data');

        $this->assertSame([], $data['tabs']);
        $this->assertCount(3, $data['sections']);
        $this->assertSame(['show' => false, 'before_index' => 1, 'items' => [['section_id' => $titled->id, 'title' => 'BEST']]], $data['nav']);
    }

    /**
     * 쿠폰 구역의 쿠폰은 저장한 순서대로 나온다
     *
     * @scenario case=coupon_order
     *
     * @effects exhibition_public_coupons
     *
     * @return void 반환값 없음
     */
    public function test_coupon_section_keeps_saved_order(): void
    {
        $exhibition = Exhibition::factory()->create();
        [$a, $b, $c] = [$this->makeDownloadCoupon(), $this->makeDownloadCoupon(), $this->makeDownloadCoupon()];
        $section = ExhibitionSection::factory()->coupons()->create(['exhibition_id' => $exhibition->id]);
        foreach ([$c, $a, $b] as $i => $coupon) {
            ExhibitionCoupon::query()->create(['exhibition_id' => $exhibition->id, 'exhibition_section_id' => $section->id, 'coupon_id' => $coupon->id, 'sort_order' => $i]);
        }

        $coupons = $this->getJson(self::BASE.'/'.$exhibition->slug)->assertOk()->json('data.sections.0.coupons');

        $this->assertSame([$c->id, $a->id, $b->id], array_column($coupons, 'coupon_id'));
    }

    /**
     * 탭 구역 API 와 더보기 API 는 조회수를 올리지 않는다
     *
     * @scenario case=view_count_side_calls
     *
     * @effects exhibition_view_counted
     *
     * @return void 반환값 없음
     */
    public function test_tab_and_more_calls_do_not_count_views(): void
    {
        $exhibition = Exhibition::factory()->create();
        $tab = ExhibitionTab::query()->create(['exhibition_id' => $exhibition->id, 'name' => ['ko' => '남성'], 'sort_order' => 0]);
        $group = $this->group($exhibition, Product::factory()->count(3)->onSale()->create()->all(), ['exhibition_tab_id' => $tab->id, 'initial_count' => 1]);

        $this->getJson(self::BASE.'/'.$exhibition->slug.'/tabs/'.$tab->id.'/sections')->assertOk();
        $this->getJson(self::BASE.'/'.$exhibition->slug.'/sections/'.$group->id.'/products?offset=1&limit=2')->assertOk();
        $this->assertSame(0, $exhibition->fresh()->view_count);

        $this->getJson(self::BASE.'/'.$exhibition->slug)->assertOk();
        $this->getJson(self::BASE.'/'.$exhibition->slug.'/tabs/'.$tab->id.'/sections')->assertOk();
        $this->getJson(self::BASE.'/'.$exhibition->slug.'/sections/'.$group->id.'/products?offset=1&limit=2')->assertOk();
        $this->assertSame(1, $exhibition->fresh()->view_count);
    }

    /**
     * 스타일 파일 캐시 머리글(v 있으면 1년·immutable, 없으면 5분), 스타일이 바뀌는 수정만 style_version +1 과 주소의 v 를 바꾼다
     *
     * @scenario case=stylesheet_version
     *
     * @effects exhibition_stylesheet_served
     *
     * @return void 반환값 없음
     */
    public function test_stylesheet_cache_and_version(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.exhibitions.create', 'sirsoft-ecommerce.exhibitions.update']);
        $save = fn (string $method, string $url, string $title, string $html, ?int $sectionId = null) => $this->actingAs($admin)->json($method, $url, [
            'slug' => 'style-ver',
            'title' => ['ko' => $title],
            'after_end' => 'show_ended',
            'is_visible' => true,
            'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
            'tabs' => [],
            'sections' => [['key' => $sectionId !== null ? (string) $sectionId : 'c1', 'type' => 'content', 'content' => ['ko' => $html]]],
        ]);
        // 공개 API 는 비회원으로 부른다 — 관리자로 저장한 뒤 인증을 비운다
        $guest = fn () => $this->app['auth']->forgetGuards();
        $version = function () use ($guest): ?string {
            $guest();
            parse_str((string) parse_url((string) $this->getJson(self::BASE.'/style-ver')->assertOk()->json('data.stylesheet_url'), PHP_URL_QUERY), $query);

            return $query['v'] ?? null;
        };

        $created = $save('POST', '/api/modules/sirsoft-ecommerce/admin/exhibitions', '처음', '<style>.a{color:red}</style><p class="a">x</p>')->assertStatus(201);
        $id = $created->json('data.id');
        $sectionId = $created->json('data.sections.0.id');
        $this->assertSame(1, Exhibition::query()->find($id)->style_version);
        $this->assertSame('1', $version());

        $immutable = $this->get(self::BASE.'/style-ver/style.css?v=1')->assertOk();
        $this->assertTrue($immutable->headers->hasCacheControlDirective('public'));
        $this->assertTrue($immutable->headers->hasCacheControlDirective('immutable'));
        $this->assertSame('31536000', $immutable->headers->getCacheControlDirective('max-age'));
        $short = $this->get(self::BASE.'/style-ver/style.css')->assertOk();
        $this->assertFalse($short->headers->hasCacheControlDirective('immutable'));
        $this->assertSame('300', $short->headers->getCacheControlDirective('max-age'));

        // 스타일은 그대로, 제목·본문 글만 바꾼 수정 — style_version 그대로
        $save('PUT', '/api/modules/sirsoft-ecommerce/admin/exhibitions/'.$id, '제목 수정', '<style>.a{color:red}</style><p class="a">글만 바뀜</p>', $sectionId)->assertOk();
        $this->assertSame(1, Exhibition::query()->find($id)->style_version);
        $this->assertSame('1', $version());

        // 스타일이 바뀐 수정 — +1 과 주소의 v 변경
        $save('PUT', '/api/modules/sirsoft-ecommerce/admin/exhibitions/'.$id, '제목 수정', '<style>.a{color:blue}</style><p class="a">글만 바뀜</p>', $sectionId)->assertOk();
        $this->assertSame(2, Exhibition::query()->find($id)->style_version);
        $this->assertSame('2', $version());
    }

    /**
     * 기획전 카드의 대표 상품은 판매가 할인 후 가격을 함께 주고, 할인이 없으면 판매가와 같으며, 전화 문의 상품은 비운다. 기획전이 늘어도 견적 쿼리는 늘지 않는다.
     *
     * @scenario case=list_sale_price
     *
     * @effects exhibition_public_list_sale_price
     *
     * @return void 반환값 없음
     */
    public function test_list_preview_products_carry_sale_price(): void
    {
        $onSale = Product::factory()->onSale()->create(['selling_price' => 10000, 'list_price' => 10000]);
        $plain = Product::factory()->onSale()->create(['selling_price' => 7000, 'list_price' => 7000]);
        $phone = Product::factory()->onSale()->create(['selling_price' => 5000, 'list_price' => 5000, 'is_phone_inquiry' => true]);
        $sale = TimeSale::create(['name' => ['ko' => '세일'], 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_visible' => true, 'quota_mode' => 'none', 'sold_out_action' => 'end_sale']);
        TimeSaleProduct::create(['time_sale_id' => $sale->id, 'product_id' => $onSale->id, 'sale_price' => 8000]);
        $this->group(Exhibition::factory()->create(), [$onSale, $plain, $phone]);

        $rows = collect($this->getJson(self::BASE)->assertOk()->json('data.data.0.preview_products'))->keyBy('id');
        $this->assertEquals(8000, $rows[$onSale->id]['sale_price']);
        $this->assertStringContainsString('8,000', $rows[$onSale->id]['sale_price_formatted']);
        $this->assertEquals(7000, $rows[$plain->id]['sale_price']);
        $this->assertNull($rows[$phone->id]['sale_price']);
        $this->assertNull($rows[$phone->id]['sale_price_formatted']);

        $attach = \Mockery::mock(ProductService::class)->makePartial();
        $attach->shouldReceive('attachPriceQuotes')->once();
        $this->app->instance(ProductService::class, $attach);
        $this->group(Exhibition::factory()->create(), [$plain]);
        $this->getJson(self::BASE)->assertOk();
    }
}
