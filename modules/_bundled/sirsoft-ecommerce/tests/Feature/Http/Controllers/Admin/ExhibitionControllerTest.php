<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Enums\ExhibitionSectionType;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreExhibitionRequest;
use Modules\Sirsoft\Ecommerce\Models\Exhibition;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCategory;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionCoupon;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionDiscount;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionImage;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionProduct;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionSection;
use Modules\Sirsoft\Ecommerce\Models\ExhibitionTab;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Services\Exhibition\ExhibitionContentCompiler;
use Modules\Sirsoft\Ecommerce\Tests\Feature\Coupon\AutoIssue\Concerns\CreatesAutoIssueCoupons;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 기획전 API
 *
 * @scenario-manifest tests/scenarios/exhibition-admin.yaml
 */
class ExhibitionControllerTest extends ModuleTestCase
{
    use CreatesAutoIssueCoupons;

    /** 관리자 기획전 API */
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/exhibitions';

    /**
     * 전 권한 관리자
     *
     * @return User 관리자
     */
    private function manager(): User
    {
        return $this->createAdminUser([
            'sirsoft-ecommerce.exhibitions.read',
            'sirsoft-ecommerce.exhibitions.create',
            'sirsoft-ecommerce.exhibitions.update',
            'sirsoft-ecommerce.exhibitions.delete',
        ]);
    }

