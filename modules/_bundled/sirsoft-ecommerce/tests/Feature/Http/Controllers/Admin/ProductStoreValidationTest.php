<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\Role;
use Modules\Sirsoft\Ecommerce\Enums\SequenceType;
use Modules\Sirsoft\Ecommerce\Models\Category;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductCommonInfo;
use Modules\Sirsoft\Ecommerce\Models\Sequence;
use Modules\Sirsoft\Ecommerce\Module;
use Modules\Sirsoft\Ecommerce\Repositories\Contracts\ProductRepositoryInterface;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 상품 등록 cross-field 검증 통합 테스트 (A33)
 *
 * 구매 대상 제한(restricted) 선택 시 허용 역할 필수 검증을 다룹니다.
 */
class ProductStoreValidationTest extends ModuleTestCase
{
    private $user;

    private Category $category;

    /**
     * 상품 번호 채번 행과 분류, 상품 권한을 가진 관리자를 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 상품 시퀀스 레코드 생성
        $defaultConfig = SequenceType::PRODUCT->getDefaultConfig();
        Sequence::firstOrCreate(
            ['type' => SequenceType::PRODUCT->value],
            [
                'algorithm' => $defaultConfig['algorithm']->value,
                'prefix' => $defaultConfig['prefix'],
                'current_value' => 0,
                'increment' => 1,
                'min_value' => 1,
                'max_value' => $defaultConfig['max_value'],
                'cycle' => false,
                'pad_length' => $defaultConfig['pad_length'],
                'max_history_count' => $defaultConfig['max_history_count'],
            ]
        );

        $this->user = $this->createAdminUser([
            'sirsoft-ecommerce.products.read',
            'sirsoft-ecommerce.products.create',
            'sirsoft-ecommerce.products.update',
        ]);

        $this->category = new Category([
            'name' => ['ko' => '테스트 카테고리', 'en' => 'Test Category'],
            'slug' => 'a33-category',
            'is_active' => true,
            'depth' => 0,
        ]);
        $this->category->path = 'temp';
        $this->category->save();
        $this->category->generatePath();
        $this->category->save();
    }

    /**
     * 유효한 역할 ID 를 반환합니다 (없으면 생성).
     *
     * @return int 역할 ID
     */
    private function someRoleId(): int
    {
        $role = Role::query()->first();

        if (! $role) {
            $role = Role::create([
                'identifier' => 'a33-test-role',
                'name' => ['ko' => '테스트 역할', 'en' => 'Test Role'],
                'is_active' => true,
            ]);
        }

        return $role->id;
    }

    /**
     * 기본 상품 등록 데이터.
     *
     * @param  string  $productCode  상품코드
     * @return array<string, mixed> 요청 본문
     */
    private function baseProductData(string $productCode = 'A33-001'): array
    {
        return [
            'name' => ['ko' => 'A33 상품', 'en' => 'A33 Product'],
            'product_code' => $productCode,
            'category_ids' => [$this->category->id],
            'list_price' => 10000,
            'selling_price' => 8000,
            'stock_quantity' => 100,
            'sales_status' => 'on_sale',
            'display_status' => 'visible',
            'tax_status' => 'taxable',
            'options' => [
                [
                    'option_code' => 'OPT-001',
                    'option_name' => ['ko' => '기본 옵션', 'en' => 'Default Option'],
                    'option_values' => [
                        ['key' => ['ko' => '기본', 'en' => 'Default'], 'value' => ['ko' => '기본', 'en' => 'Default']],
                    ],
                    'list_price' => 10000,
                    'selling_price' => 8000,
                    'stock_quantity' => 100,
                ],
            ],
        ];
    }

    /**
     * restricted 선택 + 빈 역할 배열로 저장하면 422 로 차단됩니다.
     *
     * @scenario restriction=restricted, roles=empty, request=store
     *
     * @effects store_blocks_restricted_with_empty_roles
     *
     * @return void 반환값 없음
     */
    public function test_store_blocks_restricted_with_empty_roles(): void
    {
        $data = $this->baseProductData('A33-001');
        $data['purchase_restriction'] = 'restricted';
        $data['allowed_roles'] = [];

        $response = $this->actingAs($this->user)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/products', $data);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('allowed_roles');
        $this->assertDatabaseMissing('ecommerce_products', ['product_code' => 'A33-001']);
    }

