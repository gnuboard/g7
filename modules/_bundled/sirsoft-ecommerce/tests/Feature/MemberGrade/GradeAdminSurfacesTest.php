<?php

namespace Modules\Sirsoft\Ecommerce\Tests\Feature\MemberGrade;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Modules\Sirsoft\Ecommerce\Enums\OrderStatusEnum;
use Modules\Sirsoft\Ecommerce\Http\Requests\Admin\StoreProductRequest;
use Modules\Sirsoft\Ecommerce\Models\MemberGrade;
use Modules\Sirsoft\Ecommerce\Models\Order;
use Modules\Sirsoft\Ecommerce\Models\OrderOption;
use Modules\Sirsoft\Ecommerce\Models\Product;
use Modules\Sirsoft\Ecommerce\Models\UserGrade;
use Modules\Sirsoft\Ecommerce\Services\MemberGradeService;
use Modules\Sirsoft\Ecommerce\Tests\ModuleTestCase;

/**
 * 관리자 화면이 쓰는 등급 표면 — 주문 목록 등급 필터·열, 주문 상세 할인 필드, 상품 등급 필드.
 */
class GradeAdminSurfacesTest extends ModuleTestCase
{
    /**
     * 관리자 주문 목록이 주문 당시 등급으로 걸러지고(등급 없음 포함) 등급 열·「할인」 열(판매가+쿠폰+등급 배송비 할인 합, V5)을 싣으며, 주문 상세에 타임세일 할인 합계·줄별 판매가 할인·구매확정 출처가 실리는지 확인한다.
     *
     * @scenario case=order_list_grade_filter_and_columns
     *
     * @effects order_list_grade_filter_and_columns
     *
     * @return void 반환값 없음
     */
    public function test_order_list_grade_filter_and_columns(): void
    {
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1, 'badge_color' => '#d4a017']);
        $graded = Order::factory()->create(['user_grade_id' => $gold->id, 'user_grade_snapshot' => ['id' => $gold->id, 'name' => ['ko' => '골드'], 'badge_color' => '#d4a017'],
            'total_timesale_discount_amount' => 1500, 'total_sale_discount_amount' => 1500, 'total_coupon_discount_amount' => 500, 'shipping_discount_amount' => 300, 'total_grade_shipping_discount_amount' => 2500]);
        $plain = Order::factory()->create(['user_grade_id' => null]);
        OrderOption::factory()->create(['order_id' => $graded->id, 'timesale_discount_amount' => 1500, 'sale_discount_amount' => 1500,
            'promotions_applied_snapshot' => ['sale_discounts' => [['kind' => 'timesale', 'rule_id' => 9, 'amount' => 1500]]], 'confirm_source' => 'auto']);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.orders.read']);

        $ids = collect($this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/orders?user_grade_ids='.$gold->id.'&per_page=100')->assertOk()->json('data.data'))->pluck('id');
        $this->assertTrue($ids->contains($graded->id));
        $this->assertFalse($ids->contains($plain->id));
        $none = collect($this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/orders?user_grade_ids[]=0&per_page=100')->assertOk()->json('data.data'));
        $this->assertTrue($none->pluck('id')->contains($plain->id));
        $row = collect($this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/orders?per_page=100')->json('data.data'))->firstWhere('id', $graded->id);
        $this->assertSame('골드', $row['user_grade']['name']);
        // 「할인」 열 (V5) = 판매가 할인 1,500 + 쿠폰 할인 500 + 배송비 쿠폰 300 + 등급 배송비 할인 2,500
        $this->assertEquals(4800, $row['total_list_discount_amount']);
        $this->assertNotEmpty($row['total_list_discount_amount_formatted']);

        $detail = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/orders/'.$graded->order_number)->assertOk()->json('data');
        $this->assertEquals(1500, $detail['total_timesale_discount_amount']);
        $this->assertSame('골드', $detail['user_grade']['name']);
        $option = $detail['options'][0];
        $this->assertSame('timesale', $option['sale_discounts'][0]['kind']);
        $this->assertSame('auto', $option['confirm_source']);
    }

    /**
     * 등급 탭의 등급별 회원 표가 회원마다 실적 금액·횟수를 싣고(5-1), 「지금 산정」 미리보기가 기준 줄 값(집계 기간·금액 정의)을 싣는지 확인한다(5-2).
     *
     * @scenario case=grade_members_metrics_and_preview_basis
     *
     * @effects grade_members_metrics_and_preview_basis
     *
     * @return void 반환값 없음
     */
    public function test_grade_members_metrics_and_preview_basis(): void
    {
        MemberGrade::query()->firstOrCreate(['is_signup_default' => true], ['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1, 'conditions' => ['purchase_amount' => ['enabled' => true, 'min' => 300000]]]);
        app(MemberGradeService::class)->forget();
        $buyer = User::factory()->create();
        $idle = User::factory()->create();
        foreach ([$buyer, $idle] as $user) {
            UserGrade::create(['user_id' => $user->id, 'grade_id' => $gold->id, 'assigned_at' => now()]);
        }
        foreach ([120000, 30000] as $amount) {
            $order = Order::factory()->create(['user_id' => $buyer->id, 'order_status' => OrderStatusEnum::CONFIRMED, 'promotions_applied_snapshot' => [], 'shipping_policy_applied_snapshot' => []]);
            $option = OrderOption::factory()->forOrder($order)->create(['option_status' => OrderStatusEnum::CONFIRMED, 'subtotal_price' => $amount, 'subtotal_paid_amount' => $amount]);
            $option->forceFill(['confirmed_at' => now()->subDay(), 'subtotal_points_used_amount' => 0])->save();
        }
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update', 'sirsoft-ecommerce.member-grade-assignments.read']);

        $rows = collect($this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/'.$gold->id.'/members')->assertOk()->json('data.data'))->keyBy('id');
        $this->assertEquals(150000, $rows[$buyer->id]['purchase_amount']);
        $this->assertSame(2, $rows[$buyer->id]['order_count']);
        $this->assertNotEmpty($rows[$buyer->id]['purchase_amount_formatted']);
        $this->assertEquals(0, $rows[$idle->id]['purchase_amount']);
        $this->assertSame(0, $rows[$idle->id]['order_count']);

        $this->actingAs($admin)->putJson('/api/modules/sirsoft-ecommerce/admin/member-grades/policy', ['amount_basis' => 'paid', 'period' => ['type' => 'rolling', 'rolling_value' => 6, 'rolling_unit' => 'month']])->assertOk();
        $basis = $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades/evaluate/preview')->assertOk()->json('data.basis');
        $this->assertSame('rolling', $basis['period_type']);
        $this->assertSame(6, $basis['rolling_value']);
        $this->assertSame('month', $basis['rolling_unit']);
        $this->assertSame('paid', $basis['amount_basis']);
        $this->assertNotNull($basis['from']);
    }

    /**
     * 상품 저장 규칙이 등급 할인 제외·최소 등급·등급 제한 방식을 검증하고(최소 등급엔 제한 방식 필수), 관리자 상품 상세와 관리자 상품 목록(배지 값, V16)이 이 값들을 돌려주는지 확인한다.
     *
     * @scenario case=product_grade_fields_rules_and_resource
     *
     * @effects product_grade_fields_rules_and_resource
     *
     * @return void 반환값 없음
     */
    public function test_product_grade_fields_rules_and_resource(): void
    {
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $rules = array_intersect_key((new StoreProductRequest)->rules(), array_flip(['exclude_grade_discount', 'min_grade_id', 'grade_restriction_mode']));
        $this->assertTrue(Validator::make(['exclude_grade_discount' => true, 'min_grade_id' => $gold->id, 'grade_restriction_mode' => 'hidden'], $rules)->passes());
        $this->assertTrue(Validator::make(['min_grade_id' => $gold->id], $rules)->fails(), '등급을 고르면 제한 방식이 필요하다');
        $this->assertTrue(Validator::make(['min_grade_id' => $gold->id, 'grade_restriction_mode' => 'nope'], $rules)->fails());

        $product = Product::factory()->create(['exclude_grade_discount' => true, 'min_grade_id' => $gold->id, 'grade_restriction_mode' => 'visible_locked']);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read']);
        $data = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/products/'.$product->id)->assertOk()->json('data');
        $this->assertTrue($data['exclude_grade_discount']);
        $this->assertSame($gold->id, $data['min_grade_id']);
        $this->assertSame('visible_locked', $data['grade_restriction_mode']);

        // 관리자 상품 목록(ProductCollection 관리자 판) — 상품명 옆 배지 값 (V16)
        $plain = Product::factory()->create(['exclude_grade_discount' => false, 'min_grade_id' => null]);
        $rows = collect($this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/products?per_page=100')->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame('골드', $rows[$product->id]['min_grade_name']);
        $this->assertSame('visible_locked', $rows[$product->id]['grade_restriction_mode']);
        $this->assertTrue($rows[$product->id]['exclude_grade_discount']);
        $this->assertNull($rows[$plain->id]['min_grade_name']);
        $this->assertNull($rows[$plain->id]['grade_restriction_mode']);
        $this->assertFalse($rows[$plain->id]['exclude_grade_discount']);
    }

    /**
     * 상품 폼에서 최소 등급을 「제한 없음」으로 되돌리면 화면이 등급 제한 방식을 null 로 보낸다 — 열은 NOT NULL(기본 visible_locked)이라
     * 종전에는 500(상품 수정 실패)이었다(#1008 관문 실측). 제한을 풀 때 방식은 열 기본값으로 저장한다.
     *
     * @scenario case=product_grade_restriction_cleared_keeps_default_mode
     *
     * @effects product_grade_restriction_cleared_keeps_default_mode
     *
     * @return void 반환값 없음
     */
    public function test_clearing_min_grade_with_null_mode_saves_default_mode(): void
    {
        $gold = MemberGrade::create(['name' => ['ko' => '골드'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $product = Product::factory()->create(['product_code' => 'GRADE-CLEAR-01', 'min_grade_id' => $gold->id, 'grade_restriction_mode' => 'hidden']);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.products.read', 'sirsoft-ecommerce.products.update']);

        $response = $this->actingAs($admin)->putJson('/api/modules/sirsoft-ecommerce/admin/products/'.$product->id, [
            'product_code' => 'GRADE-CLEAR-01', 'min_grade_id' => null, 'grade_restriction_mode' => null,
        ]);
        $this->assertSame(200, $response->status(), (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE));

        $product->refresh();
        $this->assertNull($product->min_grade_id, '최소 등급이 풀린다');
        $mode = $product->grade_restriction_mode instanceof \BackedEnum ? $product->grade_restriction_mode->value : $product->grade_restriction_mode;
        $this->assertSame('visible_locked', $mode, '제한 방식은 열 기본값으로 남는다');
    }

    /**
     * 회원 상세 등급 탭은 회원 상세 주소의 uuid 로 요청한다 — uuid·숫자 id 둘 다 받고, 등급 변경 창이 보낼 숫자 user_id 를 싣는다.
     *
     * @scenario case=admin_user_grade_tab_accepts_uuid
     *
     * @effects admin_user_grade_tab_accepts_uuid
     *
     * @return void 반환값 없음
     */
    public function test_admin_user_grade_tab_accepts_uuid(): void
    {
        $member = $this->createUser();
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grade-assignments.read']);

        $byUuid = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/users/'.$member->uuid)->assertOk()->json('data');
        $this->assertSame($member->id, $byUuid['user_id']);
        $this->assertArrayHasKey('summary', $byUuid);
        $byId = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/users/'.$member->id)->assertOk()->json('data');
        $this->assertSame($member->id, $byId['user_id']);
        $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/users/00000000-0000-0000-0000-000000000000')->assertNotFound();
    }

    /**
     * 배지 아이콘 업로드는 등급 수정 권한으로 받고(코어 메뉴 권한 불요), SVG 는 인라인 값으로 돌려주며 스크립트가 든 SVG 는 거부한다(계획 V14).
     *
     * @scenario case=badge_icon_upload_with_grade_permission
     *
     * @effects badge_icon_upload_with_grade_permission
     *
     * @return void 반환값 없음
     */
    public function test_badge_icon_upload_with_grade_permission(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/member-grades/icon-upload';
        $svg = UploadedFile::fake()->createWithContent('badge.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"/></svg>');
        $unsafe = UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $reader = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read']);
        $this->actingAs($reader)->postJson($url, ['file' => $svg])->assertForbidden();

        $editor = $this->createAdminUser(['sirsoft-ecommerce.member-grades.update']);
        $spec = $this->actingAs($editor)->postJson($url, ['file' => $svg])->assertCreated()->json('data.icon_spec');
        $this->assertSame('svg', $spec['type']);
        $this->assertStringContainsString('<circle', (string) $spec['value']);
        $this->actingAs($editor)->postJson($url, ['file' => $unsafe])->assertUnprocessable();

        $this->actingAs($editor)->postJson($url, [])->assertUnprocessable();
    }

    /**
     * 등급 폼·정책 탭은 조회 응답을 작업본으로 받는다 — 저장 요청이 받는 칸이 조회 응답에 같은 값으로 되돌아온다(되읽기 계약).
     *
     * @scenario case=grade_form_and_policy_roundtrip
     *
     * @effects grade_form_and_policy_roundtrip
     *
     * @return void 반환값 없음
     */
    public function test_grade_form_and_policy_roundtrip(): void
    {
        MemberGrade::query()->firstOrCreate(['is_signup_default' => true], ['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $payload = [
            'name' => ['ko' => '플래티넘', 'en' => 'Platinum'], 'rank' => (int) MemberGrade::max('rank') + 5, 'badge_color' => '#123456',
            'benefit_text' => ['ko' => '혜택 안내'], 'is_signup_default' => false, 'is_invite_only' => true,
            'transition_mode' => 'approval', 'condition_logic' => 'or', 'earn_bonus_type' => 'percent', 'earn_bonus_value' => 3,
            'shipping_benefit_type' => 'threshold', 'shipping_benefit_threshold' => 20000, 'shipping_benefit_overseas' => true,
            'promotion_mileage' => 1000,
            'discount_rules' => [['name' => ['ko' => '기본 할인'], 'discount_type' => 'rate', 'discount_value' => 5, 'exclusive' => false, 'is_active' => true]],
        ];
        $id = $this->actingAs($admin)->postJson('/api/modules/sirsoft-ecommerce/admin/member-grades', $payload)->assertCreated()->json('data.id');

        $data = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/'.$id)->assertOk()->json('data');
        $this->assertSame('#123456', $data['badge_color']);
        $this->assertFalse($data['is_signup_default']);
        $this->assertTrue($data['is_invite_only']);
        $this->assertSame('approval', $data['transition_mode']);
        $this->assertSame('or', $data['condition_logic']);
        $this->assertSame('percent', $data['earn_bonus_type']);
        $this->assertEquals(3, $data['earn_bonus_value']);
        $this->assertSame('threshold', $data['shipping_benefit_type']);
        $this->assertEquals(20000, $data['shipping_benefit_threshold']);
        $this->assertTrue($data['shipping_benefit_overseas']);
        $this->assertEquals(1000, $data['promotion_mileage']);
        $this->assertSame('기본 할인', $data['discount_rules'][0]['name']['ko']);
        $this->assertSame('플래티넘', $data['name']['ko']);
        $this->assertNotSame('', $data['localized_name']);

        $row = collect($this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades')->assertOk()->json('data.data'))->firstWhere('id', $id);
        $this->assertSame(0, $row['member_count']);

        $this->actingAs($admin)->putJson('/api/modules/sirsoft-ecommerce/admin/member-grades/policy', ['earn_bonus_on_option_value' => false])->assertOk();
        $policy = $this->actingAs($admin)->getJson('/api/modules/sirsoft-ecommerce/admin/member-grades/policy')->assertOk()->json('data.policy');
        $this->assertFalse($policy['earn_bonus_on_option_value']);
    }

    /**
     * 등급 할인의 최대 할인액 0 은 무제한이므로 빈칸으로 저장한다.
     *
     * @scenario case=grade_zero_max_discount_is_saved_as_unlimited
     *
     * @effects grade_zero_max_discount_is_saved_as_unlimited
     *
     * @return void 반환값 없음
     */
    public function test_zero_max_discount_is_saved_as_unlimited(): void
    {
        MemberGrade::query()->firstOrCreate(['is_signup_default' => true], ['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $admin = $this->createAdminUser(['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update']);
        $url = '/api/modules/sirsoft-ecommerce/admin/member-grades';

        $id = $this->actingAs($admin)->postJson($url, [
            'name' => ['ko' => '상한 확인'], 'rank' => (int) MemberGrade::max('rank') + 5, 'badge_color' => '#123456', 'is_invite_only' => true,
            'transition_mode' => 'approval', 'condition_logic' => 'or', 'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none',
            'discount_rules' => [['name' => ['ko' => '기본 할인'], 'discount_type' => 'rate', 'discount_value' => 5, 'max_discount_amount' => 0, 'exclusive' => false, 'is_active' => true]],
        ])->assertCreated()->json('data.id');

        $this->assertNull($this->actingAs($admin)->getJson($url.'/'.$id)->assertOk()->json('data.discount_rules.0.max_discount_amount'));
    }

    /**
     * 배지 아이콘 업로드 첨부는 등급 저장 때 등급에 묶이고, 다른 관리자가 그대로 다시 저장해도 통과하며, 아이콘을 바꾸면 이전 첨부가,
     * 등급을 지우면 묶인 첨부가 지워진다 (V14).
     *
     * @scenario case=badge_icon_attachment_lifecycle
     *
     * @effects badge_icon_attachment_lifecycle
     *
     * @return void 반환값 없음
     */
    public function test_badge_icon_attachment_lifecycle(): void
    {
        $url = '/api/modules/sirsoft-ecommerce/admin/member-grades';
        $permissions = ['sirsoft-ecommerce.member-grades.read', 'sirsoft-ecommerce.member-grades.update'];
        // 가입 등급이 따로 있어야 새 등급에 배정 없는 회원이 잡히지 않는다(삭제 때 이동 대상 요구)
        MemberGrade::query()->firstOrCreate(['is_signup_default' => true], ['name' => ['ko' => '일반'], 'rank' => (int) MemberGrade::max('rank') + 1]);
        $editor = $this->createAdminUser($permissions);
        $first = $this->actingAs($editor)->postJson($url.'/icon-upload', ['file' => UploadedFile::fake()->image('a.png', 16, 16)])->assertCreated()->json('data.icon_spec');
        $this->assertSame('attachment', $first['source']);

        $payload = ['name' => ['ko' => '아이콘 등급'], 'rank' => (int) MemberGrade::max('rank') + 7, 'badge_color' => '#222222', 'badge_icon_spec' => $first,
            'is_invite_only' => true, 'transition_mode' => 'auto', 'condition_logic' => 'and', 'earn_bonus_type' => 'none', 'shipping_benefit_type' => 'none'];
        $id = $this->actingAs($editor)->postJson($url, $payload)->assertCreated()->json('data.id');
        $bound = Attachment::query()->find($first['attachment_id']);
        $this->assertSame(MemberGrade::class, $bound->attachmentable_type);
        $this->assertSame($id, (int) $bound->attachmentable_id);

        // 올린 사람이 아닌 관리자가 아이콘을 그대로 둔 채 저장
        $other = $this->createAdminUser($permissions);
        $saved = $this->actingAs($other)->getJson($url.'/'.$id)->assertOk()->json('data');
        $resave = $this->actingAs($other)->putJson($url.'/'.$id, array_merge($payload, ['badge_icon_spec' => $saved['badge_icon_spec'], 'badge_color' => '#333333']));
        $resave->assertOk();
        $this->assertNotNull(Attachment::query()->find($first['attachment_id']));

        // 아이콘 교체 → 이전 첨부 삭제
        $second = $this->actingAs($editor)->postJson($url.'/icon-upload', ['file' => UploadedFile::fake()->image('b.png', 16, 16)])->assertCreated()->json('data.icon_spec');
        $this->actingAs($editor)->putJson($url.'/'.$id, array_merge($payload, ['badge_icon_spec' => $second]))->assertOk();
        $this->assertNull(Attachment::query()->find($first['attachment_id']), '바뀐 이전 아이콘 첨부는 지운다');
        $this->assertNotNull(Attachment::query()->find($second['attachment_id']));

        // 등급 삭제 → 묶인 첨부 삭제
        $this->actingAs($editor)->deleteJson($url.'/'.$id)->assertOk();
        $this->assertNull(Attachment::query()->find($second['attachment_id']), '지운 등급의 아이콘 첨부는 지운다');
    }
}