    /**
     * 최소 저장 본문
     *
     * @param  array<string, mixed>  $overrides  덮어쓸 값
     * @return array<string, mixed> 본문
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'slug' => 'ex-'.Str::lower(Str::random(6)),
            'title' => ['ko' => '겨울 기획전', 'en' => 'Winter'],
            'subtitle' => ['ko' => '최대 30%', 'en' => 'Up to 30%'],
            'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
            'after_end' => 'show_ended',
            'is_visible' => true,
            'tabs' => [],
            'sections' => [],
        ], $overrides);
    }

    /**
     * 등록 → 상세 → 수정 → 삭제 한 흐름과 구역·연결 정리
     *
     * @scenario case=crud
     *
     * @effects exhibition_saved
     *
     * @return void 반환값 없음
     */
    public function test_create_show_update_delete(): void
    {
        $admin = $this->manager();
        $products = Product::factory()->count(3)->create();

        $created = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'slug' => 'winter-sale',
            'sections' => [
                ['key' => 'n1', 'type' => 'content', 'content' => ['ko' => '<p>본문</p>']],
                ['key' => 'n2', 'type' => 'products', 'title' => ['ko' => 'BEST'], 'initial_count' => 2, 'product_ids' => $products->pluck('id')->all()],
            ],
        ]))->assertStatus(201);

        $id = $created->json('data.id');
        $this->assertSame('winter-sale', $created->json('data.slug'));
        $this->assertCount(2, $created->json('data.sections'));
        $this->assertSame($products->pluck('id')->all(), $created->json('data.sections.1.product_ids'));
        $this->assertSame('ongoing', $created->json('data.status'));
        $this->assertStringEndsWith('/exhibition/winter-sale', $created->json('data.site_url'));
        // 상세·저장 응답의 상품 수도 목록과 같은 값이다(연결 상품 수를 세지 않아 늘 0 이던 것)
        $this->assertSame(3, $created->json('data.products_count'));
        $shown = $this->actingAs($admin)->getJson(self::BASE.'/'.$id)->assertOk();
        $this->assertSame(3, $shown->json('data.products_count'));
        $this->assertSame(2, $shown->json('data.sections_count'));

        $list = $this->actingAs($admin)->getJson(self::BASE)->assertOk();
        $row = collect($list->json('data.data'))->firstWhere('id', $id);
        $this->assertSame(2, $row['sections_count']);
        $this->assertSame(3, $row['products_count']);
        $this->assertSame(0, $row['view_count']);

        $sections = $created->json('data.sections');
        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $this->payload([
            'slug' => 'winter-sale',
            'sections' => [
                ['key' => (string) $sections[1]['id'], 'type' => 'products', 'title' => ['ko' => 'BEST'], 'initial_count' => 10, 'product_ids' => [$products[2]->id]],
            ],
        ]))->assertOk();

        $this->assertSame(1, ExhibitionSection::query()->where('exhibition_id', $id)->count());
        $this->assertSame([$products[2]->id], ExhibitionProduct::query()->where('exhibition_id', $id)->pluck('product_id')->all());
        // 기존 구역 줄을 고쳤다(같은 ID)
        $this->assertTrue(ExhibitionSection::query()->whereKey($sections[1]['id'])->exists());

        $this->actingAs($admin)->deleteJson(self::BASE.'/'.$id)->assertOk();
        $this->assertFalse(Exhibition::query()->whereKey($id)->exists());
        $this->assertSame(0, ExhibitionSection::query()->where('exhibition_id', $id)->count());
        $this->assertSame(0, ExhibitionProduct::query()->where('exhibition_id', $id)->count());
    }

    /**
     * 주소 이름 중복·형식, 종료 < 시작, 제목 누락은 422
     *
     * @scenario case=validation
     *
     * @effects exhibition_validated
     *
     * @return void 반환값 없음
     */
    public function test_validation_errors(): void
    {
        $admin = $this->manager();
        Exhibition::factory()->create(['slug' => 'taken']);

        $this->actingAs($admin)->postJson(self::BASE, $this->payload(['slug' => 'taken']))->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->actingAs($admin)->postJson(self::BASE, $this->payload(['slug' => 'Bad Slug']))->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->actingAs($admin)->postJson(self::BASE, $this->payload(['slug' => '-bad']))->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->actingAs($admin)->postJson(self::BASE, $this->payload(['starts_at' => '2026-12-10T10:00', 'ends_at' => '2026-12-01T10:00']))->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->actingAs($admin)->postJson(self::BASE, $this->payload(['title' => ['en' => 'Only english']]))->assertStatus(422)->assertJsonValidationErrors('title');
    }

    /**
     * 목록 필터 — 상태 3종·노출·분류·검색어
     *
     * @scenario case=list_filters
     *
     * @effects exhibition_list_filtered
     *
     * @return void 반환값 없음
     */
    public function test_list_filters(): void
    {
        $admin = $this->manager();
        $category = ExhibitionCategory::query()->create(['name' => ['ko' => '세일'], 'sort_order' => 0, 'is_active' => true]);
        $ongoing = Exhibition::factory()->create(['slug' => 'flt-ongoing', 'exhibition_category_id' => $category->id]);
        $scheduled = Exhibition::factory()->scheduled()->create(['slug' => 'flt-scheduled']);
        $ended = Exhibition::factory()->ended()->create(['slug' => 'flt-ended']);
        $hidden = Exhibition::factory()->hidden()->create(['slug' => 'flt-hidden']);

        $ids = fn (string $q) => collect($this->actingAs($admin)->getJson(self::BASE.'?per_page=100&'.$q)->assertOk()->json('data.data'))->pluck('id')->all();

        $this->assertContains($scheduled->id, $ids('status=scheduled'));
        $this->assertNotContains($ongoing->id, $ids('status=scheduled'));
        $this->assertContains($ended->id, $ids('status=ended'));
        $this->assertNotContains($ended->id, $ids('status=ongoing'));
        $this->assertContains($ongoing->id, $ids('status=ongoing'));
        $this->assertSame([$hidden->id], array_values(array_intersect($ids('is_visible=0'), [$ongoing->id, $scheduled->id, $ended->id, $hidden->id])));
        $this->assertSame([$ongoing->id], $ids('exhibition_category_id='.$category->id));
        $this->assertSame([$ended->id], $ids('search=flt-ended'));
    }

    /**
     * 권한 — 조회만 가진 계정은 등록·삭제 403, 권한 없는 계정은 목록 403
     *
     * @scenario case=permission
     *
     * @effects exhibition_validated
     *
     * @return void 반환값 없음
     */
    public function test_permissions(): void
    {
        $reader = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read']);
        $staff = $this->createAdminUser([]);
        $exhibition = Exhibition::factory()->create();

        $this->actingAs($reader)->getJson(self::BASE)->assertOk();
        $this->actingAs($reader)->postJson(self::BASE, $this->payload())->assertForbidden();
        $this->actingAs($reader)->deleteJson(self::BASE.'/'.$exhibition->id)->assertForbidden();
        $this->actingAs($staff)->getJson(self::BASE)->assertForbidden();
    }

    /**
     * 탭과 위치별 구역 — 임시 열쇠가 새 탭 ID 로 바뀌고, 탭 사용을 끄면 구역이 공통으로 옮겨진다
     *
     * @scenario case=tabs
     *
     * @effects exhibition_sections_saved
     *
     * @return void 반환값 없음
     */
    public function test_tabs_and_positions(): void
    {
        $admin = $this->manager();
        $p = Product::factory()->create();

        $res = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'tabs' => [['key' => 't-a', 'name' => ['ko' => '남성']], ['key' => 't-b', 'name' => ['ko' => '여성']]],
            'sections' => [
                ['key' => 'c1', 'type' => 'content', 'content' => ['ko' => '<p>공통</p>']],
                ['key' => 'a1', 'tab_key' => 't-a', 'type' => 'products', 'title' => ['ko' => 'A'], 'product_ids' => [$p->id]],
                ['key' => 'b1', 'tab_key' => 't-b', 'type' => 'products', 'title' => ['ko' => 'B'], 'product_ids' => [$p->id]],
            ],
        ]))->assertStatus(201);

        $id = $res->json('data.id');
        $tabs = ExhibitionTab::query()->where('exhibition_id', $id)->orderBy('sort_order')->get();
        $this->assertCount(2, $tabs);
        $sections = collect($res->json('data.sections'));
        $this->assertNull($sections->firstWhere('type', 'content')['tab_key']);
        $this->assertSame((string) $tabs[0]->id, $sections->where('type', 'products')->values()[0]['tab_key']);
        // 같은 상품을 두 묶음에 넣을 수 있다
        $this->assertSame(2, ExhibitionProduct::query()->where('exhibition_id', $id)->where('product_id', $p->id)->count());

        // 탭 사용 끔 — 모든 구역을 공통으로(기존 ID 그대로) 보내고 탭은 빈 배열
        $keep = $sections->map(fn ($s) => ['key' => (string) $s['id'], 'type' => $s['type'], 'title' => $s['title'], 'content' => $s['content'], 'product_ids' => $s['product_ids']])->all();
        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $this->payload(['slug' => $res->json('data.slug'), 'tabs' => [], 'sections' => $keep]))->assertOk();

        $this->assertSame(0, ExhibitionTab::query()->where('exhibition_id', $id)->count());
        $this->assertSame(3, ExhibitionSection::query()->where('exhibition_id', $id)->whereNull('exhibition_tab_id')->count());
        $this->assertSame([0, 1, 2], ExhibitionSection::query()->where('exhibition_id', $id)->orderBy('sort_order')->pluck('sort_order')->all());
    }

    /**
     * 한도·변조 — 탭 21·구역 41·종류 한도·묶음 상품 201·전체 1,001·쿠폰 11·처음 보일 개수 201·없는 탭 위치·종류 변경·묶음 안 중복·위험 링크
     *
     * @scenario case=limits
     *
     * @effects exhibition_validated
     *
     * @return void 반환값 없음
     */
    public function test_limits_and_tampering(): void
    {
        $admin = $this->manager();
        $post = fn (array $o) => $this->actingAs($admin)->postJson(self::BASE, $this->payload($o));

        $post(['tabs' => array_map(fn ($i) => ['key' => 't'.$i, 'name' => ['ko' => 'T'.$i]], range(1, 21))])->assertStatus(422)->assertJsonValidationErrors('tabs');
        $post(['sections' => array_map(fn ($i) => ['key' => 's'.$i, 'type' => 'content', 'content' => ['ko' => '<p>x</p>']], range(1, 41))])->assertStatus(422)->assertJsonValidationErrors('sections');
        $post(['sections' => array_map(fn ($i) => ['key' => 's'.$i, 'type' => 'content', 'content' => ['ko' => '<p>x</p>']], range(1, 16))])->assertStatus(422)->assertJsonValidationErrors('sections');
        $post(['sections' => array_map(fn ($i) => ['key' => 's'.$i, 'type' => 'coupons'], range(1, 4))])->assertStatus(422)->assertJsonValidationErrors('sections');
        $post(['sections' => [['key' => 's1', 'type' => 'products', 'product_ids' => range(1, 201)]]])->assertStatus(422)->assertJsonValidationErrors('sections.0.product_ids');
        $post(['sections' => [['key' => 's1', 'type' => 'coupons', 'coupon_ids' => range(1, 11)]]])->assertStatus(422)->assertJsonValidationErrors('sections.0.coupon_ids');
        $post(['sections' => [['key' => 's1', 'type' => 'products', 'initial_count' => 201]]])->assertStatus(422)->assertJsonValidationErrors('sections.0.initial_count');
        $post(['sections' => [['key' => 's1', 'tab_key' => 'nope', 'type' => 'products']]])->assertStatus(422)->assertJsonValidationErrors('sections.0.tab_key');

        $p = Product::factory()->create();
        $post(['sections' => [['key' => 's1', 'type' => 'products', 'product_ids' => [$p->id, $p->id]]]])->assertStatus(422)->assertJsonValidationErrors('sections.0.product_ids');

        $many = Product::factory()->count(6)->create()->pluck('id')->all();
        $groups = array_map(fn ($i) => ['key' => 'g'.$i, 'type' => 'products', 'product_ids' => $many], range(1, 167));
        // 6 × 167 = 1,002 연결 — 구역 상한(40)보다 먼저 걸려도 422 다
        $post(['sections' => $groups])->assertStatus(422);

        $post(['sections' => [['key' => 's1', 'type' => 'image', 'link_url' => 'javascript:alert(1)']]])->assertStatus(422)->assertJsonValidationErrors(['sections.0.link_url', 'sections.0.image_pc']);

        $exhibition = Exhibition::factory()->create();
        $section = ExhibitionSection::factory()->products()->create(['exhibition_id' => $exhibition->id]);
        $this->actingAs($admin)->putJson(self::BASE.'/'.$exhibition->id, $this->payload([
            'slug' => $exhibition->slug,
            'sections' => [['key' => (string) $section->id, 'type' => 'content', 'content' => ['ko' => '<p>x</p>']]],
        ]))->assertStatus(422)->assertJsonValidationErrors('sections.0.type');
    }

    /**
     * 이미지 구역 — 새 구역 열쇠로 올린 PC 이미지가 저장 때 구역에 이어지고, 구역을 지우면 이미지 행도 지워진다
     *
     * @scenario case=image_section
     *
     * @effects exhibition_sections_saved
     *
     * @return void 반환값 없음
     */
    public function test_image_section_links_uploaded_images(): void
    {
        $admin = $this->manager();
        $tempKey = (string) Str::uuid();

        $this->actingAs($admin)->post(self::BASE.'/images', [
            'file' => UploadedFile::fake()->image('pc.jpg', 1200, 400),
            'collection' => 'section_pc',
            'temp_key' => $tempKey,
            'section_key' => 'img1',
        ])->assertStatus(201);

        $res = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'image_temp_key' => $tempKey,
            'sections' => [['key' => 'img1', 'type' => 'image', 'link_url' => '/shop/products', 'link_new_window' => true]],
        ]))->assertStatus(201);

        $id = $res->json('data.id');
        $sectionId = $res->json('data.sections.0.id');
        $this->assertNotNull($res->json('data.sections.0.images.section_pc.preview_url'));
        $this->assertSame(1, ExhibitionImage::query()->where('exhibition_id', $id)->where('exhibition_section_id', $sectionId)->count());

        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $this->payload(['slug' => $res->json('data.slug'), 'sections' => []]))->assertOk();
        $this->assertSame(0, ExhibitionImage::query()->where('exhibition_section_id', $sectionId)->count());
    }

    /**
     * 본문 스타일 — 빠진 규칙 수가 warnings 로 나오고, 다시 열면 운영자가 쓴 원문이 돌아온다
     *
     * @scenario case=style_warning
     *
     * @effects exhibition_content_style_dropped
     *
     * @return void 반환값 없음
     */
    public function test_style_warning_and_restore(): void
    {
        $admin = $this->manager();
        $html = '<style>.hero{display:flex} .a{position:fixed} #c{color:red}</style><div class="hero">x</div><script>alert(1)</script>';

        $res = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'sections' => [['key' => 'c1', 'type' => 'content', 'content' => ['ko' => $html]]],
        ]))->assertStatus(201);

        $this->assertSame(2, $res->json('data.warnings.dropped_styles'));
        $restored = $res->json('data.sections.0.content.ko');
        $this->assertStringContainsString('<style>.hero{display:flex} .a{position:fixed} #c{color:red}</style>', $restored);
        $this->assertStringContainsString('class="hero"', $restored);
        $this->assertStringNotContainsString('script', $restored);

        $section = ExhibitionSection::query()->findOrFail($res->json('data.sections.0.id'));
        $this->assertStringContainsString('class="gx-hero"', $section->content['ko']);
        $this->assertStringContainsString('.gxs-'.$section->scope_key.' .gx-hero', $section->content_css['ko']);
        $this->assertSame(1, Exhibition::query()->find($res->json('data.id'))->style_version);
    }

    /**
     * 목록 검색 대상 — 전체(제목·주소 이름)·제목만·주소 이름만
     *
     * @scenario case=list_search_field
     *
     * @effects exhibition_list_filtered
     *
     * @return void 반환값 없음
     */
    public function test_list_search_field(): void
    {
        $admin = $this->manager();
        $byTitle = Exhibition::factory()->create(['slug' => 'sf-alpha', 'title' => ['ko' => '봄맞이 특가', 'en' => 'Spring']]);
        $bySlug = Exhibition::factory()->create(['slug' => 'sf-spring', 'title' => ['ko' => '여름 특가', 'en' => 'Summer']]);

        $ids = fn (string $q) => collect($this->actingAs($admin)->getJson(self::BASE.'?per_page=100&'.$q)->assertOk()->json('data.data'))->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$byTitle->id, $bySlug->id])->sort()->values()->all(), $ids('search=spring'));
        $this->assertSame(collect([$byTitle->id, $bySlug->id])->sort()->values()->all(), $ids('search_field=all&search=spring'));
        $this->assertSame([$byTitle->id], $ids('search_field=title&search=spring'));
        $this->assertSame([$bySlug->id], $ids('search_field=slug&search=spring'));
        $this->assertSame([$byTitle->id], $ids('search_field=title&search='.urlencode('봄맞이')));
        $this->actingAs($admin)->getJson(self::BASE.'?search_field=content&search=x')->assertStatus(422)->assertJsonValidationErrors('search_field');
    }

    /**
     * 목록 기간 필터 — 기준(등록일·시작일·종료일)마다 사이트 하루로 자르고, 종료일 < 시작일은 422. 종료 후 처리 필터
     *
     * @scenario case=list_date_range
     *
     * @effects exhibition_list_filtered
     *
     * @return void 반환값 없음
     */
    public function test_list_date_range_and_after_end(): void
    {
        $admin = $this->manager();
        // 사이트 시간대(Asia/Seoul)로 3월 10일 00:30 = UTC 3월 9일 15:30 — UTC 날짜로 자르면 빠진다
        $march = Exhibition::factory()->create(['slug' => 'dr-march', 'starts_at' => '2026-03-09 15:30:00', 'ends_at' => '2026-04-30 14:00:00', 'created_at' => '2026-02-01 03:00:00']);
        $may = Exhibition::factory()->create(['slug' => 'dr-may', 'starts_at' => '2026-05-01 03:00:00', 'ends_at' => '2026-05-20 03:00:00', 'created_at' => '2026-04-20 03:00:00', 'after_end' => 'hide']);

        $ids = fn (string $q) => array_values(array_intersect(
            collect($this->actingAs($admin)->getJson(self::BASE.'?per_page=100&'.$q)->assertOk()->json('data.data'))->pluck('id')->all(),
            [$march->id, $may->id],
        ));

        $this->assertSame([$march->id], $ids('date_type=starts_at&start_date=2026-03-10&end_date=2026-03-10'));
        $this->assertSame([], $ids('date_type=starts_at&start_date=2026-03-11&end_date=2026-03-31'));
        $this->assertSame([$may->id], $ids('date_type=ends_at&start_date=2026-05-01'));
        $this->assertSame([$march->id], $ids('date_type=created_at&end_date=2026-03-01'));
        // 기준을 주지 않으면 등록일
        $this->assertSame([$may->id], $ids('start_date=2026-04-20&end_date=2026-04-20'));
        $this->assertSame([$may->id], $ids('after_end=hide'));
        $this->assertContains($march->id, $ids('after_end=show_ended'));

        $this->actingAs($admin)->getJson(self::BASE.'?start_date=2026-03-10&end_date=2026-03-01')->assertStatus(422)->assertJsonValidationErrors('end_date');
        $this->actingAs($admin)->getJson(self::BASE.'?date_type=updated_at')->assertStatus(422)->assertJsonValidationErrors('date_type');
        $this->actingAs($admin)->getJson(self::BASE.'?after_end=keep')->assertStatus(422)->assertJsonValidationErrors('after_end');
    }

    /**
     * 일괄 노출 — 고른 기획전만 켬/끔, 수정 권한 없으면 403, 없는 id·빈 목록·101개는 422
     *
     * @scenario case=bulk_visibility
     *
     * @effects exhibition_bulk_visibility_changed
     *
     * @return void 반환값 없음
     */
    public function test_bulk_visibility(): void
    {
        $admin = $this->manager();
        $a = Exhibition::factory()->create();
        $b = Exhibition::factory()->create();
        $untouched = Exhibition::factory()->create();

        $res = $this->actingAs($admin)->patchJson(self::BASE.'/bulk-visibility', ['ids' => [$a->id, $b->id], 'is_visible' => false])->assertOk();
        $this->assertSame(2, $res->json('data.updated'));
        $this->assertNotEmpty($res->json('message'));
        $this->assertFalse($a->fresh()->is_visible);
        $this->assertFalse($b->fresh()->is_visible);
        $this->assertTrue($untouched->fresh()->is_visible);

        $this->actingAs($admin)->patchJson(self::BASE.'/bulk-visibility', ['ids' => [$a->id], 'is_visible' => true])->assertOk()->assertJsonPath('data.updated', 1);
        $this->assertTrue($a->fresh()->is_visible);

        $reader = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.exhibitions.delete']);
        $this->actingAs($reader)->patchJson(self::BASE.'/bulk-visibility', ['ids' => [$a->id], 'is_visible' => false])->assertForbidden();
        $this->assertTrue($a->fresh()->is_visible);

        $this->actingAs($admin)->patchJson(self::BASE.'/bulk-visibility', ['ids' => [], 'is_visible' => false])->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->actingAs($admin)->patchJson(self::BASE.'/bulk-visibility', ['ids' => [$a->id, 99999999], 'is_visible' => false])->assertStatus(422)->assertJsonValidationErrors('ids.1');
        $this->actingAs($admin)->patchJson(self::BASE.'/bulk-visibility', ['ids' => [$a->id]])->assertStatus(422)->assertJsonValidationErrors('is_visible');
        $this->actingAs($admin)->patchJson(self::BASE.'/bulk-visibility', ['ids' => range(1, 101), 'is_visible' => false])->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->assertTrue($a->fresh()->is_visible);
    }

    /**
     * 일괄 삭제 — 고른 기획전을 구역·탭·상품 연결까지 지우고, 삭제 권한 없으면 403, 없는 id 는 422(아무것도 지우지 않음)
     *
     * @scenario case=bulk_delete
     *
     * @effects exhibition_bulk_deleted
     *
     * @return void 반환값 없음
     */
    public function test_bulk_delete(): void
    {
        $admin = $this->manager();
        $products = Product::factory()->count(2)->create();
        $made = collect(['bd-one', 'bd-two', 'bd-keep'])->map(fn ($slug) => $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'slug' => $slug,
            'tabs' => [['key' => 't1', 'name' => ['ko' => '탭']]],
            'sections' => [
                ['key' => 'c1', 'type' => 'content', 'content' => ['ko' => '<p>본문</p>']],
                ['key' => 'p1', 'tab_key' => 't1', 'type' => 'products', 'title' => ['ko' => 'BEST'], 'product_ids' => $products->pluck('id')->all()],
            ],
        ]))->assertStatus(201)->json('data.id'));
        [$one, $two, $keep] = $made->all();

        $updater = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.exhibitions.update']);
        $this->actingAs($updater)->postJson(self::BASE.'/bulk-delete', ['ids' => [$one]])->assertForbidden();
        $this->actingAs($admin)->postJson(self::BASE.'/bulk-delete', ['ids' => [$one, 99999999]])->assertStatus(422)->assertJsonValidationErrors('ids.1');
        $this->actingAs($admin)->postJson(self::BASE.'/bulk-delete', [])->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->assertTrue(Exhibition::query()->whereKey($one)->exists());

        $res = $this->actingAs($admin)->postJson(self::BASE.'/bulk-delete', ['ids' => [$one, $two]])->assertOk();
        $this->assertSame(2, $res->json('data.deleted'));
        $this->assertNotEmpty($res->json('message'));

        foreach ([$one, $two] as $id) {
            $this->assertFalse(Exhibition::query()->whereKey($id)->exists());
            $this->assertSame(0, ExhibitionSection::query()->where('exhibition_id', $id)->count());
            $this->assertSame(0, ExhibitionTab::query()->where('exhibition_id', $id)->count());
            $this->assertSame(0, ExhibitionProduct::query()->where('exhibition_id', $id)->count());
        }
        $this->assertTrue(Exhibition::query()->whereKey($keep)->exists());
        $this->assertSame(2, ExhibitionSection::query()->where('exhibition_id', $keep)->count());
        $this->assertSame(2, ExhibitionProduct::query()->where('exhibition_id', $keep)->count());
    }

    /**
     * 기획전 이미지를 임시 열쇠로 올린다.
     *
     * @param  User  $admin  관리자
     * @param  string  $tempKey  임시 업로드 열쇠
     * @param  string  $collection  자리 (banner_pc·section_pc 등)
     * @param  string|null  $sectionKey  이미지 구역 열쇠 (구역 이미지일 때)
     * @return void 반환값 없음
     */
    private function uploadImage(User $admin, string $tempKey, string $collection, ?string $sectionKey = null): void
    {
        $this->actingAs($admin)->post(self::BASE.'/images', array_filter([
            'file' => UploadedFile::fake()->image($collection.'.jpg', 1200, 400),
            'collection' => $collection,
            'temp_key' => $tempKey,
            'section_key' => $sectionKey,
        ]))->assertStatus(201);
    }

    /**
     * 삭제 — 기획전 자체 이미지(배너)와 이미지 구역의 이미지 행까지 지운다
     *
     * @scenario case=delete_images
     *
     * @effects exhibition_images_purged
     *
     * @return void 반환값 없음
     */
    public function test_delete_removes_images(): void
    {
        $admin = $this->manager();
        $tempKey = (string) Str::uuid();
        $this->uploadImage($admin, $tempKey, 'banner_pc');
        $this->uploadImage($admin, $tempKey, 'section_pc', 'img1');

        $id = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'image_temp_key' => $tempKey,
            'sections' => [['key' => 'img1', 'type' => 'image']],
        ]))->assertStatus(201)->json('data.id');

        $this->assertSame(1, ExhibitionImage::query()->where('exhibition_id', $id)->whereNull('exhibition_section_id')->where('collection', 'banner_pc')->count());
        $this->assertSame(1, ExhibitionImage::query()->where('exhibition_id', $id)->whereNotNull('exhibition_section_id')->where('collection', 'section_pc')->count());

        $this->actingAs($admin)->deleteJson(self::BASE.'/'.$id)->assertOk();

        $this->assertSame(0, ExhibitionImage::withTrashed()->where('exhibition_id', $id)->count());
    }

    /**
     * 구역 4종(쿠폰·상품 묶음·이미지·본문)을 섞어 한 번에 저장하면 보낸 순서대로 줄이 생긴다
     *
     * @scenario case=sections_mixed_order
     *
     * @effects exhibition_sections_saved
     *
     * @return void 반환값 없음
     */
    public function test_mixed_section_types_keep_order(): void
    {
        $admin = $this->manager();
        $coupon = $this->makeDownloadCoupon();
        $product = Product::factory()->create();
        $tempKey = (string) Str::uuid();
        $this->uploadImage($admin, $tempKey, 'section_pc', 'i1');

        $res = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'image_temp_key' => $tempKey,
            'sections' => [
                ['key' => 'k1', 'type' => 'coupons', 'coupon_ids' => [$coupon->id]],
                ['key' => 'p1', 'type' => 'products', 'title' => ['ko' => 'A'], 'product_ids' => [$product->id]],
                ['key' => 'i1', 'type' => 'image'],
                ['key' => 'c1', 'type' => 'content', 'content' => ['ko' => '<p>본문</p>']],
                ['key' => 'p2', 'type' => 'products', 'title' => ['ko' => 'B'], 'product_ids' => [$product->id]],
            ],
        ]))->assertStatus(201);

        $rows = ExhibitionSection::query()->where('exhibition_id', $res->json('data.id'))->orderBy('sort_order')->get();
        $this->assertSame(['coupons', 'products', 'image', 'content', 'products'], $rows->map(fn ($s) => $s->type->value)->all());
        $this->assertSame([0, 1, 2, 3, 4], $rows->pluck('sort_order')->all());
        $this->assertSame('A', $rows[1]->title['ko']);
        $this->assertSame('B', $rows[4]->title['ko']);
        $this->assertSame(['coupons', 'products', 'image', 'content', 'products'], array_column($res->json('data.sections'), 'type'));
    }

    /**
     * 수정 — 기존 구역(열쇠 = ID)은 같은 줄을 고쳐 가둠 열쇠와 이미지를 지키고, 새 열쇠는 새 줄을 만든다
     *
     * @scenario case=sections_keep_on_update
     *
     * @effects exhibition_sections_saved
     *
     * @return void 반환값 없음
     */
    public function test_update_keeps_existing_section_rows(): void
    {
        $admin = $this->manager();
        $tempKey = (string) Str::uuid();
        $this->uploadImage($admin, $tempKey, 'section_pc', 'i1');

        $res = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'image_temp_key' => $tempKey,
            'sections' => [
                ['key' => 'c1', 'type' => 'content', 'content' => ['ko' => '<style>.a{color:red}</style><p class="a">처음</p>']],
                ['key' => 'i1', 'type' => 'image'],
            ],
        ]))->assertStatus(201);

        $id = $res->json('data.id');
        $content = ExhibitionSection::query()->findOrFail($res->json('data.sections.0.id'));
        $image = ExhibitionSection::query()->findOrFail($res->json('data.sections.1.id'));
        $imageRow = ExhibitionImage::query()->where('exhibition_section_id', $image->id)->firstOrFail();

        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, $this->payload([
            'slug' => $res->json('data.slug'),
            'sections' => [
                ['key' => (string) $image->id, 'type' => 'image', 'link_url' => '/shop'],
                ['key' => (string) $content->id, 'type' => 'content', 'content' => ['ko' => '<style>.a{color:blue}</style><p class="a">고침</p>']],
                ['key' => 'n1', 'type' => 'content', 'content' => ['ko' => '<p>새 구역</p>']],
            ],
        ]))->assertOk();

        $rows = ExhibitionSection::query()->where('exhibition_id', $id)->orderBy('sort_order')->get();
        $this->assertCount(3, $rows);
        $this->assertSame([$image->id, $content->id], [$rows[0]->id, $rows[1]->id]);
        $this->assertSame($image->scope_key, $rows[0]->scope_key);
        $this->assertSame($content->scope_key, $rows[1]->scope_key);
        $this->assertStringContainsString('.gxs-'.$content->scope_key.' .gx-a', $rows[1]->content_css['ko']);
        $this->assertSame('/shop', $rows[0]->link_url);
        $this->assertSame([$imageRow->id], ExhibitionImage::query()->where('exhibition_section_id', $image->id)->pluck('id')->all());

        $this->assertNotContains($rows[2]->id, [$image->id, $content->id]);
        $this->assertSame('content', $rows[2]->type->value);
        $this->assertNotSame($content->scope_key, $rows[2]->scope_key);
    }

    /**
     * 종류별·전체 한도 — 상품 묶음 31·이미지 16, 구역 40·묶음 200 안에서 전체 상품 연결 1,001 은 각각 422
     *
     * @scenario case=limits_per_type
     *
     * @effects exhibition_validated
     *
     * @return void 반환값 없음
     */
    public function test_type_and_total_product_limits(): void
    {
        $admin = $this->manager();
        $post = fn (array $sections) => $this->actingAs($admin)->postJson(self::BASE, $this->payload(['sections' => $sections]));
        $typeLimit = fn (ExhibitionSectionType $type) => __('sirsoft-ecommerce::validation.exhibition.type_limit', ['type' => $type->label(), 'max' => $type->limit()]);

        $groups = $post(array_map(fn ($i) => ['key' => 'p'.$i, 'type' => 'products'], range(1, ExhibitionSectionType::PRODUCTS->limit() + 1)))
            ->assertStatus(422)->assertJsonValidationErrors('sections');
        $this->assertContains($typeLimit(ExhibitionSectionType::PRODUCTS), $groups->json('errors.sections'));

        $images = $post(array_map(fn ($i) => ['key' => 'i'.$i, 'type' => 'image'], range(1, ExhibitionSectionType::IMAGE->limit() + 1)))
            ->assertStatus(422)->assertJsonValidationErrors('sections');
        $this->assertContains($typeLimit(ExhibitionSectionType::IMAGE), $images->json('errors.sections'));

        // 묶음 6개(200·200·200·200·200·1) = 1,001 — 구역 상한(40)·묶음당 상한(200)·묶음 안 중복에는 걸리지 않는다
        $ids = Product::factory()->count(StoreExhibitionRequest::MAX_PRODUCTS_PER_SECTION)->create()->pluck('id')->all();
        $sections = array_map(fn ($i) => ['key' => 'g'.$i, 'type' => 'products', 'product_ids' => $ids], range(1, 5));
        $sections[] = ['key' => 'g6', 'type' => 'products', 'product_ids' => [$ids[0]]];

        $links = $post($sections)->assertStatus(422);
        $this->assertSame(['sections'], array_keys($links->json('errors')));
        $this->assertSame([__('sirsoft-ecommerce::validation.exhibition.product_links_limit', ['max' => StoreExhibitionRequest::MAX_PRODUCT_LINKS])], $links->json('errors.sections'));
    }

    /**
     * 종류에 맞지 않는 칸은 무시된다 — 본문 구역의 상품·쿠폰·링크·제목, 상품 묶음의 본문·링크·쿠폰
     *
     * @scenario case=fields_ignored_by_type
     *
     * @effects exhibition_sections_saved
     *
     * @return void 반환값 없음
     */
    public function test_fields_not_matching_type_are_ignored(): void
    {
        $admin = $this->manager();
        $product = Product::factory()->create();
        $coupon = $this->makeDownloadCoupon();

        $res = $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'sections' => [
                ['key' => 'c1', 'type' => 'content', 'content' => ['ko' => '<p>본문</p>'], 'title' => ['ko' => '무시'], 'initial_count' => 3,
                    'product_ids' => [$product->id], 'coupon_ids' => [$coupon->id], 'link_url' => '/shop', 'link_new_window' => true],
                ['key' => 'p1', 'type' => 'products', 'title' => ['ko' => 'BEST'], 'product_ids' => [$product->id],
                    'content' => ['ko' => '<p>무시</p>'], 'coupon_ids' => [$coupon->id], 'link_url' => '/shop', 'link_new_window' => true],
            ],
        ]))->assertStatus(201);

        $content = ExhibitionSection::query()->findOrFail($res->json('data.sections.0.id'));
        $this->assertNull($content->title);
        $this->assertNull($content->link_url);
        $this->assertFalse((bool) $content->link_new_window);
        $this->assertSame(10, $content->initial_count);
        $this->assertSame(0, ExhibitionProduct::query()->where('exhibition_section_id', $content->id)->count());
        $this->assertSame(0, ExhibitionCoupon::query()->where('exhibition_section_id', $content->id)->count());

        $group = ExhibitionSection::query()->findOrFail($res->json('data.sections.1.id'));
        $this->assertNull($group->content);
        $this->assertNull($group->content_css);
        $this->assertNull($group->link_url);
        $this->assertFalse((bool) $group->link_new_window);
        $this->assertSame([$product->id], ExhibitionProduct::query()->where('exhibition_section_id', $group->id)->pluck('product_id')->all());
        $this->assertSame(0, ExhibitionCoupon::query()->where('exhibition_section_id', $group->id)->count());
    }

    /**
     * 본문 구역 하나의 스타일이 50KB 를 넘으면 422
     *
     * @scenario case=style_too_large
     *
     * @effects exhibition_validated
     *
     * @return void 반환값 없음
     */
    public function test_style_over_limit_is_rejected(): void
    {
        $admin = $this->manager();
        $rule = '.a{color:red}';
        $css = str_repeat($rule, intdiv(ExhibitionContentCompiler::MAX_CSS_BYTES, strlen($rule)) + 1);
        $this->assertGreaterThan(ExhibitionContentCompiler::MAX_CSS_BYTES, strlen($css));

        $this->actingAs($admin)->postJson(self::BASE, $this->payload([
            'sections' => [['key' => 'c1', 'type' => 'content', 'content' => ['ko' => '<style>'.$css.'</style><p class="a">x</p>']]],
        ]))->assertStatus(422)->assertJsonValidationErrors('sections.0.content.ko');
    }

    /**
     * 기획전 할인의 최대 할인액 0 을 빈칸(무제한)으로 저장하는지 확인한다.
     *
     * @scenario case=zero_max_discount_is_saved_as_unlimited
     *
     * @effects zero_max_discount_is_saved_as_unlimited
     *
     * @return void 반환값 없음
     */
    public function test_zero_max_discount_is_saved_as_unlimited(): void
    {
        $id = $this->actingAs($this->createAdminUser(['sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.exhibitions.create', 'sirsoft-ecommerce.exhibitions.discount']))->postJson(self::BASE, $this->payload([
            'slug' => 'zero-cap',
            'discount' => ['is_active' => true, 'period_mode' => 'follow', 'rates' => [
                ['grade_id' => null, 'discount_type' => 'rate', 'rate' => 10, 'max_discount_amount' => 0],
            ], 'conditions' => ['max_discount_per_order' => 0, 'max_discount_per_member_month' => 5000]],
        ]))->assertCreated()->json('data.id');

        $discount = ExhibitionDiscount::query()->where('exhibition_id', $id)->firstOrFail();
        $this->assertNull($discount->rates[0]['max_discount_amount'] ?? null);
        $this->assertNull($discount->conditions['max_discount_per_order'] ?? null);
        $this->assertSame(5000.0, (float) ($discount->conditions['max_discount_per_member_month'] ?? 0));
    }

    /**
     * 할인으로 0원이 되는 상품이 있으면 확인을 켠 저장은 409 로 상품을 알리고 저장하지 않는다. 확인을 끄거나 보내지 않으면 저장한다.
     *
     * @scenario case=zero_price_check
     *
     * @effects exhibition_zero_price_discount_asks_before_saving
     *
     * @return void 반환값 없음
     */
    public function test_zero_price_discount_asks_before_saving(): void
    {
        $cheap = ProductFactory::new()->create(['name' => ['ko' => '싼 상품', 'en' => 'Cheap'], 'list_price' => 3000, 'selling_price' => 3000]);
        $dear = ProductFactory::new()->create(['name' => ['ko' => '비싼 상품', 'en' => 'Dear'], 'list_price' => 9000, 'selling_price' => 9000]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.exhibitions.read', 'sirsoft-ecommerce.exhibitions.create', 'sirsoft-ecommerce.exhibitions.update', 'sirsoft-ecommerce.exhibitions.discount']);
        $body = fn (array $rate, array $discount = [], ?array $own = null) => $this->payload([
            'zero_price_check' => true,
            'discount' => $discount + ['is_active' => true, 'period_mode' => 'follow', 'rates' => [['grade_id' => null] + $rate]],
            'sections' => [['key' => 'new-1', 'type' => 'products', 'title' => ['ko' => '묶음'], 'product_ids' => [$cheap->id, $dear->id], 'discount' => $own]],
        ]);
        $fixed = ['discount_type' => 'fixed', 'amount' => 3000];
        $before = Exhibition::query()->count();

        $response = $this->actingAs($admin)->postJson(self::BASE, $body($fixed))->assertStatus(409);
        $this->assertSame([$cheap->id], array_column($response->json('errors.zero_price.products'), 'id'));
        $this->assertSame(1, $response->json('errors.zero_price.count'));
        $this->actingAs($admin)->postJson(self::BASE, $body(['discount_type' => 'rate', 'rate' => 100]))->assertStatus(409)->assertJsonPath('errors.zero_price.count', 2);
        // 묶음 덮어쓰기가 기본 할인보다 먼저다
        $own = ['override' => true, 'is_active' => true, 'rates' => [['grade_id' => null, 'discount_type' => 'fixed', 'amount' => 9000]]];
        $this->actingAs($admin)->postJson(self::BASE, $body(['discount_type' => 'rate', 'rate' => 10], [], $own))->assertStatus(409)->assertJsonPath('errors.zero_price.count', 2);
        $this->assertSame($before, Exhibition::query()->count(), '확인을 받기 전에는 저장하지 않는다');

        // 0원이 되지 않는 할인은 묻지 않는다: 판매가보다 작은 정액 · 최대 할인액에 걸림 · 꺼진 할인 · 제외 상품
        $this->actingAs($admin)->postJson(self::BASE, $body(['discount_type' => 'fixed', 'amount' => 2999]))->assertCreated();
        $this->actingAs($admin)->postJson(self::BASE, $body($fixed + ['max_discount_amount' => 1000]))->assertCreated();
        $this->actingAs($admin)->postJson(self::BASE, $body($fixed, ['is_active' => false]))->assertCreated();
        $this->actingAs($admin)->postJson(self::BASE, $body($fixed, ['conditions' => ['excludes' => ['product_ids' => [$cheap->id]]]]))->assertCreated();

        // 확인한 저장(끔)과 확인을 모르는 기존 호출은 저장한다
        $id = $this->actingAs($admin)->postJson(self::BASE, array_replace($body($fixed), ['zero_price_check' => false]))->assertCreated()->json('data.id');
        $legacy = $body($fixed);
        unset($legacy['zero_price_check']);
        $this->actingAs($admin)->postJson(self::BASE, $legacy)->assertCreated();
        $this->actingAs($admin)->putJson(self::BASE.'/'.$id, array_replace($body($fixed), ['slug' => 'zero-put']))->assertStatus(409);
        $this->assertDatabaseMissing((new Exhibition)->getTable(), ['slug' => 'zero-put']);
    }
}
