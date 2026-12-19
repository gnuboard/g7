<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\ProductLabel;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 상품 라벨의 주소 이름·순서 저장
 *
 * @scenario-manifest tests/scenarios/product-label-slug.yaml
 */
class ProductLabelControllerSlugTest extends ModuleTestCase
{
    /** 관리자 라벨 API 주소 */
    private const BASE = '/api/modules/sirsoft-ecommerce/admin/product-labels';

    private User $admin;

    /**
     * 라벨 권한을 모두 가진 관리자를 준비합니다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createAdminUser([
            'sirsoft-ecommerce.product-labels.read',
            'sirsoft-ecommerce.product-labels.create',
            'sirsoft-ecommerce.product-labels.update',
            'sirsoft-ecommerce.product-labels.delete',
        ]);
    }

    /**
     * 정한 주소 이름으로 저장되고 응답에 화면 주소가 실린다
     *
     * @scenario case=slug_given
     *
     * @effects label_slug_saved
     *
     * @return void 반환값 없음
     */
    public function test_store_saves_given_slug(): void
    {
        $data = $this->store(['slug' => 'new-arrival'])->assertCreated()->json('data');

        $this->assertSame('new-arrival', $data['slug']);
        $this->assertStringStartsWith('http', $data['site_url']);
        $this->assertStringEndsWith('/label/new-arrival', $data['site_url']);

        // 폼 창의 주소 미리보기는 목록 응답의 앞부분에 입력한 주소 이름을 이어 붙인다
        $base = $this->getJson('/api/modules/sirsoft-ecommerce/admin/product-labels')->assertOk()->json('data.site_url_base');
        $this->assertSame($data['site_url'], $base.'new-arrival');
        $this->assertSame(0, $data['products_count']);
    }

    /**
     * 주소 이름을 비우거나 빼면 `label-번호` 로 채운다
     *
     * @param  array<string, mixed>  $extra  요청에 더할 값
     *
     * @scenario case=slug_blank
     *
     * @effects label_slug_defaulted
     *
     * @return void 반환값 없음
     */
    #[DataProvider('blankSlugs')]
    public function test_store_fills_blank_slug(array $extra): void
    {
        $data = $this->store($extra)->assertCreated()->json('data');

        $this->assertSame('label-'.$data['id'], $data['slug']);
        $this->assertDatabaseHas('ecommerce_product_labels', ['id' => $data['id'], 'slug' => 'label-'.$data['id']]);
    }

    /**
     * 비운 주소 이름의 모양
     *
     * @return array<string, array{0: array<string, mixed>}> 요청에 더할 값
     */
    public static function blankSlugs(): array
    {
        return ['없음' => [[]], 'null' => [['slug' => null]], '빈 글자' => [['slug' => '']]];
    }

