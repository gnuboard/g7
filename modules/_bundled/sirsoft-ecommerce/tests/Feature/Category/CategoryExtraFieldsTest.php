<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Category;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Fields\FieldSetRegistry;
use App\Http\Middleware\PermissionMiddleware;
use App\Models\FieldDefinition;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Ecommerce\Fields\CategoryFields;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 분류 추가 항목 — 상점 전체에 한 벌인 항목 집합에 운영자가 만든 항목을 분류 폼이 받고, 관리자·사용자 분류 응답이 싣는다.
 *
 * @scenario-manifest tests/scenarios/category-extra-fields.yaml
 */
class CategoryExtraFieldsTest extends ModuleTestCase
{
    private const API = '/api/modules/sirsoft-ecommerce';

    /**
     * 항목 집합 등록소를 새로 읽게 합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        app(FieldSetRegistry::class)->flush();
        PermissionMiddleware::clearGuestRoleCache();
    }

    /**
     * 등록소 기억을 비웁니다.
     *
     * @return void 반환값 없음
     */
    protected function tearDown(): void
    {
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();
        app(FieldSetRegistry::class)->flush();
        parent::tearDown();
    }

    /**
     * 분류 집합에 운영자 항목을 만듭니다.
     *
     * @param  string  $key  항목 키
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @return FieldDefinition 항목
     */
    private function custom(string $key, array $attributes = []): FieldDefinition
    {
        $definition = FieldDefinition::create(array_merge([
            'field_set' => CategoryFields::SET,
            'key' => $key,
            'type' => 'text',
            'source_type' => 'custom',
            'source_identifier' => 'custom',
            'storage' => 'value',
            'name' => ['ko' => $key.' 이름', 'en' => $key.' name'],
            'enabled' => true,
            'required' => false,
            'sort_order' => 500,
        ], $attributes));
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();

        return $definition->refresh();
    }

    /**
     * 분류 등록 본문.
     *
     * @param  string  $slug  슬러그
     * @return array<string, mixed> 본문
     */
    private function payload(string $slug): array
    {
        return ['name' => ['ko' => '분류 '.$slug, 'en' => 'Category '.$slug], 'slug' => $slug, 'is_active' => true];
    }

    /**
     * 항목이 없는 상점은 종전과 같다 — 목록에 빈 계약, 분류에 빈 값, 등록 요청에 추가 규칙 없음.
     *
     * @scenario case=no_fields
     *
     * @effects category_without_fields_unchanged
     *
     * @return void 반환값 없음
     */
    public function test_shop_without_fields_is_unchanged(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.categories.read', 'sirsoft-ecommerce.categories.create']);
        $this->actingAs($admin, 'sanctum')->postJson(self::API.'/admin/categories', $this->payload('d3-plain') + ['extra_fields' => ['anything' => 'x']])->assertSuccessful();

        $list = $this->actingAs($admin, 'sanctum')->getJson(self::API.'/admin/categories')->assertOk()->json('data');
        $this->assertSame([], $list['extra_field_form']['fields']);
        $row = collect($list['data'])->firstWhere('slug', 'd3-plain');
        $this->assertSame([], (array) $row['extra_fields']);
        $this->assertSame(0, DB::table('field_values')->where('owner_type', CategoryFields::OWNER_TYPE)->count());
    }

    /**
     * 운영자 항목의 값이 등록·수정으로 저장되고, 관리자 목록·사용자 트리·사용자 상세에 이름과 함께 실리며, 규칙(필수·길이)을 따르고, 분류를 지우면 값도 지워진다.
     *
     * @scenario case=custom_fields
     *
     * @effects category_extra_values_saved_and_returned, category_extra_fields_validated, category_extra_values_purged_with_category
     *
     * @return void 반환값 없음
     */
    public function test_custom_field_values_round_trip(): void
    {
        $this->custom('origin_story', ['constraints' => ['max_length' => 20]]);
        $this->custom('season', ['type' => 'choice', 'options' => [['value' => 'ss', 'label' => ['ko' => '봄여름']], ['value' => 'fw', 'label' => ['ko' => '가을겨울']]], 'required' => true, 'sort_order' => 510]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.categories.read', 'sirsoft-ecommerce.categories.create', 'sirsoft-ecommerce.categories.update', 'sirsoft-ecommerce.categories.delete']);

        $form = $this->actingAs($admin, 'sanctum')->getJson(self::API.'/admin/categories')->assertOk()->json('data.extra_field_form');
        $this->assertSame(['extra_fields.origin_story', 'extra_fields.season'], array_column($form['fields'], 'name'));

        // 필수 항목을 빼거나 길이를 넘기면 막힌다
        $this->actingAs($admin, 'sanctum')->postJson(self::API.'/admin/categories', $this->payload('d3-bad') + ['extra_fields' => ['origin_story' => '짧은 글']])
            ->assertStatus(422)->assertJsonValidationErrors(['extra_fields.season']);
        $this->actingAs($admin, 'sanctum')->postJson(self::API.'/admin/categories', $this->payload('d3-bad') + ['extra_fields' => ['origin_story' => str_repeat('가', 21), 'season' => 'ss']])
            ->assertStatus(422)->assertJsonValidationErrors(['extra_fields.origin_story']);

        $this->actingAs($admin, 'sanctum')->postJson(self::API.'/admin/categories', $this->payload('d3-made') + ['extra_fields' => ['origin_story' => '제주에서 온', 'season' => 'ss']])->assertSuccessful();
        $category = Category::query()->where('slug', 'd3-made')->firstOrFail();

        $row = collect($this->actingAs($admin, 'sanctum')->getJson(self::API.'/admin/categories')->assertOk()->json('data.data'))->firstWhere('id', $category->id);
        $this->assertSame(['origin_story' => '제주에서 온', 'season' => 'ss'], (array) $row['extra_fields']);
        $this->assertSame(['봄여름'], array_column(array_filter($row['extra_field_items'], fn ($i) => $i['key'] === 'season'), 'display'));

        $this->actingAs($admin, 'sanctum')->putJson(self::API.'/admin/categories/'.$category->id, $this->payload('d3-made') + ['extra_fields' => ['origin_story' => '바뀐 글', 'season' => 'fw']])->assertSuccessful();
        $shown = $this->actingAs($admin, 'sanctum')->getJson(self::API.'/admin/categories/'.$category->id)->assertOk()->json('data.extra_fields');
        $this->assertSame(['origin_story' => '바뀐 글', 'season' => 'fw'], (array) $shown);

        // 사용자 응답 — 트리와 상세 모두 값과 이름이 실린다
        $tree = collect($this->getJson(self::API.'/categories')->assertOk()->json('data'))->firstWhere('id', $category->id);
        $this->assertSame('바뀐 글', $tree['extra_fields']['origin_story']);
        $detail = $this->getJson(self::API.'/categories/d3-made')->assertOk()->json('data');
        $this->assertSame(['origin_story', 'season'], array_column($detail['extra_field_items'], 'key'));
        // 이름은 보는 사람 언어의 항목 이름이다 (키가 아니다)
        $this->assertContains(array_column($detail['extra_field_items'], 'label')[0], ['origin_story 이름', 'origin_story name']);

        $this->actingAs($admin, 'sanctum')->deleteJson(self::API.'/admin/categories/'.$category->id)->assertSuccessful();
        $this->assertSame(0, DB::table('field_values')->where('owner_type', CategoryFields::OWNER_TYPE)->where('owner_id', $category->id)->count());
    }
}