    /**
     * restricted 선택 + 역할 미전송 시에도 422 로 차단됩니다.
     *
     * @scenario restriction=restricted, roles=empty, request=store
     *
     * @effects store_blocks_restricted_with_missing_roles
     *
     * @return void 반환값 없음
     */
    public function test_store_blocks_restricted_with_missing_roles(): void
    {
        $data = $this->baseProductData('A33-002');
        $data['purchase_restriction'] = 'restricted';
        // allowed_roles 미전송

        $response = $this->actingAs($this->user)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/products', $data);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('allowed_roles');
    }

    /**
     * restricted 선택 + 유효 역할 1개면 정상 등록됩니다.
     *
     * @scenario restriction=restricted, roles=one, request=store
     *
     * @effects store_allows_restricted_with_valid_role
     *
     * @return void 반환값 없음
     */
    public function test_store_allows_restricted_with_valid_role(): void
    {
        $data = $this->baseProductData('A33-003');
        $data['purchase_restriction'] = 'restricted';
        $data['allowed_roles'] = [$this->someRoleId()];

        $response = $this->actingAs($this->user)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/products', $data);

        $response->assertCreated();
        $this->assertDatabaseHas('ecommerce_products', ['product_code' => 'A33-003']);
    }

    /**
     * none(제한 없음) + 빈 역할 배열은 정상 등록됩니다 (무관 케이스).
     *
     * @scenario restriction=none, roles=empty, request=store
     *
     * @effects store_allows_none_with_empty_roles
     *
     * @return void 반환값 없음
     */
    public function test_store_allows_none_with_empty_roles(): void
    {
        $data = $this->baseProductData('A33-004');
        $data['purchase_restriction'] = 'none';
        $data['allowed_roles'] = [];

        $response = $this->actingAs($this->user)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/products', $data);

        $response->assertCreated();
        $this->assertDatabaseHas('ecommerce_products', ['product_code' => 'A33-004']);
    }

    /**
     * restricted + 미존재 역할 ID 는 존재 검증(allowed_roles.*)으로 차단됩니다 (cross-field 중복 아님).
     *
     * @scenario restriction=restricted, roles=nonexistent, request=store
     *
     * @effects store_blocks_restricted_with_nonexistent_role
     *
     * @return void 반환값 없음
     */
    public function test_store_blocks_restricted_with_nonexistent_role(): void
    {
        $data = $this->baseProductData('A33-005');
        $data['purchase_restriction'] = 'restricted';
        $data['allowed_roles'] = [999999];

        $response = $this->actingAs($this->user)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/products', $data);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('allowed_roles.0');
    }

    /**
     * 수정 폼에서도 부모(StoreProductRequest)의 cross-field 검증이 상속됩니다.
     *
     * @scenario restriction=restricted, roles=empty, request=update
     *
     * @effects update_inherits_restricted_role_validation
     *
     * @return void 반환값 없음
     */
    public function test_update_inherits_restricted_role_validation(): void
    {
        // Given: restricted + 역할 1개로 등록된 상품
        $createData = $this->baseProductData('A33-006');
        $createData['purchase_restriction'] = 'restricted';
        $createData['allowed_roles'] = [$this->someRoleId()];

        $this->actingAs($this->user)
            ->postJson('/api/modules/sirsoft-ecommerce/admin/products', $createData)
            ->assertCreated();

        $product = Product::where('product_code', 'A33-006')->first();

        // When: 수정에서 역할 전부 제거
        $updateData = $this->baseProductData('A33-006');
        $updateData['purchase_restriction'] = 'restricted';
        $updateData['allowed_roles'] = [];

        $response = $this->actingAs($this->user)
            ->putJson("/api/modules/sirsoft-ecommerce/admin/products/{$product->id}", $updateData);

        // Then: 422 차단 (부모 검증 상속)
        $response->assertStatus(422);
        $response->assertJsonValidationErrors('allowed_roles');
    }