    /**
     * 형식이 틀린 주소 이름은 422
     *
     * @param  string  $slug  주소 이름
     *
     * @scenario case=slug_invalid
     *
     * @effects label_slug_rejected
     *
     * @return void 반환값 없음
     */
    #[DataProvider('invalidSlugs')]
    public function test_store_rejects_invalid_slug(string $slug): void
    {
        $this->store(['slug' => $slug])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    /**
     * 틀린 주소 이름
     *
     * @return array<string, array{0: string}> 주소 이름
     */
    public static function invalidSlugs(): array
    {
        return [
            '대문자·빈칸·느낌표' => ['New Label!'],
            '하이픈으로 시작' => ['-new'],
            '하이픈 두 개' => ['a--b'],
            '한글' => ['신상'],
            '101자' => [str_repeat('a', 101)],
        ];
    }

    /**
     * 100자는 저장되고, 이미 쓰는 주소 이름은 422
     *
     * @scenario case=slug_duplicate
     *
     * @effects label_slug_rejected
     *
     * @return void 반환값 없음
     */
    public function test_store_accepts_100_chars_and_rejects_duplicate(): void
    {
        $slug = str_repeat('a', 100);

        $this->store(['slug' => $slug])->assertCreated();
        $this->store(['slug' => $slug])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    /**
     * 수정: 자기 주소 이름은 그대로 보낼 수 있고, 빈 값은 유지, 새 값은 반영, 남의 값은 422
     *
     * @scenario case=slug_update
     *
     * @effects label_slug_saved, label_slug_rejected
     *
     * @return void 반환값 없음
     */
    public function test_update_slug_rules(): void
    {
        $mine = $this->label('mine', 1);
        $this->label('taken', 2);
        $put = fn (array $body) => $this->actingAs($this->admin)->putJson(self::BASE.'/'.$mine->id, $body);

        $put(['slug' => 'mine'])->assertOk()->assertJsonPath('data.slug', 'mine');
        $put(['slug' => ''])->assertOk()->assertJsonPath('data.slug', 'mine');
        $put(['color' => '#000000'])->assertOk()->assertJsonPath('data.slug', 'mine');
        $put(['slug' => 'renamed'])->assertOk()->assertJsonPath('data.slug', 'renamed');
        $put(['slug' => 'taken'])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    /**
     * 목록 응답의 붙은 상품 수
     *
     * @scenario case=products_count
     *
     * @effects label_products_count_in_response
     *
     * @return void 반환값 없음
     */
    public function test_index_carries_products_count(): void
    {
        $label = $this->label('counted', 1);
        foreach (Product::factory()->count(2)->create() as $product) {
            $product->labelAssignments()->create(['label_id' => $label->id, 'end_date' => '2020-01-01']);
        }

        $this->actingAs($this->admin)->getJson(self::BASE)
            ->assertOk()
            ->assertJsonPath('data.data.0.products_count', 2);
    }

    /**
     * 순서를 저장하면 0부터 다시 매겨지고 빠진 라벨은 뒤에 이어진다
     *
     * @scenario case=reorder
     *
     * @effects label_order_saved
     *
     * @return void 반환값 없음
     */
    public function test_reorder_rewrites_sort_order(): void
    {
        [$a, $b, $c, $left] = [$this->label('a', 5), $this->label('b', 5), $this->label('c', 9), $this->label('left', 1)];

        $this->actingAs($this->admin)->putJson(self::BASE.'/order', ['ids' => [$c->id, $a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $c->id);

        $this->assertSame(
            [$c->id => 0, $a->id => 1, $b->id => 2, $left->id => 3],
            ProductLabel::query()->orderBy('sort_order')->pluck('sort_order', 'id')->all()
        );
    }

    /**
     * 순서 저장은 수정 권한이 있어야 하고, 겹치거나 없는 번호는 422
     *
     * @scenario case=reorder_denied
     *
     * @effects label_order_guarded
     *
     * @return void 반환값 없음
     */
    public function test_reorder_requires_permission_and_valid_ids(): void
    {
        $label = $this->label('a', 1);

        $this->actingAs($this->admin)->putJson(self::BASE.'/order', ['ids' => [$label->id, $label->id]])->assertUnprocessable();
        $this->actingAs($this->admin)->putJson(self::BASE.'/order', ['ids' => [999999]])->assertUnprocessable();
        $this->actingAs($this->admin)->putJson(self::BASE.'/order', ['ids' => []])->assertUnprocessable();

        $reader = $this->createAdminUser(['sirsoft-ecommerce.product-labels.read']);
        $this->actingAs($reader)->putJson(self::BASE.'/order', ['ids' => [$label->id]])->assertForbidden();
        $this->assertSame(1, $label->fresh()->sort_order);
    }

    /**
     * 순서 값이 같은 라벨은 관리 목록에서도 사용자 화면처럼 만든 순서로 나온다 (이름순이면 두 화면의 순서가 어긋난다)
     *
     * @scenario case=order_ties
     *
     * @effects label_order_same_in_admin_and_public
     *
     * @return void 반환값 없음
     */
    public function test_index_order_matches_public_order_on_ties(): void
    {
        $first = $this->label('zz', 0);
        $second = $this->label('aa', 0);
        $first->update(['name' => ['ko' => 'ㅎ 라벨', 'en' => 'Z label']]);
        $second->update(['name' => ['ko' => 'ㄱ 라벨', 'en' => 'A label']]);

        $response = $this->actingAs($this->admin)->getJson(self::BASE)->assertOk();

        $this->assertSame([$first->id, $second->id], array_column($response->json('data.data'), 'id'));
        $this->assertSame(
            ProductLabel::query()->ordered()->pluck('id')->all(),
            array_column($response->json('data.data'), 'id')
        );
    }

    /**
     * 새로 만든 라벨은 맨 끝에 붙고, 순서를 직접 주면 그 값을 쓴다
     *
     * @scenario case=order_new_label_last
     *
     * @effects new_label_goes_last
     *
     * @return void 반환값 없음
     */
    public function test_new_label_is_appended_at_the_end(): void
    {
        $this->store([])->assertCreated()->assertJsonPath('data.sort_order', 0);
        $this->label('last', 7);

        $this->store([])->assertCreated()->assertJsonPath('data.sort_order', 8);
        $this->store(['sort_order' => null])->assertCreated()->assertJsonPath('data.sort_order', 9);
        $this->store(['sort_order' => 3])->assertCreated()->assertJsonPath('data.sort_order', 3);
    }

    /**
     * 라벨 추가 요청을 보낸다
     *
     * @param  array<string, mixed>  $extra  요청에 더할 값
     * @return TestResponse 응답
     */
    private function store(array $extra): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(self::BASE, ['name' => ['ko' => '신상', 'en' => 'New'], 'color' => '#FF5733'] + $extra);
    }

    /**
     * 라벨을 하나 만든다
     *
     * @param  string  $slug  주소 이름
     * @param  int  $sort  순서
     * @return ProductLabel 만든 라벨
     */
    private function label(string $slug, int $sort): ProductLabel
    {
        return ProductLabel::create(['name' => ['ko' => $slug], 'slug' => $slug, 'color' => '#111111', 'is_active' => true, 'sort_order' => $sort]);
    }
}
