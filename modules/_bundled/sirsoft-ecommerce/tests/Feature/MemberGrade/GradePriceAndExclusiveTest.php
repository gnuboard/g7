<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Models\User;
use Illuminate\Http\Request;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductFactory;
use Modules\Sirsoft\Ecommerce\Database\Factories\ProductOptionFactory;
use Modules\Sirsoft\Ecommerce\Http\Resources\ProductListResource;
use Modules\Sirsoft\Ecommerce\Models\GradeDiscountRule;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\EcommerceSettingsService;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Services\PriceQuoteService;
use Modules\Sirsoft\Ecommerce\Services\PurchaseEligibilityService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 내 등급가(S29·S30)와 등급 전용 상품(S27·S28).
 */
class GradePriceAndExclusiveTest extends ModuleTestCase
{
    protected MemberGrade $basic;

    protected MemberGrade $gold;

    /**
     * 테스트마다 일반(가입 기본)·골드 등급을 준비한다.
     *
     * @return void 반환값 없음
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->basic = MemberGrade::create(['name' => ['ko' => '일반'], 'rank' => 1, 'is_signup_default' => true]);
        $this->gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => 2]);
    }

    /**
     * 골드 회원.
     *
     * @return User 회원
     */
    protected function goldMember(): User
    {
        $user = User::factory()->create();
        UserGrade::create(['user_id' => $user->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
        app(MemberGradeService::class)->forget($user->id);

        return $user;
    }

    /**
     * 상품 목록 응답에서 비회원은 정가와 빈 배지를, 골드 회원은 등급가·할인율·등급 배지를 받고 기존 판매가 키는 그대로인지 확인한다.
     *
     * @scenario case=grade_price_only_for_logged_in_member
     *
     * @effects grade_price_only_for_logged_in_member
     *
     * @return void 반환값 없음
     */
    public function test_grade_price_only_for_logged_in_member(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        $quotes = app(PriceQuoteService::class);

        $guestCopy = Product::find($product->id);
        $quotes->attach(collect([$guestCopy]), null);
        $guest = (new ProductListResource($guestCopy))->toArray(Request::create('/'));
        $this->assertSame(10000, (int) $guest['sale_price'], '비회원은 등급가를 받지 않는다 (S29)');
        $this->assertSame([], $guest['sale_badges']);
        $this->assertNull($guest['grade_restriction']);

        $memberCopy = Product::find($product->id);
        $quotes->attach(collect([$memberCopy]), $this->goldMember()->id);
        $member = (new ProductListResource($memberCopy))->toArray(Request::create('/'));
        $this->assertSame(9000, (int) $member['sale_price']);
        $this->assertSame(10, $member['sale_discount_rate']);
        $this->assertSame('grade', $member['sale_badges'][0]['type']);
        $this->assertSame(10000, (int) $member['selling_price'], '기존 키는 그대로 (S30)');
    }

    /**
     * 등급 정책 「상품 화면에 내 등급가 표시」(show_grade_price)를 끄면 로그인 회원도 등급가 없이 비회원 가격을 받는다.
     *
     * @scenario case=grade_price_hidden_when_setting_off
     *
     * @effects grade_price_hidden_when_setting_off
     *
     * @return void 반환값 없음
     */
    public function test_grade_price_hidden_when_show_grade_price_is_off(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);
        GradeDiscountRule::create(['grade_id' => $this->gold->id, 'name' => ['ko' => '골드 10%'], 'discount_type' => 'rate', 'discount_value' => 10]);
        app(EcommerceSettingsService::class)->setSetting('member_grade.show_grade_price', false);

        $memberCopy = Product::find($product->id);
        app(PriceQuoteService::class)->attach(collect([$memberCopy]), $this->goldMember()->id);
        $member = (new ProductListResource($memberCopy))->toArray(Request::create('/'));

        $this->assertSame(10000, (int) $member['sale_price'], '설정을 끄면 내 등급가를 싣지 않는다');
        $this->assertSame([], $member['sale_badges']);
    }

    /**
     * 가격 견적을 붙이지 않은(관리자식) 상품 목록 응답에는 등급가·등급 제한 키가 추가되지 않는지 확인한다.
     *
     * @scenario case=admin_style_resource_without_quote_has_no_new_keys
     *
     * @effects admin_style_resource_without_quote_has_no_new_keys
     *
     * @return void 반환값 없음
     */
    public function test_admin_style_resource_without_quote_has_no_new_keys(): void
    {
        $product = ProductFactory::new()->create(['selling_price' => 10000, 'list_price' => 10000]);

        $array = (new ProductListResource($product))->toArray(Request::create('/'));

        $this->assertArrayNotHasKey('sale_price', $array);
        $this->assertArrayNotHasKey('grade_restriction', $array);
    }

    /**
     * 숨김 등급 전용 상품은 비회원·하위 등급에게 목록에서 빠지고, 노출·구매 잠금 상품은 하위 등급의 구매가 막히며 제한 정보가 내려가는지 확인한다.
     *
     * @scenario case=hidden_exclusive_product_is_excluded_for_lower_grades_and_guests
     *
     * @effects hidden_exclusive_product_is_excluded_for_lower_grades_and_guests
     *
     * @return void 반환값 없음
     */
    public function test_hidden_exclusive_product_is_excluded_for_lower_grades_and_guests(): void
    {
        $open = ProductFactory::new()->create();
        $locked = ProductFactory::new()->create(['min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'visible_locked']);
        $hidden = ProductFactory::new()->create(['min_grade_id' => $this->gold->id, 'grade_restriction_mode' => 'hidden']);
        $basicUser = User::factory()->create();
        $goldUser = $this->goldMember();

        $ids = fn (?int $viewer) => Product::query()->whereIn('id', [$open->id, $locked->id, $hidden->id])
            ->visibleToViewer($viewer ?? 0)->pluck('id')->sort()->values()->all();

        $this->assertSame([$open->id, $locked->id], $ids(null), '비회원·검색봇은 숨김 상품을 못 본다');
        $this->assertSame([$open->id, $locked->id], $ids($basicUser->id));
        $this->assertSame([$open->id, $locked->id, $hidden->id], $ids($goldUser->id));

        $eligibility = app(PurchaseEligibilityService::class);
        $this->assertFalse($eligibility->gradeAllows($locked, $basicUser->id));
        $this->assertTrue($eligibility->gradeAllows($locked, $goldUser->id));
        $this->assertSame(['min_grade_name' => '골드', 'min_grade_badge' => ['name' => '골드', 'badge_color' => '#6B7280', 'badge_icon_spec' => null], 'mode' => 'visible_locked', 'purchasable' => false],
            $eligibility->gradeRestrictionOf($locked, $basicUser->id));
    }

    /**
     * 숨김 등급 전용 상품의 주소로 바로 들어온 비회원·낮은 등급에게는 상세 응답에 가격이 없다 — 화면만 가리면 응답 본문에 값이 남는다.
     * 살 수 있는 등급과 「보이되 구매 불가」 상품은 가격이 그대로다.
     *
     * @scenario case=hidden_exclusive_detail_has_no_price
     *
     * @effects hidden_exclusive_detail_has_no_price
     *
     * @return void 반환값 없음
     */
    public function test_hidden_exclusive_detail_has_no_price_for_lower_grades_and_guests(): void
    {
        $make = fn (string $mode) => ProductFactory::new()->create(['selling_price' => 43210, 'list_price' => 54321, 'min_grade_id' => $this->gold->id, 'grade_restriction_mode' => $mode]);
        $hidden = $make('hidden');
        ProductOptionFactory::new()->create(['product_id' => $hidden->id, 'price_adjustment' => 0, 'is_active' => true]);
        $locked = $make('visible_locked');
        $url = fn (Product $p): string => '/api/modules/sirsoft-ecommerce/products/'.$p->product_code;

        $check = function (string $who) use ($url, $hidden, $locked): void {
            $response = $this->getJson($url($hidden))->assertOk()
                ->assertJsonPath('data.grade_restriction.purchasable', false)
                ->assertJsonPath('data.selling_price', null)
                ->assertJsonPath('data.sale_price', null);
            $this->assertStringNotContainsString('43210', $response->getContent(), $who);
            $this->assertStringNotContainsString('43,210', $response->getContent(), $who);
            $this->assertStringNotContainsString('54,321', $response->getContent(), $who);
            $this->getJson($url($locked))->assertOk()->assertJsonPath('data.selling_price', 43210);
        };

        $check('비회원');
        $this->actingAs($this->createUser());
        $check('낮은 등급');

        $gold = $this->createUser();
        UserGrade::create(['user_id' => $gold->id, 'grade_id' => $this->gold->id, 'assigned_at' => now()]);
        app(MemberGradeService::class)->forget($gold->id);
        $this->actingAs($gold);
        $this->getJson($url($hidden))->assertOk()->assertJsonPath('data.selling_price', 43210);
    }
}