    /**
     * 기본설명·전화 문의·판매자 이메일·상점 메모가 저장되고 편집 폼으로 돌아온다. 보내지 않으면 종전과 같은 상품이다.
     *
     * @scenario case=admin_form
     *
     * @effects operator_product_fields_saved_and_returned, operator_product_fields_validated
     *
     * @return void 반환값 없음
     */
    public function test_operator_fields_are_saved_and_validated(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/products';
        $values = [
            'short_description' => ['ko' => '한 줄 소개', 'en' => 'One line'], 'is_phone_inquiry' => true,
            'seller_email' => 'seller@example.test', 'admin_memo' => "첫 줄\n둘째 줄",
        ];

        $this->actingAs($this->user)->postJson($url, $this->baseProductData('A957-001') + $values)->assertSuccessful();
        $product = Product::query()->where('product_code', 'A957-001')->firstOrFail();
        $form = $this->actingAs($this->user)->getJson("{$url}/{$product->id}/form")->assertOk()->json('data');
        $this->assertSame($values, array_intersect_key(array_replace($values, $form), $values));

        $this->actingAs($this->user)->postJson($url, $this->baseProductData('A957-002'))->assertSuccessful();
        $plain = Product::query()->where('product_code', 'A957-002')->firstOrFail();
        $this->assertSame([null, false, null, null], [$plain->short_description, $plain->is_phone_inquiry, $plain->seller_email, $plain->admin_memo]);

        foreach (['short_description' => ['ko' => str_repeat('가', 256)], 'seller_email' => '메일아님', 'admin_memo' => str_repeat('가', 5001), 'is_phone_inquiry' => null] as $key => $bad) {
            $errors = $this->actingAs($this->user)->postJson($url, [$key => $bad] + $this->baseProductData('A957-003'))->assertStatus(422)->json('errors');
            $this->assertNotEmpty(array_filter(array_keys($errors), fn (string $field): bool => str_starts_with($field, $key)), $key);
        }

        // 형식상 메일 주소라도 발송이 걸러 내는 주소(한글 이름 부분)는 저장하지 않는다 — 저장되면 알림 없이 조용히 안 나간다
        $this->actingAs($this->user)->postJson($url, ['seller_email' => '판매자@example.test'] + $this->baseProductData('A957-004'))
            ->assertStatus(422)->assertJsonValidationErrors(['seller_email']);
    }

    /**
     * 「기본값 따라가기」를 켜고 저장한 상품은 뒤에 기본 공통정보를 바꾸면 상세·수정 화면이 새 기본값을 보인다.
     * 끈 상품은 고른 공통정보 그대로다. 복사에서 공통정보를 빼면 따라가기도 꺼진다.
     *
     * @scenario case=admin_form
     *
     * @effects default_common_info_followed_after_default_changes
     *
     * @return void 반환값 없음
     */
    public function test_use_default_common_info_follows_later_default(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/products';
        $first = ProductCommonInfo::create(['name' => ['ko' => '첫 기본 안내'], 'content' => ['ko' => '첫 내용'], 'is_default' => true, 'is_active' => true]);
        $second = ProductCommonInfo::create(['name' => ['ko' => '새 기본 안내'], 'content' => ['ko' => '새 내용'], 'is_default' => false, 'is_active' => true]);

        $this->actingAs($this->user)->postJson($url, $this->baseProductData('D6-FOLLOW') + ['use_default_common_info' => true, 'common_info_id' => $first->id])->assertSuccessful();
        $this->actingAs($this->user)->postJson($url, $this->baseProductData('D6-FIXED') + ['common_info_id' => $first->id])->assertSuccessful();
        $follow = Product::query()->where('product_code', 'D6-FOLLOW')->firstOrFail();
        $fixed = Product::query()->where('product_code', 'D6-FIXED')->firstOrFail();
        $this->assertTrue($follow->use_default_common_info);
        $this->assertFalse($fixed->use_default_common_info);

        $first->update(['is_default' => false]);
        $second->update(['is_default' => true]);

        $member = $this->createUser();
        $shown = fn (Product $product): ?string => $this->actingAs($member, 'sanctum')->getJson("/api/modules/sirsoft-ecommerce/products/{$product->id}")->assertOk()->json('data.common_info.name');
        $this->assertSame('새 기본 안내', $shown($follow), '따라가기 상품이 옛 기본값을 보인다');
        $this->assertSame('첫 기본 안내', $shown($fixed));

        $form = $this->actingAs($this->user)->getJson("{$url}/{$follow->id}/form")->assertOk()->json('data');
        $this->assertSame([true, $second->id], [$form['use_default_common_info'], $form['common_info_id']]);

        // 기본 공통정보가 없어지면 따라가기 상품에는 공통정보가 없다
        $second->update(['is_default' => false]);
        $this->assertNull($shown($follow));
    }

    /**
     * 제조사·원산지·모델명이 저장되고 편집 폼·복사·관리자·사용자 상세로 돌아오며, 100자를 넘으면 막힌다.
     * 통합검색과 관리자 목록 검색은 제조사·모델명으로도 상품을 찾고, 구조화 데이터에 세 값이 실린다(비면 뺀다).
     *
     * @scenario case=admin_form
     *
     * @effects maker_origin_model_saved_and_shown, maker_model_searchable, maker_origin_model_in_structured_data
     *
     * @return void 반환값 없음
     */
    public function test_maker_origin_model_saved_shown_and_searchable(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/products';
        $values = ['manufacturer' => '그누전자', 'origin' => '국내산', 'model_name' => 'GX-957'];

        $this->actingAs($this->user)->postJson($url, $this->baseProductData('D4-001') + $values)->assertSuccessful();
        $this->actingAs($this->user)->postJson($url, $this->baseProductData('D4-002'))->assertSuccessful();
        $product = Product::query()->where('product_code', 'D4-001')->firstOrFail();
        $plain = Product::query()->where('product_code', 'D4-002')->firstOrFail();
        $this->assertSame([null, null, null], [$plain->manufacturer, $plain->origin, $plain->model_name]);

        $form = $this->actingAs($this->user)->getJson("{$url}/{$product->id}/form")->assertOk()->json('data');
        $this->assertSame($values, array_intersect_key($form, $values));
        $copy = $this->actingAs($this->user)->getJson("{$url}/{$product->id}/copy")->assertOk()->json('data');
        $this->assertSame($values, array_intersect_key($copy, $values));
        $admin = $this->actingAs($this->user)->getJson("{$url}/{$product->id}")->assertOk()->json('data');
        $this->assertSame($values, array_intersect_key($admin, $values));

        $member = $this->createUser();
        $public = $this->actingAs($member, 'sanctum')->getJson("/api/modules/sirsoft-ecommerce/products/{$product->id}")->assertOk()->json('data');
        $this->assertSame($values, array_intersect_key($public, $values));

        foreach (['manufacturer', 'origin', 'model_name'] as $key) {
            $this->actingAs($this->user)->postJson($url, [$key => str_repeat('가', 101)] + $this->baseProductData('D4-003'))
                ->assertStatus(422)->assertJsonValidationErrors([$key]);
        }

        // 검색 — 제조사·모델명 일부로 통합검색(사용자)·관리자 목록 모두 찾고, 다른 상품은 걸리지 않는다
        foreach (['그누전', 'GX-95'] as $keyword) {
            $ids = collect(app(ProductRepositoryInterface::class)->searchByKeyword($keyword)->items())->pluck('id')->all();
            $this->assertContains($product->id, $ids, $keyword);
            $this->assertNotContains($plain->id, $ids, $keyword);
            $adminIds = collect($this->actingAs($this->user)->getJson($url.'?search_field=all&search_keyword='.urlencode($keyword))->assertOk()->json('data.data'))->pluck('id')->all();
            $this->assertContains($product->id, $adminIds, $keyword);
        }

        // 구조화 데이터 — 세 값이 실리고, 비어 있으면 키가 없다
        $schema = (new Module)->seoStructuredData('product', ['product' => ['data' => ['name' => '간판'] + $values]]);
        $this->assertSame(['@type' => 'Organization', 'name' => '그누전자'], $schema['manufacturer']);
        $this->assertSame('GX-957', $schema['model']);
        $this->assertSame(['@type' => 'Country', 'name' => '국내산'], $schema['countryOfOrigin']);
        $empty = (new Module)->seoStructuredData('product', ['product' => ['data' => ['name' => '간판', 'manufacturer' => '', 'origin' => null, 'model_name' => ' ']]]);
        $this->assertSame([], array_intersect_key($empty, ['manufacturer' => 1, 'model' => 1, 'countryOfOrigin' => 1]));
    }

    /**
     * 복사 화면은 고른 묶음에 딸린 값만 채운다 — 판매정보를 빼면 전화 문의가 꺼지고, 기타 정보를 빼면 판매자 이메일·메모가 비어 온다.
     *
     * @scenario case=admin_form
     *
     * @effects operator_product_fields_follow_copy_groups
     *
     * @return void 반환값 없음
     */
    public function test_operator_fields_follow_copy_groups(): void
    {
        $product = Product::factory()->create(['is_phone_inquiry' => true, 'seller_email' => 'seller@example.test', 'admin_memo' => '메모', 'short_description' => ['ko' => '가벼운 셔츠']]);
        $copy = fn (string $query): array => array_values(array_replace(
            $keys = ['is_phone_inquiry' => null, 'seller_email' => null, 'admin_memo' => null, 'short_description' => null],
            array_intersect_key($this->actingAs($this->user)->getJson("/api/modules/sirsoft-ecommerce/admin/products/{$product->id}/copy{$query}")->assertOk()->json('data'), $keys),
        ));

        $this->assertSame([true, 'seller@example.test', '메모', ['ko' => '가벼운 셔츠']], $copy(''));
        $this->assertSame([false, 'seller@example.test', '메모', ['ko' => '가벼운 셔츠']], $copy('?copy_sales_info=0'));
        $this->assertSame([true, null, null, ['ko' => '가벼운 셔츠']], $copy('?copy_other_info=0'));
    }

    /**
     * 분류의 판매자 이메일과 새 상품 기본 재고가 저장되고, 사용자용 분류 응답에는 실리지 않는다.
     *
     * @scenario case=admin_form
     *
     * @effects category_fields_saved_and_validated, category_private_fields_not_public
     *
     * @return void 반환값 없음
     */
    public function test_category_operator_fields(): void
    {
        $admin = $this->createAdminUser(['sirsoft-ecommerce.categories.read', 'sirsoft-ecommerce.categories.create', 'sirsoft-ecommerce.categories.update']);
        $url = '/api/modules/sirsoft-ecommerce/admin/categories/'.$this->category->id;
        $base = ['name' => ['ko' => '테스트 카테고리'], 'slug' => 'a33-category', 'is_active' => true];

        $this->actingAs($admin)->putJson($url, $base + ['seller_email' => 'cat@example.test', 'default_stock_quantity' => 0])->assertOk();
        $data = $this->actingAs($admin)->getJson($url)->assertOk()->json('data');
        $this->assertSame(['cat@example.test', 0], [$data['seller_email'], $data['default_stock_quantity']]);

        $this->actingAs($admin)->putJson($url, $base + ['seller_email' => null, 'default_stock_quantity' => null])->assertOk();
        $this->assertNull($this->category->fresh()->default_stock_quantity);
        foreach (['seller_email' => '메일아님', 'default_stock_quantity' => -1] as $key => $bad) {
            $this->actingAs($admin)->putJson($url, $base + [$key => $bad])->assertStatus(422)->assertJsonValidationErrors([$key]);
        }
        // 발송이 걸러 내는 주소(한글 이름 부분)는 분류에도 저장하지 않는다
        $this->actingAs($admin)->putJson($url, $base + ['seller_email' => '판매자@example.test'])->assertStatus(422)->assertJsonValidationErrors(['seller_email']);
        $create = '/api/modules/sirsoft-ecommerce/admin/categories';
        $this->actingAs($admin)->postJson($create, ['name' => ['ko' => '새 분류'], 'slug' => 'a33-new', 'is_active' => true, 'seller_email' => '판매자@example.test'])
            ->assertStatus(422)->assertJsonValidationErrors(['seller_email']);

        $this->category->fresh()->update(['seller_email' => 'cat@example.test', 'default_stock_quantity' => 7]);
        foreach (['', '/a33-category'] as $path) {
            $body = $this->getJson('/api/modules/sirsoft-ecommerce/categories'.$path)->assertOk()->getContent();
            $this->assertStringContainsString('a33-category', $body);
            foreach (['seller_email', 'default_stock_quantity', 'cat@example.test'] as $private) {
                $this->assertStringNotContainsString($private, $body);
            }
        }
    }
}
